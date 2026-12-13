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

## 4. Status repo (update tiap tugas)
- Python: branch `main`, HEAD `none` (0 commit), pernah commit? tidak (semua file untracked), remote `origin https://github.com/nathavielathalitaaa/skinfit-ai.git`, tests `481 passed, 18 skipped, 1 warning` (`pytest -q`, tanpa env live, 2026-12-13 22:49 WIB).
- Laravel: branch `feat/data-normalization`, HEAD `3ef5047`, perubahan uncommitted 61 (24 deleted, 7 modified, 30 untracked); tracking `origin/feat/data-normalization` (in sync).
- Baseline terakhir yang diketahui otak: Python 481 passed/18 skipped (tanpa env), 497 passed/2 skipped (live); Laravel full 262 passed/10 skipped; NV-02 closed; F-07 open; F-01 dilepas.

## 5. Rencana tugas
- T1 Audit wiring & deploy (read-only) — DONE (2026-12-13)
- T2 Containerize Python service (image slim, healthcheck, env) — TODO
- T3 Wiring Laravel→Python + flag + fallback — TODO
- T4 Smoke test live Laravel↔Python + tutup F-07 — TODO
- T5 Cek jalur demo + README AI singkat — TODO
- T6 Handoff ke UI (kontrak respons untuk UI) — TODO

## 6. Isu terbuka
- F-07: OPEN, bukti siap ditutup di T4. `src/skinfit_ai/etl/mappings.py` byte-identik dengan `git show HEAD:data-pipeline/mappings.py` (blob `fcc5476229e73db9a1a60dcad3b66aefb84c0f15`; sha256 `2c58f4ad...`). Golden fixtures Python mematok blob itu. Tidak ada kode Laravel yang membaca file tersebut; referensi di `config/material_aliases.php`, test, dan view hanya komentar/docblock.
- Bukti pembersihan: 24 file `data-pipeline` + `docs/AI` terhapus sebagai perubahan working tree (`.D`, belum di-commit). HEAD masih berisi file; commit terakhir mapping `57cfbb5` (2026-11-25), `docs/AI/README.md` `3ef5047` (2026-12-08, nathavielathalitaaa). Reflog tidak mencatat commit penghapusan; aktor/waktu hapus unstaged tidak bisa dibuktikan dari git. Identitas git lokal = nathavielathalitaaa. Dokumen stage-16..20 memang dihapus di commit `3ef5047` (commit kita).
- Python repo belum punya commit sama sekali; tidak ada riwayat untuk handoff/rollback. Perlu keputusan Lala sebelum T2.
- Port default mismatch: Python `8001` (config/README), Laravel `SKINFIT_AI_BASE_URL` default `http://127.0.0.1:8000`. Set eksplisit di deploy.
- Laravel belum punya env `SKINFIT_AI_*`/`SKINFIT_TAXONOMY_VERSION` di `.env.example`/`.env.production.example`; belum ada feature flag rekomendasi Python; serializer/validator masih harness-only dan `ProfileInferenceClient` hanya untuk `/profile/infer`.
- Deploy blocker: `docker-compose.prod.yml` maps `${APP_PORT:-80}:80`, padahal image FrankenPHP listen `:8080`; volume memakai `/var/www/html/storage/app`, padahal WORKDIR `/app`. `infra/compose.yml` sudah benar (`8081:8080`, `/app/storage`) tetapi belum punya service AI.
- `.env` Laravel berisi nilai rahasia: jangan di-commit/dibagikan.
- Test `tests/Unit/PythonContractHarnessTest.php` memakai path relatif `../skinfit-ai/...`; akan putus jika folder Python disalin ke dalam repo Laravel tanpa penyesuaian.

## 7. Log (terbaru di atas, maks 8 baris/entri)
Format: [tanggal jam] Tn — hasil — file diubah — test (passed/failed/skipped) — commit — next/blocker

[2026-12-13 22:49] T1 — audit read-only selesai; Python 481p/18s; mapping Python identik dengan blob Laravel fcc5476; F-07 siap ditutup — HANDOFF.md — 481 passed/18 skipped/1 warning — no commit — next T2 containerize
