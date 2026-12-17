PRODUCT REQUIREMENTS DOCUMENT (PRD)
AI & Recommendation System — Skin-Aware Fashion Assistant
Versi: 1.2 (Revisi Onboarding Gamified & Lokasi Default Cuaca)
Status: Draft
Tanggal: 14 Desember 2026
Kategori: AI, Fashion Technology, Digital Wellbeing
1. Pendahuluan
1.1 Latar Belakang
Pemilihan pakaian sehari-hari tidak hanya berkaitan dengan penampilan, tetapi juga kenyamanan pengguna ketika mengenakannya. Kondisi cuaca, aktivitas, karakteristik bahan, tekstur pakaian, serta preferensi pribadi dapat memengaruhi kenyamanan tersebut.
Sistem rekomendasi pakaian pada umumnya berfokus pada kesesuaian visual, tren, atau kombinasi warna. Sementara itu, karakteristik kenyamanan pengguna belum tentu menjadi pertimbangan utama.
Skin-Aware Fashion Assistant dikembangkan untuk membantu pengguna menemukan kombinasi pakaian berdasarkan profil kenyamanan, karakteristik bahan, kondisi cuaca, aktivitas, dan preferensi pribadi.
Sistem memanfaatkan pendekatan rekomendasi berbasis aturan yang dapat dijelaskan, dilengkapi personalisasi adaptif berdasarkan interaksi pengguna.
1.2 Tujuan Produk
Memberikan rekomendasi pakaian berdasarkan kebutuhan kenyamanan pengguna.
Mempertimbangkan karakteristik bahan dan kondisi lingkungan.
Menyesuaikan rekomendasi berdasarkan preferensi pengguna.
Menjelaskan alasan di balik setiap rekomendasi.
Mengurangi kebutuhan pengguna untuk memilih pakaian secara manual dari banyak alternatif.
1.3 Prinsip Pengembangan
Comfort-first: kenyamanan menjadi pertimbangan utama.
Explainable: setiap rekomendasi memiliki alasan yang dapat dipahami.
User-controlled: pengguna tetap memiliki kendali untuk memilih, mengubah, atau menolak rekomendasi.
Data-aware: sistem tidak mengarang atribut yang tidak diketahui.
Privacy-conscious: data pengguna dan foto dikelola dengan memperhatikan privasi.
Incremental development: fitur AI dikembangkan berdasarkan kebutuhan dan bukti manfaat, bukan sekadar penggunaan teknologi AI.
2. Ruang Lingkup AI
Pengembangan AI dibagi menjadi tiga prioritas.

Prioritas
Workstream
Status
P0
Mix and Match berbasis aturan
Wajib MVP
P0
Personalisasi preferensi adaptif
Wajib MVP
P0
Katalog dan atribut pakaian
Wajib MVP
P0
Normalisasi teks
Wajib MVP
P1
Pengenalan pakaian melalui gambar
Eksperimen dengan gerbang evaluasi
P2
Estimasi warna kulit otomatis
Di luar MVP
P2
Deteksi bentuk wajah otomatis
Di luar MVP

Catatan:
Integrasi cuaca BMKG merupakan bagian dari sistem rekomendasi kontekstual, bukan model AI tersendiri, dengan lokasi awal diambil dari profil pengguna (`default_region_code`) dan tetap dapat diganti manual pada halaman planner.
Pilihan bentuk wajah manual tetap dapat disediakan sebagai preferensi tambahan.
Pilihan warna kulit Monk hanya dipertimbangkan untuk avatar apabila fitur avatar dikembangkan. Bukan input rekomendasi kenyamanan.
Catatan Scope MVP Katalog V2: kategori Hijab ditunda di luar cakupan rekomendasi aktif MVP karena belum tersedia dataset produk hijab beserta atribut pendukungnya pada katalog V0/V2 (didokumentasikan pada `README.md`).
3. Workstream P0 — Wajib MVP
3.1 AI-1: Rule-Based Mix and Match
Deskripsi
Sistem rekomendasi yang menggabungkan profil kenyamanan pengguna, karakteristik pakaian, kondisi cuaca, aktivitas, dan preferensi untuk menghasilkan alternatif kombinasi pakaian.
Pendekatan utama menggunakan rule-based recommendation. Sistem tidak memerlukan model machine learning khusus untuk menghasilkan rekomendasi awal.
Tujuan
Menghasilkan kombinasi pakaian yang relevan dengan kebutuhan pengguna.
Menghindari rekomendasi yang bertentangan dengan batas kenyamanan pengguna.
Memberikan penjelasan mengenai alasan pemilihan pakaian.
Menyediakan alternatif yang dapat dipilih pengguna.
Input

Input
Sumber
Keterangan
Profil kenyamanan
Pengguna
Preferensi terhadap panas, tekstur, gesekan, kekakuan, dan fit
Kategori pakaian
Katalog
Hijab, atasan, bawahan, outerwear, one-piece
Warna
Katalog atau pengenalan gambar
Warna dominan dan kelompok warna
Pola
Katalog atau pengenalan gambar
Polos, garis, motif
Formalitas
Katalog atau pengguna
Tingkat formalitas pakaian
Fit type
Katalog
Karakteristik potongan pakaian
Material
Database material
Komposisi atau jenis bahan
Texture
Database material
Karakteristik tekstur
Weight class
Database material
Kategori ketebalan atau bobot bahan
Breathability
Database material
Informasi kemampuan sirkulasi udara
Aktivitas
Pengguna
Aktivitas yang akan dilakukan
Cuaca
Integrasi BMKG
Informasi kondisi cuaca

Alur Pemrosesan
Validasi data pakaian dan profil pengguna.
Terapkan hard filter berdasarkan preferensi yang wajib dihindari.
Evaluasi kesesuaian pakaian dengan kondisi cuaca.
Evaluasi kesesuaian pakaian dengan aktivitas.
Evaluasi kombinasi warna dan pola.
Hitung peringkat kandidat berdasarkan aturan yang ditentukan.
Susun alternatif rekomendasi.
Berikan penjelasan untuk setiap alternatif.
Tampilkan hasil kepada pengguna.
Output
Sistem menghasilkan 2–3 alternatif kombinasi pakaian.
Setiap rekomendasi menampilkan:
Item pakaian yang dipilih.
Alasan pemilihan.
Kesesuaian terhadap kondisi cuaca.
Pertimbangan kenyamanan.
Informasi atribut yang belum tersedia.
Aturan Sistem
Preferensi yang ditandai pengguna sebagai wajib dihindari menjadi hard filter.
Atribut yang tidak diketahui tidak boleh diasumsikan.
Sistem tidak boleh menyatakan bahan tertentu aman atau nyaman bagi semua orang.
Sistem tidak boleh memberikan klaim medis.
Rekomendasi harus dapat dijelaskan berdasarkan atribut yang tersedia.
Pengguna dapat mengganti atau menolak rekomendasi.
Indikator Keberhasilan
Sistem menghasilkan alternatif rekomendasi ketika data mencukupi.
Rekomendasi tidak melanggar hard filter.
Setiap rekomendasi memiliki alasan yang dapat ditelusuri.
Sistem dapat mengidentifikasi data yang belum tersedia.
Pengguna dapat memilih, mengganti, atau menolak hasil rekomendasi.
3.2 AI-2: Personalisasi Preferensi Adaptif
Deskripsi
Sistem menyesuaikan bobot preferensi pengguna berdasarkan interaksi terhadap rekomendasi pakaian.
Interaksi dapat berupa:
Memilih rekomendasi.
Mengganti item pakaian.
Menolak rekomendasi.
Menyukai atau tidak menyukai kombinasi tertentu.
Fitur ini disebut personalisasi dengan bobot adaptif, bukan model machine learning yang melakukan training ulang.
Tujuan
Membantu sistem memahami kecenderungan pilihan pengguna.
Meningkatkan relevansi rekomendasi dari waktu ke waktu.
Mengurangi pengulangan rekomendasi yang sering ditolak.
Input

Input
Keterangan
Rekomendasi yang dipilih
Kombinasi pakaian yang disukai
Item yang diganti
Pakaian yang tidak sesuai preferensi
Rekomendasi yang ditolak
Kombinasi yang tidak diinginkan
Preferensi eksplisit
Preferensi yang diisi langsung oleh pengguna

Mekanisme
Sistem mencatat interaksi pengguna.
Interaksi dikaitkan dengan atribut pakaian yang relevan.
Sistem memperbarui bobot preferensi secara terbatas.
Bobot digunakan sebagai pertimbangan tambahan pada rekomendasi berikutnya.
Pengguna tetap dapat mengubah preferensi secara manual.
Batasan
Tidak melakukan retraining model setiap kali pengguna berinteraksi.
Tidak menganggap satu penolakan sebagai ketidaksukaan permanen.
Tidak mengubah hard filter kenyamanan secara otomatis.
Tidak mengesampingkan preferensi eksplisit pengguna.
Tidak mengklaim sistem dapat memahami seluruh selera pengguna hanya dari swipe.
Indikator Keberhasilan
Interaksi pengguna berhasil dicatat.
Bobot preferensi diperbarui sesuai aturan.
Pengguna dapat mengubah preferensi secara manual.
Sistem tidak mengulang pola rekomendasi yang berulang kali ditolak tanpa alasan.
3.3 AI-3: Katalog dan Atribut Pakaian
Deskripsi
Katalog pakaian merupakan sumber data utama bagi sistem rekomendasi.
Kualitas rekomendasi sangat bergantung pada kelengkapan dan ketepatan atribut pakaian. Karena itu, pengelolaan katalog menjadi bagian penting dari MVP.
Atribut Pakaian

Atribut
Sumber
Fungsi
Category
Katalog atau pengguna
Mengelompokkan jenis pakaian
Color
Katalog atau pengguna
Evaluasi kombinasi warna
Color family
Turunan dari color
Pengelompokan warna
Pattern
Katalog atau pengguna
Evaluasi kombinasi pola
Formality
Katalog atau pengguna
Menyesuaikan tingkat formalitas
Fit type
Katalog
Menyesuaikan preferensi potongan
Material
Database material
Informasi karakteristik bahan
Texture
Database material
Pertimbangan sensitivitas tekstur
Weight class
Database material
Pertimbangan ketebalan atau bobot
Breathability
Database material
Pertimbangan kenyamanan termal
Warmth
Hasil perhitungan sistem
Pertimbangan kondisi cuaca
Weather suitability
Hasil perhitungan sistem
Kesesuaian dengan kondisi lingkungan

Kategori utama:
Hijab
Top
Bottom
Outerwear
One-piece
Prinsip Pengelolaan Data
Atribut kenyamanan tidak boleh disimpulkan hanya dari foto.
Informasi bahan harus berasal dari katalog, label produk, atau input pengguna.
Atribut yang belum diketahui diberi nilai unknown.
Data yang tidak tersedia dicatat dalam missing_data.
Setiap atribut harus memiliki fungsi dalam aturan rekomendasi atau tampilan produk.
Atribut yang tidak digunakan tidak perlu dikumpulkan.
Catatan
Katalog dan database material merupakan fondasi sistem. Pengembangan model pengenalan pakaian tidak boleh menggantikan kebutuhan akan data material yang valid.
3.4 AI-4: Normalisasi Teks
Deskripsi
Sistem mengubah ungkapan informal pengguna menjadi atribut preferensi yang lebih terstruktur.
Contoh:

Input Pengguna
Hasil Normalisasi
Nggak suka gerah
Menghindari kondisi panas
Bahan yang adem
Preferensi breathability tinggi
Gak suka bahan kasar
Sensitivitas terhadap tekstur kasar
Jangan yang ketat
Menghindari fit ketat
Bahannya bikin gatal
Preferensi menghindari tekstur yang mengganggu

Pendekatan
MVP menggunakan kamus istilah dan rule-based text normalization.
Sistem belum memerlukan model NLP kompleks atau LLM khusus.
Alur Pemrosesan
Pengguna memasukkan teks.
Sistem melakukan normalisasi dasar.
Sistem mencocokkan istilah dengan kamus.
Sistem mengubah hasil pencocokan menjadi atribut preferensi.
Sistem menampilkan hasil interpretasi.
Pengguna dapat mengonfirmasi atau mengoreksi hasil.
Evaluasi
Disiapkan 50 kalimat pengujian yang mencakup:
Bahasa Indonesia formal.
Bahasa informal.
Singkatan.
Salah ketik.
Ungkapan sehari-hari.
Istilah atau ungkapan Jawa yang relevan.
Indikator Keberhasilan
Sistem dapat mengenali istilah yang sudah terdaftar.
Hasil normalisasi tidak mengubah maksud pengguna.
Sistem dapat meminta konfirmasi ketika interpretasi tidak jelas.
Pengguna dapat mengoreksi hasil normalisasi.
3.5 Alur Profiling Pengguna Baru (Gamified Click-Only Onboarding & Lokasi Cuaca Default)
Deskripsi
Untuk mengatasi kondisi awal tanpa data (*cold start*) pada pengguna baru, sistem menyediakan alur *onboarding* interaktif bergaya permainan singkat (*micro-quest* / kartu interaktif). Pengguna cukup menjawab dengan satu klik (*Ya / Tidak* atau tap kartu pilihan) tanpa diwajibkan mengetik jawaban panjang.
Tujuan
Mengumpulkan preferensi kenyamanan dasar dan lokasi utama pengguna dalam waktu singkat (< 60 detik).
Memastikan rekomendasi pertama langsung mematuhi *hard filter* kenyamanan pengguna.
Menetapkan lokasi default pengguna agar panggilan cuaca real-time BMKG otomatis sesuai domisili/wilayah pengguna, sambil tetap mengizinkan perubahan wilayah manual saat merencanakan outfit.
Prinsip Desain Onboarding
Click-first, zero-typing mandatory: setiap kartu cukup dijawab dengan klik Ya/Tidak atau pilih kartu. Input teks (AI-4) bersifat opsional di langkah penutup.
Bertahap dan ringan: maksimal 8–10 kartu mikro yang dikelompokkan dalam 6 tahap tematik dengan indikator progres.
Non-medis: pertanyaan menanyakan sensasi kenyamanan dan sensitivitas pemakaian sehari-hari (panas, gesekan, tekstur, fit), bukan diagnosis dermatologis.
User-controlled & Skippable: pengguna dapat melewati pertanyaan opsional dan memperbarui profil kapan saja dari menu Profil Kenyamanan.
Mapping ke Profil Kenyamanan (`comfort_profiles`)
Klik pengguna dipetakan secara deterministik ke field backend:
- Sensitivitas panas & keringat → `trigger_preferences` (`heat_sensitive`), `breathability_preference` (`high` / `standard`).
- Sensitivitas tekstur, gesekan, & kekakuan → `trigger_preferences` (`rough_texture`, `friction_sensitive`, `stiff_fabric`, `heavy_fabric`).
- Preferensi potongan & larangan potongan (*hard filter*) → `fit_preferences` (`loose`, `regular`, `breathable_cut`, `minimal_seams`) & `avoided_fits` (`fitted`, `regular`, `loose`).
- Preferensi & pantangan bahan (*hard filter*) → `preferred_materials` & `avoided_materials`.
- Preferensi warna & batas anggaran opsional → `preferred_colors`, `max_price`, `strict_price_filter`.
- Lokasi utama pengguna → `default_region_code` (mengacu pada kode wilayah `adm4_code` BMKG di tabel `regions`).
Perilaku Cuaca Real-Time & Override Lokasi di Planner
Saat pengguna menyelesaikan onboarding, `default_region_code` disimpan pada profil kenyamanan pengguna (`comfort_profiles`).
Ketika pengguna membuka Outfit Planner (`/planner/v2`), backend/UI otomatis menggunakan `default_region_code` pengguna sebagai wilayah awal untuk mengambil cuaca real-time dari BMKG API (menggantikan fallback statis jika profil wilayah sudah ada).
Pengguna tetap memiliki dropdown/pemilih wilayah dan aktivitas di halaman pilihan pakaian untuk melakukan *override* lokasi sementara (misalnya saat bepergian ke kota lain) tanpa menimpa lokasi default di profil.
Indikator Keberhasilan
Pengguna baru yang belum memiliki `comfort_profiles` diarahkan ke alur onboarding klik cepat sebelum atau saat pertama kali membuka planner.
Jawaban klik berhasil tersimpan sebagai `comfort_profiles` yang valid dan langsung terbaca oleh Recommendation Engine & Eligibility Gate.
Cuaca real-time BMKG pada Outfit Planner otomatis termuat sesuai `default_region_code` profil pengguna, dan tetap merespons perubahan wilayah manual di UI planner.
4. Workstream P1 — Eksperimen
4.1 AI-5: Clothing Image Recognition
Deskripsi
Fitur pengenalan pakaian melalui gambar untuk membantu pengguna memasukkan pakaian ke dalam katalog atau lemari digital.
Fitur ini bersifat eksperimental dan bukan ketergantungan alur utama MVP.
Pengguna tetap dapat memasukkan pakaian secara manual apabila pengenalan gambar belum tersedia atau hasilnya tidak sesuai.
Tujuan
Mengurangi proses input atribut pakaian secara manual.
Membantu mengenali kategori pakaian.
Mengidentifikasi atribut visual yang dapat diamati dari gambar.
Atribut yang Dapat Dieksplorasi

Atribut
Keterangan
Category
Hijab, top, bottom, outerwear, one-piece
Color
Warna dominan
Color family
Kelompok warna
Pattern
Plain, stripe, motif

Atribut tambahan seperti subcategory dapat dipertimbangkan setelah kemampuan model diuji.
Atribut yang Tidak Boleh Disimpulkan dari Foto
Komposisi bahan.
Breathability.
Ketebalan atau bobot bahan.
Tekstur aktual.
Elastisitas.
Tingkat kenyamanan ketika dikenakan.
Atribut tersebut harus diperoleh melalui katalog, label produk, atau input pengguna.
Alternatif Arsitektur
Belum ada arsitektur yang ditetapkan.
Tiga pendekatan yang akan dibandingkan:

Pendekatan
Deskripsi
Python inference service
Model dijalankan melalui layanan inferensi terpisah
Browser inference
Model dijalankan langsung pada perangkat pengguna
Vision API
Pengenalan gambar menggunakan layanan API pihak ketiga

Spike Evaluation
Eksperimen awal dilakukan selama tiga hari menggunakan sekitar 100 foto pakaian yang relevan dengan target pengguna.
Kriteria perbandingan:
Akurasi pengenalan kategori.
Akurasi warna dan pola.
Waktu inferensi per foto.
Ukuran model atau kebutuhan sumber daya.
Biaya operasional.
Privasi dan pengelolaan foto.
Kesesuaian dengan stack teknologi.
Kesesuaian dengan aturan kompetisi.
Gerbang Keputusan
Sebelum eksperimen dimulai, tim menetapkan ambang akurasi minimum.
Keputusan setelah eksperimen:
Jika hasil memenuhi ambang dan layak secara teknis, fitur dapat dilanjutkan.
Jika hasil tidak memenuhi ambang, gunakan input manual.
Jika biaya atau kebutuhan sumber daya tidak sesuai, fitur ditunda.
Fitur utama rekomendasi tetap harus berjalan tanpa pengenalan gambar.
Human-in-the-Loop
Hasil pengenalan gambar tidak langsung disimpan sebagai data final.
Alur:
Pengguna mengunggah foto.
Sistem menghasilkan prediksi atribut.
Pengguna melihat hasil prediksi.
Pengguna mengonfirmasi atau mengoreksi.
Data disimpan setelah konfirmasi.
Batasan Privasi
Foto hanya diproses sesuai kebutuhan fitur.
Foto tidak otomatis digunakan untuk pelatihan model.
Kebijakan penyimpanan dan penghapusan foto harus ditentukan.
Pengguna harus mengetahui apabila gambar dikirim ke layanan pihak ketiga.
Foto yang tidak relevan dengan pengenalan pakaian harus ditangani sesuai kebijakan sistem.
5. Workstream P2 — Di Luar MVP
5.1 Estimasi Warna Kulit Otomatis
Deskripsi
Eksplorasi fitur estimasi warna kulit melalui gambar untuk kebutuhan visual atau personalisasi tampilan, bukan untuk menentukan kenyamanan pakaian.
Status
Ditunda dan tidak termasuk MVP.
Pertimbangan
Tidak berkontribusi langsung terhadap rekomendasi kenyamanan.
Berpotensi menimbulkan bias berdasarkan pencahayaan dan karakteristik warna kulit.
Memerlukan validasi pada data pengguna yang relevan.
Memerlukan pertimbangan privasi tambahan.
Batasan
Tidak menggunakan teori undertone sebagai aturan universal.
Tidak menyatakan warna pakaian tertentu pasti cocok untuk semua orang dengan warna kulit tertentu.
Tidak menggunakan hasil estimasi sebagai hard filter rekomendasi kenyamanan.
Tidak melakukan retraining otomatis dari setiap unggahan.
Catatan Penelitian
Penelitian Perrett dan Sprengelmeyer (2021) yang dibahas dalam kajian awal memiliki keterbatasan sampel dan konteks. Hasilnya tidak dapat langsung dijadikan dasar aturan rekomendasi untuk seluruh pengguna, khususnya pengguna dengan karakteristik kulit dan konteks budaya yang berbeda.
Monk Skin Tone
Pilihan Monk Skin Tone secara manual hanya dipertimbangkan apabila fitur avatar dikembangkan.
Jika tidak ada kebutuhan avatar, fitur ini tidak perlu masuk ke dalam produk.
5.2 Deteksi Bentuk Wajah Otomatis
Deskripsi
Eksplorasi klasifikasi bentuk wajah untuk kebutuhan personalisasi visual, khususnya inspirasi gaya kerudung.
Status
Ditunda dan tidak termasuk MVP.
Alternatif MVP
Pengguna dapat memilih siluet bentuk wajah secara manual melalui pilihan sederhana.
Batasan
Tidak menggunakan deteksi wajah otomatis dalam MVP.
Tidak menjadi faktor utama rekomendasi kenyamanan.
Tidak memberikan klaim bahwa bentuk wajah tertentu hanya cocok menggunakan gaya tertentu.
Hasil pilihan manual hanya menjadi preferensi tambahan.
Catatan Teknis
Apabila fitur otomatis dikembangkan di masa mendatang, komponen deteksi wajah dan landmark dapat dieksplorasi sebagai komponen prapemrosesan bersama.
Namun, estimasi warna kulit dan klasifikasi bentuk wajah tetap merupakan dua tugas berbeda dengan keluaran serta evaluasi masing-masing.
6. Data dan Arsitektur Sistem
6.1 Prinsip Arsitektur
Arsitektur utama menggunakan pendekatan monolith sesuai stack teknologi produk.
Logika rekomendasi ditempatkan dalam service yang modular agar dapat dikembangkan dan diuji secara terpisah.
Komponen Utama
Comfort Profile Service
Material Attribute Service
Weather Integration Service
Recommendation Engine
Preference Adaptation Service
Text Normalization Service
Clothing Image Recognition (opsional, P1)
Alur Data
Pengguna Baru
→ Gamified Click-Only Onboarding (Ya/Tidak & tap kartu)
→ Profil Kenyamanan (`comfort_profiles`) + Lokasi Default (`default_region_code`)
→ Preferensi Aktivitas & Lokasi Planner (default profil, bisa di-override manual)
→ Data Pakaian dan Material (Katalog V2 + Eligibility Gate)
→ Informasi Cuaca Real-Time (BMKG API sesuai wilayah aktif)
→ Recommendation Engine
→ Ranking dan penjelasan
→ Hasil rekomendasi
→ Interaksi pengguna
→ Pembaruan bobot preferensi
6.2 Teknologi
Stack utama mengikuti PRD induk versi 2.0:

Komponen
Teknologi
Backend
Laravel 13
Bahasa backend
PHP 8.3–8.5
Frontend
React 19
Bahasa frontend
TypeScript
Integrasi frontend-backend
Inertia 3
Styling
Tailwind CSS
UI Components
shadcn/ui
Database
MySQL 8.4
Integrasi cuaca
BMKG API
HTTP Client
Laravel HTTP Client

Catatan:
Python belum menjadi keputusan arsitektur.
Layanan inferensi terpisah hanya dipertimbangkan jika hasil eksperimen membuktikan kebutuhannya.
Tidak ada kewajiban menggunakan microservices, Kubernetes, Redis, atau model deep learning khusus dalam MVP.
Penggunaan layanan API pihak ketiga harus memperhatikan aturan kompetisi, privasi, biaya, dan orisinalitas.
7. Evaluasi dan Pembuktian Manfaat Produk
7.1 Tujuan Evaluasi
Evaluasi dilakukan untuk mengetahui apakah sistem yang mempertimbangkan profil kenyamanan dan preferensi memberikan rekomendasi yang lebih relevan dibandingkan sistem yang hanya mempertimbangkan cuaca dan aktivitas.
Evaluasi tidak hanya mengukur keberhasilan teknis, tetapi juga manfaat yang dirasakan pengguna.
7.2 Desain Pengujian
Dua sistem dibandingkan:

Sistem
Mekanisme
Baseline
Rekomendasi berdasarkan cuaca dan aktivitas
Sistem lengkap
Rekomendasi berdasarkan cuaca, aktivitas, profil kenyamanan, dan preferensi

Keduanya menggunakan skenario serta pilihan pakaian yang setara.
7.3 Responden
Target awal: 10–20 responden.
Jumlah ini digunakan untuk evaluasi eksploratif dan tidak dimaksudkan untuk mewakili seluruh populasi pengguna.
7.4 Metode Pengujian
Responden diberikan skenario aktivitas dan kondisi cuaca.
Responden melihat rekomendasi dari kedua sistem.
Urutan tampilan sistem diacak untuk mengurangi bias urutan.
Responden menilai setiap rekomendasi.
Hasil penilaian kedua sistem dibandingkan.
7.5 Parameter Evaluasi

Parameter
Metode Pengukuran
Expected Comfort
Skala 1–5
Relevance
Skala 1–5
Explanation Clarity
Skala 1–5
Selection Time
Waktu yang dibutuhkan untuk memilih
Replacement Rate
Frekuensi item rekomendasi diganti
Rejection Rate
Frekuensi rekomendasi ditolak

Expected Comfort
Mengukur perkiraan kenyamanan pakaian berdasarkan kebutuhan dan kondisi responden.
Relevance
Mengukur kesesuaian rekomendasi dengan kebutuhan pengguna.
Explanation Clarity
Mengukur apakah pengguna memahami alasan sistem memberikan rekomendasi tersebut.
Selection Time
Mengukur waktu yang dibutuhkan pengguna untuk menentukan pilihan.
Replacement dan Rejection Rate
Mengukur seberapa sering pengguna mengganti atau menolak rekomendasi.
7.6 Validasi Hard Filter
Pelanggaran terhadap preferensi yang ditandai wajib dihindari harus dicegah oleh sistem.
Jika tidak ditemukan pelanggaran, hasil tersebut menunjukkan bahwa hard filter bekerja sesuai aturan.
Namun, hasil nol pelanggaran bukan bukti bahwa rekomendasi sudah lebih bermanfaat bagi pengguna.
7.7 Pelaporan
Hasil evaluasi harus mencantumkan:
Jumlah responden.
Karakteristik umum skenario pengujian.
Metode pengujian.
Hasil masing-masing sistem.
Perbedaan hasil.
Keterbatasan pengujian.
Potensi bias.
Tim tidak boleh mengklaim bahwa hasil dari 10–20 responden mewakili seluruh populasi.
8. Kebutuhan Nonfungsional

Kategori
Kebutuhan
Explainability
Alasan rekomendasi dapat ditelusuri ke atribut dan aturan
Privacy
Data pengguna dikelola sesuai kebutuhan fitur
Performance
Rekomendasi tidak bergantung pada layanan eksperimen yang tidak stabil
Reliability
Sistem tetap dapat berjalan ketika pengenalan gambar tidak tersedia
Data Integrity
Atribut tidak diketahui tidak boleh diisi dengan asumsi
User Control
Pengguna dapat mengubah preferensi dan menolak rekomendasi
Maintainability
Aturan rekomendasi dipisahkan ke dalam service modular

9. Risiko dan Mitigasi

Risiko
Dampak
Mitigasi
Data material tidak lengkap
Rekomendasi kurang akurat
Gunakan sumber data yang jelas dan tandai atribut unknown
Model pengenalan pakaian tidak akurat
Salah klasifikasi
Gunakan konfirmasi pengguna dan fallback manual
API pihak ketiga tidak diizinkan
Fitur tidak dapat digunakan
Validasi aturan kompetisi sebelum integrasi
Layanan inferensi terlalu berat
Performa aplikasi menurun
Bandingkan kebutuhan sumber daya sebelum memilih arsitektur
Personalisasi terlalu cepat berubah
Rekomendasi tidak stabil
Batasi perubahan bobot dan pertahankan kontrol pengguna
Rekomendasi tidak relevan
Pengguna menolak hasil
Lakukan evaluasi komparatif dengan pengguna
Atribut kenyamanan disimpulkan dari foto
Informasi menyesatkan
Pisahkan atribut visual dan atribut kenyamanan
Bias pada estimasi warna kulit
Hasil tidak adil
Tunda fitur dan lakukan validasi khusus sebelum pengembangan

10. Roadmap Pengembangan

Tahap
Pekerjaan
Prioritas
Tahap 1
Penyempurnaan katalog dan atribut pakaian
P0
Tahap 2
Pengembangan rule-based Mix and Match
P0
Tahap 3
Personalisasi preferensi adaptif
P0
Tahap 4
Normalisasi teks berbasis kamus
P0
Pengujian dan evaluasi sistem rekomendasi
P0
Tahap 6
Spike Clothing Image Recognition
P1
Tahap 7
Evaluasi kelayakan pengembangan lanjutan
P1
Tahap 8
Eksplorasi estimasi warna kulit dan bentuk wajah otomatis
P2


11. Keputusan Teknis yang Telah Ditetapkan

No.
Keputusan
Status
1
Mix and Match menggunakan rule-based recommendation
Disetujui
2
Personalisasi menggunakan bobot adaptif
Disetujui
3
Tidak melakukan retraining setiap unggahan atau interaksi
Disetujui
4
Normalisasi teks dimulai dengan kamus dan aturan
Disetujui
5
Atribut kenyamanan tidak dibaca dari foto
Disetujui
6
Pengenalan pakaian menjadi eksperimen P1
Disetujui
7
Arsitektur pengenalan pakaian belum ditentukan
Menunggu spike
8
Estimasi warna kulit otomatis berada di P2
Disetujui
9
Deteksi bentuk wajah otomatis berada di P2
Disetujui
10
Pilihan bentuk wajah manual tetap tersedia sebagai preferensi tambahan
Disetujui
11
Monk manual hanya dipertimbangkan untuk avatar
Bersyarat
12
Evaluasi menggunakan pembanding baseline dan sistem lengkap
Disetujui
13
Profiling pengguna baru menggunakan alur gamified click-only (Ya/Tidak & tap kartu) termasuk pemilihan `default_region_code` untuk cuaca BMKG real-time yang tetap bisa di-override manual di planner
Disetujui (Revisi PRD v1.2)


