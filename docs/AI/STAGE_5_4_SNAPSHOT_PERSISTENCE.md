# Stage 5.4 — Snapshot Persistence & Reconciliation (Implementation Report)

## 1. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal | 3 modified teammate + penghapusan `data-pipeline/` pihak lain + untracked Stage 4.x | 11 entri untracked teratas |
| DB verifikasi | MySQL **8.4.13** instance terisolasi lokal (datadir `/tmp`, port 3307; dimatikan + dihapus setelah verifikasi) dan SQLite untuk lane sqlite | — |

## 2. Storage Schema

Migration baru `2026_12_12_000002_create_ai_user_profile_tables` (aman terhadap data lama: tabel baru murni, tak menyentuh tabel existing):

| Tabel | Kolom kunci | Constraint |
|---|---|---|
| `ai_user_profiles` | `user_id` FK unik cascade · `schema_version` · `inference_algorithm_version` · `last_inference_at` · `revision` (default 0) · `last_batch_id` | 1 profil per pengguna |
| `ai_inferred_preferences` | profil FK cascade · dimensi konteks lengkap (`attribute_type/value`, `weather_bucket`, `activity_bucket`) · direction/tier/counts/ratios/total · `source=interaction-derived` · `status` · `algorithm_version` · `taxonomy_version` · `batch_id` · `last_evidence_at` · `status_since` | **Unique** `(profile, attribute_type, attribute_value, weather_bucket, activity_bucket)` |
| `ai_profile_revisions` | profil FK cascade · `revision` · `batch_id` · `algorithm_version` · `action` · `summary` (counts saja) · `created_at` saja | **Unique** `(profile, batch_id)`; append-only (`UPDATED_AT=null`) |

Explicit preferences tetap hanya di `comfort_profiles`; tidak ada JSON inferred di sana.

## 3. Model dan Relasi

- `AiUserProfile` — `user()` BelongsTo, `inferredPreferences()` HasMany, `revisions()` HasMany.
- `AiInferredPreference` — `profile()` BelongsTo; casts integer/float/datetime.
- `AiProfileRevision` — `profile()` BelongsTo; tanpa `updated_at`.

## 4. Reconciliation Flow

`App\Services\Python\SnapshotReconciliationService::apply(User, request, validatedResponse)`:

1. `firstOrCreate` profil AI, lalu **lock baris** (`lockForUpdate`) di dalam satu transaksi DB.
2. Di dalam transaksi yang sama: cek duplikat `batch_id` pada revision log (sudah ada → return deduplicated, tanpa perubahan), lalu cek `base_revision == revision` berjalan (tidak sama → `StaleProfileRevisionException`, rollback alami, nol penulisan).
3. Terapkan tiap `evaluations[]` sesuai outcome (§5); bucket `emitted` di-upsert dari `inferred[]` pendampingnya.
4. Transisi key absen dari snapshot (hanya batch non-kosong): superseded oleh perubahan algoritme / suppressed oleh explicit saat ini / stale hanya bila evidence batch untuk key itu sendiri melewati jendela segar.
5. Naikkan `revision`, catat `last_batch_id` + versi + `last_inference_at`, tulis satu baris revision log, commit. Kegagalan di titik mana pun = rollback penuh.

## 5. Outcome Semantics

| Outcome | Perilaku persistensi |
|---|---|
| `emitted` | Upsert baris sebagai `valid` (counts/rasio/last_evidence dari request+inferred) |
| `conflicting` / `insufficient` / `weak` | Snapshot lama **tidak berubah** |
| `stale` | Baris eksisting ditandai `stale` (tanpa baris eksisting: tidak dibuat) |
| `suppressed_by_explicit` | Baris eksisting ditandai `suppressed_by_explicit` (tanpa baris: tidak dibuat) |

Key yang tidak muncul di `evaluations[]` tidak pernah dianggap insufficient/stale/deleted oleh service ini. Batch kosong (`evaluations=[]` dan `inferred=[]`) adalah heartbeat: revisi dan metadata batch maju, nol transisi bucket — termasuk saat `algorithm_version` berbeda.

## 6. Idempotency

- Batch yang sama (`batch_id` sama untuk profil yang sama): panggilan berikutnya mengembalikan `deduplicated:true` tanpa mengubah revisi, baris, maupun log — dibuktikan test.
- Unique `(profile, batch_id)` pada revision log adalah sabuk pengaman tingkat DB di belakang pemeriksaan dalam transaksi.
- Respons Python yang gagal validasi di klien (Stage 5.3) tidak pernah mencapai service ini.

## 7. Concurrency Guarantees

- Optimistic concurrency: `base_revision` dicocokkan **setelah** row lock di dalam transaksi yang sama dengan penulisan — dua batch yang basisnya sama tak dapat keduanya berkomit: yang kedua membaca revisi baru dan ditolak sebagai stale-write.
- Unique constraints (bucket key, batch per profil) menangkap duplikasi bila pemeriksaan logika terlewat.
- **Teruji:** semantik sekuensial (duplikat, stale, konflik, rollback) pada SQLite **dan** MySQL 8.4.13; pola lock+recheck yang sama dipakai jalur interaksi yang sudah teruji konkurensi paralelnya pada 4.2.x. Rekonsiliasi paralel dua-proses khusus untuk service ini **belum** dijalankan — dinyatakan sebagai limitasi, bukan klaim.

## 8. Test Results

| Uji | Hasil aktual sesi ini |
|---|---|
| `SnapshotReconciliationPersistenceTest` (sqlite) | **10 passed** |
| Berkas yang sama pada MySQL 8.4.13 | **10 passed** |
| Laravel full suite @ MySQL testing | **247 passed, 0 failed, 2368 assertions** |
| Laravel lane sqlite terarah (extractor+idempotency+harness) | hijau sebagai bagian suite penuh |
| Python full suite (tak berubah sesi ini) | **394 passed, 16 skipped** (run sesi sebelumnya; tak ada perubahan Python sesi ini) |

Bug portabilitas yang ditemukan oleh suite penuh MySQL dan diperbaiki di akarnya: fixture test extractor lama menghasilkan `event_id` sintetis >36 karakter yang lolos di SQLite tetapi ditolak MySQL strict (`1406`) — helper kini menghasilkan UUID valid; kegagalan itu terlihat oleh suite penuh run pertama dan hilang setelah perbaikan (247/247 rerun).

## 9. Known Limitations

- Mekanisme lock/revision sama seperti pola yang terbukti pada jalur interaksi, tetapi tidak ada uji paralel dua-proses khusus service snapshot ini.
- Retention fisik (penghapusan baris stale/superseded lewat 90 hari) belum diimplementasikan sebagai job — evaluator library Python mendefinisikan kandidatnya; penghapusan terjadwal adalah pekerjaan operasional berikutnya.
- Service mengonsumsi respons yang **sudah divalidasi** klien Stage 5.3; pemanggil yang melewati klien menanggung validasi yang sama.
- Tidak ada endpoint/pemanggil produksi yang memakai service ini pada tahap ini.

## 10. Files Changed

**Laravel (baru):**
- `database/migrations/2026_12_12_000002_create_ai_user_profile_tables.php`
- `app/Models/AiUserProfile.php`, `app/Models/AiInferredPreference.php`, `app/Models/AiProfileRevision.php`
- `app/Services/Python/SnapshotReconciliationService.php`
- `app/Services/Python/Exceptions/StaleProfileRevisionException.php`
- `tests/Feature/SnapshotReconciliationPersistenceTest.php`

**Laravel (diubah aditif):**
- `tests/Feature/InteractionDatasetExtractorTest.php` (fixture event_id valid-UUID)

**Python:** hanya dokumen ini (`docs/AI/STAGE_5_4_SNAPSHOT_PERSISTENCE.md`). Tidak ada migration yang dijalankan ke database development; verifikasi MySQL memakai instance testing ephemeral yang telah dimatikan dan dihapus.
