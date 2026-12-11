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
use Carbon\Carbon;
use Database\Seeders\PeranSeeder;
use Database\Seeders\SeksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PerbaikanEvaluasiUiStatusTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $admin;
    private Pengguna $kasiUser;
    private Pegawai $kasi;
    private Pengguna $direkturUser;
    private Pegawai $direktur;
    private Pengguna $mentorUser;
    private Pegawai $mentor;
    private Seksi $seksi;
    private ProgramMagang $program;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PeranSeeder::class);
        $this->seed(SeksiSeeder::class);

        $peran = Peran::pluck('id_peran', 'kode_peran');
        $this->seksi = Seksi::first();

        $buatPegawai = function (string $email, string $nama, string $kode, string $nip, ?int $idSeksi = null) use ($peran): array {
            $u = Pengguna::create([
                'id_peran'      => $peran[$kode],
                'nama_lengkap'  => $nama,
                'email'         => $email,
                'password_hash' => Hash::make('password'),
                'status_akun'   => 'Aktif',
            ]);
            $p = Pegawai::create([
                'id_pengguna' => $u->id_pengguna,
                'id_seksi'    => $idSeksi,
                'nip'         => $nip,
                'jabatan'     => 'Pembimbing DTI',
            ]);

            return [$u, $p];
        };

        [$this->admin] = $buatPegawai('admin@dti.test', 'Superadmin DTI', 'SUPERADMIN', 'NIP-ADM');
        [$this->kasiUser, $this->kasi] = $buatPegawai('kasi@dti.test', 'KaSi DTI', 'KEPALA_SEKSI', 'NIP-KAS', $this->seksi->id_seksi);
        [$this->direkturUser, $this->direktur] = $buatPegawai('direktur@dti.test', 'Direktur DTI', 'DIREKTUR', 'NIP-DIR');
        [$this->mentorUser, $this->mentor] = $buatPegawai('mentor@dti.test', 'Dr. Budi Mentor', 'MENTOR', 'NIP-MNT', $this->seksi->id_seksi);

        $this->program = ProgramMagang::create([
            'dibuat_oleh'      => $this->admin->pegawai->id_pegawai,
            'nama_program'     => 'Program Magang DTI',
            'tanggal_buka'     => '2026-11-01',
            'tanggal_tutup'    => '2026-12-31',
            'status_publikasi' => 'Dipublikasikan',
        ]);
    }

    private function buatPesertaDenganPeriode(
        string $kode,
        string $mulai,
        string $selesai,
        string $statusDb = 'Belum Mulai',
        bool $sudahDitempatkan = true
    ): array {
        $user = Pengguna::create([
            'id_peran'      => Peran::where('kode_peran', 'PESERTA')->value('id_peran'),
            'nama_lengkap'  => 'Peserta '.$kode,
            'email'         => strtolower($kode).'@mail.test',
            'password_hash' => Hash::make('password'),
            'status_akun'   => 'Aktif',
        ]);

        $pengajuan = Pengajuan::create([
            'kode_pengajuan'    => $kode,
            'jalur'             => 'DTI',
            'id_program'        => $this->program->id_program,
            'diajukan_oleh'     => $user->id_pengguna,
            'status_pengajuan'  => 'Selesai Diputuskan',
            'tanggal_pengajuan' => now(),
        ]);

        $calon = CalonPeserta::create([
            'id_pengajuan'           => $pengajuan->id_pengajuan,
            'nama_lengkap'           => 'Peserta '.$kode,
            'email'                  => $user->email,
            'nomor_induk_pendidikan' => '23115200'.$user->id_pengguna,
            'institusi_asal'         => 'Universitas Andalas',
            'jurusan_prodi'          => 'Sistem Informasi',
        ]);

        $keputusan = KeputusanPenerimaan::create([
            'id_calon'        => $calon->id_calon,
            'id_kepala_seksi' => $this->kasi->id_pegawai,
            'rekomendasi'     => 'Terima',
            'id_direktur'     => $this->direktur->id_pegawai,
            'keputusan'       => 'Diterima',
            'waktu_keputusan' => now(),
        ]);

        $pm = PesertaMagang::create([
            'id_keputusan'       => $keputusan->id_keputusan,
            'id_pengguna'        => $user->id_pengguna,
            'id_seksi'           => $sudahDitempatkan ? $this->seksi->id_seksi : null,
            'id_mentor'          => $sudahDitempatkan ? $this->mentor->id_pegawai : null,
            'ditetapkan_oleh'    => $sudahDitempatkan ? $this->kasi->id_pegawai : null,
            'tanggal_penempatan' => $sudahDitempatkan ? '2026-12-04' : null,
            'tanggal_mulai'      => $mulai,
            'tanggal_selesai'    => $selesai,
            'status_magang'      => $statusDb,
        ]);

        return [$user, $pm];
    }

    public function test_status_otomatis_berdasarkan_tanggal_wib_pada_periode_berjalan(): void
    {
        // Simulasi waktu WIB: 07 Des 2026, periode 05 Des 2026 - 12 Des 2026
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'));

        try {
            [$userBerjalan, $pmBerjalan] = $this->buatPesertaDenganPeriode('DTI-JALAN', '2026-12-05', '2026-12-12', 'Belum Mulai');
            [, $pmBelum] = $this->buatPesertaDenganPeriode('DTI-BELUM', '2026-12-10', '2026-12-20', 'Belum Mulai');
            [, $pmSelesai] = $this->buatPesertaDenganPeriode('DTI-SELESAI', '2026-11-20', '2026-12-04', 'Belum Mulai');
            [, $pmHenti] = $this->buatPesertaDenganPeriode('DTI-HENTI', '2026-12-05', '2026-12-12', 'Dihentikan');

            $this->assertSame('Sedang Berlangsung', $pmBerjalan->statusBerdasarkanTanggal());
            $this->assertSame('Belum Dimulai', $pmBelum->statusBerdasarkanTanggal());
            $this->assertSame('Selesai', $pmSelesai->statusBerdasarkanTanggal());
            $this->assertSame('Dihentikan', $pmHenti->statusBerdasarkanTanggal());

            // Uji batas WIB dini hari (00:05 WIB pada 05 Des = 04 Des 17:05 UTC)
            $wibAwalMulai = Carbon::create(2026, 12, 5, 0, 5, 0, 'Asia/Jakarta');
            $this->assertSame('Sedang Berlangsung', $pmBerjalan->statusBerdasarkanTanggal($wibAwalMulai));

            // Uji batas tepat pada tanggal selesai (12 Des 2026 23:55 WIB -> masih Sedang Berlangsung)
            $wibAkhir = Carbon::create(2026, 12, 12, 23, 55, 0, 'Asia/Jakarta');
            $this->assertSame('Sedang Berlangsung', $pmBerjalan->statusBerdasarkanTanggal($wibAkhir));

            // Uji lewat tanggal selesai (13 Des 2026 00:05 WIB -> Selesai)
            $wibLewat = Carbon::create(2026, 12, 13, 0, 5, 0, 'Asia/Jakarta');
            $this->assertSame('Selesai', $pmBerjalan->statusBerdasarkanTanggal($wibLewat));

            // Verifikasi tampil di halaman Peserta Penempatan & Dashboard Peserta
            $this->actingAs($userBerjalan)
                ->get(route('peserta.penempatan'))
                ->assertOk()
                ->assertSee('Sedang Berlangsung')
                ->assertDontSee('Belum Mulai');

            $this->actingAs($userBerjalan)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Sedang Berlangsung');

            // Verifikasi command sinkronisasi status otomatis
            $this->artisan('magang:sinkron-status')->assertSuccessful();
            $this->assertSame('Aktif', $pmBerjalan->fresh()->status_magang);
            $this->assertSame('Belum Mulai', $pmBelum->fresh()->status_magang);
            $this->assertSame('Selesai', $pmSelesai->fresh()->status_magang);
            $this->assertSame('Dihentikan', $pmHenti->fresh()->status_magang);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_halaman_penempatan_kasi_bersih_tanpa_uc07_tanpa_tombol_duplikat_dan_simpan_mentor(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 0, 0, 'Asia/Jakarta'));

        try {
            [, $pm] = $this->buatPesertaDenganPeriode('DTI-PLACE', '2026-12-05', '2026-12-12', 'Belum Mulai', false);

            // Index KaSi: tidak ada "UC-07", tidak ada angka di samping judul, badge tab menunggu tetap ada, dan ada tombol Atur Penempatan
            $this->actingAs($this->kasiUser)
                ->get(route('kasi.penempatan.index'))
                ->assertOk()
                ->assertSee('<h1>Penempatan Peserta Magang</h1>', false)
                ->assertSee('badge-tab')
                ->assertSee('Atur Penempatan')
                ->assertDontSee('angka-pil')
                ->assertDontSee('UC-07')
                ->assertDontSee('Tempatkan peserta magang yang sudah diaktifkan');

            // Edit KaSi: tidak ada "UC-07", hanya satu tombol kembali, custom modal konfirmasi ada (tanpa confirm bawaan browser)
            $responseEdit = $this->actingAs($this->kasiUser)
                ->get(route('kasi.penempatan.edit', $pm))
                ->assertOk()
                ->assertSee('Atur Penempatan Peserta')
                ->assertSee('Mentor Pembimbing')
                ->assertSee('Dr. Budi Mentor')
                ->assertSee('Sedang Berlangsung')
                ->assertSee('id="modal-konfirmasi-penempatan"', false)
                ->assertSee('Konfirmasi Penempatan')
                ->assertSee('Ya, Simpan Penempatan')
                ->assertDontSee('confirm(msg)')
                ->assertDontSee('UC-07')
                ->assertDontSee('Pilih mentor pembimbing dari');

            $html = $responseEdit->getContent();
            $this->assertSame(1, substr_count($html, 'Kembali ke Daftar'));

            // Simpan penempatan mentor tetap berjalan normal dan tampilkan notifikasi sukses tunggal
            $this->actingAs($this->kasiUser)
                ->put(route('kasi.penempatan.update', $pm), ['id_mentor' => $this->mentor->id_pegawai])
                ->assertRedirect(route('kasi.penempatan.index', ['tab' => 'riwayat']))
                ->assertSessionHas('sukses');

            $this->assertSame($this->mentor->id_pegawai, $pm->fresh()->id_mentor);

            $riwayatHtml = $this->actingAs($this->kasiUser)
                ->get(route('kasi.penempatan.index', ['tab' => 'riwayat']))
                ->assertOk()
                ->assertSee('alert-sukses')
                ->getContent();
            $this->assertSame(1, substr_count($riwayatHtml, 'berhasil ditempatkan dengan mentor'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_detail_permohonan_menampilkan_email_narahubung_atau_strip_jika_kosong(): void
    {
        $adaEmail = Pengajuan::create([
            'kode_pengajuan'    => 'INS-2026-0091',
            'jalur'             => 'INSTITUSI',
            'dicatat_oleh'      => $this->admin->pegawai->id_pegawai,
            'nama_institusi'    => 'Politeknik Negeri Padang',
            'nomor_surat'       => '91/PNP/2026',
            'tanggal_surat'     => '2026-12-01',
            'kontak_institusi'  => 'Dr. Hendra · akademik@pnp.ac.id · 081234567890',
            'status_pengajuan'  => 'Diajukan',
            'tanggal_pengajuan' => now(),
        ]);
        $adaEmail->calonPeserta()->create([
            'nama_lengkap'           => 'Mahasiswa Satu',
            'nomor_induk_pendidikan' => '2101001',
            'jurusan_prodi'          => 'TI',
            'institusi_asal'         => 'Politeknik Negeri Padang',
        ]);

        $tanpaEmail = Pengajuan::create([
            'kode_pengajuan'    => 'INS-2026-0092',
            'jalur'             => 'INSTITUSI',
            'dicatat_oleh'      => $this->admin->pegawai->id_pegawai,
            'nama_institusi'    => 'SMK Negeri 2 Padang',
            'nomor_surat'       => '92/SMK2/2026',
            'tanggal_surat'     => '2026-12-01',
            'kontak_institusi'  => 'Ibu Sari · 081299887766',
            'status_pengajuan'  => 'Diajukan',
            'tanggal_pengajuan' => now(),
        ]);
        $tanpaEmail->calonPeserta()->create([
            'nama_lengkap'           => 'Siswa Satu',
            'nomor_induk_pendidikan' => '998877',
            'jurusan_prodi'          => 'RPL',
            'institusi_asal'         => 'SMK Negeri 2 Padang',
        ]);

        // Detail Permohonan Institusi (dengan email & tanpa email)
        $this->actingAs($this->admin)
            ->get(route('superadmin.permohonan.show', $adaEmail))
            ->assertOk()
            ->assertSee('Email narahubung')
            ->assertSee('akademik@pnp.ac.id')
            ->assertSee('Dr. Hendra');

        $this->actingAs($this->admin)
            ->get(route('superadmin.permohonan.show', $tanpaEmail))
            ->assertOk()
            ->assertSee('Email narahubung')
            ->assertSee('<dt>Email narahubung</dt><dd>-</dd>', false);

        // Detail Verifikasi Pengajuan juga menampilkan Email narahubung
        $this->actingAs($this->admin)
            ->get(route('superadmin.verifikasi.show', $adaEmail))
            ->assertOk()
            ->assertSee('Email narahubung')
            ->assertSee('akademik@pnp.ac.id');

        // Halaman status publik institusi juga menampilkan Email narahubung
        $this->post(route('publik.permohonan.masuk'), [
            'kode'  => 'INS-2026-0091',
            'email' => 'akademik@pnp.ac.id',
        ])->assertRedirect(route('publik.permohonan.status'));

        $this->get(route('publik.permohonan.status'))
            ->assertOk()
            ->assertSee('Email narahubung')
            ->assertSee('akademik@pnp.ac.id');
    }
}
