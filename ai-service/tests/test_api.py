from fastapi.testclient import TestClient

from app.config import Settings
from app.main import create_app
from app.services.embedding import HashingEmbedder
from tests.conftest import H, report


def test_health_is_open(client):
    r = client.get("/health")
    assert r.status_code == 200 and r.json() == {"status": "ok"}


def test_ready_when_model_loaded(client):
    r = client.get("/ready")
    assert r.status_code == 200
    assert r.json()["status"] == "ready"


def test_ready_reports_503_before_model_loads(settings):
    app = create_app(settings, HashingEmbedder())
    c = TestClient(app)  # no `with` -> lifespan not run -> model not loaded
    assert c.get("/ready").status_code == 503
    assert c.get("/health").status_code == 200  # availability != readiness


def test_inference_endpoints_require_the_internal_key(client):
    body = {"report": report(1), "candidates": []}
    assert client.post("/api/v1/duplicates/detect", json=body).status_code == 401
    assert client.post("/api/v1/duplicates/detect", json=body, headers={"X-Internal-Key": "wrong"}).status_code == 401
    assert client.post("/api/v1/duplicates/detect", json=body, headers=H).status_code == 200
    assert client.post("/api/v1/similarity", json={"text_a": "a", "text_b": "b"}).status_code == 401


def test_service_without_configured_key_rejects_everything():
    with TestClient(create_app(Settings(internal_api_key="", embedder="hashing"), HashingEmbedder())) as c:
        r = c.post("/api/v1/similarity", json={"text_a": "a", "text_b": "b"}, headers={"X-Internal-Key": ""})
        assert r.status_code == 503


def test_similarity_endpoint(client):
    r = client.post("/api/v1/similarity", headers=H, json={"text_a": "road pothole market", "text_b": "road pothole market"})
    assert r.status_code == 200
    assert r.json()["text_similarity"] == 1.0


def test_detect_ranks_and_excludes_self_and_duplicates(client):
    me = report(1)
    close = report(2, title="Road damage near market", desc="A large pothole near the fictional market caused accidents.")
    other = report(3, title="Teacher asked bribe", desc="Someone demanded money for exam results at the school office.", latitude=22.3, longitude=91.8, division="Chattogram", district="Chattogram")
    body = {"report": me, "candidates": [me, close, close, other]}
    r = client.post("/api/v1/duplicates/detect", json=body, headers=H)
    assert r.status_code == 200
    data = r.json()
    ids = [m["candidate_id"] for m in data["matches"]]
    assert 1 not in ids                 # self excluded
    assert ids.count(2) == 1            # repeated candidate counted once
    assert ids[0] == 2                  # best match ranked first
    assert data["candidates_compared"] == 2
    assert data["matches"][0]["review_recommended"] is True


def test_validation_errors_do_not_echo_private_text(client):
    secret = "VERY-PRIVATE-REPORT-TEXT"
    bad = report(1, desc=secret, latitude=999)
    r = client.post("/api/v1/duplicates/detect", json={"report": bad, "candidates": []}, headers=H)
    assert r.status_code == 422
    assert secret not in r.text


def test_invalid_payloads_rejected(client):
    for patch in [{"latitude": 95}, {"longitude": None}, {"incident_time": "25:99"}, {"description": "   "}, {"title": ""}, {"incident_date": "not-a-date"}, {"extra_field": 1}]:
        body = {"report": report(1, **patch), "candidates": []}
        assert client.post("/api/v1/duplicates/detect", json=body, headers=H).status_code == 422, patch


def test_empty_text_rejected_by_similarity(client):
    assert client.post("/api/v1/similarity", headers=H, json={"text_a": "", "text_b": "x"}).status_code == 422


def test_batch_limit_enforced(settings):
    s = settings.model_copy(update={"max_candidates": 3})
    with TestClient(create_app(s, HashingEmbedder())) as c:
        body = {"report": report(1), "candidates": [report(i) for i in range(2, 7)]}
        r = c.post("/api/v1/duplicates/detect", json=body, headers=H)
        assert r.status_code == 413
        assert r.json()["error"] == "CANDIDATE_LIMIT_EXCEEDED"


def test_oversized_body_rejected(settings):
    s = settings.model_copy(update={"max_body_bytes": 100})
    with TestClient(create_app(s, HashingEmbedder())) as c:
        r = c.post("/api/v1/duplicates/detect", json={"report": report(1), "candidates": []}, headers=H)
        assert r.status_code == 413


def test_model_inference_error_is_a_safe_503(settings):
    from app.errors import ModelInferenceError

    class Broken:
        name, version = "broken", "x"

        def embed(self, texts):
            raise ModelInferenceError("boom")

    with TestClient(create_app(settings, Broken())) as c:
        r = c.post("/api/v1/duplicates/detect", json={"report": report(1), "candidates": [report(2)]}, headers=H)
        assert r.status_code == 503 and r.json()["error"] == "MODEL_ERROR"
        assert "boom" not in r.text


def test_nan_scores_are_rejected(settings):
    import numpy as np

    class NanEmbedder:
        name, version = "nan", "x"

        def embed(self, texts):
            return np.full((len(texts), 4), np.nan, dtype=np.float32)

    with TestClient(create_app(settings, NanEmbedder())) as c:
        r = c.post("/api/v1/duplicates/detect", json={"report": report(1), "candidates": [report(2)]}, headers=H)
        assert r.status_code == 500 and r.json()["error"] == "SCORING_ERROR"
