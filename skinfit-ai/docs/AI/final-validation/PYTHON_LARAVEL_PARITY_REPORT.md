# Python–Laravel Parity Report (bukti aktual sesi 2026-12-13)

Status: **READY WITH LIMITATIONS** sebagai dokumen investigasi — semantics terpetakan, tidak ada perubahan production code di kedua repo.
Metode: pembacaan kode produksi aktual + 5 golden scenarios identik yang **dijalankan** di kedua engine (Python `RuleBasedV2RankingService` langsung; Laravel `V2MaterialMatcher::evaluate` via stub model in-memory read-only, tanpa bootstrap DB). Jalur produksi Laravel = V2 (`V2RecommendationService` + `V2MaterialMatcher` + `V2EligibilityGate`, `app/Services/Recommendation/V2/`); engine non-V2 adalah jalur Garment legacy.

## Ringkasan perbedaan per dimensi

| Dimensi | Python (bukti) | Laravel (bukti) | Klasifikasi |
|---|---|---|---|
| Eligibility kandidat | Tidak menilai; percaya `allowed_product_ids` (`schemas/rank.py`, `api/routes/rank.py`) | Fail-closed gate tier `verified_eligible`+ratified / `valid_unverified` (`V2EligibilityGate.php:26-66`), pre-filter + re-check | **Hanya Laravel** (by design) |
| Avoided | Hard-exclude sebelum scoring, tanpa contact exception (`rule_based.py:97-98`) | Hard-exclude **kecuali** `unlikely_direct` → soft penalty −10 (`V2MaterialMatcher.php:130-139`) | Semantics sama inti, **beda tepi (G3)** |
| Preferred | Boost tunggal `0.30 × contact × composition` (`rule_based.py:156-172`) | Per-komponen `pctRatio × contact × 20`, dirata-rata per section (`V2MaterialMatcher.php:142-155`) | Arah sama, **formula beda** |
| Unknown | Unresolved tak pernah match; −0.20 fully-unknown; parsial retain + flag (`rule_based.py:198-211`) | Komponen uncertain **hard-exclude**; contact unknown −2; preference unresolved → warning (`V2MaterialMatcher.php:108-121`) | **Beda nyata (G4)** — tiga arti "unknown" berbeda |
| Composition | Relatif matched%/total% hanya bila semua baris lengkap; >100% → abaikan faktor (`rule_based.py:215-236`) | Absolut `pct/100` per komponen; missing → 0; >100 clamp diam-diam | Konsep sama, formula beda |
| Contact weights | Nilai identik (1.0/0.75/0.5/0.25); max-row; absen → 1.0; tanpa penalty unknown (`rule_based.py:53-58,158-164`); **dorman di wire** (serializer Laravel membuang field) | Nilai identik (`config/recommendation.php:60-67`); selalu diterapkan; unknown −2; section-level fail-closed normalize | Nilai sama, **aplikasi beda** (§B-2) |
| Contextual | Library-only: bucket suhu + agregasi bukti (weather/activity) (`features/contextual_aggregation.py`); ranker ±0.10 hanya `activity=any` | BMKG `weather_tag` → layering bonus + trigger penalties; tanpa inferensi bucket bukti | **Mekanisme beda, masing-masing satu sisi** |
| Adaptive weights | Bucket biner ±0.10 satu kali per arah, tanpa persistensi | Persisten per (type,value), delta ±0.5/0.75, clamp [−3,3] (`PreferenceAdaptationService.php`) | Laravel produksi; analog Python **tidak ekuivalen** |
| Price | Tidak ada field/scoring | Soft +3/−5; strict hard-filter (`V2RecommendationService.php:429-442,628-631`) | **Hanya Laravel** |
| Color | Ditransport, tidak pernah di-score | Preferred +3; adaptive color weights | **Hanya Laravel** |
| Fit | Tidak ada field fit | Match +2; `avoided_fits` hard-exclude; friction penalty | **Hanya Laravel** |
| Outfit harmony | Ranking kandidat tunggal; tanpa assembly | `OutfitHarmonyEvaluator` color/pattern | **Hanya Laravel** |
| Score breakdown | `ScoreBreakdown` internal [0,1]; wire hanya total+rank+reason codes | Float opaque (tier +1000 dsb.); `internal_score` tidak diekspos | **Skala tidak comparable** |
| Tie-breaking | `(-score, product_id)` atas skor ter-round 10dp (`rule_based.py:111`) | Skor desc, `product_id` asc, epsilon 1e-9 (`V2RecommendationService.php:881-889`) | **Semantics sama** |
| Explanation | Reason codes mesin per kandidat (`preferred_material_match`, dst.) | Kalimat Bahasa Indonesia `reasons/warnings/missing_data_notices` + structured `evidence[]` | Kosakata & kanal beda (by design kontrak) |

Matriks Stage 6 lama (`stage-6/STAGE_6_SYSTEM_VALIDATION_REPORT.md:57-76`) masih benar untuk eligibility/price/color/fit/harmony/adaptive, tetapi **kedaluwarsa** pada contact/composition (Stage 7 sudah mengimplementasikannya di Python, tetap tanpa paritas skor — `stage-7/STAGE_7_RECOMMENDATION_ENGINE_REPORT.md:113-118`).

## Golden scenarios yang benar-benar dijalankan

Input semantik sama untuk kedua engine (Python: baris material flattened; Laravel: sections→components).

| ID | Skenario | Python aktual | Laravel aktual | Kesimpulan |
|---|---|---|---|---|
| G1 | Blend cotton 60% + polyester 40% (`likely_direct`), preferred=[cotton] | score **0.68**, codes `[contact_weighted_match, composition_weighted_match, preferred_material_match]` | `material_score=12`, tidak exclude | Arah sama (match terdeteksi), formula/skala beda |
| G2 | Cotton 100%, preferred=[cotton]; A `likely_direct` vs B `unlikely_direct` | A **0.8**; B **0.575** | A **20.0**; B **5.0** | Nilai bobot contact identik, agregasi beda |
| G3 | Polyester 100% `unlikely_direct`, avoided=[polyester] | **Dikeluarkan total** (tidak muncul di ranked) | **Tetap tampil**: `hard_excluded=false`, `unlikely_avoided_penalty=-10` + warning | ⚠️ Divergensi semantics nyata |
| G4 | Cotton 60% canonical + komponen 40% `uncertain_review`, preferred=[cotton] | **Tetap 0.68** + `partial_material_unknown` (tanpa penalty) | **`hard_excluded=true`** (skor material 12 tidak relevan karena exclude) | ⚠️ Penanganan unknown berlawanan |
| G5 | Dua section: cotton 100% `likely` + wool 100% `possible`, preferred=[cotton] | Flattened: **0.8** + `composition_invalid_ignored` (total 200%) | Rata-rata section: **(20+0)/2 = 10.0** | Kehilangan konteks section saat flattening |

## Klasifikasi akhir

- **Semantics sama:** deterministik tie-break; inti preferred-match mengangkat & avoided-match menyingkir (dengan pengecualian G3); enum contact & nilai bobotnya.
- **Semantics berbeda:** formula preferred/composition (relatif vs absolut, max vs rata-rata section), unknown (G4), avoided×contact (G3), skala skor ([0,1] vs tier +1000), kosakata penjelasan.
- **Hanya Laravel:** eligibility/verification gate, price/color/fit, harmony + assembly outfit, adaptive persisten, weather BMKG + layering/trigger, persistensi outfit.
- **Hanya Python:** score breakdown formal internal, contextual inferred library (bucket bukti, TTL 90 hari), manifest eksperimen, offline benchmark tools.
- **Belum dapat dibandingkan pada wire yang sama:** adaptive (butuh baris persisten Laravel) dan contextual Python (library-only, tidak lewat HTTP) — tidak ada golden wire bersama untuk keduanya; harness kontrak yang ada (`tests/test_cross_repo_harness.py`) membuktikan kompatibilitas *serializer↔schema* untuk golden 01/03/04/08, **bukan** paritas skor.

## Kesimpulan F-02

Python **tidak** menggantikan Laravel dan angka skor kedua engine **tidak boleh dibandingkan**. Perbedaan di atas adalah kontrak eksperimental yang disengaja, bukan bug yang diperbaiki dengan mengubah skor Laravel. Bila suatu saat paritas skor diinginkan, keputusan itu adalah perubahan semantics produk (terutama G3/G4) yang membutuhkan persetujuan eksplisit pemilik — di luar scope sesi ini.


## Pembaruan B-2 (pasca implementasi A + null-A)

Contact likelihood kini mengalir pada jalur eksperimental: serializer Laravel me-broadcast contact section server-side ke baris material flattened (material sama antar-section memakai maksimum), dan Python men-score-nya dengan semantics yang sudah ada. **Tidak ada perubahan pada divergensi di atas:** contact multi-baris tetap maksimum (bukan rata-rata section), avoided `unlikely_direct` tetap hard-exclude di Python vs soft −10 di Laravel (G3), komponen `uncertain_review` tetap retain+flag vs hard-exclude (G4), dan komposisi multi-section ter-flatten tetap dapat terabaikan. Jalur production Laravel tidak menggunakan serializer ini dan tidak berubah. Detail + status berjenjang: `B2_IMPLEMENTATION_REPORT.md`.
