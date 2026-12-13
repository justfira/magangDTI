<?php

namespace Tests\Feature\ModulD;

use App\Models\Notifikasi;
use App\Models\Pegawai;
use App\Models\PengajuanKehadiran;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Presensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PresensiSusulanTest extends TestCase
{
    use RefreshDatabase;

    private const LUAR = ['latitude' => -0.9047, 'longitude' => 100.4683, 'akurasi' => 20];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    private function akun(string $email): Pengguna
    {
        return Pengguna::where('email', $email)->firstOrFail();
    }

    private function kantor(): array
    {
        return ['latitude' => config('presensi.kantor.latitude'), 'longitude' => config('presensi.kantor.longitude'), 'akurasi' => 10];
    }

    private function lapor(array $ubah = [])
    {
        return $this->actingAs($this->akun('peserta@mail.test'))->post('/peserta/pengajuan-kehadiran', array_merge([
            'jenis' => 'DINAS_LUAR',
            'alasan' => 'Mendampingi tim DTI instalasi jaringan di Fakultas Teknik.',
            'foto' => UploadedFile::fake()->image('kegiatan.jpg', 1280, 960),
        ], self::LUAR, $ubah));
    }

    private function ajukan(array $ubah = [])
    {
        return $this->actingAs($this->akun('peserta@mail.test'))->post('/peserta/pengajuan-kehadiran', array_merge([
            'jenis' => 'SUSULAN',
            'keterangan' => 'Kembali ke kantor pukul 14.00.',
        ], $this->kantor(), $ubah));
    }

    private function laporDanAjukan(): PengajuanKehadiran
    {
        $this->lapor();
        $this->ajukan();

        return PengajuanKehadiran::firstOrFail();
    }

    public function test_susulan_disetujui_wajib_checkout_sebelum_dihitung_hadir(): void
    {
        $p = $this->laporDanAjukan();
        $this->actingAs($this->akun('mentor@dti.test'))
            ->post('/mentor/verifikasi-kehadiran/'.$p->getKey().'/setujui')->assertSessionHas('sukses');
        $this->assertSame(0, Presensi::syaratHadir(Presensi::query())->count());
        $this->actingAs($this->akun('peserta@mail.test'))->get('/peserta/presensi')
            ->assertOk()->assertSee('Anda wajib check-out');
        $this->post('/peserta/presensi/check-out', self::LUAR)->assertSessionHasErrors('presensi');
        $this->assertNull(Presensi::firstOrFail()->waktu_checkout);
        $this->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('sukses');
        $this->assertSame(1, Presensi::syaratHadir(Presensi::query())->count());
        $waktu = Presensi::firstOrFail()->waktu_checkout;
        $this->travel(2)->minutes();
        $this->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('info');
        $this->assertTrue($waktu->equalTo(Presensi::firstOrFail()->waktu_checkout));
    }

    public function test_checkout_sebelum_verifikasi_diteruskan_saat_disetujui(): void
    {
        $p = $this->laporDanAjukan();
        $this->get('/peserta/presensi')->assertOk()->assertSee('meskipun mentor belum memverifikasi');
        $this->post('/peserta/presensi/check-out', self::LUAR)->assertSessionHasErrors('presensi');
        $this->assertNull($p->fresh()->waktu_checkout);
        $this->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('sukses');
        $waktu = $p->fresh()->waktu_checkout;
        $this->assertNotNull($waktu);
        $this->assertSame(0, Presensi::count());
        $this->travel(1)->minutes();
        $this->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('info');
        $this->travel(1)->days();
        $this->actingAs($this->akun('mentor@dti.test'))
            ->post('/mentor/verifikasi-kehadiran/'.$p->getKey().'/setujui')->assertSessionHas('sukses');
        $presensi = Presensi::firstOrFail();
        $this->assertTrue($waktu->equalTo($presensi->waktu_checkout));
        $this->assertEquals($this->kantor()['latitude'], $presensi->lat_checkout);
        $this->assertSame(1, Presensi::syaratHadir(Presensi::query())->count());
    }

    public function test_checkout_susulan_ditolak_tidak_menghasilkan_kehadiran(): void
    {
        $p = $this->laporDanAjukan();
        $this->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHas('sukses');
        $this->actingAs($this->akun('mentor@dti.test'))->post('/mentor/verifikasi-kehadiran/'.$p->getKey().'/tolak',
            ['catatan_keputusan' => 'Bukti kegiatan tidak sesuai.'])->assertSessionHas('sukses');
        $this->assertSame(0, Presensi::count());
    }

    public function test_laporan_dinas_luar_belum_bisa_checkout(): void
    {
        $this->lapor();
        $this->post('/peserta/presensi/check-out', $this->kantor())->assertSessionHasErrors('presensi');
    }

    public function test_lapor_dinas_luar_menyimpan_foto_lokasi_dan_waktu(): void
    {
        $this->lapor()->assertRedirect('/peserta/pengajuan-kehadiran')->assertSessionHas('sukses');

        $p = PengajuanKehadiran::firstOrFail();
        $this->assertSame('Dinas Luar', $p->status);
        $this->assertSame('SUSULAN', $p->jenis);
        $this->assertTrue($p->tanggal_kegiatan->isToday());
        $this->assertEqualsWithDelta(-0.9047, (float) $p->lat_dinas, 0.0000001);
        $this->assertNotNull($p->waktu_lapor_dinas);
        $this->assertNull($p->latitude, 'lokasi kantor baru diisi saat tahap 2');
        Storage::disk('local')->assertExists($p->path_lampiran);
        $this->assertStringStartsWith('dinas-luar/', $p->path_lampiran);
        $this->assertTrue(Notifikasi::where('id_pengguna', $this->akun('mentor@dti.test')->id_pengguna)
            ->where('jenis', 'PENGAJUAN_KEHADIRAN')->where('pesan', 'like', '%melapor laporan dinas luar%')->exists());
    }

    public function test_foto_dan_kegiatan_wajib(): void
    {
        $this->lapor(['foto' => null])->assertSessionHasErrors('foto');
        $this->lapor(['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->assertSame(0, PengajuanKehadiran::count());
    }

    public function test_foto_harus_gambar(): void
    {
        $this->lapor(['foto' => UploadedFile::fake()->create('tugas.pdf', 100, 'application/pdf')])->assertSessionHasErrors('foto');
        $this->assertSame(0, PengajuanKehadiran::count());
    }

    public function test_lapor_tanpa_lokasi_atau_akurasi_buruk_ditolak(): void
    {
        $this->lapor(['latitude' => null, 'longitude' => null, 'akurasi' => null])->assertSessionHasErrors('pengajuan');
        $this->lapor(['akurasi' => 900])->assertSessionHasErrors('pengajuan');
        $this->assertSame(0, PengajuanKehadiran::count());
    }

    public function test_lapor_dari_kantor_dti_ditolak(): void
    {
        $this->lapor($this->kantor())->assertSessionHasErrors('pengajuan');
        $this->assertSame(0, PengajuanKehadiran::count());
    }

    public function test_lapor_ganda_dan_lapor_setelah_check_in_ditolak(): void
    {
        $this->lapor();
        $this->lapor()->assertSessionHasErrors('pengajuan');
        $this->assertSame(1, PengajuanKehadiran::count());

        PengajuanKehadiran::query()->delete();
        $this->actingAs($this->akun('peserta@mail.test'))->post('/peserta/presensi/check-in', $this->kantor());
        $this->lapor()->assertSessionHasErrors('pengajuan');
        $this->assertSame(0, PengajuanKehadiran::count());
    }

    public function test_check_in_biasa_diblokir_saat_dinas_luar(): void
    {
        $this->lapor();
        $this->actingAs($this->akun('peserta@mail.test'))->post('/peserta/presensi/check-in', $this->kantor())
            ->assertSessionHasErrors('presensi');
        $this->assertSame(0, Presensi::count());
        $this->get('/peserta/presensi')->assertOk()->assertSee('Presensi Susulan')->assertSee('melapor dinas luar');
    }

    public function test_susulan_tanpa_laporan_dinas_luar_ditolak(): void
    {
        $this->ajukan()->assertSessionHasErrors('pengajuan');
        $this->assertSame(0, PengajuanKehadiran::count());
    }

    public function test_susulan_harus_dari_kantor_dti(): void
    {
        $this->lapor();
        $this->ajukan(self::LUAR)->assertSessionHasErrors('pengajuan');
        $this->assertSame('Dinas Luar', PengajuanKehadiran::firstOrFail()->status);
    }

    public function test_susulan_setelah_kembali_mengubah_laporan_yang_sama(): void
    {
        $this->lapor();
        $this->ajukan()->assertRedirect('/peserta/pengajuan-kehadiran')->assertSessionHas('sukses');

        $this->assertSame(1, PengajuanKehadiran::count());
        $p = PengajuanKehadiran::firstOrFail();
        $this->assertSame('Menunggu Verifikasi', $p->status);
        $this->assertNotNull($p->latitude);
        $this->assertNotNull($p->lat_dinas, 'lokasi dinas tetap tersimpan');
        $this->assertSame('Kembali ke kantor pukul 14.00.', $p->keterangan);
        $this->assertTrue(Notifikasi::where('pesan', 'like', '%mengajukan presensi susulan%')->exists());

        $this->ajukan()->assertSessionHasErrors('pengajuan');
        $this->assertSame(1, PengajuanKehadiran::count());
    }

    public function test_laporan_kemarin_tidak_bisa_diajukan_hari_ini(): void
    {
        $this->lapor();
        PengajuanKehadiran::query()->update(['tanggal_kegiatan' => today()->subDay()->toDateString()]);

        $this->ajukan()->assertSessionHasErrors('pengajuan');
        $p = PengajuanKehadiran::firstOrFail();
        $this->assertSame('Dinas Luar', $p->status);
        $this->assertTrue($p->dinasLuarKedaluwarsa());
    }

    public function test_mentor_belum_bisa_memverifikasi_saat_peserta_masih_dinas_luar(): void
    {
        $this->lapor();
        $p = PengajuanKehadiran::firstOrFail();

        $this->actingAs($this->akun('mentor@dti.test'))->get('/mentor/verifikasi-kehadiran')
            ->assertOk()->assertSee('Peserta sedang dinas luar')->assertSee('Foto bukti dinas luar', false);
        $this->post("/mentor/verifikasi-kehadiran/{$p->id_pengajuan_kehadiran}/setujui")->assertSessionHasErrors('verifikasi');
        $this->assertSame('Dinas Luar', $p->fresh()->status);
        $this->assertSame(0, Presensi::count());
    }

    public function test_mentor_melihat_foto_bukti_mentor_lain_tidak(): void
    {
        $p = $this->laporDanAjukan();

        $this->actingAs($this->akun('mentor@dti.test'))->get("/mentor/verifikasi-kehadiran/{$p->id_pengajuan_kehadiran}/lampiran")->assertOk();
        $this->get('/mentor/verifikasi-kehadiran')->assertSee('Lokasi kegiatan')->assertSee('Kembali ke kantor');

        $mentorLain = $this->mentorLain();
        $this->actingAs($mentorLain)->get("/mentor/verifikasi-kehadiran/{$p->id_pengajuan_kehadiran}/lampiran")->assertForbidden();
    }

    public function test_mentor_menyetujui_menghasilkan_satu_presensi_susulan(): void
    {
        $p = $this->laporDanAjukan();

        $this->actingAs($this->akun('mentor@dti.test'))->post("/mentor/verifikasi-kehadiran/{$p->id_pengajuan_kehadiran}/setujui")
            ->assertSessionHas('sukses');

        $this->assertSame('Disetujui', $p->fresh()->status);
        $presensi = Presensi::firstOrFail();
        $this->assertSame('SUSULAN', $presensi->sumber);
        $this->assertSame($p->id_pengajuan_kehadiran, $presensi->id_pengajuan_kehadiran);

        $this->post("/mentor/verifikasi-kehadiran/{$p->id_pengajuan_kehadiran}/setujui")->assertSessionHasErrors('verifikasi');
        $this->assertSame(1, Presensi::count());
    }

    public function test_tolak_wajib_catatan_dan_tidak_membuat_presensi(): void
    {
        $p = $this->laporDanAjukan();
        $this->actingAs($this->akun('mentor@dti.test'));

        $this->post("/mentor/verifikasi-kehadiran/{$p->id_pengajuan_kehadiran}/tolak")->assertSessionHasErrors('catatan_keputusan');
        $this->post("/mentor/verifikasi-kehadiran/{$p->id_pengajuan_kehadiran}/tolak", ['catatan_keputusan' => 'Tidak ada penugasan luar kantor hari ini.'])
            ->assertSessionHas('sukses');

        $this->assertSame('Ditolak', $p->fresh()->status);
        $this->assertSame(0, Presensi::count());
    }

    public function test_mentor_lain_tidak_bisa_memverifikasi(): void
    {
        $p = $this->laporDanAjukan();
        $mentorLain = $this->mentorLain();

        $this->actingAs($mentorLain)->post("/mentor/verifikasi-kehadiran/{$p->id_pengajuan_kehadiran}/setujui")->assertForbidden();
        $this->actingAs($mentorLain)->get('/mentor/verifikasi-kehadiran')->assertOk()->assertDontSee('Dimas Pratama');
        $this->assertSame('Menunggu Verifikasi', $p->fresh()->status);
    }

    public function test_peserta_tidak_bisa_membuka_halaman_mentor(): void
    {
        $this->actingAs($this->akun('peserta@mail.test'))->get('/mentor/verifikasi-kehadiran')->assertForbidden();
    }

    public function test_halaman_form_menampilkan_langkah_sesuai_tahap(): void
    {
        $this->actingAs($this->akun('peserta@mail.test'))->get('/peserta/pengajuan-kehadiran/create?jenis=SUSULAN')
            ->assertOk()->assertSee('Buka Kamera')->assertDontSee('type="file"', false)
            ->assertSee('Kirim Laporan Dinas Luar')->assertDontSee('Ajukan Presensi Susulan</button>', false);
        $this->lapor();
        $this->get('/peserta/pengajuan-kehadiran/create?jenis=SUSULAN')
            ->assertOk()->assertSee('Ajukan Presensi Susulan')->assertSee('Laporan dinas luar hari ini');
    }

    private function mentorLain(): Pengguna
    {
        $mentorLain = Pengguna::create(['id_peran' => Peran::where('kode_peran', 'MENTOR')->value('id_peran'), 'nama_lengkap' => 'Mentor Lain',
            'email' => 'lain@dti.test', 'password_hash' => Hash::make('password'), 'status_akun' => 'Aktif']);
        Pegawai::create(['id_pengguna' => $mentorLain->id_pengguna, 'nip' => '999']);

        return $mentorLain;
    }
}
