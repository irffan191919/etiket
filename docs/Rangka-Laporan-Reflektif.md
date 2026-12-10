# Rangka Laporan Reflektif Latihan Industri

Disusun ikut borang penilaian REFLECTIVE REPORT (BHEA.BP.01.12A-00), 33 markah = 30%.
Setiap bahagian: apa yang penilai cari (dari rubrik), apa nak tulis, dan dari mana bahan boleh diambil.
Sasaran panjang: 20 hingga 30 muka surat termasuk lampiran. Tulis dalam ayat penuh, perenggan pendek, satu idea satu perenggan.

Bahasa: borang dan contoh slaid senior dalam Bahasa Inggeris. Jika program anda bentang dalam Bahasa Inggeris, tulis laporan ini dalam Bahasa Inggeris juga. Rangka ini dalam Bahasa Melayu supaya mudah difahami, bukan untuk disalin.

---

## Muka depan dan bahagian awal
- Muka depan: tajuk "Laporan Latihan Industri", nama, no. ID, program, nama organisasi, tempoh 12 Julai hingga 29 Oktober 2026, nama penyelia akademik dan penyelia industri.
- Pengakuan (declaration) dan tandatangan.
- Penghargaan: Puan Noor Azizah binti Idris, Encik Muhammad Anas bin Abd Rahim, kakitangan BTM, penyelia akademik, keluarga.
- Isi kandungan, senarai rajah, senarai jadual.

## Bab 1: Pengenalan  (rubrik 1: Report structure)
Penilai cari: ringkasan latihan, objektif laporan, objektif latihan, semuanya jelas dan menarik.

**1.1 Ringkasan latihan**
- Satu muka: di mana, berapa lama, bahagian mana, dua projek utama (portal pelancongan, eTiket) dan tugasan sampingan.
- Bahan: slaid 4 dalam Draf-Slide-Pembentangan-LI.md, log book Minggu 1 hingga 13.

**1.2 Objektif laporan**
- Kenapa laporan ini ditulis: mendokumen tugasan, menghubungkan teori dengan amalan, merekod masalah dan pengajaran, memenuhi syarat program.
- 4 hingga 5 poin, kemudian satu perenggan.

**1.3 Objektif latihan industri**
- Objektif program (dari buku panduan latihan industri, jika ada) dan objektif peribadi anda.
- Objektif peribadi: slaid 3 dalam draf slaid. Tulis dalam bentuk yang boleh dinilai semula dalam Bab 4 ("tercapai atau tidak").

**1.4 Skop laporan**
- Apa yang dilaporkan dan apa yang tidak (contoh: kod sumber penuh tidak dimuatkan, hanya tangkapan skrin).

## Bab 2: Latar belakang organisasi  (rubrik 1: Company background)
Penilai cari: latar belakang lengkap dan jelas, carta organisasi, butiran penyelia industri, rujukan.

**2.1 Majlis Bandaraya Alor Setar**
- Sejarah ringkas, peranan sebagai pihak berkuasa tempatan, visi dan misi, slogan "#bandarayaberdayahuni2035".
- Bahan: portal rasmi MBAS, carta organisasi berkuatkuasa 7 Jun 2026 (gambar yang anda hantar 8 Okt).

**2.2 Struktur organisasi**
- Datuk Bandar, Setiausaha, 9 Jabatan dan 8 Bahagian di bawah Pejabat Datuk Bandar. Masukkan carta organisasi MBAS sebagai Rajah 2.1.

**2.3 Bahagian Teknologi Maklumat**
- Di bawah Jabatan Khidmat Pengurusan. Ketua Bahagian Encik Muhammad Anas bin Abd Rahim.
- 3 unit: Infrastruktur dan Keselamatan ICT (Encik Norzawani), Sistem dan Aplikasi (Encik Azani Hafizi), Pentadbiran.
- 13 kakitangan, menjaga 26 sistem di Webnet, termasuk ePBT, iSedar, iHadir, ePBay, portal, e-mel.
- Masukkan carta organisasi BTM 2025 sebagai Rajah 2.2.
- Bahan: CARTA_ORGANISASI_BTM_2025(NEW).docx, senarai nama kakitangan BTM.docx.

**2.4 Penyelia industri**
- Nama, jawatan (Penolong Pegawai Teknologi Maklumat), unit, e-mel rasmi, nombor pejabat.
- Satu perenggan tentang cara beliau membimbing: demo berkala, maklum balas, keperluan pengguna.

**2.5 Rujukan**
- Senarai di hujung laporan: portal MBAS, dokumentasi REST API MBAS v1.5.2, manual PHP, MySQL, mana-mana buku teks kursus yang digunakan. Format APA atau ikut panduan program.

## Bab 3: Butiran pengalaman  (rubrik 2: Details of experience)
Penilai cari: tugasan diterangkan lengkap **dengan keutamaan**, pengetahuan akademik yang digunakan, kemahiran baharu dihuraikan mendalam.

**3.1 Senarai tugasan ikut keutamaan**
Jadual dahulu, kemudian satu subseksyen setiap tugasan. Susun ikut kepentingan, bukan ikut masa:

| Keutamaan | Tugasan | Minggu | Hasil |
|---|---|---|---|
| 1 | eTiket, sistem pengurusan aduan IT | 9 hingga 16 | Prototaip berfungsi, log masuk API, dokumentasi |
| 2 | Portal pelancongan Alor Setar | 1 hingga 8 | Mockup, rajah UML, laman web PHP |
| 3 | Banner Sistem Pengurusan Teknologi Maklumat | 4 | Banner siap untuk bahagian |
| 4 | Persediaan persekitaran kerja | 4 | Laragon, VS Code, phpMyAdmin |
| 5 | AJK Majlis Anugerah Perkhidmatan Cemerlang | 7 | Penyediaan makanan |

**3.2 Tugasan 1: eTiket** (bahagian paling panjang, 5 hingga 7 muka)
- Masalah yang dihadapi BTM sebelum ini (slaid 6).
- Keperluan yang dikumpul: daripada penyelia, Ketua Bahagian, staf lain. Sebut perubahan keperluan (modul taip bebas, Ketua Unit tamatkan tiket) sebagai contoh cara anda bekerja dengan pengguna.
- Reka bentuk: 6 peranan, aliran tiket (rajah aliran sebagai Rajah 3.1), struktur pangkalan data ringkas (jadual utama sahaja).
- Pembangunan: PHP 8, MySQL 8, tanpa rangka kerja, dwibahasa, keselamatan (CSRF, prepared statements, semakan jenis fail).
- Integrasi: log masuk ID staf melalui REST API MBAS, diuji 15 September; senarai staf HR 813 orang diimport 8 Oktober; 26 sistem; 54 jabatan.
- Pengujian: ujian setiap peranan, dua tiket dijalankan hujung ke hujung pada 8 Oktober (laluan PIC dan laluan pembekal).
- Hasil: tangkapan skrin halaman utama setiap peranan, halaman tiket, laporan. Letak dalam lampiran, rujuk dari teks.
- Bahan: docs/Laporan-Projek-eTiket.docx (ambil fakta, jangan salin perenggan), log book Minggu 9 hingga 13.

**3.3 Tugasan 2: Portal pelancongan**
- Mockup dengan alat AI, rajah Use Case / Class / Activity, laman PHP, maklum balas dan pembaikan.
- 2 hingga 3 muka, dengan 2 tangkapan skrin.

**3.4 Tugasan 3 hingga 5**
- Setengah muka setiap satu. Nyatakan apa yang dibuat dan apa yang dipelajari (kerja berpasukan, komunikasi, protokol majlis rasmi).

**3.5 Pengetahuan akademik yang digunakan**
Untuk setiap satu, sebut kursus dan contoh tepat di mana ia digunakan:
- Pengaturcaraan web: PHP, HTML, CSS, JavaScript, contoh borang hantar tiket.
- Pangkalan data: reka bentuk jadual, kunci asing, SQL, contoh jadual tickets dan users.
- Analisis dan reka bentuk sistem: UML untuk portal, aliran kerja untuk eTiket.
- Reka bentuk antara muka: prinsip kesederhanaan, satu tindakan utama setiap skrin.

**3.6 Kemahiran baharu**
Setiap kemahiran: apa, bagaimana dipelajari, contoh dalam kerja. Ini bahagian yang penilai mahu "tahap tinggi":
- Integrasi REST API dengan token, pengendalian ralat 401, 422, 429, 503.
- Keselamatan aplikasi web yang sebenar, bukan teori.
- Logik proses kerja: status, SLA, masa berhenti semasa dengan pembekal.
- Mengumpul keperluan daripada pengguna pelbagai umur dan menerima perubahan.
- Dokumentasi teknikal dan panduan pengguna.
- Alat: Laragon, Mailpit, phpMyAdmin, alat bantu AI dalam pembangunan (nyatakan secara jujur bagaimana ia digunakan dan apa yang anda putuskan sendiri).
- Kemahiran insaniah: pembentangan kepada penyelia, kerja berdikari bila penyelia tiada.

## Bab 4: Masalah dan penyelesaian  (rubrik 3: Issues and solutions)
Penilai cari: faham sifat masalah dan konteksnya, **beberapa strategi dari sudut berbeza**, bukan satu sahaja.

Untuk setiap masalah, guna struktur yang sama: Masalah, Kenapa ia berlaku, Pilihan yang dipertimbangkan (sekurang-kurangnya dua), Apa yang dipilih dan kenapa, Hasil.

**4.1 API tidak memberitahu peranan staf**
- Pilihan: peranan ikut jawatan HR; peranan ditetapkan manual dalam eTiket; campuran. Dipilih: manual untuk 13 staf BTM, automatik Pengguna untuk yang lain, dengan padanan ID staf, e-mel, nama.

**4.2 Nama Bahagian dari API tidak sama dengan carta organisasi**
- Pilihan: ubah carta ikut API; padanan toleran; senarai HR ikut no. pekerja. Dipilih: ketiga-tiga berlapis.

**4.3 Keperluan berubah selepas setiap demo**
- Pilihan: tolak perubahan; terima semua; demo berkala dan buang ciri yang tidak perlu. Dipilih: yang ketiga. Contoh: senarai modul jadi taip bebas, gambar skrin wajib jadi pilihan.

**4.4 Pengguna pelbagai umur dan tahap IT**
- Pilihan: latihan; antara muka ringkas; kedua-duanya. Dipilih: bahasa mudah, butang besar, satu tindakan utama setiap skrin, dwibahasa.

**4.5 Penyelia tiada atau mesyuarat ditangguh**
- Pilihan: tunggu; teruskan dengan andaian; rancang kerja yang boleh dibuat sendiri. Dipilih: dokumentasi, data demo, ujian, laporan.

**4.6 Data demo dan risiko hilang kerja**
- Sandaran sebelum setiap perubahan besar, julat ID demo berasingan, dan pengajaran dari 8 Oktober bila tiga fail kembali ke versi lama: perlunya kawalan versi (git).

## Bab 5: Refleksi dan kesimpulan  (rubrik 4: Reflection)
Penilai cari: semak semula objektif, apa yang dipelajari melampaui tugasan, perhatian kepada persekitaran kerja, kesimpulan yang menarik.

**5.1 Semakan objektif**
- Jadual: setiap objektif dari 1.3, tercapai atau tidak, bukti.

**5.2 Nilai dan pengajaran melampaui tugasan**
- Budaya kerja kerajaan tempatan: protokol, surat rasmi, mesyuarat, gotong-royong.
- Apa yang diperhatikan tentang cara BTM bekerja: 13 orang menjaga 26 sistem dan 800 staf, kenapa sistem aduan diperlukan.
- Perubahan pada diri: keyakinan membentang, bertanya, menerima kritikan, bekerja tanpa diawasi.

**5.3 Cadangan**
- Kepada BTM: pasang eTiket di pelayan, masukkan ID staf, guna berperingkat, kawalan versi untuk kod.
- Kepada program atau pelatih akan datang: 2 hingga 3 cadangan ikhlas.

**5.4 Kesimpulan**
- Satu muka. Rumus latihan, objektif tercapai, sumbangan kepada organisasi, hala tuju anda selepas ini.

## Lampiran  (rubrik 5 dan 6: Log book, Overall format)
- Lampiran A: Log book harian, lengkap dan ditandatangani sekurang-kurangnya sekali seminggu. Minggu 14 hingga 16 perlu diisi dan ditandatangani bila penyelia kembali.
- Lampiran B: Carta organisasi MBAS dan BTM.
- Lampiran C: Tangkapan skrin eTiket (log masuk, halaman utama 6 peranan, borang hantar tiket, halaman tiket, laporan).
- Lampiran D: Tangkapan skrin portal pelancongan dan rajah UML.
- Lampiran E: Surat tawaran dan surat lapor diri, jika dibenarkan.
- Lampiran F: Gambar aktiviti (majlis anugerah, gotong-royong).

Format keseluruhan: fon seragam, tajuk bernombor, rajah dan jadual bernombor dengan kapsyen, nombor muka surat, rujukan dalam teks. Semak ejaan sebelum hantar.

---

## Pelan minggu ini (penyelia outstation)
| Hari | Tulis |
|---|---|
| Ahad | Bab 1 dan Bab 2 (bahan sudah ada semua) |
| Isnin | Bab 3.1 hingga 3.2 (eTiket) |
| Selasa | Bab 3.3 hingga 3.6 |
| Rabu | Bab 4 |
| Khamis | Bab 5, lampiran, semak format |
