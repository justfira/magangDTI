<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Services\GagalUnggahSurat;
use App\Services\KuotaPermohonanPenuhException;
use App\Services\PermohonanInstitusiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class PermohonanInstitusiController extends Controller
{
    public function __construct(private PermohonanInstitusiService $layanan)
    {
    }

    public function create(): View
    {
        $minMulai = $this->layanan->tanggalMulaiMinimal();

        return view('publik.permohonan-institusi', [
            'maksPeserta' => $this->layanan->kuotaMaksPeserta(),
            'maksKb' => PermohonanInstitusiService::MAKS_KB,
            'minTanggalMulai' => $minMulai->toDateString(),
            'minTanggalMulaiLabel' => $minMulai->copy()->locale('id')->translatedFormat('d F Y'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (filled($request->input('situs_web'))) {
            return redirect()->route('publik.permohonan.create');
        }

        $validator = $this->layanan->validator(
            $request,
            ['pernyataan' => ['accepted']],
            ['pernyataan.accepted' => 'Centang pernyataan bahwa data yang diisi sudah benar.'],
        );

        if ($validator->fails()) {
            return $this->kembaliKeForm()->withErrors($validator)
                ->with('gagal', $validator->errors()->first('peserta') ?: PermohonanInstitusiService::PESAN_TIDAK_VALID);
        }

        try {
            $data = $validator->validated();
            $pengajuan = $this->layanan->simpan($data, $request->file('surat'), null);
        } catch (KuotaPermohonanPenuhException $e) {
            return $this->kembaliKeForm()->withErrors(['peserta' => $e->getMessage()])
                ->with('gagal', $e->getMessage());
        } catch (GagalUnggahSurat) {
            return $this->kembaliKeForm()->with('gagal', PermohonanInstitusiService::PESAN_GAGAL_UNGGAH);
        } catch (Throwable $e) {
            report($e);

            return $this->kembaliKeForm()->with('gagal', PermohonanInstitusiService::PESAN_GAGAL_SIMPAN);
        }

        Log::channel('aktivitas')->info('permohonan_institusi_online', [
            'kode' => $pengajuan->kode_pengajuan, 'institusi' => $pengajuan->nama_institusi, 'ip' => $request->ip(),
        ]);

        return redirect()->route('publik.permohonan.terkirim')->with('permohonan_terkirim', [
            'kode' => $pengajuan->kode_pengajuan,
            'institusi' => $pengajuan->nama_institusi,
            'nomor_surat' => $pengajuan->nomor_surat,
            'jumlah_peserta' => count($data['peserta']),
            'email' => $data['kontak_email'],
        ]);
    }

    private function kembaliKeForm(): RedirectResponse
    {
        return redirect()->to(route('publik.permohonan.create').'#formulir')->withInput();
    }

    public function terkirim(Request $request): View|RedirectResponse
    {
        $ringkas = $request->session()->get('permohonan_terkirim');
        if (! $ringkas) {
            return redirect()->route('publik.permohonan.create');
        }

        return view('publik.permohonan-terkirim', compact('ringkas'));
    }
}
