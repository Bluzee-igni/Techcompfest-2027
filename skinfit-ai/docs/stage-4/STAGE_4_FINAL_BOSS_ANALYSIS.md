# Stage 4 — Final Boss Analysis & Implementation Specification

Analisis final sebelum implementasi Stage 4 (contextual preference learning + event integrity). Berbasis source aktual kedua repository dan notebook Stage 4.4 yang ada di `skinfit-ai/notebooks/` (evaluasi + bias follow-up — simulasi sintetis, bukan bukti production). Implementasi pada tahap ini dibatasi pada keputusan **non-blocking** di §5; keputusan blocking ditandai eksplisit dan tidak diimplementasikan diam-diam.

## 1. Executive Summary

Kesenjangan nyata yang harus ditutup Stage 4 bukan algoritme baru, melainkan **integritas jalur sinyal**: (1) interaksi belum idempoten (retry = delta ganda, terbukti di notebook follow-up: 5× POST liked → bobot maks), (2) konteks interaksi belum terstruktur (snapshot cuaca bebas bentuk, tak ada feels-like/precipitation/unit sebagai kolom), (3) agregasi adaptif Laravel bersifat atribut-per-atribut tanpa dimensi konteks, sehingga "cotton saat panas" dan "cotton saat dingin" tercampur menjadi satu bobot.

Rencana yang disetujui-oleh-bukti:

- **Laravel:** event identity opsional (`event_id` UUID dari klien) + dedupe transaksional + validasi terstruktur kunci konteks yang dikenal — aditif, kompatibel-mundur (event lama tanpa ID tetap diterima).
- **Python:** library murni agregasi kontekstual + inferensi preferensi (tanpa perubahan kontrak HTTP; pengiriman bucket adaptif tetap menunggu keputusan B/P lama).
- **Bukan** model pembelajaran baru, bukan outfit composition, bukan field cuaca wajib baru.

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal | 3 modified teammate + untracked (pilot-eval, harness 4.2.5, `notebooks/`) | 11 entri untracked teratas |
| Dokumen/notebook Stage 4 yang ditemukan | `notebooks/01..03` (data/eksperimen lama, tidak dibaca mendalam sesi ini) | `docs/stage-4/*` (4.1, 4.2, 4.2.5, 4.3, 4.3.1, 4.4) + `notebooks/stage-4.4-recommendation-evaluation.ipynb` (29 sel: tier classifier sintetis 10 baris, boundary 8/8, sensitivity, fusion ilustratif 60:40 *bukan rekomendasi*, verification-tier note, agregasi outfit) + `stage-4.4-bias-robustness-followup.ipynb` (21 sel: blanket-attribution, duplicate-delta `1×liked=0.75 → 5×=3.00 clamp`, dedupe-by-event_id `1.75→0.25` pada skenario notebook, korelasi sesi, sensitivity) |

Temuan notebook dipakai sebagai **bukti simulasi desain**, bukan sebagai hasil production: angka di dalamnya (termasuk bobot fusion demonstrasi) tidak diadopsi sebagai parameter.

## 3. Parameter & Data Design (Phase 4.6)

| Parameter | Definisi | Sumber | Format | Validasi | Missing behavior | Wajib? | Dipakai inference? |
|---|---|---|---|---|---|---|---|
| `event_id` | Identitas aksi logis dari klien | Klien Laravel/UI | UUID | `uuid` bila ada | Absen → perilaku lama (tanpa dedupe) | Opsional (kompatibel) | Ya — kunci dedupe |
| `session_id` | Sesi UI/proses | Klien | string ≤128 | tipe saja | Absen → tak diperlakukan sebagai sesi | Opsional | Hanya analisis korelasi sesi |
| `action_type` | `selected\|replaced\|rejected\|liked\|disliked` | Form request (enum eksisting) | string | `Rule::in(TYPES)` aktual | Wajib | **Ya** | Ya — polaritas |
| `occurred_at` | Waktu kejadian | Server (`created_at`) | timestamp server | Server-side | Selalu ada di DB | Internal | Recency sorting |
| User identity | Pemilik interaksi | Auth Laravel | `users.id` internal | FK | — | Ya (internal) | **Tidak pernah dikirim ke Python** |
| `source` | Kanal pencatat (ui/pilot/api) | Payload/konteks | string ≤64 | Bila ada | Absen = tak diketahui | Opsional | Metadata audit saja |
| Product id | Item yang dikenai aksi | Payload + katalog | string ≤128 (request) / ≤255 (DB) | Eksistensi katalog saat snapshot | Tak ditemukan → snapshot kosong, bobot tak berubah | Ya | Atribut snapshot |
| Material terms | Kanonik produk saat kejadian | `CatalogAttributeNormalizer` server-side | string[] | Known-only (bukan `unknown`) | Kosong/`unknown` dibuang dari pasangan | Ya bila diketahui | Ya — `material` |
| Thickness/breathability material | Sinyal fisik material | **Tidak tersedia** sebagai field terstruktur kini | — | — | **Tidak dikarang** | Tidak | Tidak (kekurangan data dicatat) |
| `category` produk | Kategori katalog | DB | string≤64 | — | Nullable → tak masuk snapshot kategori | Opsional | Agregasi outfit_type terpisah |
| Fit/pattern/color | Atribut katalog | DB via normalizer | string/array | known-only | `unknown` dibuang | Opsional | Ya bila ter-track (Laravel) |
| Temperature | Suhu teramati | `WeatherSnapshot.temperature` / konteks klien | float °C | −60..60 bila dikirim via konteks | Absen → bucket `unknown` | Opsional | Bucket konteks |
| Feels-like | Suhu terasa | **Tidak ada kolom**; dari `raw_payload` BMKG bila ada | float °C | −60..60 bila dikirim | Absen → fallback suhu aktual untuk bucketing | Opsional | Bucket konteks |
| Humidity | Kelembapan | `WeatherSnapshot.humidity` int % | 0..100 bila dikirim | Absen → bucket tak memakai humidity | Opsional | Tidak langsung (konteks pelengkap) |
| Precipitation | Presipitasi | **Tidak ada kolom** (hanya di raw payload) | float mm | ≥0 bila dikirim | Absen = unknown (bukan 0) | Opsional | Tidak kini |
| Wind speed | Angin | `WeatherSnapshot.wind_speed` float | ≥0 bila dikirim | Absen = unknown | Opsional | Tidak kini |
| Observed/fetched time | Kapan cuaca berlaku | `forecast_time`/`fetched_at` snapshot | datetime | Timezone-aware bila dikirim klien | Absen → konteks tak berstempel (dicatat) | Opsional | Recency bucket |
| Unit | Satuan (°C, %, km/h, mm) — diasumsikan metrik BMKG; dicatat eksplisit sebagai asumsi | Konvensi | — | Klien harus konsisten; konversi tidak dilakukan diam-diam | — |
| Activity/occasion | Aktivitas pengguna | Request rekomendasi (`activity`) | string ≤64 | — | Default Laravel `casual_outdoor` di jalur rekomendasi | Opsional | Bucket konteks (activity) |
| Exposure: request/outfit id | Jejak rekomendasi yang dilihat | `Outfit`/konteks | int/string | FK bila ada | Absen → interaksi tanpa outfit (tetap valid) | Opsional | lineage, bukan dedupe |
| Exposure: candidates displayed + rank | Yang benar-benar dilihat pengguna | **Tidak direkam terstruktur kini** | — | — | **Tidak ada** → exposure bias tak dapat dikoreksi penuh (§4.10) | Tidak | Keterbatasan |

## 4. Event Integrity & Idempotency (Phase 4.7) — kontrak

- **Identitas:** `event_id` UUID yang dihasilkan klien **satu per aksi logis** dan dikirim ulang apa adanya saat retry. Unik per `(user_id, event_id)`.
- **Duplicate event (retry):** request dengan `event_id` yang sudah ada untuk user yang sama dan payload identik (type/item/replacement/outfit) → kembalikan interaksi eksisting **tanpa** menerapkan delta lagi (respons idempoten, `deduplicated: true` pada harness; HTTP tetap `201` dari controller agar klien lama tidak pecah — perilaku baru didokumentasikan, pemetaan status final disepakati saat integrasi).
- **Payload conflict:** `event_id` sama tetapi type/item/replacement berbeda → `409` (`event_id_conflict`), tidak ada perubahan bobot, interaksi baru **tidak** dibuat.
- **Repeated behavior:** aksi berbeda (event_id berbeda) selalu diterapkan, termasuk material/produk yang sama. Dedupe **tidak pernah** berdasarkan atribut/kesamaan produk.
- **Tanpa event_id (legacy):** perilaku lama persis (selalu diterapkan) — kompatibilitas mundur; risiko double-apply pada jalur legacy didokumentasikan, bukan diperbaiki diam-diam.
- **Transaksi:** dedupe + insert + delta bobot dalam satu transaksi; tangkap pelanggaran unique (race) → baca ulang baris eksisting dan perlakukan sebagai deduplikasi (pola race-safe yang sudah dipakai `V2OutfitPersistenceService`).
- **Like/unlike, select/reject:** setiap transisi adalah event baru (event_id baru) dengan delta-nya sendiri; unlike tanpa like sebelumnya tetap tercatat sebagai bukti negatif. Riwayat tidak pernah dimutasi.
- **Migrasi:** kolom `event_id` **nullable** (baris lama tetap valid; unique index mengizinkan banyak NULL di SQLite/MySQL).

## 5. Decision Register

### Technical (diputuskan dari bukti; diimplementasikan sesi ini)
| ID | Keputusan | Alasan | Kriteria uji |
|---|---|---|---|
| D-1 | `event_id` UUID opsional per aksi logis; unik `(user,event_id)`; konflik payload → 409 | Notebook: duplikat 5× = clamp maks; retry-safe tanpa mengubah perilaku aksi berbeda | Laravel tests: dedupe, konflik, distinct events, legacy |
| D-2 | Konteks snapshot: atribut produk **server-resolved** (sudah aktual dipertahankan); konteks cuaca klien divalidasi per-kunci bila ada, kunci tak dikenal tetap lewat (tanpa perubahan skema) | `context_snapshot` json bebas hari ini; validasi per-kunci menambah integritas tanpa breaking | Test validasi request |
| D-3 | Agregasi Python murni: kunci `(attribute_type, attribute_value, weather_bucket, activity_bucket)` + rollup general; dedupe `event_id` di lapisan agregasi sebagai pertahanan kedua | Memisahkan general vs contextual tanpa menyentuh kontrak HTTP | Unit tests skenario §4.10 |
| D-4 | Urutan tier: conflicting → recency → minimum → dominasi; streak ⊂ negative, tak melewati minimum (lanjutan 4.4.1) | Konsisten kode aktual + sesi klarifikasi | Unit tests empat contoh kanonik |
| D-5 | Sesi: default hitung semua event berbeda; collapse per sesi hanya opsi analisis eksplisit | Notebook korelasi sesi menunjukkan inflasi nyata, tetapi membuang aksi sah juga salah | Test dua mode |

### Blocking — tidak diimplementasikan (menunggu pemilik)
| ID | Keputusan | Mengapa blocking |
|---|---|---|
| B-1 | Kontrak HTTP pengiriman bucket adaptif ke Python (skema `PreferenceInput` baru) | Perubahan kontrak eksternal — gerbang persetujuan (§4.20 hanya setelah kontrak siap) |
| B-2 | Field cuaca wajib vs opsional + konversi unit/timezone di pengirim | Menyentuh kontrak & perilaku klien lama |
| B-3 | Angka ambang final (minimum/dominasi/jendela recency) | Butuh kalibrasi data nyata — tetap angka PROPOSED di library |
| B-4 | Apakah `Feedback` (comfort pasca-pakai) ikut menyuburkan bobot adaptif | Keputusan produk tentang makna sinyal |
| B-5 | Apakah Python boleh menerima `session_id`/metadata paparan (exposure) | Privasi/minimisasi — butuh keputusan eksplisit |
| B-6 | `like/unlike` sebagai tipe baru vs memakai `liked/disliked` berurutan | Perubahan semantik interaksi |

## 6. Contextual Aggregation & Preference Inference (metode)

**Agregasi** (`features/contextual_aggregation.py`, baru): input adalah record interaksi minimal (polaritas, atribut ter-resolve, bucket konteks, waktu, event_id, sesi, produk). Bucket cuaca diturunkan dari suhu (aktual/feels-like) dengan ambang eksplisit berparameter — **bukan** angka final; bucket tak diketahui tetap terpisah (`unknown`), tidak pernah diisi tebakan. Dedupe `event_id` di lapisan ini adalah pertahanan kedua di belakang Laravel D-1 (Python tidak menerima event mentah dalam kontrak saat ini — fungsi ini adalah library untuk tahap integrasi, bukan jalur HTTP baru).

**Inferensi** (`ranking/preference_inference.py`, baru): menerapkan gerbang §6.1/4.4.1 per `(atribut, nilai, bucket)` termasuk rollup general, menghasilkan bucket `positive|negative` saja untuk tier Strong; explicit precedence: bucket negatif atas term yang secara eksplisit disukai dibuang (mengikuti override Laravel), dan bucket positif atas term yang secara eksplisit dihindari dibuang (avoided tetap hard di ranking). Confidence dilaporkan sebagai tier + rasio, bukan probabilitas.

**Alternatif yang dibandingkan** (keputusan D-3/D-5): raw-event aggregation (sederhana, rentan duplikat/sesi) vs session-collapse agresif (membuang aksi sah) vs lifecycle-aware (state like/unlike berurutan). Pilihan: raw + dedupe event_id sebagai default, session-collapse hanya sebagai lensa analisis opsional — karena data aktual belum memiliki lifecycle like/unlike sebagai tipe (B-6).

## 7. Bias & Edge Cases (skenario + pengujian simulasi)

| Bias | Skenario uji (Python, deterministik) | Ekspektasi |
|---|---|---|
| Duplicate retry | 5 event liked sama `event_id` | Dihitung 1× (agregasi & inference) |
| Snapshot attribution (blanket) | Satu reject menyalakan semua atribut outfit (`−0.5` ke material/warna/fit/pola, perilaku Laravel aktual) | Inferensi bersikap: material yang hanya muncul lewat blanket attribution mencapai Strong negatif hanya bila bukti lintas-outfit memenuhi gerbang — didokumentasikan sebagai limitasi atribusi, bukan diperbaiki di sini |
| Exposure/selection bias | Cotton lebih sering tampil → lebih banyak positif | Inferensi melaporkan coverage per bucket; tanpa exposure metadata (§3, tidak tersedia) bias ini **tidak dapat dikoreksi** — dicatat sebagai limitasi, bukan disimpulkan kausal |
| Session correlation | 4 event dalam 1 sesi pada produk sama | Mode raw menghitung 4; mode collapse menghitung 1 per (sesi,produk,polaritas) — keduanya diuji, default raw |
| Confounding konteks | Cotton dipilih saat panas (kolerasi, bukan penyebab) | Bucket memisahkan hot/cold; general rollup tidak menimpa bucket spesifik |
| Sparse/minimum | 0/4 negatif streak 3 | Insufficient (streak tak melewati minimum) |
| Missing weather | Suhu absen | Bucket `unknown` terpisah; tidak pernah digabung diam-diam ke mild |

Simulasi notebook Stage 4.4 (tier sensitivity, duplikasi, sesi) dikutip sebagai bukti desain awal: sensitivitas menunjukkan jumlah bucket Strong berubah besar terhadap ambang — alasan angka tetap PROPOSED (§5 B-3).

## 8. Architecture Review (Phase 4.12)

- Laravel tetap pemilik event/profile/history/feedback/adaptif/persistensi; Python tetap stateless tanpa DB (terverifikasi `test_boundaries` tetap hijau). Endpoint ranking **sudah tersedia dan berfungsi** (bukan hanya factory/health — asumsi hipotetis pada mandat tidak berlaku untuk kondisi aktual).
- Yang belum ada: klien HTTP Laravel, pengiriman bucket adaptif (B-1), dan exposure metadata. Integrasi tidak diklaim.
- Python menerima hanya fitur yang diizinkan kontrak saat ini (kandidat inline + effective terms); library kontekstual baru **tidak** mengubah kontrak dan tidak menerima riwayat mentah melalui HTTP.

## 9. Implementation Specification (ringkasan; detail per file di laporan akhir)

| # | Perubahan | Berkas | Alasan | Kriteria penerimaan |
|---|---|---|---|---|
| I-1 | Migrasi `event_id` nullable + unique(user,event_id) | Laravel migration baru | D-1 | Migrasi naik/turun pada sqlite memori via test |
| I-2 | Dedupe + konflik 409 di service/controller + validasi uuid & konteks per-kunci | Laravel service/controller/request/model | D-1/D-2 | Test: dedupe, konflik, distinct, legacy, konteks invalid ditolak |
| I-3 | Agregasi kontekstual murni + inferensi (parameter PROPOSED eksplisit) | Python `features/contextual_aggregation.py`, `ranking/preference_inference.py` | D-3/D-4/D-5 | Unit tests skenario §7 + empat contoh kanonik §6 |
| I-4 | **Tidak** mengubah kontrak HTTP / scoring / UI | — | B-1..B-6 blocking | Diff membuktikan |

## 10. Evaluation Design (Phase 4.13)

- **Event integrity:** duplikat retry (1 efek), event berbeda (terakumulasi), konflik payload (`409`, nol efek), kegagalan transaksi (tak ada bobot setengah).
- **Context separation:** hot vs cold terpisah; missing → `unknown`; konflik → dibuang; material sama lintas konteks terpisah.
- **Inference:** general (rollup) vs contextual bucket; insufficient; conflicting; explicit override (negatif atas explicit-preferred dibuang; positif atas explicit-avoided dibuang).
- **Bias robustness:** duplikat, korelasi sesi (dua mode), atribusi blanket (limitasi tercatat), ketiadaan exposure (coverage dilaporkan, kausalitas tidak disimpulkan).
- **Kualitas rekomendasi:** tanpa label manusia yang tersedia, evaluasi dibatasi pada rule-based/constraint/coverage/fallback-rate/missing-rate — **tanpa** Precision@K/NDCG yang dikarang.
