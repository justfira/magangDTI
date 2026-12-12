<?php

namespace App\Support;

final class AturanKataSandi
{
    public const PETUNJUK = 'Minimal 8 karakter, berisi huruf, angka, dan karakter khusus (mis. ! @ # ?).';

    public static function aturan(bool $wajib = true): array
    {
        return [
            $wajib ? 'required' : 'nullable',
            'string',
            'min:8',
            'max:72',
            'regex:/[A-Za-z]/',
            'regex:/[0-9]/',
            'regex:/[^A-Za-z0-9]/',
            'confirmed',
        ];
    }

    public static function pesan(string $kolom = 'password'): array
    {
        return [
            "$kolom.required" => 'Kata sandi wajib diisi.',
            "$kolom.min" => 'Kata sandi minimal 8 karakter.',
            "$kolom.max" => 'Kata sandi maksimal 72 karakter.',
            "$kolom.regex" => 'Kata sandi harus berisi huruf, angka, dan karakter khusus (mis. ! @ # ?).',
            "$kolom.confirmed" => 'Konfirmasi kata sandi tidak sama.',
        ];
    }
}
