# SkinFit — Asisten Busana Peka Kulit (*Skin-Aware Fashion Assistant*)

> **TECHCOMFEST 2027 — Web Application Competition**  
> **Domain Solusi:** *Smart Lifestyle & Digital Wellbeing*

**SkinFit** adalah aplikasi web asisten pemilihan busana personal yang membantu pengguna di iklim tropis memilih padu padan pakaian harian berdasarkan **profil kenyamanan kulit**, **karakteristik serat kain**, **prakiraan cuaca lokal real-time BMKG**, serta **konteks aktivitas harian**—dengan penjelasan yang transparan (*explainable rule-based*) dan tanpa tebak-tebakan.

> **Penegasan Posisi Non-Medis (Prinsip *Do-No-Harm*):**  
> SkinFit dirancang murni sebagai asisten kenyamanan sandang dan literasi bahan tekstil sehari-hari. Sistem ini **bukan alat diagnosis medis**, tidak mendeteksi penyakit kulit maupun reaksi klinis, tidak memberikan klaim terapi, tidak mengeluarkan skor persentase kecocokan semu, dan tidak menjanjikan jaminan medis absolut atas bahan tertentu.

---

## 1. Tautan Live & Panduan Uji Coba Juri

| Sumber Daya | Tautan / Keterangan |
| --- | --- |
| **Aplikasi Web Live** | [`https://skinaware.kradev.my.id`](https://skinaware.kradev.my.id) |
| **Dokumentasi API (Swagger UI)** | [`https://skinaware.kradev.my.id/docs`](https://skinaware.kradev.my.id/docs) *(spesifikasi OpenAPI: [`/openapi.yaml`](https://skinaware.kradev.my.id/openapi.yaml))* |

### Kredensial Akun Demo Terverifikasi (Live Production)

Akun berikut sudah aktif, terverifikasi (`email_verified_at` terisi), dan memiliki profil kenyamanan awal di lingkungan produksi:

| Field | Nilai | Catatan |
| --- | --- | --- |
| **Email** | `demo@skinaware.test` | Siap digunakan langsung di halaman `/login` |
| **Password** | `SkinFitDemo2026!` | Telah terverifikasi di server live produksi |
| **Status Profil** | Terisi (*Profil Kenyamanan & Wilayah Default BMKG aktif*) | Dapat diubah bebas selama pengujian juri |

> **Catatan Registrasi & Instalasi Lokal:**  
> - Juri juga dipersilakan mendaftar akun baru di `/register` (kata sandi minimal **8 karakter**) dan akan langsung diarahkan ke `/onboarding` untuk menguji alur pengguna baru dari nol tanpa terblokir verifikasi email.  
> - Untuk instalasi **lokal** menggunakan seeder (`php artisan db:seed`), password default akun `demo@skinaware.test` adalah `password`.

### Alur Cepat Uji Coba Juri (6 Langkah — ±3 Menit)

1. **Masuk atau Daftar (`/login` → `/onboarding`):**  
   Login menggunakan `demo@skinaware.test` / `SkinFitDemo2026!`, atau buat akun baru lewat `/register` untuk mencoba **Kuis Onboarding Interaktif** termasuk fitur interpretasi teks preferensi Bahasa Indonesia (*AI-4*).
2. **Eksplorasi Dashboard & Detail Drawer (`/dashboard`):**  
   Amati kartu cuaca real-time BMKG sesuai kota aktif, **Catatan Asisten Hari Ini**, dan 5 chip aktivitas (*Kasual*, *Kerja / Kampus*, *Ruangan AC*, *Olahraga*, *Formal*). Geser carousel 5 rekomendasi outfit, lalu klik kartu untuk membuka **Detail Combo Drawer** (chip bahan, alasan lengkap, simpan langsung, & tautan ke editor).
3. **Ubah Bagian / Mix & Match (`/planner/v2/customize` & `/outfits/{id}/customize`):**  
   Ganti tiap slot busana (*atasan*, *bawahan*, *luaran*, atau *one-piece*) memakai 2 tab sumber item: **Dari Koleksi Tersimpan** dan **Alternatif Katalog**, ditemani **komentar asisten reaktif** yang mengevaluasi keselarasan kain, aktivitas, dan cuaca kota aktif.
4. **Simpan & Check-in Kenyamanan F5 (`/outfits` & `/outfits/{id}`):**  
   Simpan kombinasi ke riwayat, buka halaman detail `/outfits/{id}`, lalu isi **Check-in Kenyamanan (F5)** secara sukarela (status rasa nyaman serta alasan fisik seperti sensasi panas atau gesekan kain). Check-in dicatat terpisah dan **tidak** menimpa profil utama pengguna secara paksa.
5. **Uji Adaptivitas Profil & Deteksi Lokasi (`/profile/comfort`):**  
   Ubah pemicu kenyamanan kulit, preferensi potongan, atau bahan yang ingin dihindari, atau tekan **Deteksi Lokasi** (penghitungan wilayah BMKG terdekat memakai rumus Haversine **100% lokal di browser** tanpa mengirim koordinat GPS ke server). Kembali ke `/dashboard` untuk melihat rekomendasi langsung menyesuaikan profil baru.
6. **Literasi Bahan Terbuka (`/materials` & `/materials/{id}`):**  
   Pelajari **252 entri bahan kain** (12 material dasar terkurasi + 240 entri tekstil iklim tropis Indonesia), lengkap dengan tekstur, daya serap udara, panduan perawatan, rujukan sumber terbuka (Wikipedia & foto CC0 lokal), serta penanda transparansi kelengkapan sumber.

---

## 2. Fitur Utama & Arsitektur Sistem

### Ringkasan Fitur Terimplementasi

| Kode / Modul | Nama Fitur | Fungsi Utama |
| --- | --- | --- |
| **F1 + AI-4** | **Profil Kenyamanan & Onboarding** (`/onboarding`, `/profile/comfort`) | Menangkap pemicu ketidaknyamanan (panas/lembap, tekstur kasar, gesekan), preferensi potongan/siluet, bahan disukai & dihindari, cakupan katalog (`all` / `women` / `unisex`), serta prapemrosesan & interpretasi teks Bahasa Indonesia (`POST /profile/comfort/interpret`). |
| **F2** | **Katalog & Pencocokan Bahan Terbuka** (`/materials`, `/materials/{id}`) | Eksplorasi 252 material tekstil dan mesin pencocokan (`compatible`, `partial`, `avoid_recommended`, `insufficient_data`) berbasis komposisi serat, bobot kain, dan sirkulasi udara. |
| **F3** | **Integrasi Cuaca Lokal BMKG & Geolocation** (`/internal/weather/{adm4Code}`) | Prakiraan cuaca resmi BMKG untuk 27 wilayah `adm4` Indonesia dengan caching & lock anti-lonjakan request, dipadukan tombol **Deteksi Lokasi** Haversine lokal di browser. |
| **F4 + AI-1/2/3** | **Planner Outfit V2, Carousel & Mix-and-Match** (`/dashboard`, `/planner/v2`, `/outfits/*/customize`) | Pembentukan kombinasi *top + bottom (+ outer opsional)* atau *one-piece*, filter kelayakan ketat (*fail-closed Eligibility Gate* & `LightExerciseEligibility`), rotasi diversitas, Drawer Detail di Dashboard, serta editor **Mix & Match** 2 tab. |
| **F5** | **Riwayat Outfit & Check-in Kenyamanan** (`/outfits`, `/outfits/{id}`, `/feedback`) | Penyimpanan kombinasi outfit idempoten dengan anti-duplikat fingerprint serta formulir Check-in Kenyamanan sukarela pasca-pakai. |
| **UX Deterministik** | **Komentar Asisten Kontekstual** (`resources/js/lib/skinfit-commentary.ts`) | Modul TypeScript lokal (0 latensi jaringan, tanpa panggilan LLM eksternal) yang menyusun *Catatan Asisten Hari Ini* dan evaluasi singkat *Selaras dengan Profil* / *Catatan Bahan & Cuaca* yang sinkron dengan kota aktif pengguna. |

### Diagram Arsitektur Sistem

```mermaid
flowchart LR
    Browser["Browser Pengguna<br/>React 19 + Inertia.js v3<br/>+ Geolocation Haversine Lokal"]
    Proxy["Reverse Proxy HTTPS"]
    App["Monolith Web Utama<br/>Laravel 13 + FrankenPHP<br/>Eligibility Gate, Auth, Cache"]
    DB[("MySQL 8.4<br/>Users, Profiles, Regions 27,<br/>Materials 252, V2 Catalog 2.500+")]
    BMKG["API Prakiraan Cuaca BMKG<br/>api.bmkg.go.id"]
    Sidecar["Sidecar AI Stateless<br/>FastAPI skinfit-ai (Python 3.12)<br/>Rule-Based Ranking V2"]

    Browser -->|HTTPS / Inertia| Proxy --> App
    App <--> DB
    App -->|Fetch + Cache Lock| BMKG
    App -->|X-Service-Token + Fallback Lokal| Sidecar
```

### Penyelarasan Arsitektur & Sidecar `skinfit-ai`

1. **Explainable Rule-Based (Bukan *Black-Box* ML):** Pemeringkatan kandidat V2 berjalan secara deterministik berdasarkan kecocokan serat, bobot kontak kulit (*contact likelihood*), preferensi potongan, aktivitas, serta kondisi cuaca BMKG, sehingga setiap kombinasi selalu menyertakan alasan terstruktur yang dapat ditelusuri.
2. **Pemisahan Modular dengan Fallback Penuh:** Mesin pemeringkatan V2 dipisahkan ke sidecar stateless FastAPI (`skinfit-ai`, `POST /api/v1/rank` dan `POST /api/v1/profile/infer`) tanpa akses database langsung. **Laravel memegang kendali penuh** atas autentikasi, katalog, *fail-closed Eligibility Gate* (`V2EligibilityGate`), dan pemblokiran mutlak `avoided_materials`. Jika sidecar tidak aktif, timeout, atau versi taksonomi tidak cocok, Laravel otomatis beralih ke mesin *rule-based V2 fallback* internal tanpa mengganggu pengalaman pengguna.

### Tech Stack (Sesuai `composer.json` & `package.json`)

| Lapisan | Teknologi & Versi Aktual |
| --- | --- |
| **Backend & Runtime** | PHP `^8.4`, Laravel Framework `^13.17`, Laravel Fortify `^1.37.2`, Inertia Laravel `^3.0`, Laravel Wayfinder `^0.1.14`, FrankenPHP (`dunglas/frankenphp:1-php8.4`), MySQL `8.4` |
| **Frontend** | React `^19.2.0`, TypeScript `^5.7.2`, `@inertiajs/react` `^3.0.0`, Tailwind CSS `^4.0.0`, Radix UI, Motion `^14.14.0`, Sonner `^2.0.0`, Lucide React `^0.475.0`, Vite (`vite-plus` `1.4.0`) |
| **Sidecar AI (`skinfit-ai`)** | Python `>=3.12`, FastAPI `>=0.115.0`, Pydantic `>=2.10.0`, Uvicorn `>=0.34.0` |
| **Quality & Testing** | PHPUnit `^12.5.23`, Larastan / PHPStan `^3.9`, Laravel Pint `^1.27`, TypeScript `tsc --noEmit` |

---

## 3. Prinsip Keamanan, Privasi (UU PDP) & *Do-No-Harm*

* **Non-Medis & Kejujuran Data:** Seluruh antarmuka bebas dari istilah diagnosis, terapi, atau klaim klinis. `V2EligibilityGate` menerapkan mekanisme *fail-closed*: produk yang belum lolos syarat kelayakan tidak dapat direkomendasikan, sementara produk hasil ekstraksi otomatis (`valid_unverified`) tetap ditandai transparan berbeda dari data terverifikasi.
* **Kontrol Akses Anti-IDOR:** Seluruh mutasi dan pembacaan sumber daya milik pengguna dilindungi oleh **Laravel Policies** (`OutfitPolicy`, `FeedbackPolicy`, `ComfortProfilePolicy`) yang memverifikasi kecocokan `$user->id`.
* **Keamanan Transpor & Autentikasi:** `TrustProxies` dikonfigurasi di `bootstrap/app.php` dan `URL::forceScheme('https')` aktif di lingkungan produksi (`AppServiceProvider`), ditambah dukungan **Two-Factor Authentication (2FA)** dan **Passkeys** (`@laravel/passkeys`) melalui Laravel Fortify.
* **Rate Limiting Terukur:** Pembatasan frekuensi request aktif pada autentikasi (`login`: 5/menit, `two-factor`: 5/menit, `passkeys`: 10/menit) serta middleware `throttle` (`20–60` request/menit) pada endpoint interpretasi profil, cuaca BMKG, generator rekomendasi V2, penyimpanan/pembaruan outfit, dan feedback.
* **Privasi Lokasi & Penghapusan Data (*UU PDP-Aligned*):** Fitur **Deteksi Lokasi** memproses koordinat GPS secara **100% lokal di browser** hanya untuk mencocokkan kode wilayah BMKG (`adm4_code`) terdekat dan tidak mengirimkan koordinat presisi pengguna ke server. Skema database juga menerapkan `cascadeOnDelete()` pada tabel profil, riwayat outfit, check-in, interaksi, bobot adaptif, dan passkeys saat pengguna menghapus akun.

---

## 4. Panduan Instalasi Lokal & Pengujian Otomatis

### Prasyarat

* **PHP** `>= 8.4` (ekstensi `pdo_sqlite`/`pdo_mysql`, `mbstring`, `intl`, `bcmath`, `zip`)
* **Composer** `v2`
* **Node.js** `>= 22` & **npm**

### Langkah Setup Lokal (Mode SQLite Cepat)

```bash
# 1. Clone repositori utama
git clone https://github.com/Bluzee-igni/Techcompfest-2027.git
cd Techcompfest-2027

# 2. Instal dependensi PHP & Node.js
composer install
npm install

# 3. Salin konfigurasi lingkungan & generate application key
cp .env.example .env
php artisan key:generate

# 4. Siapkan database SQLite & jalankan migrasi + seeder awal
# (Sesuaikan path database/database.sqlite bila belum ada)
touch database/database.sqlite
php artisan migrate --seed

# 5. Sinkronkan 240 entri bahan tekstil terbuka Indonesia
php artisan materials:sync-open-resources

# 6. Generate rute bertipe Wayfinder & jalankan server pengembangan
php artisan wayfinder:generate --with-form
composer run dev
```

*Opsional:* Jika memiliki berkas katalog terpadu V2 (`storage/app/datasets/unified/processed/result_unified_data_v2.json`), jalankan `php artisan catalog:import-v2` (dapat dibatasi dengan `--limit=2500`).  
*Akun demo lokal hasil seeder:* `demo@skinaware.test` / `password`.

### Menjalankan Pemeriksaan Kode & Pengujian Otomatis

```bash
# Validasi tipe TypeScript & build aset produksi
npm run types:check
npm run build

# Pemeriksaan gaya kode Laravel & analisis statis
./vendor/bin/pint --test
composer run types:check

# Menjalankan seluruh test suite dengan SQLite in-memory
DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --compact
```

**Hasil Verifikasi Aktual Codebase:**
* `DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --compact` → **`358 passed`**, `14 skipped` *(test khusus kompatibilitas MySQL yang juga diuji pada CI Ubuntu + MySQL 8.4)*, **`0 failed`** (`372` test total, `2.822` assertions).

---

## 5. Struktur Direktori Inti

```text
Techcompfest-2027/
├── app/
│   ├── Console/Commands/       # ImportV2CatalogCommand, SyncOpenMaterialsCommand, PreparePilotEvalDbCommand
│   ├── Enums/                  # Backed enums sebagai single source of truth kontrak API & domain
│   ├── Http/Controllers/       # ComfortProfile, Material, Weather, OutfitRecommendation, OutfitHistory, Feedback
│   ├── Models/                 # User, ComfortProfile, Material, Garment, Region, V2Product, Outfit, Feedback
│   ├── Policies/               # Kontrol kepemilikan Anti-IDOR (OutfitPolicy, FeedbackPolicy, ComfortProfilePolicy)
│   └── Services/               # Normalization (AI-4), Recommendation/V2, Python Adapter, Weather (BMKG)
├── config/                     # Konfigurasi aplikasi, Fortify, lexicon preferensi, & skinfit_python sidecar
├── database/
│   ├── data/                   # Dataset seed baseline: materials.json (12), garments.json (18), regions.json (27)
│   ├── migrations/             # 23 berkas migrasi skema relasional & katalog V2 terindeks
│   └── seeders/                # DatabaseSeeder (demo@skinaware.test), MaterialSeeder, GarmentSeeder, RegionSeeder
├── docker/ & infra/            # Konfigurasi FrankenPHP multi-stage container & compose template
├── public/                     # openapi.yaml & aset terkompilasi Vite
├── resources/js/               # Frontend React 19 + Inertia v3 + komponen editorial & skinfit-commentary.ts
├── routes/                     # web.php (F1–F5, /docs, /openapi.yaml) & settings.php
└── tests/                      # Feature & Unit tests PHPUnit (372 total test cases)
```

---

## 6. Roadmap Pengembangan Pasca-MVP

Berdasarkan batas ruang lingkup arsitektur produk (*MVP fokus penuh pada F1–F5 & AI-1 s.d. AI-4*), pengembangan lanjutan dirancang bertahap dengan gerbang evaluasi:

1. **P1 — Pengenalan Pakaian Berbasis Gambar (*Clothing Image Recognition*):** Memungkinkan pengguna memotret busana untuk mengenali jenis dan siluet item secara berbantu sebelum dikonfirmasi ke daftar pakaian.
2. **P2 (F6–F8 — Pasca-MVP):**
   * **F6 — Referensi Nada Kulit (*Visual Skin Tone Assist*):** Opsi visual terpisah (mis. skala *Monk Skin Tone* untuk avatar/inspirasi tampilan) yang terisolasi ketat agar tidak pernah dijadikan aturan medis ataupun *hard filter* kenyamanan fisik.
   * **F7 — Referensi Bentuk Wajah (*Face Shape Styling Assist*):** Pemilihan bentuk wajah opsional untuk inspirasi gaya garis leher dan kerudung sebagai preferensi estetika tambahan tanpa klaim kecocokan mutlak.
   * **F8 — Ekspansi Katalog & Kategori Hijab:** Penambahan kategori busana khusus beserta dataset atribut tekstil dan gaya pemakaian yang tervalidasi pasca-MVP setelah uji pengguna skala penuh.

---

## 7. Tim Pengembang

**Tim Pengembang SkinFit — TECHCOMFEST 2027**

| Kontributor / Anggota | Peran Utama |
| --- | --- |
| **Bluzee-igni** *(GitHub Contributor)* | Arsitektur Backend Laravel 13, Integrasi Kontrak API, Keamanan & DevOps |
| **Nathaviela Thalita (`nathavielathalitaaa`)** *(GitHub Contributor)* | Data Pipeline, Kurasi Taksonomi Bahan, Mesin Rekomendasi & Sidecar `skinfit-ai` |
| **[Anggota 3 — UI/UX & Riset Produk]** | Desain Antarmuka Figma, Riset Kenyamanan Pengguna & Dokumentasi |
