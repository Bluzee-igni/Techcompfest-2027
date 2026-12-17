# STAGE 8 — Advanced Recommender Experimentation (LensKit, Reproducibility, Audit)

Status: **COMPLETED WITH LIMITATIONS** (LensKit experiments ran in isolated venv; RecBole not installed per scope)
Tanggal: 2026-12-13

## 1. Executive Summary

Baseline Stage 8 sebelumnya direvalidasi bit-identik (kecuali waktu elus). Manifest emitter
fail-closed dibangun dan dipakai setiap run. LensKit 2026.5.0 dipasang **hanya** di venv
terisolasi `.venvs/lenskit-experiment` (5,7 GB, environment utama tidak berubah, `uv.lock`
utama tidak berubah) dan tiga algoritma + bias dijalankan pada split temporal yang sama
dengan harness evaluasi yang sama dengan baseline stdlib. Hasil terukur bersifat jujur dan
sebagian mengecewakan: popularity LensKit = stdlib (validasi harness), item-kNN LensKit
explicit = **0,0 recall** (cakupan skor finite nyaris nol pada data sparse — terdiagnosis,
bukan bug wiring), user-kNN LensKit kecil namun non-nol, bias LensKit ≈ level global mean.
Robustness: 87% baris test adalah item cold-start — plafon struktural recall. Tidak ada
klaim kualitas SkinFit dari satu pun angka di sini.

## 2. Repository Baseline

Python `main` tanpa commit; Laravel `feat/data-normalization` @ `3ef5047…` dengan 60 baris
status pihak ketiga — tidak disentuh, production baseline tidak diubah. Kontrak
`evidence-export-1` dan `public-benchmark-1` tidak diubah (validasi adapter ditambahkan
sebagai fungsi baru, bukan perubahan skema).

## 3. Dataset Provenance

Amazon Fashion 2018 ratings-only (McAuley Lab UCSD), SHA-256
`c72e84207601cd00840a91b9b4433c60b8be800a27aa86991f5cb57f29b99825`, 36.881.609 byte —
terverifikasi ulang pada awal tahap ini sebelum setiap pemakaian. Penggunaan riset sesuai
permintaan penyedia; sitasi Ni et al. EMNLP 2019 (lihat `PUBLIC_DATASET_PREPARATION.md`).

## 4. Data Pipeline

`stage_ratings_csv` (dedupe persis → karantina terhitung → subset satu-pass users≥5 ∧ items≥2)
→ `temporal_split_public` (kuantil timestamp distinct) → adapter LensKit
(`from_interactions_df` dengan kebijakan adapter LensKit: pertahankan rating terbaru per
(user,item) karena LensKit melarang interaksi berulang dalam satu kelas relasi —
terdokumentasi di manifest setiap run sebagai `lenskit_repeated_pairs_collapsed`).

## 5. Manifest Design

`src/skinfit_ai/experiments/manifest.py`: field wajib divalidasi (seksi atas, hash 64-hex,
hitung non-negatif, split strategy temporal, metrik non-kosong), kunci PII ditolak,
penulisan immutable (`FileExistsError` bila berkas ada). Setiap run LensKit menulis
`manifest.json` + `results.json` ke `data/public/amazon2018/runs/<experiment_id>/` (gitignored):
popularity, itemknn, userknn, bias — 4 manifest terverifikasi ada.

## 6. LensKit Installation

- Lokasi: `.venvs/lenskit-experiment/` (gitignored; environment utama bersih dari
  recbole/lenskit/torch — terverifikasi import).
- Python 3.12.16; instalasi 372 detik; ukuran venv 5,7 GB (torch 2.15.0+cu132 menarik
  dependency CUDA besar meskipun index CPU dicoba pertama — dicatat apa adanya).
- Versi kunci: lenskit 2026.5.0, numpy 2.5.5, pandas 3.1.2, scipy 1.18.1, torch 2.15.0,
  pyarrow 26.0.1, pydantic 2.14.4. Freeze penuh: `data/public/amazon2018/lenskit_requirements_freeze.txt` (63 paket).
- API terpasang bukan `lenskit.algorithms` (tidak ada) melainkan `lenskit.basic` (PopScorer,
  BiasScorer), `lenskit.knn` (ItemKNNScorer/UserKNNScorer), `lenskit.data.from_interactions_df`;
  komponen dipanggil sebagai `scorer([query,] candidates: ItemList)`.

## 7. Adapter Validation

`validate_staged_records` (baru, teruji): menolak himpunan kosong, ID di luar namespace
`amazon2018:`, rating di luar [1,5], timestamp ≤0, dan duplikat persis. Baris LensKit memakai
nama kolom kini (`user_id`/`item_id`/`rating`/`timestamp`) sesuai data model 2025+.

## 8. Algorithm Experiments

Split sama untuk semua: train 80.848 / valid 58.929 / test 20.888 (T1=2016-04-15, T2=2017-07-07),
candidate universe = item train (46.955), exclusion = item yang sudah dinilai user di train,
2.073 user eligible (warm dengan ≥1 relevan), seed 42 dinyatakan (algoritma deterministik).

## 9. Rating Prediction Results

| Model | MAE | RMSE | n |
|---|---:|---:|---|
| Global mean (stdlib) | 1,080 | 1,290 | 20.888 |
| Bias user+item (stdlib) | 0,978 | 1,331 | 20.888 |
| LensKit BiasScorer | 1,081 | 1,342 | 20.888 |

## 10. Ranking Evaluation

Relevansi benchmark = held-out rating ≥4 (konvensi publik, bukan relevansi manusia).

| Model | Recall@5 | Recall@10 | Recall@20 | NDCG@10 | Waktu run |
|---|---:|---:|---:|---:|---:|
| Popularity stdlib | 0,000054 | 0,000054 | 0,000054 | 0,000072 | (di prep script) |
| LensKit Popularity | identik stdlib | identik | identik | identik | 359 d (dominasi looping per-user di harness) |
| Item-kNN stdlib | 0,001476 | 0,001477 | 0,001965 | 0,001306 | detik |
| **LensKit ItemKNN** | **0,0** | **0,0** | **0,0** | **0,0** | 185 d |
| LensKit UserKNN | 0,000482 | 0,000482 | 0,000536 | 0,000304 | 182 d |

Diagnosis ItemKNN LensKit (terukur): untuk user terpadat (1.516 rating train) hanya
75/46.955 kandidat berskor finite; untuk user tipikal 0. Penyebab struktural sparse
(co-rating nyaris tidak ada pada kohort ini), bukan wiring — history query terverifikasi benar.
Hasil 0,0 dilaporkan apa adanya; tidak ada metrik yang disesuaikan setelah melihat hasil.

## 11. Robustness Experiments

Satu faktor diubah (ambang kohort), sisanya tetap (stdlib item-kNN, Recall@10):

| min_user_ratings | Subset | Item-kNN Recall@10 | Popularity Recall@10 |
|---:|---|---:|---:|
| 3 | 179.505 | 0,001448 | 0,000053 |
| 5 (utama) | 160.665 | 0,001477 | 0,000054 |
| 10 | 136.050 | 0,000562 | 0,000059 |

Deskriptor: konsentrasi popularity rendah (top-100 item = 1,2% interaksi train; top-1000 = 6,7%);
rating drift naik train 3,965 → valid 4,044 → test 4,161; **87,0% baris test adalah item yang
tidak pernah muncul di train** (plafon struktural recall apa pun yang kandidatnya item train).

## 12. Synthetic Profile Validation

12 skenario sintetis terlabel eksplisit terhadap engine Stage 7 lulus: preferred/avoided,
multiple avoided, unknown tidak match, metadata hilang netral, komposisi tidak lengkap →
fallback legacy, komposisi invalid >100 diabaikan + reason, contact scaling, composition
scaling, cuaca cocok/tidak, konflik eksplisit menang, cold-start tie-break, determinism.

## 13. Cross-Approach Comparison

- **Benchmark publik:** harness identik menunjukkan LensKit popularity = stdlib; CF item-based
  apa pun runtuh pada sparsity ekstrem. User-kNN LensKit adalah satu-satunya CF framework
  dengan sinyal non-nol, tetap sangat kecil secara absolut.
- **Simulasi SkinFit:** engine rule-based menegakkan hard constraints secara deterministik
  dan dapat dijelaskan; tidak ada pembelajaran dari perilaku.
- Keduanya tidak dibandingkan lintas skor. Tidak ada pemenang yang dipilih; kriteria (data nyata
  berinteraksi + ground truth) belum ada untuk memilih apa pun secara sah.

## 14. Performance and Resource Audit

Lokal, bukan production performance. Staging+baseline stdlib: 7,5 d. LensKit: popularity 359 d
(loops harness), itemknn 185 d, userknn 182 d, bias 0,7 d; peak traced memory ≤38 MiB
(tracemalloc, tidak termasuk memori torch/native). Venv LensKit 5,7 GB di disk.

## 15. Comprehensive Audit

- **A Data integrity:** checksum raw cocok; subset tereproduksi persis; namespace tidak bercampur; tidak ada leakage (dedupe sebelum split, cutoff dari kuantil timestamp, train hanya <T1).
- **B Reproducibility:** 4 manifest immutable ada dengan hash file aktual, versi dependency, seed, parameter; rerun staging bit-identik (kecuali elapsed).
- **C Ranking quality:** angka §9/§10; coverage user eligible 2.073/5.456 user test; coverage item dibatasi universe train.
- **D Bias/robustness:** §11 — cold item 87% baris test; drift rating naik; threshold lebih ketat menurunkan recall CF stdlib.
- **E SkinFit domain:** §12 — seluruh invariant hard-constraint lulus pada skenario sintetis.
- **F Architecture:** Laravel tidak disentuh (HEAD/status sama); tidak ada identity/persistence/eligibility leakage; `evidence-export-1` utuh; environment utama bebas framework.
- **G Scientific validity:** terukur = angka §9–§11; simulasi = §12; inferensi teknis = diagnosis sparsity ItemKNN; hipotesis belum teruji = semua klaim tentang pengguna SkinFit nyata dan tentang RecBole.

## 16. Security and Architecture Review

Tidak ada kredensial dibuat; tidak ada data pengguna nyata diakses; data publik terisolasi di
direktori gitignored dengan provenans; venv eksperimen terpisah dan dapat dihapus tanpa
memengaruhi aplikasi utama. Runner LensKit hanya berjalan di venv terisolasi.

## 17. Scientific Validity

Klaim yang didukung artefak: reproduksi staging, kesetaraan harness LensKit-popularity vs
stdlib, kegagalan terukur ItemKNN LensKit pada sparsity ini, sensitivitas threshold, dan
kepatuhan constraint engine pada skenario sintetis. Klaim yang **tidak boleh** dibuat:
benchmark publik membuktikan apa pun tentang kenyamanan/kualitas SkinFit; synthetic profile
adalah user study; LensKit "lebih baik" secara umum.

## 18. Limitations

Sparsity ekstrem kohort; timestamp harian 2018; evaluasi ranking dibatasi universe item train;
torch CUDA terpasang meski CPU cukup (ukuran venv); satu metrik keluarga per model, tanpa
interval kepercayaan/bootstrap; annotasi manusia SkinFit tetap kosong.

## 19. Unresolved Issues

1. Instalasi permanen LensKit menunggu keputusan pemilik (venv eksperimen saat ini bersifat lokal).
2. RecBole belum dipasang — membutuhkan venv Python ≤3.11 terpisah (pin ray tidak satisfiable di 3.12, terbukti resolver).
3. Manifest terintegrasi ke runner stdlib (`tools/prepare_public_benchmark.py`) belum disambungkan — saat ini hanya run LensKit yang menulis manifest.
4. Ground truth manusia SkinFit tetap kosong; tidak terkait benchmark publik.

## 20. Final Readiness Assessment

**COMPLETED WITH LIMITATIONS.** Pipeline staging → split → manifest → framework experiments
terbukti end-to-end dan dapat direproduksi; hasil framework yang buruk dilaporkan tanpa
ditutupi. Eksperimen lanjutan yang sah berikutnya adalah keputusan pemilik atas instalasi
LensKit permanen dan/atau venv RecBole 3.11. Tidak ada commit/push.
