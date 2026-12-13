# Modul D — Presensi, Izin, Rekap Kehadiran

**PIC:** Zhahra · **Branch:** `zhahra` · **Use case:** UC-08, UC-09, UC-10, UC-11
Diagram use case, activity, dan sequence: [diagram.md](diagram.md) (gambar SVG di [`img/`](img/)).

## 1. Status pekerjaan (GitHub Projects)

### Pembaruan 13 Desember 2026

- Jadwal normal **08.00–16.00**, melalui `PRESENSI_JAM_MASUK` dan `PRESENSI_JAM_PULANG`, terpisah dari batas jam akses presensi. Sebelum pukul 16.00, check-out wajib memilih keperluan (Kuliah/Kegiatan kampus/Keperluan lain) dan mengisi keterangan 10–1000 karakter. Waktu server menentukan kewajiban alasan; lokasi tetap harus di kantor. Tepat pukul 16.00 atau setelahnya tidak wajib alasan.
- Catatan pulang lebih awal muncul di riwayat peserta, Kelola Presensi superadmin, dan Peserta Bimbingan mentor (lima catatan terbaru per peserta). Untuk susulan yang menunggu, mentor melihat catatan pada Verifikasi Izin & Susulan; catatan disalin ke presensi setelah disetujui. Check-in/out lengkap tetap dihitung hadir, tanpa menyimpulkan durasi kerja penuh.
- Migrasi `2026_12_13_000002_add_alasan_pulang_awal.php` menyimpan jadwal pulang saat transaksi, keperluan, dan keterangan di presensi maupun pengajuan. Data lama tidak diberi alasan buatan. Jadwal per peserta dan persetujuan khusus pulang awal belum diterapkan.
- Presensi susulan **wajib check-out** dari kantor saat pulang. Tombol tersedia setelah pengajuan susulan dikirim, baik saat menunggu verifikasi maupun setelah disetujui.
- Jika mentor belum memverifikasi, waktu dan lokasi check-out disimpan pada pengajuan. Saat disetujui, data tersebut disalin ke presensi; pengajuan yang ditolak tidak dihitung hadir.
- Semua presensi, termasuk susulan dan hasil koreksi, baru dihitung hadir jika check-in dan check-out lengkap. Kolom Dari Susulan hanya menghitung susulan yang lengkap. Aturan ini juga digunakan monitoring dan penyelesaian.
- Form izin menampilkan informasi pengajuan yang sudah ada dan menonaktifkan pengiriman untuk tanggal tersebut. Tanggal lain tetap tersedia; pengajuan yang ditolak tidak memblokir pengajuan ulang. Tahap laporan dinas luar tetap dapat dilanjutkan menjadi pengajuan susulan.
- Jalankan `php artisan migrate` untuk menambahkan kolom check-out pengajuan (`2026_12_13_000001_add_checkout_to_pengajuan_kehadiran.php`). Migrasi tidak mengisi jam pulang buatan pada data lama. Susulan lama tanpa check-out perlu dikoreksi oleh superadmin berdasarkan bukti sebelum dihitung hadir.

| Issue | Pekerjaan | Hasil |
|---|---|---|
| #79 | Alur check-in dan check-out | ✅ `Peserta\PresensiController` |
| #80 | Validasi lokasi / geolokasi | ✅ Geolocation API + `GeofenceService` |
| #88 | Presensi susulan | ✅ Dua tahap: lapor dinas luar (foto + lokasi) → ajukan setelah kembali ke kantor → mentor memverifikasi |
| #89 | Pengajuan izin | ✅ Form izin + lampiran opsional |
| #90 | Persetujuan izin oleh mentor | ✅ Setujui/tolak, lihat lampiran |
| #91 | Koreksi presensi oleh admin | ✅ Koreksi + riwayat sebelum/sesudah |
| #97 | Rekap & ekspor kehadiran | ✅ Rekap bulanan + CSV |
| #101 | Diagram use case, activity, sequence | ✅ [diagram.md](diagram.md) |
| #103 | UI Modul D | ✅ `public/css/presensi.css`, ramah HP |
| #106 | Dokumentasi Modul D | ✅ Dokumen ini |

## 2. Fitur per aktor

### Peserta Magang
| Menu | Fitur |
|---|---|
| **Presensi** | Check-in & check-out sekali sehari. Lokasi diambil dari browser dan harus berada dalam radius kantor DTI. Waktu memakai **waktu server**. |
| **Izin & Presensi Susulan** | **Dinas luar / presensi susulan** dua tahap di hari yang sama: (1) dari lokasi kegiatan kirim **laporan dinas luar** (kegiatan + foto wajib, lokasi & waktu server dicatat; foto diperkecil otomatis di browser), (2) setelah kembali ke kantor DTI ajukan **presensi susulan** (lokasi dicek geofence). Atau ajukan **izin** tidak hadir seharian untuk hari ini/tanggal mendatang (lampiran opsional). Datang terlambat atau pulang cepat tidak perlu izin. Lihat status & catatan mentor. |

### Mentor DTI
| Menu | Fitur |
|---|---|
| **Presensi Peserta Bimbingan** | Daftar kehadiran peserta milik mentor yang login, termasuk yang belum presensi. Filter tanggal dan nama/email, check-in/out, status izin/susulan, sumber presensi, dan alasan pulang lebih awal. Susulan menunggu verifikasi belum dianggap hadir meski sudah check-out. Halaman hanya untuk melihat; koreksi tetap oleh superadmin. URL: `/mentor/presensi`. Tidak memerlukan migrasi baru. |
| **Verifikasi Izin & Susulan** | Daftar pengajuan **peserta bimbingannya saja**, filter status/jenis, setujui (catatan opsional) atau tolak (catatan wajib), buka lampiran izin. Untuk presensi susulan terlihat kegiatan, **foto bukti**, lokasi kegiatan (tautan peta), waktu lapor, dan waktu/lokasi kembali ke kantor; laporan yang masih **Dinas Luar** belum bisa diputuskan. |

### Superadmin
| Menu | Fitur |
|---|---|
| **Kelola Presensi** | Daftar presensi per tanggal, cari peserta, koreksi jam check-in/check-out dengan **alasan & bukti wajib**, riwayat koreksi. |
| **Rekap Bulanan** | Rekap per peserta per bulan + **Ekspor CSV**. |

## 3. Aturan bisnis yang diterapkan

| Aturan | Sumber | Tempat di kode |
|---|---|---|
| Hanya peserta berstatus **Aktif**, dalam **periode magang**, dan **sudah ditempatkan** yang boleh presensi/mengajukan | UC-08 E3, UC-11 E1/E3 | `KehadiranService::alasanTidakBoleh()` |
| Lokasi wajib; di luar radius kantor DTI **dan** lokasi tambahan (`PRESENSI_LOKASI_TAMBAHAN`), atau akurasi buruk, ditolak | UC-08 E1/E2, UC-09 E3 | `KehadiranService::periksaLokasi()` + `GeofenceService` |
| **Satu baris presensi per peserta per tanggal**; check-out mengisi baris yang sama | UC-08, NFR-07 | UNIQUE `(id_peserta_magang, tanggal)` |
| Check-out tanpa check-in ditolak | UC-08 E4 | `PresensiController::checkOut()` |
| Lapor dinas luar: kegiatan & foto (jpg/png/webp ≤ 5 MB) wajib, lokasi akurat (≤ 200 m) dan **di luar** radius kantor, belum hadir, satu laporan per hari; check-in biasa diblokir setelah melapor | UC-09 (revisi) | `simpanDinasLuar()`, `KehadiranService::periksaLokasiDinas()` |
| Presensi susulan hanya jika **hari ini** sudah lapor dinas luar, diajukan dari kantor DTI (geofence); mengubah baris laporan yang sama menjadi Menunggu Verifikasi | UC-09 E1/E2/E3/E5 | `PengajuanKehadiranController::simpanSusulan()` |
| Laporan dinas luar yang tidak diajukan sampai akhir hari tidak dihitung hadir dan tidak bisa diverifikasi | UC-09 (revisi) | `PengajuanKehadiran::dinasLuarKedaluwarsa()` |
| Susulan disetujui → **1 baris presensi** (sumber `SUSULAN`), dalam satu transaksi | UC-09 langkah 14–15 | `VerifikasiKehadiranController::setujui()` |
| Izin tidak boleh pada tanggal yang sudah tercatat hadir; dicek ulang saat disetujui | UC-11 E2 | `simpanIzin()` & `setujui()` |
| Izin selalu **sehari penuh**, hanya untuk hari ini/tanggal mendatang; izin yang disetujui memblokir check-in di tanggal itu | UC-11 | `simpanIzin()`, `KehadiranService::izinPenuhDisetujui()` |
| Presensi hanya pada **hari kerja** dan check-in/lapor dinas luar/susulan hanya pada **jam presensi** (default Senin–Jumat, 06:00–18:00, atur di `.env`); check-out tidak dibatasi jam | usulan tim | `KehadiranService::alasanTidakBoleh()`, `diLuarJamPresensi()` |
| Selama presensi susulan berjalan (Dinas Luar / Menunggu Verifikasi), check-in biasa ditutup | UC-09 | `KehadiranService::susulanBerjalan()` |
| Mentor hanya memproses peserta bimbingannya (selain itu 403) | UC-09 E4, UC-11 E4 | `Controller::pastikanBimbingan()` |
| Koreksi wajib alasan & bukti; data sebelum/sesudah disimpan | UC-10 A1, E1 | `KelolaPresensiController::simpanKoreksi()` |
| Hari hadir = check-in **dan** check-out lengkap, termasuk susulan yang disetujui dan hasil koreksi. Susulan tetap dikenali setelah dikoreksi, tetapi wajib lengkap agar dihitung hadir; izin **tidak** dihitung hadir. Aturan yang sama dipakai Monitoring & Penyelesaian | UC-10 langkah 7–10 | `Presensi::syaratHadir()`, `KehadiranService::rekapBulanan()` |
| Koreksi ditolak bila jam tidak berubah; presensi yang dikoreksi tanpa check-out masih bisa di-check-out peserta hari itu | UC-10 A1/E2 | `simpanKoreksi()`, `PresensiController::checkOut()` |
| Lampiran izin, foto dinas luar & bukti koreksi disimpan **privat** (tidak bisa dibuka lewat URL publik) | keamanan | disk `local` (`storage/app/private`) |

## 4. Route

| Method | URL | Peran | Keterangan |
|---|---|---|---|
| GET | `/peserta/presensi` | Peserta | Presensi harian |
| POST | `/peserta/presensi/check-in` | Peserta | Check-in (latitude, longitude, akurasi) |
| POST | `/peserta/presensi/check-out` | Peserta | Check-out |
| GET | `/peserta/pengajuan-kehadiran` | Peserta | Riwayat izin & susulan |
| GET | `/peserta/pengajuan-kehadiran/create?jenis=SUSULAN\|IZIN` | Peserta | Form pengajuan (SUSULAN: tahap 1 atau 2 sesuai status hari ini) |
| POST | `/peserta/pengajuan-kehadiran` | Peserta | Simpan pengajuan (`jenis` = `DINAS_LUAR`, `SUSULAN`, atau `IZIN`) |
| GET | `/mentor/verifikasi-kehadiran?status=&jenis=` | Mentor | Daftar pengajuan bimbingan |
| POST | `/mentor/verifikasi-kehadiran/{id}/setujui` | Mentor | Setujui |
| POST | `/mentor/verifikasi-kehadiran/{id}/tolak` | Mentor | Tolak (catatan wajib) |
| GET | `/mentor/verifikasi-kehadiran/{id}/lampiran` | Mentor | Buka lampiran izin / foto dinas luar |
| GET | `/superadmin/presensi?tanggal=&cari=` | Superadmin | Kelola presensi |
| GET/POST | `/superadmin/presensi/{id}/koreksi` | Superadmin | Form & simpan koreksi |
| GET | `/superadmin/koreksi-presensi/{id}/bukti` | Superadmin | Bukti koreksi |
| GET | `/superadmin/presensi/rekap?bulan=YYYY-MM` | Superadmin | Rekap bulanan |
| GET | `/superadmin/presensi/rekap/csv?bulan=YYYY-MM` | Superadmin | Unduh CSV |

## 5. File yang dibuat/diubah

```
app/Services/KehadiranService.php                     aturan kehadiran bersama + rekap
app/Http/Controllers/Peserta/PresensiController.php    UC-08
app/Http/Controllers/Peserta/PengajuanKehadiranController.php   UC-09 & UC-11 (peserta)
app/Http/Controllers/Mentor/VerifikasiKehadiranController.php   UC-09 & UC-11 (mentor)
app/Http/Controllers/Superadmin/KelolaPresensiController.php    UC-10
resources/views/peserta/presensi/       index, _lokasi (geolokasi), _badge (status)
resources/views/peserta/kehadiran/      index, create_susulan, create_izin
resources/views/mentor/kehadiran/       index
resources/views/superadmin/presensi/    index, koreksi, rekap
public/css/presensi.css                 gaya khusus Modul D (kelas pr-*)
routes/web.php                          + route lampiran izin & bukti koreksi
tests/Feature/ModulD/                   7 berkas test (43 test)
docs/modul-d/                           dokumen ini + diagram
```

Modul D memakai tabel `presensi`, `pengajuan_kehadiran`, dan `koreksi_presensi` dari ERD revisi. Migrasi tambahan memperluas `pengajuan_kehadiran` dengan bukti lokasi dinas luar dan data check-out sebelum verifikasi.

## 6. Cara mencoba

1. Pastikan `.env` memakai MySQL dan berisi pengaturan kantor (lihat `.env.example`):
   ```
   KANTOR_LAT=-0.9134875
   KANTOR_LONG=100.4603281
   KANTOR_RADIUS_METER=100
   KANTOR_BATAS_AKURASI_METER=50
   KANTOR_TITIK_LAIN="Parkiran DTI|-0.9136875|100.4605156|100;Perpustakaan Unand|-0.9133625|100.4604219|100"
   PRESENSI_LOKASI_TAMBAHAN=
   PRESENSI_HARI_KERJA=1,2,3,4,5
   PRESENSI_JAM_MULAI=06:00
   PRESENSI_JAM_SELESAI=18:00
   DINAS_LUAR_BATAS_AKURASI_METER=200
   ```
   Area kantor DTI terdiri dari 3 titik (gedung DTI bergabung dengan perpustakaan), masing-masing radius 100 m: **Gedung DTI** (Plus Code `3FP6+J44`, titik utama), **Parkiran DTI** (`3FP6+G6C`), dan **Perpustakaan Unand** (`3FP6+M53`). Titik lama `-0.9147, 100.4583` meleset ± 265 m dan sudah diganti. Nilai radius, akurasi, hari kerja, dan jam presensi masih **menunggu konfirmasi DTI**. Untuk presensi dari lokasi lain tanpa mengganti titik kantor (mis. lokasi uji coba), isi `PRESENSI_LOKASI_TAMBAHAN="Nama|lat|long|radius"` (pisahkan beberapa lokasi dengan `;`, radius opsional). Koordinat pribadi cukup di `.env` laptop sendiri, jangan di `.env.example`. Untuk mencoba di luar jam/hari kerja, ubah `PRESENSI_HARI_KERJA=1,2,3,4,5,6,7` dan `PRESENSI_JAM_SELESAI=23:59`. Saat uji coba di luar kantor, ganti `KANTOR_LAT`/`KANTOR_LONG` dengan koordinat lokasi Anda sendiri (bisa dilihat di Google Maps), lalu jalankan `php artisan config:clear`. Untuk mencoba **lapor dinas luar**, lokasi harus di luar radius kantor: kerjakan tahap 1 dengan koordinat asli dulu, lalu ganti `KANTOR_LAT`/`KANTOR_LONG` ke lokasi Anda untuk tahap 2 (atau gunakan sensor lokasi di DevTools Chrome).
2. Isi ulang data contoh: `php artisan migrate:fresh --seed`
3. Jalankan `php artisan serve`, buka **`http://127.0.0.1:8000`** (bukan `http://magang-dti.test`, lihat catatan di bawah).
4. Akun (password `password`):
   - `peserta@mail.test`: menu **Presensi** dan **Izin & Presensi Susulan**
   - `mentor@dti.test`: menu **Verifikasi Izin & Susulan**
   - `superadmin@dti.test`: menu **Kelola Presensi** → **Rekap Bulanan**

> **Penting: geolokasi butuh HTTPS.** Browser hanya mengizinkan akses lokasi di `https://` atau `localhost`/`127.0.0.1`.
> Di Laragon, `http://magang-dti.test` **tidak** akan bisa mengambil lokasi. Pilih salah satu:
> - pakai `php artisan serve` lalu buka `http://127.0.0.1:8000`, atau
> - aktifkan SSL Laragon (Menu → Apache → SSL → Enabled) lalu buka `https://magang-dti.test`.
> Untuk server produksi DTI, sistem wajib memakai HTTPS.

## 7. Pengujian

```bash
php artisan test --filter=ModulD
```

| Berkas test | Yang diuji |
|---|---|
| `PresensiRegulerTest` | check-in/out satu baris, check-in ganda, check-out tanpa check-in, peserta tidak aktif, calon ditolak |
| `GeolokasiPresensiTest` | tanpa lokasi, di luar radius, akurasi buruk, koordinat tersimpan, rumus haversine |
| `PresensiSusulanTest` | lapor dinas luar (foto privat, foto/kegiatan wajib, bukan gambar ditolak, dari kantor ditolak, akurasi buruk, ganda), check-in diblokir saat dinas luar, susulan tanpa laporan / dari luar kantor / laporan kemarin ditolak, mentor belum bisa memutuskan saat Dinas Luar, foto hanya untuk mentornya, persetujuan membuat 1 presensi, tolak wajib catatan |
| `PengajuanIzinTest` | lampiran opsional/privat, tipe berkas, periode magang, izin ganda |
| `PersetujuanIzinTest` | izin tidak dihitung hadir, izin memblokir check-in, izin selalu sehari penuh, cek ulang kehadiran, akses lampiran |
| `AturanKehadiranTest` | hari Minggu ditolak, di luar jam ditolak (check-out lembur boleh), check-in ditutup saat susulan menunggu, tab Dinas Luar mentor, izin tanggal lampau ditolak, koreksi tanpa perubahan / tanpa check-out / koreksi susulan |
| `KoreksiPresensiTest` | riwayat sebelum/sesudah, alasan & bukti wajib, hanya Superadmin |
| `RekapKehadiranTest` | perhitungan hari hadir & izin, ekspor CSV, periode kosong |

Selain test otomatis, seluruh alur sudah dicoba di browser (MariaDB, lokasi disimulasikan):
check-in → check-out → lokasi di luar radius ditolak → lapor dinas luar dengan foto (diperkecil 6 MB → 64 KB) → presensi susulan dari kantor → izin dengan lampiran → mentor menyetujui → koreksi presensi → rekap & CSV.

## 8. Catatan untuk tim

- **Kelas CSS** Modul D ada di `public/css/presensi.css` dengan awalan `pr-`, dipanggil langsung dari view Modul D. Tidak mengubah `app.css` / layout, jadi aman digabung dengan pembaruan tampilan di branch `fajri`.
- **Format CSV** memakai pemisah `;` dan UTF-8 BOM agar langsung terbuka rapi di Excel berbahasa Indonesia.
- **Belum termasuk (usulan lanjutan):**
  - Menambah presensi baru oleh Superadmin untuk tanggal yang sama sekali tidak tercatat. Koreksi saat ini hanya untuk presensi yang sudah ada, sesuai UC-10 A1.
  - Hari libur nasional belum diperhitungkan: presensi tetap dibuka bila hari libur jatuh pada hari kerja (perlu tabel/daftar hari libur dari DTI).
- **Aturan hari hadir** kini ada di `Presensi::syaratHadir()` dan juga dipakai `MonitoringController` & `KepalaSeksi\PenyelesaianController` (sebelumnya disalin di masing-masing), jadi angka hadir di rekap, monitoring, dan penyelesaian selalu sama.
- **Perbedaan dengan lampiran A3:** di A3, UC-11 (izin) tercantum atas nama Ghina, sedangkan di GitHub Projects masuk ke Modul D (Zhahra). Samakan salah satunya.
- **Perubahan alur presensi susulan (dinas luar dua tahap)** belum tercermin di dokumen A2/A3. Yang perlu direvisi:
  - A2 FR-14 dan skenario uji black-box-nya, A3 UC-09 (skenario, activity, sequence), serta kamus data `pengajuan_kehadiran`.
  - Kolom baru di `pengajuan_kehadiran`: `lat_dinas`, `long_dinas`, `akurasi_dinas`, `waktu_lapor_dinas` (migration `2026_12_04_000001`), plus status baru `Dinas Luar`. Foto disimpan di kolom `path_lampiran` yang sudah ada, jadi **jumlah tabel tetap 20**.
  - Batas akurasi GPS saat melapor dinas luar diatur lewat `.env`: `DINAS_LUAR_BATAS_AKURASI_METER` (bawaan 200 m).
