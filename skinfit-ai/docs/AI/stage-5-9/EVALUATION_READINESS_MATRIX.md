# Evaluation Readiness Matrix (Stage 5.9)

Status per dimensi kesiapan evaluasi recommender. **READY** = dapat dipakai sekarang dengan bukti; **PARTIALLY READY** = mekanisme ada, data/contoh terbatas; **NOT READY** = prasyarat kunci belum ada; **BLOCKED** = menunggu keputusan/artefak eksternal eksplisit.

| # | Dimensi | Status | Bukti / alasan |
|---|---|---|---|
| 1 | Catalog data (29.097 produk) | READY | Streaming audit: ID unik penuh; percentage hadir 99,8%, identity canonical hadir 100% (resolved 99,9%), section complete_100 99,3%, produk bermaterial 99,8% — definisi terpisah di protokol §2.1 |
| 2 | Taxonomy & material features | READY | Registry checksummed; resolusi deterministik teruji |
| 3 | Interaction dataset (nyata) | **NOT READY** | Tak ada ekspor nyata; dev DB lokal tak ada; gate privasi 5.8 belum terbuka |
| 4 | Synthetic fixtures (pipeline) | PARTIALLY READY | Ada & berlabel; hanya untuk uji pipeline, bukan kualitas |
| 5 | Ground truth relevansi | **NOT READY** | Tak ada label manusia di repo mana pun |
| 6 | Temporal split machinery | READY | `temporal_split` + `quantile_cutoffs` teruji anti-leakage |
| 7 | Metrics infra — constraint/coverage | READY | Terukur pada harness offline (Stage 5.7) |
| 8 | Metrics infra — quality (P@K/NDCG/MAP) | **NOT READY** | Definisi ada di protokol; predikat ground truth tak terpenuhi |
| 9 | Rule-based baseline comparison | READY | Baseline produksi sebagai pembanding tetap |
| 10 | Popularity baseline | NOT READY | Butuh interaksi nyata (train) — belum ada |
| 11 | RecBole | **NOT READY TO INSTALL** | Tak ada data interaksi; dependensi besar tanpa manfaat terukur |
| 12 | LensKit | **NOT READY TO INSTALL** | Alasan sama; format adapter sudah siap |
| 13 | Exposure metadata | NOT READY | Tidak direkam terstruktur di Laravel → bias tak terkoreksi |
| 14 | Cold-start behavior | PARTIALLY READY | Perilaku terdefinisi & teruji pada sintetis; populasi nyata tak terukur |
| 15 | Shadow evaluation | PARTIALLY READY | Harness library ada (flag OFF default); belum ada telemetri produksi |
| 16 | Production gate | NOT READY | §11 protokol: belum ada evaluasi offline atas data nyata |
| 17 | Privacy/export gate | BLOCKED | Checklist 5.8.6: allowlist riil, secret, retensi, dasar pemrosesan belum tersedia |

Ringkasan: fondasi katalog + mesin evaluasi aturan **READY**; segala sesuatu yang membutuhkan interaksi/ground truth nyata adalah **NOT READY atau BLOCKED** — dan dinyatakan demikian tanpa metrik pengganti yang dikarang.
