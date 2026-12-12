"""Evaluate 4 approaches on the FICTIONAL labelled pairs. Prints real numbers; invents nothing.

  python scripts/evaluate.py                       # real model (needs .env / internet once)
  python scripts/evaluate.py --embedder hashing    # SMOKE TEST ONLY (word overlap, not AI quality)
  python scripts/evaluate.py --sweep-floor         # also try several TEXT_COSINE_FLOOR values

Method: choose each approach's threshold on the DEV split (best F1), then report
metrics on the HELD-OUT split. Splits are by underlying incident (no leakage).
"""

import argparse
import json
import sys
import time
from datetime import UTC, datetime
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from app.config import Settings  # noqa: E402
from app.schemas import ReportIn  # noqa: E402
from app.services.duplicate_detector import DuplicateDetector  # noqa: E402
from app.services.embedding import HashingEmbedder, SentenceTransformerEmbedder  # noqa: E402
from app.services.text_similarity import TextSimilarityService  # noqa: E402
from app.services.text_utils import word_tokens  # noqa: E402


def load(path):
    return [json.loads(line) for line in Path(path).read_text(encoding="utf-8").splitlines() if line.strip()]


def keyword_score(a, b):
    ta = set(word_tokens(a["title"] + " " + a["description"]))
    tb = set(word_tokens(b["title"] + " " + b["description"]))
    return len(ta & tb) / len(ta | tb) if ta | tb else 0.0


def confusion(scores, labels, thr):
    tp = fp = tn = fn = 0
    for s, y in zip(scores, labels, strict=True):
        pred = s >= thr
        tp += pred and y == 1
        fp += pred and y == 0
        tn += (not pred) and y == 0
        fn += (not pred) and y == 1
    return tp, fp, tn, fn


def metrics(tp, fp, tn, fn):
    n = tp + fp + tn + fn
    p = tp / (tp + fp) if tp + fp else 0.0
    r = tp / (tp + fn) if tp + fn else 0.0
    f1 = 2 * p * r / (p + r) if p + r else 0.0
    return {"accuracy": (tp + tn) / n if n else 0.0, "precision": p, "recall": r, "f1": f1,
            "confusion": {"tp": tp, "fp": fp, "tn": tn, "fn": fn}}


def best_threshold(scores, labels):
    best = (-1.0, 0.5)
    for k in range(1, 100):
        thr = k / 100
        f1 = metrics(*confusion(scores, labels, thr))["f1"]
        if f1 >= best[0]:
            best = (f1, thr)  # ties -> higher (stricter) threshold
    return best[1]


def ranked_at_k(scores, labels, k):
    order = sorted(range(len(scores)), key=lambda i: -scores[i])[:k]
    hits = sum(labels[i] for i in order)
    total_pos = sum(labels)
    return {"k": k, "precision_at_k": hits / k if k else 0.0, "recall_at_k": hits / total_pos if total_pos else 0.0}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--embedder", choices=["st", "hashing"], default="st")
    ap.add_argument("--data", default=str(ROOT / "data" / "eval_pairs.jsonl"))
    ap.add_argument("--out", default="")
    ap.add_argument("--floor", type=float, default=None)
    ap.add_argument("--sweep-floor", action="store_true")
    args = ap.parse_args()

    base = Settings(internal_api_key="eval", return_min_overall=0.0, max_returned=100)
    if args.floor is not None:
        base = base.model_copy(update={"text_cosine_floor": args.floor})
    emb = HashingEmbedder() if args.embedder == "hashing" else SentenceTransformerEmbedder(base.model_name, base.model_revision, base.model_cache_dir)
    pairs = load(args.data)

    floors = [0.0, 0.6, 0.65, 0.7, 0.75, 0.8] if args.sweep_floor else [base.text_cosine_floor]
    report = {"generated_at": datetime.now(UTC).isoformat(timespec="seconds"), "embedder": emb.name, "model_version": emb.version,
              "pairs_total": len(pairs), "smoke_test_only": args.embedder == "hashing", "runs": []}

    for floor in floors:
        s = base.model_copy(update={"text_cosine_floor": floor})
        det = DuplicateDetector(TextSimilarityService(emb, s), s)
        rows = []
        t0 = time.perf_counter()
        for p in pairs:
            m = det.detect(ReportIn(**p["a"]), [ReportIn(**p["b"])]).matches[0]
            text, loc, _tim, overall = m.text_similarity, m.location_similarity, m.time_similarity, m.overall_similarity
            semloc = (0.7 * text + 0.2 * loc) / 0.9 if loc is not None else text
            hybrid = overall if m.review_recommended or overall < s.possible_threshold else min(overall, s.possible_threshold - 0.0001)
            rows.append({"pair_id": p["pair_id"], "split": p["split"], "kind": p["kind"], "label": p["label"],
                         "keyword": keyword_score(p["a"], p["b"]), "semantic": text, "semantic_location": semloc, "hybrid": hybrid})
        latency_ms = (time.perf_counter() - t0) * 1000 / len(pairs)

        result = {"text_cosine_floor": floor, "avg_latency_ms_per_pair": round(latency_ms, 2), "methods": {}}
        for method in ("keyword", "semantic", "semantic_location", "hybrid"):
            dev = [r for r in rows if r["split"] == "dev"]
            held = [r for r in rows if r["split"] == "heldout"]
            thr = best_threshold([r[method] for r in dev], [r["label"] for r in dev])
            hs, hl = [r[method] for r in held], [r["label"] for r in held]
            m = metrics(*confusion(hs, hl, thr))
            m.update({"threshold_from_dev": thr, "dev_f1": metrics(*confusion([r[method] for r in dev], [r["label"] for r in dev], thr))["f1"],
                      "heldout_pairs": len(held),
                      "ranked": [ranked_at_k(hs, hl, k) for k in (5, 10, sum(hl))],
                      "false_positives": [r["pair_id"] for r in held if r[method] >= thr and r["label"] == 0],
                      "false_negatives": [r["pair_id"] for r in held if r[method] < thr and r["label"] == 1]})
            result["methods"][method] = m
        report["runs"].append(result)

    out = Path(args.out) if args.out else ROOT.parent / "docs" / "duplicate-detector" / "results" / f"eval_{'hashing_smoke' if args.embedder == 'hashing' else 'model'}.json"
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(json.dumps(report, indent=2, ensure_ascii=False), encoding="utf-8")

    print(f"embedder={emb.name} version={emb.version} pairs={len(pairs)} {'(SMOKE TEST - not AI quality)' if args.embedder == 'hashing' else ''}")
    for run in report["runs"]:
        print(f"\nTEXT_COSINE_FLOOR={run['text_cosine_floor']}  avg latency/pair={run['avg_latency_ms_per_pair']} ms")
        print(f"{'method':20} {'thr':>5} {'acc':>6} {'prec':>6} {'rec':>6} {'f1':>6}  TP FP TN FN")
        for name, m in run["methods"].items():
            c = m["confusion"]
            print(f"{name:20} {m['threshold_from_dev']:5.2f} {m['accuracy']:6.3f} {m['precision']:6.3f} {m['recall']:6.3f} {m['f1']:6.3f}  {c['tp']:2} {c['fp']:2} {c['tn']:2} {c['fn']:2}")
    print(f"\nsaved {out}")


if __name__ == "__main__":
    main()
