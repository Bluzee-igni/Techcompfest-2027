# Final Product AI Validation Report — SkinFit AI

Tanggal: 2026-12-13 · Metode: pembacaan kode aktual kedua repo, golden scenarios yang dijalankan di kedua engine, test suite aktual, dan audit instrumen evaluasi yang sudah ada.
Status keseluruhan: **READY WITH LIMITATIONS** (bukan production-ready, bukan klaim kualitas pengguna nyata).

Dokumen pendamping: `PYTHON_LARAVEL_PARITY_REPORT.md`, `B2_CONTACT_LIKELIHOOD_DECISION.md`, `HUMAN_EVALUATION_PROTOCOL.md`, `TECHCOMFEST_AI_DEMONSTRATION_EVIDENCE.md`. Laporan sebelumnya tidak dihapus dan tetap berlaku kecuali dinyatakan lain di sini.

## Baseline eksekusi

| Repo | Branch / HEAD | Working tree (tidak disentuh) |
|---|---|---|
| Python `skinfit-ai` | `main`, **belum ada commit** (seluruh tree untracked, 215 file) | 12 entri untracked teratas |
| Laravel `Techcompfest-2027` | `feat/data-normalization` @ `3ef5047e39e21ffe109ae8fcff92845dd6cc5858` | 60 entri status (modifikasi teammate + penghapusan `data-pipeline/` belum ter-commit) — **tidak diubah sesi ini** |

Aturan sesi ini: tanpa commit/push/reset/rebase/merge/cherry-pick; production baseline Laravel dan kontrak API yang disetujui tidak diubah; tidak ada framework/fitur produk baru.

## A. Data integrity

- Taxonomy checksummed fail-closed; drift test frozen-inventory vs salinan Python dan vs config PHP **lulus live** (`tests/taxonomy/test_taxonomy_drift.py`, `test_taxonomy_data.py` dengan `SKINFIT_LARAVEL_REPO`).
- Status data dipertahankan: `uncertain_review` tidak pernah menjadi canonical otomatis; `valid_unverified` ≠ terverifikasi; komposisi invalid diabaikan dengan reason.
- Dataset publik Amazon terpisah namespace (`amazon2018:`), gitignored, provenans + SHA-256 terverifikasi sebelum ingest (`EXPECTED_RATINGS_SHA256`, `src/skinfit_ai/experiments/public_benchmark.py:19`).
- **Temuan:** tidak ada pelanggaran integritas baru. Satu-satunya drift check yang tidak dapat berjalan adalah F-07 (live `data-pipeline/mappings.py` terhapus di working tree Laravel; blob HEAD `fcc5476…` byte-identik dengan salinan Python).

## B. AI correctness

- Ranking Python: preferred boost tunggal `0.30 × contact × composition`, avoided hard-exclude sebelum scoring, unknown tidak pernah match, score breakdown tertelusur ke reason codes (`src/skinfit_ai/ranking/rule_based.py`).
- Parity aktual vs Laravel (golden G1–G5 dijalankan di kedua engine, lihat laporan parity): arah semantics preferred/avoided sama, **formula dan skala berbeda**; dua divergensi nyata terkonfirmasi: (1) avoided `unlikely_direct` — Python exclude total, Laravel soft-penalty −10; (2) komponen `uncertain_review` — Python retain + `partial_material_unknown`, Laravel hard-exclude.
- Inference/contextual Python library-only (tidak lewat HTTP); Laravel adaptive weights persisten tidak direplikasi.
- **Temuan:** tidak ada klaim paritas skor. Perbedaan terdokumentasi sebagai F-02 (ACCEPTED RISK, by design).

## C. API and integration

- B-1 (`POST /api/v1/profile/infer`) utuh; kontrak rank Stage 3 utuh; auth `X-Service-Token`, 401/409/413 terpetakan.
- **B-2 tidak diubah sesi ini.** Investigasi lengkap di `B2_CONTACT_LIKELIHOOD_DECISION.md`: data contact ada di DB Laravel (level section) dan field Python sudah menerima opsional, tetapi serializer Laravel membuangnya saat flattening, semantics null≠unknown berbeda, dan B-2 formal (`sections[]`) masih DEFERRED. Rekomendasi: keputusan pemilik sebelum aktivasi.
- Tidak ada caller produksi Python-rank dari Laravel yang ditemukan; harness kontrak teruji (`tests/test_cross_repo_harness.py` live 7/7 bagian).

## D. Reproducibility — F-06 CLOSED

- Baru: `src/skinfit_ai/experiments/stdlib_manifest.py` menghubungkan emitter manifest yang sudah ada (`manifest.py`) ke kedua runner stdlib (`tools/prepare_public_benchmark.py`, `tools/run_robustness_experiments.py`) dengan pola yang sama seperti runner LensKit: manifest immutable per algoritma/cohort di `runs/<experiment_id>/manifest.json`, hash aktual (file subset untuk prepare; byte kanonik CSV subset untuk robustness yang in-memory), split temporal terpetakan, parameter aktual, seed 42, environment `stdlib` + versi Python, timestamp UTC, limitations eksplisit, metrik terukur apa adanya (gagal-total dicatat sebagai `{"error": …}` + limitation, bukan angka rekaan; metrik kosong tanpa error ditolak `ManifestError`).
- Hasil algoritma **tidak diubah** — hanya penulisan manifest ditambahkan setelah metrik dihitung.
- Bukti: 9 test regresi baru (`tests/test_stdlib_manifest_automation.py`) mencakup manifest otomatis, metadata tidak lengkap, hash salah, metrik kosong, eksperimen gagal, reproducibility, PII, dan keterbacaan manifest lama; integrasi kedua runner dijalankan pada fixture wiring sintetis di `/tmp` (3 + 6 manifest valid) — fixture tersebut hanya bukti wiring, **bukan** hasil benchmark.
- Eksperimen lama tetap dapat dibaca: validasi `validate_manifest_dict` tidak berubah; round-trip JSON manifest lama lulus test.

## E. Human evaluation — F-01 tetap OPEN

- Instrumen sudah ada dan kini dirapikan sebagai protokol: PRD §7 (`docs/AI/PRD_AI.md:453-517`), operasionalisasi EVALUATION §5.1 (S1–S3 terkunci, Q1–Q6 verbatim, rencana statistik bernama), harness pilot Laravel (blinding Mode A/B, PIN lock, consent gate, idempotency, output per fase), template master CSV 27 kolom (0 baris data), paket anotasi offline A/B 169 baris (0/169 terisi) + skrip skoring siap-pakai yang belum dijalankan. Detail: `HUMAN_EVALUATION_PROTOCOL.md`.
- **Tidak ada responden sintetis yang dibuat, tidak ada form yang diisi, tidak ada klaim penelitian dilakukan.** Ground truth manusia tetap kosong → Precision@3/NDCG@3 tetap `N/A`.
- Gap instrumen yang masih terbuka (bukan karangan sesi ini): kriteria inklusi/target populasi tidak didefinisikan PRD; proses formulir consent fisik `<18` UNVERIFIED di lapangan; retensi/penghapusan data pilot belum ditetapkan; implementasi kode rencana statistik pilot belum ada; uji browser interaktif nyata NOT TESTED.

## F. Product readiness (E2E)

- **Browser E2E TIDAK dijalankan sesi ini**: tidak ada server aplikasi yang berjalan (`127.0.0.1:8000` connection refused) dan menyalakan aplikasi terhadap working tree teammate berisiko mengubah pekerjaan lokal; dinyatakan eksplisit, bukan diklaim lulus.
- Bukti pengganti yang aman: test Laravel relevan pada DB `:memory:` — `V2MatchingRankingEvaluationTest|PythonContractHarnessTest|PilotEvaluationHarnessTest` **30 passed, 895 assertions**; working tree Laravel tidak berubah (tetap 60 entri).
- Yang **tidak** terverifikasi sesi ini: alur browser V0/V2 end-to-end, persistensi outfit via UI, fallback API-failure di layar. Klaim readiness produk dibatasi pada bukti test tersebut + audit kode sebelumnya (`READY FOR SUPERVISED PILOT` untuk harness; engine produksi = Laravel).

## G. Competition readiness

Lihat `TECHCOMFEST_AI_DEMONSTRATION_EVIDENCE.md`: urutan demo 8 langkah berbasis kapabilitas aktual (Laravel production path), untuk tiap langkah: tampilan, komponen, sumber data, bukti, keterbatasan. LensKit tidak ditampilkan sebagai production engine; kenyamanan kulit tidak diklaim terbukti klinis.

## Temuan final

| ID | Sev | Temuan | Bukti | Dampak | Rekomendasi | Status |
|---|---|---|---|---|---|---|
| F-01 | High | Ground truth manusia kosong (0 responden PRD §7; 0/169 anotasi) | `EVALUATION.md:25-26`; CSV 0 terisi | Klaim kualitas pengguna nyata tidak sah | Jalankan protokol manusia dengan instrumen yang kini siap (gap inklusi/consent/retensi diputuskan pemilik dulu) | **OPEN** |
| F-02 | High | Python ≠ Laravel production (formula, skala, 2 divergensi nyata G3/G4) | Golden G1–G5 aktual kedua engine | Misklaim paritas bila tidak dinyatakan | Pertahankan label eksperimental; jangan bandingkan angka skor antar-engine | ACCEPTED RISK (terdokumentasi) |
| F-03 | Medium | Contact dorman di wire; semantics null≠unknown; B-2 DEFERRED | `B2_CONTACT_LIKELIHOOD_DECISION.md` | Fitur contact tidak aktif di jalur Python | Keputusan pemilik B-2 (broadcast per-material vs `sections[]`) + golden case kontak sebelum aktivasi | **OPEN** (dokumen keputusan siap) |
| F-04 | Medium | RecBole tidak satisfiable di CPython 3.12 | Resolver Stage 8 | Jalur RecBole tertutup di env utama | Venv 3.11 terpisah bila dibutuhkan | DOCUMENTED |
| F-05 | Medium | ItemKNN LensKit = 0,0 pada benchmark ini | Stage 8 advanced | CF item-based tidak layak pada data ini | Pertahankan hasil negatif | CLOSED (reported) |
| F-06 | Low | Runner stdlib belum menulis manifest | Sesi ini: helper + wiring + 9 test + integrasi fixture | Run stdlib kini reprodusibel selevel LensKit | Jalankan runner pada data Amazon nyata bila artefak run baru dibutuhkan | **CLOSED** |
| F-07 | Low | 1 drift test live menunggu `data-pipeline/mappings.py` | `test_taxonomy_drift.py:160`; file terhapus uncommitted di Laravel, blob HEAD identik salinan Python | Cakupan drift live berkurang 1 test | Pemilik Laravel: restore dari HEAD atau commit migrasi (keputusan sana); Python tidak perlu perubahan | **OPEN (external)** |
| NV-01 | Medium | Browser E2E produk tidak dijalankan sesi ini | `:8000` refused; tidak ada server | Validasi UI V0/V2 & persistensi belum terbukti sesi ini | Jalankan saat environment demo disiapkan pemilik (server + DB terisolasi) | OPEN (lingkungan) |
| NV-02 | Low | Whole-module skip `test_schema_v2.py` (jsonschema absen di venv utama) | Live suite: 1 dari 2 skip | Cakupan schema V2 berkurang di env default | Pasang dependency group `etl` di env pengujian | OPEN |

Tidak ditemukan temuan Critical baru pada komponen dalam scope sesi ini.

## Pengujian aktual sesi ini

| Suite | Hasil |
|---|---|
| Python baseline (sebelum perubahan) | 450 passed, 16 skipped |
| Python no-env (sesudah F-06) | **459 passed, 16 skipped** |
| Python live (`SKINFIT_LARAVEL_REPO` ter-set) | **473 passed, 2 skipped** (jsonschema module-skip + F-07 drift) |
| mypy strict `src` | Success, 62 file |
| Ruff check + format (file berubah) | All checks passed / already formatted |
| Laravel targeted (3 file, DB memory) | 30 passed, 895 assertions |
| Browser E2E | **Tidak dijalankan** (tidak ada server) |

## Status akhir

**READY WITH LIMITATIONS** — F-06 ditutup secara teknis; parity dan B-2 kini terdokumentasi berbasis bukti aktual; instrumen evaluasi manusia siap pakai; batas yang tersisa adalah keputusan manusia (F-01 data nyata, F-03/B-2, F-07 artefak Laravel) dan verifikasi browser — bukan pekerjaan kode yang aman untuk dikarang. Python tetap eksperimental; Laravel tetap production engine.
