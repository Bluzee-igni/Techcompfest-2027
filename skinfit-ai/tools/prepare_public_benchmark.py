#!/usr/bin/env python3
"""Stage 8: stage, split, and baseline the Amazon Fashion 2018 public benchmark.

Reads the raw ratings CSV under data/public/amazon2018/raw (gitignored), verifies its
SHA-256 before use, writes the staged subset + audit summary + baseline results as JSON
into data/public/amazon2018/staging/. Deterministic; raw file is never modified.
"""

from __future__ import annotations

import argparse
import json
import time
from pathlib import Path

from skinfit_ai.experiments.public_baselines import (
    DEFAULT_KS,
    RELEVANCE_THRESHOLD,
    ItemKNNCF,
    PopularityBaseline,
    evaluate_ranking,
    rating_prediction_metrics,
)
from skinfit_ai.experiments.public_benchmark import (
    EXPECTED_RATINGS_SHA256,
    stage_ratings_csv,
    temporal_split_public,
    write_subset_csv,
)
from skinfit_ai.experiments.stdlib_manifest import (
    build_stdlib_manifest,
    sha256_file,
    split_manifest_dict,
    write_stdlib_manifest,
)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--raw",
        type=Path,
        default=Path("data/public/amazon2018/raw/AMAZON_FASHION_ratings.csv"),
    )
    parser.add_argument("--out-dir", type=Path, default=Path("data/public/amazon2018/staging"))
    args = parser.parse_args()

    started = time.perf_counter()
    result = stage_ratings_csv(
        args.raw,
        min_user_ratings=5,
        min_item_ratings=2,
        expected_sha256=EXPECTED_RATINGS_SHA256,
    )
    split = temporal_split_public(result.records)
    write_subset_csv(result.records, args.out_dir / "subset_public_benchmark_1.csv")

    popularity = PopularityBaseline(split.train)
    pop_metrics = evaluate_ranking(split.train, split.test, popularity.recommend)
    knn = ItemKNNCF().fit(split.train)
    knn_metrics = evaluate_ranking(split.train, split.test, knn.recommend)
    rating_metrics = rating_prediction_metrics(split.train, split.test)

    payload = {
        "staging_summary": result.summary,
        "split": split.stats,
        "popularity_ranking": {
            "eligible_users": pop_metrics.eligible_users,
            "cold_users": pop_metrics.cold_users,
            "users_with_any_test": pop_metrics.users_with_any_test,
            "recall_at": pop_metrics.recall_at,
            "ndcg_at": pop_metrics.ndcg_at,
        },
        "itemknn_ranking": {
            "eligible_users": knn_metrics.eligible_users,
            "cold_users": knn_metrics.cold_users,
            "users_with_any_test": knn_metrics.users_with_any_test,
            "recall_at": knn_metrics.recall_at,
            "ndcg_at": knn_metrics.ndcg_at,
        },
        "rating_prediction_test": rating_metrics,
        "elapsed_seconds": round(time.perf_counter() - started, 3),
    }
    out_path = args.out_dir / "benchmark_summary.json"
    out_path.parent.mkdir(parents=True, exist_ok=True)
    out_path.write_text(json.dumps(payload, indent=2, sort_keys=True) + "\n", encoding="utf-8")

    # F-06: every stdlib algorithm run emits an immutable manifest (LensKit layout,
    # sha256 of the actual staged subset file). Metrics are the measured payload above.
    subset_sha = sha256_file(args.out_dir / "subset_public_benchmark_1.csv")
    common: dict[str, object] = {
        "raw_sha256": EXPECTED_RATINGS_SHA256,
        "subset_sha256": subset_sha,
        "row_count": int(result.summary["subset_rows"]),  # type: ignore[arg-type]
        "user_count": int(result.summary["subset_users"]),  # type: ignore[arg-type]
        "item_count": int(result.summary["subset_items"]),  # type: ignore[arg-type]
        "preprocessing": {
            "deduplication": "exact-duplicate (4 fields)",
            "filtering": "one-pass users>=5 and items>=2 after dedupe",
            "parameters": {"min_user_ratings": 5, "min_item_ratings": 2},
        },
        "split": split_manifest_dict(
            t1=split.t1,
            t2=split.t2,
            train_count=len(split.train),
            validation_count=len(split.valid),
            test_count=len(split.test),
        ),
    }
    runs_root = args.out_dir.parent / "runs"
    for algorithm, parameters, metrics in (
        (
            "popularity",
            {"k_values": list(DEFAULT_KS), "positive_threshold": RELEVANCE_THRESHOLD},
            payload["popularity_ranking"],
        ),
        (
            "itemknn",
            {"k_values": list(DEFAULT_KS), "relevance_threshold": RELEVANCE_THRESHOLD},
            payload["itemknn_ranking"],
        ),
        (
            "rating-prediction",
            {"predictors": "global-mean and shrunk-bias clipped [1,5]"},
            payload["rating_prediction_test"],
        ),
    ):
        manifest = build_stdlib_manifest(
            algorithm=algorithm,
            parameters=parameters,  # type: ignore[arg-type]
            metrics=dict(metrics),  # type: ignore[arg-type]
            **common,  # type: ignore[arg-type]
        )
        print(f"manifest: {write_stdlib_manifest(manifest, runs_root)}")
    print(json.dumps(payload, indent=2, sort_keys=True))


if __name__ == "__main__":
    main()
