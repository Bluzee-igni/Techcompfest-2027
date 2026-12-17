# STAGE 7 — Recommendation Engine Improvement

Status: **STAGE 7 COMPLETED WITH LIMITATIONS**
Tanggal: 2026-12-13
Baseline acuan: `docs/AI/stage-6/STAGE_6_SYSTEM_VALIDATION_REPORT.md` (Python eksperimental, bukan paritas Laravel).
Batasan tahap: B-1 (`POST /api/v1/profile/infer`) tidak diubah; ambang inference tidak diubah; inferred preferences tidak dihubungkan ke ranking produksi; tidak ada klaim kualitas (tidak ada ground truth).

## 1. Baseline & gap awal (Phase 7.0)

| Aspek | Kondisi sebelum Stage 7 | Gap |
|---|---|---|
| Contact section | `MaterialInput` tidak membawa contact; engine hanya memakai term material | Tidak ada sinyal skin-contact |
| Composition | `percentage` transport-only (Stage 4.2), tidak di-score | Boost penuh meski material menyusun 10% produk |
| Contextual | Inference library ada (Stage 4) tetapi tidak terhubung ke ranker | Buket inferred tidak memengaruhi ranking eksperimental |
| Explainability | Reason codes ada tetapi tidak terikat kontribusi skor | Sulit menelusuri asal angka skor |
| Ranking consistency | Deterministik terverifikasi Stage 6 | — (dipertahankan) |

## 2. Perubahan yang diimplementasikan

### 2.1 Scoring architecture (`src/skinfit_ai/ranking/rule_based.py`)

Skor kini dihitung sebagai kontribusi eksplisit `ScoreBreakdown`
(`base + preferred_contribution + inferred_contribution − unknown_penalty`, di-clamp [0,1]).
Setiap reason code terikat pada kontribusi yang benar-benar diterapkan:

| Reason code | Kontribusi | Kapan muncul |
|---|---|---|
| `preferred_material_match` | `+0.30 × contact_factor × composition_factor` | Material match preferred |
| `contact_weighted_match` | Mengubah `contact_factor` | Ada row yang membawa `contact_likelihood` |
| `composition_weighted_match` | Mengubah `composition_factor < 1` | Semua row berpersentase, share match < total |
| `composition_invalid_ignored` | Faktor kembali 1.0 (legacy) | Jumlah persentase > 100 |
| `inferred_preference_match` | `+0.10` | Buket positif terpakai |
| `inferred_preference_avoid` | `−0.10` | Buket negatif terpakai |
| `missing_material_data` / `material_unknown` / `partial_material_unknown` | Netral / `−0.20` / netral | Semantik Stage 4 tidak berubah |

### 2.2 Contact-aware scoring (Phase 7.1)

- `MaterialInput.contact_likelihood` ditambahkan sebagai field opsional
  (`likely_direct | possible_direct | unlikely_direct | unknown`, divalidasi skema; nilai lain ditolak).
  Ini perubahan aditif backward-compatible pada kontrak rank Stage 3; kontrak B-1 tidak disentuh.
- Bobot contact mencerminkan `contact_weights` produksi Laravel
  (`likely_direct 1.0, possible_direct 0.75, unknown 0.5, unlikely_direct 0.25`) sebagai konstanta
  `CONTACT_WEIGHTS` yang terdokumentasi.
- Faktor contact = bobot maksimum di antara row yang match preferred. Bila tidak ada row yang membawa
  contact, faktor = 1.0 (perilaku lama persis).
- **Keterbatasan jujur:** serializer Laravel belum mengirim `contact_likelihood`, sehingga jalur ini
  dorman di wire sampai pengirim menyediakannya. Tidak ada section/contact metadata yang diasumsikan diam-diam.

### 2.3 Composition-aware scoring (Phase 7.2)

- Bila **semua** row kandidat membawa `percentage` dan jumlahnya ≤ 100, boost diskalakan oleh
  *relative share* material match terhadap total persentase yang diketahui (bukan absolut terhadap 100).
- Data komposisi tidak lengkap → fallback boost penuh lama (tanpa asumsi).
- Jumlah > 100 = data sumber invalid → fallback boost penuh + reason `composition_invalid_ignored`.
- Baris duplikat diperlakukan apa adanya sesuai sumber (tidak didedup diam-diam).
- Konsekuensi yang disengaja dan terdokumentasi: fixture golden kasus `03` berubah ekspektasinya
  dari 0.8 menjadi 0.74 (cotton 80/100 → `0.5 + 0.30×0.8`). ID kasus dipertahankan agar harness
  cross-repository Laravel (`PythonContractHarnessTest::test_serializer_transports_percentage_and_modifiers`)
  tetap valid; test Laravel hanya mengassert transport persentase, bukan skor.

### 2.4 Contextual preference integration (Phase 7.3–7.4)

- `RuleBasedV2RankingService.rank(..., inferred=None, context_weather=None)` menerima buket
  `InferredPreference` secara opsional di level library. Route HTTP tidak meneruskannya →
  **perilaku produksi `/api/v1/rank` tidak berubah** kecuali skalasi komposisi 2.3 ketika pengirim memberi persentase.
- Hanya buket dengan `activity_bucket == "any"` yang berlaku (kontrak rank tidak membawa konteks aktivitas),
  dan hanya cuaca `"any"` atau sama dengan `context_weather`.
- Satu penyesuaian maksimum per arah (±0.10) per kandidat.
- Presedensi eksplisit terjaga dan teruji:
  - Kandidat avoided tetap ter-exclude (hard filter) — inferred positif tidak pernah membangkitkan.
  - Buket negatif pada term yang eksplisit preferred diabaikan.
  - Buket positif pada term yang eksplisit avoided diabaikan.
  - Magnitudo inferred (0.10) < boost eksplisit (0.30): inferred tidak dapat membalik pasangan eksplisit murni.

### 2.5 Fitur per-material (`src/skinfit_ai/features/material_features.py`)

`CandidateMaterialFeatures` kini membawa tuple `ResolvedMaterial` per row
(term teresolve, `percentage`, `contact_likelihood`) agar engine dapat menghitung faktor
contact/composition tanpa menyelesaikan ulang. `resolved_terms_for_values()` diekspos untuk
resolve nilai buket inferred dengan jalur taxonomy yang sama.

## 3. Verifikasi

| Pemeriksaan | Hasil |
|---|---|
| Engine tests (`tests/test_recommendation_engine.py`) | 25 passed (18 lama + 7 baru Stage 7) |
| Full suite, no-env | 419 passed, 16 skipped (env-gated) |
| Full suite, live (`SKINFIT_LARAVEL_REPO`) | 433 passed, 2 skipped (drift test menunggu `data-pipeline/mappings.py` pihak ketiga) |
| Golden contract fixtures | 15/15 (kasus 03 diperbarui sesuai 2.3) |
| mypy strict (`src/skinfit_ai`) | Success, 58 source files |
| Ruff (file tersentuh) | All checks passed |
| Determinisme | Terverifikasi (`model_dump` identik antar-run, termasuk jalur baru) |

Test baru membuktikan: contact likely mempertahankan boost penuh; unlikely men-skala ke 0.575;
contact invalid ditolak skema; composition share menghasilkan 0.74; komposisi >100 diabaikan dengan
reason; inferred menaikkan/menurunkan ±0.10; cuaca tidak cocok tidak diterapkan; inferred tidak
meng-override eksplisit.

## 4. Benchmark lokal (sintetis, bukan klaim kualitas)

500 kandidat, median 15 run, mesin lokal yang sama:

| Skenario | Median | Catatan |
|---|---|---|
| Enriched (2 material, percentage + contact) | 24,5 ms | Skor atas 0.74, ketiga reason terpakai |
| Legacy-shape (1 material, tanpa pct/contact) | 17,1 ms | Skor & reasons identik perilaku lama |

Baseline Stage 6 melaporkan 9,97 ms dengan metodologi skrip yang tidak sama persis, sehingga angka
tidak diklaim setara-sebanding; biaya tambahan berasal dari ekstraksi fitur per-material.
Memory ter-trace puncak 716 KiB pada skenario enriched. Latensi absolut tetap kecil untuk batas
kontrak 500 kandidat.

## 5. Paritas terhadap Laravel (tetap eksperimental)

Meningkat: contact weighting dan composition weighting kini ada di engine eksperimental dengan
semantik yang selaras arahnya dengan produksi Laravel. Tetap **tidak** setara produksi:
bonus tier +1000, harga/warna/fit/trigger/adaptive, outfit harmony evaluator, dan eligibility
Laravel tidak direplikasi — sesuai batas tahap. Python tetap bukan ranking produksi.

## 6. Readiness

**STAGE 7 COMPLETED WITH LIMITATIONS**

- Siap untuk tahap berikutnya sebagai engine eksperimental yang dapat dijelaskan. Bukan siap
  menggantikan ranking produksi Laravel.
- Lanjutan yang masih terbuka: serializer Laravel mengirim `contact_likelihood` (keputusan B-2),
  ground truth manusia untuk anggaran bobot apa pun, dan evaluasi kualitas nyata (saat ini NOT EVALUABLE).
- Tidak ada commit/push yang dilakukan pada tahap ini.
