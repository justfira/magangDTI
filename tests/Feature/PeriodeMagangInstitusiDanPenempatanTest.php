<?php

namespace Tests\Feature;

use App\Models\CalonPeserta;
use App\Models\KeputusanPenerimaan;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\PesertaMagang;
use App\Models\Seksi;
use Carbon\Carbon;
use Database\Seeders\PeranSeeder;
use Database\Seeders\SeksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PeriodeMagangInstitusiDanPenempatanTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $superadmin;
    private Pengguna $kasiUser;
    private Pengguna $direkturUser;
    private Pegawai $adminPegawai;
    private Pegawai $kasi;
    private Pegawai $direktur;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([PeranSeeder::class, SeksiSeeder::class]);
        $seksi = Seksi::firstOrFail();

        $this->superadmin = Pengguna::create([
            'id_peran' => Peran::where('kode_peran', 'SUPERADMIN')->value('id_peran'),
            'nama_lengkap' => 'Admin DTI',
            'email' => 'admin.periode@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $this->adminPegawai = Pegawai::create([
            'id_pengguna' => $this->superadmin->id_pengguna,
            'nip' => '199001012020011061',
            'jabatan' => 'Superadmin',
        ]);

        $this->kasiUser = Pengguna::create([
            'id_peran' => Peran::where('kode_peran', 'KEPALA_SEKSI')->value('id_peran'),
            'nama_lengkap' => 'Kepala Seksi Periode',
            'email' => 'kasi.periode@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $this->kasi = Pegawai::create([
            'id_pengguna' => $this->kasiUser->id_pengguna,
            'id_seksi' => $seksi->id_seksi,
            'nip' => '198501012010011062',
            'jabatan' => 'Kepala Seksi',
        ]);

        $this->direkturUser = Pengguna::create([
            'id_peran' => Peran::where('kode_peran', 'DIREKTUR')->value('id_peran'),
            'nama_lengkap' => 'Direktur Periode',
            'email' => 'direktur.periode@dti.unand.ac.id',
            'password_hash' => Hash::make('Rahasia123!'),
            'status_akun' => 'Aktif',
        ]);
        $this->direktur = Pegawai::create([
            'id_pengguna' => $this->direkturUser->id_pengguna,
            'nip' => '197501012000011063',
            'jabatan' => 'Direktur',
        ]);
    }

    private function payloadInstitusi(array $timpa = [], bool $publik = true): array
    {
        $data = array_merge([
            'nama_institusi' => 'Universitas Negeri Padang',
            'nomor_surat' => '777/UNP/KM/2026',
            'tanggal_surat' => '2026-12-10',
            'tanggal_mulai_magang' => '2026-12-20',
            'tanggal_selesai_magang' => '2027-01-20',
            'kontak_nama' => 'Dr. Sari',
            'kontak_email' => 'sari@unp.ac.id',
            'kontak_telepon' => '081234567890',
            'peserta' => [
                [
                    'nama_lengkap' => 'Zahra Amelia',
                    'nomor_induk_pendidikan' => '2311527001',
                    'jurusan_prodi' => 'Pendidikan Teknik Informatika',
                    'email' => 'zahra.amelia@student.unp.ac.id',
                    'no_hp' => '081299990001',
                ],
            ],
            'surat' => UploadedFile::fake()->create('surat.pdf', 200, 'application/pdf'),
        ], $timpa);

        if ($publik) {
            $data['pernyataan'] = '1';
        }

        return $data;
    }

    public function test_validasi_minimal_7_hari_dan_selesai_periode_pada_form_publik_dan_superadmin(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 10, 0, 0, 'Asia/Jakarta'));

        try {
            // Form publik & Superadmin harus menyetel min="2026-12-20" secara dinamis
            $this->get(route('publik.permohonan.create'))
                ->assertOk()
                ->assertSee('name="tanggal_mulai_magang"', false)
                ->assertSee('name="tanggal_selesai_magang"', false)
                ->assertSee('min="2026-12-20"', false);

            $this->actingAs($this->superadmin)
                ->get(route('superadmin.permohonan.create'))
                ->assertOk()
                ->assertSee('name="tanggal_mulai_magang"', false)
                ->assertSee('name="tanggal_selesai_magang"', false)
                ->assertSee('min="2026-12-20"', false);

            // Kosong => ditolak
            $this->from(route('publik.permohonan.create'))
                ->post(route('publik.permohonan.store'), $this->payloadInstitusi([
                    'tanggal_mulai_magang' => '',
                    'tanggal_selesai_magang' => '',
                ]))
                ->assertSessionHasErrors(['tanggal_mulai_magang', 'tanggal_selesai_magang']);

            // Sama dengan hari pengisian (13 Des 2026) => ditolak
            $this->from(route('publik.permohonan.create'))
                ->post(route('publik.permohonan.store'), $this->payloadInstitusi([
                    'tanggal_mulai_magang' => '2026-12-13',
                    'tanggal_selesai_magang' => '2026-12-30',
                ]))
                ->assertSessionHasErrors('tanggal_mulai_magang');

            // H+6 (19 Des 2026) => ditolak di publik dan Superadmin
            $this->from(route('publik.permohonan.create'))
                ->post(route('publik.permohonan.store'), $this->payloadInstitusi([
                    'tanggal_mulai_magang' => '2026-12-19',
                    'tanggal_selesai_magang' => '2026-12-30',
                ]))
                ->assertSessionHasErrors('tanggal_mulai_magang');

            $this->actingAs($this->superadmin)
                ->from(route('superadmin.permohonan.create'))
                ->post(route('superadmin.permohonan.store'), $this->payloadInstitusi([
                    'tanggal_mulai_magang' => '2026-12-19',
                    'tanggal_selesai_magang' => '2026-12-30',
                ], false))
                ->assertSessionHasErrors('tanggal_mulai_magang');

            // Tanggal selesai lebih awal dari tanggal mulai => ditolak
            $this->from(route('publik.permohonan.create'))
                ->post(route('publik.permohonan.store'), $this->payloadInstitusi([
                    'tanggal_mulai_magang' => '2026-12-25',
                    'tanggal_selesai_magang' => '2026-12-24',
                ]))
                ->assertSessionHasErrors('tanggal_selesai_magang');

            $this->assertDatabaseCount('pengajuan', 0);

            // H+7 tepat (20 Des 2026) => diterima dan tersimpan di tabel pengajuan
            $this->post(route('publik.permohonan.store'), $this->payloadInstitusi([
                'tanggal_mulai_magang' => '2026-12-20',
                'tanggal_selesai_magang' => '2027-01-20',
            ]))->assertRedirect(route('publik.permohonan.terkirim'));

            $pengajuan = Pengajuan::firstOrFail();
            $this->assertSame('2026-12-20', $pengajuan->tanggal_mulai_magang?->toDateString());
            $this->assertSame('2027-01-20', $pengajuan->tanggal_selesai_magang?->toDateString());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_alur_lengkap_periode_institusi_sampai_aktivasi_otomatis_dan_penempatan(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 10, 0, 0, 'Asia/Jakarta'));

        try {
            // 1. Pendaftaran Institusi dengan periode 20 Des 2026 - 20 Jan 2027
            $this->post(route('publik.permohonan.store'), $this->payloadInstitusi([
                'tanggal_mulai_magang' => '2026-12-20',
                'tanggal_selesai_magang' => '2027-01-20',
            ]))->assertRedirect(route('publik.permohonan.terkirim'));

            $pengajuan = Pengajuan::firstOrFail();
            $calon = $pengajuan->calonPeserta()->firstOrFail();
            $dok = $pengajuan->dokumenPengajuan()->firstOrFail();

            // 2. Superadmin memeriksa dokumen -> Lengkap
            $this->actingAs($this->superadmin)
                ->post(route('superadmin.verifikasi.periksa', $pengajuan), [
                    'status' => 'Lengkap',
                    'dokumen' => [
                        $dok->id_dokumen => ['hasil' => 'Sesuai'],
                    ],
                ])
                ->assertRedirect();

            // 3. Rekomendasi Kasi menampilkan Tanggal Mulai & Selesai Magang dari pendaftaran
            $this->actingAs($this->kasiUser)
                ->get(route('kasi.rekomendasi.index', ['calon' => $calon->id_calon]))
                ->assertOk()
                ->assertSee('Tanggal mulai magang')
                ->assertSee('Tanggal selesai magang')
                ->assertSee('20 Desember 2026')
                ->assertSee('20 Januari 2027');

            $this->actingAs($this->kasiUser)
                ->post(route('kasi.rekomendasi.store', $calon), [
                    'rekomendasi' => 'Terima',
                    'catatan_rekomendasi' => 'Periode dan berkas sesuai.',
                ])
                ->assertRedirect(route('kasi.rekomendasi.index'));

            $keputusan = KeputusanPenerimaan::where('id_calon', $calon->id_calon)->firstOrFail();

            // 4. Persetujuan Direktur menampilkan Tanggal Mulai & Selesai Magang yang sama
            $this->actingAs($this->direkturUser)
                ->get(route('direktur.penerimaan.index', ['keputusan' => $keputusan->id_keputusan]))
                ->assertOk()
                ->assertSee('Tanggal mulai magang')
                ->assertSee('Tanggal selesai magang')
                ->assertSee('20 Desember 2026')
                ->assertSee('20 Januari 2027');

            $this->actingAs($this->direkturUser)
                ->put(route('direktur.penerimaan.update', $keputusan), [
                    'keputusan' => 'Diterima',
                ])
                ->assertRedirect(route('direktur.penerimaan.index'));

            // 5. Halaman Aktivasi tidak punya input tanggal manual, dan menampilkan periode otomatis
            $this->actingAs($this->superadmin)
                ->get(route('superadmin.akun.diterima'))
                ->assertOk()
                ->assertDontSee('name="tanggal_mulai"', false)
                ->assertDontSee('name="tanggal_selesai"', false)
                ->assertSee('20 Desember 2026')
                ->assertSee('20 Januari 2027');

            // 6. Aktivasi otomatis memakai periode dari pengajuan meski request coba menyelipkan tanggal lain
            $this->actingAs($this->superadmin)
                ->post(route('superadmin.akun.aktivasi', $keputusan), [
                    'tanggal_mulai' => '2026-12-14',
                    'tanggal_selesai' => '2026-12-15',
                ])
                ->assertRedirect(route('superadmin.akun.diterima', ['tab' => 'riwayat']))
                ->assertSessionHas('aktivasi_berhasil');

            $pm = PesertaMagang::where('id_keputusan', $keputusan->id_keputusan)->firstOrFail();
            $this->assertSame('2026-12-20', $pm->tanggal_mulai?->toDateString());
            $this->assertSame('2027-01-20', $pm->tanggal_selesai?->toDateString());

            // 7. Halaman Atur Penempatan Mentor menampilkan label "Jurusan / Program Studi" & isi prodi (bukan "Institusi / Program")
            $this->actingAs($this->kasiUser)
                ->get(route('kasi.penempatan.edit', $pm))
                ->assertOk()
                ->assertSee('Jurusan / Program Studi')
                ->assertSee('Pendidikan Teknik Informatika')
                ->assertDontSee('Institusi / Program')
                ->assertSee('20 Dec 2026')
                ->assertSee('20 Jan 2027');
        } finally {
            Carbon::setTestNow();
        }
    }
}
