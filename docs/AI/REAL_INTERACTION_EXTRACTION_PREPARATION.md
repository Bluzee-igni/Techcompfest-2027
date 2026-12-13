# Real Interaction Extraction — Preparation (No Export Performed)

Persiapan jalur ekstraksi dataset interaksi nyata dari Laravel untuk eksperimen recommender. **Tidak ada data pengguna nyata yang diekspor pada tahap ini** — pipeline terimplementasi dalam mode dry-run/fail-closed dan teruji hanya dengan fixture sintetis.

## 1. Sumber Interaksi (audit dari source, bukan asumsi)

| Sumber | Event & makna | Timestamp | Item ID | Kelayakan eksperimen |
|---|---|---|---|---|
| `recommendation_interactions` via `RecommendationInteractionController` (+`PreferenceAdaptationService`) | `selected`, `replaced`, `rejected`, `liked`, `disliked` atas item rekomendasi terautentikasi | `created_at` server | `item_identifier` (namespace `v2_products.product_id` untuk v2; garbage-V0 untuk v0) | **Kandidat utama** (setelah pseudonimisasi §3) |
| `feedback` (`comfortable/uncomfortable/not_worn` + `reason_tags`) | Kepuasan pasca-pakai yang dinyatakan eksplisit | `created_at` | via `outfit_id` | Bukan stream implisit; pemetaan ke label adalah keputusan terpisah (B-4) — tidak dicampur di sini |
| Interaksi pilot (`PilotEvaluationController`, skenario S3) | Aksi responden evaluasi pada evaluation-user khusus | `created_at` | sama | **Dikecualikan selalu** (§4) |
| View/skip | Tidak ada event type-nya di Laravel saat ini | — | — | Belum tersedia sebagai sumber |

## 2. Kriteria Inklusi & Eksklusi

Diverifikasi dari source (`InteractionDatasetExtractor`):

- **Inklusi:** `catalog_version='v2'` **dan** `item_identifier ∈ v2_products.product_id` (divalidasi terhadap katalog; tak dikenal → dikecualikan & terhitung, bukan ditebak).
- **Eksklusi non-produk (multi-predikat, semua dari source; dievaluasi sebelum pseudonimisasi):**
  1. **Pilot (konteks):** `context_snapshot` memuat `pilot_respondent_id` atau `scenario_id` — hanya jalur pilot yang menulis kunci ini (controller pilot S3 selalu menyertakannya).
  2. **Pilot (akun):** email berakhiran `@evaluation.invalid` — pola akun evaluation-user per responden (`pilot-eval-{uuid}@evaluation.invalid`, controller pilot).
  3. **Staff/fasilitator:** email terdapat dalam `recommendation.pilot_eval.facilitator_emails` (default `pilot@eval.local`, dapat dioverride env `PILOT_EVAL_FACILITATOR_EMAILS`).
  4. **Demo/test:** email berakhiran `.test` (domain reserved; instans terbukti: `demo@skinaware.test` dari `DatabaseSeeder`).
  5. **Unresolved (fail-closed):** akun tak ditemukan atau email kosong → baris dikecualikan dan terhitung terpisah. Status yang tak dapat dipastikan **tidak** pernah lolos sebagai pengguna produk.
  Ringkasan dry-run melaporkan eksklusi per kategori (`excluded_pilot`, `excluded_staff`, `excluded_unresolved`) tanpa identifier apa pun.
- Keduanya bersifat fail-safe ke arah eksklusi: baris meragukan terbuang, tidak pernah masuk sebagai perilaku nyata.

## 3. Pseudonimisasi

- Algoritma: `HMAC-SHA256(secret, "user:{id}")` / `("event:{event_id}")` terpotong 32 hex, prefix `u_`/`e_`. Secret khusus dataset dari env `SKINFIT_DATASET_HMAC_SECRET` (≥32 karakter, hanya di environment deployment — **tidak ada nilai di repository**).
- Tanpa secret yang valid ekspor **menolak berjalan** (`RuntimeException` → command exit 1, tidak ada berkas ditulis). Hash tanpa secret tidak pernah dipakai.
- Mapping identitas tidak diekspor; output tidak memuat email, nama, `outfit_id`, `context_snapshot`, `provenance`, atau `rating` sumber.
- Risiko residual yang dicatat: timestamp presisi-detik pada dataset kecil tetap dapat membantu re-identifikasi bila digabung data eksternal — mitigasi (pembulatan waktu) adalah keputusan privasi sebelum ekspor pertama, bukan dilakukan diam-diam di sini.

## 4. Skema Ekstraksi

Dokumen JSON `{metadata{generated_at, count, pseudonymization, contains_real_users}, records[]}`; tiap record persis `InteractionRecord` Python: `user_id` pseudonim, `item_id`, `interaction_type` mentah (semantik Stage 4.4.2 utuh, `replaced` tetap), `timestamp` ISO-8601 ber-timezone dari `created_at` server (tidak diubah/dibulatkan), `event_id` pseudonim bila ada, `rating: null` selalu.

Konsumsi Python: `records_from_extraction()` di `experiments/interactions.py` mengonversi dokumen ini menjadi record tervalidasi (timestamp aware, label dari pemetaan final).

## 5. Dry-Run

`php artisan skinfit:export-interactions` (tanpa `--output` atau dengan `--dry-run`) hanya mencetak ringkasan agregat (`total_v2_rows`, `excluded_pilot`, `excluded_unknown_item`, `included`, `by_interaction_type`, `catalog_items`) — tidak ada identifier yang keluar. Ekspor nyata mensyaratkan `--output=<path>` **dan** secret valid; kegagalan secret tidak menulis berkas sebagian pun.

## 6. Risiko Privasi & Bias Seleksi

- **Re-identifikasi:** pseudonim HMAC konsisten bersifat linkable per pengguna (diperlukan untuk eksperimen per-user) — perlakukan hasil ekstraksi sebagai data sensitif setara data sumber; batasi retensi & akses.
- **Bias seleksi:** hanya interaksi atas item yang pernah direkomendasikan/terpapar yang tercatat; tanpa exposure metadata, ketiadaan interaksi tidak dapat ditafsirkan.
- **Atribusi blanket:** satu aksi memberi delta ke semua atribut snapshot outfit — dataset turunan mewarisi keterbatasan atribusi itu.
- **Akun fasilitator staf:** kini dikeluarkan oleh predikat config (§2 butir 3), termasuk default `pilot@eval.local`; bila daftar fasilitator berubah di environment, config terbaca apa adanya — daftar efektif pada ekspor pertama harus dicatat di metadata operasional (di luar artefak dataset) agar dapat diaudit.

## 7. Prasyarat Sebelum Ekspor Pertama

1. Secret dataset dibuat di environment deployment (`openssl rand -hex 32`), tidak masuk repo/log.
2. Keputusan privasi: apakah presisi timestamp detik boleh dipertahankan atau dibulatkan; retensi & lokasi berkas hasil ekstraksi.
3. Keputusan daftar eksklusi tambahan (akun fasilitator/staf) dan apakah `feedback` ikut diekspor sebagai sumber terpisah.
4. Persetujuan pemilik untuk menjalankan ekspor pertama (perintah di §5) — tahap ini dengan sengaja berhenti sebelum itu.

## 8. Verifikasi Tahap Ini

- Laravel (sqlite memori): `InteractionDatasetExtractorTest` **5 passed** — ringkasan dry-run mengecualikan pilot (kedua predikat) & item tak dikenal; penolakan tanpa secret; pseudonim konsisten tanpa PII (email/outfit/context/user-id mentah absen dari output); command dry-run tanpa secret tetap aman dan tak menulis berkas; command export tanpa secret gagal tertutup (exit 1, tanpa berkas).
- Python: loader + fixture ekstraksi sintetis (`tests/fixtures/experiments/extraction_sample.json`, berlabel sintetis, berisi pseudonim semi-acak) ter-parse menjadi record berlabel benar (`replaced→unknown`) tanpa satu pun `@` di berkasnya.
- Tidak ada data nyata yang diekspor, tidak ada secret dibuat/ditaruh di repo, tidak ada perubahan kontrak HTTP.
