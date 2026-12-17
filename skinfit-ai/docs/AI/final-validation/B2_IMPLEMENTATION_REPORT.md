# B-2 Implementation Report — Additive Per-Material Broadcast (A + null-A)

Tanggal implementasi: 2026-12-13 · Keputusan pemilik: **APPROVED** (A broadcast, null-A legacy 1.0, heuristik hanya untuk ranking eksperimental/Python, production Laravel tidak berubah).

## Status dibedakan secara eksplisit

| Status | Makna | Nilai sesi ini |
|---|---|---|
| **APPROVED** | Keputusan pemilik diberikan | ✅ Ya — kombinasi A + null-A, 4 keputusan tertulis (lihat `B2_OWNER_APPROVAL.md`) |
| **IMPLEMENTED** | Kode diubah sesuai keputusan | ✅ Ya — broadcast di `PythonRankRequestSerializer` (Laravel); schema/engine Python tidak diubah karena sudah mendukung field opsional |
| **TESTED** | Pengujian benar-benar dijalankan | ✅ Ya — angka aktual di §Pengujian |
| **INTEGRATED** | Jalur eksperimental benar-benar meneruskan field | ✅ Ya, terbatas jalur eksperimental — serializer harness-scope meneruskan contact section server-side → Python menerima & men-score (terbukti live end-to-end). Tidak ada pemanggil production |
| **PRODUCTION** | Diklaim sebagai jalur production | ❌ **Tidak boleh diklaim** — integrasi ini sengaja bukan production; ranking produksi Laravel tidak berubah |

## Perubahan kode

**Laravel — `app/Services/Python/PythonRankRequestSerializer.php`** (file harness-scope yang sama, tanpa perubahan struktur request lain):
- Contact section server-side dinormalisasi ke enum kontrak (`likely_direct|possible_direct|unknown|unlikely_direct`); absent/`null`/invalid → field **tidak dikirim** (null-A legacy); `unknown` eksplisit dipertahankan apa adanya.
- Nilai contact section di-broadcast ke setiap komponen section tersebut sebagai field material opsional `contact_likelihood`.
- Material yang sama pada beberapa section: setiap barisnya membawa nilai **maksimum** (berdasarkan bobot kontrak likely 1.0 > possible 0.75 > unknown 0.5 > unlikely 0.25) di antara section-section kemunculannya. Baris tidak pernah digabung/dihapus dan persentase tidak diubah.
- Jalur `materials` langsung (tanpa sections) juga menyalin nilai komponen yang valid dari array server-side yang sama.
- Tidak ada nilai yang diambil dari metadata klien; verification/eligibility/provenance tetap tidak pernah tersalin (whitelist).
- Pemanggil production: **tidak ada** (terverifikasi grep sesi ini) — satu-satunya pemanggil adalah test harness Laravel dan harness Python. Karena itu broadcast ini secara konstruksi terbatas pada jalur eksperimental.

**Python — tidak ada perubahan `src/`:** `MaterialInput.contact_likelihood` opsional dan scoring contact sudah terimplementasi sejak Stage 7 dengan semantics null-A persis seperti yang disetujui. Perubahan Python hanya pada test.

**Test baru:** `tests/Unit/PythonRankSerializerContactTest.php` (Laravel, 7 test); skenario golden diperluas di `tests/test_b2_contact_contract.py` (Python).

## Golden scenarios (nilai diverifikasi dengan menjalankan scoring aktual)

| # | Skenario | Hasil aktual |
|---|---|---|
| 1 | Single `likely_direct` (100% cotton, preferred) | 0.8 + `contact_weighted_match` |
| 2 | Single `possible_direct` | 0.725 |
| 3 | Single `unlikely_direct` | 0.575 |
| 4 | Contact tidak dikirim | 0.8 legacy, tanpa reason code contact |
| 5 | Contact `null` | Identik dengan tidak dikirim (0.8) |
| 6 | Contact `unknown` eksplisit | 0.65 (dipertahankan, tidak menjadi null) |
| 7 | Material sama di beberapa section (unlikely+likely) | Kedua baris membawa maksimum `likely_direct`; komposisi tetap 50+50 |
| 8 | Contact berbeda antar-section (cotton likely / wool possible) | Masing-masing baris mempertahankan contact section-nya |
| 9 | Multi-material komposisi lengkap (cotton 60 + polyester 40, likely) | 0.68 + `composition_weighted_match` |
| 10 | Multi-section ter-flatten (100+100) | 0.8 + `composition_invalid_ignored` |
| 11 | Duplicate component (cotton 50×2) | 0.8 (share relatif current semantics) |
| 12 | Invalid contact (`direct-ish`, numerik, boolean, list) | Ditolak `ValidationError` di Python; di serializer nilai invalid server-side dihilangkan (field tidak dikirim) |
| 13 | Payload lama tanpa field | Tetap valid, skor identik baseline (termasuk 15 golden contract lama) |
| 14 | Jalur production tidak mengirim ke ranking production | ✅ Terisolasi: `app/Services/Recommendation/` tidak mereferensikan serializer sama sekali (test guard live); suite production Laravel hijau tanpa perubahan |
| 15 | Jalur eksperimental meneruskan contact | ✅ Live end-to-end: serializer Laravel (section likely) → payload Python → skor 0.8 + `contact_weighted_match` |

Fixture `golden_contract_cases.json` bersama **tidak diubah** (suite lama mengunci tepat 15 kasus); skenario B-2 hidup sebagai golden suite khusus di `tests/test_b2_contact_contract.py` + test serializer Laravel baru.

## Limitations (eksplisit, sesuai keputusan)

1. Multi-section yang di-flatten dapat menghasilkan total komposisi di atas 100% (contoh terbukti: 100+100).
2. Composition factor dapat diabaikan ketika komposisi tidak valid (`composition_invalid_ignored`); faktor contact tetap diterapkan.
3. Contact multi-baris menggunakan nilai maksimum antar-baris matched — **bukan** rata-rata section seperti Laravel production.
4. Duplicate components antar-section tidak mempertahankan asal section setelah harmonisasi maksimum.
5. Heuristic contact likelihood adalah **estimasi internal**, bukan fakta terverifikasi; tidak boleh ditampilkan sebagai bukti verifikasi atau klaim dermatologi.
6. Skor eksperimental Python **bukan** production score; skala dan formula berbeda dari Laravel.
7. Divergensi **G3** (avoided `unlikely_direct`: Python exclude total vs Laravel soft −10) dan **G4** (komponen `uncertain_review`: Python retain vs Laravel hard-exclude) **tetap berlaku** — aktivasi wire tidak mengubah semantics scoring mana pun.
8. **Belum ada klaim parity** antara Python dan Laravel; nilai bobot contact sama, agregasi dan semantics sisanya berbeda (detail: `PYTHON_LARAVEL_PARITY_REPORT.md`).
9. Payload dengan section tanpa contact (atau produk tanpa section) tetap tanpa field → skor legacy; ini disengaja (null-A), bukan celah.

## Pengujian aktual

| Suite | Hasil |
|---|---|
| Laravel `PythonRankSerializerContactTest` (baru) | 7 passed, 17 assertions |
| Laravel targeted gabungan (contact + harness kontrak + V2 matching + pilot + profile inference client/orchestration) | **64 passed, 970 assertions** |
| Laravel `PythonContractHarnessTest` lama (regresi payload lama) | 11 passed — tidak berubah |
| Pint (serializer + test baru) | passed sesudah format-style fix (kosmetik saja) |
| Python `test_b2_contact_contract.py` no-env / live | 22 passed, 2 skipped / **24 passed** |
| Python full no-env | **481 passed, 18 skipped** |
| Python full live (`SKINFIT_LARAVEL_REPO`) | **497 passed, 2 skipped** (jsonschema absen + F-07 drift — sama seperti sebelum B-2) |
| mypy strict `src` / Ruff file berubah | Success 62 file / all checks passed |
| `git diff --check` kedua repo | exit 0 |

Tidak ada test yang diklaim lulus tanpa dijalankan. Suite Laravel penuh di luar filter targeted di atas tidak dijalankan sesi ini.

## Audit akhir (Phase 7)

- Production ranking Laravel **tidak berubah**: tidak ada file di `app/Services/Recommendation/` yang disentuh sesi ini (status working tree identik baseline; satu-satunya perubahan sesi di Laravel adalah `app/Services/Python/PythonRankRequestSerializer.php` + satu file test baru).
- Eligibility gate tetap fail-closed dan `valid_unverified` tidak dianggap verified: tidak disentuh; suite V2Matching hijau.
- Contact tidak menjadi bukti verifikasi: serializer tetap whitelist — tidak ada key verification/eligibility/provenance yang lolos (teruji).
- Data contact berasal dari section server-side dataset (divalidasi sesi B-2 sebelumnya: 35.102 section, 0 null pada dataset).
- Jalur Python eksperimental menerima field sesuai keputusan; payload lama mempertahankan skor (15 golden lama hijau).
- **Rollback:** hentikan broadcast dengan mengembalikan `flattenMaterials` serializer ke perilaku tanpa contact (payload lama tetap valid di Python), atau cukup hilangkan `contact_likelihood` dari section sumber — tidak ada data/migrasi yang perlu ditarik kembali. Tidak ada commit yang dibuat sesi ini.

## Penutup

B-2 kini berstatus: **APPROVED + IMPLEMENTED + TESTED + INTEGRATED (jalur eksperimental) — bukan PRODUCTION.** F-03 dapat ditutup pada cakupan eksperimental ini; divergensi semantics G3/G4 dan batas multi-section tetap terbuka sebagai limitations terdokumentasi, bukan blocker tersembunyi.
