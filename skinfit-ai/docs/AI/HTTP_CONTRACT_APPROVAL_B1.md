# HTTP Contract Approval — B-1 AI User Profile Inference

**Status: APPROVED FOR PYTHON ENDPOINT IMPLEMENTATION**

Dokumen ini adalah keputusan final desain untuk `POST /api/v1/profile/infer`. Ia merujuk (tanpa menggantikan) `INFERENCE_HTTP_CONTRACT_B1.md` (desain rinci), `INFERENCE_CONTRACT_AND_THRESHOLD_DESIGN.md`, `SNAPSHOT_LIFECYCLE_AND_RECONCILIATION.md`, dan model tervalidasi `src/skinfit_ai/experiments/inference_contract.py`. Endpoint-nya **belum diimplementasikan**; approval ini hanya menyatakan kontraknya cukup konsisten untuk diimplementasikan tanpa tebakan tersisa pada bentuk wire.

## 1. Scope dan Tujuan Endpoint

Endpoint menerima agregat bukti per bucket konteks dari Laravel dan mengembalikan bucket inferensi `strong` beserta outcome evaluasi per key. Di luar scope: persistensi snapshot (Laravel, tahap berikutnya), pengiriman bucket adaptif ke ranking produksi, outfit composition, dan keputusan ambang final. `/api/v1/rank` tidak berubah.

## 2. Ownership

| Komponen | Owner |
|---|---|
| Identitas, explicit profile, agregasi evidence, pseudonimisasi | Laravel |
| Validasi respons, penyimpanan snapshot, transaksionalitas, locking | Laravel |
| Normalisasi & inferensi bukti | Python (stateless) |
| Bentuk bucket hasil inferensi | Python |
| Eligibility/verification final | Laravel (tidak pernah diklaim Python) |

## 3. Final Request Schema

`InferenceRequest` (model aktual, diverifikasi field-per-field terhadap B-1 §3):

| Field | Required | Catatan final |
|---|---|---|
| `contract_version` | **Ya, tanpa default** | Literal `inference-1` wajib eksplisit |
| `request_id` | Tidak | Korelasi/tracing |
| `batch_id` | Ya | Identitas batch untuk idempotency penerapan di Laravel |
| `base_revision` | Ya (int strict ≥0) | Token konkurensi optimistik; Python hanya mengecho |
| `evidence_cutoff` | Ya (aware) | As-of batch; evidence sesudahnya ditolak |
| `user_ref` | Ya | Pseudonim opaque ≤128; bukan storage key Python, bukan identitas asli |
| `expected_taxonomy_version` | Tidak | Pin opsional; mismatch → `409` (lihat §9) |
| `explicit` | Tidak | `PreferenceInput` existing apa adanya — hanya dua field materials yang diperlukan precedence; pengirim wajib memfilter irisan evidence (minimisasi) |
| `evaluation_scope` | Ya (default `full_profile`) | `full_profile` = inferensi atas tepat key di `evidence[]`; `partial` = hanya `scoped_keys` |
| `scoped_keys` | Bersyarat | Wajib non-kosong & unik untuk `partial`; wajib kosong untuk `full_profile` |
| `evidence[]` | Tidak (default []) | ≤1000, key unik, strict counts, streak ≤ negative, timestamp aware & ≤ cutoff |

Tidak ada field request lain. Secara khusus **tidak ada** `algorithm_version` dari klien (otoritas Python), **tidak ada** user ID asli/email/nama/session token, dan **tidak ada** riwayat interaksi mentah.

## 4. Final Response Schema

`InferenceResponse`: echo `contract_version`, `request_id`, `batch_id`, `base_revision`, `evaluation_scope`, `evidence_cutoff`, `user_ref`, plus `algorithm_version="preference-inference-1"`, `taxonomy_version`, `inferred[]` (hanya bucket Strong dengan counts+rasios terhitung Python), dan `evaluations[]` tepat satu per evidence key yang dievaluasi.

## 5. Evaluation Outcome Semantics

| Outcome | Makna | Tindakan Laravel yang diikat |
|---|---|---|
| `emitted` | Strong, lolos precedence, ada di `inferred[]` | Upsert sebagai `valid` |
| `conflicting` | Positif & negatif sama-sama ≥ ambang konflik (PROPOSED) | Snapshot lama **tidak berubah** |
| `stale` | Bukti terakhir di luar jendela segar | Tandai `stale` (bukan hapus) |
| `insufficient` | Total evidence di bawah minimum (PROPOSED) | Snapshot lama **tidak berubah** |
| `weak` | Dominasi di bawah ambang | Snapshot lama **tidak berubah** |
| `suppressed_by_explicit` | Strong, tetapi explicit saat ini melarang arahnya | Tandai `suppressed_by_explicit`; reaktivasi hanya lewat batch sukses berikutnya yang memuat bucket itu lagi |

Key yang tidak muncul di `evaluations[]` berarti **tidak dievaluasi pada batch ini** — tidak pernah berarti insufficient/stale/deleted. Batch kosong ber-scope penuh adalah heartbeat: tanpa perubahan status bucket apa pun.

## 6. Full dan Partial Scope Semantics

- **Scope inferensi Python** selalu tepat evidence keys yang dikirim (full maupun partial) — tidak pernah seluruh taxonomy dan tidak pernah snapshot tersimpan.
- **Scope rekonsiliasi Laravel** terpisah: `full_profile` membuka seluruh snapshot untuk transisi lifecycle yang alasannya terbukti dari batch; `partial` membatasi transisi pada `scoped_keys` saja, termasuk supersession akibat perubahan versi algoritme.
- Evidence/bucket di luar scope partial adalah kesalahan kontrak permintaan (batch invalid), bukan diabaikan diam-diam.

## 7. Empty Batch dan Missing Evaluation Semantics

- `evidence=[]` + `full_profile` → `200` dengan `inferred=[]`, `evaluations=[]`; penerapan Laravel menaikkan revisi batch tetapi tidak mengubah status bucket mana pun (termasuk tidak men-stale-kan berdasarkan umur bukti — kedaluwarsa waktu adalah proses lifecycle terpisah).
- Key tanpa `evaluations[]` pada batch sukses: tidak ada perubahan inferred untuk key itu melalui batch ini.
- Permission ini tidak mengubah aturan bahwa transisi stale/suppressed/superseded yang sah tetap dapat terjadi pada batch sukses **non-kosong** yang membawa evidence/explicit yang membuktikannya.

## 8. Authentication dan Security

- Header service yang sama dengan rank: `X-Service-Token`, dibandingkan constant-time; `401` untuk hilang/salah. Tak ada mekanisme paralel baru.
- Pseudonimisasi dilakukan Laravel (HMAC, dari pipeline ekstraksi yang ada); Python menerima hanya pseudonim dan agregat.
- Batas payload yang ada berlaku (middleware 1 MiB + ≤1000 baris evidence). Log tidak boleh memuat payload evidence, preferensi, atau token — hanya korelasi (`request_id`/`batch_id`) dan kode hasil.
- Python tidak dapat melewati eligibility gate Laravel secara struktural (tidak ada field keputusan semacam itu dalam kontrak).

## 9. Error Contract

Bentuk respons error **tidak berubah**: `ErrorResponse{code, message, details, request_id}`; `retryable` **belum** disetujui dan tidak ditambahkan pada tahap ini.

| HTTP | `code` | Kondisi |
|---|---|---|
| 401 | `authentication_failed` | Token hilang/salah |
| 409 | `contract_version_mismatch` | `contract_version` salah/tak didukung (implementasi endpoint wajib memetakannya eksplisit dari error validasi field ini — bukan `422` generik) |
| 409 | `taxonomy_version_mismatch` | Pin taxonomy ≠ taxonomy termuat |
| 413 | `payload_too_large` | Body melebihi batas middleware existing |
| 422 | `validation_error` | Skema/semantik invalid (counts, streak>negative, cutoff lampau, duplicate key, scope tak valid) |
| 503 | `taxonomy_unavailable` / `ranking_unavailable` | Taxonomy gagal integritas (inferensi tak dapat berjalan dengan benar) |

Malformed JSON mengikuti jalur validasi FastAPI existing (`422`); tidak ada `400` baru yang diperkenalkan.

## 10. Idempotency dan Concurrency

- `batch_id` = identitas batch; penerapan ulang batch yang sama di Laravel adalah no-op (tanpa delta snapshot berulang).
- `base_revision` = token optimistik: batch yang basisnya bukan revisi berjalan ditolak tanpa perubahan (stale-write).
- `request_id` hanya tracing; **bukan** penentu urutan. Urutan ditentukan revisi, tidak pernah `batch_id` maupun jam dinding.
- Python tidak menyimpan revisi/snapshot apa pun; seluruh penegakan konkurensi berada di transaksi Laravel (pemeriksaan ulang revisi di dalam transaksi + kunci baris profil, rancangan stored di lifecycle design).
- Batch gagal/invalid pada tahap mana pun tidak mengubah snapshot maupun revisi.

## 11. Open Decisions

| ID | Keputusan | Status | Menghalangi implementasi endpoint pertama? |
|---|---|---|---|
| D-1a | Penempatan: endpoint terpisah `/api/v1/profile/infer` | **DECIDED** (desain); implementasi belum dilakukan | Tidak |
| D-1b | Nilai timeout klien numerik | OPEN | Tidak — kebijakan pemanggil, dapat dikonfigurasi |
| D-1c | Field `retryable` pada error bersama | OPEN (belum disetujui; tidak diimplementasikan) | Tidak — aditif bila kelak disetujui |
| D-1d | `evaluations[]` per-key vs ringkasan | **DECIDED** per-key dipertahankan | Tidak |
| B-1 | Bentuk bucket adaptif di HTTP | DECIDED sebagai model library; pengiriman HTTP menunggu implementasi endpoint ini | Tidak untuk skeleton endpoint |
| B-2 | Section/contact/composition di kontrak | DEFERRED | Tidak |
| B-3 | Ambang bukti final | OPEN (PROPOSED berlaku sebagai konstanta awal) | Tidak untuk implementasi; ya untuk klaim kualitas |
| B-3b | Durasi retensi stale final | OPEN (kebijakan awal 90 hari pada simulator) | Tidak |
| B-4 | Feedback pasca-pakai → sinyal adaptif | OPEN | Tidak |
| B-5 | Metadata sesi/exposure | OPEN | Tidak |
| B-6 | Semantik unlike | OPEN | Tidak |
| O-7 | Urutan verification tier dalam fusion | OPEN (ranah fusion/Stage 6, bukan endpoint ini) | Tidak |
| P-1 | Formula agregasi outfit final | OPEN (mean PROPOSED) | Tidak |

## 12. Compatibility Requirements

- `/api/v1/rank`, taxonomy, scoring, auth, middleware, dan bentuk error existing **tidak berubah** oleh kontrak ini; endpoint inferensi adalah permukaan tambahan dengan pola yang sama.
- Klien lama tidak terpengaruh: tidak ada field bersama yang diubah atau dihapus.
- Kontrak berversi eksplisit (`inference-1`); perubahan bentuk apa pun menaikkan versi dan memerlukan negosiasi `409` di atas, bukan penerimaan diam-diam.

## 13. Implementation Acceptance Criteria

Endpoint pertama dinyatakan selesai hanya bila seluruhnya terbukti dengan eksekusi aktual pada tahap implementasinya:

1. Route `POST /api/v1/profile/infer` terdaftar dengan auth yang sama dan middleware batas ukuran yang sama; `/api/v1/rank` tak berubah perilakunya.
2. Request tervalidasi model persis §3 (termasuk `contract_version` wajib eksplisit, scope kombinasi, cutoff, strict counts); respons sesuai §4 termasuk `evaluations[]` satu per evidence key.
3. Pemetaan error §9 terbukti per barisnya oleh test HTTP (termasuk pemetaan khusus `contract_version` → `409`).
4. Batch kosong terbukti heartbeat (tanpa perubahan snapshot di sisi pemanggil uji).
5. Tidak ada PII/secret/payload mentah dalam respons maupun log pada test.
6. Suite penuh + mypy strict + ruff pada scope tersentuh hijau dari run aktual tahap implementasi tersebut.

**Keputusan: APPROVED FOR PYTHON ENDPOINT IMPLEMENTATION** — kelima syarat pada tugas tahap ini terpenuhi: request/response tidak bertentangan dengan model Python, Laravel dapat menerapkan respons (termasuk membedakan keenam outcome) tanpa menebak, tidak ada field wajib yang tak terdefinisi, setiap status/error memiliki pemetaan yang dinyatakan, dan seluruh keputusan yang belum disetujui tetap tercatat terbuka di §11 tanpa disamarkan.
