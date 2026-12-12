<?php

namespace App\Http\Controllers;

use App\Support\Captcha;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptchaController extends Controller
{
    public function baru(string $form): JsonResponse
    {
        return response()->json(['svg' => Captcha::buat($form)]);
    }

    public function cek(Request $request, string $form): JsonResponse
    {
        if (Captcha::cocok($form, $request->input('captcha'))) {
            return response()->json(['cocok' => true]);
        }

        return response()->json(['cocok' => false, 'pesan' => Captcha::PESAN_SALAH, 'svg' => Captcha::buat($form)]);
    }
}
