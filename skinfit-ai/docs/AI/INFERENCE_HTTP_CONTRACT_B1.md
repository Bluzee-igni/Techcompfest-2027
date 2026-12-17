# B-1 — Inference HTTP Contract (Design, Not Yet an Endpoint)

Desain kontrak `POST /api/v1/profile/infer` antara Laravel (pemilik data) dan Python (inferensi stateless). **Endpoint ini belum diimplementasikan**: model library di `src/skinfit_ai/experiments/inference_contract.py` adalah spesifikasi yang dapat diuji; tidak ada route, tidak ada perubahan pada `/api/v1/rank`, tidak ada dependency baru.

Status penandaan: **DECIDED** = dibekukan di dokumen+model ini; **PROPOSED** = angka/bentuk awal menunggu persetujuan/kalibrasi; **OPEN** = keputusan pemilik proyek.

## 1. Tujuan dan Batas Kontrak

Tujuan: Laravel mengirim **agregat bukti terhitung** (bukan riwayat mentah, bukan identitas asli) dan menerima bucket inferensi terverifikasi untuk disimpan sebagai snapshot profil AI. Batas keras:

- Python tidak menyimpan profil, tidak menulis database, tidak menentukan eligibility/verification, dan tidak mengarang bucket di luar bukti yang dikirim.
- Laravel memvalidasi seluruh respons sebelum mengubah snapshot apa pun; batch gagal tidak mengubah apa pun.
- Kontrak ini tidak mengubah `/api/v1/rank`, scoring produksi, atau taxonomy.

## 2. Ownership

| Komponen | Owner |
|---|---|
| Identitas, explicit profile, interaction history, pseudonimisasi | Laravel |
| Agregasi evidence per bucket konteks | Laravel (menghitung; Python hanya menerima counts) |
| Normalisasi material & inferensi bukti | Python |
| Validasi respons & penyimpanan snapshot | Laravel |
| Transaksi, locking, revision, idempotency penerapan | Laravel |
| Timeout/retry/fallback saat memanggil | Laravel (pemanggil) |

## 3. Request Schema — `POST /api/v1/profile/infer` (PROPOSED endpoint)

Auth mengikuti pola Stage 3 yang sudah ada: header `X-Service-Token` (service-to-service, constant-time compare). Body dibatasi middleware yang ada (1 MiB `Content-Length` → `413`).

| Field | Type | Required | Nullable | Constraint | Owner | Fungsi |
|---|---|---|---|---|---|---|
| `contract_version` | string literal | **Ya, tanpa default** | Tidak | harus persis `inference-1`; ketiadaan ditolak validasi | Laravel→Python | Negosiasi versi kontrak yang eksplisit; tak cocok → `409` |
| `request_id` | string | Tidak | Ya | 1–128 | Laravel | Korelasi/tracing; diecho |
| `batch_id` | string | **Ya** | Tidak | 1–128 | Laravel | Identitas batch untuk idempotency penerapan (Laravel yang mengeksekusi; Python hanya mengecho & risiko dedupe ada di sisi penyimpan) |
| `base_revision` | int strict | **Ya** | Tidak | ≥0 | Laravel | Token konkurensi: revisi profil yang menjadi dasar batch ini |
| `evidence_cutoff` | datetime aware | **Ya** | Tidak | tz-aware; evidence sesudahnya ditolak | Laravel | Batas as-of batch; sumber kebenaran "sekarang" inferensi + recency |
| `user_ref` | string | **Ya** | Tidak | 1–128, pseudonim opaque | Laravel | Korelasi respons↔pengguna di sisi Laravel; **bukan** kunci penyimpanan Python dan bukan identitas asli |
| `expected_taxonomy_version` | string | Tidak | Ya | ≤32 | Laravel | Pin taxonomy; tak cocok → `409` (pola existing) |
| `explicit` | PreferenceInput | Tidak | Ya | schemas.rank existing | Laravel | Hanya untuk precedence. **Pengirim wajib memfilter**: kirim hanya term yang beririsan dengan `attribute_value` material pada evidence (minimisasi) |
| `evaluation_scope` | enum | Ya (default `full_profile`) | Tidak | `full_profile\|partial` | Laravel | Cakupan evaluasi batch — dua lapis yang berbeda: **scope inferensi Python** = tepat key-key di `evidence[]` (tidak pernah seluruh taxonomy, tidak pernah snapshot tersimpan); **scope rekonsiliasi Laravel** = untuk `full_profile` seluruh key snapshot boleh bertransisi menurut lifecycle design, untuk `partial` hanya `scoped_keys`. Mencampur keduanya adalah kesalahan desain. |
| `scoped_keys` | ScopeKey[] | Bersyarat | — | ≤1000, unik; **wajib non-kosong iff `partial`**, wajib kosong untuk `full_profile` | Laravel | Daftar key yang dievaluasi pada partial |
| `evidence` | EvidenceRow[] | Tidak (default []) | — | ≤1000 baris, key unik | Laravel | Agregat counts per bucket (di bawah) |

`EvidenceRow`: `attribute_type` (1–64), `attribute_value` (1–128), `weather_bucket` (`hot|cold|mild|unknown|any`), `activity_bucket` (default `any`, ≤64), `positive_count`/`negative_count`/`consecutive_negative_count` (int strict ≥0, streak ≤ negative_count), `last_evidence_at` (aware). **Rasio tidak dikirim** — Python menghitungnya dari counts (satu pemilik matematika).

Field dari daftar kandidat yang **sengaja tidak dimasukkan**: `algorithm_version` pada request (Python adalah otoritas versi algoritme; ia mengembalikannya di respons — memintanya dari pemanggil hanya menciptakan titik divergensi), `user_id` mentah/email/nama (dilarang minimisasi), riwayat interaksi mentah (dilarang prinsip §1), dan `rating` (kontrak implisit biner; tidak ada kolom rating dalam bukti agregat).

## 4. Response Schema

| Field | Type | Isi |
|---|---|---|
| `contract_version` | literal `inference-1` | Echo versi yang diproses |
| `request_id` | string\|null | Echo request |
| `batch_id` | string | Echo identitas batch (Laravel mencocokkannya sebelum menyimpan) |
| `base_revision` | int | Echo token konkurensi yang diproses |
| `evaluation_scope` | enum | Echo scope terpakai |
| `evidence_cutoff` | datetime | Echo as-of yang dipakai inferensi |
| `user_ref` | string | Echo pseudonim |
| `algorithm_version` | string | Versi inferensi yang menghasilkan (`preference-inference-1`) |
| `taxonomy_version` | string | Versi taxonomy termuat |
| `inferred[]` | bucket Strong | `direction`, `confidence_tier:"strong"`, counts, ratios terhitung, total |
| `evaluations[]` | per-key verdict | Satu entri **per evidence row dalam scope**: `emitted\|conflicting\|stale\|insufficient\|weak\|suppressed_by_explicit` (inilah yang memungkinkan Laravel membedakan evidence kurang dari stale, §5) |

Aturan respons: hanya bucket yang memenuhi gerbang muncul di `inferred`; tidak ada field eligibility/verification; `confidence_tier="strong"` adalah kategori aturan bukti — **bukan** probabilitas terkalibrasi dan tidak boleh disajikan sebagai skor kepercayaan numerik.

### Semantik `evaluations[]` per key

Satu entri per evidence row yang dikirim, dengan outcome yang menentukan tindakan Laravel:

| Outcome | Makna | Tindakan Laravel yang diikat |
|---|---|---|
| `emitted` | Bucket strong diterbitkan (dan muncul di `inferred[]`) | Upsert sebagai `valid` |
| `conflicting` | Bukti bertentangan (gerbang konflik pertama) | Snapshot lama **tidak berubah** |
| `stale` | Bukti terakhir di luar jendela segar | Tandai `stale` (bukan hapus) |
| `insufficient` | Total evidence di bawah minimum | Snapshot lama **tidak berubah** |
| `weak` | Dominasi di bawah ambang | Snapshot lama **tidak berubah** |
| `suppressed_by_explicit` | Strong, tetapi explicit saat ini melarang arahnya | Tandai `suppressed_by_explicit`; reaktivasi hanya lewat batch sukses berikutnya yang memuat bucket itu lagi |

Key tanpa evidence baru **tidak muncul** di `evaluations[]` dan Python tidak menyimpulkan apa pun tentangnya; transisi key semacam itu (bila scope-nya full) sepenuhnya berada di rekonsiliasi Laravel menurut lifecycle design. Tidak ada outcome yang berarti "hapus snapshot".

**Batch kosong (`evidence=[]`, `full_profile`):** hasil inference adalah `inferred=[]` dan `evaluations=[]` — batch kosong adalah heartbeat yang **tidak menghapus, tidak men-stale-kan, dan tidak mengubah status snapshot mana pun** (termasuk saat algoritme berubah). Kedaluwarsa lifecycle berbasis waktu adalah proses terpisah dari batch inferensi; ia tidak boleh disimpulkan dari ketiadaan key. Key yang absen dari `evaluations[]` tidak boleh dianggap `insufficient`, `stale`, atau deleted oleh Laravel — ketiadaan hanya berarti "tidak dievaluasi pada batch ini".

## 5. Contoh (sintetis)

Request:

```json
{
  "contract_version": "inference-1",
  "request_id": "req-inf-001",
  "batch_id": "batch-2026-001",
  "base_revision": 4,
  "evidence_cutoff": "2026-12-12T12:00:00+00:00",
  "user_ref": "u_pseudonym_echo_only",
  "expected_taxonomy_version": "1.0.0",
  "explicit": {"preferred_materials": ["cotton"], "avoided_materials": ["wool"]},
  "evaluation_scope": "partial",
  "scoped_keys": [{"attribute_type": "material", "attribute_value": "cotton", "weather_bucket": "hot", "activity_bucket": "any"}],
  "evidence": [
    {"attribute_type": "material", "attribute_value": "cotton", "weather_bucket": "hot", "activity_bucket": "any",
     "positive_count": 8, "negative_count": 1, "consecutive_negative_count": 0, "last_evidence_at": "2026-12-10T09:00:00+00:00"}
  ]
}
```

Response (ilustratif dari library yang sama, diproses `infer_from_contract`):

```json
{
  "contract_version": "inference-1",
  "request_id": "req-inf-001",
  "batch_id": "batch-2026-001",
  "base_revision": 4,
  "evaluation_scope": "partial",
  "evidence_cutoff": "2026-12-12T12:00:00+00:00",
  "user_ref": "u_pseudonym_echo_only",
  "algorithm_version": "preference-inference-1",
  "taxonomy_version": "1.0.0",
  "inferred": [
    {"attribute_type": "material", "attribute_value": "cotton", "weather_bucket": "hot", "activity_bucket": "any",
     "direction": "positive", "confidence_tier": "strong", "positive_count": 8, "negative_count": 1,
     "consecutive_negative_count": 0, "positive_ratio": 0.888, "negative_ratio": 0.111, "total_evidence": 9}
  ],
  "evaluations": [
    {"attribute_type": "material", "attribute_value": "cotton", "weather_bucket": "hot", "activity_bucket": "any", "outcome": "emitted"}
  ]
}
```

## 6. Validation & Fail-Closed

| Kondisi | Status HTTP (desain) | `code` | Efek |
|---|---|---|---|
| JSON malformed | (422 mengikuti pola FastAPI existing — lihat §8) | `validation_error` | batch ditolak; tak ada perubahan |
| `contract_version` tak didukung | 409 | `contract_version_mismatch` | batch ditolak |
| Taxonomy pin tak cocok | 409 | `taxonomy_version_mismatch` | batch ditolak (pola existing) |
| Evidence sesudah `evidence_cutoff` | 422 | `validation_error` (`evidence_after_cutoff` di details) | batch ditolak |
| Counts negatif/bool/float, streak > negative | 422 | `validation_error` | batch ditolak |
| Duplicate evidence key / scoped key | 422 | `validation_error` | batch ditolak |
| Partial tanpa scoped_keys; full dengan scoped_keys; evidence di luar scope | 422 | `validation_error` | batch ditolak |
| Weather bucket di luar enum | 422 | `validation_error` | batch ditolak |
| `last_evidence_at`/cutoff naive | 422 | `validation_error` | batch ditolak |
| Response Laravel: batch_id/scope/cutoff tak sama dengan request | Laravel menolak (fail-closed lokal) | — | snapshot tak berubah |
| Response: bucket di luar scope / duplikat / skor tak hingga | Laravel menolak utuh | — | snapshot tak berubah, revision tak naik |

Prinsip umum: **satu cacat validasi menolak seluruh batch** — tidak ada penerapan sebagian. Python tidak pernah menyatakan user/outfit eligible; validasi di atas adalah validitas bentuk/bukti, bukan keputusan produk.

## 7. Error Contract

Perbandingan dengan pola existing (DECIDED): pertahankan bentuk `ErrorResponse{code, message, details, request_id}` — **jangan** mengganti nama menjadi `error_code` (konsistensi klien yang sudah ada). Tambahan yang diusulkan untuk endpoint ini: field opsional `retryable: boolean` pada respons error (diatur pemanggil berdasarkan `code`: timeout/503 = true, validasi/konflik versi = false) — penambahan aditif yang perlu disetujui. Pemetaan status:

| Kondisi | HTTP | `code` | retryable (usulan) |
|---|---|---|---|
| Auth gagal/hilang | 401 | `authentication_failed` | false |
| Contract/taxonomy version mismatch | 409 | `*_version_mismatch` | false (perbaiki pin, jangan retry buta) |
| Payload > batas middleware (1 MiB) | 413 | `payload_too_large` | false |
| Semantic/schema validation | 422 | `validation_error` | false |
| Inference unavailable | 503 | `ranking_unavailable`/`taxonomy_unavailable` | true |

`400` tidak diperkenalkan: request JSON malformed mengikuti jalur validasi FastAPI existing (`422`), menjaga satu pola di seluruh API — keputusan eksplisit, bukan kelupaan. Tidak ada traceback/secret/PII/evidence mentah di respons error mana pun.

## 8. Idempotency & Concurrency

- `batch_id`: identitas batch dari Laravel. Penerapan ulang batch yang sama (retry jaringan, proses ganda) harus no-op di sisi penyimpan Laravel — Python hanya mengecho dan tidak menyimpan apa pun (stateless murni).
- `request_id`: tracing saja, tanpa semantik penyimpanan.
- `base_revision`: token konkurensi optimistik. Urutan batch ditentukan revisi profil, **tidak pernah** oleh `batch_id`.
- Penerapan Laravel (rancangan, belum diimplementasikan): satu transaksi + kunci baris profil; periksa ulang `base_revision` di dalam transaksi; batch dengan base usang ditolak tanpa perubahan; duplikat `batch_id` mengembalikan hasil sebelumnya. Timeout pemanggil: retry aman karena penerapan idempoten (dari sisi Laravel) dan inferensi murni (dari sisi Python).

## 9. Security Boundary

- Auth service-to-service yang sama dengan `/api/v1/rank` (header `X-Service-Token`, constant-time). Pseudonimisasi HMAC dilakukan **di Laravel** (secret dataset tidak pernah menyeberang ke Python).
- Payload minimum: evidence teragregasi + irisan explicit yang beririsan dengan evidence. Tidak ada nama/email/user-id asli, tidak ada riwayat mentah, tidak ada teks bebas.
- Batas ukuran: middleware 1 MiB existing + maks 1000 baris evidence. Rate limiting pemanggil adalah konfigurasi deployment (belum ditetapkan — OPEN, bukan angka di dokumen ini).
- Logging: tanpa PII/evidence mentah di kedua sisi; outcome per-key pada respons adalah data inferensi yang memang untuk disimpan Laravel, bukan untuk log.
- Python tidak memiliki jalur tulis ke database mana pun; ia tidak dapat melewati eligibility gate Laravel secara struktural (tidak ada field keputusan semacam itu di kontrak).

## 10. Open Decisions

| ID | Keputusan | Yang dibutuhkan |
|---|---|---|
| D-1a | Penempatan endpoint: **terpisah** `POST /api/v1/profile/infer` (bukan field pada rank) | **DECIDED** sebagai desain — implementasi endpoint tetap belum dilakukan |
| D-1b | Nilai timeout/retry numerik di klien Laravel | Keputusan operasional deployment |
| D-1c | Penambahan `retryable` ke `ErrorResponse` bersama (aditif) | Persetujuan kontrak |
| D-1d | Apakah `evaluations[]` per-key dikirim penuh atau hanya ringkasan hitungan | Trade-off ukuran payload vs auditabilitas rekonsiliasi |
| B-1 | Kontrak bucket adaptif sebagai keputusan pemilik (register 4.2) | Persetujuan eksplisit sebelum endpoint dibuat |

## 11. Hal yang Belum Diimplementasikan

- Endpoint HTTP `POST /api/v1/profile/infer` (route, auth wiring, handler) — **tidak ada**.
- Klien HTTP Laravel, persistensi snapshot, dan rekonsiliasi transaksional — **tidak ada** (desain lifecycle di `SNAPSHOT_LIFECYCLE_AND_RECONCILIATION.md` adalah spesifikasi untuk itu).
- Pengiriman bucket adaptif ke ranking produksi — **tidak ada**; endpoint rank tidak berubah.
- Rate limiting, timeout numerik, dan field `retryable` pada error bersama — **belum ditetapkan/diimplementasikan**.

## 12. Konsistensi dengan Model yang Ada

Bidang request/response di atas **identik** dengan model tervalidasi di `src/skinfit_ai/experiments/inference_contract.py` (dibuktikan oleh `tests/test_inference_contract.py`, 22 tests termasuk outcome per-key, duplicate key, future evidence, scope). Satu-satunya delta desain terhadap model adalah: HTTP status mapping (§7) dan perilaku kegagalan penyimpanan (§8) — keduanya berada di sisi pemanggil yang belum dibangun, bukan di modelnya.

## 13. Implementasi Aktual (Stage 5.2)

Endpoint **sudah diimplementasikan** dan terverifikasi HTTP tests (20 kasus):

- Route: `POST /api/v1/profile/infer` (`api/routes/profile.py`), terdaftar di factory bersama health/rank; OpenAPI memuat path ini.
- Auth & batas ukuran persis pola `/api/v1/rank` (dependency `require_service_auth`, middleware 1 MiB) — tidak ada mekanisme paralel baru.
- Handler tipis: pin taxonomy diperiksa di route (`409 taxonomy_version_mismatch`), sisanya didelegasikan ke `infer_from_contract` (library murni, tak berubah perilakunya).
- `contract_version` salah/hilang dipetakan handler validasi khusus-path ini ke `409 contract_version_mismatch`; error field lain tetap `422 validation_error`; malformed JSON tetap jalur FastAPI existing.
- Respons adalah model `InferenceResponse` persis (§4) termasuk `evaluations[]` satu per evidence key; tidak ada `retryable`, tidak ada log payload/evidence/token yang ditambahkan.
- Batasan yang masih berlaku: belum ada klien Laravel HTTP, belum ada persistensi snapshot, timeout numerik klien tetap OPEN — ketiganya di luar implementasi endpoint ini.
