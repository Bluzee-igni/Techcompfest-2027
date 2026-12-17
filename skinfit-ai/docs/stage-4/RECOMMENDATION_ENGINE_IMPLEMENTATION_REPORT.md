# Stage 4 — Recommendation Engine Implementation Report

## Repository Baseline

- `skinfit-ai` branch `main`, tanpa commit (seluruh pohon untracked) — identik dengan baseline sesi sebelumnya; **tidak ada commit/push**.
- Kondisi aktual terverifikasi (bukan asumsi laporan lama): factory Stage 3 mounts `/health`, `/ready`, `POST /api/v1/rank` dengan `UnavailableRankingService` sebagai default (`503`); taxonomy Stage 2 lengkap dan teruji (`normalize_material`, `normalize_material_list`, decomposer, matching); paket `features/` & `ranking/` semula kerangka kosong; dataset runtime tidak dibaca engine (engine stateless atas kandidat inline).
- Laravel (`Techcompfest-2027`) hanya dibaca sebagai referensi kontrak lama bila diperlukan; **tidak diubah**. Perbedaan dokumentasi-vs-kode yang ditemukan: dokumen Stage 3 menyatakan default `503` — kondisi aktual saat mulai tugas memang begitu; tugas ini mengubahnya secara terdokumentasi di sini (bukan perubahan kontrak HTTP).

## Arsitektur Aktual

```text
POST /api/v1/rank (auth X-Service-Token, taxonomy pin, candidate⊆allowed)
  → RuleBasedV2RankingService.rank()
      → preference_features()      (features/material_features.py)
      → candidate_material_features() per kandidat
      → hard filter avoided → skor → sort (-score, product_id)
  → RankResponse{request_id, algorithm, algorithm_version, taxonomy_version, ranked[]}
```

- Protokol `RankingService` dan `UnavailableRankingService` tetap di `ranking/service.py`; engine baru di `ranking/rule_based.py`. Factory kini default ke engine; unavailable hanya bila diinjeksi eksplisit (dipakai test kontrak).
- `/health` (liveness) dan `/ready` (taxonomy integrity) tidak berubah. Auth, error contract, limits, taxonomy pin Stage 3 **tidak diubah**.

## Feature Engineering

Modul baru `src/skinfit_ai/features/material_features.py` — deterministik, hanya dari data yang benar-benar ada di request:

- **Candidate:** tiap `MaterialInput` diresolusi: `canonical_material` inline (dibersihkan via `clean_material_text`, base diturunkan bila kosong lewat normalizer) menang; bila tidak ada, `raw_label` dinormalisasi taxonomy. Hasil: `terms` (canonical ∪ base_fiber ter-resolve), `known_count`, `unknown_count`, `has_missing_materials`.
- **Preferences:** `preferred_materials`/`avoided_materials` (istilah mentah) dinormalisasi via `normalize_material_list`; hanya item **resolved** (canonical + base) yang menjadi terms. Istilah ambiguous/unrecognized tidak pernah menjadi match.
- Fitur yang **tidak** dibuat dari data absen: kategori/subcategory, warna, dan `attributes` saat ini tidak memengaruhi skor (tercatat sebagai limitasi v1). Tidak ada duplikasi taxonomy Laravel — resolusi selalu lewat registry Stage 2 yang terverifikasi checksum.

## Algoritma yang Diimplementasikan

Rule-Based V2 v1 (`algorithm="rule-based-v2"`, `algorithm_version="1.0.0"`), heuristik transparan tanpa klaim efektivitas (belum ada human relevance labels — `docs/architecture.md`):

| Komponen | Nilai | Alasan |
|---|---|---|
| Skor dasar | `0.50` | Netral: unknown ≠ cocok. |
| Preferred match (canonical/base ∩ preferred terms) | `+0.30`, reason `preferred_material_match` | Sinyal preferensi utama. |
| Semua material unknown (ada material, tak satu pun ter-resolve) | `−0.20`, reason `material_unknown` | Kurang bukti, bukan pelanggaran. |
| Sebagian unknown | `+0` (flag), reason `partial_material_unknown` | Transparansi tanpa penalti ganda. |
| Tanpa data material | `+0`, reason `missing_material_data` | Netral; tidak diasumsikan cocok. |
| **Avoided match (hard)** | **Dikeluarkan dari `ranked`** | Hard constraint tak bisa dikalahkan skor. |

Skor di-clamp `[0,1]`; bobot adalah keputusan v1 terdokumentasi menunggu tuning produk (lihat Unresolved).

## Mekanisme Ranking

Urutan: skor menurun → tie-break `product_id` menaik; `rank` sekuensial 1..n. Output selalu subset inline candidates (yang juga ⊆ allowed). Kandidat avoided tidak muncul sama sekali. Semua kandidat avoided → `ranked: []` dengan HTTP `200` (bukan error).

## Outfit Composition Status

**Belum diimplementasikan — disengaja.** Kontrak respons beku Stage 3 hanya memuat daftar produk ter-rank, tanpa struktur outfit; semantik slot kategori (`category`/`subcategory` string bebas pada kandidat) belum dikonfirmasi dengan Laravel. Membuat outfit sekarang berarti mengarang kategori/kombinasi. Yang dibutuhkan untuk tahap outfit: (1) taksonomi slot kategori terkonfirmasi, (2) aturan komposisi (slot wajib/opsional, jumlah per slot, kompatibilitas), (3) persetujuan ekstensi kontrak respons (mis. field `outfits`). Ranking produk adalah fondasi yang sudah jalan.

## API Integration

- `POST /api/v1/rank` kini mengembalikan ranking nyata `200` untuk request valid (default factory). Auth, error contract, `request_id`, pin taxonomy `409`, batas ukuran `413`, dan readiness **tidak berubah**.
- Satu-satunya perubahan perilaku: default service `UnavailableRankingService` → `RuleBasedV2RankingService`. Test kontrak Stage 3 diperbarui sebatas itu (unavailable kini eksplisit-inject), sisanya utuh.

## Test Results

| Suite | Hasil aktual |
|---|---|
| `tests/test_recommendation_engine.py` (baru, TDD: RED teramati dulu) | **15 passed** |
| `tests/test_api_contract.py` (diperbarui seperlunya) | **22 passed** |
| Full `pytest tests -q` tanpa env | **217 passed, 8 skipped** |
| `mypy src tests` (strict) | **Success, 52 files** |
| `ruff check` + `format --check` pada file tersentuh | **lulus** (utang repo lama tak disentuh) |
| Smoke HTTP nyata (uvicorn dev, token dummy) | **7/7 PASS**, server dimatikan setelahnya |

Cakupan unit mencakup: preferensi (termasuk alias Indonesia `Katun`→cotton), avoided (canonical & base-fiber), unknown tidak-match, istilah preferred tak dikenal, missing neutral, partial unknown, subset & validitas skor, deterministik, ranking kosong bila semua avoided, HTTP default `200`, unavailable eksplisit `503`.

**Tidak dijalankan/diklaim:** Newman (tidak tersedia; collection diperbarui & divalidasi JSON), metrik efektivitas apa pun (tidak ada ground truth).

## Contoh Input dan Output Aktual

Request (smoke test, token dummy):

```json
{
  "request_id": "smoke-stage4",
  "allowed_product_ids": ["synthetic-prod-a", "synthetic-prod-b"],
  "inline_candidates": [
    {"product_id": "synthetic-prod-b", "category": "top", "materials": [{"raw_label": "Wool"}]},
    {"product_id": "synthetic-prod-a", "category": "top", "materials": [{"raw_label": "Cotton"}]}
  ],
  "preferences": {"preferred_materials": ["cotton"], "avoided_materials": ["polyester"]},
  "expected_taxonomy_version": "1.0.0"
}
```

Response aktual (`200`):

```json
{
  "request_id": "smoke-stage4",
  "algorithm": "rule-based-v2",
  "algorithm_version": "1.0.0",
  "taxonomy_version": "1.0.0",
  "ranked": [
    {"product_id": "synthetic-prod-a", "score": 0.8, "rank": 1, "reason_codes": ["preferred_material_match"]},
    {"product_id": "synthetic-prod-b", "score": 0.5, "rank": 2, "reason_codes": []}
  ]
}
```

## Known Limitations

- Bobot v1 (`0.50/+0.30/−0.20`) adalah heuristik awal tanpa tuning berbasis data; tidak ada klaim Precision/NDCG.
- Skor hanya memakai fitur material; kategori/warna/attributes belum memengaruhi (menunggu konfirmasi semantiknya).
- Istilah preferensi ambiguous/unrecognized tidak pernah match (fail-closed) — kandidat yang hanya cocok lewat istilah ambigu tidak ter-boost.
- Matching avoided/preferred bersifat term-level (canonical/base ∪), bukan probabilitas komposisi; proporsi material kandidat tidak dipakai (kontrak inline belum menyediakan bobot komposisi).
- Limit ukuran body hanya via `Content-Length` (chunked belum diukur streaming).
- Outfit composition belum ada (lihat statusnya).

## Laravel Integration Readiness

1. **Base URL:** konfigurasi environment Laravel (mis. `http://127.0.0.1:8000` lokal); service bind internal saja.
2. **Auth header:** `X-Service-Token: <shared token>` pada `POST /api/v1/rank`; `/health` & `/ready` tanpa auth.
3. **Request schema:** `RankRequest` Stage 3 (envelope hybrid) — lihat `docs/stage-3/API_CONTRACT_DESIGN.md` §5 dan `API_CONTRACT_EXAMPLES.md`. `preferences`/field taxonomy kandidat berstatus PROPOSED sampai Laravel mengonfirmasi bentuk kirimnya.
4. **Response schema:** `RankResponse` (§6 Stage 3) — `ranked[]` subset input, terurut deterministik.
5. **Contoh aktual:** § Contoh di atas (diverifikasi smoke HTTP).
6. **Error handling:** Laravel wajib menangani `401/409/413/422/503` secara eksplisit dan memetakan ke degradasi aman (fallback ranking internal Laravel / rekomendasi kosong yang aman), tidak menampilkan error mentah Python ke pengguna.
7. **Timeout & retry:** POST rank bersifat stateless tanpa side-effect → aman di-retry dengan backoff singkat; Laravel sebaiknya memakai timeout pendek (hitungan detik, mis. 2–5 dtk sebagai rekomendasi awal — angka final keputusan Laravel) lalu fallback, bukan menunggu tanpa batas. `GET /health|/ready` untuk probe sebelum memanggil rank.
8. **Taxonomy compatibility:** kirim `expected_taxonomy_version` (saat ini `"1.0.0"`); mismatch dijawab `409` — Laravel harus memperbarui pin atau surface error terstruktur, bukan mengabaikan.
9. **Validasi ulang wajib Laravel:** subset-check `ranked ⊆ submitted`, eligibility/verification/avoided final tetap keputusan Laravel (Python sudah mengeluarkan avoided-match, tetapi Laravel tidak boleh bergantung padanya), dedupe & batas tampil tetap di Laravel.
10. **Data yang disimpan Laravel:** simpan `request_id`, `algorithm_version`, `taxonomy_version`, urutan & skor hasil rank bersama outfit yang dipersist; jangan simpan token di DB/log.
11. **Cara memanggil:** filter kandidat di Laravel (eligibility/verification/avoided) → POST envelope dengan token → validasi ulang respons → persist/ tampilkan. Python tidak pernah menulis DB.

## File yang Berubah

Baru: `src/skinfit_ai/features/material_features.py`, `src/skinfit_ai/ranking/rule_based.py`, `tests/test_recommendation_engine.py`, dokumen ini.
Diubah: `src/skinfit_ai/api/app.py` (default service), `tests/test_api_contract.py` (test unavailable kini injeksi eksplisit), `postman/SkinFit_AI_API.postman_collection.json` (ekspektasi engine tersedia), `docs/api-audit/API_OPERATING_GUIDE.md` + `API_CONTRACT_EXAMPLES.md` (konsistensi pasca-engine).
Tidak diubah: skema/kontrak HTTP, taxonomy, Laravel, dataset.

## Keputusan yang Belum Dapat Diselesaikan

1. **Bobot & tuning skor v1** — perlu keputusan produk + data berlabel; saat ini heuristik terdokumentasi.
2. **Bentuk final kandidat inline** (material fields/`attributes`) dan **preferences** — menunggu konfirmasi Laravel.
3. **Outfit composition** — butuh taksonomi slot + aturan komposisi + keputusan ekstensi kontrak respons.
4. **Semantik `score` lintas versi** (rentang/kalibasi) dan perluasan `reason_codes`.
5. **Apakah allowed-tanpa-inline ikut diranking** di masa depan (kini hanya inline).
6. **Deployment**: rotasi token, mTLS/rate-limit, bind jaringan, streaming body limit.

## Status

**READY WITH LIMITATIONS** — endpoint menghasilkan rekomendasi nyata yang teruji (unit + HTTP smoke + Postman diperbarui), dengan limitasi v1 di atas. Belum dinyatakan READY FOR LARAVEL INTEGRATION tanpa catatan karena bobot belum dituning, outfit belum dikomposisi, dan field PROPOSED belum dikonfirmasi Laravel.
