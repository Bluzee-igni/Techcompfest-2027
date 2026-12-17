# Final Comprehensive Audit — Lightweight AI Ecosystem

Tanggal: 2026-12-13 · Metode: bukti test run, artefak eksperimen, dan pembacaan kode aktual.
Status keseluruhan: **READY WITH LIMITATIONS** (bukan production-ready).

## A. Product relevance
Pipeline menjawab masalah produk secara langsung: pencocokan material berbasis taxonomy
terkunci, preferensi eksplisit/inferred dengan presedensi jelas, constraint keras avoided,
dan penjelasan per-kontribusi. Kompleksitas tambahan yang tidak melayani masalah
(RecBole, framework kedua) secara eksplisit ditolak dengan bukti. Skala dependency runtime
(4 paket) sebanding dengan kebutuhan.

## B. Data integrity
Taxonomy checksummed fail-closed (drift test live); status data dipertahankan
(`uncertain_review` tidak pernah menjadi canonical otomatis; `valid_unverified` tidak
diubah statusnya); komposisi invalid diabaikan dengan reason, bukan divalidasi paksa;
missing tetap missing. Dataset publik terpisah namespace dan gitignored dengan provenans + hash.
**Temuan:** tidak ada pelanggaran integritas pada komponen yang diaudit.

## C. Recommendation correctness
Score breakdown dapat ditelusuri (`ScoreBreakdown` → reason codes); determinism teruji
termasuk antar-run HTTP; unknown tidak pernah match (canonical/base hanya dari resolusi
taxonomy); hard avoided meng-exclude sebelum scoring; inferred ±0,10 tidak dapat mengalahkan
boost eksplisit 0,30 maupun menghidupkan kandidat avoided. **Temuan:** tidak ada pelanggaran.

## D. Preference correctness
Tier order konflik→recency→minimum→dominance; ambang tetap PROPOSED (5 / 3 / 0,8 / 90 hari)
tidak diubah pada tahap ini; negative streak subset dari negative_count (tidak dihitung dua kali);
future/naive timestamp ditolak; explicit suppression via precedence terbukti test;
confidence tier tidak diperlakukan sebagai probabilitas.

## E. API correctness
Kontrak rank (Stage 3) dan B-1 (profile/infer) utuh; auth `X-Service-Token` (401),
oversize 413, taxonomy/contract mismatch 409 terpetakan; determinism HTTP teruji.
Limitasi yang diketahui: integrasi produksi end-to-end Laravel↔Python ranking tetap
parsial by design (Laravel ranking produksi adalah baseline).

## F. Performance
Lihat laporan implementasi §Performance. Bottleneck registry yang dicurigai terbukti
sudah ter-cache. Ranking 500 kandidat enriched 24 ms lokal; tidak ada klaim produksi.

## G. Scientific validity
1. **Terukur:** suite 464 test live hijau; staging reproduksi persis; resolver LensKit vs RecBole.
2. **Rule-based:** perilaku engine pada skenario sintetis (16 skenario + suite engine).
3. **Benchmark publik:** angka §10 laporan implementasi (termasuk kegagalan 0,0 ItemKNN LensKit).
4. **Belum dapat diuji:** kualitas rekomendasi untuk pengguna SkinFit nyata (tidak ada interaksi nyata/ground truth).
5. **Hipotesis:** contact/composition weighting meningkatkan relevansi yang dirasakan — belum teruji pada manusia.
6. **Klaim tidak didukung:** peningkatan kenyamanan kulit; kualitas production ranking dari benchmark Amazon.

## H. Architecture and security
Python stateless tanpa identitas pengguna; tidak ada persistence di Python; eligibility
tetap gate Laravel fail-closed; metadata klien tidak pernah menjadi fakta terverifikasi;
tidak ada PII pada manifest/log (validator menolak kunci PII); Laravel HEAD/status tidak
berubah oleh pekerjaan Python.

## I. Competition readiness (TECHCOMFEST)
Fungsionalitas inti dapat didemonstrasikan end-to-end (taxonomy → ranking → penjelasan);
explainability per-kontribusi adalah aset demo yang kuat; keamanan data terjaga
(auth token, fail-closed, tanpa data pengguna nyata di pipeline eksperimen).
Kelemahan yang harus diakui tim saat presentasi: ranking produksi = Laravel,
Python = eksperimental; ground truth manusia belum ada.

## J. Final findings

| ID | Sev | Temuan | Bukti | Dampak | Rekomendasi | Status |
|---|---|---|---|---|---|---|
| F-01 | High | Ground truth anotasi manusia kosong (0 `relevance_score` terisi) | Audit CSV Stage 8 | Tidak ada klaim kualitas yang sah | Selesaikan anotasi A/B + adjudikasi oleh pemilik/manusia | OPEN (di luar kode) |
| F-02 | High | Ranking Python ≠ production Laravel (by design) | Parity matrix Stage 6/7 | Misklaim paritas bila tidak dinyatakan | Pertahankan label eksperimental; integrasi hanya via gate produksi §11 | ACCEPTED RISK |
| F-03 | Medium | Contact likelihood dorman di wire | Serializer Laravel belum mengirim field | Fitur contact tidak aktif produksi | Keputusan B-2 pemilik | OPEN |
| F-04 | Medium | RecBole tidak satisfiable di CPython 3.12 | Resolver dry-run (ray pin) | Jalur RecBole tertutup di env utama | Venv 3.11 terpisah bila dibutuhkan kelak | DOCUMENTED |
| F-05 | Medium | ItemKNN LensKit = 0,0 pada benchmark sparsity ini | Run + diagnosis finite-score | CF item-based tidak layak pada data ini | Jangan paksa; pertahankan hasil negatif | CLOSED (reported) |
| F-06 | Low | Runner stdlib belum menulis manifest | `prepare_public_benchmark.py` tanpa emitter | Run stdlib belum selevel repro framework | Sambungkan `manifest.py` (pekerjaan lanjutan) | OPEN |
| F-07 | Low | Drift test live bergantung artefak pihak ketiga yang terhapus | 2 skipped live | Cakupan drift berkurang sementara | Tunggu pemulihan `data-pipeline/` oleh pemiliknya | OPEN (external) |

Tidak ditemukan temuan Critical pada komponen Python dalam scope audit ini.
