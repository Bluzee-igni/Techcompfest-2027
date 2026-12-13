# Arsitektur & Batas Sistem `skinfit-ai`

Dokumen ini menetapkan batas arsitektur, kontrak tanggung jawab, roadmap model, dan aturan integritas evaluasi antara aplikasi utama **Laravel (SkinFit)** dan layanan **Python (`skinfit-ai`)**.

---

## 1. Pembagian Peran Sistem

### Laravel — Source of Truth & Final Safety Boundary
Aplikasi utama Laravel tetap memegang otoritas penuh atas data, keamanan domain kulit, dan transaksi pengguna:
- Menyimpan dan mengelola seluruh data transaksional (pengguna, profil kulit, katalog pakaian, histori rekomendasi, dan *outfit persistence*).
- Menyaring kandidat awal berdasarkan aturan kelayakan (*eligibility*), status verifikasi produk (*verification status*), dan material yang wajib dihindari (*avoided materials*).
- Mengirimkan daftar kandidat yang sudah memenuhi prasyarat keamanan beserta konteks profil yang dibutuhkan ke `skinfit-ai` melalui HTTP internal.
- Melakukan validasi keamanan akhir (*final safety boundary*) terhadap respons `skinfit-ai` sebelum menampilkan hasil atau menyimpan *outfit* ke database.

### Python (`skinfit-ai`) — Stateless Candidate Ranker & Offline AI Workspace
Repository `skinfit-ai` berfungsi sebagai layanan terpisah dengan cakupan tanggung jawab:
- **Online Inference (FastAPI):** Menerima payload kandidat dari Laravel, menghitung skor serta urutan (*ranking*) kandidat secara *stateless*, dan mengembalikan urutan kandidat beserta metadata skor.
- **Offline Pipelines & Research:** Menangani ETL dataset offline, normalisasi taksonomi kategori & material (*taxonomy/material normalization*), *feature engineering*, eksperimen model ranking, dan *evaluation harness*.

---

## 2. Invarian Arsitektur (Hard Boundaries)

1. **Zero Database Access:**
   - `skinfit-ai` **dilarang** mengakses database Laravel secara langsung maupun tidak langsung.
   - Repository ini tidak boleh menambahkan database driver atau ORM (`sqlalchemy`, `pymysql`, `psycopg`, `asyncpg`, dan sejenisnya) maupun variabel kredensial database.
2. **Candidate-Only Ranking:**
   - Pada jalur inferensi, Python **hanya boleh me-ranking kandidat yang dikirim oleh Laravel** di dalam request payload.
   - Python tidak boleh menyisipkan item baru di luar daftar kandidat request dan tidak boleh mengambil alih keputusan *outfit persistence*.
3. **Safety Tetap di Laravel:**
   - Python tidak menggantikan validasi *eligibility*, *avoided materials*, atau *verification status* di Laravel. Kegagalan atau ketidaksediaan layanan Python harus tetap memungkinkan Laravel menjaga keamanan hasil (misalnya fallback ke mekanisme internal Laravel).
4. **Komunikasi Internal Terautentikasi:**
   - `skinfit-ai` hanya diakses secara internal oleh backend Laravel (bukan oleh klien/browser publik) dan disiapkan untuk diverifikasi menggunakan konfigurasi *shared service token* (`SKINFIT_AI_SERVICE_TOKEN`).

```text
[Client / Browser]
        │
        ▼
[Laravel App: Source of Truth & Final Safety Boundary]
  ├─ Query DB, cek verification status, eligibility, avoided materials
  ├─ Kirim kandidat terfilter + konteks profil (HTTP internal + service token)
  │         │
  │         ▼
  │   [skinfit-ai (FastAPI): Stateless Candidate Ranker]
  │     └─ Normalisasi fitur & ranking kandidat payload saja (tanpa akses DB)
  │         │
  │         ▼
  ├─ Validasi ulang safety invariants atas hasil ranking
  └─ Simpan outfit / kembalikan respons ke pengguna
```

---

## 3. Status Model & Urutan Migrasi

| Pendekatan Model | Status Saat Ini | Ketentuan |
| --- | --- | --- |
| **Rule-Based V2** | **Prioritas Migrasi Pertama (Parity Target)** | Wajib dimigrasikan lebih dulu dengan *deterministic parity* terhadap implementasi PHP di Laravel sebelum digunakan pada alur produksi. |
| **Content-Based** | **Eksperimen** | Hanya untuk eksplorasi & perbandingan offline; belum berstatus produksi. |
| **TF-IDF / LSA** | **Eksperimen** | Hanya untuk eksplorasi representasi teks/atribut offline; belum berstatus produksi. |
| **Hybrid** | **Eksperimen** | Kombinasi skor masih tahap riset dan bergantung pada kesiapan komponen dasar serta evaluasi valid. |

---

## 4. Kebijakan Integritas Evaluasi

- **Larangan Klaim Tanpa Ground Truth:** Dilarang mengklaim, mempublikasikan, atau menjadikan metrik efektivitas ranking seperti **Precision@K** atau **NDCG** sebagai bukti performa sebelum tersedia **human relevance labels** yang terverifikasi.
- **Verifikasi yang Diizinkan Sebelum Human Labels Tersedia:**
  - Pengujian *parity* deterministik antara skor/urutan Rule-Based V2 Python dan PHP.
  - Pengujian kontrak skema request/response Pydantic.
  - Pemeriksaan *safety invariants* (misalnya konsistensi ID kandidat input vs output, penanganan tie-breaking deterministik).
  - Analisis kualitas data ETL, cakupan normalisasi material/taksonomi, dan diagnostik distribusi skor.

---

## 5. Batas Tanggung Jawab Modul (`src/skinfit_ai/`)

| Modul | Tanggung Jawab |
| --- | --- |
| `config.py` | Validasi konfigurasi environment runtime (`SKINFIT_AI_*`), termasuk kesiapan konfigurasi `service_token` tanpa parameter koneksi DB. |
| `api/` | FastAPI app factory, endpoint sistem (`/health`), dan nantinya transport HTTP inferensi internal. |
| `schemas/` | Kontrak data Pydantic untuk payload kandidat & profil dari Laravel serta struktur respons ranking. |
| `taxonomy/` | Normalisasi kategori pakaian dan pemetaan nama material mentah ke taksonomi kanonik. |
| `features/` | Ekstraksi dan transformasi fitur dari atribut kandidat serta konteks profil kulit. |
| `ranking/` | Mesin perankingan kandidat: `rule_based_v2` (parity PHP) yang dipisahkan tegas dari modul eksperimen. |
| `etl/` | Utilitas pembersihan dan penyiapan dataset offline berbasis file/ekspor (tanpa query ke DB Laravel). |
| `evaluation/` | Harness pengujian parity dan evaluasi offline yang mematuhi prasyarat *human relevance labels*. |
