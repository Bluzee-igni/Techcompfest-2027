# SkinFit AI — AI User Profile Contract Design

Desain profil AI hasil inferensi. Tahap ini **desain saja**: tidak ada migrasi, tidak ada perubahan kontrak HTTP produksi, tidak ada ekspor data nyata. Keputusan yang belum disetujui pemilik proyek ditandai **PROPOSED/OPEN**.

## 1. Executive Summary

Laravel hari ini sudah memiliki profil eksplisit (`ComfortProfile`), bobot adaptif ternormalisasi (`UserAdaptiveWeight`), riwayat interaksi & feedback, serta mesin ranking internalnya. Python memiliki taxonomy, ekstraksi fitur material, ranking produk, dan (sebagai library yang belum terhubung HTTP) agregasi kontekstual + inferensi preferensi.

Profil AI yang diusulkan **bukan** tabel profil pengguna kedua. Ia adalah lapisan inferensi terpisah yang dimiliki Laravel:

- **Explicit preferences** tetap satu-satunya sumber kebenaran preferensi sadar; inferensi tidak pernah menimpanya.
- **Inferred preferences** adalah snapshot ter-version dari bukti interaksi (nilai, confidence, jumlah bukti, sumber, waktu, versi algoritme, status validitas) yang dihitung Python dari **agregat yang dikirim Laravel**, divalidasi Laravel, lalu disimpan Laravel.
- **Contextual preferences** adalah bucket inferred yang terikat konteks (cuaca/agenda) dan tidak pernah digeneralisasi menjadi permanen tanpa bukti lintas-kontek yang cukup.
- Python tetap stateless: tidak menyimpan profil, tidak menerima identitas asli, tidak menulis database. Kegagalan inferensi tidak mengubah profil tersimpan.

Status dokumen: **COMPLETE WITH LIMITATIONS** — desain lengkap di atas implementasi aktual; keputusan terbuka di §12.

## 2. Existing Architecture Audit

Matriks field (status dari source aktual, bukan dokumentasi lama):

| Field | Lokasi saat ini | Sumber data | Pemilik | Status | Kebutuhan perubahan |
|---|---|---|---|---|---|
| `preferred_materials` / `avoided_materials` | `ComfortProfile` (json) | Input pengguna, dinormalisasi PHP saat simpan | Laravel | Implemented | Tak ada (dipakai apa adanya, B-1) |
| `trigger_preferences` (skin sensitivities) | `ComfortProfile` | Pilihan pengguna | Laravel | Implemented | Tak ada di kontrak Python (tetap Laravel) |
| `fit_preferences`, `avoided_fits`, `breathability_preference` | `ComfortProfile` | Pilihan pengguna | Laravel | Implemented | Tak ada (sinyal lunak Laravel) |
| `preferred_colors` | `ComfortProfile` | Pilihan pengguna | Laravel | Implemented | Tak ada |
| `max_price`, `strict_price_filter`, `strict_exclude_all_layers`, `notes` | `ComfortProfile` | Pilihan pengguna | Laravel | Implemented | Tak ada |
| Bobot adaptif material/warna/pola/fit/outfit-type | `UserAdaptiveWeight` | Diturunkan interaksi oleh service Laravel (delta per event, clamp ±3) | Laravel | Implemented | Sumber agregat masa depan untuk bucket Python (§6) — belum diekspor |
| Interaksi (selected/replaced/rejected/liked/disliked) | `RecommendationInteraction` (+snapshot server) | Aksi pengguna terautentikasi | Laravel | Implemented (+idempotency `event_id`) | Tak ada perubahan pencatatan |
| Feedback pasca-pakai | `Feedback{comfortable,uncomfortable,not_worn,reason_tags}` | Penilaian eksplisit pasca-pakai | Laravel | Implemented (terpisah dari bobot adaptif) | Pemetaan ke sinyal adaptif = keputusan terbuka D-4 |
| Weather snapshot | `WeatherSnapshot` (BMKG) | Provider cuaca | Laravel | Implemented | Tidak dikirim sebagai profil; hanya konteks request bila dibutuhkan kelak |
| Taxonomy & normalisasi (PHP mirror) | `config/material_aliases.php` + mappings (bdk. Python registry terverifikasi) | Taxonomy beku checksummed | Bersama (beku) | Implemented | Pin versi (B-3) |
| Material features & ranking produk | Python `features/`, `ranking/rule_based.py` | Kandidat inline Laravel | Python (inferensi) | Implemented | Tak ada untuk desain ini |
| Contextual aggregation/inference | Python `features/contextual_aggregation.py`, `ranking/preference_inference.py` (library) | Record interaksi yang **belum** mengalir | Python (hitung) | Implemented sebagai library, **belum** terhubung HTTP | Kontrak bucket (D-1) |
| AI profile tersimpan (inferred) | — | — | Laravel (usulan) | **Belum ada** | Desain §6/§8 |
| Python menerima profil pengguna | `PreferenceInput` (materials saja) | Laravel per request ranking | Python (sementara) | Implemented terbatas | Bucket adaptif = perubahan kontrak (D-1) |

## 3. Explicit Preferences

Definisi: nilai yang **secara sadar** ditetapkan/diubah pengguna dan tersimpan di `ComfortProfile`. Mencakup preferred/avoided materials, preferred colors, fit preferences & avoided fits, breathability, skin triggers (+catatan bebas), batas harga & strict flags.

Aturan:

- Explicit adalah otoritas tertinggi di antara preferensi: inferred tidak pernah menimpanya (bucket negatif atas term yang disukai eksplisit dibuang; bucket positif atas term yang dihindari eksplisit dibuang — dicerminkan `apply_explicit_precedence` di Python dan override yang sudah ada di Laravel).
- Explicit avoided materials beroperasi sebagai **hard constraint** bersama eligibility (bukan sekadar sinyal lunak).
- Mengubah explicit tidak menghapus inferred secara otomatis; inferred yang bertentangan menjadi non-valid begitu strategi validitas diterapkan (§7), bukan dihapus diam-diam.

## 4. Inferred Preferences

Setiap entri inferred adalah snapshot bukti, bukan perasaan permanen. Bentuk yang diusulkan (satu baris per atribut per konteks per versi inferensi — lihat §6 storage):

| Atribut | Makna |
|---|---|
| `attribute_type` / `attribute_value` | Atribut yang dinilai (material pertama; warna/fit menyusul bila kontrak mengizinkan) |
| `direction` | `positive` / `negative` (bukan skor bintang, bukan probabilitas) |
| `confidence` | Tier bukti kategoris (`strong` bila lolos gerbang §7), bukan probabilitas terkalibrasi |
| `evidence` | Jumlah observasi pendukung: `positive_count`, `negative_count`, `consecutive_negative_count`, total rasio |
| `source` | Selalu `interaction-derived` pada tahap ini (feedback pasca-pakai tidak dicampur tanpa keputusan D-4) |
| `updated_at` / `last_evidence_at` | Waktu inferensi & bukti terakhir (server Laravel) |
| `algorithm_version` | Versi inferensi penghasil (`preference-inference-1` usulan awal) |
| `status` | `valid` / `stale` / `suppressed_by_explicit` / `superseded` |

Aturan keras: **tidak ada entri inferred bila bukti tidak cukup** (gerbang §7). Satu interaksi nyaris tak pernah menghasilkan entri lintas-batas; di dalam Laravel bobot adaptifnya tetap berjalan seperti hari ini (domain terpisah, §8).

## 5. Contextual Preferences

Entri terikat konteks membawa `weather_bucket` dan/atau `activity_bucket` (hasil agregasi §8 kontrak). Prinsip:

- Bucket kontekstual disimpan dan dipakai **hanya** dalam konteks yang sama; tidak pernah dipromosikan menjadi preferensi umum.
- Promosi ke general hanya melalui rollup general yang dihitung dari bukti yang sama (bukan penambahan representasi) dan dengan gerbang bukti yang sama.
- Konteks yang hilang/`unknown` tetap bucket sendiri — tidak pernah digabung diam-diam ke `mild`/default.

## 6. Profile Schema Proposal

### 6.1 Perbandingan penyimpanan (Laravel)

| Opsi | Kelebihan | Kekurangan | Penilaian |
|---|---|---|---|
| Kolom JSON pada `comfort_profiles` | Migrasi kecil; satu join | Mencampur explicit (ditulis pengguna) dengan inferred (ditulis sistem); validasi & audit perubahan per entri lemah; risiko tertimpa saat profil diedit | Ditolak: melanggar pemisahan §3 |
| **Tabel profil AI terpisah 1-1 (`ai_user_profiles`) + baris inferred ternormalisasi + log revisi** | Pemisahan kepemilikan jelas; perbaris dapat diaudit/di-query (material X di konteks Y); reset selektif mudah; explicit tak tersentuh | Lebih banyak tabel & migrasi (tahap implementasi kelak) | **Direkomendasikan** |
| EAV generik (`profile_attributes` key-value) | Fleksibel | Query, constraint, dan schema-evolution buruk untuk data berstruktur seperti ini | Ditolak |
| Hanya JSON blob pada tabel profil AI | Sederhana | Query per material/konteks & validasi per entri sulit; ledger revisi tercampur | Ditolak sebagai satu-satunya bentuk |

### 6.2 Struktur yang diusulkan (belum dimigrasi)

```text
ai_user_profiles                      (1 baris per user, user_id unik FK users)
  schema_version          int         // versi kontrak profil ini (mulai 1)
  inference_algorithm_version string  // mis. preference-inference-1
  last_inference_at         timestamp nullable
  created_at / updated_at   timestamps

ai_inferred_preferences               (satu baris per atribut x nilai x konteks)
  ai_user_profile_id        FK
  attribute_type            string    // material (warna/fit kelak)
  attribute_value           string
  weather_bucket            string    // hot|cold|mild|unknown|any (rollup)
  activity_bucket           string    // any pada tahap awal
  context_scope             string    // contextual|general
  direction                 string    // positive|negative
  confidence_tier           string    // strong (satu-satunya yang disimpan)
  positive_count            int
  negative_count            int
  consecutive_negative_count int
  positive_ratio            float
  negative_ratio            float
  last_evidence_at          timestamp nullable
  source                    string    // interaction-derived
  status                    string    // valid|stale|suppressed_by_explicit|superseded
  algorithm_version         string
  timestamps

ai_profile_revisions                  (log append-only, tanpa data pribadi mentah)
  ai_user_profile_id        FK
  action                    string    // upsert_batch|reset|explicit_change_suppression|expire
  summary                   json      // counts & versi saja — bukan payload preferensi mentah
  created_at                timestamp
```

Yang **tidak** disimpan di lapisan ini: explicit preferences (tetap di `ComfortProfile`), riwayat interaksi mentah (tetap di tabelnya), fingerprint outfit, teks bebas, dan identitas di luar `user_id` FK. Yang **dihitung ulang** (bukan disimpan): agregasi dari interactions (oleh penghitung Laravel saat inferensi diminta), bucket konteks cuaca dari snapshot. Yang **sementara** (tidak persisten): skor request ranking Python. Yang **tidak perlu disimpan**: skor mentah/float bobot internal, deretan waktu mentah, payload sumber yang sudah diagregasi.

### 6.3 Versioning & penghapusan

- `schema_version` per baris profil; perubahan bentuk menaikkan versi dan migrasi data lama secara eksplisit.
- Reset profil AI = hapus baris inferred milik user + catat revisi `reset` (tanpa isi) — explicit profile utuh (meniru semantik reset bobot adaptif yang sudah ada).
- Penghapusan pengguna: cascade FK menghapus profil AI + revisinya (perilaku `CascadeOnDelete` mengikuti pola tabel profil lain).

## 7. Update and Decay Rules

Urutan gerbang bukti per sel (baris oleh baris; angka tetap PROPOSED sampai dikalibrasi — lihat D-2):

1. **Conflicting?** `pos ≥ 3 ∧ neg ≥ 3` → sel tidak menghasilkan bucket apa pun.
2. **Recency?** Bukti terakhir di luar jendela segar PROPOSED (90 hari sebagai titik awal kalibrasi) → `stale`, tidak menyeberang.
3. **Minimum evidence?** `total < 5` → insufficient, tidak menyeberang. Streak negatif adalah subset `negative_count` dan **tidak** dapat melewati langkah ini.
4. **Dominasi:** rasio arah ≥ `0.8` (PROPOSED) → bucket `positive`/`negative`; selain itu netral.

Peristiwa pemicu & aturan:

| Peristiwa | Aturan |
|---|---|
| Explicit diubah pengguna | Tetap; inferred yang bertentangan ditandai `suppressed_by_explicit` pada inferensi berikutnya (tidak dihapus oleh jalur edit itu sendiri) |
| Like/dislike, select/reject baru | Masuk hitungan Laravel; bucket dihitung ulang hanya saat inferensi dijalankan (batch per-request), bukan menyentuh profil pada setiap event |
| `replaced` | Tetap `unknown` — tidak mengubah counts mana pun |
| Feedback pasca-pakai baru | **Tidak** masuk hitungan sampai D-4 diputuskan |
| Bukti bertentangan | Sel menjadi conflicting → bucket dicabut pada inferensi berikutnya (`superseded`) |
| Confidence rendah | Sel tidak pernah ditulis (bukan ditulis lalu disembunyikan) |
| Kedaluwarsa | Bucket yang melewati jendela segar menjadi `stale` saat inferensi berikutnya; tidak dipakai ranking |
| Reset oleh pengguna | Semua baris inferred milik user dihapus; revisi `reset` dicatat; explicit tetap |

Tidak satu pun aturan ini mengubah bobot adaptif internal Laravel yang sudah berjalan; gerbang ini mengatur **representasi yang menyeberang dan tersimpan**, bukan perilaku internalnya.

## 8. Laravel Storage Design

Keputusan §6.2: tabel profil AI terpisah 1-1 (`ai_user_profiles`) untuk metadata, tabel ternormalisasi `ai_inferred_preferences` untuk entri, dan `ai_profile_revisions` append-only. Alasan ringkas: explicit dan inferred ditulis oleh aktor berbeda (pengguna vs sistem) dengan audit berbeda; JSON blob tunggal mengaburkan batas itu dan mempersulit query per-material/konteks yang menjadi inti inferensi.

- **Persisten:** metadata profil, baris inferred (dengan versions/counts), revisi ringkas.
- **Dihitung ulang:** agregasi counts dari interactions (sumber kebenaran tetap tabel interaksi), bucket cuaca dari snapshot.
- **Sementara:** payload request/response Python, skor per-id.
- **Tidak disimpan:** identitas asli di luar FK, riwayat mentah di lapisan AI, payload sumber agregasi setelah inferensi selesai.
- Migrasi, indeks (`(ai_user_profile_id, attribute_type, attribute_value, weather_bucket)` unik), dan cascade adalah pekerjaan tahap implementasi terpisah — **tidak dibuat pada tahap desain ini**.

## 9. Laravel–Python Contract

Endpoint inferensi profil adalah **usulan kontrak baru** (belum ada di produksi; tidak mengubah `/api/v1/rank` yang ada). Prinsip: Laravel mengirim agregat minimum yang sudah tervalidasi; Python mengembalikan bucket; Laravel memvalidasi lalu menyimpan. Python tidak menerima user_id asli — `user_ref` adalah pseudonim per-request yang dapat diteruskan untuk korelasi (bukan kunci penyimpanan):

Request (`POST /api/v1/profile/infer`, PROPOSED):

```json
{
  "contract_version": "inference-1",
  "request_id": "req-profile-001",
  "user_ref": "u_pseudonym_for_this_request",
  "expected_taxonomy_version": "1.0.0",
  "explicit": {"preferred_materials": ["cotton"], "avoided_materials": ["wool"]},
  "evidence": [
    {"attribute_type": "material", "attribute_value": "cotton", "weather_bucket": "hot", "activity_bucket": "any",
     "positive_count": 8, "negative_count": 1, "consecutive_negative_count": 0, "last_evidence_at": "2026-12-10T09:00:00+07:00"},
    {"attribute_type": "material", "attribute_value": "wool", "weather_bucket": "hot", "activity_bucket": "any",
     "positive_count": 1, "negative_count": 6, "consecutive_negative_count": 4, "last_evidence_at": "2026-12-09T09:00:00+07:00"}
  ]
}
```

Response (PROPOSED):

```json
{
  "contract_version": "inference-1",
  "request_id": "req-profile-001",
  "user_ref": "u_pseudonym_for_this_request",
  "algorithm_version": "preference-inference-1",
  "taxonomy_version": "1.0.0",
  "inferred": [
    {"attribute_type": "material", "attribute_value": "cotton", "weather_bucket": "hot", "activity_bucket": "any",
     "direction": "positive", "confidence_tier": "strong", "positive_count": 8, "negative_count": 1,
     "positive_ratio": 0.888, "negative_ratio": 0.111, "consecutive_negative_count": 0}
  ]
}
```

Field yang hanya usulan (belum kontrak): seluruh endpoint inferensi, bentuk `evidence[]`, dan nama versi algoritme. Yang sudah final: validasi subset/versi/error mengikuti kontrak Stage 4.2.5 (`401/409/413/422/503` + bentuk `ErrorResponse`). Kegagalan inferensi (timeout/5xx/409) berarti profil tersimpan **tidak berubah sama sekali** (transaksi simpan hanya dimulai dari respons tervalidasi penuh).

Model kontrak tervalidasi (library, belum endpoint HTTP) dibekukan pada `INFERENCE_CONTRACT_AND_THRESHOLD_DESIGN.md`: request membawa agregat counts per bucket konteks (tanpa rasio — dihitung Python), `user_ref` pseudonim wajib, `contract_version="inference-1"`; respons mengembalikan hanya bucket `strong`.

## 10. Privacy and Data Lifecycle

- Pseudonim tetap **data personal** bila dapat dikaitkan dengan seseorang (HMAC dengan secret sesi dataset tetap linkable dalam datasetnya) — perlakukan setara data sumber: akses terbatas, tanpa logging payload, tanpa penyimpanan oleh Python.
- **Retensi stale snapshot (OPEN):** bucket inferred menjadi `stale` melewati jendela segar (titik awal 90 hari pada §7 — tetap PROPOSED sebagai ambang bukti); berapa lama baris `stale` disimpan sebelum arsip/penghapusan adalah keputusan pemilik (D-3b). **Presisi timestamp dataset eksperimen (DECIDED):** timestamp sumber Laravel tidak diubah; dataset eksperimen dibulatkan ke jam setelah seleksi dan sebelum serialisasi; laporan agregat berpresisi hari. Pembulatan adalah transformasi ekspor, bukan perubahan data sumber.
- **Hapus/reset:** cascade mengikuti pengguna; reset adaptif yang ada hari ini (hapus bobot) adalah preseden — reset profil AI menghapus baris inferred tanpa menyentuh explicit maupun riwayat interaksi.
- **Otorisasi:** profil AI hanya terbaca melalui pemilik akun (pola endpoint profil yang ada); tidak ada jalur antar-pengguna.
- **Audit:** tabel revisi menyimpan tindakan & ringkasan hitungan saja (bukan payload preferensi), sehingga perubahan dapat dijelaskan tanpa membuka riwayat mentah.
- **Pemisahan dataset eksperimen:** timestamp dalam dataset eksperimen **dibulatkan ke jam** setelah seleksi dan sebelum serialisasi; laporan agregat berpresisi hari. Dampak urutan: event dalam jam yang sama kehilangan urutan asalnya, sehingga agregasi/pengurutan deterministik memakai kunci sekunder (`event_id` pseudonim) dan streak per-jam harus ditafsirkan setara-waktu, bukan berurutan ketat. (Keputusan sementara ini dicatat di sini; penerapan pada pipeline ekstraksi adalah pekerjaan tahap implementasi, bukan perubahan ekstraktor pada tahap desain ini.)
- **Audit pembaruan:** setiap batch upsert tercatat sebagai satu revisi (`algorithm_version` + jumlah baris dirubah), memungkinkan rollback konseptual ke batch sebelumnya bila inferensi terbukti keliru.

## 11. Failure Handling

| Kegagalan | Perilaku terikat |
|---|---|
| Python timeout / tak tersedia | Profil tersimpan tidak berubah; request rekomendasi berjalan tanpa bucket baru (perilaku hari ini) |
| `409` taxonomy mismatch | Batch inferensi dibuang; log expected/actual; alert operasional (pola B-3) |
| Respons sebagian/invalid (ID tak dikenal, skor tak valid) | Seluruh batch ditolak (transaksi simpan tidak dimulai) |
| Inferensi menghasilkan bucket yang bertentangan dengan explicit baru | Bucket ditandai `suppressed_by_explicit`, tidak dipakai ranking |
| Inferensi menghasilkan nol bucket | Profil metadata tetap diperbarui (`last_inference_at`, versi) tanpa baris baru — bukan error |
| Reset bersamaan dengan inferensi | Transaksi simpan berurutan; hasil akhir adalah milik transaksi yang berkomit terakhir, revisi mencatat urutannya |

## 12. Open Decisions

| ID | Keputusan | Dibutuhkan untuk |
|---|---|---|
| D-1 | Bentuk kontrak bucket adaptif (`evidence[]` → `inferred[]`) dan penempatannya sebagai endpoint terpisah vs field `PreferenceInput` — model library sudah dibekukan di `INFERENCE_CONTRACT_AND_THRESHOLD_DESIGN.md`; keputusan endpoint/penempatan tetap terbuka | Integrasi HTTP apa pun yang membawa inferensi |
| D-2 | Angka ambang final: minimum evidence, conflict minimum, dominance ratio, jendela recency (titik awal PROPOSED saat ini: 5 / 3 / 0.8 / 90 hari) | Kalibrasi dengan data interaksi nyata |
| D-3a | Presisi timestamp dataset eksperimen: sumber tak diubah, pembulatan ke jam pasca-seleksi, agregat presisi hari | **DECIDED** (diterapkan saat ekstraksi kelak) |
| D-3b | Masa retensi snapshot `stale` sebelum arsip/penghapusan | **OPEN** — menunggu keputusan pemilik |
| D-4 | Apakah feedback pasca-pakai (`comfortable/uncomfortable/not_worn`) boleh menjadi bukti adaptif dan bagaimana pemetaannya | Definisi sinyal |
| D-5 | Sakelar opt-out persisten & koreksi per-atribut di backend | Kontrol pengguna penuh |
| D-6 | Apakah `replaced` pernah diekspansi menjadi dua event (hanya bila bukti eksplisit tersedia di sumber) | Semantik dataset masa depan |
| D-7 | Versi skema profil AI (`schema_version` awal) dan kebijakan migrasi antar-versi | Implementasi storage |

## 13. Implementation Roadmap

1. **Putuskan D-1/D-2** (kontrak bucket + ambang awal) — gerbang sebelum kode kontrak apa pun.
2. **Storage Laravel:** migrasi 3 tabel §8 + model + query load/save transaksional (tanpa mengubah explicit profile).
3. **Endpoint inferensi Python** (`POST /api/v1/profile/infer` sesuai §9) + contract tests; Laravel memvalidasi & menyimpan (§11).
4. **Konsumsi ranking:** bucket tervalidasi dipakai sebagai sinyal lunak di bawah explicit preferences (prioritas §5); hard constraints tak berubah.
5. **Kontrol pengguna:** endpoint lihat profil AI + reset + koreksi per-atribut/opt-out (D-5) sebelum bucket dipakai luas.
6. **Kalibrasi:** label manusia & evaluasi temporal untuk menetapkan angka D-2; setiap perubahan menaikkan `algorithm_version`.

## 14. Risks and Limitations

- Desain ini bergantung pada agregasi Laravel yang belum mengirim apa pun: sampai D-1 diputuskan, inferred profile hanya berada sebagai library Python + bobot adaptif internal Laravel.
- Atribusi blanket pada interaksi historis membatasi kualitas bukti material per-outfit; gerbang bukti hanya mencegah kesimpulan kuat dari bukti lemah, bukan memulihkan atribusi yang hilang.
- Pseudonim linkable dan timestamp presisi-adjacent tetap berisiko re-identifikasi pada dataset kecil — mitigasi D-3 belum diterapkan pada ekstraktor yang ada.
- Status dokumen: **COMPLETE WITH LIMITATIONS** — rancangan lengkap dan konsisten dengan implementasi aktual serta keputusan terdahulu; limitasi = D-1..D-7 terbuka dan belum ada migrasi/kontrak yang diterapkan.
