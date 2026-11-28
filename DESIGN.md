# DESIGN.md — Skin-Aware Fashion Assistant Design System

> **Single Source of Truth Visual** untuk **Skin-Aware Fashion Assistant** (Monorepo `Techcompfest-2027`).
> Seluruh halaman publik, autentikasi, error states, dan pembaruan halaman internal wajib merujuk pada dokumen ini.

---

## 1. Status Ekstraksi Figma & Alur Pembaruan (Read-Only)

- **Sumber Desain:** [TechCompFest2027 (Figma)](https://www.figma.com/design/BvfJCtmkjWfvDOBV9Mudws/TechCompFest2027?node-id=0-1&p=f&t=QuhkGvoTC000XQYv-0) (`fileKey: BvfJCtmkjWfvDOBV9Mudws`, `rootNode: 0:1`).
- **Status Akses saat Pembuatan:** Environment MCP hanya menyediakan tool read-only `flowbite:convert-figma-to-code` tanpa `FIGMA_ACCESS_TOKEN` yang aktif di environment lokal, serta tanpa server MCP Figma khusus (`get_figma_data` / `download_figma_images`). Sesuai aturan fallback terukur Fase 0–1, seluruh token visual di bawah ini menggunakan **token terkalibrasi resmi** dari spesifikasi desain editorial dan telah diverifikasi rasio kontras WCAG AA via `antislop-contrast`.
- **Panduan Update dari Figma (Strict Read-Only Workflow):**
    1. Pastikan `FIGMA_ACCESS_TOKEN` bertipe **read-only** telah disetel di konfigurasi MCP lokal sebelum menarik pembaruan.
    2. Gunakan hanya tool read-only (misal `convert-figma-to-code` atau `get_figma_data` / `download_figma_images`) pada node target `Landing Page` atau `Autentikasi`. **Dilarang keras** memanggil tool write/mutate apa pun ke file Figma desainer.
    3. Tempatkan aset gambar final yang diunduh pada slot yang sudah disediakan:
        - `public/images/hero-showcase.webp` → `HeroVisualSlot` (`Landing Page`)
        - `public/images/auth-showcase.webp` → `AuthVisualSlot` (`Autentikasi`)
        - `public/images/rec-linen.webp`, `public/images/rec-poplin.webp`, `public/images/rec-tencel.webp` → `RecommendationVisualSlot`
    4. Bila warna atau tipografi di Figma diperbarui, perbarui token di blok `@theme` pada `resources/css/app.css` dan catat di tabel token pada dokumen ini.

---

## 2. Identitas Visual & Prinsip Do-No-Harm

- **Karakter:** _Warm Editorial Minimalism / Calm Tactile Luxury_ — hangat, lapang, menenangkan, taktil, dan ramah bagi pengguna dengan sensitivitas kulit.
- **Anti-Klinis (Do-No-Harm):** Menghindari tampilan steril menyerupai aplikasi rumah sakit/apotek. Tidak ada klaim diagnosis, alergi, atau terapi medis. Atribusi cuaca wajib mencantumkan **"Sumber data cuaca BMKG"**.

---

## 3. Color Tokens & Verified WCAG Contrast

Seluruh pasangan warna teks utama & status telah lolos verifikasi kontras WCAG 2.1 Level AA (`>= 4.5:1` teks normal, `>= 3.0:1` teks besar):

| Token                 | Hex       | Peran Semantik                                              | Kontras Terverifikasi                                               |
| :-------------------- | :-------- | :---------------------------------------------------------- | :------------------------------------------------------------------ |
| `--color-navy`        | `#1B2436` | Primary Brand, Tombol Utama, Teks Primer (Ink)              | `15.53:1` di `#FFFFFF`, `13.65:1` di `#F4F0E7`                      |
| `--color-navy-hover`  | `#121926` | State hover/active tombol utama                             | `17.5:1+` di `#FFFFFF`                                              |
| `--color-canvas`      | `#FFFFFF` | Latar kanvas utama, navbar, panel form kanan                | Base canvas                                                         |
| `--color-linen`       | `#F4F0E7` | Warm Linen — Hero section, Showcase Rekomendasi, Error Page | Base warm surface                                                   |
| `--color-mist`        | `#EAEFF4` | Cool Mist — Panel visual kiri halaman Autentikasi           | Base cool surface                                                   |
| `--color-ivory`       | `#FFFEFA` | Warm Ivory — Permukaan kartu elevated di atas Linen/Mist    | Soft card surface                                                   |
| `--color-ink`         | `#1B2436` | Teks judul dan isi utama                                    | `13.42:1` di `#EAEFF4`                                              |
| `--color-ink-muted`   | `#5B6577` | Teks sekunder, subjudul, caption, label atribut             | `5.88:1` di `#FFFFFF`, `5.17:1` di `#F4F0E7`, `5.08:1` di `#EAEFF4` |
| `--color-border-warm` | `#E6E1D6` | Border halus di atas latar putih / warm linen               | Subtle separator                                                    |
| `--color-border-cool` | `#D8DEE6` | Border input form & panel cool mist                         | Input outline                                                       |

### Status Semantik Bahan & Rekomendasi

| Status                       | Label            | Latar     | Border    | Teks      | Kontras WCAG           |
| :--------------------------- | :--------------- | :-------- | :-------- | :-------- | :--------------------- |
| `compatible`                 | `Cocok`          | `#ECF6EF` | `#CBE5D4` | `#1E5B3A` | `7.27:1` (Pass AA/AAA) |
| `partial`                    | `Sebagian Cocok` | `#FDF5E6` | `#EED8AE` | `#7A5114` | `6.43:1` (Pass AA)     |
| `avoid_recommended`          | `Hindari`        | `#FBECEB` | `#F0C6C3` | `#8C2D28` | `7.26:1` (Pass AA/AAA) |
| `info` / `insufficient_data` | `Info`           | `#EEF3F8` | `#CFDBE8` | `#244B73` | `8.08:1` (Pass AA/AAA) |

---

## 4. Typography Scale

Font dimuat secara optimal dari Google Fonts di `resources/views/app.blade.php` dengan `preconnect` dan `display=swap`:

- **Display / Heading Serif (`--font-serif`):** `Playfair Display` (weights `500`, `600`, `700`)
    - Hero Display H1: `clamp(2.75rem, 4.6vw, 5rem)`, `line-height: 1.05`, `letter-spacing: -0.02em`, `font-weight: 600`.
    - Section H2 `#cara-kerja`: `clamp(2rem, 3vw, 3.125rem)`, `line-height: 1.12`, `letter-spacing: -0.015em`.
    - Section H2 `#fitur`: `clamp(2rem, 2.75vw, 2.85rem)` (`max-w-3xl text-balance`), `line-height: 1.12`, `letter-spacing: -0.015em`.
    - Card H3 / Auth Title / Quote: `1.25rem – 2.125rem`, `line-height: 1.18 – 1.25`.
- **UI & Body Sans-Serif (`--font-editorial`):** `Plus Jakarta Sans` (weights `400`, `500`, `600`, `700`)
    - Body Lead: `1rem – 1.125rem`, `line-height: 1.65`.
    - Body Standard / Form Label: `0.875rem – 0.9375rem`, `line-height: 1.55`.
    - Micro / Attribution / Badge: `0.75rem – 0.8125rem`, `line-height: 1.4`.
    - Angka cuaca dan kelembapan memakai `font-variant-numeric: tabular-nums` (`tabular-nums`) di `OdometerNumber`.

---

## 5. Spacing, Viewport Pacing, Radius & 4-Layer Elevation Scale

- **Editorial Container:** `mx-auto w-full max-w-[1440px] px-6 sm:px-10 lg:px-14 xl:px-20` untuk proporsi penuh pada layar desktop `1440px–1920px`.
- **Viewport Pacing (`svh`) & Scroll Offsets (`scroll-mt`):**
    - Hero (`#beranda`): `min-h-[calc(100svh-80px)] scroll-mt-20` dengan grid 12 kolom (`lg:col-span-5` copy, `lg:col-span-7` `HeroVisualSlot`) + petunjuk gulir desktop yang memudar saat halaman digulir. Klik logo maupun tautan `Beranda` memakai native `<a>` + `scrollToPageTopFromAnchor` (`top: 0`, membersihkan `#beranda`).
    - Pendekatan (`#cara-kerja`): `min-h-[82svh] scroll-mt-24 py-24 lg:py-28`.
    - Contoh Rekomendasi (`#fitur`): `min-h-[85svh] scroll-mt-24 py-24 lg:py-32` (tanpa estimasi `content-visibility: auto` agar lompatan anchor selalu tepat sasaran).
    - Halaman Autentikasi (`/login`, `/register`, `/forgot-password`, `/reset-password`): Split-screen 50/50 desktop (`min-h-screen w-full lg:grid-cols-2`), panel kiri `AuthVisualSlot` `max-w-[540px]`, panel kanan formulir `max-w-[440px]` bertumpu tetap di atas (`justify-start pt-10 sm:pt-14 lg:pt-[11vh] xl:pt-[12vh]`) sehingga slider `Masuk | Daftar` tidak pernah bergeser vertikal.
    - **Light Editorial Chrome Lock:** `useEditorialLightChrome` + `editorial-surface` (`app.css`) + deteksi SSR rute editorial (`app.blade.php`) menjaga root HTML, scrollbar browser, dan autofill input tetap terang bersih meski OS/pengaturan memakai tema gelap.
- **Radius Scale:**
    - Pill Badge & Status Chip: `9999px` (`rounded-full`)
    - Showcase & Hero Card: `24px` (`rounded-3xl`)
    - Feature / Inner Card: `16px` (`rounded-2xl`)
    - Segmented Container / Icon Box / Input / Button: `12px` (`rounded-xl`), pil aktif `8px` (`rounded-lg`)
- **4-Layer Elevation:**
    1. `Layer 1 (Base Canvas)`: `#FFFFFF` / `#F4F0E7` / `#EAEFF4` — nol shadow.
    2. `Layer 2 (Elevated Card)`: `--shadow-editorial-card` (`0 10px 30px -12px rgba(27, 36, 54, 0.08), 0 2px 8px -2px rgba(27, 36, 54, 0.04)`).
    3. `Layer 3 (Sticky Header Blur)`: `--shadow-editorial-nav` (`0 4px 20px -6px rgba(27, 36, 54, 0.08)`) + `bg-white/95 backdrop-blur-md`.
    4. `Layer 4 (Floating Modal, Scrim & Toast)`: `ScrimOverlay` (`bg-[#1B2436]/35 backdrop-blur-[2px]`) + Sonner floating toast stack (`shadow-lg`).

---

## 6. Component Anatomy & Inertia v3 Transitions

- **Primary Button (`MorphButton`):** `min-h-11` (`min-h-12`/`52px` di Hero CTA), `bg-[#1B2436] hover:bg-[#121926] text-white rounded-xl`, teks stabil tanpa loncat tinggi saat transisi `idle` → `loading` → `success`.
- **Secondary Button:** `min-h-11`, `bg-white border border-[#D8DEE6] text-[#1B2436] hover:bg-[#F4F0E7] rounded-xl`.
- **Segmented Switch (`SegmentedToggle`):** Wadah kompak `inline-flex bg-[#F4F0E7] border-[#E6E1D6] p-1 rounded-xl`, tab `min-w-[96px]`, pil aktif `bg-[#1B2436] text-white rounded-lg` bergerak mulus via `layoutId="auth-mode-pill"`, plus `prefetch="hover"`, `preserveScroll`, dan `preserveState`.
- **Input Field Ber-ikon:** `h-11 rounded-xl border-[#D8DEE6] bg-white pl-10`, placeholder konsisten (`user@email.com`), slot error ber-`min-h-[20px]` untuk mencegah CLS.
- **Inertia v3 Transitions & Persistent Auth Layout:**
    - `resources/js/app.tsx` memakai callback `layout` persisten agar `AuthLayout` (`AuthEditorialLayout`) tetap terpasang di antara `/login` ↔ `/register` ↔ `/forgot-password` ↔ `/reset-password`.
    - `AuthEmailContext` (`useSharedAuthEmail`) mempertahankan input email saat pengguna berpindah antara mode `Masuk`, `Daftar`, dan `Lupa Kata Sandi`, lengkap dengan normalisasi `trim()` (`Postel's Law`).
    - Transisi rute Landing ↔ Auth menggunakan `<Link prefetch="hover" viewTransition>` dan shared element `.brand-lockup-vt` (`view-transition-name: skinaware-brand-lockup`), sedangkan perpindahan antar tab auth menggerakkan panel form kanan secara horizontal (`x: ±14px`, `220ms`) melalui `AnimatePresence` sambil menjaga seluruh aturan menghormati `prefers-reduced-motion: reduce`.

---

## 7. Matriks Implementasi 20 Aturan UX

| #   | Prinsip UX                      | Implementasi Teknis & Lokasi File                                                                                                                                                          |
| :-- | :------------------------------ | :----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | **Visual stability**            | `aspect-[5/4]` di `HeroVisualSlot`, `aspect-[4/3]` di `AuthVisualSlot` & `RecommendationVisualSlot`; `min-h-[20px]` pada slot error inline auth.                                           |
| 2   | **Shared element transition**   | `SegmentedToggle.tsx` memakai `layoutId="auth-mode-pill"`, `MenuAimNav.tsx` memakai `layoutId="nav-active-underline"`, dan `BrandLockup` memakai `view-transition-name`.                   |
| 3   | **Chunking**                    | Grid 2×2 keunggulan (`#cara-kerja`), kartu rekomendasi 3 lapis (status → alasan → atribut) di `welcome.tsx` & `recommendation-showcase.tsx`.                                               |
| 4   | **Direct manipulation**         | Switch langsung `Masuk`/`Daftar`, show/hide password di `PasswordInput`, toggle rincian bahan langsung di kartu, smooth scroll nav.                                                        |
| 5   | **User control and freedom**    | Logo auth kembali ke `/`, pindah mode `Masuk` ↔ `Daftar` sambil menjaga email terisi, skip-to-content links (`#main-content` / `#auth-main-content`), tombol pemulihan `errors/error.tsx`. |
| 6   | **Odometer effect**             | `OdometerNumber.tsx` dengan `useInView({ once: true, amount: 0.35 })` + `tabular-nums` pada suhu `29°C` dan kelembapan `68%`; statis saat `prefers-reduced-motion`.                        |
| 7   | **Menu aim**                    | `MenuAimNav.tsx` menggunakan Radix NavigationMenu + 3 link datar (`Beranda`, `Cara Kerja`, `Fitur`) tersinkron scrollspy `IntersectionObserver` tanpa dropdown tambahan.                   |
| 8   | **Skeleton screens**            | `SkeletonBlock.tsx` bernuansa warm linen + `ViewportRevealSlot.tsx` (`IntersectionObserver`) saat komponen dan slot showcase masuk viewport.                                               |
| 9   | **Elevation**                   | 4 lapis kedalaman di `resources/css/app.css` + transisi elevasi sticky navbar di `welcome.tsx`.                                                                                            |
| 10  | **Scrim**                       | `ScrimOverlay.tsx` (`bg-[#1B2436]/35 backdrop-blur-[2px]`) untuk drawer navigasi mobile & overlay fokus.                                                                                   |
| 11  | **Shape morphing**              | `MorphButton.tsx` bertransisi mulus `idle` → `loading` (spinner) → `success` tanpa mengubah tinggi tombol.                                                                                 |
| 12  | **Illusion of completeness**    | Pada mobile (`< md`), barisan 3 kartu rekomendasi memakai `w-[84vw] snap-start` sehingga kartu berikutnya mengintip ~15% di tepi kanan.                                                    |
| 13  | **Inline validation**           | `useInlineValidation.ts` memvalidasi `onBlur` (dengan `trim()` Postel's Law) + saat koreksi input untuk Nama, Email, Kata Sandi, dan Konfirmasi Kata Sandi.                                |
| 14  | **Inertial scrolling**          | `scroll-smooth` di `app.css` (otomatis `auto` saat `prefers-reduced-motion`) + `scrollToPageTopFromAnchor` + `scroll-mt-24` untuk anchor section `#cara-kerja` & `#fitur`.                 |
| 15  | **Change blindness (Mitigasi)** | Highlight mikro halus (`AnimatePresence`) saat form mode, garis bawah nav scrollspy, status validasi, atau panel rincian progresif berubah.                                                |
| 16  | **Progressive disclosure**      | Tombol _"Lihat detail bahan"_ pada kartu rekomendasi (`recommendation-showcase.tsx`) & _"Lihat detail teknis"_ pada `errors/error.tsx`.                                                    |
| 17  | **Common fate**                 | Motion container & item stagger berbasis `whileInView={{ once: true, amount: 0.22 }}` pada grid 2×2 `#cara-kerja`, showcase `#fitur`, dan field form auth.                                 |
| 18  | **Visibility of system status** | Indikator scrollspy nav (`layoutId`), state loading `MorphButton`, pill `"Sumber data cuaca BMKG"`, dan countdown cooldown Error `429`.                                                    |
| 19  | **Toast stacking**              | `ToasterProvider.tsx` (`sonner` v2) di `resources/js/app.tsx` (`position="bottom-right"`, `expand`, `visibleToasts={4}`) yang membaca flash `toast` & `status` Inertia.                    |
| 20  | **Lazy Load**                   | `LazyImage.tsx` (`loading="lazy"`, `decoding="async"`), `React.lazy` + `Suspense` pada `RecommendationShowcase`, dan `ViewportRevealSlot` (`IntersectionObserver`).                        |
