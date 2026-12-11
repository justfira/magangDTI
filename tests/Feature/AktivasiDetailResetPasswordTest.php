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

class AktivasiDetailResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $superadmin;
    private Pengguna $nonAdmin;
    private Pegawai $kasi;
    private Pegawai $direktur;
    private ProgramMagang $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PeranSeeder::class, SeksiSeeder::class]);

        $peranAdmin = Peran::where('kode_peran', 'SUPERADMIN')->firstOrFail();
        $this->superadmin = Pengguna::create([
            'id_peran' => $peranAdmin->id_peran,
            'nama_lengkap' => 'Admin Aktivasi',
            'email' => 'admin.aktivasi@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $pegAdmin = Pegawai::create([
            'id_pengguna' => $this->superadmin->id_pengguna,
            'nip' => '199001012020011011',
            'jabatan' => 'Superadmin',
        ]);

        $seksi = Seksi::firstOrFail();

        $peranKasi = Peran::where('kode_peran', 'KEPALA_SEKSI')->firstOrFail();
        $penggunaKasi = Pengguna::create([
            'id_peran' => $peranKasi->id_peran,
            'nama_lengkap' => 'Kepala Seksi Uji',
            'email' => 'kasi.uji@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $this->kasi = Pegawai::create([
            'id_pengguna' => $penggunaKasi->id_pengguna,
            'id_seksi' => $seksi->id_seksi,
            'nip' => '198801012015011001',
            'jabatan' => 'Kepala Seksi',
        ]);

        $peranDir = Peran::where('kode_peran', 'DIREKTUR')->firstOrFail();
        $penggunaDir = Pengguna::create([
            'id_peran' => $peranDir->id_peran,
            'nama_lengkap' => 'Direktur Uji',
            'email' => 'direktur.uji@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $this->direktur = Pegawai::create([
            'id_pengguna' => $penggunaDir->id_pengguna,
            'nip' => '197501012005011001',
            'jabatan' => 'Direktur',
        ]);

        $peranPeserta = Peran::where('kode_peran', 'PESERTA')->firstOrFail();
        $this->nonAdmin = Pengguna::create([
            'id_peran' => $peranPeserta->id_peran,
            'nama_lengkap' => 'Bukan Admin',
            'email' => 'bukan.admin@student.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);

        $this->program = ProgramMagang::create([
            'dibuat_oleh' => $pegAdmin->id_pegawai,
            'nama_program' => 'Magang DTI Batch Uji',
            'tanggal_buka' => now()->subDays(5)->toDateString(),
            'tanggal_tutup' => now()->addDays(15)->toDateString(),
            'status_publikasi' => 'Dipublikasikan',
        ]);
    }

    private function buatKeputusanDiterimaInstitusi(string $email = 'siti.institusi@student.test'): KeputusanPenerimaan
    {
        $pengajuan = Pengajuan::create([
            'kode_pengajuan' => 'INS-2026-' . random_int(1000, 9999),
            'jalur' => 'INSTITUSI',
            'nama_institusi' => 'Politeknik Negeri Padang',
            'nomor_surat' => '099/PL9/2026',
            'tanggal_surat' => now()->subDays(3)->toDateString(),
            'status_pengajuan' => 'Selesai Diputuskan',
            'tanggal_pengajuan' => now()->subDays(2),
        ]);

        $calon = CalonPeserta::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nama_lengkap' => 'Siti Aminah',
            'email' => $email,
            'no_hp' => '081298765432',
            'nomor_induk_pendidikan' => '2311529001',
            'institusi_asal' => 'Politeknik Negeri Padang',
            'jurusan_prodi' => 'Manajemen Informatika',
        ]);

        return KeputusanPenerimaan::create([
            'id_calon' => $calon->id_calon,
            'id_kepala_seksi' => $this->kasi->id_pegawai,
            'id_direktur' => $this->direktur->id_pegawai,
            'rekomendasi' => 'Terima',
            'waktu_rekomendasi' => now()->subDay(),
            'keputusan' => 'Diterima',
            'waktu_keputusan' => now(),
        ]);
    }

    private function buatKeputusanDiterimaDti(): array
    {
        $peranPeserta = Peran::where('kode_peran', 'PESERTA')->firstOrFail();
        $akunDti = Pengguna::create([
            'id_peran' => $peranPeserta->id_peran,
            'nama_lengkap' => 'Andi Reguler',
            'email' => 'andi.reguler@student.unand.ac.id',
            'password_hash' => Hash::make('SandiLama99!'),
            'status_akun' => 'Aktif',
        ]);

        $pengajuan = Pengajuan::create([
            'id_program' => $this->program->id_program,
            'diajukan_oleh' => $akunDti->id_pengguna,
            'kode_pengajuan' => 'DTI-2026-' . random_int(1000, 9999),
            'jalur' => 'DTI',
            'status_pengajuan' => 'Selesai Diputuskan',
            'tanggal_pengajuan' => now()->subDays(2),
        ]);

        $calon = CalonPeserta::create([
            'id_pengajuan' => $pengajuan->id_pengajuan,
            'nama_lengkap' => 'Andi Reguler',
            'email' => 'andi.reguler@student.unand.ac.id',
            'no_hp' => '081211112222',
            'nomor_induk_pendidikan' => '2311523333',
            'institusi_asal' => 'Universitas Andalas',
            'jurusan_prodi' => 'Sistem Informasi',
        ]);

        $keputusan = KeputusanPenerimaan::create([
            'id_calon' => $calon->id_calon,
            'id_kepala_seksi' => $this->kasi->id_pegawai,
            'id_direktur' => $this->direktur->id_pegawai,
            'rekomendasi' => 'Terima',
            'waktu_rekomendasi' => now()->subDay(),
            'keputusan' => 'Diterima',
            'waktu_keputusan' => now(),
        ]);

        return [$keputusan, $akunDti];
    }

    public function test_halaman_aktivasi_menghapus_deskripsi_dan_angka_di_judul(): void
    {
        $this->buatKeputusanDiterimaInstitusi();

        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.diterima'))
            ->assertOk()
            ->assertSee('Aktivasi Peserta Magang')
            ->assertDontSee('angka-pil')
            ->assertDontSee('Aktifkan akun peserta yang sudah mendapat keputusan')
            ->assertSee('Menunggu Aktivasi')
            ->assertSee('Sudah Diaktifkan');
    }

    public function test_aktivasi_institusi_memunculkan_popup_modal_sekali_dan_akun_bisa_login(): void
    {
        $keputusan = $this->buatKeputusanDiterimaInstitusi();
        $mulai = now()->addDays(2)->toDateString();
        $selesai = now()->addDays(30)->toDateString();

        $res = $this->actingAs($this->superadmin)
            ->post(route('superadmin.akun.aktivasi', $keputusan), [
                'tanggal_mulai' => $mulai,
                'tanggal_selesai' => $selesai,
            ]);

        $res->assertRedirect(route('superadmin.akun.diterima', ['tab' => 'riwayat']));
        $res->assertSessionHas('aktivasi_berhasil');
        $res->assertSessionMissing('sukses');

        $flashModal = session('aktivasi_berhasil');
        $passwordSementara = $flashModal['password_sementara'] ?? null;
        $this->assertNotEmpty($passwordSementara);
        $this->assertStringNotContainsString('<code>', $passwordSementara);

        // Ikuti redirect sekali -> modal muncul, tidak ada banner hijau lama dan tidak ada tombol detail hilang
        $halamanRiwayat = $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.diterima', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertSee('id="modal-kredensial-hasil"', false)
            ->assertSee('Peserta Berhasil Diaktifkan')
            ->assertSee('Siti Aminah')
            ->assertSee('2311529001')
            ->assertSee('siti.institusi@student.test')
            ->assertSee($passwordSementara)
            ->assertSee('Salin Email')
            ->assertSee('Salin Password')
            ->assertSee('Selesai / Tutup')
            ->assertDontSee('alert-sukses')
            ->assertDontSee('&lt;code&gt;', false)
            ->assertSee('Detail');

        // Refresh ulang -> pop-up tidak muncul lagi
        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.diterima', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertDontSee('id="modal-kredensial-hasil"', false);

        // Audit aktivasi tercatat tanpa menyimpan password mentah
        $pm = PesertaMagang::where('id_keputusan', $keputusan->id_keputusan)->firstOrFail();
        $this->assertDatabaseHas('riwayat_aktivitas_akun', [
            'id_peserta_magang' => $pm->id_peserta_magang,
            'id_pengguna' => $pm->id_pengguna,
            'dilakukan_oleh' => $this->superadmin->id_pengguna,
            'jenis_aktivitas' => RiwayatAktivitasAkun::JENIS_AKTIVASI,
        ]);
        $riwayatTeks = RiwayatAktivitasAkun::where('id_peserta_magang', $pm->id_peserta_magang)->value('keterangan');
        $this->assertStringNotContainsString($passwordSementara, (string) $riwayatTeks);

        // Akun baru bisa langsung login dengan password sementara
        auth()->logout();
        $this->post('/login', [
            'email' => 'siti.institusi@student.test',
            'password' => $passwordSementara,
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_aktivasi_dti_tidak_menduplikasi_akun_dan_tidak_membuat_password_baru(): void
    {
        [$keputusan, $akunDti] = $this->buatKeputusanDiterimaDti();
        $jumlahAkunAwal = Pengguna::count();

        $res = $this->actingAs($this->superadmin)
            ->post(route('superadmin.akun.aktivasi', $keputusan), [
                'tanggal_mulai' => now()->addDay()->toDateString(),
                'tanggal_selesai' => now()->addDays(20)->toDateString(),
            ]);

        $res->assertRedirect(route('superadmin.akun.diterima', ['tab' => 'riwayat']))
            ->assertSessionHas('aktivasi_berhasil')
            ->assertSessionMissing('sukses');

        $modal = session('aktivasi_berhasil');
        $this->assertFalse($modal['akun_baru']);
        $this->assertNull($modal['password_sementara']);
        $this->assertSame($jumlahAkunAwal, Pengguna::count());
        $this->assertTrue(Hash::check('SandiLama99!', $akunDti->fresh()->password_hash));
    }

    public function test_detail_peserta_dan_reset_password_sementara_berfungsi_aman(): void
    {
        $keputusan = $this->buatKeputusanDiterimaInstitusi('detail.peserta@student.test');

        $this->actingAs($this->superadmin)
            ->post(route('superadmin.akun.aktivasi', $keputusan), [
                'tanggal_mulai' => now()->addDay()->toDateString(),
                'tanggal_selesai' => now()->addDays(40)->toDateString(),
            ]);

        $passwordAwal = session('aktivasi_berhasil')['password_sementara'];
        $pm = PesertaMagang::where('id_keputusan', $keputusan->id_keputusan)->firstOrFail();
        $jumlahAkunSebelum = Pengguna::count();

        // Non-Superadmin dilarang mengakses detail dan reset password
        $this->actingAs($this->nonAdmin)
            ->get(route('superadmin.akun.peserta.detail', $pm))
            ->assertForbidden();
        $this->actingAs($this->nonAdmin)
            ->post(route('superadmin.akun.peserta.reset-password', $pm))
            ->assertForbidden();

        // Superadmin membuka halaman detail peserta
        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.peserta.detail', $pm))
            ->assertOk()
            ->assertSee('Informasi Pribadi')
            ->assertSee('Informasi Institusi &amp; Program Magang', false)
            ->assertSee('Informasi Akun')
            ->assertSee('Riwayat Aktivasi &amp; Aktivitas Akun', false)
            ->assertSee('Siti Aminah')
            ->assertSee('2311529001')
            ->assertSee('081298765432')
            ->assertSee('Manajemen Informatika')
            ->assertSee('Politeknik Negeri Padang')
            ->assertSee('detail.peserta@student.test')
            ->assertSee('Admin Aktivasi')
            ->assertDontSee($passwordAwal);

        // Superadmin reset password sementara
        $resetRes = $this->actingAs($this->superadmin)
            ->post(route('superadmin.akun.peserta.reset-password', $pm));

        $resetRes->assertRedirect(route('superadmin.akun.peserta.detail', $pm))
            ->assertSessionHas('reset_password_berhasil')
            ->assertSessionMissing('sukses');

        $passwordBaru = session('reset_password_berhasil')['password_sementara'];
        $this->assertNotEmpty($passwordBaru);
        $this->assertNotSame($passwordAwal, $passwordBaru);
        $this->assertSame($jumlahAkunSebelum, Pengguna::count());

        // Pop-up modal muncul di halaman detail sekali, beserta riwayat reset password
        $this->actingAs($this->superadmin)
            ->get(route('superadmin.akun.peserta.detail', $pm))
            ->assertOk()
            ->assertSee('id="modal-kredensial-hasil"', false)
            ->assertSee('Password Sementara Berhasil Dibuat Ulang')
            ->assertSee($passwordBaru)
            ->assertSee('Salin Password')
            ->assertSee('Reset Password Sementara');

        $this->assertDatabaseHas('riwayat_aktivitas_akun', [
            'id_peserta_magang' => $pm->id_peserta_magang,
            'id_pengguna' => $pm->id_pengguna,
            'dilakukan_oleh' => $this->superadmin->id_pengguna,
            'jenis_aktivitas' => RiwayatAktivitasAkun::JENIS_RESET_PASSWORD,
        ]);

        // Password lama tidak berlaku lagi; password baru berhasil untuk login
        auth()->logout();
        $this->post('/login', [
            'email' => 'detail.peserta@student.test',
            'password' => $passwordAwal,
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'detail.peserta@student.test',
            'password' => $passwordBaru,
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }
}
