# Final Contract Audit — AI User Profile Inference (B-1)

Audit konsistensi akhir desain kontrak inferensi terhadap implementasi aktual kedua repository. Read-only kecuali perbaikan satu celah terbukti (taxonomy guard) dan dokumen ini. Status akhir: **READY FOR IMPLEMENTATION** (§11).

## 1. Executive Summary

Model kontrak Python (`experiments/inference_contract.py`), simulator rekonsiliasi, desain HTTP B-1, lifecycle, dan permukaan Laravel yang relevan **konsisten satu sama lain** setelah tiga penutupan sesi ini: (1) `contract_version` wajib tanpa default, (2) presedensi explicit diresolve lewat taxonomy, (3) pin taxonomy kini ditegakkan di library (`taxonomy_version_mismatch`). Tidak ditemukan kontradiksi kritis yang tersisa antara implementasi dan desain; keputusan yang belum disetujui tetap tercatat terbuka (§8) dan tidak satu pun disamarkan sebagai final.

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status | 50 baris (3 modified teammate + penghapusan `data-pipeline/` pihak lain + untracked Stage 4) — tak berubah oleh audit ini | 11 entri untracked teratas — sama |
| Environment | PHP 8.5.4; MySQL 8.4.13 lokal terisolasi untuk test DB (sesi 4.2.x, kini mati) | Python 3.12.16 (uv), FastAPI 0.167.0, Pydantic 2.14.4 |

## 3. Source of Truth Matrix

| Klaim kontrak | Sumber kebenaran | Konsisten? |
|---|---|---|
| Laravel pemilik identity/explicit/persistence | `ComfortProfile`, `PreferenceAdaptationService`, `V2OutfitPersistenceService` | Ya |
| Python hanya inferensi dari agregat | `experiments/inference_contract.py`, `ranking/preference_inference.py` | Ya |
| Batch/revisi/scope/cutoff | request model + simulator | Ya (setelah §4) |
| Pin taxonomy Laravel | `config/skinfit_python.php` (Stage 4.2.5) | Ya |
| Error/auth/size pola existing | Python `ErrorResponse`, `require_service_auth`, middleware 1 MiB | Ya; Laravel belum punya klien (bukan kontradiksi, memang belum dibangun) |

## 4. Request/Response Contract Audit

Field-per-field (model aktual vs B-1 §3–§4):

| Field | Model aktual | B-1 | Hasil |
|---|---|---|---|
| `contract_version` (req) | Literal wajib, **tanpa default** (sesi ini) | Wajib eksplisit | ✅ |
| `batch_id` | Wajib 1–128 | Wajib | ✅ |
| `base_revision` | int strict ≥0 wajib | Wajib | ✅ |
| `evidence_cutoff` | Wajib aware; evidence sesudahnya ditolak | Wajib aware | ✅ |
| `user_ref` | Wajib ≤128 pseudonim | Pseudonim, bukan storage key | ✅ |
| `expected_taxonomy_version` | Opsional; **kini ditegakkan** (`taxonomy_version_mismatch`) | Pin opsional → 409 di HTTP | ✅ (library raise; HTTP mapping = endpoint kelak) |
| `explicit` | `PreferenceInput\|None` (preferred+avoided saja) | Minimal untuk precedence | ✅ — kedua field memang diperlukan (dua arah supresi); tak ada field ranking lain yang ikut |
| `evaluation_scope`/`scoped_keys` | Default `full_profile`; partial wajib keys non-kosong & unik; full melarang keys; evidence di luar scope ditolak | Sama | ✅ |
| `evidence[]` | ≤1000, key unik, strict counts ≥0, streak ≤ negative | Sama | ✅ |
| Rasio | Turunan Python dari counts | Tidak dikirim | ✅ |
| `algorithm_version` (req) | **Tidak ada** (otoritas Python) | Tak diminta klien | ✅ by design |
| Response echoes | `contract_version, request_id, batch_id, base_revision, evaluation_scope, evidence_cutoff, user_ref, algorithm_version, taxonomy_version` | Seluruhnya tercantum di B-1 §4 | ✅ |
| `inferred[]` | Hanya Strong, counts+ratios terhitung | Sama | ✅ |
| `evaluations[]` | Tepat satu per evidence key, outcome terklasifikasi terpusat | Sama | ✅ |

Temuan yang diperbaiki sesi ini: model lama mengabaikan `expected_taxonomy_version` sepenuhnya; kini mismatch ditolak sebelum inferensi apa pun (test reproduksi RED→GREEN).

## 5. Reconciliation Semantics Audit

| Skenario | Semantik terverifikasi |
|---|---|
| Empty batch (`evidence=[]`, tanpa bucket) | Heartbeat: revisi/batch_id maju, **nol** transisi status — termasuk saat `algorithm_version` berbeda dan saat bukti lama melewati jendela |
| Full profile | Inferensi Python hanya mengevaluasi key evidence; rekonsiliasi Laravel atas snapshot penuh adalah lapisan lain (definisi dua-lapis kini eksplisit di B-1) |
| Partial profile | Hanya scoped keys bertransisi; evidence/bucket di luar scope → batch invalid utuh |
| Outcome per key | `emitted`→upsert valid; `conflicting/insufficient/weak`→snapshot tak berubah; `stale`→tandai stale bila evidence key hadir & lama; `suppressed_by_explicit`→tandai suppressed. Key absen dari `evaluations[]` **tidak** berarti insufficient/stale/deleted |
| Opposite direction | Bucket arah-baru menggantikan baris key yang sama sebagai satu baris aktif (test baru) |
| Idempotency | `batch_id` sama → no-op; `base_revision` usang → ditolak; urutan oleh revisi, bukan batch_id |
| Retention | Kandidat hanya `stale`/`superseded` lewat 90 hari sejak `status_since`; metadata revisi terpisah dan tak pernah ikut terhapus oleh evaluator |

## 6. Security Audit

- Auth: header `X-Service-Token` + `secrets.compare_digest` (dependency yang sama dengan `/api/v1/rank`) — konsisten, tak ada mekanisme paralel baru.
- Batas ukuran: middleware existing 1 MiB berlaku untuk endpoint mana pun; evidence ≤1000 baris di model.
- Tak ada identitas asli/PII dalam kontrak (pseudonim saja); tak ada rahasia dalam model/log/fixture (test memeriksa token tak muncul di body error pada kontrak rank; model inferensi tidak memiliki field untuk membawanya).
- Python tetap tanpa jalur tulis DB; Laravel tetap satu-satunya penulis snapshot.

## 7. Error Contract Audit

- Bentuk existing dipertahankan persis: `ErrorResponse{code, message, details, request_id}`. Laravel tidak mendefinisikan kelas `ErrorResponse` saingan (terverifikasi grep) — tidak ada konflik nama.
- `retryable` **tidak** ditambahkan (tetap usulan terbuka; grep membuktikan absen dari `src/`).
- Pemetaan status B-1 konsisten dengan pola existing: `401` auth, `409` version mismatch, `413` oversize, `422` validasi semantik/skema, `503` unavailable. `400` tidak diperkenalkan (malformed JSON mengikuti jalur validasi FastAPI `422` yang sudah ada).

## 8. Open Decisions Register

| ID | Keputusan | Status |
|---|---|---|
| D-1a | Endpoint terpisah `/api/v1/profile/infer` | **DECIDED (desain)** — implementasi belum dilakukan |
| D-1b | Nilai timeout klien numerik | OPEN |
| D-1c | Field `retryable` pada error bersama | OPEN (belum disetujui, belum ada di kode) |
| D-1d | Kelengkapan `evaluations[]` vs ringkasan hitungan | OPEN (per-key dipertahankan sebagai desain) |
| B-1 | Kontrak bucket adaptif sebagai keputusan pemilik | OPEN untuk implementasi HTTP (model library dibekukan) |
| B-2 | Section/contact/composition di kontrak | DEFERRED |
| B-3 | Ambang bukti final (minimum/dominasi/recency) | OPEN — PROPOSED awal berlaku di library |
| B-3b | Durasi retensi stale final | OPEN — nilai awal 90 hari sebagai konfigurasi |
| B-4 | Feedback pasca-pakai → sinyal adaptif | OPEN |
| B-5 | Metadata sesi/exposure | OPEN |
| B-6 | Tipe unlike | OPEN |
| O-7 | Urutan verification tier dalam fusion | OPEN |
| P-1 | Formula agregasi outfit final | OPEN (mean PROPOSED) |

## 9. Test Results

| Uji | Hasil aktual sesi ini |
|---|---|
| `tests/test_inference_contract.py` | **29 passed** (termasuk taxonomy guard + alias suppression + outcome coverage baru) |
| `tests/test_snapshot_reconciliation.py` | **27 passed** (termasuk opposite-direction baru) |
| Full Python suite | **374 passed, 16 skipped** |
| `mypy src tests` (strict) | **Success, 86 files** |
| Ruff file tersentuh | **lulus** |
| `git diff --check` | rc=0 |

## 10. Unresolved Risks

- Endpoint HTTP belum ada: perilaku `409` taxonomy/contract mismatch di level library terbukti, pemetaan HTTP-nya adalah pekerjaan implementasi, bukan bukti berjalan.
- Klien Laravel belum ada: timeout/retry numerik dan penanganan `409` operasional belum teruji end-to-end (harness CLI sebelumnya adalah bukti format, bukan klien).
- Ambang PROPOSED belum dikalibrasi pada data nyata; bucket yang diterbitkan saat ini benar secara aturan, bukan terbukti akurat.
- Rekonsiliasi transaksional Laravel (row lock + recheck revisi) adalah rancangan — semantiknya teruji di simulator, mekanismenya belum ada.

## 11. Implementation Readiness Assessment

**READY FOR IMPLEMENTATION** — berdasarkan kriteria yang ditetapkan tugas ini: tidak ada kontradiksi kritis tersisa antara model Python dan desain B-1 setelah penutupan guard taxonomy sesi ini; semantik full/partial/empty/missing tidak ambigu dan teruji; idempotency & konkurensi memiliki aturan eksplisit yang teruji sebagai semantik; kontrak keamanan & error konsisten dengan pola existing tanpa field yang belum disetujui; seluruh keputusan yang belum disetujui tetap tercatat OPEN. Artefak yang siap dibangun di atasnya: endpoint profile/infer + adapter Laravel + persistensi snapshot transaksional — semuanya pekerjaan tahap berikutnya, bukan bagian audit ini. Tidak ada commit/push.
