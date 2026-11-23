# Laporan Audit Manual Akhir Dataset ASOS

**Direktori:** `~/Downloads/drive-download-20261123T032456Z-1-001/ASOS`  
**Total Record:** **29.757** (`row_number` unik: 29.757)

---

## 1. Ringkasan Hasil Audit

| Status / Kategori | Sebelum Audit Manual | Sesudah Audit Manual | Perubahan | Persentase |
| :--- | :---: | :---: | :---: | :---: |
| **Accepted** | 16.258 | **16.264** | +6 | **54,66%** |
| — `top` | 7.808 | **7.806** | -2 | — |
| — `outer` | 6.196 | **6.203** | +7 | — |
| — `bottom` | 2.254 | **2.255** | +1 | — |
| — `shoes` | 0 | **0** | 0 | — |
| — `hijab` | 0 | **0** | 0 | — |
| **Excluded** | 13.469 | **13.475** | +6 | **45,28%** |
| **Review** | 30 | **18** | -12 | **0,06%** |
| **Total** | **29.757** | **29.757** | **0** | **100,00%** |

- Backup sebelum perubahan audit disimpan di `accepted_pre_audit.json`, `excluded_pre_audit.json`, dan `review_pre_audit.json`.
- Validasi integritas: `accepted + excluded + review = 29.757`, seluruh `row_number` muncul tepat 1 kali, dan tidak ada kategori di luar `{top, outer, bottom, shoes, hijab}`.

---

## 2. Keputusan untuk 30 Produk `review.json`

Dari 30 item pada `review.json` sebelum audit: **12 item** berhasil diputuskan secara jelas dan dipindahkan, sedangkan **18 item** dipertahankan di `review.json` karena masih memerlukan keputusan aturan bisnis.

### A. Dipindahkan ke `outer` (5 item)
| `row_number` | Nama Produk | Alasan |
| :---: | :--- | :--- |
| `30370` | ASOS DESIGN Curve oversized sweat with Paris graphic in green | *Sweat* = sweatshirt (`dt: curve & plus size`). |
| `30374` | South Beach Plus 1/4 zip sweat in cream | *1/4 zip sweat* = sweatshirt (`dt: curve & plus size`). |
| `30513` | ASOS DESIGN Curve love that for you sweat in natural | *Sweat* = sweatshirt (`dt: curve & plus size`). |
| `30573` | South Beach Plus crew neck sweat in brown marl | *Crew neck sweat* = sweatshirt (`dt: curve & plus size`). |
| `30645` | ASOS Weekend Collective Curve zip through borg fleece with monogram | *Zip through borg fleece* = luaran fleece (`dt: curve & plus size`). |

### B. Dipindahkan ke `bottom` (1 item)
| `row_number` | Nama Produk | Alasan |
| :---: | :--- | :--- |
| `18500` | Tommy Jeans Plus co-ord logo waistband cuffed sweatpant in black | *Sweatpant* tunggal (`dt: curve & plus size`). |

### C. Dipindahkan ke `excluded` (6 item)
| `row_number` | Nama Produk | Alasan |
| :---: | :--- | :--- |
| `17032` | ASOS DESIGN Maternity lounge lightweight slubby sweat & short set in green | Set 2 potong (*Includes a sweatshirt and shorts*). |
| `17407` | Mamalicious Maternity nursing short sleeve pjyama set in pink | Set piyama (terdapat typo `"pjyama"` di judul sumber). |
| `18093` | Cotton:On Maternity bump band in black | Aksesori penyangga kehamilan (*elasticated belly band*), bukan busana utama. |
| `18287` | adidas Sportswear teamsport tracksuit in black | Set 2 potong (*Includes a jacket and joggers*). |
| `18636` | Nike Football World Cup 2022 England unisex tracksuit in navy and blue | Set 2 potong (*Includes a track jacket and joggers*). |
| `30522` | ASOS 4505 Curve ski belted ski suit with slim kick leg and faux fur hood | *Ski suit* terusan 1 potong (di luar 5 kategori). |

### D. Dipertahankan di `review.json` (18 item)
- **17 item `corset` / `corset top`** (`row_number`: `17562`, `17573`, `17902`, `18137`, `19551`, `20109`, `20872`, `20873`, `20934`, `21008`, `21311`, `22550`, `22696`, `24183`, `26718`, `26810`, `26985`): terbagi antara korset bergaya lingerie (underwired/lace) dan *going-out corset top* (PU/denim). Membutuhkan keputusan tim apakah masuk `top` atau `excluded`.
- **1 item `co ord` ambigu** (`row_number`: `30301` — *ASOS 4505 Curve icon zip though sweat co ord*): `dt: curve & plus size`, tidak menyebutkan `"sold separately"` maupun apakah berupa 1 potong atau set.

---

## 3. Hasil Pemeriksaan 130 Produk `top` dengan Label/Keyword Knitwear

Seluruh **130** produk `top` yang memiliki keyword/label `Jumpers & Cardigans` / `Sweatshirt` diperiksa berdasarkan nama dan `Product Details`:
- **128 item memang sesuai sebagai `top`** (mayoritas adalah *knitted polo top*, *knitted wrap top*, *knitted vest*, *roll neck knit top*, *fine knit long sleeve top*, dan *mesh shirt* seperti `row=5344` yang salah label `dt=cardigan` di data sumber).
- **2 item salah klasifikasi dan telah diperbaiki ke `outer`:**
  1. `row=4844`: *Polo Ralph Lauren x ASOS exclusive collab wool cropped boxy v-neck **jumer** in cream argyle print* (`dt: jumpers & cardigans`) — typo `"jumer"` pada sumber membuat kata `"Polo"` (brand) memicu `top`.
  2. `row=29607`: *Polo Ralph Lauren co-ord long sleeve half zip in cream* (`dt: hoodies & sweatshirts`) — kata `"Polo"` (brand) memicu `top` padahal produk adalah *half-zip sweatshirt*.

---

## 4. Metode & Hasil Sampling Acak `accepted.json`

- **Metode:** Pengambilan sampel acak berstrata (*stratified random sampling*) dengan `random.seed(42)` sebanyak **30 item per kategori** (`top`, `outer`, `bottom`), total **90 sampel** (~0,55% dari 16.258 item `accepted` sebelum koreksi akhir).
- **Hasil per Kategori:**
  - **`top` (n = 30):** 30 benar, 0 salah (estimasi error sampel: **0%**).
  - **`outer` (n = 30):** 30 benar, 0 salah (estimasi error sampel: **0%**).
  - **`bottom` (n = 30):** 30 benar, 0 salah (estimasi error sampel: **0%**).
- **Total Sampel:** **90 item**, **90 benar**, **0 salah**.
- **Catatan Metodologis:** Meskipun 90/90 sampel acak sesuai, ukuran sampel ini tidak membuktikan akurasi 100% di seluruh 16.264 item (sebagaimana terbukti dari ditemukannya 2 kesalahan pada pemeriksaan menyeluruh 130 item knitwear).

---

## 5. Daftar Kesalahan yang Ditemukan & Rekomendasi Perbaikan

1. **Typo pada Data Sumber:** `"jumer"` (`row=4844`) dan `"pjyama"` (`row=17407`) lolos dari pencocokan keyword eksak. Jika `classify_products.py` dijalankan ulang di masa depan, tambahkan `"pjyama"` ke `EXCLUDED_RULES` dan `"jumer"`/`"sweat"` ke `RULES["outer"]`.
2. **Nama Brand `"Polo Ralph Lauren"`:** Kata `"Polo"` pada nama brand dapat memicu `RULES["top"]` pada item `outer` jika nama item tidak eksplisit menyebut `jumper`/`hoodie`/`sweatshirt` (`row=4844`, `row=29607`). Pastikan `strip_brand_from_name()` juga memproses `"polo ralph lauren"`.
3. **Keterbatasan Kategori:** Kategori `shoes` (**0**) dan `hijab` (**0**) tetap kosong karena tidak ada di katalog sumber ASOS.

---

## 6. Status Akhir Dataset

**SIAP DIGUNAKAN (dengan catatan)** untuk kategori **`top` (7.806)**, **`outer` (6.203)**, dan **`bottom` (2.255)** (total **16.264** item terklasifikasi bersih):
- **18 item** di `review.json` masih memerlukan keputusan manual tim (khususnya batas `corset`/`corset top`).
- Kategori **`shoes`** dan **`hijab`** harus dipasok dari dataset terpisah.
