<?php

namespace Tests\Feature;

use App\Models\CalonPeserta;
use App\Models\DokumenPengajuan;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Pengaturan;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Services\KuotaPermohonanPenuhException;
use App\Services\PermohonanInstitusiService;
use Database\Seeders\PeranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KuotaPermohonanInstitusiTest extends TestCase
{
    use RefreshDatabase;

    private Pengguna $superadmin;
    private Pengguna $penggunaLain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranSeeder::class);
        Storage::fake('local');

        $peranAdmin = Peran::where('kode_peran', 'SUPERADMIN')->firstOrFail();
        $this->superadmin = Pengguna::create([
            'id_peran' => $peranAdmin->id_peran,
            'nama_lengkap' => 'Admin DTI',
            'email' => 'admin.kuota@dti.unand.ac.id',
            'password_hash' => Hash::make('rahasia'),
            'status_akun' => 'Aktif',
        ]);
        Pegawai::create([
            'id_pengguna' => $this->superadmin->id_pengguna,
            'nip' => '199001012020011001',
            'jabatan' => 'Admin Sistem',
        ]);

        $peranPeserta = Peran::where('kode_peran', 'PESERTA')->firstOrFail();
        $this->penggunaLain = Pengguna::create([
            'id_peran' => $peranPeserta->id_peran,
            'nama_lengkap' => 'Peserta Biasa',
            'email' => 'peserta.kuota@student.unand.ac.id',
            'password_hash' => Hash::make('rahasia'),
            'status_akun' => 'Aktif',
        ]);
    }

    private function buatBarisPeserta(int $jumlah, string $prefiks = 'a'): array
    {
        $baris = [];
        for ($i = 1; $i <= $jumlah; $i++) {
            $baris[] = [
                'nama_lengkap' => "Peserta {$prefiks}{$i}",
                'nomor_induk_pendidikan' => "211152{$prefiks}{$i}",
                'jurusan_prodi' => 'Sistem Informasi',
                'email' => "peserta.{$prefiks}.{$i}@example.test",
                'no_hp' => '08123456789',
            ];
        }

        return $baris;
    }

    private function dataForm(int $jumlahPeserta, string $prefiks = 'u', bool $publik = true): array
    {
        $data = [
            'nama_institusi' => "Politeknik Uji {$prefiks}",
            'nomor_surat' => "042/PKL/{$prefiks}/2026",
            'tanggal_surat' => '2026-10-01',
            'kontak_nama' => 'Ibu Rahmi',
            'kontak_email' => 'rahmi@politeknik.ac.id',
            'kontak_telepon' => '0751123456',
            'peserta' => $this->buatBarisPeserta($jumlahPeserta, $prefiks),
            'surat' => UploadedFile::fake()->create('surat.pdf', 200, 'application/pdf'),
        ];

        if ($publik) {
            $data['pernyataan'] = '1';
        }

        return $data;
    }

    public function test_superadmin_dapat_mengatur_kuota_dan_tersimpan_permanen(): void
    {
        $response = $this->actingAs($this->superadmin)
            ->get(route('superadmin.permohonan.index'))
            ->assertOk()
            ->assertSee('Pengaturan Kuota (20)')
            ->assertSee('Aktif: 20 peserta per form')
            ->assertDontSee('Catat surat pengajuan magang dari institusi pengirim. Permohonan yang diisi institusi lewat form online juga masuk ke sini.')
            ->assertDontSee('Pengaturan Kuota</a>', false);

        $response->assertDontSee('/superadmin/pengaturan/kuota');

        foreach ([5, 10, 15] as $kuotaBaru) {
            $this->actingAs($this->superadmin)
                ->put(route('superadmin.permohonan.kuota'), ['kuota_maks_peserta' => $kuotaBaru])
                ->assertRedirect(route('superadmin.permohonan.index'))
                ->assertSessionHas('sukses');

            $this->assertDatabaseHas('pengaturan', [
                'kunci' => PermohonanInstitusiService::KUNCI_KUOTA_FORM,
                'nilai' => (string) $kuotaBaru,
                'diperbarui_oleh' => $this->superadmin->id_pengguna,
            ]);
        }

        $this->actingAs($this->superadmin)
            ->get(route('superadmin.permohonan.create'))
            ->assertOk()
            ->assertSee('(maks. 15)')
            ->assertSee('data-maks="15"', false)
            ->assertDontSee('name="kuota_maks_peserta"', false);

        // Tetap terbaca setelah halaman dimuat ulang maupun pengguna logout
        auth()->logout();
        $this->get(route('publik.permohonan.create'))
            ->assertOk()
            ->assertSee('maks. 15 pendaftar per form')
            ->assertSee('data-maks="15"', false)
            ->assertDontSee('name="kuota_maks_peserta"', false);
    }

    public function test_pengaturan_kuota_menolak_nilai_di_bawah_satu_dan_pengguna_non_superadmin(): void
    {
        $this->actingAs($this->penggunaLain)
            ->put(route('superadmin.permohonan.kuota'), ['kuota_maks_peserta' => 5])
            ->assertForbidden();

        $this->actingAs($this->superadmin)
            ->from(route('superadmin.permohonan.index'))
            ->put(route('superadmin.permohonan.kuota'), ['kuota_maks_peserta' => 0])
            ->assertSessionHasErrors('kuota_maks_peserta');

        $this->actingAs($this->superadmin)
            ->from(route('superadmin.permohonan.index'))
            ->put(route('superadmin.permohonan.kuota'), ['kuota_maks_peserta' => -2])
            ->assertSessionHasErrors('kuota_maks_peserta');

        $this->assertSame(20, app(PermohonanInstitusiService::class)->kuotaMaksPeserta());
    }

    public function test_form_publik_menerima_tepat_kuota_dan_menolak_melebihi_kuota(): void
    {
        Pengaturan::simpan(PermohonanInstitusiService::KUNCI_KUOTA_FORM, '5', $this->superadmin->id_pengguna);

        // 6 peserta > kuota 5 => ditolak dengan info kuota penuh
        $this->from(route('publik.permohonan.create'))
            ->post(route('publik.permohonan.store'), $this->dataForm(6, 'pub6', true))
            ->assertSessionHasErrors('peserta');

        $this->assertDatabaseCount('pengajuan', 0);

        // Tepat 5 peserta => berhasil disimpan
        $this->post(route('publik.permohonan.store'), $this->dataForm(5, 'pub5', true))
            ->assertRedirect(route('publik.permohonan.terkirim'));

        $this->assertDatabaseCount('pengajuan', 1);
        $this->assertDatabaseCount('calon_peserta', 5);
    }

    public function test_form_publik_dan_superadmin_dapat_menampung_lebih_dari_20_jika_kuota_dinaikkan(): void
    {
        Pengaturan::simpan(PermohonanInstitusiService::KUNCI_KUOTA_FORM, '25', $this->superadmin->id_pengguna);

        $this->post(route('publik.permohonan.store'), $this->dataForm(22, 'pub22', true))
            ->assertRedirect(route('publik.permohonan.terkirim'));

        $this->actingAs($this->superadmin)
            ->post(route('superadmin.permohonan.store'), $this->dataForm(23, 'adm23', false))
            ->assertRedirect(route('superadmin.permohonan.index'))
            ->assertSessionHas('sukses');

        $this->assertDatabaseCount('pengajuan', 2);
        $this->assertDatabaseCount('calon_peserta', 45);
    }

    public function test_form_superadmin_menerapkan_batas_kuota_minimal_dan_dinamis(): void
    {
        Pengaturan::simpan(PermohonanInstitusiService::KUNCI_KUOTA_FORM, '1', $this->superadmin->id_pengguna);

        $this->actingAs($this->superadmin)
            ->get(route('superadmin.permohonan.create'))
            ->assertOk()
            ->assertSee('(maks. 1)')
            ->assertSee('data-maks="1"', false);

        // 2 peserta saat kuota = 1 => ditolak
        $this->actingAs($this->superadmin)
            ->from(route('superadmin.permohonan.create'))
            ->post(route('superadmin.permohonan.store'), $this->dataForm(2, 'adm2', false))
            ->assertSessionHasErrors('peserta');

        $this->assertDatabaseCount('pengajuan', 0);

        // 1 peserta saat kuota = 1 => diterima
        $this->actingAs($this->superadmin)
            ->post(route('superadmin.permohonan.store'), $this->dataForm(1, 'adm1', false))
            ->assertRedirect(route('superadmin.permohonan.index'))
            ->assertSessionHas('sukses');

        $this->assertDatabaseCount('pengajuan', 1);
        $this->assertDatabaseCount('calon_peserta', 1);
    }

    public function test_perbaikan_permohonan_publik_menghormati_kuota_terbaru(): void
    {
        Pengaturan::simpan(PermohonanInstitusiService::KUNCI_KUOTA_FORM, '5', $this->superadmin->id_pengguna);

        $this->post(route('publik.permohonan.store'), $this->dataForm(3, 'rev', true))
            ->assertRedirect(route('publik.permohonan.terkirim'));

        $pengajuan = Pengajuan::firstOrFail();
        $pengajuan->update([
            'status_pengajuan' => 'Perlu Perbaikan',
            'catatan_perbaikan' => 'Kurangi peserta menjadi sesuai kuota terbaru.',
        ]);

        // Superadmin menurunkan kuota menjadi 2
        Pengaturan::simpan(PermohonanInstitusiService::KUNCI_KUOTA_FORM, '2', $this->superadmin->id_pengguna);

        $this->post(route('publik.permohonan.masuk'), [
            'kode' => $pengajuan->kode_pengajuan,
            'email' => 'rahmi@politeknik.ac.id',
        ])->assertRedirect(route('publik.permohonan.status'));

        $this->get(route('publik.permohonan.perbaikan'))
            ->assertOk()
            ->assertSee('data-maks="2"', false);

        // Kirim perbaikan dengan 3 peserta saat kuota 2 => ditolak
        $this->from(route('publik.permohonan.perbaikan'))
            ->put(route('publik.permohonan.perbaikan.kirim'), $this->dataForm(3, 'rev3', false))
            ->assertSessionHasErrors('peserta');

        // Kirim perbaikan dengan 2 peserta => diterima
        $this->put(route('publik.permohonan.perbaikan.kirim'), $this->dataForm(2, 'rev2', false))
            ->assertRedirect(route('publik.permohonan.status'))
            ->assertSessionHas('sukses');

        $this->assertSame(2, $pengajuan->fresh()->calonPeserta()->count());
    }

    public function test_layanan_melakukan_rollback_dan_membersihkan_file_saat_kuota_dilanggar_di_transaksi(): void
    {
        Pengaturan::simpan(PermohonanInstitusiService::KUNCI_KUOTA_FORM, '2', $this->superadmin->id_pengguna);

        $layanan = app(PermohonanInstitusiService::class);
        $data = $this->dataForm(3, 'tx', false);

        $dilempar = false;
        try {
            $layanan->simpan($data, $data['surat'], null);
        } catch (KuotaPermohonanPenuhException $e) {
            $dilempar = true;
            $this->assertStringContainsString('kuota pendaftaran', strtolower($e->getMessage()));
        }

        $this->assertTrue($dilempar, 'KuotaPermohonanPenuhException harus dilempar di dalam transaksi.');
        $this->assertDatabaseCount('pengajuan', 0);
        $this->assertDatabaseCount('calon_peserta', 0);
        $this->assertDatabaseCount('dokumen_pengajuan', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('surat-institusi'));
    }
}
