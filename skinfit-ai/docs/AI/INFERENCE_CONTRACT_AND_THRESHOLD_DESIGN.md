# Inference Contract & Evidence Threshold Design (D-1 / D-2)

Finalisasi desain kontrak inferensi preferensi Laravel→Python dan ambang bukti (D-2), termasuk simulasi sintetis terukur. Tahap ini **desain + library + simulasi**: tidak ada endpoint HTTP baru, tidak ada perubahan kontrak produksi, tidak ada training, tidak ada data nyata yang diekspor.

Status penandaan: **DECIDED** = dibekukan pada dokumen/model ini; **PROPOSED** = angka/bentuk awal menunggu kalibrasi & persetujuan; **OPEN** = keputusan pemilik proyek. Tidak ada angka PROPOSED yang berubah menjadi final di dokumen ini.

## 1. Executive Summary

Hierarki keputusan yang dibekukan di sini memisahkan tiga hal yang sebelumnya tercampur: (1) **bentuk agregat** yang menyeberang (counts, bukan rasio, bukan riwayat), (2) **kapan bukti cukup** untuk menjadi bucket (urutan gerbang conflicting→recency→minimum→dominasi), dan (3) **kapan bucket berhenti berlaku** (stale/suppressed/superseded sebagai status eksplisit, bukan penghapusan diam-diam).

Simulasi pada 12 bucket sintetis tetap (48 kombinasi parameter) menunjukkan jumlah bucket `strong` bervariasi **2–8** hanya dari perubahan ambang — bukti langsung bahwa angka mana pun (termasuk default awal 5/0.8/90 hari) belum dapat dipertahankan sebagai final tanpa data nyata berlabel.

## 2. Existing Implementation Audit

| Komponen | Aktual (terverifikasi source) |
|---|---|
| `UserAdaptiveWeight` | Baris `(user, attribute_type, attribute_value)`; `weight` clamp ±3, `positive/negative/consecutive_negative_count`, `last_interacted_at`; delta per interaksi langsung, tanpa decay/gate minimum |
| `PreferenceAdaptationService` | `recordInteraction` (transaksional, idempoten via `event_id`), `scoreProduct` (override explicits atas bobot negatif, kontribusi clamp ±3), `resetUserWeights` (hapus baris) |
| `RecommendationInteraction` | `selected/replaced/rejected/liked/disliked`; snapshot atribut server-resolved; `context_snapshot` bebas (divalidasi per-kunci dikenal sejak 4.2.1) |
| Python `PreferenceInput` | Hanya `preferred_materials`/`avoided_materials` (effective terms, B-1) |
| Python agregasi kontekstual | `features/contextual_aggregation.py`: dedupe `(owner_key,event_id)`, bucket cuaca dari suhu, cutoff `as_of`, rollup general |
| Python inferensi | `ranking/preference_inference.py`: urutan gerbang §5, konstanta `PROPOSED_*`, precedence eksplisit |
| Taxonomy | Registry checksummed `1.0.0`; normalisasi resolved-only di kedua sisi |

Kesenjangan yang ditutup dokumen ini: bentuk agregat yang menyeberang (D-1) dan aturan ambang yang dapat diuji (D-2). Kesenjangan yang sengaja **tidak** ditutup: kontrak bucket di HTTP (butuh persetujuan), kalibrasi angka, feedback→adaptif, metadata exposure.

## 3. Proposed Inference Contract

Prinsip (DECIDED sebagai desain):

1. Laravel menghitung agregat dari sumber interaksinya sendiri; Python tidak pernah menerima riwayat mentah.
2. Python tidak menerima identitas asli: `user_ref` adalah pseudonim per-request (korelasi saja, bukan kunci penyimpanan).
3. Explicit preferences dikirim **hanya** untuk precedence validation, bukan untuk disimpan Python.
4. Python mengembalikan bucket inferensi; Laravel memvalidasi lalu menyimpan snapshot. Inferensi tidak pernah menulis apa pun.
5. Kontrak berversi eksplisit (`contract_version="inference-1"`); endpoint HTTP-nya sendiri adalah keputusan terpisah (OPEN, lihat §14) — model di bawah adalah spesifikasi yang dapat diuji tanpa endpoint.

Model tervalidasi yang diimplementasikan sebagai library: `src/skinfit_ai/experiments/inference_contract.py` (`InferenceRequest`/`EvidenceRow`/`InferenceResponse` + `infer_from_contract`). Tidak terhubung ke FastAPI pada tahap ini.

## 4. Input and Output Schema

> Kontrak HTTP-nya (endpoint usulan, batch/scope/cutoff/evaluations) dibekukan terpisah di `INFERENCE_HTTP_CONTRACT_B1.md`; model library di bawah ini adalah permukaan validasinya.

### Request — `InferenceRequest`

| Field | Type | Required | Nullable | Constraint | Keputusan |
|---|---|---|---|---|---|
| `contract_version` | string literal | Ya, **tanpa default** | Tidak | harus persis `inference-1`; ketiadaan ditolak | DECIDED (nama versi + keharusan eksplisit) |
| `request_id` | string | Tidak | Ya | 1–128 | DECIDED (korelasi, pola Stage 3) |
| `user_ref` | string | **Ya** | Tidak | 1–128, pseudonim lokal | DECIDED (tanpa identitas asli) |
| `expected_taxonomy_version` | string | Tidak | Ya | ≤32 | DECIDED (pola pin Stage 3; mismatch ditangani pemanggil HTTP kelak) |
| `explicit` | PreferenceInput | Tidak | Ya | existing schema | DECIDED (hanya precedence) |
| `evidence` | EvidenceRow[] | Tidak (default []) | — | ≤1000 baris | PROPOSED (batas baris) |

`EvidenceRow` (minimum yang benar-benar dipakai inferensi):

| Field | Type | Required | Nullable | Constraint | Dipakai inferensi? |
|---|---|---|---|---|---|
| `attribute_type` | string | Ya | Tidak | 1–64 | Ya (kunci bucket) |
| `attribute_value` | string | Ya | Tidak | 1–128 | Ya |
| `weather_bucket` | enum | Ya | Tidak | `hot\|cold\|mild\|unknown\|any` | Ya |
| `activity_bucket` | string | Tidak (default `any`) | Ya | 1–64 | Ya (kunci konteks) |
| `positive_count` | int strict | Ya | Tidak | ≥0, bukan bool/float | Ya (sumber kebenaran) |
| `negative_count` | int strict | Ya | Tidak | ≥0, bukan bool/float | Ya |
| `consecutive_negative_count` | int strict | Ya | Tidak | ≥0 dan **≤ negative_count** (streak ⊂ negative) | Ya (dilaporkan; tak melewati minimum) |
| `last_evidence_at` | datetime | Ya | Tidak | **wajib timezone-aware** | Ya (gerbang recency) |

**Rasio tidak dikirim** (DECIDED): `positive_ratio`/`negative_ratio` selalu diturunkan Python dari counts — satu pemilik matematika, tak ada divergensi pembulatan klien.

### Response — `InferenceResponse`

`{contract_version, request_id?, user_ref, algorithm_version="preference-inference-1", taxonomy_version, inferred[]}`; tiap bucket: `attribute_type/value, weather_bucket, activity_bucket, direction(positive|negative), confidence_tier="strong", counts×3, ratios, total_evidence`. Hanya bucket Strong yang pernah muncul; tier lain tidak direpresentasikan sebagai entri.

Contoh (dari test skenario B golden):

```json
{"attribute_type": "material", "attribute_value": "cotton", "weather_bucket": "hot",
 "activity_bucket": "any", "direction": "positive", "confidence_tier": "strong",
 "positive_count": 8, "negative_count": 1, "consecutive_negative_count": 0,
 "positive_ratio": 0.888, "negative_ratio": 0.111, "total_evidence": 9}
```

## 5. Evidence Threshold Rules

Urutan evaluasi yang mengikat per sel bukti (sama persis dengan implementasi library):

1. **Conflicting** — `positive ≥ 3 ∧ negative ≥ 3` (PROPOSED) → tidak ada bucket.
2. **Recency** — `last_evidence_at` lebih lama dari jendela segar (PROPOSED 90 hari) atau di masa depan relatif terhadap `now` → tidak ada bucket.
3. **Minimum evidence** — `total < 5` (PROPOSED) → insufficient, tidak ada bucket. Streak negatif tidak dapat melewati langkah ini.
4. **Dominance** — rasio arah ≥ `0.8` (PROPOSED) → bucket Strong; selain itu Weak (tidak dikirim).

`total_evidence = positive + negative`; streak adalah subset dari negative dan **tidak pernah** ditambahkan kedua kalinya. Semua angka di paragraf ini berstatus **PROPOSED** (titik awal kalibrasi, §6) — tidak ada yang diklaim terkalibrasi.

## 6. Sensitivity Simulation

Metodologi: 12 bucket sintetis tetap (material × cuaca × counts × umur bukti yang tersebar), dijalankan melalui `infer_preferences` yang sama dengan produksi-library pada 48 kombinasi (`min ∈ {3,5,8,10} × dominance ∈ {0.7,0.8,0.9} × recency ∈ {30,60,90,180}` hari). Klasifikasi per bucket mengikuti urutan §5 yang sama persis (terverifikasi sama dengan hasil inferensi pada setiap kombinasi). Ini **simulasi**, bukan bukti kualitas: tidak ada ground truth, tidak ada metrik ranking yang dihitung.

Hasil terukur (run sesi ini):

| Konfigurasi | Strong | Insufficient | Conflicting | Stale | Weak |
|---|---|---|---|---|---|
| Default awal (5 / 0.8 / 90) | **5** | 2 | 2 | 2 | 1 |
| Rentang seluruh sweep (48 kombinasi) | **2–8** | bervariasi | 2 (tetap) | 0–3 | 0–1 |

Pembacaan yang jujur: pada tabel sintetis yang sama, pilihan ambang mengayunkan jumlah bucket yang lolos dengan faktor hingga 4×. Itu sendiri adalah bukti bahwa memilih angka tanpa data nyata adalah keputusan pemilik yang terkunci oleh kalibrasi (D-2), bukan oleh simulasi ini. Konfigurasi default awal dipertahankan hanya sebagai titik awal reproduksibel untuk test, bukan rekomendasi nilai.

Skenario uji unit per perilaku (A–L) terverifikasi di `tests/test_inference_contract.py`: insufficient, strong±, balanced/conflicting, stale, reactivation oleh bukti segar, separasi konteks, suppressed-by-explicit kedua arah, evidence kosong = no-op sukses, multi-material independen, batas inklusif 80%, streak>negative ditolak, bool/float counts ditolak, timestamp naive & bucket tak dikenal ditolak.

## 7. Decay and Reactivation

Retensi snapshot `stale`/`superseded` (kandidat penghapusan fisik 90 hari sejak `status_since`, evaluator library murni terpisah dari metadata revisi) dibekukan di `SNAPSHOT_LIFECYCLE_AND_RECONCILIATION.md` §9/§13 — angka hariannya tetap konfigurasi awal PROPOSED, bukan kalibrasi.

- **Expiration** adalah akhir jendela segar: bukti melewati jendela tidak lagi menghasilkan bucket (dan bucket tersimpan menjadi `stale` pada inferensi berikutnya).
- **Stale** adalah status snapshot tersimpan yang buktinya tak lagi segar — tetap terlihat, tidak dipakai.
- **Reactivation:** bukti segar baru menghitung ulang sel yang sama; bucket dapat muncul kembali sebagai Strong. Riwayat interaksi lama tidak dihapus dan tidak dihitung ulang tanpa batas — jendela mengikuti kebijakan recency yang berlaku saat inferensi dijalankan (parameter eksplisit).
- **Superseded:** bucket lama digantikan bucket baru dari batch inferensi yang sama (key sama) — hanya satu baris aktif per sel dalam desain penyimpanan §8 profil.
- **Suppressed by explicit:** bucket yang bertentangan dengan explicit saat ini (`negative` atas preferred, atau `positive` atas avoided) dikeluarkan dari hasil inferensi **sebelum** penyimpanan.
- **Insufficient:** sel tidak menghasilkan baris apa pun; ketiadaannya berarti "belum tahu", bukan netral yang disimpan.

## 8. Context Separation

Bukti panas/dingin/sedang/unknown **tidak pernah** dicampur diam-diam: `unknown` adalah bucket tersendiri, tidak digabung ke `mild` atau konteks default mana pun. General preference hanya boleh dibentuk lewat rollup yang menjumlahkan bukti yang sama satu kali (invariant teruji 4.2.1: total rollup = jumlah bucket); representasi general dan kontekstual adalah pandangan alternatif atas bukti yang sama dan **tidak pernah dijumlahkan bersama**. Promosi kontekstual→general memerlukan aturan bukti eksplisitnya sendiri (gerbang yang sama atas rollup) — tidak terjadi otomatis karena bucket kontekstual kuat.

## 9. Explicit Preference Precedence

Explicit selalu menang di atas inferred: bucket negatif atas term yang disukai eksplisit dibuang; bucket positif atas term yang dihindari eksplisit dibuang (keduanya diterapkan sebagai pasca-filter di `infer_from_contract` terhadap `explicit` pada request). Explicit avoided tetap hard exclusion di ranking produk (lapisan terpisah, tidak bergantung bucket). Pengguna yang mengubah explicit-nya mengubah hasil precedence pada inferensi berikutnya tanpa menghapus bukti.

## 10. UserAdaptiveWeight Relationship

| Aspek | Laravel `UserAdaptiveWeight` | Python inferred snapshot |
|---|---|---|
| Bukti sumber | Interaksi yang sama (snapshot atribut saat kejadian) | Agregat counts yang dihitung Laravel dari interaksi yang sama |
| Bentuk | Bobot numerik clamp ±3 per atribut, langsung berpengaruh | Bucket kategoris strong saja, pasca-gerbang |
| Risiko double counting | **Ada bila keduanya ditambahkan:** delta yang sama dapat masuk skor internal Laravel **dan** boost Python | Mitigasi desain: kontrak ekspor agregat harus menyatakan apakah bucket Python *menggantikan* komponen material adaptif Laravel dalam ranking terpadu (keputusan integrasi) — pada tahap desain ini tidak ada jalur yang menjumlahkan keduanya |

Rekomendasi pembagian (PROPOSED): Laravel material-adaptive weight digantikan perannya oleh bucket inferensi Python **untuk dimensi material saja** saat integrasi; dimensi warna/fit/pola/outfit-type tetap bobot Laravel. Tanpa keputusan itu, risiko double-count material adalah nyata dan harus dicegah di pemanggil (jangan kirim evidence yang sudah tercermin sebagai bobot, atau jangan tambahkan keduanya dalam skor akhir).

## 11. Test Results

| Uji | Hasil aktual sesi ini |
|---|---|
| `tests/test_inference_contract.py` (kontrak + skenario A–L + boundary) | **17 passed** |
| `tests/test_contextual_preference.py` (agregasi/inferensi library) | 22 passed (termasuk dalam suite penuh) |
| Full Python suite (run sesi ini, termasuk 17 tests baru di atas) | **335 passed, 16 skipped** |
| `mypy src tests` | **Success, 84 files** |
| Simulasi sensitivitas §6 | 48 kombinasi terukur (skrip sesi ini; angka di §6 dari outputnya) |

Catatan kejujuran: tidak ada metrik kualitas yang dihitung di mana pun pada tahap ini.

## 12. Limitations

- Tidak ada data interaksi nyata dalam tahap ini; semua bukti adalah fixture sintetis berlabel.
- Ambang PROPOSED belum dikalibrasi terhadap label relevansi manusia mana pun.
- Eksposur tidak direkam, sehingga bias seleksi tidak dapat dikoreksi dan selalu menjadi caveat interpretasi.
- Atribusi blanket (satu aksi → semua atribut outfit) hidup di sumber Laravel dan membatasi atribusi material per-bukti.

## 13. Final Recommendations

1. **Setujui D-1 sebagai kontrak library** (sudah terimplementasi) dan putuskan penempatannya sebagai endpoint terpisah vs perluasan `PreferenceInput` sebelum pekerjaan HTTP apa pun (B-1 lama).
2. **Kalibrasi D-2 dengan data nyata berlabel:** protokol §11 Stage 4.4 (split temporal, grid simpleks, coverage) — angka awal di dokumen ini hanya titik reproduksi.
3. **Putuskan pencegahan double-count material** (§10) sebelum bucket adaptif dipakai dalam skor terpadu mana pun.
4. **Stage 5** kemudian dapat memakai bucket terkalibrasi sebagai sinyal lunak di bawah explicit preferences, dengan hard constraints yang tidak berubah.

## 14. Open Decisions

| ID | Keputusan | Status |
|---|---|---|
| D-1 | Endpoint inferensi vs perluasan field `PreferenceInput` | OPEN (model library dibekukan; penempatan HTTP belum diputuskan) |
| D-2 | Nilai final minimum/conflict/dominance/recency | OPEN — kalibrasi data nyata |
| D-3 | Retensi bucket stale & presisi timestamp dataset eksperimen | OPEN |
| D-4 | Feedback pasca-pakai → sinyal adaptif | OPEN |
| D-5 | Opt-out persisten & koreksi per-atribut | OPEN |
| D-6 | `replaced` sebagai dua event bertanda tangan eksplisit di sumber | OPEN |
| O-7 | Urutan verification tier dalam fusion (bonus vs leksikografis) | OPEN |
