<?php

namespace Tests\Feature;

use App\Models\CalonPeserta;
use App\Models\KeputusanPenerimaan;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\PesertaMagang;
use App\Models\ProgramMagang;
use App\Models\RiwayatAktivitasAkun;
use App\Models\Seksi;
use Database\Seeders\PeranSeeder;
use Database\Seeders\SeksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RevisiPenerimaanDanStatusPesertaTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $superadmin;
    private Pengguna $kasiUser;
    private Pengguna $direkturUser;
    private Pegawai $kasi;
    private Pegawai $direktur;
    private ProgramMagang $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PeranSeeder::class, SeksiSeeder::class]);
        $seksi = Seksi::firstOrFail();

        $peranAdmin = Peran::where('kode_peran', 'SUPERADMIN')->firstOrFail();
        $this->superadmin = Pengguna::create([
            'id_peran' => $peranAdmin->id_peran,
            'nama_lengkap' => 'Admin Sistem',
            'email' => 'admin.revisi@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $pegAdmin = Pegawai::create([
            'id_pengguna' => $this->superadmin->id_pengguna,
            'nip' => '199001012020011051',
            'jabatan' => 'Superadmin',
        ]);

        $peranKasi = Peran::where('kode_peran', 'KEPALA_SEKSI')->firstOrFail();
        $this->kasiUser = Pengguna::create([
            'id_peran' => $peranKasi->id_peran,
            'nama_lengkap' => 'KaSi Revisi',
            'email' => 'kasi.revisi@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $this->kasi = Pegawai::create([
            'id_pengguna' => $this->kasiUser->id_pengguna,
            'id_seksi' => $seksi->id_seksi,
            'nip' => '198601012012011052',
            'jabatan' => 'Kepala Seksi',
        ]);

        $peranDir = Peran::where('kode_peran', 'DIREKTUR')->firstOrFail();
        $this->direkturUser = Pengguna::create([
            'id_peran' => $peranDir->id_peran,
            'nama_lengkap' => 'Direktur Revisi',
            'email' => 'direktur.revisi@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $this->direktur = Pegawai::create([
            'id_pengguna' => $this->direkturUser->id_pengguna,
            'nip' => '197601012004011053',
            'jabatan' => 'Direktur',
        ]);

        $this->program = ProgramMagang::create([
            'dibuat_oleh' => $pegAdmin->id_pegawai,
            'nama_program' => 'Magang DTI 2026',
            'tanggal_buka' => now()->subDays(10)->toDateString(),
            'tanggal_tutup' => now()->addDays(20)->toDateString(),
            'status_publikasi' => 'Dipublikasikan',
        ]);
    }

    public function test_halaman_rekomendasi_kasi_menghapus_deskripsi_dan_tetap_berfungsi(): void
    {
        $peranPeserta = Peran::where('kode_peran', 'PESERTA')->firstOrFail();
        $calonAkun = Pengguna::create([
            'id_peran' => $peranPeserta->id_peran,
            'nama_lengkap' => 'Tari Calon',
            'email' => 'tari.calon@student.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);

        $pengajuan = Pengajuan::create([
            'id_program' => $this->program->id_program,
            'diajukan_oleh' => $calonAkun->id_pengguna,
            'kode_pengajuan' => 'DTI-2026-5001',
            'jalur' => 'DTI',
            'status_pengajuan' => 'Lengkap',
            'tanggal_pengajuan' => now(),
        ]);

        $calon = CalonPeserta::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nama_lengkap' => 'Tari Calon',
            'email' => 'tari.calon@student.unand.ac.id',
            'nomor_induk_pendidikan' => '2311525001',
            'institusi_asal' => 'Universitas Andalas',
            'jurusan_prodi' => 'Sistem Informasi',
        ]);

        $this->actingAs($this->kasiUser)
            ->get(route('kasi.rekomendasi.index'))
            ->assertOk()
            ->assertSee('Rekomendasi Penerimaan')
            ->assertDontSee('Beri rekomendasi Terima atau Tolak untuk calon dari pengajuan yang sudah dinyatakan lengkap oleh Superadmin.')
            ->assertSee('Menunggu (1)')
            ->assertSee('Riwayat (0)')
            ->assertSee('Calon Peserta')
            ->assertSee('Tari Calon');

        $this->actingAs($this->kasiUser)
            ->post(route('kasi.rekomendasi.store', $calon), [
                'rekomendasi' => 'Terima',
                'catatan_rekomendasi' => 'Memenuhi syarat administrasi dan akademik.',
            ])
            ->assertRedirect(route('kasi.rekomendasi.index'))
            ->assertSessionHas('sukses');

        $this->assertDatabaseHas('keputusan_penerimaan', [
            'id_calon' => $calon->id_calon,
            'rekomendasi' => 'Terima',
        ]);
    }

    public function test_halaman_persetujuan_direktur_menghapus_deskripsi_dan_banner_kuning(): void
    {
        $pengajuan = Pengajuan::create([
            'kode_pengajuan' => 'INS-2026-5002',
            'jalur' => 'INSTITUSI',
            'nama_institusi' => 'Politeknik Padang',
            'nomor_surat' => '012/PL9/2026',
            'tanggal_surat' => now()->subDays(2)->toDateString(),
            'status_pengajuan' => 'Lengkap',
            'tanggal_pengajuan' => now(),
        ]);

        $calon = CalonPeserta::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nama_lengkap' => 'Nadia Putri',
            'email' => 'nadia.putri@politeknik.ac.id',
            'nomor_induk_pendidikan' => '2311525002',
            'institusi_asal' => 'Politeknik Padang',
            'jurusan_prodi' => 'Teknologi Informasi',
        ]);

        $keputusan = KeputusanPenerimaan::create([
            'id_calon' => $calon->id_calon,
            'id_kepala_seksi' => $this->kasi->id_pegawai,
            'rekomendasi' => 'Terima',
            'waktu_rekomendasi' => now(),
        ]);

        $this->actingAs($this->direkturUser)
            ->get(route('direktur.penerimaan.index', ['keputusan' => $keputusan->id_keputusan]))
            ->assertOk()
            ->assertSee('Persetujuan Penerimaan')
            ->assertDontSee('Setujui atau tolak penerimaan calon berdasarkan rekomendasi Kepala Seksi.')
            ->assertDontSee('Menunggu konfirmasi DTI')
            ->assertDontSee('Alur persetujuan Direktur merupakan usulan kelompok')
            ->assertSee('Menunggu (1)')
            ->assertSee('Riwayat (0)')
            ->assertSee('Calon Peserta')
            ->assertSee('Nadia Putri');

        $this->actingAs($this->direkturUser)
            ->put(route('direktur.penerimaan.update', $keputusan), [
                'keputusan' => 'Diterima',
                'catatan_keputusan' => 'Disetujui untuk diproses aktivasi.',
            ])
            ->assertRedirect(route('direktur.penerimaan.index'))
            ->assertSessionHas('sukses');

        $this->assertDatabaseHas('keputusan_penerimaan', [
            'id_keputusan' => $keputusan->id_keputusan,
            'keputusan' => 'Diterima',
        ]);
    }

    public function test_penyebutan_berubah_dari_calon_peserta_menjadi_peserta_magang_setelah_aktivasi(): void
    {
        $pengajuan = Pengajuan::create([
            'kode_pengajuan' => 'INS-2026-5003',
            'jalur' => 'INSTITUSI',
            'nama_institusi' => 'Universitas Negeri Padang',
            'nomor_surat' => '055/UNP/2026',
            'tanggal_surat' => now()->subDays(4)->toDateString(),
            'status_pengajuan' => 'Selesai Diputuskan',
            'tanggal_pengajuan' => now()->subDays(3),
        ]);

        $calon = CalonPeserta::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nama_lengkap' => 'Raka Wijaya',
            'email' => 'raka.wijaya@student.unp.ac.id',
            'no_hp' => '081277778888',
            'nomor_induk_pendidikan' => '2311525003',
            'institusi_asal' => 'Universitas Negeri Padang',
            'jurusan_prodi' => 'Teknik Informatika',
        ]);

        $keputusan = KeputusanPenerimaan::create([
            'id_calon' => $calon->id_calon,
            'id_kepala_seksi' => $this->kasi->id_pegawai,
            'id_direktur' => $this->direktur->id_pegawai,
            'rekomendasi' => 'Terima',
            'waktu_rekomendasi' => now()->subDays(2),
            'keputusan' => 'Diterima',
            'waktu_keputusan' => now()->subDay(),
        ]);

        // 1. Sebelum diaktifkan -> muncul di tab Menunggu Aktivasi dengan header Calon Peserta
        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.diterima', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertSee('<th>Calon Peserta</th>', false)
            ->assertSee('Raka Wijaya');

        $jumlahAkunAwal = Pengguna::count();

        // 2. Aktivasi oleh Superadmin (periode dimulai hari ini -> Sedang Berlangsung)
        $this->actingAs($this->superadmin)
            ->post(route('superadmin.akun.aktivasi', $keputusan), [
                'tanggal_mulai' => today()->toDateString(),
                'tanggal_selesai' => today()->addDays(25)->toDateString(),
            ])
            ->assertRedirect(route('superadmin.akun.diterima', ['tab' => 'riwayat']))
            ->assertSessionHas('aktivasi_berhasil');

        $pm = PesertaMagang::where('id_keputusan', $keputusan->id_keputusan)->firstOrFail();
        $akunPeserta = $pm->pengguna()->firstOrFail();

        // Tidak ada duplikasi akun maupun peserta
        $this->assertSame($jumlahAkunAwal + 1, Pengguna::count());
        $this->assertSame(1, PesertaMagang::where('id_keputusan', $keputusan->id_keputusan)->count());
        $this->assertSame('Peserta Magang', $akunPeserta->namaPeranTampil());

        // 3. Masuk tab Sudah Diaktifkan dengan label Peserta Magang (sekalian konsumsi flash modal sekali pakai), lalu cek tidak ada di Menunggu Aktivasi
        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.diterima', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertSee('<th>Peserta Magang</th>', false)
            ->assertDontSee('<th>Calon Peserta</th>', false)
            ->assertSee('Raka Wijaya')
            ->assertSee('Detail');

        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.diterima', ['tab' => 'menunggu']))
            ->assertOk()
            ->assertDontSee('Raka Wijaya');

        // 4. Pada daftar Akun & Hak Akses, akun tersebut disebut Peserta Magang
        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.index', ['cari' => 'raka.wijaya@student.unp.ac.id']))
            ->assertOk()
            ->assertSee('<span class="chip chip-hijau">Peserta Magang</span>', false)
            ->assertSee('Detail');

        // 5. Pada halaman riwayat Rekomendasi Kasi & Persetujuan Direktur, tampil keterangan Peserta Magang (bukan lagi calon menunggu)
        $this->actingAs($this->kasiUser)
            ->get(route('kasi.rekomendasi.index', ['tab' => 'riwayat', 'calon' => $calon->id_calon]))
            ->assertOk()
            ->assertSee('Pendaftar / Peserta')
            ->assertSee('Peserta Magang')
            ->assertSee('Nama peserta');

        $this->actingAs($this->direkturUser)
            ->get(route('direktur.penerimaan.index', ['tab' => 'riwayat', 'keputusan' => $keputusan->id_keputusan]))
            ->assertOk()
            ->assertSee('Pendaftar / Peserta')
            ->assertSee('Peserta Magang');

        // 6. Halaman Monitoring & Dashboard menghitung peserta aktif dengan benar
        $this->actingAs($this->superadmin)
            ->get(route('monitoring'))
            ->assertOk()
            ->assertSee('Raka Wijaya')
            ->assertSee('Sedang Berlangsung');

        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.peserta.detail', $pm))
            ->assertOk()
            ->assertSee('Raka Wijaya')
            ->assertSee('2311525003')
            ->assertSee('Universitas Negeri Padang');

        // 7. Riwayat penerimaan & aktivasi tetap utuh, dan akun peserta login ke Dashboard Peserta Magang
        $this->assertDatabaseHas('riwayat_aktivitas_akun', [
            'id_peserta_magang' => $pm->id_peserta_magang,
            'jenis_aktivitas' => RiwayatAktivitasAkun::JENIS_AKTIVASI,
        ]);

        $this->actingAs($akunPeserta)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Peserta Magang')
            ->assertDontSee('Dashboard Calon Peserta');
    }

    public function test_calon_peserta_belum_diaktifkan_tetap_disebut_calon_peserta(): void
    {
        $peranPeserta = Peran::where('kode_peran', 'PESERTA')->firstOrFail();
        $calonAkun = Pengguna::create([
            'id_peran' => $peranPeserta->id_peran,
            'nama_lengkap' => 'Budi Belum Aktif',
            'email' => 'budi.belum@student.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);

        $pengajuan = Pengajuan::create([
            'id_program' => $this->program->id_program,
            'diajukan_oleh' => $calonAkun->id_pengguna,
            'kode_pengajuan' => 'DTI-2026-5004',
            'jalur' => 'DTI',
            'status_pengajuan' => 'Diajukan',
            'tanggal_pengajuan' => now(),
        ]);

        CalonPeserta::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nama_lengkap' => 'Budi Belum Aktif',
            'email' => 'budi.belum@student.unand.ac.id',
            'nomor_induk_pendidikan' => '2311525004',
            'institusi_asal' => 'Universitas Andalas',
            'jurusan_prodi' => 'Sistem Informasi',
        ]);

        $this->assertSame('Calon Peserta', $calonAkun->namaPeranTampil());

        $this->actingAs($calonAkun)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Calon Peserta');

        $this->actingAs($calonAkun)
            ->get(route('peserta.pendaftaran.index'))
            ->assertOk()
            ->assertSee('Data Calon Peserta');

        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.index', ['cari' => 'budi.belum@student.unand.ac.id']))
            ->assertOk()
            ->assertSee('<span class="chip ">Calon Peserta</span>', false);
    }
}
