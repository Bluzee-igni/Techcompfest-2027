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
- Python repo di-commit dan di-push ke `origin/main` (T2). Submission = opsi copy folder: di T5 salin `skinfit-ai` menjadi `ai-service/` di repo Laravel dan compose memakai `AI_BUILD_CONTEXT=./ai-service`; `PythonContractHarnessTest.php` disesuaikan saat itu.
- `docker-compose.prod.yml` TIDAK diubah sampai hosting ditentukan.
- Port Python eksplisit `8001`.
- F-07 ditutup di T4 dengan keputusan: sumber kebenaran mapping = Python.

## 4. Status repo (update tiap tugas)
- Python: branch `main`, HEAD `bda46a7` (initial commit, 236 file, pushed ke `origin/main`), pernah commit? ya; `Dockerfile`/`.dockerignore` T2 masih lokal uncommitted (izin commit hanya langkah 1). tests `481 passed, 18 skipped, 1 warning` (`pytest -q`, tanpa env live, 2026-12-13 22:55 WIB). Docker build/run container: belum diverifikasi (permission denied ke daemon).
- Laravel: branch `feat/data-normalization`, HEAD `3ef5047`, perubahan uncommitted 64 (24 deleted, 10 modified, 30 untracked); T2 hanya mengubah `infra/compose.yml`, `.env.example`, `.env.production.example`; tidak di-commit/push. Tracking `origin/feat/data-normalization`.
- Baseline terakhir yang diketahui otak: Python 481 passed/18 skipped (tanpa env), 497 passed/2 skipped (live); Laravel full 262 passed/10 skipped; NV-02 closed; F-07 open; F-01 dilepas.

## 5. Rencana tugas
- T1 Audit wiring & deploy (read-only) — DONE (2026-12-13)
- T2 Containerize Python service (image slim, healthcheck, env) — BLOCKED (Dockerfile/compose dibuat; build/run container belum diverifikasi: permission denied ke `/var/run/docker.sock`)
- T3 Wiring Laravel→Python + flag + fallback — TODO
- T4 Smoke test live Laravel↔Python + tutup F-07 — TODO
- T5 Cek jalur demo + README AI singkat — TODO
- T6 Handoff ke UI (kontrak respons untuk UI) — TODO

## 6. Isu terbuka
- F-07: OPEN, bukti siap ditutup di T4. `src/skinfit_ai/etl/mappings.py` byte-identik dengan `git show HEAD:data-pipeline/mappings.py` (blob `fcc5476229e73db9a1a60dcad3b66aefb84c0f15`; sha256 `2c58f4ad...`). Golden fixtures Python mematok blob itu. Tidak ada kode Laravel yang membaca file tersebut; referensi di `config/material_aliases.php`, test, dan view hanya komentar/docblock.
- Bukti pembersihan: 24 file `data-pipeline` + `docs/AI` terhapus sebagai perubahan working tree (`.D`, belum di-commit). HEAD masih berisi file; commit terakhir mapping `57cfbb5` (2026-11-25), `docs/AI/README.md` `3ef5047` (2026-12-08, nathavielathalitaaa). Reflog tidak mencatat commit penghapusan; aktor/waktu hapus unstaged tidak bisa dibuktikan dari git. Identitas git lokal = nathavielathalitaaa. Dokumen stage-16..20 memang dihapus di commit `3ef5047` (commit kita).
- Python initial commit selesai (`bda46a7`, 236 file, pushed). Perubahan T2 (`Dockerfile`, `.dockerignore`, HANDOFF) masih lokal uncommitted karena izin commit hanya langkah 1; perlu keputusan/commit lanjutan dari Lala.
- Port: compose sekarang eksplisit `8001` (`http://ai:8001`). Default Laravel `SKINFIT_AI_BASE_URL` tetap `http://127.0.0.1:8000` bila env tidak di-set; deploy wajib set eksplisit.
- Env contoh Laravel sudah ditambah (`SKINFIT_AI_*`, `SKINFIT_TAXONOMY_VERSION=1.0.0`, `AI_BUILD_CONTEXT`) dengan token kosong; nilai asli tetap harus diset di env deploy. Belum ada feature flag rekomendasi Python; serializer/validator masih harness-only dan `ProfileInferenceClient` hanya untuk `/profile/infer`.
- Deploy: `infra/compose.yml` sudah punya service `ai` (internal `8001`, healthcheck `/ready`, tanpa `depends_on` dari app). `docker-compose.prod.yml` sengaja tidak diubah sampai hosting ditentukan (masih maps `${APP_PORT:-80}:80` ke container `:8080`). `docker compose -f infra/compose.yml config` di repo gagal karena `infra/env/app.env`/`mysql.env` belum ada; syntax terverifikasi OK pada salinan temp di `/tmp/opencode`.
- Docker verification blocker: `docker build -t skinfit-ai:test .` gagal `permission denied while trying to connect to the docker API at unix:///var/run/docker.sock`; user bukan anggota grup `docker`, `sudo -n` butuh autentikasi interaktif. Curl/container test = belum diverifikasi.
- `.env` Laravel berisi nilai rahasia: jangan di-commit/dibagikan.
- Test `tests/Unit/PythonContractHarnessTest.php` memakai path relatif `../skinfit-ai/...`; akan putus jika folder Python disalin ke dalam repo Laravel tanpa penyesuaian.

## 7. Log (terbaru di atas, maks 8 baris/entri)
Format: [tanggal jam] Tn — hasil — file diubah — test (passed/failed/skipped) — commit — next/blocker

[2026-12-13 22:55] T2 — initial commit+push skinfit-ai bda46a7 (236 file); Dockerfile/compose dibuat; compose syntax OK (temp copy); pytest 481p/18s — .gitignore, Dockerfile, .dockerignore, Laravel infra/compose.yml + .env*.example, HANDOFF.md — 481 passed/18 skipped/1 warning — bda46a7 (Python only) — blocker: docker build permission denied, container belum diverifikasi

[2026-12-13 22:49] T1 — audit read-only selesai; Python 481p/18s; mapping Python identik dengan blob Laravel fcc5476; F-07 siap ditutup — HANDOFF.md — 481 passed/18 skipped/1 warning — no commit — next T2 containerize
