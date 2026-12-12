from __future__ import annotations

import math

from app.config import Settings
from app.errors import ScoringError


def combine(text: float, location: float | None, time: float | None, s: Settings) -> float:
    """Hybrid overall similarity.

    Full data:   overall = 0.70*text + 0.20*location + 0.10*time   (weights configurable)
    Missing data: remaining weights are re-normalised, then the result is multiplied by
    MISSING_SIGNAL_PENALTY once per missing signal, so missing information LOWERS
    certainty instead of counting as a perfect match.
    """
    parts = [(s.weight_text, text)]
    missing = 0
    for weight, value in ((s.weight_location, location), (s.weight_time, time)):
        if value is None:
            missing += 1
        else:
            parts.append((weight, value))

    total_weight = sum(w for w, _ in parts)
    if total_weight <= 0:
        raise ScoringError("no usable weights")

    base = sum(w * v for w, v in parts) / total_weight
    overall = base * (s.missing_signal_penalty ** missing)

    if math.isnan(overall) or math.isinf(overall):
        raise ScoringError("invalid overall score")
    return max(0.0, min(1.0, overall))


def level_for(overall: float, s: Settings) -> str:
    """Lower bound inclusive: >= high -> 'high'; >= possible -> 'possible'; else 'low'."""
    if overall >= s.high_threshold:
        return "high"
    if overall >= s.possible_threshold:
        return "possible"
    return "low"
