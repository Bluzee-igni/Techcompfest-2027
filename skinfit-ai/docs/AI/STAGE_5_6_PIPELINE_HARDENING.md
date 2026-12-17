# Stage 5.6 — Pipeline Hardening & Reliability Audit

Audit & hardening pipeline AI User Profile Inference (Stage 5.2–5.5) tanpa fitur baru. **Status: IMPLEMENTED AND VERIFIED** untuk cakupan tahap ini, dengan batasan yang dinyatakan di §9–§10.

## 1. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal | 50 baris (3 modified teammate + penghapusan `data-pipeline/` pihak lain + untracked Stage 4/5) | 11 entri untracked teratas |
| DB verifikasi | MySQL **8.4.13** instance lokal terisolasi (datadir `/tmp`, port 3307; dimatikan + dihapus) dan SQLite memori/berkas | — |

## 2. Contract Audit

Field-per-field model Python vs klien/validator Laravel vs desain B-1 — **tidak ditemukan kontradiksi**, setelah tiga penutupan sesi ini:

1. **`contract_version` wajib tanpa default** di request dan response; ketiadaan/salah → `409 contract_version_mismatch` khusus path infer (pemetaan handler validasi), field lain tetap `422`.
2. **`expected_taxonomy_version` kini ditegakkan `infer_from_contract`** (sebelumnya diabaikan diam-diam) → `ValueError("taxonomy_version_mismatch")` yang dipetakan route ke `409`.
3. **Presedensi explicit** kini diresolve lewat taxonomy (sebelumnya perbandingan string mentah — alias `Katun` tidak akan men-suppress bucket `cotton`).

Seluruh field lain (batch/revisi/cutoff/scope/evidence/evaluations) terverifikasi sama di model, klien, validator, dan dokumen. `retryable` tetap absen dari kode (OPEN, tak ditambahkan). Laravel tidak mendefinisikan `ErrorResponse` saingan; pola error existing dipertahankan.

## 3. Concurrency Test Results

`SnapshotReconciliationMySqlConcurrencyTest` (baru, 3 tests) — dua proses PHP OS-level paralel terhadap MySQL bersama:

| Skenario | Hasil |
|---|---|
| `base_revision` sama, batch berbeda | Tepat satu applied; lainnya `StaleProfileRevisionException`; revisi akhir 2, log revisi 2 |
| Pembuatan profil pertama bersamaan | Tepat satu profil & satu baris inferred; yang kalah ditolak bersih (bukan `QueryException` mentah) |
| `batch_id` sama paralel | Satu applied + satu `deduplicated:true`; 1 baris inferred, 1 log revisi |

Fix yang diperlukan dan terbukti oleh test RED→GREEN pertama: race pembuatan-pertama sebelumnya meledak sebagai `UniqueConstraintViolationException` mentah pada `ai_user_profiles_user_id_unique`. `SnapshotReconciliationService` kini membungkus penerapan dalam loop retry transaksional terbatas (maks 3, backoff) khusus unique/transient — percobaan ulang masuk jalur dedupe/revision yang bersih.

Batasan representasi: dua proses lokal pada satu instance MySQL 8.4.13; contention massal tidak direplikasi (§9).

## 4. Retention Lifecycle

Evaluator kandidat di Laravel (`SnapshotReconciliationService::retentionCandidates`) — **baca-saja, tanpa penghapusan apa pun**:

- Kandidat hanya status `stale`/`superseded` dengan `status_since` melewati ambang (bawaan **90 hari**, parameter konfigurasi awal PROPOSED — bukan hasil kalibrasi).
- `valid` tak pernah kandidat, berapa pun umurnya.
- Evaluator tidak menyentuh `ai_profile_revisions` (metadata bertahan independen) dan tidak memutasi snapshot.
- Tidak ada penjadwal penghapusan yang dibuat pada tahap ini; penghapusan fisik adalah keputusan operasional berikutnya (D-3b).

Python simulator selaras: `retention_candidates` di library menggunakan aturan yang sama persis (`status_since < cutoff`, strict).

## 5. Evidence Aggregation Audit

Orkestrator Laravel terverifikasi terhadap kontrak: hanya interaksi v2 ≤ cutoff; baris pilot-context dilewati; `replaced`/unknown tak berkontribusi; snapshot kosong tak berkontribusi; bucket cuaca dari suhu numerik (string numerik diterima) atau tag dikenal; streak dihitung per-key secara kronologis. Test tepi baru: event berlabel replaced tak pernah menjadi evidence negatif (termasuk dengan konteks suhu), dan snapshot atribut absen menghasilkan evidence kosong (bukan tebakan).

## 6. Privacy Audit

- Jalur Laravel→Python: pseudonim HMAC saja;ektor tidak mengirim email/nama/user-id mentah, `outfit_id`, konteks bebas, atau riwayat. Test menangkap payload dan menegaskan ketiadaan `@`/identifier mentah.
- HMAC secret hanya dari env; tak ada secret di source, log, atau respons uji (pesan exception bersih dari token pada test klien sebelumnya).
- Python tidak menyimpan apa pun lintas-request; `user_ref` hanya diecho untuk korelasi.
- Residual: pseudonim linkable-reset-per-dataset (sama seperti catatan ekstraksi); timestamp presisi-detik pada evidence agregat tetap lebih informatif daripada presisi dataset eksperimen — keputusan presisi ekspor adalah D-3a yang sudah DECIDED untuk dataset, bukan untuk jalur profil ini.

## 7. Test Suite Reconciliation

Selisih hitungan historis Python (374 pada laporan Stage 5.5 vs 394 di Stage 5.2 dan seterusnya) **terjelaskan sepenuhnya oleh penambahan test**, bukan perubahan koleksi/config: 374 adalah basis sebelum 20 HTTP endpoint tests Stage 5.2 ditambahkan (374+20=394); angka 394 itu sendiri adalah hasil run penuh terakhir sebelum sesi ini dan terkonfirmasi identik pada run sesi ini. Tidak ada test yang dihapus/dilemahkan untuk mencapai angka mana pun sesi ini (satu test helper diperbaiki scope-nya per-pengguna — asersi yang sama, kini benar di DB bersama).

## 8. Test Results

| Uji | Hasil aktual sesi ini |
|---|---|
| Laravel: retry classification unit | 8 passed (sesi 4.2.2, tak berubah) |
| Laravel: MySQL concurrency (interaksi 7 + snapshot 3) | **passed pada MySQL 8.4.13** |
| Laravel: persistence + orkestrasi + harness (sqlite) | **passed** (11 + 6 tests sesi ini terverifikasi terpisah) |
| **Laravel full suite @ MySQL testing** | **259 passed, 0 failed, 2273 assertions** (238 sebelum sesi ini + test baru) |
| Python: reconciliation + inference contract | **56 passed** gabungan |
| Python full suite (tanpa env) | **394 passed, 16 skipped** |
| `mypy src tests` | **Success, 86 files** |
| Ruff (file tersentuh) | **lulus** |

Satu kegagalan suite-penuh perantara (kontaminasi data antar-test pada DB MySQL bersama: helper test persistensi yang tak ter-scope ke penggunanya sendiri) diperbaiki di akarnya pada helper test tersebut, lalu suite penuh diulang hijau — dibukukan di sini agar tidak ada kesan suite selalu hijau.

## 9. Known Limitations

- Konkurensi diverifikasi dua-proses lokal; beban produsen sebenarnya tidak direplikasi.
- Retensi fisik belum terjadwal (evaluator kandidat saja); durasi final D-3b menunggu pemilik.
- Ambang bukti tetap PROPOSED tanpa kalibrasi data nyata.
- Batas ukuran body pada jalur inferensi mengikuti middleware existing (1 MiB, berbasis `Content-Length`); body chunked tak terukur.
- Utang lint repo lama (15 E501 taxonomy + 11 notebook) tak disentuh.

## 10. Files Changed

**Laravel (baru):**
- `tests/Feature/SnapshotReconciliationMySqlConcurrencyTest.php`

**Laravel (diubah):**
- `app/Services/Python/SnapshotReconciliationService.php` — retry transaksional terbatas untuk unique/transient; evaluator kandidat retensi baca-saja.
- `tests/Feature/SnapshotReconciliationPersistenceTest.php` — helper ter-scope per pengguna (isolasi DB bersama).
- `tests/Feature/ProfileInferenceOrchestrationTest.php` — test tepi evidence (replaced, snapshot absen).

**Python:** hanya dokumen ini. Tidak ada perubahan kode Python sesi ini selain laporan.

## 11. Pipeline Readiness Assessment

**IMPLEMENTED AND VERIFIED** untuk cakupan hardening ini: kontrak konsisten tiga lapis (model, klien, persistensi), konkurensi snapshot terbukti paralel pada MySQL termasuk race pembuatan-pertama, retensi aman sebagai evaluator non-destruktif, privasi terjaga di seluruh jalur, dan regresi penuh kedua repo hijau tanpa melemahkan satu pun test. Keputusan yang tetap terbuka (D-1b timeout numerik, D-1c `retryable`, B-1..B-6, O-7, P-1, durasi retensi final D-3b, ambang D-2) tercatat di register dokumen-dokumen sebelumnya dan tidak diubah oleh tahap ini. Tidak ada commit/push.
