<?php

namespace App\Http\Controllers\Mentor;

use App\Http\Controllers\Controller;
use App\Models\Logbook;
use App\Support\Notifikasi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PeriksaLogbookController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $pegawai = $this->pegawaiLogin();
        if (! $pegawai) {
            return redirect()->route('dashboard')->with('info', 'Halaman ini memerlukan akun mentor dengan data pegawai.');
        }

        $baseQuery = Logbook::whereHas('pesertaMagang', fn ($q) => $q->where('id_mentor', $pegawai->id_pegawai));

        $antrean = (clone $baseQuery)
            ->where('status', 'Dikirim')
            ->with('pesertaMagang.pengguna')
            ->orderBy('waktu_kirim')
            ->get();

        $jumlahDisetujui = (clone $baseQuery)->where('status', 'Disetujui')->count();
        $jumlahPerbaikan = (clone $baseQuery)->where('status', 'Perlu Perbaikan')->count();

        $terdahulu = (clone $baseQuery)
            ->whereIn('status', ['Disetujui', 'Perlu Perbaikan'])
            ->with('pesertaMagang.pengguna')
            ->orderByDesc('waktu_periksa')
            ->paginate(20)
            ->withQueryString();

        return view('mentor.logbook.index', compact('antrean', 'terdahulu', 'jumlahDisetujui', 'jumlahPerbaikan'));
    }

    public function show(Request $request, Logbook $logbook): View|RedirectResponse
    {
        $this->pastikanBimbingan($logbook->pesertaMagang);

        return view('mentor.logbook.show', ['logbook' => $logbook]);
    }

    public function periksa(Request $request, Logbook $logbook): RedirectResponse
    {
        $this->pastikanBimbingan($logbook->pesertaMagang);

        if ($logbook->status !== 'Dikirim') {
            return redirect()->route('mentor.logbook.index')->with('info', 'Logbook ini sudah diperiksa sebelumnya.');
        }

        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['Disetujui', 'Perlu Perbaikan'])],
            'catatan_mentor' => ['required_if:keputusan,Perlu Perbaikan', 'nullable', 'string', 'max:2000'],
        ], [
            'keputusan.required' => 'Keputusan pemeriksaan wajib dipilih.',
            'keputusan.in' => 'Keputusan pemeriksaan tidak valid.',
            'catatan_mentor.required_if' => 'Catatan wajib diisi apabila logbook perlu diperbaiki.',
            'catatan_mentor.max' => 'Catatan maksimal 2000 karakter.',
        ]);

        $berhasil = DB::transaction(function () use ($logbook, $data): bool {
            $terkunci = Logbook::whereKey($logbook->getKey())->lockForUpdate()->first();
            if (! $terkunci || $terkunci->status !== 'Dikirim') {
                return false;
            }

            $terkunci->update([
                'status' => $data['keputusan'],
                'catatan_mentor' => $data['catatan_mentor'] ?? null,
                'waktu_periksa' => now(),
            ]);

            return true;
        });

        if (! $berhasil) {
            return redirect()->route('mentor.logbook.index')->with('info', 'Logbook ini sudah diperiksa sebelumnya.');
        }

        Notifikasi::kirim(
            $logbook->pesertaMagang->id_pengguna,
            'LOGBOOK_DIPERIKSA',
            'Logbook tanggal '.$logbook->tanggal_kegiatan->translatedFormat('d M Y').' dinyatakan '.$data['keputusan'].' oleh mentor Anda.',
            'logbook',
            $logbook->id_logbook,
        );

        return redirect()->route('mentor.logbook.index')->with('sukses', 'Pemeriksaan logbook tersimpan.');
    }
}
