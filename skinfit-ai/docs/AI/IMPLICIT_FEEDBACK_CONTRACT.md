# SkinFit AI — Implicit Feedback Contract

Kontrak final implicit feedback untuk eksperimen recommender (sebelum integrasi
RecBole/LensKit apa pun). Sumber kebenaran implementasi:
`src/skinfit_ai/experiments/interactions.py` + `adapters.py`, terverifikasi test.

## 1. Interaction Schema

| Field | Type | Required | Nullable | Constraint | Catatan |
|---|---|---|---|---|---|
| `user_id` | string | Ya | Tidak | non-blank | Label scope **lokal** (bukan identitas akun asli). Dataset eksperimen harus memakai pseudonim/hashing dari Laravel; identitas asli tidak pernah masuk kontrak ini. |
| `item_id` | string | Ya | Tidak | non-blank, ≤255 | Namespace katalog Laravel (`product_id`) |
| `interaction_type` | string | Ya | Tidak | non-blank | Nilai mentah dipertahankan; label diturunkan (lihat §2) |
| `timestamp` | datetime | Ya | Tidak | **wajib timezone-aware** | Naive ditolak; tidak ada koersi zona diam-diam |
| `event_id` | string | Tidak | Ya | non-blank bila ada | Identitas dedupe komposit `(user_id,event_id)` |
| `rating` | float | Tidak | Ya | finite, non-bool bila ada | Data sumber dipertahankan apa adanya di record; **adapter tidak mengekspornya** (§4) |
| `session_id` | string | Tidak | Ya | — | Metadata sesi opsional; hanya untuk analisis korelasi (opt-in collapse) |

Tidak ada field PII (nama/email/user ID asli) dalam kontrak ini dan tidak boleh ditambahkan tanpa tinjauan privasi baru.

## 2. Event Semantics

Pemetaan label **biner implisit** yang dibekukan (input dinormalisasi: strip + lowercase + alias bentuk-tunggal):

| `interaction_type` (setelah normalisasi) | Label |
|---|---|
| `liked`, `like`, `selected`, `select` | `positive` |
| `disliked`, `dislike`, `rejected`, `reject` | `negative` |
| `viewed`, `view`, `skip` | `unknown` |
| `replaced` | `unknown` (default, lihat §3) |
| Nilai lain apa pun | `unknown` |

Aturan keras:

- Tidak adanya interaksi **bukan** sinyal negatif.
- `unknown` tidak pernah masuk training sample positif maupun negatif di adapter mana pun (termasuk mode `include_negative=True` RecBole/LensKit).
- Label diturunkan dari tipe saja; record berlabel `unknown` tidak diinferensikan dari konteks/riwayat.

## 3. Perlakuan `replaced`

`replaced` tetap `unknown` pada level record: pergantian item **tidak** otomatis berarti penolakan item lama. Bila di masa depan konteks produk membuktikan pengguna menolak yang lama dan memilih pengganti spesifik, kedua kejadian harus direpresentasikan sebagai **event terpisah** (masing-masing dengan `event_id` dan `timestamp` sendiri): satu `rejected`/`disliked` untuk item lama, satu `selected`/`liked` untuk item pengganti. Library ini tidak melakukan ekspansi otomatis seperti itu, dan adapter tidak pernah menghasilkan dua record dari satu `replaced`.

## 4. Transformasi Adapter

Representasi utama adalah **label biner implisit**; tidak ada rating bintang yang diekspor:

| Adapter | Baris | Rating | Unknown |
|---|---|---|---|
| RecBole (`.inter`) | `user_id:token, item_id:token, rating:float, timestamp:float` (epoch) | score label: positive `1.0`, negative `0.0` (hanya bila `include_negative=True`) | Tidak diekspor |
| LensKit (rows) | `{user, item, rating}` | Sama persis: `1.0`/`0.0` dari label | Tidak diekspor |

Nilai `rating` sumber (mis. sisa skala bintang pada data asal) **diabaikan** oleh adapter secara sengaja: transformasinya adalah `positive→1.0`, `negative→0.0`, tanpa memandang besarnya angka sumber. Transformasi ini didokumentasikan di docstring `_effective_rating` dan terkunci oleh test (`rating=5.0` pada record liked diekspor sebagai `1.0`).

## 5. Sumber Data Interaksi Nyata (audit read-only Laravel)

Tidak ada ekspor yang dilakukan pada tahap ini. Yang **tersedia** di Laravel (terverifikasi dari source):

| Sumber | Event & makna | Timestamp | Item ID | Layak untuk dataset eksperimen? |
|---|---|---|---|---|
| `recommendation_interactions` (`selected/replaced/rejected/liked/disliked`) | Aksi pengguna pada hasil rekomendasi; snapshot atribut ter-resolve server saat pencatatan; `event_id` idempotensi sejak Stage 4.2.1 | `created_at` server | `item_identifier` (namespace product_id katalog) | **Kandidat utama**, dengan mitigasi §6 |
| `feedback` (`comfortable/uncomfortable/not_worn`, `reason_tags`) | Kepuasan pasca-pakai yang dinyatakan eksplisit | `created_at` | via `outfit_id` | Sumber **terpisah** (explicit post-use); pemetaan ke positif/negatif implisit adalah keputusan baru (B-4 lama) — tidak diasumsikan di sini |
| Interaksi pilot evaluation (`PilotEvaluationController`, evaluation/respondent users) | Perilaku responden evaluasi terisolasi | — | — | **Dikecualikan**: bukan perilaku pengguna produk nyata walau tercatat di tabel yang sama |

Kesenjangan bila dataset nyata dibangun nanti: (1) metadata *exposure* (kandidat yang benar-benar ditampilkan beserta peringkatnya) tidak direkam terstruktur → koreksi bias seleksi tidak mungkin penuh; (2) `view`/`skip` sebagai kejadian UI tidak ada di `TYPES` Laravel saat ini sehingga label `unknown` dari tipe itu hanya akan terisi bila kontrak event diperluas; (3) konteks cuaca pada interaksi saat ini hanya muncul di `context_snapshot` bebas-bentuk (validasi per-kunci Stage 4.2.1), bukan kolom terstruktur.

## 6. Kebutuhan Data Interaksi Nyata & Privasi

Dataset interaksi nyata **belum tersedia** untuk eksperimen (tidak ada ekspor di kedua repo, dan tidak dibuat pada tahap ini). Jalur yang aman untuk tahap berikutnya, tanpa mengarang data:

1. Ekstrak hanya dari `recommendation_interactions` milik pengguna produk nyata (bukan pilot), dengan `user_id` dipseudonimkan/hashing ter-salt di sisi Laravel sebelum meninggalkan batas Laravel (salt & mapping tidak ikut ke repo eksperimen).
2. Sertakan hanya: pseudonim, `item_identifier`, tipe terpetakan, `event_id` ter-hash bila dipakai dedupe, timestamp (presisi dapat diturunkan ke hari bila risiko re-identifikasi dinilai), dan bucket konteks yang sudah tervalidasi — tanpa outfit_id mentah? (outfit_id boleh bila diperlukan untuk lineage dan tak mengungkap identitas; keputusan privasi terpisah).
3. Jangan sertakan: email/nama, feedback text/tag bebas, konteks bebas yang tak tervalidasi, atau riwayat lengkap per pengguna bila agregat cukup untuk pertanyaan eksperimen yang diajukan.
4. Leakage: interaksi yang dipakai membentuk profil seorang pengguna tidak boleh bocor menjadi label evaluasi pengguna yang sama pada split temporal yang salah arah waktu (protokol split Stage 4 tetap temporal global).

## 7. Keterbatasan Eksperimen

- Belum ada ground truth: tidak ada metrik kualitas yang boleh dihitung/dilaporkan dari data saat ini (selain invariant perilaku seperti coverage/constraint pada evaluasi aturan — bukan kualitas ranking).
- RecBole dan LensKit belum terpasang; adapter di atas adalah kontrak format murni Python yang teruji tanpa library tersebut.
- Fixture `tests/fixtures/experiments/synthetic_interactions.json` berlabel `metadata.synthetic=true` dan hanya untuk pengujian pipeline; tidak boleh dipakai sebagai data training atau bukti perilaku.
- Ambiguitas atribusi blanket (satu penolakan outfit memberi delta ke semua atributnya di Laravel) adalah keterbatasan sumber yang melekat pada data masa depan mana pun dari jalur itu.
