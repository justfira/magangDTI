<?php

namespace App\Http\Controllers\Peserta;

use App\Http\Controllers\Controller;
use App\Models\Logbook;
use App\Models\PesertaMagang;
use App\Support\Notifikasi;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LogbookController extends Controller
{
    private function pesertaBerjalan(): ?\App\Models\PesertaMagang
    {
        return auth()->user()?->pesertaMagangBerjalan();
    }

    public function index(Request $request): View|RedirectResponse
    {
        $peserta = $this->pesertaBerjalan();
        if (! $peserta) {
            return redirect()->route('dashboard')->with('info', 'Logbook tersedia setelah Anda ditempatkan sebagai peserta magang.');
        }

        $logbook = $peserta->logbook()->orderByDesc('tanggal_kegiatan')->get();
        $tanggalTerisi = $logbook->map->tanggal_kegiatan->map->toDateString();

        $izinPenuh = $peserta->pengajuanKehadiran()
            ->where('jenis', 'IZIN')
            ->where('jenis_izin', 'Penuh')
            ->where('status', 'Disetujui')
            ->pluck('tanggal_kegiatan')
            ->map->toDateString();

        $hariKosong = $peserta->presensi()
            ->orderByDesc('tanggal')
            ->get()
            ->filter(fn ($p) => ! $tanggalTerisi->contains($p->tanggal->toDateString())
                && ! $izinPenuh->contains($p->tanggal->toDateString()));

        return view('peserta.logbook.index', compact('peserta', 'logbook', 'hariKosong'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $peserta = $this->pesertaBerjalan();
        if (! $peserta || $peserta->status_magang !== 'Aktif') {
            return redirect()->route('dashboard')->with('info', 'Logbook hanya dapat diisi saat magang berstatus Aktif.');
        }

        $hariIni = Carbon::today(PesertaMagang::ZONA_WAKTU)->toDateString();
        $batasMaksimal = min($hariIni, $peserta->tanggal_selesai->toDateString());
        $tanggalQuery = $request->query('tanggal');
        $tanggalAwal = is_string($tanggalQuery)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalQuery) === 1
            && $tanggalQuery >= $peserta->tanggal_mulai->toDateString()
            && $tanggalQuery <= $batasMaksimal
            ? $tanggalQuery
            : null;

        return view('peserta.logbook.create', [
            'peserta' => $peserta,
            'batasMaksimal' => $batasMaksimal,
            'tanggalAwal' => $tanggalAwal,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $peserta = $this->pesertaBerjalan();
        if (! $peserta || $peserta->status_magang !== 'Aktif') {
            return redirect()->route('dashboard')->with('info', 'Logbook hanya dapat dikirim saat magang berstatus Aktif.');
        }

        $hariIni = Carbon::today(PesertaMagang::ZONA_WAKTU);

        $data = $request->validate([
            'tanggal_kegiatan' => [
                'required', 'date',
                'after_or_equal:'.$peserta->tanggal_mulai->toDateString(),
                'before_or_equal:'.$peserta->tanggal_selesai->toDateString(),
                function (string $attribute, mixed $value, Closure $fail) use ($hariIni): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }
                    try {
                        if (Carbon::parse($value, PesertaMagang::ZONA_WAKTU)->startOfDay()->gt($hariIni)) {
                            $fail('Tanggal kegiatan tidak boleh melewati hari ini.');
                        }
                    } catch (\Throwable) {
                        // Ditangani oleh aturan validasi date.
                    }
                },
                Rule::unique('logbook')->where(
                    fn ($q) => $q->where('id_peserta_magang', $peserta->id_peserta_magang)
                ),
            ],
            'uraian_aktivitas' => ['required', 'string', 'min:5', 'max:5000'],
        ], [
            'tanggal_kegiatan.required' => 'Tanggal kegiatan wajib diisi.',
            'tanggal_kegiatan.unique' => 'Logbook untuk tanggal ini sudah ada — buka daftar logbook untuk melihat atau memperbaikinya.',
            'tanggal_kegiatan.after_or_equal' => 'Tanggal kegiatan berada di luar periode magang Anda.',
            'tanggal_kegiatan.before_or_equal' => 'Tanggal kegiatan berada di luar periode magang Anda.',
            'uraian_aktivitas.required' => 'Uraian aktivitas wajib diisi.',
            'uraian_aktivitas.min' => 'Uraian aktivitas minimal 5 karakter.',
            'uraian_aktivitas.max' => 'Uraian aktivitas maksimal 5000 karakter.',
        ]);

        try {
            $logbook = $peserta->logbook()->create($data + [
                'status' => 'Dikirim',
                'waktu_kirim' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'tanggal_kegiatan' => 'Logbook untuk tanggal ini sudah ada.',
            ]);
        }

        if ($peserta->mentor?->id_pengguna) {
            Notifikasi::kirim(
                $peserta->mentor->id_pengguna,
                'LOGBOOK_BARU',
                auth()->user()->nama_lengkap.' mengirim logbook tanggal '.$logbook->tanggal_kegiatan->translatedFormat('d M Y').'.',
                'logbook',
                $logbook->id_logbook,
            );
        }

        return redirect()->route('peserta.logbook.index')->with('sukses', 'Logbook terkirim untuk diperiksa mentor.');
    }

    public function show(Request $request, Logbook $logbook): View|RedirectResponse
    {
        $this->pastikanMilikSendiri($logbook->pesertaMagang);

        return view('peserta.logbook.show', ['logbook' => $logbook]);
    }

    public function edit(Request $request, Logbook $logbook): View|RedirectResponse
    {
        $this->pastikanMilikSendiri($logbook->pesertaMagang);

        if ($logbook->pesertaMagang->status_magang !== 'Aktif') {
            return redirect()->route('peserta.logbook.index')->with('info', 'Revisi logbook hanya dapat dilakukan saat magang berstatus Aktif.');
        }

        if ($logbook->status !== 'Perlu Perbaikan') {
            return redirect()->route('peserta.logbook.index')->with('info', 'Hanya logbook berstatus Perlu Perbaikan yang dapat diperbaiki.');
        }

        return view('peserta.logbook.edit', ['logbook' => $logbook]);
    }

    public function update(Request $request, Logbook $logbook): RedirectResponse
    {
        $this->pastikanMilikSendiri($logbook->pesertaMagang);

        if ($logbook->pesertaMagang->status_magang !== 'Aktif') {
            return redirect()->route('peserta.logbook.index')->with('info', 'Revisi logbook hanya dapat dilakukan saat magang berstatus Aktif.');
        }

        if ($logbook->status !== 'Perlu Perbaikan') {
            return redirect()->route('peserta.logbook.index')->with('info', 'Hanya logbook berstatus Perlu Perbaikan yang dapat dikirim ulang.');
        }

        $data = $request->validate([
            'uraian_aktivitas' => ['required', 'string', 'min:5', 'max:5000'],
        ], [
            'uraian_aktivitas.required' => 'Uraian aktivitas wajib diisi.',
            'uraian_aktivitas.min' => 'Uraian aktivitas minimal 5 karakter.',
            'uraian_aktivitas.max' => 'Uraian aktivitas maksimal 5000 karakter.',
        ]);

        $berhasil = DB::transaction(function () use ($logbook, $data): bool {
            $terkunci = Logbook::whereKey($logbook->getKey())->lockForUpdate()->first();
            if (! $terkunci || $terkunci->status !== 'Perlu Perbaikan') {
                return false;
            }

            $terkunci->update($data + [
                'status' => 'Dikirim',
                'waktu_kirim' => now(),
                'catatan_mentor' => null,
                'waktu_periksa' => null,
            ]);

            return true;
        });

        if (! $berhasil) {
            return redirect()->route('peserta.logbook.index')->with('info', 'Hanya logbook berstatus Perlu Perbaikan yang dapat dikirim ulang.');
        }

        $mentor = $logbook->pesertaMagang->mentor;
        if ($mentor?->id_pengguna) {
            Notifikasi::kirim(
                $mentor->id_pengguna,
                'LOGBOOK_REVISI',
                auth()->user()->nama_lengkap.' mengirim ulang logbook tanggal '.$logbook->tanggal_kegiatan->translatedFormat('d M Y').'.',
                'logbook',
                $logbook->id_logbook,
            );
        }

        return redirect()->route('peserta.logbook.index')->with('sukses', 'Revisi logbook terkirim untuk diperiksa ulang.');
    }
}
