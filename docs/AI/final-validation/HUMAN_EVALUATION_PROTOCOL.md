# Human Evaluation Protocol — PRD §7 (instrumen siap, belum dijalankan)

Status instrumen: **siap pakai untuk pengumpulan terawasi; penelitian BELUM dilakukan; F-01 tetap OPEN.**
Dokumen ini merapikan sumber yang sudah ada — tidak mengarang kebutuhan penelitian baru. Satu-satunya isi baru adalah daftar gap yang memang tercatat di sumber (inklusi, consent fisik, retensi) sebagai keputusan yang masih menunggu pemilik.

## 1. Dasar & tujuan

- PRD §7.1 (`docs/AI/PRD_AI.md:454-456`): mengetahui apakah sistem yang mempertimbangkan profil kenyamanan + preferensi memberi rekomendasi lebih relevan daripada baseline cuaca+aktivitas; mengukur manfaat yang dirasakan, bukan hanya keberhasilan teknis.
- PRD §7.2–7.4: baseline vs sistem lengkap, skenario & pilihan pakaian setara, urutan tampilan diacak, responden menilai rekomendasi kedua sistem.
- Keputusan tercatat PRD: "Evaluasi menggunakan pembanding baseline dan sistem lengkap — Disetujui" (`PRD_AI.md:636`).

## 2. Desain

Within-subject randomized crossover, blinded sebagai Mode A / Mode B, urutan seimbang 50:50 (A→B vs B→A), profil kenyamanan/cuaca/aktivitas/katalog identik antar-mode (`docs/AI/EVALUATION.md:104`). Implementasi: harness pilot Laravel `/internal/pilot-eval/*` (default **nonaktif**, `PILOT_EVAL_ENABLED=false`; fase default `dry_run`) — blinding server-side, PIN lock responden, draft recovery + idempotency 409, isolasi adaptif S3 per-mode, output CSV per fase (`dry_run|pilot|main_study`).

## 3. Responden

- Target awal PRD: **10–20 responden**, eksploratif, tidak mewakili populasi (`PRD_AI.md:469-470,517`).
- **Gap yang belum diputuskan sumber manapun:** definisi target populasi & kriteria inklusi/eksklusi (di luar capture `age_group` 5 pita dan gate `<18`). Protokol ini sengaja tidak mengisinya — pemilik proyek yang menetapkan sebelum rekrutmen.
- Aktual saat ini: **0 responden manusia nyata** (`EVALUATION.md:25`). Seluruh bukti harness sejauh ini adalah `DRY_RUN` sintetis.

## 4. Skenario tugas (terkunci, EVALUATION §5.1 `EVALUATION.md:105-108`)

| ID | Aktivitas | Cuaca | Catatan |
|---|---|---|---|
| S1 | `casual_outdoor` | `hot_humid` (33,5°C, 82%) | — |
| S2 | `casual_outdoor` | `rainy` (25°C, 88%) | — |
| S3 | `campus_work` | `mild` (26,5°C, 65%) | Iterasi adaptif: reset bobot → Round 1 → liked/rejected/replaced → Round 2 |

## 5. Formulir penilaian (verbatim dari instrumen yang ada)

Per Mode × Skenario, Likert 1 (sangat tidak setuju) – 5 (sangat setuju) (`EVALUATION.md:110-115`; Blade responden `pilot-eval-respondent.blade.php:194-202`):

- Q1 Relevansi — "Rekomendasi outfit sesuai dengan kebutuhan dan preferensi saya."
- Q2 Kenyamanan — "Saya memperkirakan outfit tersebut nyaman digunakan."
- Q3 Kesesuaian aktivitas & cuaca — "Outfit sesuai dengan aktivitas dan kondisi cuaca pada skenario."
- Q4 Kualitas alasan — "Alasan yang diberikan sistem membantu saya memahami rekomendasi."
- Q5 Kemudahan kontrol — "Saya mudah mengganti atau menolak item yang tidak saya inginkan."
- Q6 Personalisasi — "Rekomendasi mempertimbangkan preferensi dan interaksi saya sebelumnya, termasuk perubahan setelah saya menyukai atau menolak item."

Penutup blinded: mode lebih relevan, mode lebih membantu (A/B/Sama saja), alasan utama, saran perbaikan — tanpa PII. Ukuran perilaku: selection time, jumlah viewed/replaced/rejected, `hard_filter_violation_count`.
Pemetaan PRD §7.5: Expected Comfort=Q2, Relevance=Q1, Explanation Clarity=Q4, Selection Time, Replacement/Rejection rate (`EVALUATION.md:117`). Violasi hard filter 0 membuktikan aturan ditegakkan, **bukan** bukti manfaat pengguna (PRD §7.6).

## 6. Instruksi partisipan & consent

- In-app: partisipasi sukarela Ya/Tidak; "Tidak" atau `<18` tanpa consent wali terverifikasi fasilitator → sesi berakhir tanpa koleksi (`terminated_without_collection`) (`PilotEvaluationController.php:755-787`). Teks atensi privasi ada di Blade responden (`:58-65,132`).
- **Gap:** proses formulir consent fisik bertanda tangan (wali/sekolah untuk `<18`) adalah tanggung jawab prosedural tim dan masih **UNVERIFIED** di lapangan (`EVALUATION.md:129`). Jangan mulai pengumpulan `<18` sebelum itu berjalan.

## 7. Skema data koleksi

Master CSV 27 kolom (fasilitator; header identik template `tests/Fixtures/human_user_evaluation_template.csv:1`, 0 baris data) dan respondent CSV 16 kolom terblind (tanpa mapping mode). Kode responden tanpa PII (pola `[A-Za-z0-9_-]+`). DB pilot terisolasi wajib di luar `database/` dan ≠ DB aktif (`pilot:prepare-db --confirm-path`). Tidak ada berkas output pilot di disk saat ini — konsisten dengan 0 responden.

Instrumen terpisah (offline, bukan studi PRD §7): anotasi relevansi A/B 169 baris dengan skala 0–3 + `hard_constraint_pass` terpisah (`notebooks/results/ANNOTATION_GUIDE_FOR_ANNOTATORS.txt`), 0/169 terisi; skrip skoring `src/skinfit_ai/evaluation/human_annotations.py` siap, belum dijalankan. **Hasil sintetis tidak pernah menjadi ground truth manusia.**

## 8. Rencana analisis (tertulis di `EVALUATION.md:118`; belum ada kode pengimplementasinya)

Unit analisis = responden (agregasi antar-skenario). Primer: Expected Comfort & Relevance — Δ berpasangan, median/mean Δ, bootstrap CI 95%, rank-biserial r, Wilcoxon signed-rank dua-arah; per-skenario + Holm-Bonferroni; uji urutan/carryover Mann-Whitney; preferensi akhir: Wilson CI + exact binomial. Pada N=10–20, power ~80% hanya untuk efek besar (dz ≥ 0,66–1,00) → hasil selalu dilaporkan eksploratif (PRD §7.7).

## 9. Privasi & penyimpanan

Yang sudah ada: tanpa nama/email/PII di jawaban; CSV responden terblind vs master fasilitator; `no-store` headers; PIN-hash lock; sanitasi formula CSV. Yang **belum ditetapkan** (jangan dianggap sudah ada): masa retensi/penghapusan, penanggung jawab data, persetujuan etik. Keputusan privasi retensi/legal-basis pada jalur evidence-export (P-6/P-7) masih OPEN dan tidak mengatur CSV pilot ini.

## 10. Kesiapan — pernyataan batas

| Aspek | Status |
|---|---|
| Instrumen (skenario, Q1–Q6, harness, template) | Ada & teruji sintetis (Laravel: 7 test harness; sesi ini 30 passed bersama 2 suite lain) |
| Data manusia | **Tidak ada** — F-01 OPEN |
| Kriteria inklusi/target populasi | Belum didefinisikan di PRD/EVALUATION — keputusan pemilik |
| Consent fisik `<18` | UNVERIFIED (prosedur tim) |
| Retensi data pilot | Belum ditetapkan |
| Kode analisis statistik | Belum diimplementasikan (rencana tertulis saja) |
| Uji browser interaktif nyata | NOT TESTED |

Protokol ini tidak mengumpulkan data apa pun dan tidak menciptakan responden. Langkah berikutnya yang sah: pemilik menetapkan §3/§9, fasilitator memverifikasi consent fisik, lalu sesi terawasi pertama dijalankan sebagai `pilot` — baru setelah anotasi nyata diperiksa F-01 dapat ditutup.
