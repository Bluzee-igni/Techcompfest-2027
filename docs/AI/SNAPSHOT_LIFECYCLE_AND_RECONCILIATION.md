# Snapshot Lifecycle & Reconciliation Design (Stage 4.4.1)

Desain lifecycle inferred-preference snapshot dan rekonsiliasi batch Laravel↔Python. Tahap ini **desain + simulator murni** (`src/skinfit_ai/experiments/reconciliation.py`, teruji 15 skenario): tidak ada migrasi, storage, endpoint, atau perubahan kontrak produksi.

Status: **DECIDED** = dibekukan di dokumen+simulator ini; **PROPOSED** = angka awal menunggu kalibrasi; **OPEN** = keputusan pemilik proyek.

## 1. Executive Summary

Python hanya mengembalikan bucket `strong`. Masalah intinya: ketiadaan bucket dalam batch baru dapat berarti lima hal berbeda (evidence kurang, stale, konflik, suppressed, atau hasil kosong yang sah), dan menyamakannya dengan "hapus" akan menghancurkan snapshot yang masih valid setiap kali bukti melemah sesaat.

Jawabannya adalah **mark-and-reconcile per batch berversi**: setiap batch sukses diterapkan atomik terhadap revisi yang ia ketahui; bucket yang absen hanya bertransisi bila alasannya dapat dibuktikan dari evidence batch itu sendiri atau dari waktu; batch gagal/invalid/stale-write tidak mengubah apa pun. Batasnya ditegakkan oleh kunci urutan `(batch_id, base_revision)` — bukan oleh jam dinding.

## 2. Existing Implementation Audit

| Komponen | Aktual (terverifikasi) |
|---|---|
| Tabel profil AI | **Tidak ada** (`ai_user_profiles`/`ai_inferred_preferences`/`ai_profile_revisions` tidak ditemukan di kode Laravel) — desain §6 adalah usulan, bukan migrasi |
| `UserAdaptiveWeight` | Bobot numerik langsung per atribut (tanpa status lifecycle) — lapisan terpisah dari snapshot yang diusulkan; tidak dimutasi oleh desain ini |
| `PreferenceAdaptationService` | Bobot adaptif internal Laravel tetap berjalan apa adanya; precedence explicit-over-negative sudah ada di sana |
| Python inference | Mengembalikan hanya bucket Strong (`preference_inference.py`); ketiadaan bucket tidak membawa alasan |
| Python contract (D-1) | `InferenceResponse.inferred[]` — bentuk bucket, belum ada semantik batch/revision |
| Validator Laravel 4.2.5 | Memvalidasi subset/rank/finite/taxonomy/duplikat; **tidak** melakukan rekonsiliasi snapshot (memang di luar tugasnya) |

## 3. Snapshot Lifecycle

Status tersimpan (DECIDED — `insufficient_evidence` sengaja **bukan** status tersimpan):

| Status | Makna | Dibuat oleh |
|---|---|---|
| `valid` | Bucket strong dari batch sukses terakhir untuk key ini, tidak tertimpa explicit | Batch sukses yang memuat bucket |
| `stale` | Bukti terakhir melewati jendela segar saat batch sukses berikutnya dievaluasi | Transisi waktu/batch di §4; **tidak boleh dipakai sebagai preferensi aktif** (konsumen ranking wajib menyaring `status=valid`) |
| `suppressed_by_explicit` | Bucket ada, tetapi explicit saat ini melarang arahnya (positif atas avoided / negatif atas preferred) | Batch sukses memuat bucket, atau explicit berubah pada batch berikutnya |
| `superseded` | Sel digantikan bucket dari `algorithm_version` yang lebih baru, atau digantikan bucket arah-berlawanan pada key sama | Batch sukses versi baru / arah baru |

`insufficient_evidence` adalah **alasan tidak diterbitkannya bucket**, bukan baris: menyimpannya berarti menyimpan ketidakpastian sebagai fakta. Bucket valid yang buktinya melemah ke insufficient pada batch berikutnya justru **tetap valid** sampai recency-nya sendiri kedaluwarsa (§4) — sistem tidak menghukum snapshot yang sah hanya karena satu batch kurus.

## 4. State Transition Table

| Dari → Ke | Pemicu | Syarat |
|---|---|---|
| (baru) → `valid` | Batch sukses memuat bucket strong key ini | Tanpa konflik explicit arahnya |
| (baru) → `suppressed_by_explicit` | Batch sukses memuat bucket, tetapi explicit melarang arahnya | Disimpan agar reaktivasi dapat dibuktikan |
| `valid` → `stale` | Batch sukses berikutnya membawa evidence untuk key ini yang sudah melewati jendela segar | Evidence batch per-key wajib tersedia untuk transisi ini; batch kosong (heartbeat) tidak pernah men-stale-kan key mana pun |
| `valid` → `valid` (diperbarui) | Batch sukses memuat bucket yang sama (counts/versi baru) | Evidence bertambah tak berpengaruh diluar isi baris |
| `valid`/`stale` → `superseded` | `algorithm_version` batch berubah **dan** key absen dari batch itu | Baris lama ditandai, bukan dihapus |
| `valid`/`stale` → `superseded` | Batch sukses memuat key yang sama dengan **arah berlawanan** | Baris digantikan bucket baru (satu baris aktif per key) |
| `valid`/`stale`/`superseded` → `suppressed_by_explicit` | Explicit terbaru melarang arah baris | Berlaku saat batch sukses berikutnya mengevaluasi explicit saat ini |
| `suppressed_by_explicit` → `valid` | Explicit penghalang dicabut **dan** batch sukses berikutnya menerbitkan bucket itu lagi | Reaktivasi butuh bukti baru, bukan sekadar perubahan explicit |
| `stale` → `valid` | Evidence segar menerbitkan bucket strong untuk key ini | Sama: reaktivasi hanya lewat batch sukses |
| Baris apa pun → tetap (no-op) | Batch gagal/invalid/stale-write/duplikat, atau evidence insufficient segar | Tidak ada transisi |

Aturan anti-balik: tidak ada transisi menuju `valid` dari batch kosong, dari evidence tidak segar, atau dari explicit yang masih melarang.

## 5. Reconciliation Decision Table

Hasil per kombinasi (lama × batch):

| Kondisi lama | Batch baru | Hasil |
|---|---|---|
| Tidak ada | Bucket strong | Buat `valid` |
| Tidak ada | Tanpa bucket (evidence apa pun) | Tetap tidak ada (bukan dibuatkan baris insufficient) |
| `valid` | Bucket strong sama key | Perbarui isi baris, tetap `valid`, revisi naik |
| `valid` | Bucket arah berlawanan | Ganti baris (supersede implisit): arah & counts baru, `valid` |
| `valid` | Tanpa bucket; evidence segar tapi insufficient/weak/conflicting | **Tetap `valid` apa adanya** — snapshot tak dihapus oleh satu batch kurus |
| `valid` | Tanpa bucket; evidence ada tetapi stale | → `stale` |
| `valid` | Tanpa bucket; tanpa evidence sama sekali untuk key | Tetap, dinilai dari `last_evidence_at` barisnya sendiri (stale hanya bila sudah melewati jendela) |
| `valid` | Tanpa bucket; explicit kini melarang arahnya | → `suppressed_by_explicit` |
| `stale` | Bucket strong segar | → `valid` (reaktivasi) |
| `stale` | Tanpa bucket | Tetap `stale` |
| `suppressed_by_explicit` | Explicit dicabut, tanpa bucket baru | Tetap `suppressed_by_explicit` (reaktivasi butuh bucket baru) |
| `suppressed_by_explicit` | Bucket strong baru | → `valid` |
| Apa pun | Batch gagal / invalid / duplikat key / taxonomy mismatch / base_revision usang | **Tidak berubah sama sekali** (termasuk revisi) |
| Apa pun | Batch sukses dengan `algorithm_version` baru, key absen | → `superseded` |
| Apa pun | Batch sukses kosong (`empty_success`) | Revisi naik, batch_id tercatat; transisi stale/suppressed tetap dievaluasi dari evidence+explicit yang dibawa batch itu |

Semantik yang benar-benar dibedakan: **empty success** (batch sah tanpa bucket — diterapkan, revisi naik) ≠ **failed/invalid batch** (nol perubahan) ≠ **missing evidence** (key tak tercakup — snapshot tak disentuh kecuali kadaluarsa waktunya sendiri yang sudah lewat) ≠ **stale evidence** (transisi status terpicu).

## 6. Batch Semantics

Batch adalah unit atomik rekonsiliasi (DECIDED):

- Identitas: `batch_id` (UUID Laravel) + `base_revision` (revisi profil yang diketahui pengirim saat inferensi diminta) + `algorithm_version` + `taxonomy_version` + evidence cutoff implisit (`last_evidence_at` per baris).
- **Kunci bucket lengkap:** `(attribute_type, attribute_value, weather_bucket, activity_bucket)` — bukan hanya atribut+cuaca.
- Duplikat key dalam satu batch → batch invalid, nol perubahan.
- Taxonomy mismatch → batch sama sekali tidak diterapkan (pola `409` kontrak yang ada).
- Perubahan `algorithm_version` tidak menggugurkan batch; ia menandai baris lama tak terwakili sebagai `superseded`.

### 6.1 Evaluation scope (klarifikasi 4.4.2)

Setiap batch membawa `evaluation_scope` eksplisit (default `full_profile`):

- **`full_profile`**: seluruh key dievaluasi; batch kosong yang sukses tetap menerapkan transisi berbasis bukti/waktu atas seluruh snapshot.
- **`partial`** (wajib `scoped_keys` non-kosong): hanya key terdaftar yang dievaluasi. Batch kosong partial hanya memengaruhi key dalam scope; key di luar scope tidak diubah statusnya, tidak disupersede oleh perubahan algoritme, dan tidak dianggap tidak valid. Bucket di luar scope dalam batch partial membuat batch invalid (tidak diterapkan).

Identitas batch tetap `batch_id` dan konkurensi tetap `base_revision` — scope tidak mengubah mekanisme urutan mana pun, hanya membatasi *cakupan* transisi. Simulator (`experiments/reconciliation.py`) menegakkan semantik ini dan teruji: full-empty, partial-empty, partial-algorithm-change, scope-kosong ditolak, bucket-luar-scope ditolak.

## 7. Idempotency and Concurrency

- **Retry batch identik:** `batch_id` yang sama dikenali → no-op (`idempotent-retry`), snapshot & revisi persis sama.
- **Out-of-order:** batch yang `base_revision`-nya bukan revisi berjalan ditolak sebagai stale-write; hasil yang lebih baru tidak pernah tertimpa yang lebih lama. Batch yang selesai terlambat karena itu **dibuang**, bukan digabung — pengirim harus inferensi ulang berdasarkan revisi kini.
- **Dua rekonsiliasi bersamaan:** diimplementasikan kelak sebagai transaksi Laravel dengan kunci baris profil (`SELECT … FOR UPDATE` pada `ai_user_profiles`) + pemeriksaan ulang `base_revision` di dalam transaksi tersebut; simulator ini memvalidasi semantiknya secara sekuensial (interleaving b-a/b-b teruji sebagai penolakan stale-write).
- **Duplicate bucket key:** invalid (§6), bukan diterapkan sebagian.
- Semua perlindungan ini adalah **rancangan untuk tahap implementasi** — simulator membuktikan semantiknya, bukan mekanisme locking-nya.

## 8. Explicit Preference Changes

| Skenario | Hasil terikat |
|---|---|
| A. Inferred positive → explicit avoided baru | Baris menjadi `suppressed_by_explicit` pada batch sukses berikutnya yang membawa explicit itu (atau yang memuat bucketnya); tidak dipakai ranking |
| B. Inferred negative → explicit preferred baru | Sama: `suppressed_by_explicit` (arah negatif ditahan oleh preferensi eksplisit) |
| C. Explicit dihapus | Tidak ada reaktivasi otomatis: baris tetap `suppressed_by_explicit` sampai batch sukses berikutnya menerbitkan bucket-nya lagi |
| D. Explicit berubah kembali | Diperlakukan sebagai C dari sisi bucket: butuh bucket baru untuk `valid` |
| E. Explicit tetap, evidence baru bertentangan | Inferensi Python sudah menahan bucket semacam itu (precedence); rekonsiliasi menerapkannya sekali lagi sebagai pertahanan kedua (PRINSIP: dua lapis) |

Evidence tidak pernah dihapus hanya karena explicit berubah; yang berubah adalah status baris, bukan hitungannya.

## 9. Decay and Retention

- **Decay = transisi status**, bukan penghapusan: melewati jendela segar (PROPOSED 90 hari sebagai gerbang bukti) membuat baris `stale`, bukan hilang.
- **Reactivation** hanya melalui bukti segar yang diterbitkan batch sukses.
- **Retensi baris stale/superseded: OPEN** (keputusan pemilik; opsi yang dibandingkan: tahan tanpa batas sampai reset/hapus akun, retensi berbatas waktu, arsip metadata revisi saja). Implikasi: auditability tertinggi pada opsi tahan-tanpa-batas; privasi & ukuran penyimpanan membaik pada arsip/penghapusan terjadwal; kemampuan reaktivasi tak terpengaruh pilihan mana pun selama bukti segar tersedia.
- Timestamp: keputusan sementara yang dicatat (DECIDED pada dokumen profil): sumber Laravel tak diubah, dataset eksperimen dibulatkan ke jam pasca-seleksi, laporan agregat presisi hari — ini mengatur data eksperimen, bukan snapshot produksi.

**Kebijakan retensi awal (konfigurasi, bukan hasil kalibrasi):** snapshot `stale` dan `superseded` menjadi kandidat penghapusan fisik setelah **90 hari sejak `status_since`** (waktu status terakhir berubah — terpisah dari `last_evidence_at`); snapshot `valid` tidak pernah menjadi kandidat. Evaluator retensi di library (`retention_candidates`) hanya **mengidentifikasi** kandidat; ia tidak menghapus apa pun dan tidak menyentuh metadata revisi, yang dipertahankan terpisah dari snapshot. Menghapus snapshot lewat retensi tidak menghapus histori interaksi sumber. Angka 90 hari adalah nilai awal yang dapat dikonfigurasi untuk ditinjau pemilik proyek (D-3b), bukan durasi yang diklaim optimal.

## 10. Synthetic Simulation Results

Simulator murni `src/skinfit_ai/experiments/reconciliation.py` (tanpa storage/HTTP), 15 skenario teruji (`tests/test_snapshot_reconciliation.py`): strong→strong bertambah bukti, strong→insufficient (tetap valid), strong→stale, stale→strong (reaktivasi), strong→suppressed (positif vs avoided), suppressed→valid (explicit dicabut + bucket baru), superseded oleh perubahan algoritme, failed batch tak berubah, invalid batch tak berubah, empty-success menerapkan revisi tanpa menghapus, duplicate key ditolak, out-of-order ditolak, interleaving batch bersamaan (hanya base-revision kini yang berlaku), retry identik no-op, taxonomy mismatch tak berubah.

Semua data simulasi adalah counts sintetis berlabel dari test itu sendiri; tidak ada interaksi pengguna nyata yang dipakai.

## 11. Test Results

| Uji | Hasil aktual sesi ini |
|---|---|
| `tests/test_snapshot_reconciliation.py` | **15 passed** |
| `tests/test_inference_contract.py` + `test_contextual_preference.py` | hijau (bagian suite penuh) |
| Full Python suite (`pytest tests -q`, run sesi ini termasuk 15 tests rekonsiliasi baru) | **350 passed, 16 skipped** |
| `mypy src tests` | **Success, 84 files** |
| Laravel | tidak disentuh (audit baca-saja); tidak ada test Laravel baru sesi ini |

## 12. Security and Data Integrity

- Batch gagal/invalid/stale-write tidak pernah mengubah snapshot — properti fail-closed utama desain ini.
- Tidak ada identitas asli yang masuk simulator (kunci bucket adalah atribut+konteks; preferensi eksplisit dibandingkan sebagai nilai material oleh Laravel).
- Explicit precedence ditegakkan dua lapis (inferensi Python + rekonsiliasi Laravel).
- Revisi monoton + `batch_id` membuat setiap penerapan dapat diaudit & retry aman; log revisi yang diusulkan tidak memuat payload preferensi.

## 13. Open Decisions

| ID | Keputusan | Catatan |
|---|---|---|
| D-1 | Endpoint/penempatan kontrak bucket | Terbuka (model library sudah dibekukan) |
| D-2 | Ambang bukti final (minimum/dominasi/recency) | OPEN — kalibrasi data nyata |
| D-3a | Presisi timestamp dataset eksperimen (jam, pasca-seleksi) | DECIDED (dicatat di profil §10) |
| D-3b | Retensi baris stale/superseded: kebijakan awal 90 hari sejak `status_since` (evaluator library, tanpa penghapusan DB); durasi final menunggu keputusan pemilik | PROPOSED (nilai awal) |
| D-4 | Feedback pasca-pakai sebagai bukti adaptif | OPEN |
| D-5 | Opt-out persisten & koreksi per-atribut | OPEN |
| D-6 | Ekspansi `replaced` dua-event berbasis bukti sumber eksplisit | OPEN |
| O-7 | Urutan verification tier dalam fusion | OPEN |

## 14. Recommended Next Stage

1. Putuskan D-1 + D-3b (dan O-7 bila fusion akan memakai bucket) — ketiganya mengunci bentuk implementasi berikutnya.
2. Implementasikan storage Laravel (§6 dokumen profil) + rekonsiliasi transaksional dengan kunci baris profil dan pemeriksaan `base_revision` yang sama seperti simulator.
3. Hubungkan inferensi Laravel→Python (agregat saja) dengan harness lintas-repo yang sudah ada; bucket hanya dipakai sebagai sinyal lunak di bawah explicit.
4. Kalibrasi D-2 dengan data berlabel sebelum angka apa pun dianggap final.
