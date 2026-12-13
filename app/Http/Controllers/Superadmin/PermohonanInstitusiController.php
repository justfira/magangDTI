<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Pengajuan;
use App\Models\Pengaturan;
use App\Services\GagalUnggahSurat;
use App\Services\KuotaPermohonanPenuhException;
use App\Services\PermohonanInstitusiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PermohonanInstitusiController extends Controller
{
    public function __construct(private PermohonanInstitusiService $layanan)
    {
    }

    public function index(Request $request): View
    {
        $dasar = Pengajuan::where('jalur', 'INSTITUSI');

        $jumlahPerStatus = (clone $dasar)->selectRaw('status_pengajuan, COUNT(*) as jumlah')
            ->groupBy('status_pengajuan')->pluck('jumlah', 'status_pengajuan');
        $ringkasan = [
            'total' => (int) $jumlahPerStatus->sum(),
            'diajukan' => (int) ($jumlahPerStatus['Diajukan'] ?? 0),
            'online' => (clone $dasar)->whereNull('dicatat_oleh')->count(),
        ];

        $status = in_array($request->query('status'), Pengajuan::STATUS, true) ? $request->query('status') : null;
        $cari = trim((string) $request->query('cari'));

        $permohonan = (clone $dasar)
            ->withCount('calonPeserta')
            ->when($status, fn ($q) => $q->where('status_pengajuan', $status))
            ->when($request->query('sumber') === 'online', fn ($q) => $q->whereNull('dicatat_oleh'))
            ->when($request->query('sumber') === 'admin', fn ($q) => $q->whereNotNull('dicatat_oleh'))
            ->when($cari !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('nama_institusi', 'like', "%{$cari}%")
                ->orWhere('nomor_surat', 'like', "%{$cari}%")
                ->orWhere('kode_pengajuan', 'like', "%{$cari}%")))
            ->orderByDesc('tanggal_pengajuan')->orderByDesc('id_pengajuan')
            ->paginate(10)->withQueryString();

        $maksPeserta = $this->layanan->kuotaMaksPeserta();
        $rekamKuota = Pengaturan::with('diperbaruiOleh')->find(PermohonanInstitusiService::KUNCI_KUOTA_FORM);

        return view('superadmin.permohonan.index', compact(
            'permohonan',
            'ringkasan',
            'jumlahPerStatus',
            'status',
            'cari',
            'maksPeserta',
            'rekamKuota'
        ));
    }

    public function simpanKuota(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kuota_maks_peserta' => ['required', 'integer', 'min:1', 'max:100000'],
        ], [
            'kuota_maks_peserta.required' => 'Kuota maksimal pendaftar wajib diisi.',
            'kuota_maks_peserta.integer' => 'Kuota maksimal pendaftar harus berupa angka bulat.',
            'kuota_maks_peserta.min' => 'Kuota maksimal pendaftar minimal 1.',
            'kuota_maks_peserta.max' => 'Kuota maksimal pendaftar maksimal 100.000.',
        ]);

        $kuotaLama = $this->layanan->kuotaMaksPeserta();
        $kuotaBaru = $this->layanan->simpanKuotaMaksPeserta((int) $data['kuota_maks_peserta'], auth()->id());

        Log::channel('aktivitas')->info('kuota_permohonan_institusi_diubah', [
            'kuota_lama' => $kuotaLama,
            'kuota_baru' => $kuotaBaru,
            'oleh' => auth()->id(),
        ]);

        return redirect()->route('superadmin.permohonan.index')
            ->with('sukses', "Kuota maksimal pendaftar per form berhasil diperbarui menjadi {$kuotaBaru} peserta.");
    }

    public function create(): View
    {
        $minMulai = $this->layanan->tanggalMulaiMinimal();

        return view('superadmin.permohonan.form', [
            'maksPeserta' => $this->layanan->kuotaMaksPeserta(),
            'maksKb' => PermohonanInstitusiService::MAKS_KB,
            'minTanggalMulai' => $minMulai->toDateString(),
            'minTanggalMulaiLabel' => $minMulai->copy()->locale('id')->translatedFormat('d F Y'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validator = $this->layanan->validator($request);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput()
                ->with('gagal', $validator->errors()->first('peserta') ?: PermohonanInstitusiService::PESAN_TIDAK_VALID);
        }

        $pegawai = $this->pegawaiLogin();
        if (! $pegawai) {
            return back()->withInput()->with('gagal', 'Akun Anda belum terdaftar sebagai pegawai, hubungi Superadmin.');
        }

        try {
            $pengajuan = $this->layanan->simpan($validator->validated(), $request->file('surat'), $pegawai);
        } catch (KuotaPermohonanPenuhException $e) {
            return back()->withInput()->withErrors(['peserta' => $e->getMessage()])
                ->with('gagal', $e->getMessage());
        } catch (GagalUnggahSurat) {
            return back()->withInput()->with('gagal', PermohonanInstitusiService::PESAN_GAGAL_UNGGAH);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('gagal', PermohonanInstitusiService::PESAN_GAGAL_SIMPAN);
        }

        Log::channel('aktivitas')->info('permohonan_institusi_dicatat', [
            'kode' => $pengajuan->kode_pengajuan, 'institusi' => $pengajuan->nama_institusi, 'oleh' => auth()->id(),
        ]);

        return redirect()->route('superadmin.permohonan.index')
            ->with('sukses', PermohonanInstitusiService::PESAN_SUKSES." Kode: {$pengajuan->kode_pengajuan}.");
    }

    public function show(Pengajuan $pengajuan): View
    {
        abort_unless($pengajuan->jalur === 'INSTITUSI', 404);
        $pengajuan->load(['calonPeserta', 'dokumenPengajuan', 'dicatatOleh.pengguna', 'pemeriksa.pengguna']);
        $kontak = $this->layanan->pecahKontak($pengajuan->kontak_institusi);

        return view('superadmin.permohonan.show', compact('pengajuan', 'kontak'));
    }

    public function surat(Pengajuan $pengajuan): StreamedResponse
    {
        abort_unless($pengajuan->jalur === 'INSTITUSI', 404);
        $dokumen = $pengajuan->dokumenPengajuan()
            ->where('jenis_dokumen', PermohonanInstitusiService::JENIS_DOKUMEN)
            ->latest('id_dokumen')->first();

        $disk = Storage::disk(PermohonanInstitusiService::DISK);
        abort_unless($dokumen && $disk->exists($dokumen->path_berkas), 404, 'Berkas surat tidak ditemukan.');

        return $disk->response($dokumen->path_berkas, $dokumen->nama_berkas);
    }
}
