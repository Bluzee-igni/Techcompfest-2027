# Laporan Evaluasi Akhir Klasifikasi Dataset ASOS

**Input:** `processed/extracted_details.json` (**29.757** produk)  
**Script:** `pipeline/classify_products.py` (backup versi lama: `pipeline/classify_products.py.bak`)  
**Catatan:** Evaluasi ini didasarkan pada pemeriksaan otomatis terhadap metadata (`data.name` dan `extracted.Product Details`), bukan audit manual seluruh 29.757 item; sehingga tidak mengklaim akurasi 100%.

---

## 1. Ringkasan Status & Persentase

| Status | Sebelumnya | % Sebelumnya | Terbaru | % Terbaru | Perubahan |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Accepted** | 16.296 | 54,76% | **16.258** | **54,64%** | -38 |
| **Excluded** | 13.186 | 44,31% | **13.469** | **45,26%** | +283 |
| **Review** | 275 | 0,92% | **30** | **0,10%** | -245 |
| **Total** | **29.757** | **100,00%** | **29.757** | **100,00%** | **0** |

**Validasi Integritas Data:**
- `accepted + excluded + review = 16.258 + 13.469 + 30 = 29.757` (sesuai total input).
- Total `row_number` unik: **29.757** (tidak ada record hilang maupun terhitung dua kali).
- Kategori tidak valid di `accepted.json`: **0**.

---

## 2. Distribusi Kategori `accepted` (Sebelum vs. Sesudah)

| Kategori | Sebelumnya | Terbaru | Perubahan | Keterangan |
| :--- | :---: | :---: | :---: | :--- |
| **`top`** | 10.179 | **7.808** | -2.371 | Pemindahan item knitwear/outer (`cardigan`, `hoodie`, `sweatshirt`, `sweater`, `jumper`) ke `outer`, masuknya 48 item `Tommy Jeans` dari `bottom`, serta dikeluarkannya item `pyjama`/`bodysuit`/`sports bra` ke `excluded`. |
| **`outer`** | 3.785 | **6.196** | +2.411 | Penambahan item `cardigan`, `hoodie`, `sweatshirt`, `sweater`, `jumper`, `kimono`, `mac`, serta item `review` berprefiks ukuran (`tall cardigan`, `plus-size coat`, dll.). |
| **`bottom`** | 2.332 | **2.254** | -78 | Keluarnya 53 item non-bottom `Tommy Jeans` dan 3 `pyjama set`, ditambah item `bottom` dari `review` (`plus-size shorts`, `skort`, `skirt`). |
| **`shoes`** | 0 | **0** | 0 | Tidak tersedia di dataset ASOS ini. |
| **`hijab`** | 0 | **0** | 0 | Tidak tersedia di dataset ASOS ini. |
| **Total Accepted** | **16.296** | **16.258** | **-38** | |

---

## 3. Kesalahan Klasifikasi yang Berhasil Diperbaiki

1. **Tabrakan Nama Brand `"Tommy Jeans"` pada Kategori `bottom`:**
   - Sebelumnya: **53** produk atasan/luaran bermerek *Tommy Jeans* salah masuk ke `bottom` karena kata `"Jeans"`.
   - Sesudah: **0** item non-bottom *Tommy Jeans* di `bottom` (**48** masuk ke `top`, sisanya ke `outer` sesuai tipe item).
2. **Pemisahan `outer` vs `top` untuk Knitwear & Outerwear:**
   - `cardigan`, `cardi`, `hoodie`, `sweatshirt`, `sweater`, `jumper`, `kimono`, dan `mac` kini dipetakan ke `outer` (termasuk `shrug top` yang tetap dipertahankan di `top`).
3. **Kebocoran Item `excluded` ke `accepted.json`:**
   - Sebelumnya: **40** item berlabel `Product Details` `pyjama set`, `sports bra`, `bodysuit`, `night dress`, `beach cover-up`, `shirt dress`, `plus-size dress` lolos ke `accepted.json`.
   - Sesudah: **0** item dengan `Product Details` kategori `excluded` di `accepted.json`.
4. **Penanganan `co-ord`:**
   - Produk `co-ord` tunggal tidak lagi otomatis dibuang (**1.691** item tunggal berlabel `co-ord` dipertahankan di `accepted`, **84** set lengkap masuk `excluded`, **4** di `review`).
5. **Pengurangan Antrean `review.json` (275 → 30 item):**
   - Dari 275 item di `review_previous.json`: **59** masuk `outer`, **18** masuk `bottom`, **11** masuk `top`, **158** masuk `excluded`, dan **29** tetap di `review` (+1 item baru dari `co-ord`).

---

## 4. Temuan yang Masih Ada & Contoh Produk Ambigu

### A. Kasus Perbatasan di `accepted.json`
- **130 item di `top` masih memiliki kata/label terkait knitwear (`Jumpers & Cardigans`)**, umumnya karena judul memakai kata kategori atasan (*"knitted polo top"*, *"knitted vest"*) tanpa menyebut `cardigan`/`hoodie`/`sweater` di nama produk, sehingga aturan nama (`top`) lebih dulu cocok sebelum fallback `Product Details`.

### B. 30 Item yang Masih Berada di `review.json`
1. **Corset / Corset Top (17 item):**
   - Contoh: *ASOS DESIGN Shelly lace underwired corset* (`row=17562`, `dt=corset`), *ASOS DESIGN halter neck PU corset* (`row=19551`, `dt=corset top`). Ambigu antara atasan fashion vs. lingerie.
2. **Label `Product Details` Generik `curve & plus size` (7 item):**
   - Contoh: *Tommy Jeans Plus co-ord logo waistband cuffed sweatpant* (`row=18500`), *ASOS DESIGN Curve oversized sweat* (`row=30370`), *ASOS 4505 Curve ski belted ski suit* (`row=30522`).
3. **Label `maternity` / `sportswear` / `loungewear` (6 item):**
   - Contoh: *Mamalicious Maternity nursing short sleeve **pjyama** set* (`row=17407`, typo `"pjyama"` di judul sumber), *Cotton:On Maternity bump band* (`row=18093`), *adidas Sportswear teamsport tracksuit* (`row=18287`).

---

## 5. Keterbatasan Dataset (`shoes` dan `hijab`)

- **`shoes` (0 item):** Dataset ASOS yang diekstrak ini memang tidak memuat katalog sepatu (hanya 4 kecocokan kata insidental pada celana/piyama seperti *flat sequin flare trousers* dan *shoe split jeans*).
- **`hijab` (0 item):** Tidak ada item hijab/kerudung/headscarf pada seluruh 29.757 produk (hanya 5 item *kaftan* yang seluruhnya *dress* / *beach cover-up*).

---

## 6. Rekomendasi untuk Tahap Berikutnya

1. **Keputusan Bisnis untuk 30 Item `review.json`:** Putuskan secara manual apakah 17 item `corset`/`corset top` masuk `top` atau `excluded`, serta klasifikasikan 7 item `curve & plus size` dan keluarkan item `pjyama` (typo) / `bump band` / `ski suit`.
2. **Penanganan 130 Item Knitwear di `top`:** Tinjau sampel 130 item ber-`Product Details` `Jumpers & Cardigans` yang masuk `top` untuk memastikan batas antara *knitted top/polo* vs. *sweater/jumper* sesuai kebutuhan mix-and-match.
3. **Sumber Data Terpisah untuk `shoes` & `hijab`:** Lengkapi kategori `shoes` dan `hijab` dari katalog lain (misalnya `womens-fashion-catalog` untuk `shoes`, serta kurasi khusus untuk `hijab`).
