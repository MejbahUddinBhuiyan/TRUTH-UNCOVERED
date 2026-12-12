# FastAPI contract (`http://127.0.0.1:8001`, Swagger at `/docs`)

All examples are fictional. `/api/v1/*` needs header `X-Internal-Key: <INTERNAL_API_KEY>`.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/health` | none | Service up (does not mean model loaded) |
| GET | `/ready` | none | 200 `ready` when model loaded, else 503 `loading` |
| POST | `/api/v1/similarity` | key | Compare two texts |
| POST | `/api/v1/duplicates/detect` | key | Rank candidate duplicates |

## POST /api/v1/similarity
Request `{ "text_a": "…", "text_b": "…" }` (1–10000 chars each).
200 `{ "cosine": 0.93, "text_similarity": 0.77, "model_name": "...", "model_version": "..." }`

## POST /api/v1/duplicates/detect
Request
```json
{
  "report": { "id": 101, "title": "Fictional road damage", "description": "A large pothole near a fictional market.",
              "category": "Hazard", "incident_date": "2026-12-11", "incident_time": "10:30",
              "latitude": 23.8103, "longitude": 90.4125, "division": "Dhaka", "district": "Dhaka",
              "upazila_or_location": "Fictional Market Area" },
  "candidates": [ { "id": 85, "...": "same fields as report" } ]
}
```
Validation: `id ≥ 1`; title 1–300; description 1–10000 (not blank); `latitude`/`longitude` in range and **both or neither**;
`incident_time` `HH:MM`; unknown fields rejected; candidates ≤ `MAX_CANDIDATES` (default 100, schema max 500).

200
```json
{ "report_id": 101, "model_name": "intfloat/multilingual-e5-small", "model_version": "<pinned revision>",
  "scoring_version": "hybrid-v1", "candidates_compared": 1, "processing_ms": 21.4,
  "matches": [ { "candidate_id": 85, "text_similarity": 0.91, "location_similarity": 0.85, "distance_km": 0.4,
                 "time_similarity": 0.9, "overall_similarity": 0.89, "level": "high",
                 "reason_codes": ["SIMILAR_DESCRIPTION","SAME_CATEGORY","NEARBY_GPS","SIMILAR_TIME"],
                 "review_recommended": true } ] }
```
`location_similarity`, `distance_km`, `time_similarity` are `null` when data is missing.
Reason codes: `SIMILAR_DESCRIPTION, SAME_CATEGORY, NEARBY_GPS, SAME_AREA, SAME_DISTRICT, SIMILAR_TIME, MISSING_PRECISE_LOCATION, MISSING_INCIDENT_DATE`.
The report itself and repeated candidate ids are ignored.

## Errors
| HTTP | `error` | Meaning |
|---|---|---|
| 401 | `UNAUTHORIZED` | missing/wrong key |
| 413 | `PAYLOAD_TOO_LARGE` / `CANDIDATE_LIMIT_EXCEEDED` | body or batch too large |
| 422 | `VALIDATION_ERROR` | `details:[{loc,msg}]` only, **never echoes input** |
| 500 | `SCORING_ERROR` | NaN/invalid score |
| 503 | `MODEL_NOT_READY` / `MODEL_ERROR` / `SERVICE_NOT_CONFIGURED` | model loading, inference failed, no key configured |

Laravel maps these to safe run codes: `AI_UNAVAILABLE, AI_BAD_RESPONSE, AI_AUTH, AI_REJECTED, UNKNOWN`.
