<?php

namespace App\Http\Controllers;

use App\Models\Pegawai;
use App\Models\PesertaMagang;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

abstract class Controller
{
    protected function pegawaiLogin(): ?Pegawai
    {
        return auth()->user()?->pegawai;
    }

    protected function pesertaLogin(): ?PesertaMagang
    {
        return auth()->user()?->pesertaMagangBerjalan();
    }

    protected function pastikanBimbingan(?PesertaMagang $peserta): void
    {
        abort_unless($peserta && $peserta->dibimbingOleh($this->pegawaiLogin()), 403, 'Anda tidak memiliki akses ke data peserta ini.');
    }

    protected function pastikanMilikSendiri(?PesertaMagang $peserta): void
    {
        abort_unless($peserta && $peserta->id_pengguna === auth()->id(), 403, 'Anda tidak memiliki akses ke data ini.');
    }

    protected function halamanRancangan(string $judul, string $uc, string $aktor, array $todo, array $tabel): View
    {
        return view('rancangan', compact('judul', 'uc', 'aktor', 'todo', 'tabel'));
    }

    protected function belumDiimplementasikan(string $fitur, string $uc): RedirectResponse
    {
        return back()->with('info', "Fitur \"{$fitur}\" ({$uc}) belum diimplementasikan.");
    }
}
