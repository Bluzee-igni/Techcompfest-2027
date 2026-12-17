# Stage 5.8 — Privacy-Safe Export Readiness Report

## 1. Executive Summary

Hierarki bukti sesi ini: sumber interaksi dan pemisahannya terhadap pilot/demo/fasilitator **terbukti dari source**; pseudonimisasi HMAC terimplementasi dengan secret hanya di environment Laravel; exporter fail-closed (tanpa secret atau tanpa allowlist, nol record keluar); validator dokumen Python menolak PII, provenance tak terverifikasi, timestamp tak terbulatkan, dan kunci di luar allowlist. Ekspor nyata **tidak dijalankan** dan gerbangnya tetap **BLOCKED** pada keputusan pemilik (allowlist riil, secret deployment, retensi, dasar pemrosesan) — bukan pada kesiapan teknis pipeline.

Status akhir: **READY FOR SYNTHETIC EXPORT TESTING**; real export **BLOCKED** (checklist §11).

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal | 50 baris (3 modified teammate, penghapusan `data-pipeline/` pihak lain, untracked Stage 4/5) | 11 entri untracked teratas |
| Dokumen dibaca | Kontrak 5.2–5.7 yang relevan | idem + `docs/AI/IMPLICIT_FEEDBACK_CONTRACT.md`, `REAL_INTERACTION_EXTRACTION_PREPARATION.md` |

## 3. Interaction Source Inventory

| Sumber | Pembuat event | Bukti |
|---|---|---|
| `recommendation_interactions` via controller produk | Pengguna terautentikasi (S-1) | `RecommendationInteractionController` → service yang sama |
| Interaksi pilot S3 | `PilotEvaluationController` atas evaluation-user sesi | Satu-satunya situs lain pemanggil `recordInteraction` |
| `feedback` | Pengguna atas outfit miliknya | `FeedbackController`; stream terpisah, bukan event implisit |
| Seeder | Tidak membuat interaksi apa pun (terverifikasi grep) | — |
| Job/sistem otomatis | Tidak ditemukan penulis interaksi otomatis | — |

## 4. Data Lineage and Provenance

Timestamp adalah `created_at` server pada pencatatan; atribut produk di-snapshot server-side saat kejadian; `item_identifier` berada di namespace katalog untuk baris v2; `event_id` UUID klien dengan dedupe `(user_id,event_id)` unik sejak Stage 4.2.1. Matriks event lengkap (makna/label/sumber/validitas/risiko) ada di `INTERACTION_DATA_LINEAGE_AUDIT.md` §2.

Batasan asal-usul yang dinyatakan: schema `users` tidak memiliki penanda tipe akun. Karena itu "pengguna produk" **tidak dapat dibuktikan dari barisnya sendiri** — bukti positifnya adalah keanggotaan allowlist yang dikonfigurasi pemilik data, dan semua predikat eksklusi (pilot/demo/fasilitator) bekerja sebagai lapisan pertahanan tambahan, bukan pengganti allowlist.

## 5. Development/Pilot/Production Classification

| Kategori | Perlakuan | Predikat |
|---|---|---|
| Synthetic fixtures | Hanya di test, berlabel | `metadata.synthetic=true` |
| Evaluation/pilot | Dieksklusi | Marker konteks pilot **atau** email `@evaluation.invalid` |
| Fasilitator/staf | Dieksklusi | Email ∈ config `pilot_eval.facilitator_emails` (default `pilot@eval.local`) |
| Demo/test | Dieksklusi | Domail `.test` (incl. `demo@skinaware.test` seeder) |
| Production terverifikasi | Kandidat ekspor | Lolos semua predikat di atas **dan** `user_id ∈ allowlist` |
| Unknown provenance | Dieksklusi fail-closed | Email kosong/akun tak ditemukan/konfigurasi tak terbaca |

## 6. Privacy Policy Decisions

Diringkas dari `PRIVACY_POLICY_DECISIONS.md`: P-1 pseudonim HMAC Laravel-only **DECIDED**; P-2 event pseudonim **DECIDED**; P-3 pembulatan jam pasca-seleksi **DECIDED**; P-4 allowlist konteks weather/activity **DECIDED**; P-5 minimisasi sebagai gerbang validator **DECIDED**; P-6 retensi **OPEN**; P-7 dasar pemrosesan organisasi **OPEN**. Tak satu pun keputusan OPEN dipromosikan oleh tahap ini.

## 7. Pseudonymization Audit

- Algoritma terverifikasi di kedua implementasi: `hash_hmac('sha256', scope:id, secret)` terpotong 32 hex dengan prefix `u_`/`e_` (Laravel exporter & extractor berbagi formula yang sama agar pseudonim konsisten lintas jalur).
- Secret hanya dari `SKINFIT_DATASET_HMAC_SECRET` di environment Laravel; minimum 32 karakter; ketiadaannya membuat ekspor menolak berjalan dan command gagal (exit 1) tanpa berkas.
- Tidak ada hash tak-ber-secret, tidak ada mapping yang diekspor, tidak ada secret di log/dokumen/test (test memakai secret khusus-test dan menegaskan ketiadaannya dari output).
- Risiko residual yang dinyatakan: pseudonim tetap linkable (data personal), timestamp presisi-jam tetap berpotensi membantu re-identifikasi pada populasi kecil.

## 8. Evidence Export Contract

Kontrak lengkap di `EVIDENCE_EXPORT_CONTRACT.md`: dokumen `{metadata{schema_version, synthetic, provenance, generated_at, count, pseudonymization, timestamp_precision}, records[]}` dengan record `{user_id(u_), item_id, interaction_type, timestamp(hour-floored aware), event_id(e_|null), context{weather_bucket, activity_bucket}}`. Pemetaan label persis kontrak implicit feedback yang dibekukan (termasuk `replaced→unknown`); rating sumber tidak pernah diekspor sebagai label.

## 9. Data Minimization Audit

| Item | Masuk ekspor? | Bukti |
|---|---|---|
| Nama/email/telepon/alamat | Tidak | Whitelist builder + validator menolak `@` & key terlarang (teruji) |
| Raw user/account ID | Tidak | Hanya `u_<hmac>`; test menegaskan ID mentah absen |
| Raw DB primary key / outfit_id | Tidak | Tak ada fieldnya; timestamp+id semu saja |
| Free-text (`notes`, konteks bebas) | Tidak | Hanya dua kunci konteks allowlist yang lolos whitelist |
| Rating sumber | Tidak | `rating` bukan field ekspor; label diturunkan tipe |
| Riwayat mentah | Tidak | Hanya record yang lolos seluruh gerbang, teragregasi per baris event |
| HMAC secret / token | Tidak | Grep test menegaskan ketiadaan di dokumen hasil |

## 10. Synthetic Validation Results

| Uji | Hasil aktual |
|---|---|
| Laravel `InteractionEvidenceExporterTest` (sqlite) | **5 passed** — ringkasan eksklusi, penolakan tanpa secret, pseudonim konsisten tanpa PII, command dry-run tanpa berkas, command export tanpa secret gagal tertutup |
| Laravel path tambahan (ekstraktor lama tetap utuh) | hijau pada run gabungan sesi ini (22 tests bersama adapter) |
| Python `test_experiment_dataset.py` (validator dokumen + loader) | **33 passed, 1 skipped** (catalog-gated) — sampel sintetis lolos validator; provenans tak terverifikasi ditolak; injeksi PII/raw-ID ditolak; timestamp naive/tak-terbulatkan ditolak; duplikat record ditolak |
| Python full suite | tidak dijalankan ulang sesi ini (perubahan Python sesi ini = modul validator baru yang ter-cover test dataset di atas; angka terakhir terverifikasi penuh adalah run Stage 5.7) |

Bukti yang **tidak** diklaim: tidak ada ekspor nyata yang dijalankan; fixture sintetis membuktikan perilaku pipeline, bukan keamanan terhadap seluruh ancaman produksi.

## 11. Real Export Gate Checklist

| # | Syarat | Status |
|---|---|---|
| 1 | Provenance production dapat dibuktikan | **Open** — allowlist pemilik adalah mekanisme buktinya; belum ada daftar terkonfigurasi |
| 2 | Pilot & development dapat dikecualikan | **Terpenuhi** (predikat terbukti-source + test) |
| 3 | Pseudonimisasi telah diaudit | **Terpenuhi** (desain+implementasi+test) |
| 4 | HMAC secret di environment yang tepat | **Open** — harus dibuat di deployment, sengaja tidak dibuat di sini |
| 5 | Minimisasi data disetujui | **Terpenuhi** sebagai desain+validator; persetujuan formal pemilik tetap pada gate ini |
| 6 | Presisi timestamp disetujui | **DECIDED** (pembulatan jam pasca-seleksi) |
| 7 | Allowlist konteks disetujui | **DECIDED** (weather/activity) |
| 8 | Retensi & penghapusan ditetapkan | **Open** (D-3b) |
| 9 | Access control & lokasi tujuan ekspor ditetapkan | **Open** |
| 10 | Transport security ditinjau | **Open** (jalur berkas/jaringan belum dipilih) |
| 11 | Tidak ada PII dalam payload | **Terpenuhi** (validator + test) |
| 12 | Pemilik data & dasar pemrosesan ditinjau | **Open** (organisasi) |

**REAL EXPORT STATUS: BLOCKED** — butir 1, 4, 8, 9, 10, 12 belum terpenuhi. Tak satu pun ekspor nyata dijalankan pada tahap ini.

## 12. Unresolved Decisions

P-6 retensi & penghapusan dataset · P-7 dasar pemrosesan · daftar allowlist riil & daftar eksklusi email tambahan (bila ada akun staf selain fasilitator terkonfigurasi) · tujuan & transportasi berkas ekspor pertama · apakah feedback pasca-pakai ikut sebagai sumber terpisah (B-4 lama) · presisi timestamp untuk pertanyaan eksperimen spesifik di luar default jam.

## 13. Known Risks

- Pseudonim linkable-reset-per-dataset: korelasi lintas-ekspor dimungkinkan bila secret yang sama dipakai ulang — rotasi secret memutus keterkaitan itu (keputusan operasional).
- Populasi kecil + presisi jam: kombinasi timestamp+item dapat mengisolasi individu — agregasi/ambang sel minimum adalah mitigasi tahap berikutnya, belum diimplementasikan.
- Akun staf di luar predikat yang diketahui tetap dapat lolos bila pemilik menambahkannya ke allowlist secara keliru — allowlist adalah titik kontrol manusia, bukan bukti otomatis.
- Ekstraktor lama (Stage 4) dan exporter baru berbagi formula pseudonim yang sama; mencampur keduanya dalam satu dataset harus dibatasi pada satu jalur ekspor per tujuan.

## 14. Final Readiness Assessment

**READY FOR SYNTHETIC EXPORT TESTING** — pipeline ekstraksi tervalidasi penuh pada data sintetis (Laravel builder + validator Python + loader), fail-closed di setiap gerbang, dan cukup aman untuk dipakai sebagai harness uji kapan pun. **Real export tetap BLOCKED** pada checklist §11. Tidak ada perubahan pada ranking produksi, kontrak HTTP, atau Laravel runtime selain service/command persiapan ekstraksi dan testnya; tidak ada commit/push.
