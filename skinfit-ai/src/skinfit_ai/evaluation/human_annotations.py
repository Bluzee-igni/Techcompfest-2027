#!/usr/bin/env python3
"""
Post-Annotation Human Relevance Evaluation Script (Skin-Aware Fashion Assistant).

CATATAN OPERASIONAL:
- JANGAN dijalankan sebelum Penilai A dan Penilai B menyelesaikan anotasi penuh
  pada file blinded masing-masing (`169` baris x `2` penilai, tanpa skor kosong).
- Skrip ini TIDAK membuat anotasi sintetis dan TIDAK melakukan unblinding
  apabila file masukan belum terisi lengkap atau masih memiliki konflik >= 2 poin
  yang belum direkonsiliasi.

Fungsi:
1. Validasi integritas & pemisahan definisi (`hard_constraint_pass` vs `relevance_score`).
2. Hitung Weighted Cohen's Kappa (quadratic & linear) dan agreement rate.
3. Deteksi konflik skor (`|score_A - score_B| >= 2` atau beda `hard_constraint_pass`)
   serta ekspor `human_annotation_adjudication_queue.csv`.
4. Gabungkan skor konsensus pasca-adjudikasi ke template asli via `(scenario_id, product_id)`
   ke file keluaran terpisah (`human_relevance_annotation_filled.csv`).
5. Hitung Precision@3 dan NDCG@3 per metode rekomendasi (`1_RuleBaseline`,
   `2_ContentBased`, `3_SemanticLSA`, `4_Hybrid_70_30`).
"""

from __future__ import annotations

import argparse
from decimal import Decimal, ROUND_HALF_UP
import math
import re
import sys
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.metrics import cohen_kappa_score

DEFAULT_RESULTS_DIR = Path(__file__).resolve().parents[3] / "notebooks" / "results"
VALID_SCORES = {0, 1, 2, 3}
VALID_BOOL_TRUE = {"true", "1", "yes", "ya", "pass"}
VALID_BOOL_FALSE = {"false", "0", "no", "tidak", "fail"}


def parse_bool_flag(val: object, row_ref: str) -> bool:
    """Parse explicit boolean string for `hard_constraint_pass`."""
    norm = str(val).strip().lower()
    if norm in VALID_BOOL_TRUE:
        return True
    if norm in VALID_BOOL_FALSE:
        return False
    raise ValueError(
        f"Nilai `hard_constraint_pass` tidak valid atau kosong pada {row_ref}: {val!r}. "
        "Harus TRUE atau FALSE."
    )


def parse_score(val: object, row_ref: str) -> int:
    """Parse integer relevance score in {0, 1, 2, 3}."""
    s = str(val).strip()
    if s == "":
        raise ValueError(f"`relevance_score` masih kosong pada {row_ref}.")
    try:
        iv = int(float(s))
    except ValueError as exc:
        raise ValueError(f"`relevance_score` bukan angka bulat pada {row_ref}: {val!r}") from exc
    if iv not in VALID_SCORES or float(s) != iv:
        raise ValueError(f"`relevance_score` harus 0, 1, 2, atau 3 pada {row_ref}: {val!r}")
    return iv


def validate_annotator_df(df: pd.DataFrame, label: str) -> pd.DataFrame:
    """Validate completeness, allowed domains, and hard_constraint vs relevance consistency."""
    required = [
        "blind_item_id",
        "scenario_id",
        "product_id",
        "hard_constraint_pass",
        "relevance_score",
        "reason_for_judgment",
    ]
    missing_cols = [c for c in required if c not in df.columns]
    if missing_cols:
        raise ValueError(f"[{label}] Kolom wajib tidak ditemukan: {missing_cols}")

    if "recommendation_method" in df.columns or "ranking_position" in df.columns:
        raise ValueError(f"[{label}] File blinded tidak boleh memuat kolom unblinded.")

    if df.duplicated(subset=["scenario_id", "product_id"]).any():
        raise ValueError(f"[{label}] Ditemukan duplikasi pasangan (scenario_id, product_id).")

    parsed_hc = []
    parsed_sc = []
    for idx, row in df.iterrows():
        ref = f"{label} baris {idx + 2} ({row['blind_item_id']})"
        hc = parse_bool_flag(row["hard_constraint_pass"], ref)
        sc = parse_score(row["relevance_score"], ref)
        reason = str(row["reason_for_judgment"]).strip()
        if reason == "":
            raise ValueError(f"`reason_for_judgment` wajib diisi pada {ref}.")
        if (not hc) and sc > 0:
            raise ValueError(
                f"Inkonsistensi definisi pada {ref}: `hard_constraint_pass=FALSE` "
                f"tidak boleh memiliki `relevance_score={sc}` (wajib 0)."
            )
        parsed_hc.append(hc)
        parsed_sc.append(sc)

    out = df.copy()
    out["_hc_pass"] = parsed_hc
    out["_score"] = parsed_sc
    return out


def dcg_at_k(rels: list[float], k: int = 3) -> float:
    """Compute Discounted Cumulative Gain at K using standard exponential gain."""
    total = 0.0
    for rank, rel in enumerate(rels[:k], start=1):
        total += ((2.0 ** float(rel)) - 1.0) / math.log2(rank + 1.0)
    return total


def ndcg_at_k(rels: list[float], ideal_pool: list[float], k: int = 3) -> float:
    """Compute Normalized DCG@K relative to sorted ideal relevance within the scenario candidate pool."""
    ideal = sorted(ideal_pool, reverse=True)
    idcg = dcg_at_k(ideal, k=k)
    if idcg <= 0.0:
        return 0.0
    return dcg_at_k(rels, k=k) / idcg


def main() -> int:
    parser = argparse.ArgumentParser(description="Evaluasi Anotasi Relevansi Manusia (Tahap Pasca-Anotasi).")
    parser.add_argument("--annotator-a", type=Path, default=DEFAULT_RESULTS_DIR / "human_relevance_annotation_annotator_A.csv")
    parser.add_argument("--annotator-b", type=Path, default=DEFAULT_RESULTS_DIR / "human_relevance_annotation_annotator_B.csv")
    parser.add_argument("--template", type=Path, default=DEFAULT_RESULTS_DIR / "human_relevance_annotation_template.csv")
    parser.add_argument("--adjudicated", type=Path, default=None, help="CSV hasil rekonsiliasi konflik >= 2 poin (opsional).")
    parser.add_argument("--tie-rule", choices=["conservative_min", "mean_round"], default="conservative_min",
                        help="Aturan konsensus untuk selisih ringan == 1 poin (default: conservative_min).")
    parser.add_argument("--out-dir", type=Path, default=DEFAULT_RESULTS_DIR)
    args = parser.parse_args()

    df_a_raw = pd.read_csv(args.annotator_a, keep_default_na=False)
    df_b_raw = pd.read_csv(args.annotator_b, keep_default_na=False)
    df_a = validate_annotator_df(df_a_raw, "Annotator_A")
    df_b = validate_annotator_df(df_b_raw, "Annotator_B")

    if len(df_a) != len(df_b) or not df_a[["scenario_id", "product_id"]].equals(df_b[["scenario_id", "product_id"]]):
        raise ValueError("Urutan atau daftar (scenario_id, product_id) antara Penilai A dan B tidak identik.")

    # 1. Hitung Reliabilitas Antar-Penilai (Weighted Cohen's Kappa)
    scores_a = df_a["_score"].to_numpy()
    scores_b = df_b["_score"].to_numpy()
    hc_a = df_a["_hc_pass"].to_numpy()
    hc_b = df_b["_hc_pass"].to_numpy()

    kappa_quad = float(cohen_kappa_score(scores_a, scores_b, labels=[0, 1, 2, 3], weights="quadratic"))
    kappa_lin = float(cohen_kappa_score(scores_a, scores_b, labels=[0, 1, 2, 3], weights="linear"))
    exact_agree = float(np.mean(scores_a == scores_b))
    within_1 = float(np.mean(np.abs(scores_a - scores_b) <= 1))
    hc_agree = float(np.mean(hc_a == hc_b))

    print("=== 1. Reliabilitas Antar-Penilai (N = {:,}) ===".format(len(df_a)))
    print(f"  - Weighted Cohen's Kappa (quadratic) : {kappa_quad:.4f}")
    print(f"  - Weighted Cohen's Kappa (linear)    : {kappa_lin:.4f}")
    print(f"  - Exact Agreement (skor 0-3)         : {exact_agree * 100:.1f}%")
    print(f"  - Agreement within +/-1 poin         : {within_1 * 100:.1f}%")
    print(f"  - Hard Constraint Pass Agreement     : {hc_agree * 100:.1f}%")

    # 2. Deteksi Konflik >= 2 poin atau Ketidaksepakatan Hard Constraint
    merged = df_a[["blind_item_id", "scenario_id", "product_id", "product_name", "source_dataset"]].copy()
    merged["hc_pass_A"] = df_a["_hc_pass"]
    merged["hc_pass_B"] = df_b["_hc_pass"]
    merged["score_A"] = df_a["_score"]
    merged["score_B"] = df_b["_score"]
    merged["abs_diff"] = (merged["score_A"] - merged["score_B"]).abs()
    merged["reason_A"] = df_a["reason_for_judgment"]
    merged["reason_B"] = df_b["reason_for_judgment"]
    merged["needs_adjudication"] = (merged["abs_diff"] >= 2) | (merged["hc_pass_A"] != merged["hc_pass_B"])

    args.out_dir.mkdir(parents=True, exist_ok=True)
    conflicts = merged[merged["needs_adjudication"]].copy()
    adj_queue_path = args.out_dir / "human_annotation_adjudication_queue.csv"
    if not conflicts.empty:
        conflicts["consensus_hc_pass"] = ""
        conflicts["consensus_score"] = ""
        conflicts["adjudication_notes"] = ""
        conflicts.to_csv(adj_queue_path, index=False)
        print(f"\n[PERHATIAN] Ditemukan {len(conflicts)} konflik (>= 2 poin atau beda hard_constraint_pass).")
        print(f"Antrean rekonsiliasi diekspor ke: {adj_queue_path}")

    # Terapkan hasil adjudikasi bila tersedia; jika masih ada konflik tanpa file adjudikasi, hentikan sebelum unblinding
    adj_map: dict[tuple[str, str], tuple[bool, int, str]] = {}
    if args.adjudicated is not None:
        df_adj = pd.read_csv(args.adjudicated, keep_default_na=False)
        adj_required = ["scenario_id", "product_id", "consensus_hc_pass", "consensus_score"]
        adj_missing = [c for c in adj_required if c not in df_adj.columns]
        if adj_missing:
            raise ValueError(f"[Adjudicated] Kolom wajib tidak ditemukan: {adj_missing}")
        if df_adj.duplicated(subset=["scenario_id", "product_id"]).any():
            raise ValueError("[Adjudicated] Ditemukan duplikasi pasangan (scenario_id, product_id).")
        for idx, row in df_adj.iterrows():
            ref = f"Adjudicated baris {idx + 2} ({row['scenario_id']}, {row['product_id']})"
            hc_c = parse_bool_flag(row["consensus_hc_pass"], ref)
            sc_c = parse_score(row["consensus_score"], ref)
            if (not hc_c) and sc_c > 0:
                raise ValueError(f"Inkonsistensi pada {ref}: consensus_hc_pass=FALSE wajib consensus_score=0.")
            adj_map[(row["scenario_id"], row["product_id"])] = (hc_c, sc_c, str(row.get("adjudication_notes", "")).strip())

    unresolved = [
        (r["scenario_id"], r["product_id"])
        for _, r in conflicts.iterrows()
        if (r["scenario_id"], r["product_id"]) not in adj_map
    ]
    if unresolved:
        print(
            f"\n[DIHENTIKAN] Masih ada {len(unresolved)} konflik belum direkonsiliasi. "
            "Selesaikan kolom `consensus_hc_pass` dan `consensus_score` lalu jalankan kembali dengan `--adjudicated`.",
            file=sys.stderr,
        )
        return 2

    # 3. Bentuk Skor Konsensus & Pisahkan Penyebab Skor 0
    cons_hc, cons_sc, cons_src = [], [], []
    for _, r in merged.iterrows():
        key = (r["scenario_id"], r["product_id"])
        if key in adj_map:
            hc_f, sc_f, _ = adj_map[key]
            cons_src.append("adjudicated")
        else:
            hc_f = bool(r["hc_pass_A"] and r["hc_pass_B"])
            if not hc_f:
                sc_f = 0
            elif args.tie_rule == "conservative_min":
                sc_f = int(min(r["score_A"], r["score_B"]))
            else:
                avg_dec = (Decimal(int(r["score_A"])) + Decimal(int(r["score_B"]))) / Decimal(2)
                sc_f = int(avg_dec.quantize(Decimal("1"), rounding=ROUND_HALF_UP))
            cons_src.append("agreement_or_minor_diff")
        cons_hc.append(hc_f)
        cons_sc.append(sc_f)

    merged["consensus_hc_pass"] = cons_hc
    merged["consensus_score"] = cons_sc
    merged["consensus_source"] = cons_src
    merged["zero_category"] = [
        ("zero_hard_constraint_fail" if (not hc) else ("zero_preference_irrelevant" if sc == 0 else "non_zero"))
        for hc, sc in zip(cons_hc, cons_sc)
    ]

    # 4. Unblinding: Gabungkan ke template asli berdasarkan (scenario_id, product_id)
    df_tpl = pd.read_csv(args.template, keep_default_na=False)
    cons_lookup = merged.set_index(["scenario_id", "product_id"])
    tpl_keys = set(zip(df_tpl["scenario_id"], df_tpl["product_id"]))
    missing_keys = tpl_keys - set(cons_lookup.index)
    if missing_keys:
        raise ValueError(
            f"Terdapat {len(missing_keys)} pasangan (scenario_id, product_id) di template yang tidak ditemukan di file blinded: "
            f"{sorted(missing_keys)[:5]}"
        )

    filled = df_tpl.copy()
    filled["hard_constraint_pass"] = [cons_lookup.loc[(r["scenario_id"], r["product_id"]), "consensus_hc_pass"] for _, r in filled.iterrows()]
    filled["relevance_score"] = [int(cons_lookup.loc[(r["scenario_id"], r["product_id"]), "consensus_score"]) for _, r in filled.iterrows()]
    filled["zero_category"] = [cons_lookup.loc[(r["scenario_id"], r["product_id"]), "zero_category"] for _, r in filled.iterrows()]
    filled["reason_for_judgment"] = [
        f"[A:{cons_lookup.loc[(r['scenario_id'], r['product_id']), 'score_A']}|B:{cons_lookup.loc[(r['scenario_id'], r['product_id']), 'score_B']}] "
        f"{cons_lookup.loc[(r['scenario_id'], r['product_id']), 'reason_A']} || {cons_lookup.loc[(r['scenario_id'], r['product_id']), 'reason_B']}"
        for _, r in filled.iterrows()
    ]
    filled_path = args.out_dir / "human_relevance_annotation_filled.csv"
    filled.to_csv(filled_path, index=False)

    # Parse ranking outfit & item dari `ranking_position` (outfit_{r}_item_{i})
    outfit_ranks, item_idxs = [], []
    for rp in filled["ranking_position"]:
        m = re.match(r"outfit_(\d+)_item_(\d+)", str(rp))
        if not m:
            raise ValueError(f"Format `ranking_position` tidak dikenali: {rp!r}")
        outfit_ranks.append(int(m.group(1)))
        item_idxs.append(int(m.group(2)))
    filled["outfit_rank"] = outfit_ranks
    filled["item_idx"] = item_idxs

    # 5. Hitung Precision@3 & NDCG@3 per Metode (Outfit-Level min/mean & Item-Level)
    ideal_by_sc = filled.groupby("scenario_id").apply(
        lambda g: g.drop_duplicates("product_id")["relevance_score"].astype(float).tolist(),
        include_groups=False,
    ).to_dict()

    method_rows = []
    for method, m_grp in filled.groupby("recommendation_method"):
        p3_outfit_min, p3_outfit_mean, ndcg3_outfit_mean = [], [], []
        p3_item, ndcg3_item = [], []
        zero_hc_cnt = int((m_grp["zero_category"] == "zero_hard_constraint_fail").sum())
        zero_pref_cnt = int((m_grp["zero_category"] == "zero_preference_irrelevant").sum())

        for sc_id, sc_grp in m_grp.groupby("scenario_id"):
            # Agregasi level outfit (peringkat 1..3)
            out_scores_min, out_scores_mean = [], []
            for o_rank in sorted(sc_grp["outfit_rank"].unique())[:3]:
                items_sc = sc_grp[sc_grp["outfit_rank"] == o_rank]["relevance_score"].astype(float).tolist()
                out_scores_min.append(min(items_sc))
                out_scores_mean.append(float(np.mean(items_sc)))

            if out_scores_min:
                p3_outfit_min.append(sum(1 for v in out_scores_min if v >= 2.0) / 3.0)
                p3_outfit_mean.append(sum(1 for v in out_scores_mean if v >= 2.0) / 3.0)
                # Ideal outfit proxy dari pool skenario
                ndcg3_outfit_mean.append(ndcg_at_k(out_scores_mean, ideal_by_sc[sc_id], k=3))

            # Level item unik berurut berdasarkan kemunculan ranking outfit
            ordered_unique_items = sc_grp.sort_values(["outfit_rank", "item_idx"]).drop_duplicates("product_id")["relevance_score"].astype(float).tolist()
            top3_items = ordered_unique_items[:3]
            if top3_items:
                p3_item.append(sum(1 for v in top3_items if v >= 2.0) / 3.0)
                ndcg3_item.append(ndcg_at_k(top3_items, ideal_by_sc[sc_id], k=3))

        method_rows.append({
            "recommendation_method": method,
            "total_evaluated_slots": len(m_grp),
            "zero_hard_constraint_fail": zero_hc_cnt,
            "zero_preference_irrelevant": zero_pref_cnt,
            "precision_at_3_outfit_failclosed": round(float(np.mean(p3_outfit_min)), 4),
            "precision_at_3_outfit_mean": round(float(np.mean(p3_outfit_mean)), 4),
            "ndcg_at_3_outfit_mean": round(float(np.mean(ndcg3_outfit_mean)), 4),
            "precision_at_3_item": round(float(np.mean(p3_item)), 4),
            "ndcg_at_3_item": round(float(np.mean(ndcg3_item)), 4),
        })

    df_metrics = pd.DataFrame(method_rows).sort_values("recommendation_method")
    metrics_path = args.out_dir / "human_relevance_metrics_by_method.csv"
    df_metrics.to_csv(metrics_path, index=False)

    print("\n=== 2. Hasil Evaluasi Manusia (Precision@3 & NDCG@3 pasca-Unblinding) ===")
    print(df_metrics.to_string(index=False))
    print(f"\nFile terisi tersimpan ke : {filled_path}")
    print(f"Ringkasan metrik tersimpan: {metrics_path}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
