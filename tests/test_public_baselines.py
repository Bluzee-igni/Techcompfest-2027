"""Stage 8 dependency-free baseline tests (popularity + item-kNN CF + rating means).

Definitions (public benchmark only, NOT SkinFit relevance):
- Ranking relevance: held-out interactions with rating >= 4.0.
- Ranking metrics are averaged over warm users (present in train) with >=1 relevant test item;
  cold users/items are counted and reported separately.
- Rating prediction metrics use all held-out ratings. No quality claim about SkinFit is made.
"""

from __future__ import annotations

import pytest

from skinfit_ai.experiments.public_baselines import (
    ItemKNNCF,
    evaluate_ranking,
    popularity_scores,
    rating_prediction_metrics,
)
from skinfit_ai.experiments.public_benchmark import StagedInteraction


def _rec(user: str, item: str, rating: float, ts: int) -> StagedInteraction:
    return StagedInteraction(f"amazon2018:user:{user}", f"amazon2018:item:{item}", rating, ts)


TRAIN = [
    _rec("u1", "A", 5.0, 100),
    _rec("u1", "B", 5.0, 200),
    _rec("u2", "A", 5.0, 100),
    _rec("u2", "B", 4.0, 200),
    _rec("u2", "C", 5.0, 300),
    _rec("u3", "B", 5.0, 100),
    _rec("u3", "C", 5.0, 200),
    _rec("u1", "D", 1.0, 300),  # low rating: not a CF positive
]
TEST = [
    _rec("u1", "C", 5.0, 900),  # relevant for u1
    _rec("u2", "D", 2.0, 900),  # not relevant (rating < 4)
    _rec("u9", "A", 5.0, 900),  # cold user
]


def test_popularity_scores_count_train_interactions() -> None:
    scores = popularity_scores(TRAIN)
    assert scores["amazon2018:item:B"] == 3
    assert scores["amazon2018:item:A"] == 2


def test_ranking_metrics_popularity_vs_itemknn() -> None:
    pop = evaluate_ranking(TRAIN, TEST, lambda user, seen, k: _pop_recommend(user, seen, k))
    knn_model = ItemKNNCF().fit(TRAIN)
    knn = evaluate_ranking(TRAIN, TEST, knn_model.recommend)
    assert pop.eligible_users == 1  # only u1 warm with a relevant test item
    assert pop.cold_users == 1
    assert pop.recall_at[10] == pytest.approx(1.0)
    assert knn.recall_at[10] == pytest.approx(1.0)
    assert knn.ndcg_at[10] > 0.0


def _pop_recommend(user: str, seen: frozenset[str], k: int) -> list[str]:
    scores = popularity_scores(TRAIN)
    ranked = sorted(
        (item for item in scores if item not in seen),
        key=lambda item: (-scores[item], item),
    )
    return ranked[:k]


def test_itemknn_excludes_seen_and_low_ratings() -> None:
    model = ItemKNNCF().fit(TRAIN)
    seen = frozenset({"amazon2018:item:A", "amazon2018:item:B"})
    recs = model.recommend("amazon2018:user:u1", seen, 5)
    assert "amazon2018:item:A" not in recs
    assert recs and recs[0] == "amazon2018:item:C"


def test_rating_prediction_bias_model_beats_global_mean_on_train_like_data() -> None:
    metrics = rating_prediction_metrics(TRAIN, TEST)
    assert metrics["global_mean"]["rmse"] >= 0.0
    assert metrics["bias"]["mae"] <= metrics["global_mean"]["mae"] + 1e-9
    assert metrics["n"] == len(TEST)
