# B-2 Owner Approval — Keputusan yang Diminta (STOP GATE)

Status: **APPROVED oleh pemilik proyek (2026-12-13) — kombinasi A + null-A. Implementasi jalur eksperimental selesai sesi yang sama; lihat `B2_IMPLEMENTATION_REPORT.md`. Production Laravel tidak berubah dan tidak diklaim.**
Dibuat: 2026-12-13 (task B-2 Contact Likelihood Resolution). Bukti pendukung: `B2_CONTACT_LIKELIHOOD_DECISION.md` (diperbarui), `PYTHON_LARAVEL_PARITY_REPORT.md`, test karakterisasi `tests/test_b2_contact_contract.py`.

Pencarian persetujuan eksplisit di kedua repository pada tanggal di atas: **tidak ditemukan**. Semua register masih menyatakan B-2 DEFERRED (`docs/AI/HTTP_CONTRACT_APPROVAL_B1.md:109`, `docs/AI/FINAL_CONTRACT_AUDIT.md:84`, `docs/stage-4/STAGE_4_2_CONTRACT_FINALIZATION.md:216`). Percakapan sesi ini juga tidak memuat pilihan atas 4 keputusan di bawah. Maka status B-2 yang benar hari ini adalah **DEFERRED** (bukan APPROVED, bukan IMPLEMENTED).

**Pembaruan pasca-sesi:** pemilik proyek memberikan persetujuan eksplisit A + null-A (heuristik hanya untuk ranking eksperimental/Python; production tidak berubah). Keputusan 1–4 di bawah kini berstatus APPROVED dengan pilihan: struktur **A**, null **A**, sumber heuristik **diizinkan sebagai estimasi internal eksperimental**, pengaruh production **tidak diizinkan**. Implementasi, golden tests, dan audit ada di `B2_IMPLEMENTATION_REPORT.md` (IMPLEMENTED + TESTED + INTEGRATED eksperimental, bukan PRODUCTION).

---

## Keputusan 1 — Struktur kontrak

Pilih salah satu:

- **A. Additive per-material broadcast** — `contact_likelihood` per baris material; serializer Laravel menyalin nilai section ke setiap komponen hasil flattening.
  - Pro: aditif & backward-compatible secara skema (Python sudah menerima field opsional ini); tanpa migrasi DB; perubahan serializer kecil; payload lama tetap valid dan skornya identik.
  - Kontra (terbukti aktual, bukan hipotesis): batas section hilang — produk dua-section (cotton 100% + wool 100%) ter-flatten menjadi total 200% → faktor komposisi diabaikan (`composition_invalid_ignored`); contact multi-baris diambil maksimum, bukan rata-rata section seperti Laravel; komponen duplikat antar-section tidak dapat dibedakan asal section-nya.
- **B. `sections[]` dengan contact per-section** — restruktur `CandidateInput` menjadi daftar section (desain B-2 asli 4.2.5).
  - Pro: setia pada sumber data (contact memang per-section di DB/ETL: 35.102 section pada 29.097 produk dalam dataset aktual terverifikasi sesi ini); komposisi per-section tetap benar; explainability per-section sejajar bukti Laravel.
  - Kontra: perubahan kontrak v1 yang breaking — schema, validator, serializer, dan engine Python harus diubah bersamaan; receiver lama menolak field tak dikenal; golden contract harus dimigrasi; manfaatnya baru nyata bila ada konsumen section-faithful di Python (saat ini production ranking Laravel sudah section-faithful, Python eksperimental).

**Rekomendasi sesi ini (alasan, bukan sekadar kemudahan):** bila tujuan aktivasi adalah menyalakan pembobotan contact Python yang sudah ada tanpa membuka kontrak v1, pilih **A sebagai langkah interim yang disengaja**, dengan kerugian multi-section di atas dicatat eksplisit sebagai batasan yang diterima — bukan disembunyikan. Pilih **B** hanya bila pemilik memutuskan Python harus membaca struktur section secara setia (mis. untuk consumer riset/paritas baru); untuk tujuan itu A adalah alat yang salah. Jangan memilih B hanya demi "kebenaran struktur" tanpa konsumennya — biaya breaking-contract nyata, manfaatnya saat ini nol di jalur produksi.

## Keputusan 2 — Null semantics

Pilih salah satu, dan bila memilih B pemilik wajib merumuskan formulanya secara eksplisit:

- **A. Absen/`null` = legacy neutral 1.0** (perilaku Python hari ini; terverifikasi aktual: field absen dan `null` sama-sama skor 0.8 pada cotton 100% preferred, tanpa reason code contact; `unknown` eksplisit = 0.65). Alasan: "tidak dikirim pengirim lama" ≠ "hasil estimasi = unknown" — menyamakannya menghancurkan informasi dan mengubah diam-diam skor **seluruh** payload yang ada hari ini. Dengan A, aktivasi hanya mengubah skor payload yang secara eksplisit membawa contact.
- **B. `null` → unknown.** Formula harus dipilih pemilik secara eksplisit karena rumusan "unknown tanpa contact boost" ambigu antara: **B1** bobot unknown 0.5 (cotton 100% preferred → 0.65, alasan: treatment Laravel terhadap nilai contact unknown, tanpa penalty terpisah), atau **B2** tanpa boost sama sekali (→ 0.50). Perhatikan: paritas penuh dengan Laravel untuk `unknown` juga mencakup penalty −2 terpisah yang tidak punya padanan di Python — itu keputusan semantics tambahan, bukan konsekuensi otomatis B1/B2.

**Rekomendasi sesi ini:** **A**, karena alasan informasi dan reversibilitas di atas; B hanya dipilih bila pemilik secara sadar menginginkan paritas treatment-unknown dengan Laravel dan menerima re-baselining seluruh golden scores.

## Keputusan 3 — Sumber heuristik trusted-internal

Nilai contact adalah **estimasi heuristik** dari peran section/kategori/lining (`src/skinfit_ai/etl/material_v2_parser.py:301-330`), dengan provenance section `verification_method: "unverified"` (`:390`). Pada dataset aktual sesi ini tidak ada `null` (likely 18.734 / possible 9.803 / unlikely 3.943 / unknown 2.622 dari 35.102 section), tetapi "selalu terisi" tidak mengubah sifat heuristiknya; 19 produk tanpa section memang tidak punya nilai.

Pertanyaan untuk pemilik: bolehkam nilai estimasi ini digunakan sebagai sinyal ranking, dengan label jujur "estimasi internal, bukan fakta terverifikasi"? — Rekomendasi sesi ini: **boleh untuk ranking eksperimental/Python**, dengan syarat tidak pernah ditampilkan sebagai fakta terverifikasi dan tidak dicampur statusnya dengan `valid_unverified` maupun klaim dermatologi. Metadata klien tidak pernah menjadi sumbernya (sumber tetap dataset/katalog server-side).

## Keputusan 4 — Pengaruh pada ranking production

Pertanyaan untuk pemilik: bolehkah contact likelihood **memengaruhi ranking production** (jalur Laravel yang hidup), sekarang atau hanya pada jalur Python eksperimental?

- Fakta: di jalur produksi Laravel, contact **sudah** memengaruhi material score sejak lama (`V2MaterialMatcher`, `V2RecommendationService`) — keputusan ini karenanya bukan "mengaktifkan dari nol", melainkan apakah semantics wire Python (bila/saat dipakai) boleh menyimpang dari semantics produksi itu (maks-row & tanpa penalty vs rata-rata section, soft-penalty avoided, penalty unknown) atau harus diselaraskan.
- Rekomendasi sesi ini: aktivasi wire Python (Keputusan 1A) hanya untuk jalur eksperimental; **jangan** menyatakan/menggunakan skor Python sebagai skor produksi. Penyimpangan semantics dicatat di laporan parity; menyelaraskannya adalah pekerjaan semantics tersendiri yang membutuhkan persetujuan terpisah.

---

## Rencana implementasi per kombinasi (hanya dieksekusi SETELAH keputusan di atas diberikan)

Urutan umum: (1) tambah golden contract case kontak + update harness cross-repo; (2) perubahan serializer Laravel; (3) perubahan schema/engine Python bila perlu; (4) test regresi §6 task; (5) rollout Python dulu, baru pengirim Laravel mengirim field; (6) dokumentasikan perubahan skor yang disengaja. Rollback A: hentikan pengiriman field (payload lama valid kembali). Rollback B: jendela dual-read wajib — receiver menerima bentuk lama dan baru selama masa transisi.

| Kombinasi | File perubahan utama | Urutan & catatan khusus |
|---|---|---|
| **A + null-A (legacy)** — rekomendasi interim | Laravel: `PythonRankRequestSerializer.php` (`flattenMaterials`/`serializeMaterial` menyalin section contact ke komponen). Python: tanpa perubahan schema/engine (field sudah ada). Tests: golden case kontak baru, harness serializer (assert contact hadir), karakterisasi null diperbarui hanya bila golden berubah | Paling kecil. Skor payload lama identik; payload ber-contact berubah terukur (likely 0.8 / unlikely 0.575 pada 100%). Catat batas multi-section sebagai accepted limitation |
| **A + null-B (unknown)** | Sama seperti A+null-A **ditambah** perubahan semantics Python: `rule_based.py` memetakan `None`→unknown (formula B1/B2 sesuai keputusan), pertimbangkan penalty −2 bila paritas penuh dipilih | Semua golden scores payload-tanpa-field ikut berubah → re-baseline seluruh golden contract + test engine; risiko senyap tertinggi, lakukan sebagai perubahan terpisah yang terukur |
| **B + null-A** | Laravel: serializer emit `sections[]`. Python: `schemas/rank.py` (`CandidateInput` restruktur + jendela dual-read), `features/material_features.py` (resolusi per-section), `rule_based.py` (scoring per-section), `api/routes/rank.py` (validasi subset) | Breaking contract: deploy receiver dual-read dulu, migrasi golden 01/03/04/08, baru pengirim beralih. Definisikan scoring per-section baru secara eksplisit (jangan diam-diam menyalin Laravel) |
| **B + null-B** | Semua perubahan B+null-A **ditambah** null→unknown per-section diunsur schema & engine | Sama seperti B+null-A plus re-baseline seperti A+null-B. Hanya masuk akal bila Keputusan 4 juga menuntut semantics unknown ala Laravel |

Test wajib untuk kombinasi mana pun (task §6, sudah disiapkan sebagai karakterisasi pre-decision di `tests/test_b2_contact_contract.py`): valid, null, field-absent, out-of-range, non-numerik, multi-material, multi-section, komposisi tidak lengkap, duplikat, backward-compatibility payload lama, reason code, kompatibilitas kontrak Python–Laravel. Hasil aktual sesi ini: **no-env 20 passed + 1 skipped (gerbang Laravel), live 21 passed** — mencakup kasus serializer Laravel hari ini yang terbukti belum mengirim contact (dorman) dan output-nya valid di Python. Setelah keputusan diimplementasikan, assertion "belum ada contact di output serializer" adalah test yang sengaja akan gagal dan harus diganti secara sadar.

## Cara memberikan keputusan

Isi jawaban eksplisit atas Keputusan 1–4 (termasuk formula B1/B2 bila memilih null-B) di percakapan atau dokumen register keputusan repo, lalu sesi implementasi berikutnya mengeksekusi hanya kombinasi yang disetujui + test regresinya. Sampai itu terjadi: **B-2 = DEFERRED**, perilaku lama dipertahankan, field opsional tetap backward-compatible persis seperti hari ini.
