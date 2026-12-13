<?php

namespace Tests\Feature\ModulD;

use App\Models\Pegawai;
use App\Models\PengajuanKehadiran;
use App\Models\Pengguna;
use App\Models\Presensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PulangAwalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(today()->setTime(12, 0));
        config(['presensi.jam_pulang' => '16:00']);
        $this->seed();
        Storage::fake('local');
        $this->actingAs($this->akun('peserta@mail.test'));
    }

    private function akun(string $email): Pengguna
    {
        return Pengguna::where('email', $email)->firstOrFail();
    }

    private function lokasi(): array
    {
        return ['latitude' => config('presensi.kantor.latitude'), 'longitude' => config('presensi.kantor.longitude'), 'akurasi' => 10];
    }

    private function alasan(): array
    {
        return ['keperluan_pulang' => 'Kuliah', 'keterangan_pulang' => 'Kelas Basis Data pukul 13.00 di kampus.'];
    }

    private function masuk(): void
    {
        $this->post('/peserta/presensi/check-in', $this->lokasi())->assertSessionHas('sukses');
    }

    public function test_pulang_awal_wajib_alasan_di_server_dan_form(): void
    {
        $this->masuk();
        $this->get('/peserta/presensi')->assertOk()->assertSee('Konfirmasi Check-out')->assertSee('16:00');
        $this->post('/peserta/presensi/check-out', $this->lokasi() + ['pulang_awal' => false, 'jam_pulang_normal' => '00:00'])
            ->assertSessionHasErrors(['keperluan_pulang', 'keterangan_pulang']);
        $this->assertNull(Presensi::firstOrFail()->waktu_checkout);
        $this->post('/peserta/presensi/check-out', $this->lokasi() + ['keperluan_pulang' => 'Bebas', 'keterangan_pulang' => 'abc'])
            ->assertSessionHasErrors(['keperluan_pulang', 'keterangan_pulang']);
    }

    public function test_kuliah_tercatat_hadir_dengan_alasan_dan_tetap_memerlukan_lokasi(): void
    {
        $this->masuk();
        $this->post('/peserta/presensi/check-out', $this->alasan() + ['latitude' => 0, 'longitude' => 0, 'akurasi' => 10])
            ->assertSessionHasErrors('presensi');
        $this->assertNull(Presensi::firstOrFail()->waktu_checkout);
        $this->post('/peserta/presensi/check-out', $this->lokasi() + $this->alasan())->assertSessionHas('sukses');
        $p = Presensi::firstOrFail();
        $this->assertSame('12:00', $p->waktu_checkout->format('H:i'));
        $this->assertSame('16:00', $p->jam_pulang_normal);
        $this->assertSame('Kuliah', $p->keperluan_pulang);
        $this->assertSame(1, Presensi::syaratHadir(Presensi::query())->count());
        $this->get('/peserta/presensi')->assertSee('Pulang lebih awal')->assertSee($this->alasan()['keterangan_pulang']);
        $this->travel(1)->hours();
        $this->post('/peserta/presensi/check-out', $this->lokasi())->assertSessionHas('info');
        $this->assertSame('12:00', $p->fresh()->waktu_checkout->format('H:i'));
    }

    public function test_tepat_jam_pulang_tidak_memerlukan_alasan(): void
    {
        $this->masuk();
        $this->travelTo(today()->setTime(16, 0));
        $this->get('/peserta/presensi')->assertOk()->assertDontSee('Konfirmasi Check-out');
        $this->post('/peserta/presensi/check-out', $this->lokasi())->assertSessionHas('sukses');
        $this->assertNull(Presensi::firstOrFail()->keperluan_pulang);
    }

    public function test_satu_detik_sebelum_jam_pulang_masih_memerlukan_alasan(): void
    {
        $this->masuk();
        $this->travelTo(today()->setTime(15, 59, 59));
        $this->post('/peserta/presensi/check-out', $this->lokasi())->assertSessionHasErrors('keperluan_pulang');
    }

    public function test_alasan_susulan_menunggu_terbawa_setelah_verifikasi(): void
    {
        $this->post('/peserta/pengajuan-kehadiran', [
            'jenis' => 'DINAS_LUAR', 'alasan' => 'Instalasi jaringan di Fakultas Teknik',
            'foto' => UploadedFile::fake()->image('kegiatan.jpg'),
            'latitude' => -0.9047, 'longitude' => 100.4683, 'akurasi' => 20,
        ])->assertSessionHas('sukses');
        $this->post('/peserta/pengajuan-kehadiran', ['jenis' => 'SUSULAN'] + $this->lokasi())->assertSessionHas('sukses');
        $this->post('/peserta/presensi/check-out', $this->lokasi())->assertSessionHasErrors('keperluan_pulang');
        $this->post('/peserta/presensi/check-out', $this->lokasi() + $this->alasan())->assertSessionHas('sukses');
        $pengajuan = PengajuanKehadiran::firstOrFail();
        $this->assertSame('Kuliah', $pengajuan->keperluan_pulang);
        $this->actingAs($this->akun('mentor@dti.test'))->get('/mentor/verifikasi-kehadiran')
            ->assertOk()->assertSee($this->alasan()['keterangan_pulang']);
        $this->post('/mentor/verifikasi-kehadiran/'.$pengajuan->getKey().'/setujui')->assertSessionHas('sukses');
        $this->assertSame('Kuliah', Presensi::firstOrFail()->keperluan_pulang);
        $this->assertSame('16:00', Presensi::firstOrFail()->jam_pulang_normal);
    }

    public function test_alasan_terlihat_mentor_sendiri_dan_superadmin(): void
    {
        $this->masuk();
        $this->post('/peserta/presensi/check-out', $this->lokasi() + $this->alasan())->assertSessionHas('sukses');
        $mentor = $this->akun('mentor@dti.test');
        $this->actingAs($mentor)->get(route('mentor.bimbingan.index'))->assertOk()->assertSee($this->alasan()['keterangan_pulang']);
        $lain = $mentor->replicate();
        $lain->email = 'mentor-pulang-lain@test.local';
        $lain->save();
        Pegawai::create(['id_pengguna' => $lain->getKey(), 'id_seksi' => $mentor->pegawai->id_seksi, 'nip' => 'MENTOR-PULANG-LAIN']);
        $this->actingAs($lain->fresh())->get(route('mentor.bimbingan.index'))->assertOk()->assertDontSee($this->alasan()['keterangan_pulang']);
        $this->actingAs($this->akun('superadmin@dti.test'))->get('/superadmin/presensi')->assertOk()->assertSee($this->alasan()['keterangan_pulang']);
    }
}
