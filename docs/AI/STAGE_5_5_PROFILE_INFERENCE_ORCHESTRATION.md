# Stage 5.5 — Laravel Profile Inference Orchestration

## 1. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status | 50 baris akhir: 3 modified teammate + penghapusan `data-pipeline/` pihak lain + untracked Stage 4/5 (termasuk sesi ini) | 11 entri untracked teratas |
| Komponen terhubung | `ProfileInferenceClient` (5.3), `SnapshotReconciliationService` (5.4) | `POST /api/v1/profile/infer` (5.2, IMPLEMENTED AND VERIFIED) |

Baseline diverifikasi ulang sesi ini; laporan tahap sebelumnya tidak diasumsikan — kontrak dibaca langsung dari `inference_contract.py`, `reconciliation.py`, route profil Python, klien Laravel, dan service rekonsiliasi.

## 2. Architecture and Ownership

```text
Pengguna (Laravel auth)
  → ProfileInferenceOrchestrator (Laravel)          [baru, Stage 5.5]
      1. Tolak akun non-produk (fail-closed)
      2. Agregasi evidence dari recommendation_interactions (v2, ≤ cutoff)
      3. Pseudonim HMAC + batch_id/base_revision/scope
      4. ProfileInferenceClient → Python (stateless)
      5. SnapshotReconciliationService (transaksi + lock + revision)
  → respons ringkas orkestrasi (tanpa payload penuh)
```

Laravel tetap pemilik identitas, explicit profile, evidensi mentah, persistensi snapshot, dan keputusan akhir. Python hanya menghitung bucket dari agregat yang diterima. Orkestrator tidak menulis DB sendiri selain melalui service rekonsiliasi, tidak me-retry apa pun secara otomatis, dan tidak memperkenalkan jalur HTTP kedua — `ProfileInferenceClient` adalah satu-satunya jalur HTTP inferensi.

## 3. Orchestration Flow

1. **Gerba akun:** email kosong / `@evaluation.invalid` / fasilitator terkonfigurasi / domain `.test` → ditolak sebelum agregasi dan sebelum secret pseudonim dipakai. Status tak dapat dipastikan tidak pernah lolos.
2. **Secret & pseudonim:** tanpa `SKINFIT_DATASET_HMAC_SECRET` ≥32 char, run menolak berjalan (fail-closed). `user_ref = u_ + HMAC-SHA256("user:{id}")[:32]` — konsisten per pengguna, non-identitas.
3. **Agregasi evidence:** hanya interaksi v2 untuk pengguna ini dengan `created_at ≤ cutoff`; baris pilot-context (marker) dilewati; `replaced`/tipe tak dikenal berkontribusi nol (bukan negatif); pasangan atribut dari snapshot ter-resolve server (`unknown`/kosong dibuang); streak dihitung kronologis; bucket cuaca dari suhu numerik bila ada, jika tidak dari `weather_tag` yang dikenal, sisanya `unknown`.
4. **Batch:** `batch_id` UUID baru per run, `base_revision` dari profil AI tersimpan (0 bila belum ada), `evidence_cutoff` eksplisit (bawaan: sekarang), scope `full_profile` bawaan atau `partial`+`scoped_keys` eksplisit dari pemanggil.
5. **Explicit tersaring:** hanya terms yang beririsan dengan nilai material pada evidence yang dikirim; kosong → field dihilangkan.
6. **Panggilan HTTP** melalui klien Stage 5.3 (validasi respons lengkap di sana). Timeout/connection/HTTP error meledak sebagai exception bertipe — orkestrator membiarkannya naik **tanpa** persistensi apa pun.
7. **Rekonsiliasi** melalui service Stage 5.4 verbatim (transaksi, lock, idempotency batch, revision check).
8. **Hasil ringkas:** `{applied, deduplicated, revision, batch_id, inferred_count}`.

## 4. Request Construction

Bentuk persis B-1: `contract_version="inference-1"`, `request_id`/`batch_id` UUID, `base_revision` int, `evidence_cutoff` ISO aware, `user_ref` pseudonim, `expected_taxonomy_version` dari pin config bila diatur klien (divalidasi klien), `explicit` tersaring, `evaluation_scope` + `scoped_keys` bila partial, `evidence[]` counts (bukan rasio). Tidak ada email/nama/user-id mentah/outfit_id/riwayat mentah dalam payload (dibuktikan test terhadap captured request).

## 5. Privacy and Pseudonymization

- Pseudonim HMAC hanya dihitung di Laravel; secret dataset tidak pernah menyeberang ke Python (Python hanya menerima pseudonim yang sudah jadi).
- Akun non-produk/fail-closed (§3 langkah 1) dicek **sebelum** pseudonim dibuat — tidak ada derivasi pseudonim untuk akun yang ditolak.
- Payload orkestrator tidak dicatat ke log oleh kode baru mana pun.
- Baris pilot pada evidence pengguna produk nyata (marker konteks) dilewati saat agregasi sebagai pertahanan kedua di belakang penolakan akun.

## 6. Revision and Idempotency

- Orkestrasi membaca revisi berjalan dari `ai_user_profiles` untuk `base_revision` — tidak pernah mengarang.
- Batch yang sama (karena pemanggil me-retry panggilan HTTP yang sama ke klien dengan payload sama) terdeteksi service sebagai `deduplicated` tanpa delta kedua (tingkat service, diuji Stage 5.4).
- Orkestrator sendiri **tidak** me-retry pada timeout/kesalahan apa pun: kegagalan meninggalkan snapshot & revisi persis seperti sebelum run, dan pemanggil bebas memulai run baru (batch baru) bila diinginkan.
- Respons malformed yang lolos mock klien ditolak guard bentuk orkestrator sebelum rekonsiliasi (defense in depth di atas validasi klien).

## 7. Snapshot Scope Safety

Semantik heartbeat §13.1 (lifecycle design) dipertahankan: batch kosong (evidence kosong) menerapkan revisi/metadata batch tanpa mengubah status bucket; key di luar scope partial tidak tersentuh; key tanpa evidence pada batch non-kosong tidak di-stale-kan oleh ketiadaan saja (stale hanya dari evidence stale milik key itu). Explicit precedence berlaku dua lapis (Python menekan, Laravel menandai suppressed).

## 8. Test Results

| Uji | Hasil aktual |
|---|---|
| `ProfileInferenceOrchestrationTest` (mock klien terkontrol) | **6 passed** — happy path terfilter & terpersist, penolakan pilot+fasilitator sebelum klien dipanggil, timeout tanpa persistensi, respons malformed tanpa persistensi, evidence kosong heartbeat, integrasi Http::fake end-to-end terpersist |
| Smoke loopback nyata (Laravel orchestrator → HTTP sungguhan → Python, sqlite berkas sementara) | **PASS** — `applied:true, revision:1, inferred_count:1, cotton valid/positive`; server dimatikan & berkas sementara dihapus |
| Laravel full suite (sqlite memori) | **246 passed, 7 skipped** (lane MySQL-gated), 0 failed |
| Python | tidak diubah sesi ini (suite terakhir 374 passed pada 5.2; service baru hanya di Laravel) |

Catatan bukti: kegagalan pertama smoke loopback adalah token smoke saya sendiri yang 31 karakter (di bawah minimum 32 sehingga server menolak start) — diperbaiki dengan token dummy ≥32 yang sama seperti smoke sebelumnya; bukan cacat produk. Output sukses di atas adalah run bersih setelah perbaikan itu.

## 9. Known Limitations

- Orkestrator belum dipanggil rute/UI produksi mana pun (tidak ada pemanggil) — ini lapisan service tervalidasi, bukan fitur pengguna.
- Bucket adaptif yang dihasilkan belum dikonsumsi ranking produksi (pemakaian bucket sebagai sinyal lunak adalah keputusan integrasi berikutnya, bukan bagian tahap ini).
- Pseudonim per-pengguna konsisten (diperlukan untuk korelasi batch) — tetap data personal yang dapat ditautkan; penanganannya mengikuti kebijakan dataset yang sama.
- Agregasi evidence memakai snapshot atribut yang tersimpan; interaksi tanpa snapshot atribut tidak berkontribusi (tidak ditebak).

## 10. Files Changed

**Laravel (baru):**
- `app/Services/Python/ProfileInferenceOrchestrator.php`
- `tests/Feature/ProfileInferenceOrchestrationTest.php`

Tidak ada file Laravel lain yang diubah. **Python:** hanya dokumen ini (`docs/AI/STAGE_5_5_PROFILE_INFERENCE_ORCHESTRATION.md`). Tidak ada migration, endpoint, atau perubahan kontrak.

## 11. Production Readiness Assessment

**IMPLEMENTED AND VERIFIED** untuk cakupan tahap ini: orkestrator menjalankan alur lengkap (gerbang akun → agregasi → pseudonim → klien tervalidasi → rekonsiliasi transaksional) dengan bukti per-jalur kegagalan dan satu smoke loopback nyata Laravel→Python. Bukan klaim integrasi production: tidak ada pemanggil rute/UI, tidak ada persistensi yang disentuh di luar service yang sudah ada, dan keputusan terbuka sebelumnya (timeout numerik D-1b, retryable D-1c, ambang D-2, retensi D-3b, feedback D-4, metadata D-5, unlike D-6, tier O-7, agregasi P-1) tetap terbuka apa adanya. Tidak ada commit/push.
