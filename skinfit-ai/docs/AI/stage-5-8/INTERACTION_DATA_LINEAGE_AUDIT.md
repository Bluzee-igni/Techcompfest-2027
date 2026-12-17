# Stage 5.8.1 — Interaction Data Lineage Audit

Audit read-only atas sumber interaksi Laravel (source aktual, bukan asumsi dokumen lama). Workspace data nyata **tidak** diekspor pada tahap ini.

## 1. Sumber Event

| # | Sumber | Pembuatan event | Siapa yang dapat membuat |
|---|---|---|---|
| S-1 | `RecommendationInteractionController::store` → `PreferenceAdaptationService::recordInteraction` | Pengguna terautentikasi (`$request->user()`) mengirim aksi atas item | Pengguna produk ter-login (termasuk akun demo/fasilitator bila mereka menekan tombol yang sama — lihat klasifikasi §3) |
| S-2 | `PilotEvaluationController` (skenario S3) → service yang sama | Responden pilot melalui evaluation-user khusus sesi | Akun `pilot-eval-{uuid}@evaluation.invalid` yang dibuat per sesi pilot; konteks selalu memuat `pilot_respondent_id` + `scenario_id` + `shown_mode` |
| S-3 | Seeder/factory | **Tidak ada** seeder yang membuat baris interaksi ( diverifikasi: grep `RecommendationInteraction::create`/`recordInteraction` di `database/seeders/` kosong) | — |
| S-4 | `FeedbackController` | Penilaian pasca-pakai (`comfortable/uncomfortable/not_worn` + `reason_tags`) | Pengguna atas outfit miliknya |

Tidak ditemukan jalur pembuatan otomatis (scheduled job/console) yang menulis interaksi atas nama pengguna.

## 2. Matriks Event (dari `RecommendationInteraction::TYPES` + controller)

| Event type | Makna aktual di source | Label (kontrak implisit) | Timestamp | Item ID | Layak dataset eksperimen | Risiko atribusi |
|---|---|---|---|---|---|---|
| `selected` | Pengguna memilih item dari hasil rekomendasi | positive | `created_at` server | `item_identifier` ≤128 (validasi request); namespace katalog untuk v2 | Ya, bila lolos §3 | Dipilih ≠ semua atribut disukai (atribusi blanket motivation) |
| `liked` | Suka eksplisit pada item | positive | sama | sama | Ya | sama |
| `disliked` | Tidak suka eksplisit | negative | sama | sama | Ya | sama |
| `rejected` | Menolak item yang ditampilkan | negative | sama | sama | Ya | sama |
| `replaced` | Pengguna mengganti item dalam outfit dengan pengganti | unknown (tidak diekspansi) | sama | item sumber (+`replacement_item_identifier` wajib bila tipe ini) | Hanya sebagai konteks unknown; **tidak** menjadi evidence negatif/positif | Menganggap replaced = penolakan item lama adalah inferensi tak berdasar |
| (feedback) `comfortable` | Nyaman setelah memakai | — (sumber terpisah) | `created_at` | via outfit | Bukan stream implisit; keputusan pemetaan terpisah | Kepuasan pasca-pakai ≠ preferensi ranking |
| (feedback) `uncomfortable` / `not_worn` | Tidak nyaman / tidak dipakai | — | sama | via outfit | sama | sama |

## 3. Klasifikasi Provenance

Schema `users` **tidak memiliki** kolom tipe akun/provenance (hanya name/email/password/2FA/timestamps). Oleh karena itu asal-usul produk **tidak dapat dibuktikan dari barisnya sendiri** untuk pengguna biasa — satu-satunya bukti positif yang tersedia adalah daftar allowlist eksplisit yang dikonfigurasi pemilik data (`skinfit_python.export_allowlist_user_ids`). Klasifikasi yang ditegakkan pipeline:

| Kategori | Predikat terbukti-source | Perlakuan |
|---|---|---|
| Synthetic fixtures | Berkas uji berlabel `metadata.synthetic=true`; tidak pernah berada di tabel interaksi | Hanya fixture test; tidak pernah diekspor sebagai data nyata |
| Development/test accounts | Email domain `.test` (instans: `demo@skinaware.test` dari `DatabaseSeeder`); akun factory hanya ada di DB test sesaat | **Dieksklusi** |
| Pilot accounts | (a) konteks memuat `pilot_respondent_id`/`scenario_id`; atau (b) email `@evaluation.invalid` | **Dieksklusi** |
| Fasilitator/staf | Email ∈ `recommendation.pilot_eval.facilitator_emails` (default `pilot@eval.local`) | **Dieksklusi** |
| Production users terverifikasi | Lolos semua predikat di atas **dan** `user_id ∈ allowlist` eksplisit | Kandidat ekspor |
| Unknown provenance | Turun dari salah satu: akun tak ada di allowlist, email kosong, predikat tak dapat ditentukan | **Dieksklusi fail-closed** |

Keterbatasan prosedural yang dinyatakan: allowlist adalah daftar ID lokal Laravel yang dikelola pemilik data di environment deployment (bukan di repo); tanpa daftar itu pipeline mengekspor nol record — dan memang begitulah seharusnya.

## 4. Catatan Konsistensi

- `item_identifier` divalidasi ≤128 pada request, sedangkan katalog mengizinkan ≤255: ekstraktor menolak (bukan memperbaiki) ID di luar katalog v2.
- Timestamp adalah waktu server pencatatan (Eloquent `created_at`), bukan waktu yang diklaim klien.
- `event_id` adalah UUID dari klien dengan dedupe `(user_id,event_id)` (Stage 4.2.1) — row legacy tanpa `event_id` tetap tercatat dan tidak dapat didedupe lintas retry.
