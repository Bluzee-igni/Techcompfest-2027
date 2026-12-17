# Stage 4.3.1 — Skipped Test Audit (14 Tests)

Investigasi read-only: tidak ada kode produksi/test yang diubah, tidak ada skip yang dilemahkan. Metode: `pytest -v -rs` tanpa env, lalu `SKINFIT_LARAVEL_REPO=/home/lalita/Projects/Techcompfest-2027 pytest -q -rs`, plus pembacaan mekanisme marker di source test.

## 1. Ringkasan Hasil

| Run | Hasil |
|---|---|
| Tanpa `SKINFIT_LARAVEL_REPO` | **236 passed, 14 skipped, 0 failed** |
| Dengan `SKINFIT_LARAVEL_REPO=/home/lalita/Projects/Techcompfest-2027` | **250 passed, 0 skipped, 0 failed** (rc=0) |

**Seluruh 14 test yang ter-skip pada run pertama berjalan dan lulus pada run kedua.** Tidak ditemukan `ENVIRONMENT ISSUE`, `TEST ISSUE`, atau `UNRESOLVED` yang menyebabkan skip tidak sah pada mesin ini; semua 14 berklasifikasi **EXPECTED** (gerbang environment eksternal yang disengaja).

Prasyarat lokal terverifikasi ada: checkout Laravel (`3ef5047…`), `php` 8.5.4 (`/usr/bin/php`), dataset 171 MB + `integration_summary.json` + `data-pipeline/mappings.py` di storage/path-nya, dan `vendor/autoload.php` untuk harness.

## 2. Daftar 14 Test yang Dilewati

| # | Node ID | File | Marker (file:line) |
|---|---|---|---|
| 1 | `tests/taxonomy/test_dataset_parity.py::test_live_recount_matches_frozen_fixture` | `test_dataset_parity.py:145` | `@needs_dataset` |
| 2 | `tests/taxonomy/test_dataset_parity.py::test_live_downgrade_product_ids_are_traceable` | `test_dataset_parity.py:175` | `@needs_dataset` |
| 3 | `tests/taxonomy/test_dataset_parity.py::test_live_counts_match_integration_summary` | `test_dataset_parity.py:211` | `@needs_dataset` |
| 4 | `tests/taxonomy/test_golden_harness.py::test_runner_reproduces_laravel_test_oracles` | `test_golden_harness.py:8` | `@needs_php` |
| 5 | `tests/taxonomy/test_golden_harness.py::test_runner_list_matches_laravel_safety_oracle` | `test_golden_harness.py:28` | `@needs_php` |
| 6 | `tests/taxonomy/test_taxonomy_data.py::test_frozen_inventory_equals_live_php_config` | `test_taxonomy_data.py:81` | `@needs_php` |
| 7 | `tests/taxonomy/test_taxonomy_drift.py::test_live_php_config_has_no_drift_from_frozen_inventory` | `test_taxonomy_drift.py:139` | `@needs_php` |
| 8 | `tests/taxonomy/test_taxonomy_drift.py::test_live_mappings_has_no_drift_from_frozen_inventory` | `test_taxonomy_drift.py:157` | `@needs_mappings` |
| 9 | `tests/test_cross_repo_harness.py::test_laravel_serialized_payload_ranks_per_golden_expectation[01-single-material-preferred-match-False]` | `test_cross_repo_harness.py:132` | `@needs_laravel_php` |
| 10 | `…[03-percentage-composition-transported-not-scored-False]` | sama | `@needs_laravel_php` |
| 11 | `…[04-multiple-sections-flattened-by-sender-True]` | sama | `@needs_laravel_php` |
| 12 | `…[08-avoided-material-exclusion-False]` | sama | `@needs_laravel_php` |
| 13 | `tests/test_cross_repo_harness.py::test_laravel_taxonomy_pin_mismatch_surfaces_as_python_409` | `test_cross_repo_harness.py:177` | `@needs_laravel_php` |
| 14 | `tests/test_cross_repo_harness.py::test_reason_codes_preserved_end_to_end` | `test_cross_repo_harness.py:196` | `@needs_laravel_php` |

## 3. Alasan Setiap Skip

Mekanisme (dikonfirmasi dari source, bukan tebakan):

| Marker | Definisi | Kondisi lolos |
|---|---|---|
| `needs_php` (`tests/taxonomy/helpers.py:19-21`) | `skipif(not HAVE_PHP)`, `HAVE_PHP = bool(SKINFIT_LARAVEL_REPO and shutil.which("php"))`, alasan `"needs php and SKINFIT_LARAVEL_REPO"` | env var terisi **dan** binary `php` di PATH; test lalu menjalankan PHP runner terhadap checkout itu |
| `needs_dataset` (`test_dataset_parity.py:37-39`) | `skipif(not (DATASET and DATASET.is_file()))`, `DATASET = <repo>/storage/app/datasets/unified/processed/result_unified_data_v2.json` | env var terisi **dan** berkas dataset 171 MB ada |
| `needs_mappings` (`test_taxonomy_drift.py:28-30`) | `skipif(not (MAPPINGS_LIVE and is_file))` untuk `data-pipeline/mappings.py` | env var terisi **dan** berkas mappings ada (tertrack di git Laravel) |
| `needs_laravel_php` (`test_cross_repo_harness.py:29-31`) | `skipif(not (repo and vendor/autoload.php ada dan php ada))` | env var + dependensi terpasang (`vendor/`) + php; test me-bootstrap Laravel untuk menjalankan serializer asli |

Per-test (ringkas; kondisi = markernya):

1. **Recount dataset** — butuh dataset live untuk ekstraksi ulang streaming vs fixture G6.
2. **Downgrade traceable** — butuh dataset live untuk 13 product ID.
3. **Integration summary** — butuh `integration_summary.json` di folder dataset yang sama.
4. **Golden harness (normalize oracles)** — butuh PHP runner (`tools/golden/php_runner.php`) melawan source Laravel asli.
5. **Golden harness (list safety oracle)** — sama.
6. **Frozen inventory = live PHP config** — butuh dump PHP live `config/material_aliases.php`.
7. **Live PHP config drift** — sama (jalur drift).
8. **Live mappings drift** — butuh import `mappings.py` live (tanpa PHP; file tracked).
9. **Bridge golden 01** — butuh bootstrap Laravel untuk serializer asli.
10. **Bridge golden 03** — sama; memverifikasi percentage terangkut.
11. **Bridge golden 04** — sama; memverifikasi flattening sections.
12. **Bridge golden 08** — sama; memverifikasi exclusion end-to-end (serializer→engine).
13. **Bridge taxonomy pin** — sama; memverifikasi pin mismatch → `409`.
14. **Bridge reason codes** — sama; memverifikasi `preferred_material_match` bertahan lintas repo.

Tanpa env, alasan `-rs` yang tercetak persis: `needs dataset and SKINFIT_LARAVEL_REPO` (×3), `needs php and SKINFIT_LARAVEL_REPO` (×4), `needs data-pipeline/mappings.py under SKINFIT_LARAVEL_REPO` (×1), `needs SKINFIT_LARAVEL_REPO with vendor/ and php binary` (×6). `--strict-markers/--strict-config` aktif (`pyproject.toml`) sehingga marker tak terdaftar akan error keras, bukan skip senyap.

## 4. Perbandingan Pengujian Tanpa dan Dengan Environment Laravel

| Aspek | Tanpa env | Dengan `SKINFIT_LARAVEL_REPO` |
|---|---|---|
| Hasil | 236 passed, **14 skipped**, 0 failed | **250 passed, 0 skipped**, 0 failed |
| 14 node di §2 | SKIPPED (alasan di §3) | **PASS semua** |
| Yang terbukti | Suite hermetis: skema, engine, taxonomy vs fixture beku, API contract, config | Tambahan: oracle PHP hidup, recount dataset 171 MB, drift mappings live, serializer Laravel asli → respons Python |
| Waktu | ~0.8 dtk | ~7.4 dtk |

Ringkasan `-rs` pada run live tidak memuat baris SKIPPED sama sekali — konsisten dengan `0 skipped`.

Catatan environment yang relevan untuk reproduksi di mesin lain:

- `data-pipeline/mappings.py` **tertrack** di git Laravel → selalu ada pada clone normal.
- Dataset `result_unified_data_v2.json` **untracked + gitignored** di Laravel (artefak lokal 171 MB, bukan isi repo). Clone Laravel segar **tidak** memilikinya → test 1–3 akan tetap skip meskipun env var terisi, sampai dataset diprovisi. Ini perilaku gerbang yang benar (bukan bug), tetapi wajib dicatat sebagai prasyarat lane live.
- `vendor/` (dependensi PHP terpasang) dibutuhkan khusus oleh 6 test bridge; tanpa `composer install` di checkout Laravel, mereka skip meskipun env+php ada.

## 5. Klasifikasi Temuan

| # (dari §2) | Klasifikasi | Dasar |
|---|---|---|
| 1–3 (dataset) | **EXPECTED** | Gerbang `needs_dataset` yang disengaja; dengan dataset terprovisi semua PASS. Di clone segar tanpa dataset, skip adalah perilaku benar. |
| 4–7 (PHP oracle/drift) | **EXPECTED** | Gerbang `needs_php` (env+php). Keduanya terpenuhi di mesin ini → PASS. |
| 8 (mappings live) | **EXPECTED** | Gerbang `needs_mappings`; file tracked tersedia → PASS. |
| 9–14 (cross-repo bridge) | **EXPECTED** | Gerbang `needs_laravel_php` (env+vendor+php) untuk menjalankan serializer asli; terpenuhi → PASS end-to-end. |

Tidak ada test yang diklasifikasikan `ENVIRONMENT ISSUE` (prasyarat yang seharusnya trepenuhi ternyata tidak — semua prasyarat lokal terverifikasi ada), `TEST ISSUE` (tidak ditemukan marker/config salah; perlengkapan skip berfungsi persis seperti dimaksud, dibuktikan oleh transisi skip→pass semata dengan penambahan env), atau `UNRESOLVED`.

Satu observasi non-defect (diagnostik): pesan `needs_php` menggabungkan dua sebab (env belum terisi vs php tak ada) menjadi satu string — cukup untuk audit ini karena keduanya terpenuhi; pemisahan pesan adalah peningkatan opsional, bukan perbaikan yang diperlukan (lihat §6).

## 6. Rekomendasi Perbaikan

Tidak ada perbaikan yang diperlukan untuk kebenaran hasil; rekomendasi bersifat operasional (tidak diimplementasikan pada investigasi ini):

1. **Pertahankan marker apa adanya.** Jangan menghapus/melemahkan skip; mereka adalah gerbang environment yang benar.
2. **Adopsi dua lane CI yang eksplisit:** (a) lane cepat tanpa env — harapkan `14 skipped` dan dokumentasikan sebagai subset hermetis; (b) lane live — sediakan checkout Laravel + `php` + `vendor/` **dan dataset terprovisi** (artefak 171 MB, karena gitignored), set `SKINFIT_LARAVEL_REPO`, dan **gagalkan lane bila ada skip** (mis. asersi teks `0 skipped`) agar regresi live tak kembali menjadi senyap.
3. **Provisi dataset** di lingkungan live harus disengaja (salin/mount artefak), karena clone Laravel biasa tidak membawanya — tanpa langkah ini lane live akan menampilkan 3 skip dataset yang tampak seperti masalah padahal murni ketiadaan artefak.
4. Opsional (diagnostik): pecah pesan `needs_php` menjadi dua alasan terpisah (env kosong vs binary php hilang) agar kegagalan environment terbaca tanpa membuka source. Prioritas rendah; tidak mengubah perilaku lolos/gagal.
5. Catat versi PHP yang menjadi oracle live (saat ini 8.5.4 lokal; production family 8.4 — lihat R1 Stage 4.2.5/4.1) di keluaran CI lane live agar paritas yang dibuktikan selalu jelas ruang lingkupnya.

## 7. Kesimpulan Validasi Test Suite

- **Dengan environment Laravel terprovisi penuh: suite tervalidasi penuh (250/250, 0 skipped).** Klaim “seluruh test lulus” hanya sah untuk konfigurasi run ini.
- **Tanpa env: suite tervalidasi untuk subset hermetisnya saja (236 passed)**; 14 test live belum terverifikasi pada konfigurasi itu dan tidak boleh diklaim lulus darinya.
- **Tidak ada defect** pada mekanisme skip maupun test-nya. Satu-satunya risiko prosedural adalah seseorang membaca hasil tanpa-env sebagai validasi penuh — dicegah dengan pelabelan dua lane di atas.

Tidak ada berkas yang diubah selain dokumen ini. Tidak ada commit/push.
