from __future__ import annotations

import math

import numpy as np

from app.config import Settings
from app.errors import ScoringError
from app.services.embedding import Embedder
from app.services.text_utils import chunk_text


class TextSimilarityService:
    def __init__(self, embedder: Embedder, settings: Settings):
        self.embedder = embedder
        self.settings = settings

    def embed_texts(self, texts: list[str]) -> np.ndarray:
        """One vector per text. Long texts are chunked; chunk vectors are averaged and
        re-normalised, so every part of a long report contributes."""
        chunks: list[str] = []
        owner: list[int] = []
        for i, text in enumerate(texts):
            for piece in chunk_text(text, self.settings.chunk_chars):
                chunks.append(piece)
                owner.append(i)

        vectors = self.embedder.embed(chunks)
        if vectors.shape[0] != len(chunks):
            raise ScoringError("embedding count mismatch")

        dim = vectors.shape[1]
        out = np.zeros((len(texts), dim), dtype=np.float32)
        counts = np.zeros(len(texts))
        for vec, i in zip(vectors, owner, strict=True):
            out[i] += vec
            counts[i] += 1
        out /= counts[:, None]
        norms = np.linalg.norm(out, axis=1, keepdims=True)
        norms[norms == 0] = 1.0
        return out / norms

    @staticmethod
    def cosine(a: np.ndarray, b: np.ndarray) -> float:
        value = float(np.dot(a, b))
        if math.isnan(value) or math.isinf(value):
            raise ScoringError("invalid cosine")
        return max(-1.0, min(1.0, value))

    def to_similarity(self, cosine: float) -> float:
        """Rescale cosine to a bounded 0..1 ranking score.

        score = clamp((cosine - floor) / (1 - floor), 0, 1)

        This is NOT a probability. The floor exists because E5 models give unrelated
        texts cosines of about 0.7-0.8; tune it with scripts/evaluate.py.
        """
        floor = self.settings.text_cosine_floor
        score = (cosine - floor) / (1.0 - floor)
        if math.isnan(score):
            raise ScoringError("invalid score")
        return max(0.0, min(1.0, score))

    def similarity(self, text_a: str, text_b: str) -> tuple[float, float]:
        vectors = self.embed_texts([text_a, text_b])
        cos = self.cosine(vectors[0], vectors[1])
        return cos, self.to_similarity(cos)
