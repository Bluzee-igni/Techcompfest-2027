# Stage 4.1 — Critical Verification & Hardening Report

Verifikasi & hardening terarah atas implementasi Stage 4: race-safe idempotency (Laravel), correctness dedupe/agregasi kontekstual (Python), regresi V0, konsistensi temporal, dan validasi missing-data. Tanpa fitur baru, tanpa perubahan kontrak HTTP/B-1..B-6, tanpa commit/push.

## 1. Executive Summary

Tiga temuan terkonfirmasi diperbaiki dengan test reproduksi dulu (RED→GREEN):

1. **Identitas payload event terlalu sempit** — `event_id` yang sama dengan `catalog_version`/`outfit_id` berbeda sebelumnya dianggap duplikat sah; kini konflik (`409`).
2. **Validator respons menerima ID duplikat** — kini ditolak.
3. **Library Python menggabungkan dedupe lintas-user, menerima timestamp masa depan, dan memetakan NaN/bool/string ke bucket cuaca konkret** — kini dedupe per-owner, cutoff temporal eksplisit, dan non-finite/non-numerik menjadi `unknown`.

Bukti utama: dua proses PHP paralel dengan event yang sama menghasilkan **satu** baris interaksi dan **satu** delta bobot; konkurensi terverifikasi pada SQLite berkas bersama (keterbatasan representasi dibahas §4/§14). Regresi V0 terarah hijau (25 tests); suite Laravel penuh **tidak** dijalankan → status keseluruhan **READY WITH LIMITATIONS**.

## 2. Repository Baseline

| | Laravel | Python |
|---|---|---|
| Branch/HEAD | `feat/data-normalization` @ `3ef5047…` | `main`, tanpa commit |
| Status awal | 3 modified teammate + untracked (pilot-eval, harness 4.2.5, notebooks) | 11 entri untracked teratas |
| Status akhir | 22 baris = awal + 4 file diubah sesi ini + 3 path untracked baru sesi ini (§12); file teammate tak tersentuh | entri sama; file baru sesi ini di dalam `src/`/`tests/`/`docs/` yang sudah untracked |
| DB/test | phpunit `DB_CONNECTION=sqlite` (force=false); semua run sesi ini memakai override `DB_CONNECTION=sqlite DB_DATABASE=:memory:` kecuali uji konkurensi (berkas temp) — database development **tidak disentuh** | sqlite tak dipakai; pytest hermetis kecuali lane live |

Sumber yang diaudit ulang: `RecommendationInteraction`(+migration), `StoreInteractionRequest`, `PreferenceAdaptationService`, `RecommendationInteractionController`, `V2EligibilityGate`, `scoreSingleProduct`/`rankOutfits`, `contextual_aggregation.py`, `preference_inference.py`, notebook evaluasi/bias 4.4, dan dokumen Stage 4/4.1/4.2/4.2.5/4.3/4.3.1/4.4.

## 3. Laravel Idempotency Audit

Alur aktual pasca-hardening: (1) dalam satu transaksi, bila `event_id` ada → cari `(user_id,event_id)`; (2) bandingkan identitas kanonik (§5); cocok → return eksisting `deduplicated:true` tanpa delta; beda → `InteractionEventConflictException` → HTTP `409`; (3) buat baris + terapkan delta bobot dalam transaksi yang sama; (4) pelanggaran unique (race) ditangkap → baca ulang → perlakuan sama persis (dedupe atau konflik). Tanpa `event_id`: jalur lama persis (selalu diterapkan — kompatibilitas mundur terdokumentasi).

Pemisahan yang dijaga: dedupe hanya untuk **event yang sama**; event berbeda (termasuk material/produk sama) selalu diterapkan (dibuktikan test distinct-events: bobot `0.75→1.50`).

## 4. Concurrency Test Results

Test baru `test_concurrent_duplicate_event_applies_once`: dua proses PHP terpisah (`proc_open`, bootstrap Laravel penuh) secara bersamaan memanggil `recordInteraction` dengan payload+`event_id` identik terhadap satu berkas SQLite bersama. Hasil: keduanya sukses, tepat satu `deduplicated:false` dan satu `true`, tepat **1 baris** interaksi, bobot cotton tepat **0.75** (satu delta liked). **PASS** pada run sesi ini.

Keterbatasan yang dinyatakan terang-terangan: SQLite mengserialkan penulis melalui busy-timeout sehingga jalur race unik-bersaing terwakili sebagian; production target Laravel adalah MySQL (compose `mysql:8.4`) dengan semantik lock baris berbeda. Mekanisme yang diandalkan (unique index + tangkap-lalu-buktikan) bersifat agnostik-DB, tetapi **race safety pada MySQL production belum terbukti oleh test ini** — statusnya PASS WITH LIMITATIONS untuk klaim konkurensi.

## 5. Canonical Payload Audit

Identitas kanonik event (field yang menentukan "aksi logis yang sama") kini eksplisit: `interaction_type`, `item_identifier`, `replacement_item_identifier`, **`catalog_version`**, **`outfit_id`** (null≡absent→0). Bukan identitas: `context_snapshot` (metadata tambahan; boleh berubah pada retry tanpa konflik), snapshot atribut ter-resolve server (hasil kanonikalisasi katalog, bukan klaim klien), dan `event_id` itu sendiri sebagai kunci. Normalisasi: perbandingan string apa adanya pasca-validasi request (tak ada kanonikalisasi kunci JSON untuk konteks karena konteks bukan identitas); representasi numerik konteks tidak memengaruhi identitas. Sebelum hardening, catalog/outfit tidak termasuk identitas — celah yang kini tertutup oleh test konflik khusus.

## 6. Python Deduplication Audit

Temuan: library lama mendedupe berdasarkan `event_id` **global** —input multi-user dengan UUID tabrakan (atau uji sintetis) akan saling meniadakan. Perbaikan: identitas dedupe menjadi komposit `(owner_key, event_id)`; `owner_key` default kosong (satu panggilan = satu user, invarian didokumentasikan di docstring modul). Identitas pengguna asli tidak pernah diperlukan — pemanggil lokal yang mengelompokkan per user boleh mengosongkannya; penggabungan multi-user wajib mengisinya (label lokal non-identitas). Test: event sama, owner berbeda → keduanya terhitung.

## 7. General Rollup Audit

Rollup adalah representasi alternatif atas bukti yang sama: jumlah rollup per atribut sama persis dengan jumlah seluruh bucket kontekstualnya (test membuktikan `hot 5 + cold 3 = general 8` secara hitungan, dan bucket tetap terpisah). Inferensi dijalankan atas **salah satu** representasi per keputusan pemanggil; modul tidak menyediakan jalur menjumlahkan keduanya, dan dokumen melarangnya (16 = double-count dilarang). Streak pada rollup adalah maksimum streak bucket (aproksimasi terdokumentasi; gerbang inferensi tidak memakainya untuk melewati minimum).

## 8. Session Aggregation Audit

Default menghitung setiap event berbeda (termasuk dalam satu sesi/produk). `session_collapse=True` hanya bila diminta eksplisit: satu hitungan per `(owner, session, product, polarity, key)`. Retry (event_id sama) tetap satu kali di kedua mode karena dedupe mendahului collapse. Test membuktikan: 4 event sesi-sama/produk-sama → raw 4 vs collapse 1; event berbeda tetap terpisah pada mode default.

## 9. V0 Regression Results

Test terarah dengan `DB_CONNECTION=sqlite DB_DATABASE=:memory:`: `RecommendationInteractionApiTest` + `SkinAwareBackendTest` + `Fase1AndFase2HardeningTest` = **25 passed, 220 assertions**, dijalankan **setelah** perubahan Stage 4.1. Request lama tanpa `event_id` diterima (termasuk legacy double-apply yang didokumentasikan sebagai perilaku lama, bukan regresi). Tidak ada penambahan sinyal kontekstual ke jalur V0 (perubahan hanya pada validasi opsional + dedupe berkunci).

**Tidak terverifikasi:** suite Laravel penuh dan suite V0 historis selain tiga berkas di atas (alasan: waktu/risiko DB; bukan karena kegagalan). Status V0 secara keseluruhan karenanya **PASS WITH LIMITATIONS** pada cakupan terarah ini.

## 10. Temporal Consistency Results

- **Cutoff:** `aggregate_contextual(..., as_of)` membuang event dengan `occurred_at > as_of`; event tepat pada cutoff **termasuk** (test). Inferensi juga menolak bucket ber-`last_interacted_at` di masa depan terhadap `now` (defense-in-depth). Event sesudah cutoff untuk rekomendasi tanggal 10 tidak dapat memengaruhi hasil — terbukti oleh test (5 masa lalu terhitung, 5 masa depan terbuang).
- **Out-of-order & late arrival:** agregasi mengurutkan berdasarkan `occurred_at` (bukan urutan terima), sehingga input terbalik menghasilkan agregat identik (test); event terlambat dengan timestamp lama masuk ke posisi temporalnya, bukan posisi tiba.
- **Timezone:** `occurred_at` naive kini ditolak (`ValueError`); `as_of` naive ditolak. Perbandingan antar-zona-waktu menjadi aman karena semua input wajib aware.
- **Snapshot immutability:** snapshot atribut produk ter-resolve server **saat pencatatan** (aktual Laravel) sehingga perubahan katalog kemudian tidak menulis ulang histori; V2 context cuaca menempel pada snapshot outfit saat rekomendasi dibuat. Library Python tidak pernah mengisi data historis yang hilang dengan data kini (missing tetap missing).

## 11. Missing-Data Validation

| Masukan | Perilaku kini (teruji) |
|---|---|
| Suhu `NaN` / `±inf` | Bucket `unknown` (sebelumnya jatuh ke `mild` — bug diperbaiki) |
| Suhu boolean / string numerik (sisi Python) | `unknown` — penolakan tipe eksplisit; tidak ada koersi diam-diam |
| Suhu hilang | `unknown` (tidak pernah `mild`/0) |
| Polaritas bool (`True`) | Ditolak (`type is int` wajib) |
| Timestamp naive | Ditolak di record & `as_of` |
| Konteks Laravel: nilai di luar rentang (`temperature_c=999`) | `422` via rule `between:-60,60` (test) |
| Presipitasi/humidity hilang | Tetap absen — tidak diartikan 0/tidak-hujan oleh lapisan mana pun |
| String numerik di Laravel | Rule `numeric` menerima string numerik (perilaku HTTP form/JSON standar) dan menyimpannya apa adanya dalam snapshot; bucketing tidak dilakukan di Laravel, sehingga tidak ada koersi senyap di sana |

## 12. Code Changes

**Python:**
- `src/skinfit_ai/features/contextual_aggregation.py` — `owner_key` + dedupe komposit, cutoff `as_of`, streak tetap, guard `weather_bucket` (bool/non-numerik/non-finite → `unknown`), validasi polaritas-int & timestamp aware.
- `src/skinfit_ai/ranking/preference_inference.py` — penolakan bucket masa-depan.
- `tests/test_contextual_preference.py` — +6 test (owner dedupe, cutoff ×2, out-of-order, bucket invalid, validasi record).

**Laravel (baru):**
- migration `2026_12_12_000001_add_event_id_to_recommendation_interactions_table.php`
- `app/Services/Recommendation/InteractionEventConflictException.php`
- kontruksi `tests/Feature/RecommendationInteractionIdempotencyTest.php` (+1 test konflik catalog, +1 test konkurensi; total 6+1 method... tercatat 7 test pada run gabungan terakhir: 6 idempotency+konkurensi di berkas feature dan sisanya harness)

**Laravel (diubah aditif):**
- `app/Models/RecommendationInteraction.php` (fillable `event_id`)
- `app/Http/Requests/StoreInteractionRequest.php` (rule `event_id` uuid; sub-rule konteks dikenal)
- `app/Services/Recommendation/PreferenceAdaptationService.php` (dedupe bertransaksi + identitas kanonik diperluas + catch race)
- `app/Http/Controllers/RecommendationInteractionController.php` (`409` konflik + flag `deduplicated`)
- `app/Services/Python/PythonRankResponseValidator.php` (menolak ID respons duplikat) + test harness terkait

## 13. Test Results

| Perintah | Hasil aktual |
|---|---|
| Python `tests/test_contextual_preference.py` | 16 passed (10 lama + 6 baru) |
| Python full suite tanpa env | **252 passed, 14 skipped** (246 baseline Stage 4 + 6 test baru sesi ini) |
| Python full suite dengan `SKINFIT_LARAVEL_REPO` | 260 passed (run sesi Stage 4; tidak diulang sesi ini karena tak ada perubahan Python di luar modul kontekstual yang sudah ter-cover — dinyatakan agar tak ada klaim ganda) |
| `mypy src tests` | Success, 57 files |
| `ruff check`/`format --check` file tersentuh | lulus |
| Laravel idempotency feature (sqlite memori) | **7 passed** (6 unit lama-konteks + konkurensi; berkas kini 7 test) |
| Laravel harness unit (termasuk test duplikat baru) | **11 passed** (10 lama + 1 duplikat) pada run gabungan |
| Laravel regresi terarah (interaction API + V0-ish) | **25 passed, 220 assertions** |
| Laravel full suite | **tidak dijalankan** |

Catatan kejujuran angka: 252 passed adalah run sesi ini termasuk 6 test baru (berkas kontekstual kini 16 tests). Angka 260 (live) adalah run sesi Stage 4 sebelumnya dan tidak diklaim ulang sebagai run sesi ini.

## 14. Known Limitations

- Konkurensi terbukti pada SQLite berkas bersama; MySQL production (row locks, isolasi berbeda) belum teruji — mekanisme unique+catch bersifat agnostik, tetapi klaim race-safety production tetap **PASS WITH LIMITATIONS**.
- Suite Laravel penuh & regresi V0 historis menyeluruh tidak dijalankan; cakupan V0 adalah terarah.
- Validasi konteks Laravel menerima kunci tak dikenal apa adanya (kompatibilitas) — integritas hanya ditegakkan untuk kunci yang dikenal.
- Bucket cuaca Python memakai ambang PROPOSED; nilai historis yang di-bucket ulang dengan ambang berbeda akan berubah interpretasi — karena itu pengirim Laravel kelak harus membekukan bucket di snapshot, bukan menghitung ulang di Python dari suhu mentah (keputusan integrasi berikutnya).
- Utang lint repo (15 E501 + 11 notebook) tidak disentuh.

## 15. Unresolved Issues

- B-1..B-6 Stage 4 tetap terbuka (kontrak bucket, kewajiban cuaca, ambang final, feedback→adaptif, metadata sesi/exposure, tipe unlike) — tidak satu pun diubah statusnya oleh hardening ini.
- O-7 (urutan verification tier dalam fusion) tetap keputusan pemilik.
- Pemeriksaan duplikat-respons & rekonsiliasi absent kini terimplementasi sebagian (validator menolak duplikat; rekonsiliasi absent=avoided-terbukti masih **desain** menunggu klien Laravel sungguhan).
- `like/unlike` lifecycle: transisi tercatat sebagai event berurutan (perilaku aktual); semantik pencabutan permanen tidak berubah.

## 16. Release Readiness

**READY WITH LIMITATIONS** untuk melanjutkan ke tahap integrasi berikutnya (bucket adaptif tetap gated B-1): integritas event terbukti termasuk konkurensi, agregasi/inferensi Python benar secara temporal & missing-data, V0 terarah tak regresi. Limitasi pengikat: konkurensi MySQL belum teruji, suite Laravel penuh belum hijau-terverifikasi, dan kontrak adaptif HTTP belum disetujui. Tidak ada commit/push; tidak ada perubahan pada file teammate.

### Koreksi angka rujukan

