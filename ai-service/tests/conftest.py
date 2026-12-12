import numpy as np
import pytest
from fastapi.testclient import TestClient

from app.config import Settings
from app.main import create_app
from app.services.embedding import HashingEmbedder

KEY = "test-key"
H = {"X-Internal-Key": KEY}


class MappedEmbedder:
    """Deterministic fake: texts map to hand-written vectors (mocked embeddings)."""

    name = "mapped-fake"
    version = "test"

    def __init__(self, mapping: dict[str, list[float]], default=(0.0, 0.0, 1.0)):
        self.mapping = {k: np.array(v, dtype=np.float32) for k, v in mapping.items()}
        self.default = np.array(default, dtype=np.float32)

    def embed(self, texts):
        out = []
        for t in texts:
            v = next((vec for key, vec in self.mapping.items() if key in t), self.default)
            out.append(v / np.linalg.norm(v))
        return np.vstack(out)


@pytest.fixture
def settings():
    return Settings(internal_api_key=KEY, embedder="hashing", text_cosine_floor=0.0)


@pytest.fixture
def client(settings):
    with TestClient(create_app(settings, HashingEmbedder())) as c:
        yield c


def report(i=1, title="Road damage near market", desc="A large pothole near the fictional market caused accidents.", **kw):
    base = {"id": i, "title": title, "description": desc, "category": "Hazard", "incident_date": "2026-12-11",
            "incident_time": "10:30", "latitude": 23.8103, "longitude": 90.4125, "division": "Dhaka",
            "district": "Dhaka", "upazila_or_location": "Fictional Market Area"}
    base.update(kw)
    return base
