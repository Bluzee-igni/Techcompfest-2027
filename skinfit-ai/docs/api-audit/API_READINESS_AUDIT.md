# SkinFit AI — API Readiness Audit (Read-Only)

- **Tanggal audit:** 2026-12-12
- **Target:** `~/Projects/skinfit-ai` (satu-satunya tempat implementasi AI; Laravel hanya akan memanggil API ini)
- **Metode:** inspeksi sumber + pengujian yang benar-benar dijalankan di sesi ini + probe `TestClient` in-process (tanpa jaringan). Repository Laravel **tidak diakses**. Tidak ada file kode yang diubah; satu-satunya artefak adalah laporan ini.
- **Prinsip bukti:** temuan keamanan hanya dinyatakan bila ada boundary + hasil konkret dari kode/probe; perilaku deployment/proxy yang tidak ada di repo dinyatakan *needs validation*, bukan diasumsikan.
- **Klasifikasi status per komponen:** `Implemented+Tested` · `Implemented (belum terbukti penuh)` · `Planned only` (dokumen/kerangka) · `Missing`.

---

## 1. Executive Summary

**API belum siap untuk integrasi Laravel.**

Fondasi (`create_app`, Settings tervalidasi, `GET /health`) sudah ada dan teruji, serta modul taxonomy Stage 2 lengkap secara standalone. Namun **fungsi inti layanan — endpoint ranking kandidat beserta kontrak request/response-nya — belum tersedia sama sekali**: `schemas/`, `ranking/`, `features/`, `etl/`, `evaluation/` masih paket kosong, dan modul taxonomy tidak terhubung ke API.

Di sisi keamanan yang paling kritis: `service_token` divalidasi ketat di konfigurasi dan wajib ada di production, **tetapi tidak pernah diperiksa** — tidak ada dependency, middleware, atau perbandingan token di seluruh `src/`. Probe membuktikan `GET /health` dan bahkan `/docs` + `/openapi.json` tetap `200` tanpa kredensial pada mode production. Selama hanya `/health` yang terekspos dampaknya kecil; begitu endpoint ranking ditambahkan tanpa enforcement, ini menjadi bypass autentikasi service-to-service.

**Status keseluruhan: NOT READY** (lihat §10).

| Komponen | Status |
|---|---|
| App factory + `GET /health` | Implemented+Tested |
| Settings (token format, env, port) | Implemented+Tested |
| Taxonomy (offline, standalone) | Implemented+Tested (tidak terhubung API) |
| Endpoint ranking + kontrak Laravel | **Missing** |
| Auth service-to-service enforcement | **Missing** (config ada, enforcement tidak) |
| Readiness terpisah, limit ukuran, logging | **Missing** |
| Deployment config (Docker/compose/systemd) | **Missing** → *needs validation* |

## 2. API Architecture Inventory

Struktur relevan (`src/skinfit_ai/`):

```text
api/app.py            Application factory (21 baris)
api/routes/health.py  Satu-satunya router: GET /health
config.py             Settings (pydantic-settings, prefix SKINFIT_AI_)
schemas/              KOSONG — hanya docstring paket
ranking/              KOSONG — hanya docstring paket
features/             KOSONG — hanya docstring paket
etl/                  KOSONG — hanya docstring paket
evaluation/           KOSONG — hanya docstring paket
taxonomy/             Lengkap (Stage 2), tidak diimpor API
```

- **Application factory:** `create_app(settings=None)` di `api/app.py:10-21` — settings dapat diinjeksi (dipakai test), `app.state.settings` disimpan, satu router di-mount. Tidak ada lifespan, middleware, exception handler kustom, atau konfigurasi logging di factory.
- **Dependency injection:** tidak ada `Depends(...)` untuk service/auth di seluruh API; satu-satunya akses dependensi adalah `request.app.state.settings` langsung di handler (`routes/health.py:27`).
- **Error handling:** mengandalkan handler default FastAPI/Starlette (`404`/`405`/`422` standar). Tidak ada handler kustom, tidak ada format error yang disepakati atau didokumentasikan untuk Laravel.
- **Health/readiness:** hanya `GET /health` (`routes/health.py:24-33`) — mengembalikan `{status:"ok", service, version, environment}` tanpa memeriksa dependensi apa pun (tidak memuat taxonomy). **Tidak ada** endpoint readiness terpisah (`GET /ready` → probe `404`).
- **Konfigurasi Uvicorn:** tidak ada `__main__`/Dockerfile/compose di repo. README memberi perintah dev: `uv run uvicorn skinfit_ai.api.app:create_app --factory --reload --port 8001` (host default Uvicorn `127.0.0.1`; flag `--reload` tidak layak production). `Settings.host/port/log_level` (`config.py:27-29`) **tidak dikonsumsi** kode mana pun — hanya metadata.
- **Runtime deps** (`pyproject.toml:11-16`): `fastapi`, `pydantic`, `pydantic-settings`, `uvicorn[standard]` — sesuai boundary Stage 2 (tanpa DB driver/ORM).

## 3. Available Endpoints

Terbukti via probe `TestClient` pada sesi ini (bukan asumsi dari nama modul):

| Endpoint | Metode | Hasil probe | Auth | Keterangan |
|---|---|---|---|---|
| `/health` | GET | `200` `{status,service,version,environment}` | Tidak ada | Satu-satunya endpoint aplikasi. `environment` terekspos ke pemanggil. |
| `/health` | POST | `405` | — | Method tidak diizinkan (default). |
| `/ready` | GET | `404` | — | Readiness terpisah **tidak tersedia**. |
| `/rank` / `/recommend` | POST | `404` | — | Endpoint ranking **tidak tersedia** (semua kandidat nama wajar ditolak). |
| `/openapi.json`, `/docs`, `/redoc` | GET | `200` | Tidak ada | Skema OpenAPI & Swagger UI terbuka, termasuk pada mode `production` (probe). |

Tidak ada router lain yang di-mount (`app.py:20` hanya `health_router`).

## 4. Recommendation Pipeline Integration

**Pipeline rekomendasi tidak terhubung ke API — ia belum ada sebagai kode yang dapat dipanggil.**

- `ranking/`, `features/`, `schemas/`, `etl/`, `evaluation/` masing-masing hanya berisi docstring satu baris (`"""... (Stage 2+)"`) — kerangka direktori, bukan implementasi. Tidak ditemukan fungsi ranking, skoring, placeholder, `NotImplementedError`, atau `TODO` eksekusi di `src/skinfit_ai/` (pencarian `rank|candidate|recommend|TODO|placeholder` hanya mengenai docstring).
- **Tidak ada endpoint yang menerima kandidat.** HTTP tidak dapat menerima `allowed product IDs` maupun kandidat inline karena tidak ada route POST aplikasi dan tidak ada schema request.
- **Taxonomy tidak digunakan API.** `grep` untuk `taxonomy|normalize_material|component_match_keys` pada `api/` + `config.py` kosong. Modul taxonomy (normalizer/decomposer/matching, teruji penuh pada Stage 2) berdiri sendiri dan tidak diimpor factory/route mana pun. Jadi klaim “taxonomy digunakan dengan benar oleh API” **tidak dapat dibuat** — tidak ada jalur kode yang menghubungkannya.
- **Konsistensi output ranking:** tidak dapat dinilai; tidak ada output ranking. Kontrak yang direncanakan hanya hidup di `docs/architecture.md` (§1–§2, §5) sebagai teks arsitektur target.
- **Ranking placeholder:** tidak ada — yang ada adalah ketiadaan (bukan stub yang mengembalikan urutan palsu). Ini lebih baik daripada placeholder menyesatkan, tetapi tetap berarti Laravel tidak punya apa pun untuk dipanggil.

## 5. Security Assessment

Temuan dinyatakan dengan boundary + hasil probe/kode. Deployment di luar repo = *needs validation*.

### 5.1 Service-to-service authentication — **Missing enforcement (temuan utama)**
- Konfigurasi token kuat dan teruji: `SecretStr`, ≥32 karakter, tanpa whitespace, wajib saat `app_env=production` (`config.py:39-57`), termask di `repr` (tes `tests/test_config.py:38-93` hijau).
- **Namun token tidak pernah diverifikasi:** tidak ada `Depends`/`Security`/`HTTPBearer`/middleware auth di `src/` (grep kosong). Probe mode production ber-token valid: `GET /health → 200` dan `GET /docs → 200` **tanpa header kredensial apa pun**.
- **Dampak saat ini:** terbatas (hanya health/docs terekspos). **Dampak integrasi:** bila endpoint ranking ditambahkan tanpa enforcement, principal tak berwenang yang dapat menjangkau port layanan dapat menyalahgunakan ranking (boundary Laravel→Python yang dimaksudkan `docs/architecture.md:33-34` tidak ditegakkan).
- **Constant-time comparison:** belum berlaku (tidak ada perbandingan). Implementasi kelak wajib `secrets.compare_digest` (atau `hmac.compare_digest`), bukan `==`.
- *Needs validation:* apakah jaringan deployment benar-benar internal-only (bind/topologi proxy) tidak dapat dibuktikan dari repo ini.

### 5.2 Request size limit, input validation, error leakage — **Missing (belum relevan, wajib sebelum POST)**
- Tidak ada middleware limit ukuran body; tidak ada schema request untuk divalidasi. Saat ini dampaknya nol karena tidak ada endpoint POST aplikasi, tetapi kandidat inline dari Laravel pada dasarnya payload besar — limit (mis. jumlah kandidat + ukuran byte) harus dirancang sebelum endpoint dibuka.
- Satu-satunya validasi input yang ada adalah level konfigurasi (env/port/log/token) dan `HealthResponse`. Error yang terekspos hari ini adalah default FastAPI yang informatif-sewajarnya; tidak ada handler kustom yang membocorkan stack trace di jalur normal. Risiko kebocoran internal pada endpoint masa depan (mis. path file taxonomy, detail registry) harus ditutup dengan format error eksplisit.

### 5.3 Logging — **Missing**
- `log_level` ada di settings tetapi tidak pernah diterapkan (tidak ada `logging`/`getLogger` di `src/`). Tidak ada logging PII hari ini karena tidak ada endpoint yang menerima data pengguna. Sebelum endpoint ranking menerima konteks profil, kebijakan log (tanpa profil/preferensi mentah, tanpa token) harus ditetapkan dan diuji.

### 5.4 Host/deployment & paparan — **sebagian aman secara default, deployment needs validation**
- Default bind Uvicorn `127.0.0.1` dan default `Settings.host=127.0.0.1` adalah posisi aman; tetapi `host` tidak terpakai kode dan tidak ada konfigurasi deployment (Dockerfile/compose/systemd) di repo — cara layanan dijalankan di production **tidak dapat diaudit dari sini**.
- `/docs`, `/redoc`, `/openapi.json` aktif di semua mode termasuk production (probe `200` tanpa auth) dan tidak ada security header (`Content-Security-Policy`, `X-Content-Type-Options`, `Strict-Transport-Security` semuanya absen pada respons `/health`). Untuk layanan internal-only ini berisiko rendah, tetapi pada production sebaiknya docs dimatikan atau dilindungi auth yang sama.
- `/health` mengekspos `environment` + `version` ke pemanggil tak terautentikasi — kategorisasi: informasional (memudahkan fingerprinting), bukan kerentanan tersendiri.

### 5.5 Pemisahan health vs readiness — **Missing**
`GET /health` mengklaim “readiness” di docstring tetapi selalu `ok` tanpa memeriksa taxonomy signature. Untuk ranker berbasis taxonomy, readiness semestinya gagal bila snapshot taxonomy tidak termuat/rusak — saat ini tidak ada pemeriksaan tersebut (dan tidak ada taxonomy yang dimuat sama sekali).

## 6. Test Results

Dijalankan pada sesi ini (`PYTHONDONTWRITEBYTECODE=1`, `-p no:cacheprovider`):

| Suite | Perintah | Hasil aktual |
|---|---|---|
| API/config | `pytest tests/test_health.py tests/test_config.py -q` | **16 passed**, 0 failed |
| Seluruh repo | `pytest tests -q` | **180 passed, 0 failed, 8 skipped** (skip = test live taxonomy tanpa `SKINFIT_LARAVEL_REPO`) |

Probe manual (bukan test suite, dijalankan sesi ini via `TestClient`): `/health 200`, `/ready 404`, unknown route `404`, `POST /health 405`, `POST /rank|/recommend 404`, `/docs`+`/openapi.json` `200` (dev & production settings), production tanpa token ditolak `ValidationError`, production dengan token tetap melayani tanpa header auth.

**Cakupan yang TIDAK ada** (tidak ditemukan file test-nya):
- Endpoint tests selain `/health` — **Missing** (tidak ada endpoint lain).
- Authentication tests (401/403, token salah/benar) — **Missing** (auth tidak diimplementasikan).
- Invalid-request tests untuk payload ranking (422, body oversize, kandidat kosong/duplikat) — **Missing**.
- Recommendation integration tests (Laravel-contract → ranking) — **Missing**.
- Response-contract tests untuk ranking — **Missing**. Yang ada hanya contract `/health` (`tests/test_health.py:9-35`) dan validasi `Settings` (`tests/test_config.py`).
- Taxonomy tests ada dan hijau (bagian dari 180), tetapi murni unit modul — bukan bukti integrasi API.

Test yang hijau membuktikan factory + health + validasi konfigurasi; **tidak** membuktikan kesiapan integrasi.

## 7. Laravel Integration Contract

Kriteria: arsitektur target — Laravel mengirim allowed product IDs + kandidat inline; Python hanya meranking; Python tidak menentukan eligibility final / verification status; Laravel memvalidasi ulang; Laravel tetap sumber kebenaran DB & persistence (`docs/architecture.md §1–§2` selaras).

| Kebutuhan kontrak | Tersedia? | Bukti / catatan |
|---|---|---|
| Request: allowed IDs + kandidat inline terstruktur | **Tidak** | Tidak ada schema/endpoint; `schemas/` kosong. |
| Request: konteks profil relevan (preferensi material ternormalisasi, avoided terms) | **Tidak** | Belum dirancang sebagai skema; taxonomy Python siap offline tetapi tidak terekspos. |
| Response: urutan kandidat (hanya subset input) + skor/metadata, tie-breaking deterministik | **Tidak** | Tidak ada ranking/output. Invarian “output ⊆ input” belum dapat dibuktikan. |
| Response: tidak menetapkan eligibility/verification | N/A (belum ada) | Belum dilanggar karena belum ada; wajib dijaga saat implementasi (Python hanya mengembalikan urutan). |
| Error contract (401 token salah, 422 validasi, 413 oversize, 503 taxonomy belum siap) | **Tidak** | Hanya default FastAPI; belum disepakati/ditulis. |
| Auth service-to-service (header token + constant-time compare) | **Config ada, enforcement tidak** | Lihat §5.1 — Laravel akan mengirim token yang tidak pernah diperiksa Python. |
| Health/readiness untuk orkestrasi Laravel (retry/fallback) | **Sebagian** | `/health` ada; readiness taxonomy tidak. Laravel tidak dapat membedakan “hidup” vs “siap meranking”. |

**Ketidaksesuaian dengan arsitektur target:** bukan pelanggaran batas (Python tetap stateless, tanpa DB — invarian terjaga secara kebetulan karena tidak ada fitur), melainkan **ketidakhadiran kontrak**: Laravel tidak memiliki sesuatu yang aman untuk dipanggil. Risiko integrasi bila dipaksakan sekarang: (1) auth semu (token dikirim tetapi tak diverifikasi), (2) payload kandidat tak berbatas ukuran, (3) tidak ada sinyal readiness taxonomy, (4) docs OpenAPI kosong menyesatkan ekspektasi tim Laravel.

## 8. Missing Components

Urut kontribusi terhadap status NOT READY:

1. **Endpoint ranking + skema kontrak** (`schemas/` + router POST): request kandidat inline + allowed IDs + konteks; response urutan + skor; error contract. — *Blocking.*
2. **Enforcement autentikasi service token:** dependency/FastAPI `Security` dengan `secrets.compare_digest`, diterapkan ke semua route non-health (dan pertimbangkan health). — *Blocking untuk endpoint data.*
3. **Recommendation service** (`ranking/` Rule-Based V2 parity + `features/`): memakai taxonomy (`normalize_material`, `component_match_keys`) dan hanya mengembalikan permutasi subset input. — *Blocking (inti produk).*
4. **Readiness taxonomy:** load + verifikasi checksum pada startup; `/health` (liveness) terpisah dari `/ready` (siap ranking). — *Diperlukan sebelum traffic Laravel.*
5. **Limit & validasi payload:** batas ukuran body, jumlah kandidat, validasi ID duplikat/tak dikenal (fail-closed), tie-breaking deterministik.
6. **Logging terkonfigurasi** dari `log_level` dengan larangan PII/token; handler error tanpa kebocoran internal.
7. **Konfigurasi deployment:** cara bind host/port production, matikan `--reload`/docs di production, security header bila terekspos jaringan.

## 9. Risks and Limitations

- **Risiko auth semu (tertinggi):** token tervalidasi di config memberi rasa aman palsu; probe production membuktikan tidak ditegakkan.
- **Risiko paparan tak disengaja:** tanpa deployment config di repo, tidak dapat dibuktikan layanan hanya reachable internal; docs OpenAPI terbuka memperluas permukaan.
- **Risiko integrasi:** Laravel dapat terikat pada kontrak yang belum ada; perubahan skema kelak berisiko breaking.
- **Batasan audit:** tanpa akses Laravel (sesuai aturan) — sisi pemanggil (retry, timeout, fallback Laravel) tidak dinilai. Tanpa sandbox deployment, klaim jaringan = *needs validation*. Probe hanya in-process `TestClient`, bukan uji jaringan nyata.
- **Yang sudah kokoh:** boundary tanpa-DB terjaga (tidak ada driver), Settings fail-closed untuk token production, taxonomy terverifikasi parity — fondasi ini mengurangi risiko saat pipeline dibangun di atasnya.

## 10. API Readiness Status

### NOT READY

Alasan: fungsi inti (ranking kandidat melalui HTTP dengan kontrak Laravel) belum tersedia, autentikasi service-to-service belum ditegakkan, dan readiness/limit/logging/deployment belum ada. Fondasi factory + health + validasi konfigurasi dan modul taxonomy yang teruji adalah aset nyata, tetapi tidak memenuhi definisi “API yang dapat dipanggil Laravel untuk ranking”.

Perbandingan status komponen: Implemented+Tested (factory, `/health`, Settings) · Implemented standalone (taxonomy) · Planned only (`docs/architecture.md`, kerangka paket) · Missing (ranking, auth enforcement, readiness, limit, logging, deployment).

### Rekomendasi urutan perbaikan (menunggu persetujuan — audit ini tidak mengimplementasikan)
1. Bekukan kontrak skema request/response + error (termasuk invarian output ⊆ input & tie-break) sebagai test kontrak.
2. Implementasikan auth enforcement (`compare_digest`) + test 401/200, dan matikan/lindungi `/docs` di production.
3. Bangun ranking Rule-Based V2 parity di atas taxonomy, hubungkan ke endpoint, uji integrasi Laravel-contract (tanpa klaim efektivitas sebelum human labels).
4. Tambahkan limit payload, readiness taxonomy terpisah, logging aman, dan konfigurasi deployment production (tanpa `--reload`).
5. Baru setelah itu nyatakan READY FOR INTEGRATION dan serahkan ke tim Laravel untuk validasi ulang hasil ranking.
