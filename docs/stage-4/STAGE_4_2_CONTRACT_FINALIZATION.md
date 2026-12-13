# Stage 4.2 — Contract Finalization & Validation

Kontrak Laravel ↔ Python hasil resolusi gap Stage 4.1. Dokumen ini **melengkapi** (tidak menggantikan) Stage 3 (`docs/stage-3/API_CONTRACT_DESIGN.md`) dan audit 4.1 (`STAGE_4_1_CROSS_REPOSITORY_AUDIT.md`); bila berbeda, dokumen ini yang menang untuk butir yang diubahnya (batas product ID, field material tambahan). Keputusan yang belum disetujui pemilik ditandai **PROPOSED** — bukan kontrak final.

## 1. Executive Summary

- Semua 8 gap Stage 4.1 (A–H) dianalisis terhadap source aktual; rekomendasi utama ditetapkan per butir (§4, §8).
- Perubahan skema yang **sudah diimplementasikan** pada tahap ini hanya yang aditif & kompatibel-mundur (TDD, teruji): batas `product_id` `128→255` (selaras Laravel) dan field opsional `MaterialInput` (`percentage`, 3 modifier, `decomposition_status`) sebagai transport-only v1. Tidak ada perubahan semantik scoring, auth, error, atau batas kandidat.
- Golden fixtures 15 kasus dibekukan di `tests/fixtures/contract/golden_contract_cases.json` dan diuji terhadap skema+engine+HTTP Python. **Belum** dijalankan dari Laravel (klien belum ada — harness dirancang di §7).
- Status: **COMPLETE WITH LIMITATIONS** (§11).

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…`, 12 porcelain lines | `main`, tanpa commit, semua untracked |
| Relevan diaudit ulang | `V2Product/V2MaterialComponent/V2MaterialSection`, `ComfortProfile`, `Outfit`, `Feedback`, `RecommendationInteraction`, `UserAdaptiveWeight`; migrations katalog/profil; `config/recommendation.php`; `CANONICAL_CATEGORIES` di `mappings.py`; penyimpanan `effective_terms` di `ComfortProfileController`; penggunaan `percentage` di `V2MaterialMatcher` | `schemas/rank.py`, `ranking/rule_based.py`, `features/material_features.py`, taxonomy Stage 2, factory/routes/deps Stage 3 |

## 3. Stage 4.1 Findings Revalidation

Seluruh temuan berdampak pada tahap ini **terkonfirmasi** terhadap source (bukan asumsi laporan):

- `percentage` memang dipakai matcher Laravel (`V2MaterialMatcher` membaca `$comp->percentage`) tetapi tidak mengalir ke Python → gap nyata, ditutup sebagai field transport-only (§4.B).
- `ComfortProfileController` memang menyimpan `normalizeList(...)['effective_terms']` (§4.A).
- Kosakata kategori ganda terverifikasi: katalog `CANONICAL_CATEGORIES = {top,bottom,outer,one_piece,shoes,hijab}`; assembly outfit memakai 4 subset (`supported_outfit_categories`) (§4.D).
- Laravel belum mempunyai klien HTTP Python, konsep versi taxonomy, atau field reason codes ekivalen Python (§4.E–G).
- `v2_categories`: `category` varchar(64) nullable; `subcategory` varchar(128) nullable — batas Python sudah selaras (§4.D).

## 4. Contract Gap Analysis

### 4.A Preference Terms — keputusan: kirim *effective terms* tersimpan, Python menormalisasi ulang secara defensif

| Aspek | (1) Effective terms Laravel | (2) Raw terms |
|---|---|---|
| Konsistensi taxonomy | PHP menormalisasi saat simpan; Python menormalisasi ulang — resolved canonical bersifat idempoten | Python menormalisasi sendiri; satu pemilik normalisasi di wire |
| Normalisasi ganda | Terjadi, tetapi untuk terms resolved hasilnya sama; untuk unresolved keduanya fail-closed (tidak match) | Tidak terjadi |
| Ambiguous/unresolved | `effective_terms` PHP ikut memuat string ternormalisasi unresolved; Python resolved-only membuangnya dari matching (perilaku Stage 2 sama) | Python menerima mentah lalu memperlakukan sama |
| Biaya perubahan | **Nol** di Laravel (sudah tersimpan begitu) | Laravel harus menyimpan/mengirim ulang raw (perubahan storage + migrasi perilaku) |
| Risiko divergensi | Rendah: Stage 2 membuktikan paritas PHP↔Python pada corpus; sisa risiko tertutup pin taxonomy | Rendah-sedang: dua representasi tersimpan (raw+effective) berisiko tak sinkron |

**Rekomendasi utama: alternatif (1).** Laravel mengirim `preferred_materials`/`avoided_materials` sebagaimana tersimpan (effective terms); Python tetap menormalisasi ulang dan hanya mencocokkan terms ter-resolve. Alasan: tidak ada perubahan storage Laravel, perilaku unresolved tetap fail-closed identik, dan pin versi taxonomy (§4.E) menutup risiko divergensi versi. Status: **APPROVED** oleh pemilik proyek pada Stage 4.2.5 (B-1 di §8). Konsekuensi residual: klik profil lama yang terms-nya unresolved tidak akan pernah match di Python (sama seperti tanpa boost di Laravel untuk terms tak ter-resolve) — didokumentasikan, bukan disembunyikan.

### 4.B Material Input — pengelompokan field

| Field Laravel (`v2_material_components` + sections) | Kelas | Keputusan | Konsekuensi bila tidak dikirim/dipakai |
|---|---|---|---|
| `canonical_material` (NOT NULL) | **Required v1** (pengirim wajib; skema Python tetap opsional+deref raw demi toleransi) | Selalu kirim | Tanpa canonical & raw tak ter-resolve → komponen unknown (penalti v1) |
| `raw_label` (dari `provenance`/`source_text`) | **Required v1** (sumber fallback Python) | Selalu kirim | Tanpa keduanya komponen tak dapat dinilai |
| `material_class`, `base_fiber`, `taxonomy_status` | **Required v1 bila tersedia** (selalu tersedia di DB) | Kirim; Python menerimanya opsional | Base hilang → boost/exclusion berbasis base meleset |
| `percentage` | Optional kompatibilitas (**diimplementasikan** sebagai field transport-only) | Kirim bila non-null; engine v1 **mengabaikannya**; pemakaian untuk scoring komposisi = keputusan Stage 5 | Bila tak dikirim: tidak ada kehilangan perilaku v1; bila dikirim kini: kontrak siap tuning v2 tanpa breaking change |
| `sourcing/treatment/fiber_variant_modifier`, `decomposition_status` | Optional kompatibilitas (**diimplementasikan**) | Kirim bila non-null; engine v1 mengabaikan | Sama seperti percentage |
| `section_role`, `contact_likelihood`, `composition_total`, `composition_completeness` | Dibutuhkan ranking lanjutan (butuh restruktur `CandidateInput.sections[]`) | **PROPOSED, belum diimplementasikan** (§8 B-2) | Sinyal kontak-kulit & kelengkapan komposisi per-section belum dapat dipakai Python; matching tetap per-bahan |
| `verification_status`, eligibility fields, `provenance` utuh | **Tidak boleh dikirim** | Keputusan Laravel di sisi pengirim | Mengirimnya tidak menambah sinyal ranking yang sah dan melanggar minimisasi |
| `source_text` mentah panjang | Tidak dikirim (cukup `raw_label` hasil ekstraksi) | — | Menghindari payload membengkak & kebocoran teks katalog tak perlu |

### 4.C Product ID — samakan ke 255 (diimplementasikan)

Memperlebar batas Python (`128→255`) adalah perubahan kompatibel-mundur satu arah yang menghilangkan risiko penolakan ID sah menurut schema Laravel (`varchar(255)` unik). Alternatif "pertahankan 128 + validasi Laravel" menambah invariant ganda tanpa manfaat. **Dipilih: 255 di Python** (technical, teruji golden case 13 + unit batas).

### 4.D Category dan Subcategory

- Fakta: kolom `category` varchar(64) nullable; nilai katalog terkendali `{top,bottom,outer,one_piece,shoes,hijab}` (`CANONICAL_CATEGORIES`); assembly outfit hanya memakai 4 subset. `subcategory` varchar(128) nullable.
- Rekomendasi: **controlled vocabulary di pengirim Laravel** (Laravel menjamin nilai dari kosakatanya); Python tetap menerima string bebas ≤64/≤128 sebagai transport (menolak hanya bila melampaui batas) dan mengabaikannya dalam scoring v1. Penegakan enum di Python = **PROPOSED v2** (butir 4.D-2) karena data staging nyata dapat memuat nilai di luar 6 itu dan penolakan keras akan memutus kandidat sah.
- Nullable: valid apa adanya; kandidat tanpa kategori tetap diranking material (netral kategori).
- Kategori tak dikenal di luar kosakata: diterima transport, diabaikan engine; tidak pernah diasumsikan kompatibel-outfit.

### 4.E Taxonomy Version

- **Rekomendasi:** Laravel menyimpan `config/recommendation.php: python_taxonomy_version` bersumber env `SKINFIT_TAXONOMY_VERSION` (default `null`); klien selalu mengisi `expected_taxonomy_version` bila terkonfigurasi, omit bila tidak (Python menerima keduanya). Sinkronisasi = checklist deploy: bump versi Python (manifest) dan nilai Laravel dalam rilis yang sama.
- Bila mismatch: Python `409 taxonomy_version_mismatch`. Laravel **wajib**: log terstruktur (expected/actual dari `details`), fallback ke ranking internal/fallback aman, dan surface alert operasional — **dilarang mengabaikan lalu memakai respons**.
- Bila versi tak tersedia di Laravel (belum dikonfigurasi): request tetap jalan tanpa pin (perilaku kini), tetapi dicatat sebagai gap operasional pada integrasi awal; pin wajib sebelum production. Status: **APPROVED** oleh pemilik proyek pada Stage 4.2.5 (B-3).

### 4.F Score Semantics (kontrak semantik, dibekukan)

1. `score` adalah **skor ordering internal** Python untuk satu request — bukan probabilitas, bukan persentase akurasi/kecocokan, dan **tidak untuk ditampilkan mentah** ke pengguna.
2. Skor hanya dapat dibandingkan **di dalam satu `algorithm_version`**; lintas versi algoritme tidak bermakna (simpan selalu bersama `algorithm_version` + `taxonomy_version`).
3. Perubahan bobot engine menaikkan `algorithm_version`; Laravel menyimpan skor apa adanya untuk audit, tidak mencampurnya dengan skala skor V2 internal Laravel.
4. Urutan adalah kontraknya; skor adalah penjelas pendukung urutan.

### 4.G Reason Codes

Pemetaan ke `Outfit.recommendation_reasons` Laravel — **struktur penyimpan yang diusulkan:** entri per kandidat `{product_id, source:"python", algorithm_version, codes:[...]}` berdampingan dengan alasan Laravel yang sudah ada (tanpa menimpa). Kode Python dipertahankan verbatim (informasi tak hilang); teks tampilan pengguna adalah milik Laravel dan **tidak diubah** oleh tahap ini; tidak ada kode yang diklaim sebagai fakta terverifikasi lab — khususnya `material_unknown` berarti "Python tidak dapat me-resolve material", bukan klaim tentang produk.

| Python `reason_codes` | Arti kontrak | Pemetaan Laravel yang disarankan |
|---|---|---|
| `preferred_material_match` | Komponen cocok preferensi ter-resolve | `{code:"preferred_material_match", source:"python"}` |
| `material_unknown` | Semua komponen tak ter-resolve (skor turun) | sama, verbatim |
| `partial_material_unknown` | Sebagian tak ter-resolve | sama, verbatim |
| `missing_material_data` | Kandidat tanpa materials | sama, verbatim |

Status: **APPROVED** oleh pemilik proyek pada Stage 4.2.5 (B-4).

### 4.H Outfit Ownership

**Outfit assembly tetap di Laravel** (sudah terimplementasi dengan konteks cuaca/activity; Python meranking produk). Tidak ada `outfits[]` pada tahap ini. Keputusan ini juga sejalan arsitektur yang disepakati (`docs/architecture.md`) sehingga diperlakukan sebagai **CONFIRMED** pada register (§8), bukan usulan baru.

## 5. Proposed Final API Contract

Perubahan skema ditandai ◆ (diimplementasikan tahap ini); sisanya kontrak Stage 3/4 yang dipertahankan.

### A. `RankRequest`

| Field | Type | Required | Nullable | Constraint | Owner | Description |
|---|---|---|---|---|---|---|
| `request_id` | string | Tidak | Ya | 1–128 | Laravel (korelasi) | Diteruskan ke respons; fallback header `X-Request-ID`/UUID server |
| `allowed_product_ids` | string[] | **Ya** | Tidak | 1–5000, tiap ≤255 ◆, unik, non-blank | Laravel | Hasil filter eligibility Laravel; Python menolak inline di luar daftar |
| `inline_candidates` | CandidateInput[] | **Ya** | Tidak | 1–500, unik per `product_id` | Laravel | Kandidat ter-detail yang boleh diranking |
| `preferences` | PreferenceInput | Tidak | Ya | — | Laravel→Python | Lihat D |
| `expected_taxonomy_version` | string | Tidak | Ya | ≤32 | Laravel | Pin taxonomy; mismatch → `409` |

### B. `CandidateInput`

| Field | Type | Required | Nullable | Constraint | Owner | Description |
|---|---|---|---|---|---|---|
| `product_id` | string | **Ya** | Tidak | 1–255 ◆, unik, di-strip | Laravel | Business ID (`v2_products.product_id`) |
| `category` | string | Tidak | Ya | ≤64 | Laravel | Kosakata terkendali di pengirim (§4.D); diabaikan engine v1 |
| `subcategory` | string | Tidak | Ya | ≤128 | Laravel | Transport saja v1 |
| `materials` | MaterialInput[] | Tidak (default `[]`) | — | ≤50 | Laravel | Lihat C; kosong = missing-material netral |
| `color_families` | string[] | Tidak | — | ≤50 @ ≤64 | Laravel | Transport saja v1 |
| `attributes` | object skalar | Tidak | — | ≤50 kunci | Laravel | Generik; semantik per kunci belum disepakati (PROPOSED) |

### C. `MaterialInput`

| Field | Type | Required | Nullable | Constraint | Owner | Description |
|---|---|---|---|---|---|---|
| `raw_label` | string | **Ya** | Tidak | 1–256 | Laravel (dari provenance/`source_text`) | Label mentah; fallback resolusi |
| `canonical_material` | string | Tidak* | Ya | ≤128 | Laravel | *Wajib dikirim pengirim bila tersedia di DB (selalu); Python toleran-kosong demi fallback |
| `material_class` | string | Tidak | Ya | ≤64 | Laravel | Selaras kolom DB |
| `base_fiber` | string | Tidak | Ya | ≤128 | Laravel | Dipakai matching bila ada |
| `taxonomy_status` | string | Tidak | Ya | ≤32 | Laravel | Transport; engine tidak memakainya untuk skor |
| `percentage` ◆ | number | Tidak | Ya | 0–100 | Laravel | **Transport-only v1** (engine abaikan) |
| `sourcing_modifier` ◆ | string | Tidak | Ya | ≤64 | Laravel | Transport-only v1 |
| `treatment_modifier` ◆ | string | Tidak | Ya | ≤64 | Laravel | Transport-only v1 |
| `fiber_variant_modifier` ◆ | string | Tidak | Ya | ≤64 | Laravel | Transport-only v1 |
| `decomposition_status` ◆ | string | Tidak | Ya | ≤64 | Laravel | Transport-only v1 |

### D. `PreferenceInput` (B-1 APPROVED pada 4.2.5: effective terms tersimpan)

| Field | Type | Required | Nullable | Constraint | Owner | Description |
|---|---|---|---|---|---|---|
| `preferred_materials` | string[] | Tidak | — | ≤100 @ ≤128 | Laravel | Effective terms tersimpan (§4.A) |
| `avoided_materials` | string[] | Tidak | — | ≤100 @ ≤128 | Laravel | Hard constraint di engine |

### E. `RankResponse`

| Field | Type | Required | Nullable | Constraint | Owner | Description |
|---|---|---|---|---|---|---|
| `request_id` | string | Ya | Tidak | echo/generate | Python | Korelasi |
| `algorithm` | string | Ya | Tidak | mis. `rule-based-v2` | Python | Identitas engine |
| `algorithm_version` | string | Ya | Tidak | semver-like | Python | Skor hanya bermakna dalam versi ini (§4.F) |
| `taxonomy_version` | string | Ya | Tidak | saat ini `1.0.0` | Python | Versi taxonomy termuat |
| `ranked` | RankedCandidate[] | Ya | — | urutan skor↓, ID↑ | Python | Subset dari inline⊆allowed; avoided-match dikeluarkan |

`RankedCandidate{product_id, score finite, rank ≥1 sekuensial, reason_codes[]}` — tanpa field eligibility/verification apa pun.

### F. Error response

`ErrorResponse{code, message, details?, request_id?}` — kode & status dibekukan Stage 3 (`401 authentication_failed`, `409 taxonomy_version_mismatch`, `413 payload_too_large`, `422 validation_error|candidate_not_allowed`, `503 ranking_unavailable|taxonomy_unavailable`, `404 not_found`, `405 method_not_allowed`). Tidak ada perubahan pada tahap ini.

## 6. Golden Contract Fixtures

Berkas: `tests/fixtures/contract/golden_contract_cases.json` (15 kasus, ID sintetis `golden-*`). Ringkasan (detail input/ekspektasi di berkas):

| # | Kasus | Perilaku yang diharapkan |
|---|---|---|
| 01 | Single material preferred match | Cotton `0.8` di atas wool `0.5`, reason match |
| 02 | Multi-material | Komponen apa pun yang match memberi boost |
| 03 | Percentage composition | Field transport tervalidasi 0–100; urutan v1 tak berubah oleh % |
| 04 | Multiple sections flattened | Pengirim me-rata-sections-kan materials; match tetap bekerja |
| 05 | Material unknown | `0.3` + `material_unknown`, bukan match |
| 06 | Partially resolved | Boost + `partial_material_unknown`, tanpa penalti |
| 07 | Preferred alias raw-only | `Katun` ter-resolve → match |
| 08 | Avoided exclusion | Kandidat avoided hilang dari hasil |
| 09 | Missing material data | Netral `0.5` + `missing_material_data` |
| 10 | Empty ranking result | Semua avoided → `200 ranked:[]` |
| 11 | Category nullable | Tanpa category tetap valid & ter-rank |
| 12 | Taxonomy version mismatch | HTTP `409 taxonomy_version_mismatch` |
| 13 | Invalid product ID (>255) | Schema menolak (`validation_error`) |
| 14 | Invalid percentage (101 / −0.1) | Schema menolak |
| 15 | Candidate not in allowed | HTTP `422 candidate_not_allowed` |

Invarian di semua kasus ranked: output ⊆ inline ⊆ allowed, rank sekuensial, skor valid menurun, deterministik.

## 7. Validation Strategy

Yang **sudah dijalankan** pada tahap ini (Python saja):

- Schema validation: 15 golden cases + batas percentage/ID (`tests/test_contract_finalization.py`).
- Parity semantik materials: resolusi candidate/preference lewat taxonomy Stage 2 (alias, uncertain→no-match) — dibuktikan kasus 05–08.
- Subset invariant, determinisme, hard-exclusion, ordering: engine tests Stage 4 + golden di atas.
- HTTP contract: mismatch `409` & not-allowed `422` via TestClient; suite penuh hijau (§11).

Yang **belum dapat dijalankan** (jangan diklaim): serialization Laravel→JSON dan parity lintas-repo nyata, karena klien Laravel belum ada. Harness yang dibutuhkan (4.2 lanjutan, tanpa implementasi di sini):

1. Laravel test menyimpan payload golden (JSON yang sama) lewat serializer pengirimnya → kirim ke Python `TestClient`/server lokal → bandingkan respons terhadap ekspektasi fixture per `id`.
2. Laravel contract test menerima respons golden → validasi subset + mapping reason codes ke penyimpanan `recommendation_reasons`.
3. Normalisasi parity: istilah effective_terms tersimpan → resolusi Python (resolved-only) dibandingkan terhadap hasil PHP untuk daftar terms yang sama (dataset kecil terkontrol).

## 8. Decision Register

### A. Technical decisions (dapat diputuskan dari source; yang bertanda ◆ sudah diimplementasikan)

| No. | Keputusan | Rekomendasi | Alasan | Dampak | Approval Required |
|---|---|---|---|---|---|
| T-1 ◆ | Batas `product_id` | Samakan Python ke 255 | Menghilangkan penolakan ID sah; kompatibel-mundur | Skema + golden 13 | Tidak (teknis, aditif) |
| T-2 ◆ | Field material transport | Tambah `percentage`, 3 modifier, `decomposition_status` sebagai opsional transport-only | Menutup kehilangan data tanpa mengubah scoring v1; siap Stage 5 | Skema; engine abaikan | Tidak (teknis, aditif) |
| T-3 | Bentuk section | Tunda restruktur `sections[]`; pengirim me-flatten untuk v1 | Kontak/composition adalah sinyal Stage 5, bukan syarat ranking v1 | Limitasi terdokumentasi | Tidak (penundaan eksplisit) |
| T-4 | Skor = ordering score internal | Bekukan semantik §4.F | Mencegah salah tafsir lintas skala/versi | Dokumentasi + penyimpanan Laravel | Tidak (semantik kontrak) |
| T-5 | Outfit ownership | Assembly tetap di Laravel | Sudah terimplementasi + konteks cuaca di sana; kontrak Python tak punya `outfits[]` | Nol perubahan kode | Tidak (arsitektur disepakati) |

### B. Product/architecture decisions (PROPOSED — persetujuan pemilik proyek)

| No. | Keputusan | Rekomendasi | Alasan | Dampak | Approval Required |
|---|---|---|---|---|---|
| B-1 | Sumber bentuk preference terms | Kirim *effective terms* tersimpan; Python re-normalisasi resolved-only | Nol perubahan storage Laravel; fail-closed konsisten | Klien Laravel meneruskan array tersimpan apa adanya | **APPROVED (4.2.5)** |
| B-2 | Section/contact/composition di kontrak | Tambah `sections[]` pada revisi kontrak berikutnya (setelah ownership scoring diputuskan) | Sinyal kontak-kulit berpotensi material; mengubah `CandidateInput` adalah breaking design | Skema v2 + scoring ulang | **DEFERRED (4.2.5)** |
| B-3 | Mekanisme pin taxonomy di Laravel | Config `python_taxonomy_version` (env), selalu kirim bila terisi; `409` → fallback+alert, tak diabaikan | Satu-satunya pengaman drift versi | Config Laravel (`config/skinfit_python.php`) + runbook deploy | **APPROVED (4.2.5)** |
| B-4 | Wadah reason codes di Laravel | Simpan verbatim sebagai entri `{code, source:"python", algorithm_version}` di samping alasan Laravel | Audit tanpa kehilangan; teks UI tetap milik Laravel | Skema penyimpanan Laravel | **APPROVED (4.2.5)** |
| B-5 | Enum kategori Python | Transport string bebas kini; enum `{top,bottom,outer,one_piece,shoes,hijab}` div2 setelah Laravel mengonfirmasi nilai DB | Enum keras kini berisiko menolak katalog nyata | Validasi Python masa depan | **DEFERRED (4.2.5)** |
| B-6 | Pemakaian `percentage` dalam skor | Tunda ke Stage 5 (butuh tuning + parity terhadap matcher Laravel) | Mengubah skor tanpa evaluasi mengundang regresi | Engine | **DEFERRED ke Stage 5 (4.2.5)** |

## 9. Known Limitations

- Kontrak belum dijalankan dari Laravel; semua bukti adalah sisi Python (schema/engine/TestClient/smoke).
- V1 scoring mengabaikan percentage/modifiers/decomposition/section-contact meskipun kini dapat ditransport.
- Field `preferences` dan detail field material tambahan berstatus PROPOSED (B-1/B-2) sampai disetujui.
- Batas ukuran body hanya via `Content-Length`; chunked belum diukur.
- Tidak ada metrik efektivitas (belum ada human labels) — urutan saat ini adalah heuristik terdokumentasi, bukan klaim kualitas.

## 10. Stage 4.3 Prerequisites

1. Persetujuan (atau koreksi) atas B-1..B-4 (minimal B-1 & B-3) dari pemilik proyek.
2. Harness lintas-repo sesuai §7 butir 1–3 (fixture JSON yang sama dikonsumsi Laravel serializer).
3. Keputusan kepemilikan outfit assembly ditegaskan ulang di 4.3 (rekomendasi audit: tetap Laravel) sebelum desain slot apa pun di Python.
4. Untuk profiling: keputusan aliran sinyal adaptif agregat (4.4) — jangan dibekukan di 4.3 secara diam-diam.

## 11. Final Status

**COMPLETE WITH LIMITATIONS**

Alasan: analisis gap A–H lengkap terhadap source aktual; kontrak final diusulkan per-field; perubahan aditif yang aman (T-1/T-2) diimplementasikan dan terbukti oleh 15 golden fixtures + suite penuh; keputusan yang membutuhkan pemilik ditandai PROPOSED tanpa menyamar sebagai final. Limitasi: belum ada validasi lintas-repo nyata (butuh klien Laravel), fields lanjutan (section/contact) ditunda secara eksplisit, dan B-1..B-6 menunggu persetujuan.
