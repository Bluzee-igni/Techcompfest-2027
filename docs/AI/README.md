# Dokumentasi Tim AI — Skin-Aware Fashion Assistant

**Proyek TECHCOMFEST 2027**

Dokumen ini menjadi referensi teknis terpadu tim AI untuk proyek **Skin-Aware Fashion Assistant**, mencakup arsitektur sistem AI, sumber dataset, pipeline preprocessing, Unified Product Catalog Schema, aturan normalisasi & filtering, validasi kualitas data, hasil audit Tahap 5 beserta perbaikannya, metode rekomendasi, protokol evaluasi, serta referensi teknis.

> **Batasan Ruang Lingkup:** Dokumen ini berfokus pada tanggung jawab tim AI (kurasi data, pipeline normalisasi, kualitas data, logika rekomendasi *mix-and-match*, personalisasi, normalisasi teks, eksperimen pengenalan gambar pakaian, dan evaluasi). Dokumentasi umum backend Laravel, autentikasi, UI React, dan deployment infrastruktur berada di luar cakupan dokumen ini.
>
> **Keputusan Ruang Lingkup Kategori Hijab (MVP):**
> - Hijab **tidak termasuk kategori rekomendasi aktif dalam MVP**.
> - Alasannya: katalog V0 dan V2 belum memiliki data produk hijab yang memadai; rekomendasi hijab berpotensi membutuhkan atribut tambahan seperti gaya pemakaian, karakteristik rambut, dan bentuk wajah.
> - Aspek kenyamanan hijab memang dapat berhubungan dengan kulit, tetapi pengembangan rekomendasinya membutuhkan domain data tersendiri.
> - Tim **tidak membuat produk sintetis** atau menambahkan kategori hijab hanya untuk memenuhi kelengkapan katalog.
> - Pengembangan hijab dapat dipertimbangkan sebagai perluasan produk setelah tersedia dataset dan atribut yang dapat dipertanggungjawabkan.

---

## 1. Status Implementasi & Peta Jalan Pengembangan

| Komponen | Status | Catatan Aktual di Repositori |
| :--- | :---: | :--- |
| **Dataset Baseline Aplikasi (`database/data/*.json`)** | **Terimplementasi (Baseline)** | 18 pakaian, 12 material terverifikasi, 15 kode wilayah BMKG |
| **Layanan Rekomendasi & Pencocokan Material (`app/Services/`)** | **Terimplementasi (MVP)** | Rule-based deterministik (`MaterialMatchingService`, `OutfitFilterService`, `OutfitRankingService`, `RecommendationExplanationService`) |
| **Integrasi Konteks Cuaca BMKG (`BmkgWeatherService`)** | **Terimplementasi (Data Eksternal + Aturan)** | Derivasi `weather_tag` (`hot_humid`, `mild`, `cool_windy`, `rainy`) berbasis aturan, **bukan** model ML |
| **Pengujian Backend Laravel (`SkinAwareBackendTest.php`, `SkinAwareHttpTest.php`)** | **Terimplementasi** | Menguji hard filter kenyamanan, ranking deterministik, `missing_data`, dan fallback cuaca |
| **Pipeline Klasifikasi & Audit ASOS v1.0 (`data-pipeline/pipelines/asos/`)** | **Terimplementasi (Diperbarui Tahap 5)** | 29.757 record terdeduplikasi → **27.148** accepted (`top`, `outer`, `bottom`, `one_piece`), **2.591** excluded, **18** review |
| **Pipeline Filtering WFC (`data-pipeline/pipelines/womens-fashion-catalog.ipynb`)** | **Terimplementasi (Diperbarui Tahap 5)** | 2.938 record mentah → **1.949** filtered (`top`, `outer`, `bottom`, `one_piece`, `shoes`), **989** rejected |
| **Unified Product Catalog Normalizers, Validator & Tests (`data-pipeline/`)** | **Terimplementasi (Tahap 4 & 5)** | 27.148 ASOS + 1.949 WFC = **29.097** record Unified Schema tervalidasi (`0` error struktural; 13/13 `unittest` normalisasi lulus) |
| **Integrasi Katalog Terpadu ASOS + WFC (`data-pipeline/integrate.py`)** | **Terimplementasi (Tahap 6)** | **29.097** record di `unified_catalog.json` (`0` dikeluarkan), `0` duplikasi terkonfirmasi, `6` kandidat lemah (*review*), `22/22` `unittest` lulus |
| **Exploratory Data Analysis (`data-pipeline/analysis/unified_catalog_eda.ipynb`)** | **Terimplementasi (Tahap 7)** | Eksplorasi & visualisasi **29.097** record terpadu (`12` code cell, `9` visualisasi), matriks kualitas data, dan kesiapan atribut rekomendasi |
| **Kurasi Material Taxonomy (`data-pipeline/mappings.py` & `extractors.py`)** | **Terimplementasi (Tahap 8)** | Label serat pada `unified_catalog.json` dikonsolidasikan **44 → 41** (`spandex→elastane`, `metallised fibres→metallic fibres`, `real leather→leather`, `Tencel lyocell→lyocell`; perbaikan `faux suede != suede`); **24/24** `unittest` lulus |
| **Audit Kualitas Komposisi Material (`data-pipeline/analysis/material_composition_audit.ipynb`)** | **Terimplementasi (Tahap 9)** | Audit integritas persentase **29.097** record (`28.812` tepat `100%`, `162` parsial `<100%`, `121` tanpa `%`, `18` `elastane >= 50%`, `2` tanpa material); `0` mutasi data/schema; **24/24** `unittest` lulus |
| **Remediasi Data Material Berbasis Bukti (`data-pipeline/{mappings,extractors,validate,integrate}.py`)** | **Terimplementasi (Tahap 10)** | Penambahan `3` kanonis & `10` alias terverifikasi, pemulihan selektif `9` WFC dari `supplier_description` (`12` WFC + `63` ASOS diperbarui); komposisi tepat `100%` **28.812 → 28.885 (`+73`)**, parsial **162 → 90 (`-72`)**, antrean manual `material_review_queue.json` (**26** item), **27/27** `unittest` lulus |
| **Implementasi & Stabilisasi Pipeline Material Schema V2 (`data-pipeline/material_v2_parser.py`, `schemas/material_schema_v2.schema.json`, `validate_schema_v2.py`, `test_schema_v2.py` — Tahap 12.2–12.7)** | **Terimplementasi & Stabil (Dataset V2 Tervalidasi; Siap Integrasi Backend)** | Parser deterministik & resolver kontekstual memproses **29.097/29.097** produk (`0` gagal, `35.102` section, `52.772` komponen) menjadi `result_unified_data_v2.json` terpisah (`29.097/29.097` lulus Draft 2020-12 & validator 4-kategori; `28.746` `valid_unverified`, `95` `quarantined_unresolved`, `240` `insufficient_material_data`, `9` `requires_schema_support`, `7` `source_error_blocked`, **`0`** `verified_eligible` pra-ratifikasi); **`41/41`** `unittest` OK tanpa mengubah dataset/pipeline V1 |
| **P0: AI-1 s.d. AI-4 (Rule-Based Mix & Match, Personalisasi Adaptif, Atribut Katalog & `unknown`/`missing_data`, Normalisasi Teks 50 Kalimat)** | **Terimplementasi & Lulus Uji Teknis (P0)** | Monolith Laravel rule-based (`CatalogAttributeNormalizer`, `WarmthWeatherCalculator`, `OutfitHarmonyEvaluator`, `PreferenceAdaptationService`, `IndonesianTextPreprocessor`, `PreferenceInterpretationService`); `162/162` PHPUnit PASS, `50/50` benchmark kalimat AI-4 PASS; evaluasi pengguna PRD Section 7 & anotasi manusia (`0/169`) belum dilaksanakan (lihat Bagian 14) |
| **P1: Eksperimen Clothing Image Recognition** | **Eksperimen (P1)** | Bandingkan *browser inference*, *Python service*, dan *vision API* + wajib koreksi pengguna; bukan dependensi MVP |
| **P2: Estimasi Skin Tone & Deteksi Bentuk Wajah Otomatis** | **Di Luar MVP (P2)** | Bukan bagian dari MVP dan belum diimplementasikan |

---

## 2. Strategi Data, Sumber Dataset & Prinsip Kualitas

### 2.1 Sumber Dataset

| Dataset | Sumber & Lokasi Mentah | Ukuran Awal | Ukuran Setelah Deduplikasi / Filter |
| :--- | :--- | :---: | :--- |
| **Baseline Laravel** | Kurasi internal (`database/data/{garments,materials,regions}.json`) | 18 pakaian, 12 bahan, 15 wilayah | Sama (seed MVP aktif) |
| **ASOS E-Commerce Dataset** | Hugging Face `UniqueData/asos-e-commerce-dataset`<br>`storage/app/datasets/asos/raw/products_asos.csv` | 30.845 baris *(18 baris kosong, 359 URL duplikat, 856 SKU duplikat)* | **29.757** (`extracted_details.json`) → **27.148** accepted, **2.591** excluded, **18** review |
| **Women's Fashion Catalog (WFC)** | Shopify storefront `livostyle.com` / vendor agregator `Trendsi`<br>`storage/app/datasets/womens-fashion-catalog/raw/products.json` | 2.938 produk | **1.949** filtered, **989** rejected |

### 2.2 Prinsip Kualitas & Anti-Asumsi Data

1. **Ketertelusuran Sumber:** Informasi material pada katalog terverifikasi wajib menyimpan `source_url` dan `source_checked_at` (serta `source_conflict_note` jika terdapat konflik antar sumber).
2. **Pemisahan Waktu Preprocessing vs. Verifikasi:** Waktu eksekusi pipeline preprocessing **bukan** bukti bahwa data sumber telah diverifikasi ulang secara faktual (`provenance_checked_at` tetap `null` hingga verifikasi manual dilakukan).
3. **Larangan Mengarang Atribut (`No Guessing`):**
   - Atribut yang belum diketahui tetap bernilai `null` atau `[]`.
   - Foto produk hanya membantu identifikasi atribut visual, **tidak membuktikan** komposisi serat maupun tingkat *breathability*.
   - `texture`, `weight_class`, dan `breathability_note` **tidak pernah disimpulkan** secara otomatis dari nama kain maupun gambar (`0%` diisi pada normalizer otomatis).
   - Istilah umum sumber (seperti `"Other fibres"` / `"Other materials"`) dipertahankan apa adanya tanpa diubah menjadi serat spesifik, dan persentase komposisi parsial (`0 < total < 100`) tidak pernah dipaksa menjadi `100%`.

### 2.3 Riwayat Klasifikasi & Audit Manual ASOS (Baseline Pra-Tahap 5)

Sebelum pemulihan kategori `one_piece` pada Tahap 5, evaluasi dan audit manual awal ASOS (basis **5 kategori**: `top`, `outer`, `bottom`, `shoes`, `hijab`) menghasilkan metrik historis berikut dari **29.757** record unik (`extracted_details.json`):

1. **Progres Antrean & Perbaikan Aturan Awal:**
   - Dari iterasi awal (`16.296` accepted, `13.186` excluded, `275` review) menuju evaluasi otomatis (`16.258` accepted: `7.808 top`, `6.196 outer`, `2.254 bottom`; `13.469` excluded; `30` review) lalu audit manual akhir (**`16.264` accepted**: `7.806 top`, `6.203 outer`, `2.255 bottom`; **`13.475` excluded**; **`18` review**).
   - **Tabrakan Brand & Kebocoran Aturan:** Memperbaiki **53** item non-bawahan bermerek `Tommy Jeans` yang sebelumnya salah masuk ke `bottom` (**48** dipindahkan ke `top`, sisanya ke `outer`), memisahkan knitwear/outer (`cardigan`, `hoodie`, `sweatshirt`, `sweater`, `jumper`, `kimono`, `mac`) ke `outer`, mempertahankan `co-ord` tunggal (**1.691** item di `accepted`) sambil mengecualikan set lengkap (**84** item), serta menghilangkan kebocoran **40** item `excluded` (`pyjama set`, `sports bra`, `bodysuit`, `night dress`, dll.).
2. **Keputusan Audit Manual pada 30 Item `review.json`:**
   - **Dipindahkan ke `outer` (5 item):** `30370` (*Curve oversized sweat*), `30374` (*1/4 zip sweat*), `30513` (*Curve sweat*), `30573` (*crew neck sweat*), `30645` (*zip through borg fleece*).
   - **Dipindahkan ke `bottom` (1 item):** `18500` (*Tommy Jeans Plus sweatpant*).
   - **Dipindahkan ke `excluded` (6 item):** `17032` (*sweat & short set*), `17407` (*pjyama set*, typo `"pjyama"` di sumber), `18093` (*bump band*), `18287` & `18636` (*teamsport/England tracksuit* 2-potong), `30522` (*ski suit*).
   - **Dipertahankan di `review.json` (18 item):** **17** item `corset` / `corset top` (`17562, 17573, 17902, 18137, 19551, 20109, 20872, 20873, 20934, 21008, 21311, 22550, 22696, 24183, 26718, 26810, 26985`) dan **1** item `co ord` ambigu (`30301`).
3. **Pemeriksaan 130 Item Knitwear di `top` & Stratified Sampling:**
   - Pemeriksaan penuh **130** item `top` berlabel/keyword `Jumpers & Cardigans` / `Sweatshirt`: **128** terkonfirmasi `top` (seperti *knitted polo/wrap/vest* serta salah label sumber `row=5344` *mesh shirt*), sedangkan **2** item dipindahkan ke `outer` (`4844` — typo `"jumer"` & tabrakan brand *Polo Ralph Lauren*; `29607` — tabrakan brand *Polo Ralph Lauren* pada *half-zip sweatshirt*).
   - Validasi *stratified random sampling* (`random.seed(42)`, `n = 30` per kategori `top`/`outer`/`bottom`, total **90** sampel atau ~0,55%) mencatat **90/90** tepat (`0` error di sampel), dengan catatan sampel acak tidak menggantikan audit menyeluruh.
4. **Pembaruan Tahap 5 (`one_piece`):** Kategori `one_piece` dipulihkan pada `classify_products.py` sehingga total `accepted.json` naik menjadi **27.148** (`+10.884 one_piece`), `excluded.json` menjadi **2.591**, dan `review.json` tetap **18** item *(seluruh override manual `4844, 29607, 18500, 30370, 30374, 30513, 30573, 30645` dipertahankan secara eksplisit pada `MANUAL_ACCEPTED_OVERRIDES`)*.

---

## 3. Arsitektur Data Pipeline & Cara Menjalankan

### 3.1 Komponen Pipeline (`data-pipeline/`)

| Komponen | Tanggung Jawab | Input | Output |
| :--- | :--- | :--- | :--- |
| [filter.py](../../data-pipeline/filter.py) | Helper filtering generik (`load_json`, `save_json`, `filter_items`) | List katalog mentah + predikat dataset | List lolos & list ditolak |
| [mappings.py](../../data-pipeline/mappings.py) | Definisi `UNIFIED_SCHEMA_KEYS` (22 atribut), `CANONICAL_CATEGORIES`, `CANONICAL_FIBER_TAXONOMY`, `FIBER_ALIAS_MAP`, `UNCERTAIN_FIBER_TERMS`, `MATERIAL_CLASS_MAP`, `FIBER_DECOMPOSITION_MAP`, `UNCERTAIN_CANONICAL_DECOMPOSITIONS`, `NON_FIBER_CANONICAL_MATERIALS`, helper `decompose_canonical_fiber()`, dan tabel mapping statis | — | Konstanta skema, taksonomi & klasifikasi/dekomposisi material, & kamus mapping atribut |
| [extractors.py](../../data-pipeline/extractors.py) | Fungsi pembersihan, ekstraksi atribut murni, & resolusi provenance serat (`normalize_fiber_name`, `resolve_material_fibers_with_provenance`) | Nilai atribut mentah + kamus dari `mappings.py` | Nilai terstandar, status taksonomi, & komposisi terverifikasi |
| [normalize.py](../../data-pipeline/normalize.py) | Orkestrasi normalizer dataset (`normalize_asos_record`, `normalize_wfc_record`, re-ekspor modul), dan CLI | ASOS: `accepted.json` (27.148)<br>WFC: `filtered.json` (1.949) | ASOS: `storage/app/datasets/asos/processed/normalized.json`<br>WFC: `storage/app/datasets/womens-fashion-catalog/processed/normalized.json` |
| [integrate.py](../../data-pipeline/integrate.py) | Integrasi deterministik ASOS + WFC, deteksi duplikasi konservatif 3-tingkat, & pembangkitan antrean tinjauan material manual | Kedua file `normalized.json` (27.148 ASOS + 1.949 WFC) | `storage/app/datasets/unified/processed/{unified_catalog,duplicate_candidates,integration_summary,material_review_queue}.json` |
| [validate.py](../../data-pipeline/validate.py) | Validasi struktural ketat (key, tipe, keunikan ID/URL, prefix, kategori, harga, antiduplikasi serat kanonis) + quality warnings non-fatal (`asos`, `wfc`, `unified`, `all`) | Output `normalized.json` / `unified_catalog.json` | Laporan validasi struktural & semantic warnings (8 metrik) |
| [test_normalizers.py](../../data-pipeline/test_normalizers.py) | Unit, regression (`AUD-01` s.d. `AUD-10`), taxonomy/provenance, selective remediation, & material classification/decomposition tests normalizer | Sampel realistis ASOS/WFC & kamus taksonomi | Hasil `unittest` (21 test) |
| [test_integrate.py](../../data-pipeline/test_integrate.py) | Unit & integration tests katalog terpadu (edge case, duplikasi 3-tingkat, review queue, reprodusibilitas, integritas penuh) | Kasus uji sintetis & `unified_catalog.json` | Hasil `unittest` (10 test) |
| [material_schema_v2.schema.json](../../data-pipeline/schemas/material_schema_v2.schema.json) | Kontrak resmi JSON Schema Draft 2020-12 untuk Material Sections Schema V2 (`unified_catalog_v2`) | — | Definisi skema `unified_catalog_v2` (26 key, `allOf` P0/P1, provenance 3-lapis) |
| [material_v2_parser.py](../../data-pipeline/material_v2_parser.py) | Parser deterministik multi-section ASOS/WFC, pembuat `result_unified_data_v2.json`, validator penuh, & audit kualitas (Tahap 12.4A–12.7) | `unified_catalog.json` (29.097), `accepted.json`, `filtered.json`, `material_review_queue.json` (*read-only*) | `storage/app/datasets/unified/processed/result_unified_data_v2.json` (29.097 record tervalidasi) |
| [validate_schema_v2.py](../../data-pipeline/validate_schema_v2.py) | Validator Skema V2 (memisahkan `schema_errors`, `material_consistency_errors`, `eligibility_errors`, `section_mapping_errors`) & `CANONICAL_SECTION_ROLE_MAP` | Record JSON V2 & `material_schema_v2.schema.json` | Laporan validasi 4-kategori terstruktur |
| [test_schema_v2.py](../../data-pipeline/test_schema_v2.py) | Pengujian desain, parser V2 (`TestMaterialV2Parser`), integritas `result_unified_data_v2.json`, `16` kasus positif, & `20` cek negatif P0/P1 | `unified_catalog.json`, `filtered.json`, `result_unified_data_v2.json` | Hasil `unittest` (10 test komprehensif Skema & Parser V2) |
| [classify_products.py](../../data-pipeline/pipelines/asos/classify_products.py) | Classifier deterministik ASOS (termasuk pemulihan `one_piece` & override audit manual Tahap 4) | `storage/app/datasets/asos/processed/extracted_details.json` (29.757) | `accepted.json` (27.148), `excluded.json` (2.591), `review.json` (18) |
| [audit.py](../../data-pipeline/pipelines/asos/audit.py), [classify.py](../../data-pipeline/pipelines/asos/classify.py), [deduplicate.py](../../data-pipeline/pipelines/asos/deduplicate.py), [extract_details.py](../../data-pipeline/pipelines/asos/extract_details.py) | Tahap awal audit, deduplikasi, dan parsing HTML `description` ASOS | `products_asos.csv` (30.845) | `extracted_details.json` (29.757) |
| [womens-fashion-catalog.ipynb](../../data-pipeline/pipelines/womens-fashion-catalog.ipynb) | Alur end-to-end WFC (`filter -> normalize -> validate`, termasuk pemulihan `one_piece`) | `raw/products.json` (2.938) | `filtered.json` (1.949), `rejected.json` (989), `normalized.json` (1.949) |
| [unified_catalog_eda.ipynb](../../data-pipeline/analysis/unified_catalog_eda.ipynb) | Notebook EDA komprehensif 7 bagian (A–G): ringkasan, kategori, kelengkapan, material, perbandingan sumber, kualitas, & kesiapan rekomendasi | `unified_catalog.json` (29.097), `duplicate_candidates.json`, `integration_summary.json` | Tabel analisis, interpretasi, & `9` visualisasi tertanam *(read-only)* |
| [material_composition_audit.ipynb](../../data-pipeline/analysis/material_composition_audit.ipynb) | Notebook audit dinamis kualitas komposisi material 6 bagian (A–F): integritas `%`, parsial `<100%`, raw tanpa `%`, tinjauan individual 18 `elastane >= 50%`, 2 tanpa material, & evaluasi parser/validator | `unified_catalog.json` (29.097), kedua `normalized.json`, `accepted.json`, `filtered.json` | Tabel audit, daftar tinjauan manual, & `5` visualisasi tertanam *(read-only)* |

### 3.2 Perintah Eksekusi (Python 3 Standard Library Only)

```bash
# 1. Jalankan ulang klasifikasi ASOS (jika input extracted_details.json diperbarui)
python3 data-pipeline/pipelines/asos/classify_products.py

# 2. Jalankan normalizer Unified Product Catalog (ASOS & WFC)
python3 data-pipeline/normalize.py --dataset all
python3 data-pipeline/normalize.py --dataset asos
python3 data-pipeline/normalize.py --dataset wfc

# 3. Integrasikan ASOS + WFC menjadi Unified Product Catalog
python3 data-pipeline/integrate.py

# 4. Jalankan validasi struktural & semantic quality warnings (ASOS, WFC, & Unified)
python3 data-pipeline/validate.py --dataset all
python3 data-pipeline/validate.py --dataset unified

# 5. Bangun ulang & validasi penuh dataset Material Schema V2 (29.097 record)
python3 data-pipeline/material_v2_parser.py
python3 data-pipeline/validate_schema_v2.py --validate-file storage/app/datasets/unified/processed/result_unified_data_v2.json

# 6. Jalankan seluruh regression & integration tests (normalisasi + integrasi + V2 = 41 test)
python3 -m unittest discover -s data-pipeline -p "test_*.py" -v
```

---

## 4. Unified Product Catalog Schema & Aturan Normalisasi

### 4.1 Spesifikasi Schema (22 Atribut MVP)

> Catatan: Atribut `sizes` sengaja **tidak dimasukkan** pada Unified Product Catalog MVP (`22` atribut total). Taksonomi kategori kanonis adalah **`{top, bottom, outer, one_piece, shoes, hijab}`**. Kategori `hijab` dipertahankan pada taksonomi tanpa membuat produk fiktif.

| Kelompok | Atribut | Tipe Data | Ketentuan & Sumber |
| :--- | :--- | :---: | :--- |
| **Identitas & Sumber** | `product_id` | `str` *(wajib, unik)* | Prefix sumber + ID: `asos_<data.sku>` atau `wfc_<id>` |
| | `source_dataset` | `str` *(wajib)* | Enum: `"asos"` atau `"wfc"` |
| | `source_url` | `str` *(wajib, unik)* | URL `http(s)://` valid dari katalog asli |
| | `product_name` | `str` *(wajib)* | ASOS: `data.name`; WFC: `title` |
| | `brand` | `str \| null` | ASOS: cross-verified `Product Details` + `name`/`url`; WFC: `null` (`vendor="Trendsi"` adalah agregator, bukan brand) |
| **Klasifikasi** | `category` | `str` *(wajib)* | Enum 6 kelas: `top`, `bottom`, `outer`, `one_piece`, `shoes`, `hijab` |
| | `subcategory` | `str \| null` | ASOS: prefix `<Tipe>` sebelum `" by "` (tanpa prefiks ukuran); WFC: `product_type` / `category.name` |
| | `fit_type` | `str \| null` | `loose`, `regular`, `fitted`, atau `null` (ASOS selalu `null`; WFC dari `metafields.fit`) |
| | `pattern` | `str \| null` | Motif terstandar atau `null` (ASOS selalu `null`; WFC dari `metafields.pattern`) |
| | `style_tags` | `list[str]` | WFC: gabungan `metafields.style` + tag gaya terkurasi; ASOS: `[]` |
| | `seasons` | `list[str]` | WFC: `all_season`, `spring`, `summer`, `fall`, `winter`; ASOS: `[]` |
| **Harga & Info** | `price_amount` | `float \| null` | Angka positif tanpa simbol (`Now`/`From` dibersihkan pada ASOS; `price.min_usd` pada WFC) |
| | `price_currency` | `str \| null` | ISO-4217 3 huruf hanya jika eksplisit di sumber (`"USD"` pada WFC; `null` pada ASOS karena tidak tertulis di CSV) |
| | `description` | `str \| null` | ASOS: `extracted.Product Details` (perbaikan spasi bullet); WFC: `description` |
| | `image_urls` | `list[str]` | Array URL HTTP(S) terdeduplikasi; ASOS diparse aman dari string Python list; WFC `featured_image_url` + `images` |
| **Warna** | `colors_raw` | `list[str]` | Warna asli sumber (*Title Case*, terdeduplikasi) — tidak pernah dihapus |
| | `color_families` | `list[str]` | Keluarga warna kanonis (`black`, `white`, `gray`, `neutral`, `brown`, `blue`, `green`, `red`, `pink`, `purple`, `yellow`, `orange`, `metallic`, `multicolor`, `other`) |
| **Material** | `material_composition_raw` | `str \| null` | ASOS: `extracted.About Me`; WFC: klausa komposisi bersih bebas HTML (fallback `metafields.material`) |
| | `material_fibers` | `list[dict]` | Objek `{"fiber": str, "percentage": int\|float}` hanya jika `%` dinyatakan eksplisit; `[]` jika tidak tersedia |
| | `care_notes` | `str \| null` | ASOS: `extracted.Look After Me`; WFC: `metafields.care` |
| | `material_id` | `str \| null` | Referensi entitas material terverifikasi (`100% null` sebelum pemetaan kurasi Tahap 6+) |
| **Provenance** | `provenance_checked_at` | `str \| null` | Timestamp ISO verifikasi sumber (`100% null` saat preprocessing otomatis) |

### 4.2 Aturan Filtering & Pemulihan `one_piece`

1. **ASOS (`classify_products.py`):**
   - Memulihkan `dress`, `sundress`, `shirt dress`, `jumper dress`, `t-shirt dress`, `hoodie dress`, `blazer dress`, `sweater dress`, `maxi/midi/mini dress`, `jumpsuit`, `playsuit`, `dungarees`, `romper`, serta 5 kode dress terverifikasi manual ke kategori **`one_piece`** (**10.884** item).
   - Tetap mengeluarkan **2.591** produk non-cakupan: *nightwear* (`night dress`, `pyjama`, `dressing gown`), *swimwear* (`bikini`, `swimsuit`, `swim dress`, `beach cover-up`, serta 44 varian eksplisit `beach maxi/midi/midaxi/mini/shirt/smock/wrap/mesh dress` dan `beach sundress` tanpa memblokir brand *South Beach*), *lingerie* (`bodysuit`, `bralet`, `bra`, `briefs`, `thong`, `shapewear`), aksesori, kaus kaki, dan *set* multi-potong.
   - Mempertahankan seluruh override audit manual Tahap 4 dan **18** item di `review.json` (17 `corset`/`corset top`, 1 `co ord` ambigu).
2. **WFC (`womens-fashion-catalog.ipynb`):**
   - Menambahkan `"Dresses"` (671) dan `"One-Pieces"` (149) di bawah `Apparel & Accessories > Clothing > ...` menjadi **`one_piece` (820)**, sambil tetap menolak `Swimwear`, `Lingerie`, `Sleepwear` (`Nightgowns`, `Pajamas`, `Robes`), `Outfit Sets`, aksesori, perhiasan, tas, dan sepatu non-target.

---

## 5. Perbandingan Atribut Lintas Dataset (ASOS vs. WFC)

| Kategori Perbandingan | Atribut |
| :--- | :--- |
| **Tersedia pada Kedua Dataset (Makna Sebanding)** | `product_id`, `source_url`, `product_name`, `category` (`top`, `outer`, `bottom`, `one_piece`), `subcategory`, `colors_raw`, `color_families`, `image_urls`, `material_composition_raw`, `material_fibers`, `care_notes` |
| **Hanya Tersedia pada ASOS** | `brand` terverifikasi multi-merek (**99,90%** terisi setelah perbaikan; `28` `null`), `extracted.Size & Fit` (info model pada data antara), `extracted.Brand` (paragraf bio, tidak dipakai sebagai nama brand) |
| **Hanya Tersedia pada WFC** | `price_currency` (`USD` eksplisit), `fit_type` (`regular`/`loose`/`fitted`), `pattern`, `style_tags`, `seasons`, dan kategori **`shoes`** (53 item) |
| **Tidak Tersedia pada Masing-Masing Dataset** | **ASOS:** `price_currency`, `fit_type`, `pattern`, `style_tags`, `seasons`, `shoes`, `hijab`<br>**WFC:** `brand` (karena `vendor="Trendsi"` adalah agregator), `hijab`<br>**Keduanya:** `material_id`, `provenance_checked_at`, `texture`, `weight_class`, `breathability_note`, dan `hijab` (0 item) |

---

## 6. Hasil Audit Kualitas Data (Tahap 5) & Perbaikan yang Diterapkan

### 6.1 Ringkasan Temuan & Status Penyelesaian (`AUD-01` s.d. `AUD-10`)

| ID | Keparahan | Cakupan & Masalah Awal | Perbaikan yang Diterapkan | Status |
| :--- | :---: | :--- | :--- | :---: |
| **`AUD-01`** | **High** | Prioritas regex `"fabric: ... Main:"` mengambil lining/filling (mis. `asos_122677136` → `8% feather`), serat belum terdaftar (`modacrylic`, `pbt`, `merino wool`, `waxed cotton`, `thermoplastic polyurethane`, `polyethersulfone`), dan modifier WFC (`100% synthetic vegan leather`) gagal diekstrak | Prioritaskan header `Main`/`Shell`/`Body`/`Outer`/`Fabric 1`/`Upper` sebelum `Fabric`/`Material`; perluas `KNOWN_FIBERS`; dukung modifier (`premium`, `synthetic`, `mineral washed`, dll.); pertahankan `other fibres` tanpa menebak. **639/642 (99,53%)** item berpola `fabric:...Main:` ASOS kini berjumlah 100% | **Selesai** *(tersisa komposisi parsial sah dari sumber)* |
| **`AUD-02`** | **High** | Kebocoran teks bullet ke `brand` ASOS pada **82** record (mis. `OnlyExclusive`, `The North FaceTraining`, `VansJacket`, `BershkaCorset`) | Truncate `after_by` sebelum starter bullet ASOS (`Exclusive to ASOS`, `Training is`, `Jacket upgrade`, dll.) dan wajibkan batas kata yang ketat | **Selesai (`0` kebocoran bullet)** |
| **`AUD-03`** | **High** | `material_composition_raw` WFC memuat tag HTML mentah (45 item, mis. `wfc_7820060229771`) & kalimat naratif panjang (538 item > 80 char) | Bersihkan HTML (`html.unescape` + strip tag) sebelum ekstraksi, isolasi klausa komposisi bersih dengan `COMPOSITION_CLAUSE_RE`, dan fallback ke `supplier_description` jika `description` terpotong (`wfc_7820088934539`) | **Selesai (`0` HTML mentah, `0` narasi/care)** |
| **`AUD-04`** | **Medium** | Kategori `one_piece` bernilai **0** di kedua dataset karena filter Tahap 3 membuang semua dress/one-piece | Pulihkan `one_piece` di `classify_products.py` (ASOS) dan `womens-fashion-catalog.ipynb` (WFC) sambil tetap membuang *nightwear* & *swimwear* (termasuk 44 *beach dress*) | **Selesai (`+10.884` ASOS, `+820` WFC)** |
| **`AUD-05`** | **Medium** | False negative `brand = null` ASOS pada **262** record (1,61%), mis. `& Other Stories` dan `Mamalicious`/`Mama.licious` | Pertahankan token `&` dan izinkan titik opsional internal saat mencocokkan nama/slug ke `Product Details` (`brand` `null` turun dari 1,61% menjadi **0,10%** / 28 item) | **Selesai** |
| **`AUD-06`** | **Medium** | Warna pemasaran valid (`Mink`, `Birch`, `Mushroom`, `Oat`, `Burgandy`, `Royal`, `Moss`, `Hazelnut`, `Mono`) belum terpetakan; `"Print"` ikut terpetakan ke `multicolor` | Tambahkan warna terverifikasi & perbaikan typo `Burgandy → red`; blokir eksplisit descriptor (`Medium`, `Dark`, `Light`) & nama pola (`Check`, `Plaid`, `Leopard Print`, `Print`) via `NON_COLOR_LABELS` agar `color_families` tetap `[]` | **Selesai** *(warna non-standar yang tersisa tetap `[]` sesuai aturan)* |
| **`AUD-07`** | **Medium** | **42** nilai `pattern` WFC yang valid belum terpetakan (`Gingham`, `Check Plaid`, `Snake print`, `Chevron`, `Star Print`) | Tambahkan ke `WFC_PATTERN_MAP` sambil membiarkan atribut konstruksi bahan (`Openwork`, `Mesh`, `Eyelet`, `Melange`, `Sequin`, `Woven`) bernilai `null` | **Selesai** |
| **`AUD-08`** | **Low** | **899** brand ASOS membawa sufiks lini ukuran (`River Island Plus`, `Topshop Petite`, `Topshop Tall`, `ASOS Curve`) | Strip sufiks lini trailing via `BRAND_LINE_SUFFIX_RE` (juga menangani `Exclusive`, `Training`, `High neck`); `suspicious_brand_suffix_count` turun menjadi **0 (0,00%)** | **Selesai** |
| **`AUD-09`** | **Low** | Artifak minor spasi pada `description` ASOS ketika brand mengikuti huruf kecil (`layeringadidas`) atau huruf kapital (`WIPMid-season`) | Dipertahankan pada level minor agar tidak memecah singkatan merek secara salah | **Diterima sebagai keterbatasan minor** |
| **`AUD-10`** | **Low** | `validate.py` belum mendeteksi warning kualitas semantik (`sum < 100%`, HTML mentah, sufiks brand, komposisi terlalu panjang/care) | Ditambahkan `quality_warnings` non-fatal ke `validate_unified_dataset()` dan `print_unified_validation_report()` | **Selesai** |

### 6.2 Perbandingan Dataset Sebelum vs. Sesudah Perbaikan

| Metrik | ASOS Sebelum Perbaikan | ASOS Sesudah Perbaikan | WFC Sebelum Perbaikan | WFC Sesudah Perbaikan |
| :--- | :---: | :---: | :---: | :---: |
| **Total Input (Deduplicated / Raw)** | 29.757 | 29.757 | 2.938 | 2.938 |
| **Accepted / Filtered (`normalized.json`)** | 16.264 | **27.148** | 1.129 | **1.949** |
| — `top` | 7.806 | **7.806** | 451 | **451** |
| — `outer` | 6.203 | **6.203** | 341 | **341** |
| — `bottom` | 2.255 | **2.255** | 284 | **284** |
| — `one_piece` | 0 | **10.884** | 0 | **820** |
| — `shoes` | 0 | **0** | 53 | **53** |
| — `hijab` | 0 | **0** | 0 | **0** |
| **Excluded / Rejected** | 13.475 | **2.591** | 1.809 | **989** |
| **Review (Manual Business Rule)** | 18 | **18** | 0 | **0** |
| **Brand `null`** | 262 (1,61%) | **28 (0,10%)** | 1.129 (100%) | **1.949 (100%)** |
| **Brand Suffix / Bullet Leak Warning** | 981 (82 leak + 899 lini) | **0 (0,00%)** | 0 | **0 (0,00%)** |
| **Raw HTML in Composition/Desc** | 0 | **0 (0,00%)** | 45 | **0 (0,00%)** |
| **Long / Care in `material_composition_raw`** | — | 2.373 (8,74%)* | 538 | **0 (0,00%)** |
| **`material_fibers` Kosong (`[]`)** | 17 (0,10%) | **15 (0,06%)** | 122 (10,81%) | **108 (5,54%)** |
| **Komposisi Serat Parsial (`0 < sum < 100`)** | 117 (0,72%) | **134 (0,49%)** | 25 (2,21%) | **28 (1,44%)** |
| **`color_families` Kosong (`[]`)** | 832 (5,12%) | **1.470 (5,41%)** | 102 (9,03%) | **116 (5,95%)** |
| **Structural Validation (`validate.py`)** | PASSED (0 error) | **PASSED (0 error)** | PASSED (0 error) | **PASSED (0 error)** |

*\*Pada ASOS, `2.373` warning `long_or_care_in_composition_count` berasal dari deskripsi kain resmi ASOS pada `About Me` (sebelum bagian `Main: ...`) yang memang melebihi 100 karakter, bukan kontaminasi tag HTML atau instruksi cuci.*

### 6.3 Hasil Analisis Duplikasi Lintas Dataset & Sampling

- **Duplikasi ASOS (16.264/27.148) vs. WFC (1.129/1.949):** `0` *exact URL duplicate*, `0` *exact title duplicate*, `0` *strong candidate duplicate* (Jaccard ≥ 0,75), dan hanya `2` kemiripan frasa generik (Jaccard 0,60–0,74) dari merek yang berbeda (`Motel`/`Hollister` vs. `Trendsi`). Kedua katalog bersifat saling melengkapi tanpa tumpang tindih produk nyata.
- **Sampling Terstratifikasi (`random.seed(2027)`, Tahap 5 pra-perbaikan):** `105` sampel ASOS (80/105 tepat penuh, 25/105 artifak minor, **0** error kategori/harga/ID) dan `105` sampel WFC (29/105 tepat penuh, 15/105 sumber tanpa `%`, 61/105 isu format/mapping sebelum perbaikan). Hasil sampling tidak menggantikan verifikasi manual penuh, namun regression test otomatis pada **seluruh 29.097 record** pasca-perbaikan lulus 100% (`13/13 unittest OK`).

### 6.4 Keterbatasan & Keputusan yang Masih Menunggu Tinjauan

1. **`price_currency` ASOS (`100% null`):** CSV/JSON mentah ASOS tidak mencantumkan simbol/kode mata uang (GBP hanya tersirat dari ukuran UK), sehingga sengaja tetap `null` sampai disepakati aturan sumber.
2. **18 Item `review.json` ASOS:** 17 item `corset`/`corset top` dan 1 item `co ord` (`row=30301`) masih menunggu keputusan aturan bisnis (fashion `top` vs. `lingerie`/`excluded`).
3. **Ketiadaan `hijab` (0 item) & Keterbatasan `shoes` (53 item WFC):** Membutuhkan sumber katalog terkurasi terpisah.
4. **Pemetaan `material_id` & `provenance_checked_at` (`100% null`):** Akan diisi pada Tahap 6+ setelah pemetaan deterministik `material_fibers` ke entitas `materials` yang terverifikasi secara manual.

---

## 7. Integrasi Katalog Terpadu ASOS + WFC (Tahap 6)

### 7.1 Arsitektur & Alur Eksekusi (`integrate.py`)

Modul [integrate.py](../../data-pipeline/integrate.py) berdiri terpisah dari [normalize.py](../../data-pipeline/normalize.py) serta membaca kedua hasil normalisasi sumber secara *read-only* (tanpa mengubah data mentah maupun menimpa `normalized.json` masing-masing dataset):

1. Memuat `storage/app/datasets/asos/processed/normalized.json` (**27.148**) dan `storage/app/datasets/womens-fashion-catalog/processed/normalized.json` (**1.949**).
2. Mengkloning setiap record tepat ke urutan 22 atribut `UNIFIED_SCHEMA_KEYS` (`mappings.py`), menjaga `source_dataset`, `product_id` berprefiks sumber (`asos_*` / `wfc_*`), `source_url`, nilai `null`/`[]`, serta atribut khusus satu sumber tanpa pengisian nilai tebakan.
3. Mengurutkan input secara deterministik berdasarkan `(source_dataset, product_id, source_url, payload)` sehingga keluaran identik berapapun urutan pembacaan awal.
4. Menjalankan deteksi duplikasi konservatif 3-tingkat (`analyze_duplicates`).
5. Memvalidasi katalog terpadu melalui `validate_unified_dataset()` lalu menulis 3 artefak keluaran di `storage/app/datasets/unified/processed/`.

### 7.2 Aturan Penanganan Duplikasi Konservatif

| Tingkat | Aturan Pencocokan | Tindakan | Rasional |
| :--- | :--- | :--- | :--- |
| **`confirmed_duplicate`** | `exact_product_id` **atau** (`exact_source_url` + kategori sama + judul/gambar cocok + `brand` & `material_fibers` kompatibel) **atau** (`shared_image_url` + kategori sama + judul sama + `material_fibers` identik tidak kosong + `brand` kompatibel) | `excluded_confirmed_duplicate` *(record terlengkap dipertahankan, duplikatnya dicatat di `excluded_records`)* | Terbukti merupakan produk yang sama secara identitas dan atribut. |
| **`strong_candidate`** | Kecocokan kanonis `source_url` atau `image_url` **tanpa** bukti atribut identitas yang cukup | `retained_for_review` *(kedua record tetap disimpan)* | Menghindari pembuangan keliru akibat URL generik atau foto stok bersama. |
| **`weak_candidate`** | Pasangan lintas dataset pada kategori yang sama dengan `shared_tokens >= 2` dan Jaccard judul `>= 0,75` | `retained_for_review` *(kedua record tidak pernah dihapus otomatis)* | Kemiripan judul saja belum membuktikan produk identik lintas vendor. |

### 7.3 Struktur Output Integrasi (`storage/app/datasets/unified/processed/`)

1. **`unified_catalog.json`:** Array datar berisi seluruh record terintegrasi (22 key `UNIFIED_SCHEMA_KEYS` per item), dengan kelestarian penuh `source_dataset`, `product_id`, dan `source_url`.
2. **`duplicate_candidates.json`:** Menyimpan `name_jaccard_threshold` (`0.75`), definisi `rules`, ringkasan `counts`, daftar `excluded_records`, dan array `candidates` beserta `tier`, `match_rule`, `action`, `reason`, serta objek `evidence` (skor Jaccard, kesamaan URL/gambar/kategori/brand/harga/serat).
3. **`integration_summary.json`:** Menyimpan `schema_version` (`unified_catalog_v1`), `schema_keys`, `input_counts`, `output_counts` (termasuk flag rekonsiliasi `accounting_balanced`), `duplicate_detection`, `category_distribution` (total & per dataset), `attribute_completeness` (overall & per dataset), dan ringkasan `validation_report`.

### 7.4 Hasil Validasi & Pemeriksaan Ulang (29.097 Record)

- **Rekonsiliasi Jumlah Record:** `27.148` ASOS + `1.949` WFC = **29.097** input → **29.097** record di `unified_catalog.json`, **`0` record dikeluarkan** (`accounting_balanced: true`). Distribusi kategori: `one_piece: 11.704` (`10.884` ASOS + `820` WFC), `top: 8.257` (`7.806` + `451`), `outer: 6.544` (`6.203` + `341`), `bottom: 2.539` (`2.255` + `284`), `shoes: 53` (khusus WFC), `hijab: 0`.
- **Hasil Audit Duplikasi Terbaru (`29.097` record aktual):** `0` `confirmed_duplicate`, `0` `strong_candidate` (`0` duplikat `product_id`, `0` duplikat `source_url` mentah/kanonis, `0` `image_url` bersama lintas/intra dataset), dan **6** `weak_candidate` (`cross_dataset_name_similarity` dengan Jaccard `0,75–0,833` pada `one_piece`; seluruhnya berbeda URL, gambar, merek, warna, harga, serta komposisi serat sehingga tetap dipertahankan). *(Grup nama identik intra-dataset `382` ASOS / `33` WFC juga tetap dipertahankan karena berasal dari produk/URL berbeda.)*
- **Pengujian & Reprodusibilitas:** `validate.py --dataset all` (`UNIFIED`: `PASSED`, `0` error, `0` HTML/`brand` leak, `162` warning komposisi parsial non-fatal `0,56%`, `2.373` warning teks resmi ASOS `>100` karakter `8,16%`), **`22/22` `unittest` lulus** (`13` normalizer + `9` integrasi pada [test_integrate.py](../../data-pipeline/test_integrate.py)), serta SHA-256 ketiga artefak output identik 100% pada eksekusi berulang.

### 7.5 Keterbatasan Data Pasca-Integrasi

- **Asimetri Kelengkapan Sumber (Dipertahankan Tanpa Tebakan):** `price_currency` hanya terisi di WFC (`USD`; `93,30%` kosong keseluruhan), `brand` kosong pada **1.949 WFC (100% WFC, agregator) + 28 ASOS (0,10% ASOS) = 1.977 (6,79% keseluruhan)**, sedangkan `fit_type` (`93,96%` kosong), `pattern` (`93,49%`), `style_tags` (`93,30%`), dan `seasons` (`93,35%`) hanya tersedia di WFC.
- **Granularitas `subcategory`:** ASOS memakai label grup/seksi (`dresses`, `tops`, `jumpers & cardigans`), sedangkan WFC memakai tipe item tunggal (`dress`, `top`, `sweater`) — keduanya dipertahankan apa adanya.
- **Atribut Tahap Lanjutan:** `material_id` dan `provenance_checked_at` tetap `100% null` (menunggu tahap *material mapping* terkurasi), kategori `hijab` bernilai `0`, dan **18** item `review.json` ASOS masih di luar katalog terpadu hingga aturan bisnisnya diputuskan.

### 7.6 Ringkasan Temuan EDA ([unified_catalog_eda.ipynb](../../data-pipeline/analysis/unified_catalog_eda.ipynb))

Analisis eksploratif *read-only* terhadap **29.097** record di `unified_catalog.json` mencatat poin kunci berikut:

- **Komposisi Material:** **28.974 (99,58%)** memiliki `material_fibers` terstruktur (total **44** jenis serat unik: **56,10%** berserat tunggal / **43,90%** campuran 2–7 serat; `28.812` tepat `100%`, `162` parsial `< 100%`, `0` melebihi `100%`). Serat tersering adalah `polyester` (`62,77%`), `elastane` (`26,31%`), `cotton` (`26,06%`), `viscose` (`12,03%`), dan `acrylic` (`7,60%`). Terdapat perbedaan terminologi pasar UK vs. US (`elastane`/`spandex`, `viscose`/`rayon`, `polyamide`/`nylon`), **121** record bermaterial tanpa `%`, **2** tanpa info material, serta **18 kandidat `elastane >= 50%`** (**17 ASOS + 1 WFC**: 13 ASOS `76%–100%` diduga kuat inversi sumber dan 5 item `50%–60%` [4 ASOS + 1 WFC] — seluruhnya memerlukan pemeriksaan sumber manual).
- **Kesenjangan Taksonomi & Subkategori:** `one_piece` (`40,22%`), `top` (`28,38%`), dan `outer` (`22,49%`) mendominasi katalog; `shoes` hanya `53` (`0,18%`, khusus WFC) dan `hijab` `0`. Ditemukan `213` `subcategory` unik (termasuk **22 pasangan singular/plural**), serta **963 record ASOS** memakai label ukuran (`942`: `petite` 521, `maternity` 277, `curve & plus size` 143, `tall` 1) atau label seksi generik (`21`: `suits & separates` 10, `co-ords` 6, `sportswear` 5) ditambah sejumlah subkategori tepi (`multipack`, `loungewear set`, `men's cargo pants`/`men's pants`, dll.) untuk pemeriksaan manual lanjutan.
- **Kesiapan Rekomendasi:** `product_id`, `source_dataset`, `source_url`, `product_name`, `image_urls`, `category`, dan `colors_raw`/`color_families` (`94,55%`) siap dipakai untuk identifikasi dan filter dasar; `material_fibers`, `subcategory`, `brand`, dan `price_amount` siap digunakan secara terbatas; `fit_type`/`pattern`/`style_tags`/`seasons` membutuhkan kurasi atau ekstraksi tambahan untuk ASOS (`0%`); sedangkan `material_id` (`100% null`), `provenance_checked_at`, dan cakupan `hijab`/`shoes` wajib dilengkapi sebelum menggantikan baseline seed Laravel.

### 7.7 Kurasi Material Taxonomy (Tahap 8)

Tahap ini menyatukan variasi ejaan regional serta alias serat yang terbukti ekuivalen di [mappings.py](../../data-pipeline/mappings.py) dan [extractors.py](../../data-pipeline/extractors.py) tanpa menghilangkan informasi sumber, tanpa menebak label yang belum jelas, dan tanpa mengubah nilai persentase komposisi.

1. **Konsolidasi Label Serat (`44 → 41` Label Unik di `unified_catalog.json`):**
   - **Definisi `CANONICAL_FIBER_TAXONOMY` (`45` nama kanonis; `34` aktif muncul di katalog saat ini):**
     - *Serat tumbuhan alami (8):* `cotton`, `organic cotton`, `recycled cotton`, `waxed cotton`, `linen`, `hemp`, `jute`, `ramie`.
     - *Serat/kulit hewan alami (11):* `wool`, `merino wool`, `mohair`, `alpaca`, `cashmere`, `silk`, `leather`, `suede`, `feather`, `down`, `duck down`.
     - *Selulosa regenerasi / semi-sintetis (6):* `viscose`, `lyocell`, `modal`, `cupro`, `acetate`, `triacetate`.
     - *Polimer sintetis (17):* `polyester`, `recycled polyester`, `polyamide`, `recycled polyamide`, `recycled nylon`, `acrylic`, `modacrylic`, `elastane`, `elastomultiester`, `elastodiene`, `polyurethane`, `polypropylene`, `pbt`, `polyethersulfone`, `pvc`, `latex`, `rubber`.
     - *Metalik & imitasi kulit sintetis (3):* `metallic fibres`, `faux leather`, `faux suede`.
   - **Alias yang Disetujui (`FIBER_ALIAS_MAP`, `0` ko-okurensi intra-record pada seluruh 29.097 produk):**
     - `spandex` (`854`) → **`elastane`** (total `8.478`).
     - `metallised fibres` (`85`) beserta variasi tunggal/US (`metallic fiber/s`, `metallised fiber/s`, `metallized fibre/s`, `metallized fiber/s`) → **`metallic fibres`** (total `230`).
     - `real leather` (`25`) → **`leather`** (total `54`).
     - `vegan leather` (`1` pada teks sumber WFC) → **`faux leather`**.
     - `tencel lyocell` (`12` produk yang menulis `"Tencel lyocell"` secara eksplisit) → **`lyocell`** (`143 → 155`).
     - **Perbaikan bug kritis:** Mengeluarkan `"faux suede": "suede"` dari mapping sehingga `"100% synthetic faux suede"` (`wfc_7819289034891`) kembali menjadi **`faux suede`** terpisah dari kulit hewan `suede`.
2. **Istilah Tetap Dipisahkan & Belum Dapat Dipastikan (`UNCERTAIN_FIBER_TERMS`, `7` istilah pada katalog):**
   - **`rayon` (`244`) tidak digabung ke `viscose`:** Meskipun kerap beririsan secara komersial, istilah US FTC `rayon` bersifat lebih umum dan ditemukan **10 produk** (`9` ASOS + `1` WFC) yang mencantumkan `rayon` dan `viscose` bersama-sama dengan total **100%**.
   - **`nylon` (`1.533`) tidak digabung ke `polyamide`:** Ditemukan **20 produk ASOS** yang mencantumkan `nylon` (`20%`) dan `polyamide` (`19%`) terpisah dalam satu klausa `Main:` hingga berjumlah **100%**.
   - **`tencel` (`10` produk tanpa kata `lyocell`):** Merek dagang Lenzing dapat merujuk ke TENCEL Lyocell maupun TENCEL Modal sehingga hanya frasa eksplisit `Tencel lyocell` yang dipetakan.
   - **Istilah lain (`uncertain_review`):** `thermoplastic polyurethane` (`2`, varian polimer khusus dari `polyurethane`), `fleece` (`3`, istilah konstruksi kain), `other fibres` (`22`), dan `other materials` (`4`).
   - **Dipisahkan permanen berdasarkan sifat/proses kimia:** Varian ber-finishing/sertifikasi (`cotton` vs `organic cotton` vs `recycled cotton` vs `waxed cotton`; `wool` vs `merino wool`), selulosa regenerasi berbeda proses (`viscose`, `lyocell`, `modal`, `cupro`, `acetate`, `triacetate`), serat daur ulang (`recycled polyester`, `recycled polyamide`), imitasi sintetis vs kulit hewan (`faux leather`/`faux suede` vs `leather`/`suede`), serta serat akrilik vs modakrilik.
3. **Provenance, Kebutuhan Ekstensi Schema & Pengujian:**
   - Fungsi `normalize_fiber_name()` dan `resolve_material_fibers_with_provenance()` di [extractors.py](../../data-pipeline/extractors.py) mengembalikan `raw_fiber`, `canonical_fiber`, `percentage`, serta `status` (`canonical`, `mapped_alias`, `uncertain_review`, `unrecognized`) tanpa mutasi sumber maupun pengubahan `18` kandidat `elastane >= 50%`.
   - **Evaluasi kebutuhan perubahan schema:** Schema `22` key saat ini (`validate.py`) masih menyimpan informasi sumber lengkap hanya pada level string `material_composition_raw`, sedangkan elemen `material_fibers` di JSON dibatasi pada `{"fiber", "percentage"}`. Untuk menyimpan `raw_fiber` dan `taxonomy_status` secara eksplisit per serat di JSON terintegrasi tanpa memecah kontrak lama, disarankan ekstensi bertahap di tahap berikutnya (belum diterapkan sekarang).
   - **Hasil pengujian pasca-kurasi:** `24/24 unittest` OK (`Ran 24 tests in 2.525s`), `validate.py --dataset all` (`ASOS`, `WFC`, `UNIFIED` = **29.097**) berstatus **PASSED** (`0` error), dan SHA-256 dataset mentah tidak berubah.

### 7.8 Audit Kualitas Komposisi Material (Tahap 9 — [material_composition_audit.ipynb](../../data-pipeline/analysis/material_composition_audit.ipynb))

1. **Tujuan Audit:** Mengevaluasi akurasi struktur komposisi, kelengkapan persentase, konsistensi penjumlahan, dan keterlacakan sumber pada **29.097** record terintegrasi pasca-kurasi taksonomi Tahap 8 tanpa mengubah data sumber maupun schema.
2. **Jumlah Komposisi yang Diperiksa (Verifikasi Ulang Dataset Terbaru):**
   - **28.974 (99,58%)** memiliki `material_fibers` terstruktur (`27.133` ASOS + `1.841` WFC) dan **28.812 (99,02% katalog; 99,44% dari bermaterial `%`)** menjumlah tepat **`100%`** secara eksak (`Decimal` vs `float`: `0` selisih; `0` nilai `> 100%`; `0` persentase nol/negatif; `0` duplikasi serat intra-produk).
   - **Kelompok Anomali / Tinjauan (`303` produk unik, `0` tumpang tindih):** **162** parsial (`0 < sum < 100%`), **121** teks bermaterial tanpa `%`, **18** `elastane >= 50%` (`spandex >= 50%: 0`), dan **2** tanpa informasi material (`asos_103393646`, `asos_119333474`). Tersisa **28.794 (98,96%)** record `100%` bersih di luar 18 kandidat elastane tinggi.
3. **Temuan per Kategori (A–E):**
   - **A & B. Komposisi Parsial (`162`: `134` ASOS + `28` WFC):** `97` memiliki 1 komponen, `46` (2), `16` (3), `3` (4); selisih dari `100%` median `13%` (ASOS) / `37,5%` (WFC), terbanyak selisih `5%` (`18`), `8%` (`11`), dan `1%` (`10`). Penelusuran forensik membuktikan **137/162 (84,6%)** sebenarnya berjumlah `100%` di segmen sumber, namun terhambat token belum terdaftar di `KNOWN_FIBERS`/`_MODIFIER_PATTERN` (**131 ASOS + 6 WFC**: `lycra elastane` `37` + `lycra` `2`, `flax` `22`, `lurex metallic fibre` `14`, `elastic` `10`, `cellulose acetate` `10`, `polyvinylchloride` `6`, `polybutylene terephthalate` `4`, `polyethylene` `3`, `pu` `2`, singkatan ambigu `span` `1`, serta material keras/tambahan seperti `wood`, `cellulose`, `metal`, `polycarbonate`, `plastic`, `resin`, `bamboo`, `yak`, `recycled elastane`). Khusus WFC (`28`): **6** mengalami korupsi terpotongnya angka sebelum titik desimal di etalase Shopify `description` sementara `metafields.supplier_description` masih utuh `100%` (`wfc_7820120981643`, `wfc_7820144279691`, `wfc_7820178817163`, `wfc_7821978501259`, `wfc_8041042870411`, `wfc_8041049555083`), **5** terpotong frasa seratnya di `description` dibanding `supplier_description` (`wfc_7820137136267`, `wfc_7820141068427`, `wfc_7820147622027`, `wfc_7821994492043`, `wfc_7830696231051`), **6** token belum terdaftar (`2% Lycra`, `50% PU`, `80% Polyethylene`, `40% Span`), **5** total asli `> 100%` (`101%–145%`) terpotong `running_total` parser, **1** duplikasi serat identik sumber (`wfc_8166986350731`: `'65% polyester, 35% polyester'`), dan hanya **5 WFC + 3 ASOS = 8 produk** yang benar-benar tidak lengkap di seluruh sumber asli.
   - **C. Komposisi Tanpa Persentase (`121`: `13` ASOS + `108` WFC):** Terbagi saling-lepas menjadi **27** satu serat dikenali (`Polyester` [14], `Leather` [4], `Cotton` [3], `PU leather` [2], `Suede` [2], `Viscose` [1], `Soft faux leatherMatte finish` [1 ASOS]), **45** beberapa label tanpa `%` (mis. `Polyester, Cotton, Elastane` [17], `Leather, PU leather` [7]), **36** deskripsi konstruksi/non-serat (`Denim` [7], `PU` [6], `Satin` [3], `Plain-woven fabric` [3], `Knit`/`Lace`/`Mesh`/`EVA` + **4 ASOS** berformat `100%` non-serat `Polyvinylchloride`/`Aluminium`/`Metal`), serta **13** tidak cukup/placeholder (`Cotton blend` [9], `See product label/details` [3], `asos_2043096` `Main: 100% TBC.`). Dua item WFC dengan `%` di `description` terkonfirmasi bukan serat baku (`wfc_7820229050507`: `100% Pet`, `wfc_8166979469451`: `100% brocade`).
   - **D. High-Elastane Review (`18`: `17` ASOS + `1` WFC):** Seluruh **18** kandidat wajib verifikasi halaman sumber asli dan terbagi menjadi **5** rasio tidak biasa namun valid secara struktur (`50%–60%`: `asos_119793535`, `asos_120540880`, `asos_120540882`, `asos_120803590`, `wfc_7820169871499`) serta **13 ASOS** indikasi kuat kesalahan input / inversi angka sumber (`76%–100%`, mencakup `3` klaim `100% Elastane` pada *plisse/sequin woven* dan `9` pola `92%–98% Elastane`).
   - **E. Missing Material (`2`: `asos_103393646`, `asos_119333474`):** Cross-check ke `accepted.json` memastikan section `About Me` memang tidak tersedia dan `0` informasi `%`/serat ditemukan pada `Product Details` maupun `Look After Me`.
4. **Masalah yang Belum Terselesaikan:**
   - Kurasi persetujuan token serat tambahan (`lycra`, `flax`, `lurex`, `cellulose acetate`, `polyvinylchloride`, `pbt`, `PU`, `polyethylene`, `yak`, `bamboo`) dengan tetap memisahkan material keras (`aluminium`, `metal`, `wood`, `resin`) dan singkatan ambigu (`span`, `pet`, `TBC`).
   - Pemulihan selektif dari `metafields.supplier_description` pada 11 kasus WFC terkorupsi di `description`, tinjauan sumber manual 18 kandidat `elastane >= 50%`, 5 kasus WFC `> 100%`, 1 kasus duplikat `wfc_8166986350731`, dan 8 sumber tidak lengkap.
5. **Keputusan Teknis:** Audit dijalankan murni *read-only* (**0** imputasi persentase parsial, **0** konversi kualitatif ke `%`, **0** perubahan pada 18 kandidat elastane tinggi, **0** pemulihan spekulatif pada 2 missing material, dan **0** perubahan schema JSON 22 key). Usulan perbaikan `extractors.py` (fallback `supplier_description` saat parsial dengan pencatatan konflik) dan `validate.py` (warning non-fatal `high_elastane_review_count`, `raw_over_100_capped_count`, `raw_duplicate_fiber_count`) dicatat di Bagian F notebook menunggu persetujuan implementasi.
6. **Hasil Pengujian:** Eksekusi fresh-kernel seluruh 8 code cell [material_composition_audit.ipynb](../../data-pipeline/analysis/material_composition_audit.ipynb) (`0` error, 5 visualisasi tertanam), `24/24 unittest OK`, keutuhan SHA-256 seluruh dataset terverifikasi `100%` tidak berubah, dan seluruh tautan relatif `README.md` valid.

### 7.9 Remediasi Data Material Berbasis Bukti (Tahap 10)

Tahap ini menindaklanjuti temuan audit Tahap 9 secara selektif pada [mappings.py](../../data-pipeline/mappings.py), [extractors.py](../../data-pipeline/extractors.py), [validate.py](../../data-pipeline/validate.py), dan [integrate.py](../../data-pipeline/integrate.py) berdasarkan bukti teks sumber, kejelasan semantik tekstil/polimer, uji kolisi intra-produk (`0` collision), serta keterujian otomatis (**tanpa** mengubah raw dataset, **tanpa** menebak persentase, dan **tanpa** mengubah schema 22 key `unified_catalog.json`).

1. **Fase 1 — Klasifikasi Token & Keputusan Implementasi (Uji Global 29.097 Produk):**

   | Kategori Klasifikasi | Token yang Ditinjau | Keputusan & Alasan Berbasis Bukti |
   | :--- | :--- | :--- |
   | **1. Canonical Textile Fiber** | `recycled elastane` (`1` ASOS), `yak` (`1` ASOS), `polyethylene` (`5` ASOS, `1` WFC) | **Ditambahkan ke `CANONICAL_FIBER_TAXONOMY` & `KNOWN_FIBERS`** (parallel serat daur ulang/serat hewan alami/polyolefin ISO 2076; memperbaiki pemilihan `Main: 100% Polyethylene` pada `asos_123128807`). |
   | **2. Alias dari Canonical Fiber (0 Collision)** | `flax → linen` (`22`), `lurex metallic fibre/fibres/fiber/fibers → metallic fibres` (`13`), `cellulose acetate → acetate` (`10`), `polyvinylchloride → pvc` (`10`), `polybutylene terephthalate → pbt` (`4`), `polyacrylic → acrylic` (`2`), `pu → polyurethane` (`3` WFC) | **10 alias ditambahkan ke `FIBER_ALIAS_MAP` & `KNOWN_FIBERS`** setelah memastikan `0` ko-okurensi intra-klausa pada seluruh `29.097` record. |
   | **2b. Alias Merek / Istilah Terblokir Collision** | `lycra elastane` (`37` ASOS), `lycra` (`2` WFC), `elastic` (`12` ASOS) | **Ditolak (`Unresolved`)**: `lycra elastane` berko-okurensi dengan `elastane` pada `asos_121184336` (`75% Polyester, 19% Lycra elastane, 6% Elastane`), dan `elastic` berko-okurensi dengan `elastane` pada `asos_128138941` (`68% Elastic, 32% Elastane`) serta muncul sebagai seksi trim/karet. Tidak pernah digabung otomatis. |
   | **3. Non-Fiber Material** | `wood` (`4` rajutan ASOS, indikasi typo/salah pilih *wool*), `metal` (`5`), `aluminium` (`2`), `iron` (`1`), `copper` (`1`), `glass` (`1`), `plastic` (`2`), `resin` (`2`), `polycarbonate` (`2`) | **Ditolak** dari taksonomi serat tekstil (bukan serat pakaian standar dan berisiko kesalahan label hulu). |
   | **4. Fabric / Construction Descriptor** | `canvas` (`1` ASOS), `brocade` (`1` WFC `100% brocade`) | **Ditolak** karena menyatakan jenis anyaman/konstruksi kain, bukan komposisi serat kimia. |
   | **5. Ambiguous Term** | `cellulose` (`4`), `bamboo` (`1`), `metallised fibre mixed` (`1`), `polyacrylate` (`1`), `span` (`1` WFC `40% Span`), `pet` (`1` WFC `100% Pet`), `textile` (`1`) | **Ditolak (`Ambiguous`)**: mencakup payung generik, merek/proses ganda (*bamboo bast* vs *rayon*), atau singkatan tidak pasti. |
   | **6. Unknown / Placeholder** | `shell` (`1` ASOS `76% Shell, 24% Polyester`), `tbc` (`1` ASOS `Main: 100% TBC.`) | **Ditolak (`Unresolved`)**: salah tempat nama seksi / placeholder *To Be Confirmed*. |

2. **Fase 2 — Evaluasi Pemulihan Selektif 11 Kasus WFC (`supplier_description` vs `description`):**
   - **Dipulihkan dengan Bukti Kuat (`9` record WFC mencapai `100%`):** Melalui batas seksi ramah-desimal (`(?!\.(?!\d))`) pada `PRIMARY_SECTION_RE` (juga mendukung `Self:`), pemisah `/` di `COMPOSITION_CLAUSE_RE`, dan syarat **3-lapis** di `_extract_wfc_material_fields` (hasil `description` parsial `0 < sum < 100`, tidak ada multi-panel `Top:`/`Bottom:`, `supplier_description` bebas duplikasi kanonis, menjumlah tepat `100%`, dan merupakan superset serat `description`):
     - *6 korupsi penghapusan angka sebelum titik desimal:* `wfc_7820120981643` (`10% → 98,5% Polyester, 1,5% Elastane`), `wfc_7820144279691` (`10% → Self: 91,2% Cotton, 8,8% Polyester`), `wfc_7820178817163` (`34% → 73,6% Viscose, 24% Polyester, 2,4% Elastane`), `wfc_7821978501259` (`20% → 94,3% Cotton, 4,9% Polyester, 0,8% Elastane`), `wfc_8041042870411` (`10% → 79,3% Polyester, 20,7% Elastane`), `wfc_8041049555083` (`10% → 79,3% Polyester, 20,7% Elastane`).
     - *3 pemotongan frasa serat:* `wfc_7820137136267` (`74% → 74% Acrylic, 22% Polyester, 4% Elastane`), `wfc_7820141068427` (`70% → 70% Polyamide, 30% Metallic fibres`), `wfc_7830696231051` (`50% → 50% Polyurethane / 50% Polyester`).
     - *(Ditambah `3` WFC yang pulih `100%` langsung dari token Fase 1: `wfc_7820197363851` `80% Polyethylene`, `wfc_7830723231883` `50% PU`, `wfc_7830731587723` `50% PU` — total **12 WFC** dan **63 ASOS** mengalami pembaruan.)*
   - **Tetap Dibiarkan `Unresolved` untuk Pemeriksaan Manual (`2` record Fase 2):**
     - `wfc_7820147622027` (`29%`): `supplier_description` masih menduplikasi komponen `21% Polyester, 11% Polyester` sehingga gagal syarat bebas duplikasi dan hanya menjumlah `89%`.
     - `wfc_7821994492043` (`15%`): `supplier_description` memisahkan dua panel setara (`Top: 85% Recycled Nylon, 15% Spandex` dan `Bottom: 88% Polyester, 12% Spandex`) yang tidak boleh digabung menjadi satu klausa tanpa ekstensi skema.

3. **Fase 3 — Antrean Tinjauan Manual & Penguatan Validasi (`material_review_queue.json` & `validate.py`):**
   - [integrate.py](../../data-pipeline/integrate.py) kini menghasilkan `storage/app/datasets/unified/processed/material_review_queue.json` (**26 produk unik**) untuk verifikasi manual tanpa memodifikasi angka sumber: **18** `elastane >= 50%` (`13` ASOS `76%–100%` indikasi kuat kesalahan input + `5` rasio tidak biasa `50%–60%`), **5** WFC sumber `> 100%` (`wfc_10338384707723`, `wfc_10338390212747`, `wfc_10338403778699`, `wfc_8041123840139`, `wfc_8041131016331`), **2** WFC duplikasi komponen `polyester` (`wfc_8166986350731` `'65% polyester, 35% polyester'` serta `wfc_7820147622027`), dan **1** multi-panel tergabung (`wfc_7821994492043`).
   - [validate.py](../../data-pipeline/validate.py) kini menolak keras duplikasi serat kanonis intra-produk secara struktural pada `validate_unified_record()` dan melaporkan 4 warning semantik baru non-fatal (`high_elastane_review_count=18`, `raw_over_100_capped_count=5`, `raw_duplicate_fiber_count=2`, `unresolved_multi_panel_count=1`).

4. **Perbandingan Sebelum vs. Sesudah Tahap 10 (`29.097` Record Total):**

   | Metrik Katalog Terpadu | Sebelum (Tahap 9) | Sesudah (Tahap 10) | Perubahan |
   | :--- | :---: | :---: | :---: |
   | **Komposisi Tepat `100%` (`exact_100`)** | 28.812 (`99,02%`) | **28.885 (`99,27%`)** | **+73** (`+61` ASOS, `+12` WFC) |
   | **Komposisi Parsial `< 100%` (`partial`)** | 162 (`134` ASOS + `28` WFC) | **90 (`74` ASOS + `16` WFC)** | **-72** (`-60` ASOS, `-12` WFC) |
   | **Bermaterial Teks Tanpa `%` (`raw_only`)** | 121 (`13` ASOS + `108` WFC) | **120 (`12` ASOS + `108` WFC)** | **-1** (`asos_120540861` `100% PVC`) |
   | **Tanpa Informasi Material (`missing`)** | 2 (`2` ASOS + `0` WFC) | **2 (`2` ASOS + `0` WFC)** | **0** |
   | **Kandidat `elastane >= 50%` (Dipertahankan Utuh)** | 18 (`17` ASOS + `1` WFC) | **18 (`17` ASOS + `1` WFC)** | **0** *(100% utuh untuk review)* |
   | **Label Serat Aktif Unik / Duplikasi Kanonis** | 41 / 0 | **45 / 0** | **+4 label / `0` collision** |

5. **Status Verifikasi Tahap 10:** `py_compile` (`0` error), `normalize.py --dataset all` (`27.148 + 1.949`), `integrate.py` (`29.097`, `accounting_balanced: true`), `validate.py --dataset all` (**PASSED**, `0` error struktural), **27/27 `unittest` lulus**, eksekusi fresh-kernel [material_composition_audit.ipynb](../../data-pipeline/analysis/material_composition_audit.ipynb) lulus (`0` error, 5 visualisasi), SHA-256 dataset mentah ASOS & WFC 100% tidak berubah, dan seluruh tautan `README.md` valid.

### 7.10 Fondasi Klasifikasi Material & Dekomposisi Serat (Tahap 12.2 & Audit 12.2.1)

Sebagai langkah awal implementasi Skema V2 tanpa mengubah taksonomi/output V1 maupun dataset terproses (`0` regenerasi data), [mappings.py](../../data-pipeline/mappings.py) menyediakan kontrak klasifikasi dan dekomposisi non-destruktif berbasis bukti penggunaan katalog:
- **`MATERIAL_CLASS_MAP` (`9` kelas untuk seluruh `55` istilah V1 = `48` kanonis + `7` *uncertain*):** memisahkan `fiber` (`34` kanonis + `3` *uncertain* [`nylon`, `rayon`, `tencel`]), `hide` (`leather`, `suede`), `plumage` (`down`, `duck down`, `feather`), `elastomer` (`latex`, `rubber`), `synthetic_material` (`faux leather`, `faux suede`, `polyurethane`, `pvc`), `composite_material` (`metallic fibres`), `fabric_or_construction` (`fleece`), `other_material` (`other fibres`, `other materials`), dan `uncertain` (`polyethylene`, `polyethersulfone`, `thermoplastic polyurethane`).
- **Kontrak ketat `base_fiber` & `NON_FIBER_CANONICAL_MATERIALS` (`12` istilah):** `base_fiber` hanya diisi jika `material_class == "fiber"` dan dasar seratnya terverifikasi kanonis (`26` `exact_base` + `7` `decomposed`); seluruh material non-serat (`decomposition_status="non_fiber"`) dan istilah belum terverifikasi selalu mengembalikan `base_fiber=None`.
- **`FIBER_DECOMPOSITION_MAP` (`7` serat) & pemisahan modifier:** mengganti `finish_or_grade_modifier` menjadi `treatment_modifier` (`waxed cotton` → `"waxed"`) dan `fiber_variant_modifier` (`merino wool` → `"merino"`), mendampingi `sourcing_modifier` (`"recycled"` pada `recycled polyester`, `recycled polyamide`, `recycled cotton`, `recycled elastane`; `"organic"` pada `organic cotton`).
- **`UNCERTAIN_CANONICAL_DECOMPOSITIONS` (`3` istilah kanonis):** menahan `recycled nylon` (`sourcing_modifier="recycled"`, `base_fiber=None`, `decomposition_status="uncertain"` karena dasar `nylon` berstatus `UNCERTAIN_FIBER_TERMS`), serta `polyethylene` dan `polyethersulfone`, tanpa mengubah set `CANONICAL_FIBER_TAXONOMY` V1 maupun menggabung `nylon` ke `polyamide`.
- **Helper `decompose_canonical_fiber()`:** pemetaan eksak, deterministik, bebas *fuzzy matching*, diuji lewat `test_stage12_2_1_*` pada [test_normalizers.py](../../data-pipeline/test_normalizers.py) tanpa menyentuh `extractors.py`, `normalize.py`, maupun `unified_catalog.json`.

### 7.11 Desain Material Sections Schema V2 (Tahap 12.3 — Desain Kontrak, Belum Diimplementasikan)

Tahap ini merancang struktur aditif **Schema V2** (*JSON Schema Draft 2020-12*) untuk menjawab keterbatasan V1 tanpa mengubah kode runtime maupun dataset `29.097` record:

1. **Temuan Audit Keterbatasan V1 (`unified_catalog_v1`):**
   - **Representasi datar satu-klausa (`material_fibers`):** `PRIMARY_SECTION_RE` hanya mengekstrak satu klausa utama (`Main`/`Shell`/`Body`/`Outer`/`Self`/`Fabric 1`/`Upper`); **4.772** record memuat `>= 2` header berpersentase dan **4.434** record memiliki bagian sekunder (`Lining`, `Inner`, `Backing`, `Coating`, `Padding`, `Trim`, `Collar`) yang hilang dari `material_fibers`. Selain itu terdapat **69** header `Shell 1`/`Shell 2` dan **166** record berpola `Coating:` tanpa `Main:`.
   - **Kehilangan konteks sumber & konflik error:** `_parse_material_fibers_with_flags()` memotong komponen setelah akumulasi mencapai `100%` (`5` WFC `>100%` tampak parsial `<=97%`) dan melewati duplikasi kanonis (`2` WFC duplikat poliester), sementara `material_id` dan `provenance_checked_at` masih **29.097/29.097 (100%) `null`**, dan hasil tinjauan manual Tahap 11 (`material_review_queue.json`, `26` produk) bersifat *read-only* dan belum terpersist.
   - **Peta kelas vs konteks produk:** Tahap 12.2.1 memisahkan `9` `material_class` dan melarang `base_fiber` untuk material non-serat, namun penggunaan lokal produk tetap dapat mengonfirmasi atau menurunkan kelas global (misalnya `polyurethane` pada *coating vinyl* vs `Plain-woven fabricMain: 100% Polyurethane`).

2. **Struktur Aditif V2 (`26` Atribut Tingkat Produk = `22` Key V1 + `4` Key V2):**
   - Seluruh **22** key V1 (`UNIFIED_SCHEMA_KEYS`) dipertahankan penuh untuk kompatibilitas mundur, ditambah `schema_version` (`"unified_catalog_v2"`), `material_sections[]`, `material_provenance`, dan `eligibility`.
   - **Struktur `material_sections[]`:** setiap objek menyimpan `section_id`, `section_name`, `section_role` (`primary_shell`, `outer_panel`, `lining`, `insulation`, `coating_or_backing`, `trim_or_detail`, `footwear_part`, `unknown`), `contact_likelihood` konservatif (`likely_direct`, `possible_direct`, `unlikely_direct`, `unknown` — bagian `lining`, `inner`, dan `outer_panel` default ke `possible_direct` kecuali terbukti tertutup penuh oleh lapisan lain atau terbuka langsung), `materials[]`, `unmapped_fragments[]` (menyimpan frasa terblokir seperti `19% Lycra elastane` atau placeholder `100% TBC`), `composition_total`, `composition_completeness` (`complete_100`, `partial_under_100`, `qualitative_only`, `over_100_source_error`, `duplicate_component_source_error`, `missing_or_unparseable`), `verification_status` (`verified_manual`, `unverified_extracted`, `needs_review`, `source_error`, `unverifiable`), dan `provenance` *(field `source_field` dikonsolidasikan di dalam `provenance.source_field` agar tidak duplikatif)*.
   - **Struktur komponen `materials[]`:** menyimpan `canonical_material`, `material_class`, `percentage` (`number | null`), `base_fiber` (`null` jika `material_class != "fiber"` atau `decomposition_status` bernilai `non_fiber`/`uncertain`/`unsupported`), `sourcing_modifier`, `treatment_modifier`, `fiber_variant_modifier`, `taxonomy_status`, `decomposition_status`, `source_text`, dan `provenance` (memuat `raw_label`, `class_resolution`: `global_taxonomy | product_context_confirmed | product_context_downgrade | unresolved`, `class_resolution_note`, serta metadata verifikasi komponen).

3. **Kontrak Provenance (4 Tingkat Epistemik & Anti-Fabrikasi):**
   - Membedakan tegas **(1) Diekstrak dari sumber** (`source_field`, `source_text`, `extraction_method`, `source_url`, `retrieved_at` — `null` jika tidak terekam), **(2) Dinormalisasi pipeline** (`canonical_material`, `taxonomy_status`, `decomposition_status`, `class_resolution`), **(3) Diverifikasi manual** (`verification_method != "unverified"`, `verified_at` ISO-8601 wajib terisi, `verification_evidence` wajib non-kosong), dan **(4) Belum memiliki bukti memadai** (`unverifiable`/`needs_review`, `verified_at = null`).
   - Temuan manual Tahap 11 **hanya** dicatat sebagai referensi *read-only* (`stage11_readonly_audit_reference`) dan **tidak boleh** mengisi `verified_at` maupun menaikkan status menjadi `verified_manual` sebelum proses ratifikasi eksplisit dijalankan.

4. **Pemisahan Eligibility & Kompatibilitas Mundur V1:**
   - **`catalog_eligibility`** (`eligible`, `excluded`, `review_hold`) menentukan visibilitas produk di katalog dan terpisah dari **`material_eligibility`** (6 status saling eksklusif dengan urutan presedensi deterministik: `source_error_blocked` → `requires_schema_support` → `insufficient_material_data` → `quarantined_unresolved` → `valid_unverified` → `verified_eligible`).
   - **Aturan `material_fibers` V1 pada transisi V2:** tetap dipertahankan apabila satu section utama (`primary_shell`) terekstrak bersih tanpa konflik; **wajib dikosongkan (`[]`)** apabila produk memiliki multi-panel tanpa primary tunggal (mis. `wfc_7821994492043`), masih berstatus `requires_schema_support`, atau mengalami `source_error_blocked` (`>100%` / duplikat serat). Consumer V1 memeriksa `material_fibers`, sedangkan consumer V2 memeriksa `schema_version == "unified_catalog_v2"`, `material_sections[]`, dan `eligibility`.

5. **Revisi Hardening Desain Stage 12.3 ([material_schema_v2.schema.json](../../data-pipeline/schemas/material_schema_v2.schema.json), [validate_schema_v2.py](../../data-pipeline/validate_schema_v2.py), [test_schema_v2.py](../../data-pipeline/test_schema_v2.py)):**
   - **Sembilan Syarat Wajib `verified_eligible` (P0):**
     1. Minimal terdapat `1` section material (`minItems: 1`).
     2. Seluruh section relevan berstatus `verification_status == "verified_manual"`.
     3. Tidak ada section berstatus `source_error`, `needs_review`, atau `unverifiable` (maupun `unverified_extracted`).
     4. Tidak ada komponen dengan `taxonomy_status` tidak pasti (`uncertain_review`/`unrecognized`), `decomposition_status` `uncertain`/`unsupported`, atau `material_class == "uncertain"` *(verifikasi persentase manual tidak otomatis memverifikasi klasifikasi material; mis. `recycled nylon` tetap ditolak dari `verified_eligible`)*.
     5. Tidak ada `unmapped_fragments` yang belum diselesaikan pada section.
     6. Seluruh section berstatus `complete_100` (`100%`, tidak `<100%`, tidak `>100%`, tidak duplikat).
     7. `material_provenance.verification_method` wajib menggunakan metode verifikasi yang diizinkan (`manual_source_cross_check`, `physical_garment_label_audit`, `brand_spec_confirmation`).
     8. `verified_at` wajib berisi timestamp kalender ISO-8601 yang valid.
     9. `verification_evidence` wajib berisi referensi bukti nyata yang dapat ditelusuri (menolak string placeholder seperti `"TBD"`/`"N/A"`) serta `formal_verification.verifier_source_id` terisi.
   - **Aturan Pemetaan Section Final (P1 — Konvensi Ekstraksi Pipeline, bukan klaim universal konstruksi pakaian):**

     | Source Label | `section_role` | Aturan | Source Label | `section_role` | Aturan |
     | :--- | :--- | :--- | :--- | :--- | :--- |
     | `Main`, `Body`, `Shell` | `primary_shell` | Bagian utama pakaian | `Padding`, `Insulation` | `insulation` | Material pengisi / insulasi |
     | `Shell 1`, `Shell 2` | `outer_panel` | Panel terpisah *(jangan digabung)* | `Coating`, `Backing` | `coating_or_backing` | Lapisan pelapis / pendukung |
     | `Top`, `Bottom` | `outer_panel` | Panel atas / bawah | `Trim`, `Collar`, `Cuff` | `trim_or_detail` | Detail pakaian |
     | `Lining`, `Sleeve lining`, `Inner` | `lining` | Lapisan dalam | `Upper`, `Sole` | `footwear_part` | Bagian atas / sol alas kaki |

     *Aturan tambahan:* label tidak dikenal wajib masuk `unknown`; `Shell 1` dan `Shell 2` wajib tetap terpisah; persentase lintas-section tidak boleh dijumlahkan menjadi satu total; panel tidak boleh dipilih secara arbitrer sebagai satu-satunya material utama; `Coating` tanpa `Main` tidak boleh otomatis menjadi `primary_shell`; kontak kulit langsung tidak disimpulkan otomatis dari nama section dan `contact_likelihood` tetap konservatif (`likely_direct`, `possible_direct`, `unlikely_direct`, `unknown`).
   - **Pemisahan 3-Lapis Audit vs Review vs Ratifikasi Formal:** memisahkan secara struktural `stage11_readonly_audit_reference` (referensi *read-only* semata), `manual_review_decision` (`confirmed_valid | confirmed_source_error | unresolved | requires_schema_support`, `is_formal_verification: false` — belum menjadi verifikasi formal), dan `formal_verification` (`status: "not_ratified" | "ratified"`, `verifier_source_id`, `is_simulation_fixture`). Fixture simulasi diblokir pada mode validasi produksi (`allow_simulation_fixtures=False`) agar tidak pernah dianggap sebagai bukti verifikasi nyata.
   - **Lokasi & Hasil Validasi:** skema Draft 2020-12 berada di [material_schema_v2.schema.json](../../data-pipeline/schemas/material_schema_v2.schema.json), validator di [validate_schema_v2.py](../../data-pipeline/validate_schema_v2.py), dan suite pengujian desain di [test_schema_v2.py](../../data-pipeline/test_schema_v2.py) (`16` sampel kasus nyata positif lolos dan seluruh cek negatif P0/P1 ditolak dengan pemisahan `schema_errors`, `material_consistency_errors`, `eligibility_errors`, dan `section_mapping_errors`).
   - **Batasan Belum Terselesaikan:** ratifikasi formal terpersist atas temuan Stage 11 (`0` produk `verified_eligible`), resolusi semantik `nylon`/`recycled nylon`/`polyethylene`/`polyethersulfone`/`thermoplastic polyurethane`, dan integrasi ke layanan Laravel belum dikerjakan hingga Stage 12.4B+.

### 7.12 Implementasi Pipeline Material V2 & Audit Kualitas (Tahap 12.4A — [material_v2_parser.py](../../data-pipeline/material_v2_parser.py))

Tahap 12.4A mengimplementasikan parser multi-section deterministik dan menghasilkan artefak terpisah **`storage/app/datasets/unified/processed/result_unified_data_v2.json`** (**29.097** produk) tanpa menimpa `unified_catalog.json` V1 maupun mengubah dataset V1/raw:

1. **Audit Format & Pola Sumber yang Ditangani:**
   - **ASOS (`27.148`):** mendukung header bergabung *CamelCase* (`Plain-woven fabricMain:`, `Matte finishBacking:`, `Soft and stretchyEmbroidery Thread:`), pemisah titik tanpa titik dua (`.Mesh 100%`, `.Embroidery 100%`, `. Lace 100%`), `Shell 1` / `Shell 2` / `Shell 3` terpisah tanpa penggabungan, `Coating` tanpa `Main` dipetakan ke `coating_or_backing`, pemisahan klausa berurut dari header ke header tanpa penjumlahan lintas-section, serta pengabaian kalimat marketing sebelum header pertama.
   - **WFC (`1.949`):** mendukung pemisahan multi-section `metafields.supplier_description` (termasuk `Self`/`Contrast`, `Self`/`Lining`, `Top`/`Bottom`/`Lining`, `Inner (Fleece Lining):`), pemulihan presisi desimal, frasa terpotong (`100% Premium` → `100% cotton`/`linen`, `59% Recycled Polyester`), pembulatan integer storefront (`105% → 100%` pada `wfc_7828317405323`), pelestarian error sumber `>100%`/duplikat, fallback kualitatif `metafields.material` tanpa mengarang `%`, dan isolasi kasus varian warna/multi-komposisi tanpa label ke `requires_schema_support`.
   - **Klasifikasi kontekstual & non-ratifikasi otomatis:** mempertahankan modifier `recycled`, `organic`, `waxed`, `merino`, menurunkan `polyurethane` menjadi `uncertain` pada konteks kain tenun/rajut polos (`asos_116769311`), menyimpan temuan Stage 11 secara *read-only* di `stage11_readonly_audit_reference` + `manual_review_decision`, serta menetapkan `formal_verification.status = "not_ratified"` dan `verified_at = null` pada seluruh record.

2. **Hasil Validasi & Distribusi Audit Kualitas (`29.097` Produk):**
   - **Pemrosesan & Validasi Skema V2:** `29.097 / 29.097` berhasil diproses (`0` gagal), dan **`29.097 / 29.097` (100%) LULUS** `validate_v2_record()` (Draft 2020-12 + 4 kategori konsistensi, eligibility, & section mapping).
   - **Distribusi `material_eligibility`:** `valid_unverified`: **26.938** (`92,58%`), `quarantined_unresolved`: **1.903** (`6,54%`), `insufficient_material_data`: **240** (`0,82%`), `requires_schema_support`: **9** (`0,03%`), `source_error_blocked`: **7** (`0,02%` — tepat `5` WFC `>100%` + `2` WFC duplikat poliester), dan `verified_eligible`: **0** (`0,00%`).
   - **Distribusi `catalog_eligibility`:** `eligible`: **29.090**, `review_hold`: **7**.
   - **Metrik Kualitas Tambahan:** **4.811** produk *multi-section*, **78** produk bernomor `Shell 1/2/3`, **170** produk `Coating` tanpa `Main`, **135** produk memuat `unmapped_fragments`, **1.899** produk memuat material `uncertain`/belum terdekomposisi (terutama `nylon` `1.630` & `rayon` `260`), **2.287** produk memakai label section di luar 19 label kanonis (`unknown`, misalnya `fabric`, `contrast`, `wadding`, `faux fur`), **230** komposisi tidak lengkap (`111` `partial_under_100`, `76` `qualitative_only`, `43` `missing_or_unparseable`), dan **19** produk tanpa `material_sections` (`2` tanpa info material + `8` ASOS tanpa `%` + `9` `requires_schema_support`).

### 7.13 Kurasi & Implementasi 33 Confirmed Section Mappings (Tahap 12.4B.1 & 12.4B.2A)

Tahap 12.4B.1 mengaudit seluruh **63** label section `unknown` pada `2.287` produk (`2.602` section) berbasis konteks material, co-section, deskripsi produk, dan sumber dataset, lalu Tahap 12.4B.2A mengimplementasikan **33** label *Confirmed* yang tidak bergantung konteks sebagai *single source of truth* pada `CANONICAL_SECTION_ROLE_MAP` di [validate_schema_v2.py](../../data-pipeline/validate_schema_v2.py) dan dikonsumsi langsung oleh [material_v2_parser.py](../../data-pipeline/material_v2_parser.py) sambil menjaga `contact_likelihood` tetap invarian:

1. **Daftar 33 Label Confirmed yang Ditambahkan (`STAGE_12_4B_2A_CONFIRMED_SECTION_ROLE_MAP`):**
   - **`insulation` (2):** `wadding` (`115`), `filling` (`44`) — 100% insulasi jaket/mantel (*padded/down/feather fill*).
   - **`lining` (6):** `body lining` (`63`), `lining 1` (`15`), `cup liner` (`9`), `lining 2` (`6`), `gusset liner` (`5`), `hood lining` (`4`) — pelapis dalam spesifik (*artefak batas parser `lining body` pada `2` produk sengaja dibiarkan `unknown` dan tidak dipetakan*).
   - **`primary_shell` (1):** `self` (`21`) — istilah baku WFC (`0` co-occur dengan `main`/`shell`/`body`) untuk bahan utama pakaian.
   - **`trim_or_detail` (14):** `rib` (`88`), `embroidery thread` (`32`), `embroidery` (`24`), `elastic` (`19`), `trim 1` (`13`), `trim 2` (`6`), `belt` (`5`), `frill` (`2`), `ribbon` (`2`), `contrast elements` (`1`), `drawstring` (`1`), `strap` (`1`), `straps` (`1`), `waistband` (`1`).
   - **`outer_panel` (10):** `main 2` (`42`), `sleeve` (`16`), `bodice` (`9`), `sleeves` (`8`), `skirt` (`7`), `main 3` (`4`), `lower part` (`3`), `hood` (`2`), `shell 3` (`1`), `upper part` (`1`) — panel luar sekunder/anatomis (*`main 2/3` & `shell 3` tetap `outer_panel`, bukan `primary_shell`*).

2. **Perbandingan Dataset V2 Sebelum vs. Sesudah (`result_unified_data_v2.json` — `29.097` Produk / `35.102` Section):**

   | Metrik Audit | Sebelum (12.4A) | Sesudah (12.4B.2A) | Perubahan |
   | :--- | :---: | :---: | :---: |
   | **Section `unknown`** | 2.602 | **2.031** | **-571** *(tepat 33 label)* |
   | **Produk Unik dengan `>=1` Section `unknown`** | 2.287 | **1.851** | **-436** |
   | **Section Terpetakan (Non-`unknown`)** | 32.500 | **33.071** | **+571** |
   | **`primary_shell` / `lining` / `insulation`** | 27.559 / 4.010 / 142 | **27.580 / 4.112 / 301** | **+21 / +102 / +159** |
   | **`outer_panel` / `trim_or_detail`** | 141 / 181 | **234 / 377** | **+93 / +196** |
   | **`coating_or_backing` / `footwear_part`** | 460 / 7 | **460 / 7** | **0 / 0** |
   | **Eligibility (`valid_unverified` / `verified_eligible`)** | 26.938 / 0 | **26.938 / 0** | **0 / 0** |
   | **Schema / Consistency / Eligibility / Section Errors** | 0 / 0 / 0 / 0 | **0 / 0 / 0 / 0** | **0** *(29.097/29.097 PASSED)* |

3. **Invariansi, Integritas & Batasan:**
   - **SHA-256 `result_unified_data_v2.json`:** `ba2521c64766a6898198c61f7c310c1088e66f854ac04d6d79b893048e966845` (dataset V1 & raw data 100% tidak berubah).
   - **`0` perubahan** pada `contact_likelihood` (menggunakan `BASE_CANONICAL_SECTION_ROLE_MAP` untuk estimasi kontak sehingga penambahan peran `lining` baru pada 76 produk maupun 571 section terpetakan tidak mengubah kontak kulit), komposisi `materials[]`, `unmapped_fragments`, `provenance`, `verification_status`, maupun `eligibility`.
   - Tepat **6** produk multi-panel baru (`asos_119519074`, `asos_119578600`, `asos_121848376`, `asos_122718363`, `asos_122754280`, `wfc_7820971933835`) kini memiliki `>= 2` `outer_panel` tanpa `primary_shell`, sehingga `material_fibers` legacy dikosongkan (`[]`) sesuai kontrak validator Tahap 12.3 P1.
   - **Pengujian (`test_schema_v2.py` + seluruh suite):** `36/36` `unittest` lulus, termasuk `test_stage12_4b_2a_confirmed_33_mappings_and_invariants`.
   - **Batasan Belum Diimplementasikan:** **22** label *Context-Dependent* (`fabric`, `base fabric`, `contrast`, `outer`, `mesh`, `faux fur`, `back`, `fabric 1/2/3`, `lace`, `face`, `pile`, `pocket`, `facing`, `feather`, `flock`, `flocking`, `slip`, `gusset`, `inside`, `outside`) dan **8** label *Unresolved* (`fabric 1 & 2`, `insert`, `cup`, `other materials`, `lining body`, `bag`, `band`, `pad`) masih berstatus `unknown` untuk ditangani pada Stage 12.4B.2B (resolver kontekstual).

### 7.14 Context-Aware Section Role Resolver (Tahap 12.4B.2B)

Tahap 12.4B.2B mengimplementasikan fungsi tunggal deterministik `resolve_section_role_in_context()` di [validate_schema_v2.py](../../data-pipeline/validate_schema_v2.py) (digunakan seragam oleh [material_v2_parser.py](../../data-pipeline/material_v2_parser.py) dan validator `_check_section_mapping()`) tanpa mengubah `33` mapping statis Stage 12.4B.2A, `contact_likelihood`, `materials[]`, `provenance`, `verification_status`, maupun `eligibility`:

1. **Aturan Kontekstual yang Diterapkan (`10` Label Terbukti Konsisten — `1.485` Section Di-resolve):**
   - **`fabric` (`1.125` / `1.154` section):** `coating_or_backing` (`14`) bila berdampingan dengan `coating`/`face` berbahan PU & konteks faux-leather; `primary_shell` (`1.111`) bila tunggal atau hanya bersama non-primary tanpa `coating`/`face`/`facing` dan tanpa konflik; **tetap `unknown` (`29`)** saat duplikat (`asos_116426666`) atau berkonflik dengan `main`/`shell`/`body`/`fabric 1/2/outer`/`base fabric`.
   - **`base fabric` (`130` / `135`):** `coating_or_backing` (`125`) bila bersama `coating`/`face`/`facing`/`flocking` atau saudara PU (`asos_116083376`); `primary_shell` (`5`) bila tunggal atau hanya bersama `lining`/`body lining` dan non-PU; **tetap `unknown` (`5`)** saat bersama `main`/`body`/`shell`/`lace` non-PU.
   - **`outer` (`82` / `101`):** `primary_shell` (`82`) bila tanpa `primary_shell` statis, `fabric`, `base fabric`, `face`, `facing`, atau `coating`; **tetap `unknown` (`19`)** saat ada section utama lain atau indikasi lapisan `coating`.
   - **`faux fur` (`56` / `97`):** `primary_shell` (`18`) pada mantel borg/faux-fur penuh tanpa shell lain dan tanpa kata trim di judul; `trim_or_detail` (`38`) hanya bila ada shell/coating lain **dan** judul eksplisit menyebut `faux fur trim/collar/cuff/hood` tanpa ambiguitas *aviator / shearling-lined*; **tetap `unknown` (`41`)** bila ambigu.
   - **`back` (`47` / `58`):** `coating_or_backing` (`47`) bila bersama `coating`/`face`/`facing`/`pile`/`base fabric`, saudara PU, atau bermaterial `thermoplastic polyurethane`; **tetap `unknown` (`11`)** untuk panel belakang rajutan/reversible.
   - **`face` (`18` / `33`) & `facing` (`3` / `3`):** `coating_or_backing` (`18` + `3`) hanya bila bermaterial PU/coating bersama `back`/`backing`/`base fabric` (dengan konteks faux-leather untuk `facing`); **tetap `unknown`** (`15` `face` non-PU/konflik).
   - **`fabric 1` (`17` / `44`):** `primary_shell` (`17`) hanya bila tunggal atau hanya bersama `lining` (tanpa `fabric 2`, `primary_shell`, atau PU); **tetap `unknown` (`27`)** saat multi-fabric/konflik.
   - **`lace` (`4` / `41`):** `primary_shell` (`4`) hanya bila satu-satunya bahan utama bersama `lining`/`trim_or_detail` dan judul menyebut `lace` (`asos_111621508`, `asos_116603568`); **tetap `unknown` (`37`)** bila bersama `main`/`mesh`/`base fabric`.
   - **`feather` (`3` / `3`):** `trim_or_detail` (`3`) hanya bila bermaterial `100% polyester`, ada shell pendamping, dan judul eksplisit `faux feather trim` (menolak bulu/down insulasi).

2. **Label yang Sengaja Dibiarkan `unknown` (`12` Context-Dependent + `8` Unresolved = `546` Section pada `494` Produk):**
   - `contrast` (`121`), `mesh` (`99`), `fabric 2` (`55`), `pile` (`23`), `pocket` (`20`), `fabric 3` (`3`), `flock` (`2`), `flocking` (`2`), `slip` (`2`), `gusset` (`1`), `inside` (`1`), `outside` (`1`) — karena bukti terstruktur tidak membedakan ukuran panel vs trim/lining, arah permukaan luar/dalam, atau pakaian terpisah vs pelapis; ditambah `8` label *Unresolved* (`32` section) dan `209` kasus konflik/ambigu dari 10 label beraturan.

3. **Perbandingan Dataset V2 Sebelum vs. Sesudah (`result_unified_data_v2.json` — `29.097` Produk / `35.102` Section):**

   | Metrik Audit | Sebelum (12.4B.2A) | Sesudah (12.4B.2B) | Perubahan |
   | :--- | :---: | :---: | :---: |
   | **Section `unknown`** | 2.031 | **546** | **-1.485** *(reduksi 73,1%)* |
   | **Produk Unik dengan `>=1` Section `unknown`** | 1.851 | **494** | **-1.357** *(reduksi 73,3%)* |
   | **Section Terpetakan (Non-`unknown`)** | 33.071 | **34.556** | **+1.485** |
   | **`primary_shell` / `coating_or_backing` / `trim_or_detail`** | 27.580 / 460 / 377 | **28.817 / 667 / 418** | **+1.237 / +207 / +41** |
   | **`lining` / `insulation` / `outer_panel` / `footwear_part`** | 4.112 / 301 / 234 / 7 | **4.112 / 301 / 234 / 7** | **0 / 0 / 0 / 0** |
   | **Eligibility (`valid_unverified` / `verified_eligible`)** | 26.938 / 0 | **26.938 / 0** | **0 / 0** |
   | **Schema / Consistency / Eligibility / Section Errors** | 0 / 0 / 0 / 0 | **0 / 0 / 0 / 0** | **0** *(29.097/29.097 PASSED)* |

4. **Verifikasi Integritas & Pengujian:**
   - **SHA-256 `result_unified_data_v2.json`:** `57801ffdb5f36e3d06b9bc90ef5997e1ea16459bb15c21448d732fabd035ccfd` *(V1 & seluruh raw dataset 100% tidak berubah)*.
   - **`0` perubahan** pada `contact_likelihood`, `materials[]`, `unmapped_fragments`, `composition_total`, `composition_completeness`, `verification_status`, `provenance`, `eligibility`, maupun atribut V1 (termasuk `material_fibers`).
   - **Pengujian:** `37/37` `unittest` lulus, termasuk `test_stage12_4b_2b_context_aware_resolver_rules_and_invariants` (positive, negative, conflict, order-independence, dan penolakan validator).

### 7.15 Audit Residual Unknown & Micro-Fix Batas Parser `lining body` (Tahap 12.4B.3)

Audit *read-only* terhadap seluruh `546` residual `unknown` (`494` produk unik, `28` label) pasca-Stage 12.4B.2B mengonfirmasi **0** label baru pada Kategori A (*Safe to classify*), **`145`** section (`142` produk unik) pada Kategori B (*Context-dependent but unresolved*), **`332`** section (`323` produk unik) pada Kategori C (*Fundamentally ambiguous*), **`67`** section (`63` produk unik) pada Kategori D (*Insufficient source information / konflik sumber*), serta tepat **`2`** section (`2` produk unik) pada Kategori E (*Potential parser issue*):

1. **Akar Masalah & Perbaikan Micro-Fix ([material_v2_parser.py](../../data-pipeline/material_v2_parser.py)):**
   - Pola `Lining\s+body|` pada `_SECTION_HEADER_NAMES` (dengan `re.IGNORECASE`) menangkap kata prosa `"lining"` sebelum header `"Body:"` pada `asos_109668348` (`"...Faux-fur lining Body: 100% Cotton."`) dan `asos_113116949` (`"...Full, opaque lining Body: 100% Polyester."`), menghasilkan label artifaktual `"lining body"` (`unknown`).
   - Menghapus **hanya** token `Lining\s+body|` dari `_SECTION_HEADER_NAMES` memperbaiki tepat **`2 / 29.097`** produk menjadi `section_name = "body"`, `section_id = "sec_01_body"`, `section_role = "primary_shell"`, serta memulihkan `provenance.source_text` yang benar (`"Body: 100% Cotton"` dan `"Body: 100% Polyester"`), sementara `body` sebagai role dasar Tahap 12.3 turut memperbarui `contact_likelihood` keduanya menjadi `possible_direct` (`outer`) dan `likely_direct` (`one_piece`). Seluruh `29.095` record lainnya memiliki **`0` perubahan**.
2. **Hasil Setelah Micro-Fix & Keputusan Akhir Kurasi Section:**
   - **Section terklasifikasi:** **`34.558 / 35.102` (`98,45%`)**; **residual `unknown`:** **`544` section** pada **`492` produk unik** (`27` label sah B/C/D; Kategori E = `0`, tanpa perlu Stage 12.4B.4).
   - **Distribusi 8 `section_role`:** `primary_shell: 28.819` (`+2`), `lining: 4.112`, `coating_or_backing: 667`, `unknown: 544` (`-2`), `trim_or_detail: 418`, `insulation: 301`, `outer_panel: 234`, `footwear_part: 7`.
   - **Eligibility & Error Validasi:** `valid_unverified: 26.938`, `quarantined_unresolved: 1.903`, `insufficient_material_data: 240`, `requires_schema_support: 9`, `source_error_blocked: 7`, `verified_eligible: 0`; **`29.097/29.097` LULUS** dengan `0` error di seluruh 4 kategori (`schema`, `material_consistency`, `eligibility`, `section_mapping`).
   - **Pengujian & Integritas:** `38/38` `unittest` lulus (termasuk `test_stage12_4b_3_microfix_lining_prose_before_body_header`), SHA-256 `result_unified_data_v2.json` = `a276245065033d6cdef38caf91e74c00789bf2f77be0e0cdfde066714e22952a`, dan seluruh dataset V1 & raw data tetap 100% tidak berubah.

### 7.16 Audit & Pembaruan Taksonomi Material: `nylon`, `rayon`, dan `recycled nylon` (Tahap 12.5 & 12.5A)

Audit material Tahap 12.5 pada seluruh `29.097` produk (`35.102` section, `52.772` komponen material) dan implementasi terfokus Tahap 12.5A pada [mappings.py](../../data-pipeline/mappings.py) memperjelas pemodelan serat yang sebelumnya tertahan sebagai *uncertain*:

1. **Promosi Kanonik & Non-Aliasing ([mappings.py](../../data-pipeline/mappings.py)):**
   - **`nylon`** dipromosikan menjadi entri tersendiri di `CANONICAL_FIBER_TAXONOMY` dan `MATERIAL_CLASS_MAP` (`material_class = "fiber"`, `base_fiber = "nylon"`, `decomposition_status = "exact_base"`). **`nylon` TIDAK dialiaskan ke `polyamide`** karena audit membuktikan tepat `20` section ASOS (misalnya `asos_115703776` `61% Viscose, 20% Nylon, 19% Polyamide` dan `asos_118488462` `50% Nylon, 50% Polyamide`) mencantumkan keduanya secara terpisah menjumlah `100%`.
   - **`recycled nylon`** dipindahkan dari `UNCERTAIN_CANONICAL_DECOMPOSITIONS` ke `FIBER_DECOMPOSITION_MAP` menjadi `base_fiber = "nylon"`, `sourcing_modifier = "recycled"`, `decomposition_status = "decomposed"`.
   - **`rayon`** dipromosikan menjadi entri tersendiri di `CANONICAL_FIBER_TAXONOMY` dan `MATERIAL_CLASS_MAP` (`material_class = "fiber"`, `base_fiber = "rayon"`, `decomposition_status = "exact_base"`). **`rayon` TIDAK dialiaskan ke `viscose`** karena tepat `11` section (`10` ASOS + `wfc_7831301456011`, misalnya `asos_115379061` `55% Rayon, 45% Viscose`) mencantumkan keduanya sebagai komponen terpisah.
   - Ukuran tabel taksonomi di `mappings.py`: `CANONICAL_FIBER_TAXONOMY = 50` (`+2`), `UNCERTAIN_FIBER_TERMS = 5` (`-2`), `FIBER_DECOMPOSITION_MAP = 8` (`+1`), `UNCERTAIN_CANONICAL_DECOMPOSITIONS = 2` (`-1`), `KNOWN_FIBERS = 79` (tetap), `FIBER_ALIAS_MAP = 24` (tetap).
2. **Batasan Kenyamanan Kulit & Istilah Uncertain Tersisa:**
   - Promosi ini hanya menstabilkan identitas serat kanonik; **tidak** otomatis menaikkan ratifikasi formal (`verified_eligible` tetap **`0`**, `formal_verification.status = "not_ratified"`), **tidak** menyamakan profil gesekan/kelembapan/permeabilitas `nylon` vs `polyamide` maupun `rayon` vs `viscose`, dan **tidak** mengklasifikasi ulang `8` kelompok *uncertain* lainnya (`other fibres: 22`, `polyurethane` kontekstual: `14`, bare `tencel: 11`, `other materials: 7`, `polyethylene: 6`, `thermoplastic polyurethane: 5`, `polyethersulfone: 4`, `fleece: 3`).
   - Kasus token merek dagang seperti `100% TENCEL™ Lyocell` (`wfc_7820932120715`, `wfc_7820933169291`) dicatat terpisah untuk **Tahap 12.5B** dan sengaja tidak diubah pada Tahap 12.5A.
3. **Dampak Regenerasi `result_unified_data_v2.json` & Validasi:**
   - **Perubahan komponen tepat sesuai target (`0` *collateral diff*):** hanya **`1.891`** komponen pada **`1.833`** produk unik (`1.630 nylon`, `260 rayon`, `1 recycled nylon`) yang berubah; `0` diff pada seluruh `22` kunci V1, `section_role`, `contact_likelihood`, `percentage`, `source_text`, maupun `material_provenance`.
   - **Distribusi `taxonomy_status` (`52.772` komponen):** `canonical: 49.720 -> 51.610`, `mapped_alias: 1.114 -> 1.114`, `uncertain_review: 1.938 -> 48`.
   - **Distribusi `decomposition_status`:** `exact_base: 49.735 -> 51.625`, `decomposed: 123 -> 124`, `non_fiber: 951 -> 951`, `uncertain: 1.963 -> 72` (`72` section / `72` produk unik).
   - **Transisi verifikasi & kelayakan alami:** `1.832` section berpindah `needs_review -> unverified_extracted` (`2.062 -> 230`), dan `1.805` produk berpindah `quarantined_unresolved -> valid_unverified` (`quarantined_unresolved: 1.903 -> 98`, `valid_unverified: 26.938 -> 28.743`, `verified_eligible: 0`).
   - **Integritas & pengujian:** `39/39` `unittest` lulus (termasuk `test_stage12_5a_nylon_rayon_recycled_nylon_non_collision_and_invariants`), `29.097/29.097` record V2 lulus validasi dengan `0` error di seluruh 4 kategori (`schema`, `material_consistency`, `eligibility`, `section_mapping`), SHA-256 `result_unified_data_v2.json` = `38a994625943ba952121993b31e15765a4cfbb39fafeb6b3e63a6b75ae8fc99b`, dan seluruh dataset V1 & raw data tetap 100% tidak berubah.

### 7.17 Perbaikan Ekstraksi `TENCEL™ Lyocell` & Resolusi Konteks Polyurethane (Tahap 12.5B)

Tahap 12.5B menyelesaikan dua celah terarah yang ditemukan pada audit Tahap 12.5 tanpa menambah alias atau mengubah taksonomi global:

1. **Normalisasi Simbol Merek Dagang `™` / `®` ([mappings.py](../../data-pipeline/mappings.py), [extractors.py](../../data-pipeline/extractors.py), [material_v2_parser.py](../../data-pipeline/material_v2_parser.py)):**
   - Menambahkan helper `normalize_material_lookup_key()` di `mappings.py` (dipakai pada `decompose_canonical_fiber()`, `normalize_fiber_name()`, dan `_parse_qualitative_wfc_section()`) serta memperbarui `FIBER_PAIR_RE` / `_SINGLE_FIBER_ITEM` dengan `_fiber_phrase_regex()` agar simbol opsional `™`/`®` tidak memutus pencocokan frasa sambil tetap menjaga teks sumber asli (`source_text` dan `provenance.raw_label`) tetap utuh.
   - `wfc_7820932120715` dan `wfc_7820933169291` (`100% TENCEL™ Lyocell`) kini terekstrak melalui alias yang sudah ada (`"tencel lyocell" -> "lyocell"`) menjadi `canonical_material = "lyocell"`, `base_fiber = "lyocell"`, `taxonomy_status = "mapped_alias"`, `decomposition_status = "exact_base"`, `verification_status = "unverified_extracted"`, `material_eligibility = "valid_unverified"`.
   - Kasus *bare* `TENCEL™` (`wfc_7820957221003`: `100% TENCEL™`) dan `wfc_7830708191371` (`100% Tencel™`) serta `7` produk `tencel` non-TM tetap `canonical_material = "tencel"`, `base_fiber = null`, `taxonomy_status = "uncertain_review"`, `decomposition_status = "uncertain"`, `material_eligibility = "quarantined_unresolved"` dengan simbol `™` terjaga pada provenance.
2. **Resolusi Konteks Polyurethane Berbasis `section_role` ([material_v2_parser.py](../../data-pipeline/material_v2_parser.py)):**
   - Memperbarui `_resolve_pu_context()` agar menerima `section_role` teresolusi dan mengevaluasi ulang komponen `polyurethane` di `build_v2_record()` tepat setelah `resolve_section_role_in_context()` berjalan (sebelum status verifikasi section dan kelayakan produk dihitung). Section dengan `section_role == "coating_or_backing"` dikonfirmasi sebagai `material_class = "synthetic_material"`, `decomposition_status = "non_fiber"`, `class_resolution = "product_context_confirmed"`.
   - `asos_124544060` (`Face: 100% Polyurethane`, `section_role = "coating_or_backing"`) berpindah dari `product_context_downgrade` (`uncertain`, `quarantined_unresolved`) menjadi `product_context_confirmed` (`synthetic_material`, `non_fiber`, `valid_unverified`). `asos_124213804` turut menyelaraskan provenance section `face` menjadi `product_context_confirmed`.
   - Seluruh **`13`** produk *polyurethane* pada konteks kain tenun/rajut di luar `coating_or_backing` (`asos_115963533`, `asos_116769311`, `asos_117769912`, `asos_119704591`, `asos_119894105`, `asos_120646833`, `asos_121661837`, `asos_122695233`, `asos_123111141`, `asos_123373898`, `asos_124343370`, `asos_125825152`, `asos_125825153`) tetap `uncertain` (`quarantined_unresolved`), demikian pula `thermoplastic polyurethane`, `polyethylene`, `polyethersulfone`, dan kelompok *uncertain* lainnya.
3. **Hasil Regenerasi `result_unified_data_v2.json` & Verifikasi:**
   - Hanya **`6`** produk / **`6`** komponen yang berubah di seluruh `29.097` produk (`3` berubah status & kelayakan: `wfc_7820932120715`, `wfc_7820933169291`, `asos_124544060`; `3` hanya pembaruan *fidelity* provenance: `wfc_7820957221003`, `wfc_7830708191371`, `asos_124213804`); `0` perubahan pada kunci V1 dan `section_role`.
   - `taxonomy_status`: `canonical: 51.610`, `mapped_alias: 1.114 -> 1.116` (`+2`), `uncertain_review: 48 -> 46` (`-2`).
   - `decomposition_status`: `exact_base: 51.625 -> 51.627` (`+2`), `decomposed: 124`, `non_fiber: 951 -> 952` (`+1`), `uncertain: 72 -> 69` (`-3`).
   - `verification_status` & `material_eligibility`: `needs_review: 230 -> 227`, `unverified_extracted: 34.746 -> 34.749`, `quarantined_unresolved: 98 -> 95`, `valid_unverified: 28.743 -> 28.746`, `verified_eligible: 0`.
   - `41/41` `unittest` lulus, `29.097/29.097` record V2 lulus validasi dengan `0` error pada 4 kategori, SHA-256 `result_unified_data_v2.json` = `a806a9a161a3e395848c67e720bec4c8f9dbfaadbf9c4e8252a6e223bbec396c`, dan seluruh dataset V1 & raw tetap 100% tidak berubah.

### 7.18 Kesiapan Pipeline, Stabilisasi Akhir & Kontrak Rekomendasi (Tahap 12.7)

Tahap 12.7 memfinalisasi stabilisasi seluruh pipeline normalisasi data material V2, meratifikasi hasil audit mendalam Stage 12.6, dan menetapkan kontrak keamanan konsumsi data bagi *recommendation engine*:

1. **Ratifikasi Audit Material Uncertain (Hasil Stage 12.6):**
   - Audit 100% (bukan sampel) terhadap seluruh `69` komponen material *uncertain* pada `69` produk unik membuktikan bahwa **tidak ada istilah yang memenuhi syarat promosi kanonik global maupun dekomposisi otomatis**.
   - Seluruh `69` produk dipertahankan berstatus `uncertain` (`quarantined_unresolved`): `other fibres` (22), `polyurethane` tenun/konflik (13), bare `tencel` (9), `other materials` (7), `polyethylene` (6), `thermoplastic polyurethane` (5), `polyethersulfone` (4), `fleece` (3).
   - Produk dengan >1 material *uncertain*: tepat **`0`** (kedelapan kelompok bersifat saling lepas).
2. **Kontrak Keamanan & Filter Kelayakan Rekomendasi:**
   - **`verified_eligible = 0`:** Tidak ada produk berstatus ratifikasi formal (`formal_verification.status = "not_ratified"`, `verified_at = null`). Sistem rekomendasi tidak boleh membuat klaim medis, sertifikasi hipoalergenik, atau jaminan keamanan material tanpa uji laboratorium atau verifikasi fisik bersertifikat.
   - **Pool Kandidat Rekomendasi Aktif (`valid_unverified`):** **`28.746 / 29.097` produk (`98,79%`)**. Seluruh section pada pool ini terbukti `unverified_extracted` dengan total komposisi 100% dan bebas dari residu istilah *uncertain*.
   - **Pool Karantina / Eksklusi Wajib (`351` produk / `1,21%`):**
     - `quarantined_unresolved`: **`95` produk** (`69` material *uncertain*, `24` high elastane / manual review queue Stage 11 yang belum diratifikasi, `2` kasus multi-panel).
     - `insufficient_material_data`: **`240` produk** (`111` parsial <100%, `76` kualitatif saja tanpa persentase, `43` tidak memiliki teks komposisi/unparseable).
     - `requires_schema_support`: **`9` produk** (split material varian warna WFC).
     - `source_error_blocked`: **`7` produk** (kesalahan fatal sumber vendor >100% atau duplikasi komponen).
3. **Kesiapan Atribut untuk *Recommendation Engine*:**
   - **Tersedia & Tepercaya:** `product_id`, `product_name`, `brand`, `price`, `source_url`, `image_urls`, `category`, `subcategory`, `gender`, `material_sections` (termasuk `section_role`, `contact_likelihood`, `percentage`, `canonical_material`, `material_class`, `base_fiber`, `sourcing_modifier`, `treatment_modifier`, `fiber_variant_modifier`), dan `eligibility`.
   - **Distribusi `contact_likelihood` (`35.102` section):** `likely_direct`: 18.734 (`53,37%`), `possible_direct`: 9.803 (`27,93%`), `unlikely_direct`: 3.943 (`11,23%`), `unknown`: 2.622 (`7,47%`).
   - **Belum Tersedia / Batasan Sumber Vendor:** Data ketebalan kain (*GSM / fabric weight*), kerapatan tenunan (*thread count / weave tightness*), elastisitas fisik aktual (*modulus*), serta pengujian klinis sensitivitas kulit tidak disediakan oleh metadata e-commerce dan tidak boleh difabrikasi.
4. **Verifikasi Integritas & Pengujian Permanen:**
   - Seluruh **`41`** unit test lulus.
   - **`29.097 / 29.097`** record V2 lulus validasi skema Draft 2020-12 dengan **`0` error** di seluruh 4 kategori (`schema_errors`, `material_consistency_errors`, `eligibility_errors`, `section_mapping_errors`).
   - SHA-256 `result_unified_data_v2.json` stabil pada `a806a9a161a3e395848c67e720bec4c8f9dbfaadbf9c4e8252a6e223bbec396c`.
   - Seluruh hash SHA-256 raw dataset dan V1 catalog tetap **100% identik**.

### 7.19 Analisis Kebutuhan & Desain Teknis Recommendation Engine (Tahap 13.1 & 13.2)

Bagian ini mendokumentasikan analisis kebutuhan (Tahap 13.1) dan spesifikasi desain teknis *recommendation engine* (Tahap 13.2) sebagai acuan implementasi backend pada Tahap 13.3, dengan tetap mempertahankan seluruh batasan keamanan **Material Schema V2** (`29.097` produk, `35.102` section, `52.772` komponen).

#### 1. Kondisi Implementasi Aktual & Temuan Ketidaksesuaian

Pemeriksaan langsung terhadap kode Laravel dan dataset V2 menemukan kondisi berikut:

1. **Komponen yang Sudah Tersedia & Kontrak Berjalan:**
   - **Requests:** [ComfortProfileRequest.php](../../app/Http/Requests/ComfortProfileRequest.php) (`trigger_preferences`: `heat_sensitive`, `rough_texture`, `friction_sensitive`, `stiff_fabric`, `heavy_fabric`, `other`; `fit_preferences`: `loose`, `regular`, `breathable_cut`, `minimal_seams`), [RecommendationRequest.php](../../app/Http/Requests/RecommendationRequest.php) (`region_code` `exists:regions,adm4_code`; `activity`: `campus_work`, `casual_outdoor`, `indoor_ac`, `light_exercise`, `formal`), dan [FeedbackRequest.php](../../app/Http/Requests/FeedbackRequest.php) (`comfort_status`: `comfortable`, `uncomfortable`, `not_worn`; `reason_tags`: `heat`, `texture`, `friction`, `activity`, `other`).
   - **Weather Service:** [BmkgWeatherService.php](../../app/Services/Weather/BmkgWeatherService.php) menyediakan cache 2 jam (`cached_fresh`), fetch API BMKG (`live`, timeout 5 detik), fallback snapshot lama (`fallback_stale`), serta estimasi default (`unavailable`) dengan `deriveWeatherTag()` (`hot_humid`, `mild`, `cool_windy`, `rainy`).
   - **Services Rekomendasi MVP (Seed 18-Garment):** [OutfitRecommendationService.php](../../app/Services/Recommendation/OutfitRecommendationService.php), [OutfitFilterService.php](../../app/Services/Recommendation/OutfitFilterService.php), [OutfitRankingService.php](../../app/Services/Recommendation/OutfitRankingService.php), [RecommendationExplanationService.php](../../app/Services/Recommendation/RecommendationExplanationService.php), dan [MaterialMatchingService.php](../../app/Services/Material/MaterialMatchingService.php).
2. **Komponen Masih Placeholder / Terbatas pada Seed V0 (18 Pakaian):**
   - Tabel `materials` (`texture`, `weight_class`, `breathability_note`) dan `garments` (`suitable_activities`, `weather_tags`, `fit_type` wajib non-null, single `material_id` FK) dirancang untuk 18 seed manual, belum mendukung struktur multi-section V2 (`material_sections[]`) maupun atribut *eligibility* V2.
   - Seluruh `29.097` produk V2 masih memiliki `material_id = null` (`0%`) dan `provenance_checked_at = null` (`0%`).
3. **Konflik & Ketidaksesuaian yang Ditemukan (Wajib Ditangani di Tahap 13.3):**
   - **Lokasi Service:** `MaterialMatchingService` berada di `app/Services/Material/MaterialMatchingService.php`, bukan `app/Services/Recommendation/`.
   - **Mismatch Nama Kategori (`outer` vs `outerwear`):** Dataset V2 memakai `category = "outer"` (`6.544` total / `6.465` `valid_unverified`), sedangkan `OutfitFilterService` saat ini melakukan query `'outerwear'`.
   - **Mismatch Fallback Berbahaya untuk V2:** `MaterialMatchingService` mengembalikan `is_compatible = true` untuk `insufficient_data`, dan `OutfitFilterService` mengembalikan `$allGarments` jika hasil filter `< 4` — keduanya **tidak boleh** melewati *Eligibility Gate* V2. `OutfitFilterService` juga memakai `Garment::with('material')->get()` yang tidak skalabel untuk `28.746` produk.
   - **Asimetri Metadata V2:** `fit_type` hanya terisi di `5,58%` (`1.603 / 28.746` `valid_unverified`, WFC-only), `pattern` `6,04%`, `style_tags` `6,21%`, `seasons` `6,16%`. Selain itu, catatan pada Subbagian 7.18 sebelumnya sempat menyebut `gender` tersedia di V2, padahal hasil verifikasi 26 key `result_unified_data_v2.json` menunjukkan **atribut `gender` tidak ada** di V2.
4. **Kebutuhan Belum Terimplementasi:**
   - Tabel/indeks katalog V2 di database, `preferred_materials` & `avoided_materials` di `comfort_profiles`, *Eligibility Gate* V2, evaluasi material berbasis `material_sections[]` + `contact_likelihood`, dan batas kandidat kombinasi outfit.

#### 2. Recommendation Engine Contract

- **Prinsip Wajib:** murni *rule-based filtering* dan *deterministic ranking*; tanpa ML/collaborative filtering; tanpa fabrikasi GSM/thread count/hasil lab; tanpa klaim medis/hypoallergenic; tanpa skor persentase kecocokan palsu (`95%`/`98%`); seluruh alasan dapat dilacak ke `section_id`, `base_fiber`, `percentage`, `contact_likelihood`, dan `provenance.source_text`.
- **Input:** `user_profile` (`comfort_profile` + preferensi material/warna/harga/potongan opsional), `region_code` (opsional/wajib pada endpoint rekomendasi), `activity` (`campus_work | casual_outdoor | indoor_ac | light_exercise | formal`), `target_mode` (`outfit` / kategori target).
- **Output:** daftar hingga `N = 3` (atau `K` terkonfigurasi) rekomendasi terurut deterministik, disertai `eligibility_summary`, `verification_notice`, `reasons[]`, `warnings[]`, `missing_data_notices[]`, dan `evidence[]` per produk/section.

#### 3. Eligibility Gate Rules

Gerbang tunggal `EligibilityGate` wajib dieksekusi **sebelum** pencocokan preferensi, perakitan outfit, maupun ranking:

| `material_eligibility` | Jumlah di V2 | Keputusan Gate | Perilaku Sistem |
| :--- | :---: | :--- | :--- |
| `verified_eligible` | `0` | **Lolos (Prioritas Tinggi)** | Tetap didukung penuh untuk masa depan ketika ratifikasi formal tersedia. |
| `valid_unverified` | `28.746` | **Lolos dengan Notice** | Boleh menjadi kandidat, **wajib** menyertakan `verification_notice` bahwa data belum diverifikasi formal (`not_ratified`). |
| `quarantined_unresolved` | `95` | **Hard Exclude** | Ditolak mutlak (berisi 69 material *uncertain* + 24 antrean review/high-elastane + 2 multi-panel). |
| `insufficient_material_data` | `240` | **Hard Exclude** | Ditolak mutlak (parsial `<100%`, kualitatif tanpa `%`, atau kosong). |
| `requires_schema_support` | `9` | **Hard Exclude** | Ditolak mutlak (varian warna terpisah). |
| `source_error_blocked` | `7` | **Hard Exclude** | Ditolak mutlak (kesalahan sumber `>100%` atau duplikasi). |
| *Hilang / Tidak Dikenal* | `—` | **Hard Exclude (Fail-Closed)** | Ditolak secara default jika field `eligibility` atau nilainya tidak dikenal. |

#### 4. Material Matching Rules (`material_sections[]`)

Evaluasi material dilakukan **per section** pada `material_sections[]` (bukan hanya `material_fibers` V1):
- **Kunci pencocokan utama:** `base_fiber` (jika bertipe serat dan terdekomposisi) atau `canonical_material` (untuk non-serat seperti `leather`, `faux leather`, `polyurethane`, `down`, `feather`), serta modifier opsional (`sourcing_modifier`, `treatment_modifier`, `fiber_variant_modifier`).
- **Material *uncertain* (`base_fiber = null` atau `decomposition_status = "uncertain"`):** tidak pernah dipaksakan menjadi material yang dikenal (sudah terblokir oleh *Eligibility Gate* untuk dataset saat ini).
- **Dua sinyal terpisah per produk:**
  1. **Explicit Avoided Match:** apakah ada section yang mengandung material pada `avoided_materials` pengguna?
  2. **Explicit Preferred Match:** berapa proporsi/persentase `preferred_materials` pengguna pada section produk tersebut?

#### 5. Contact Awareness Matrix

Evaluasi risiko kontak kulit menggunakan field `contact_likelihood` yang sudah tervalidasi pada setiap section (tidak menimpa `contact_likelihood` dengan tebakan dari `section_role`):

| `contact_likelihood` | Jumlah Section (`valid_unverified`) | Perlakuan terhadap `avoided_materials` | Perlakuan terhadap `preferred_materials` | Catatan Keamanan |
| :--- | :---: | :--- | :--- | :--- |
| `likely_direct` | `18.563` | **Hard Exclude** | Bobot penuh (`1.0x`) | Kontak kulit langsung sangat mungkin terjadi (misal shell tanpa lining pada `top`/`bottom`/`one_piece`). |
| `possible_direct` | `9.647` | **Hard Exclude** *(konservatif default)* | Bobot sedang (`0.75x`) | Berpotensi menyentuh kulit (misal `lining`, `trim_or_detail`, `outer` tanpa lining). |
| `unknown` | `2.565` | **Hard Exclude** *(fail-safe, jangan disamakan dengan `unlikely_direct`)* | Bobot konservatif (`0.50x`) + warning | Status kontak tidak diketahui (misal `section_role = "unknown"`); wajib diperlakukan konservatif. |
| `unlikely_direct` | `3.910` | **Soft Warning / Penalti** *(kecuali pengguna memilih blokir seluruh lapisan)* | Bobot rendah (`0.25x`) | Lapisan luar ber-lining atau `insulation`; tetap ditampilkan di detail material agar transparan. |

#### 6. User Preference Contract

- **A. Explicit Hard Exclusions:** `avoided_materials` (daftar `base_fiber` / `material_class` yang dilarang pengguna; validasi terhadap daftar kanonik V2, default `[]`), serta opsi `strict_exclude_all_layers` (boolean, default `false` — bila `true`, menolak juga material terhindari pada `unlikely_direct`).
- **B. Soft Preferences:** `preferred_materials` (array string kanonik, default `[]`), `preferred_colors` (`color_families`, default `[]`), `max_price` (`float|null`, default `null`), `fit_preferences` (`loose | regular | breathable_cut | minimal_seams`, default `[]`), `preferred_styles` (`style_tags`, default `[]` — hanya berefek jika atribut tersedia).
- **C. Comfort Preferences (Subjektif, Non-Medis):** `trigger_preferences` (`heat_sensitive`, `rough_texture`, `friction_sensitive`, `stiff_fabric`, `heavy_fabric`, `other`).
  - **Aturan Anti-Asumsi:** `heat_sensitive` **tidak** membuang semua `polyester`; `rough_texture` **tidak** membuang semua `wool`; `friction_sensitive` **tidak** melarang semua sintetis; `cotton` **tidak** diklaim otomatis nyaman. Jika data fisik kain (GSM/tekstur/tenunan) tidak tersedia pada produk V2, engine menampilkan `missing_data_notices` secara jujur dan hanya menerapkan *hard filter* pada `avoided_materials` eksplisit pengguna.
- **Perilaku Preferensi Kosong & Pembaruan:** Jika profil belum ada atau seluruh preferensi kosong (`trigger_preferences`, `fit_preferences`, `preferred_materials`, `avoided_materials` semuanya kosong), endpoint tetap bisa mengembalikan `profile_incomplete` (sesuai kontrak berjalan) atau mode *browse* tanpa personalisasi dengan notice eksplisit. Pengguna dapat menambah, mengubah, atau mengosongkan preferensi kapan saja melalui pembaruan `comfort_profiles` tanpa memengaruhi taksonomi material.

#### 7. Context Matching (Aktivitas & Cuaca BMKG)

- **Aktivitas (`activity`):** `campus_work`, `casual_outdoor`, `indoor_ac`, `light_exercise`, `formal`. Karena V2 tidak memiliki `suitable_activities`, aktivitas berperan sebagai **soft context** untuk menentukan kebutuhan *layering* (misal `indoor_ac` mendorong opsi dengan `outer`, `formal` memprioritaskan `outer`/`one_piece` tanpa membuang kategori lain secara kaku).
- **Cuaca BMKG:** Menggunakan `BmkgWeatherService::getWeatherWithMeta($regionCode)`:
  - Pemetaan `weather_tag`: `rainy` (deskripsi hujan/gerimis/petir), `cool_windy` (`T < 24.0°C` atau `wind_speed >= 22.0`), `hot_humid` (`T >= 30.0°C` atau `T >= 27.5°C && RH >= 75%`), selain itu `mild`.
  - **Cuaca kosong / API gagal / kedaluwarsa (`is_stale = true` atau `source_status = 'unavailable'`):** tidak menggagalkan rekomendasi; `weather_tag` jatuh ke `'mild'` sementara `missing_data_notices` wajib menyatakan bahwa data cuaca riil tidak tersedia/kedaluwarsa.
  - **Pemisahan Hard vs Soft:** Cuaca dan aktivitas bersifat **soft preference** (hanya mendorong struktur outfit seperti penyertaan `outer` pada `cool_windy`/`rainy`/`indoor_ac`), **tidak pernah** mengklaim komposisi serat tertentu pasti sejuk/hangat tanpa data GSM/pengujian fisik.

#### 8. Outfit Assembly Rules

- **Kombinasi yang Didukung:**
  1. `top + bottom`
  2. `top + bottom + outer` *(disarankan saat `weather_tag in {'cool_windy', 'rainy'}` atau `activity === 'indoor_ac'`)*
  3. `one_piece`
  4. `one_piece + outer` *(disarankan saat `weather_tag in {'cool_windy', 'rainy'}` atau `activity === 'indoor_ac'`)*
- **Cakupan & Penanganan Kesenjangan Kategori:**
  - Hanya menggunakan `category in {'top', 'bottom', 'outer', 'one_piece'}` (`28.743 / 28.746` produk `valid_unverified`).
  - Kategori `hijab` (`0` produk) dan `shoes` (`3` produk `valid_unverified`) **tidak** dirakit sebagai slot outfit wajib; sistem menyatakan keterbatasan cakupan secara eksplisit bila pengguna meminta `hijab` atau `shoes`.
  - Produk tanpa kategori yang valid ditolak oleh gerbang kategori.
- **Anti-Duplikasi & Batas Kombinatorial:**
  - Guard eksplisit memastikan setiap `product_id` dalam satu outfit unik (`count(unique(product_ids)) === count(garments)`).
  - Sebelum perakitan outfit, setiap pool kategori (`top`, `bottom`, `outer`, `one_piece`) diranking/disaring hingga batas `M = 15` kandidat terbaik per kategori (`<= 15 × 15 = 225` kombinasi `top_bottom` dan `15` `one_piece`, jauh dari ledakan kombinatorial jutaan pasang).
  - Jika salah satu pool wajib kosong setelah filter ketat (misal `top` atau `bottom` habis dan `one_piece` juga habis), kembalikan status `empty` dengan `limiting_factors` dan saran melonggarkan filter (bukan membypass `EligibilityGate` atau `avoided_materials`).

#### 9. Deterministic Ranking Algorithm

Seluruh bobot numerik awal di bawah ini adalah **parameter heuristik desain awal** (bukan hasil penelitian empiris dan harus dievaluasi pada Tahap 13.4/14). Skor internal **tidak pernah** ditampilkan sebagai persentase kenyamanan ke pengguna.

| Faktor | Jenis | Sumber Data | Kondisi Penerapan | Pengaruh Ranking (Heuristik Awal) |
| :--- | :--- | :--- | :--- | :--- |
| **Eligibility Gate** | Hard Gate | `eligibility.material_eligibility` | Wajib sebelum ranking | Lolos hanya `verified_eligible` / `valid_unverified` (`verified_eligible` mendapat prioritas tier `+1000` jika kelak tersedia). |
| **Explicit Avoided Material** | Hard / Soft | `avoided_materials` vs `material_sections[]` | Ada kecocokan di section | Hard exclude jika `contact_likelihood` $\in$ `{likely_direct, possible_direct, unknown}`; penalti `-10` jika hanya di `unlikely_direct`. |
| **Material Preference Match** | Scoring | `preferred_materials` vs `base_fiber`/`canonical_material` | `preferred_materials` tidak kosong | $\sum_m (\text{pct}_m / 100) \times w_{\text{contact}} \times 20$, dirata-ratakan/dinormalisasi per item agar produk multi-section tidak mendapat bonus ganda. |
| **Contact Clarity** | Scoring + Notice | `section.contact_likelihood` | Selalu | Penalti kecil `-2` jika ada section utama dengan `contact_likelihood = "unknown"` agar produk yang kejelasan kontaknya lengkap diprioritaskan. |
| **Activity & Weather Context** | Soft Context | `category`, `activity`, `weather_tag` | Konteks membutuhkan layering | `+5` untuk kombinasi ber-`outer` saat `cool_windy`/`rainy`/`indoor_ac` (atau tanpa `outer` saat `hot_humid`). |
| **Color Preference** | Soft Scoring | `color_families` | `preferred_colors` tidak kosong | `+3` jika `color_families` beririsan dengan preferensi pengguna. |
| **Price Preference** | Soft Filter/Score | `price_amount` | `max_price` diisi | `+3` jika `price_amount <= max_price`; di atas `max_price` diberi penalti `-5` (atau disaring jika user memilih filter harga ketat). |
| **Fit Preference** | Optional Bonus | `fit_type` (WFC-only) | `fit_type !== null` & cocok `fit_preferences` | `+2` jika cocok; `0` (netral, tidak dihukum) bila `fit_type === null` (ASOS). |
| **Sifat Fisik Kain (GSM/Texture)** | **Tidak Digunakan** | Tidak tersedia di V2 | — | **Dilarang** diberi skor pada produk V2; hanya menghasilkan `missing_data_notices`. |

**Normalisasi & Tie-Breaker:** Skor material per produk dihitung sebagai **rata-rata tertimbang kontribusi persentase dalam section yang relevan**, lalu skor outfit adalah rata-rata skor produk penyusunnya (sehingga produk 4-section tidak menang hanya karena memiliki lebih banyak entri array). Urutan akhir mutlak deterministik: `internal_score DESC`, lalu `sort_key ASC` (gabungan `product_id` terurut leksikografis).

#### 10. Recommendation Explanation Contract

Setiap item rekomendasi wajib menghasilkan objek penjelasan terstruktur tanpa klaim medis dan tanpa mengarang alasan:

```json
{
  "headline": "Memenuhi preferensi material yang kamu pilih",
  "reasons": [
    "Bagian utama (primary_shell, kontak langsung: likely_direct) menggunakan 100% cotton."
  ],
  "warnings": [
    "Data bobot kain (GSM) dan tekstur permukaan belum tersedia pada katalog sumber."
  ],
  "missing_data_notices": [
    "Atribut potongan (fit_type) tidak tersedia untuk produk ini.",
    "Data prakiraan cuaca BMKG sedang tidak tersedia; konteks menggunakan default mild."
  ],
  "verification_notice": {
    "status": "valid_unverified",
    "formal_verification": "not_ratified",
    "message": "Komposisi diekstrak otomatis dari sumber vendor dan belum diverifikasi secara formal/laboratorium."
  },
  "evidence": [
    {
      "product_id": "asos_123456",
      "section_id": "sec_01_main",
      "section_role": "primary_shell",
      "contact_likelihood": "likely_direct",
      "canonical_material": "cotton",
      "base_fiber": "cotton",
      "percentage": 100,
      "source_text": "100% Cotton"
    }
  ]
}
```

#### 11. Feedback Contract

- Mempertahankan enum [FeedbackRequest.php](../../app/Http/Requests/FeedbackRequest.php): `comfort_status` $\in$ `{comfortable, uncomfortable, not_worn}` dan `reason_tags` $\subseteq$ `{heat, texture, friction, activity, other}`.
- **Penggunaan:**
  1. **Evaluasi Aturan:** Mengukur rasio `comfortable` vs `uncomfortable` per kombinasi aturan/konteks.
  2. **Analisis Alasan Penolakan:** Agregasi `reason_tags` untuk mengidentifikasi pola ketidaknyamanan (misalnya dominan `heat` atau `friction`).
  3. **Personalisasi Eksplisit (Opt-in):** Jika pengguna memberi `uncomfortable` dan menyetujui saran UI, sistem dapat menawarkan penambahan serat dominan (`base_fiber` pada section `likely_direct`) ke `avoided_materials` profil pengguna.
- **Larangan:** Satu atau beberapa feedback **tidak pernah** mengubah `mappings.py`, taksonomi V2, atau diklaim sebagai bukti ilmiah karakteristik material.

#### 12. Data Flow & Arsitektur Backend

1. **Alur Eksekusi Request:**
   `User Input` $\rightarrow$ `Profile & Preference Validation` $\rightarrow$ `Weather Context (BmkgWeatherService)` $\rightarrow$ `Catalog Eligibility Gate (DB query terindeks)` $\rightarrow$ `Material Matching` $\rightarrow$ `Contact Awareness` $\rightarrow$ `Context Matching` $\rightarrow$ `Outfit Assembly (top-M per kategori)` $\rightarrow$ `Deterministic Ranking` $\rightarrow$ `Explanation Generation` $\rightarrow$ `Recommendation Response` $\rightarrow$ `User Feedback`.
2. **Pemetaan Tanggung Jawab Service Laravel (Tanpa Over-Engineering):**
   - `BmkgWeatherService`: Fetch/cache/fallback cuaca BMKG + `weather_tag` + flag `is_stale`.
   - `MaterialMatchingService` (`app/Services/Material/`): Evaluasi section V2 (`avoided_materials`, `preferred_materials`, `contact_likelihood`, `evidence[]`, `missing_data_notices[]`).
   - `OutfitFilterService`: Menjalankan *Eligibility Gate* via query DB terindeks, mengambil top-`M` kandidat per kategori, dan merakit kombinasi tanpa duplikasi.
   - `OutfitRankingService`: Menghitung skor heuristik ternormalisasi dan mengurutkan secara deterministik (`internal_score DESC`, `sort_key ASC`).
   - `RecommendationExplanationService`: Menyusun `headline`, `reasons`, `warnings`, `missing_data_notices`, `verification_notice`, dan `evidence`.
   - `OutfitRecommendationService`: Orkestrator alur end-to-end.
3. **Strategi Impor & Sinkronisasi Dataset V2 (Pra-Implementasi Migrasi Tahap 13.3):**
   - **Tidak membaca JSON `171 MB` per HTTP request:** Dataset `result_unified_data_v2.json` diimpor secara *batch/CLI* (Artisan command / Seeder) ke database relasional.
   - **Pencegahan Produk Non-Eligible:** Impor menyimpan kolom `material_eligibility` (terindeks) serta tabel/kolom terindeks `product_id`, `category`, `section_role`, `contact_likelihood`, `base_fiber`, `percentage`, `price_amount`, `color_families`. Seluruh query aktif `OutfitFilterService` wajib memakai `WHERE material_eligibility IN ('verified_eligible', 'valid_unverified')`. Produk non-eligible tidak pernah masuk query rekomendasi aktif (baik diabaikan saat impor atau disaring keras di level repository/scope).

#### 13. Test Matrix (Acuan Pengujian Tahap 13.3)

| ID | Skenario Uji | Input & Kondisi | Expected Result | Alasan Pengujian |
| :--- | :--- | :--- | :--- | :--- |
| `REC-01` | Produk `valid_unverified` vs `verified_eligible` | 1 produk `verified_eligible`, 1 `valid_unverified` | Keduanya lolos Gate; `verified_eligible` prioritas atas; `valid_unverified` membawa `verification_notice` | Memastikan `verified_eligible` didukung & `valid_unverified` tidak tampil sebagai terverifikasi |
| `REC-02` | Hard exclude 4 status non-eligible + status tidak dikenal | Produk `quarantined_unresolved`, `insufficient_material_data`, `requires_schema_support`, `source_error_blocked`, dan `"unknown_status"` | Seluruhnya ditolak Gate (`0` lolos), bahkan jika fallback pool kecil | Menjamin zero leakage material korup/uncertain |
| `REC-03` | Material disukai & dihindari pada section `likely_direct` | `preferred=['cotton']`, `avoided=['wool']`, `Main (likely_direct): 80% Cotton, 20% Wool` | Produk ditolak (hard exclude) karena `wool` ada di `likely_direct` | Memastikan *avoid* mengalahkan *preferred* |
| `REC-04` | Material dihindari hanya di section `unlikely_direct` | `avoided=['polyester']`, `Shell (unlikely_direct): 100% Polyester`, `Lining (possible_direct): 100% Viscose`, `strict=false` | Produk tidak di-hard-exclude, tetapi mendapat penalti skor & `warnings[]` | Menguji pemisahan `likely_direct` vs `unlikely_direct` |
| `REC-05` | `contact_likelihood = unknown` & `section_role = unknown` | `avoided=['nylon']`, section `unknown` dengan `contact_likelihood='unknown'` mengandung `nylon` | Produk ditolak (hard exclude), **tidak** disamakan dengan `unlikely_direct` | Menjamin prinsip fail-safe untuk kontak tidak diketahui |
| `REC-06` | Komposisi tidak lengkap & material `uncertain` | Produk parsial `70%` atau mengandung `other fibres` | Tertolak di Eligibility Gate (`insufficient_material_data` / `quarantined_unresolved`) | Mencegah material tidak lengkap masuk engine |
| `REC-07` | Preferensi pengguna kosong | `preferred=[]`, `avoided=[]`, `triggers=[]`, `fits=[]` | Jika mode *profile required*: `profile_incomplete`; jika mode default: tidak ada crash, skor material netral `0` | Menjamin stabilitas saat profil minimal/kosong |
| `REC-08` | Cuaca kosong / API BMKG gagal / `is_stale=true` | `region_code` valid tetapi BMKG timeout & DB kosong | `weather_tag='mild'`, rekomendasi tetap jalan, `missing_data_notices` mencatat cuaca tidak tersedia | Ketahanan layanan terhadap gangguan eksternal BMKG |
| `REC-09` | `fit_type = null` (ASOS) | `fit_preferences=['loose']`, produk ASOS `fit_type=null` | Tidak dihukum/dibuang, hanya ada notice `fit_type` tidak tersedia | Mencegah 93%+ produk ASOS tersisih |
| `REC-10` | Kategori hilang / `hijab` / `shoes` | Produk `category=null` atau user minta `hijab` | Produk tanpa kategori ditolak; permintaan `hijab` mengembalikan status `empty` dengan pesan keterbatasan katalog | Kejujuran cakupan katalog V2 |
| `REC-11` | Kombinasi tidak lengkap & anti-duplikasi outfit | Pool `bottom` kosong; atau `top` & `outer` kebetulan ID sama | Jika `bottom` kosong & `one_piece` ada -> kembalikan `one_piece`; 1 outfit dilarang memuat `product_id` ganda | Integritas perakitan kombinasi outfit |
| `REC-12` | Tie-breaker deterministik | Dua kandidat memiliki `internal_score` persis sama | Urutan selalu stabil berdasarkan `sort_key ASC` (`product_id`) lintas pemanggilan berulang | Reprodusibilitas hasil |
| `REC-13` | Explanation tanpa fabrikasi | Produk `valid_unverified`, `fit_type=null`, tanpa data GSM | `reasons` hanya mengutip `base_fiber`/`percentage`/`section_role` nyata; `missing_data_notices` mencantumkan atribut kosong | Kepatuhan anti-halusinasi & anti-klaim medis |
| `REC-14` | Feedback kosong atau tidak valid | `comfort_status='invalid'` atau `reason_tags` di luar enum | Ditolak validasi `FeedbackRequest` (`422`); feedback valid tidak mengubah taksonomi V2 | Integritas kontrak feedback |

#### 14. Risiko & Keterbatasan Desain

- Ketergantungan pada label vendor (`valid_unverified`) berisiko menyisakan kesalahan upstream yang tidak terlihat di sintaksis.
- Tidak adanya data fisik kain (GSM, tenunan, ketebalan) membatasi ketajaman perbedaan kenyamanan termal antar-produk berserat sama.
- Asimetri metadata WFC vs ASOS (`fit_type`, `seasons`, `style_tags`) membuat personalisasi non-material hanya aktif pada ~6% katalog.
- Belum adanya dukungan kategori `hijab` (`0`) dan sangat minimnya `shoes` (`3` `valid_unverified`).

#### 15. Keputusan Desain yang Membutuhkan Persetujuan Sebelum Tahap 13.3

1. **Skema Tabel Katalog V2 di Laravel:** Apakah `garments` & `materials` lama diperluas dengan tabel anak (`garment_material_sections` + `garment_material_components`), atau dibuat tabel V2 terpisah agar 18 seed test MVP lama tetap berjalan tanpa regresi?
2. **Perilaku Profil Kosong:** Apakah pengguna tanpa `trigger_preferences` & `fit_preferences` tetap diblokir dengan status `profile_incomplete` (perilaku `OutfitRecommendationService` saat ini), atau diizinkan menerima rekomendasi default jika sudah mengisi `preferred_materials`/`avoided_materials`?
3. **Nilai `M` (Batas Kandidat per Kategori) & Bobot Heuristik:** Persetujuan atas batas `M = 15` item per kategori sebelum kombinasi outfit dan bobot heuristik awal di Tabel Bagian 9 untuk evaluasi Tahap 13.4.

### 7.20 Implementasi Backend Recommendation Engine V2 (Tahap 13.3)

Berdasarkan keputusan desain Tahap 13.2 yang disetujui, implementasi backend *recommendation engine* V2 telah dibangun secara terpisah dari tabel V0 (`garments` & `materials` lama tetap dipertahankan utuh untuk 18 seed MVP):

1. **Verifikasi Statistik `contact_likelihood` (Klarifikasi Selisih 64 vs 417):**
   - Audit ulang langsung terhadap `result_unified_data_v2.json` mengonfirmasi tidak ada selisih tak terjelaskan: total seluruh `29.097` produk memiliki **`35.102`** section (`likely_direct: 18.734`, `possible_direct: 9.803`, `unlikely_direct: 3.943`, `unknown: 2.622`), subset `valid_unverified` (`28.746` produk) memiliki **`34.685`** section (`likely_direct: 18.563`, `possible_direct: 9.647`, `unlikely_direct: 3.910`, `unknown: 2.565`), dan `351` produk non-valid menyumbang **`417`** section (`171 + 156 + 33 + 57 = 417`, tepat `34.685 + 417 = 35.102`).
2. **Skema Database Terpisah & Importer CLI:**
   - Migrasi [2026_11_24_000001_create_v2_catalog_tables.php](../../database/migrations/2026_11_24_000001_create_v2_catalog_tables.php) menambahkan `v2_products` $\rightarrow$ `v2_material_sections` $\rightarrow$ `v2_material_components` beserta indeks pada `category`, `price_amount`, `material_eligibility`, `section_role`, `contact_likelihood`, dan `base_fiber`.
   - Migrasi [2026_11_24_000002_add_v2_preferences_to_comfort_profiles_table.php](../../database/migrations/2026_11_24_000002_add_v2_preferences_to_comfort_profiles_table.php) memperluas `comfort_profiles` dengan `preferred_materials`, `avoided_materials`, `preferred_colors`, `max_price`, `strict_price_filter`, dan `strict_exclude_all_layers`.
   - Command [ImportV2CatalogCommand.php](../../app/Console/Commands/ImportV2CatalogCommand.php) (`php artisan catalog:import-v2`) mengimpor `result_unified_data_v2.json` secara idempoten ke DB tanpa membaca file 171 MB per HTTP request.
3. **Konfigurasi, Gate, Material Matcher & Service V2:**
   - [recommendation.php](../../config/recommendation.php): Mengatur `candidate_limit_per_category` (`M = 15`, dapat diubah via env `RECOMMENDATION_CANDIDATE_LIMIT`) serta bobot heuristik eksperimental.
   - [V2EligibilityGate.php](../../app/Services/Recommendation/V2/V2EligibilityGate.php): Gerbang *fail-closed* yang mendukung `verified_eligible` (hanya jika `formal_verification_status = 'ratified'`) dan `valid_unverified` (dengan `verification_notice` belum terverifikasi formal), serta menolak seluruh 4 status non-eligible dan status tak dikenal.
   - [V2MaterialMatcher.php](../../app/Services/Recommendation/V2/V2MaterialMatcher.php): Evaluasi per `material_sections[]` dengan matriks `contact_likelihood` (`likely_direct`, `possible_direct`, dan `unknown` *hard exclude* untuk `avoided_materials`; `unlikely_direct` soft warning/penalti kecuali `strict_exclude_all_layers = true`) dan skor ternormalisasi per section.
   - [V2RecommendationService.php](../../app/Services/Recommendation/V2/V2RecommendationService.php) & endpoint `POST /planner/v2/recommendations` ([OutfitRecommendationController.php](../../app/Http/Controllers/OutfitRecommendationController.php)): Mendukung mode `personalized` dan `browse` (tanpa melewati Eligibility Gate), membedakan `weather_source_type` (`actual` vs `fallback_mild`), memisahkan `strict_price_filter` vs soft price, menerapkan *Eligibility Gate* + *hard exclusion* sebelum seleksi top-`M`, merakit outfit tanpa duplikasi, dan menghasilkan `evidence[]` terlacak tanpa klaim medis maupun skor persentase kenyamanan.
4. **Pengujian Regresi ([V2RecommendationEngineTest.php](../../tests/Feature/V2RecommendationEngineTest.php)):**
   - Menguji seluruh kontrak Tahap 13.2/13.3 serta mempertahankan 13 test kompatibilitas V0 pada [SkinAwareBackendTest.php](../../tests/Feature/SkinAwareBackendTest.php) dan `41/41` unit test Python.

### Stage 13.4A — Eligibility & Data Integrity Evaluation

Evaluasi baseline terhadap implementasi *Eligibility Gate* dan integritas data V2 (Tahap 13.3) dilakukan tanpa mengubah kode produksi, bobot ranking, skema database, maupun dataset V1/V2.

1. **Scope dan Batasan Evaluasi:**
   - **Cakupan:** [V2EligibilityGate.php](../../app/Services/Recommendation/V2/V2EligibilityGate.php), [V2MaterialMatcher.php](../../app/Services/Recommendation/V2/V2MaterialMatcher.php), [V2RecommendationService.php](../../app/Services/Recommendation/V2/V2RecommendationService.php), [V2Product.php](../../app/Models/V2Product.php), [ImportV2CatalogCommand.php](../../app/Console/Commands/ImportV2CatalogCommand.php), dan migrasi [2026_11_24_000001_create_v2_catalog_tables.php](../../database/migrations/2026_11_24_000001_create_v2_catalog_tables.php).
   - **Batasan:** Menggunakan fixture simulasi eksplisit pada SQLite `:memory:` ([V2EligibilityEvaluationTest.php](../../tests/Feature/V2EligibilityEvaluationTest.php)) serta impor sampel `--limit=20`; tidak dilakukan modifikasi kode produksi atau dataset.
2. **Implementasi Aktual yang Diperiksa:**
   - **Verified by automated test:** `V2EligibilityGate::evaluate()`, `V2Product::scopeEligible()`, `V2MaterialMatcher::evaluate()`, `V2RecommendationService::getRecommendations()` (mode `browse` & `personalized`, batas `M`, *anti-leakage*), serta `ImportV2CatalogCommand` pada batch duplikat dan multi-section dengan modifier.
   - **Verified by static code inspection:** `ImportV2CatalogCommand` membaca JSON via `file_get_contents()` + `json_decode()`, `v2_products.material_eligibility` bertipe `NOT NULL` pada skema DB, dan `V2RecommendationService` memuat `V2Product::eligible()->with('sections.components')->whereIn('category', ...)->get()`.
   - **Not verified:** Impor penuh seluruh `29.097` record ke database produksi/staging dan benchmark latensi query penuh pada `28.746` produk aktif belum dieksekusi.
3. **Tabel Hasil Skenario E01–E18:**

| ID | Skenario | Expected Result | Status | Bukti / Catatan |
| :---: | :--- | :--- | :---: | :--- |
| `E01` | `verified_eligible` product | Included | **PASS** | `V2EligibilityEvaluationTest::test_e01_to_e08_eligibility_gate_status_matrix` (*ratified* lolos; *not_ratified* ditolak) |
| `E02` | `valid_unverified` product | Included with unverified notice | **PASS** | Membawa `verification_notice` (`status: 'valid_unverified'`, `formal_verification: 'not_ratified'`) |
| `E03` | `quarantined_unresolved` product | Excluded | **PASS** | Ditolak oleh `scopeEligible()` dan `V2EligibilityGate` |
| `E04` | `insufficient_material_data` product | Excluded | **PASS** | Ditolak oleh `scopeEligible()` dan `V2EligibilityGate` |
| `E05` | `requires_schema_support` product | Excluded | **PASS** | Ditolak oleh `scopeEligible()` dan `V2EligibilityGate` |
| `E06` | `source_error_blocked` product | Excluded | **PASS** | Ditolak oleh `scopeEligible()` dan `V2EligibilityGate` |
| `E07` | Unknown eligibility status | Excluded | **PASS** | Fail-closed pada status `'totally_unknown_status'` |
| `E08` | Null eligibility status | Excluded | **PASS** | Ditolak di `V2EligibilityGate` (`new V2Product` null) + `NOT NULL` di DB *(static inspection)* |
| `E09` | Mixed eligible and ineligible candidates | Only eligible returned | **PASS** | `test_e09_to_e12_no_leakage_across_browse_personalized_and_below_m` |
| `E10` | Browse mode with ineligible products | Ineligible excluded | **PASS** | Mode `browse` hanya mengembalikan `elig_verified` & `elig_unverified` |
| `E11` | Personalized mode with ineligible products | Ineligible excluded | **PASS** | Mode `personalized` hanya mengembalikan kandidat eligible |
| `E12` | Candidate count below configured M | No unsafe fallback | **PASS** | Hanya `2` kandidat kembali saat `M=15` meski ada `5` produk non-eligible |
| `E13` | Product with uncertain material | No unsupported match | **PASS** | `V2MaterialMatcher` menandai `hard_excluded = true` & `material_score = 0.0` |
| `E14` | Product with multiple material sections | Section boundaries preserved | **PASS** | `test_e14_e16_e17_import_integrity...` memverifikasi 2 section terpisah utuh |
| `E15` | Product with missing material data | No fabricated match | **PASS** | `sections` kosong menghasilkan `material_score = 0.0`, `reasons = []`, ditolak Gate |
| `E16` | Product with material modifiers | Modifiers preserved | **PASS** | `sourcing_modifier='recycled'`, `treatment_modifier='waxed'`, `fiber_variant_modifier='merino'` utuh |
| `E17` | Duplicate product ID during import | Handled per importer behavior | **PASS** | `updateOrCreate` menjaga tepat 1 baris per `product_id` (last-write-wins) |
| `E18` | Null or missing optional attributes | No crash or fabricated values | **PASS** | `test_e18_null_and_missing_optional_attributes_safe` (`brand`/`price` tetap `null`) |

4. **Bukti Hasil Pengujian:**
   - Perintah: `APP_KEY="base64:..." php artisan test --filter="V2EligibilityEvaluationTest|V2RecommendationEngineTest|SkinAwareBackendTest"`
   - Hasil: **`25` tests passed (`213` assertions, `1.755 ms`)** — mencakup `5` test baru E01–E18 pada [V2EligibilityEvaluationTest.php](../../tests/Feature/V2EligibilityEvaluationTest.php), `7` test pada [V2RecommendationEngineTest.php](../../tests/Feature/V2RecommendationEngineTest.php), dan `13` test V0 pada [SkinAwareBackendTest.php](../../tests/Feature/SkinAwareBackendTest.php).
5. **Temuan Bug / Ketidaksesuaian & Risiko (*Tanpa Diperbaiki di Tahap Ini*):**
   - **Temuan 1 — Memori Ingesti `ImportV2CatalogCommand` (*Static Inspection*):** [ImportV2CatalogCommand.php](../../app/Console/Commands/ImportV2CatalogCommand.php) memakai `file_get_contents()` + `json_decode(..., true)` sekaligus atas `result_unified_data_v2.json` (`171 MB`). Aman pada CLI dengan `memory_limit=-1`, namun berisiko kehabisan memori jika dijalankan pada environment dengan `memory_limit` ketat (`128M`–`512M`).
   - **Temuan 2 — Pemuatan Seluruh Kandidat Eligible ke Memori di `V2RecommendationService` (*Static Inspection*):** [V2RecommendationService.php](../../app/Services/Recommendation/V2/V2RecommendationService.php) memanggil `$eligibleQuery->get()` atas seluruh `v2_products` yang lolos gate sebelum seleksi top-`M`. Pada skala penuh `28.746` produk (`~34.685` section), ini berisiko memperlambat latensi HTTP jika tidak ditambah pra-filter SQL / caching.
   - **Temuan 3 — Duplikasi Saat Impor Bersifat *Silent Upsert*:** Pada skenario `E17`, `updateOrCreate` menimpa baris lama tanpa mencatat warning bila ada `product_id` ganda dalam satu file sumber.
6. **Rekomendasi Perbaikan (Untuk Tahap Selanjutnya, Belum Diterapkan):**
   - Gunakan streaming JSON parser (atau NDJSON) pada `catalog:import-v2` dan tambahkan deteksi/warning jika `product_id` duplikat muncul dalam satu batch impor.
   - Dorong *hard exclusion* `avoided_materials` ke SQL (`whereDoesntHave`) atau paginasi/indeks kategori agar query rekomendasi skala `28.746` produk tidak memuat seluruh tabel ke PHP memory sekaligus.
   - Jalankan uji impor penuh `29.097` produk beserta benchmark latensi pada Stage 13.4B/13.5.
7. **Kesimpulan Kesiapan Eligibility Gate:**
   - Secara fungsional dan keamanan data (`E01`–`E18`), **Eligibility Gate lolos 18/18 skenario** dengan prinsip *fail-closed* dan *zero leakage* pada fixture simulasi; layak dilanjutkan ke **Stage 13.4B** (evaluasi ranking, matching, dan explanation), dengan catatan optimasi memori/query perlu ditangani sebelum beban penuh `29.097` produk di produksi.

### Stage 13.4B — Material Matching, Ranking & Explanation Evaluation

Audit baseline terhadap material matching, sensitivitas ranking, dan keterlacakan explanation Stage 13.3 dilakukan tanpa mengubah kode produksi, bobot ranking, konfigurasi, migration, maupun dataset V1/V2.

1. **Scope dan Batasan Audit:**
   - **Cakupan:** [V2MaterialMatcher.php](../../app/Services/Recommendation/V2/V2MaterialMatcher.php), [V2RecommendationService.php](../../app/Services/Recommendation/V2/V2RecommendationService.php), [recommendation.php](../../config/recommendation.php), dan [ComfortProfile.php](../../app/Models/ComfortProfile.php).
   - **Batasan:** Menggunakan fixture simulasi eksplisit ([V2MatchingRankingEvaluationTest.php](../../tests/Feature/V2MatchingRankingEvaluationTest.php)); bobot heuristik (`material_match_scale=20`, `contact_weights`, dll.) tidak diubah.
2. **File Production yang Diperiksa:**
   - [V2MaterialMatcher.php](../../app/Services/Recommendation/V2/V2MaterialMatcher.php), [V2RecommendationService.php](../../app/Services/Recommendation/V2/V2RecommendationService.php), [V2EligibilityGate.php](../../app/Services/Recommendation/V2/V2EligibilityGate.php), [recommendation.php](../../config/recommendation.php), dan [ComfortProfile.php](../../app/Models/ComfortProfile.php).
3. **Ringkasan Implementasi Aktual:**
   - **Verified by automated test:** `V2MaterialMatcher` mengevaluasi per section memakai `base_fiber` / `canonical_material` / `material_class`, menormalisasi skor dengan rata-rata antar-section (`sum(sectionScores) / count(sections)`), menerapkan `contact_likelihood` (`likely_direct`, `possible_direct`, `unknown` $\rightarrow$ *hard exclude*; `unlikely_direct` $\rightarrow$ penalti `-10.0` atau *hard exclude* jika `strict_exclude_all_layers`), dan menolak komponen *uncertain*. `V2RecommendationService` mengurutkan deterministik (`internal_score DESC`, `sort_key ASC`) tanpa mengekspos `internal_score` atau persentase kecocokan palsu.
   - **Verified by static code inspection:** Penanganan nilai `contact_likelihood` invalid (di luar 4 enum) pada `V2MaterialMatcher`, serta ketiadaan implementasi `style_preferences` (`style_tags`) di `ComfortProfile` & `V2RecommendationService`.
   - **Not verified:** Evaluasi sensitivitas ranking pada seluruh `28.746` produk nyata di database (baru diuji pada fixture simulasi terkontrol).
4. **Perbandingan Desain Stage 13.2 vs Implementasi Stage 13.3:**
   - **Sesuai Desain:** *Eligibility Gate* sebelum top-`M`, rata-rata ternormalisasi antar-section, pemisahan `likely_direct`/`possible_direct`/`unknown` vs `unlikely_direct`, `fit_type=null` netral (`0` penalti), tie-breaker `product_id`, pemisahan `actual` vs `fallback_mild`, dan `evidence[]` terlacak.
   - **Perbedaan Implementasi:** (a) `preferred_styles` (`style_tags`) pada desain Stage 13.2 belum diimplementasikan pada Stage 13.3; (b) `evidence[]` belum menyertakan field modifier (`sourcing_modifier`, `treatment_modifier`, `fiber_variant_modifier`) meski nilainya tersimpan utuh di `v2_material_components`; (c) `contact_likelihood` invalid tidak masuk cabang *fail-closed* hard exclude.
5. **Tabel Hasil Audit M01–M24:**

| ID | Skenario | Status | Bukti / Catatan |
| :---: | :--- | :---: | :--- |
| `M01` | Preferred material langsung (`100% cotton`) | **PASS** | Skor material `20.0`, alasan section tercatat |
| `M02` | Preferred material dalam campuran (`60% cotton`) | **PASS** | Skor proporsional `12.0` |
| `M03` | Preferred material dengan modifier (`organic cotton`) | **PASS** | Cocok via `cotton` maupun `organic cotton`, modifier terjaga di DB |
| `M04` | Preferred material tidak tersedia (`linen` pada katun) | **PASS** | Skor `0.0`, alasan kosong |
| `M05` | Material `uncertain` (`tencel`) tidak cocok | **PASS** | `hard_excluded = true`, skor `0.0` |
| `M06` | Avoided material di `primary_shell` | **PASS** | `hard_excluded = true` (`likely_direct`) |
| `M07` | Avoided material di `lining` | **PASS** | `hard_excluded = true` (`possible_direct`) |
| `M08` | Avoided material di `outer_panel` | **PASS** | `hard_excluded = true` (`possible_direct`) |
| `M09` | Avoided material di `coating_or_backing` | **PASS** | `hard_excluded = true` (`possible_direct`) |
| `M10` | Avoided material di `trim_or_detail` | **PASS** | `hard_excluded = true` (`possible_direct`) |
| `M11` | `contact_likelihood=unknown` konservatif | **PASS** | `hard_excluded = true` (tidak disamakan dengan `unlikely_direct`) |
| `M12` | `contact_likelihood=unlikely_direct` | **PASS** | Penalti `-10.0` (`strict=false`); *hard exclude* (`strict=true`) |
| `M13` | Multi-section diproses tanpa tercampur | **PASS** | 2 section (`unlikely_direct` + `possible_direct`) dirata-rata `10.0`, `2` evidence |
| `M14` | Section kosong / tidak lengkap | **PASS** | Skor `0.0`, tanpa fabrikasi alasan |
| `M15` | Sensitivitas `preferred_materials` | **PASS** | `prod_C` (`linen`) naik dari `#3` $\rightarrow$ `#1` |
| `M16` | Sensitivitas `preferred_colors` | **PASS** | `prod_B` (`blue`) naik dari `#2` $\rightarrow$ `#1` |
| `M17` | Sensitivitas `max_price` (soft price) | **PASS** | `prod_B` (`35.0 <= 40.0`) naik ke `#1`; `prod_A`/`prod_C` tetap ada dengan penalti |
| `M18` | Sensitivitas `fit` / `style` preference | **NOT TESTED** *(Parsial)* | **`fit_preferences` = PASS** (`prod_B` `loose` naik ke `#1`, `fit_type=null` tidak dihukum); **`style_preferences` = NOT TESTED** (belum diimplementasikan di Stage 13.3) |
| `M19` | Perubahan aktivitas/cuaca tanpa klaim material | **PASS** | `rainy`/`indoor_ac` tidak menghasilkan kata `breathable`/`hypoallergenic` |
| `M20` | Input identik menghasilkan ranking deterministik | **PASS** | 2 pemanggilan berulang menghasilkan output 100% identik |
| `M21` | Kandidat terbatas tanpa unsafe fallback | **PASS** | Strict filter hanya menyisakan `prod_B`; `prod_D_quarantined` tetap tersisih |
| `M22` | Explanation memiliki `evidence[]` valid | **PASS** | Memuat `product_id`, `section_id`, `section_role`, `contact_likelihood`, `canonical_material`, `base_fiber`, `percentage`, `source_text` |
| `M23` | Explanation bebas klaim fisik/medis/% palsu | **PASS** | Nol `hypoallergenic`, `breathable`, `95%`, maupun `internal_score` |
| `M24` | `valid_unverified` tidak disebut verified formal | **PASS** | `verification_notice.status='valid_unverified'`, `formal_verification='not_ratified'` |

6. **Bukti Hasil Test & Contoh Urutan Ranking:**
   - Perintah: `APP_KEY="base64:..." php artisan test --filter="V2MatchingRankingEvaluationTest|V2EligibilityEvaluationTest|V2RecommendationEngineTest|SkinAwareBackendTest"` $\rightarrow$ **`30` tests passed (`262` assertions, `1.880 ms`)**.
   - **Urutan Ranking Aktual (Fixture `prod_A` polyester/black/`60`/fit `null`, `prod_B` cotton/blue/`35`/fit `loose`, `prod_C` linen/green/`80`/fit `regular`):**
     - Baseline (`browse`): `prod_A` $\rightarrow$ `prod_B` $\rightarrow$ `prod_C` (tie-breaker alfabetis).
     - `preferred_materials=['linen']`: **`prod_C`** naik ke `#1`.
     - `preferred_colors=['blue']`: **`prod_B`** naik ke `#1`.
     - `max_price=40.0` (soft): **`prod_B`** naik ke `#1`.
     - `fit_preferences=['loose']`: **`prod_B`** naik ke `#1` (`prod_A` dengan `fit_type=null` tetap netral `0`).
7. **Temuan Bug / Ketidaksesuaian (*Tanpa Diperbaiki di Tahap Ini*):**
   - **Temuan 1 (Medium — `V2MaterialMatcher.php` baris 79, *Static Inspection*):** Jika `contact_likelihood` bernilai invalid/asing di luar 4 enum resmi, `in_array($contact, ['likely_direct', 'possible_direct', 'unknown'], true)` bernilai `false` sehingga jatuh ke cabang *soft warning* `unlikely_direct`, bukan *fail-closed* hard exclude.
   - **Temuan 2 (Low/Medium — Ketiadaan `style_preferences`):** Desain Stage 13.2 mencantumkan preferensi gaya opsional (`style_tags`), tetapi `ComfortProfile` dan `V2RecommendationService` belum mengimplementasikannya.
   - **Temuan 3 (Low — Modifier pada Matching & `evidence[]`):** `sourcing_modifier`, `treatment_modifier`, dan `fiber_variant_modifier` belum diekspos di array `evidence[]` dan belum bisa dicocokkan terpisah (mis. user mencari `"organic"` saja).
8. **Risiko Terhadap Kualitas Rekomendasi:**
   - Risiko kebocoran akibat nilai `contact_likelihood` korup/asing rendah di data V2 tervalidasi (karena validator Python mengunci enum), namun berbahaya bila ada data luar.
   - Risiko dominasi satu faktor terjaga: skala material (`0..20`) lebih besar dari warna/harga/fit (`+2..+3`) dan rata-rata section mencegah produk multi-section mendapat skor ganda.
9. **Rekomendasi Perbaikan (Untuk Tahap Berikutnya):**
   - Ubah kondisi di `V2MaterialMatcher` menjadi whitelist eksplisit: hanya `contact_likelihood === 'unlikely_direct'` yang boleh masuk cabang soft penalty; selain itu (termasuk nilai invalid) wajib *hard exclude*.
   - Tambahkan field modifier ke `evidence[]` dan pertimbangkan dukungan opsional `style_tags` (WFC-only) bila dibutuhkan oleh frontend.
10. **Kesimpulan Kesiapan:**
    - Material matching, ranking deterministik, dan explanation terbukti **konsisten, terlacak, dan aman** pada **`23` skenario PASS** (`M18` *fit* PASS / *style* NOT TESTED), sehingga **layak dilanjutkan ke Stage 13.4C** (evaluasi konteks cuaca/aktivitas, perakitan outfit, feedback, dan kesiapan end-to-end).

### Stage 13.4B.1 — Contact Safety & Material Evidence Hardening

Menindaklanjuti temuan Stage 13.4B tanpa mengubah bobot ranking, formula skor, schema, migration, maupun dataset V1/V2:

1. **Temuan Awal:**
   - Pada [V2MaterialMatcher.php](../../app/Services/Recommendation/V2/V2MaterialMatcher.php), nilai `contact_likelihood` yang kosong, `null`, atau di luar 4 enum resmi berisiko jatuh ke cabang *soft warning* (`unlikely_direct`), bukan *fail-closed* hard exclude.
   - `evidence[]` pada [V2MaterialMatcher.php](../../app/Services/Recommendation/V2/V2MaterialMatcher.php) dan fallback [V2RecommendationService.php](../../app/Services/Recommendation/V2/V2RecommendationService.php) belum menyertakan `sourcing_modifier`, `treatment_modifier`, dan `fiber_variant_modifier`.
2. **Perubahan yang Dilakukan:**
   - **Normalisasi & Whitelist Fail-Closed (`V2MaterialMatcher::normalizeContactLikelihood`):** Hanya nilai valid (`likely_direct`, `possible_direct`, `unlikely_direct`, `unknown`, dengan normalisasi huruf kecil & spasi) yang dipertahankan; nilai `null`, string kosong `""`, atau enum tak dikenal dipetakan secara konservatif menjadi `'unknown'`. Pada pemeriksaan `avoided_materials`, **hanya** `$contact === 'unlikely_direct'` (bila `!$strictExcludeAllLayers`) yang mendapat *soft penalty*; seluruh nilai lain (`likely_direct`, `possible_direct`, `unknown` termasuk hasil fallback nilai invalid/null) dikenai **hard exclusion**.
   - **Evidence Modifier Traceability (`V2MaterialMatcher::buildEvidenceItem`):** Menambahkan `sourcing_modifier`, `treatment_modifier`, dan `fiber_variant_modifier` ke seluruh entri `evidence[]` baik pada jalur evaluasi material maupun jalur fallback `V2RecommendationService` (tetap `null` bila tidak tersedia di sumber).
3. **Aturan Sebelum vs Sesudah:**
   - *Sebelum:* `in_array($contact, ['likely_direct', 'possible_direct', 'unknown'], true)` $\rightarrow$ nilai invalid jatuh ke cabang `else` (`unlikely_direct` soft warning); `evidence[]` tidak membawa modifier.
   - *Sesudah:* `!$strictExcludeAllLayers && $contact === 'unlikely_direct'` $\rightarrow$ nilai invalid/null selalu masuk cabang `else` (*hard exclude* fail-closed); `evidence[]` selalu membawa ketiga modifier secara jujur.
4. **Dampak Ranking & Modifier:**
   - Bobot ranking (`config/recommendation.php`) dan urutan ranking fixture valid **100% tidak berubah**.
   - Ketiga modifier (`recycled`, `waxed`, `merino`) dipertahankan untuk transparansi `evidence[]` dan **belum** ditambahkan otomatis sebagai kunci pencocokan terpisah di `componentMatchKeys()` (menunggu keputusan apakah personalisasi berbasis modifier seperti `"organic only"` memang dibutuhkan di frontend).
5. **Pengujian Regresi ([V2MatchingRankingEvaluationTest.php](../../tests/Feature/V2MatchingRankingEvaluationTest.php)):**
   - `test_stage13_4b_1_contact_safety_hardening_and_modifier_evidence` menguji seluruh 10 kasus `contact_likelihood` (`likely_direct`, `possible_direct`, `unknown`, `unlikely_direct`, `null`, `""`, invalid enum, case-insensitive, multi-section, tanpa avoided) dan 3 modifier (`waxed cotton`, `recycled nylon`, `merino wool`).
6. **Keterbatasan yang Belum Diselesaikan:**
   - Implementasi `style_preferences` (`style_tags`, ~6% WFC-only) dan optimasi query SQL skala penuh `28.746` produk (`ImportV2CatalogCommand` streaming + pra-filter SQL) tetap dicatat untuk tahap berikutnya.

### Stage 13.4C — Context, Outfit & Feedback Evaluation

Evaluasi baseline terhadap *context matching* (aktivitas & cuaca), *outfit assembly*, dan *feedback handling* pada Stage 13.3 dilakukan tanpa mengubah kode produksi, bobot ranking, konfigurasi, migration, maupun dataset V1/V2.

1. **Implementasi Aktual & Perbandingan Desain Stage 13.2:**
   - **Context Matching ([V2RecommendationService.php](../../app/Services/Recommendation/V2/V2RecommendationService.php), [BmkgWeatherService.php](../../app/Services/Weather/BmkgWeatherService.php)):** Mendukung 5 aktivitas (`campus_work`, `casual_outdoor`, `indoor_ac`, `light_exercise`, `formal`) sebagai *soft context* tanpa mengarang `suitable_activities`; `indoor_ac`, `cool_windy`, dan `rainy` memberi bonus layering `+5.0` pada kombinasi ber-`outer`. `weather_source_type` memisahkan tegas `'actual'` (`live` / `cached_fresh`) dari `'fallback_mild'` (`unavailable` / `fallback_stale` / tanpa `region_code`).
   - **Outfit Assembly (`V2RecommendationService::assembleOutfits`):** Merakit `top_bottom`, `top_bottom_outer`, `one_piece`, dan `one_piece_outer` dengan `hasUniqueProductIds()`, penolakan jujur atas `hijab`/`shoes`, serta fallback aman bila salah satu kategori kosong. **Perbedaan vs Desain:** `V2RecommendationService` memakai `'outer'` secara langsung namun **belum** menormalisasi input `'outerwear'` ke `'outer'`.
   - **Feedback Handling ([FeedbackController.php](../../app/Http/Controllers/FeedbackController.php), [FeedbackRequest.php](../../app/Http/Requests/FeedbackRequest.php), [Feedback.php](../../app/Models/Feedback.php)):** Mendukung simpan/update anti-duplikat (`updateOrCreate` per `(user_id, outfit_id)`), kepemilikan `403`, validasi enum (`comfortable | uncomfortable | not_worn` & `heat | texture | friction | activity | other`), dan hapus feedback. **Perbedaan vs Desain:** `V2RecommendationService` **belum** membaca tabel `feedback` (feedback saat ini bersifat *storage-only* dan belum memicu saran pembaruan preferensi).
2. **Pemisahan Status Verifikasi:**
   - **Automated test:** `C01`–`C23` pada [V2ContextOutfitFeedbackEvaluationTest.php](../../tests/Feature/V2ContextOutfitFeedbackEvaluationTest.php).
   - **Static code inspection:** Inspeksi `FeedbackController`, `FeedbackRequest`, `V2RecommendationService::assembleOutfits()`, dan `OutfitRecommendationController::recommendV2()`.
   - **Not verified:** Performa kombinasi `M=15` pada `28.746` record nyata secara bersamaan di database produksi.
   - **Not implemented:** Normalisasi alias `'outerwear' -> 'outer'` pada filter kategori V2 (`C12`) serta mekanisme saran preferensi/evaluasi berbasis feedback negatif (`C19`).
3. **Tabel Hasil Skenario C01–C23:**

| ID | Skenario | Status | Bukti / Catatan |
| :---: | :--- | :---: | :--- |
| `C01` | Aktivitas yang didukung (`5` enum) | **PASS** | `indoor_ac` memprioritaskan `top_bottom_outer`; seluruh 5 aktivitas sukses |
| `C02` | Aktivitas tidak dikenal | **PASS** | `422` via HTTP `recommendV2`; aman tanpa crash di level service |
| `C03` | Aktivitas tanpa atribut produk terkait | **PASS** | Tidak mengarang `suitable_activities` |
| `C04` | Weather data aktual | **PASS** | `weather_source_type='actual'`, `weather_tag='rainy'` |
| `C05` | Weather fallback `mild` | **PASS** | `weather_source_type='fallback_mild'`, `missing_data_notices` eksplisit |
| `C06` | Weather data null atau invalid | **PASS** | `null` aman ke `fallback_mild`; `region_code` invalid $\rightarrow$ `422`; API gagal $\rightarrow$ `fallback_mild` |
| `C07` | Cuaca tidak menghasilkan klaim sifat material | **PASS** | Nol kata `breathable`/`insulating` pada alasan |
| `C08` | `top` + `bottom` menghasilkan outfit valid | **PASS** | `outfit_type='top_bottom'` pada `casual_outdoor`/`mild` |
| `C09` | `top` + `bottom` + `outer` valid | **PASS** | `outfit_type='top_bottom_outer'` pada `indoor_ac` / `rainy` |
| `C10` | `one_piece` tanpa `outer` | **PASS** | `outfit_type='one_piece'` pada `mild` |
| `C11` | `one_piece` dengan `outer` | **PASS** | `outfit_type='one_piece_outer'` pada `indoor_ac` |
| `C12` | Kategori `outer`/`outerwear` dinormalisasi | **PASS** *(Diperbaiki pasca-13.4C)* | `'outer'` dan `'outerwear'` kini dinormalisasi ke `'outer'` di `V2RecommendationService` |
| `C13` | Tidak ada duplikasi produk dalam outfit | **PASS** | `count(unique(product_ids)) === count(products)` |
| `C14` | Tidak ada kewajiban `hijab` atau `shoes` | **PASS** | Permintaan `hijab`/`shoes` mengembalikan `status='empty'` jujur |
| `C15` | Salah satu kategori outfit tidak tersedia | **PASS** | Tanpa `bottom`, `one_piece` tetap dikembalikan |
| `C16` | Kandidat terbatas tanpa unsafe fallback | **PASS** | Hanya `quarantined_unresolved` tersisa $\rightarrow$ `status='empty'` |
| `C17` | Produk tidak eligible tidak masuk outfit | **PASS** | `o_bad_top` & `o_bad_out` tidak pernah muncul |
| `C18` | Feedback positif | **PASS** | Tersimpan di `feedback` via `POST /feedback` (`200`) |
| `C19` | Feedback negatif | **NOT IMPLEMENTED** | Penyimpanan & isolasi **PASS**, namun pemanfaatan feedback negatif untuk saran preferensi/ranking V2 belum diimplementasikan |
| `C20` | Feedback berulang atau duplikat | **PASS** | `updateOrCreate` menjaga 1 baris per `(user_id, outfit_id)` |
| `C21` | Feedback pengguna lain | **PASS** | `403` pada akses lintas user; tidak memengaruhi rekomendasi user lain |
| `C22` | Feedback kosong atau invalid | **PASS** | Ditolak validasi `422` |
| `C23` | Feedback tidak ubah taxonomy / formal verification | **PASS** | `material_eligibility`, `formal_verification_status`, & `base_fiber` tetap utuh |

4. **Bukti Pengujian:**
   - Perintah: `APP_KEY="base64:..." php artisan test --filter="V2ContextOutfitFeedbackEvaluationTest|V2MatchingRankingEvaluationTest|V2EligibilityEvaluationTest|V2RecommendationEngineTest|SkinAwareBackendTest"`
   - Hasil: **`34` tests passed (`351` assertions, `1.992 ms`)**.
5. **Temuan Bug, Risiko & Rekomendasi (Tanpa Diterapkan di Tahap Ini):**
   - **Temuan 1 (`C12`):** Input `category = 'outerwear'` belum dipetakan ke `'outer'` di `V2RecommendationService`. *Rekomendasi:* Tambahkan normalisasi `'outerwear' => 'outer'` saat menerima parameter kategori.
   - **Temuan 2 (`C19`):** Feedback masih bersifat *storage-only* dan `Outfit.selected_garment_ids` masih merujuk konsep ID integer V0, belum menyimpan `v2_product_id` string. *Rekomendasi:* Pada tahap integrasi UI/feedback lanjutan, dukung penyimpanan ID produk V2 pada riwayat outfit dan tawarkan saran opt-in penambahan `avoided_materials` dari feedback negatif.
   - **Temuan 3 (`C02`):** Di level service internal, `activity` tak dikenal tidak divalidasi (hanya divalidasi di controller HTTP `422`).
6. **Kesimpulan Kesiapan:**
   - Context matching (`weather_source_type` actual vs `fallback_mild`) dan outfit assembly (`top_bottom`, `top_bottom_outer`, `one_piece`, `one_piece_outer`, anti-duplikasi, anti-leakage) berjalan **konsisten dan aman**. Setelah perbaikan normalisasi `'outerwear' -> 'outer'` (`C12` $\rightarrow$ **PASS**), tercatat **`22` PASS**, **`0` FAIL**, **`1` NOT IMPLEMENTED / BLOCKED** (`C19`: feedback-to-preference loop membutuhkan keputusan produk & skema `outfits.selected_garment_ids` untuk V2).

### Stage 13.4D — Import & Runtime Scalability Evaluation

Evaluasi skalabilitas penuh terhadap seluruh **`29.097`** produk (`result_unified_data_v2.json`, `~171 MB`) dijalankan pada database SQLite sementara terisolasi (tanpa menyentuh database produksi):

1. **Hasil Pengujian Impor Penuh (`php artisan catalog:import-v2`):**
   - **Integritas Data:** `EXIT=0`; **`29.097`** `v2_products`, **`35.102`** `v2_material_sections`, **`52.772`** `v2_material_components` (100% cocok dengan `result_unified_data_v2.json`). Distribusi eligibility di DB: `valid_unverified: 28.746`, `quarantined_unresolved: 95`, `insufficient_material_data: 240`, `requires_schema_support: 9`, `source_error_blocked: 7`, `verified_eligible: 0`.
   - **Performa & Memori Impor:** Waktu eksekusi **`173,902` detik** (~2,9 menit); memori puncak **`693,3 MB`**. Penyebab: `file_get_contents()` + `json_decode(..., true)` memuat seluruh `171 MB` sekaligus ke array PHP, lalu `updateOrCreate()` + `sections()->delete()` + `V2MaterialSection::create()` berjalan per baris di dalam chunk `250` record.
2. **Hasil Evaluasi Runtime Rekomendasi (`28.746` Produk Eligible):**
   - **N+1 Query Check:** **`3` query SQL** pada seluruh skenario (`browse`, `personalized` soft price, `personalized` strict price) — **tidak ada N+1 query** berkat *eager loading* `->with('sections.components')`.
   - **Determinisme & Keamanan:** `deterministic = true` (`browse1 === browse2`), `0` produk non-eligible masuk rekomendasi.
   - **Latensi & Memori Runtime:**
     - Mode `browse` (`casual_outdoor`): **`8.927,83 ms`** (~8,93 detik), memori puncak akhir **`722 MB`**.
     - Mode `personalized` (soft price): **`8.692,98 ms`** (~8,69 detik).
     - Mode `personalized` (`strict_price_filter=true`): **`6.947,18 ms`** (~6,95 detik).
   - **Penyebab Bottleneck Runtime:** `$eligibleQuery->get()` menghidrasi puluhan ribu model Eloquent (`28.743` produk + `34.685` section + komponen) ke memori PHP pada setiap request.
3. **Keterbatasan Environment & Rekomendasi Sebelum Produksi:**
   - Benchmark di atas dijalankan pada **SQLite file sementara lokal** (bukan MySQL/PostgreSQL produksi dengan beban konkurensi).
   - **Rekomendasi Optimasi (Untuk Tahap Lanjutan):** (a) gunakan *streaming JSON/NDJSON reader* dan *bulk upsert* pada `ImportV2CatalogCommand` agar aman di `memory_limit` ketat; (b) pindahkan *hard exclusion* `avoided_materials` dan penyaringan awal ke query SQL (`whereDoesntHave` / kolom ringkasan atau caching per kategori) agar latensi HTTP turun ke `< 300–500 ms`.

### Stage 13.5A — Runtime & Memory Optimization

Menindaklanjuti temuan bottleneck Stage 13.4D, implementasi optimasi dilakukan pada `V2RecommendationService` dan `config/recommendation.php` dengan prinsip *zero behavioral mutation*, *fail-closed safety*, dan *deterministic ranking*:

1. **Perubahan Teknis yang Diterapkan:**
   - **Column Projection:** Query hanya memuat kolom yang dibutuhkan (`id`, `product_id`, `product_name`, `category`, `brand`, `price_amount`, `price_currency`, `color_families`, `fit_type`, `material_eligibility`, `formal_verification_status`, `source_url`, `image_urls`). Melewati serialisasi JSON besar (`provenance_summary`, `eligibility_reasons`, `care_notes`, `style_tags`, `seasons`).
   - **Bounded Chunk Processing:** Mengganti `$eligibleQuery->get()` dengan `$eligibleQuery->chunkById($chunkSize, ..., 'id')` dengan ukuran chunk default `1.000` (dapat dikonfigurasi via `config('recommendation.processing_chunk_size')`).
   - **Streaming Bounded Top-M Candidate Pool:** Pool kandidat kategori dipertahankan maksimal $M=15$ item dengan algoritma penyisipan deterministik (`insertCandidateIntoPool`). Kandidat yang tidak mampu mengalahkan item ke-15 ditolak seketika ($O(1)$ fast-reject), mencegah akumulasi puluhan ribu objek di memori PHP.
   - **Integritas Hard Exclusion & Safety:** Evaluasi `EligibilityGate` dan `MaterialMatcher` tetap dijalankan terhadap seluruh produk eligible tanpa pemotongan `LIMIT` SQL prematur.

2. **Hasil Benchmark Skala Penuh (29.097 Produk, 28.746 Eligible):**
   - **Mode `browse` (`casual_outdoor`):**
     - Baseline 13.4D: `8.927,83 ms` | Memori puncak: `722 MB` | Query: `3`
     - Stage 13.5A: **`4.037,79 ms`** (**-54,8%**) | Memori puncak: **`38 MB`** (**-94,7%**) | Query: `87`
     - Determinisme: `true` (hasil identik 100% antareksekusi).
   - **Mode `personalized` (soft price):**
     - Baseline 13.4D: `8.692,98 ms` | Memori puncak: `722 MB` | Query: `3`
     - Stage 13.5A: **`4.322,47 ms`** (**-50,3%**) | Memori puncak: **`38 MB`** (**-94,7%**) | Query: `88`
   - **Mode `personalized` (`strict_price_filter=true`):**
     - Baseline 13.4D: `6.947,18 ms` | Memori puncak: `722 MB` | Query: `3`
     - Stage 13.5A: **`2.860,18 ms`** (**-58,8%**) | Memori puncak: **`38 MB`** (**-94,7%**) | Query: `61`

3. **Verifikasi Regression Test:**
   - Menambahkan 3 regression test baru di `V2RecommendationEngineTest.php`:
     1. `test_optimization_candidates_after_position_15_are_selected_when_earlier_are_eliminated`: Memastikan produk setelah urutan ke-15 tetap terpilih saat produk sebelumnya gugur karena avoided materials.
     2. `test_optimization_candidates_after_position_15_with_higher_scores_evict_earlier_candidates`: Memastikan kandidat berkualitas lebih tinggi di chunk berikutnya mampu menggeser kandidat awal di top-M pool.
     3. `test_optimization_produces_identical_results_across_different_chunk_sizes`: Memastikan hasil rekomendasi identik byte-for-byte antara chunk size kecil (`3`) dan besar (`100`).
   - PHPUnit: **`37/37` tests passed (`365` assertions)**.
   - Python `unittest`: **`41/41` tests passed**.

### Stage 13.5B — V2 Catalog Importer Optimization

Menindaklanjuti bottleneck importer pada Stage 13.4D (`file_get_contents()` + `json_decode()` `171 MB` dan insert/upsert per baris), implementasi optimasi dilakukan pada `JsonArrayStreamReader` dan `ImportV2CatalogCommand`:

1. **Perubahan Teknis:**
   - **Streaming JSON Array Reader (`app/Services/Catalog/JsonArrayStreamReader.php`):** Membaca `result_unified_data_v2.json` secara bertahap per 64 KB buffer menggunakan pemindaian `strcspn()` level-C dan men-decode satu objek produk pada satu waktu (`1,461s`, `10 MB` RAM untuk seluruh 29.097 record), sambil memvalidasi sintaks JSON termasuk *truncated/malformed JSON* di akhir file.
   - **Chunked Bulk Upsert & Bulk Insert (`ImportV2CatalogCommand.php`):** Mengganti `updateOrCreate` + `create` per baris dengan `V2Product::upsert()` dan `V2MaterialSection::insert()` / `V2MaterialComponent::insert()` per chunk `250` record, serta pengambilan ID section baru via primary key (`id > $prevMaxSectionId`).
   - **Atomic Transaction & Fail-Closed Validation:** Seluruh proses impor dibungkus dalam satu `DB::transaction()` atomik. Record tanpa `product_id`, duplikat `product_id`, JSON rusak di akhir file, atau kegagalan DB di tengah chunk akan melakukan rollback penuh (0 baris parsial).

2. **Perbandingan Benchmark Skala Penuh (SQLite Terisolasi `/tmp`, 29.097 Produk):**
   - **Baseline (`ImportV2CatalogCommand` sebelum optimasi):**
     - Durasi: **`101,399` detik** (`173,902` detik pada run Stage 13.4D) | Peak memory (`memory_get_peak_usage(true)`): **`693,3 MB`** | Query count: **`157.452`**
   - **Sesudah Optimasi Stage 13.5B (Fresh Full Import):**
     - Durasi: **`3,933` detik** (**25,8x lebih cepat**) | Peak memory: **`46 MB`** (**-93,4%**) | Query count: **`950`** (**-99,4%**)
     - Integritas DB: **`29.097`** `v2_products`, **`35.102`** `v2_material_sections`, **`52.772`** `v2_material_components` (distribusi eligibility 100% identik: `valid_unverified=28.746`, `insufficient_material_data=240`, `quarantined_unresolved=95`, `requires_schema_support=9`, `source_error_blocked=7`).
   - **Idempotent Full Re-Import (Run ke-2 pada DB terisi):**
     - Durasi: **`4,370` detik** | Peak memory: **`48 MB`** | Query count: **`952`** | Jumlah record identik (`29.097` / `35.102` / `52.772`).

3. **Pengujian Failure Handling & Regression (`V2CatalogImporterTest.php`):**
   - Uji pelestarian modifier (`sourcing_modifier`, `treatment_modifier`, `fiber_variant_modifier`), `provenance`, dan idempotency (`PASS`).
   - Uji *malformed/truncated JSON* di akhir file melakukan rollback atomik (`0` baris tersisa) (`PASS`).
   - Uji duplikat `product_id` menampilkan peringatan eksplisit dan melakukan upsert deterministik tanpa duplikasi baris (`E17`) (`PASS`).
   - Uji simulasi kegagalan DB lintas chunk (`> 250` record) melakukan rollback seluruh chunk (`0` baris tersisa) (`PASS`).
   - Uji rollback pada database terisi (*populated DB*) saat re-import gagal (`PASS` — data lama `p_old_1`, `p_old_2` tetap utuh).
   - Uji *fail-safe advisory lock* (`flock(LOCK_EX | LOCK_NB)` pada `storage/app/v2_catalog_import.lock`) menolak proses importer konkuren (`PASS`).

### Stage 13.6 — Final Stage 13 Evaluation & Integration Report

1. **Ringkasan Arsitektur Final:**
   - **Data Pipeline V2 (`data-pipeline/`):** Menghasilkan `result_unified_data_v2.json` (`29.097` produk, `35.102` sections, `52.772` components) sesuai `material_schema_v2.schema.json` (Draft 2020-12).
   - **V2 Catalog Importer:** `JsonArrayStreamReader` (streaming 64 KB + `strcspn()`) + `ImportV2CatalogCommand` (chunked bulk upsert/insert dalam satu `DB::transaction()` atomik + `flock` single-process lock).
   - **V2 Recommendation Engine:** `V2EligibilityGate` (fail-closed) $\rightarrow$ `V2MaterialMatcher` (fail-closed `contact_likelihood` & modifiers) $\rightarrow$ `V2RecommendationService` (column projection, `chunkById(1000)`, bounded top-$M=15$ pool per kategori, outfit assembly, ranking deterministik, explainable evidence).
2. **Evaluasi Skenario & Notebook Kuantitatif:**
   - Notebook evaluasi (*live reproducible*): [v2_recommendation_evaluation.ipynb](../../data-pipeline/analysis/v2_recommendation_evaluation.ipynb).
   - **12/12 skenario PASS** (`eligibility_violation_count = 0`, `constraint_violation_rate = 0.0`, `duplicate_recommendation_count = 0`, `deterministic_output_rate = 1.0`, `recommendation_coverage = 0.9167` dengan S12 sengaja `empty`). *Catatan:* `precision@K` tidak dihitung karena belum ada ground truth klinis/dermatologis yang tervalidasi.

   | ID | Skenario | Init | Gate | Hard | Status (`mode`) | Top Product | Weather | Hasil |
   |---|---|---:|---:|---:|---|---|---|---|
   | `S01` | Browse tanpa profil | 12 | 8 | 8 | `success` (`browse`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S02` | Preferensi material (`linen`) | 8 | 4 | 4 | `success` (`personalized`) | `top_linen_green_50` | `fallback_mild` | **PASS** |
   | `S03` | Avoided material (`wool`) | 8 | 4 | 3 | `success` (`personalized`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S04` | Kombinasi material & warna (`cotton+black`) | 8 | 4 | 4 | `success` (`personalized`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S05` | Batas harga strict (`max_price=35`) | 8 | 4 | 3 | `success` (`personalized`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S06` | Batas harga soft (`max_price=35`) | 8 | 4 | 4 | `success` (`personalized`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S07` | Data material tidak lengkap (`insufficient`) | 8 | 4 | 4 | `success` (`browse`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S08` | Contact likelihood `unknown` (konservatif) | 8 | 4 | 4 | `success` (`personalized`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S09` | Produk status `source_error_blocked` | 8 | 4 | 4 | `success` (`browse`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S10` | Weather aktual (`BMKG rainy`) | 12 | 8 | 8 | `success` (`browse`) | `top_cotton_black_30` | `actual` | **PASS** |
   | `S11` | Weather fallback (BMKG gagal) | 12 | 8 | 8 | `success` (`browse`) | `top_cotton_black_30` | `fallback_mild` | **PASS** |
   | `S12` | Tidak ada produk memenuhi hard constraints | 12 | 8 | 0 | `empty` (`personalized`) | `NONE` | `fallback_mild` | **PASS** |
3. **Hasil Pengujian Gabungan (Post-Merge `origin/main`):**
   - **PHPUnit Full Suite:** **`122/122` tests PASS (`777` assertions, `4207 ms`)**.
   - **Python `unittest`:** **`41/41` tests PASS (`5.358s`)**.
   - **Frontend (`npm@10 ci`, `npm run build`, `npm run types:check`):** **PASS** (`built in 4.14s`, `tsc --noEmit` exit `0`).
4. **Kompatibilitas API, Keterbatasan & Risiko Tersisa:**
   - Endpoint V0 (`/planner/recommendations`, `/outfits/recommend`) dan hardening Rim (`throttle:30,1`, `$excludeGarmentIds`, `BmkgWeatherService`, Swagger `/docs`) tetap 100% utuh; endpoint V2 (`POST /planner/v2/recommendations`) juga dilindungi `throttle:30,1`.
   - **Keterbatasan:** `verified_eligible = 0` di dataset (mayoritas `valid_unverified = 28.746`), kategori `hijab = 0` & `shoes = 3`, `C19` (feedback-to-preference loop) & `outfits.selected_garment_ids` V2 tetap `BLOCKED`, dan importer hanya didukung untuk *single-process execution* (dijamin oleh `flock`).

### Status Pembekuan Tahap 13 & Roadmap Lanjutan

- **Tahap 13.1–13.6 — `COMPLETED & FROZEN` (Commit acuan: `7102b72`):**
  - Recommendation Engine V2 (`V2EligibilityGate`, `V2MaterialMatcher`, `V2RecommendationService`), optimasi runtime/memori, streaming bulk importer (`JsonArrayStreamReader`, `ImportV2CatalogCommand`), serta evaluasi 12 skenario telah selesai dan diuji.
  - **Aturan Freeze:** Tidak ada pengembangan fitur besar atau refactoring pada komponen Tahap 13 tanpa kebutuhan teknis terverifikasi. Perbaikan bug dan penyesuaian integrasi tetap diperbolehkan melalui pengujian regresi penuh. *Catatan:* Status freeze pada Tahap 13 tidak berarti seluruh aplikasi web telah selesai.
- **Roadmap Tahap Lanjutan & Ketergantungan:**
  1. **Tahap 14: Runtime Text Normalization — `COMPLETED & FROZEN` (Commit: `7714450`)** *(Fondasi agar input teks pengguna/preferensi selaras dengan canonical taxonomy V2 sebelum disimpan atau dievaluasi).*
  2. **Tahap 15: V2 Outfit Persistence — `COMPLETED & FROZEN` (Commit: `7714450`)** *(Menyimpan kombinasi produk V2 pada `outfits` secara aditif, idempoten, fail-closed via `V2EligibilityGate` dan pemeriksaan `avoided_materials`, serta terhubung dengan history & feedback tanpa merusak V0).*
  3. **Tahap 16: API Contract Audit & Integration Preparation — `COMPLETED`** *(Audit read-only seluruh endpoint, kontrak API, 13 kesenjangan integrasi frontend–backend V2. Lihat [docs/AI/stage-16/](stage-16/))*
  4. **Tahap 17: Frontend V2 Integration — `COMPLETED WITH LIMITATIONS`** *(Bergantung pada Tahap 14, 15, & 16; implementasi halaman `/planner/v2`, simpan V2 `POST /outfits/v2`, rendering V2 pada `history.tsx` & `show.tsx`, input `avoided_materials` di `comfort-profile/edit.tsx`, serta peringatan `unresolved_material_terms`. Lihat [docs/AI/stage-17/STAGE_17_IMPLEMENTATION_REPORT.md](stage-17/STAGE_17_IMPLEMENTATION_REPORT.md))*
  5. **Tahap 17.1: Integration Hardening — `COMPLETED`** *(Penyelarasan kontrak tipe `formal_verification_status`, null-safety cuaca, penerusan `missing_data_notices`, adopsi Wayfinder helper pada `planner-v2.tsx`, dan uji integrasi E2E Inertia/API; `137/137` PHPUnit PASS. Lihat [docs/AI/stage-17.1/INTEGRATION_HARDENING_REPORT.md](stage-17.1/INTEGRATION_HARDENING_REPORT.md))*
  6. **Tahap 18: Final Integration & Evaluation — `READY WITH LIMITATIONS`** *(Browser E2E via Chrome CDP 7/7 flows PASS, 137/137 PHPUnit PASS, `npm run build` PASS, audit keamanan/integritas & evaluasi kualitas selesai. Lihat [docs/AI/stage-18/FINAL_INTEGRATION_EVALUATION_REPORT.md](stage-18/FINAL_INTEGRATION_EVALUATION_REPORT.md))*
  7. **Tahap 19: Final Code Review & TypeScript Cleanup — `COMPLETED`** *(Perbaikan `MissingDataItem` pada `types/skin-aware.ts`, `npm run types:check` `0` error, audit diff & keamanan menyeluruh; siap memasuki release preparation. Lihat [docs/AI/stage-19/FINAL_CODE_REVIEW_REPORT.md](stage-19/FINAL_CODE_REVIEW_REPORT.md))*
  8. **Tahap 20: Release Preparation & Pre-PR Audit — `READY FOR PR WITH LIMITATIONS`** *(Audit secret `bandit14.key` non-proyek wajib dikecualikan, rencana selective staging, draft PR, dan validasi penuh `137/137` PHPUnit, `0` TS errors, `npm run build` PASS. Lihat [docs/AI/stage-20/RELEASE_PREPARATION_REPORT.md](stage-20/RELEASE_PREPARATION_REPORT.md) & [PULL_REQUEST_DRAFT.md](stage-20/PULL_REQUEST_DRAFT.md))*

### Tahap 14 — Runtime Text Normalization (`COMPLETED & FROZEN` — Commit `7714450`)

1. **Arsitektur & Sumber Taxonomy:**
   - Konfigurasi [config/material_aliases.php](../../config/material_aliases.php) dan service [MaterialTextNormalizer.php](../../app/Services/Normalization/MaterialTextNormalizer.php) diturunkan langsung dari `data-pipeline/mappings.py` (`CANONICAL_FIBER_TAXONOMY`, `FIBER_ALIAS_MAP`, `UNCERTAIN_FIBER_TERMS`, `FIBER_DECOMPOSITION_MAP`, `NON_FIBER_CANONICAL_MATERIALS`, `UNCERTAIN_CANONICAL_DECOMPOSITIONS`) serta padanan bahasa Indonesia terkurasi dari `database/data/materials.json` (`katun`, `poliester`, `wol`, `sutra`, `sutera`, `nilon`).
   - **Keputusan Audit Alias:** `spandex -> elastane` dan `katun -> cotton` didukung; `lycra` **tidak** dipetakan ke `elastane` karena dikecualikan oleh audit kolisi Stage 10 di `mappings.py` (`asos_121184336`), sehingga tetap berstatus `unrecognized` / `unknown`.
2. **Kontrak Input–Output (`MaterialTextNormalizer::normalize()`):**
   - Menghasilkan struktur eksplisit: `raw_input`, `normalized_input`, `canonical_material`, `base_fiber`, `modifiers` (`sourcing_modifier`, `treatment_modifier`, `fiber_variant_modifier`), `taxonomy_status` (`canonical` | `mapped_alias` | `uncertain_review` | `unrecognized` | `invalid`), dan `normalization_status` (`resolved` | `ambiguous` | `unknown` | `invalid`).
   - Tidak melakukan *aggressive fuzzy correction* pada typo (`coton`, `polyestr`, `spandx` $\rightarrow$ `unknown`) dan membedakan `canonical_material` dari `base_fiber` + `modifiers` (mis. `recycled nylon` $\rightarrow$ `base_fiber = nylon`, `sourcing_modifier = recycled`).
3. **Integrasi & Keselamatan (`ComfortProfileController` & `V2RecommendationService`):**
   - `ComfortProfileController::update()` dan `V2RecommendationService::getRecommendations()` menormalisasi `preferred_materials` dan `avoided_materials` via `MaterialTextNormalizer::normalizeList()`.
   - Istilah `ambiguous` / `unknown` **tidak** dibuang diam-diam agar `avoided_materials` tetap konservatif, dan dipaparkan melalui `unresolved_material_terms`, flag `avoided_preference_safety` (`guaranteed` vs `unsafe_unresolved_avoided_terms`), serta `warnings[]` (`PERINGATAN KESELAMATAN`) pada response V2.
   - `V2EligibilityGate` dan alur V0 (`OutfitRecommendationService`) tetap tidak berubah (`129/129` PHPUnit tests PASS).
4. **Batasan yang Belum Diselesaikan:**
   - Pencarian `/materials?q=...` pada `MaterialController` (V0) belum disambungkan ke `MaterialTextNormalizer` karena katalog V0 memakai teks bebas `name`/`composition`.
   - Frontend UI (`comfort-profile/edit.tsx`, `recommend.tsx`) belum menampilkan panel khusus untuk `unresolved_material_terms` V2.

### Tahap 15 — V2 Outfit Persistence (`COMPLETED & FROZEN` — Commit `7714450`)

1. **Skema Database Aditif (`outfits`):**
   - Migration [2026_11_26_000001_add_v2_persistence_to_outfits_table.php](../../database/migrations/2026_11_26_000001_add_v2_persistence_to_outfits_table.php) menambahkan:
     - `catalog_version` (default `'v0'`, terindeks) untuk membedakan record V0 (`'v0'`) dan V2 (`'v2'`).
     - `selected_v2_product_ids` (`json` nullable) untuk menyimpan daftar `product_id` string V2 yang dipilih (diurutkan deterministik).
     - `v2_context` (`json` nullable) untuk menyimpan konteks rekomendasi (`outfit_type`, `mode`, `weather_source_type`, `weather_tag`, dan `verification_status` hasil evaluasi server).
     - `v2_fingerprint` (`string(64)` nullable, unique) berupa hash SHA-256 (`user_id`, `selected_v2_product_ids` terurut, `activity`, `region_code`) untuk menjamin idempotensi penyimpanan per user.
   - Kolom `selected_garment_ids` V0 dipertahankan tanpa perubahan; seluruh record V0 lama otomatis bernilai `catalog_version = 'v0'` dan tetap valid.
2. **Model, History & Feedback (`Outfit`, `OutfitHistoryController`, `FeedbackController`):**
   - [Outfit.php](../../app/Models/Outfit.php) menambahkan `v2_products` accessor (`getV2ProductsAttribute()`) yang memuat `V2Product` beserta `sections.components`, sementara `garments` accessor V0 tetap aman (`collect()`) pada outfit V2.
   - [OutfitHistoryController.php](../../app/Http/Controllers/OutfitHistoryController.php) mengekspos `catalog_version`, `selected_v2_product_ids`, dan `v2_context` pada `index()` & `show()`, serta `v2_products` (termasuk `sections.components`) pada `show()`, tanpa mengganggu record V0.
   - Relasi `Feedback` (`outfits` $\leftrightarrow$ `feedbacks` via `outfit_id`) pada [FeedbackController.php](../../app/Http/Controllers/FeedbackController.php) dan persistence V0 (`OutfitRecommendationController::store()`) tetap kompatibel tanpa perubahan.
3. **Endpoint & Alur Penyimpanan (`POST /outfits/v2`):**
   - Route `POST /outfits/v2` (`auth`, `throttle:30,1`, nama `outfits.v2.store`) di [routes/web.php](../../routes/web.php) mengarah ke `OutfitRecommendationController::storeV2()` ([OutfitRecommendationController.php](../../app/Http/Controllers/OutfitRecommendationController.php)) yang memvalidasi input melalui [SaveV2OutfitRequest.php](../../app/Http/Requests/SaveV2OutfitRequest.php) dan mendelegasikan penyimpanan ke [V2OutfitPersistenceService.php](../../app/Services/Recommendation/V2/V2OutfitPersistenceService.php).
   - **Validasi Input (`SaveV2OutfitRequest`):**
     - `v2_product_ids` (`min:1|max:3`, `distinct`, `exists:v2_products,product_id`), `activity`, `outfit_type`, `mode`, `weather_source_type`, `weather_tag` (nullable), `region_code` (nullable), dan `weather_snapshot_id` (nullable).
     - `recommendation_reasons` menggunakan aturan `['present', 'array']` (`recommendation_reasons.*` `string`): key wajib tersedia, tetapi boleh berupa array kosong (`[]`) agar selaras dengan output `V2RecommendationService` pada skenario `personalized` + `fallback_mild` tanpa alasan tingkat item.
   - **Validasi Ulang Server-Side & Keamanan (`V2OutfitPersistenceService`):**
     - **Pemeriksaan `avoided_materials` & kebijakan fail-closed:** menormalisasi `avoided_materials` dari `ComfortProfile` user via `MaterialTextNormalizer::normalizeList()`. Jika terdapat istilah unresolved (`unknown` / `ambiguous` / `invalid`), request ditolak (`422` `ValidationException`) karena sistem tidak dapat menjamin outfit aman untuk disimpan. Istilah yang terselesaikan dievaluasi ulang terhadap `sections.components` tiap `V2Product` menggunakan `V2MaterialMatcher::evaluate()` (mematuhi `strict_exclude_all_layers`); produk dengan `hard_excluded = true` ditolak (`422`).
     - **Fail-closed `V2EligibilityGate`:** setiap produk dievaluasi ulang melalui `V2EligibilityGate::evaluate()`; produk yang tidak eligible ditolak (`422`).
     - **Komposisi `outfit_type`:** memverifikasi kesesuaian kategori produk terhadap 7 nilai yang didukung: `top_bottom` (`top` + `bottom`), `top_bottom_outer` (`top` + `bottom` + `outer`), `one_piece` (`one_piece`), `one_piece_outer` (`one_piece` + `outer`), `top` (`top`), `bottom` (`bottom`), dan `outer` (`outer`).
     - **Idempotensi & Konkurensi:** dijalankan dalam `DB::transaction()` menggunakan `v2_fingerprint` dengan penanganan race condition `UniqueConstraintViolationException` / `QueryException` (`201 Created` dengan `status: 'created'` untuk penyimpanan baru; `200 OK` dengan `status: 'existing'` untuk duplikat).
4. **Verifikasi & Pengujian Terbaru:**
   - [V2OutfitPersistenceTest.php](../../tests/Feature/V2OutfitPersistenceTest.php) (termasuk uji end-to-end `/planner/v2/recommendations` $\rightarrow$ `/outfits/v2` untuk seluruh 7 `outfit_type`, kasus `reasons: []`, penolakan `avoided_materials`, dan fail-closed unresolved `avoided_materials`): **7/7 tests PASS, 124 assertions**.
   - Full PHPUnit suite: **136/136 tests PASS, 979 assertions**.
   - PHP syntax check (`php -l`) dan `git diff --check`: **passed**.
5. **Keterbatasan yang Belum Diselesaikan:**
   - Antarmuka frontend (`recommend.tsx`, `outfits/history.tsx`, `outfits/show.tsx`) belum terintegrasi dengan `POST /outfits/v2` maupun rendering `v2_products` (direncanakan pada Tahap 17/18).
   - Metadata konteks tertentu (`mode`, `weather_source_type`, `weather_tag`) masih diterima dari payload client dan belum diverifikasi ulang oleh server.
   - Material produk pada katalog V2 masih berstatus hasil ekstraksi otomatis vendor, bukan hasil verifikasi laboratorium (kecuali bila `formal_verification_status = ratified`).

### Tahap 16 — API Contract Audit & Integration Preparation (`COMPLETED` — Commit `c202ff9`)

Audit read-only teknis menyeluruh terhadap seluruh lapisan integrasi backend V2 dan frontend. Tidak ada perubahan kode pada tahap ini — hanya dokumentasi dan analisis.

1. **Lingkup Audit:**
   - Seluruh endpoint: `POST /planner/v2/recommendations`, `POST /outfits/v2`, `GET /outfits`, `GET /outfits/{id}`, `POST /feedback`, `PUT /profile/comfort`, dan V0 endpoints.
   - Frontend: `recommend.tsx`, `history.tsx`, `show.tsx`, `comfort-profile/edit.tsx`, `types/skin-aware.ts`, Wayfinder routes.
   - Backend: `V2RecommendationService`, `V2OutfitPersistenceService`, `V2EligibilityGate`, `V2MaterialMatcher`, `MaterialTextNormalizer`, semua controllers, request classes, dan models.

2. **Temuan Kritis (13 kesenjangan teridentifikasi):**
   - 🔴 **GAP-01** (CRITICAL): `recommend.tsx::handleSaveOutfit()` memanggil `POST /outfits` (V0) alih-alih `POST /outfits/v2`. Rekomendasi V2 tidak dapat disimpan dari UI.
   - 🔴 **GAP-02** (CRITICAL): `RecommendationItem` TypeScript type tidak memiliki field V2 (`products[]`, `outfit_type`, `score`, `recommendation_reasons`).
   - 🟠 **GAP-03** (HIGH): Wayfinder belum menghasilkan route type untuk `POST /outfits/v2`.
   - 🟠 **GAP-04** (HIGH): `history.tsx` merender `item.garments[]` saja — outfit V2 tampil kosong.
   - 🟠 **GAP-05** (HIGH): `show.tsx` merender `outfit.garments[]` saja — `outfit.v2_products` tidak dirender meski ada di response.
   - 🟡 **GAP-06** (MEDIUM): `comfort-profile/edit.tsx` tidak memiliki input untuk `preferred_materials`/`avoided_materials`.
   - 🟡 **GAP-07** (MEDIUM): Tidak ada tampilan peringatan `unresolved_material_terms` di UI.
   - 🟡 **GAP-08** (MEDIUM): `FeedbackController` tidak memperbarui `ComfortProfile` (known limitation).
   - Lihat detail lengkap: [`docs/AI/stage-16/INTEGRATION_GAP_ANALYSIS.md`](stage-16/INTEGRATION_GAP_ANALYSIS.md)

3. **Status Backend (READY):**
   - Semua endpoint V2 backend sudah siap: recommendation, persistence, history, detail, feedback, comfort profile.
   - Keamanan: auth, throttle, ownership gate, eligibility re-validation, avoided_materials fail-closed — semua VERIFIED.
   - Baseline: **136 tests, 979 assertions PASS**.

4. **Deliverables Tahap 16:**
   - [`docs/AI/stage-16/API_CONTRACT_AUDIT.md`](stage-16/API_CONTRACT_AUDIT.md) — Tabel kontrak lengkap seluruh endpoint.
   - [`docs/AI/stage-16/DATA_FLOW_MAPPING.md`](stage-16/DATA_FLOW_MAPPING.md) — Diagram alur data end-to-end (Mermaid).
   - [`docs/AI/stage-16/INTEGRATION_GAP_ANALYSIS.md`](stage-16/INTEGRATION_GAP_ANALYSIS.md) — 13 kesenjangan dengan klasifikasi dan prioritas perbaikan.
   - [`docs/AI/stage-16/INTEGRATION_TEST_PLAN.md`](stage-16/INTEGRATION_TEST_PLAN.md) — Rencana pengujian integrasi menyeluruh (60+ test cases).

### Tahap 17 — Frontend V2 Integration (`COMPLETED WITH LIMITATIONS`)

Implementasi integrasi frontend React/TypeScript dengan backend AI Recommendation Engine V2 dan persistence V2 (Tahap 14–16), tanpa mengubah alur V0 maupun skema database yang sudah ada.

1. **Perubahan Utama:**
   - **Tipe TypeScript ([skin-aware.ts](../../resources/js/types/skin-aware.ts)):** Penambahan tipe V2 (`V2RecommendationResponse`, `V2RecommendationItem`, `V2ProductSummary`, `V2ProductDetail`, `V2MaterialSection`, `V2MaterialComponent`, `V2SaveOutfitPayload`, `V2SaveOutfitResponse`, `V2OutfitContext`, `UnresolvedMaterialTerm`, `SavedOutfitDetail`) serta perluasan aditif pada `ComfortProfile` dan `SavedOutfitItem`.
   - **Halaman Perencana V2 ([planner-v2.tsx](../../resources/js/pages/outfits/planner-v2.tsx) & route `GET /planner/v2`):** Menggunakan `fetch` ke `POST /planner/v2/recommendations`, menampilkan `WeatherWidget`, peringatan `unsafe_unresolved_avoided_terms` (`unresolved_material_terms[]`), `verification_notice`, `reasons[]`, `warnings[]`, `missing_data_notices[]`, disclaimer Do-No-Harm non-lab, serta tombol simpan ke `POST /outfits/v2` dengan penanganan `201 Created` (`created`), `200 OK` (`existing`), `422`, `429`, dan `401/403`.
   - **Navigasi V0 $\leftrightarrow$ V2 ([recommend.tsx](../../resources/js/pages/outfits/recommend.tsx)):** Penambahan tautan menuju `/planner/v2` tanpa mengubah alur rekomendasi/simpan V0.
   - **Riwayat & Detail V2 ([history.tsx](../../resources/js/pages/outfits/history.tsx), [show.tsx](../../resources/js/pages/outfits/show.tsx)):** Rendering kondisional berdasarkan `catalog_version === 'v2'` untuk menampilkan badge `Katalog V2`, `outfit_type`, daftar `v2_products`, harga, status verifikasi formal, dan rincian `sections[].components[]` beserta disclaimer ekstraksi vendor, sementara record V0 tetap menggunakan `GarmentCard` dan form `POST /feedback` tetap seragam.
   - **Profil Bahan yang Dihindari ([comfort-profile/edit.tsx](../../resources/js/pages/comfort-profile/edit.tsx)):** Penambahan input tag `avoided_materials` (serta `preferred_materials` pada state `useForm`) yang dikirim ke `PUT /profile/comfort` dengan peringatan eksplisit mengenai istilah `unresolved`.
2. **Hasil Verifikasi:**
   - **PHPUnit Full Suite:** `136/136 tests PASS` (`979` assertions).
   - **Vite Production Build (`npm run build`):** `PASS` (`built in 2.89s`, termasuk bundle `planner-v2`).
   - **TypeScript Check (`npm run types:check`):** `0` error baru pada file Tahap 17 (hanya 1 error pre-existing pada `recommend.tsx:117` di jalur simpan V0).
   - **`git diff --check`:** `PASS`.
3. **Keterbatasan Tahap 17:**
   - Wayfinder route helper `outfits.v2.store` belum di-generate ulang (`planner-v2.tsx` memanggil `'/outfits/v2'` langsung).
   - Input UI `preferred_materials` terpisah belum ditambahkan di `comfort-profile/edit.tsx` (fokus keselamatan pada `avoided_materials`).
   - Uji interaktif browser end-to-end (Playwright/manual) dijadwalkan pada Tahap 18.
   - Lihat laporan lengkap: [`docs/AI/stage-17/STAGE_17_IMPLEMENTATION_REPORT.md`](stage-17/STAGE_17_IMPLEMENTATION_REPORT.md).

### Tahap 17.1 — Integration Hardening (`COMPLETED`)

Audit kontrak dan perbaikan terarah untuk menyelaraskan integrasi frontend V2 dengan kontrak aktual backend sebelum memasuki Stage 18:

1. **Perbaikan Kontrak & Keamanan UI:**
   - **Status Verifikasi Formal ([skin-aware.ts](../../resources/js/types/skin-aware.ts), [planner-v2.tsx](../../resources/js/pages/outfits/planner-v2.tsx), [show.tsx](../../resources/js/pages/outfits/show.tsx)):** Menyelaraskan `V2FormalVerificationStatus` ke `'ratified' | 'not_ratified'` (sesuai `V2EligibilityGate.php`) agar badge tidak merender teks mentah `'not_ratified'`.
   - **Null-Safety Cuaca & Sinkronisasi Aktivitas ([planner-v2.tsx](../../resources/js/pages/outfits/planner-v2.tsx)):** Menambahkan null guard pada `weather.temperature`/`humidity`/`weather_desc`, menggunakan `v2Data?.activity ?? activity` saat simpan, dan meneruskan `missing_data: rec.missing_data_notices ?? []`.
   - **Dukungan Notice V2 pada Detail ([show.tsx](../../resources/js/pages/outfits/show.tsx)):** Memisahkan `items` (objek V0) dan `notices` (string V2) pada `MissingDataAlert`.
   - **Wayfinder Helper ([planner-v2.tsx](../../resources/js/pages/outfits/planner-v2.tsx)):** Menggunakan `generate.url()` dan `store.url()` dari `@/routes/outfits/v2`.
2. **Hasil Verifikasi:**
   - **PHPUnit Full Suite:** `137/137 tests PASS` (`1.039` assertions), termasuk `test_end_to_end_v2_planner_page_save_history_detail_and_v0_compatibility` pada [V2OutfitPersistenceTest.php](../../tests/Feature/V2OutfitPersistenceTest.php).
   - **Vite Production Build (`npm run build`):** `PASS` (`built in 3.05s`).
   - **TypeScript (`npm run types:check`):** `0` error baru (`1` error pre-existing pada `recommend.tsx:117` V0 dipertahankan).
   - **Pengujian Browser Interaktif:** Belum dijalankan (dijadwalkan di Stage 18).
   - Lihat laporan lengkap: [`docs/AI/stage-17.1/INTEGRATION_HARDENING_REPORT.md`](stage-17.1/INTEGRATION_HARDENING_REPORT.md).

### Tahap 18 — Final Integration & Evaluation (`READY WITH LIMITATIONS`)

Integrasi akhir, pengujian browser end-to-end nyata, regression testing, audit keamanan/integritas, dan evaluasi kualitas sistem sebelum PR/rilis:

1. **Browser E2E Testing (`Chrome/153.0.8010.47` via CDP pada server Laravel terisolasi):**
   - **7/7 alur PASS** (`login`, `/profile/comfort`, `/planner/v2`, simpan V2 + idempotensi `Tersimpan!` / `Sudah tersimpan`, `/planner` V0 + simpan V0, `/outfits` history V2+V0, `/outfits/{id}` detail V2 + refresh) dengan `0` console error dan `0` HTTP 4xx/5xx error.
2. **Regression Testing:**
   - **PHPUnit Full Suite:** `137/137 tests PASS` (`1.039` assertions).
   - **Vite Production Build (`npm run build`):** `PASS` (`built in 3.10s`).
   - **TypeScript (`npm run types:check`):** `0` error pada file Stage 17/17.1; `1` error *pre-existing* pada jalur V0 (`recommend.tsx:117`, terkonfirmasi sudah ada pada `c202ff9`).
   - **`git diff --check`:** `PASS`.
3. **Keterbatasan & Status Rilis:**
   - Status: **`READY WITH LIMITATIONS`** (error TS pre-existing di `recommend.tsx:117`, seluruh produk V2 berstatus `valid_unverified` dengan `0` `verified_eligible`, serta belum ada dataset ground-truth klinis untuk `precision@K`).
   - Lihat laporan lengkap: [`docs/AI/stage-18/FINAL_INTEGRATION_EVALUATION_REPORT.md`](stage-18/FINAL_INTEGRATION_EVALUATION_REPORT.md).

### Tahap 19 — Final Code Review & TypeScript Cleanup (`COMPLETED`)

1. **Perbaikan TypeScript (`0` Error):**
   - Mengatasi error pre-existing `TS2322` di [recommend.tsx](../../resources/js/pages/outfits/recommend.tsx#L117) dengan menyelaraskan index signature `MissingDataItem` pada [skin-aware.ts](../../resources/js/types/skin-aware.ts#L162-L169) (`string | number | boolean | string[] | null | undefined`) agar kompatibel dengan `FormDataConvertible` tanpa `any` dan tanpa mengubah perilaku V0.
2. **Audit Diff, Keamanan & Integritas:**
   - Seluruh perubahan lokal Stage 16–19 terverifikasi bersih tanpa kebocoran secret atau kontaminasi V0/V2. File untracked non-proyek `bandit14.key` di root dicatat untuk dikecualikan saat staging/commit.
3. **Hasil Validasi Akhir:**
   - **PHPUnit:** `137/137 PASS` (`1.039` assertions) | **`npm run types:check`:** `0` errors | **`npm run build`:** `PASS` (`5.30s`) | **`git diff --check`:** `PASS`.
   - Lihat laporan lengkap: [`docs/AI/stage-19/FINAL_CODE_REVIEW_REPORT.md`](stage-19/FINAL_CODE_REVIEW_REPORT.md).

### Tahap 20 — Release Preparation & Pre-PR Audit (`READY FOR PR WITH LIMITATIONS`)

1. **Audit Secret & Working Tree:**
   - `bandit14.key` terkonfirmasi untracked, tidak pernah masuk riwayat Git, dan merupakan file lokal non-proyek (wajib dikecualikan via selective staging; `.env` ter-gitignore, `0` file kunci/sertifikat ter-track).
2. **Validasi Final:**
   - **PHPUnit:** `137/137 PASS` (`1.039` assertions) | **`npm run types:check`:** `0` errors | **`npm run build`:** `PASS` (`5.19s`) | **`git diff --check`:** `PASS`.
3. **Deliverables & Keputusan:**
   - Status: **`READY FOR PR WITH LIMITATIONS`** (belum di-stage/commit/push, menunggu persetujuan pengguna).
   - Laporan & Draft PR: [`docs/AI/stage-20/RELEASE_PREPARATION_REPORT.md`](stage-20/RELEASE_PREPARATION_REPORT.md) dan [`docs/AI/stage-20/PULL_REQUEST_DRAFT.md`](stage-20/PULL_REQUEST_DRAFT.md).

---

### Rencana Teknis Tahap Berikutnya — Integrasi Frontend–Backend V2 (Tahap 17–18)

Dokumen rencana kerja ini disusun sebagai acuan eksekusi tahap berikutnya tanpa mengubah kode backend/frontend pada tahap dokumentasi ini:

1. **Audit Kontrak API & Pemetaan Payload:**
   - **`POST /planner/v2/recommendations`** (`OutfitRecommendationController::recommendV2()`):
     - Request: `region_code?`, `activity?`, `category?`, `max_price?`, `strict_price_filter?`, `preferred_colors?`, `preferred_materials?`, `avoided_materials?`.
     - Response root: `status`, `mode` (`'personalized'|'browse'`), `region_code`, `weather`, `weather_tag`, `weather_source_type` (`'actual'|'fallback_mild'`), `activity`, `avoided_preference_safety`, `unresolved_material_terms[]`, `recommendations[]`.
     - Tiap item `recommendations[i]`: `outfit_type`, `products[]` (`product_id`, `product_name`, `category`, `brand`, `price_amount`, `price_currency`, `material_eligibility`, `formal_verification_status`, `source_url`, `image_urls`), `headline`, `reasons[]`, `warnings[]`, `missing_data_notices[]`, `avoided_preference_safety`, `verification_notice`, `evidence[]`.
   - **`POST /outfits/v2`** (`OutfitRecommendationController::storeV2()`):
     - Request (`SaveV2OutfitRequest`): `v2_product_ids` (`recommendations[i].products.map(p => p.product_id)`), `region_code` (dari root), `activity` (dari root), `outfit_type` (dari `recommendations[i].outfit_type`), `mode` (dari root), `weather_source_type` (dari root), `weather_tag` (dari root), `weather_snapshot_id` (`null`/opsional), `recommendation_reasons` (`recommendations[i].reasons`, aturan `present|array`), `missing_data` (`recommendations[i].missing_data_notices`).
     - Response: `201 Created` (`status: 'created'`) atau `200 OK` (`status: 'existing'`), berisi `outfit_id`, `catalog_version: 'v2'`, `selected_v2_product_ids`, `v2_context`.
   - **History & Detail (`GET /outfits`, `GET /outfits/{outfit}`):**
     - `OutfitHistoryController::index()` dan `show()` sudah mengekspos `catalog_version` (`'v0'|'v2'`), `selected_v2_product_ids`, `v2_context`, serta `v2_products` (termasuk `sections[].components[]`) pada `show()`, sementara `garments[]` V0 tetap utuh.
   - **Feedback & Ownership (`POST /feedback`, `DELETE /outfits/{outfit}`):**
     - Terikat pada `outfit_id`; ownership (`$outfit->user_id === $user->id`, `403` jika bukan pemilik) berlaku seragam untuk V0 dan V2.
2. **Kebutuhan Perubahan Frontend (Target Tahap 17/18):**
   - `resources/js/types/skin-aware.ts`: tambahkan tipe V2 secara aditif (`V2RecommendationResponse`, `V2RecommendationItem`, `V2ProductSummary`, `V2SaveOutfitPayload`) dan perluas `SavedOutfitItem` dengan field opsional V2 (`catalog_version`, `selected_v2_product_ids`, `v2_context`, `v2_products`).
   - `resources/js/pages/outfits/recommend.tsx`: tambahkan alur rekomendasi & simpan V2 (memanggil `POST /planner/v2/recommendations` dan `POST /outfits/v2`), tampilkan `unresolved_material_terms`, `warnings[]`, `verification_notice`, serta status `created`/`existing`.
   - `resources/js/pages/outfits/history.tsx` & `resources/js/pages/outfits/show.tsx`: render kondisional berdasarkan `catalog_version === 'v2'` untuk menampilkan `v2_products` + komposisi `sections.components` dan `v2_context`, tanpa mengubah rendering `garments[]` V0 maupun form `POST /feedback`.
   - `resources/js/pages/comfort-profile/edit.tsx`: tampilkan peringatan bila istilah material berstatus `unknown`/`ambiguous` pada saat konfigurasi preferensi.
3. **Error Handling & Kompatibilitas V0:**
   - Tangani `422` (`avoided_materials` ditolak/unresolved, `V2EligibilityGate`, komposisi `outfit_type`), `429` (`throttle:30,1`), `403` (ownership), dan `401` (unauthenticated).
   - Alur V0 (`/planner`, `POST /planner/recommendations`, `POST /outfits`, `selected_garment_ids`, `garments[]`) **wajib tetap berjalan** tanpa perubahan kontrak.
4. **Acceptance Criteria & Daftar Pengujian Integrasi:**
   - **AC1 (End-to-End V2 UI Flow):** User dapat meminta rekomendasi V2, menyimpan outfit ke `POST /outfits/v2`, melihatnya di `/outfits` dan `/outfits/{id}`, serta mengirim feedback via `POST /feedback`.
   - **AC2 (Idempotensi & Safety UI):** Simpan ulang kombinasi identik menampilkan status `existing` (`200`); penolakan `422` (mis. `unresolved_terms` atau `avoided_materials`) ditampilkan jelas ke user tanpa crash.
   - **AC3 (Zero V0 Regression):** Seluruh alur V0 (rekomendasi, simpan, riwayat, detail, feedback) tetap lolos uji tanpa regresi.
   - **AC4 (Verifikasi Teknis):** TypeScript check / `npm run build` bersih, serta full PHPUnit suite (`136+` tests) dan uji integrasi baru seluruhnya `PASS`.

---

## 8. Metode Rekomendasi & Protokol Evaluasi

### 8.1 Metode Rekomendasi MVP (Explainable Rule-Based)

MVP menggunakan pendekatan **explainable, rule-based recommendation** tanpa model ML yang dilatih/di-deploy. Setiap rekomendasi mengevaluasi:
1. Preferensi kenyamanan pengguna (`comfort_profiles`: pemicu sensitivitas & preferensi potongan).
2. Atribut pakaian (`category`, `fit_type`, serta atribut mix-and-match saat diperluas).
3. Karakteristik material (`composition`, `texture`, `weight_class`, `breathability_note`).
4. Kondisi cuaca regional BMKG (`weather_tag`).
5. Aktivitas harian (`campus_work`, `casual_outdoor`, `indoor_ac`, `light_exercise`, `formal`).
6. Hard filtering kenyamanan (`avoid_recommended` pada `MaterialMatchingService` + `OutfitFilterService`), ranking deterministik (`OutfitRankingService`), dan penjelasan transparan (`RecommendationExplanationService`).

> **Batasan Non-Negotiable:** Hard constraint kenyamanan kulit pengguna **tidak boleh pernah dikalahkan** oleh preferensi gaya atau skor estetika.

### 8.2 Rencana Evaluasi

- Bandingkan baseline berbasis cuaca + aktivitas saja melawan recommender *comfort-aware* pada skenario dan katalog yang setara.
- Ukur *expected comfort*, relevansi rekomendasi, dan kejelasan penjelasan (*explanation clarity*), serta catat pemilihan, penggantian, dan penolakan outfit.
- Nyatakan keterbatasan ukuran sampel secara jujur jika evaluasi awal memakai sampel terbatas.

---

## 9. Referensi Teknis

Repositori berikut merupakan **referensi pembelajaran dan inspirasi teknis** semata (tim tidak mengklaim mengadopsi seluruh kode, dataset, atau modelnya):

| Repository | Konsep yang Dipelajari | Tautan |
| :--- | :--- | :--- |
| **CLOSETMIX** | Struktur atribut pakaian | https://github.com/prashith-shetty/closetmix |
| **VAESTA** | Pertimbangan cuaca & kenyamanan dalam rekomendasi | https://github.com/paperniuk/Business-Intelligence-Project |
| **wardrobe-ai** | Deterministic scoring & recommendation explanation | https://github.com/Huilin-Feng/wardrobe-ai |

---

## 14. Implementasi & Evaluasi Menyeluruh P0 PRD AI v1.1 (AI-1 s.d. AI-4)

Seluruh kebutuhan teknis **P0** dari `docs/AI/PRD_AI.md` (Versi 1.1, Status: Draft) diimplementasikan di dalam **monolith Laravel** secara modular dan *rule-based*, tanpa LLM, tanpa deep learning, tanpa microservice Python, tanpa P1/P2, serta tanpa menjadikan `Hybrid 70:30` sebagai arsitektur produksi.

### 14.1 Ringkasan Implementasi AI-1 sampai AI-4

1. **Perbaikan Guardrail & Integritas Data (Prasyarat):**
   - `ComfortProfileController::update()` mempertahankan nilai kolom opsional lama (`strict_exclude_all_layers`, `strict_price_filter`, `max_price`, `preferred_colors`, `avoided_fits`, `breathability_preference`, `notes`) apabila tidak dikirim pada partial update, mencegah penghapusan diam-diam flag keselamatan hard filter.
   - `resources/js/pages/outfits/planner-v2.tsx` (`formatPrice`) tidak lagi memformat `price_currency = null` (ASOS) menjadi `IDR`, melainkan menampilkan nominal disertai keterangan `(mata uang sumber tidak tercatat)`.
   - `notebooks/evaluate_human_annotations.py` diperbaiki agar penyebut `Precision@3` selalu tetap `k = 3`, pembulatan `--tie-rule mean_round` memakai `ROUND_HALF_UP` deterministik, direktori `--out-dir` dibuat otomatis, serta kolom/duplikasi file adjudikasi & cakupan kunci template divalidasi.
2. **AI-3 — Katalog & Atribut Pakaian (`CatalogAttributeNormalizer`, `WarmthWeatherCalculator`):**
   - Memetakan seluruh **12 atribut PRD AI-3** ke kontrak data aktual secara eksplisit dan konsisten pada V2 maupun V0:
     - **Tersedia dari katalog (`catalog`):** `category`, `color_family` (`color_families` V2), `pattern` (WFC; ASOS `unknown`), `fit_type` (WFC/V0; ASOS `unknown`), `material` (V2 `sections[].components[]` / V0 `material.composition`), serta `texture`, `weight_class`, `breathability` (khusus V0 terverifikasi).
     - **Dihitung deterministik (`computed`):** `formality` (token terstruktur eksplisit tanpa tebakan; selain itu `unknown`), `warmth` (enum konsisten strictly `light | moderate | warm | unknown`), dan `weather_suitability` (enum strictly `suitable | caution | unsuitable | unknown`).
     - **Tidak diketahui (`unknown` + tercatat di `missing_data[]`):** `color` mentah pada tabel `v2_products`, `texture`/`weight_class`/`breathability`/`warmth`/`weather_suitability` pada V2 (karena katalog e-commerce tidak memiliki data fisik GSM/tenunan), `fit_type`/`pattern`/`price_currency` yang `null` pada ASOS. Tidak ada atribut kenyamanan yang disimpulkan dari foto maupun nama serat.
3. **AI-1 — Rule-Based Mix & Match (`OutfitHarmonyEvaluator`, `V2RecommendationService`):**
   - Evaluasi kombinasi **warna & pola antar-item** pada outfit multi-potong dengan bobot konfigurasi di `config/recommendation.php` (`harmony_weights`: total rentang `[-3.0, +2.5]`), selalu berada di bawah bobot eksplisit (`material_match_scale = 20.0`, `context_layering_bonus = 5.0`) dan dijalankan setelah seluruh hard filter. Atribut `unknown` bersifat netral (`0` penalti).
   - Dukungan tolak/ganti item pada V2 melalui parameter `exclude_product_ids[]`, hard filter eksplisit `avoided_fits` (memblokir `fitted` tanpa menebak item `fit_type = null`), serta keterhubungan `trigger_preferences` & `breathability_preference` pada cuaca `hot_humid` dan gesekan.
   - Mode pembanding evaluasi PRD Section 7 (`evaluation_mode = 'baseline_weather_activity'` vs `'complete'`): mode baseline menonaktifkan sinyal preferensi lunak (preferred material/color/fit, harmoni, bobot adaptif), **tetapi tetap menegakkan `V2EligibilityGate` serta seluruh hard filter wajib** (`avoided_materials`, `avoided_fits`, `strict_price_filter`, `exclude_product_ids`).
4. **AI-2 — Personalisasi Preferensi Adaptif (`PreferenceAdaptationService`, `RecommendationInteractionController`):**
   - Menyatukan kontrak **5 jenis interaksi** di skema DB, API, layanan, dan pengujian: `selected`, `replaced`, `rejected`, `liked`, `disliked`.
   - Event `replaced` menyimpan relasi eksplisit item asal (`item_identifier`, `attribute_snapshot`) dan item pengganti (`replacement_item_identifier`, `replacement_attribute_snapshot`), memberi delta negatif pada item asal dan delta positif pada item pengganti.
   - Algoritma pembaruan bobot konsisten tanpa retraining: delta dasar (`selected: +0.50`, `liked: +0.75`, `replaced_source: -0.50`, `replaced_target: +0.50`, `rejected: -0.50`, `disliked: -0.75`); penolakan tunggal bersifat ringan (`-0.50`, bukan blokir permanen); penolakan beruntun (`consecutive_negative_count >= 3`) menerapkan langkah `-1.00`; interaksi positif langsung me-reset `consecutive_negative_count = 0` dan memulihkan bobot secara bertahap.
   - Seluruh bobot di-clamp pada `[-3.00, +3.00]` per atribut dan per produk, **tidak pernah mengubah `comfort_profiles` atau hard filter**, dan preferensi eksplisit pengguna selalu mengalahkan bobot adaptif negatif yang bertentangan. Pengguna dapat melihat & me-reset bobot adaptif kapan saja.
5. **AI-4 — Normalisasi Teks Preferensi (`IndonesianTextPreprocessor`, `PreferenceInterpretationService`, `config/preference_lexicon.php`):**
   - Terpisah dari `MaterialTextNormalizer` agar keselamatan lookup bahan tetap fail-closed.
   - Menangani 6 ragam bahasa PRD (formal, informal, singkatan, salah ketik terkendali non-material, ungkapan sehari-hari, ungkapan Jawa) dengan pendelegasian token serat ke `MaterialTextNormalizer`, deteksi negasi berbasis klausa, deteksi kontradiksi/ambiguitas (`needs_confirmation = true`), dan tanpa menebak typo pada istilah bahan kritis (mis. `polyestr` → wajib konfirmasi).
   - Alur stateless pra-simpan (`POST /profile/comfort/interpret`) → pengguna meninjau/mengoreksi → simpan melalui `PUT /profile/comfort`.

### 14.2 Perubahan Database & API

- **Migrasi Additive Baru (3):**
  1. `2026_12_09_000001_add_p0_comfort_attributes_to_comfort_profiles_table.php` (`avoided_fits`, `breathability_preference`).
  2. `2026_12_09_000002_create_recommendation_interactions_table.php` (indeks `(user_id, interaction_type, created_at)` & `(user_id, item_identifier)`).
  3. `2026_12_09_000003_create_user_adaptive_weights_table.php` (indeks unik `(user_id, attribute_type, attribute_value)` + `consecutive_negative_count`).
- **Endpoint Baru & Ekstensi Additive (tersinkron di `public/openapi.yaml`):**
  - `POST /profile/comfort/interpret` (`throttle:30,1`) — interpretasi teks AI-4 stateless.
  - `GET /profile/comfort/adaptive-weights` (`throttle:60,1`) & `DELETE /profile/comfort/adaptive-weights` (`throttle:20,1`) — inspeksi & reset manual bobot AI-2.
  - `POST /recommendations/interactions` (`throttle:60,1`) — pencatatan 5 jenis interaksi AI-2 & pembaruan bobot adaptif atomik.
  - `POST /planner/v2/recommendations` — penambahan opsional `exclude_product_ids[]`, `evaluation_mode`, serta field response additive (`evaluation_mode`, `normalized_attributes`, `attribute_sources`, `missing_data[]`, `harmony_reasons[]`, `adaptive_signals_used[]`).

### 14.3 Hasil Pengujian Aktual & Benchmark

| Pengujian / Evaluasi | Perintah / Lingkup | Hasil Aktual |
|---|---|---|
| **PHPUnit Full Suite (V0 + V2 + P0)** | `php artisan test --no-ansi` | **PASS — `162/162` tests (`1.311` assertions, `5,00 s`)** |
| **Python Data Pipeline Suite** | `python3 -m unittest discover -s data-pipeline -p "test_*.py"` | **PASS — `41/41` tests (`5,41 s`)** |
| **Verifikasi Perbaikan `evaluate_human_annotations.py`** | Uji unit sintetis `P@3` (`k=3`), `ROUND_HALF_UP(2.5)=3`, auto-`mkdir` | **PASS** |
| **TypeScript & Vite Production Build** | `npm run types:check` & `npm run build` | **PASS — `0` TS errors; built in `3,65 s`** |
| **Benchmark 50 Kalimat AI-4** | `tests/Fixtures/preference_normalization_50.json` (`10×` run = `500` panggilan) | **50/50 PASS (`100%`)**: formal `8/8`, informal `9/9`, singkatan `8/8`, typo `8/8`, sehari-hari `8/8`, Jawa `9/9`; exact match kalimat jelas `45/45` (`100%`), konfirmasi kasus ambigu `5/5` (`100%`), *intent inversion* `0%`; latency **`p50 = 0,077 ms`**, **`p95 = 0,109 ms`**, `max = 0,607 ms` |
| **Determinisme, Hard Filter & Personalisasi** | `V2P0IntegrationTest`, `PreferenceAdaptationServiceTest`, + 10× repeat run pada `1.000` produk V2 nyata | **`0` pelanggaran hard filter/gate**, **`100%` output deterministik (10/10 identik)**, bobot adaptif terjaga `[-3,0, +3,0]` pada stress test 20+ penolakan, pemulihan positif terverifikasi, `0` mutasi `comfort_profiles` |
| **Benchmark Performa Runtime (SQLite temp, `1.000` produk V2 nyata / `989` eligible)** | `catalog:import-v2 --limit=1000` (`145,9 ms`) + `V2RecommendationService` & `PreferenceAdaptationService` | - AI-2 `recordInteraction` (`20×`): **`p50 = 1,02 ms`**, **`p95 = 1,51 ms`**<br>- V2 `complete` tanpa bobot adaptif (`10×`): **`p50 = 150,51 ms`**, **`p95 = 152,06 ms`**<br>- V2 `complete` dengan bobot adaptif aktif (`10×`): **`p50 = 220,91 ms`**, **`p95 = 230,58 ms`**<br>- V2 `baseline_weather_activity` (`5×`): **`p50 = 147,83 ms`**, **`p95 = 148,26 ms`** |

### 14.4 Rancangan Evaluasi Pengguna PRD Section 7 & Keterbatasan

- **Desain pengujian siap pakai:** *Within-subject randomized crossover* (`complete` vs `baseline_weather_activity`, urutan diacak 50:50, label tersamar) pada **$N = 10\text{–}20$ responden** untuk 6 parameter PRD (`Expected Comfort 1–5`, `Relevance 1–5`, `Explanation Clarity 1–5`, `Selection Time`, `Replacement Rate`, `Rejection Rate`), dianalisis dengan Wilcoxon signed-rank test + 95% paired bootstrap CI + *rank-biserial effect size* tanpa mengklaim generalisasi populasi.
- **Pemisahan Status Transparan:**
  - **Sudah diimplementasikan:** Seluruh komponen backend/AI P0 (AI-1, AI-2, AI-3, AI-4), 3 migrasi additive, 4 endpoint API baru + ekstensi V2, perbaikan guardrail profil & mata uang, dan perbaikan metrik `evaluate_human_annotations.py`.
  - **Sudah diuji dan lulus:** `162/162` PHPUnit, `41/41` Python unittest, `50/50` benchmark kalimat AI-4, TypeScript check (`0` error), production build Vite, verifikasi perbaikan skrip evaluasi Python, dan benchmark `1.000` produk V2 nyata pada SQLite sementara.
  - **Belum diuji:** Benchmark latency pada **MySQL 8.4 penuh berisi seluruh `28.746` produk V2** (pada `1.000` produk dengan bobot adaptif aktif latency sudah `~221 ms`, sehingga pada 28k produk akan membutuhkan optimasi query SQL pushdown sebelum trafik produksi tinggi); browser E2E ulang untuk alur UI V2 pasca-perubahan `formatPrice`.
  - **Belum terbukti melalui evaluasi pengguna:** Evaluasi komparatif PRD Section 7 pada `10–20` responden (`Expected Comfort`, `Relevance`, `Explanation Clarity`, `Selection Time`, `Replacement Rate`, `Rejection Rate`) **belum dilaksanakan**, dan anotasi relevansi manusia di `notebooks/results/` masih **`0 / 169` terisi** (`Precision@3` & `NDCG@3` belum tersedia). Selain itu, dataset V2 tetap memiliki `verified_eligible = 0`, tidak memiliki data fisik GSM/tenunan, dan `hijab` berada di luar scope rekomendasi aktif MVP.
