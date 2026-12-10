<?php

namespace Tests\Feature;

use App\Models\CalonPeserta;
use App\Models\KeputusanPenerimaan;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\ProgramMagang;
use Database\Seeders\PeranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Kuota peserta per program magang (UC-02, UC-03). */
class KuotaProgramTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;
    private Pegawai $pegawai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranSeeder::class);
        $this->admin = Pengguna::create([
            'id_peran' => Peran::where('kode_peran', 'SUPERADMIN')->value('id_peran'),
            'nama_lengkap' => 'Admin', 'email' => 'admin@dti.test',
            'password_hash' => Hash::make('password'), 'status_akun' => 'Aktif',
        ]);
        $this->pegawai = Pegawai::create(['id_pengguna' => $this->admin->id_pengguna]);
    }

    private function data(array $timpa = []): array
    {
        return array_merge([
            'nama_program' => 'Magang Kuota',
            'tanggal_buka' => now()->subDay()->toDateString(),
            'tanggal_tutup' => now()->addDays(10)->toDateString(),
            'tanggal_mulai_magang' => now()->addDays(20)->toDateString(),
            'tanggal_selesai_magang' => now()->addDays(110)->toDateString(),
            'kuota' => 2,
            'status_publikasi' => 'Dipublikasikan',
        ], $timpa);
    }

    private function program(array $timpa = []): ProgramMagang
    {
        return ProgramMagang::create($this->data($timpa) + ['dibuat_oleh' => $this->pegawai->id_pegawai]);
    }

    private function putuskan(ProgramMagang $program, ?string $keputusan): void
    {
        static $no = 0;
        $no++;
        $pendaftar = Pengguna::create([
            'id_peran' => Peran::where('kode_peran', 'PESERTA')->value('id_peran'),
            'nama_lengkap' => "Calon {$no}", 'email' => "calon{$no}@test.com",
            'password_hash' => Hash::make('password'), 'status_akun' => 'Aktif',
        ]);
        $pengajuan = Pengajuan::create([
            'id_program' => $program->id_program, 'diajukan_oleh' => $pendaftar->id_pengguna,
            'kode_pengajuan' => 'DTI-K-'.$no, 'jalur' => 'DTI',
            'status_pengajuan' => 'Lengkap', 'tanggal_pengajuan' => now(),
        ]);
        $calon = CalonPeserta::create([
            'id_pengajuan' => $pengajuan->id_pengajuan, 'nama_lengkap' => "Calon {$no}",
            'nomor_induk_pendidikan' => (string) $no, 'institusi_asal' => 'Unand', 'jurusan_prodi' => 'SI',
        ]);
        KeputusanPenerimaan::create([
            'id_calon' => $calon->id_calon, 'id_kepala_seksi' => $this->pegawai->id_pegawai, 'rekomendasi' => 'Terima',
            'waktu_rekomendasi' => now(), 'keputusan' => $keputusan,
            'id_direktur' => $keputusan ? $this->pegawai->id_pegawai : null, 'waktu_keputusan' => $keputusan ? now() : null,
        ]);
    }

    public function test_kuota_wajib_angka_bulat_minimal_satu(): void
    {
        $this->actingAs($this->admin);
        foreach (['', '0', '-3', '2.5', 'banyak', '1001'] as $salah) {
            $this->post(route('superadmin.program-magang.store'), $this->data(['kuota' => $salah]))->assertSessionHasErrors('kuota');
        }
        $this->assertSame(0, ProgramMagang::count());

        $this->post(route('superadmin.program-magang.store'), $this->data(['kuota' => '7']))->assertSessionHasNoErrors();
        $this->assertSame(7, ProgramMagang::first()->kuota);
        $this->get(route('superadmin.program-magang.index'))->assertSee('0 / 7');
    }

    public function test_hanya_calon_diterima_pada_program_itu_yang_mengisi_kuota(): void
    {
        $program = $this->program();
        $lain = $this->program();
        $this->putuskan($program, 'Diterima');
        $this->putuskan($program, 'Ditolak');
        $this->putuskan($program, null);
        $this->putuskan($lain, 'Diterima');

        $this->assertSame(1, $program->sisaKuota());
        $this->assertFalse($program->kuotaPenuh());
        $this->get('/')->assertSee('2 peserta (sisa 1)');
        $this->get(route('pendaftaran.create', $program))->assertOk()->assertSee('2 orang (sisa 1)');
    }

    public function test_pendaftaran_tertutup_saat_kuota_penuh(): void
    {
        $program = $this->program(['kuota' => 1]);
        $this->putuskan($program, 'Diterima');

        $this->get('/')->assertSee('Kuota Penuh')->assertDontSee('Daftar Sekarang');
        foreach ([$this->get(route('pendaftaran.create', $program)), $this->post(route('pendaftaran.store', $program), [])] as $respons) {
            $respons->assertRedirect(route('informasi-program'))->assertSessionHas('gagal', 'Kuota program magang ini sudah penuh.');
        }
        $this->withSession(['gagal' => 'Kuota program magang ini sudah penuh.'])->get('/')->assertSee('Kuota program magang ini sudah penuh.');
    }

    public function test_kuota_tidak_boleh_di_bawah_jumlah_diterima_tetapi_boleh_ditambah(): void
    {
        $program = $this->program();
        $this->putuskan($program, 'Diterima');
        $this->putuskan($program, 'Diterima');
        $this->actingAs($this->admin);

        $this->put(route('superadmin.program-magang.update', $program), $this->data(['kuota' => 1]))->assertSessionHasErrors('kuota');
        $this->put(route('superadmin.program-magang.update', $program), $this->data(['kuota' => 5]))->assertSessionHasNoErrors();
        $this->assertSame(3, $program->fresh()->sisaKuota());
    }

    public function test_program_lama_tanpa_kuota_tidak_dibatasi(): void
    {
        $program = $this->program(['kuota' => null]);
        $this->putuskan($program, 'Diterima');

        $this->assertFalse($program->kuotaPenuh());
        $this->get(route('pendaftaran.create', $program))->assertOk()->assertDontSee('Kuota peserta');
        $this->actingAs($this->admin)->get(route('superadmin.program-magang.index'))->assertSee('Belum diatur');
    }
}
