# Lightweight AI Ecosystem — Implementation Report

Status: **READY WITH LIMITATIONS** (Python experimental pipeline complete & tested; production integration is Laravel-owned and not claimed here)
Tanggal: 2026-12-13

## Baseline (Phase 1)

Python `main` (tanpa commit, 12 entri untracked), Laravel `feat/data-normalization`
@ `3ef5047…` (60 baris status pihak ketiga — tidak disentuh). Dataset staging Amazon,
venv LensKit terisolasi, dan seluruh pipeline Stage 2–8 terverifikasi ada dan hijau sebelum
pekerjaan tahap ini dimulai. Kontrak tidak diubah: `evidence-export-1`, `public-benchmark-1`,
B-1 (`POST /api/v1/profile/infer`) utuh.

## Arsitektur (Phase 2)

Python (stateless): taxonomy & normalisasi material, feature extraction, rule-based ranking
dengan score breakdown, preference inference library + endpoint B-1, contextual aggregation,
offline experimentation (stdlib baselines + adapter format), manifest reproducibility.
Laravel (tidak diubah): identitas, profil persisten, eligibility gate, validasi final,
komposisi & persistensi outfit, idempotency, fallback produksi.

### Dependency audit (terdokumentasi, tidak ada yang dihapus)

| Kelompok | Paket | Pemakaian aktual |
|---|---|---|
| Runtime (pyproject `[project]`) | fastapi, pydantic, pydantic-settings, uvicorn[standard] | API + validasi; **cukup untuk pipeline utama** |
| Dev (`dependency-groups.dev`) | httpx, mypy, pytest, ruff | TestClient + tooling |
| Optional `etl` | jsonschema | Porting ETL pihak ketiga (opsional) |
| Optional `evaluation` | numpy, pandas, scikit-learn, matplotlib | Skrip anotasi/evaluasi notebook (opsional; **tidak** dipakai pipeline utama) |
| Experiment-only (di luar env utama) | LensKit 2026.5.0 + torch/numpy/pandas/scipy/pyarrow di `.venvs/lenskit-experiment` | Benchmark publik saja; freeze di `data/public/amazon2018/lenskit_requirements_freeze.txt` |
| Tidak dipasang | RecBole | Tidak satisfiable di CPython 3.12 (pin ray) — bukti resolver Stage 8 |

Pipeline utama berjalan hanya dengan 4 dependency runtime + stdlib. Tidak ada dependency
yang dihapus pada tahap ini (perubahan lockfile di luar scope aman tanpa keputusan pemilik).

## Implementasi & hardening (Phase 3–7)

Pipeline material (normalisasi alias EN/ID, dekomposisi fiber, status
canonical/mapped_alias/uncertain_review/unknown dipertahankan, komposisi invalid
diabaikan dengan reason, duplikat komponen diambil apa adanya sesuai sumber) sudah
terimplementasi sejak Stage 2/4/7 dan terverifikasi test-library yang ada.
Tahap ini menambahkan penguncian perilaku untuk kasus tepi yang sebelumnya belum eksplisit:
konteks cuaca `null` (hanya buket `any` berlaku), buket activity non-`any` dilewati,
komponen duplikat di-score sesuai pasokan sumber (share 80/100 → 0,74), daftar kandidat
kosong ditolak skema. Fitur tanpa sumber data **tidak dikarang**: contact hanya dari field
eksplisit pengirim (dorman di wire), activity/weather hanya dari input pemanggil yang
tervalidasi, metadata produk tidak diasumsikan.

## API & integration compatibility (Phase 8)

| Endpoint | Implemented | Tested | Compatible | Integrated (Laravel) | Production-ready |
|---|---|---|---|---|---|
| `GET /health`, `/ready` | ✅ | ✅ | ✅ | n/a (in-process) | sebagai komponen ✅ |
| `POST /api/v1/rank` | ✅ | ✅ (kontrak, determinism, 401/413, tie-break) | ✅ kontrak Stage 3 | parsial (harness serializer teruji; ranking produksi tetap Laravel) | ❌ (eksperimental by design) |
| `POST /api/v1/profile/infer` | ✅ | ✅ (20 test HTTP; 401/409/413/422) | ✅ B-1 approved | adapter+orkestrasi Laravel ada (Stage 5.3–5.6) | ❌ menunggu gate produksi §11 |

Kelima status dibedakan secara eksplisit; tidak ada yang disamakan.

## Performance (Phase 9, lokal — bukan production performance)

Mesin lokal, median 15–25 run, kandidat sintetis:

| Operasi | Median | Peak traced |
|---|---:|---:|
| Normalisasi 1.000 label | 7,84 ms | 2.413 KiB |
| Feature extraction 500 kandidat | 12,16 ms | 972 KiB |
| Ranking 500 kandidat (enriched) | 24,43 ms | 668 KiB |
| Klasifikasi inference 12 baris | 0,006 ms | — |
| HTTP `POST /rank` via TestClient (1 kandidat) | 14,47 ms | 1.101 KiB |

Bottleneck yang dicurigai (`default_registry()` per kandidat) terbukti **bukan masalah**:
registry sudah `@functools.cache` dan immutable (MappingProxyType) — tidak ada optimasi
yang dilakukan karena tidak ada yang terbukti perlu dioptimasi (aturan: jangan optimasi prematur).

## Experimental comparison (Phase 10, dari Stage 8 advanced — dirujuk, tidak diulang)

Benchmark publik (Amazon): popularity LensKit = stdlib; ItemKNN LensKit 0,0;
UserKNN LensKit 0,00048; bias LensKit MAE 1,081 vs bias stdlib 0,978.
Domain SkinFit (sintetis): engine rule-based menegakkan constraint secara deterministik.
Keduanya tidak dicampur; metrik tidak diubah setelah melihat hasil.

## Synthetic scenarios (Phase 11)

16 skenario di `tests/test_synthetic_profile_validation.py` + suite engine Stage 7:
preferred, avoided, multiple avoided, unknown, unresolved, komposisi invalid/lengkap/tidak lengkap,
persentase, contact, konflik eksplisit, konflik inferred, kontekstual cuaca (termasuk null),
activity unknown, cold-start user & produk, no-preference, tanpa kandidat eligible,
komponen duplikat, metadata hilang, determinism. Semua lulus. Ini validasi perilaku
sintetis — bukan evaluasi manusia.

## Pengujian (Phase 12)

Full suite no-env **450 passed, 16 skipped**; live **464 passed, 2 skipped**
(2 skip = drift test menunggu `data-pipeline/mappings.py` pihak ketiga).
mypy strict Success (61 file). Ruff file tersentuh clean. `git diff --check` 0.

## Limitations & unresolved

- `valid_unverified` ≠ terverifikasi; 0 produk terverifikasi formal di katalog.
- Ground truth anotasi manusia SkinFit masih kosong (0 label) — gate kualitas nyata belum dapat dibuka.
- Contact likelihood dorman di wire sampai serializer Laravel mengirimnya (keputusan B-2 pemilik).
- HTTP TestClient latency bukan latency produksi; tidak ada beban produksi terukur.
- RecBole tidak dapat dipasang di CPython 3.12 (ray pin); LensKit hanya di venv eksperimen lokal.

## Release readiness

**READY WITH LIMITATIONS** — pipeline Python eksperimental lengkap, teruji, dan dapat
dijelaskan; **bukan** production-ready dan tidak diklaim demikian. Production ranking tetap
milik Laravel. Lihat `FINAL_COMPREHENSIVE_AUDIT.md`.
