<?php

namespace App\Http\Controllers;

use App\Support\Captcha;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Dipanggil lewat JavaScript dari partials/captcha.blade.php. */
class CaptchaController extends Controller
{
    /** Tombol "Ganti kode". */
    public function baru(string $form): JsonResponse
    {
        return response()->json(['svg' => Captcha::buat($form)]);
    }

    /**
     * Pemeriksaan awal sebelum form dikirim, supaya salah ketik kode tidak menghapus berkas yang sudah dipilih.
     * Jawaban salah langsung mengganti kode; pemeriksaan yang menentukan tetap di validasi form.
     */
    public function cek(Request $request, string $form): JsonResponse
    {
        if (Captcha::cocok($form, $request->input('captcha'))) {
            return response()->json(['cocok' => true]);
        }

        return response()->json(['cocok' => false, 'pesan' => Captcha::PESAN_SALAH, 'svg' => Captcha::buat($form)]);
    }
}
