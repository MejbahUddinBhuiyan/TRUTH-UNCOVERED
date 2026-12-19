import pytest

from app.config import Settings
from app.schemas import ReportIn
from app.services.duplicate_detector import DuplicateDetector
from app.services.location_similarity import compare_locations, gps_similarity, haversine_km
from app.services.scoring import combine, level_for
from app.services.text_similarity import TextSimilarityService
from app.services.time_similarity import compare_time
from tests.conftest import MappedEmbedder, report

S = Settings(internal_api_key="k", embedder="hashing", text_cosine_floor=0.0)
R = lambda **kw: ReportIn(**report(**kw))  # noqa: E731


def test_haversine_dhaka_to_chattogram_is_about_215km():
    d = haversine_km(23.8103, 90.4125, 22.3569, 91.7832)
    assert 205 < d < 225
    assert haversine_km(23.8, 90.4, 23.8, 90.4) == 0


def test_haversine_rejects_bad_coordinates():
    with pytest.raises(ValueError):
        haversine_km(95, 0, 0, 0)


def test_gps_similarity_curve():
    assert gps_similarity(0.1, 0.3, 5) == 1.0
    assert gps_similarity(5, 0.3, 5) == 0.0
    assert 0 < gps_similarity(2.5, 0.3, 5) < 1


def test_nearby_gps_gets_code_and_distance():
    loc = compare_locations(R(id=1), R(id=2, latitude=23.8110, longitude=90.4130), S)
    assert loc.similarity > 0.95 and loc.distance_km < 0.2 and "NEARBY_GPS" in loc.codes


def test_far_gps_scores_zero():
    loc = compare_locations(R(id=1), R(id=2, latitude=22.3569, longitude=91.7832), S)
    assert loc.similarity == 0.0 and loc.distance_km > 200


def test_missing_coordinates_are_never_treated_as_zero_zero():
    a = R(id=1, latitude=None, longitude=None)
    b = R(id=2, latitude=None, longitude=None)
    loc = compare_locations(a, b, S)
    assert loc.distance_km is None
    assert "MISSING_PRECISE_LOCATION" in loc.codes


def test_admin_area_signals_are_weaker_than_gps_and_ordered():
    base = dict(latitude=None, longitude=None)
    same_area = compare_locations(R(id=1, **base), R(id=2, **base), S)
    same_district = compare_locations(R(id=1, upazila_or_location="Alpha Ward", **base), R(id=2, upazila_or_location="Zeta Lane", **base), S)
    same_division = compare_locations(R(id=1, **base), R(id=2, district="Gazipur", **base), S)
    other = compare_locations(R(id=1, **base), R(id=2, division="Sylhet", district="Sylhet", **base), S)
    assert "SAME_AREA" in same_area.codes and same_area.similarity == 0.70
    assert "SAME_DISTRICT" in same_district.codes and same_district.similarity == 0.40
    assert same_division.similarity == 0.15 and other.similarity == 0.0
    assert same_area.distance_km is None


def test_bangla_and_english_district_names_match():
    a = R(id=1, latitude=None, longitude=None, district="Dhaka", upazila_or_location=None)
    b = R(id=2, latitude=None, longitude=None, district="ঢাকা", upazila_or_location=None)
    assert "SAME_DISTRICT" in compare_locations(a, b, S).codes


def test_no_location_at_all_is_missing_not_zero():
    a = R(id=1, latitude=None, longitude=None, division=None, district=None, upazila_or_location=None)
    assert compare_locations(a, R(id=2), S).similarity is None


def test_time_similarity():
    assert compare_time(R(id=1), R(id=2), 7) == 1.0
    assert compare_time(R(id=1), R(id=2, incident_date="2026-12-08"), 7) == pytest.approx(1 - 3 / 7, abs=1e-3)
    assert compare_time(R(id=1), R(id=2, incident_date="2026-11-01"), 7) == 0.0
    assert compare_time(R(id=1), R(id=2, incident_date=None), 7) is None


def test_approximate_time_is_not_rejected():
    far_time = compare_time(R(id=1, incident_time="01:00"), R(id=2, incident_time="20:00"), 7)
    assert far_time == pytest.approx(0.9)
    assert compare_time(R(id=1, incident_time=None), R(id=2), 7) == 1.0


def test_hybrid_formula_matches_the_documented_example():
    assert combine(0.90, 0.85, 0.90, S) == pytest.approx(0.89)


def test_missing_signals_lower_certainty():
    full = combine(0.9, 0.9, 0.9, S)
    no_loc = combine(0.9, None, 0.9, S)
    none = combine(0.9, None, None, S)
    assert full > no_loc > none
    assert none == pytest.approx(0.9 * 0.9 * 0.9)


def test_levels_and_inclusive_boundaries():
    assert level_for(0.85, S) == "high"
    assert level_for(0.8499, S) == "possible"
    assert level_for(0.70, S) == "possible"
    assert level_for(0.6999, S) == "low"


def test_thresholds_and_weights_are_configurable():
    s = Settings(internal_api_key="k", embedder="hashing", weight_text=1, weight_location=0, weight_time=0, high_threshold=0.95, possible_threshold=0.5)
    assert combine(0.6, 1.0, 1.0, s) == pytest.approx(0.6)
    assert level_for(0.9, s) == "possible"
    with pytest.raises(ValueError):
        Settings(internal_api_key="k", possible_threshold=0.9, high_threshold=0.8)


def detector(mapping):
    return DuplicateDetector(TextSimilarityService(MappedEmbedder(mapping), S), S)


def test_geography_alone_never_creates_a_recommendation():
    d = detector({"pothole": [1, 0, 0], "bribe": [0, 0, 1]})
    me = R(id=1, title="pothole", desc="pothole")
    near_but_unrelated = R(id=2, title="bribe", desc="bribe")   # same place, same day, different story
    result = d.detect(me, [near_but_unrelated])
    assert result.matches == [] or all(not m.review_recommended for m in result.matches)


def test_true_duplicate_is_recommended_with_reasons():
    d = detector({"pothole": [1, 0.1, 0], "damaged": [1, 0.15, 0]})
    result = d.detect(R(id=1, title="pothole", desc="pothole"), [R(id=2, title="damaged", desc="damaged")])
    m = result.matches[0]
    assert m.review_recommended and m.level == "high"
    assert {"SIMILAR_DESCRIPTION", "SAME_CATEGORY", "NEARBY_GPS", "SIMILAR_TIME"} <= set(m.reason_codes)


def test_missing_data_lowers_score_and_adds_codes():
    d = detector({"pothole": [1, 0, 0]})
    me = R(id=1, title="pothole", desc="pothole")
    full = d.detect(me, [R(id=2, title="pothole", desc="pothole")]).matches[0]
    sparse = d.detect(me, [R(id=3, title="pothole", desc="pothole", latitude=None, longitude=None, division=None, district=None, upazila_or_location=None, incident_date=None)]).matches[0]
    assert sparse.overall_similarity < full.overall_similarity
    assert "MISSING_PRECISE_LOCATION" in sparse.reason_codes and "MISSING_INCIDENT_DATE" in sparse.reason_codes
    assert sparse.location_similarity is None and sparse.time_similarity is None


def test_ranking_order_and_return_limit():
    s = Settings(internal_api_key="k", embedder="hashing", text_cosine_floor=0.0, max_returned=2, return_min_overall=0.0)
    d = DuplicateDetector(TextSimilarityService(MappedEmbedder({"a": [1, 0, 0], "b": [1, 0.5, 0], "c": [1, 2, 0]}), s), s)
    res = d.detect(R(id=1, title="a", desc="a"), [R(id=2, title="c", desc="c"), R(id=3, title="b", desc="b"), R(id=4, title="a", desc="a")])
    assert [m.candidate_id for m in res.matches] == [4, 3]
