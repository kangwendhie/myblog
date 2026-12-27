# MyBlog CMS

CMS blog modern ala WordPress — ringan, cepat, dan aman — untuk **PHP 8** dan **MySQL/MariaDB**, siap dipasang di **aaPanel**.

- Tidak butuh Composer, Node.js, atau framework: cukup unggah, ekstrak, lalu jalankan wizard instalasi.
- Antarmuka admin & tema berbahasa Indonesia, responsif, dengan mode gelap.

---

## ✨ Fitur

| Area | Fitur |
|---|---|
| **Konten** | Tulisan & halaman, editor visual (WYSIWYG) + mode HTML, draf, jadwal terbit, tulisan unggulan, ringkasan, slug/permalink otomatis, pratinjau draf, **simpan otomatis** & **riwayat revisi** dengan perbandingan perubahan |
| **Taksonomi** | Kategori & tag (dengan halaman arsip masing-masing) |
| **Media** | Pustaka media, unggah seret-&-lepas, thumbnail otomatis (GD), gambar responsif (`srcset` 720/1200/asli) + salinan **WebP**, perkecil gambar besar, rotasi foto ponsel (EXIF), teks alt, PDF |
| **Komentar** | Komentar bertingkat, moderasi, balas dari admin, anti-spam (honeypot + token waktu + batas kirim), Gravatar |
| **Pengguna** | Peran Administrator / Editor / Penulis, **lupa kata sandi lewat email** (tautan sekali pakai 60 menit), admin bisa mengirim tautan reset ke pengguna, profil & bio penulis, halaman arsip penulis |
| **Tampilan** | Tema modern: hero, grid kartu, mode gelap/terang, menu ponsel, pencarian overlay (tekan `/`), progres baca, tombol bagikan, tulisan terkait, populer |
| **Kustomisasi** | Warna aksen, logo, favicon, menu navigasi (seret untuk mengurutkan), tautan sosial, teks footer, kode `<head>`/footer (Analytics) |
| **SEO** | Judul & deskripsi meta per tulisan dengan pratinjau Google, Open Graph/Twitter Card, canonical, `sitemap.xml`, `robots.txt`, RSS `/feed`, schema.org |
| **Pengalihan URL** | Slug tulisan/halaman/kategori/tag yang diubah otomatis dialihkan 301 dari URL lama (tanpa rantai pengalihan, ikut membawa `?query` & nomor halaman). Menu **Pengalihan** untuk pengalihan manual 301/302, misalnya URL lama dari WordPress |
| **Kecepatan** | **Cache halaman penuh** untuk pengunjung yang tidak login (tanpa query database, header `X-Cache`, `ETag`/304), dibersihkan otomatis saat konten berubah; tanpa cookie sesi untuk pengunjung; `loading="lazy"`, `fetchpriority` untuk gambar sampul; penghitung baca tetap jalan walau halaman dari cache |
| **Email** | Kirim lewat SMTP (SSL/STARTTLS, kata sandi tersimpan terenkripsi) atau `mail()` PHP, tombol kirim email uji |
| **Keamanan** | PDO prepared statements, `password_hash`, token CSRF, batas percobaan login (5×/15 menit), sanitasi HTML allowlist, PHP diblokir di `uploads/`, folder internal tertutup, sesi HttpOnly/SameSite |
| **Dasbor** | Statistik, grafik tulisan 6 bulan, aktivitas, draf cepat, komentar terbaru, info sistem |

## 🖥️ Kebutuhan server

| Komponen | Minimum |
|---|---|
| PHP | **8.0** atau lebih baru (disarankan 8.1–8.3) |
| Database | MySQL 5.7+ atau MariaDB 10.3+ |
| Web server | Nginx (bawaan aaPanel) atau Apache / OpenLiteSpeed |
| Ekstensi wajib | `pdo_mysql`, `mbstring`, `dom`/`xml`, `json` |
| Ekstensi disarankan | `gd` (thumbnail), `intl` (slug huruf non-latin), `exif` (rotasi foto), `opcache` |

Semua ekstensi wajib sudah aktif secara bawaan pada PHP 8.x di aaPanel.

---

## 📦 Isi paket

Unduh **`dist/myblog-cms-1.4.0.zip`**. Isinya (diekstrak langsung ke root situs):

```
index.php            ← front controller (semua URL publik)
.htaccess            ← aturan untuk Apache/OpenLiteSpeed
admin/               ← panel admin  (https://domain/admin/)
app/                 ← inti aplikasi (tertutup dari publik)
install/             ← wizard instalasi (hapus setelah selesai)
themes/default/      ← tema
uploads/             ← file unggahan
storage/             ← log & cache (tertutup dari publik)
aapanel/
  nginx-rewrite.conf ← aturan URL rewrite untuk Nginx aaPanel
  setup.sh           ← skrip bantu via SSH (opsional)
PANDUAN-INSTALASI.md ← dokumen ini
```

---

## 🚀 Instalasi di aaPanel (langkah demi langkah)

### 1. Pastikan PHP 8 & MySQL terpasang
Di aaPanel buka **App Store** → pasang **Nginx**, **MySQL** (atau MariaDB), dan **PHP-8.x** (8.1/8.2/8.3).

> Opsional tapi disarankan: **App Store → PHP-8.x → Setting → Install extensions** → pasang `fileinfo`, `intl`, `exif`, `opcache`.

### 2. Buat website
1. **Website → Add site**.
2. **Domain**: `blog.domainanda.com` (atau domain Anda).
3. **Database**: pilih **MySQL**, isi nama database, username, dan password (catat!). Charset **utf8mb4**.
4. **PHP version**: pilih **PHP-8x**.
5. Klik **Submit**.

> Jika lupa membuat database di sini: **Databases → Add database**.

### 3. Unggah & ekstrak paket
1. **Files** → buka `/www/wwwroot/blog.domainanda.com/`.
2. Hapus file bawaan `index.html` dan `404.html` (jangan hapus `.user.ini`).
3. **Upload** → pilih `myblog-cms-1.4.0.zip`.
4. Klik kanan file ZIP → **Unzip** → ekstrak ke folder yang sama.
5. Pastikan `index.php` berada langsung di `/www/wwwroot/blog.domainanda.com/index.php` (bukan di subfolder).

### 4. Pasang URL Rewrite (agar permalink cantik bekerja)
1. **Website** → klik nama domain → **Conf** (Setting) → tab **URL rewrite**.
2. Tempel **seluruh isi** file `aapanel/nginx-rewrite.conf`.
3. Klik **Save**.

> Server Apache/OpenLiteSpeed: tidak perlu langkah ini — `.htaccess` sudah disertakan.

### 5. Izin folder
Biasanya sudah benar setelah unzip. Jika wizard menyatakan folder tidak dapat ditulis, buka **Files** → klik kanan folder situs → **Permission** → owner **www**, izin **755**, centang *apply to subdirectories*. Atau via **Terminal**:

```bash
chown -R www:www /www/wwwroot/blog.domainanda.com
```

### 6. Jalankan wizard instalasi
Buka **`http://blog.domainanda.com/install/`**:
1. **Pemeriksaan server** — semua item wajib harus ✓.
2. **Konfigurasi** — isi data database dari langkah 2 (host: `localhost`, port `3306`), judul situs, dan akun administrator. Wizard otomatis mendeteksi apakah URL rewrite aktif.
3. **Selesai** — klik *Masuk ke dasbor*.

### 7. Amankan
- **Hapus folder `install/`** (Files → klik kanan → Delete).
- Aktifkan **SSL**: Website → domain → **SSL** → *Let's Encrypt* → Apply, lalu nyalakan **Force HTTPS**.

Selesai! 🎉 Panel admin: `https://blog.domainanda.com/admin/`

---

### ⚡ Cara cepat via SSH (opsional)
Setelah langkah 1–2 (situs & database dibuat di aaPanel):

```bash
cd /root && unzip -o myblog-cms-1.4.0.zip -d myblog-pkg
```

```bash
bash /root/myblog-pkg/aapanel/setup.sh blog.domainanda.com /root/myblog-cms-1.4.0.zip
```

Skrip mengekstrak paket ke `/www/wwwroot/<domain>`, memasang aturan rewrite Nginx, mengatur izin `www:www`, lalu me-reload Nginx. Lanjutkan ke langkah 6.

---

## ❓ Pemecahan masalah

| Gejala | Solusi |
|---|---|
| Halaman tulisan **404** tetapi beranda tampil | URL rewrite belum dipasang (langkah 4). Alternatif: **Pengaturan → Lanjutan → Permalink → Tanpa rewrite** (`/index.php/judul`). |
| **“Folder app/ tidak dapat ditulis”** | Jalankan `chown -R www:www /www/wwwroot/domain` (langkah 5). |
| **“Gagal terhubung ke database”** | Periksa nama DB, user, password di *Databases* aaPanel. Host gunakan `localhost`. |
| Unggah gambar gagal / file besar | **App Store → PHP-8.x → Setting → Configuration**: naikkan `upload_max_filesize` & `post_max_size` (mis. 32M). Juga **Pengaturan → Lanjutan → Batas ukuran unggah**. |
| Thumbnail / WebP tidak dibuat | Pasang ekstensi `gd` / pastikan aktif (biasanya bawaan). Status WebP terlihat di **Pengaturan → Performa**. |
| Perubahan tidak langsung terlihat oleh pengunjung | Perubahan dari panel admin membersihkan cache otomatis. Jika mengubah file/database secara manual, klik **Pengaturan → Performa → Bersihkan cache sekarang**. Anda yang sedang login selalu melihat versi terbaru. |
| Terkunci setelah salah kata sandi | Tunggu 15 menit, atau kosongkan tabel `mb_login_attempts` lewat phpMyAdmin. |
| Lupa kata sandi admin | Klik **Lupa kata sandi?** di halaman masuk (email harus sudah diatur di **Pengaturan → Email**). Jika email belum bisa terkirim: phpMyAdmin → tabel `mb_users` → ubah kolom `password` dengan hash dari `php -r "echo password_hash('SandiBaru123', PASSWORD_DEFAULT);"` |
| Email reset / email uji tidak sampai | Gunakan SMTP di **Pengaturan → Email** (banyak VPS memblokir port 25). Gmail: aktifkan verifikasi 2 langkah lalu buat *App Password*, host `smtp.gmail.com`, STARTTLS 587. Periksa folder Spam. Pesan galat tercatat di `storage/logs/php-error.log`. |
| Ingin melihat detail error | Ubah `'debug' => true` di `app/config.php` (kembalikan ke `false` setelahnya). Log: `storage/logs/php-error.log`. |
| Dipasang di subfolder (mis. `/blog`) | Didukung. Di aturan rewrite ganti `location /` menjadi `location /blog/ { try_files $uri $uri/ /blog/index.php?$query_string; }` dan sesuaikan prefix `location ^~ /blog/app/` dst. |

## 🔄 Memperbarui & backup
- **Backup**: menu **Backup & Impor** di panel admin, lihat bagian di bawah. Simpan juga salinan `app/config.php` secara terpisah karena berkas itu tidak ikut.
- **Update**: timpa semua file kecuali `app/config.php` dan `uploads/`, jangan unggah ulang folder `install/`. Perubahan database (mis. tabel pengalihan di 1.1.0, kolom varian gambar di 1.2.0, tabel reset kata sandi di 1.3.0, tabel revisi di 1.4.0) diterapkan **otomatis** saat situs pertama kali dibuka setelah update.

## 💾 Backup & pemulihan (sejak 1.5.0)
- **Backup & Impor → Buat backup sekarang** menghasilkan satu ZIP berisi tulisan, komentar, pengguna, pengaturan, dan gambar. Unduh dan simpan di luar server. Butuh ekstensi PHP `zip`.
- **Terjadwal**: aaPanel → *Cron* → *Shell Script*, isi perintah yang ditampilkan di halaman itu (`php …/app/backup-cli.php --keep=7`). Bila server punya beberapa versi PHP, pakai path lengkap, mis. `/www/server/php/83/bin/php`.
- **Pulihkan** mengganti seluruh isi situs dengan isi backup. Data sebelumnya dicadangkan dulu sebagai `sebelum-pulih-…zip` (tanpa gambar; gambar yang ada tidak dihapus). Bila gagal, database tidak berubah.
- **Pindah server**: pasang MyBlog CMS di server baru, unggah ZIP, lalu pulihkan. Kata sandi SMTP perlu diisi ulang.
- Berkas lebih besar dari batas unggah: taruh di `storage/backups/` lewat File Manager.
- Backup memuat data pengguna. Jangan dibagikan, dan hanya pulihkan berkas yang Anda percaya.

## 📥 Impor dari WordPress (sejak 1.5.0)
1. Di WordPress: *Alat → Ekspor → Semua konten*, unduh berkas `.xml`.
2. **Backup & Impor → Impor WordPress**: unggah, periksa ringkasan, lalu **Mulai impor**. Berkas besar bisa ditaruh di `storage/import/`.
3. Biarkan situs lama tetap online sampai gambar selesai diunduh. Bila domainnya sudah pindah, salin `wp-content/uploads` ke `storage/import/uploads`; gambar diambil dari sana.

- Ikut: tulisan, halaman, kategori, tag, komentar, gambar, gambar unggulan, serta judul/deskripsi SEO Yoast dan Rank Math. URL lama dialihkan 301.
- Tulisan pribadi atau berkata sandi menjadi draf. Impor yang diulang tidak menggandakan tulisan.
- Tidak ikut: menu, widget, tema, plugin, jenis konten khusus, dan shortcode plugin (tampil sebagai teks).
- Gambar hanya diunduh dari alamat publik. Untuk server di jaringan lokal, tambahkan `'import_allow_private' => true` di `app/config.php`.

## 🔀 Pengalihan URL (sejak 1.1.0)
- **Otomatis**: ganti slug tulisan, halaman, kategori, atau tag yang sudah terbit, maka URL lama langsung dialihkan 301 ke URL baru. Pengalihan menyimpan *ID konten*, bukan URL, jadi slug yang diubah berkali-kali tetap langsung menuju URL terbaru tanpa rantai.
- **Manual**: **Admin → Pengalihan** → isi URL lama (boleh URL lengkap, mis. `https://blog-lama.com/2023/05/judul/`) dan tujuan (slug, `category/nama`, `/`, atau URL luar). Cocok saat pindah dari WordPress.
- Konten yang hidup selalu menang: jika slug lama dipakai lagi oleh tulisan lain, pengalihannya dilepas otomatis.
- Tujuan yang dihapus/diturunkan ke draf menampilkan 404 biasa, dan ditandai di daftar Pengalihan.

## 📝 Simpan otomatis & revisi (sejak 1.4.0)
- **Simpan otomatis**: selama Anda menulis, editor menyimpan judul, isi, dan ringkasan setiap 30 detik (juga saat berpindah tab). Tulisan baru otomatis menjadi draf. Untuk tulisan yang sudah ada, yang disimpan adalah salinan terpisah, jadi versi yang tampil di situs tidak berubah sampai Anda menyimpannya sendiri.
- Jika browser tertutup atau koneksi putus, buka lagi tulisannya: akan muncul pilihan **Pulihkan** atau **Abaikan**.
- **Riwayat revisi**: setiap kali tulisan disimpan, versinya dicatat (30 versi terakhir per tulisan). Buka lewat tautan **revisi tersimpan** di panel *Publikasi*, lihat kata yang ditambah/dihapus, lalu klik **Pulihkan versi ini**. Versi yang diganti tetap ada di riwayat.
- Yang dicatat: judul, isi, dan ringkasan. Kategori, tag, gambar unggulan, dan SEO tidak termasuk.

## 🔑 Lupa kata sandi & email (sejak 1.3.0)
1. **Pengaturan → Email** → pilih **SMTP**, isi host, port, keamanan, nama pengguna, dan kata sandi akun email Anda. Simpan, lalu klik **Kirim email uji**.
2. Di halaman masuk, klik **Lupa kata sandi?** → isi nama pengguna atau email → buka tautan di email → buat kata sandi baru.
3. Administrator juga bisa mengirim tautan reset ke pengguna lain dari menu **Pengguna → Reset sandi**.

Catatan keamanan: tautan berlaku 60 menit dan hanya sekali pakai; yang tersimpan di database hanya hash token. Halaman tidak memberi tahu apakah sebuah akun terdaftar, permintaan dibatasi 5 kali per jam per IP, dan setelah kata sandi diganti semua sesi lama akun itu otomatis keluar. Tautan di email selalu memakai **Alamat situs (URL)** di **Pengaturan → Umum** (terisi otomatis), bukan header permintaan, sehingga tidak bisa dipalsukan.

| Penyedia | Host | Keamanan / port |
|---|---|---|
| Gmail / Google Workspace | `smtp.gmail.com` | STARTTLS 587 (pakai *App Password*) |
| Zoho Mail | `smtp.zoho.com` | SSL 465 |
| Brevo (Sendinblue) | `smtp-relay.brevo.com` | STARTTLS 587 |
| Email hosting / cPanel | `mail.domainanda.com` | SSL 465 |

## ⚡ Performa (sejak 1.2.0)
- **Cache halaman**: aktif secara bawaan (masa simpan 10 menit). Pengunjung yang tidak login menerima HTML dari `storage/cache/pages/` tanpa membuka koneksi database. Periksa header `X-Cache: HIT` / `MISS` di DevTools browser. Pengguna yang login atau baru saja berkomentar selalu melihat halaman langsung.
- Cache dibersihkan otomatis setiap kali ada yang disimpan di panel admin dan saat komentar baru terbit. Tulisan terjadwal muncul paling lambat setelah masa simpan habis. Atur di **Pengaturan → Performa**.
- **Gambar**: setiap unggahan dibuatkan ukuran 720px, 1200px, dan asli, masing-masing dengan salinan WebP (jika lebih kecil). Tema memakai `<picture>` + `srcset`, juga untuk gambar di dalam isi tulisan. Gambar yang diunggah sebelum 1.2.0: klik **Pengaturan → Performa → Optimalkan gambar lama**.
- Penghitung "× dibaca" dicatat ke `storage/cache/views.log` lalu dijumlahkan ke database secara berkala (bot & crawler tidak dihitung).

## 🧑‍💻 Pengembangan

```bash
./build.sh
```

Perintah di atas memeriksa sintaks semua file PHP lalu membuat `dist/myblog-cms-<versi>.zip` dan berkas checksum `.sha256`.

Struktur kode:

```
cms/app/bootstrap.php   inisialisasi (config, sesi, error handler)
cms/app/functions.php   DB (q(), db_insert()), URL, keamanan, format
cms/app/auth.php        login, peran, rate limit
cms/app/content.php     query tulisan/kategori/komentar
cms/app/media.php       unggah & olah gambar (varian responsif/WebP)
cms/app/page-cache.php  cache halaman penuh & penghitung baca
cms/app/frontend.php    router publik, komentar, feed, sitemap
cms/app/redirects.php   pengalihan URL (otomatis & manual)
cms/app/mail.php        kirim email (SMTP / mail())
cms/app/revisions.php   revisi, simpan otomatis, perbandingan teks
cms/app/password-reset.php  lupa kata sandi lewat email
cms/app/migrations.php  migrasi skema database otomatis
cms/admin/              panel admin (router ?p=halaman)
cms/themes/default/     templates/, partials/, assets/
```

Membuat tema sendiri: salin `themes/default` ke `themes/nama-tema`, ubah sesuka hati, lalu set nilai `theme` di tabel `mb_settings`.

## Lisensi
MIT — bebas digunakan dan dimodifikasi.
