"""Truth Uncovered - Duplicate Report AI service (private, server-to-server only)."""

from __future__ import annotations

import logging
import re
import secrets
from contextlib import asynccontextmanager

from fastapi import Depends, FastAPI, Header, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse

from app.config import Settings, get_settings
from app.errors import AiServiceError, ModelNotReady
from app.schemas import (
    DetectRequest,
    DetectResponse,
    HealthResponse,
    ReadyResponse,
    SimilarityRequest,
    SimilarityResponse,
)
from app.services.duplicate_detector import DuplicateDetector
from app.services.embedding import Embedder, build_embedder
from app.services.text_similarity import TextSimilarityService
from app.services.text_utils import normalize_text

logger = logging.getLogger("duplicate_ai")


class RedactFilter(logging.Filter):
    """Defence in depth: we never log report text, but mask it if someone ever does."""

    _pattern = re.compile(r"(?i)(title|description|text_a|text_b)\W+.*")

    def filter(self, record: logging.LogRecord) -> bool:
        record.msg = self._pattern.sub(r"\1=[REDACTED]", str(record.msg))
        return True


def _error(status: int, code: str, message: str) -> JSONResponse:
    return JSONResponse(status_code=status, content={"error": code, "message": message})


def create_app(settings: Settings | None = None, embedder: Embedder | None = None) -> FastAPI:
    cfg = settings or get_settings()
    state: dict = {"embedder": embedder, "detector": None, "text": None}

    def _wire(emb: Embedder) -> None:
        text = TextSimilarityService(emb, cfg)
        state.update(embedder=emb, text=text, detector=DuplicateDetector(text, cfg))

    @asynccontextmanager
    async def lifespan(_: FastAPI):
        logger.addFilter(RedactFilter())
        if state["embedder"] is None:
            logger.info("loading embedding model (once)")
            _wire(build_embedder(cfg))
        else:
            _wire(state["embedder"])
        logger.info("model ready")
        yield

    app = FastAPI(
        title="Truth Uncovered - Duplicate Report AI Service",
        version="1.0.0",
        description="Private inference service. Scores are ranking signals, not probabilities.",
        lifespan=lifespan,
    )

    # ---- security -------------------------------------------------------
    def require_key(x_internal_key: str | None = Header(default=None)) -> None:
        if not cfg.internal_api_key:
            raise AiServiceError("service key not configured")
        if not x_internal_key or not secrets.compare_digest(x_internal_key, cfg.internal_api_key):
            raise _Unauthorized

    class _Unauth(Exception):
        pass

    _Unauthorized = _Unauth()

    @app.exception_handler(_Unauth)
    async def _unauth(_: Request, __: _Unauth):
        return _error(401, "UNAUTHORIZED", "Invalid or missing internal key.")

    @app.middleware("http")
    async def limit_body(request: Request, call_next):
        length = request.headers.get("content-length")
        if length and length.isdigit() and int(length) > cfg.max_body_bytes:
            return _error(413, "PAYLOAD_TOO_LARGE", "Request body too large.")
        return await call_next(request)

    @app.exception_handler(RequestValidationError)
    async def _validation(_: Request, exc: RequestValidationError):
        # Never echo `input`: it would contain private report text.
        details = [{"loc": [str(p) for p in e.get("loc", [])], "msg": e.get("msg", "invalid")} for e in exc.errors()]
        return JSONResponse(status_code=422, content={"error": "VALIDATION_ERROR", "details": details})

    @app.exception_handler(AiServiceError)
    async def _ai_error(_: Request, exc: AiServiceError):
        logger.warning("request failed code=%s", exc.code)
        if exc.code == "INTERNAL_ERROR":
            return _error(503, "SERVICE_NOT_CONFIGURED", "Service is not configured.")
        return _error(exc.http_status, exc.code, "Request could not be processed.")

    # ---- endpoints ------------------------------------------------------
    @app.get("/health", response_model=HealthResponse, tags=["system"])
    def health() -> HealthResponse:
        return HealthResponse(status="ok")

    @app.get("/ready", response_model=ReadyResponse, tags=["system"])
    def ready():
        emb = state["embedder"]
        body = ReadyResponse(
            status="ready" if state["detector"] else "loading",
            model_name=emb.name if emb else cfg.model_name,
            model_version=emb.version if emb else cfg.model_version_label,
            embedder=cfg.embedder,
        )
        return JSONResponse(status_code=200 if state["detector"] else 503, content=body.model_dump())

    @app.post("/api/v1/similarity", response_model=SimilarityResponse, dependencies=[Depends(require_key)], tags=["ai"])
    def similarity(body: SimilarityRequest) -> SimilarityResponse:
        if state["text"] is None:
            raise ModelNotReady("loading")
        cos, score = state["text"].similarity(normalize_text(body.text_a), normalize_text(body.text_b))
        emb = state["embedder"]
        return SimilarityResponse(cosine=round(cos, 4), text_similarity=round(score, 4), model_name=emb.name, model_version=emb.version)

    @app.post("/api/v1/duplicates/detect", response_model=DetectResponse, dependencies=[Depends(require_key)], tags=["ai"])
    def detect(body: DetectRequest) -> DetectResponse:
        if state["detector"] is None:
            raise ModelNotReady("loading")
        result = state["detector"].detect(body.report, body.candidates)
        logger.info("detect report_id=%s candidates=%s matches=%s", body.report.id, result.candidates_compared, len(result.matches))
        return result

    return app


app = create_app()
