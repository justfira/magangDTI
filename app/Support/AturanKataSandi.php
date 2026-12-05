<?php

namespace App\Support;

/**
 * Aturan kata sandi yang dipakai di seluruh sistem (ganti password, akun pegawai, pendaftaran):
 * minimal 8 karakter dan wajib berisi huruf, angka, serta karakter khusus.
 */
final class AturanKataSandi
{
    public const PETUNJUK = 'Minimal 8 karakter, berisi huruf, angka, dan karakter khusus (mis. ! @ # ?).';

    /** Aturan validasi untuk kolom kata sandi baru (dengan kolom *_confirmation). */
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

    /** Pesan validasi berbahasa Indonesia untuk kolom kata sandi tersebut. */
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
