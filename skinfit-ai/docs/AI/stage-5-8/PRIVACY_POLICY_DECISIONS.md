# Stage 5.8.2 — Privacy Policy Decisions

Keputusan privasi untuk ekspor evidence. Status: **DECIDED** = dibekukan untuk implementasi berikutnya; **PROPOSED** = angka/bentuk awal menunggu pemilik; **OPEN** = keputusan pemilik proyek. Tidak ada keputusan OPEN yang dipromosikan diam-diam di sini.

## A. Pseudonymization

- **DECIDED:** Laravel menghasilkan pseudonim `HMAC-SHA256(secret, "user:{id}")` terpotong 32 hex dengan prefix `u_`. Secret khusus dataset hanya dari environment Laravel (`SKINFIT_DATASET_HMAC_SECRET`, ≥32 char); tidak ada nilai default di repository, dan kegagalan secret membuat ekspor menolak berjalan.
- **DECIDED:** Python tidak menerima secret dan tidak dapat membalik pseudonim tanpa secret itu. Mapping asli↔pseudonim tidak pernah diekspor atau dicatat.
- **Keterbatasan yang dinyatakan:** pseudonim HMAC tetap **data personal yang dapat dikorelasikan** (linkable per pengguna dalam dataset, dan dapat diverifikasi ulang oleh siapa pun yang memegang secret). Ini pseudonimisasi, bukan anonimitas absolut — perlakukan hasil ekspor setara data sumber.

## B. Event ID

- **DECIDED:** bila dedupe diperlukan, `event_id` diekspor ter-pseudonim dengan cara yang sama (`e_` + HMAC terpotong per `event:{event_id}`), konsisten per event lintas batch — bukan primary key DB mentah dan bukan UUID asli klien. Event tanpa `event_id` diekspor sebagai `null` (tidak pernah didedupe lintas record oleh pipeline).
- Primary key DB tidak pernah menjadi field ekspor.

## C. Timestamp

- **DECIDED (D-3a, sesi sebelumnya):** timestamp sumber Laravel tidak diubah di sumbernya; dataset eksperimen dibulatkan ke jam setelah seleksi dan sebelum serialisasi; laporan agregat berpresisi hari.
- Implementasi saat ini menerapkan pembulatan itu di exporter (`InteractionEvidenceExporter`) dengan `startOfHour()` pada waktu server, dan validator Python menolak timestamp yang tidak terbulatkan per jam pada dokumen non-sintetis maupun sintetis berbentuk ekspor.
- Konsekuensi yang terdokumentasi: urutan dua event dalam jam yang sama menjadi setara-waktu; pipeline konsumen wajib tie-break deterministik sekunder (event pseudonim) dan tidak boleh mengklaim urutan sub-jam.
- Apakah presisi penuh diperlukan oleh pertanyaan eksperimen tertentu tetap **OPEN** (D-3b operasional) — pembulatan adalah default yang aman, bukan klaim bahwa presisi tak pernah berguna.

## D. Context

- **DECIDED (allowlist):** hanya `weather_bucket` dan `activity_bucket` hasil derivasi server yang boleh menyeberang. Snapshot cuaca mentah (provider payload, suhu numerik mentah, teks bebas) tidak diekspor.
- Metadata sesi (`session_id`) **tidak** diekspor oleh exporter saat ini; memasukkannya memerlukan keputusan terpisah (B-5).

## E. Data Minimization

Ekspor dilarang memuat: nama, email, nomor telepon, alamat, `user_id`/akun ID mentah, `outfit_id`, catatan bebas (`notes`, `other_trigger_note`), `context_snapshot` mentah, payload provider cuaca, token autentikasi, HMAC secret, dan riwayat interaksi mentah di luar baris evidence terpilih. Validator Python menolak dokumen yang melanggar daftar ini (teruji termasuk injeksi email dan kunci bebas), dan validator Laravel mengecualikan segala sesuatu di luar allowlist field secara konstruksi (whitelist builder).

## F. Status Ringkas

| # | Keputusan | Status |
|---|---|---|
| P-1 | Pseudonim HMAC di Laravel; secret env-only; mapping tak pernah keluar | DECIDED |
| P-2 | Event ID ter-pseudonim HMAC ter-scope-pengguna (`event:{user_pseudonym}:{event_id}`) bila diekspor; tanpa itu `null` | DECIDED |
| P-3 | Pembulatan jam pasca-seleksi untuk dataset eksperimen | DECIDED (D-3a) |
| P-4 | Allowlist konteks: weather/activity bucket saja | DECIDED |
| P-5 | Minimisasi §E sebagai gerbang validator fail-closed | DECIDED |
| P-6 | Retensi dataset hasil ekspor & masa simpan pseudonim | OPEN (pemilik) |
| P-7 | Dasar hukum/persetujuan pemrosesan lintas-sistem | OPEN (organisasi) |
