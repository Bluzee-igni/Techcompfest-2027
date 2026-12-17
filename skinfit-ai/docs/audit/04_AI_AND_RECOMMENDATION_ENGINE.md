# 04 — AI and Recommendation Engine

**Tujuan:** Menjelaskan secara rinci engine ranking, inferensi preferensi, lapisan eksperimen, dan bukti evaluasi yang benar-benar tersedia.  
**Sumber utama:** `src/skinfit_ai/ranking/`, `src/skinfit_ai/features/`, `src/skinfit_ai/experiments/`, `src/skinfit_ai/evaluation/`, `tools/`, `data/public/amazon2018/`.

---

## 1. Ringkasan Komponen AI

| Komponen | Jenis | Status | Dipakai runtime |
|---|---|---|---|
| Taksonomi material | Knowledge base deterministik | IMPLEMENTED | Ya |
| Rule-Based V2 ranking | Heuristik deterministik | IMPLEMENTED | Ya |
| Preference inference | Heuristik statistik | IMPLEMENTED | Ya (via `/profile/infer`) |
| Inferred buckets → ranking | Soft adjustment | EXPERIMENTAL | Tidak di wire HTTP |
| Offline evaluation | Harness eksperimen | IMPLEMENTED | Tidak |
| Public benchmark (Amazon/LensKit) | Baseline eksperimen | IMPLEMENTED | Tidak |
| Human relevance evaluation | Skrip evaluasi | PARTIALLY IMPLEMENTED | Tidak (label kosong) |

---

## 2. Rule-Based V2 Ranking

### 2.1 Konstanta

| Konstanta | Nilai | Bukti |
|---|---:|---|
| `BASE_SCORE` | 0.5 | `src/skinfit_ai/ranking/rule_based.py:47` |
| `PREFERRED_BOOST` | 0.30 | `src/skinfit_ai/ranking/rule_based.py:48` |
| `UNKNOWN_PENALTY` | 0.20 | `src/skinfit_ai/ranking/rule_based.py:49` |
| `INFERRED_ADJUSTMENT` | ±0.10 | `src/skinfit_ai/ranking/rule_based.py:50` |

Bobot kontak (mirror konfigurasi Laravel `contact_weights`):

```text
likely_direct   1.00
possible_direct 0.75
unknown         0.50
unlikely_direct 0.25
```

Bukti: `src/skinfit_ai/ranking/rule_based.py:52-58`.

### 2.2 Formula skor

```text
total = base
      + preferred_contribution
      + inferred_contribution
      − unknown_penalty

preferred_contribution = PREFERRED_BOOST
                       × contact_factor
                       × composition_factor

total = clamp(total, 0.0, 1.0)
total = round(total, 10)
```

Bukti: `ScoreBreakdown.total` di `src/skinfit_ai/ranking/rule_based.py:63-77`, perhitungan boost di `:146-180`.

- `contact_factor` = bobot kontak tertinggi di antara baris material yang cocok; hanya diterapkan bila minimal satu baris memiliki `contact_likelihood` (`:154-166`).
- `composition_factor` = porsi persentase material yang cocok terhadap total persentase; hanya bila **semua** baris memiliki `percentage`. Jika total >100%, boost kembali penuh dan reason `composition_invalid_ignored`; jika total ≤0, boost penuh (`:231-240`).
- Material yang tidak dikenal **tidak pernah** dihitung sebagai match (`src/skinfit_ai/features/material_features.py:1-10`).

### 2.3 Hard exclusion

Jika kandidat memiliki term yang beririsan dengan `avoided_terms`, kandidat **dibuang dari hasil** sebelum scoring (`src/skinfit_ai/ranking/rule_based.py:100-103`).

Konsekuensi: output `ranked` selalu subset dari `inline_candidates`; kandidat yang di-avoid tidak muncul sama sekali (bukan skor 0). Ini juga berarti Laravel perlu memahami bahwa absennya produk bisa berarti hard exclusion.

Catatan: avoided term yang tidak ter-resolve di taksonomi tidak menghasilkan exclusion. Perilaku ini aman dari false positive, tetapi dapat disalahartikan sebagai “preferensi tidak dipatuhi”.

### 2.4 Reason codes

| Reason code | Makna | Bukti |
|---|---|---|
| `preferred_material_match` | Ada material yang cocok dengan preferensi | `rule_based.py:169-180` |
| `contact_weighted_match` | Boost diskalakan bobot kontak | `rule_based.py:158-166` |
| `composition_weighted_match` | Boost diskalakan porsi komposisi | `rule_based.py:236-239` |
| `composition_invalid_ignored` | Total persentase >100, boost penuh | `rule_based.py:229-231` |
| `inferred_preference_match` | Bucket inferensi positif diterapkan | `rule_based.py:185-195` |
| `inferred_preference_avoid` | Bucket inferensi negatif diterapkan | `rule_based.py:195-203` |
| `missing_material_data` | Kandidat tidak punya data material | `rule_based.py:205-207` |
| `material_unknown` | Semua material tidak ter-resolve, penalti 0.20 | `rule_based.py:208-211` |
| `partial_material_unknown` | Sebagian material tidak ter-resolve | `rule_based.py:212-214` |

### 2.5 Urutan dan determinisme

- Sort: `score` menurun, lalu `product_id` menaik (`src/skinfit_ai/ranking/rule_based.py:116`).
- `rank` dimulai dari 1.
- Response menyertakan `algorithm="rule-based-v2"`, `algorithm_version="1.0.0"`, `taxonomy_version` (`src/skinfit_ai/ranking/rule_based.py:116-122`).

### 2.6 Inferensi di level engine

`rank()` menerima parameter opsional `inferred` dan `context_weather` (`src/skinfit_ai/ranking/rule_based.py:83-91`), tetapi:

- Route `/api/v1/rank` **tidak** meneruskan parameter ini (schema `RankRequest` tidak memiliki field inferred/context).
- Bucket hanya berlaku bila `activity_bucket == "any"` dan weather cocok atau `any` (`:190-194`).
- Bucket negatif tidak boleh menimpa preferensi eksplisit positif, dan sebaliknya (`:195-203`).
- Docstring menyatakan HTTP route tidak mengirim input ini, sehingga perilaku produksi tidak berubah (`src/skinfit_ai/ranking/rule_based.py:16-24`).

**Kesimpulan:** kemampuan inferred-ranking ada di library tetapi **belum aktif di jalur HTTP**.

---

## 3. Preference Inference

### 3.1 Sumber dan bentuk bukti

- Input: peta `ContextKey → EvidenceCounts` (`positive`, `negative`, `consecutive_negative`, `last_interacted_at`).
- `ContextKey = (attribute_type, attribute_value, weather_bucket, activity_bucket)`.
- Bukti diagregasi oleh Laravel; Python **tidak** menerima histori mentah pada kontrak HTTP (`src/skinfit_ai/experiments/inference_contract.py:1-8`).

### 3.2 Ambang dan tier

| Parameter | Nilai awal |
|---|---:|
| `PROPOSED_MIN_EVIDENCE` | 5 |
| `PROPOSED_CONFLICT_MIN` | 3 |
| `PROPOSED_DOMINANCE_RATIO` | 0.8 |
| `PROPOSED_RECENCY_DAYS` | 90 |

Bukti: `src/skinfit_ai/ranking/preference_inference.py:18-21`.

Urutan klasifikasi (`classify_evidence`, `:55-73`):

1. **conflicting** bila `positive >= 3` dan `negative >= 3`.
2. **stale** bila `last_interacted_at` kosong, lebih tua dari 90 hari, atau di masa depan.
3. **insufficient** bila total < 5.
4. **strong_positive** bila rasio positif ≥ 0.8.
5. **strong_negative** bila rasio negatif ≥ 0.8.
6. Selain itu **weak**.

Hanya `strong_positive`/`strong_negative` yang menghasilkan bucket (`:76-119`). Hasil diurutkan deterministik berdasarkan `(attribute_type, attribute_value, weather_bucket, activity_bucket)`.

Ambang bersifat **PROPOSED**, bukan hasil kalibrasi dengan data nyata. Docstring menyebutnya sebagai titik awal kalibrasi (`preference_inference.py:3-7`).

### 3.3 Kontrak `inference-1`

| Elemen | Nilai |
|---|---|
| `CONTRACT_VERSION` | `inference-1` |
| `ALGORITHM_VERSION` | `preference-inference-1` |
| `MAX_EVIDENCE_ROWS` | 1000 |

Bukti: `src/skinfit_ai/experiments/inference_contract.py:34-36`.

Validasi penting (`:82-139`):

- `contract_version` wajib dan harus `inference-1`.
- `user_ref` wajib.
- `evidence_cutoff` harus timezone-aware; `last_evidence_at` tidak boleh melewati cutoff.
- Count tidak boleh `bool`/`float`.
- Key bukti duplikat ditolak.
- Scope `partial` wajib punya `scoped_keys`; bukti di luar scope ditolak.
- Scope `full_profile` tidak boleh membawa `scoped_keys`.

### 3.4 Precedence eksplisit dan outcome

`infer_from_contract` (`:190-330`):

- Rasio **diturunkan** di Python dari count (tidak dikirim pemanggil).
- Preferensi eksplisit diterapkan terakhir:
  - bucket negatif pada term yang eksplisit disukai → disupresi;
  - bucket positif pada term yang eksplisit dihindari → disupresi.
- `evaluations` memberi satu outcome per evidence key: `emitted`, `conflicting`, `stale`, `insufficient`, `weak`, atau `suppressed_by_explicit`.

Ini penting untuk rekonsiliasi Laravel: outcome per key memungkinkan Laravel memahami mengapa suatu bucket tidak muncul.

---

## 4. Lapisan Eksperimen

| Modul | Fungsi | Status |
|---|---|---|
| `experiments/interactions.py` | Skema `evidence-export-1`, validasi/dedupe/temporal split interaksi | IMPLEMENTED |
| `experiments/adapters.py` | Ekspor ke RecBole/LensKit | IMPLEMENTED |
| `experiments/offline_evaluation.py` | Shadow comparison, distribusi inferred, `SOFT_INFERRED_BOOST = 0.10` | IMPLEMENTED |
| `experiments/public_baselines.py` | Popularity, ItemKNN, metrik ranking & rating | IMPLEMENTED |
| `experiments/public_benchmark.py` | Staging Amazon 2018, split temporal, verifikasi SHA-256 | IMPLEMENTED |
| `experiments/manifest.py` | Validasi manifest eksperimen + larangan key PII | IMPLEMENTED |
| `experiments/reconciliation.py` | Rekonsiliasi batch vs snapshot, retensi | IMPLEMENTED |
| `experiments/export_validation.py` | Validasi dokumen ekspor, larangan key sensitif | IMPLEMENTED |
| `experiments/stdlib_manifest.py` | Utilitas manifest berbasis stdlib | IMPLEMENTED |

Catatan: `SOFT_INFERRED_BOOST` di offline evaluation (`src/skinfit_ai/experiments/offline_evaluation.py:24`) adalah konstanta eksperimen, bukan bobot produksi.

---

## 5. Evaluasi Manusia

Skrip: `src/skinfit_ai/evaluation/human_annotations.py`.

Fungsi:

1. Validasi integritas anotasi (`hard_constraint_pass` vs `relevance_score`).
2. Weighted Cohen's Kappa (quadratic & linear) + agreement rate.
3. Deteksi konflik `|score_A − score_B| >= 2` dan beda `hard_constraint_pass`.
4. Ekspor adjudication queue dan file konsensus.
5. Hitung Precision@3 dan NDCG@3 per metode:
   - `1_RuleBaseline`
   - `2_ContentBased`
   - `3_SemanticLSA`
   - `4_Hybrid_70_30`

Bukti: `src/skinfit_ai/evaluation/human_annotations.py:1-35`, `:112-129`, `:282-332`.

### Status data anotasi (diverifikasi)

| File | Baris | `relevance_score` kosong | `hard_constraint_pass` kosong |
|---|---:|---:|---:|
| `human_relevance_annotation_annotator_A.csv` | 169 | 169 | 169 |
| `human_relevance_annotation_annotator_B.csv` | 169 | 169 | 169 |
| `human_relevance_annotation_blinded.csv` | 169 | 169 | 169 |
| `human_relevance_annotation_template.csv` | 299 | 299 | — |

Kesimpulan: **belum ada label relevansi manusia yang terisi**. Skrip evaluasi belum dapat menghasilkan Kappa/Precision/NDCG yang bermakna. Klaim kualitas rekomendasi produksi **tidak didukung bukti**.

---

## 6. Public Benchmark Amazon Fashion 2018

- Dataset: rating Amazon Fashion 2018 (36.9 MB), tanpa lisensi terbuka.
- Kontrak: `public-benchmark-1`.
- SHA-256: `c72e84207601cd00840a91b9b4433c60b8be800a27aa86991f5cb57f29b99825`.
- Relevance threshold: `RELEVANCE_THRESHOLD = 4.0`, K = 5/10/20 (`src/skinfit_ai/experiments/public_baselines.py:17-18`).
- Hasil ringkas (`data/public/amazon2018/staging/benchmark_summary.json`):
  - ItemKNN NDCG@10 ≈ `0.00131`
  - Popularity NDCG@10 ≈ `7.15e-05`
  - Global-mean RMSE ≈ `1.29`
  - Bias RMSE ≈ `1.33`

Interpretasi:

- Angka NDCG sangat rendah; ini bukan bukti ranking material berkualitas, melainkan baseline pada dataset rating yang **tidak memiliki label kenyamanan kulit**.
- Perbandingan dengan Rule-Based V2 tidak apples-to-apples karena V2 tidak dilatih pada interaksi.
- Dataset publik tidak boleh dipakai untuk klaim performa produksi.

---

## 7. Bukti Kualitas yang Hilang

| Klaim yang sering muncul | Status bukti |
|---|---|
| “Ranking material relevan” | Tidak ada label manusia terisi |
| “Inferensi preferensi akurat” | Tidak ada evaluasi dengan data interaksi nyata |
| “Bobot 0.5/0.3/0.2 terbukti optimal” | Tidak ada; docstring menyebut heuristik tanpa metrik efektivitas (`rule_based.py:28-30`) |
| “Hybrid mengalahkan baseline” | Hanya eksperimen; label anotasi kosong |
| “Siap produksi” | Tidak ada CI/deployment/observability |

---

## 8. Kekuatan Engine

1. **Deterministik dan transparan**: setiap kontribusi skor eksplisit; reason code dapat diaudit.
2. **Fail-closed**: material unknown tidak pernah menjadi match; taksonomi gagal → 503.
3. **Precedence jelas**: eksplisit mengalahkan inferensi.
4. **Kontrak ketat**: Pydantic menolak input ambigu (bool sebagai count, timestamp naive, key duplikat).
5. **Tie-break stabil** sehingga hasil dapat direproduksi.
6. **Pemisahan tanggung jawab** dengan Laravel mengurangi risiko duplikasi logika bisnis.

---

## 9. Keterbatasan Engine

1. **Belum ada pembelajaran dari data**: seluruh bobot adalah heuristik manual.
2. **Inferred ranking belum aktif di HTTP**: hanya tersedia di library.
3. **Tidak ada personalisasi kaya**: preferensi hanya material, bukan siluet/warna/ukuran.
4. **Hard exclusion tidak terlihat di response**: Laravel hanya melihat produk hilang.
5. **Avoided term tak dikenal tidak mengeksklusi**: dapat dianggap bug oleh pengguna.
6. **Contact likelihood bergantung pengirim**: serializer Laravel belum tentu mengirim field ini.
7. **Tidak ada kalibrasi ambang inferensi** dengan data nyata.
8. **Tidak ada evaluasi end-to-end** ranking vs kepuasan pengguna.

---

## 10. Rekomendasi Prioritas

1. Isi label anotasi manusia, lalu jalankan evaluasi Kappa/Precision/NDCG.
2. Tambahkan metrik offline yang membandingkan Rule-Based V2 vs baseline pada skenario katalog nyata.
3. Putuskan apakah inferred buckets akan dikirim ke `/api/v1/rank`; jika ya, ubah kontrak + test.
4. Kalibrasi ambang `min_evidence`, `dominance_ratio`, `recency_days` dengan data interaksi.
5. Dokumentasikan semantik hard exclusion untuk Laravel (produk hilang vs skor rendah).
6. Pertimbangkan reason code eksplisit untuk “avoided term tidak dikenal”.
