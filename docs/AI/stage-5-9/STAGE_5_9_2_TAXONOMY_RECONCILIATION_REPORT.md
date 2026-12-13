# Stage 5.9.2 — Taxonomy Count Reconciliation Report

Rekonsiliasi independen atas inkonsistensi angka taxonomy yang ditemukan pada Stage 5.9.1. Read-only terhadap katalog; tidak ada perubahan kode, data, taxonomy, atau checksum.

## 1. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status | 60 baris (termasuk penghapusan `data-pipeline/` pihak lain — tak disentuh) | 11 entri untracked teratas |
| Sumber katalog | `storage/app/datasets/unified/processed/result_unified_data_v2.json` (171.235.615 byte, tak berubah) | — |
| Registry taxonomy | — | `material_taxonomy.json` + manifest: versi `1.0.0`, `sha256=a3db3d9b…`, skema `skinfit_material_taxonomy_manifest_v1` |

## 2. Source-of-Truth Identification

Angka taxonomy pada laporan lama berasal dari streaming audit sesi Stage 5.9 atas berkas katalog yang sama di atas — satu-satunya sumber katalog yang tersedia. Kategori dihitung dari field per-komponen `taxonomy_status` di dalam `material_sections[].materials[]`, yang nilainya berasal dari pipeline normalisasi data-pipeline Laravel. Definisi kategori (dari registry Python `TaxonomyStatus` dan nilai teramati di data):

| Nilai | Makna |
|---|---|
| `canonical` | Material sudah kanonis apa adanya |
| `mapped_alias` | Material dipetakan dari alias ke kanonis |
| `uncertain_review` | Tak dapat dipetakan secara aman (review) |
| (lainnya) | Tidak muncul pada recount ini — tak ada null/kategori lain |

`decomposition_status` adalah dimensi ortogonal (exact_base/decomposed/non_fiber/uncertain) dan tidak pernah dicampur ke hitungan taxonomy.

## 3. Taxonomy Category Definitions

- Setiap komponen dikunjungi **tepat sekali** (iterasi sections→materials pada satu lintasan streaming, tanpa join).
- Kategori bersifat eksklusif per komponen (satu nilai `taxonomy_status` per komponen).
- Denominator seluruh persentase komponen adalah total komponen yang sama (52.772).

## 4. Recount Results

Penghitungan ulang independen sesi ini (streaming read-only, alat sama seperti audit asal):

| Kategori | Jumlah (recount) | Persentase |
|---|---|---|
| Total komponen | **52.772** | 100% |
| `canonical` | **51.610** | 97,80% |
| `mapped_alias` | **1.116** | 2,11% |
| `uncertain_review` | **46** | 0,09% |
| Kategori lain / null | **0** | 0% |
| **Resolved (canonical+mapped)** | **52.726** | **99,91%** |

Sections teramati: 35.102 pada 29.097 produk (konsisten dengan audit asal).

## 5. Arithmetic Reconciliation

- Jumlah kategori: 51.610 + 1.116 + 46 = **52.772** — sama persis dengan total komponen. Tidak ada record tak berkategori dan tidak ada kelebihan hitung.
- Angka lama "resolved 51.726 (98,0%)" pada dokumen Stage 5.9/5.9.1 adalah **kesalahan aritmetika penjumlahan semata** pada tahap penulisan laporan itu: 51.610 + 1.116 = **52.726**, bukan 51.726. Transposisi digit pengurang pada hasil antara menghasilkan 98,0% yang salah. Seluruh angka mentah per kategori dalam laporan lama (51.610 / 1.116 / 46 / 52.772) **benar** dan terkonfirmasi recount ini; hanya besaran turunannya ("resolved" absolut dan persen) yang keliru.
- Persentase recount dihitung dari denominator yang sama: 51.610/52.772=97,80%, 1.116/52.772=2,11%, 46/52.772=0,09%, 52.726/52.772=99,91% (pembulatan dua desimal; jumlah kategori terbulatkan = 100,00%).

## 6. Cross-Document Consistency

- `RECOMMENDATION_EVALUATION_PROTOCOL.md` §2.1: diperbaiki ke 52.726 / 99,9% dengan rujukan koreksi ini.
- `EVALUATION_READINESS_MATRIX.md` baris katalog: kini menyatakan definisi terpisah dengan resolved **99,9%**.
- `STAGE_5_9_1_FINALIZATION_REPORT.md`: kedua penyebutan diperbaiki ke 52.726 dengan catatan koreksi 5.9.2 yang mempertahankan nilai lama secara terlihat (jejak audit).
- Dokumen selain itu tidak memuat angka resolved taxonomy (terverifikasi grep "51.726/98,0%" tersisa hanya dalam kalimat koreksi historis).
- Cross-check registry: versi dan checksum di atas tak berubah; recount tidak menyentuh registry maupun katalog.

## 7. Documentation Changes

| Berkas | Perubahan |
|---|---|
| `docs/AI/stage-5-9/RECOMMENDATION_EVALUATION_PROTOCOL.md` | Nilai resolved taxonomy 51.726/98,0% → **52.726/99,9%** + rujukan koreksi |
| `docs/AI/stage-5-9/EVALUATION_READINESS_MATRIX.md` | "(resolved 98,0%)" → "(resolved 99,9%)" |
| `docs/AI/stage-5-9/STAGE_5_9_1_FINALIZATION_REPORT.md` | Dua penyebutan diperbaiki + catatan kesalahan asal |
| `docs/AI/stage-5-9/STAGE_5_9_2_TAXONOMY_RECONCILIATION_REPORT.md` | Dokumen ini (baru) |

Tidak ada berkas lain, tidak ada kode/data/taxonomy yang berubah. `docs/AI/README.md` tidak memuat angka resolved sehingga tak memerlukan perubahan.

## 8. Validation Results

| Pemeriksaan | Hasil |
|---|---|
| Penjumlahan kategori = total | **PASS** (52.772 = 52.772) |
| Denominator tunggal untuk semua persentase | **PASS** |
| Konsistensi lintas dokumen (grep angka lama) | **PASS** — tersisa hanya catatan koreksi historis |
| Klaim formal verification tidak didukung | **TIDAK BERUBAH** — recount mengkonfirmasi ulang nol produk `verified_eligible`+`ratified` pada audit asal (tak ada status formal di katalog); tidak ada klaim baru yang ditambahkan |
| `git diff --check` | rc=0 |
| Perubahan kode/data | **tidak ada** |

## 9. Known Limitations

- Recount ini mengulang sumber katalog yang sama dengan audit asal (bukan sumber independen kedua); ia menghapus kesalahan aritmetika dan turunan, bukan risiko kesalahan klasifikasi `taxonomy_status` pada pipeline sumbernya.
- Pembulatan dua desimal membuat jumlah persentase kategori terbulatkan tepat 100,00% pada recount ini secara kebetulan aritmetika; nilai absolutnya adalah otoritasnya.

## 10. Final Status

**TAXONOMY COUNTS RECONCILED**

Seluruh kategori taxonomy pada katalog ter-rekonsiliasi penuh terhadap total komponen (52.772), persentase benar pada denominator yang sama, dan ketiga dokumen rujukan konsisten. Satu-satunya kesalahan adalah besaran turunan "resolved" pada 5.9.1 (51.726/98,0% → seharusnya **52.726/99,9%**) — kini terkoreksi dengan jejak audit yang terlihat. Real export tetap **BLOCKED**; RecBole dan LensKit tetap **NOT READY TO INSTALL**; tidak ada commit/push.
