# Stage 4.3 — Outfit Composition Design

Desain kontrak & aturan penyusunan outfit. **Tidak ada perubahan kode pada tahap ini** dan tidak ada `outfits[]` di respons Python: komposisi tetap milik Laravel, Python tetap hanya meranking produk (kontrak Stage 3/4 utuh). Keputusan yang belum disetujui pemilik ditandai **PROPOSED/OPEN**.

## 1. Executive Summary

Laravel hari ini sudah memiliki seluruh mesin komposisi V2: pool per kategori → `assembleOutfits` → ranking outfit deterministik → penjelasan → persistensi idempoten terverifikasi ulang. Desain Stage 4.3 **membekukan perilaku itu sebagai kontrak komposisi**, mendefinisikan secara eksplisit titik sisipan ranking Python (urutan pool per kategori) dan aturan hard/soft/uncertainty, tanpa memindahkan kepemilikan apa pun.

- Python: mengembalikan urutan produk (subset kandidat terkirim). Tidak tahu outfit, slot, cuaca, atau persistensi.
- Laravel: mengelompokkan produk ter-rank ke pool kategori, menyusun pola outfit yang sah, memvalidasi ulang semuanya, lalu menyimpan hanya atas aksi pengguna.
- Status desain: **COMPLETE WITH LIMITATIONS** (§13) — kontur lengkap dan konsisten dengan kode aktual; keputusan terbuka tercatat di §12.

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status | 3 modified teammate + untracked lama + artefak harness 4.2.5 (`app/Services/Python/`, `config/skinfit_python.php`, unit test) | seluruh pohon untracked |
| Acuan dibaca | `V2RecommendationService`, `V2OutfitPersistenceService`, `V2EligibilityGate` (via pemakaian), `V2MaterialMatcher` (via pemakaian), `CatalogAttributeNormalizer`, `MaterialTextNormalizer`, `OutfitRecommendationService` (V0), `config/recommendation.php` | `schemas/rank.py`, `ranking/rule_based.py`, `features/material_features.py`, harness 4.2.5 |

Perbedaan dokumentasi vs aktual yang dicatat pada tahap ini: tidak ada yang memblokir; satu-satunya catatan adalah assembly V2 aktual sedikit lebih kaya daripada ringkasan audit 4.1 (mode satu-kategori, `missing_data`, mode evaluasi baseline) — desain di bawah mengikuti kode, bukan ringkasan.

## 3. Existing Laravel Outfit Architecture

Alur aktual `V2RecommendationService::getRecommendations` (disarikan apa adanya):

1. **Profil & mode:** `ComfortProfile` dibaca; `preferred/avoided_materials` dinormalisasi runtime; istilah avoided yang tak ter-resolve menandai `avoided_preference_safety = unsafe_unresolved_avoided_terms` (ter-surface ke respons, bukan disembunyikan). Mode `personalized|browse` dan mode evaluasi `complete|baseline` (baseline menonaktifkan personalisasi, **tidak pernah** menonaktifkan hard filters).
2. **Konteks:** cuaca via `resolveWeatherContext` (observasi vs fallback mild dibedakan via `weather_source_type`), activity default `casual_outdoor`, kategori yang diminta dinormalisasi (`outerwear→outer`).
3. **Guard kategori:** kategori diminta di luar `supported_outfit_categories` → respons `empty` eksplisit dengan `limiting_factors` (pesan aktual menyebut hijab di luar scope MVP dan shoes hanya 3 produk).
4. **Scan & pre-rank:** `scanAndRankCandidatePools` memindai DB per kategori yang didukung dengan hard filters (eligibility statuses, excluded ids, strict price, dst.) dan batas pool `candidate_limit_per_category` (default **15**).
5. **Hidrasi & evaluasi ulang per kandidat:** hanya survivor yang dihidrasi lalu **dielevaluasi ulang** (`V2EligibilityGate`, `V2MaterialMatcher::evaluate` termasuk hard-exclude avoided, `CatalogAttributeNormalizer`, bobot adaptif, `scoreSingleProduct`) sebelum masuk pool.
6. **Assembly:** `assembleOutfits` (detail di §6).
7. **Ranking outfit:** `rankOutfits` deterministik (harmony dimatikan di baseline), dipotong `max_outfit_results` (default **3**), lalu `buildOutfitExplanation` — secara eksplisit **tidak mengekspos skor internal sebagai %**.
8. **Persistensi terpisah:** rekomendasi tidak otomatis tersimpan; `V2OutfitPersistenceService::saveOutfit` dipanggil oleh aksi simpan dan memverifikasi ulang semuanya (§9, langkah 10).

## 4. Existing Python Ranking Contract

Tidak berubah pada tahap ini: `POST /api/v1/rank` menerima envelope hybrid, mengembalikan `ranked[]` terurut deterministik (subset inline⊆allowed), skor heuristik v1 + reason codes, metadata algoritme/taxonomy, error terstruktur, auth `X-Service-Token`. Python tidak mengenal kategori outfit sebagai semantik (field `category` hanya transport), tidak mengenal cuaca/activity, dan tidak menyimpan apa pun.

## 5. Outfit Composition Ownership

**Diputuskan (CONFIRMED oleh arsitektur yang disepakati + kode aktual): outfit composition tetap milik Laravel.**

| Tanggung jawab | Pemilik | Bukti aktual |
|---|---|---|
| Pooling per kategori, pola slot, syarat outer kontekstual | Laravel | `assembleOutfits` memakai `weather_tag` + `activity` yang memang tinggal di Laravel |
| Ranking produk dalam pool | Python (pasca-integrasi) / Laravel internal (fallback) | Urutan pool §9 |
| Ranking outfit & penjelasan akhir | Laravel | `rankOutfits` + `buildOutfitExplanation` |
| Validasi ulang & persistensi idempoten | Laravel | `V2OutfitPersistenceService` (gate + matcher + kategori + fingerprint) |
| Eligibility/verification final | Laravel | `V2EligibilityGate`; `v2_context.verification_status` agregat |

Konsekuensi tegas: **respons Python tidak memperoleh field `outfits[]`** pada tahap desain ini maupun integrasi ranking-only; setiap perubahan seperti itu membutuhkan keputusan pemilik terpisah (lihat §12 O-1).

## 6. Proposed Composition Contract

Kontrak komposisi adalah kontrak **internal Laravel**, bukan kontrak HTTP baru. Input komposisinya adalah pool kandidat yang sudah lolos validasi; outputnya adalah baris `Outfit` persisten yang sudah ada strukturnya.

### 6.1 Slot & pola (kodifikasi perilaku aktual, bukan invensi)

Slot terdukung: `top`, `bottom`, `outer`, `one_piece` (`config/recommendation.php: supported_outfit_categories`). `shoes`/`hijab` adalah kategori katalog (`CANONICAL_CATEGORIES`) tetapi **bukan slot outfit V2 aktif** — kandidat berkategori itu dapat diranking Python sebagai produk, namun tidak masuk pool outfit (dan permintaan kategori tunggalnya dijawab `empty` + faktor pembatas, perilaku aktual).

| Pola (`outfit_type`) | Slot wajib | Slot opsional | Kondisi aktual | Min–max produk |
|---|---|---|---|---|
| `top_bottom` | top, bottom | — | selalu dicoba | 2 |
| `top_bottom_outer` | top, bottom | outer (kontekstual) | `weather_tag ∈ {cool_windy, rainy}` atau `activity = indoor_ac`, dan outer tersedia unik | 3 |
| `one_piece` | one_piece | — | selalu dicoba | 1 |
| `one_piece_outer` | one_piece | outer (kontekstual) | kondisi sama seperti di atas | 2 |
| `top` / `bottom` / `outer` / `one_piece` (tunggal) | sesuai kategori diminta | — | hanya bila `requestedCategory` terisi | 1 |

Aturan per slot: **tepat 1 produk per slot**; ID unik dalam satu outfit (anti-duplikasi aktual via `hasUniqueProductIds`); pool per kategori dibatasi `candidate_limit_per_category` (default 15); hasil akhir dibatasi `max_outfit_results` (default 3). Kombinasi dibangun dari pasangan top×bottom yang sama-sama ada di pool — tidak ada fabrikasi slot kosong: pola yang slot wajibnya kosong **tidak dibuat sama sekali** (bukan outfit parsial).

### 6.2 Input komposisi (internal Laravel)

```text
CompositionInput {
  poolsByCategory: {top: RankedProduct[], bottom: [], outer: [], one_piece: []}
    // urutan pool = urutan ranking sumbernya (Python pasca-integrasi, §9)
  requestedCategory: ?string        // mode tunggal bila terisi
  activity: string                  // default 'casual_outdoor'
  weatherTag: string                // dari resolveWeatherContext Laravel
  alreadyValidated: gate+matcher per produk (langkah §3.5 / validasi ulang §9)
}
```

### 6.3 Output komposisi (internal Laravel → `Outfit`)

Kandidat outfit `{type, items[]}` → diperingkat → penjelasan dibangun → pada aksi simpan dipersistensikan sebagai baris `Outfit` yang sudah ada:

- `selected_v2_product_ids` (diurutkan kanonik saat fingerprint), `catalog_version="v2"`.
- `recommendation_reasons`: alasan Laravel **dan** entri reason Python dipetakan sesuai B-4 (`{product_id, source:"python", algorithm_version, codes:[...]}` dari validator 4.2.5) — berdampingan, tidak saling menimpa.
- `missing_data`: selaras `CatalogAttributeNormalizer` (atribut hilang dicatat, tidak dikarang).
- `v2_context`: `{outfit_type, mode, weather_source_type, weather_tag, verification_status}` (agregat: `valid_unverified` bila ada anggota belum terverifikasi formal — perilaku aktual).
- `v2_fingerprint`: `sha256(user_id|sorted ids|activity|region_code)` unik → idempotensi.

### 6.4 Urutan validasi (sebelum & sesudah composition)

**Sebelum** (pool): eligibility gate + matcher avoided (Python sudah mengeluarkan avoided-match; Laravel mengevaluasi ulang — pertahanan dua lapis, §7) + filter ketat profil (fit terlarang, strict price, strict exclude all layers) + eksistensi baris katalog.
**Sesudah** (outfit jadi): multiset kategori harus persis sama dengan peta `outfit_type` (persistensi menolak selain itu) + semua anggota lolos gate/matcher ulang + tidak ada ID duplikat. Gagal di tahap ini pada jalur rekomendasi berarti kombinasi dibuang (bukan diperbaiki diam-diam); pada jalur simpan berarti `ValidationException` ke pengguna (perilaku aktual).

### 6.5 Hasil tidak lengkap & tanpa kombinasi valid

- Slot wajib kosong → pola terkait tidak diproduksi; pola lain yang lengkap tetap dapat muncul.
- Semua pola kosong → respons `status:"empty"` + `limiting_factors` + `unresolved_material_terms` + cuaca/activity (perilaku aktual) — **bukan** error HTTP dan **bukan** outfit parsial.
- Hasil ranking Python kosong (semua kandidat avoided oleh engine) diperlakukan setara: pool kosong → `empty` dengan faktor pembatas; Laravel tidak mengarang kandidat pengganti dari luar pool.

## 7. Hard Constraints and Soft Preferences

### A. Hard constraints (tak dapat dikalahkan sinyal apa pun)

| Aturan | Penegakan aktual |
|---|---|
| Eligibility gate (`verified_eligible`/`valid_unverified`) | `V2EligibilityGate` di scan, hidrasi, dan persistensi |
| Avoided materials (termasuk kegagalan resolve istilah avoided) | Python: eksklusi engine. Laravel: matcher hard-exclude; persistensi **menolak simpan** bila istilah avoided profil tak ter-resolve |
| Filter ketat profil (avoided fits, strict price, strict exclude all layers) | Scan awal + evaluasi hidrasi; baseline mode pun tidak menonaktifkannya |
| Slot & kategori valid, ID unik, produk ada di katalog | Assembly + validasi multiset kategori persistensi + cek eksistensi |
| Pasangan (user, fingerprint) unik | Constraint DB `v2_fingerprint` + cek existing/race-safe |

### B. Soft preferences (memengaruhi urutan, bukan kelulusan)

| Sinyal | Peran |
|---|---|
| Preferred materials | Boost Python (utama pasca-integrasi); hari ini skor matcher Laravel |
| Warna/fit/trigger/breathability profil | Skor Laravel (`scoreSingleProduct`) — tidak dikirim ke Python (minimisasi; §12 O-3 bila ingin ikut) |
| Bobot adaptif pengguna | Skor Laravel (`PreferenceAdaptationService`) |
| Aturan outer kontekstual (cuaca/activity) | Bukan preferensi skor: pola `*_outer` hanya ditawarkan bila kondisi terpenuhi (§6.1) |
| Harmony outfit | Tahap ranking outfit Laravel (`rankOutfits`; dimatikan di baseline) |

Prioritas: hard constraints menyaring pool **sebelum** sinyal lunak apa pun dihitung; composition tidak pernah "menyelamatkan" produk yang ter-filter. Di antara pola sah, urutan outfit ditentukan ranking outfit Laravel atas pool yang urutannya oleh Python — kombinasi persis keduanya adalah keputusan integrasi terbuka O-2 (§12), bukan keputusan diam-diam di sini.

### C. Data uncertainty

| Kondisi | Perilaku terikat (aktual + desain) |
|---|---|
| Material hilang (`materials:[]`) | Python: netral `0.5` + `missing_material_data` (bukan match, bukan penolakan). Laravel: atribut hilang dicatat `missing_data` oleh normalizer katalog bila relevan. |
| Material unknown (raw tak ter-resolve) | Python: penalti + `material_unknown`; tidak pernah diperlakukan cocok/aman. |
| Partially resolved | Python: boost dari komponen yang dikenal + flag `partial_material_unknown`. |
| Decomposition uncertain (mis. downgrade PU di dataset) | Komponen tetap dapat masuk pool bila gate lolos; ketidakpastian **dicatat lewat reason/missing**, tidak di-upgrade menjadi terverifikasi. Python v1 mengabaikan `decomposition_status` (transport-only). |
| Unverified (`valid_unverified`, `formal_verification_status != teratifikasi`) | Boleh ikut outfit; agregat `v2_context.verification_status` turun ke `valid_unverified`. |
| Istilah avoided tak ter-resolve di profil | Respons rekomendasi men-surface `unsafe_unresolved_avoided_terms`; **persistensi menolak** (fail-closed aktual). |

Prinsip penutup: ketiadaan data menurunkan kepercayaan (skor/flag), tidak pernah menaikkannya.

## 8. Data Uncertainty Handling

(Diringkas dari §7.C agar menjadi referensi tunggal implementer:) unknown → tidak-match; missing → netral ter-flag; partial → match parsial ter-flag; unverified → boleh tampil ter-flag agregat; avoided tak-ter-resolve → simpan ditolak. Tidak ada jalur yang mengubah uncertainty menjadi kepastian — termasuk fallback (§10): fallback hanya mengganti sumber urutan, tidak pernah melonggarkan gate mana pun.

## 9. End-to-End Data Flow

1. Laravel mengambil profil (`ComfortProfile`) dan konteks request (activity, region, kategori diminta, overrides evaluasi).
2. Laravel mengambil kandidat: scan DB dengan eligibility + hard filters → pool per kategori (batas 15/kategori).
3. Laravel menjalankan filter awal (gate+matcher pada hidrasi survivor) — kandidat yang lolos inilah yang berhak masuk `allowed_product_ids`.
4. Laravel mengirim kandidat lolos berserta effective preference terms + pin taxonomy ke Python (`POST /api/v1/rank`); **belum terimplementasi** — harness 4.2.5 membuktikan format & validatornya, bukan klien HTTP-nya.
5. Python mengembalikan urutan produk deterministik + reason codes (tanpa eligibility/verification).
6. Laravel memvalidasi ulang respons: bentuk skema, subset, rank sekuensial, versi taxonomy (validator harness) **dan** evaluasi ulang gate+matcher per produk (pola aktual langkah §3.5).
7. Laravel menyusun kombinasi outfit dari pool (`assembleOutfits`, §6).
8. Laravel memvalidasi outfit keseluruhan: multiset kategori vs `outfit_type`, keunikan ID, agregat verification.
9. Laravel mengembalikan rekomendasi + penjelasan kepada pengguna (skor internal tak diekspos sebagai %).
10. Penyimpanan hanya terjadi pada aksi simpan pengguna via `V2OutfitPersistenceService` (evaluasi ulang penuh + fingerprint idempoten). Generasi rekomendasi sendiri tidak menulis `Outfit` baru selain melalui jalur simpan ini.

## 10. Failure Handling and Fallback

| Kegagalan | Perilaku terikat dalam desain | Alasan |
|---|---|---|
| Python timeout | Perlakukan sebagai Python tak tersedia (baris bawah) | Urutan adalah optimasi, bukan syarat keselamatan |
| Python tidak tersedia / `5xx` jaringan | **Fallback ke ranking internal Laravel yang sudah ada** (alur §3 penuh) — hard constraints tetap ditegakkan identik, karena fallback adalah jalur yang sama, bukan jalan pintas | Simplest & safest: internal path adalah perilaku produksi hari ini |
| Taxonomy mismatch (`409`) | Buang respons seluruhnya, log terstruktur expected/actual (sudah di validator harness), fallback internal, alert operasional; **tidak** memakai ranking versi salah | B-3 terproteksi |
| Ranking kosong (`ranked:[]` sukses) | Pool kosong → `status:"empty"` + limiting factors; tidak ada fallback yang mengarang kandidat | Empty adalah jawaban sah |
| Candidate ID tak dikenal di respons | Tolak respons utuh (validator melempar), fallback internal — bukan membuang satu item diam-diam | Integritas subset adalah invariannya |
| ID di luar allowed set | Sama: tolak utuh → fallback | — |
| Produk gagal validasi ulang Laravel | Buang produk itu dari pool, susun ulang dari sisa pool; persistensi tetap menolak bila dipaksakan | Degradasi sebagian yang aman |
| Tidak ada kombinasi valid | `empty` + faktor pembatas (aktual); tidak ada outfit parsial | Kejujuran hasil |
| Duplicate submission (simpan ganda) | Fingerprint `UNIQUE` mengembalikan outfit eksisting `created:false`, race-safe (aktual) | Idempotensi |

Tidak ada baris di atas yang melonggarkan hard constraint; fallback sejajar dengan jalur internal yang sudah membuktikan gate yang sama.

## 11. V0 Compatibility

- **Struktur bersama:** satu tabel `outfits` dibedakan `catalog_version` (`v0`/`v2`); V0 menyimpan `selected_garment_ids`, V2 menyimpan `selected_v2_product_ids` + `v2_context`/`v2_fingerprint`. Aksesori model membaca keduanya secara terpisah — desain V2 tidak mengubah baris V0.
- **Alur V0:** `OutfitRecommendationService` (Garment/Material lama) berjalan pada jalur `outfits.recommend`/`outfits.store` **tanpa perubahan**; route V2 terpisah (`outfits.v2.*`, planner V2). Rancangan ini tidak menyentuh V0 recommendation/history/detail.
- **History/detail:** `OutfitHistoryController` membaca baris yang sama — outfit Python-assisted kelak adalah baris V2 biasa (fingerprint + alasan Python terpetakan), sehingga riwayat lama tetap terbaca apa adanya.
- **Migrasi:** tidak diperlukan migrasi pada tahap desain; semua kolom yang dibutuhkan desain sudah ada. Desain baru tidak menambah kolom (reason Python masuk `recommendation_reasons` json yang ada).

## 12. Open Decisions

Keputusan pemilik proyek yang masih terbuka; desain di atas **berjalan tanpa** memutuskannya diam-diam:

| ID | Keputusan | Pilihan berimplikasi | Dampak bila tertunda |
|---|---|---|---|
| O-1 | Kepemilikan definitif assembly (tetap Laravel vs pindah Python) | Audit merekomendasikan **tetap Laravel** (kode + konteks cuaca di sana); pemindahan butuh `outfits[]` + supply cuaca ke Python | Desain §6 tetap berlaku sebagai kontrak internal Laravel; integrasi ranking-only dapat jalan |
| O-2 | Cara urutan pool Python berinteraksi dengan ranking outfit Laravel | (a) urutan pool Python dominan, (b) skor outfit = agregat skor anggota, (c) skor internal Laravel tetap dominan | Perlu dipilih **sebelum** Stage 6 agar deterministik & dapat diuji |
| O-3 | Sinyal non-material (warna/fit/trigger harga) menyeberang ke Python? | Kini: tidak (minimisasi). Mengirimnya mengubah `PreferenceInput`/candidate attributes | Tanpa keputusan ini Python tetap material-only (terdokumentasi) |
| O-4 | Enum kategori di kontrak (B-5) | Tetap string bebas kini; enum v2 setelah nilai DB terkonfirmasi | Kategori anomali hanya berdampak "tidak masuk pool", bukan error |
| O-5 | Outer kontekstual: daftar weather_tag pemicu final | Mengikuti kode aktual hari ini (`cool_windy`,`rainy`,`indoor_ac`) sampai pemilik memutuskannya sebagai aturan produk yang dibekukan | Perilaku outfit konsisten dengan produksi berjalan |
| O-6 | Perilaku mode satu-kategori untuk `shoes`/`hijab` | Hari ini dijawab `empty` eksplisit (MVP). Membukanya butuh keputusan produk terpisah | Dibiarkan sebagai `empty` jujur |

## 13. Risks and Limitations

- Desain ini adalah **kontrak di atas kode yang sudah berjalan**; risiko utamanya adalah drift implementasi integrasi kelak dari desain ini — dimitigasi dengan membekukan §6 pada uji kontrak (Stage 6).
- Skor Python v1 belum dituning dan tidak membawa sinyal section/contact/percentage (B-2/B-6 deferred) — kualitas urutan pool terbatas sampai Stage 5.
- Fallback internal Laravel dipertahankan berarti dua mesin ranking hidup berdampingan selama transisi; risiko divergensi hasil antar-jalur harus dipantau lewat observabilitas (request_id + algorithm_version tercatat).
- Outfit dapat menyusut diam-diam bila pool Python mengosongkan slot (semua avoided) — ditangani sebagai `empty` jujur + faktor pembatas, bukan kegagalan senyap.
- Status tahap: **COMPLETE WITH LIMITATIONS** — desain kontrak/aturan/alur/fallback lengkap dan terverifikasi terhadap kode aktual kedua repo; limitasi = O-1..O-6 terbuka, implementasi integrasi belum ada (memang di luar scope), tanpa perubahan kode pada tahap ini.

## 14. Recommendation for the Next Stage

1. **Stage 4.4 — Recommendation Profiling Design:** putuskan aliran sinyal adaptif/feedback agregat (bukan mentah) ke Python dan kontrol pengguna — di sinilah `counts`/reset yang sudah ada di Laravel menjadi kontrak.
2. Paralel darurat sebelum Stage 6: kunci O-2 (interaksi urutan pool vs ranking outfit) dan B-3 pin taxonomy pada runbook deploy.
3. **Stage 5 — Engine Enhancement:** baru setelah itu pakai percentage/section-contact (B-2/B-6) dengan parity terhadap matcher Laravel.
4. **Stage 6 — Laravel Integration:** klien HTTP + fallback teruji jaringan, menggantikan harness CLI 4.2.5.

Tidak ada pekerjaan Stage 4.4 yang dimulai pada tahap ini.
