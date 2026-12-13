# 07 — Deployment and Operations

**Tujuan:** Menilai kesiapan deployment, konfigurasi runtime, observabilitas, dan operasi layanan.  
**Sumber:** `README.md`, `pyproject.toml`, `src/skinfit_ai/config.py`, `src/skinfit_ai/api/`, `.env.example`, inventaris repositori.

---

## 1. Ringkasan Kesiapan

| Aspek | Status | Catatan |
|---|---|---|
| Packaging Python | SIAP | hatchling, `pyproject.toml` |
| Lockfile | SIAP | `uv.lock` |
| Perintah run | TERSEDIA (README) | `uv run uvicorn ... --factory --port 8001` |
| Konfigurasi env | SIAP | prefix `SKINFIT_AI_` |
| Health/readiness | SIAP | `/health`, `/ready` |
| Containerisasi | TIDAK ADA | tidak ada Dockerfile/compose |
| CI/CD | TIDAK ADA | tidak ada workflow |
| Observability | TIDAK MEMADAI | `log_level` tidak terpakai; tanpa metrics/tracing |
| Secret management | MINIMAL | token statis via env |
| Deployment guide | TIDAK ADA | README hanya perintah dev |

Kesimpulan: **siap untuk dijalankan manual di environment terkontrol**, belum siap untuk deployment produksi yang matang.

---

## 2. Prasyarat

- Python 3.12–3.14 (proyek mendeklarasikan `>=3.12,<3.15`; `.python-version` = 3.12).
- `uv` untuk sinkronisasi dependensi (README memakai `uv run`).
- Untuk ETL: dataset eksternal + `jsonschema` (grup `etl`).
- Untuk evaluasi: grup `evaluation` (`numpy`, `pandas`, `scikit-learn`, `matplotlib`).
- Untuk parity Laravel: PHP + checkout Laravel dengan `vendor/`.

---

## 3. Instalasi

```bash
uv sync --group dev
```

Untuk ETL:

```bash
uv sync --group dev --group etl
```

Untuk evaluasi:

```bash
uv sync --group dev --group evaluation
```

Catatan: tidak ada perintah Makefile/script pembungkus; semua langkah manual.

---

## 4. Menjalankan Layanan

Per README (`README.md`, bagian perintah run):

```bash
uv run uvicorn skinfit_ai.api.app:create_app --factory --reload --port 8001
```

Produksi (tanpa reload):

```bash
uv run uvicorn skinfit_ai.api.app:create_app --factory --host 0.0.0.0 --port 8001
```

Catatan penting:

- `create_app` adalah factory; flag `--factory` wajib.
- `Settings.host` dan `Settings.port` **tidak** otomatis dipakai oleh uvicorn; host/port harus diberikan lewat flag atau file konfigurasi proses. Ini duplikasi konfigurasi yang perlu disatukan.
- Tidak ada entrypoint `python -m skinfit_ai` atau `uvicorn.run` internal.

---

## 5. Konfigurasi Environment

| Variabel | Wajib? | Default | Catatan |
|---|---|---|---|
| `SKINFIT_AI_APP_NAME` | Tidak | `skinfit-ai` | Metadata |
| `SKINFIT_AI_APP_ENV` | Tidak | `development` | `production` mengaktifkan aturan ketat |
| `SKINFIT_AI_HOST` | Tidak | `127.0.0.1` | Tidak dipakai otomatis |
| `SKINFIT_AI_PORT` | Tidak | `8001` | Tidak dipakai otomatis |
| `SKINFIT_AI_LOG_LEVEL` | Tidak | `INFO` | Divalidasi, tetapi tidak ditemukan pemakaian logging |
| `SKINFIT_AI_SERVICE_TOKEN` | Wajib di produksi | `None` | ≥32 karakter, tanpa whitespace |
| `SKINFIT_DATASETS_DIR` | ETL | — | Lokasi dataset |
| `SKINFIT_LARAVEL_REPO` | ETL/parity | — | Checkout Laravel |

Bukti: `src/skinfit_ai/config.py:11-56`, `src/skinfit_ai/etl/paths.py:14-42`.

`.env.example` berisi placeholder (`change-me-internal-service-token`), bukan secret nyata. Nilai `.env` sebenarnya tidak didokumentasikan dalam audit ini (diredaksi).

---

## 6. Mode Produksi

Saat `SKINFIT_AI_APP_ENV=production`:

1. `service_token` wajib; jika tidak → aplikasi gagal start (`config.py:53-56`).
2. `/docs`, `/redoc`, `/openapi.json` dimatikan (`app.py:32-34`).
3. Tidak ada perilaku lain yang berubah otomatis (mis. CORS/rate limit tetap tidak ada).

Checklist produksi minimal:

- [ ] Set `SKINFIT_AI_APP_ENV=production`.
- [ ] Set token acak ≥32 karakter dari secret manager.
- [ ] Jalankan di belakang reverse proxy TLS.
- [ ] Batasi akses jaringan ke Laravel/internal saja.
- [ ] Pastikan file taksonomi + manifest tersedia dan checksum cocok.
- [ ] Sediakan probe `/health` dan `/ready`.
- [ ] Tetapkan strategi restart saat taksonomi berubah.

---

## 7. Health, Readiness, dan Lifecycle

| Probe | Path | Perilaku |
|---|---|---|
| Liveness | `/health` | Selalu 200 selama proses hidup; tidak memeriksa dependensi |
| Readiness | `/ready` | 200 hanya jika taksonomi lolos checksum/manifest |

Implikasi:

- Gunakan `/health` untuk restart policy.
- Gunakan `/ready` untuk mengeluarkan instance dari load balancer saat taksonomi rusak.
- Taksonomi di-cache per proses (`functools.cache`); **perubahan file tidak terlihat sampai restart**. Rolling restart diperlukan saat update taksonomi.

---

## 8. Skalabilitas

Karena stateless:

- Dapat di-scale horizontal tanpa session affinity.
- Tidak ada state yang perlu dibagi antar instance.
- Bottleneck utama: CPU untuk scoring/normalisasi dan I/O awal pemuatan taksonomi (sekali per proses).

Belum dievaluasi:

- Throughput/latency di bawah beban.
- Perilaku pada payload maksimum (500 kandidat × 50 material).
- Memori saat memuat taksonomi/korpus besar.

Tidak ada benchmark beban di repositori.

---

## 9. Observability

### 9.1 Logging

- `SKINFIT_AI_LOG_LEVEL` didefinisikan, tetapi tidak ditemukan konfigurasi `logging` yang mengonsumsinya.
- Tidak ada logger terstruktur (JSON), request log, atau access log kustom.
- `request_id` tersedia di response error, tetapi tidak dijamin tercatat di log.

### 9.2 Metrics/Tracing

- Tidak ada Prometheus/OpenTelemetry.
- Tidak ada metrik latency, error rate, atau queue.
- Tidak ada tracing lintas Laravel ↔ Python.

### 9.3 Audit trail

- Tidak ada penyimpanan request/response; sesuai desain stateless.
- Investigasi insiden bergantung pada log infrastruktur (di luar repo).

---

## 10. Keamanan Operasional

| Area | Kondisi | Risiko |
|---|---|---|
| Auth | Token statis di env | Tidak ada rotasi otomatis/kid |
| Transport | Tidak diatur di app | Wajib TLS di reverse proxy |
| CORS | Tidak ada | Aman untuk service-to-service; tidak untuk browser |
| Rate limit | Tidak ada | Flooding/DoS |
| Body limit | 1 MiB via `Content-Length` | Bypass chunked |
| Docs | Mati di produksi | Baik |
| Secret di repo | `.env` di-gitignore | Baik; `.env.example` hanya placeholder |
| Dependency supply chain | `uv.lock` ada | Belum ada audit dependensi otomatis |

---

## 11. Deployment Taksonomi

Karena taksonomi adalah salinan milik Laravel:

1. Perubahan taksonomi harus dikoordinasikan dengan Laravel.
2. Setelah file + manifest diperbarui, **restart** proses Python agar checksum dimuat ulang.
3. Verifikasi `/ready` mengembalikan versi baru.
4. Pastikan `expected_taxonomy_version` klien diperbarui agar tidak 409.

Tidak ada mekanisme hot reload atau dual-version serving.

---

## 12. Data dan Backup

- Layanan tidak memiliki database/state, sehingga tidak ada backup data di sisi Python.
- Backup katalog/interaksi adalah tanggung jawab Laravel.
- Dataset publik/eksperimen (`data/`) tidak di-commit dan tidak memerlukan backup produksi.
- File taksonomi + manifest **harus** ikut artefak rilis dan diverifikasi checksum.

---

## 13. Failure Modes

| Kondisi | Perilaku | Tindakan operator |
|---|---|---|
| Taksonomi hilang/checksum salah | `/ready` 503; rank/profile 503 | Perbaiki file/manifest, restart |
| Token salah | 401 | Periksa konfigurasi klien/secret |
| Body >1 MiB | 413 | Perkecil payload / naikkan batas secara sadar |
| Payload tidak valid | 422 | Perbaiki klien |
| Versi taksonomi mismatch | 409 | Sinkronkan versi |
| Proses crash | Tidak ada state hilang | Restart via orkestrator |
| Upsream Laravel down | Python tetap hidup | Tidak relevan; tidak ada retry internal |

---

## 14. Gap Operasional

1. Tidak ada Dockerfile/compose.
2. Tidak ada CI/CD atau pipeline rilis.
3. Tidak ada dokumentasi deployment produksi.
4. Tidak ada observability (log terstruktur, metrics, tracing).
5. `log_level` tidak berfungsi.
6. Host/port ganda (settings vs flag uvicorn).
7. Tidak ada rate limiting/CORS.
8. Tidak ada mekanisme rotasi token.
9. Tidak ada health check dependensi eksternal (selain taksonomi).
10. Tidak ada runbook insiden.

---

## 15. Rekomendasi

| Prioritas | Rekomendasi |
|---|---|
| P0 | Tambahkan Dockerfile + compose/helm sederhana |
| P0 | Tambahkan CI (test, mypy src, ruff src/tests) |
| P0 | Dokumentasikan deployment produksi (TLS, secret, probe, restart) |
| P1 | Hubungkan `log_level` ke logging terstruktur |
| P1 | Tambahkan metrics dasar (latency, status code, error) |
| P1 | Satukan konfigurasi host/port (env atau flag, bukan dua-duanya) |
| P2 | Tambahkan rate limiting di reverse proxy |
| P2 | Tambahkan mekanisme rotasi token (dual-token window) |
| P3 | Tambahkan load test untuk payload maksimum |
