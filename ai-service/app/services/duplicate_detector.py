from __future__ import annotations

import time

from app.config import Settings
from app.errors import TooManyCandidates
from app.schemas import DetectResponse, MatchOut, ReportIn
from app.services.location_similarity import compare_locations
from app.services.scoring import combine, level_for
from app.services.text_similarity import TextSimilarityService
from app.services.text_utils import build_text
from app.services.time_similarity import compare_time

SCORING_VERSION = "hybrid-v1"


class DuplicateDetector:
    def __init__(self, text_service: TextSimilarityService, settings: Settings):
        self.text = text_service
        self.s = settings

    def detect(self, report: ReportIn, candidates: list[ReportIn]) -> DetectResponse:
        started = time.perf_counter()

        if len(candidates) > self.s.max_candidates:
            raise TooManyCandidates("too many candidates")

        unique: dict[int, ReportIn] = {}
        for cand in candidates:
            if cand.id == report.id or cand.id in unique:
                continue  # self-match and repeated ids are ignored
            unique[cand.id] = cand
        ordered = list(unique.values())

        matches: list[MatchOut] = []
        if ordered:
            texts = [build_text(report.title, report.description)] + [
                build_text(c.title, c.description) for c in ordered
            ]
            vectors = self.text.embed_texts(texts)  # one batch for everything

            for cand, vec in zip(ordered, vectors[1:], strict=True):
                matches.append(self._score(report, cand, vectors[0], vec))

        matches = [m for m in matches if m.overall_similarity >= self.s.return_min_overall]
        matches.sort(key=lambda m: (-m.overall_similarity, -m.text_similarity, m.candidate_id))
        matches = matches[: self.s.max_returned]

        return DetectResponse(
            report_id=report.id,
            model_name=self.text.embedder.name,
            model_version=self.text.embedder.version,
            scoring_version=SCORING_VERSION,
            candidates_compared=len(ordered),
            processing_ms=round((time.perf_counter() - started) * 1000, 2),
            matches=matches,
        )

    def _score(self, report: ReportIn, cand: ReportIn, v_report, v_cand) -> MatchOut:
        cosine = self.text.cosine(v_report, v_cand)
        text_sim = round(self.text.to_similarity(cosine), 4)
        loc = compare_locations(report, cand, self.s)
        time_sim = compare_time(report, cand, self.s.date_window_days)
        overall = round(combine(text_sim, loc.similarity, time_sim, self.s), 4)

        codes: list[str] = []
        if text_sim >= self.s.min_text_for_review:
            codes.append("SIMILAR_DESCRIPTION")
        if report.category and cand.category and report.category.casefold() == cand.category.casefold():
            codes.append("SAME_CATEGORY")
        codes.extend(loc.codes)
        if time_sim is None:
            codes.append("MISSING_INCIDENT_DATE")
        elif time_sim >= 0.8:
            codes.append("SIMILAR_TIME")

        # A duplicate suggestion needs enough TEXT similarity. Nearby GPS alone never qualifies.
        recommended = overall >= self.s.possible_threshold and text_sim >= self.s.min_text_for_review

        return MatchOut(
            candidate_id=cand.id,
            text_similarity=text_sim,
            location_similarity=loc.similarity,
            distance_km=loc.distance_km,
            time_similarity=time_sim,
            overall_similarity=overall,
            level=level_for(overall, self.s),
            reason_codes=codes,  # type: ignore[arg-type]
            review_recommended=recommended,
        )
