# Stage 5.7 — Offline Inference Evaluation & Shadow Integration Design

Evaluasi offline atas AI User Profile Inference (Stage 5.2–5.6) dan desain shadow integration. **Semua angka di dokumen ini berasal dari fixture sintetis yang diberi label sintetik secara eksplisit** — tidak ada data pengguna nyata yang dipakai, dan tidak ada metrik kualitas (Precision/Recall/NDCG/MAP) yang diklaim di mana pun.

## 1. Executive Summary

Hierarki temuan, dari paling ke paling tidak pasti:

1. Perilaku inferensi **deterministik dan dapat direproduksi** dari agregat yang sama; transisi bucket mengikuti gerbang konflik→recency→minimum→dominasi secara konsisten pada seluruh skenario teruji.
2. Pada 12 bucket sintetis tetap, konfigurasi awal (5/0.8/90d) menerbitkan **5 bucket strong** (3 positif, 2 negatif) dengan 2 conflicting, 2 insufficient, 1 weak, 2 stale — tetapi sweep 48 kombinasi mengubah jumlah itu menjadi **2–8**. Ambang yang "menghasilkan lebih banyak bucket" bukanlah bukti kualitas.
3. Penambahan inferred preferences sebagai sinyal lunak **mengubah urutan** eksperimental secara terukur (4 posisi berubah, 3 pasangan discordant pada skenario katalog sintetis 5-produk) tanpa melanggar satu pun hard constraint (avoided tetap absen di kedua kondisi) — tetapi perubahan urutan bukanlah bukti perbaikan.
4. Shadow mode dirancang sebagai perhitungan offline murni (flag default OFF, respons pengguna tak berubah) dan terimplementasi sebagai harness library — **belum** terhubung ke endpoint produksi.

Rekomendasi akhir (§17): inferred preferences **layak untuk shadow evaluation lanjutan** setelah kalibrasi ambang dengan data nyata berlabel; belum layak sebagai sinyal ranking produksi.

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status | 50 baris (3 modified teammate + penghapusan `data-pipeline/` pihak lain + untracked Stage 4/5) | 11 entri untracked teratas |
| Komponen terkait | `PreferenceAdaptationService`, `V2RecommendationService`, ekstraktor, klien profil, rekonsiliasi snapshot | rank engine, inference contract, reconciliation, experiments |

## 3. Dataset Inventory

| # | Dataset | Isi & ukuran terukur | Boleh dipakai untuk |
|---|---|---|---|
| A | Katalog terpadu ASOS/WFC (`result_unified_data_v2.json`, hanya dibaca) | **29.097 produk unik** (ASOS 27.148, WFC 1.949); 35.102 sections, 52.772 komponen material; kategori one_piece/top/outer/bottom/shoes; 55 produk tanpa material | Audit katalog & fixture kandidat; **bukan** dataset interaksi |
| B | Fixture interaksi sintetis (`tests/fixtures/experiments/synthetic_interactions.json`, `metadata.synthetic=true`) | 13 baris (12 sesi unik + 1 redelivery duplikat), 2 pengguna sintetis | Test pipeline (dedupe, label, split) |
| C | Data interaksi pengguna nyata | **Tidak tersedia sebagai dataset eksperimen** — tabel Laravel ada di lingkungan dev lokal tetapi tidak diekspor pada tahap ini dan bukan ground truth | NOT EVALUABLE untuk kualitas |
| D | Snapshot inferred aktual | Belum ada baris produksi (persistensi baru tersedia sebagai service; tidak ada pemanggil) | NOT EVALUABLE |
| E | Explicit preferences | Tersimpan di `ComfortProfile` Laravel; tidak diekspor dalam evaluasi ini | Hanya sebagai konteks skenario konflik |

Perbedaan tegas yang dijaga di seluruh dokumen ini: A adalah katalog (bukan interaksi), B adalah sintetis (bukan perilaku), C belum tersedia, D belum terisi, E adalah kebenaran pengguna yang tidak pernah ditimpa inferensi.

## 4. Dataset Limitations

- Tidak ada label relevansi manusia di repository mana pun: metrik kualitas ranking (Precision@K, Recall@K, NDCG@K, MAP, akurasi) **tidak dihitung dan tidak diklaim**.
- Metadata paparan (kandidat yang benar-benar ditampilkan & peringkatnya) tidak direkam terstruktur di Laravel → bias seleksi tidak dapat dikoreksi.
- Notebook Stage 4.4 yang sudah ada adalah simulasi desain (sensitivitas ambang, duplikasi, sesi) — dikutip sebagai bukti desain, bukan sebagai hasil production.
- RecBole dan LensKit tidak terpasang; evaluasi sesi ini memakai harness Python murni yang dibangun untuk tujuan ini.

## 5. Inference Behavior Evaluation

Distribusi outcome pada 12 bucket sintetis tetap (5 umum minimum... tabel evidence di `tests/test_offline_evaluation.py` + skrip simulasi sesi ini), konfigurasi awal PROPOSED (5 / 3 / 0.8 / 90 hari):

| Outcome | Jumlah |
|---|---|
| `emitted` (strong) | 5 (3 positif, 2 negatif) |
| `conflicting` | 2 |
| `insufficient` | 2 |
| `weak` | 1 |
| `stale` | 2 |
| `suppressed_by_explicit` | 0 (skenario terpisah menguncinya; lihat §7) |
| **Total evidence rows** | **12** |

Konfidence tier pada seluruh bucket yang diterbitkan adalah kategoris `strong` (bukan skor terkalibrasi); bukti yang tidak mencapai Strong sama sekali tidak terepresentasi sebagai bucket.

## 6. Inference Stability Evaluation

- **Deterministik:** request identik → respons identik (teruji dua run, equality penuh model).
- **Stabilitas arah:** menambah evidence positif pada bucket yang sudah strong mempertahankan arah yang sama (teruji); mengencerkan dominasi melewati ambang menghilangkan bucket secara terprediksi (bukan membalik arah).
- **Konflik:** sel yang seimbang tidak pernah diterbitkan (gerbang pertama selalu menang).
- **Kebocoran konteks:** bucket kuat hanya muncul pada konteksnya; konteks cold yang kurus tidak melahirkan bucket apa pun, dan rollup general adalah representasi alternatif terpisah — bukan penjumlahan ganda.
- **Temporal:** evidence sesudah cutoff ditolak pada kontrak; evidence lama melewati recency menjadi stale, bukan diterbitkan.
- **Explicit precedence:** bucket yang bertentangan dengan explicit selalu ter-suppress (dua arah, termasuk via alias taxonomy).

Stabilitas ini adalah properti aturan, bukan bukti akurasi prediktif — dibedakan secara eksplisit di kesimpulan.

## 7. Explicit vs Inferred Conflict Evaluation

Skenario yang terverifikasi sebagai tests:

| Skenario | Hasil |
|---|---|
| Explicit preferred cotton; inferred negatif cotton (evidence kuat) | Bucket disuppress (`suppressed_by_explicit`) |
| Explicit avoided polyester; inferred positif polyester | Disuppress |
| Explicit avoided via alias `Katun`; inferred positif cotton | Disuppress (resolusi taxonomy, bukan kecocokan string mentah) |
| Explicit diubah setelah snapshot dibuat | Supresi berlaku pada batch sukses berikutnya; snapshot tidak diaktifkan kembali otomatis |
| Explicit dihapus setelah supresi | Snapshot tetap suppressed sampai batch sukses berikutnya menerbitkan ulang bucket-nya |
| Explicit tak beririsan dengan evidence | Tak ada efek (precedence hanya atas term yang relevan) |

## 8. Context Evaluation

- Bucket cuaca `hot/cold/mild/unknown` tetap terpisah; `unknown` tidak pernah digabung ke konteks default mana pun.
- Preferensi spesifik-konteks (mis. cotton hanya kuat di hot) tidak digeneralisasi: agregat lintas konteks hanya ada sebagai rollup general yang terpisah dan harus memenuhi gerbang buktinya sendiri.
- Aktivitas adalah dimensi kunci kedua (`activity_bucket`, default `any`) — inferensi tidak mencampur bucket aktivitas yang berbeda.

## 9. Offline Ranking Comparison

Metodologi: kandidat sintetis yang sama (5 produk material tunggal/campuran) diranking dua kali dengan engine versi produksi yang sama — baseline persis apa adanya, dan eksperimental = baseline + penyesuaian lunak `±0.10` per bucket inferred yang cocok (hanya atas produk yang sudah ada di respons baseline; hard exclusions baseline diwarisi).

Hasil terukur pada skenario sesi ini:

| Metrik perubahan | Nilai |
|---|---|
| Urutan baseline | prod-a, prod-b, prod-c, prod-d, prod-e (semua 0.5 seri, tie-break ID) |
| Urutan eksperimental | prod-a (0.6), prod-c (0.5), prod-d (0.5), prod-e (0.5), prod-b (0.4) |
| `top_changed` | false |
| Posisi berubah | 4 dari 5 |
| Pasangan discordant (Kendall inversi) | 3 |
| Produk avoided muncul di eksperimental | **0** |

Ini mengukur **perubahan**, bukan perbaikan: tanpa ground truth tidak ada klaim kualitas yang dapat ditarik dari pergeseran urutan ini. Constraint yang dapat diperiksa secara rule-based semuanya lolos pada kedua kondisi (subset invariant, avoided absen, skor valid, deterministik).

Sensitivitas bobot lunak: dengan bucket yang sama, menaikkan magnitudenya hanya memperbesar pengurutan ulang yang sama secara monoton — tidak ada nilai yang dipilih atas dasar ini (tetap keputusan kalibrasi berikutnya).

## 10. Shadow Integration Design

Dirancang (dan sebagian terimplementasi sebagai harness library `shadow_compare`):

```text
Request pengguna
  -> ranking baseline (respons resmi — tidak berubah)
  -> [flag OFF (default)] selesai; tidak ada perhitungan eksperimental
  -> [flag ON] hitung ranking eksperimental dari inferred buckets yang sama
       -> bandingkan offline (posisi berubah, discordant pairs, pelanggaran)
       -> hasil eksperimental hanya ke kanal observasi terpisah
  -> Respons pengguna SELALU baseline
```

Sifat yang ditegakkan struktur: OFF berarti nol dampak (objek respons identik, teruji); ON tidak pernah mengubah respons yang dikembalikan; kegagalan eksperimental tidak dapat menggagalkan baseline karena perhitungannya pasca-hoc dan terisolasi; tidak ada persistensi outfit yang berubah; telemetri eksperimental (bila kelak dihubungkan) harus tanpa PII/riwayat mentah, hanya delta ranking agregat. Pemasangan flag ini **ke endpoint HTTP** adalah pekerjaan tahap berikutnya yang disengaja tidak dilakukan di tahap evaluasi ini — harness library membuktikan semantiknya tanpa menyentuh jalur produksi.

## 11. Quantitative Results

| Ukuran | Nilai terukur |
|---|---|
| Evidence rows (sintetis) | 12 |
| Strong (min5/dom0.8/rec90) | 5 (3+, 2−) |
| Conflicting / Insufficient / Stale / Weak | 2 / 2 / 2 / 1 |
| Rentang strong pada sweep 48 kombinasi | 2–8 |
| Perubahan posisi ranking eksperimental | 4/5 posisi, 3 pasangan discordant, top tak berubah |
| Pelanggaran constraint pada eksperimental | 0 |

## 12. Rule-Based Results

Seluruh invarian rule-based terpenuhi pada kedua kondisi ranking: subset output ⊆ input, avoided absen, skor finite dalam [0,1], precedence explicit selalu di atas inferred, determinisme penuh, dan konteks tak bocor menjadi general tanpa gerbang rollup.

## 13. Synthetic Evaluation Results

Seluruh hasil §5–§9 bersifat sintetis (counts dan kandidat buatan tangan berlabel sintetis). Mereka membuktikan perilaku mekanisme — bukan distribusi pengguna nyata, bukan kualitas rekomendasi, dan tidak boleh dikutip sebagai bukti performa.

## 14. Real Data Evaluation Results

**NOT EVALUABLE.** Tidak ada dataset interaksi pengguna nyata yang tersedia untuk evaluasi pada tahap ini di kedua repository (tabel interaksi Laravel berisi data dev/pilot yang tidak boleh diperlakukan sebagai perilaku produk; tidak ada ekspor yang dilakukan). Metrik kualitas apa pun karenanya tidak dilaporkan — bukan karena nol, tetapi karena tidak ada yang dapat diukur secara sah.

## 15. Known Limitations

- Tanpa ground truth, hanya perilaku aturan yang dapat diverifikasi; manfaat personalisasi tidak terukur.
- Atribusi blanket pada interaksi Laravel membatasi kualitas bukti per-atribut sejak sumbernya.
- Metadata paparan tidak tersedia → bias seleksi tidak terkoreksi.
- Shadow mode masih library-level; belum ada telemetri produksi.
- Utang lint lama tak disentuh.

## 16. Unresolved Issues

D-1 penempatan endpoint inferensi (DECIDED desain, belum diimplementasikan sebagai pemanggil) · D-2 ambang final · B-1 kontrak bucket di HTTP (bucket masih library-only) · B-2 section/contact · B-4 feedback→adaptif · B-5 metadata sesi/exposure · B-6 unlike · O-7 urutan tier fusion · P-1 formula agregasi outfit final · bobot lunak eksperimental (nilai kalibrasi).

## 17. Recommendation for Next Stage

1. Tetapkan **shadow evaluation lanjutan sebagai jalur berikutnya yang disetujui**: bangun agregat evidence nyata ber-pseudonim dari Laravel (dengan keputusan privasi D-3a/D-3b), jalankan harness ini apa adanya terhadapnya, dan laporkan distribusi/stabilitas yang sama — tanpa mengaktifkan inferred ke ranking produksi.
2. Kalibrasikan ambang (D-2) hanya pada data berlabel manusia yang dikumpulkan secara sah; sampai saat itu pertahankan konstanta PROPOSED.
3. Hanya setelah bukti (1)–(2) ada, pertimbangkan inferred preferences sebagai sinyal lunak ranking produksi (opsi 3 di mandat) dengan flag dan rollback eksplisit.

**Rekomendasi klasifikasi akhir: inferred preferences LAYAK UNTUK SHADOW EVALUATION LANJUTAN — belum layak sebagai sinyal ranking produksi, dan membutuhkan dataset nyata + kalibrasi sebelum keputusan itu dapat diambil.**
