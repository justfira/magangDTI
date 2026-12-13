<?php

namespace Tests\Feature\ModulD;

use App\Models\KoreksiPresensi;
use App\Models\PengajuanKehadiran;
use App\Models\Pengguna;
use App\Models\Presensi;
use App\Models\PesertaMagang;
use App\Services\KehadiranService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AturanKehadiranTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function akun(string $email): Pengguna
    {
        return Pengguna::where('email', $email)->firstOrFail();
    }

    private function kantor(): array
    {
        return ['latitude' => config('presensi.kantor.latitude'), 'longitude' => config('presensi.kantor.longitude'), 'akurasi' => 10];
    }

    private function peserta(): PesertaMagang
    {
        return PesertaMagang::firstOrFail();
    }

    private function rekapHariIni(): object
    {
        return app(KehadiranService::class)->rekapBulanan(today()->year, today()->month)->first();
    }

    private function aturanKantor(): void
    {
        config(['presensi.hari_kerja' => [1, 2, 3, 4, 5], 'presensi.jam_mulai' => '06:00', 'presensi.jam_selesai' => '18:00']);
    }

    public function test_presensi_bisa_setiap_hari_termasuk_sabtu_dan_minggu(): void
    {
        $this->aturanKantor();
        $senin = today()->next(Carbon::MONDAY);
        $this->actingAs($this->akun('peserta@mail.test'));

        for ($hari = 0; $hari < 7; $hari++) {
            $tanggal = $senin->copy()->addDays($hari);
            Carbon::setTestNow($tanggal->copy()->setTime(9, 0));
            $this->get('/peserta/presensi')->assertOk()->assertSee('Check-in<small>', false)
                ->assertDontSee('bukan hari kerja');
            $this->post('/peserta/presensi/check-in', $this->kantor())->assertSessionHas('sukses');

            Carbon::setTestNow($tanggal->copy()->setTime(16, 0));
            $this->get('/peserta/presensi')->assertOk()->assertSee('Check-out<small>', false);
            $this->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('sukses');
            $this->assertNotNull(Presensi::whereDate('tanggal', $tanggal)->firstOrFail()->waktu_checkout);
        }

        $this->assertSame(7, Presensi::count());
    }

    public function test_hari_minggu_izin_dan_dinas_luar_bisa_diajukan(): void
    {
        $this->aturanKantor();
        $minggu = today()->next(Carbon::SUNDAY);
        Carbon::setTestNow($minggu->copy()->setTime(9, 0));
        $this->actingAs($this->akun('peserta@mail.test'));

        $this->post('/peserta/pengajuan-kehadiran', ['jenis' => 'DINAS_LUAR', 'alasan' => 'Instalasi jaringan di FT',
            'foto' => UploadedFile::fake()->image('f.jpg'), 'latitude' => -0.9047, 'longitude' => 100.4683, 'akurasi' => 20])
            ->assertSessionHas('sukses');
        $this->assertSame(1, PengajuanKehadiran::count());

        Carbon::setTestNow($minggu->copy()->subDays(2)->setTime(9, 0));
        $this->post('/peserta/pengajuan-kehadiran', ['jenis' => 'IZIN', 'tanggal_kegiatan' => $minggu->copy()->addWeek()->toDateString(), 'alasan' => 'Acara keluarga'])
            ->assertSessionHas('sukses');
        $this->assertSame(2, PengajuanKehadiran::count());
    }

    public function test_check_in_di_luar_jam_ditolak_tetapi_check_out_malam_boleh(): void
    {
        $this->aturanKantor();
        $senin = today()->next(Carbon::MONDAY);
        Carbon::setTestNow($senin->copy()->setTime(5, 30));
        $this->actingAs($this->akun('peserta@mail.test'));

        $this->post('/peserta/presensi/check-in', $this->kantor())->assertSessionHasErrors('presensi');
        $this->get('/peserta/presensi')->assertSee('06:00–18:00')->assertDontSee('Check-in<small>', false);
        $this->assertSame(0, Presensi::count());

        Carbon::setTestNow($senin->copy()->setTime(8, 0));
        $this->post('/peserta/presensi/check-in', $this->kantor())->assertSessionHas('sukses');
        Carbon::setTestNow($senin->copy()->setTime(19, 30));
        $this->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('sukses');
        $this->assertNotNull(Presensi::firstOrFail()->waktu_checkout);
    }

    public function test_check_in_ditutup_saat_susulan_menunggu_verifikasi(): void
    {
        $this->actingAs($this->akun('peserta@mail.test'))->post('/peserta/pengajuan-kehadiran', ['jenis' => 'DINAS_LUAR',
            'alasan' => 'Instalasi jaringan di FT', 'foto' => UploadedFile::fake()->image('f.jpg'), 'latitude' => -0.9047, 'longitude' => 100.4683, 'akurasi' => 20]);
        $this->post('/peserta/pengajuan-kehadiran', ['jenis' => 'SUSULAN'] + $this->kantor());
        $this->assertSame('Menunggu Verifikasi', PengajuanKehadiran::value('status'));

        $this->get('/peserta/presensi')->assertOk()->assertSee('menunggu verifikasi mentor')->assertDontSee('Check-in<small>', false);
        $this->post('/peserta/presensi/check-in', $this->kantor())->assertSessionHasErrors('presensi');
        $this->assertSame(0, Presensi::count());

        $id = PengajuanKehadiran::value('id_pengajuan_kehadiran');
        $this->actingAs($this->akun('mentor@dti.test'))->post("/mentor/verifikasi-kehadiran/{$id}/setujui")->assertSessionHas('sukses');
        $this->assertSame(0, (int) $this->rekapHariIni()->hadir);
        $this->actingAs($this->akun('peserta@mail.test'))->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('sukses');
        $this->assertSame(1, (int) $this->rekapHariIni()->hadir);
    }

    public function test_tab_dinas_luar_mentor_tidak_menghitung_laporan_lama(): void
    {
        PengajuanKehadiran::create(['id_peserta_magang' => $this->peserta()->id_peserta_magang, 'jenis' => 'SUSULAN',
            'tanggal_kegiatan' => today()->subDay()->toDateString(), 'alasan' => 'Dinas luar kemarin, lupa mengajukan', 'path_lampiran' => 'x.jpg',
            'lat_dinas' => -0.9, 'long_dinas' => 100.4, 'akurasi_dinas' => 10, 'waktu_lapor_dinas' => now()->subDay(),
            'waktu_pengajuan' => now()->subDay(), 'status' => 'Dinas Luar']);

        $this->actingAs($this->akun('mentor@dti.test'))->get('/mentor/verifikasi-kehadiran')
            ->assertSee('Semua (1)')->assertSee('Dinas Luar (0)')->assertSee('Tidak diajukan');
        $this->get('/mentor/verifikasi-kehadiran?status=Dinas%20Luar')->assertDontSee('lupa mengajukan');
    }

    public function test_izin_tanggal_yang_sudah_lewat_ditolak(): void
    {
        $this->actingAs($this->akun('peserta@mail.test'))->post('/peserta/pengajuan-kehadiran', ['jenis' => 'IZIN',
            'tanggal_kegiatan' => today()->subDay()->toDateString(), 'alasan' => 'Sakit kemarin'])
            ->assertSessionHasErrors(['tanggal_kegiatan' => 'Izin tidak dapat diajukan untuk tanggal yang sudah lewat.']);
        $this->assertSame(0, PengajuanKehadiran::count());
    }

    private function koreksi(Presensi $p, string $masuk, ?string $pulang)
    {
        return $this->actingAs($this->akun('superadmin@dti.test'))->post("/superadmin/presensi/{$p->id_presensi}/koreksi", [
            'jam_checkin' => $masuk, 'jam_checkout' => $pulang, 'alasan' => 'Penyesuaian jam sesuai konfirmasi mentor.',
            'bukti' => UploadedFile::fake()->image('bukti.png'),
        ]);
    }

    private function presensiHariIni(array $data = []): Presensi
    {
        return Presensi::create(array_merge(['id_peserta_magang' => $this->peserta()->id_peserta_magang, 'tanggal' => today()->toDateString(),
            'sumber' => 'REGULER', 'waktu_checkin' => today()->setTime(8, 0)], $data));
    }

    public function test_koreksi_tanpa_perubahan_jam_ditolak(): void
    {
        $p = $this->presensiHariIni(['waktu_checkout' => today()->setTime(16, 0)]);

        $this->koreksi($p, '08:00', '16:00')->assertSessionHasErrors('jam_checkin');
        $this->assertSame('REGULER', $p->fresh()->sumber);
        $this->assertSame(0, KoreksiPresensi::count());
    }

    public function test_koreksi_tanpa_check_out_tidak_dihitung_hadir_dan_peserta_masih_bisa_check_out(): void
    {
        $p = $this->presensiHariIni();
        $this->koreksi($p, '07:45', null)->assertSessionHas('sukses');

        $r = $this->rekapHariIni();
        $this->assertSame([0, 1], [(int) $r->hadir, (int) $r->belum_checkout]);

        $this->actingAs($this->akun('peserta@mail.test'))->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('sukses');
        $r = $this->rekapHariIni();
        $this->assertSame([1, 0], [(int) $r->hadir, (int) $r->belum_checkout]);
    }

    public function test_koreksi_presensi_susulan_tetap_terhitung_dari_susulan(): void
    {
        $pengajuan = PengajuanKehadiran::create(['id_peserta_magang' => $this->peserta()->id_peserta_magang, 'jenis' => 'SUSULAN',
            'tanggal_kegiatan' => today()->toDateString(), 'alasan' => 'Dinas luar', 'status' => 'Disetujui', 'waktu_pengajuan' => now(),
            'latitude' => -0.9147, 'longitude' => 100.4583, 'akurasi_meter' => 10]);
        $p = $this->presensiHariIni(['sumber' => 'SUSULAN', 'id_pengajuan_kehadiran' => $pengajuan->id_pengajuan_kehadiran,
            'waktu_checkin' => today()->setTime(14, 0)]);

        $this->koreksi($p, '13:30', null)->assertSessionHas('sukses');

        $r = $this->rekapHariIni();
        $this->assertSame('KOREKSI', $p->fresh()->sumber);
        $this->assertSame([0, 0, 1], [(int) $r->hadir, (int) $r->hadir_susulan, (int) $r->belum_checkout]);
        $this->koreksi($p->fresh(), '13:30', '16:00')->assertSessionHas('sukses');
        $r = $this->rekapHariIni();
        $this->assertSame([1, 1, 0], [(int) $r->hadir, (int) $r->hadir_susulan, (int) $r->belum_checkout]);
    }
}
