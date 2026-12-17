# STAGE 8 — Public Benchmark Staging & Experiment Preparation

Status: **COMPLETED (staging + dependency-free baselines); frameworks NOT installed**
Tanggal: 2026-12-13

## 1. Executive Summary

Dataset publik Amazon Fashion 2018 (ratings-only) kini terstaging deterministik di bawah kontrak
terpisah `public-benchmark-1`: checksum diverifikasi sebelum ingest, statistik audit asli
tereproduksi persis (883.636 baris mentah, 7.937 duplikat persis, subset 160.665 baris),
split temporal terbentuk tanpa leakage menurut konstruksi, dan dua baseline tanpa dependency
baru (popularity + item-kNN CF + prediktor rating bias) telah dievaluasi pada split tersebut.
Angka ranking absolut sangat kecil (lihat §9) — itu temuan terukur atas benchmark publik,
bukan klaim apa pun tentang SkinFit. Investigasi kompatibilitas membuktikan dengan resolver:
**LensKit 2026.5.0 dapat diresolve di Python 3.12.16; RecBole 1.2.1 tidak satisfiable di
Python 3.12** karena pin `ray<=2.6.3` tanpa wheel cp312. Tidak ada framework yang dipasang.

## 2. Repository Baseline

| Repo | Branch / HEAD | Status |
|---|---|---|
| skinfit-ai | `main`, tanpa commit | 12 entri untracked; pekerjaan tahap ini menambah file baru + entri `.gitignore` |
| Techcompfest-2027 | `feat/data-normalization` @ `3ef5047…` | 60 baris status pihak ketiga — tidak disentuh |

## 3. Dataset Download Evidence

- Sumber resmi McAuley Lab UCSD: `…/amazon_v2/categoryFilesSmall/AMAZON_FASHION.csv`
  (hanya berkas ratings-only; Amazon Reviews penuh dan metadata **tidak** diunduh).
- Tujuan unduhan audit awal: `/tmp` (2026-12-13, sesi persiapan); penyalinan ke lokasi staging
  `data/public/amazon2018/raw/AMAZON_FASHION_ratings.csv` pada tahap ini.
- `data/public/` ditambahkan ke `.gitignore` — terverifikasi `git status` tidak memuatnya.
  Provenans tercatat di `data/public/amazon2018/raw/provenance.json` (di luar git bersama datanya).

## 4. SHA-256 Verification

| Pemeriksaan | Hasil |
|---|---|
| Ukuran berkas | 36.881.609 byte (persis HEAD `content-length`) |
| SHA-256 | `c72e84207601cd00840a91b9b4433c60b8be800a27aa86991f5cb57f29b99825` — cocok dengan nilai acuan |
| Penegakan | `stage_ratings_csv(..., expected_sha256=…)` menolak ingest bila hash berbeda (teruji) |

## 5. Raw Dataset Statistics (tereproduksi oleh `stage_ratings_csv`)

| Metrik | Persiapan (audit) | Staging (modul produksi) |
|---|---|---|
| Raw rows | 883.636 | 883.636 |
| Exact duplicates | 7.937 | 7.937 |
| Quarantined (missing/rating/ts invalid) | 0 | 0 |
| Deduped rows | 875.699 | 875.699 |
| Unique users / items | 186.189 / 749.233 | 186.189 / 749.233 |
| Rentang timestamp | 2002-11-11 – 2018-10-01 UTC | sama (epoch 1036972800–1538352000) |

Tidak ada perbedaan definisi; angka cocok karena definisi dedupe yang sama dipakai (keempat kolom persis).

## 6. Subset Reproduction

Filter satu-pass setelah dedupe (users ≥5 ∧ items ≥2): **160.665 baris, 25.128 user, 82.629 item** —
persis angka persiapan. Output: `data/public/amazon2018/staging/subset_public_benchmark_1.csv` (12 MB, gitignored).

## 7. Public Benchmark Adapter

`src/skinfit_ai/experiments/public_benchmark.py` (kontrak `public-benchmark-1`, terpisah dari
`evidence-export-1` yang tidak diubah):

- ID namespace `amazon2018:user:…` / `amazon2018:item:…`; rating asli dipertahankan sebagai `rating_original`.
- `to_recbole_rows`/`render_recbole_inter`: header resmi `.inter`, rating float, timestamp float.
- `to_lenskit_rows`: kolom gaya kini `user_id`/`item_id`/`rating`/`timestamp`.
- Runner reproduksi: `tools/prepare_public_benchmark.py` (verifikasi hash → staging → split → baseline → JSON).

## 8. Temporal Split (kohort subset)

Cutoff kuantil timestamp distinct (70/85) pada kohort terpilih: **T1=2016-04-15, T2=2017-07-07**.

| Split | Baris | Catatan |
|---|---|---|
| Train (`<T1`) | 80.848 | 16.133 user, 46.955 item |
| Validation (`[T1,T2)`) | 58.929 | — |
| Test (`≥T2`) | 20.888 | 2.073 user eligible (warm, ≥1 relevan) dari 5.456 user test |
| Cold-start setelah train | 8.995 user, 35.674 item | Dilaporkan terpisah, tidak masuk metrik warm |

## 9. Baseline Experiment Results (benchmark publik — bukan kualitas SkinFit)

Relevansi benchmark = held-out rating ≥4 (konvensi publik, bukan human relevance ground truth).

| Model | Recall@5 | Recall@10 | Recall@20 | NDCG@10 |
|---|---|---|---|---|
| Popularity | 0,000054 | 0,000054 | 0,000054 | 0,000072 |
| Item-kNN CF (≥4★ positives) | 0,001476 | 0,001477 | 0,001965 | 0,001306 |

Rating prediction pada 20.888 test ratings: global mean MAE 1,080 / RMSE 1,290;
model bias user+item MAE **0,978** / RMSE 1,331 (MAE lebih baik, RMSE lebih buruk — keduanya dilaporkan).

Interpretasi jujur: angka ranking absolut sangat kecil karena katalog item raksasa dan jarang
(82.629 item untuk kohort ini) serta test berada jauh di masa depan terhadap train; item-kNN
mengungguli popularity secara relatif (~28× recall) tetapi tidak ada yang dapat diklaim bermakna
sebagai rekomendasi. Seluruh run: 7,5 detik, stdlib saja.

## 10. Synthetic Profile Validation

`tests/test_synthetic_profile_validation.py` (7 skenario sintetis terlabel eksplisit terhadap
engine Stage 7): preferred/avoided, unknown tidak pernah match, komposisi tidak lengkap →
fallback boost legacy penuh, scaling contact (0,575) & composition (0,74), bucket cuaca
cocok/tidak, konflik eksplisit menang atas inferred, cold-start tanpa preferensi tie-break
deterministik. Semua lulus; tidak ada perubahan pada `rule_based.py` diperlukan.

## 11. Framework Compatibility Findings

Bukti resolver (dry-run di venv sementara Python 3.12.16 di `/tmp` — **tidak ada instalasi**,
venv dihapus setelahnya):

- **LensKit 2026.5.0: TER-RESOLVE.** `uv pip install --dry-run` berhasil penuh (termasuk
  `torch==2.15.0` — kompatibel `~=2.4` yang berarti `<3.0`). Ukuran: wheel torch cp312 x86_64
  ~514 MiB untuk paket torch saja; instalasi Linux penuh dengan dependency CUDA lazimnya
  multi-GB — estimasi, bukan pengukuran instalasi.
- **RecBole 1.2.1: TIDAK satisfiable di cp312.** Resolver: *"ray>=1.13.0,<=2.6.3 has no wheels
  with a matching Python ABI tag (cp312) … your requirements are unsatisfiable"* (hanya cp37–cp311).
  Metadata: wheel cp312 untuk ray baru muncul di seri 2.40. RecBole mensyaratkan environment
  Python ≤3.11 terisolasi terpisah atau dependensi yang dipatch — keputusan terpisah.

Rekomendasi instalasi terisolasi bila disetujui kelak: LensKit di venv CPython 3.12 terpisah
dengan versi ter-pin dari hasil dry-run; RecBole hanya di venv Python 3.11 tersendiri.

## 12. Test Results

| Pemeriksaan | Hasil |
|---|---|
| Test baru (public benchmark 5 + baselines 4 + synthetic profile 7) | 16 passed |
| Full suite no-env | **435 passed, 16 skipped** |
| Full suite live | **449 passed, 2 skipped** (drift test menunggu `mappings.py` pihak ketiga) |
| mypy strict | Success — 60 source files |
| Ruff (file tersentuh) | All checks passed |
| `git diff --check` | exit 0 |

Bug nyata yang ditemukan test dan diperbaiki minimal: `ItemKNNCF.recommend` melewatkan seed
yang tercantum di `seen` (sehingga evaluator selalu menerima daftar kosong) — diperbaiki + tercover test.

## 13. Limitations

- Metrik ranking publik sangat kecil absolut (§9) — benchmark ini mengukur kesulitan katalog jarang, bukan kelayakan produk.
- Timestamp 2018 granularitas hari; urutan intra-hari tidak diketahui.
- Popularitas/item-kNN adalah baseline primitif yang disengaja untuk penyiapan, bukan kandidat produksi.

## 14. Unresolved Issues

1. Keputusan instalasi LensKit (disetujui terpisah) — resolver terbukti, instalasi belum dilakukan.
2. RecBole membutuhkan environment Python ≤3.11 terpisah; tidak dikerjakan pada tahap ini.
3. Manifest eksperimen untuk run baseline ini masih berupa `benchmark_summary.json` lokal (gitignored);
   emitter manifest repo §5.3 belum dibangun.
4. Ground truth anotasi manusia SkinFit tetap kosong (§6 laporan Stage 8 sebelumnya) — tidak terkait benchmark publik ini.

## 15. Next Actions

1. Persetujuan instalasi LensKit terisolasi (pin dari §11) → jalankan Jalur A dengan framework sungguhan pada staging yang sama.
2. RecBole: putuskan venv Python 3.11 terpisah atau tunda tanpa batas waktu.
3. Bangun manifest emitter sebelum run framework pertama; jangan menggabung skor Jalur A/B/C.
