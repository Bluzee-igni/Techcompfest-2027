# STAGE 8 — RecBole & LensKit Experimentation (Readiness Audit)

Status: **STAGE 8 COMPLETED AS AUDIT — BOTH FRAMEWORKS NOT READY**
Tanggal: 2026-12-13

## 1. Executive Summary

Stage 8 adalah audit kesiapan, bukan eksperimen. Tidak ada framework yang dipasang, tidak ada
training yang dijalankan, dan tidak ada metrik kualitas yang dihitung — karena dua prasyarat
keras belum terpenuhi: **(a) tidak ada dataset interaksi nyata yang tersedia** (gate privasi
Stage 5.8 masih BLOCKED; tidak ada berkas ekspor nyata di repo mana pun), dan **(b) tidak ada
ground truth relevansi** (instrumen anotasi manusia ada, tetapi `relevance_score` terisi 0 di
seluruh file). Adapter format untuk kedua framework sudah ada dan teruji pada fixture sintetis
berlabel, dan mesin temporal split sesuai protokol — tetapi keduanya tidak mengubah keputusan
gate: **RecBole NOT READY · LensKit NOT READY**.

## 2. Repository Baseline

| Repo | Branch | HEAD | Status |
|---|---|---|---|
| skinfit-ai (Python) | `main` | — (belum ada commit; seluruh pekerjaan untracked) | 12 entri untracked tingkat atas; tidak ada perubahan di luar scope Stage 8 oleh tahap ini |
| Techcompfest-2027 (Laravel) | `feat/data-normalization` | `3ef5047e39e21ffe109ae8fcff92845dd6cc5858` | 60 baris status (pekerjaan pihak ketiga, termasuk penghapusan `data-pipeline/`); tidak disentuh |

- Environment Python proyek: 3.12.16 (uv). `recbole`, `lenskit`, `torch`, `numpy`, `pandas`
  **semuanya absent** dan tidak dideklarasikan di `pyproject.toml`/`uv.lock` (terverifikasi via importlib).
- Modul yang diaudit: `src/skinfit_ai/experiments/interactions.py` (skema `evidence-export-1`,
  label mapping, dedupe, `temporal_split`, `quantile_cutoffs`),
  `src/skinfit_ai/experiments/adapters.py` (`.inter` + LensKit rows),
  `src/skinfit_ai/experiments/export_validation.py`, `offline_evaluation.py`,
  `src/skinfit_ai/evaluation/human_annotations.py` (skrip adjudikasi pihak ketiga, belum dapat dijalankan secara sah).
- Acuan dibaca: protokol Stage 5.9 + matriks readiness + finalisasi 5.9.1/5.9.2, laporan Stage 6, laporan Stage 7.

## 3. RecBole Readiness Audit

| Aspek | Temuan | Bukti |
|---|---|---|
| Format `.inter` | **Kompatibel.** Header resmi RecBole 1.2.1 `user_id:token item_id:token rating:float timestamp:float` persis sama dengan `RECBOLE_INTER_HEADER` adapter | Dokumentasi resmi RecBole "Atomic Files" (recbole.io, diakses 2026-12-13) |
| user/item/rating/timestamp | Token user/item dari pseudonim ekspor; rating biner turunan label (1.0/0.0), **rating sumber tidak pernah diekspor**; timestamp epoch float dari datetime timezone-aware (divalidasi skema) | `adapters.py:_effective_rating`, `interactions.py:InteractionRecord` |
| Mapping positive/negative | `liked/selected` (+alias `like/select`) → positive; `disliked/rejected` (+alias) → negative. Adapter default **hanya positives**; negatif opt-in (`include_negative`). RecBole melabeli positif via threshold rating (`>= threshold`): dengan nilai biner 1.0/0.0, threshold 1 membuat 1.0 positif dan 0.0 negatif — layak, tetapi wajib dinyatakan eksplisit di config nanti | `interactions.py:POSITIVE_TYPES/NEGATIVE_TYPES/TYPE_ALIASES`; dokumentasi RecBole "Label of data" |
| Unknown handling | `viewed/view/skip/replaced` dan tipe tak dikenal → `unknown`, **dikecualikan dari kedua adapter** (terverifikasi: 1 record `viewed` pada fixture tidak muncul di `.inter`) | `adapters.py:_select`; demo §9 |
| Temporal split | Mesin split kita (`train <T1`, `valid [T1,T2)`, `test ≥T2`, dedupe sebelum potong) independen dari framework; RecBole mendukung dataset terpisah per-split. Default split bawaan RecBole (random/leave-one-out) **tidak boleh** dipakai — config template sudah melarangnya. Kompatibilitas nyata belum terverifikasi tanpa instalasi+data | `interactions.py:temporal_split/quantile_cutoffs`; `adapters.py:RECBOLE_CONFIG_TEMPLATE` |
| Ground truth | Tidak ada (lihat §6) — gate gagal di sini | §6 |
| Coverage user/item | Tidak dapat diukur: nol interaksi nyata. Katalog 29.097 produk **bukan** interaksi (§5) | §5 |
| Cold-start | Token vocabulary dibangun dari data latih; perilaku user/item baru adalah keputusan config framework — belum terverifikasi, dan kohort cold-start wajib dilaporkan terpisah sesuai protokol | Protokol §5.1 |
| Reproducibility | Framework mendukung seed; manifest eksperimen kita belum punya emitter (§7) | §7 |
| Dependency compatibility | **Risiko nyata pada Python 3.12.** Metadata PyPI recbole 1.2.1 (rilis 2025-02-24, `requires_python` null): bergantung pada `torch>=1.10`, `tensorboard>=2.5`, `ray<=2.6.3,>=1.13.0`, `colorlog==4.7.2`, `colorama==0.4.4`, `thop` versi pasca-waktu presisi. Batas atas `ray<=2.6.3` (2023) mendahului Python 3.12 — keberadaan wheel kompatibel 3.12 meragukan dan **belum dibuktikan** (instalasi dilarang pada tahap ini). Torch stack menambah ukuran lingkungan secara besar | Metadata PyPI recbole/json, diakses 2026-12-13 |

**Keputusan RecBole: NOT READY.**

## 4. LensKit Readiness Audit

| Aspek | Temuan | Bukti |
|---|---|---|
| Format `{user, item, rating}` | **Kompatibel secara substansi, dengan satu gap nama kolom.** Dokumentasi LensKit terkini (2025+/2026): kolom kanonis baru adalah `user_id`/`item_id`/`rating`/`timestamp` untuk `Dataset` baru; nama lama `user`/`item` masih diakui sebagian besar kode lama. Adapter kita masih memancarkan nama lama `{user, item, rating}` | Dokumentasi resmi LensKit "Datasets"/"Migrating from LensKit 0.x" (lenskit.org, diakses 2026-12-13) |
| Konsistensi label | Sumber dan mapping sama persis dengan jalur RecBole (satu `InteractionRecord`, satu `_effective_rating`) — tidak ada divergensi label antar-framework | `adapters.py` |
| Temporal split | Split terjadi pada `InteractionRecord` **sebelum** adapter, sehingga kedua framework menerima himpunan train/valid/test yang identik. Baris LensKit adapter tidak membawa timestamp — tidak masalah selama pemotongan di hulu (sesuai desain), tetapi pipeline masa depan tidak boleh memotong ulang di dalam LensKit dengan split acak | `interactions.py:temporal_split` |
| Ground truth | Sama: tidak ada (§6) — gate gagal di sini | §6 |
| Algoritma relevan | Keluarga item-based/neighborhood sesuai penilaian protokol §10; pemilihan persis menunggu data + persetujuan | Protokol Stage 5.9 §10 |
| Evaluasi offline | LensKit adalah mesin hitung; kewajiban manifest dan protokol Stage 5.9 tetap berlaku penuh di atasnya | Protokol §10 |
| Cold-start | Sama seperti RecBole: kohort baru dilaporkan terpisah; perilaku aktual belum terverifikasi | Protokol §5.1 |
| Reproducibility | Seed didukung framework; manifest emitter belum ada (§7) | §7 |
| Dependency compatibility | Metadata PyPI lenskit 2026.5.0: `requires_python >=3.12.5` → **kompatibel versi dengan Python proyek 3.12.16**. Kebutuhan inti berat: `torch~=2.4`, `numpy>=2.0`, `pandas>=2.2,<4`, `scipy>=1.13`, `pyarrow>=25`, `pydantic~=2.12` (env saat ini 2.14.4, terpenuhi), `pydantic-settings~=2.8` (env 2.16.4, terpenuhi). Extra `sklearn` mem-pin `scikit-learn~=1.5`. Tidak ada konflik versi yang terlihat dari metadata, tetapi ukuran instalasi (torch) besar dan resolusi nyata belum dibuktikan | Metadata PyPI lenskit/json, diakses 2026-12-13 |

**Keputusan LensKit: NOT READY** (gagal di data + ground truth, bukan di format/dependensi).
Gap adapter yang harus ditutup bila instalasi nanti disetujui: samakan nama kolom ke
`user_id`/`item_id` sesuai data model LensKit terkini, dan tambahkan verifikasi terhadap
versi terpasang — perubahan adapter pada tahap audit ditunda karena tidak dapat diverifikasi tanpa instalasi.

Kedua framework memakai sumber data, split, dan protokol yang sama bila kelak dibandingkan;
keduanya adalah jalur paralel alternatif, bukan pipeline berurutan.

## 5. Dataset Compatibility

Empat kategori yang wajib dipisahkan — tidak ada yang boleh saling menggantikan:

| Kategori | Isi aktual | Status |
|---|---|---|
| 1. Catalog data | 29.097 produk unik (ASOS 27.148 + WFC 1.949), 35.102 section, 52.772 komponen; id unik penuh | READY (Stage 5.9) — ini katalog, **bukan interaksi** |
| 2. Interaction data (nyata) | **Tidak ada.** Tidak ditemukan berkas ekspor interaksi/evidence nyata di kedua repo (`storage/app/datasets` hanya berisi katalog); ekspor nyata tetap BLOCKED oleh gate privasi Stage 5.8 (allowlist riil, secret HMAC deployment, retensi, dasar pemrosesan belum tersedia) | **NOT READY / BLOCKED** |
| 3. Synthetic fixture | `tests/fixtures/experiments/synthetic_interactions.json`: 13 record, 2 user, 3 item, rentang 2026-01-01 s.d. 2026-03-20, metadata `synthetic=true`. Hanya untuk uji format/pipeline | PARTIALLY READY (pipeline), dilarang untuk training/kualitas |
| 4. Human-labeled ground truth | Instrumen anotasi ada; label kosong (§6) | **NOT READY** |

Pemeriksaan butir Phase 8.4: interaksi nyata tidak tersedia → timestamp nyata tidak dapat
divalidasi; exposure metadata tidak direkam terstruktur di Laravel (bias paparan tidak
terkoreksi); temporal split atas data nyata tidak dapat dibentuk (mesinnya siap, datanya tidak);
kecukupan data untuk evaluasi bermakna tidak dapat dinilai — `PROPOSED INITIAL ADOPTION CRITERIA`
protokol §9 (orde ribuan pengguna dengan ≥5 interaksi train, cakupan item berarti, label test)
tetap berupa usulan yang belum diperiksa terhadap distribusi apa pun. Feedback perilaku
(like/select/dll.) adalah sinyal perilaku, bukan label relevansi.

## 6. Ground-Truth Availability

**Tidak tersedia.** Bukti terukur pada `notebooks/results/` (instrumen anotasi, pekerjaan ETL pihak ketiga):

| Berkas | Baris | `relevance_score` terisi | `hard_constraint_pass` terisi |
|---|---|---|---|
| `human_relevance_annotation_template.csv` | 299 | 0 | — |
| `human_relevance_annotation_blinded.csv` | 169 | 0 | 0 |
| `human_relevance_annotation_annotator_A.csv` | 169 | 0 | 0 |
| `human_relevance_annotation_annotator_B.csv` | 169 | 0 | 0 |

Skrip `src/skinfit_ai/evaluation/human_annotations.py` sendiri melarang dijalankan sebelum
kedua penilai mengisi penuh (169×2, tanpa skor kosong). Konsekuensi yang mengikat: **Precision@K,
Recall@K, NDCG@K, MAP, dan accuracy tidak boleh diklaim dalam bentuk apa pun pada tahap ini**,
dan berkas hasil evaluasi pihak ketiga di direktori yang sama tidak diadopsi sebagai bukti
pada tahap ini karena fondasi labelnya kosong. Gerbang berikutnya adalah manusia menyelesaikan
anotasi + adjudikasi `|A−B| ≥ 2`, bukan pekerjaan kode.

## 7. Evaluation Protocol Compatibility

| Kebutuhan protokol (§5) | Status |
|---|---|
| Temporal split utama (`<T1`, `[T1,T2)`, `≥T2`), cutoff dari distribusi aktual sebelum melihat hasil | Mesin READY (`temporal_split` anti-leakage menurut konstruksi + `quantile_cutoffs` teruji); cutoff nyata tidak dapat dipilih tanpa data nyata |
| Random split bukan protokol utama | Dinyatakan di protokol + config template; wajib ditegakkan di config framework mana pun kelak |
| Kohort cold-start dilaporkan terpisah | Didefinisikan; populasi nyata belum ada untuk diukur |
| Manifest reproducibility (§5.3: dataset_version, taxonomy_version, feature_version, algorithm_version, split_definition, random_seed, evaluation_cutoff, configuration, environment) | **Gap:** field terdefinisi di dokumen, tetapi tidak ada emitter manifest di `src/skinfit_ai/experiments/` (grep `manifest` kosong). Harus dibangun sebelum eksperimen pertama yang sah — tidak dibangun pada tahap audit agar tidak menciptakan artefak tanpa eksperimen |
| Protokol sama untuk kedua framework | Terpenuhi secara desain: satu sumber `InteractionRecord`, satu split, dua adapter tipis |

## 8. Dependency Compatibility

Ringkasan (metadata PyPI diakses 2026-12-13; **tidak ada instalasi yang dilakukan**):

| Paket | Versi PyPI terkini relevan | Python proyek 3.12.16 | Risiko utama |
|---|---|---|---|
| recbole 1.2.1 (2025-02-24) | `requires_python: null`; `torch>=1.10`, `ray<=2.6.3`, `colorlog==4.7.2`, `colorama==0.4.4`, `tensorboard>=2.5`, `thop>=0.1.1.post2207130030` | Belum terbukti | Batas `ray<=2.6.3` (era 2023) vs Python 3.12: wheel/resolusi meragukan; torch stack besar; beberapa pin lama presisi |
| lenskit 2026.5.0 | `requires_python >=3.12.5`; inti: `torch~=2.4`, `numpy>=2.0`, `pandas>=2.2,<4`, `scipy>=1.13`, `pyarrow>=25`, `pydantic~=2.12`, `pydantic-settings~=2.8` | Kompatibel versi (pydantic 2.14.4 ✓, pydantic-settings 2.16.4 ✓) | Instalasi berat (torch) masuk lockfile; harus diputuskan eksplisit; extra sklearn mem-pin lama |

Keduanya dilarang dipasang pada tahap ini (aturan 8.6): gate data/ground-truth gagal lebih dulu,
dan manfaat dependensi besar itu nol selama data interaksinya tidak ada.

## 9. Experimentation Results

**Tidak ada eksperimen yang dijalankan. Tidak ada hasil, tidak ada metrik.** Satu-satunya eksekusi
pada tahap ini adalah verifikasi format pipeline atas fixture sintetis berlabel (bukan eksperimen,
bukan data pengguna): 13 record → label {positive 9, negative 3, unknown 1}; `quantile_cutoffs`
memberi T1=2026-03-01, T2=2026-03-15 (train 8 / valid 2 / test 2); render `.inter` benar dan
record `unknown` serta (secara default) negatif tidak ikut — sesuai kontrak. Suite terkait tetap hijau: `test_experiment_dataset.py` + `test_offline_evaluation.py` = 43 passed, 1 skipped (env-gated).

## 10. Architecture Boundaries

| Komponen | Posisi | Boleh berubah pada tahap ini? |
|---|---|---|
| Laravel `V2RecommendationService` | **Production baseline** — pemilik ranking produksi, eligibility, persistence | Tidak (tidak disentuh) |
| Python `rule_based.py` (Stage 7) | Experimental baseline untuk perbandingan offline | Tidak berubah pada Stage 8 |
| RecBole | Kandidat eksperimen recommender (offline only) | Tidak dipasang |
| LensKit | Kandidat algoritma + mesin evaluasi pembanding (offline only) | Tidak dipasang |

Python tetap bertanggung jawab atas eksperimen dan inference AI; Laravel tetap mengelola
autentikasi, persistence, eligibility gate, final validation, orchestration, dan fallback.
Tidak ada model yang boleh melewati batas itu (protokol §11), dan tidak ada klaim model mana
pun lebih baik tanpa eksperimen valid.

## 11. Limitations

- Seluruh kesimpulan kompatibilitas framework berasal dari dokumentasi resmi + metadata PyPI, bukan dari instalasi/pengujian nyata (instalasi dilarang pada tahap audit).
- Mesin temporal split teruji atas data sintetis; belum pernah menghadapi distribusi event nyata.
- Anotasi manusia berada di luar kendali teknis tahap ini; tidak ada kejaran kode yang dapat menggantikannya.

## 12. Unresolved Requirements

1. **Gate privasi Stage 5.8 dibuka** — allowlist pengguna riil, secret HMAC deployment, retensi/akses/transport, dasar pemrosesan disetujui pemilik. Tanpa ini, ekspor interaksi nyata tetap BLOCKED.
2. **Dataset interaksi nyata** diekspor dalam skema `evidence-export-1` dan lolos `export_validation` — dengan cakupan yang diperiksa terhadap kriteria usulan protokol §9 (bukan diasumsikan).
3. **Ground truth manusia selesai** — annotator A/B mengisi 169 baris penuh, konflik teradjudikasi, `human_relevance_annotation_filled.csv` dihasilkan oleh skrip resmi.
4. **Manifest emitter** dibangun sesuai §5.3 sebelum run pertama.
5. **Persetujuan instalasi eksplisit** per framework dengan versi ter-pin + bukti resolusi di environment terisolasi (khusus RecBole: buktikan `ray<=2.6.3` dapat terpasang di Python 3.12, atau framework dinyatakan tidak kompatibel apa adanya).
6. **Gap adapter LensKit** — kolom `user_id`/`item_id` (+timestamp opsional) menggantikan nama lama, diverifikasi terhadap versi terpasang.
7. Keputusan B-2 (section/contact di kontrak) dan gerbang produksi protokol §11 tetap terbuka pada jalurnya masing-masing.

## 13. Final Readiness Assessment

| Framework | Status | Alasan penentu |
|---|---|---|
| RecBole | **NOT READY** | Tidak ada data interaksi nyata (BLOCKED privasi) + tidak ada ground truth; risiko dependensi Python 3.12 belum terbukti dapat diatasi |
| LensKit | **NOT READY** | Alasan data + ground truth yang sama; format/dependensi paling siap di antara keduanya, tetap tidak cukup untuk eksperimen yang sah |

**Eksperimen Stage 8 belum dapat dilakukan secara valid.** Yang selesai pada tahap ini adalah
auditnya: adapter dipertahankan apa adanya, mesin split dan kontrak interaksi tidak berubah,
dan daftar prasyarat di atas adalah satu-satunya jalan sah menuju eksperimen pertama.
Tidak ada commit/push yang dilakukan.
