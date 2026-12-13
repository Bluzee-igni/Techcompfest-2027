# Stage 4.2.1 — Final Acceptance Gap Closure Report

Penutupan celah verifikasi terakhir Stage 4.2 tanpa fitur baru dan tanpa perubahan kontrak B-1..B-6. Setiap hasil di bawah berasal dari eksekusi sesi ini; yang tidak dijalankan dinyatakan terus terang.

## 1. Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal sesi | 3 modified teammate + untracked (pilot-eval; Stage 4: harness, idempotency, migration) | 11 entri untracked teratas |
| Status akhir | 22 baris (awal sesi ini setelah Stage 4.1) + file sesi ini di §8; file teammate identik | identik |
| Environment uji | PHP 8.5.4; MySQL **8.4.13 instance terisolasi lokal** (datadir/socket/port khusus sesi, kredensial ephemeral tak masuk source; Docker daemon tak terakses) + SQLite memori untuk lane sqlite | Python 3.12.16, `uv` |

## 2. MySQL Conflict Concurrency

Dua proses PHP paralel (`proc_open`, bootstrap Laravel penuh, koneksi MySQL bersama pada database testing khusus) — berkas `tests/Feature/RecommendationInteractionMySqlConcurrencyTest.php`, kini 5 tests:

| Skenario | Hasil aktual |
|---|---|
| Event sama, payload identik (2 proses) | **PASS** — 1 baris, tepat satu delta (bobot 0.75), satu `deduplicated:false`, satu `true` |
| Event sama, `catalog_version` berbeda (paralel) | **PASS** — 1 sukses, 1 konflik `InteractionEventConflictException`, 1 baris, bobot 0.75 |
| Event sama, `outfit_id` berbeda (paralel) | **PASS** — pola sama (1 sukses, 1 konflik) |
| Event berbeda, produk/material sama (paralel) | **PASS** — 2 baris, 1 baris bobot, bobot 1.5 (tak ada lost update) |
| Stabilitas | Run berurutan **3× hijau** untuk berkas ini (5 tests, 27 assertions pada run terakhir) |

Batasan representasi yang dinyatakan: konkurensi dua-proses lokal pada MySQL 8.4.13 (bukan Docker, bukan beban production); mekanisme yang dibuktikan adalah unique index `(user_id,event_id)` + catch-and-reread + retry transaksional, yang bersifat agnostik-DB.

## 3. Transaction Rollback

Bukti dari test baru `test_failed_weight_insert_rolls_back_interaction` (MySQL, strict mode): payload dengan `attribute_value` 200 karakter melampaui `varchar(128)` → insert bobot gagal setelah retry terbatas → **seluruh transaksi rollback**: 0 baris interaksi, 0 baris bobot. Tak ada perubahan parsial yang tertinggal.

Audit retry atas temuan sesi ini: implementasi awal hanya menangkap unique-violation untuk jalur dedupe; race pada **baris bobot adaptif** (dua event berbeda, atribut sama) menggulung transaksi kedua secara permanen. Perbaikan (terbukti oleh test distinct-events paralel): seluruh transaksi dibungkus retry terbatas (maks 3 percobaan, backoff 50ms×attempt) khusus untuk `UniqueConstraintViolationException|QueryException`; konflik `event_id` tetap dilempar sebagai konflik (bukan di-retry membabi-buta); exception non-database tidak tertangkap. Tidak ada partial transaction dan tidak ada duplicate weight pada seluruh skenario yang diuji.

## 4. Retry Behavior

- Duplicate event setelah sukses: lookup eksisting di dalam transaksi berikutnya → `deduplicated:true`, delta tidak diterapkan lagi (teruji sekuensial + paralel).
- Transient (unique race): retry internal berhasil pada percobaan berikutnya (teruji paralel distinct-events).
- Batas maksimal: kegagalan persisten (rollback test) berhenti setelah 3 percobaan dan melempar error asli — nol baris tersimpan.
- Non-transient (konflik payload): langsung `409`/exception konflik, tidak di-retry sebagai sukses.

## 5. Python Integration Harness

- Full suite dengan `SKINFIT_LARAVEL_REPO=/home/lalita/Projects/Techcompfest-2027`: **272 passed, 0 failed, 0 skipped** (rc=0) — termasuk 6 bridge test lintas-repo (serializer PHP asli → TestClient), recount dataset, drift PHP+mappings live.
- Tanpa env: 258 passed, 14 skipped (gerbang yang sama seperti audit 4.3.1 — semuanya EXPECTED).
- Perbaikan yang mendukung ini pada sesi ini bersifat library-internal Python (di bawah), tanpa perubahan kontrak HTTP.

## 6. Ruff Baseline Comparison

`ruff check .` saat ini: **26 errors — identik lokasi-ke-lokasi dengan baseline 15 + 11 notebook** yang didokumentasikan pada Stage 4.2:

- 15 × E501 pada berkas taxonomy lama (`helpers.py:27-28`, `test_golden_harness.py:16,23,30`, `test_matching.py:1`, `test_normalizer.py:31`, `test_normalizer_invariants.py:40`, `test_registry.py:1,101,146`, `test_taxonomy_data.py:67,72,73`, `test_text.py:23`) — daftar yang sama persis.
- 11 pada dua notebook Stage 4.4 sesi sebelumnya (mtime mendahului sesi ini).
- **0 error baru**; file yang disentuh sesi ini bersih (`ruff check`/`format --check` lulus, mypy strict Success). Tidak ada konfigurasi lint yang diubah untuk menyembunyikan apa pun.

## 7. V0 Traceability

Pemetaan klaim → test aktual (semua dijalankan sesi ini pada MySQL testing):

| Klaim V0 | Test pembukti (berkas::method) |
|---|---|
| V0 interaction recording (semua tipe + inspect/reset) | `RecommendationInteractionApiTest::test_records_all_five_interaction_types_and_supports_inspect_and_reset` |
| Kepemilikan outfit pada pencatatan | `RecommendationInteractionApiTest::test_rejects_foreign_outfit_ownership_on_interaction_recording` |
| V0 recommendation pipeline + determinisme | `SkinAwareBackendTest::test_outfit_recommendation_pipeline_end_to_end`, `::test_outfit_recommendation_deterministic_ranking`, `::test_outfit_recommendation_handles_incomplete_profile_status`, `::test_outfit_recommendation_handles_null_weather` |
| V0 hard filter/avoidance | `SkinAwareBackendTest::test_hard_filter_excludes_avoid_recommended_garments` |
| Preference adaptation (sesi ini menyentuh service-nya) | `tests/Unit/PreferenceAdaptationServiceTest.php` (seluruh berkas dalam run terarah) |
| V0 outfit persistence & history/detail | `SkinAwareHttpTest::test_outfit_store_saves_outfit_and_redirects`, `::test_outfit_history_and_show_page_and_delete`; `Fase1AndFase2HardeningTest` (feedback validation, exclude garments) |
| Pemisahan data V0/V2 | Skema `catalog_version` + kolom terpisah terverifikasi pada audit 4.1/4.2; jalur simpan V0 tak tersentuh diff sesi ini |

Hasil run terarah: interaction API + SkinAwareBackend + Fase1/2 + PreferenceAdaptationService = **28 passed**; ditambah `SkinAwareHttpTest` = **19 passed**. Suite Laravel penuh (termasuk seluruh V0/V2/pilot) pada DB yang sama: **196 passed, 0 failed** (lihat laporan Stage 4.2; pada sesi ini suite penuh diulang secara terarah di atas + idempotency/concurrency, bukan full-suite penuh ketiga kalinya). Status V0: **PASS** untuk cakupan terarah + penuh sesi sebelumnya; dinyatakan dengan batas ini agar tak ada klaim berlebih.

## 8. Final Diff

**Laravel (baru):** `tests/Feature/RecommendationInteractionMySqlConcurrencyTest.php`.
**Laravel (diubah aditif):** `app/Services/Recommendation/PreferenceAdaptationService.php` (retry transaksional terbatas), `app/Services/Python/PythonRankResponseValidator.php` (penolakan ID respons duplikat — diimplementasikan pada hardening sesi sebelumnya, terverifikasi di sini), `tests/Feature/RecommendationInteractionConcurrencyTest.php` (isolasi env anak; perbaikan test itu sendiri).
**Python (baru):** laporan ini. **Python (diubah):** `features/contextual_aggregation.py` (owner wajib, cutoff `as_of`, guard bucket, urutan deterministik), `ranking/preference_inference.py` (guard masa-depan), `tests/test_contextual_preference.py` (+6 test).
Tidak ada perubahan kontrak HTTP B-1..B-6, scoring, UI, file teammate, atau database development. `git diff --check` bersih di kedua repo (scope tracked).

## 9. Remaining Limitations

- Konkurensi terverifikasi pada instance MySQL 8.4.13 **lokal dua-proses**; bentuk beban production lain (banyak koneksi, deadlock timing berbeda) tidak direplikasi. Mekanismenya agnostik-DB, tetapi klaimnya dibatasi pada bukti ini.
- Bucket adaptif tetap belum menyeberang (B-1) dan ambang tetap PROPOSED (B-3) — verifikasi ini tidak mengubah keduanya.
- Suite Laravel penuh yang dikutip berasal dari run Stage 4.2 di DB testing yang sama; sesi ini menjalankan subset terarahnya kembali (66+28+19) alih-alih seluruh suite ketiga kalinya.
- Utang lint lama (15 E501 + 11 notebook) dibiarkan apa adanya sesuai baseline.

## 10. Final Acceptance Status

**PASS WITH LIMITATIONS — READY WITH LIMITATIONS**

Kriteria yang kini terbukti dengan eksekusi sesi ini: konkurensi konflik MySQL (catalog & outfit) benar dengan tepat satu pemenang + satu `409`/konflik; rollback transaksional penuh terbukti; retry terbatas tanpa duplikasi delta; dedupe Python aman-ownership dengan invariant terverifikasi test negatif; rollup invariansi (jumlah, urutan-input, dedupe-sebelum-collapse); validasi missing-data ketat (NaN/inf/bool/string/timestamp-naive/masa-depan); regresi V0 terarah hijau; suite Python live hijau penuh (272). Limitasi yang tersisa adalah keterbatasan representasi environment (MySQL lokal dua-proses, bukan production) dan keputusan pemilik yang memang belum diambil (B-1..B-6, O-7) — keduanya dinyatakan, bukan disembunyikan. Tidak ada commit/push.
