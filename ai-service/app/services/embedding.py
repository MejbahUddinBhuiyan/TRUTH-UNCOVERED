"""Embedding back-ends. The real model runs locally; nothing is sent to external AI providers."""

from __future__ import annotations

import zlib
from typing import Protocol

import numpy as np

from app.config import Settings
from app.errors import ModelInferenceError
from app.services.text_utils import word_tokens


class Embedder(Protocol):
    name: str
    version: str

    def embed(self, texts: list[str]) -> np.ndarray:  # (n, d), L2-normalised rows
        ...


class SentenceTransformerEmbedder:
    """intfloat/multilingual-e5-small by default.

    E5 requires an input prefix. For symmetric similarity ("are these two texts
    alike?") the model card says to prefix BOTH sides with "query: ".
    Pooling (mean) and normalisation come from the model's own sentence-transformers config.
    """

    def __init__(self, name: str, revision: str = "", cache_dir: str | None = None):
        from sentence_transformers import SentenceTransformer  # lazy: heavy import

        kwargs: dict = {"device": "cpu"}
        if revision:
            kwargs["revision"] = revision
        if cache_dir:
            kwargs["cache_folder"] = cache_dir
        self.model = SentenceTransformer(name, **kwargs)
        self.name = name
        self.version = revision or "unpinned"
        self.prefix = "query: " if "e5" in name.lower() else ""

    def embed(self, texts: list[str]) -> np.ndarray:
        try:
            vectors = self.model.encode(
                [self.prefix + t for t in texts],
                normalize_embeddings=True,
                convert_to_numpy=True,
                show_progress_bar=False,
                batch_size=16,
            )
        except Exception as exc:  # noqa: BLE001 - never leak text through the error
            raise ModelInferenceError("embedding failed") from exc
        return np.asarray(vectors, dtype=np.float32)


class HashingEmbedder:
    """Tiny deterministic bag-of-words embedder. DEV/TEST ONLY: it measures word
    overlap, not meaning, so it must never be used to judge AI quality."""

    name = "hashing-dev"
    version = "dev"

    def __init__(self, dim: int = 512):
        self.dim = dim

    def embed(self, texts: list[str]) -> np.ndarray:
        out = np.zeros((len(texts), self.dim), dtype=np.float32)
        for i, text in enumerate(texts):
            for token in word_tokens(text):
                out[i, zlib.crc32(token.encode("utf-8")) % self.dim] += 1.0
            norm = np.linalg.norm(out[i])
            if norm > 0:
                out[i] /= norm
        return out


def build_embedder(settings: Settings) -> Embedder:
    if settings.embedder == "hashing":
        return HashingEmbedder()
    return SentenceTransformerEmbedder(settings.model_name, settings.model_revision, settings.model_cache_dir)
