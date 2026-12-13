<?php

namespace Tests\Feature\ModulD;

use App\Models\Pegawai;
use App\Models\PengajuanKehadiran;
use App\Models\Pengguna;
use App\Models\PesertaMagang;
use App\Models\Presensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PresensiBimbinganTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->akun('mentor@dti.test'));
    }

    private function akun(string $email): Pengguna
    {
        return Pengguna::where('email', $email)->firstOrFail();
    }

    private function peserta(): PesertaMagang
    {
        return $this->akun('peserta@mail.test')->pesertaMagang()->firstOrFail();
    }

    private function presensi(array $data = []): Presensi
    {
        return Presensi::create(array_merge([
            'id_peserta_magang' => $this->peserta()->getKey(), 'tanggal' => today()->toDateString(),
            'sumber' => 'REGULER', 'waktu_checkin' => today()->setTime(8, 0),
        ], $data));
    }

    public static function statusPengajuan(): array
    {
        return [
            ['IZIN', 'Menunggu Verifikasi', 'Menunggu Verifikasi', false],
            ['IZIN', 'Disetujui', 'Izin disetujui', false],
            ['IZIN', 'Ditolak', 'Pengajuan ditolak', false],
            ['SUSULAN', 'Dinas Luar', 'Dinas Luar', false],
            ['SUSULAN', 'Menunggu Verifikasi', 'Menunggu Verifikasi', false],
            ['SUSULAN', 'Menunggu Verifikasi', 'Menunggu Verifikasi', true],
        ];
    }

    #[DataProvider('statusPengajuan')]
    public function test_status_pengajuan_tidak_otomatis_dihitung_hadir(string $jenis, string $status, string $label, bool $checkout): void
    {
        PengajuanKehadiran::create([
            'id_peserta_magang' => $this->peserta()->getKey(), 'jenis' => $jenis, 'status' => $status,
            'tanggal_kegiatan' => today()->toDateString(), 'alasan' => 'Kegiatan peserta untuk pengujian',
            'waktu_pengajuan' => today()->setTime(10, 0), 'waktu_checkout' => $checkout ? today()->setTime(16, 0) : null,
            'latitude' => 0, 'longitude' => 0, 'akurasi_meter' => 10,
        ]);
        $response = $this->get('/mentor/presensi')->assertOk()->assertSee($label);
        $baris = $response->viewData('peserta')->first();
        $this->assertSame($label, $baris['status']);
        $this->assertSame($checkout, $baris['keluar'] !== null);
    }

    public function test_peserta_tanpa_presensi_tetap_tampil_dan_menu_tersedia(): void
    {
        $this->get('/mentor/presensi')->assertOk()->assertSee('Dimas Pratama')->assertSee('Belum check-in');
        $this->get('/dashboard')->assertOk()->assertSee('/mentor/presensi', false);
    }

    public function test_presensi_lengkap_dan_belum_checkout_serta_alasan_pulang(): void
    {
        $p = $this->presensi();
        $this->get('/mentor/presensi')->assertOk()->assertSee('08:00')->assertSee('Belum check-out');
        $p->update(['waktu_checkout' => today()->setTime(12, 0), 'keperluan_pulang' => 'Kuliah',
            'keterangan_pulang' => 'Ada kelas pukul 13.00', 'jam_pulang_normal' => '16:00']);
        $response = $this->get('/mentor/presensi')->assertOk()->assertSee('12:00')->assertSee('Pulang lebih awal')->assertSee('Ada kelas pukul 13.00');
        $this->assertSame('Hadir', $response->viewData('peserta')->first()['status']);
    }

    public function test_filter_tanggal_dan_nama_atau_email(): void
    {
        $tanggal = today()->subDay()->toDateString();
        $this->presensi(['tanggal' => $tanggal, 'waktu_checkin' => today()->subDay()->setTime(9, 15)]);
        $this->get('/mentor/presensi?tanggal='.$tanggal.'&cari=Dimas')->assertOk()->assertSee('09:15');
        $this->get('/mentor/presensi?cari=peserta%40mail.test')->assertOk()->assertSee('Dimas Pratama')->assertSee('Belum check-in')->assertDontSee('09:15');
        $this->get('/mentor/presensi?cari=tidak-ada')->assertOk()->assertSee('Tidak ada peserta bimbingan yang sesuai filter')->assertDontSee('Dimas Pratama');
        $this->get('/mentor/presensi?tanggal=2026-02-31')->assertSessionHasErrors('tanggal');
    }

    public function test_mentor_lain_tidak_bisa_melihat_meski_mencari_email_peserta(): void
    {
        $this->presensi();
        $mentor = $this->akun('mentor@dti.test');
        $lain = $mentor->replicate();
        $lain->email = 'mentor-presensi-lain@test.local';
        $lain->save();
        Pegawai::create(['id_pengguna' => $lain->getKey(), 'id_seksi' => $mentor->pegawai->id_seksi, 'nip' => 'MENTOR-PRESENSI-LAIN']);
        $this->actingAs($lain->fresh())->get('/mentor/presensi?cari=peserta%40mail.test')
            ->assertOk()->assertDontSee('Dimas Pratama')->assertDontSee('08:00');
    }

    public function test_peran_lain_dilarang_dan_mentor_tanpa_pegawai_tidak_melihat_peserta_tanpa_mentor(): void
    {
        foreach (['peserta@mail.test', 'superadmin@dti.test'] as $email) {
            $this->actingAs($this->akun($email))->get('/mentor/presensi')->assertForbidden();
        }
        $mentor = $this->akun('mentor@dti.test')->replicate();
        $mentor->email = 'mentor-tanpa-pegawai@test.local';
        $mentor->save();
        $this->actingAs($mentor->fresh())->get('/mentor/presensi')->assertForbidden();
    }

    public function test_pengajuan_baru_tidak_tertutup_pengajuan_lama_yang_ditolak(): void
    {
        $data = ['id_peserta_magang' => $this->peserta()->getKey(), 'jenis' => 'IZIN',
            'tanggal_kegiatan' => today()->toDateString(), 'alasan' => 'Sakit', 'waktu_pengajuan' => now()];
        PengajuanKehadiran::create($data + ['status' => 'Ditolak']);
        PengajuanKehadiran::create($data + ['status' => 'Menunggu Verifikasi']);
        $response = $this->get('/mentor/presensi')->assertOk();
        $this->assertSame('Menunggu Verifikasi', $response->viewData('peserta')->first()['status']);
    }

    public function test_di_luar_periode_tidak_diberi_status_absen(): void
    {
        $tanggal = $this->peserta()->tanggal_mulai->subDay()->toDateString();
        $response = $this->get('/mentor/presensi?tanggal='.$tanggal)->assertOk();
        $this->assertSame('Di luar periode magang', $response->viewData('peserta')->first()['status']);
    }
}
