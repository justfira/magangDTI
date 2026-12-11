<?php

namespace Tests\Feature\ModulD;

use App\Models\Pengguna;
use App\Models\Presensi;
use App\Services\GeofenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** UC-08 E1/E2 — validasi lokasi presensi */
class GeolokasiPresensiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['presensi.kantor' => ['nama' => 'Kantor DTI', 'latitude' => -0.9147, 'longitude' => 100.4583,
            'radius_meter' => 100, 'batas_akurasi_meter' => 100]]);
        $this->actingAs(Pengguna::where('email', 'peserta@mail.test')->firstOrFail());
    }

    public function test_tanpa_lokasi_ditolak(): void
    {
        $this->post('/peserta/presensi/check-in')->assertSessionHasErrors('presensi');
        $this->assertSame(0, Presensi::count());
    }

    public function test_di_luar_radius_ditolak(): void
    {
        // ± 1,1 km ke utara dari kantor
        $this->post('/peserta/presensi/check-in', ['latitude' => -0.9047, 'longitude' => 100.4583, 'akurasi' => 10])
            ->assertSessionHasErrors('presensi');
        $this->assertSame(0, Presensi::count());
    }

    public function test_akurasi_terlalu_rendah_ditolak(): void
    {
        $this->post('/peserta/presensi/check-in', ['latitude' => -0.9147, 'longitude' => 100.4583, 'akurasi' => 300])
            ->assertSessionHasErrors('presensi');
        $this->assertSame(0, Presensi::count());
    }

    public function test_di_dalam_radius_diterima_dan_koordinat_tersimpan(): void
    {
        $this->post('/peserta/presensi/check-in', ['latitude' => -0.9150, 'longitude' => 100.4585, 'akurasi' => 12])
            ->assertSessionHas('sukses');
        $p = Presensi::firstOrFail();
        $this->assertEquals(-0.915, (float) $p->lat_checkin);
        $this->assertEquals(12, (float) $p->akurasi_checkin);
    }

    public function test_rumus_jarak_haversine(): void
    {
        $jarak = app(GeofenceService::class)->jarakMeter(-0.9147, 100.4583, -0.9047, 100.4583);
        $this->assertEqualsWithDelta(1112, $jarak, 5);   // 0,01 derajat lintang ≈ 1,11 km
    }

    public function test_lokasi_tambahan_dari_env_bisa_untuk_presensi(): void
    {
        $lokasiUji = ['latitude' => -0.8715, 'longitude' => 100.3699, 'akurasi' => 15];   // ± 10,9 km dari kantor

        $this->post('/peserta/presensi/check-in', $lokasiUji)->assertSessionHasErrors('presensi');

        config(['presensi.lokasi_tambahan' => 'Lokasi Uji|-0.8715036|100.3699377|100; salah tulis|abc']);
        $this->assertCount(2, app(GeofenceService::class)->lokasiPresensi());              // baris salah tulis diabaikan
        $this->get('/peserta/presensi')->assertSee('lingkaran berdiameter 200 m (radius 100 m dari titik lokasi)')
            ->assertSee('Akurasi GPS maksimal 100 m.')->assertDontSee('Lokasi Uji');
        $this->post('/peserta/presensi/check-in', $lokasiUji)->assertSessionHas('sukses');
        $this->assertSame(1, Presensi::count());
    }

    public function test_lapor_dinas_luar_dari_lokasi_tambahan_ditolak(): void
    {
        config(['presensi.lokasi_tambahan' => 'Gedung DTI 2|-0.8715036|100.3699377']);
        \Illuminate\Support\Facades\Storage::fake('local');

        $this->post('/peserta/pengajuan-kehadiran', ['jenis' => 'DINAS_LUAR', 'alasan' => 'Instalasi jaringan di gedung 2',
            'foto' => \Illuminate\Http\UploadedFile::fake()->image('f.jpg'), 'latitude' => -0.8716, 'longitude' => 100.3700, 'akurasi' => 15])
            ->assertSessionHasErrors(['pengajuan' => 'Anda sedang berada di lokasi presensi (Gedung DTI 2). Lakukan check-in biasa di menu Presensi.']);
    }

    public function test_titik_lain_area_kantor_dti(): void
    {
        // titik bawaan: Gedung DTI (utama), Parkiran DTI, Perpustakaan Unand — masing-masing radius 100 m
        config(['presensi.kantor' => array_merge(config('presensi.kantor'), ['latitude' => -0.9134875, 'longitude' => 100.4603281,
            'titik_lain' => 'Parkiran DTI|-0.9136875|100.4605156|100;Perpustakaan Unand|-0.9133625|100.4604219|100'])]);
        $geofence = app(GeofenceService::class);

        $this->assertSame(['Kantor DTI', 'Parkiran DTI', 'Perpustakaan Unand'], array_column($geofence->lokasiPresensi(), 'nama'));
        $this->assertTrue($geofence->periksa(-0.9145, 100.4605, 10)['valid']);    // ± 90 m ke selatan parkiran, ± 114 m dari gedung DTI
        $this->assertFalse($geofence->periksa(-0.9147, 100.4583, 10)['valid']);   // titik lama yang meleset ± 265 m
        $this->assertSame('Parkiran DTI', $geofence->terdekat(-0.9145, 100.4605)['lokasi']['nama']);
    }
}
