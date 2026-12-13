# Stage 5.8.3 — Evidence Export Contract (Laravel → Python)

Kontrak dokumen ekstraksi evidence untuk evaluasi offline. Kompatibel dengan `InteractionRecord` Python (`experiments/interactions.py`) tanpa mengubah kontrak HTTP produksi mana pun. Versi skema: **`evidence-export-1`**.

## 1. Dokumen

```json
{
  "metadata": {
    "schema_version": "evidence-export-1",
    "synthetic": true,
    "provenance": "production-verified",
    "generated_at": "2026-12-12T00:00:00+07:00",
    "count": 2,
    "pseudonymization": "hmac-sha256-truncated-32",
    "timestamp_precision": "hour-floored-after-selection"
  },
  "records": [ /* EvidenceRecord[] */ ]
}
```

Pasangan metadata yang diizinkan (validator menolak kombinasi lain):

| `synthetic` | `provenance` | Hasil |
|---|---|---|
| `true` | `synthetic-fixture` | Dokumen sintetis (fixture pengujian) |
| `false` | `production-verified` | Dokumen nyata — tetap harus melewati seluruh gate ekspor Laravel (§11 report) |

`synthetic` dan `provenance` keduanya wajib dan bertipe benar; ketiadaan, mismatch pasangan (mis. `synthetic=true` dengan `production-verified`), atau provenance tak dikenal membuat dokumen ditolak, bukan ditafsirkan. Selain itu validator menolak dokumen (fail-closed).

## 2. Record Schema

| Field | Type | Required | Nullable | Constraint |
|---|---|---|---|---|
| `user_id` | string | Ya | Tidak | Pseudonim `u_` + ≥16 hex; bukan ID mentah |
| `item_id` | string | Ya | Tidak | ≤255, namespace katalog (`v2_products.product_id`) |
| `interaction_type` | string | Ya | Tidak | Nilai mentah sumber dipertahankan |
| `timestamp` | string datetime | Ya | Tidak | Timezone-aware, terbulatkan ke jam (menit=detik=0) |
| `event_id` | string\|null | Tidak | Ya | Bila ada: `e_` + HMAC-SHA256(secret, `event:{user_pseudonym}:{event_id}`) terpotong 32 hex — ter-scope per pengguna karena keunikan sumber hanya `(user_id,event_id)`; `null` = tak ter-dedupe-able, tetap satu record |
| `context` | object | Tidak | Ya | Hanya kunci allowlist (§5) |

Field terlarang di record: `rating` (label implisit diturunkan dari tipe — lihat §3), `outfit_id`, `context_snapshot`, `provenance`, `source_text`, kunci email/secret/token apa pun, dan kunci teks bebas apa pun. Validator Python menolak kunci di luar allowlist.

## 3. Normalisasi Event & Label

Pemetaan final (identik dengan kontrak implicit feedback sesi sebelumnya): `liked/like/selected/select → positive`; `disliked/dislike/rejected/reject → negative`; `viewed/view/skip/replaced/lainnya → unknown`. Record `unknown` **tidak** menjadi training sample negatif maupun positif; dalam ekspor mereka tetap hadir sebagai record berlabel-unknown agar hitungan kelengkapan dapat diaudit, lalu dikecualikan adapter dari training rows.

Eksportir tidak mengubah tipe sumber: `replaced` tetap `replaced` di wire (label diturunkan konsumen), dan tidak pernah diekspansi menjadi dua event.

## 4. Timestamp Policy

- Sumber: `created_at` server Laravel, tak diubah di sumbernya.
- Ekspor eksperimen: dibulatkan ke bawah ke jam **setelah seleksi** (filter allowlist & eligibility), **sebelum** serialisasi.
- Urutan dalam jam yang sama tidak dapat dipertahankan dari timestamp saja; konsumen wajib tie-break deterministik sekunder (`event_id` pseudonim).
- Laporan agregat memakai presisi hari (agregasi dari nilai terbulatkan).

## 5. Context Allowlist

Hanya dua kunci yang boleh muncul di `context`: `weather_bucket` (`hot|cold|mild|unknown|any`) dan `activity_bucket` (string ≤64, default `any`). Derivasi weather di exporter: suhu numerik bila ada (feels-like didahulukan, ambang PROPOSED yang sama dengan library Python), jika tidak dari `weather_tag` dikenal; selainnya `unknown`. Tidak ada suhu mentah, payload cuaca, atau teks bebas yang menyeberang.

## 6. Deduplication

- DOI: record dengan `(user_id pseudonim, event_id pseudonim)` yang sama dianggap redelivery yang sama; konsumen mendedupe sebelum agregasi (pipeline Python sudah melakukannya).
- Record tanpa `event_id` tidak pernah dianggap duplikat satu sama lain.
- Duplikat persis dalam satu dokumen adalah kesalahan dokumen (validator menolak), bukan didedupe diam-diam — dedupe terjadi saat konsumsi record yang sah.

## 7. Exclusion Rules (di sisi Laravel, sebelum serialisasi)

Berturut-turut: (1) hanya `catalog_version='v2'`; (2) item harus ada di katalog; (3) baris pilot-context dan akun non-produk (evaluation/fasilitator/demo-`.test`) dikeluarkan; (4) pengguna di luar allowlist pemilik dikeluarkan; (5) akun tak-tertentukan dikeluarkan fail-closed. Urutan ini memastikan tidak ada pseudonim yang bahkan dibuat untuk baris yang terbuang.

## 8. Schema Versioning

Nama versi `evidence-export-1` dibekukan di kedua sisi (konstanta `SCHEMA_VERSION` Python dan metadata exporter Laravel). Dokumen dengan versi tak dikenal ditolak validator. Perubahan bentuk apa pun menaikkan versi dan memerlukan pembaruan kedua sisi secara bersamaan.
