"""Real Sentence-Transformer tests. Skipped unless RUN_MODEL_TESTS=1 (downloads the model once).
Mocked-embedding tests do NOT prove AI quality; these do."""

import os

import pytest

from app.config import Settings
from app.services.embedding import SentenceTransformerEmbedder
from app.services.text_similarity import TextSimilarityService

pytestmark = [pytest.mark.model, pytest.mark.skipif(os.getenv("RUN_MODEL_TESTS") != "1", reason="set RUN_MODEL_TESTS=1")]


@pytest.fixture(scope="module")
def svc():
    s = Settings(internal_api_key="k")
    return TextSimilarityService(SentenceTransformerEmbedder(s.model_name, s.model_revision, s.model_cache_dir), s)


def test_identical_text(svc):
    assert svc.similarity("A pothole near the market.", "A pothole near the market.")[1] > 0.99


def test_english_paraphrase_beats_unrelated(svc):
    para = svc.similarity("A large pothole near the fictional central market has caused several road accidents.",
                          "Vehicles are having accidents because of a damaged road beside the fictional market.")[1]
    unrelated = svc.similarity("A large pothole near the fictional central market has caused several road accidents.",
                               "A clerk demanded cash to approve my trade licence at the city office.")[1]
    assert para > unrelated


def test_bangla_paraphrase_beats_unrelated(svc):
    para = svc.similarity("বাজারের পাশে রাস্তায় বড় গর্তের কারণে দুর্ঘটনা ঘটছে।", "বাজারের কাছে ভাঙা রাস্তায় গাড়ি দুর্ঘটনায় পড়ছে।")[1]
    unrelated = svc.similarity("বাজারের পাশে রাস্তায় বড় গর্তের কারণে দুর্ঘটনা ঘটছে।", "সরকারি অফিসে লাইসেন্সের জন্য ঘুষ চাওয়া হয়েছে।")[1]
    assert para > unrelated


def test_cross_language_same_incident_beats_unrelated(svc):
    same = svc.similarity("A large pothole near the market has caused road accidents.", "বাজারের পাশে রাস্তায় বড় গর্তের কারণে দুর্ঘটনা ঘটছে।")[1]
    diff = svc.similarity("A large pothole near the market has caused road accidents.", "সরকারি অফিসে লাইসেন্সের জন্য ঘুষ চাওয়া হয়েছে।")[1]
    assert same > diff
