# Model evaluation

> **No number in this file is invented.** Run `python scripts\evaluate.py --sweep-floor` in `ai-service/`,
> then copy the printed table / `results/eval_model.json` values into the "Results" section below.

## Model
| Item | Value |
|---|---|
| Model | `intfloat/multilingual-e5-small` (Sentence-Transformers, CPU, local) |
| Revision | *paste `MODEL_REVISION` from `python scripts\pin_model.py`* |
| License | *copy from the Hugging Face model card (check before submission)* |
| Languages | multilingual incl. Bengali per the model card; **quality on Bangla and cross-language is exactly what this evaluation measures** |
| Input format | `"query: " + text` on both sides (symmetric task, per model card); mean pooling + L2 normalisation from the model config |
| Long text | split on sentence boundaries into ≤ 1200-char chunks, chunk vectors averaged and re-normalised (nothing discarded) |

## Similarity
`text = clamp((cosine − TEXT_COSINE_FLOOR)/(1 − TEXT_COSINE_FLOOR), 0, 1)`; `overall = 0.70·text + 0.20·location + 0.10·time`
(missing signal ⇒ weights re-normalised, ×0.90 per missing signal). Scores are ranking signals, not probabilities.

## Dataset
`ai-service/data/eval_pairs.jsonl`, built by `scripts/build_dataset.py`: **124 fictional labelled pairs** from 18 fictional
incidents (English + Bangla), kinds: EN-EN / BN-BN / EN-BN duplicates, missing GPS, spelling mistakes + wrong time,
incomplete and long descriptions, similar text at distant locations, different incidents at the same place and day,
same story 95 days later. Label policy: same incident = 1; same kind of problem elsewhere or much later = 0.
Split by incident: **dev** (78 pairs, tune thresholds) / **held-out** (46 pairs, reported numbers).
Because the data is synthetic and templated, results do **not** establish real-world performance.

## Methods compared
1. Keyword baseline (word-set Jaccard) 2. Semantic text only 3. Semantic + location 4. Full hybrid (+ time, missing-data penalty, text gate).
Threshold per method = best F1 on dev; metrics on held-out.

## Results (fill from your run)
| Method | Threshold (dev) | Accuracy | Precision | Recall | F1 | TP | FP | TN | FN |
|---|---|---|---|---|---|---|---|---|---|
| Keyword | | | | | | | | | |
| Semantic | | | | | | | | | |
| Semantic + location | | | | | | | | | |
| Hybrid | | | | | | | | | |

Also record: chosen `TEXT_COSINE_FLOOR`, Precision@K / Recall@K (in the JSON), average latency per pair, the false-positive and
false-negative pair ids (JSON) and what caused them.

## Threshold decision
*State the floor and `POSSIBLE_THRESHOLD`/`HIGH_THRESHOLD` you chose and why (from the table above), then set them in `ai-service/.env`.*

## Limitations (keep)
Synthetic, templated data; small held-out set (46) ⇒ wide uncertainty; Bangla and Bangla↔English accuracy depends on the model and must be read from your results;
place names in free text are matched by tokens (no transliteration beyond a small alias table); repeated incidents at the same
place/date can look like duplicates; missing GPS weakens location evidence; thresholds tuned on fictional data may not transfer.
