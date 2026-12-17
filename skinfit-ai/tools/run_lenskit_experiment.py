#!/usr/bin/env python3
"""Stage 8.13: LensKit experiments on the staged Amazon Fashion public benchmark.

Run ONLY with the isolated LensKit venv (.venvs/lenskit-experiment), never the main
project environment. Each algorithm run writes an immutable manifest + results JSON
under data/public/amazon2018/runs/<experiment_id>/ (gitignored).
"""

from __future__ import annotations

import argparse
import importlib.metadata as md
import sys
import time
import tracemalloc
from datetime import datetime, UTC
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "src"))

import numpy as np  # noqa: E402
import pandas as pd  # noqa: E402

from skinfit_ai.experiments.manifest import build_manifest, write_manifest  # noqa: E402
from skinfit_ai.experiments.public_baselines import evaluate_ranking  # noqa: E402
from skinfit_ai.experiments.public_benchmark import (  # noqa: E402
    EXPECTED_RATINGS_SHA256,
    read_staged_csv,
    temporal_split_public,
    validate_staged_records,
    verify_sha256,
)

DATA_DIR = Path("data/public/amazon2018")
LIMITATIONS = [
    "Amazon ratings are product ratings, not skin-comfort ground truth.",
    "Ranking relevance = held-out rating >= 4.0 (public benchmark convention).",
    "Metrics cover warm users only; cold-start cohorts reported separately.",
]


def _versions() -> dict[str, str]:
    versions: dict[str, str] = {}
    for name in ("lenskit", "numpy", "pandas", "scipy", "torch", "pyarrow", "pydantic"):
        try:
            versions[name] = md.version(name)
        except md.PackageNotFoundError:
            versions[name] = "absent"
    return versions


def _topk_from_scores(
    item_ids: list[str], scores: np.ndarray, seen: frozenset[str], k: int
) -> list[str]:
    pairs = [
        (item, float(score))
        for item, score in zip(item_ids, scores, strict=True)
        if item not in seen and np.isfinite(score)
    ]
    pairs.sort(key=lambda kv: (-kv[1], kv[0]))
    return [item for item, _ in pairs[:k]]


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--algorithms",
        default="popularity,itemknn,userknn,bias",
        help="comma-separated subset of popularity,itemknn,userknn,bias",
    )
    args = parser.parse_args()
    requested = [a.strip() for a in args.algorithms.split(",") if a.strip()]

    import lenskit
    from lenskit.basic import BiasScorer, PopScorer
    from lenskit.data import ItemList, RecQuery, from_interactions_df
    from lenskit.knn import ItemKNNConfig, ItemKNNScorer, UserKNNConfig, UserKNNScorer

    raw_path = DATA_DIR / "raw" / "AMAZON_FASHION_ratings.csv"
    subset_path = DATA_DIR / "staging" / "subset_public_benchmark_1.csv"
    if not verify_sha256(raw_path, EXPECTED_RATINGS_SHA256):
        raise SystemExit("raw dataset SHA-256 mismatch; refusing to run")
    subset_sha = _sha256(subset_path)

    records = read_staged_csv(subset_path)
    validate_staged_records(records)
    split = temporal_split_public(records)
    train_df = pd.DataFrame(
        {
            "user_id": [r.user_id for r in split.train],
            "item_id": [r.item_id for r in split.train],
            "rating": [r.rating_original for r in split.train],
            "timestamp": [r.timestamp_epoch_seconds for r in split.train],
        }
    )
    # LensKit datasets forbid repeated (user, item) interactions in one relationship
    # class. Adapter policy (documented, deterministic): keep the most recent rating
    # per (user, item) pair after temporal sorting. Counted and recorded per run.
    train_df = train_df.sort_values("timestamp", kind="stable")
    before_pairs = len(train_df)
    train_df = train_df.drop_duplicates(subset=["user_id", "item_id"], keep="last")
    repeated_pairs_collapsed = before_pairs - len(train_df)
    dataset = from_interactions_df(train_df)
    all_items_list = ItemList(dataset.items)
    all_item_ids = [str(i) for i in all_items_list.ids()]

    def history_query(user_id: str) -> RecQuery:
        return RecQuery(user_id=user_id, history_items=dataset.user_row(user_id))

    versions = _versions()
    for algo in requested:
        run_started = time.perf_counter()
        tracemalloc.start()
        metrics: dict[str, object] = {}
        parameters: dict[str, object] = {}
        error: str | None = None
        try:
            if algo == "popularity":
                scorer = PopScorer()
                scorer.train(dataset)
                scored = scorer(all_items_list)
                pop_scores = np.asarray(scored.scores(), dtype=float)
                parameters = {"score": "count (LensKit PopConfig default)"}

                def recommend(
                    user_id: str,
                    seen: frozenset[str],
                    k: int,
                    _scores: object = pop_scores,
                    _ids: list[str] = all_item_ids,
                ) -> list[str]:
                    return _topk_from_scores(_ids, _scores, seen, k)  # type: ignore[arg-type]

                result = evaluate_ranking(split.train, split.test, recommend)
                metrics = _ranking_metrics_dict(result)
            elif algo == "itemknn":
                config = ItemKNNConfig(max_nbrs=20)
                scorer = ItemKNNScorer(config)
                scorer.train(dataset)
                parameters = {"max_nbrs": 20, "feedback": "explicit"}

                def recommend(
                    user_id: str,
                    seen: frozenset[str],
                    k: int,
                    _scorer: object = scorer,
                ) -> list[str]:
                    scored = _scorer(history_query(user_id), all_items_list)  # type: ignore[operator]
                    return _topk_from_scores(
                        all_item_ids, np.asarray(scored.scores(), dtype=float), seen, k
                    )

                result = evaluate_ranking(split.train, split.test, recommend)
                metrics = _ranking_metrics_dict(result)
            elif algo == "userknn":
                config = UserKNNConfig(max_nbrs=20)
                scorer = UserKNNScorer(config)
                scorer.train(dataset)
                parameters = {"max_nbrs": 20, "feedback": "explicit"}

                def recommend(
                    user_id: str,
                    seen: frozenset[str],
                    k: int,
                    _scorer: object = scorer,
                ) -> list[str]:
                    scored = _scorer(history_query(user_id), all_items_list)  # type: ignore[operator]
                    return _topk_from_scores(
                        all_item_ids, np.asarray(scored.scores(), dtype=float), seen, k
                    )

                result = evaluate_ranking(split.train, split.test, recommend)
                metrics = _ranking_metrics_dict(result)
            elif algo == "bias":
                scorer = BiasScorer()
                scorer.train(dataset)
                parameters = {"lenskit_bias_default": True}
                metrics = {"rating_prediction": _bias_metrics(scorer, split, RecQuery, ItemList)}
            else:
                raise ValueError(f"unknown algorithm {algo!r}")
        except Exception as exc:  # recorded honestly in the manifest, run continues
            error = f"{type(exc).__name__}: {exc}"
            metrics = {"error": error}
        _, peak = tracemalloc.get_traced_memory()
        tracemalloc.stop()
        elapsed = time.perf_counter() - run_started

        stamp = datetime.now(UTC).strftime("%Y%m%dT%H%M%SZ")
        experiment_id = f"lenskit-{algo}-{stamp}"
        manifest = build_manifest(
            experiment_id=experiment_id,
            algorithm=f"lenskit-{algo}",
            parameters=parameters,
            raw_sha256=EXPECTED_RATINGS_SHA256,
            subset_sha256=subset_sha,
            row_count=len(records),
            user_count=len({r.user_id for r in records}),
            item_count=len({r.item_id for r in records}),
            preprocessing={
                "deduplication": "exact-duplicate (4 fields)",
                "filtering": "one-pass users>=5 and items>=2 after dedupe",
                "parameters": {
                    "min_user_ratings": 5,
                    "min_item_ratings": 2,
                    "lenskit_adapter": "keep most recent rating per (user,item) pair",
                    "lenskit_repeated_pairs_collapsed": repeated_pairs_collapsed,
                },
            },
            split={
                "strategy": "temporal",
                "t1": split.t1,
                "t2": split.t2,
                "train_count": len(split.train),
                "validation_count": len(split.valid),
                "test_count": len(split.test),
            },
            metrics=metrics,
            limitations=LIMITATIONS + ([f"run failed: {error}"] if error else []),
            python_version=f"{sys.version_info.major}.{sys.version_info.minor}.{sys.version_info.micro}",
            framework_version=f"lenskit {lenskit.__version__}",
            dependency_versions=versions,
        )
        run_dir = DATA_DIR / "runs" / experiment_id
        write_manifest(manifest, run_dir / "manifest.json")
        results = {
            "algorithm": algo,
            "elapsed_seconds": round(elapsed, 3),
            "peak_traced_kib": round(peak / 1024, 1),
            "error": error,
            "metrics": metrics,
        }
        (run_dir / "results.json").write_text(
            __import__("json").dumps(results, indent=2, sort_keys=True) + "\n", encoding="utf-8"
        )
        print(f"{experiment_id}: elapsed={elapsed:.1f}s peak_kib={peak / 1024:.0f} error={error}")
        print(f"  metrics={metrics}")


def _sha256(path: Path) -> str:
    import hashlib

    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1 << 20), b""):
            digest.update(chunk)
    return digest.hexdigest()


def _ranking_metrics_dict(result: object) -> dict[str, object]:
    return {
        "eligible_users": result.eligible_users,  # type: ignore[attr-defined]
        "cold_users": result.cold_users,  # type: ignore[attr-defined]
        "users_with_any_test": result.users_with_any_test,  # type: ignore[attr-defined]
        "recall_at": result.recall_at,  # type: ignore[attr-defined]
        "ndcg_at": result.ndcg_at,  # type: ignore[attr-defined]
        "positive_threshold": 4.0,
        "candidate_universe": "train items only; seen items excluded per user",
    }


def _bias_metrics(
    scorer: object, split: object, rec_query: type, item_list: type
) -> dict[str, float]:
    from collections import defaultdict

    by_user: dict[str, list[object]] = defaultdict(list)
    for record in split.test:  # type: ignore[attr-defined]
        by_user[record.user_id].append(record)
    abs_sum = 0.0
    sq_sum = 0.0
    n = 0
    for user_id, user_records in by_user.items():
        unique_items = sorted({r.item_id for r in user_records})
        items = item_list(unique_items)
        scored = scorer(rec_query(user_id=user_id), items)  # type: ignore[operator]
        prediction_by_item = {
            item: float(pred) for item, pred in zip(unique_items, scored.scores(), strict=True)
        }
        for record in user_records:
            prediction = prediction_by_item[record.item_id]
            err = float(prediction) - record.rating_original
            abs_sum += abs(err)
            sq_sum += err * err
            n += 1
    return {"mae": abs_sum / n, "rmse": float(np.sqrt(sq_sum / n)), "n": float(n)}


if __name__ == "__main__":
    main()
