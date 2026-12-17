# Post-B2 Validation Report — SkinFit AI

Tanggal: 2026-12-13 · Cakupan: validasi ulang B-2 pasca-implementasi, investigasi F-07 & NV-02, regression Python & Laravel (termasuk full PHPUnit pertama kalinya), E2E browser/HTTP pada DB sementara, dan kesiapan evaluasi manusia.
Status keseluruhan: **READY WITH LIMITATIONS** — bukan READY, karena browser click-E2E interaktif belum dijalankan, F-07 masih OPEN, dan F-01 masih tanpa data manusia.

## 1. Executive Summary

- B-2 terkonfirmasi ulang end-to-end pada jalur eksperimental dan tetap terisolasi dari production.
- **Full Laravel PHPUnit kini dijalankan: 262 passed, 10 skipped, 0 failed** (skip = konkurensi MySQL yang butuh env MySQL).
- NV-02 tertutup secara bukti: schema V2 lulus pada environment terisolasi Python 3.12 + `jsonschema` 4.26.0 (tanpa mengubah venv utama maupun dependency runtime).
- F-07 tetap OPEN: file mapping masih hilang dari working tree teammate; blob HEAD terbukti byte-identik dengan salinan Python, tetapi pemulihan adalah keputusan pemilik Laravel — sesi ini tidak memulihkannya.
- Browser: aplikasi berhasil dijalankan pada DB sementara (subset 500 produk) — halaman login ter-render nyata di headless Chrome, dan alur planner V2 + penyimpanan outfit terverifikasi pada level HTTP terautentikasi. Browser click-E2E (Playwright) **tidak** diklaim: Playwright tidak terinstal di environment mana pun.

## 2. Repository Baseline (Phase 0)

| Repo | Branch / HEAD | Status awal sesi |
|---|---|---|
| Python | `main`, belum ada commit | 12 entri untracked teratas; 225 file untracked total |
| Laravel | `feat/data-normalization` @ `3ef5047e39e21ffe109ae8fcff92845dd6cc5858` | **61 entri = 60 baseline teammate + 1 file test B-2 sesi sebelumnya** (`tests/Unit/PythonRankSerializerContactTest.php`) |

Perbandingan dengan baseline 60 perubahan teammate dari sesi B-2: tracked diff Laravel **identik** (`31 files changed, 217 insertions, 13.230 deletions`); tidak ada entri teammate yang hilang, berubah, atau tertindih sesi ini. Satu-satunya penambahan sejak laporan B-2 adalah file test B-2 di atas (dan isi `app/Services/Python/` yang sudah berstatus untracked sejak baseline). Python bertambah 1 file untracked sejak sesi implementasi B-2 (`B2_IMPLEMENTATION_REPORT.md`, di luar 225 hitungan kini termasuk bukti screenshot sesi ini).

## 3. B-2 Integration Validation (Phase 1)

- **Pemanggil serializer:** hanya test — `tests/Unit/PythonContractHarnessTest.php` (6 titik) dan `PythonRankSerializerContactTest.php` (baru) di Laravel; harness Python (`test_cross_repo_harness.py`, `test_b2_contact_contract.py`). **Tidak ada pemanggil production**; `app/Services/Recommendation/` tidak mereferensikan `PythonRankRequestSerializer` sama sekali (terverifikasi ulang sesi ini + test guard).
- **Legacy semantics:** field absen/`null` → tidak ada field di wire → skor Python identik baseline; payload lama tetap valid (15 golden contract + harness lama hijau).
- **`unknown` eksplisit** dipertahankan sebagai nilai (test serializer Laravel), tidak menjadi null.
- **Nilai invalid** tidak menjadi valid: di serializer nilai invalid server-side dihilangkan (tidak dikirim); di Python nilai invalid ditolak `ValidationError`.
- **Sumber server-side:** contact diambil dari section array server-side (dataset/katalog), bukan metadata klien; whitelist tetap menolak verification/eligibility/provenance (teruji).
- **Eligibility/verification gate tidak berubah:** tidak ada file gate yang disentuh; suite V2Matching hijau dalam full suite.
- **Test yang dijalankan ulang:** Laravel serializer+harness **18 passed**; Python B-2 + cross-repo + golden + engine **74 passed** (live).

## 4. F-07 Mapping Investigation (Phase 2) — tetap OPEN

- `data-pipeline/mappings.py` **masih tidak ada** di working tree Laravel (seluruh `data-pipeline/` berstatus deleted uncommitted, sama seperti baseline).
- Blob HEAD `fcc5476229e73db9a1a60dcad3b66aefb84c0f15` (`git ls-tree HEAD`) memiliki SHA-256 `2c58f4ad…8b` — **byte-identik** dengan `src/skinfit_ai/etl/mappings.py` Python (diverifikasi ulang sesi ini via pipe hash, tanpa menulis file apa pun ke tree Laravel).
- Drift test live tetap **skipped** (1 skip): file sumber live tidak ada, sehingga test tidak dapat berjalan tanpa memulihkan file teammate — yang dilarang sesi ini. Bukti hash di atas membuktikan mapping pada HEAD tidak mengandung perubahan yang belum tercermin di Python.
- **Tindakan pemilik Laravel (salah satu):** restore `data-pipeline/mappings.py` dari HEAD (`git restore`), atau commit penghapusan `data-pipeline/` sebagai migrasi resmi dan perbarui jalur live-source pada drift test. Sampai salah satunya terjadi, F-07 tetap OPEN; cakupan lain (frozen inventory + salinan Python + config PHP) tetap hijau live.

## 5. NV-02 Schema Validation (Phase 3)

- Sebab skip: `tests/etl/test_schema_v2.py:22` dilewati bila `jsonschema` tidak terpasang; paket itu ada pada dependency group `etl` (`pyproject.toml`, `jsonschema>=4.19,<5`) — bukan runtime dependency.
- Upaya isolasi yang berurutan: (a) system `python3` (3.14) memiliki `jsonschema` OS-level tetapi wheel-nya tidak kompatibel biner dengan venv utama 3.12 → percobaan PYTHONPATH ditolak dengan `ModuleNotFoundError: rpds.rpds`; (b) **venv sementara `uv` Python 3.12 di `/tmp`** + `jsonschema 4.26.0` dari group yang sama.
- Hasil: `tests/etl/test_schema_v2.py` **10 passed, 0 skipped** pada kedua environment (system 3.14 dan uv 3.12). Venv sementara dihapus sesudah sesi; venv utama Python **tetap tanpa** `jsonschema` (terverifikasi), `pyproject.toml` tidak diubah — dependency tetap terisolasi sepenuhnya.
- Pada full suite live ber-dependency (venv sementara yang sama + runtime deps), skip jsonschema hilang: lihat §6.

## 6. Python Regression Results (Phase 4)

| Suite | Hasil | vs baseline B-2 |
|---|---|---|
| Full no-env (venv utama) | **481 passed, 18 skipped** | Identik dengan pasca-B-2 (481/18) |
| Full live (venv utama + `SKINFIT_LARAVEL_REPO`) | **497 passed, 2 skipped** | Identik (497/2: jsonschema + F-07) |
| Full live dengan dependency (venv uv 3.12 sementara + group `etl`) | **507 passed, 1 skipped** | +10 schema V2; skip tersisa hanya F-07 |
| mypy strict `src` | Success, 62 file | — |
| Ruff file sesi (stdlib_manifest, test_b2, test_stdlib, tools) | All checks passed, formatted | — |
| Ruff repo-wide `src tests` | 15 error lama (semua E501 di `tests/taxonomy/*`, tidak disentuh sesi ini) + 24 file would-reformat lama | Pre-existing, di luar scope |
| `git diff --check` | exit 0 | Vakum untuk tracked changes (repo belum ada commit) — bukan bukti keamanan menyeluruh; seluruh tree masih untracked |

## 7. Laravel Regression Results (Phase 5)

| Suite | Hasil |
|---|---|
| B-2 serializer + harness kontrak | 18 passed, 57 assertions |
| Targeted gabungan sesi B-2 (ditambah V2 matching, pilot, profile inference) — dijalankan pada sesi implementasi | 64 passed, 970 assertions (tidak diulang sesi ini karena full suite di bawah mencakupnya) |
| **Full PHPUnit** (`php artisan test`, DB `:memory:`) | **272 tests: 262 passed, 10 skipped, 0 failed, 2.409 assertions** |

10 skip teridentifikasi via JUnit log: seluruhnya test konkurensi MySQL (`RecommendationInteractionMySqlConcurrencyTest` ×7, `SnapshotReconciliationMySqlConcurrencyTest` ×3) yang membutuhkan environment MySQL — skip lingkungan pre-existing, tidak terkait B-2, dan bukan kegagalan baru. Tidak ada kegagalan yang perlu dikelompokkan; tidak ada file teammate yang disentuh untuk membuat suite lulus (status Laravel tetap 61 entri sesudah full suite; Pint hanya memformat file serializer sesi B-2 sebelumnya dan sudah diverifikasi pada sesi itu).

## 8. Browser E2E Results (Phase 6)

Environment: **Playwright tidak tersedia** (tidak ada di Python system/venv, tidak ada di `package.json`/node_modules, tidak ada browser cache) dan tidak dipasang baru sesuai aturan. Yang tersedia: Google Chrome terinstal + aplikasi dapat dijalankan dengan DB sementara.

Setup sesi ini (semua di luar tree teammate): DB SQLite baru di `/tmp` → migrasi penuh → `catalog:import-v2 --limit=500` (492 `valid_unverified`, 5 quarantined, 3 insufficient) → user uji hanya pada DB sementara → `php artisan serve` port lokal sementara (sudah dimatikan).

Bukti aktual:

| Alur | Metode | Hasil |
|---|---|---|
| Login page render | Headless Chrome screenshot | ✅ Ter-render nyata (SPA Skin-Aware, form Masuk/Daftar) — `evidence/login-page-headless-chrome.png` |
| `/planner/v2` tanpa auth | HTTP + screenshot | 302 → /login (auth guard bekerja) |
| `/planner` + `/planner/v2` + `/outfits` terautentikasi | HTTP sesi login pada DB sementara | ✅ 200 ketiganya |
| POST rekomendasi V2 (preferred cotton, avoided wool) | HTTP terautentikasi | ✅ 200; `avoided_preference_safety: guaranteed`; wool tidak muncul pada rekomendasi; weather `fallback_mild` (region/weather kosong → fallback aman, bukan error); notice `valid_unverified` hadir |
| POST rekomendasi V0 | HTTP terautentikasi | 422 tervalidasi wajar — tabel region kosong pada DB subset sementara (`region_code` tidak ada); halaman V0 sendiri 200 dengan `recommendationData` null |
| Simpan outfit V2 (`POST /outfits/v2`) | HTTP terautentikasi, payload dari respons rekomendasi | ✅ **201 created**, `outfit_id=1`, `verification_status: valid_unverified` dipertahankan; alasan menyimpan memuat kontak section produksi (`likely_direct`) — dari matcher Laravel, bukan jalur B-2 |
| History list | HTTP terautentikasi | ✅ 200 |

Batas yang dinyatakan eksplisit: ini **bukan** browser click-E2E — interaksi klik/ketik/hapus-pilih di planner, perubahan preferensi via UI, comfort-profile page, dan detail outfit per-klik tidak dijalankan (sesi Chrome headless tidak membawa sesi login curl, dan Playwright absen). Loading/error/empty-state SPA di browser nyata, null-weather di UI, dan konsistensi tampilan-vs-backend pada level piksel **belum terverifikasi**. Backend tests tidak menggantikan klaim tersebut.

## 9. Human Evaluation Readiness (Phase 7)

| Aspek | Aktual sesi ini |
|---|---|
| Responden PRD §7 nyata | **0** (tidak ada berkas output pilot di storage Laravel) |
| Anotasi offline A/B/blinded | 169 baris per berkas; **`relevance_score` terisi 0/169** pada ketiganya; template 299 baris terisi **0/299** |
| Instrumen | Protokol + harness + template 27 kolom (header saja, 0 baris) siap — lihat `HUMAN_EVALUATION_PROTOCOL.md` |
| Kriteria responden | Masih belum didefinisikan di PRD/EVALUATION (keputusan pemilik) |
| Consent & perlindungan `<18` | Gate in-app ada; proses formulir fisik UNVERIFIED (prosedural tim) |
| Retention & legal basis | Belum ditetapkan |
| Rencana analisis Precision@3/NDCG@3 | Skrip skoring anotasi siap (`human_annotations.py`), belum dijalankan; metrik pilot Wilcoxon/bootstrap belum ada kode |

Tidak ada responden/label sintetis yang dibuat sesi ini. **F-01 tetap OPEN.**

## 10. Remaining Risks

- **F-07 OPEN:** satu drift check live tidak berjalan; risiko tertutup sebagian oleh bukti hash HEAD ≡ salinan Python, tetapi drift masa depan pada jalur live tidak akan terdeteksi sampai pemilik memutuskan pemulihan/migrasi.
- **Browser interaktif belum terverifikasi:** regresi UI (Inertia/SPA) hanya ter-cover backend + satu screenshot login; perubahan preferensi via UI, empty/error states, dan detail outfit belum dibuktikan pada klik nyata.
- **Ruff repo-wide kotor secara pre-existing** (15 E501 taxonomy + 24 file format) — bukan regresi sesi ini, tetapi menghalangi gerbang kualitas repo-wide sampai pemiliknya membersihkan.
- **Seluruh kedua repo masih tanpa commit** (Python 225 file untracked; Laravel untracked teammate) — `git diff --check` tidak membuktikan apa pun untuk tracked changes; risiko kehilangan pekerjaan tetap ada sampai pemilik melakukan commit yang disengaja.
- **MySQL concurrency suite belum terverifikasi** (10 skip) — perilaku konkurensi pada MySQL nyata masih mengandalkan bukti sesi-sesi sebelumnya, bukan sesi ini.
- **F-01:** tanpa data manusia, setiap klaim kualitas pengguna nyata tetap tidak sah.

## 11. Changed Files (sesi validasi ini)

- **Baru:** `docs/AI/post-b2-validation/POST_B2_VALIDATION_REPORT.md` (laporan ini); `docs/AI/post-b2-validation/evidence/login-page-headless-chrome.png`.
- **Diperbarui:** `docs/AI/README.md` (baris indeks laporan ini).
- **Sementara (dihapus sesudah sesi, tidak masuk repo):** venv uv `/tmp/opencode/nv02-venv`, DB SQLite `/tmp/opencode/skinfit_e2e.sqlite`, artefak HTTP di `/tmp/opencode/`.
- **Tidak diubah:** seluruh source Python & Laravel, kontrak B-2, file teammate, dependency configuration. Server `php artisan serve` sesi ini sudah dimatikan.

## 12. Final Status and Next Actions

**READY WITH LIMITATIONS.**

- **Pemilik Laravel:** putuskan F-07 (restore dari HEAD atau commit migrasi `data-pipeline/`); sediakan environment MySQL bila 10 test konkurensi ingin hijau penuh; bersihkan ruff repo-wide bila gerbang itu diinginkan.
- **Pemilik proyek:** tetapkan kriteria inklusi responden, retensi, dan jalankan consent fisik `<18` sebelum pengumpulan data manusia pertama (F-01).
- **Tim QA/demo:** pasang Playwright sebagai dependency dev yang disengaja, seed DB demo penuh, dan jalankan klik-E2E `/planner` + `/planner/v2` + comfort profile + history/detail (V0 & V2) — bukti pada §8 adalah render login + HTTP-level, bukan pengganti itu.
- **Kedua repo:** commit yang disengaja oleh pemilik masing-masing (sesi ini tidak commit apa pun).
- B-2 tidak memerlukan tindakan lanjutan kecuali pemantauan: statusnya **IMPLEMENTED + TESTED + INTEGRATED (eksperimental)** dan terisolasi dari production.
