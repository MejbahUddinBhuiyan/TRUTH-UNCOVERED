from __future__ import annotations

from app.schemas import ReportIn


def _minutes(t: str) -> int:
    h, m = t.split(":")
    return int(h) * 60 + int(m)


def compare_time(r: ReportIn, c: ReportIn, window_days: int) -> float | None:
    """Incident-date similarity (NOT submission time). None when a date is missing.

    Same day = 1.0. Falls linearly to 0 at `window_days` apart. If both give a time
    on the same day, a gap over 3 hours costs only 10%, because citizens often
    guess times; a rough time never rejects a duplicate.
    """
    if r.incident_date is None or c.incident_date is None:
        return None

    days = abs((r.incident_date - c.incident_date).days)
    score = max(0.0, 1.0 - days / window_days)

    if days == 0 and r.incident_time and c.incident_time:
        if abs(_minutes(r.incident_time) - _minutes(c.incident_time)) > 180:
            score *= 0.9

    return round(score, 4)
