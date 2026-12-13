# B-2 Decision Document — Contact Likelihood di Jalur Integrasi

Status: **DEFERRED — keputusan pemilik dibutuhkan. Dokumen ini TIDAK mengubah kontrak dan TIDAK mengubah Laravel** (Phase 2 sesi 2026-12-13).
Temuan induk: F-03. Register keputusan: B-2 = "Section/contact/composition in contract — add `sections[]` in next contract revision" → DEFERRED 4.2.5 (`docs/stage-4/STAGE_4_2_CONTRACT_FINALIZATION.md:52,216`).

## Jawaban investigasi (bukti kode aktual)

1. **Apakah data tersedia?** Ya di server Laravel, tidak di wire. Tersimpan per-section (`v2_material_sections.contact_likelihood VARCHAR(32) NOT NULL`, migration `2026_11_24_000001:44`; model `V2MaterialSection.php:18`), diimpor dari dataset V2 (`ImportV2CatalogCommand.php:237`), dipakai scoring produksi (`V2RecommendationService.php:211,645,710`). Tidak ada di tabel components, dan dibuang serializer saat flattening (`app/Services/Python/PythonRankRequestSerializer.php:104-123,144-160` — whitelist tanpa contact, tanpa propagasi section→komponen; komentar `:11-13` "decision B-2 deferred"). Di Python, field sudah ada opsional (`schemas/rank.py:15,46`, docstring mengakui dorman).
2. **Sumber dapat dipercaya?** Internal katalog server-side (bukan dari interaksi/`RecommendationInteraction`), tetapi **heuristik terestimasi**: diturunkan ETL dari section role/kategori/lining (`material_v2_parser.py:301-330`), provenance section dinyatakan `unverified` (`:390`), DB tanpa enum CHECK — kepercayaan bertumpu pada importer + normalizer fail-closed Laravel (`V2MaterialMatcher.php:47-58`). Klasifikasi jujur: *trusted-internal, semantically estimated* — bukan fakta terverifikasi formal, bukan metadata klien.
3. **Definisi konsisten?** Enum 4 nilai identik di tiga tempat (Python Literal, Laravel `VALID_CONTACT_LIKELIHOODS`, JSON schema V2). Granularitas berbeda: Laravel per-section, Python per-baris flattened.
4. **Null aman?** Kedua sisi tidak crash, tetapi semantics berbeda: Python absen=`None` → faktor legacy 1.0; Laravel null/invalid → `unknown` (bobot 0.5 **+ penalty −2**). DB NOT NULL membuat null hanya mungkin in-memory.
5. **Scoring sesuai?** Bobot identik (1.0/0.75/0.5/0.25; `rule_based.py:53-58` = `config/recommendation.php:60-65`), sisanya berbeda: Python max-row + tanpa penalty unknown + avoided selalu hard-exclude; Laravel sum per-komponen dirata-rata section + penalty unknown −2 + avoided `unlikely_direct` soft −10. Detail golden G1–G5 di `PYTHON_LARAVEL_PARITY_REPORT.md`.
6. **Backward-compatible?** Secara skema ya (field opsional sudah terpasang di Python; penambahan Laravel bersifat aditif tanpa migrasi). Syarat urutan: Python deploy dulu (sudah terpenuhi — receiver lama dengan `extra="forbid"` akan menolak field baru). Secara skor **tidak netral**: setelah aktif, skor preferred berubah (mis. unlikely 1.0→0.575 pada kandidat 100%). Aktivasi tanpa golden case kontak = risiko senyap.

## Rekomendasi teknis (untuk diputuskan pemilik)

**Koleksi yang direkomendasikan — field, bukan struktur `sections[]` baru:**

| Aspek | Usulan |
|---|---|
| Field/tipe | `MaterialInput.contact_likelihood: Literal["likely_direct","possible_direct","unlikely_direct","unknown"] \| None = None` (sudah ada persis seperti ini di Python) |
| Sumber | Broadcast nilai **section** Laravel ke setiap komponen hasil flattening di serializer — tanpa migrasi DB, tanpa field dari klien |
| Validasi | Python: Literal (tolak nilai lain, teruji). Laravel: normalizer fail-closed yang sudah ada |
| Null semantics | Absen/`None` = "pengirim belum tahu" → faktor 1.0 legacy (perilaku saat ini). **Jangan** samakan dengan `unknown` eksplisit secara diam-diam; bila paritas penalty −2 diinginkan, itu keputusan semantics terpisah |
| Scoring semantics | Tetap apa adanya di Python (max-row ×0.30). Jangan klaim paritas Laravel; dokumentasikan divergensi G3/G4 sebagai bagian dari keputusan B-2 bila Python kelak dipakai lebih luas |
| Backward compat | Additive-only; Python menerima payload lama & baru. Urutan rilis: Python (sudah) → serializer Laravel → golden case kontak → aktifkan |
| Test cases wajib sebelum aktivasi | (a) golden contract baru berisi contact (saat ini 0 dari 15 kasus golden memuat contact — `golden_contract_cases.json`); (b) harness serializer Laravel memuat contact pada fixture; (c) engine: likely=0.8 / unlikely=0.575 pada 100% (sudah teruji library); (d) payload lama tanpa field → skor identik |
| Risiko | Skor berubah senyap bila diaktifkan tanpa golden (mitigasi di atas); estimasi contact bukan verifikasi formal (labelkan sama seperti `valid_unverified`); divergensi avoided×contact (G3) kini tak terlihat karena field dorman — akan terlihat begitu aktif |

**Alternatif yang ditolak untuk sekarang:** restruktur `sections[]` penuh (desain B-2 asli). Lebih benar secara semantik (section adalah granularitas asal) tetapi perubahan kontrak besar; hanya dipilih bila pemilik memutuskan Python akan menyerap konteks section, bukan sekadar bobot contact.

**Keputusan yang diminta dari pemilik:** (1) setujui broadcast per-material aditif di atas, atau pertahankan `sections[]`, atau tunda; (2) tetapkan null semantics (legacy 1.0 vs unknown−2 Laravel). Sampai keputusan itu tercatat, F-03 tetap OPEN dan serializer/kontrak **tidak diubah**.

---

## Pembaruan sesi B-2 Resolution (2026-12-13): validasi sumber aktual, review struktur, stop gate

Pencarian persetujuan eksplisit pemilik di kedua repository sesi ini: **tidak ditemukan** (semua register: DEFERRED). Dokumen keputusan formal yang harus diisi pemilik kini ada di `B2_OWNER_APPROVAL.md`. Status B-2 yang benar: **DEFERRED** (bukan APPROVED, bukan IMPLEMENTED).

### Validasi sumber data (dibuktikan, bukan diasumsikan)

Alur lengkap: ETL `material_v2_parser.py` menurunkan nilai heuristik dari peran section/kategori/lining (`_resolve_contact_likelihood` :301-330 — `lining→possible`, `insulation→unlikely`, `primary_shell` tergantung lining/kategori, material `uncertain→unknown`) → dataset V2 per-section → importer Laravel verbatim dengan default `unknown` bila absen (`ImportV2CatalogCommand.php:237`, kolom `VARCHAR(32) NOT NULL`) → normalisasi fail-closed Laravel & scoring produksi → **terputus di serializer** (`PythonRankRequestSerializer.php:104-163`, whitelist tanpa contact) → Python `MaterialInput.contact_likelihood` opsional (`schemas/rank.py:46`) → scoring `rule_based.py:53-58,158-164`.

Distribusi aktual pada dataset V2 di disk Laravel, dihitung sesi ini: 29.097 produk; 35.102 section (29.078 produk memiliki section; 19 tidak); `likely_direct` 18.734, `possible_direct` 9.803, `unlikely_direct` 3.943, `unknown` 2.622; **0 null eksplisit**. Nilai selalu terisi pada katalog ini, tetapi tetap heuristik terestimasi (provenance `verification_method: "unverified"`, `material_v2_parser.py:390`) — tidak pernah diperlakukan sebagai fakta terverifikasi, dan tidak tersedia untuk produk tanpa section. Pemetaan per-section→per-baris broadcast dapat dilakukan tanpa kehilangan **nilai**, tetapi kehilangan **batas section** (lihat review struktur).

Perilaku null/invalid terverifikasi aktual (dijalankan): field absen dan `null` identik → skor 0.8 tanpa reason code contact (legacy); `unknown` eksplisit → 0.65; nilai di luar enum, numerik, boolean, dan list → `ValidationError` (ditolak skema).

### Review struktur A (broadcast) vs B (`sections[]`)

| Dimensi | A. Broadcast aditif | B. `sections[]` |
|---|---|---|
| Backward compatibility | ✅ Payload lama utuh; skor identik; receiver Python saat ini sudah menerima | ❌ Breaking v1; wajib jendela dual-read & migrasi golden |
| Kesesuaian sumber data | ⚠️ Nilai utuh, granularitas hilang | ✅ Persis granularitas asal (per-section) |
| Multi-section | ❌ Terbukti: cotton100+wool100 → total 200% → `composition_invalid_ignored`, skor tetap 0.8 | ✅ Komposisi per-section tetap 100% |
| Missing data | Produk tanpa section = tanpa baris contact (aman, legacy) | Section kosong harus didefinisikan eksplisit di skema baru |
| Duplicate components | ⚠️ Duplikat antar-section tak terbedakan asalnya; skor ditentukan share relatif | ✅ Asal section setiap komponen tetap tercatat |
| Composition scoring | Relatif terhadap total flattened (semantik Python saat ini) | Dapat didefinisikan per-section — **keputusan scoring baru**, bukan otomatis warisan Laravel |
| Explainability | Reason codes flattened saja | Evidence per-section sejajar Laravel |
| Kompleksitas serializer/validator | Kecil (satu penyalinan di serializer) | Besar (schema+validator+engine+golden kedua sisi) |

**Rekomendasi struktur:** A sebagai interim yang disengaja bila tujuan aktivasi adalah pembobotan contact Python tanpa membuka kontrak v1 — dengan kerugian multi-section dicatat sebagai batasan diterima. B hanya bila pemilik memutuskan ada konsumen Python section-faithful; B tanpa konsumen itu membayar biaya breaking-contract tanpa manfaat produksi (ranking produksi Laravel sudah section-faithful). Alasan lengkap + rencana per kombinasi: `B2_OWNER_APPROVAL.md`.

### Null semantics — rekomendasi & alasan

**Rekomendasi: A — absen/`null` tetap legacy neutral 1.0; `unknown` eksplisit tetap bobot 0.5.** Alasan: (1) informasi — "tidak dikirim" dan "estimasi = unknown" adalah dua fakta berbeda (2.622 section memang berestimasi unknown; menyamakannya dengan absen menghapus sinyal itu); (2) reversibilitas — dengan A aktivasi hanya mengubah skor payload ber-contact, sedangkan B mengubah skor semua payload lama secara senyap; (3) kejujuran paritas — treatment Laravel untuk unknown mencakup penalty −2 terpisah yang tidak ada di Python, jadi B1/B2 pun bukan paritas penuh tanpa keputusan tambahan. Rumusan opsi B pada task ("unknown tanpa contact boost") ambigu antara bobot 0.5 dan boost nol — pemilik wajib merumuskan eksplisit bila memilihnya (`B2_OWNER_APPROVAL.md` Keputusan 2).

### Test karakterisasi yang disiapkan sesi ini

`tests/test_b2_contact_contract.py` (21 test) mengunci semantics hari ini: nilai valid (0.8/0.725/0.575/0.65), null≡absen, payload lama tetap valid, out-of-range & non-numerik ditolak, multi-material memakai max, duplikat memakai share relatif, komposisi tidak lengkap, flattening multi-section (`composition_invalid_ignored`), reason codes, determinisme, dan kompatibilitas kontrak dengan serializer Laravel aktual (output hari ini valid di Python dan terbukti belum memuat contact — dorman). Hasil: no-env 20 passed/1 skipped; live (`SKINFIT_LARAVEL_REPO`) 21 passed. Test karakterisasi ini sengaja mengunci perilaku lama; assertion dorman di dalamnya harus diganti secara sadar saat implementasi yang disetujui pemilik mendarat.


### Pembaruan pasca-implementasi (2026-12-13, sesi B-2 Implementation)

Pemilik menyetujui kombinasi **A + null-A**. Broadcast per-material telah diimplementasikan di serializer Laravel harness-scope (section server-side → komponen; material sama antar-section memakai maksimum; absent/null/invalid tidak mengirim field; `unknown` eksplisit dipertahankan), tanpa perubahan schema/engine Python dan tanpa perubahan production ranking Laravel. Status terpisah (APPROVED / IMPLEMENTED / TESTED / INTEGRATED eksperimental / bukan PRODUCTION), tabel 15 golden scenarios dengan skor aktual, limitations eksplisit (termasuk G3/G4 yang tetap berlaku), dan angka pengujian ada di `B2_IMPLEMENTATION_REPORT.md`. F-03 ditutup pada cakupan eksperimental ini.
