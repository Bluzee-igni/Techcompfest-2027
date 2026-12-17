# Stage 5.3 — Laravel HTTP Adapter for Profile Inference

## 1. Executive Summary

`ProfileInferenceClient` (Laravel) memanggil `POST /api/v1/profile/infer` Python, memvalidasi respons secara ketat terhadap kontrak B-1, dan mengembalikan payload tervalidasi atau melempar exception bertipe. Tidak ada logika inferensi, retry otomatis, persistensi, atau akses database di adapter. Terverifikasi oleh 19 tests dengan HTTP faking (tanpa jaringan, tanpa DB) dan suite Laravel penuh yang hijau.

Status: **IMPLEMENTED AND VERIFIED** (adapter), dengan batasan di §9.

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal | 50 baris (3 modified teammate + penghapusan `data-pipeline/` pihak lain + untracked Stage 4) | 11 entri untracked teratas |
| Kontrak acuan | — | `POST /api/v1/profile/infer` IMPLEMENTED AND VERIFIED (Stage 5.2, 20 HTTP tests) |

## 3. Adapter Architecture

```
Pemanggil Laravel
  -> ProfileInferenceClient::infer(array $request)
       -> POST {base_url}/api/v1/profile/infer  (X-Service-Token, timeout config)
       -> map status HTTP -> typed exception (tanpa retry)
       -> validateResponse() ketat (§6)
  -> array InferenceResponse tervalidasi
```

- Satu-satunya dependensi: `Http` facade (dapat di-fake penuh di test) + config `skinfit_python`.
- Tidak ada akses DB/model, tidak ada state antar-panggilan, tidak ada logging (tidak ada `Log::*` di adapter — token/payload tidak pernah tercatat).

## 4. Configuration

`config/skinfit_python.php` (file milik harness 4.2.5, dikembangkan aditif):

| Key | Env | Default | Catatan |
|---|---|---|---|
| `base_url` | `SKINFIT_AI_BASE_URL` | `http://127.0.0.1:8000` | Satu-satunya sumber base URL |
| `service_token` | `SKINFIT_AI_SERVICE_TOKEN` | *(kosong)* | Header hanya dikirim bila terkonfigurasi; tak ada default tersemat |
| `timeout_seconds` | `SKINFIT_AI_TIMEOUT_SECONDS` | `5` | Nilai awal yang dapat dikonfigurasi; bukan kebijakan timeout final (OPEN D-1b) |
| `python_taxonomy_version` | `SKINFIT_TAXONOMY_VERSION` | *(kosong)* | Pin dari B-3, dipakai validator respons |

Tidak ada secret hardcoded di source/config; token hanya dari environment.

## 5. Request Contract

Payload diteruskan apa adanya dari pemanggil (yang menyiapkannya, mis. dari `PythonRankRequestSerializer` + agregat evidence) setelah adapter menambahkan header token. Adapter tidak mengubah field, tidak menambah `algorithm_version`, dan tidak menyisipkan identitas apa pun. Bentuk request persis `InferenceRequest` Python (diverifikasi test terhadap captured request: URL, header, `batch_id`, `contract_version`, evidence).

## 6. Response Validation

`validateResponse()` menolak (dengan `InvalidProfileInferenceResponseException`, tanpa meneruskan sebagian apa pun) bila salah satu berikut terjadi:

- Kunci wajib hilang; `contract_version ≠ inference-1`.
- `batch_id`, `base_revision`, `user_ref`, `evaluation_scope`, atau `evidence_cutoff` (dibandingkan sebagai instan) tak sama dengan request; `request_id` tak sama bila request mengirimnya.
- `algorithm_version` kosong; `taxonomy_version` tak sama dengan pin terkonfigurasi bila pin ada.
- `evaluations`: key duplikat; himpunan key ≠ himpunan evidence keys (missing/extra sama-sama ditolak); outcome di luar enum.
- `inferred`: key duplikat; `confidence_tier ≠ strong`; direction invalid; counts bukan int ≥0 (bool/float ditolak oleh pemeriksaan `is_int`); streak > negative; `total_evidence ≠ pos+neg`; rasio non-numerik/tak hingga/di luar [0,1] atau tak sama dengan counts (>1e-6).
- Konsistensi silang: himpunan key `emitted` harus tepat sama dengan himpunan key `inferred` (emitted tanpa bucket ditolak; bucket tanpa emitted ditolak).

## 7. Error Handling

| Kondisi | Exception | Status/code terbawa |
|---|---|---|
| 401 | `ProfileInferenceAuthenticationException` | `authentication_failed` |
| 409 | `ProfileInferenceConflictException` | `contract_version_mismatch` / `taxonomy_version_mismatch` (dari body) |
| 413 / 422 | `ProfileInferenceValidationException` | `payload_too_large` / `validation_error` |
| 503 / 5xx lain | `ProfileInferenceUnavailableException` | dari body bila ada |
| Timeout (ConnectionException "timed out") | `ProfileInferenceTimeoutException` | — |
| Connection error lain | `ProfileInferenceConnectionException` | — |
| 200 malformed / tak konsisten | `InvalidProfileInferenceResponseException` | 200 |

Tidak ada retry otomatis (kebijakan retry tetap OPEN D-1b/c). Exception tidak pernah memuat token (teruji) maupun payload mentah; pesan berasal dari field `message` Python atau teks generik lokal.

## 8. Test Results

`tests/Feature/ProfileInferenceClientTest.php` — **19 passed** (Http::fake, tanpa DB/jaringan): bentuk request & header, base URL dari config, respons valid, mismatch batch/revision/user/taxonomy, evaluation duplikat & hilang, emitted-tanpa-bucket, counts & rasio invalid, confidence tier invalid, pemetaan 401/409/413/422/503, timeout, connection error, JSON malformed, dan token tak bocor ke pesan exception.

Regresi:

| Run | Hasil |
|---|---|
| Laravel full suite (`DB_CONNECTION=sqlite DB_DATABASE=:memory:`) | **230 passed, 7 skipped, 0 failed** (237 tests; skip = konkurensi MySQL yang memang gated-driver) |
| Python full suite | **394 passed, 16 skipped** (tak ada perubahan Python sesi ini) |
| `mypy src tests` | **Success, 88 files** |

Timeout dapat dikonfigurasi terbukti dari jalur kode (nilai config diteruskan ke `Http::timeout()`; teramati tidak langsung via fake — dicatat sebagai batasan bukti, bukan klaim terukur).

## 9. Known Limitations

- Adapter belum dipanggil kode produksi Laravel mana pun (tidak ada pemanggil); ini lapisan transport tervalidasi, bukan integrasi.
- Timeout default 5s adalah nilai awal yang dapat dikonfigurasi; kebijakan timeout/retry final tetap OPEN (D-1b).
- Validasi respons ditujukan pada bentuk B-1 saat ini; perubahan kontrak kelak harus merefleksi di validator ini (kegagalan validasi adalah fail-closed yang disengaja).
- Tidak ada persistensi/rekonsiliasi snapshot di tahap ini (desain §8 lifecycle tetap acuan tahap berikutnya).

## 10. Files Changed

**Laravel (baru):**
- `app/Services/Python/ProfileInferenceClient.php`
- `app/Services/Python/Exceptions/{ProfileInferenceException, ProfileInferenceAuthenticationException, ProfileInferenceConflictException, ProfileInferenceValidationException, ProfileInferenceUnavailableException, ProfileInferenceTimeoutException, ProfileInferenceConnectionException, InvalidProfileInferenceResponseException}.php`
- `tests/Feature/ProfileInferenceClientTest.php`

**Laravel (diubah):**
- `config/skinfit_python.php` (+`base_url`, `service_token`, `timeout_seconds` — semua env-backed)

**Python:** hanya dokumen ini (di `docs/AI/` repo Python). Tidak ada perubahan endpoint Python, kontrak, atau DB.

## 11. Implementation Status

**IMPLEMENTED AND VERIFIED** — adapter mengirim request sesuai kontrak Python (terbukti dari captured request), memvalidasi respons secara menyeluruh termasuk konsistensi emitted↔inferred dan pencocokan identitas, menangani seluruh kelas error (401/409/413/422/503/timeout/koneksi/malformed) dengan exception terpisah tanpa retry diam-diam, tidak ada secret hardcoded atau bocor, dan full suite Laravel tidak mengalami regresi (230 passed pada lane sqlite; lane MySQL pada sesi 4.2.x untuk konkurensi). Tidak ada commit/push.
