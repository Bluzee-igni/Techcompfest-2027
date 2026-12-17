"""Dependency-free baselines for the public benchmark (Stage 8, no RecBole/LensKit).

Ranking relevance is a *benchmark convention*: held-out interactions with
rating >= 4.0. It is not human relevance ground truth and not skin-comfort evidence.
Rating-prediction metrics use the held-out original ratings directly.
"""

from __future__ import annotations

import math
from collections import defaultdict
from collections.abc import Callable
from dataclasses import dataclass

from skinfit_ai.experiments.public_benchmark import StagedInteraction

RELEVANCE_THRESHOLD = 4.0
DEFAULT_KS = (5, 10, 20)

RecommendFn = Callable[[str, frozenset[str], int], list[str]]


@dataclass(frozen=True, slots=True)
class RankingMetrics:
    eligible_users: int
    cold_users: int
    users_with_any_test: int
    recall_at: dict[int, float]
    ndcg_at: dict[int, float]
    ks: tuple[int, ...]


def popularity_scores(train: tuple[StagedInteraction, ...]) -> dict[str, int]:
    """Item interaction counts in the training split only."""
    scores: dict[str, int] = defaultdict(int)
    for record in train:
        scores[record.item_id] += 1
    return dict(scores)


class PopularityBaseline:
    """Recommend most-counted training items, excluding ones the user already rated."""

    def __init__(self, train: tuple[StagedInteraction, ...]) -> None:
        self._scores = popularity_scores(train)
        self._ranked = sorted(self._scores, key=lambda item: (-self._scores[item], item))

    def recommend(self, user_id: str, seen: frozenset[str], k: int) -> list[str]:
        return [item for item in self._ranked if item not in seen][:k]


class ItemKNNCF:
    """Item-item cosine CF over positive training interactions (rating >= threshold)."""

    def __init__(self, *, relevance_threshold: float = RELEVANCE_THRESHOLD) -> None:
        self._threshold = relevance_threshold
        self._user_positives: dict[str, frozenset[str]] = {}
        self._neighbors: dict[str, dict[str, float]] = {}
        self._item_popularity: dict[str, int] = {}

    def fit(self, train: tuple[StagedInteraction, ...]) -> ItemKNNCF:
        positives: dict[str, set[str]] = defaultdict(set)
        popularity: dict[str, int] = defaultdict(int)
        for record in train:
            popularity[record.item_id] += 1
            if record.rating_original >= self._threshold:
                positives[record.user_id].add(record.item_id)
        self._item_popularity = dict(popularity)
        self._user_positives = {u: frozenset(items) for u, items in positives.items()}

        cooccurrence: dict[str, dict[str, int]] = defaultdict(lambda: defaultdict(int))
        for items in positives.values():
            ordered = sorted(items)
            for i, left in enumerate(ordered):
                for right in ordered[i + 1 :]:
                    cooccurrence[left][right] += 1
                    cooccurrence[right][left] += 1
        norms = {item: math.sqrt(count) for item, count in popularity.items()}
        neighbors: dict[str, dict[str, float]] = {}
        for item, others in cooccurrence.items():
            denom_item = norms.get(item, 0.0)
            if denom_item == 0.0:
                continue
            neighbors[item] = {
                other: count / (denom_item * norms[other])
                for other, count in others.items()
                if norms.get(other, 0.0) > 0.0
            }
        self._neighbors = neighbors
        return self

    def recommend(self, user_id: str, seen: frozenset[str], k: int) -> list[str]:
        seeds = self._user_positives.get(user_id, frozenset())
        scores: dict[str, float] = defaultdict(float)
        for seed in seeds:
            for candidate, similarity in self._neighbors.get(seed, {}).items():
                if candidate not in seen and candidate not in seeds:
                    scores[candidate] += similarity
        ranked = sorted(scores.items(), key=lambda kv: (-kv[1], kv[0]))
        return [item for item, _ in ranked[:k]]


def _dcg(relevances: list[int]) -> float:
    return sum(rel / math.log2(index + 2) for index, rel in enumerate(relevances) if rel)


def evaluate_ranking(
    train: tuple[StagedInteraction, ...],
    test: tuple[StagedInteraction, ...],
    recommend: RecommendFn,
    *,
    ks: tuple[int, ...] = DEFAULT_KS,
    relevance_threshold: float = RELEVANCE_THRESHOLD,
) -> RankingMetrics:
    """Top-K ranking metrics over warm users with >=1 relevant held-out item."""
    train_users = {r.user_id for r in train}
    seen_by_user: dict[str, set[str]] = defaultdict(set)
    for record in train:
        seen_by_user[record.user_id].add(record.item_id)
    relevant_by_user: dict[str, set[str]] = defaultdict(set)
    test_users: set[str] = set()
    for record in test:
        test_users.add(record.user_id)
        if record.rating_original >= relevance_threshold:
            relevant_by_user[record.user_id].add(record.item_id)

    recall_sums: dict[int, float] = {k: 0.0 for k in ks}
    ndcg_sums: dict[int, float] = {k: 0.0 for k in ks}
    eligible = 0
    max_k = max(ks)
    for user_id in sorted(relevant_by_user):
        relevant = relevant_by_user[user_id]
        if user_id not in train_users:
            continue
        eligible += 1
        recommendations = recommend(user_id, frozenset(seen_by_user[user_id]), max_k)
        rel_vector = [1 if item in relevant else 0 for item in recommendations]
        for k in ks:
            hits = sum(rel_vector[:k])
            recall_sums[k] += hits / len(relevant)
            ideal = _dcg([1] * min(k, len(relevant)))
            ndcg_sums[k] += (_dcg(rel_vector[:k]) / ideal) if ideal > 0 else 0.0
    cold_users = len([u for u in test_users if u not in train_users])
    denom = eligible if eligible else 1
    return RankingMetrics(
        eligible_users=eligible,
        cold_users=cold_users,
        users_with_any_test=len(test_users),
        recall_at={k: recall_sums[k] / denom for k in ks},
        ndcg_at={k: ndcg_sums[k] / denom for k in ks},
        ks=ks,
    )


def rating_prediction_metrics(
    train: tuple[StagedInteraction, ...],
    test: tuple[StagedInteraction, ...],
) -> dict[str, object]:
    """MAE/RMSE for global-mean and shrunk-bias rating predictors on held-out ratings."""
    if not train or not test:
        raise ValueError("rating_prediction_metrics requires non-empty train and test")
    global_mean = sum(r.rating_original for r in train) / len(train)
    user_sum: dict[str, float] = defaultdict(float)
    user_n: dict[str, int] = defaultdict(int)
    item_sum: dict[str, float] = defaultdict(float)
    item_n: dict[str, int] = defaultdict(int)
    for record in train:
        user_sum[record.user_id] += record.rating_original
        user_n[record.user_id] += 1
        item_sum[record.item_id] += record.rating_original
        item_n[record.item_id] += 1

    def bias_predict(record: StagedInteraction) -> float:
        user_mean = (
            user_sum[record.user_id] / user_n[record.user_id]
            if record.user_id in user_n
            else global_mean
        )
        item_mean = (
            item_sum[record.item_id] / item_n[record.item_id]
            if record.item_id in item_n
            else global_mean
        )
        return min(
            5.0, max(1.0, global_mean + (user_mean - global_mean) + (item_mean - global_mean))
        )

    def score(predict: Callable[[StagedInteraction], float]) -> dict[str, float]:
        abs_errors = [abs(predict(r) - r.rating_original) for r in test]
        squared = [(predict(r) - r.rating_original) ** 2 for r in test]
        return {
            "mae": sum(abs_errors) / len(abs_errors),
            "rmse": math.sqrt(sum(squared) / len(squared)),
        }

    return {
        "n": len(test),
        "global_mean_value": global_mean,
        "global_mean": score(lambda r: global_mean),
        "bias": score(bias_predict),
    }
