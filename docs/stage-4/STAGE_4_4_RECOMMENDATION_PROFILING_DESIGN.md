# Stage 4.4 — Recommendation Profiling Design

Desain profil adaptif & feedback di atas implementasi Laravel aktual. **Tidak ada perubahan kode pada tahap ini**; angka ambang adalah **PROPOSED** menunggu kalibrasi/persetujuan, bukan fakta.

## 1. Executive Summary

Laravel sudah memiliki hampir seluruh fondasi personalisasi: explicit `ComfortProfile`, riwayat `Outfit`, feedback eksplisit, interaksi granular, bobot adaptif terbatas dengan reset + endpoint transparansi, dan override eksplisit atas bobot negatif. Python hari ini hanya menerima irisan material eksplisit.

Desain Stage 4.4:

- Pisahkan lapisan tegas dengan prioritas: **hard constraints (eligibility/keamanan sistem + avoided eksplisit) > preferensi lunak explicit profile > adaptive profile (turunan, dapat di-reset) > history/feedback (bahan baku)**.
- Adaptif tidak pernah menimpa explicit profile dan tidak pernah mengalahkan avoided (hard) — mengikuti aturan override yang sudah ada di `PreferenceAdaptationService::scoreProduct`.
- Yang menyeberang ke Python kelak hanyalah **ringkasan agregat minimum** (bucket material adaptif terpenuhi ambang bukti), tidak pernah riwayat/feedback mentah atau identitas.
- **O-2 APPROVED:** hybrid score fusion — skor material Python dan skor lunak Laravel dinormalisasi (metode PROPOSED §10) lalu digabung per produk di Laravel (bobot PROPOSED §11), diagregasi mean untuk outfit (§12). Python tetap hanya meranking produk.

Status: **COMPLETE WITH LIMITATIONS** (§18).

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…`; 3 modified teammate + untracked (termasuk harness 4.2.5) | `main`, tanpa commit |
| Dibaca untuk tahap ini | `PreferenceAdaptationService`, `ComfortProfileController` (adaptive-weights GET/DELETE), `FeedbackController`, `RecommendationInteractionController`, model `ComfortProfile/UserAdaptiveWeight/Feedback/RecommendationInteraction/Outfit`, `config/recommendation.php` (adaptive_weigths) | `schemas/rank.py` (`PreferenceInput`), `features/material_features.py`, `ranking/rule_based.py`, dokumen 4.1–4.3.1 |

Perbedaan kondisi aktual vs dokumentasi lama yang dicatat: mekanisme adaptif Laravel ternyata **sudah lengkap** (bukan sekadar model) — termasuk endpoint lihat/reset — tetapi **belum terhubung ke Python** dan belum memiliki ambang bukti/decay/idempotency interaksi (§3.2). Desain ini dibangun di atas fakta itu.

## 3. Existing Adaptive Implementation

### 3.1 Yang sudah tersedia (terverifikasi di source)

- **Explicit profile:** `ComfortProfile` (trigger, fit (+avoided fits), breathability, preferred/avoided materials sebagai effective terms, preferred colors, max price + strict flags, notes). Diedit pengguna lewat controller yang menormalisasi ulang materials.
- **Interactions:** `RecommendationInteractionController` → `recordInteraction()`; tipe `selected|replaced|rejected|liked|disliked` (+ `replaced` berdampak ganda sumber/target), snapshot atribut diresolve dari katalog bila tidak disediakan, satu transaksi DB.
- **Adaptive weights:** `UserAdaptiveWeight(user, attribute_type, attribute_value, weight, positive_count, negative_count, consecutive_negative_count, last_interacted_at)`; tipe ter-track: `material`, `color_family`, `pattern`, `fit_type`, `outfit_type`; nilai `unknown` dibuang (tak pernah menjadi sinyal).
- **Update rule aktual:** delta per interaksi (`selected +0.50`, `liked +0.75`, `rejected −0.50`, `disliked −0.75`, replaced `−0.50/+0.50`) langsung diterapkan ke **semua** pasangan atribut snapshot; bobot di-clamp `[-3,3]`; negatif beruntun ≥3 melangkah `min(delta, −1.0)`; interaksi positif mereset streak negatif. Kontribusi per produk di-clamp `[-3,3]` di `scoreProduct`.
- **Override eksplisit:** bobot adaptif negatif **tidak** menimpa material/warna/fit yang secara eksplisit disukai pengguna (dicek di `scoreProduct`).
- **Transparansi & reset:** `GET /profile/comfort/adaptive-weights` (throttle 60/mnt) mengembalikan semua bobot + counts + bounds; `DELETE` me-reset (hard-delete baris bobot, throttle 20/mnt) **tanpa menyentuh** explicit profile.
- **Feedback eksplisit terpisah:** `FeedbackController` membuat `Feedback{comfort_status: comfortable|uncomfortable|not_worn, reason_tags}` — jalur ini **tidak** memanggil `recordInteraction` (feedback pasca-pakai belum menyuburkan bobot adaptif).
- **Konsumsi:** `V2RecommendationService` memuat peta bobot sekali per request (0 query di baseline mode) dan menambahkannya sebagai skor deterministik; manual docblock service menegaskan bobot tak menyentuh `comfort_profiles` maupun hard filters.

### 3.2 Yang belum tersedia / celah aktual (bahan desain, bukan vonis bug)

| Celah | Fakta aktual | Implikasi desain |
|---|---|---|
| Ambang bukti minimum | Interaksi **pertama** langsung mengubah bobot sebesar delta | Perlu gerbang bukti sebelum bobot memengaruhi Python (§6) |
| Recency/decay | `last_interacted_at` disimpan tetapi **tidak dipakai** peluruhan; bobot tak pernah basi | Usulkan decay* / kadaluarsa di sisi pengirim (§6) |
| Idempotency interaksi | `recordInteraction` tak memiliki kunci dedupe; POST ganda menerapkan delta ganda | Wajib ditangani sebelum bobot menyeberang (§15) |
| Koreksi per-atribut | Hanya reset-total; tidak ada hapus satu bobot | Usulkan koreksi selektif sebagai kebutuhan UI/backend berikutnya (§14) |
| Opt-out persisten | Reset menghapus baris, tetapi interaksi berikutnya menumbuhkan lagi; tidak ditemukan flag opt-out | Desain butuh sakelar persisten (§14) |
| Feedback → adaptif | `Feedback` tak terhubung ke bobot | Keputusan apakah comfort terpakai menjadi sinyal (§17) |
| Python adaptif | Tidak ada medan bobot adaptif di kontrak | Kontrak masa depan bersifat agregat-minimum (§8) |

## 4. Adaptive Signal Inventory

| Sinyal | Source | Owner | Explicit/Implicit | Confidence | Persistence | Update rule | User control | Python eligibility |
|---|---|---|---|---|---|---|---|---|
| Preferred materials | `ComfortProfile.preferred_materials` | Laravel | Explicit | Tinggi (klaim pengguna) | Tersimpan (effective terms) | Edit profil | Lihat/edit | **Ya** — sudah menyeberang (B-1) |
| Avoided materials | `ComfortProfile.avoided_materials` | Laravel | Explicit | Tinggi + safety | Tersimpan | Edit profil | Lihat/edit | **Ya** — hard constraint dua sisi |
| Preferred colors | `preferred_colors` | Laravel | Explicit | Tinggi | Tersimpan | Edit profil | Lihat/edit | **Tidak kini** — PROPOSED bila engine memakainya (§8) |
| Fit preferences / avoided fits | `fit_preferences`, `avoided_fits` | Laravel | Explicit | Tinggi | Tersimpan | Edit profil | Lihat/edit | Tidak kini |
| Skin triggers | `trigger_preferences` (+note) | Laravel | Explicit | Tinggi | Tersimpan | Edit profil | Lihat/edit | Tidak kini |
| Breathability pref. | `breathability_preference` | Laravel | Explicit | Tinggi | Tersimpan | Edit profil | Lihat/edit | Tidak kini |
| Price bounds | `max_price`, strict flags | Laravel | Explicit | Tinggi | Tersimpan | Edit profil | Lihat/edit | Tidak (keputusan Laravel) |
| Recommendation accepted (`selected`) | Interaksi pengguna pada hasil | Laravel | Implicit (tindakan) | Sedang — dipilih ≠ semua atribut disukai | `RecommendationInteraction` | `+0.50` ke semua atribut item | Lihat via riwayat | Tidak mentah; agregat saja (PROPOSED) |
| Recommendation rejected / disliked | Interaksi penolakan | Laravel | Implicit | Rendah-sedang per kejadian | Interaction + counts | `−0.50/−0.75`; streak ≥3 → `−1.0` | Lihat via bobot | Tidak mentah; agregat saja, tidak permanen (§6) |
| Item replaced | Interaksi penggantian dalam outfit | Laravel | Implicit | Sedang (target> sumber) | Interaction (snapshot ganda) | `−0.50` sumber, `+0.50` target | Lihat via bobot | Tidak mentah |
| Outfit saved | Persistensi `Outfit` atas aksi simpan | Laravel | Explicit-action | Sedang — disimpan ≠ semua atribut disukai individu | Baris outfit | Tidak langsung (hanya via interaksi bila direkam) | Lihat di history | Tidak |
| Outfit not saved | **Ketiadaan baris** | — | **Bukan sinyal** | Nol | Tidak disimpan | — | — | **Dilarang disimpulkan** sebagai penolakan |
| Feedback eksplisit | `Feedback{comfortable, uncomfortable, not_worn, reason_tags}` | Laravel | Explicit | Tinggi untuk outfit itu | Tersimpan | Saat ini tidak menyuburkan bobot | Lihat di history | Tidak mentah; dapat menjadi bahan agregat kelak (§17) |
| Interaksi berulang | Pola lintas waktu di counts | Laravel | Implicit agregat | Naik bila konsisten | Counts + streak + last_interacted | Akumulasi aktual | Reset total | Agregat bucket saja (PROPOSED) |
| Adaptive weights | `UserAdaptiveWeight` | Laravel | Implicit (turunan) | Proporsional counts (belum berambang) | Tersimpan s/d reset | §3.1 | Lihat (GET) + reset (DELETE) | Bucket agregat minimum (PROPOSED §8) |

Prinsip yang ditegakkan tabel ini: **tidak menyimpan ≠ menolak**; memilih/menyimpan ≠ menyukai tiap atributnya. Sinyal lemah tidak pernah dipromosikan menjadi preferensi eksplisit.

## 5. Explicit vs Implicit Profile

Lima tingkat dengan prioritas menurun (semakin rendah semakin tidak berwenang; label huruf adalah label kategori tetap, urutan daftar adalah prioritas):

1. **Hard constraints sistem** (eligibility, verification, keamanan material, **termasuk avoided materials eksplisit sebagai hard rule**) — bukan preferensi lunak; selalu di atas semuanya. Tak ada lapisan bawah yang dapat melonggarkannya.
2. **A. Explicit profile** (`ComfortProfile`) — sumber utama preferensi sadar (preferred materials/colors, fit, triggers, strict flags). Di dalam batas lapisan 1, ia tidak pernah ditimpa lapisan bawah; strict flags beroperasi sebagai hard filters profil di dalam lapisan 1.
3. **D. Adaptive profile** (`UserAdaptiveWeight`) — ringkasan turunan; hanya memengaruhi *urutan* lunak, dapat di-reset/ dikoreksi, tidak mengubah A.
4. **B. Recommendation history** (`Outfit` + request context) — catatan kejadian; bahan baku analisis, bukan preferensi.
5. **C. Feedback/interactions** (`Feedback`, `RecommendationInteraction`) — kejadian bermakna kontekstual; menjadi bahan lapisan D **melalui** aturan agregasi §6, tidak langsung menjadi preferensi.

Hubungan: D diturunkan dari C (+snapshot atribut); B/C merujuk outfit yang sama; A berdiri sendiri. Interaksi sekali jalan mengubah C dan D-sebagian (§3.1), tetapi **tidak** pernah mengubah A — pemisahan ini adalah invarian desain yang sudah hidup di kode dan dipertahankan.

## 6. Proposed Adaptive Signal Rules

> Angka di bawah adalah **PROPOSED** untuk kalibrasi (data interaksi nyata + persetujuan pemilik), bukan fakta atau janji performa. Implementasi adaptif Laravel saat ini (§3.1) tetap berlaku untuk ranking internal Laravel; gerbang berikut mengatur **apa yang boleh menyeberang ke Python** dan interpretasinya di sana.

### 6.1 Tingkat bukti (evidence tiers) — urutan evaluasi eksplisit

Untuk tiap `(attribute_type, attribute_value)` material di Laravel, tier ditentukan dengan urutan yang mengikat (langkah pertama yang cocok menang):

1. **Conflicting?** `pos ≥ 3` **dan** `neg ≥ 3` (PROPOSED) → **Conflicting**: tidak pernah dikirim, apa pun dominasi sesaatnya.
2. **Recency?** `last_interacted_at` di luar jendela segar PROPOSED (§7) → **Stale/Insufficient**: tidak dikirim.
3. **Minimum evidence?** `pos+neg < 5` (PROPOSED; lebih konservatif daripada gerbang 3 pada draf awal) → **Insufficient/Weak**: tidak dikirim.
4. **Dominasi:** `pos/total ≥ 80%` → **Strong positive**; `neg/total ≥ 80%` → **Strong negative**; selain itu → **Weak** (tidak dikirim).

| Tier | Kriteria PROPOSED (setelah urutan di atas) | Perlakuan di Python (bila disetujui) |
|---|---|---|
| Conflicting | pos≥3 dan neg≥3 | Tidak dikirim; explicit profile yang memutuskan |
| Insufficient | total <5, atau stale | Tidak dikirim (diperlakukan tanpa sinyal) |
| Weak | total ≥5, dominasi <80% | Tidak dikirim — jangan mendorong ranking |
| Strong positive | total ≥5 dan pos ≥80% | Bucket `positive` (boost lunak, di bawah explicit preferred) |
| Strong negative | total ≥5 dan neg ≥80% | Bucket `negative` (penurunan lunak; **tidak** menjadi eksklusi) |

**Dasar hitung (terverifikasi dari `applySnapshotDelta`):** `consecutive_negative_count` adalah **subset** dari `negative_count` — interaksi negatif menaikkan keduanya bersamaan, interaksi positif menaikkan `positive_count` dan mereset streak ke 0. Karena itu streak **tidak pernah ditambahkan** ke total evidence:

```text
total_evidence  = positive_count + negative_count
positive_ratio  = positive_count / total_evidence
negative_ratio  = negative_count / total_evidence
```

Contoh penerapan urutan §6.1 (ambang tetap PROPOSED):

| pos | neg | streak | total | Hasil tier | Alasan |
|---|---|---|---|---|---|
| 4 | 1 | 0 | 5 | **Strong positive** | Lolos minimum (5); `positive_ratio=0.8` memenuhi dominasi inklusif |
| 1 | 4 | 4 | 5 | **Strong negative** | Lolos minimum; `negative_ratio=0.8` (streak konsisten, tetapi bukan penentu) |
| 3 | 3 | 1 | 6 | **Conflicting** | Langkah 1 menang lebih dulu (`pos≥3` dan `neg≥3`) — tidak dikirim apa pun dominasinya |
| 0 | 4 | 3 | 4 | **Insufficient** | Streak 3 **tidak** melewati minimum evidence 5 (PROPOSED) |

**Negative streak:** hanya indikator tambahan di dalam tier yang sudah lolos minimum (penguat konsistensi), sejalan dengan percepatan langkah aktual di Laravel (§3.1) tanpa menciptakan jalan pintas baru. Tiga penolakan beruntun dalam satu sesi konteks dapat berkorelasi (outfit yang sama) sehingga bukan bukti sekuat lima interaksi beragam.

Angka `3/5/80%` adalah titik awal kalibrasi yang disengaja konservatif: satu interaksi tidak mengubah apa pun lintas batas (memperbaiki celah §3.2 untuk jalur Python tanpa mengubah perilaku internal Laravel yang sudah terpasang).

### 6.2 Recency, konsistensi, dan batas pengaruh

- **Recency (PROPOSED):** bucket hanya dikirim bila `last_interacted_at` berada dalam jendela segar yang dikalibrasi (mis. 90 hari pertama — angka kalibrasi, bukan fakta). Bobot basi tidak menyeberang; ini menerapkan peluruhan di *pintu keluar* tanpa mengubah penyimpanan Laravel.
- **Konsistensi:** dominasi dihitung dari counts kumulatif; streak negatif aktual (≥3 mempercepat langkah) dipakai sebagai penguat tier negatif, bukan sebagai pemicu terpisah.
- **Batas pengaruh:** bucket adaptif **tidak pernah** mengalahkan (a) hard exclusion avoided, (b) boost explicit preferred. Di dalam scoring Python kelak, magnitudenya harus di bawah boost eksplisit (urutan prioritas persis) — nilai pasti adalah keputusan implementasi Stage 5, dicatat di sini sebagai batas, bukan angka final.
- **Perubahan preferensi pengguna:** mengedit explicit profile tidak menghapus bobot adaptif (perilaku aktual reset terpisah) — adaptif basi yang bertentangan dengan explicit baru dinetralkan oleh aturan override (§3.1 untuk negatif; untuk bucket Python: explicit yang sama → bucket dibuang).
- **Satu interaksi ≠ permanen:** dijamin oleh gerbang tier (insufficient tidak menyeberang) + Laravel tetap pemilik bobot penuh untuk ranking internalnya.

## 7. Confidence and Recency

Skor keyakinan sinyal saat ini hanya dapat dibaca dari pasangan counts (`positive_count`, `negative_count`, `consecutive_negative_count`) dan `last_interacted_at`. Desain memanfaatkannya tanpa skema baru:

- **Confidence** ≈ kekuatan tier §6.1 (kategori, bukan probabilitas).
- **Recency** ≈ kebaruan `last_interacted_at` relatif terhadap jendela segar PROPOSED.
- Keduanya dihitung **di Laravel** saat membentuk bucket; Python menerima hasil kategoris saja (positif/negatif/tidak ada), sehingga versi algoritme Python tak perlu menyimpan riwayat waktu.

## 8. Laravel–Python Data Boundary

| Sinyal | Tetap di Laravel | Dikirim ke Python | Alasan & konsekuensi |
|---|---|---|---|
| Preferred/avoided materials (effective terms) | Sumber tersimpan | **Ya** (B-1 approved, sudah berjalan) | Python menormalisasi ulang resolved-only; tanpa ini ranking tak punya sinyal eksplisit |
| Adaptive material buckets (tier §6) | Bobot & counts penuh tetap Laravel | **PROPOSED kelak**: hanya `{term, bucket}` untuk yang Strong | Konsekuensi positif: personalisasi tak langsung; risiko: bucket basi/ambigu — dimitigasi gerbang tier+recency; **tidak** diimplementasikan pada tahap desain ini dan butuh ekstensi `PreferenceInput` tersendiri |
| Preferred colors / fit / triggers / breathability / harga | Seluruhnya | Tidak | Engine v1 material-only; mengirimnya sekarang menambah data tanpa pemakai (melanggar minimisasi) |
| Adaptive weights mentah (angka bobot, counts) | Seluruhnya | Tidak | Angka mentah mengundang kalibrasi silang & membocorkan intensitas riwayat; bucket cukup |
| Feedback (`Feedback`, reason_tags) | Seluruhnya | Tidak | Justifikasi pasca-pakai; agregasi masa depan cukup dinyatakan sebagai bucket terhitung |
| Recommendation interactions (mentah) | Seluruhnya | Tidak | Riwayat mentah = data perilaku penuh; tak diperlukan untuk ranking |
| Outfit/top context, cuaca, aktivitas | Seluruhnya | Tidak | Urusan assembly Laravel (dokumen Stage 4.3); Python menerima kandidat saja |
| User ID/email/nama/session | Seluruhnya | **Tidak pernah** | Kontrak sudah melarang; pertahankan |
| Saved/not-saved outfit | Seluruhnya | Tidak | Ketiadaan simpanan bukan penolakan (§4) |

Kontrak v1 **tidak diubah** oleh desain ini: tidak ada bidang adaptif baru hingga keputusan B-adaptif disetujui dan dinyatakan sebagai revisi kontrak tersendiri. Python tetap stateless; Laravel sumber kebenaran profil.

## 9. O-2 Hybrid Score Fusion Decision

**Status: APPROVED (arah desain, pemilik proyek pada Stage 4.2.5/4.4-finalisasi).** Metode normalisasi, bobot, dan formula agregasi di §10–§12 tetap **PROPOSED** — keputusan ini menyetujui *arsitektur* fusion, bukan angkanya.

### 9.1 Pembagian tanggung jawab fusion

| Komponen | Owner |
|---|---|
| Material relevance & normalisasi material | Python |
| Color/fit/trigger/breathability/price preference | Laravel |
| Adaptive preference | Laravel |
| Outfit composition & final outfit ranking | Laravel |
| Hybrid score fusion (normalisasi + kombinasi) | Laravel |
| Hard eligibility & safety validation | Laravel |

Alur: Laravel memfilter kandidat (hard) → Python meranking material → Laravel memvalidasi respons → Laravel menghitung sinyal lunak miliknya → **normalisasi** → **fusion per produk** → **agregasi outfit** → ranking & validasi akhir Laravel. Python tidak menyusun outfit, tidak menyimpan apa pun, dan tidak menerima sinyal lunak Laravel.

Formula konseptual (bukan kontrak angka final):

```text
S_product = w_python * S_python_normalized + w_laravel * S_laravel_normalized
S_outfit  = aggregate(S_product_1, ..., S_product_n)   (+ bonus konteks & harmony Laravel yang sudah ada)
```

### 9.2 Mengapa bukan A atau C (penutup analisis)

Opsi A (dua otoritas urutan) ditolak: pool Python dapat dibalik diam-diam oleh skor outfit internal sehingga tidak dapat dijelaskan. Opsi C (Laravel dominan, Python sekunder) ditolak: meniadakan manfaat engine. B menang karena `rankOutfits` aktual **sudah** mengagregasi skor per-produk — fusion mengganti komponen produknya dengan sumber penjelasan yang tunggal dan teruji, sambil mempertahankan gate, konteks cuaca, harmony, dan persistensi Laravel apa adanya.

### 9.3 Referensi yang benar-benar digunakan (level prinsip, terverifikasi pada sumber asli)

- **LightFM** (Kula, 2015; arXiv:1507.08439): model hybrid content-collaborative; fitur metadata membantu sparsity/cold-start. *Adaptasi SkinFit:* hanya prinsipnya yang dipakai — sinyal konten (material, milik Python) dan sinyal preferensi (milik Laravel) memang sumber yang berbeda dan saling melengkapi; **bukan** implementasi embedding LightFM.
- **Microsoft Recommenders** (ACM 2020): praktik terbaik evaluasi — offline tuning tidak menjamin korelasi online, reproducibility & pemisahan data penting. *Adaptasi:* protokol kalibrasi §11 (split temporal, metrik ranking + coverage, perubahan versi terkendali); tidak ada kode yang disalin.
- **RankFM, Personal RecSys, IBM Interactive Recommendation through Dialogue, IJCAI 2015 (perubahan preferensi)** yang disebut pemilik: tidak diverifikasi klaim spesifiknya pada sesi ini sehingga **tidak** dipakai sebagai landasan angka/pilihan apa pun di dokumen ini; prinsip recency/drift yang relevan sudah tercakup oleh gerbang §6–§7 berbasis source aktual Laravel.

## 10. Score Normalization

Karakteristik aktual (dari source, bukan asumsi):

| Komponen | Rentang & makna aktual |
|---|---|
| Python `S_python` | Diskret ter-anchor `{0.3, 0.5, 0.8}` oleh konstruksi engine v1; sudah skala tetap per-request (bukan pool-statistik) |
| Laravel `scoreSingleProduct` | Jumlah tak terbatas: `tier_bonus` (terverifikasi **1000**) + material (skala 20 × bobot kontak 0.25–1.0) + penalti (−10/−2) + adaptif (clamp ±3) + warna `+3` + harga `+3/−5` + fit `+2` + trigger `−2` |
| Laravel outfit (`rankOutfits`) | Rata-rata skor produk + bonus konteks 5 + harmony |

Fusion mentah tanpa normalisasi **tidak sah**: tier bonus 1000 akan menenggelamkan kedua sinyal lain, dan skala material Laravel (≤20) akan menenggelamkan Python (≤0.8).

| Metode | Penilaian terhadap implementasi aktual |
|---|---|
| Per-request min-max | **Ditolak untuk fusion:** pool-dependent (skor produk sama berubah arti antar-request), dan tier 1000 mendominasi rentang |
| Z-score per pool | **Ditolak untuk v1:** juga pool-dependent, sensitif outlier (tier), tak stabil saat pool kecil |
| Rank-based | Alternatif sah, tetapi skor Python yang diskret (3 nilai) menghasilkan banyak seri yang dipecah arbitrer oleh rank; magnitudo hilang |
| **Fixed-anchor scaling (PROPOSED)** | **Direkomendasikan:** Python dipakai apa adanya (sudah fixed `[0,1]`); komponen lunak Laravel dibagi skala maksimumnya yang **terdeklarasi dari konstanta config aktual** lalu di-clamp `[0,1]`. Stabil antar-pool dan antar-versi selama konstanta dibekukan per `algorithm_version` |

Rekomendasi rancangan (PROPOSED, bukan angka kontrak): `S_laravel_normalized` dibangun **hanya dari subskor lunak** (warna, harga lunak, fit, adaptif, trigger) — `tier_bonus` dan komponen material **dikeluarkan** dari subskor: tier **tidak** masuk subskor lunak melainkan memerlukan aturan urutan tersendiri (§10.1) — menempatkannya sebagai kunci leksikografis terpisah adalah *perubahan perilaku* dari aktual (lebih ketat), bukan kesetaraan, sehingga berstatus keputusan terbuka O-7; material dihitung sekali oleh Python (menghindari hitung-ganda). Produk tanpa material/fit/harga: kontribusi komponen itu `0` + `missing_data` tercatat (perilaku aktual Laravel) — normalisasi tidak pernah mengarang nilai pengganti.

### 10.1 Verification Tier — Perilaku Aktual vs Rancangan (klarifikasi 4.4.1)

**Aktual (terverifikasi `V2EligibilityGate` + `rankOutfits`):**

- Produk `verified_eligible` **dan** `formal_verification_status=ratified` → `is_verified=true`, `tier_bonus=1000` (config). `valid_unverified` → eligible, `tier_bonus=0`. Status lain/gagal ratifikasi → **tidak eligible** (fail-closed, keluar pool).
- Tier bukan kunci leksikografis dan bukan tie-breaker: bonus masuk **skor produk**, lalu skor outfit adalah **rata-rata** skor anggota (+ bonus konteks + harmony). Satu anggota `valid_unverified` dalam outfit 2-produk menurunkan rata-rata sebesar ±500 — efeknya ter-DILUSI oleh ukuran outfit, dan selisih ini jauh melampaui komponen lunak (maks puluhan), sehingga secara praktis outfit terverifikasi-inklusif selalu menang atas yang tidak, *kecuali* variabel ukuran outfit ikut bermain (one_piece terverifikasi rata-rata 1000+ mengalahkan pasangan campuran ±500).
- Dua outfit dibandingkan oleh `internal_score` menurun, lalu tie-break string product_id terurut (selisih <1e-9). Jadi perbedaan komposisi verification menentukan urutan **melalui aritmetika rata-rata**, bukan aturan tier tersendiri.
- Agregasi status outfit saat persistensi bersifat biner-konservatif (bukan rata-rata): `verification_status = verified_eligible` hanya bila **semua** anggota terverifikasi, selain itu `valid_unverified`.

**Diinginkan (batas keamanan):** tier tak boleh terlarut menjadi isyarat numerik samar; outfit yang memuat anggota belum terverifikasi harus selalu dapat dibedakan dan dijelaskan sebagai demikian, dan tidak ada bonus numerik yang menutupi fakta statusnya.

**Perbedaan & rekomendasi (PROPOSED, keputusan O-7 di §17):** mempertahankan bonus-dalam-rata-rata menjaga kontinuitas perilaku, tetapi berarti fusion §10 (yang mengeluarkan tier dari subskor lunak) **wajib** mengekspresikan ulang urutan tier secara eksplisit — pilihannya (a) kunci leksikografis kelas-tier outfit sebelum skor gabungan (lebih ketat dari aktual), atau (b) bonus tier terpisah yang tetap di luar skala ternormalisasi dengan nilai terkalibrasi. Desain ini **tidak** memilih di antara keduanya pada tahap klarifikasi ini; melihat `tier` hanya sebagai tie-breaker ditolak karena tidak mewakili dominasi ±1000 aktual.

Risiko distribusi: fixed-anchor bergantung konstanta config; mengubah konstanta = mengubah makna `S_laravel_normalized` sehingga wajib menaikkan versi fusion/algorithm dan mengkalibrasi ulang (§11).

## 11. Weight Calibration

`w_python`/`w_laravel` **tidak ditetapkan pada tahap desain ini** (semua nilai awal, termasuk `0.5/0.5`, berstatus PROPOSED sebagai titik awal harness evaluasi saja — bukan rekomendasi nilai).

Protokol kalibrasi yang dirancang:

1. **Label yang dibutuhkan:** penilaian relevansi manusia per (pengguna, kandidat) atau interaksi nyata yang ditinjau sebagai proksi terbatas — tanpa ini, bobot tidak dapat dikalibrasi secara bertanggung jawab (selaras kebijakan evaluasi `docs/architecture.md`: tanpa human labels tidak ada klaim efektivitas).
2. **Split:** temporal (latih/kalibrasi dari interaksi sebelum titik waktu, uji setelahnya) agar recency & drift dinilai jujur — mengikuti pelajaran evaluasi Microsoft Recommenders bahwa offline tuning tidak otomatis berlaku online.
3. **Pencarian:** grid sederhana atas simpleks `w_python ∈ [0,1]` (langkah kasar lalu halus di sekitar optimum), metrik ranking (mis. NDCG@k) **disertai coverage@k** agar ranking tak lengkap tidak dihukum/diampuni secara diam-diam.
4. **Deteksi dominasi:** untuk tiap request uji, hitung pangsa varians tiap komponen dalam skor gabungan; alarm bila satu komponen secara konsisten menentukan > ambang pangsa yang disepakati (PROPOSED — ambangnya sendiri perlu ditetapkan pemilik).
5. **Stabilitas:** bobot dibekukan per `algorithm_version`; perubahan apa pun menaikkan versi, diuji ulang terhadap holdout temporal, dan dapat di-rollback ke versi sebelumnya. Tidak ada penalaan daring diam-diam.

Tanpa langkah 1–3, bobot apa pun yang dipilih adalah tebakan — dokumen ini sengaja tidak memilihnya.

## 12. Outfit Score Aggregation

| Kandidat | Mekanisme | Risiko utama |
|---|---|---|
| Mean anggota | (Aktual Laravel hari ini.) | Satu anggota lemah tersembunyi di balik yang kuat |
| Weighted mean | Berbobot per slot | Tak ada dasar bobot slot yang terkalibrasi; bias slot |
| Minimum anggota | Outfit selemah anggota terlemahnya | Bias melawan outfit 3-slot (minimum dari lebih banyak undian cenderung lebih rendah); mengabaikan kualitas mayoritas |
| Mean + guardrail minimum | Mean sebagai urutan utama; outfit dengan anggota di bawah lantai diberi flag/penalti | Kompleksitas kecil; lantai butuh kalibrasi |

**Rekomendasi baseline (PROPOSED): pertahankan mean** — kontinuitas dengan `rankOutfits` aktual (`avgScore` + bonus konteks + harmony), bias jumlah slot netral, dan dapat diaudit. Limitasinya dinyatakan terus terang: outfit dengan satu produk lemah (yang sudah lolos hard filters, jadi hanya lemah secara lunak) dapat menang karena rata-rata. Guardrail minimum-slot dicatat sebagai kandidat penyempurnaan Stage 5 setelah data kalibrasi ada, bukan bagian v1 fusion. Tie-break aktual (selisih <1e-9 → string product_id terurut) dipertahankan.

## 13. Missing and Invalid Score Handling

| Kondisi | Perilaku terikat |
|---|---|
| Python timeout / tak tersedia | Fallback ke ranking internal Laravel penuh (jalur yang ada hari ini) dengan hard constraints identik; kegagalan dicatat, respons Python tak dipakai sama sekali |
| `409 taxonomy mismatch` | Buang respons, log expected/actual (validator 4.2.5), fallback internal + alert; tidak pernah memakai ranking versi salah |
| Kandidat hilang dari respons (absent id, bukan invalid) | **Ketiadaan id tidak pernah dengan sendirinya membuktikan eksklusi avoided.** Kontrak memang mengizinkan `ranked` menjadi subset sah (engine mengecualikan avoided-match), jadi Laravel wajib **merekonsiliasi** setiap id terkirim: `returned ∪ excluded-by-avoided-terverifikasi-Laravel` harus menjelaskan seluruh inline candidates. Absensi yang dapat dijelaskan avoided → produk itu memang tidak masuk pool (bukan tanpa-sinyal yang diberi skor). Absensi yang **tidak dapat dijelaskan** (tidak avoided menurut evaluasi ulang Laravel, atau Laravel tidak dapat membuktikannya) → respons dianggap tak tepercaya → **fallback penuh**, bukan skor tanpa-sinyal |
| Skor tak hingga / bukan numerik | Tolak respons **utuh** (validator aktual melempar) → fallback; tidak pernah di-clamp diam-diam |
| Produk tanpa material | Skor Python `0.5` netral adalah skor sah (bukan missing score) — masuk fusion normal, tercatat `missing_material_data` di reason codes |
| ID tak dikenal / di luar allowed | Tolak respons utuh → fallback (invarian subset) |
| ID ganda dalam respons | Tolak respons utuh (integrasi wajib memeriksa; validator harness saat ini memeriksa subset+rank sekuensial — pemeriksaan duplikat adalah item integrasi Stage 6) |

Prinsip penutup: invalid atau absent-tak-terjelaskan → buang semua & fallback; absent hanya sah bila terbukti eksklusi avoided oleh evaluasi ulang Laravel; tak satu pun jalur melonggarkan hard constraints.

### 13.1 Invariant rekonsiliasi kandidat (klarifikasi 4.4.1)

Untuk setiap request, invariant yang harus dibuktikan Laravel sebelum memakai respons Python mana pun:

```text
inline_candidate_ids  ==  ranked_ids  ∪  avoided_excluded_ids
```

dengan syarat: irisan kedua himpunan kanan kosong, setiap id di kanan berasal dari `allowed_product_ids`, dan setiap id di `avoided_excluded_ids` terbukti avoided melalui **evaluasi ulang Laravel** (matcher Laravel atas komponen kandidat — bukan asumsi dari ketiadaan di respons). Komplikasi yang harus dijaga: respons Python yang sah secara kontrak dapat *subset* (engine mengecualikan avoided-match), sehingga kekosongan id **tidak pernah** dengan sendirinya membuktikan eksklusi — tanpa rekonsiliasi ini, respons tidak lengkap dan respons korup tampak identik.

| Pemeriksaan | Sudah teruji | Baru di desain ini | Belum diimplementasikan | Butuh Stage 6 |
|---|---|---|---|---|
| ID tak dikenal / di luar allowed | ✅ validator Laravel (unsubmitted) + Python `422` | — | — | — |
| Rank sekuensial & skor finite | ✅ validator Laravel | — | — | — |
| Taxonomy mismatch → tolak | ✅ bridge `409` + validator `9.9.9` | — | — | — |
| Duplikat ID **dalam respons** | Duplikat **request** ✅ (schema Python) | — | ❌ validator harness belum menolak duplikat respons (rank sekuensial sebagian menyamarkan) | **Ya — wajib sebelum integrasi** |
| Rekonsiliasi absent = avoided-excluded terverifikasi | Engine mengeluarkan avoided ✅ (unit Python) | Aturan invariant di atas | ❌ validator belum menghitung ulang avoided Laravel | **Ya — wajib sebelum integrasi** |
| Absent tak terjelaskan → fallback penuh | — | Aturan §13 | ❌ belum ada kode pemanggil | **Ya** |

Status kejujuran: baris tengah adalah **desain**, bukan klaim implementasi; integrasi Stage 6 tidak boleh memakai respons Python sebelum pemeriksaan duplikat-respons dan rekonsiliasi terimplementasi dan teruji.


## 14. User Control and Transparency

| Kemampuan | Backend hari ini | Masih dibutuhkan (desain) |
|---|---|---|
| Melihat preferensi eksplisit | Ya — edit profil me-return tersimpan | — |
| Memahami bobot adaptif tersimpulkan | **Ya** — `GET adaptive-weights` mengembalikan bobot+counts+bounds | Penjelasan bahasa pengguna (UI di luar scope) |
| Mengoreksi kesimpulan salah per-atribut | **Belum** — hanya reset total | Endpoint hapus/koreksi satu `(type,value)` (rekomendasi implementasi berikut) |
| Menonaktifkan personalisasi adaptif | **Belum persisten** (reset lalu interaksi menumbuhkan lagi) | Flag opt-out persisten yang dicek `scoreProduct`/pembentukan bucket |
| Reset bobot adaptif | **Ya** — `DELETE adaptive-weights`, ter-throttle, explicit profile utuh | Audit trail reset (bila diinginkan) |
| Mempertahankan explicit saat adaptif direset | **Ya** — `resetUserWeights` hanya menghapus baris bobot | — |

Prinsip: reset adaptif tidak pernah menyentuh explicit profile (terbukti di kode); koreksi selektif dan opt-out adalah gap yang harus ditutup sebelum sinyal adaptif menyeberang ke Python secara luas.

## 15. Security and Data Integrity

| Risiko | Kondisi aktual → mitigasi desain |
|---|---|
| Adaptif mengalahkan avoided | Mustahil secara struktural: avoided adalah hard filter di kedua repo; adaptif (Laravel) berjalan setelah gate; bucket Python (kelak) tak berhak menghidupkan kembali yang ter-exclude. Override eksplisit-atas-negatif-adaptif sudah ada dan dipertahankan. |
| Sinyal implisit dianggap eksplisit | Ditolak oleh pemisahan §5: bobot turunan tak pernah ditulis ke `ComfortProfile`. |
| Satu penolakan permanen | Di Laravel internal satu interaksi memang menggeser bobot −0.5 (fakta aktual); **lintas batas Python** gerbang tier §6 mencegah satu kejadian menjadi sinyal. Rekomendasi lanjutan (implementasi berikutnya): pertimbangkan ambang minimum juga di konsumsi internal — keputusan pemilik, di luar scope desain ini. |
| Duplikat memperbesar bobot | **Celah aktual:** `recordInteraction` tanpa kunci idempotensi — pengiriman ganda menggandakan delta. Desain: kunci dedupe per interaksi (di luar perubahan kode tahap ini; dicatat sebagai prasyarat sebelum bucket dikirim). |
| Reset tak menghapus pengaruh | Reset menghapus baris bobot sehingga `loadUserWeightMap` kosong → pengaruh adaptif nol pada ranking berikutnya. Riwayat interaksi tetap ada (memang harus), tetapi tak lagi memengaruhi skor. |
| Data mentah ke Python | Dilarang oleh §8; envelope hanya effective terms (+bucket masa depan). |
| Inkonsistensi Laravel↔Python | Pin taxonomy + resolved-only + bucket kategoris menghilangkan ruang divergensi numerik; skor Python disimpan dengan `algorithm_version` (B-4). |
| Tak dapat dijelaskan | Reason codes verbatim + sinyal adaptif yang dipakai dalam satu request harus dapat ditelusurkan kembali ke counts di Laravel (bucket membawa asal-usulnya secara derivatif). |

Semua hard constraints tetap fail-closed: istilah avoided tak ter-resolve → simpan ditolak (aktual); pool tak lolos gate → kosong jujur.

## 16. Proposed Data Flow

1. Pengguna mengedit explicit profile → tersimpan sebagai effective terms (Laravel).
2. Request rekomendasi: Laravel memuat explicit profile + peta bobot adaptif → menjalankan gate & filter awal.
3. Laravel membentuk `RankRequest`: kandidat lolos + effective terms (+, kelak bila disetujui, material buckets adaptif ter-gerbang §6 — kontrak baru tersendiri).
4. Python meranking produk (deterministik) dengan penolakan hard avoided.
5. Laravel memvalidasi respons (subset, taxonomy, validator 4.2.5) → pool per kategori mengikuti urutan Python.
6. Laravel menyusun & meranking outfit (hybrid fusion APPROVED §9–§12: komponen skor anggota dari Python tergabung dengan sinyal lunak Laravel; hard gates tak berubah).
7. Pengguna berinteraksi/menyimpan/memberi feedback → interaksi & feedback tersimpan di Laravel; bobot adaptif diperbarui oleh service yang ada (dengan dedupe kelak).
8. Pengguna dapat melihat bobot & me-resetnya kapan saja; explicit profile tak tersentuh.

## 17. Open Decisions

| ID | Keputusan | Dibutuhkan untuk |
|---|---|---|
| P-1 | Formula agregasi outfit final (arah hybrid fusion sudah APPROVED; mean baseline PROPOSED §12) | Stage 6 integrasi |
| P-2 | Gerbang tier §6 (ambang counts/dominasi/jendela recency) — angka awal 3/5/80%/90 hari | Pengiriman bucket adaptif apa pun |
| P-3 | Bidang kontrak adaptif baru di `PreferenceInput` (bentuk bucket) | Perubahan skema — persetujuan eksplisit |
| P-4 | Idempotency interaction ID di jalur pencatatan Laravel | Integritas bobot sebelum menyeberang |
| P-5 | Opt-out persisten + koreksi per-atribut (UI/backend) | Kontrol pengguna penuh (§14) |
| P-6 | Apakah feedback terpakai (`comfortable/uncomfortable`) menjadi sinyal adaptif | Definisi sinyal masa depan |
| O-7 | Urutan verification tier dalam fusion: bonus-dalam-rata-rata (aktual) vs kunci leksikografis kelas-tier outfit (§10.1) | Kontrak ordering fusion Stage 6 |

## 18. Risks and Limitations

- Bobot adaptif Laravel hari ini langsung berpengaruh internal tanpa ambang/decay/dedupe — kualitas sinyalnya hanya sebesar itu; desain lintas-batas menambalnya dengan gerbang, tetapi isu internal tetap keputusan implementasi terpisah.
- Bucket adaptif yang salah (bila ambang kalibrasi meleset) dapat menggeser ranking secara senyap; mitigasi: hanya bucket Strong yang menyeberang + explicit selalu menang.
- Dua sistem skor (Laravel internal & Python) hidup berdampingan selama transisi; arah fusion sudah dibekukan (O-2 APPROVED) tetapi formula agregasi (P-1) belum terkunci — risiko inkonsistensi urutan nyata sampai P-1 diputuskan, alasannya Stage 6 tak boleh dimulai sebelum P-1.
- Status tahap: **COMPLETE WITH LIMITATIONS** — pemetaan sinyal, pemisahan profil, aturan adaptif terpropose dengan angka berlabel PROPOSED, batas data, O-2 hybrid fusion APPROVED sebagai arah (formula/bobot tetap PROPOSED), kontrol pengguna, dan keamanan dirancang di atas implementasi aktual; limitasi = belum ada sinyal adaptif menyeberang (memang desain), celah §3.2 menunggu tahap implementasi, dan P-1 (formula) serta P-2..P-6 menunggu persetujuan/kalibrasi pemilik. Tidak ada perubahan kode pada tahap ini.

## 19. Recommendation for Stage 5

1. Bekukan P-1 (formula agregasi §12) dan P-2 (ambang) terlebih dahulu — keduanya mengunci bentuk kontrak adaptif bila disetujui.
2. Stage 5 lalu dapat: (a) menambahkan bucket adaptif material ke `PreferenceInput` sebagai revisi kontrak teruji, (b) memakai percentage/section secara bertahap dengan parity terhadap matcher Laravel, (c) mengevaluasi dengan labels manusia — tanpa klaim efektivitas sebelum itu.
3. Perbaiki celah implementasi §3.2 (dedupe interaksi, opt-out, koreksi selektif) sebagai pekerjaan Laravel tersendiri sebelum bucket menyeberang dalam skala besar.
