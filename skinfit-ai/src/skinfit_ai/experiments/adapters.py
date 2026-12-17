"""RecBole / LensKit adapters (data-format layer only — no model, no training).

Neither library is installed in this repository's environment (checked at
Stage 4 foundation time), and no dependency was added for them. These pure
adapters emit the row formats both ecosystems consume, so a future
experiment can call a real library without changing the interaction schema:

- RecBole atomic file: header ``user_id:token item_id:token rating:float
  timestamp:float`` (tab-separated), positives only by default.
- LensKit: ``{user, item, rating}`` rows (pandas conversion is the caller's
  job once LensKit is an approved dependency).

Unknown-label records are excluded from both adapters by default: they are
not positive evidence. Including negatives in RecBole rows is opt-in.
"""

from __future__ import annotations

from collections.abc import Iterable

from skinfit_ai.experiments.interactions import InteractionRecord, dedupe_interactions

RECBOLE_INTER_HEADER = "user_id:token\titem_id:token\trating:float\ttimestamp:float"

# Template only: no model is selected. Providing a model name is a later,
# separately-approved experiment decision (see docs protocol in chat report).
RECBOLE_CONFIG_TEMPLATE: dict[str, object] = {
    "dataset": "<CHOOSE_AFTER_INTERACTION_DATA_EXISTS>",
    "model": None,
    "eval_setting": "RO_RS, full",
    "split": {"strategy": "temporal", "note": "use temporal_split cutoffs, not random"},
    "metrics": ["ndcg", "recall"],
    "valid_metric": "ndcg@10",
    "note": "Template only — not runnable until a model and real interaction data exist.",
}

LENSKIT_EVAL_PROTOCOL: dict[str, object] = {
    "input": "rows of {user, item, rating} (positive interactions)",
    "split": "temporal (same cutoffs as RecBole path)",
    "metrics_without_ground_truth": ["coverage", "constraint_violation_rate"],
    "metrics_with_labels": ["ndcg_at_k", "recall_at_k"],
    "note": "Do not compute quality metrics without relevance labels.",
}


def _effective_rating(record: InteractionRecord) -> float:
    """Binary implicit-feedback rating derived from the label only.

    Source ``rating`` values (e.g. legacy stars) are deliberately NOT exported:
    the experiment contract is binary implicit feedback (positive=1.0,
    negative=0.0). Unknown-label records never reach the adapters.
    """
    return 1.0 if record.label == "positive" else 0.0


def _select(
    records: Iterable[InteractionRecord], *, include_negative: bool
) -> list[InteractionRecord]:
    selected: list[InteractionRecord] = []
    for record in dedupe_interactions(list(records)):
        if record.label == "positive" or include_negative and record.label == "negative":
            selected.append(record)
    return selected


def to_recbole_rows(
    records: Iterable[InteractionRecord], *, include_negative: bool = False
) -> list[dict[str, object]]:
    """RecBole atomic-file rows (token user/item, float rating, epoch timestamp)."""
    return [
        {
            "user_id": r.user_id,
            "item_id": r.item_id,
            "rating": _effective_rating(r),
            "timestamp": float(r.timestamp.timestamp()),
        }
        for r in _select(records, include_negative=include_negative)
    ]


def render_recbole_inter(
    records: Iterable[InteractionRecord], *, include_negative: bool = False
) -> str:
    """Render the ``.inter`` file content (header + TSV rows, stable order)."""
    rows = to_recbole_rows(records, include_negative=include_negative)
    lines = [RECBOLE_INTER_HEADER]
    for row in rows:
        lines.append(f"{row['user_id']}\t{row['item_id']}\t{row['rating']}\t{row['timestamp']}")
    return "\n".join(lines) + "\n"


def to_lenskit_rows(
    records: Iterable[InteractionRecord], *, include_negative: bool = False
) -> list[dict[str, object]]:
    """LensKit-style rows: ``{user, item, rating}`` (DataFrame conversion is caller's)."""
    return [
        {"user": r.user_id, "item": r.item_id, "rating": _effective_rating(r)}
        for r in _select(records, include_negative=include_negative)
    ]
