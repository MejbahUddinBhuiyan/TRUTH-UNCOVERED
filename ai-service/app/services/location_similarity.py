"""Haversine distance and administrative-area comparison."""

from __future__ import annotations

import math
from dataclasses import dataclass, field

from app.config import Settings
from app.schemas import ReportIn
from app.services.text_utils import word_tokens

EARTH_RADIUS_KM = 6371.0088

# Bangla -> English tokens for the 8 divisions and common districts, so that
# "ঢাকা" and "Dhaka" compare as equal. Unknown names pass through unchanged.
ALIASES = {
    "ঢাকা": "dhaka", "চট্টগ্রাম": "chattogram", "খুলনা": "khulna",
    "রাজশাহী": "rajshahi", "সিলেট": "sylhet", "বরিশাল": "barishal", "রংপুর": "rangpur",
    "ময়মনসিংহ": "mymensingh", "গাজীপুর": "gazipur", "নারায়ণগঞ্জ": "narayanganj",
    "কুমিল্লা": "cumilla", "বগুড়া": "bogura", "যশোর": "jashore", "টাঙ্গাইল": "tangail",
    "কক্সবাজার": "coxs", "chittagong": "chattogram", "comilla": "cumilla", "barisal": "barishal",
    "jessore": "jashore", "bogra": "bogura",
}
STOPWORDS = {"area", "road", "near", "beside", "behind", "in", "at", "the", "of", "and", "market", "bazar", "bazaar", "বাজার", "এলাকা", "রোড"}


def haversine_km(lat1: float, lon1: float, lat2: float, lon2: float) -> float:
    """Great-circle distance in km. Straight-line distance is enough for a first
    duplicate screen: we only need 'same neighbourhood?', not road distance."""
    if not (-90 <= lat1 <= 90 and -90 <= lat2 <= 90 and -180 <= lon1 <= 180 and -180 <= lon2 <= 180):
        raise ValueError("coordinates out of range")
    p1, p2 = math.radians(lat1), math.radians(lat2)
    dphi = p2 - p1
    dlmb = math.radians(lon2 - lon1)
    a = math.sin(dphi / 2) ** 2 + math.cos(p1) * math.cos(p2) * math.sin(dlmb / 2) ** 2
    return 2 * EARTH_RADIUS_KM * math.asin(min(1.0, math.sqrt(a)))


def gps_similarity(distance_km: float, near_km: float, far_km: float) -> float:
    if distance_km <= near_km:
        return 1.0
    if distance_km >= far_km:
        return 0.0
    return 1.0 - (distance_km - near_km) / (far_km - near_km)


def _tokens(text: str | None) -> frozenset[str]:
    if not text:
        return frozenset()
    return frozenset(ALIASES.get(t, t) for t in word_tokens(text) if t not in STOPWORDS)


def _same(a: str | None, b: str | None) -> bool | None:
    ta, tb = _tokens(a), _tokens(b)
    if not ta or not tb:
        return None
    return ta == tb


def area_overlap(a: str | None, b: str | None) -> float:
    ta, tb = _tokens(a), _tokens(b)
    if not ta or not tb:
        return 0.0
    return len(ta & tb) / len(ta | tb)


@dataclass
class LocationResult:
    similarity: float | None
    distance_km: float | None = None
    codes: list[str] = field(default_factory=list)


def compare_locations(r: ReportIn, c: ReportIn, settings: Settings) -> LocationResult:
    # 1. Real GPS on both sides -> distance. Missing coords are never treated as (0, 0).
    if r.has_coordinates and c.has_coordinates:
        d = haversine_km(r.latitude, r.longitude, c.latitude, c.longitude)  # type: ignore[arg-type]
        sim = gps_similarity(d, settings.near_km, settings.far_km)
        return LocationResult(round(sim, 4), round(d, 3), ["NEARBY_GPS"] if sim >= 0.8 else [])

    # 2. Otherwise only coarse administrative areas -> weaker signal, no distance claimed.
    has_any_r = any([r.division, r.district, r.upazila_or_location])
    has_any_c = any([c.division, c.district, c.upazila_or_location])
    if not (has_any_r and has_any_c):
        return LocationResult(None, None, ["MISSING_PRECISE_LOCATION"])

    codes = ["MISSING_PRECISE_LOCATION"]
    same_district = _same(r.district, c.district)
    same_division = _same(r.division, c.division)

    if same_district is False:
        return LocationResult(0.15 if same_division else 0.0, None, codes)

    if area_overlap(r.upazila_or_location, c.upazila_or_location) >= 0.5 and same_district is not False:
        return LocationResult(0.70, None, ["SAME_AREA", *codes])

    if same_district:
        return LocationResult(0.40, None, ["SAME_DISTRICT", *codes])

    return LocationResult(0.15 if same_division else 0.0, None, codes)
