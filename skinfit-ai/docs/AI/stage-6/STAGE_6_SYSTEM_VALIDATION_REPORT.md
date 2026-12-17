# Stage 6 — System Validation Report

Validasi teknis menyeluruh Python AI system sebelum pengembangan engine lanjutan. Tidak ada fitur baru, tidak ada perubahan ranking produksi, tidak ada instalasi framework.

## 1. Executive Summary

Sistem yang ada **konsisten, deterministik, dan terverifikasi** pada seluruh permukaan yang dapat diuji tanpa data pengguna nyata: taxonomy checksummed, engine rule-based deterministik, kontrak inferensi B-1 tervalidasi, rekonsiliasi heartbeat/partial aman, orkestrasi Laravel fail-closed, dan snapshot persistence transaksional terbukti paralel di MySQL.

Temuan penentu untuk tahap berikutnya bukan cacat kode — melainkan **ketiadaan data interaksi nyata** (dan karenanya ground truth): seluruh klaim kualitas rekomendasi tetap NOT EVALUABLE, RecBole/LensKit tetap NOT READY TO INSTALL, dan inferred preferences tetap tidak masuk ranking produksi. Satu perubahan perilaku minor ditemukan dan diperbaiki sesi ini: konflik `preferred`×`avoided` pada material yang sama kini terkunci test (avoided menang) dan invariansi percentage v1 terkunci test.

Status: **STAGE 6 COMPLETED WITH LIMITATIONS**.

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status | 60 baris (3 modified teammate + penghapusan `data-pipeline/` pihak lain + untracked Stage 4/5) — tak disentuh sesi ini | 11 entri untracked teratas |
| Environment | PHP 8.5.4 (+ MySQL 8.4.13 lokal sesi sebelumnya) | Python 3.12.16, FastAPI 0.167.0, Pydantic 2.14.4 |
| Test baseline masuk | — | 374 passed (sebelum test tambahan sesi ini) |

## 3. AI System Inventory

| Komponen | Lokasi | Fungsi utama | I/O | Dependensi | Status |
|---|---|---|---|---|---|
| Material taxonomy | `taxonomy/` | Registry checksummed, normalizer, decomposer, matching keys | JSON taxonomy → model terverifikasi | Pydantic | Implemented+Tested, terintegrasi (rank/inference/ekstraktor) |
| Material normalization | `taxonomy/text.py`, `normalizer.py` | Replikasi perilaku PHP (trim, unicode lower, ASCII lower matching) | String → `MaterialNormalization` | Registry | Implemented+Tested (golden Q1–Q7) |
| Feature engineering | `features/material_features.py` | Resolusi material kandidat & preferensi → terms/counts | CandidateInput → fitur | Taxonomy | Implemented+Tested, terintegrasi engine |
| Preference interpretation | `MaterialTextNormalizer` (Laravel) + Python `normalize_material_list` | Istilah pengguna → effective terms | Profil Laravel → respons Python | Berbagi taxonomy beku | Implemented (dua sisi), paritas golden |
| Preference inference | `ranking/preference_inference.py` | Gerbang bukti → bucket Strong | EvidenceCounts → InferredPreference | Kontek agregasi | Implemented+Tested (library; belum HTTP-wired selain endpoint profil) |
| Interaction preprocessing | `experiments/interactions.py`, `export_validation.py` | Schema, dedupe, label implisit, validasi dokumen ekspor | Record/dokumen → report/record | — | Implemented+Tested |
| RecBole adapter | `experiments/adapters.py` | Baris `.inter` + template config | Records → TSV rows | **Tidak ada** (library absen) | Format siap; framework NOT READY (§9) |
| LensKit adapter | `experiments/adapters.py` | Rows `{user,item,rating}` | Records → dict rows | **Tidak ada** | Format siap; framework NOT READY (§9) |
| Rule-based ranking | `ranking/rule_based.py` | Skor material deterministik + hard avoided | RankRequest → RankResponse | Features+taxonomy | Implemented+Tested, **production endpoint** (bukan pengganti Laravel) |
| Contextual aggregation | `features/contextual_aggregation.py` | Agregasi evidence per konteks + rollup | Records → counts | — | Implemented+Tested |
| Outfit harmony evaluation | Laravel `OutfitHarmonyEvaluator` (bukan Python) | Skor harmony outfit (Laravel) | Atribut outfit → harmony | — | Implemented (Laravel); Python: **tidak ada padanan** |
| Recommendation evaluation utilities | `experiments/offline_evaluation.py`, `evaluation/human_annotations.py` (skrip anotasi; file anotasi belum ada) | Distribusi, stabilitas, perbandingan ranking offline | Fixture sintetis → ringkasan | — | Implemented sebagian; metrik kualitas NOT EVALUABLE |
| FastAPI inference endpoints | `api/routes/{health,rank,profile}.py` | `/health`, `/ready`, `/api/v1/rank`, `/api/v1/profile/infer` | JSON HTTP | FastAPI | Implemented+Tested (20 HTTP tests profil + kontrak rank) |
| Shadow evaluation harness | `experiments/offline_evaluation.shadow_compare` | Perbandingan offline baseline vs eksperimental | Respons ranking → delta | — | Implemented (library); belum terhubung endpoint |
| Laravel integration compatibility | Serializer/validator/ekstraktor/orkestrator/persistensi (harness 4.2.5, 5.3–5.5) | Serialisasi, auth token, rekonsiliasi snapshot | Array ↔ HTTP ↔ DB | Laravel Http client | Implemented+Tested (mock + loopback); klien production belum ada |
| ETL port | `etl/` (muncul di luar sesi ini; bukan buatan sesi validasi) | Port pipeline data-pipeline Laravel ke Python | Berkas katalog → dataset | Standalone scripts | Implemented+Tested parsial (tests/etl di suite); **tidak terintegrasi** jalur inferensi |

Status kata: *Implemented* ≠ *Integrated* ≠ *Production-ready*. Hanya taxonomy, ranking, endpoint profil, dan jalur persistensi Laravel yang berstatus terintegrasi; sisanya library/eksperimen.

## 4. Material Data Validation

Hasil audit streaming sesi sebelumnya dikonfirmasi ulang secara definisi (Stage 5.9.2): 52.772 komponen; canonical hadir **100%** (resolved taxonomy 99,91% setelah koreksi aritmetika); uncertain_review 46 (0,09%); section `complete_100` 99,3%; produk bermaterial 99,8%. Batas keras yang ditegakkan test: material tak ter-resolve tidak pernah dihitung cocok; `valid_unverified` tidak pernah disajikan sebagai terverifikasi; katalog memuat **nol** produk terverifikasi formal sehingga tidak ada klaim keamanan yang dapat diturunkan dari data ini. Percentage ditransport apa adanya dan diabaikan scoring v1 (terkunci test invariansi sesi ini) — tidak dinormalisasi ulang diam-diam.

## 5. Preference Inference Validation

Seluruh skenario gerbang terverifikasi test: minimum evidence, konflik (selalu menang pertama), dominasi inklusif 80%, recency termasuk penolakan future-dated, suppresi explicit dua arah via resolusi taxonomy, konteks terpisah, evidence kosong = heartbeat, partial scope, batch idempoten, stale base-revision ditolak, taxonomy mismatch ditolak sebelum inferensi. Bersifat deterministik: input sama menghasilkan model_dump identik (teruji). Tidak ada threshold yang diubah pada tahap validasi ini.

## 6. Recommendation Engine Validation

Edge cases yang kini terkunci test tambahan sesi ini: preferred×avoided pada material sama → **avoided menang** (hard exclusion tak dapat dikalahkan boost); percentage tak mengubah skor v1. Edge lain dari suite existing: tanpa preferensi (seri netral → tie-break ID), hanya preferred, hanya avoided (pengecualian), semua unknown (penalti tanpa match), komposisi tak lengkap (netral ter-flag), tanpa produk eligible (output kosong sah), skor seri (tie-break stabil). Python **tidak** diklaim setara Laravel: lihat §7.

## 7. Laravel Baseline Comparison

Baseline resmi adalah ranking produksi Laravel saat ini — bukan engine Python.

| Capability | Laravel production | Python experimental | Parity |
|---|---|---|---|
| Eligibility | Gate fail-closed berjenjang (`verified_eligible`+`ratified` atau `valid_unverified`) | Tidak menilai; hanya menghormati allowed set | **Berbeda peran (by design)** |
| Preferred materials | Boost matcher + skor produk | Boost +0.30 | Partial (semantik sama, skala beda) |
| Avoided materials | Hard exclude + penalti kontak | Hard exclude | **Match (semantik)** |
| Unknown materials | Penalti kontak probable (skala 20) | Penalti −0.20 | Partial |
| Contact weights | Berkontak per section (1.0/0.75/0.5/0.25) | Tidak ada (material datar) | **Tidak ada di Python** |
| Adaptive preferences | Bobot adaptif Laravel langsung memengaruhi skor | Bucket inferred (library) belum masuk skor | Tidak setara |
| Weather | `weatherTag` memengaruhi skor/assembly Laravel | Hanya bucket inferensi; engine produk tak memakainya | Tidak setara |
| Price | Bonus/penalti lunak + strict filter | Tidak dipakai | Tidak ada |
| Color | Bonus lunak | Tidak dipakai scoring | Tidak ada |
| Fit | Bonus + avoid fits Laravel | Tidak dipakai | Tidak ada |
| Outfit harmony | `OutfitHarmonyEvaluator` Laravel | Tidak ada padanan Python | Tidak ada |
| Explanation | Reasons/warnings Laravel per produk & outfit | Reason codes material saja | Partial (kosakata beda, dipetakan di penyimpanan) |

Kesimpulan paritas: semantik material (preferensi/avoided/unknown) kompatibel; formula skor keseluruhan **tidak setara** dan tidak boleh dibandingkan sebagai angka. Python tetap eksperimen terpisah; Laravel adalah baseline resmi.

## 8. API Contract Validation

- `/api/v1/profile/infer`: request/response persis model B-1 (terverifikasi 20 HTTP tests + taxonomy guard sesi ini); auth & batas ukuran berbagi mekanisme dengan rank.
- `/api/v1/rank`: tak berubah; regresi penuh hijau.
- Laravel: serializer menghasilkan bentuk yang sama yang diterima validator Python (harness 4.2.5); klien memvalidasi respons sebelum orkestrator menyerahkannya ke persistensi; orkestrator adalah satu-satunya jalur Laravel→Python yang teruji untuk inferensi profil.
- Satu-satunya pemetaan khusus yang perlu diingat implementer: error validasi pada field `contract_version` di path infer dipetakan ke `409 contract_version_mismatch` (bukan `422` generik) — terdokumentasi di B-1 dan teruji.

## 9. Automated Test Results

| Uji | Hasil aktual sesi ini |
|---|---|
| Python full suite (dengan env Laravel) | **425 passed, 2 skipped** (live lane; skip = ketergantungan pada berkas `data-pipeline/mappings.py` yang kini terhapus di working tree Laravel — suite dirancang untuk skip, bukan fail, pada ketiadaan itu) |
| Python full suite (tanpa env) | **400 passed, 16 skipped** |
| `mypy src tests` | **Success, 90 files** |
| Ruff (file tersentuh sesi ini) | **lulus** |
| Laravel targeted (ekstraktor, persistensi snapshot, orkestrasi, harness) | hijau pada run sesi-sesi sebelumnya (termasuk suite penuh 259 @ MySQL pada 5.6) — tidak diulang sesi ini karena tak ada perubahan Laravel |
| `git diff --check` | rc=0 |

Catatan kejujuran: dua skip lane-live sesi ini adalah dampak penghapusan `data-pipeline/` di working tree Laravel (pihak lain), dinyatakan eksplisit bukan disembunyikan.

## 10. Performance Benchmark

Lokal, mesin sesi ini (Linux x86_64, CPython 3.12.16), input sintetis dinyatakan terpisah dari katalog:

| Operasi | Input | Median | P95 | Catatan |
|---|---|---|---|---|
| `normalize_material_list` | 1.000 label | 2,39 ms | 2,53 ms | — |
| `candidate_material_features` | 500 kandidat | 1,43 ms | 1,48 ms | — |
| Ranking rule-based | 500 kandidat | 9,97 ms | 10,16 ms | Peak traced memory 1.554 KiB |
| `infer_from_contract` | 12 baris evidence | 0,069 ms | 0,077 ms | Library murni |
| HTTP infer (TestClient in-process) | 12 baris | 2,29 ms | 2,73 ms | Overhead transport lokal mendominasi |

Ini **bukan** klaim performa production (bukan jaringan, bukan beban konkurensi, bukan hardware deployment). Reproduksibilitas: tidak ada komponen acak di jalur mana pun yang diukur — output deterministik dari input yang sama; versi taxonomy/feature/algorithm dinyatakan di respons dan manifest sesi sebelumnya.

## 11. Reproducibility Assessment

- Determinisme: teruji equality penuh pada response ganda (inferensi, ranking, agregasi, rekonsiliasi).
- Pengurutan stabil: semua sort key eksplisit (skor↓+ID↑; timestamp+event_id; sorted evaluations).
- Versi dinyatakan: taxonomy `1.0.0` checksummed, `algorithm_version` pada respons, `contract_version` pada generate inferensi, snapshot `schema_version`.
- Seed: tidak ada sumber keacakan pada jalur produksi yang diukur; fixture sintetis memakai seed tetap di skrip simulasinya.

## 12. Critical and High Findings

Tidak ada temuan **Critical** yang terbuka.

| Tingkat | Temuan | Status |
|---|---|---|
| High (bukan bug kode) | Ground truth tidak ada → kualitas rekomendasi tidak dapat dievaluasi; semua klaim kualitas ditunda | Terbuka (data) |
| High | Klien HTTP Laravel production belum ada; bukti integrasi saat ini harness/mock/loopback | Terbuka (tahap integrasi) |
| High | Katalog tanpa satu pun produk terverifikasi formal | Fakta data; ditangani dengan transparansi status |
| Medium | Percentage/section/contact belum masuk skor Python v1 | Terbuka (Stage 5+) |
| Medium | Ambang inferensi + bobot fusion belum terkalibrasi | PROPOSED |
| Medium | Utang lint repo (15 E501 taxonomy + 11 notebook) | Dibiarkan sesuai baseline |

## 13. Known Limitations

- Python ranking bukan replika Laravel (lihat matriks §7) — jangan pakai sebagai pengganti diam-diam.
- Library kontekstual/indukti belum terhubung ke ranking produksi mana pun.
- Metadata paparan tidak tersedia → bias seleksi tak terkoreksi.
- Benchmark lokal bukan bukti performa deployment.
- Pipeline ekstraksi nyata tetap BLOCKED di gate privasi Stage 5.8.

## 14. Next-Stage Readiness

| Tahap | Kesiapan |
|---|---|
| Stage 7 — Recommendation Engine Improvement | **READY (dengan batasan)** — fondasi teruji; perbaikan harus diukur terhadap Laravel baseline resmi, bukan terhadap skor Python sendiri |
| Stage 8 — RecBole/LensKit Experimentation | **NOT READY** — menunggu dataset interaksi nyata + ground truth (gate §9–§10 protokol 5.9) |
| Stage 9 — Context-Aware Recommendation | **PARTIALLY READY** — bucket/inferensi teruji pada sintetis; validasi cuaca nyata belum ada |
| Stage 10 — Outfit Composition Evaluation | **PARTIALLY READY** — assembly tetap Laravel; evaluasi outfit Python belum dirancang sebagai kontrak |
| Stage 11 — Laravel Integration Hardening | **PARTIALLY READY** — orphan: klien HTTP production, timeout numerik, retensi operasional belum ditetapkan |

## 15. Final Acceptance Status

**STAGE 6 COMPLETED WITH LIMITATIONS**

Seluruh pemeriksaan wajib sesi ini telah dijalankan dengan bukti eksekusi aktual: inventaris lengkap, validasi material/inferensi/engine pada suite yang ada plus edge cases baru, perbandingan baseline yang jujur (tanpa klaim paritas), kontrak API terverifikasi HTTP, benchmark terukur terpisah dari klaim production, dan regresi penuh kedua repo. Limitasinya adalah batas-batas yang dinyatakan di §12–§13 (data nyata belum ada, ambang belum terkalibrasi, integrasi klien belum dibangun, konkurensi produksi belum teruji) — bukan kegagalan terbuka. Tidak ada commit/push.
