# Panduan Menerangkan Sistem eTiket

Panduan ini membantu anda membentangkan eTiket kepada penyelia, rakan sekerja
atau panel penilai. Ia disusun mengikut urutan yang mudah diikuti: mula dengan
masalah, kemudian peranan, kemudian aliran tiket, kemudian ciri sokongan, dan
akhir sekali demo. Setiap bahagian ada **apa yang perlu dikatakan**, **apa yang
perlu ditunjukkan** dan **soalan yang mungkin ditanya**.

Anggaran masa: 20 hingga 30 minit termasuk demo. Jika masa singkat, gunakan
bahagian 1, 2, 4, 5 dan 11 sahaja.

Akaun demo (kata laluan semuanya `password`):

| Peranan | Nama pengguna | Siapa |
|---|---|---|
| Pengguna | `user` (atau ID staf `10234`) | Aiman Hakim, Bahagian Pengurusan Harta, Jabatan Penilaian dan Pengurusan Harta |
| Admin | `admin` | Liliwaty binti Sulaiman, Pembantu Tadbir, Unit Pentadbiran BTM (juga `halimah.ibrahim`, `azizi.aziz`) |
| Ketua Unit | `ketuaunit` | Azani Hafizi bin Abdul Rahim, Ketua Unit Sistem dan Aplikasi (Norzawani bin Jusoh, Unit Infrastruktur dan Keselamatan ICT, ialah `norzawani.jusoh`) |
| PIC | `pic` | Muhammad Syakir bin Mohd Sukor, Penolong Pegawai Teknologi Maklumat (enam PIC lain ialah kakitangan BTM yang selebihnya) |
| Vendor | `vendor` | Farhan Zaki, Pembekal ePBT Sdn Bhd (demo) |
| Ketua Bahagian | `superadmin` | Muhammad Anas bin Abd Rahim, Ketua Bahagian Teknologi Maklumat |

Sebelum bentang, import semula `schema.sql` melalui phpMyAdmin supaya data demo
kembali ke keadaan asal, dan pastikan Mailpit berjalan di
`http://localhost:8025` untuk menunjukkan e-mel.

---

## 1. Pembukaan: masalah yang diselesaikan

**Apa yang perlu dikatakan**

"Sebelum ini, aduan IT di majlis dibuat melalui telefon, WhatsApp atau e-mel.
Tiada rekod berpusat, tiada nombor rujukan, dan tiada cara untuk tahu berapa
lama sesuatu aduan sudah menunggu. Apabila dua orang melaporkan masalah yang
sama, kedua-duanya dikendalikan berasingan. Apabila staf IT bercuti, aduan
yang dihantar kepadanya tersangkut.

eTiket ialah sistem pengurusan aduan IT dalaman untuk majlis. Setiap masalah
menjadi satu tiket bernombor, dengan keutamaan, pemilik, sasaran masa, dan
rekod penuh setiap perubahan. Ia dibina dengan PHP dan MySQL, tanpa rangka
kerja luar, dan berjalan di pelayan majlis sendiri, jadi tiada data keluar
dari rangkaian majlis."

**Apa yang perlu ditunjukkan**

Halaman log masuk sahaja. Tunjukkan suis bahasa EN / BM di penjuru, dan
sebut bahawa keseluruhan sistem ada dalam kedua-dua bahasa dan setiap orang
memilih bahasa sendiri.

**Soalan yang mungkin ditanya**

- *Perlukah internet?* Tidak. Ia berjalan sepenuhnya di rangkaian dalaman.
  Hanya e-mel keluar memerlukan pelayan mel majlis.
- *Berapa kos lesen?* Tiada. Semua kod ialah milik majlis.

---

## 2. Tiga peranan dan model meja bantuan berpusat

**Apa yang perlu dikatakan**

"Ada tiga peranan. Satu halaman log masuk untuk semua; peranan akaun yang
menentukan apa yang dilihat.

**Pengguna** ialah mana-mana kakitangan majlis. Mereka menghantar tiket,
menjejak tiket sendiri, dan membuka semula tiket jika masalah berulang.
Mereka tidak menetapkan keutamaan dan tidak boleh melihat tiket orang lain.

**Admin** ialah penyelaras meja bantuan. Mereka membuat triaj, menetapkan
keutamaan, memilih PIC yang ada (senarai menunjukkan siapa yang
mengendalikan sistem itu dan berapa tiket yang sedang dipegang), menggabung
tiket pendua, dan mengurus akaun pengguna.

**PIC** ialah juruteknik IT. Setiap seorang hanya melihat giliran sendiri
dan mengendalikan tiket: Dalam Tindakan, Ditangguh Sementara, Di Pihak Vendor,
Selesai.

**Vendor** ialah syarikat luar dengan log masuk sendiri. Mereka hanya
melihat tiket yang diserahkan kepada syarikat mereka, mengemas kini rujukan
dan tarikh jangkaan, berbual dengan IT di saluran yang tidak dilihat
penghantar, dan menghantar tiket semula apabila dibaiki.

**Ketua Unit** ialah ketua unit dalam Bahagian Teknologi Maklumat. Admin
merujuk setiap tiket kepada seorang Ketua Unit, yang menentukan sama ada PIC
membaikinya atau perlu vendor, dan yang menyemak pembaikan apabila siap.

**Ketua Bahagian** ialah ketua Bahagian Teknologi Maklumat (peranan akaun
masih dinamakan Ketua Bahagian). Beliau menamatkan setiap tiket yang telah
disemak dan memaklumkan pelapor, mengurus akaun admin dan Ketua Unit, serta
mengawal tetapan sistem. Boleh ada lebih daripada seorang, contohnya ketua
dan timbalan, supaya cuti tidak menghalang tiket.

Sistem ini berjalan sebagai **meja bantuan IT berpusat**. Maksudnya semua
admin ialah satu pasukan IT yang melihat tiket dari semua jabatan. Staf
Pelesenan yang ada masalah dengan Portal HR tidak perlu tahu siapa yang
menjaga sistem itu; tiketnya sampai kepada seluruh pasukan IT dan sesiapa
yang sesuai mengambilnya. Jika satu hari nanti jabatan besar mempunyai staf
IT sendiri, ada suis dalam Tetapan sistem untuk menukar kepada model setiap
jabatan, di mana admin hanya melihat jabatan sendiri."

**Apa yang perlu ditunjukkan**

Log masuk sebagai `user`, tunjuk bar sisi yang pendek (Halaman Utama, Hantar
tiket, Tiket saya). Log keluar, log masuk sebagai `superadmin`, tunjuk bar
sisi penuh dengan bahagian emas "Pentadbiran sistem". Sebut: "Warna emas
hanya muncul untuk perkara yang menjejaskan seluruh majlis."

**Soalan yang mungkin ditanya**

- *Kenapa bukan setiap jabatan ada admin sendiri?* Kerana sistem-sistem ini
  dibangunkan dan diselenggara oleh jabatan IT. Model berpusat mengelakkan
  tiket tersangkut di jabatan yang tidak mampu membaikinya.
- *Bolehkah pengguna ditugaskan kerja?* Tidak. Hanya admin boleh menerima
  tugasan. Pengguna hanya melapor dan menjejak.

---

## 3. Akaun: siapa mencipta

**Apa yang perlu dikatakan**

"Tiada sesiapa mendaftar sendiri. Rantaiannya begini: pangkalan data
mencipta Ketua Bahagian pertama, Ketua Bahagian mencipta akaun Admin, PIC dan
vendor, dan Admin mencipta akaun pengguna. Setiap akaun baharu mendapat kata
laluan sementara yang dipaparkan sekali kepada pencipta dan dihantar melalui
e-mel; orang itu dipaksa menukarnya pada log masuk pertama.

Log masuk menggunakan Nombor Pekerja dan kata laluan ePBT melalui REST API
MBAS, jadi tiada pendaftaran sendiri dan tiada apa-apa yang perlu diisi oleh
kakitangan: akaun dicipta sendiri pada log masuk pertama daripada profil
staf."

**Apa yang perlu ditunjukkan**

1. Log masuk sebagai `superadmin`. Buka Urus PIC dan tunjuk sistem yang
   dikendalikan setiap PIC. Buka Akaun vendor dan tunjuk setiap satu terikat
   kepada syarikat vendor.
2. Buka Urus pengguna, klik Tambah pengguna, dan tunjuk notis kata laluan
   sementara yang muncul selepas akaun dicipta.

**Soalan yang mungkin ditanya**

- *Bagaimana kakitangan baharu masuk?* Nombor Pekerja mereka berfungsi pada
  hari pertama; akaun eTiket dicipta sendiri pada log masuk pertama. Admin
  hanya perlu mencipta akaun secara manual jika sumber log masuk ditukar
  kepada kata laluan eTiket.
- *Selamatkah hantar kata laluan sementara melalui e-mel?* Ia ke alamat
  kerja rasmi dan sistem memaksa penukaran pada log masuk pertama.

---

## 4. Aliran hayat tiket, dari hantar hingga tutup

**Apa yang perlu dikatakan**

"Satu tiket ada dua paksi berasingan: **keutamaan** dan **status**.

Keutamaan bermula kosong, dipanggil Perlu triaj. Pengguna tidak memilih
keutamaan sendiri. Mereka memilih sistem dan modul daripada senarai dan
menghuraikan masalah. Admin yang menentukan Tinggi, Sederhana atau Rendah
selepas membaca tiket.

Status bergerak: Terbuka, Dengan Ketua Unit, Dalam Tindakan, Ditangguh
Sementara atau Di Pihak Vendor jika perlu, Selesai, Disemak Ketua Unit, dan
Ditutup. PIC atau vendor membawa tiket sehingga Selesai, Ketua Unit menyemak,
dan hanya Ketua Bahagian menamatkannya. Ini memberi dua titik semakan
sebelum tiket dianggap selesai.

Nombor tiket menggunakan kod jabatan penghantar dan nombor berjalan,
contohnya `PPH-PH-0035` bermaksud tiket ke-35 dari Bahagian Pengurusan Harta, Jabatan Penilaian dan Pengurusan Harta. Kod
dicadangkan oleh sistem apabila jabatan baharu ditambah, boleh ditukar
sehingga tiket pertama dikeluarkan, kemudian dikunci supaya rujukan yang
sudah dicetak kekal sah."

Langkah demi langkah:

1. **Pengguna hantar.** Pilih sistem dan modul daripada dua menu, tulis
   huraian, tampal tangkapan skrin (Ctrl+V) atau pilih fail imej, dan
   lampirkan fail lain jika perlu. Semasa menaip, sistem memberi amaran jika
   ada tiket serupa (bahagian 5).
2. **Sistem memproses dalam satu transaksi.** Nombor dikeluarkan dengan
   kunci baris supaya dua penghantaran serentak tidak berlanggar. Admin IT
   diberitahu melalui loceng dan e-mel. Penghantar mendapat e-mel
   pengesahan.
3. **Keutamaan automatik, kemudian admin rujuk.** Semasa penghantaran,
   peraturan kata kunci membaca keterangan masalah dan menetapkan Tinggi,
   Sederhana atau Rendah (Sederhana jika tiada yang sama) dan kiraan masa
   bermula. Tugas admin ialah merujuk tiket kepada seorang Ketua Unit;
   senarai menunjukkan unit siapa yang menjaga sistem itu dan berapa tiket
   yang dipegang.
4. **Ketua Unit tentukan.** Senarai "Ditugaskan kepada" memaparkan PIC dan
   vendor bersama. Dalaman: pilih PIC, dan tiket terus ke Dalam Tindakan.
   Luaran: pilih vendor dan masukkan nombor rujukan serta tarikh yang
   dijanjikan; tiket terus **Di Pihak Vendor**, keutamaan menjadi Tinggi,
   kiraan masa dihentikan sementara dan pengguna dimaklumkan siapa yang
   mengendalikannya. PIC yang tidak dapat membaiki tiket memilih vendor
   dalam senarai yang sama.
5. **PIC atau vendor baiki.** PIC menulis catatan penyelesaian dan
   menandakan Selesai; jika PIC tidak dapat membaikinya, dia serahkan kepada
   vendor, yang menghantar semula apabila siap. Kedua-duanya berakhir pada
   Selesai dan Ketua Unit dimaklumkan.
6. **Ketua Unit semak.** "Semak pembaikan" di Halaman Utama atau halaman
   tiket: "Sudah disemak — hantar kepada Ketua Bahagian" (status Disemak
   Ketua Unit), atau Hantar semula dengan catatan, yang mengembalikan tiket
   kepada PIC.
7. **Ketua Bahagian tamatkan.** Panel "Untuk ditamatkan" menyenaraikan tiket
   yang telah disemak. Satu klik "Tamatkan dan maklumkan pelapor": tiket
   Ditutup, pelapor menerima e-mel, dan panel Hubungi pelapor menawarkan
   mesej Gmail satu klik untuk ucapan peribadi.
8. **Kedua-dua pihak boleh berkomen.** Halaman tiket ada panel Komen:
   pengguna bertanya atau menambah butiran, admin membalas, dan setiap pihak
   dimaklumkan melalui loceng dan e-mel. Admin juga boleh tinggalkan nota
   dalaman yang tidak dilihat pengguna. Sebut: "Tidak perlu lagi kejar
   melalui telefon; perbualan ada pada tiket."
9. **Pengguna boleh buka semula** dalam tempoh 30 hari jika masalah
   berulang. Tiket kembali kepada admin dengan alasan pengguna.

**Apa yang perlu ditunjukkan**

Log masuk sebagai `user`, pilih sistem "SISTEM EPBT" dan modul
"Sewaan", dengan huraian "Invois sewaan tidak dapat dijana, halaman beku".
Perhatikan amaran tiket serupa muncul (PPH-PH-0001 ada masalah yang sama).
Pilih "Ia berbeza, hantar juga". Tunjuk nombor tiket baharu `PPH-PH-0002`.

Log masuk sebagai `admin`, buka tiket itu dan rujuk kepada Ketua Unit
Azani Hafizi. Log masuk sebagai `ketuaunit`, tugaskan PIC Syakir. Log masuk sebagai
`pic`, tulis catatan dan tandakan Selesai. Kembali sebagai `ketuaunit`,
"Sudah disemak — hantar kepada Ketua Bahagian". Sebagai `superadmin`,
"Tamatkan dan maklumkan pelapor", kemudian tunjuk e-mel di Mailpit dan
pautan Gmail di Halaman Utama.

**Soalan yang mungkin ditanya**

- *Kenapa PIC tidak boleh tutup sendiri?* Dua semakan bebas: Ketua Unit
  mengesahkan pembaikan itu betul, Ketua Bahagian mengesahkan pelapor
  dimaklumkan. Ini juga memberi pengurusan gambaran kualiti kerja setiap unit.
- *Apa jadi kalau Ketua Bahagian tidak tamatkan?* Tiket kekal dalam panel
  "Untuk ditamatkan" dan loceng peringatan; timbalan dengan peranan yang sama
  boleh menamatkannya.

---

## 5. Pengesanan tiket serupa dan penggabungan

Ini bahagian yang perlu diterangkan paling teliti, kerana ia yang paling
kerap ditanya "macam mana sistem tahu?".

**Apa yang perlu dikatakan**

"Sistem membandingkan dua perkara: **sistem dan modul** yang dipilih dan
**perkataan bermakna** dalam huraian dan langkah.

Pertama, teks dipecahkan kepada perkataan. Perkataan pendek di bawah tiga
huruf dibuang. Kira-kira seratus perkataan pengisi dalam Bahasa Melayu dan
Inggeris juga dibuang: 'tidak', 'boleh', 'sistem', 'masalah', 'the',
'cannot', 'error' dan seumpamanya. Ini penting; jika tidak, hampir semua
tiket akan kelihatan serupa kerana semuanya mengandungi 'tidak boleh'.

Kedua, sistem melihat tiket yang masih terbuka dalam 60 hari terakhir. Dalam
model berpusat, itu tiket dari semua jabatan, kerana kegagalan rangkaian
yang sama dilaporkan oleh Pelesenan dan Kewangan serentak.

Ketiga, setiap tiket calon diberi markah: satu markah bagi setiap perkataan
bermakna yang sama, dan dua markah tambahan jika modulnya sama. Tiket
dianggap serupa jika modul sama dan sekurang-kurangnya satu perkataan sama,
atau jika tiga atau lebih perkataan sama walaupun modul berbeza. Peraturan
kedua menangkap orang yang menamakan modul secara berbeza tetapi
menerangkan kegagalan yang sama.

Amaran ini muncul di tiga tempat. Semasa pengguna menaip, senarai 'Sudah
dilaporkan?' muncul di bawah huraian dengan perkataan yang sepadan. Apabila
mereka tekan Hantar, semakan yang sama dijalankan di pelayan dan borang
kembali dengan dua butang: 'Masalah yang sama, jangan hantar' atau 'Ia
berbeza, hantar juga'. Tiada apa-apa dicipta sehingga mereka memilih. Dan
di halaman tiket, admin melihat panel 'Pendua tiket lain?' dengan pilihan
Gabung.

Menggabungkan tidak memadam apa-apa. Tiket pendua ditutup dan ditanda
Merged dengan pautan ke tiket asal. Penghantar pendua menjadi pengikut
tiket asal, jadi setiap kemas kini tiket asal sampai kepada kedua-dua orang,
dan dia boleh membuka tiket asal dari senarai Tiket saya."

**Apa yang perlu ditunjukkan**

Gunakan tiket `PPH-PH-0002` yang baru dihantar. Sebagai `admin`, buka tiket
itu, tunjuk panel "Pendua tiket lain?" yang menyenaraikan PPH-PH-0001 dengan
perkataan yang sama. Klik "Gabung ke dalam PPH-PH-0001", sahkan. Tunjuk
sepanduk pada PPH-PH-0002 dan senarai "Digabungkan ke dalam tiket ini" pada
PPH-PH-0001. Log masuk sebagai `user` dan tunjuk PPH-PH-0001 kini muncul dalam
Tiket saya sebagai tiket yang diikuti.

**Soalan yang mungkin ditanya**

- *Bagaimana jika sistem salah dan kedua-duanya memang berbeza?* Amaran
  hanyalah amaran. Pengguna boleh hantar juga, dan admin tidak wajib
  menggabungkan.
- *Bolehkah ambang ditukar?* Boleh, dua peraturan itu sahaja yang perlu
  diubah, dalam kod `includes/similar.php`. Ia boleh dipindahkan ke Tetapan
  sistem jika perlu.

---

## 6. Keutamaan dan cadangan kata kunci

**Apa yang perlu dikatakan**

"Pengguna tidak dipercayai untuk memilih keutamaan sendiri, kerana semua
orang rasa masalah sendiri paling penting. Sebaliknya, sistem
menetapkannya secara automatik daripada kata kunci, dan PIC membetulkannya
jika perlu selepas membaca masalah.

Cadangan datang daripada senarai kata kunci dalam Tetapan sistem, dalam
kedua-dua bahasa. Contohnya 'seluruh pejabat' atau 'tidak boleh log masuk'
mencadangkan Tinggi; 'lambat' mencadangkan Sederhana. Perkataan penuh
sahaja, tidak kira huruf besar kecil. Jika tiada yang sepadan, tiket
menjadi Sederhana.

Rekod aktiviti merekodkan sebarang perubahan kemudian bersama apa yang
ditetapkan peraturan, jadi selepas beberapa bulan majlis boleh melihat sama
ada senarai kata kunci perlu ditambah baik. Ketua Bahagian boleh
menambah, mematikan atau memadam kata kunci tanpa menyentuh kod."

**Apa yang perlu ditunjukkan**

Sebagai `superadmin`, Tetapan sistem, panel Kata kunci keutamaan. Tambah
kata kunci baharu, contohnya "kaunter" dengan Tinggi. Kembali ke tiket yang
perlu triaj dan klik "Jalankan cadangan semula".

---

## 7. Sasaran masa, Ditangguh Sementara, Lewat dan Amaran terlalu lewat

**Apa yang perlu dikatakan**

"Setiap keutamaan ada dua sasaran dalam jam, ditetapkan oleh Ketua Bahagian:
sasaran tindak balas, iaitu bila kerja mesti bermula, dan sasaran
penyelesaian. Nilai lalai ialah Tinggi 4 dan 24 jam, Sederhana 8 dan 72 jam,
Rendah 24 dan 120 jam.

Jam bermula apabila admin menetapkan keutamaan, bukan apabila tiket
dihantar, supaya triaj yang lambat tidak menghukum admin yang mengambil
tiket itu. Tetapi triaj yang lambat masih kelihatan dalam laporan.

Jika admin perlu menunggu vendor atau alat ganti, dia meletakkan tiket
Ditangguh Sementara dengan sebab yang wajib diisi. Jam berhenti. Apabila kerja
disambung, jam berjalan semula dan tempoh tangguh direkodkan.

Tiket yang melepasi sasaran penyelesaian ditanda Lewat dengan lencana
merah di setiap senarai, dan admin diberitahu. Jika ia melepasi sasaran
sebanyak tempoh tangguh tambahan, iaitu 24 jam, ia menjadi "Amaran: terlalu lewat": muncul dalam
panel merah di Halaman Utama Ketua Bahagian dan Ketua Bahagian diberitahu.
Notifikasi ini dijana sekali sahaja bagi setiap tiket dan orang, jadi tiada
banjir loceng."

**Apa yang perlu ditunjukkan**

Halaman tiket, panel Sasaran masa. Tukar status ke Ditangguh Sementara,
tunjuk kotak sebab yang muncul, simpan, tunjuk panel berubah kepada
"Dihentikan sementara". Halaman Utama `superadmin`, panel Amaran: tiket terlalu lewat.

---

## 8. Notifikasi dan e-mel

**Apa yang perlu dikatakan**

"Setiap peristiwa menghasilkan satu notifikasi bagi setiap penerima, dan
satu e-mel bagi setiap penerima. Orang yang melakukan tindakan tidak
menerima notifikasi tentang tindakannya sendiri.

Teks notifikasi dibina daripada jenis dan parameter semasa dipaparkan,
bukan semasa dicipta. Sebab itu pengguna yang menukar bahasa hari ini
melihat notifikasi lama dalam bahasa baharu.

E-mel dibariskan dalam pangkalan data dan dihantar beberapa pucuk setiap
muat halaman, atau oleh skrip berjadual. Jika pelayan mel rosak, laman web
tidak menjadi perlahan; sistem berundur lima minit dan mencuba semula.
Empat e-mel menggunakan templat yang boleh disunting oleh Ketua Bahagian:
tiket diterima, tiket selesai, akaun baharu, dan permohonan tetapan semula
kata laluan."

**Apa yang perlu ditunjukkan**

Loceng di bar atas dengan kiraan belum dibaca. Halaman Notifikasi dengan
penapis "Belum dibaca sahaja". Mailpit dengan senarai e-mel dalam kedua-dua
bahasa. Tetapan sistem, panel Penghantaran e-mel, butang "Hantar e-mel
ujian kepada saya".

---

## 9. Tetapan sistem

**Apa yang perlu dikatakan**

"Semua tetapan berada di satu halaman, hanya untuk Ketua Bahagian, dan setiap
perubahan direkodkan dalam audit. Tiada satu pun memerlukan pengaturcara."

Senaraikan panel mengikut urutan halaman:

1. **Modul**: sistem yang boleh dilaporkan. Tambah nama baharu, hidup atau
   matikan, buang jika tiada tiket merujuknya.
2. **Dasar keselamatan**: ditetapkan oleh dasar majlis dan dipaparkan
   baca sahaja (kata laluan 12 aksara, sesi 15 minit, tiada auto-tutup
   supaya setiap tiket disahkan Ketua Bahagian); hanya model sokongan
   (berpusat atau setiap jabatan) boleh diubah.
3. **Jabatan dan kod tiket**: tambah jabatan; kod dicadangkan secara
   automatik daripada nama, contohnya "Jabatan Perancangan Bandar" menjadi
   JPB, boleh ditukar sehingga tiket pertama dikeluarkan.
4. **Sasaran masa**: jam bagi setiap keutamaan.
6. **Kata kunci keutamaan**.
7. **Penghantaran e-mel**: status, baris gilir, ujian, cuba semula.
8. **Templat notifikasi**.

**Apa yang perlu ditunjukkan**

Panel Jabatan dan kod tiket. Taip "Jabatan Perancangan Bandar" dan tunjuk
kod JPB muncul secara langsung dengan pratonton "JPB-0001". Tukar kepada
"PLAN" untuk menunjukkan ia boleh diubah. Jangan simpan jika mahu data demo
kekal bersih.

---

## 10. Keselamatan dan log audit

**Apa yang perlu dikatakan**

"Setiap tindakan yang bermakna menulis satu baris audit: siapa, apa,
sasaran, jabatan, alamat IP dan masa. Log masuk dan keluar, setiap
perubahan tiket, setiap perubahan akaun, setiap tetapan, setiap eksport.
Ketua Bahagian boleh mencari dan mengeksportnya ke CSV.

Dari segi teknikal: token CSRF pada setiap borang, kata laluan disimpan
sebagai hash, semua output dilepaskan untuk mengelakkan skrip silang, setiap
pertanyaan pangkalan data dihadkan mengikut peranan dalam SQL itu sendiri,
muat naik disemak mengikut jenis fail sebenar dan tidak boleh dilaksanakan,
dan folder konfigurasi dilindungi daripada capaian web."

**Apa yang perlu ditunjukkan**

Halaman Rekod aktiviti sebagai `superadmin`. Cari "Approved" untuk menunjukkan
kelulusan akaun tadi.

---

## 11. Skrip demo penuh (12 minit)

Jika anda mahu satu jalan cerita berterusan dan bukan bahagian demi
bahagian, ikut urutan ini. Setiap langkah ialah satu skrin.

1. **Halaman log masuk.** Tunjuk suis bahasa dan lima akaun demo.
2. **Log masuk `superadmin`.** Buka Urus PIC: juruteknik dan sistem yang
   dikendalikan setiap seorang. Buka Akaun vendor.
3. **Mailpit.** Biarkan terbuka di tab kedua untuk e-mel yang menyusul.
4. **Log keluar.**
5. **Log masuk `user`.** Hantar tiket tentang SISTEM EPBT (modul Sewaan). Tunjuk
   amaran tiket serupa semasa menaip. Hantar juga. Nombor `PPH-PH-0002`.
6. **Log masuk `admin`.** Halaman Utama menunjukkan tiket menunggu Ketua
   Unit. Buka PPH-PH-0002, tunjuk panel tiket sama, gabungkan ke PPH-PH-0001. Buka
   PPH-PH-0001 dan rujuk kepada Ketua Unit Azani Hafizi.
7. **Log masuk `ketuaunit`.** Halaman Utama menunjukkan PPH-PH-0001 untuk
   diputuskan dan KEW-AKN-0001 untuk disemak (PIC Syakir sudah membaikinya).
   Tugaskan PIC Syakir kepada PPH-PH-0001, kemudian "Sudah disemak — hantar
   kepada Ketua Bahagian" pada KEW-AKN-0001.
8. **Log masuk `superadmin`.** Panel "Untuk ditamatkan" menunjukkan KEW-AKN-0001.
   Klik "Tamatkan dan maklumkan pelapor". Tunjuk e-mel di Mailpit.
9. **Log masuk `user`.** Tiket saya menunjukkan PPH-PH-0001 Ditutup dengan
   pilihan "Masalah belum selesai?" untuk buka semula.
10. **Log masuk `superadmin`.** Rekod aktiviti menunjukkan keseluruhan cerita
    tadi dari atas ke bawah. Tutup dengan Tetapan sistem sebagai bukti tiada
    apa-apa memerlukan pengaturcara.

---

## 12. Soalan sukar dan jawapannya

**"Kenapa tidak guna perisian sedia ada seperti Jira atau Freshdesk?"**
Kos lesen berulang, data disimpan di luar negara, dan ciri yang jauh
melebihi keperluan majlis. eTiket dibina khusus mengikut proses majlis,
dalam Bahasa Melayu, dan boleh diubah oleh pasukan IT sendiri.

**"Bagaimana jika pelayan rosak?"**
Sistem hanya bergantung pada PHP dan MySQL. Sandaran pangkalan data biasa
memulihkan segala-galanya. Fail `schema.sql` mencipta semula struktur dari
kosong dalam beberapa saat.

**"Bolehkah ia berkembang ke jabatan lain atau sistem lain?"**
Jabatan dan modul ditambah dari Tetapan sistem tanpa kod. Kod tiket
dicadangkan secara automatik.

**"Adakah pengguna akan menggunakannya?"**
Tiada latihan diperlukan: satu borang dengan lima medan, dalam bahasa
mereka, dengan amaran jika masalah sudah dilaporkan. Dan mereka mendapat
e-mel pada setiap perubahan, jadi mereka tidak perlu log masuk untuk
mengetahui status.

**"Bagaimana kita tahu pasukan IT berprestasi?"**
Laporan tiket dan Laporan pembekal dengan muat turun Excel dan PDF, senarai setiap tiket dengan masa membaiki dan tiket lewat ditanda, carta tiket setiap hari dengan
penjelasan lonjakan, dan log audit yang merekodkan keutamaan yang
dicadangkan berbanding yang dipilih.

**"Apa yang belum ada?"**
Jawab dengan jujur. Tiada pengesahan dua faktor; log masuk akan menggunakan
ID e-PBT setelah integrasi itu siap. Tiada aplikasi mudah alih, tetapi laman
web berfungsi pada telefon. Belum ada integrasi dengan Active Directory;
akaun diurus dalam sistem sendiri.

---

## 12a. Laporan, meja Admin dan PIC

**Apa yang perlu dikatakan**

"Menu Laporan ada dua halaman. Laporan tiket untuk Admin, Ketua Unit dan Ketua Bahagian:
angka utama, tiket dibuka setiap hari, kedudukan tiket, senarai setiap tiket dalam tempoh itu,
dan pecahan mengikut jabatan, sistem, PIC, Ketua Unit, pengguna dan modul. Laporan pembekal
untuk Admin, Ketua Bahagian dan pembekal sendiri: setiap tiket yang diserahkan kepada pembekal,
bila diserahkan dan oleh siapa, bila dikembalikan, tempoh di pihak pembekal, dan yang lewat dari
tarikh dijangka. Kedua-duanya boleh dimuat turun sebagai Excel dan PDF, atau dicetak, dan
penjananya dibina dalam sistem tanpa perisian tambahan.

Ketua Bahagian juga boleh mengambil alih meja Admin: tiket yang belum dirujuk muncul di
Halaman Utamanya dengan panel rujukan yang sama seperti Admin, dan menu Lihat sebagai Admin
menunjukkan Halaman Utama tepat seperti yang dilihat Admin. PIC pula boleh menghantar tiket
sendiri seperti kakitangan lain; tiket itu masuk ke Tiket saya, bukan Tugas saya."

**Apa yang perlu ditunjukkan**

Laporan tiket, tukar tempoh ke Tahun ini, klik Muat turun PDF. Laporan pembekal sebagai
`vendor`. Halaman Utama `superadmin`, panel Meja Admin, kemudian Lihat sebagai Admin.

---

## 13. Penutup

**Apa yang perlu dikatakan**

"Ringkasnya: setiap aduan menjadi tiket bernombor yang tidak boleh hilang.
Pasukan IT melihat semuanya di satu tempat, dengan keutamaan yang
dicadangkan, sasaran masa yang jelas, dan amaran sebelum sesuatu terlepas.
Ketua IT mengesahkan setiap penyelesaian. Pengguna sentiasa tahu status
aduan mereka. Dan semuanya direkodkan.

Sistem ini sedia untuk percubaan di satu jabatan, dan boleh diperluaskan
ke seluruh majlis dari Tetapan sistem sahaja."

Kemudian buka soal jawab. Simpan Mailpit dan Rekod aktiviti terbuka di tab
berasingan; kebanyakan soalan boleh dijawab dengan menunjukkan salah satu
daripadanya.
