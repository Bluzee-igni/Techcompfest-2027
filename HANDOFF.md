# HANDOFF — SkinFit AI
Satu-satunya file koordinasi. Dibaca "otak" (Claude/GPT) di setiap sesi. Update di akhir SETIAP tugas.

## 0. Aturan kerja
1. Hanya boleh ada SATU file koordinasi: `HANDOFF.md` di root `skinfit-ai`. Jangan buat `.md`/`.txt`/notebook/laporan baru. Hasil audit cukup di chat, lalu diringkas jadi entri log di sini.
2. Jangan commit, push, merge, rebase, reset, atau ganti branch kecuali diminta eksplisit.
3. Laravel read-only kecuali tugas menyatakan lain. Jangan sentuh perubahan teammate.
4. Jangan pasang dependency, jangan training, jangan baca `.venv`/`node_modules`/`vendor`/`storage`.
5. Jangan klaim berhasil jika belum dijalankan; tulis "belum diverifikasi".
6. Hemat token: grep dulu, baca file target saja, jawaban ringkas.
7. Nama file/fungsi sederhana, bahasa Inggris mudah, satu fungsi per file.

## 1. Peran
- Otak (Claude/GPT): keputusan arsitektur, diagnosis, menulis prompt. Tidak menulis kode di repo.
- Executor (OpenCode): menjalankan prompt, mengubah kode, melapor dengan bukti aktual.
- Lala: menyetujui, menjalankan perintah, menempel hasil ke otak.
- Teammate backend: pemilik perubahan Laravel (jangan ditimpa).

## 2. Tujuan & definisi selesai
Lomba TECHCOMFEST 2027 (Web App). Penyisihan = web ter-hosting + video demo, deadline 18 Des 2026 23.59. Juri menilai produk jadi.
Bagian AI selesai bila:
- D1 Python service jalan sebagai container, masuk compose deploy bersama Laravel.
- D2 Laravel memanggil Python di alur rekomendasi lewat feature flag; fallback otomatis ke rule engine V2 bila Python timeout/error.
- D3 F-07 ditutup dengan keputusan: sumber kebenaran mapping material = Python (verifikasi bukti di T1).
- D4 Smoke test Laravel↔Python lulus dengan bukti nyata.
- D5 Satu README AI singkat + handoff ke UI.
Di luar scope (catat sebagai limitation): stage baru, F-01 human evaluation, browser E2E penuh, training RecBole.

## 3. Keputusan beku
- Status: READY WITH LIMITATIONS, bukan production.
- Tidak ada stage/dokumen baru; rencana hanya di bagian 5.
- Fallback V2 wajib ada.
- B-2 contact likelihood tetap eksperimental, tidak diubah.
- AI dideploy mandiri di host terpisah dari Laravel; Laravel hanya menyetel 4 env (`SKINFIT_AI_BASE_URL`, `SKINFIT_AI_SERVICE_TOKEN`, `SKINFIT_TAXONOMY_VERSION`, `SKINFIT_AI_RANK_ENABLED=true` untuk demo) dan fallback V2 wajib bila Python mati/timeout. Opsi deploy AI: (a) Hugging Face Space Docker `PORT=7860` (Dockerfile `skinfit-ai:hf`, smoke PASS 4/4, user UID 1000), (b) Vercel Python Function (FastAPI/ASGI, `api/index.py` + `vercel.json` + `requirements.txt`, smoke lokal PASS 4/4 pada :8002; HF Docker dan Render butuh bayar/kartu, Vercel gratis).
- Submission final (T5) = `ai-service/` di repo Laravel, salinan `git archive` dari skinfit-ai HEAD `b386727`; sumber kerja AI tetap skinfit-ai — salin ulang dengan satu perintah `git archive` bila ada perubahan. Compose default `AI_BUILD_CONTEXT=./ai-service` (relatif folder `infra/`).
- `docker-compose.prod.yml` TIDAK diubah sampai hosting ditentukan.
- Port Python eksplisit `8001` (Dockerfile sekarang mentaati `${PORT:-8001}`; `EXPOSE 8001` tetap).
- F-07 = CLOSED (T4). Keputusan: sumber kebenaran mapping = Python (`skinfit-ai/src/skinfit_ai/etl/mappings.py`).
- Rank Python lewat flag `SKINFIT_AI_RANK_ENABLED` (default false); diaktifkan untuk demo di T4/T5; meta `ranking_source` tersedia untuk UI.
- Timeout rank final: pertahankan `SKINFIT_AI_RANK_TIMEOUT_SECONDS=2` (live lokal 20 panggilan: min 1 ms, median 1 ms, p95 2 ms, max 2 ms; panggilan pertama 18 ms).

## 4. Status repo (update tiap tugas)
- Python: branch `main`, HEAD `b386727` (deploy-ready README/smoke script; pushed ke `origin/main`; HANDOFF commit akan diikuti), tests terakhir `481 passed, 18 skipped, 1 warning` (`pytest -q`, tanpa env live, 2026-12-13 22:55 WIB). `scripts/smoke_remote.sh` diverifikasi secara lokal terhadap uvicorn (PASS); Docker build/run container: **diverifikasi T2c** (build 45s, image 242MB, smoke PASS 2 putaran: PORT=9090→127.0.0.1:19090 dan default 8001→19090, `id -u`=10001, logs tanpa token); pytest ulang 476 passed/18 skipped/14 errors (14 errors = setUpClass butuh storage benchmark data yang tidak ada di clone bersih, limitation pre-T2, bukan Dockerfile).
- Laravel: branch `feat/data-normalization`, HEAD `3ef5047`, perubahan uncommitted 69 (24 deleted, 12 modified, 33 untracked entries); tidak di-commit/push. T5 menambah `ai-service/` (2.2 MB, 123 file, dari HEAD `b386727`, tanpa HANDOFF/docs/notebooks/scripts) dan mengubah path `PythonContractHarnessTest.php` ke `base_path('ai-service/...')` + default compose `../ai-service` + `.env*.example` variabel AI. Full tanpa live: `270 passed, 14 skipped` (tetap). Live smoke dari folder `ai-service`: 4 passed; latensi p95 2 ms.
- Baseline terakhir yang diketahui otak: Python 481 passed/18 skipped (tanpa env), 497 passed/2 skipped (live); Laravel full 262 passed/10 skipped (pre-T3), 270 passed/10 skipped (post-T3, live off), 270 passed/14 skipped (post-T4/T5, live off); NV-02 closed; F-07 CLOSED; F-01 dilepas.

## 5. Rencana tugas
- T1 Audit wiring & deploy (read-only) — DONE (2026-12-13)
- T2 Containerize Python service (image slim, healthcheck, env) — DONE (build 45s, image 242MB, smoke PASS 2 putaran, `id -u`=10001, logs tanpa token, fix HEALTHCHECK `CMD`)
- T3 Wiring Laravel→Python + flag + fallback — DONE (flag default false; fallback V2; full test 270 passed/10 skipped)
- T4 Smoke test live Laravel↔Python + tutup F-07 — DONE (live 4 passed; latency p95 3 ms; F-07 CLOSED)
- T5 Cek jalur demo + README AI singkat — DONE (README deploy-mandiri + UI contract + checklist demo; copy `ai-service/`; live dari `ai-service` 4 passed)
- T6 Handoff ke UI (kontrak respons untuk UI) — DONE (kontrak `ranking_source`/`ranking_latency_ms` di README)
- T7 UI (consistensi nama SkinFit vs "skinaware" di title/logo/teks/video demo + subdomain) — TODO
- T8 Siapkan layanan kompatibel Hugging Face Spaces (Docker) — DONE (Dockerfile user UID 1000, README YAML header, build `skinfit-ai:hf` 26s, smoke PASS 4/4 PORT=7860, `id -u`=1000, logs tanpa token)
- T9 Siapkan deploy ke Vercel (Python Function, FastAPI/ASGI) — DONE (`api/index.py`, `vercel.json`, `requirements.txt`, `.vercelignore`, build/diverifikasi lokal via uvicorn :8002 smoke PASS 4/4, bundle src 1.9M, tidak ada impor di luar requirements)

## 6. Isu terbuka
- Bukti pembersihan: 24 file `data-pipeline` + `docs/AI` terhapus sebagai perubahan working tree (`.D`, belum di-commit). HEAD masih berisi file; commit terakhir mapping `57cfbb5` (2026-11-25), `docs/AI/README.md` `3ef5047` (2026-12-08, nathavielathalitaaa). Reflog tidak mencatat commit penghapusan; aktor/waktu hapus unstaged tidak bisa dibuktikan dari git. Identitas git lokal = nathavielathalitaaa. Dokumen stage-16..20 memang dihapus di commit `3ef5047` (commit kita).
- Python T2b selesai di-commit (`b90bf5a`: `Dockerfile`, `.dockerignore`, HANDOFF; pushed). T2c verifikasi container selesai (bagian 4 + log); tidak ada blocker Docker.
- Port: compose sekarang eksplisit `8001` (`http://ai:8001`). Default Laravel `SKINFIT_AI_BASE_URL` tetap `http://127.0.0.1:8000` bila env tidak di-set; deploy wajib set eksplisit.
- Env contoh Laravel sudah ditambah (`SKINFIT_AI_*`, `SKINFIT_TAXONOMY_VERSION=1.0.0`, `AI_BUILD_CONTEXT`, `SKINFIT_AI_RANK_ENABLED=false`, `SKINFIT_AI_RANK_TIMEOUT_SECONDS=2`) dengan token kosong; nilai asli tetap harus diset di env deploy. Wiring rank Python selesai di T3 (flag default false, fallback V2, meta `ranking_source`); smoke live Laravel↔Python selesai di T4 tanpa Docker. `ProfileInferenceClient` tetap hanya untuk `/profile/infer` dan belum ada caller produksi.
- Deploy: `infra/compose.yml` sudah punya service `ai` (internal `8001`, healthcheck `/ready`, tanpa `depends_on` dari app). `docker-compose.prod.yml` sengaja tidak diubah sampai hosting ditentukan (masih maps `${APP_PORT:-80}:80` ke container `:8080`). `docker compose -f infra/compose.yml config` di repo gagal karena `infra/env/app.env`/`mysql.env` belum ada; syntax terverifikasi OK pada salinan temp di `/tmp/opencode`.
- Docker verification blocker: **dihapus** — daemon dapat diakses, build/run/smoke container diverifikasi T2c (bagian 4).
- `.env` Laravel berisi nilai rahasia: jangan di-commit/dibagikan.
- Laravel belum di-commit: seluruh integrasi AI (`app/Services/Python/`, `config/skinfit_python.php`, `ai-service/`, test) masih untracked/uncommitted; perlu koordinasi dengan teammate backend sebelum submit.
- Path harness selesai di T5: `PythonContractHarnessTest.php` kini membaca `base_path('ai-service/tests/fixtures/contract/golden_contract_cases.json')`.
- T2 Docker verifikasi: **selesai** (T2c) — build/run/smoke lulus; `Dockerfile` diperbaiki minimal (`HEALTHCHECK CMD-SHELL` → `CMD`, parse error pada legacy builder).

## 7. Log (terbaru di atas, maks 8 baris/entri)
Format: [tanggal jam] Tn — hasil — file diubah — test (passed/failed/skipped) — commit — next/blocker

[2026-12-14 08:43] T12 — terapkan perbaikan T11: `.vercelignore` baris `data/` → `/data` (anchored root, taksonomi `src/skinfit_ai/taxonomy/data/*.json` ikut bundle); verifikasi pola lain (`tests/`, `docs/`, `notebooks/`, `.venv/`, `.git/`, `scripts/`, `__pycache__/`, `*.pyc`, `.env`, `.*`) tidak cocok file runtime di `src/`; simulasi bundle baru di /tmp — `GET /ready` = 200 `{"status":"ready","taxonomy_version":"1.0.0"}`, smoke `scripts/smoke_remote.sh http://127.0.0.1:8004` = PASS 4/4; server dihentikan, direktori temp dihapus — .vercelignore, HANDOFF.md — smoke PASS 4/4 — commit+push T12 origin/main — T12 DONE, no blocker

[2026-12-14 08:37] T10 — Postman Collection v2.1 "SkinFit AI" (scripts/skinfit-ai.postman_collection.json): variabel base_url (default http://127.0.0.1:8001) + service_token (kosong di file), 6 request berurutan (/health 200, /ready 200+taxonomy_version, /api/v1/rank no-token 401, /api/v1/rank token 200, /api/v1/rank wrong-token 401, /api/v1/profile/infer token 200), setiap request dengan description Bahasa Indonesia + skrip Test (status + response time < 5000 ms). Verifikasi: json.tool valid, grep tidak menemukan nilai rahasia (hanya nama variabel + literal wrong-token-for-test), replay urllib vs uvicorn :8003 production — semua 6 request PASS (tabel: aktual=harapan semua), server dihentikan. — scripts/skinfit-ai.postman_collection.json, HANDOFF.md — replay PASS 6/6 — commit+push T10 origin/main — T10 DONE, no blocker

[2026-12-14 07:59] T9 — Vercel Python Function: `api/index.py` (sys.path ../src, `app = create_app()`), `vercel.json` (rewrite semua path ke /api/index, functions api/index.py includeFiles src/**, maxDuration 10), `requirements.txt` (fastapi/pydantic/pydantic-settings saja, tanpa uvicorn), `.vercelignore` (tests/docs/notebooks/.venv/.git/scripts/data). Lokal: uvicorn api.index:app :8002 production + token 48 char, smoke PASS 4/4 (termasuk /ready taxonomy_version), bundle src 1.9M, tidak ada impor di luar requirements.txt — api/index.py, vercel.json, requirements.txt, .vercelignore, README.md, HANDOFF.md — smoke PASS — commit+push T9 origin/main — T9 DONE, no blocker

[2026-12-14 07:52] T8 — HF Spaces (Docker) kompatibel: Dockerfile user UID/GID 1000 + README header YAML (title/emoji/color/sdk:docker/app_port:7860), build `skinfit-ai:hf` 26s, run PORT=7860 -p 127.0.0.1:17860:7860 healthy check ke-7, smoke PASS 4/4, `id -u`=1000, `docker logs --tail 20` tanpa token, stop+rm — Dockerfile, README.md, HANDOFF.md — smoke PASS — commit+push T8 origin/main — T8 DONE, no blocker

[2026-12-14 07:47] T2c — container diverifikasi: build 45s, image 242MB (fix HEALTHCHECK `CMD-SHELL`→`CMD`, parse error legacy builder), smoke PASS 2 putaran (PORT=9090 -p 127.0.0.1:19090:9090; default 8001) vs scripts/smoke_remote.sh, `id -u`=10001 (non-root), logs --tail 20 tanpa token, pytest 476 passed/18 skipped/14 errors (14 errors setUpClass butuh storage benchmark data tidak ada di clone bersih = limitation pre-T2, bukan Dockerfile) — Dockerfile, HANDOFF.md — 476 passed/18 skipped — commit+push T2c origin/main — T2 DONE, no blocker

[2026-12-13 23:30] T5 final — deploy-mandiri: Dockerfile PORT-support + scripts/smoke_remote.sh + payload fixture + README (PASS lokal vs uvicorn; 481p/18s); ai-service/ disegarkan dari HEAD b386727 (2.2MB/123 file; check-ignore bersih); harness path + compose default ../ai-service + .env*.example variabel AI; full Laravel 270p/14s; live smoke dari ai-service 4 passed (urutan berbeda nyata; p95 2 ms) — Dockerfile, scripts/, README.md, HANDOFF.md (skinfit); Laravel ai-service/ + PythonContractHarnessTest.php + infra/compose.yml + .env*.example (tidak di-commit) — blocker: Docker daemon belum dapat diakses executor; commit Laravel oleh teammate belum dilakukan

[2026-12-13 23:21] T5+T6 — README AI + kontrak UI + checklist demo (commit 21609cb); copy ai-service/ 2.2MB/123 file dari HEAD 21609cb; harness path ke ai-service; compose default ../ai-service ter-resolve benar; live dari ai-service 4 passed — README.md, ai-service/, PythonContractHarnessTest.php, infra/compose.yml, HANDOFF.md — full 270 passed/14 skipped; live 4 passed; Docker belum diverifikasi — Python 21609cb (+docs ini); Laravel tidak di-commit — blocker: Docker daemon + commit Laravel oleh teammate

[2026-12-13 23:08] T4 — smoke LIVE lulus tanpa Docker; urutan Python berbeda nyata (V2 rank_a,rank_b,rank_c vs Python rank_b,rank_c,rank_a); latency 20x min1/med1/p95 3/max3 ms; F-07 CLOSED (mapping sha256 2c58f4ad identik, grep data-pipeline hanya komentar) — PythonRankLiveSmokeTest.php, config/material_aliases.php (komentar), HANDOFF.md — live 4 passed; full 270 passed/14 skipped (live off) — docs commit Python; Laravel tidak di-commit — next T5 demo path + README

[2026-12-13 23:02] T3 — wiring rank Laravel→Python selesai (flag default false, fallback V2, meta ranking_source); full Laravel 270p/10s post vs 262p/10s pre — PythonRankClient.php, V2RecommendationService.php, config/skinfit_python.php, .env*.example, infra/compose.yml, PythonRankIntegrationTest.php, HANDOFF.md — 270 passed/10 skipped — no Laravel commit; Python b90bf5a — next T4 smoke live + F-07

[2026-12-13 23:02] T2b — docker ps permission denied (container belum diverifikasi); commit Dockerfile/.dockerignore/HANDOFF b90bf5a pushed — Dockerfile, .dockerignore, HANDOFF.md — pytest tidak dijalankan ulang — b90bf5a — blocker: akses Docker daemon

[2026-12-13 22:55] T2 — initial commit+push skinfit-ai bda46a7 (236 file); Dockerfile/compose dibuat; compose syntax OK (temp copy); pytest 481p/18s — .gitignore, Dockerfile, .dockerignore, Laravel infra/compose.yml + .env*.example, HANDOFF.md — 481 passed/18 skipped/1 warning — bda46a7 (Python only) — blocker: docker build permission denied, container belum diverifikasi

[2026-12-13 22:49] T1 — audit read-only selesai; Python 481p/18s; mapping Python identik dengan blob Laravel fcc5476; F-07 siap ditutup — HANDOFF.md — 481 passed/18 skipped/1 warning — no commit — next T2 containerize
