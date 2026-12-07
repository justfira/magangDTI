<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AturanKataSandi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Ganti kata sandi akun sendiri (semua peran).
 * Wajib memasukkan kata sandi lama; kata sandi baru mengikuti AturanKataSandi.
 */
class KataSandiController extends Controller
{
    public function edit(): View
    {
        return view('auth.ganti-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $pengguna = $request->user();

        $data = $request->validate([
            'password_lama' => ['required', 'string'],
            'password' => array_merge(AturanKataSandi::aturan(), ['different:password_lama']),
        ], AturanKataSandi::pesan() + [
            'password_lama.required' => 'Kata sandi lama wajib diisi.',
            'password.different' => 'Kata sandi baru harus berbeda dari kata sandi lama.',
        ]);

        if (! Hash::check($data['password_lama'], $pengguna->password_hash)) {
            return back()->withErrors(['password_lama' => 'Kata sandi lama salah.']);
        }

        $pengguna->update(['password_hash' => Hash::make($data['password'])]);
        $request->session()->regenerate();
        Log::channel('aktivitas')->info('password_diganti', ['id_pengguna' => $pengguna->id_pengguna]);

        // Dashboard sudah menampilkan isi sesuai peran pengguna.
        return redirect()->route('dashboard')->with('sukses', 'Kata sandi berhasil diganti.');
    }
}
