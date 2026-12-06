# Magang DTI Management Project

**Sistem Informasi Manajemen Magang DTI — Kelompok 12**

## 1. Deskripsi Proyek

Magang DTI Management Project merupakan aplikasi berbasis web yang dikembangkan untuk mendukung pengelolaan dan pemantauan kegiatan magang di lingkungan DTI. Sistem ini dirancang untuk mengintegrasikan proses administrasi, pendaftaran, penerimaan peserta, pengelolaan aktivitas magang, presensi, evaluasi, hingga penyelesaian program magang dalam satu platform.

Pengembangan sistem dilakukan sebagai bagian dari mata kuliah Proyek Pengembangan Sistem Informasi (PPSI) oleh Kelompok 12.

## 2. Latar Belakang dan Tujuan

### Latar Belakang

Pengelolaan kegiatan magang melibatkan berbagai proses dan pihak, mulai dari calon peserta, peserta magang, mentor, hingga pihak pengelola. Apabila proses tersebut tidak terintegrasi, pengelolaan data peserta, administrasi pendaftaran, presensi, tugas, dan evaluasi berpotensi mengalami kendala dalam pencatatan, pemantauan, serta penyampaian informasi.

Oleh karena itu, diperlukan sistem informasi yang dapat membantu mengintegrasikan proses pengelolaan magang agar lebih terstruktur dan mudah dipantau.

### Tujuan

Pengembangan sistem ini bertujuan untuk:

1. Mengintegrasikan proses administrasi dan pengelolaan kegiatan magang.
2. Mempermudah proses pendaftaran dan penerimaan peserta magang.
3. Mendukung pengelolaan presensi, izin, tugas, dan logbook peserta.
4. Memfasilitasi pemantauan perkembangan serta evaluasi peserta magang.
5. Menyediakan informasi yang terstruktur bagi setiap pengguna sesuai hak aksesnya.

## 3. Ruang Lingkup Sistem

Sistem dikembangkan ke dalam enam modul utama berdasarkan dokumen kebutuhan A2 sebagai berikut.

| Modul | Penanggung Jawab | Ruang Lingkup | Acuan A2 |
|---|---|---|---|
| **Modul A — Fondasi Sistem, Akun, Program, dan Pendaftaran Rekrutmen** | Vania Zhafira Zahra *(Koordinator + Database)* | Standar UI bersama, autentikasi serta pengelolaan akun dan peran, pengelolaan program magang, pendaftaran mandiri calon peserta rekrutmen DTI, serta desain dan integrasi database terpusat bersama Ghina. | FR-01–FR-04; UC-01, UC-02, UC-03, UC-17 |
| **Modul B — Pengajuan Institusi, Verifikasi, Penerimaan, dan Penempatan** | Ghina Tsary Ananta *(Database + Modul)* | Pencatatan permohonan magang dari institusi, pemeriksaan kelengkapan dan catatan perbaikan, rekomendasi penerimaan Kepala Seksi, keputusan Direktur, penetapan seksi dan mentor, serta perancangan migration dan integritas database bersama Vania. | FR-05–FR-09; UC-04, UC-05, UC-06 |
| **Modul C — Pengelolaan Tugas Magang** | Shafa Salsabila | Pemberian tugas beserta deskripsi dan tenggat oleh mentor, pengiriman progres dan hasil pengerjaan oleh peserta, serta pemeriksaan tugas, catatan mentor, dan status perbaikan/selesai. | FR-10–FR-12; UC-07 |
| **Modul D — Presensi, Izin, dan Rekap Kehadiran** | Zhahra Idhya Astwoti | Check-in dan check-out dengan validasi geolokasi, pengajuan dan verifikasi presensi susulan (termasuk laporan dinas luar), pengajuan izin ketidakhadiran beserta bukti dan persetujuan mentor, koreksi presensi oleh Superadmin, serta rekap kehadiran bulanan dan ekspor CSV. | FR-13–FR-19; UC-08, UC-09, UC-10, UC-11 |
| **Modul E — Logbook Harian dan Evaluasi Peserta** | Muhammad Fajri | Pengisian logbook harian oleh peserta, pemeriksaan logbook dan permintaan perbaikan oleh mentor, serta evaluasi peserta untuk jalur DTI maupun institusi termasuk status penilaian dan unggah dokumen hasil evaluasi. | FR-20–FR-22; UC-12, UC-13 |
| **Modul F — Penyelesaian Magang, Sertifikat, dan Monitoring** | Dinda Arfitri | Tinjauan penyelesaian magang oleh Kepala Seksi, persetujuan atau penolakan penyelesaian oleh Direktur, pengelolaan dan unduh sertifikat resmi PDF, serta dashboard monitoring peserta, penempatan, presensi, dan status penyelesaian sesuai hak akses. | FR-23–FR-26; UC-14, UC-15, UC-16 |

### Pola Pengembangan Modular dan Database Terpusat

Setiap pemilik modul bertanggung jawab penuh atas perancangan UI, logika fitur, validasi, integrasi dengan database, serta pengujian pada modulnya masing-masing. Untuk menjaga konsistensi struktur data antarmodul, **Vania Zhafira Zahra** dan **Ghina Tsary Ananta** bertugas mengelola desain database terpusat (ERD, relasi tabel, migration, dan integritas data) berdasarkan laporan kebutuhan data dari masing-masing modul.

### Pengguna Sistem

Berdasarkan dokumen A2 dan `PeranSeeder`, sistem memiliki lima peran pengguna utama:

- Superadmin
- Mentor DTI
- Kepala Seksi DTI
- Direktur DTI
- Calon/Peserta Magang (`PESERTA` — satu peran akun yang mencakup tahap pendaftaran calon peserta hingga peserta magang aktif)

Selain kelima peran tersebut, pengunjung publik (tanpa login) juga dapat melihat informasi program magang yang dibuka serta mengajukan dan mengecek status permohonan magang institusi.

## 4. Teknologi yang Digunakan

Teknologi yang digunakan dalam pengembangan sistem meliputi:

| Komponen | Teknologi |
|---|---|
| Backend Framework | Laravel 12 |
| Bahasa Pemrograman Backend | PHP 8.2 atau lebih baru |
| Frontend | Blade Template, HTML, CSS kustom (`public/css/`), JavaScript |
| Tooling Frontend (Opsional) | Tailwind CSS 4 dan Vite 6 (terpasang di `package.json`; tampilan utama menggunakan CSS kustom di `public/css/`) |
| Database | MySQL 8.0.16+ atau MariaDB 10.2+ (mendukung `CHECK` constraint); SQLite in-memory untuk PHPUnit |
| Dependency Management Backend | Composer |
| Dependency Management Frontend | NPM (opsional, untuk tooling Vite) |
| Version Control | Git dan GitHub |
| Automated Testing | PHPUnit 11 |

## 5. Arsitektur Sistem

Sistem dikembangkan menggunakan pendekatan **Model-View-Controller (MVC)** yang disediakan oleh Laravel.

Gambaran arsitektur sistem:

```text
+-------------------------------+
|          Pengguna             |
| Superadmin, Mentor, Peserta,  |
| Kepala Seksi, Direktur        |
+---------------+---------------+
                |
                v
+-------------------------------+
|       Presentation Layer      |
|    Blade, HTML, CSS, JS       |
+---------------+---------------+
                |
                v
+-------------------------------+
|       Application Layer       |
|       Routes & Controller     |
|                               |
|  +-------------------------+  |
|  |       Services          |  |
|  | Business Logic / Alur   |  |
|  +-------------------------+  |
+---------------+---------------+
                |
                v
+-------------------------------+
|          Model Layer          |
|       Eloquent ORM            |
+---------------+---------------+
                |
                v
+-------------------------------+
|           Database            |
|             MySQL             |
+-------------------------------+
```

Struktur direktori utama:

```text
magangDTI/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   ├── Middleware/
│   │   └── Requests/
│   ├── Models/
│   ├── Services/
│   └── Support/
├── bootstrap/
├── config/
├── database/
│   ├── migrations/
│   ├── seeders/
│   └── sql/
├── docs/
├── public/
│   ├── css/
│   ├── fonts/
│   └── images/
├── resources/
│   └── views/
├── routes/
├── storage/
├── tests/
├── .env.example
├── artisan
├── composer.json
├── package.json
├── phpunit.xml
└── README.md
```

## 6. Instalasi dan Menjalankan Aplikasi

### Prasyarat

Pastikan perangkat telah memiliki:

- PHP versi 8.2 atau lebih baru.
- Composer.
- MySQL 8.0.16+ atau MariaDB 10.2+ (misalnya melalui Laragon atau XAMPP).
- Git.
- Node.js dan NPM (opsional, hanya bila menggunakan build Vite).

### Langkah Instalasi

**1. Clone repository**

```bash
git clone https://github.com/justfira/magangDTI.git
cd magangDTI
```

**2. Install dependency PHP**

```bash
composer install
```

**3. Buat file konfigurasi environment**

Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

Linux/macOS:

```bash
cp .env.example .env
```

**4. Generate application key**

```bash
php artisan key:generate
```

**5. Konfigurasi database dan environment**

Buat database `magang_dti` terlebih dahulu melalui MySQL/phpMyAdmin, lalu pastikan konfigurasi database di file `.env` sesuai dengan lingkungan lokal:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=magang_dti
DB_USERNAME=root
DB_PASSWORD=
```

File `.env.example` juga sudah menyediakan pengaturan timezone (`APP_TIMEZONE=Asia/Jakarta`) serta konfigurasi geofence dan jam kerja presensi (`KANTOR_*`, `PRESENSI_*`, dan `DINAS_LUAR_BATAS_AKURASI_METER`) yang dapat disesuaikan bila diperlukan.

**6. Migrasi dan seeding database**

Opsi 1 (disarankan) — menjalankan migrasi sekaligus mengisi data master dan akun contoh (`PeranSeeder`, `SeksiSeeder`, dan `DemoSeeder`):

```bash
php artisan migrate --seed
```

Bila ingin menambahkan data skenario contoh khusus Modul E (logbook dan evaluasi), jalankan juga:

```bash
php artisan db:seed --class=ModulESeeder
```

Opsi 2 — menggunakan berkas SQL proyek: impor `database/sql/magang_dti.sql` melalui phpMyAdmin atau MySQL client, lalu jalankan migrasi agar perubahan skema terbaru ikut diterapkan:

```bash
php artisan migrate
```

Daftar akun contoh bawaan `DemoSeeder` (semua memakai password `password`):

| Email | Peran / Status |
|---|---|
| `superadmin@dti.test` | Superadmin |
| `mentor@dti.test` | Mentor DTI |
| `kasi@dti.test` | Kepala Seksi DTI |
| `direktur@dti.test` | Direktur DTI |
| `peserta@mail.test` | Peserta Magang Aktif |
| `calon@mail.test` | Calon Peserta Magang |

**7. Bersihkan cache konfigurasi**

```bash
php artisan optimize:clear
```

**8. Jalankan server aplikasi**

```bash
php artisan serve
```

Aplikasi dapat diakses melalui:

```text
http://127.0.0.1:8000
```

**9. Opsional — tooling frontend Vite**

Tampilan utama aplikasi menggunakan stylesheet langsung di `public/css/`, sehingga `npm run dev` tidak wajib dijalankan untuk menggunakan aplikasi. Apabila ingin menjalankan atau membangun ulang aset Vite secara opsional:

```bash
npm install
npm run dev
```

Atau untuk membangun aset produksi:

```bash
npm run build
```

## 7. Pengujian Sistem

Pengujian sistem dilakukan untuk memastikan setiap fitur berjalan sesuai kebutuhan dan proses bisnis yang telah ditentukan.

Metode pengujian yang direncanakan adalah **User Acceptance Testing (UAT)** dengan melibatkan pengguna atau perwakilan aktor yang berkaitan dengan fitur.

Ruang lingkup pengujian meliputi:

1. Autentikasi, pengelolaan akun/peran, program magang, dan pendaftaran rekrutmen DTI (Modul A).
2. Pengajuan magang institusi, verifikasi kelengkapan, rekomendasi Kepala Seksi, keputusan Direktur, dan penempatan seksi/mentor (Modul B).
3. Pengelolaan, pengiriman progres, dan pemeriksaan tugas magang (Modul C).
4. Presensi reguler (geolokasi), presensi susulan/dinas luar, izin ketidakhadiran, koreksi presensi, dan rekap/ekspor CSV (Modul D).
5. Pengisian dan pemeriksaan logbook harian serta evaluasi peserta untuk kedua jalur magang (Modul E).
6. Tinjauan dan keputusan penyelesaian magang, pengelolaan/unduh sertifikat PDF, serta dashboard monitoring lintas peran (Modul F).

Pengujian otomatis dapat dijalankan menggunakan PHPUnit:

```bash
php artisan test
```

Sesuai konfigurasi `phpunit.xml`, PHPUnit dijalankan menggunakan SQLite in-memory (`:memory:`) sehingga aman dan tidak mengubah isi database MySQL lokal.

Hasil UAT didokumentasikan berdasarkan skenario pengujian, hasil yang diharapkan, hasil aktual, status pengujian, dan catatan dari pengguna.

## 8. Manajemen Proyek dan Kontribusi

Pengelolaan pengembangan sistem dilakukan menggunakan Git dan GitHub untuk mendukung kolaborasi, pembagian tugas, pengendalian versi, dan pemantauan progres.

### Manajemen Pekerjaan

GitHub Projects digunakan untuk:
- Mengelola backlog pekerjaan.
- Memantau status dan progres pengembangan.
- Mengatur jadwal melalui Timeline.
- Menghubungkan pekerjaan dengan Issues dan Pull Requests.

GitHub Issues digunakan untuk mencatat pekerjaan, pembagian tanggung jawab, pengujian, serta perbaikan sistem.

### Alur Kontribusi

Setiap anggota tim menggunakan branch masing-masing untuk mengembangkan fitur atau memperbaiki bagian sistem.

Contoh alur kontribusi:

```text
main
  |
  +-- vania
  |
  +-- ghina
  |
  +-- shafa
  |
  +-- zhahra
  |
  +-- fajri
  |
  +-- dinda
```

Tahapan kontribusi:

1. Sinkronisasi branch dengan repository utama.
2. Membuat atau berpindah ke branch masing-masing.
3. Melakukan pengembangan fitur sesuai tugas.
4. Menyimpan perubahan menggunakan commit.
5. Mengirim perubahan ke GitHub melalui push.
6. Membuat Pull Request dari branch anggota menuju `main`.
7. Melakukan pemeriksaan perubahan dan pengujian.
8. Melakukan merge setelah perubahan disetujui.

Contoh perintah Git:

```bash
git checkout nama-branch
git pull origin main

# Setelah melakukan perubahan
git add .
git commit -m "Deskripsi perubahan"
git push origin nama-branch
```

Pull Request digunakan sebagai mekanisme pemeriksaan perubahan sebelum kode digabungkan ke branch utama.

---

## Informasi Repository

**Repository:** https://github.com/justfira/magangDTI

**Organisasi/Tim:** Kelompok 12

**Mata Kuliah:** Proyek Pengembangan Sistem Informasi (PPSI)

**Status Proyek:** Dalam Pengembangan

---

*Dokumentasi ini disusun sebagai panduan pengenalan, instalasi, pengembangan, dan pengelolaan Magang DTI Management Project. Informasi dapat diperbarui mengikuti perkembangan fitur dan keputusan teknis tim.*
