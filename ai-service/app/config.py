"""All tunable values live here and come from environment variables / .env."""

from functools import lru_cache

from pydantic import Field, model_validator
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", extra="ignore")

    internal_api_key: str = ""

    embedder: str = "sentence-transformers"  # or "hashing"
    model_name: str = "intfloat/multilingual-e5-small"
    model_revision: str = ""
    model_cache_dir: str = ".cache/models"
    chunk_chars: int = 1200
    max_text_chars: int = 10000

    text_cosine_floor: float = Field(0.70, ge=0.0, lt=1.0)

    weight_text: float = Field(0.70, ge=0)
    weight_location: float = Field(0.20, ge=0)
    weight_time: float = Field(0.10, ge=0)
    missing_signal_penalty: float = Field(0.90, gt=0, le=1)

    high_threshold: float = Field(0.85, ge=0, le=1)
    possible_threshold: float = Field(0.70, ge=0, le=1)
    min_text_for_review: float = Field(0.60, ge=0, le=1)
    return_min_overall: float = Field(0.60, ge=0, le=1)

    max_candidates: int = Field(100, ge=1, le=500)
    max_returned: int = Field(20, ge=1, le=100)

    near_km: float = Field(0.3, ge=0)
    far_km: float = Field(5.0, gt=0)
    date_window_days: int = Field(7, ge=1)
    max_body_bytes: int = 2_000_000

    @model_validator(mode="after")
    def _check(self) -> "Settings":
        if self.weight_text + self.weight_location + self.weight_time <= 0:
            raise ValueError("weights must not all be zero")
        if self.possible_threshold > self.high_threshold:
            raise ValueError("possible_threshold must be <= high_threshold")
        if self.near_km >= self.far_km:
            raise ValueError("near_km must be < far_km")
        return self

    @property
    def model_version_label(self) -> str:
        return self.model_revision or "unpinned"


@lru_cache
def get_settings() -> Settings:
    return Settings()
