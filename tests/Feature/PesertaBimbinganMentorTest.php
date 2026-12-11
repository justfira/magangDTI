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
use App\Models\Seksi;
use Database\Seeders\PeranSeeder;
use Database\Seeders\SeksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PesertaBimbinganMentorTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $mentor1User;
    private Pegawai $mentor1;
    private Pengguna $mentor2User;
    private Pegawai $mentor2;
    private Pengguna $mentorKosongUser;
    private Pegawai $superadmin;
    private Pegawai $kasi;
    private Pegawai $direktur;
    private Seksi $seksi;
    private ProgramMagang $program;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PeranSeeder::class);
        $this->seed(SeksiSeeder::class);

        $peran = Peran::pluck('id_peran', 'kode_peran');
        $this->seksi = Seksi::first();

        $buatPegawai = function (string $email, string $nama, string $kode, string $nip) use ($peran): array {
            $user = Pengguna::create([
                'id_peran'      => $peran[$kode],
                'nama_lengkap'  => $nama,
                'email'         => $email,
                'password_hash' => Hash::make('password'),
                'status_akun'   => 'Aktif',
            ]);
            $pegawai = Pegawai::create([
                'id_pengguna' => $user->id_pengguna,
                'id_seksi'    => $this->seksi->id_seksi,
                'nip'         => $nip,
            ]);

            return [$user, $pegawai];
        };

        [, $this->superadmin] = $buatPegawai('admin@test.local', 'Admin Uji', 'SUPERADMIN', 'NIP-ADM');
        [$this->mentor1User, $this->mentor1] = $buatPegawai('mentor1@test.local', 'Mentor Satu', 'MENTOR', 'NIP-M1');
        [$this->mentor2User, $this->mentor2] = $buatPegawai('mentor2@test.local', 'Mentor Dua', 'MENTOR', 'NIP-M2');
        [$this->mentorKosongUser] = $buatPegawai('mentorkosong@test.local', 'Mentor Kosong', 'MENTOR', 'NIP-M3');
        [, $this->kasi] = $buatPegawai('kasi@test.local', 'Kasi Uji', 'KEPALA_SEKSI', 'NIP-K1');
        [, $this->direktur] = $buatPegawai('direktur@test.local', 'Direktur Uji', 'DIREKTUR', 'NIP-D1');

        $this->program = ProgramMagang::create([
            'dibuat_oleh'      => $this->superadmin->id_pegawai,
            'nama_program'     => 'Program Magang DTI Batch 1',
            'tanggal_buka'     => now()->subDays(10)->toDateString(),
            'tanggal_tutup'    => now()->addDays(10)->toDateString(),
            'status_publikasi' => 'Dipublikasikan',
        ]);
    }

    private function buatPeserta(
        string $kode,
        string $jalur,
        ?Pegawai $mentor,
        string $statusMagang,
        string $nama,
        string $nim,
        string $prodi
    ): PesertaMagang {
        $idPeranPeserta = Peran::where('kode_peran', 'PESERTA')->value('id_peran');
        $user = Pengguna::create([
            'id_peran'      => $idPeranPeserta,
            'nama_lengkap'  => $nama,
            'email'         => strtolower($kode).'@mail.test',
            'password_hash' => Hash::make('password'),
            'status_akun'   => 'Aktif',
        ]);

        $pengajuan = Pengajuan::create([
            'kode_pengajuan'    => $kode,
            'jalur'             => $jalur,
            'id_program'        => $jalur === 'DTI' ? $this->program->id_program : null,
            'diajukan_oleh'     => $jalur === 'DTI' ? $user->id_pengguna : null,
            'dicatat_oleh'      => $jalur === 'INSTITUSI' ? $this->superadmin->id_pegawai : null,
            'nama_institusi'    => $jalur === 'INSTITUSI' ? 'Politeknik Negeri Padang' : null,
            'nomor_surat'       => $jalur === 'INSTITUSI' ? 'SURAT-'.$kode : null,
            'status_pengajuan'  => 'Selesai Diputuskan',
            'tanggal_pengajuan' => now()->subDays(5),
        ]);

        $calon = CalonPeserta::create([
            'id_pengajuan'           => $pengajuan->id_pengajuan,
            'nama_lengkap'           => $nama,
            'email'                  => $user->email,
            'no_hp'                  => '081234567890',
            'nomor_induk_pendidikan' => $nim,
            'institusi_asal'         => $jalur === 'DTI' ? 'Universitas Andalas' : 'Politeknik Negeri Padang',
            'jurusan_prodi'          => $prodi,
        ]);

        $keputusan = KeputusanPenerimaan::create([
            'id_calon'        => $calon->id_calon,
            'id_kepala_seksi' => $this->kasi->id_pegawai,
            'rekomendasi'     => 'Terima',
            'id_direktur'     => $this->direktur->id_pegawai,
            'keputusan'       => 'Diterima',
            'waktu_keputusan' => now()->subDays(3),
        ]);

        return PesertaMagang::create([
            'id_keputusan'       => $keputusan->id_keputusan,
            'id_pengguna'        => $user->id_pengguna,
            'id_seksi'           => $mentor ? $this->seksi->id_seksi : null,
            'id_mentor'          => $mentor?->id_pegawai,
            'ditetapkan_oleh'    => $mentor ? $this->kasi->id_pegawai : null,
            'tanggal_penempatan' => $mentor ? now()->subDays(2)->toDateString() : null,
            'tanggal_mulai'      => now()->subDay()->toDateString(),
            'tanggal_selesai'    => now()->addMonths(2)->toDateString(),
            'status_magang'      => $statusMagang,
        ]);
    }

    public function test_mentor_melihat_peserta_bimbingan_miliknya_saja(): void
    {
        $pesertaDti = $this->buatPeserta(
            'DTI-001',
            'DTI',
            $this->mentor1,
            'Aktif',
            'Andi Pratama',
            '2111521001',
            'Sistem Informasi'
        );
        $this->buatPeserta(
            'INST-001',
            'INSTITUSI',
            $this->mentor1,
            'Belum Mulai',
            'Rina Putri',
            '2201092002',
            'Manajemen Informatika'
        );
        // Peserta mentor lain & peserta belum ditempatkan tidak boleh muncul
        $this->buatPeserta(
            'DTI-002',
            'DTI',
            $this->mentor2,
            'Aktif',
            'Budi Mentor Lain',
            '2111529999',
            'Teknik Komputer'
        );
        $this->buatPeserta(
            'DTI-003',
            'DTI',
            null,
            'Belum Mulai',
            'Citra Belum Ditempatkan',
            '2111528888',
            'Informatika'
        );

        $pesertaDti->tugas()->create([
            'judul'          => 'Analisis Modul B',
            'deskripsi'      => 'Deskripsi tugas',
            'tenggat'        => now()->addDays(5)->toDateString(),
            'jumlah_progres' => 1,
            'judul_progres'  => ['Tahap 1'],
            'status'         => 'Selesai',
        ]);

        $response = $this->actingAs($this->mentor1User)->get(route('mentor.bimbingan.index'));

        $response->assertOk()
            ->assertSee('<h1>Peserta Bimbingan</h1>', false)
            ->assertDontSee('peserta bimbingan">', false)
            ->assertDontSee('Daftar peserta magang yang ditempatkan di bawah bimbingan Anda di Direktorat Teknologi Informasi.')
            ->assertSee('Total peserta bimbingan')
            ->assertSee('Sedang aktif magang')
            ->assertSee('Belum mulai')
            ->assertSee('Magang selesai')
            ->assertSee('Andi Pratama')
            ->assertSee('2111521001')
            ->assertSee('Universitas Andalas')
            ->assertSee('Sistem Informasi')
            ->assertSee('Rina Putri')
            ->assertSee('Politeknik Negeri Padang')
            ->assertSee('Manajemen Informatika')
            ->assertSee($this->seksi->nama_seksi)
            ->assertSee('1/1 tugas selesai')
            ->assertDontSee('Budi Mentor Lain')
            ->assertDontSee('Citra Belum Ditempatkan');
    }

    public function test_mentor_belum_memiliki_peserta_bimbingan_menampilkan_empty_state(): void
    {
        // Buat data peserta untuk mentor1 agar memastikan tidak bocor ke mentorKosong
        $this->buatPeserta(
            'DTI-010',
            'DTI',
            $this->mentor1,
            'Aktif',
            'Peserta Milik Mentor Satu',
            '2111521010',
            'Sistem Informasi'
        );

        $response = $this->actingAs($this->mentorKosongUser)->get(route('mentor.bimbingan.index'));

        $response->assertOk()
            ->assertSee('Belum Ada Peserta Bimbingan')
            ->assertSee('Saat ini belum ada peserta magang yang ditugaskan kepada Anda.')
            ->assertDontSee('Peserta Milik Mentor Satu');
    }

    public function test_filter_dan_pencarian_peserta_bimbingan_bekerja(): void
    {
        $this->buatPeserta('DTI-101', 'DTI', $this->mentor1, 'Aktif', 'Zaki Alfarizi', '2111521011', 'Informatika');
        $this->buatPeserta('INST-102', 'INSTITUSI', $this->mentor1, 'Belum Mulai', 'Dina Permata', '2201092022', 'Teknik Komputer');

        $this->actingAs($this->mentor1User)
            ->get(route('mentor.bimbingan.index', ['cari' => 'Zaki']))
            ->assertOk()
            ->assertSee('Zaki Alfarizi')
            ->assertDontSee('Dina Permata');

        $this->actingAs($this->mentor1User)
            ->get(route('mentor.bimbingan.index', ['status' => 'Belum Mulai']))
            ->assertOk()
            ->assertSee('Dina Permata')
            ->assertDontSee('Zaki Alfarizi');
    }

    public function test_peran_selain_mentor_ditolak_403_dan_mentor_tanpa_pegawai_dialihkan_aman(): void
    {
        $idPeranPeserta = Peran::where('kode_peran', 'PESERTA')->value('id_peran');
        $pesertaUser = Pengguna::create([
            'id_peran'      => $idPeranPeserta,
            'nama_lengkap'  => 'Akun Peserta',
            'email'         => 'peserta@test.local',
            'password_hash' => Hash::make('password'),
            'status_akun'   => 'Aktif',
        ]);

        $this->actingAs($pesertaUser)
            ->get(route('mentor.bimbingan.index'))
            ->assertForbidden();

        // Akun berperan MENTOR tanpa baris pegawai tidak boleh membocorkan data id_mentor IS NULL
        $idPeranMentor = Peran::where('kode_peran', 'MENTOR')->value('id_peran');
        $mentorTanpaPegawai = Pengguna::create([
            'id_peran'      => $idPeranMentor,
            'nama_lengkap'  => 'Mentor Tanpa Pegawai',
            'email'         => 'notpegawai@test.local',
            'password_hash' => Hash::make('password'),
            'status_akun'   => 'Aktif',
        ]);
        $this->buatPeserta('DTI-NULL', 'DTI', null, 'Belum Mulai', 'Belum Ada Mentor', '2111527777', 'Informatika');

        $this->actingAs($mentorTanpaPegawai)
            ->get(route('mentor.bimbingan.index'))
            ->assertRedirect(route('dashboard'))
            ->assertDontSee('Belum Ada Mentor');
    }
}
