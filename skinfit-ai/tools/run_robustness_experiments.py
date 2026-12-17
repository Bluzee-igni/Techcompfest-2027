#!/usr/bin/env python3
"""Stage 8.15 robustness experiments (stdlib only, main environment).

One factor at a time: cohort threshold (min user ratings 3 / 5 / 10) with fixed split
fractions and fixed metrics, plus coverage / popularity concentration / rating drift
descriptors on the primary cohort. Writes JSON to the gitignored staging directory.
"""

from __future__ import annotations

import json
import sys
from collections import Counter
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "src"))

from skinfit_ai.experiments.public_baselines import (  # noqa: E402
    ItemKNNCF,
    PopularityBaseline,
    evaluate_ranking,
)
from skinfit_ai.experiments.public_benchmark import (  # noqa: E402
    EXPECTED_RATINGS_SHA256,
    stage_ratings_csv,
    temporal_split_public,
)
from skinfit_ai.experiments.stdlib_manifest import (  # noqa: E402
    build_stdlib_manifest,
    sha256_subset_records,
    split_manifest_dict,
    write_stdlib_manifest,
)

RAW = Path("data/public/amazon2018/raw/AMAZON_FASHION_ratings.csv")
OUT = Path("data/public/amazon2018/staging/robustness_summary.json")


def main() -> None:
    results: dict[str, object] = {}
    for min_user_ratings in (3, 5, 10):
        staged = stage_ratings_csv(
            RAW,
            min_user_ratings=min_user_ratings,
            min_item_ratings=2,
            expected_sha256=EXPECTED_RATINGS_SHA256,
        )
        split = temporal_split_public(staged.records)
        pop = PopularityBaseline(split.train)
        pop_metrics = evaluate_ranking(split.train, split.test, pop.recommend)
        knn = ItemKNNCF().fit(split.train)
        knn_metrics = evaluate_ranking(split.train, split.test, knn.recommend)
        results[f"min_user_{min_user_ratings}"] = {
            "subset_rows": staged.summary["subset_rows"],
            "subset_users": staged.summary["subset_users"],
            "subset_items": staged.summary["subset_items"],
            "split": split.stats,
            "popularity_recall_at_10": pop_metrics.recall_at[10],
            "itemknn_recall_at_10": knn_metrics.recall_at[10],
            "itemknn_ndcg_at_10": knn_metrics.ndcg_at[10],
            "eligible_users": knn_metrics.eligible_users,
            "cold_users": knn_metrics.cold_users,
        }
        print(f"min_user={min_user_ratings}: {results[f'min_user_{min_user_ratings}']}")

        # F-06: immutable manifest per cohort x algorithm (subset staged in memory;
        # subset hash is over the canonical subset CSV bytes). Actual measured metrics.
        cohort_common = {
            "raw_sha256": EXPECTED_RATINGS_SHA256,
            "subset_sha256": sha256_subset_records(staged.records),
            "row_count": int(staged.summary["subset_rows"]),  # type: ignore[arg-type]
            "user_count": int(staged.summary["subset_users"]),  # type: ignore[arg-type]
            "item_count": int(staged.summary["subset_items"]),  # type: ignore[arg-type]
            "preprocessing": {
                "deduplication": "exact-duplicate (4 fields)",
                "filtering": "one-pass users>=N and items>=2 after dedupe",
                "parameters": {
                    "min_user_ratings": min_user_ratings,
                    "min_item_ratings": 2,
                    "cohort_factor": "min_user_ratings",
                },
            },
            "split": split_manifest_dict(
                t1=split.t1,
                t2=split.t2,
                train_count=len(split.train),
                validation_count=len(split.valid),
                test_count=len(split.test),
            ),
        }
        runs_root = OUT.parent.parent / "runs"
        for algorithm, parameters, metrics in (
            (
                "popularity",
                {"cohort_min_user_ratings": min_user_ratings, "k_values": [10]},
                {"recall_at_10": pop_metrics.recall_at[10]},
            ),
            (
                "itemknn",
                {
                    "cohort_min_user_ratings": min_user_ratings,
                    "k_values": [10],
                    "relevance_threshold": 4.0,
                },
                {
                    "recall_at_10": knn_metrics.recall_at[10],
                    "ndcg_at_10": knn_metrics.ndcg_at[10],
                    "eligible_users": knn_metrics.eligible_users,
                    "cold_users": knn_metrics.cold_users,
                },
            ),
        ):
            manifest = build_stdlib_manifest(
                algorithm=algorithm,
                parameters=parameters,
                metrics=metrics,
                **cohort_common,  # type: ignore[arg-type]
            )
            print(f"manifest: {write_stdlib_manifest(manifest, runs_root)}")

    # Popularity concentration + rating drift on primary cohort (min_user=5).
    staged = stage_ratings_csv(
        RAW, min_user_ratings=5, min_item_ratings=2, expected_sha256=EXPECTED_RATINGS_SHA256
    )
    split = temporal_split_public(staged.records)
    item_counts = Counter(r.item_id for r in split.train)
    total_train = len(split.train)
    top100_share = sum(c for _, c in item_counts.most_common(100)) / total_train
    top1000_share = sum(c for _, c in item_counts.most_common(1000)) / total_train

    def mean_rating(records: object) -> float:
        values = [r.rating_original for r in records]  # type: ignore[attr-defined]
        return sum(values) / len(values)

    results["primary_cohort_descriptors"] = {
        "top100_item_share_of_train": top100_share,
        "top1000_item_share_of_train": top1000_share,
        "train_mean_rating": mean_rating(split.train),
        "valid_mean_rating": mean_rating(split.valid),
        "test_mean_rating": mean_rating(split.test),
        "cold_item_share_of_test_rows": (
            sum(1 for r in split.test if r.item_id not in {t.item_id for t in split.train})
            / len(split.test)
        ),
    }
    print("descriptors:", results["primary_cohort_descriptors"])
    OUT.write_text(json.dumps(results, indent=2, sort_keys=True) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
