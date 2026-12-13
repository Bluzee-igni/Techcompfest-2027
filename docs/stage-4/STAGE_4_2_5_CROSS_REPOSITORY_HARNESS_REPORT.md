# Stage 4.2.5 — Cross-Repository Contract Harness Report

Bukti kompatibilitas kontrak dari fixture yang sama di kedua repository. Ini **harness**, bukan production integration: tidak ada HTTP client Laravel, tidak ada perubahan algoritma/scoring, tidak ada perubahan database.

## 1. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD awal | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal | 3 modified teammate (`config/recommendation.php`, `resources/js/app.tsx`, `routes/web.php`) + 9 untracked pilot-eval | seluruh pohon untracked |
| Status akhir | 15 baris = 12 awal + **3 path baru sesi ini** (`app/Services/Python/`, `config/skinfit_python.php`, `tests/Unit/PythonContractHarnessTest.php`); revisi teammate tak tersentuh | sama + file sesi ini (§11) |
| Versi | Laravel framework `^13.17`, PHP 8.5.4 lokal | FastAPI 0.167.0, Pydantic 2.14.4, Python 3.12 |

Keputusan sadar: konfigurasi taxonomy ditempatkan di **file config baru** `config/skinfit_python.php` (bukan `config/recommendation.php` yang sedang dimodifikasi teammate) agar tidak ada irisan kerja.

## 2. Approved Decisions

Dicatat dari persetujuan pemilik proyek dan diperbarui di decision register Stage 4.2 (§8) tanpa mengubah temuan historisnya:

| ID | Keputusan | Status tercatat |
|---|---|---|
| B-1 | Effective terms tersimpan; Python re-normalisasi resolved-only | **APPROVED** |
| B-2 | Section/contact/composition belum di kontrak v1 (flatten oleh pengirim) | **DEFERRED** |
| B-3 | Laravel taxonomy pin + mismatch fail-safe | **APPROVED** |
| B-4 | Reason codes Python disimpan terpisah dari alasan Laravel | **APPROVED** |
| B-5 | Enum kategori Python | **DEFERRED** |
| B-6 | Percentage belum dipakai scoring (Stage 5) | **DEFERRED ke Stage 5** |

Implementasi harness ini hanya menyentuh yang APPROVED (B-1 serializer meneruskan effective terms apa adanya; B-3 config+validator; B-4 mapper validator). B-2/B-5/B-6 ditegakkan sebagai perilaku kini: flatten sections, kategori string bebas, percentage transport-only.

## 3. Harness Architecture

```text
Golden fixture bersama (satu berkas, milik skinfit-ai)
  tests/fixtures/contract/golden_contract_cases.json
        │
        ├─ Laravel unit tests (tests/Unit/PythonContractHarnessTest.php)
        │    membaca berkas yang sama via path relatif ../skinfit-ai/…
        │    → PythonRankRequestSerializer (array murni, tanpa DB)
        │    → PythonRankResponseValidator (subset, rank, taxonomy, reason mapping)
        │
        └─ Python bridge tests (tests/test_cross_repo_harness.py)
             menjalankan serializer PHP yang sama via bootstrap CLI terisolasi
             (stdin JSON sintetis → stdout payload ter-serialisasi)
             → payload yang sama masuk FastAPI TestClient
             → respons dibandingkan dengan ekspektasi fixture
```

Tidak ada server HTTP yang dijalankan untuk jembatan ini (bootstrap CLI + TestClient in-process): cukup untuk membuktikan kompatibilitas serializer↔schema↔engine↔validator tanpa menyentuh database development. Test Laravel tidak memakai `RefreshDatabase` dan tidak melakukan query.

Di kedua sisi, ketidakhadiran prasyarat membuat test **skip eksplisit** (Python: tanpa `SKINFIT_LARAVEL_REPO`/php/vendor; Laravel: fixture sibling wajib ada — tanpa itu test gagal tegas, bukan skip senyap).

## 4. Shared Fixture Strategy

- Satu sumber kebenaran: `skinfit-ai/tests/fixtures/contract/golden_contract_cases.json` (15 kasus Stage 4.2). Laravel **tidak** menyalinnya; test Laravel membacanya langsung dari path sibling (`../skinfit-ai/…` dari root Laravel). Bila kedua repo tidak bersaudara di disk, test Laravel gagal dengan pesan path — keterbatasan yang disengaja dan terdokumentasi (alternatif salinan justru menciptakan risiko drift fixture).
- Kasus jembatan lintas-repo yang dijalankan end-to-end PHP→Python: `01` single-material, `03` percentage, `04` sections-flattened, `08` avoided-exclusion, plus pin mismatch dan reason-preservation (dari `01`). Kasus lain (unknown/partial/missing/empty/null-category/invalid) terbukti di sisi Python (Stage 4.2 golden suite) dan serializernya ter-cover unit Laravel (flatten, ≤255, null-category, subset). Matriks ini eksplisit agar tidak ada klaim berlebih.

## 5. Laravel Serialization Results

`App\Services\Python\PythonRankRequestSerializer` (whitelist; verification/eligibility/provenance **tidak pernah** disalin):

- Menyalin selalu: `product_id` (divalidasi 1–255), `category`/`subcategory` bila non-null, `color_families` bila ada.
- Materials: sections diratakan; tiap komponen → `raw_label` (dari `provenance.raw_label`, fallback `source_text`, fallback canonical), `canonical_material`, `material_class`, `base_fiber`, `taxonomy_status` bila terisi; `percentage` (float) + modifier + `decomposition_status` bila non-null.
- Invariant pengirim ditegakkan: kandidat di luar `allowed_product_ids` → `InvalidArgumentException`; `product_id` >255 → exception; komponen tanpa label/canonical → exception (fail-closed).
- Preferences diteruskan verbatim (effective terms tersimpan, B-1); `expected_taxonomy_version` hanya bila config `skinfit_python.python_taxonomy_version` terisi non-kosong.

Hasil unit Laravel: **10 passed, 39 assertions** — termasuk padanan fixture 01/03/04/11, subset ditolak, ID>255 ditolak, dan tidak adanya string `verification_status`/`provenance`/`eligibility` pada payload.

## 6. Python Contract Results

- Golden suite Stage 4.2 (15 kasus) + batas percentage/ID: hijau di suite penuh.
- Bridge: payload keluaran serializer Laravel **diterima** Python dan menghasilkan urutan persis ekspektasi fixture untuk kasus 01/03/04/08; persentase terangkut tetapi terbukti **tidak mengubah skor v1** (`0.8` sama seperti tanpa %); sections terflatten terbukti setara.
- Invariant subset terbukti di kedua arah (serializer menolak di luar allowed; Python `422 candidate_not_allowed`; engine subset).

## 7. Taxonomy Version Validation

- Konfigurasi: `config/skinfit_python.php` → `python_taxonomy_version` dari env `SKINFIT_TAXONOMY_VERSION` (file baru; tidak menyentuh `config/recommendation.php` milik teammate).
- Serializer menyertakan `expected_taxonomy_version` hanya bila terkonfigurasi.
- Bridge mismatch: env `SKINFIT_TAXONOMY_VERSION=9.9.9` → payload memuat pin tersebut → Python menjawab **`409 taxonomy_version_mismatch`** dengan `details.actual="1.0.0"` — terbukti end-to-end.
- Sisi Laravel: `PythonRankResponseValidator` membandingkan versi respons terhadap pin (parameter eksplisit atau config), me-log terstruktur `skinfit.taxonomy_version_mismatch` `{expected, actual, algorithm, algorithm_version, request_id}` (**ter-assert via Log spy**), lalu melempar `TaxonomyVersionMismatchException(expected, actual)` — respons **tidak boleh dipakai** pemanggil; fallback aman adalah tanggung jawab pemanggil integrasi (di luar harness, tidak diklaim teruji).
- Bila pin kosong: validator melewati pemeriksaan versi (perilaku Stage 4.2 terdokumentasi; pin wajib sebelum production adalah keputusan operasional B-3).

## 8. Reason Code Validation

- Validator memetakan tiap item ranked menjadi `{product_id, source:"python", algorithm_version, codes:[...]}` dengan kode Python **verbatim** (`preferred_material_match` terbukti end-to-end: serializer→Python→validator unit).
- Bentuk ini memang **terpisah** dari alasan Laravel (entri baru, bukan penimpaan; harness tidak menulis ke DB mana pun).
- Validator menolak respons yang melanggar subset/rank sekuensial/skor tak hingga — alasan tak valid tidak lolos diam-diam.
- Kode adalah penjelasan, bukan bukti verifikasi laboratorium; teks pengguna tetap milik Laravel.

## 9. Cross-Repository Test Results

| Uji | Hasil aktual |
|---|---|
| Laravel unit harness (`PythonContractHarnessTest`) | **10 passed, 39 assertions** |
| Python bridge (`test_cross_repo_harness.py`, live) | **7 passed** (4 golden end-to-end + pin mismatch + reason + import guard) |
| Python penuh tanpa env Laravel | **236 passed, 14 skipped** (bridge 6 di-skip + 8 live taxonomy) |
| Python penuh dengan `SKINFIT_LARAVEL_REPO` | **250 passed** |
| `mypy src tests` (strict) | **Success, 54 files** |
| `ruff check`/`format --check` file tersentuh | **lulus** (utang repo 15 E501 tak berubah) |
| Laravel full suite / DB test | **tidak dijalankan** (di luar kebutuhan harness; berisiko menyentuh DB development) |

Bukti lintas-repo yang nyata: bytes payload yang sama dihasilkan serializer PHP asli (bootstrap Laravel) dan diterima FastAPI Python dengan hasil sesuai fixture; mismatch pin mengalir PHP→Python `409`. Ini **bukan** klaim integrasi production (tidak ada HTTP client, tidak ada server jaringan yang diuji antara proses).

## 10. Known Limitations

- Jembatan memakai bootstrap CLI + TestClient, bukan HTTP Laravel→Python sungguhan; klien production (timeout/retry/logging jaringan) belum ada dan belum terverifikasi.
- Test membaca fixture dari path sibling; penempatan repo tak bersaudara akan menggagalkan test Laravel secara eksplisit (disengaja).
- Sections hanya terverifikasi dalam bentuk terflatten (B-2 DEFERRED); contact/composition belum mengalir.
- Percentage/modifiers/decomposition_status terangkut tetapi scoring belum memakainya (B-6 DEFERRED).
- Fallback/alert operasional saat mismatch adalah kewajiban pemanggil integrasi; harness hanya membuktikan deteksi + log + exception.
- Kategori tetap string bebas (B-5 DEFERRED); kosakata dijaga pengirim Laravel.

## 11. Files Changed

**Python (`skinfit-ai`):**
- Baru: `tests/test_cross_repo_harness.py`, dokumen ini.
- Diubah: `docs/stage-4/STAGE_4_2_CONTRACT_FINALIZATION.md` (status register B-1/B-3/B-4 → APPROVED; B-2/B-5/B-6 → DEFERRED; temuan historis tak diubah).

**Laravel (`Techcompfest-2027`) — hanya file baru, pekerjaan teammate utuh:**
- Baru: `app/Services/Python/PythonRankRequestSerializer.php`, `app/Services/Python/PythonRankResponseValidator.php`, `app/Services/Python/TaxonomyVersionMismatchException.php`, `config/skinfit_python.php`, `tests/Unit/PythonContractHarnessTest.php`.
- Diubah: tidak ada (termasuk `config/recommendation.php` yang sedang dimodifikasi teammate).

Tidak ada commit/push di kedua repo. Cache hasil menjalankan test (phpunit/python) bersifat gitignored dan tidak masuk status.

## 12. Recommendation for Next Stage

1. **Stage 4.3 Outfit Composition Design** — putuskan kepemilikan assembly (rekomendasi audit: tetap Laravel) dan, hanya bila pindah ke Python, bekukan ekstensi respons `outfits[]` + enum kategori (B-5). Jangan mulai sebelum keputusan kepemilikan eksplisit.
2. **Stage 4.4 Profiling Design** — bekukan aliran sinyal adaptif agregat (bukan feedback mentah) dan kontrol pengguna, di atas kontrak yang kini terbukti.
3. **Stage 5 Engine Enhancement** — baru kemudian pakai `percentage`/sections (B-2/B-6) dengan parity terhadap matcher Laravel dan evaluasi berlabel.
4. **Stage 6 Integrasi** — klien HTTP Laravel sejati (timeout/retry/fallback teruji jaringan) menggantikan harness CLI ini.

**Status: COMPLETE WITH LIMITATIONS** — semua kriteria penerimaan harness terpenuhi dalam ruang lingkupnya (fixture bersama dibaca Laravel, serializer tervalidasi, Python menerima payload Laravel, respons tervalidasi di Laravel, mismatch ditangani aman, reason codes utuh tanpa menimpa alasan Laravel, invariant subset terbukti dua arah, tanpa perubahan scoring/scope). Limitasi: bukan integrasi production (tanpa HTTP client/server jaringan), sections/contact & pemakaian percentage tetap DEFERRED, dan fallback operasional penuh adalah pekerjaan integrasi berikutnya.
