# Panduan Pemasangan eTiket

Untuk Bahagian Teknologi Maklumat, Majlis Bandaraya Alor Setar. Panduan ini menerangkan cara memasang eTiket di pelayan MBAS dan apa yang perlu diisi sebelum staf mula menggunakannya.

## Keperluan

| Perkara | Keperluan |
|---|---|
| Pelayan web | Apache dengan `AllowOverride All` (mod_rewrite tidak diperlukan) |
| PHP | 8.3 atau lebih baharu, dengan sambungan PDO MySQL, mbstring, openssl, fileinfo dan zip (semuanya terbina dalam PHP standard; zip diperlukan untuk muat turun Excel dan import senarai staf .xlsx) |
| Pangkalan data | MySQL 8.x atau MariaDB 10.6 ke atas |
| Rangkaian | Pelayan mesti boleh mencapai `https://rest.mbas.gov.my` (REST API MBAS) dan pelayan e-mel MBAS |
| Tiada | Composer, Node, atau pakej luar. Tiada langkah "build" |

## Langkah pemasangan

1. **Salin folder.** Letak keseluruhan folder `eticket` dalam document root pelayan web, contohnya `C:\inetpub\eticket` atau `/var/www/eticket`. Jika eTiket akan dilayari di sub-folder (contoh `https://intranet.mbas.gov.my/eticket`), nanti tetapkan `base_path` dalam config.

2. **Cipta pangkalan data.** Import `schema.sql` menggunakan phpMyAdmin atau baris arahan:

   ```
   mysql -u root -p < schema.sql
   ```

   Skrip ini mencipta pangkalan data `eticket`, semua jadual, carta organisasi MBAS (55 jabatan dan bahagian), 26 sistem, dan 13 akaun kakitangan BTM dengan no. pekerja dan e-mel sebenar. Import semula akan memadam semua tiket, jadi buat sekali sahaja.

3. **Isi fail config.** Salin `config/config.example.php` kepada `config/config.php` dan isi:

   | Bahagian | Apa yang diisi |
   |---|---|
   | `db` | host, nama pangkalan data, pengguna dan kata laluan MySQL |
   | `auth.api.token` | Token REST API MBAS yang dikeluarkan untuk eTiket. Minta token baharu khas untuk eTiket; jangan guna token ujian pelatih. Log masuk melalui REST API MBAS sudah menjadi sumber lalai selepas import `schema.sql`, jadi sebaik token diisi, staf terus boleh log masuk dengan no. pekerja dan kata laluan ePBT |
   | `app.base_path` | Kosong jika eTiket di root, atau `/eticket` jika di sub-folder |
   | `app.timezone` | `Asia/Kuala_Lumpur` |
   | `mail` | Pelayan SMTP MBAS: host, port, username, password, encryption (`tls` untuk 587, `ssl` untuk 465), alamat pengirim, dan `app_url` iaitu alamat penuh eTiket supaya pautan dalam e-mel betul |

   Fail `config/config.php` dilindungi `.htaccess` dan tidak boleh dibuka dari pelayar. Jangan kongsi fail ini.

4. **Folder muat naik.** Pastikan pelayan web boleh menulis ke folder `uploads`. Di Windows beri kebenaran Modify kepada akaun IIS atau Apache; di Linux `chown www-data uploads`.

5. **Jadualkan penghantaran e-mel.** Pelayan web sudah menghantar beberapa e-mel setiap kali halaman dibuka, tetapi untuk kebolehpercayaan jadualkan skrip ini setiap 5 minit dalam Task Scheduler atau cron:

   ```
   php /laluan/ke/eticket/cron/send-mail.php
   ```

6. **Buka eTiket dan log masuk kali pertama.** Guna akaun Ketua Bahagian: nama pengguna `superadmin`, kata laluan `password`. Akaun Ketua Bahagian sentiasa boleh masuk dengan kata laluan eTiket walaupun sumber log masuk ialah REST API MBAS, jadi langkah ini berjaya sebelum token diisi. **Tukar kata laluan ini serta-merta** di Profil. Buat perkara yang sama untuk `admin`, `ketuaunit` dan `pic`, atau padam akaun ujian yang tidak diperlukan.

## Sebelum staf mula guna

7. **Semak 13 akaun BTM.** Di Pentadbiran sistem > Akaun (Admin, Ketua Unit, PIC), sahkan no. pekerja dan e-mel setiap orang. Isi nombor telefon jika ada. Empat orang berdaftar dengan Gmail dalam rekod HR; tukar kepada e-mel rasmi jika mereka mahu.

8. **Padam akaun demo.** Di Urus Pengguna, nyahaktifkan atau padam 10 akaun pengguna rekaan (Aiman Hakim, Siti Nur Aisyah, Kumaresan Vellu dan lain-lain) dan akaun pembekal demo. Padam juga 2 tiket contoh di Urus Tiket jika masih ada.

9. **Pembekal sebenar.** Di Tetapan, bahagian Pembekal, masukkan nama syarikat pembekal ePBT dan eKlinik. Di Akaun Pembekal, cipta akaun log masuk untuk wakil pembekal jika mereka akan mengemas kini tiket sendiri.

10. **Senarai staf HR.** Di Tetapan, bahagian Senarai staf (HR), muat naik senarai pengguna terkini dari sistem HR (Excel dengan lajur No. Pekerja, Nama, Bahagian, Emel, No. Tel). Nombor telefon dalam senarai mengisi akaun yang belum ada nombor, jadi tidak perlu kumpul nombor telefon secara berasingan. Muat naik semula bila ada perubahan staf.

11. **Sahkan log masuk API hidup.** Di Tetapan, bahagian Dasar keselamatan, Sumber log masuk sudah ditetapkan kepada **REST API MBAS** sejak pemasangan; tiada apa yang perlu ditukar. Semua staf log masuk dengan no. pekerja dan kata laluan ePBT mereka, dan akaun dicipta sendiri pada log masuk pertama. Akaun pembekal tetap guna kata laluan eTiket. Jika BTM mahu mencuba sistem dahulu tanpa token API, tukar sementara kepada **Kata laluan eTiket** dan tukar kembali sebelum staf mula guna.

12. **Uji dengan satu akaun.** Log masuk sebagai seorang staf BTM melalui API dan sahkan dia masuk dengan peranan yang betul dan diletakkan di Bahagian Teknologi Maklumat. Kemudian hantar satu tiket ujian dari akaun Pengguna dan ikut aliran sampai ditutup.

## Penyelenggaraan

- **Sandaran.** Sandarkan pangkalan data `eticket` dan folder `uploads` setiap hari. Semua tiket, lampiran dan rekod aktiviti ada di dua tempat itu sahaja.
- **Kod sumber.** Folder projek ialah repositori git. Sebelum mengubah apa-apa fail, buat `git commit` supaya perubahan boleh dipulihkan.
- **Tetapan tanpa pengaturcara.** Sistem, jabatan, sasaran masa (SLA), kata kunci keutamaan, templat e-mel, pembekal dan kod Bahagian MySTAFF semuanya diubah di halaman Tetapan oleh Ketua Bahagian.
- **Jika Ketua Bahagian tiada.** Di Urus Ketua Unit, lantik seorang Ketua Unit sebagai pemangku Ketua Bahagian (semua kuasa, kekal unitnya), atau hidupkan perwakilan tetapan operasi di Dasar keselamatan. Tarik balik bila beliau kembali.
- **Jika API MBAS terputus.** Tiada staf boleh log masuk sehingga API pulih. Ketua Bahagian masih boleh masuk dengan kata laluan eTiket dan menukar Sumber log masuk kembali kepada kata laluan eTiket buat sementara.
- **Log.** Rekod aktiviti dalam eTiket (menu Rekod aktiviti) menyimpan setiap tindakan penting. Ralat PHP ditulis ke log pelayan web.

## Fail dan folder penting

| Laluan | Kegunaan |
|---|---|
| `schema.sql` | Struktur pangkalan data dan data permulaan |
| `config/config.php` | Tetapan pelayan dan rahsia; tidak dalam git |
| `config/config.example.php` | Templat untuk config |
| `uploads/` | Gambar skrin dan fail lampiran tiket |
| `cron/send-mail.php` | Penghantaran giliran e-mel |
| `includes/lang/ms.php` | Terjemahan Bahasa Melayu |
| `docs/` | Laporan projek, rujukan aliran, panduan ini |
