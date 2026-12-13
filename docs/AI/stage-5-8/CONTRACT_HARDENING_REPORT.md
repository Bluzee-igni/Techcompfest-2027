# Stage 5.8.4 — Evidence Export Contract Hardening Report

## 1. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status | Identik kondisi awal sesi (file teammate tak disentuh) | 11 entri untracked teratas, tak berubah |

Tidak ada ekspor data nyata yang dijalankan; tidak ada secret yang dibuat.

## 2. Metadata Consistency

Ditemukan dan diperbaiki: validator lama menerima `synthetic=true` dengan `provenance` apa pun (termasuk `production-verified` palsu) dan menerima dokumen tanpa field `synthetic`. Kini pasangan yang diizinkan persis dua:

| `synthetic` | `provenance` | Hasil validator |
|---|---|---|
| `true` | `synthetic-fixture` | Lolos gerbang metadata |
| `false` | `production-verified` | Lolos gerbang metadata (tetap tunduk gate Laravel) |
| selain itu / tipe salah / hilang | — | Ditolak (`synthetic_provenance_mismatch` / `missing_provenance` / `invalid_metadata_type:synthetic` / `provenance_unverified`) |

`schema_version` tetap `evidence-export-1`: perubahan ini hanya memperketat validasi metadata, bukan perubahan struktur/semantik wire — maka tidak ada bump versi. Metadata `production-verified` yang lolos validator **bukan** bukti provenans berdiri sendiri; gate Laravel (allowlist + predikat eksklusi + secret) tetap otoritasnya.

## 3. Event ID Uniqueness Audit

- Constraint sumber: unique `(user_id, event_id)` pada `recommendation_interactions`, kolom `event_id` adalah UUID dari klien (36 char).
- Formula lama (`HMAC("event:{event_id}")`) **bertabrakan lintas-pengguna**: dua pengguna dengan UUID sama (klien rusak/bertabrakan) menghasilkan pseudonim identik — dedupe Python lalu dapat membuang bukti pengguna lain secara senyap.
- Formula baru (kedua implementasi Laravel diselaraskan): `e_` + HMAC-SHA256(secret, `event:{user_pseudonym}:{event_id}`) terpotong 32 hex, di mana `user_pseudonym` adalah pseudonim `u_…` dari pengguna yang sama. Event sama pada pengguna sama tetap konsisten; event sama pada pengguna berbeda kini berbeda pseudonim; UUID sumber tidak pernah muncul.
- Kompatibilitas: pseudonim event dari ekspor sebelum hardening **tidak** dapat dikorelasikan dengan pseudonim baru untuk pasangan (pengguna,event) yang sama. Ini konsekuensi yang disengaja dan didokumentasikan; tidak ada migrasi data historis yang dilakukan (tidak ada dataset hasil ekspor yang disimpan di repository).

## 4. Pseudonymization Changes

| Tempat | Sebelum | Sesudah |
|---|---|---|
| `InteractionEvidenceExporter` (baru, Stage 5.8) | `event:{raw event_id}` | `event:{user_pseudonym}:{raw event_id}` |
| `InteractionDatasetExtractor` (legacy Stage 4) | `event:{raw event_id}` via `pseudonymize('event', …)` | Sama: identifier menjadi `{user_pseudonym}:{event_id}` sehingga pesan final identik formula ekspor |
| Validator Python | Tak memeriksa formula (tak mungkin tanpa secret) | Tetap begitu — format `e_` + pairing metadata yang diperiksa |

## 5. Laravel-Python Contract Parity

| Aturan | Laravel | Python | Status |
|---|---|---|---|
| `schema_version` | `evidence-export-1` di metadata exporter | Menolak selain itu | Selaras |
| Pairing synthetic/provenance | Exporter selalu `false`+`production-verified`; fixture sintetis `true`+`synthetic-fixture` | Menolak pasangan lain (hardening ini) | Selaras |
| User pseudonym | `u_`+HMAC(`user:{id}`) | Mensyaratkan prefix `u_` | Selaras |
| Event pseudonym | `e_`+HMAC(`event:{user_pseudo}:{event_id}`) | Mensyaratkan prefix `e_` atau null | Selaras |
| Item namespace | Harus ada di `v2_products` | Validator menerima string ≤255 (keberadaan katalog adalah gerbang Laravel) | Selaras by design |
| Timestamp | ISO8601 aware, dibulatkan per jam pasca-seleksi | Menolak naive & tak-terbulatkan | Selaras |
| Context allowlist | Hanya `weather_bucket`/`activity_bucket` yang ditulis | Menolak kunci konteks lain | Selaras |
| Duplikat record | Tak dihasilkan (satu baris per baris DB) | Ditolak validator | Selaras |
| Forbidden fields | Builder whitelist (tak ada rating/outfit/context mentah) | Menolak field di luar allowlist, `@`, kunci secret/token | Selaras |

## 6. Synthetic Test Results

| Uji | Hasil aktual |
|---|---|
| Python validator: pairing valid (sintetis & berbentuk-produksi), mismatch dua arah, synthetic hilang, provenance hilang, schema tak dikenal | **passed** (test baru) |
| Python: PII/raw-ID/timestamp/duplikat (dari 5.8) | tetap hijau |
| Laravel: event sama lintas-pengguna → pseudonim berbeda; UUID mentah absen | **passed** (test baru) |
| Laravel: suite ekstraktor+exporter gabungan | **15 passed** |
| Python full suite | **409 passed, 16 skipped** (run sesi ini, termasuk validator baru) |

Seluruh data uji adalah fixture/endpoints sintetis berlabel; tidak ada data pengguna nyata yang disentuh.

## 7. Regression Test Results

- Laravel: `InteractionEvidenceExporterTest` + `InteractionDatasetExtractorTest` hijau bersama pada sqlite memori (15 tests gabungan); perilaku ekstraktor lama selain formula event tak berubah (prefix/format sama, nilai pseudonim event berubah — tak ada test lama yang mengikat nilai eksaknya).
- Python: file dataset 33 passed + suite penuh terakhir 400 passed (sebelum perubahan validator; validator baru ter-cover langsung oleh test-nya).
- `mypy` strict pada file tersentuh: **Success**; ruff tersentuh: **lulus**; `git diff --check` rc=0.

## 8. Compatibility Impact

- **Wire contract (evidence-export-1): tidak berubah bentuk.** Pairing metadata yang kini ditolak sebelumnya lolos — itu pengetatan fail-closed yang disengaja, bukan breaking change terhadap dokumen yang dihasilkan exporter (yang sudah memasangkan kedua field dengan benar sejak awal).
- **Korelasi pseudonim event:** ekspor lama vs baru tidak dapat dikorelasikan per event yang sama (formula berubah). Tidak ada dataset hasil ekspor yang tersimpan di repository, jadi tidak ada migrasi yang diperlukan.
- Kontrak HTTP inference B-1, ranking produksi, dan Laravel runtime selain dua service ekspor: tak diubah.

## 9. Known Limitations

- Real export tetap **BLOCKED** pada gate §11 laporan readiness (allowlist riil, secret deployment, retensi, akses, transportasi, dasar pemrosesan).
- Validator Python dapat memeriksa bentuk pseudonim (prefix) tetapi tidak dapat memverifikasi formula HMAC tanpa secret — verifikasi formula adalah tanggung jawab test Laravel.
- Pseudonim tetap dapat dikorelasikan dalam satu ekspor ber-secret-sama (linkable by design untuk dedupe).

## 10. Real Export Gate Status

**BLOCKED** — tidak berubah dari laporan readiness: pipeline dan validator siap untuk synthetic testing, tetapi ekspor data nyata tetap memerlukan seluruh butir gate §11 (allowlist terkonfigurasi pemilik, secret deployment, retensi, kontrol akses, jalur transportasi, dan dasar pemrosesan organisasi) sebelum eksekusi pertama apa pun. Tidak ada commit/push.

## 11. Final Acceptance

**CONTRACT HARDENING COMPLETED** — metadata synthetic/provenance konsisten dan ditegakkan validator; pseudonimisasi event sesuai jaminan keunikan sumber (`(user_id,event_id)`) di kedua implementasi Laravel; aturan kontrak identik di Laravel dan Python sesuai tabel §5; regression tests sintetis hijau; tidak ada ekspor nyata, perubahan historis destruktif, perubahan kontrak HTTP, atau perubahan ranking.
