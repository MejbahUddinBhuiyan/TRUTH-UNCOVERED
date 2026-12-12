"""Pydantic contracts. Examples are fictional only."""

from __future__ import annotations

import re
from datetime import date
from typing import Literal

from pydantic import BaseModel, ConfigDict, Field, model_validator

TIME_RE = re.compile(r"^([01]\d|2[0-3]):[0-5]\d$")

ReasonCode = Literal[
    "SIMILAR_DESCRIPTION",
    "SAME_CATEGORY",
    "NEARBY_GPS",
    "SAME_AREA",
    "SAME_DISTRICT",
    "SIMILAR_TIME",
    "MISSING_PRECISE_LOCATION",
    "MISSING_INCIDENT_DATE",
]


class ReportIn(BaseModel):
    model_config = ConfigDict(extra="forbid")

    id: int = Field(ge=1)
    title: str = Field(min_length=1, max_length=300)
    description: str = Field(min_length=1, max_length=10000)
    category: str | None = Field(default=None, max_length=60)
    incident_date: date | None = None
    incident_time: str | None = None
    latitude: float | None = Field(default=None, ge=-90, le=90)
    longitude: float | None = Field(default=None, ge=-180, le=180)
    division: str | None = Field(default=None, max_length=80)
    district: str | None = Field(default=None, max_length=100)
    upazila_or_location: str | None = Field(default=None, max_length=255)

    @model_validator(mode="after")
    def _validate(self) -> ReportIn:
        if (self.latitude is None) != (self.longitude is None):
            raise ValueError("latitude and longitude must be provided together")
        if self.incident_time is not None and not TIME_RE.match(self.incident_time):
            raise ValueError("incident_time must be HH:MM")
        if not self.title.strip() or not self.description.strip():
            raise ValueError("title and description must not be blank")
        return self

    @property
    def has_coordinates(self) -> bool:
        return self.latitude is not None and self.longitude is not None


class DetectRequest(BaseModel):
    model_config = ConfigDict(
        extra="forbid",
        json_schema_extra={
            "examples": [
                {
                    "report": {
                        "id": 101,
                        "title": "Fictional road damage near market",
                        "description": "A large pothole near the fictional central market has caused accidents.",
                        "category": "Hazard",
                        "incident_date": "2026-12-11",
                        "incident_time": "10:30",
                        "latitude": 23.8103,
                        "longitude": 90.4125,
                        "division": "Dhaka",
                        "district": "Dhaka",
                        "upazila_or_location": "Fictional Market Area",
                    },
                    "candidates": [],
                }
            ]
        },
    )

    report: ReportIn
    candidates: list[ReportIn] = Field(max_length=500)


class MatchOut(BaseModel):
    candidate_id: int
    text_similarity: float = Field(ge=0, le=1)
    location_similarity: float | None = Field(default=None, ge=0, le=1)
    distance_km: float | None = Field(default=None, ge=0)
    time_similarity: float | None = Field(default=None, ge=0, le=1)
    overall_similarity: float = Field(ge=0, le=1)
    level: Literal["high", "possible", "low"]
    reason_codes: list[ReasonCode]
    review_recommended: bool


class DetectResponse(BaseModel):
    report_id: int
    model_name: str
    model_version: str
    scoring_version: str
    candidates_compared: int
    processing_ms: float
    matches: list[MatchOut]


class SimilarityRequest(BaseModel):
    model_config = ConfigDict(
        extra="forbid",
        json_schema_extra={
            "examples": [
                {
                    "text_a": "A large pothole near the fictional central market has caused several road accidents.",
                    "text_b": "Vehicles are having accidents because of a damaged road beside the fictional market.",
                }
            ]
        },
    )

    text_a: str = Field(min_length=1, max_length=10000)
    text_b: str = Field(min_length=1, max_length=10000)


class SimilarityResponse(BaseModel):
    cosine: float
    text_similarity: float
    model_name: str
    model_version: str


class HealthResponse(BaseModel):
    status: Literal["ok"]


class ReadyResponse(BaseModel):
    status: Literal["ready", "loading"]
    model_name: str
    model_version: str
    embedder: str
