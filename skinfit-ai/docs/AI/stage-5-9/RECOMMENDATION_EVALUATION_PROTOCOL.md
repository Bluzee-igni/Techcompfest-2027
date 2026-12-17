# Recommendation Evaluation Protocol (Stage 5.9)

Protokol evaluasi offline yang dapat direproduksi untuk SkinFit AI — disusun **sebelum** RecBole/LensKit dipasang atau model apa pun dipilih. Semua angka ketersediaan data di dokumen ini diukur pada sesi ini (streaming read-only atas katalog di storage Laravel; DB pengembangan lokal tidak ada berkasnya).

## 1. Executive Summary

Katalog produk kuat dan siap dipakai; data interaksi nyata **tidak tersedia**. Ini adalah temuan pusat tahap ini, dan ia menentukan segalanya di bawahnya:

- Yang dapat dievaluasi hari ini secara sah — hanya **perilaku aturan** (kontrak, constraint, determinisme, perubahan urutan) pada fixture sintetis berlabel. Itu sudah dilakukan Stage 5.7 dan tidak diulang di sini sebagai klaim kualitas.
- Yang **tidak** dapat dievaluasi hari ini — kualitas rekomendasi dalam bentuk apa pun (tidak ada ground truth, tidak ada label relevansi, tidak ada dataset interaksi nyata yang dapat diekspor secara sah).
- RecBole dan LensKit keduanya **NOT READY TO INSTALL** (§9–§10): bukan karena ketidakcocokan teknis, tetapi karena prasyarat datanya belum ada.

Status protokol: **EVALUATION PROTOCOL READY WITH LIMITATIONS** — protokolnya lengkap dan siap dijalankan begitu data nyata tersedia; pelaksanaannya atas data nyata adalah BLOCKED oleh ketiadaan data itu sendiri, bukan oleh desainnya.

## 2. Current Data Availability

### 2.1 Catalog data (terukur sesi ini, streaming read-only)

| Ukuran | Nilai terukur |
|---|---|
| Produk unik (`product_id`) | **29.097** (ASOS 27.148 + WFC 1.949); duplikat ID: **0** |
| Sections / komponen material | 35.102 / 52.772 |
| Kategori | one_piece 11.704, top 8.257, outer 6.544, bottom 2.539, shoes 53 (hijab: 0 di snapshot ini) |
| Material taxonomy_status | canonical 51.610, mapped_alias 1.116, uncertain_review 46 |
| Decomposition | exact_base 51.627, non_fiber 952, decomposed 124, uncertain 69 |
| `percentage` hadir | 52.645 dari 52.772 (99,8%); hilang 127 |
| Composition completeness (per section) | complete_100: 34.863; partial_under_100: 113; qualitative_only: 76; missing_or_unparseable: 43; over_100_source_error: 5; duplicate_component: 2 |
| Section verification_status | unverified_extracted 34.749; needs_review 227; unverifiable 119; source_error 7 |
| Eligibility produk | valid_unverified **28.746**; quarantined_unresolved 95; insufficient_material_data 240; source_error_blocked 7; requires_schema_support 9 |
| Produk terverifikasi formal | **0** (`verified_eligible`+`ratified` tidak muncul; field formal top-level tidak ada) |
| Missing values kunci | subcategory kosong 2; brand kosong 1.977; produk tanpa material sama sekali 55 |

Definisi kelengkapan yang digunakan di seluruh dokumen ini (empat hal berbeda, jangan dicampur):

| Definisi | Cara hitung | Nilai terukur |
|---|---|---|
| **Percentage field presence** | Komponen dengan `percentage` terisi / 52.772 | 52.645 (**99,8%**); hilang 127 |
| **Material identity resolved** | Komponen dengan `canonical_material` terisi / 52.772 | 52.772 (**100%** hadir; resolved taxonomy canonical+mapped = 52.726 = **99,9%**, sisanya `uncertain_review` 46 = 0,09% — dikoreksi Stage 5.9.2, lihat laporan rekonsiliasi) |
| **Composition completeness per section** | Section `complete_100` / 35.102 | 34.863 (**99,3%**) |
| **Product-level material availability** | Produk dengan ≥1 komponen / 29.097 | 29.042 (**99,8%**); 55 produk tanpa material sama sekali |

Angka "99,9%" pada baris identity-resolved di atas adalah hasil hitung ulang 5.9.2 yang benar untuk definisi canonical+mapped; penyebutan 99,9% tanpa definisi pada matriks lama telah dikoreksi ke definisi-definisi ini.

Catatan kejujuran: tidak ada `verified_eligible` dalam katalog ini. Sistem rekomendasi mana pun yang dibangun di atasnya mewarisi fakta bahwa **hampir semua material belum terverifikasi formal** — ini batasan domain yang harus tampak di setiap laporan, bukan detail kaki.

### 2.2 Interaction data

| Sumber | Isi aktual | Status untuk evaluasi |
|---|---|---|
| `recommendation_interactions` di DB pengembangan lokal | Berkas sqlite dev **tidak ada** di mesin ini; tak ada panggilan API untuk menghitungnya tanpa menyentuh DB | TIDAK TERSEDIA untuk evaluasi sesi ini |
| Ekspor evidence (Stage 5.8) | Pipeline siap, dry-run terverifikasi; **nol ekspor nyata dijalankan** (gate privasi BLOCKED) | Menunggu persetujuan pemilik |
| Fixture sintetis (pipeline tests) | 13 record berlabel sintetis | Hanya untuk uji pipeline |

### 2.3 Inferensi & snapshot

Bucket inferred dan snapshot tersimpan ada sebagai implementasi+test (Stage 5.2–5.6), tetapi **belum ada snapshot produksi** yang dihasilkan dari pengguna nyata — tidak ada yang dapat dievaluasi sebagai perilaku pengguna.

## 3. Evaluation Readiness Audit

| Dimensi | Status | Bukti |
|---|---|---|
| Katalog & taxonomy | READY | 29.097 produk **terdiaudit secara struktural** (streaming read-only); taxonomy beku checksummed |
| Interaction dataset nyata | **NOT READY** | Tak ada dataset yang dapat diekspor secara sah hari ini |
| Ground truth relevansi | **NOT AVAILABLE** | Tak ada label manusia; feedback Laravel adalah sinyal perilaku, bukan label relevansi |
| Split temporal | READY (protokol) | §5 — dapat diterapkan begitu data ada |
| Metrics infra (Python murni) | PARTIALLY READY | Constraint/coverage/determinisme terukur; metrik kualitas menunggu ground truth |
| Hard-constraint compliance | READY (teruji) | Avoided selalu hard di kedua kondisi pada semua evaluasi yang dijalankan |
| Cold-start handling | PARTIALLY READY | Perilaku terdefinisi & teruji; cakupan populasi nyata tak terukur |
| RecBole | NOT READY TO INSTALL | §9 |
| LensKit | NOT READY TO INSTALL | §10 |

## 4. Recommender Approaches

### 4.1 Rule-based baseline (pembanding tetap)

Dua hal berbeda yang tidak boleh dinamai sama:

- **Production baseline (resmi):** ranking Laravel yang saat ini melayani pengguna — `V2RecommendationService` (eligibility gate dengan tier bonus, material matcher berkontak-skala-20, sinyal warna/harga/fit/trigger/adaptif/harmony Laravel). **Inilah baseline resmi untuk semua perbandingan masa depan.**
- **Experimental baseline (Python):** engine `rule_based.py` yang meniru *semantik material* sebagian saja (preferred boost, avoided exclusion, unknown netral/penalti). Ia **tidak** mereplikasi tier bonus, bobot kontak, atau sinyal lunak Laravel, dan tidak ada bukti paritas skor terhadap produksi. Perbandingan Stage 5.7 adalah **Python-vs-Python** (baseline Python vs Python+inferred); ia tidak membuktikan apa pun tentang kesamaan dengan ranking Laravel. Menyebut keduanya "identik" adalah klaim yang dilarang di bawah protokol ini.
- **Input:** kandidat inline Laravel + explicit preferences + taxonomy.
- **Fitur:** material canonical/base, status taxonomy, (transpor saja) percentage/modifier.
- **Target:** urutan kandidat yang menghormati preferensi eksplisit & hard constraints.
- **Interaksi yang dibutuhkan:** tidak wajib (skor dari konteks request saja). **Ground truth yang dibutuhkan untuk klaim kualitas:** label relevansi per (pengguna,kandidat) — belum ada.
- **Kelebihan:** deterministik, dapat diaudit, sudah teruji. **Batasan:** heuristik v1 tak terkalibrasi; tak belajar dari perilaku.
- **Risiko:** menyamakan perubahan urutan (Stage 5.7) dengan perbaikan — dilarang oleh protokol ini.

### 4.2 Collaborative filtering (dan keluarga berbasis interaksi)
- **Input yang dibutuhkan:** matriks interaksi pengguna×item yang nyatanya cukup padat per pengguna.
- **Fitur/target:** pola ko-okurensi; target memprediksi item relevan berikutnya.
- **Kebutuhan interaksi:** perintah jauh di atas apa yang dapat diekspor hari ini; tanpa itu CF tidak dapat dilatih secara bermakna sama sekali.
- **Kelebihan potensial:** menemukan pola lintas-pengguna yang tak tertangkap aturan. **Batasan/risiko:** sparsity, popularity bias, exposure bias yang tak terkoreksi (metadata paparan tidak direkam), cold-start total untuk pengguna/produk baru.
- **Layak diuji bila:** dataset interaksi nyata ada dengan cakupan pengguna berulang yang cukup (ambang di §9 dinyatakan sebagai usulan, bukan fakta).

### 4.3 Hybrid
- **Bentuk yang diizinkan desain:** skor produk = komponen material (Python) + komponen preferensi lain (Laravel) sesuai fusion yang sudah disetujui (O-2), dengan hard gates Laravel tak terpengaruh komponen mana pun.
- Hybrid berbasis model terlatih (mis. embeddings) tetap memerlukan data yang sama dengan §4.2; label "hybrid" tidak melonggarkan satu pun prasyarat itu.
- **Risiko khas:** double-counting sinyal material (dilarang oleh desain fusion), dominasi satu komponen tanpa deteksi (§11 Stage 4.4 tetap berlaku).

## 5. Offline Evaluation Protocol

### 5.1 Data split (temporal, utama)

- **Cutoff global waktu** `T1 < T2` yang dipilih dari distribusi event nyata (kuantil waktu yang dinyatakan dalam manifest eksperimen), bukan diintip dari hasil: train `< T1`, validation `[T1, T2)`, test `≥ T2`. Ekstensi kuantil yang sudah terimplementasi di library (`quantile_cutoffs`) adalah mekanisme untuk memilih cutoff tersebut secara reproduksibel, bukan keputusan nilai.
- Data masa depan tidak pernah masuk training; evaluasi apa pun yang mengizinkannya batal demi leakage.
- **Pengguna baru** (tanpa interaksi train): dilaporkan sebagai kohort cold-start terpisah, tidak dicampur ke metrik warm. **Produk baru** analog.
- Random split **dilarang** sebagai protokol utama (leakage temporal sudah terbukti polanya di literatur dan desain kita melarangnya); hanya boleh sebagai analisis sensitivitas berlabel eksplisit, tidak untuk perbandingan utama.

### 5.2 Baseline comparison (urutan wajib)

1. **Popularity baseline** — hanya bila data interaksi layak ada (hitung dari train saja).
2. **Rule-based baseline** — engine produksi saat ini apa adanya (pembanding tetap di semua eksperimen).
3. **Collaborative filtering** — hanya bila prasyarat §9 terpenuhi.
4. **Hybrid** — fusion di atas diidentikkan (komponen Python diidentifikasi, kontribusi Laravel dinyatakan).

Setiap perbandingan memakai: kandidat, cutoff, seed (bila ada stokastik), dan versi taxonomy/feature yang sama; perbedaan satu-satunya adalah pendekatan yang dibandingkan.

### 5.3 Reproducibility manifest (wajib per eksperimen)

```text
dataset_version            e.g. evidence-export-1 + export manifest hash/count
taxonomy_version           1.0.0 (checksummed registry)
feature_version            material_features v<turunan taxonomy>
algorithm_version          rule-based-v2 / preference-inference-1 / candidate
split_definition           temporal T1=…, T2=… (ISO, timezone-aware)
random_seed                integer atau "deterministic: none"
evaluation_cutoff          = T2
configuration              ringkasan parameter efektif (thresholds, bobot)
environment                nama&versi package relevan (python, framework, versi model)
```

Eksperimen tanpa manifest lengkap tidak dapat dibandingkan dengan eksperimen lain dan tidak boleh dikutip.

## 6. Metrics and Their Preconditions

| Metrik | Definisi singkat | Prasyarat | Status kini |
|---|---|---|---|
| Precision@K | Fraksi top-K yang relevan | Ground truth relevansi per pengguna | **Tidak dapat dihitung** |
| Recall@K | Fraksi item relevan yang tertangkap top-K | Sama | **Tidak dapat dihitung** |
| NDCG@K | Gain berdiskon posisi dari relevansi bertingkat | Label bertingkat | **Tidak dapat dihitung** |
| MAP@K | Rata-rata AP@K | Label biner per pengguna | **Tidak dapat dihitung** |
| Hit Rate@K | Proporsi pengguna dengan ≥1 hit di top-K | Label biner | **Tidak dapat dihitung** |
| Catalog coverage | Fraksi katalog yang pernah direkomendasikan | Hanya butuh output ranking | Dapat dihitung (termasuk offline sintetis) |
| Diversity (intra-list) | Keragaman atribut dalam satu daftar | Atribut katalog | Dapat dihitung |
| Novelty | Kebalikan popularitas item yang direkomendasikan | Popularitas train | Dapat dihitung bila interaksi ada; hari ini hanya katalog |
| Constraint violation rate | Fraksi output melanggar hard constraint (avoided/eligibility) | Aturan saja | **Wajib selalu dihitung; hari ini 0 pada skenario teruji** |
| Context consistency | Bucket konteks konsisten dengan evidence pembentuknya | Snapshot + konteks | Dapat dihitung pada data berkonteks |
| Verbatim accuracy | — | — | Tidak didefinisikan; tidak digunakan |

Perbedaan yang dijaga: prediction accuracy/Ranking quality (butuh ground truth) ≠ catalog quality (coverage/diversity) ≠ constraint compliance (aturan) ≠ user satisfaction (butuh feedback manusia, bukan klik). Kesuksesan pada satu keluarga tidak pernah dikutip sebagai bukti keluarga lain.

## 7. Fairness and Constraint Evaluation

| Pemeriksaan | Definisi terukur |
|---|---|
| Hard constraint violation rate | Output yang memuat produk tak lolos eligibility Laravel, avoided material eksplisit, atau istilah avoided tak ter-resolve yang seharusnya fail-closed |
| Avoided exposure rate | Proporsi output yang memuat material di daftar avoided pengguna (harus 0; inferred tak pernah mengaktifkannya kembali) |
| Material data completeness | Fraksi rekomendasi yang materialnya resolved (canonical/mapped), dilaporkan per kohort |
| Recommendation diversity | Sekurang-kurangnya coverage kategori/material pada output; dilaporkan apa adanya, bukan ditargetkan |
| Context consistency | Fraksi bucket terinferensi yang konteksnya cocok dengan konteks evidence pembentuknya |
| Verification transparency | Proporsi output yang status verifikasinya terekspos benar kepada pengguna/pemanggil (termasuk downgrade agregat outfit) |

Catatan domain yang mengikat: **nol produk terverifikasi formal** (`verified_eligible`+`ratified` = 0; 28.746 produk berstatus `valid_unverified` dan 351 berstatus lain yang tidak layak ranking). `valid_unverified` adalah status ekstraksi vendor yang belum terverifikasi — bukan sertifikasi laboratorium atau dermatologis. Sistem hanya mengolah preferensi kenyamanan dan data material yang ada; tidak ada klaim keamanan dermatologis yang dapat dibuat dari data ini, dan metrik apa pun harus membaca batas itu apa adanya.

## 8. Temporal Split Strategy

(Konsolidasi §5.1.) Cutoff dipilih dari distribusi waktu aktual dataset eksperimen pada saat percobaan pertama yang sah, dinyatakan dalam manifest, dan tidak digeser setelah melihat hasil. Jendela recency inferensi (PROPOSED 90 hari) adalah parameter bukti, bukan parameter split — keduanya dinyatakan terpisah agar tidak saling menutupi. Event yang sama tidak boleh muncul di dua split (dedupe `(user,event_id)` diterapkan sebelum pemotongan, bukan sesudahnya).

## 9. RecBole Adoption Assessment

**NOT READY TO INSTALL.**

- Format: adapter `.inter` (token user/item, rating float, timestamp float) tersedia dan teruji kompatibel dengan skema interaksi kita.
- Kebutuhan data yang belum terpenuhi: dataset interaksi nyata (bukan katalog, bukan sintetis) dengan cakupan pengguna berulang. **PROPOSED INITIAL ADOPTION CRITERIA** (titik awal diskusi untuk diputuskan pemilik — bukan minimum universal, bukan standar industri, bukan jaminan model dapat bekerja, bukan bukti data sudah cukup): (i) sekurang-kurangnya orde ribuan pengguna dengan ≥5 interaksi train masing-masing; (ii) cakupan item train yang berarti terhadap katalog; (iii) label relevansi untuk test set. Kelayakan akhir bergantung pada distribusi interaksi aktual, sparsity, jumlah pengguna/item aktif, cakupan temporal, bias eksposur, kualitas label evaluasi, dan kebutuhan model yang akan diuji — angka di atas tidak menggantikan pemeriksaan itu.
- Kebutuhan eksperimen: model yang dipilih secara eksplisit, config yang direproduksi (§5.3), dan baseline rule-based sebagai pembanding wajib.
- Risiko kompleksitas: dependensi besar (torch stack) masuk lockfile — dilarang tanpa kebutuhan terbukti; manfaatnya nol selama data interaksinya tidak ada.

Eksperimen yang tetap sah hari ini: seluruh evaluasi rule-based & constraint pada fixture sintetis/katalog (sudah dilakukan Stage 5.7). Eksperimen yang harus ditunda: pelatihan model apa pun di RecBole.

## 10. LensKit Adoption Assessment

**NOT READY TO INSTALL.**

- Kesesuaian algoritma: keluarga item-based/neighborhood dan evaluasi bawaannya cocok secara konseptual dengan protokol temporal kita, tetapi keduanya tetap memerlukan dataset interaksi yang sama yang belum ada.
- Kebutuhan evaluasi: LensKit tidak menggantikan kewajiban manifest §5.3; ia hanya mesin hitung — protokol offline-nya harus dirancang persis sama agar angka dapat dibandingkan dengan jalur Python murni.
- Perbandingan baseline: jalur LensKit hanya bernilai bila dataset lolos gerbang yang sama dengan §9.

Keputusan terpisah dari RecBole: LensKit boleh dinilai lebih dulu **setelah** data nyata tersedia karena permukaan evaluasinya lebih ringan, tetapi urutan itu adalah keputusan pemilik setelah data ada — bukan keputusan pada tahap ini.

## 11. Production Readiness Gate

Model apa pun hanya boleh memengaruhi ranking produksi bila **semua** berikut terbukti pada run aktualnya (belum ada yang terpenuhi untuk model terlatih):

1. Evaluasi offline selesai dengan manifest lengkap (§5.3).
2. Baseline comparison tersedia (popularity + rule-based sekurang-kurangnya).
3. Temporal leakage terbukti absen oleh konstruksi split + uji regresi.
4. Hard constraint compliance teruji (avoided/eligibility violation rate = 0 pada seluruh skenario uji yang relevan — bukan jaminan atas input masa depan yang belum diuji).
5. Perilaku cold-start terdokumentasi untuk pengguna dan produk baru.
6. Fallback teruji: model gagal → ranking internal Laravel hari ini, tanpa degradasi gate.
7. Shadow evaluation berhasil pada traffic nyata (observasi saja, respons pengguna tak berubah).
8. Tidak ada regresi V0/V2 pada suite penuh.
9. Hasil eksperimen dapat direproduksi dari manifest oleh pihak lain.
10. Risiko privasi dan data governance disetujui pemilik (gate Stage 5.8).

Python tetap stateless; Laravel tetap pemilik identitas, explicit preferences, persistensi inferred, eligibility, persistence outfit, dan idempotency. Tidak ada model yang boleh melewati batas itu.

## 12. Known Limitations

- Tidak ada ground truth: seluruh klaim kualitas saat ini dibatasi pada perilaku aturan.
- Metadata paparan tidak tersedia: bias seleksi tidak dapat dikoreksi, hanya dilaporkan.
- Katalog tanpa satu pun produk terverifikasi formal membatasi klaim keamanan material pada level ekstraksi vendor.
- Konstanta bucketing cuaca (28°/12°) dan ambang bukti (5/3/0.8/90 hari) adalah PROPOSED yang belum dikalibrasi.
- Notebook simulasi Stage 4.4 adalah artefak desain, bukan bukti lapangan.

## 13. Recommended Next Steps

1. **Setujui gerbang data §9/§10 secara eksplisit** (atau revisi ambang usulannya) bersama pemilik keputusan privasi D-3a/D-3b.
2. Ekspor pertama yang disetujui (setelah seluruh gate Stage 5.8 terpenuhi): dataset interaksi nyata ber-pseudonim → jalankan protokol §5 apa adanya; laporkan metrik yang kini NOT EVALUABLE dengan definisi §6.
3. Baru setelah (2) ada: nilai ulang adopsi LensKit (lebih dulu) vs RecBole dengan bukti data konkret; pasang hanya yang lolos gerbangnya.
4. Sampai itu terjadi, pertahankan rule-based sebagai satu-satunya ranking produksi dan harness offline sebagai satu-satunya bukti perilaku.
