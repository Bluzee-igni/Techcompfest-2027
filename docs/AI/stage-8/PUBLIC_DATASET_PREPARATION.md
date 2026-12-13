# STAGE 8 — Public Dataset Preparation (Amazon Fashion)

Status: **PREPARED — layak unduh untuk riset eksperimen; belum ada training/instalasi**
Tanggal akses: 2026-12-13
Keputusan pemilik: dataset publik dipakai sebagai **benchmark collaborative filtering**,
bukan representasi pengguna SkinFit AI. Rating publik bukan ground truth kenyamanan kulit,
user ID publik bukan user SkinFit, dan data ini tidak pernah masuk katalog ASOS/WFC.

## 1. Dataset source

Sumber resmi: **McAuley Lab, UC San Diego** — halaman Amazon Review Data (2018):

- URL halaman: `https://cseweb.ucsd.edu/~jmcauley/datasets/amazon_v2/`
- Penyedia: McAuley Lab (UCSD); halaman dikelola Jianmo Ni.
- Versi: Amazon Reviews 2018 (`amazon_v2`), rentang review Mei 1996 – Okt 2018.
- Kategori dipakai: **AMAZON_FASHION**.
- Berkas yang diaudit (HEAD terverifikasi 2026-12-13, bukan tebakan):

| Berkas | URL resmi | Ukuran (content-length) | Isi |
|---|---|---|---|
| Ratings-only CSV | `…/amazon_v2/categoryFilesSmall/AMAZON_FASHION.csv` | 36.881.609 byte (~35 MiB) | 883.636 tuple (user, item, rating, timestamp), tanpa header |
| Full reviews gz | `…/amazon_v2/categoryFiles/AMAZON_FASHION.json.gz` | 91.252.955 byte (~87 MiB) | 883.636 review JSON per baris (teks, helpful, dll.) |
| Metadata gz | `…/amazon_v2/metaFiles2/meta_AMAZON_FASHION.json.gz` | 33.108.223 byte (~32 MiB) | 186.637 produk |
| 5-core gz (resmi) | `…/amazon_v2/categoryFilesSmall/AMAZON_FASHION_5.json.gz` | 288.356 byte | 3.176 review (subset resmi — terlalu kecil untuk evaluasi temporal utama, lihat §7) |

SHA-256 berkas ratings CSV sebagaimana diunduh untuk audit tahap ini (disimpan di `/tmp`, di luar repo):
`c72e84207601cd00840a91b9b4433c60b8be800a27aa86991f5cb57f29b99825`.

Varian penerus 2023 (Amazon Reviews'23, McAuley Lab, `amazon-reviews-2023.github.io`):
kategori `Amazon_Fashion` = 2,0 jt user / 825,9 rb item / 2,5 jt rating; berkas review
`Amazon_Fashion.jsonl.gz` 292.425.439 byte (~279 MiB), metadata 224.299.124 byte (~214 MiB),
timestamp lebih halus (detik/`sort_timestamp` ms) dan dikenalkan `parent_asin`.
Statusnya: **alternatif terdokumentasi**, bukan pilihan utama (§2).

## 2. Usage conditions

Pernyataan resmi penyedia 2018 (dikutip dari halaman dataset):

> "We do not own the data, and as such we are not in a position to offer a license or control
> its use, however we request that the data be used for research purposes."

Kesimpulan yang mengikat untuk proyek ini:

- **Tidak ada lisensi terbuka.** Data tidak boleh diperlakukan sebagai berlisensi bebas,
  tidak boleh didistribusikan ulang sebagai produk, dan tidak boleh dicampur ke katalog produksi.
- Penggunaan yang diminta penyedia: **riset**. Eksperimen offline internal termasuk di dalamnya.
- **Atribusi wajib — sitasi:**
  - 2018: Ni, Li, McAuley, "Justifying recommendations using distantly-labeled reviews and
    fine-grained aspects", EMNLP 2019.
  - 2023 (bila dipakai): Hou et al., "Bridging Language and Items for Retrieval and
    Recommendation", arXiv:2403.03952 (2024). Kartu HuggingFace `McAuley-Lab/Amazon-Reviews-2023`
    tidak menyatakan lisensi (`license: None` terverifikasi 2026-12-13) — postur yang sama.
- Dataset layak diunduh untuk eksperimen riset internal dengan batas di atas. Unduhan tahap
  audit ini hanya berkas ratings CSV kecil (§5); berkas lain tidak diunduh.

## 3. Dataset statistics

Angka penyedia (2018, kategori AMAZON_FASHION): 883.636 review; metadata 186.637 produk.
Angka terukur dari berkas ratings CSV aktual (audit 2026-12-13, agregat saja):

| Ukuran | Nilai terukur |
|---|---|
| Baris | 883.636 (persis angka penyedia) |
| User unik | 186.189 |
| Item unik (ASIN) | 749.233 |
| Pasangan (user,item) unik | 875.121 |
| Rentang timestamp | 2002-11-11 s.d. 2018-10-01 UTC (granularitas hari, epoch tengah malam) |
| Distribusi rating | 1★ 107.080 · 2★ 64.718 · 3★ 97.031 · 4★ 149.331 · 5★ 465.476 (≥4 = 69,6%) |
| User ≥5 rating | 30.120 · Item ≥5 rating 3.718 (sparsity item ekstrem) |
| User ≥10 / item ≥10 | 13.475 / 240 |

## 4. Schema mapping

Staging terpisah bernama **`public-benchmark-1`** (usulan skema staging pada tahap ini;
kontrak internal `evidence-export-1` **tidak diubah** dan tidak dipakai untuk data publik).
Berkas CSV sumber terverifikasi aktual: **tanpa header**, kolom `user_id, item_id, rating, timestamp`.

| Kolom sumber (CSV 2018) | Kolom staging `public-benchmark-1` | Aturan |
|---|---|---|
| user_id (token numerik) | `external_user_id` | Identifier namespace eksternal `amazon2018:`; bukan akun SkinFit; jangan di-join ke identitas internal |
| item_id (ASIN) | `external_item_id` | Tetap di namespace dataset eksternal; bukan `product_id` katalog ASOS/WFC |
| rating (1.0–5.0) | `rating_original` | Dipertahankan apa adanya; **bukan** label kenyamanan kulit; konversi ke relevansi biner hanya di lapisan evaluasi (§8) dan dinyatakan eksplisit |
| timestamp (epoch detik) | `timestamp_epoch_seconds` + `timestamp_utc` (ISO-8601 turunan) | Epoch adalah UTC menurut definisi; string `reviewTime` dari versi JSON (tanggal lokal) tidak dipakai. Perbedaan granularitas: 2023 memuat detik/ms, 2018 harian — dinyatakan di manifest |
| — (turunan) | `dataset_source`, `dataset_file_sha256`, `source_row_number` | Jejak audit per baris |

Aturan staging: record duplikat diaudit sebelum deduplication (§5); missing value dilaporkan
per kolom dan baris cacat dikarantina (tidak diimputasi); adapter staging adalah modul terpisah
dari adapter production evidence export bila nanti dibangun (tidak dibangun pada tahap persiapan ini).

## 5. Data quality findings

Hasil audit berkas ratings CSV aktual (883.636 baris):

| Pemeriksaan | Hasil |
|---|---|
| Panjang baris ≠ 4 kolom | 0 |
| Missing per kolom (user/item/rating/timestamp) | 0 / 0 / 0 / 0 |
| Rating di luar [1,5] atau non-numerik | 0 |
| Timestamp non-numerik | 0 |
| **Duplikat persis (keempat kolom sama)** | **7.937 baris** → setelah dedupe: 875.699 baris |
| Pasangan (user,item) berulang bukan-duplikat persis | 8.243 pasangan; maksimum 6× per pasangan (rating berulang lintas waktu — keputusan: dipertahankan di staging, kebijakan dedupe training dinyatakan di manifest) |
| Header | Tidak ada — ingest wajib membaca 4 kolom posisional dan menolak baris menyimpang |

## 6. Storage and RAM estimate

Dasar terukur: CSV 36.881.609 byte / 883.636 baris ≈ 41,7 byte/baris.

| Tahap | Storage | RAM (estimasi metodis) |
|---|---|---|
| Unduhan CSV | 35 MiB | — |
| Staging terstruktur (parquet/jsonl) seluruh 875.699 baris | < 50 MiB | < 200 MiB (kolom terfaktorisasi: id uint32, rating float32, ts int64 ≈ 884 rb × 20 B + vocab string) |
| Kohort subset terpilih (§7, 160.665 baris) | < 10 MiB | Matriks sparse 25.128 × 82.629, nnz 160.665 — puluhan MiB |
| Metadata 2018 (opsional, hanya bila fitur item dibutuhkan) | 32 MiB gz | streaming per baris; tidak dimuat utuh ke RAM |
| Full reviews 2018 (tidak diunduh) | 87 MiB gz | streaming JSON per baris |

Seluruh kebutuhan jauh di bawah laptop 12 GB. **Seluruh Amazon Reviews 2018 (34 GB mentah)
tidak diperlukan dan tidak diambil.**

## 7. Proposed subset

Filter terukur pada data aktual (exact dedupe → 875.699 baris), satu-pass dengan ambang
dinyatakan eksplisit (beda dari pruning iteratif — keduanya dilaporkan terpisah):

| Kandidat kohort | Baris | User | Item | Penilaian |
|---|---|---|---|---|
| users ≥5 saja | 630.278 | 30.119 | 552.242 | Item terlalu jarang (749 rb ASIN) untuk CF item-based |
| **users ≥5 dan items ≥2 (terpilih, PROPOSED)** | **160.665** | **25.128** | **82.629** | Seimbang: populasi cukup, item punya minimal 2 observasi, RAM trivial |
| users,items ≥3 satu-pass | 62.234 | 22.543 | 19.700 | Lebih kecil; kandidat sensitivitas |
| 3-core iteratif (kedua sisi) | 13.167 | 1.093 | 3.245 | Populasi menyusut drastis — bukan kohort utama |
| 5-core resmi penyedia | 3.176 review | — | — | Terlalu kecil untuk evaluasi temporal bermakna |

Keputusan subset **PROPOSED** (bukan fakta): kohort utama = dedupe persis → users≥5 ∧ items≥2
satu-pass (160.665 baris terukur). Ambang dinyatakan di manifest; hasil aktual filter
dihitung ulang saat ingest dan harus cocok dengan angka terukur di sini (perbedaan = temuan audit).

## 8. Experiment design

Tiga jalur evaluasi yang **tidak boleh digabung** menjadi satu skor kualitas:

| Jalur | Data | Tujuan | Status |
|---|---|---|---|
| **A. Public benchmark** | Staging `public-benchmark-1` (Amazon Fashion 2018) | CF benchmark generik: popularity vs CF (item-kNN/SVD ala LensKit; BPR-MF ala RecBole) | Desain siap; instalasi menunggu persetujuan terpisah |
| **B. SkinFit material-aware rule evaluation** | Katalog ASOS/WFC + taxonomy internal | Menilai engine rule-based Stage 7 (constraint & ranking material) | Jalur Stage 5–7 yang berjalan; tidak memakai data publik |
| C. Synthetic profile constraint testing | Fixture sintetis berlabel | Uji kontrak/constraint pipeline | Tetap terpisah; bukan bukti kualitas |

Desain Jalur A:

1. **Split temporal utama:** cutoff global `T1 < T2` dari kuantil timestamp kohort terpilih
   (mekanisme `quantile_cutoffs` 70/85 yang ada), `train < T1`, `valid [T1,T2)`, `test ≥ T2`;
   dedupe sebelum potong; random split dilarang sebagai protokol utama. (Ilustrasi pada seluruh
   875.699 baris: T1=2014-12-18, T2=2016-11-08 — cutoff kohort dihitung ulang saat ingest.)
2. **Baseline wajib berurutan:** popularity (dari train saja) → CF kandidat.
3. **Metrik:** relevansi benchmark = held-out dengan `rating_original ≥ 4` (konvensi benchmark
   publik — **bukan** kenyamanan kulit); Recall@{5,10,20} dan NDCG@{5,10,20} per pengguna;
   RMSE/MAE hanya untuk model prediktor rating. Seluruhnya dihitung hanya pada kohort test yang punya ≥1 item relevan.
4. **Cold-start:** user/item yang pertama muncul setelah T1 dilaporkan sebagai kohort terpisah,
   tidak dicampur ke metrik warm.
5. **Manifest (per §5.3 protokol + khusus publik):** dataset_version=`public-benchmark-1`,
   source URL + nama berkas + SHA-256, jumlah baris mentah/hasil tiap filter, taxonomy_version
   (`n/a — public benchmark`), feature_version, algorithm_version, split_definition (T1/T2 ISO),
   random_seed, evaluation_cutoff=`T2`, configuration (ambang kohort, K, parameter model),
   environment (python + versi framework).

## 9. Limitations

- Lisensi tidak terbuka: riset internal saja, tanpa redistribusi; sitasi wajib.
- Granularitas timestamp 2018 harian (bukan detik seperti 2023) — event dalam hari yang sama tidak terurut.
- Sparsity item ekstrem (749.233 item / 883.636 rating): hasil CF sensitif terhadap ambang kohort; angka kohort adalah keputusan eksperimen yang harus dilaporkan, bukan fakta data.
- Rating publik adalah perilaku+evaluasi belanja Amazon — bias paparan Amazon melekat dan tidak terkoreksi; tidak ada generalisasi ke pengguna SkinFit.
- Metadata item 2018 tidak memuat material taxonomy internal; Jalur B tidak dapat dijalankan di atas data publik ini.

## 10. Next action

1. **Keputusan unduh:** berkas ratings CSV (35 MiB) sudah terverifikasi ukuran/sumber/hash;
   salin ke direktori data lokal yang diabaikan git (mis. `data/public/amazon2018/`, tambahkan `.gitignore`
   lokal) dan bangun staging `public-benchmark-1` + adapter khusus publik (terpisah dari production export),
   dengan audit ingest yang harus mereplikasi angka §5/§7.
2. **Keputusan instalasi terpisah:** rencana instalasi LensKit/RecBole (versi ter-pin, bukti resolusi
   Python 3.12) diajukan dan disetujui sebelum framework apa pun masuk environment — sesuai gate Stage 8.
3. Tidak ada training pada tahap persiapan ini. Tidak ada commit/push.
