# Stage 4.2.2 — Database Retry Policy Hardening Report

## 1. Baseline Repository

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal | 3 modified teammate + untracked Stage 4.1 (idempotency, harness, migration) | 11 entri untracked teratas |
| DB verifikasi | MySQL **8.4.13** instance terisolasi sesi ini (mysqld lokal, database `skinfit_test`, port 3307; dimatikan + datadir dihapus setelah selesai) dan SQLite `:memory:`/berkas untuk lane sqlite. DB development tidak disentuh. | — |

## 2. Kondisi Retry Sebelum Perbaikan

`PreferenceAdaptationService::recordInteraction` (hasil Stage 4.1) menangkap `UniqueConstraintViolationException|QueryException` secara membabi-buta: setelah jalur dedupe dicoba, **semua** `QueryException` lain di-retry sampai 3 percobaan dengan backoff. Akibatnya error permanen (data terlalu panjang, FK violation, syntax) ikut di-retry sia-sia, dan tidak ada pembedaan transient vs permanen. Perilaku dedupe/konfliknya sendiri sudah benar dan dipertahankan.

## 3. Klasifikasi Exception

Klasifikasi baru hanya berdasarkan SQLSTATE + kode vendor MySQL/SQLite dari `errorInfo` — **tidak** pencocokan teks pesan:

| Kelas | Kondisi | Perilaku |
|---|---|---|
| Duplicate event / unique race | `UniqueConstraintViolationException` (Laravel) atau driver code MySQL `1062` | Lookup `(user_id,event_id)`: payload cocok → deduplicated; beda → konflik `409`; tak ada baris itu (race bobot event berbeda) → retry transaksional |
| Transient | SQLSTATE `40001`; MySQL `1205` (lock wait timeout) / `1213` (deadlock); SQLite `HY000` driver `5`/`6` (busy/locked) | Retry terbatas (maks 3 percobaan total, backoff 50ms×attempt) |
| Non-transient | Semua `QueryException` lain (mis. `22001`/1406 data-too-long, `23000`/1452 FK, `42000`/1064 syntax) | Langsung dilempar, tanpa retry |
| Aplikasi non-DB | Exception di luar kedua kelas di atas (termasuk konflik payload) | Tidak pernah tertangkap handler retry |

## 4. Implementasi yang Diubah

Hanya `app/Services/Recommendation/PreferenceAdaptationService.php`:

- Method baru `isTransientDatabaseError(QueryException)` dan `isUniqueViolation(Throwable)` sesuai tabel §3.
- Catch kini: (1) jalur dedupe/konflik untuk duplicate event apa adanya; (2) bila bukan unique dan bukan transient → `throw` segera; (3) bila layak retry → retry keseluruhan transaksi (rollback terjamin sebelum percobaan berikutnya) sampai batas 3.
- Perilaku legacy tanpa `event_id`, delta, clamp, dan respons controller **tidak berubah** selain hilangnya retry sia-sia pada error permanen.

## 5. Test Transient Error

- Unit klasifikasi (`tests/Unit/DatabaseRetryClassificationTest.php`, 8 tests): deadlock `40001/1213` → transient; lock-wait `HY000/1205` → transient; `40001/0` → transient; SQLite busy/locked `HY000/5,6` → transient; deteksi unique (instance Laravel dan `23000/1062`) benar, runtime exception bukan.
- Integrasi MySQL `test_lock_wait_transient_retries_until_released`: proses eksternal menahan `SELECT … FOR UPDATE` pada baris bobot selama ±3 dtk; pemanggil dengan `innodb_lock_wait_timeout=1` gagal lock-wait pada percobaan awal lalu **berhasil pada retry** setelah kunci lepas — tepat 2 interaksi total dan bobot diterapkan sekali untuk event kedua (0.75→1.5). **PASS** (bagian dari run 7-test di bawah, stabil pada run berulang).

## 6. Test Non-Transient Error

- Unit: data-too-long (`22001/1406`), FK (`23000/1452`), syntax (`42000/1064`) → **bukan** transient.
- Integrasi: `test_foreign_key_violation_fails_without_partial_write` (MySQL) — `outfit_id` tak ada → `QueryException` FK, **0 interaksi dan 0 bobot** tersimpan.
- Rollback permanen: `test_failed_weight_insert_rolls_back_interaction` tetap hijau — nilai atribut 200 char gagal di MySQL strict, tak ada baris parsial.

## 7. Idempotency dan Transaction Integrity

- Duplicate event (sekuensial dan paralel, SQLite + MySQL): satu baris, satu delta, satu sisi `deduplicated:true`.
- Konflik payload (type/catalog/outfit berbeda): tepat satu pemenang, satu konflik, satu delta total.
- Event berbeda material sama secara paralel: dua baris, satu baris bobot, bobot adalah jumlah kedua delta (tak ada lost update — retry transaksional menutup race `firstOrNew` pada unique index bobot).
- Kegagalan permanen: rollback penuh (interaksi dan bobot nihil).

## 8. Regression Test Results

| Command | Hasil aktual |
|---|---|
| `phpunit tests/Unit/DatabaseRetryClassificationTest.php` | **8 passed** |
| `phpunit tests/Feature/RecommendationInteractionMySqlConcurrencyTest.php` (MySQL 8.4.13) | **7 passed** (2 run berurutan hijau) |
| `phpunit tests/Feature/RecommendationInteractionIdempotencyTest.php tests/Feature/RecommendationInteractionConcurrencyTest.php tests/Unit/PythonContractHarnessTest.php` (sqlite memori) | termasuk dalam full suite yang hijau di bawah; pada lane sqlite terpisah berkas-berkas ini hijau pada sesi 4.2.1 |
| **Full PHPUnit suite** (`vendor/bin/phpunit --no-coverage`, MySQL testing) | **209 passed, 0 failed, 2265 assertions** |
| Python `pytest tests -q` | **258 passed, 14 skipped** (tanpa env; live 272 pada sesi 4.2.1 — tak ada perubahan Python sesi ini selain tak ada) |
| `mypy src tests` | **Success, 57 files** |
| `ruff check` file tersentuh sesi ini | lulus (repo penuh tetap 26 = baseline, dibuktikan pada 4.2.1) |

Kegagalan perantara yang ditemukan dan diperbaiki selama sesi (bukan disembunyikan): test konkurensi SQLite semula mencemari environment proses induk (`putenv`) hingga mematahkan test MySQL berikutnya dalam run yang sama — diperbaiki dengan env anak eksplisit; suite penuh lalu hijau 209/209.

## 9. File yang Berubah

**Laravel:**
- Diubah: `app/Services/Recommendation/PreferenceAdaptationService.php` (klasifikasi + retry terseleksi), `tests/Feature/RecommendationInteractionConcurrencyTest.php` (isolasi env anak).
- Baru: `tests/Unit/DatabaseRetryClassificationTest.php`; `tests/Feature/RecommendationInteractionMySqlConcurrencyTest.php` bertambah dua skenario (lock-wait retry, FK non-transient).

**Python:** tidak ada perubahan kode sesi ini selain laporan ini (`docs/AI/stage-4.2/STAGE_4_2_2_RETRY_POLICY_HARDENING_REPORT.md`); suite Python dijalankan ulang hanya sebagai bukti non-regresi.

## 10. Known Limitations

- Konkurensi terverifikasi pada instance MySQL 8.4.13 lokal dua-proses; deadlock timing produksi nyata (banyak koneksi, beberapa tabel) tidak direplikasi — mekanisme retry per-kelas errorlah yang dibuktikan, bukan perilaku di bawah beban produsen.
- Klasifikasi transient mencakup kode yang diketahui (40001/1205/1213/SQLite 5/6); error vendor baru di luar daftar itu diperlakukan non-transient (fail-fast) secara konservatif.
- Batas retry (3) dan backoff dipilih sebagai kebijakan sesi Stage 4.1 yang dipertahankan; kalibrasi bebannya bukan bagian tahap ini.

## 11. Final Acceptance Status

**PASS**

Kriteria terpenuhi dengan bukti eksekusi: retry tidak lagi menelan semua `QueryException`; transient/non-transient terklasifikasi via SQLSTATE/vendor code (unit + integrasi lock-wait nyata); duplicate event tetap idempotent termasuk jalur race; konflik payload tetap benar; rollback terbukti penuh; nol regresi (full Laravel 209/209 di MySQL testing, Python 258 passed). Batas-batas §10 dinyatakan — keterbatasan representasi environment, bukan kegagalan terbuka. Tidak ada commit/push.
