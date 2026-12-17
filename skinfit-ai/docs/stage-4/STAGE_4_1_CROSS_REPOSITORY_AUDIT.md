# Stage 4.1 — Cross-Repository Contract Audit (Laravel ↔ Python)

Audit **read-only** terhadap kode aktual kedua repository. Tidak ada perubahan kode, konfigurasi, database, atau dokumen lama. Satu-satunya artefak baru adalah dokumen ini (di repository Python).

## 1. Executive Summary

Jalur inti ranking (product ID → kandidat material → skor → urutan) **kompatibel untuk dimulai**, tetapi kontrak material kehilangan sebagian data Laravel (persentase komposisi, modifier, status dekomposisi, pengelompokan section/kontak), preferensi lanjutan (comfort, cuaca, adaptif, feedback) belum mempunyai tempat di kontrak Python, dan **Laravel belum memiliki HTTP client** ke Python sama sekali.

**Status akhir: READY WITH LIMITATIONS** — cukup untuk memulai integrasi ranking-only dengan daftar gap §5 sebagai pekerjaan eksplisit; **tidak** siap sebagai integrasi penuh (outfit/profiling) dan pernyataan ini tidak didasarkan semata keberhasilan endpoint Python.

Temuan terberat:

1. `V2MaterialComponent.percentage`, `sourcing/treatment/fiber_variant_modifier`, `decomposition_status`, serta grouping section (`section_role`, `contact_likelihood`, `composition_*`) ada di Laravel tetapi **tidak dapat direpresentasikan** di `MaterialInput` Python saat ini.
2. Laravel menyimpan preferensi material sebagai *effective terms* hasil normalisasi PHP; Python mengharapkan istilah mentah dan hanya mencocokkan yang *resolved*. Semantiknya kompatibel secara fail-closed, tetapi sumber kebenaran bentuk terms harus diputuskan (§9).
3. Kategori outfit terkendali di Laravel (`top/bottom/outer/one_piece`) tetapi string bebas tak terpakai di Python; outfit assembly saat ini hidup di Laravel (`V2RecommendationService::assembleOutfits`).
4. Sistem adaptif Laravel (`UserAdaptiveWeight` + `PreferenceAdaptationService`) dan feedback (`Feedback`, `RecommendationInteraction`) sudah ada — tidak satu pun mengalir ke Python (memang stateless-by-design; kontraknya yang belum diputuskan).

## 2. Repository Baseline

| | Laravel | Python (`skinfit-ai`) |
|---|---|---|
| Path | `/home/lalita/Projects/Techcompfest-2027` | `/home/lalita/Projects/skinfit-ai` |
| Branch | `feat/data-normalization` | `main` |
| HEAD | `3ef5047e39e21ffe109ae8fcff92845dd6cc5858` | *tidak ada commit* (seluruh pohon untracked) |
| Status | 3 modified (`config/recommendation.php`, `resources/js/app.tsx`, `routes/web.php`) + 9 untracked pilot-eval/notebooks/postman | 11 entri untracked teratas |
| Dokumen relevan audited | `config/material_aliases.php`, `config/recommendation.php`, migrations, services di bawah | `docs/architecture.md`, `docs/stage-2/*`, `docs/stage-3/API_CONTRACT_DESIGN.md`, `docs/stage-4/RECOMMENDATION_ENGINE_IMPLEMENTATION_REPORT.md`, `docs/api-audit/*`, `postman/*` |

Verifikasi yang **tidak** dijalankan: test Laravel (dapat menyentuh DB/cache), server Laravel, dan HTTP nyata Laravel→Python (client belum ada). Semua klaim di bawah berbasis pembacaan source/migration/config.

## 3. Laravel Data Contract Findings

### 3.1 Product Data

Pemetaan field aktual (`app/Models/*`, `database/migrations/2026_11_24_000001_create_v2_catalog_tables.php`, katalog V0 `garments/materials` lama):

| Data | Model/Table | Field aktual | Tipe | Nullable | Sumber |
|---|---|---|---|---|---|
| Product identifier | `V2Product`/`v2_products` | `product_id` | string unik (≤255) | Tidak | Migration `product_id->unique()`; nilai seperti `asos_…` |
| Nama produk | `V2Product` | `product_name` | string 512 | Tidak | Migration |
| Category | `V2Product` | `category` | string 64, index | **Ya** | Controlled vocabulary di praktiknya (`top/bottom/outer/one_piece`, lihat §6); kolom bebas nullable di schema |
| Subcategory | `V2Product` | `subcategory` | string 128 | Ya | Free text ter-normalisasi pipeline |
| Sumber dataset | `V2Product` | `source_dataset` | string 32 | Tidak | `asos`/`wfc` |
| Warna | `V2Product` | `color_families` | json array | Ya | Cast array |
| Fit/pattern | `V2Product` | `fit_type`, `pattern` | string 64 | Ya | — |
| Atribut lain | `V2Product` | `brand`, `price_amount/currency`, `style_tags`, `seasons`, `care_notes`, `image_urls` | campuran | Ya (kecuali `product_name` dkk.) | Migration |
| Eligibility | `V2Product` | `material_eligibility`, `catalog_eligibility`, `formal_verification_status`, `verified_at`, `eligibility_reasons` | string/json | Tidak (default) | Hanya untuk keputusan Laravel; `scopeEligible()` memfilter `verified_eligible|valid_unverified` |
| Section | `V2MaterialSection` | `section_name`, `section_role`, `contact_likelihood`, `composition_total`, `composition_completeness`, `verification_status`, `source_text`, `provenance` | string/float/json | `source_text`/`provenance`/`composition_total` ya | Migration section |
| Material component | `V2MaterialComponent` | `canonical_material` | string 128 index | **Tidak** | Selalu terisi di DB |
| | | `material_class` | string 64 index | **Tidak** | — |
| | | `percentage` | float | Ya | **Tidak ada padanan Python** |
| | | `base_fiber` | string 128 | Ya | — |
| | | `sourcing_modifier`, `treatment_modifier`, `fiber_variant_modifier` | string 64 | Ya | **Tidak ada di Python** |
| | | `taxonomy_status`, `decomposition_status` | string 64 | **Tidak** | Python hanya punya yang pertama (opsional) |
| | | `source_text`, `provenance` (json; memuat `raw_label` di dataset) | text/json | Ya | Python mewajibkan `raw_label` top-level — pengirim Laravel harus mengekstraknya |
| Material V0 | `Garment`/`Material` (`materials`, `garments` tables) | relasi `material()`; field material lama | — | — | Jalur V0; normalizer katalog membacanya terpisah dari V2 |

### 3.2 User Profile (`ComfortProfile`, satu per user)

**Benar-benar disimpan (DB):** `trigger_preferences` (json, **wajib**/tidak nullable), `other_trigger_note`, `fit_preferences` (json wajib), `avoided_fits`, `breathability_preference`, `preferred_materials`, `avoided_materials`, `preferred_colors`, `max_price`, `strict_price_filter`, `strict_exclude_all_layers`, `notes` (migrations comfort_profiles + v2_preferences + p0_comfort_attributes).

- Preferred/avoided materials disimpan sebagai **hasil `normalizeList(...)['effective_terms']`** dari `MaterialTextNormalizer` (controller `ComfortProfileController`) — lihat catatan semantik §5.
- Comfort/skin preferences = trigger + fit + breathability (+ notes bebas). Color preferences = `preferred_colors`. Agenda/occasion tercermin sebagai `activity` pada outfit, bukan field profil tersendiri yang ditemukan. Weather-related preferences tidak ditemukan sebagai field profil (cuaca berasal dari snapshot/BMKG per request).
- **Hanya di UI / belum terimplementasi sebagai kontrak:** tidak ditemukan field profil lain pada model; pemisahan UI-vs-simpan di luar scope baca model/migration (view tidak diaudit mendalam).

### 3.3 Recommendation Persistence

Entitas-entitas ini **terpisah dengan jelas** di Laravel:

| Konsep | Entitas aktual | Isi kunci |
|---|---|---|
| Recommendation request | (parameter request ke `V2RecommendationService::getRecommendations`) | preferensi profil + kategori/activity/weather ter-resolve |
| Recommendation result / outfit tersimpan | `Outfit` (`selected_v2_product_ids`, `recommendation_reasons`, `missing_data`, `v2_context`, `v2_fingerprint` **unique**, `weather_snapshot_id`, `region_code`, `activity`) | Hasil persisted; fingerprint = mekanisme idempotency per konteks V2 |
| Saved outfit | Baris `Outfit` yang sama (tidak ditemukan flag "saved" terpisah pada model yang dibaca) | Penyimpanan = persistensi outfit itu sendiri |
| User feedback | `Feedback` (`comfort_status`: `comfortable\|uncomfortable\|not_worn`, `reason_tags[]`) terikat user+outfit | Penilaian pasca-rekomendasi |
| User interaction | `RecommendationInteraction` (`selected\|replaced\|rejected\|liked\|disliked`, snapshot konteks/atribut) | Jejak interaksi granular |
| Adaptive preference | `UserAdaptiveWeight` per `(user, attribute_type, attribute_value)` + bobot/counts; dikelola `PreferenceAdaptationService` (`recordInteraction`, `loadUserWeightMap`, `scoreProduct`, `resetUserWeights`) | Keadaan turunan yang dapat di-reset pengguna |

`User` berelasi HasOne `ComfortProfile`, HasMany `Outfit`/`Feedback`. **Tidak ditemukan** client HTTP ke Python di Laravel (`grep X-Service-Token|SKINFIT_AI|/api/v1/rank` di `app/ config/ routes/ .env.example` kosong) — integrasi belum dimulai dari sisi mana pun.

## 4. Python API Contract Findings

Dari source aktual (`schemas/rank.py`, `ranking/rule_based.py`, `features/material_features.py`, `dependencies/security.py`, `exceptions/errors.py`, registry taxonomy):

- `RankRequest{request_id?, allowed_product_ids[1..5000 unik], inline_candidates[1..500 unik ⊆ allowed], preferences?, expected_taxonomy_version?}`; `extra="forbid"` di semua model.
- `CandidateInput{product_id ≤128, category?, subcategory?, materials[], color_families[], attributes{scalar}}`; `MaterialInput{raw_label wajib, canonical_material?, material_class?, base_fiber?, taxonomy_status?}` (semua ≤ panjang kolom Laravel terkait). **Tidak ada** `percentage`, modifiers, `decomposition_status`, section/contact/composition.
- `PreferenceInput{preferred_materials[], avoided_materials[]}` — bentuk PROPOSED sejak Stage 3; engine hanya menyelesaikan istilah *resolved* (canonical+base).
- Hanya kandidat yang dikirim yang diproses (subset invariant teruji); avoided-match dikeluarkan (hard); skor v1 diskret `0.3/0.5/0.8`; `reason_codes` = `preferred_material_match|material_unknown|partial_material_unknown|missing_material_data`.
- Taxonomy: registry checksum `1.0.0`; `/ready` membuktikan integritas; pin versi → `409`. Auth header + `compare_digest`; error seragam; tidak ada PII (tanpa user ID) di skema.

## 5. Cross-Repository Compatibility Matrix

Status: `MATCH` · `PARTIAL MATCH` · `MISMATCH` · `NOT IMPLEMENTED` · `NOT VERIFIED`

| Area | Laravel Actual | Python Actual | Status | Temuan |
|---|---|---|---|---|
| Product ID | `product_id` string unik ≤255 | `string ≤128` wajib | PARTIAL MATCH | Nilai nyata (`asos_…`) muat; batas Python dapat menolak ID >128 yang sah menurut schema Laravel |
| Material canonical | `canonical_material` string128 **NOT NULL** | opsional ≤128 + fallback `raw_label` | PARTIAL MATCH | Tipe cocok; requiredness berbeda (Python toleran, Laravel selalu terisi) |
| Material class | string64 NOT NULL | opsional ≤64 | PARTIAL MATCH | Semantik sama, enforcement berbeda |
| Base fiber | string128 nullable | opsional ≤128 | PARTIAL MATCH | Cocok tipe; Python menurunkan dari canonical bila kosong |
| Taxonomy status | string64 NOT NULL (enum implisit) | opsional ≤32 free string | PARTIAL MATCH | Nilai muat; Python tidak menegakkan kosakata |
| Material composition % | `percentage` float nullable | **tidak ada field** | **MISMATCH** | Proporsi hilang; scoring Python term-level (component-match ala V2MaterialMatcher), bukan weighted-by-percentage |
| Modifiers (3) | `sourcing/treatment/fiber_variant_modifier` nullable | **tidak ada** | **MISMATCH** | Nuansa material hilang melintasi batas |
| Decomposition status | string64 NOT NULL | **tidak ada** | **MISMATCH** | Python menurunkan ulang dari raw/canonical; hasil dapat berbeda dari status tersimpan Laravel (mis. downgrade PU `uncertain`) |
| Raw label | `source_text` nullable + `provenance.raw_label` | `raw_label` **wajib** ≤256 | PARTIAL MATCH | Data ada, tetapi ekstraksi lintas bentuk wajib dispesifikkan pengirim Laravel |
| Section & contact | sections: role, `contact_likelihood`, composition, verification | materials datar tanpa section | **MISMATCH** | Bobot kontak kulit per-section (sinyal V2MaterialMatcher) tidak dapat direplikasi Python dari kontrak kini |
| Category | varchar64 nullable; kosakata outfit 4 nilai di config | free string ≤64 (tak dipakai engine) | PARTIAL MATCH | Transport cocok; semantik tidak ditegakkan Python |
| Subcategory | varchar128 nullable | free string ≤128 (tak dipakai) | PARTIAL MATCH | Sama seperti category |
| Attributes | fit/pattern/tags/seasons/brand/price (kolom bertipe per field) | `attributes{}` skalar generik ≤50 (tak dipakai) | PARTIAL MATCH | Dapat ditransport generik; semantik per field belum disepakati |
| Preferred materials | `preferred_materials` json = effective terms PHP | `string[]` ≤100, dinormalisasi ulang, resolved-only | PARTIAL MATCH | Bentuk term tersimpan PHP (termasuk unresolved normalized) vs ekspektasi mentah Python — putuskan sumber bentuk (§9) |
| Avoided materials | sama seperti preferred | sama | PARTIAL MATCH | Hard-filter Python cocok niat; ambiguitas istilah PHP→Python fail-closed di Python |
| Comfort preferences | trigger/fit/breathability/strict flags tersimpan | **tidak ada field** | **MISMATCH** | Hanya materials yang menyeberang; comfort signals saat ini hanya dipakai ranking Laravel |
| Skin preferences | bagian dari comfort profile di atas | **tidak ada** | NOT IMPLEMENTED | (di kontrak Python) |
| Weather context | `WeatherSnapshot`/BMKG + weatherTag di assembly Laravel | **tidak ada field cuaca** | NOT IMPLEMENTED | (di kontrak); assembly cuaca Laravel tak dapat dipindah tanpa field baru |
| Candidate filtering | `scopeEligible` + eligibility gate Laravel | `allowed_product_ids` wajib; inline⊆allowed ditegakkan | MATCH | Tanggung jawab & penegakan selaras; pengirim Laravel belum ada |
| Taxonomy version | **tidak ada konsep versi taxonomy** di config Laravel | `1.0.0` + pin `409` | **MISMATCH** | Laravel harus mengadopsi pin versi (atau Python menerima ketiadaan pin secara eksplisit — kini sudah opsional) |
| Ranking score | Skor V2 Laravel skala tertimbang matcher-nya sendiri | Skor v1 diskret `0.3–0.8` | PARTIAL MATCH | **Tidak sebanding skala**; Laravel wajib memperlakukan skor Python sebagai opaque ordering score, jangan dicampur dengan skor V2 lama |
| Reason codes | `Outfit.recommendation_reasons` (kosakata matcher Laravel) | 4 kode baru Python | PARTIAL MATCH | Butuh adopsi/pemetaan kosakata sebelum ditampilkan/disimpan berdampingan |
| Error handling | belum ada klien Python | Kontrak error lengkap (401/409/413/422/503) | NOT IMPLEMENTED | (Sisi Laravel) mapping fallback belum ada untuk diudit |
| Recommendation history | `Outfit` + `RecommendationInteraction` | stateless, tanpa history | MATCH (by design) | Python memang tidak menyimpan; kontras bukan cacat — dicatat agar tak salah tafsir |
| Saved outfit | `Outfit` rows + `v2_fingerprint` unik | tidak mengenal outfit | NOT IMPLEMENTED | (Komposisi outfit §6) |
| User feedback | `Feedback` + interaksi | tidak menerima feedback | NOT IMPLEMENTED | (di kontrak) — keputusan minimisasi diperlukan sebelum mengalirkan sinyal apa pun |

## 6. Outfit Composition Readiness

**Data cukup di Laravel untuk merancang; kontrak Python belum cukup untuk mengimplementasikan komposisi di Python.**

- Kategori pakaian terkendali di praktik: `supported_outfit_categories = top, bottom, outer, one_piece` (`config/recommendation.php`) dan assembly Laravel saat ini (`assembleOutfits`): `top+bottom(+outer bila cuaca/activity tertentu)`, `one_piece(+outer)`, serta mode satu kategori. Katalog juga mengenal kategori lain (`shoes`, `hijab` pada `CANONICAL_CATEGORIES` mappings) yang **tidak** ikut assembly V2 saat ini — pelarangan implisit, bukan larangan schema.
- Satu produk = satu `category` nullable (atau produk tak berkategori tak dapat masuk pool mana pun — assembly melewatkannya secara efektif).
- Warna (`color_families`) & atribut tersedia di DB; constraint kompatibilitas antar-item di luar assembly di atas tidak ditemukan sebagai aturan outfit eksplisit pada audit ini (harmony evaluator ada di codebase — di luar fokus baca mendalam; status: NOT VERIFIED untuk aturan harmony).
- Python saat ini: `category` string bebas tak terpakai engine, respons hanya daftar produk — **tidak dapat** membedakan outfit lengkap vs daftar produk.

**Rancangan konseptual (tanpa implementasi):** Laravel tetap mengasumsikan assembly jangka pendek (logika sudah ada + cuaca/activity tinggal di Laravel) sementara Python meranking per-kategori sesuai pool yang dikirim; outfit composition di Python hanya masuk akal setelah (a) kosakata kategori di-pin sebagai enum kontrak, (b) aturan slot terkonfirmasi, (c) respons diperluas (mis. `outfits[]` berisi slot→product_id + skor outfit) melalui keputusan pemilik — perubahan kontrak yang tidak boleh diasumsikan.

## 7. User Profiling Readiness

| Konsep | Implementasi Laravel | Implementasi Python | Kesenjangan |
|---|---|---|---|
| A. Explicit profile | `ComfortProfile` lengkap (trigger/fit/materials/colors/price/strict) | Hanya `preferred/avoided_materials` pada request | Field comfort/color/price belum menyeberang; keputusan field mana yang sah dikirim |
| B. Recommendation history | `Outfit` rows per user (+context/fingerprint) | Stateless, tanpa history | History tetap Laravel — benar secara arsitektur |
| C. Saved outfit | Persistensi `Outfit` (tanpa flag saved terpisah teramati) | Tidak mengenal outfit | Perlu klarifikasi semantik "saved" vs "generated" di Laravel |
| D. User feedback | `Feedback` (comfortable/uncomfortable/not_worn + reason_tags) & `RecommendationInteraction` (5 tipe) | Tidak menerima | Sinyal tersedia di sumber; pemakaian untuk ranking Python belum diputuskan |
| E. Adaptive preference | `UserAdaptiveWeight` + `PreferenceAdaptationService` (record, load map, score, reset oleh user) | Tidak menerima bobot adaptif | Python ranking kini murni explicit preferences; adaptif tetap Laravel-side |

Rekomendasi desain (tanpa implementasi):

- **Simpan di Laravel:** explicit profile, history, outfit, feedback, adaptive state (semuanya sudah ada tempatnya). Python tidak menyimpan apa pun lintas-request.
- **Kirim ke Python (minim):** kandidat yang sudah lolos eligibility + materials (+ resolved fields) dan — bila diputuskan — irisan preferensi eksplisit yang relevan. Waktu dekat: kirim *resolved* preferred/avoided terms versi Laravel **atau** istilah mentah pengguna, satu bentuk saja yang dibekukan (lihat §5 baris preferred).
- **Hubungkan history:** setiap panggilan rank mengembalikan `request_id` yang disimpan Laravel bersama fingerprint outfit; feedback/interaction menaut ke `outfit_id` yang sama — memungkinkan analisis offline tanpa Python menyimpan state.
- **Feedback → preferensi:** jangan jadikan satu interaksi sebagai preferensi permanen. Mekanisme yang sudah ada (`UserAdaptiveWeight` dengan positive/negative/consecutive counts + reset) adalah pola yang benar: sinyal adaptif terpisah dari explicit profile, berdecay/terbatas, dan dapat di-reset pengguna. Python kelak hanya menerima *bobot turunan yang sudah jadi* (bila diputuskan), bukan stream feedback mentah.
- **Kontrol pengguna:** reset bobot adaptif sudah tersedia (`resetUserWeights`); pertahankan explicit profile sebagai override di atas sinyal adaptif.
- **Hindari data tak relevan:** jangan kirim identifiers pengguna, histori mentah, atau feedback bebas ke Python bila irisan skor/bobot agregat cukup.

## 8. Security and Data Governance

| Area | Kondisi aktual | Penilaian |
|---|---|---|
| Service token | Python: `SecretStr`, wajib di production, `compare_digest`, `401` terstruktur (terverifikasi smoke/contract). Laravel: **belum ada kode pengirim** — penyimpanan token di Laravel NOT VERIFIED | Enforcement Python benar; sisi klien Laravel belum ada untuk diaudit (env/secret management adalah keputusan baru) |
| Token di log | Python tidak me-log body/header request (hanya log akses uvicorn: method/path/status); Laravel N/A | Risiko rendah saat ini; pertahankan (jangan log payload preferensi) |
| PII ke Python | Skema **tidak memuat** user ID/email/nama/session; hanya materials + kandidat + konteks preferensi | Minimisasi bagus secara desain; `request_id` korelasi OK |
| Data minimization | Kandidat wajib sudah terfilter Laravel (`allowed`); Python menolak inline di luar allowed | Selaras; risiko tersisa = field PROPOSED (`preferences`) — kirim seminimal mungkin |
| Eligibility revalidation | Laravel `scopeEligible` + gate; Python tidak pernah menyatakan eligible | Wajib dipertahankan: respons Python = urutan saja |
| Verification status | `formal_verification_status`/`verification_status` tak pernah masuk/rrespons Python | Benar; jangan tambahkan tanpa keputusan |
| Taxonomy integrity | Checksum manifest + `/ready` + pin `409` | Kuat di Python; Laravel belum mempin versi (gap §5) |
| Error handling | Kontrak error aman (tanpa traceback/input echo) | Laravel harus memetakan error ke fallback aman, bukan menampilkan mentah |
| Timeout & retry | Tidak ada klien Laravel (NOT VERIFIED implementasinya); POST Python stateless → aman retry dengan `request_id` sama | Rekomendasi: timeout pendek + retry terbatas + fallback ranking internal Laravel |
| Idempotency | `Outfit.v2_fingerprint` unik di Laravel; Python deterministik per request identik | Persistensi idempotent di Laravel; panggilan rank berulang aman |
| Kebocoran antar-pengguna | Stateless tanpa user key; tidak ada cache lintas-request di Python | Tidak ditemukan vektor; pastikan klien Laravel tak mencampur konteks antar-user dalam satu payload (payload memang per-permintaan) |

Tambahan: `/health` mengekspos `environment` tanpa auth (informasional); pertahankan layanan hanya di jaringan internal. Docs OpenAPI mati di production (Python) — klien Laravel tidak bergantung padanya.

## 9. Unresolved Decisions

Keputusan pemilik proyek yang dibutuhkan sebelum/dalam integrasi (tidak diputuskan audit ini):

1. **Bentuk preferensi yang menyeberang:** istilah mentah pengguna vs *effective terms* ternormalisasi Laravel — satu bentuk dibekukan; menentukan apakah Python menormalisasi ulang (saat ini: ya, resolved-only) dengan benar.
2. **Field material tambahan:** apakah `percentage`, modifiers, `decomposition_status`, dan grouping section/contact ikut dikirim (membutuhkan perubahan skema `MaterialInput` + keputusan scoring berbasis komposisi).
3. **Kosakata kategori sebagai enum kontrak** dan perlakuan kandidat tanpa kategori.
4. **Kepemilikan outfit assembly:** tetap Laravel (rekomendasi audit) vs pindah ke Python — jika pindah, perlu slot rules + ekstensi respons `outfits[]`.
5. **Aliran sinyal personalisasi:** apakah bobot adaptif/feedback agregat boleh dikirim ke Python (bila ya, bentuk minimnya), dan batas kontrol pengguna atasnya.
6. **Adopsi taxonomy pin oleh Laravel** (`expected_taxonomy_version`) dan kebijakan saat `409`.
7. **Pemetaan reason codes Python → `recommendation_reasons` Laravel** dan izin menampilkan kode mentah ke pengguna.
8. **Strategi deployment/keamanan jaringan:** bind internal, rotasi token, timeout/retry numbers, mTLS bila dibutuhkan.

## 10. Recommended Implementation Roadmap

Urutan yang disarankan (menyesuaikan urutan contoh pada mandat berdasarkan bukti):

| Tahap | Tujuan | Prasyarat | Berkas/repo terdampak utama | Keputusan dibutuhkan | Acceptance criteria | Risiko |
|---|---|---|---|---|---|---|
| **4.2 Contract Validation** | Tutup mismatch §5: bekukan bentuk terms preferensi, field material tambahan (atau putuskan tidak dikirim), enum kategori, pin taxonomy, mapping reason codes; bangun klien Laravel minimal + contract tests dua sisi | §9 butir 1–3, 6–7 | Python `schemas/rank.py`, `features/`; Laravel service klien baru + config env | 1,2,3,6,7 | Golden request Laravel → respons Python tervalidasi skema; kandidat dengan percentage/section (bila diadopsi) ter-rank tanpa kehilangan senyap; `409` ditangani Laravel | Perubahan skema dapat memecah klien awal — bekukan sebelum engine dituning |
| **4.3 Outfit Composition Design** | Putuskan kepemilikan assembly; bila Python: slot rules dari kosakata Laravel + rancangan respons outfit | 4.2 selesai-kontrak dasar | Python `ranking/` + `schemas/` (respons); Laravel assembly (bila tetap) | 4 | Dokumen desain outfit disetujui; tidak ada outfit palsu dari data tak cukup | Assembly ganda (Laravel+Python) bila kepemilikan tak diputuskan |
| **4.4 Recommendation Profiling Design** | Putuskan aliran sinyal: explicit saja vs +adaptif agregat; kontrol & reset pengguna | 4.2 | Laravel profile/adaptive services; Python `preferences`/features | 5 | Spesifikasi minimisasi data + siklus feedback→adaptif disetujui | Kebocoran preferensi permanen dari satu interaksi bila desain lemah |
| **Stage 5 Engine Enhancement** | Tuning bobot, komposisi-proportioal scoring (bila % masuk kontrak), outfit scoring (bila 4.3 di Python), evaluasi dengan labels manusia | 4.2–4.4, labels | Python `ranking/`, `features/`, evaluation harness | 1,2,4 (skor) | Parity/golden tests + observasi distribusi; tanpa klaim efektivitas tanpa labels | Overfit heuristik pada bobot v1 saat ini |
| **Stage 6 Laravel Integration** | Klien production Laravel→Python: auth, timeout/retry, validasi ulang, persistensi fingerprint, fallback aman | 4.2 selesai; deployment diputuskan | Laravel services/config; Python (hanya bila gap kontrak) | 6,8 + deployment | E2E ranking-only melewati validasi ulang Laravel; fallback teruji saat Python mati/`503` | Ketergantungan ketersediaan; mitigasi fallback internal Laravel |

Alasan urutan: mismatch kontrak material/preferensi (§5) adalah pemblokir integrasi yang benar, bukan outfit — outfit bahkan sudah hidup di Laravel. Profiling desain setelah kontrak dasar stabil agar sinyal adaptif tidak membekukan bentuk yang salah.

## 11. Final Readiness Assessment

- **Kontrak ranking inti** (product ID, allowed⊆inline, canonical/base material, auth, error, taxonomy pin di sisi Python): kompatibel untuk memulai integrasi ranking-only.
- **YangMismatch/blocking untuk integrasi penuh di komponennya masing-masing:** komposisi material lanjutan, comfort/weather/adaptive context, outfit composition di Python, dan seluruh sisi klien Laravel (belum ada).
- **Status: READY WITH LIMITATIONS.** Batasan: integrasi yang siap dimulai hanyalah ranking-only dengan gap §5/§9 sebagai backlog eksplisit Stage 4.2; outfit & profiling belum siap (desain 4.3/4.4). Pernyataan ini berbasis source kedua repository pada baseline §2, bukan semata keberhasilan endpoint Python.
