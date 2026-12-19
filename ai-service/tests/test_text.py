import numpy as np
import pytest

from app.config import Settings
from app.services.text_similarity import TextSimilarityService
from app.services.text_utils import build_text, chunk_text, normalize_text
from tests.conftest import MappedEmbedder


def test_bangla_characters_are_preserved():
    text = "রাস্তায় বড় গর্ত, দুর্ঘটনা ঘটছে।"
    assert normalize_text(text) == text
    assert "ক্ষ" in normalize_text("ক্ষতি")          # conjunct survives


def test_zwj_zwnj_kept_noise_removed():
    assert normalize_text("a\u200bb") == "ab"
    assert "\u200d" in normalize_text("র\u200dা")


def test_normalization_collapses_whitespace_and_controls():
    assert normalize_text("  hello \x07  world \n\n\n\n x ") == "hello world \n\n x"


def test_build_text_combines_title_and_description():
    assert build_text("Title", "Body text") == "Title. Body text"


def test_long_text_is_chunked_without_losing_content():
    text = " ".join(f"Sentence number {i} is about a damaged road." for i in range(200))
    chunks = chunk_text(text, 500)
    assert len(chunks) > 1 and all(len(c) <= 500 for c in chunks)
    joined = " ".join(chunks)
    for i in (0, 100, 199):
        assert f"number {i} " in joined
    assert len(chunk_text("x" * 5000, 1200)) == 5          # hard split of one huge token


def make(mapping, floor=0.0):
    s = Settings(internal_api_key="k", embedder="hashing", text_cosine_floor=floor)
    return TextSimilarityService(MappedEmbedder(mapping), s)


def test_identical_text_scores_one():
    svc = make({"pothole": [1, 0, 0]})
    cos, score = svc.similarity("a pothole", "a pothole")
    assert cos == pytest.approx(1.0) and score == pytest.approx(1.0)


def test_mocked_paraphrase_scores_high_and_unrelated_low():
    svc = make({"pothole": [1, 0.1, 0], "damaged road": [1, 0.2, 0], "bribe": [0, 0, 1]})
    assert svc.similarity("a pothole", "damaged road")[1] > 0.95
    assert svc.similarity("a pothole", "a bribe")[1] < 0.1


def test_cosine_worked_example():
    # (3,4) and (4,3): dot=24, norms=5*5 -> cosine 0.96
    a = np.array([3, 4], dtype=np.float32); a /= np.linalg.norm(a)
    b = np.array([4, 3], dtype=np.float32); b /= np.linalg.norm(b)
    assert TextSimilarityService.cosine(a, b) == pytest.approx(0.96, abs=1e-6)


def test_floor_rescaling_is_bounded():
    svc = make({}, floor=0.7)
    assert svc.to_similarity(0.7) == 0.0
    assert svc.to_similarity(0.5) == 0.0
    assert svc.to_similarity(1.0) == 1.0
    assert svc.to_similarity(0.85) == pytest.approx(0.5)


def test_cross_language_with_mocked_embeddings():
    svc = make({"pothole": [1, 0, 0], "গর্ত": [1, 0.05, 0]})
    assert svc.similarity("pothole near market", "রাস্তায় গর্ত")[1] > 0.95


def test_long_report_all_chunks_contribute():
    svc = make({"alpha": [1, 0, 0], "omega": [0, 1, 0]})
    long_text = ("alpha. " * 200) + ("omega. " * 200)
    vec = svc.embed_texts([long_text])[0]
    assert vec[0] > 0.3 and vec[1] > 0.3      # both halves influence the vector
