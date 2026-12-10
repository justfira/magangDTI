<?php

namespace Tests\Feature;

use App\Models\Pegawai;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\ProgramMagang;
use App\Support\Captcha;
use Database\Seeders\PeranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** CAPTCHA pada form login (UC-01) dan pendaftaran (UC-03). */
class CaptchaTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['captcha.aktif' => true]);
        $this->seed(PeranSeeder::class);
        $this->admin = Pengguna::create([
            'id_peran' => Peran::where('kode_peran', 'SUPERADMIN')->value('id_peran'),
            'nama_lengkap' => 'Admin', 'email' => 'admin@dti.test',
            'password_hash' => Hash::make('rahasia123'), 'status_akun' => 'Aktif',
        ]);
    }

    private function kode(string $form): string
    {
        return session("captcha.{$form}")['kode'];
    }

    private function login(array $tambahan)
    {
        return $this->post('/login', ['email' => 'admin@dti.test', 'password' => 'rahasia123'] + $tambahan);
    }

    private function program(): ProgramMagang
    {
        return ProgramMagang::create([
            'dibuat_oleh' => Pegawai::create(['id_pengguna' => $this->admin->id_pengguna])->id_pegawai,
            'nama_program' => 'Magang', 'tanggal_buka' => now()->subDay()->toDateString(),
            'tanggal_tutup' => now()->addDays(7)->toDateString(), 'status_publikasi' => 'Dipublikasikan',
        ]);
    }

    public function test_login_menampilkan_captcha_tanpa_membocorkan_kode(): void
    {
        $html = $this->get('/login')->assertOk()->assertSee('Kode CAPTCHA')->getContent();

        $this->assertMatchesRegularExpression('/^[A-Z3-7]{5}$/', $this->kode('login'));
        $this->assertStringNotContainsString($this->kode('login'), $html);
    }

    public function test_login_berhasil_dengan_kode_benar_huruf_kecil(): void
    {
        $this->get('/login');
        $this->login(['captcha' => strtolower($this->kode('login'))])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_login_ditolak_tanpa_kode_atau_kode_salah(): void
    {
        $this->get('/login');
        $this->login([])->assertSessionHasErrors(['captcha' => Captcha::PESAN_KOSONG]);

        $this->get('/login');
        $this->login(['captcha' => 'SALAH'])->assertSessionHasErrors(['captcha' => Captcha::PESAN_SALAH]);
        $this->assertGuest();
    }

    public function test_kode_hanya_sekali_pakai_dan_kedaluwarsa(): void
    {
        $this->get('/login');
        $kode = $this->kode('login');
        $this->login(['captcha' => $kode, 'password' => 'rahasia123', 'email' => 'x']);
        $this->post('/login', ['email' => 'admin@dti.test', 'password' => 'salah', 'captcha' => $kode]);
        $this->post('/logout');
        auth()->logout();
        $this->login(['captcha' => $kode])->assertSessionHasErrors('captcha');

        $this->get('/login');
        $kode = $this->kode('login');
        $this->travel(21)->minutes();
        $this->login(['captcha' => $kode])->assertSessionHasErrors('captcha');
        $this->assertGuest();
    }

    public function test_kode_form_lain_tidak_berlaku(): void
    {
        $this->get('/login');
        $this->get(route('captcha.baru', 'pendaftaran'));
        session()->put('captcha.login.kode', 'AAAAA');
        session()->put('captcha.pendaftaran.kode', 'CCCCC');
        $this->login(['captcha' => 'CCCCC'])->assertSessionHasErrors('captcha');
    }

    public function test_cek_awal_tidak_menghanguskan_kode_benar_dan_mengganti_kode_bila_salah(): void
    {
        $this->get('/login');
        $kode = $this->kode('login');
        $this->postJson(route('captcha.cek', 'login'), ['captcha' => $kode])->assertJson(['cocok' => true]);
        $this->assertSame($kode, $this->kode('login'));

        session()->put('captcha.login.kode', 'AAAAA');
        $this->postJson(route('captcha.cek', 'login'), ['captcha' => 'CCCCC'])->assertJson(['cocok' => false])->assertJsonStructure(['svg', 'pesan']);
        $this->assertFalse(Captcha::cocok('login', 'AAAAA'));
        $this->get('/captcha/lainnya')->assertNotFound();
    }

    public function test_pendaftaran_wajib_captcha(): void
    {
        $program = $this->program();
        $this->get(route('pendaftaran.create', $program))->assertOk()->assertSee('Kode CAPTCHA');

        $data = [
            'nama_lengkap' => 'Rani', 'email' => 'rani@test.com', 'password' => 'Rahasia#123', 'password_confirmation' => 'Rahasia#123',
            'no_hp' => '0812', 'nomor_induk_pendidikan' => '23', 'institusi_asal' => 'Unand', 'jurusan_prodi' => 'SI', 'dokumen' => ['x'],
        ];
        $this->post(route('pendaftaran.store', $program), $data + ['captcha' => 'SALAH'])->assertSessionHasErrors('captcha');
        $this->assertDatabaseMissing('pengguna', ['email' => 'rani@test.com']);

        $this->get(route('pendaftaran.create', $program));
        $this->post(route('pendaftaran.store', $program), $data + ['captcha' => $this->kode('pendaftaran')])
            ->assertRedirect(route('peserta.pendaftaran.index'));
        $this->assertDatabaseHas('pengguna', ['email' => 'rani@test.com']);
    }

    public function test_captcha_bisa_dimatikan_lewat_konfigurasi(): void
    {
        config(['captcha.aktif' => false]);
        $this->get('/login')->assertDontSee('Kode CAPTCHA');
        $this->login([])->assertRedirect(route('dashboard'));
    }
}
