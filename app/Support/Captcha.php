<?php

namespace App\Support;

use Closure;

class Captcha
{
    public const FORM = ['login', 'pendaftaran'];
    public const PESAN_KOSONG = 'Kode CAPTCHA wajib diisi.';
    public const PESAN_SALAH = 'Kode CAPTCHA salah atau kedaluwarsa, silakan masukkan kode yang baru.';

    private const LEBAR = 170;
    private const TINGGI = 52;

    private const HURUF = [
        'A' => [[[0, 6], [2, 0], [4, 6]], [[1, 4], [3, 4]]],
        'C' => [[[4, 1], [3, 0], [1, 0], [0, 1], [0, 5], [1, 6], [3, 6], [4, 5]]],
        'E' => [[[4, 0], [0, 0], [0, 6], [4, 6]], [[0, 3], [3, 3]]],
        'F' => [[[4, 0], [0, 0], [0, 6]], [[0, 3], [3, 3]]],
        'H' => [[[0, 0], [0, 6]], [[4, 0], [4, 6]], [[0, 3], [4, 3]]],
        'K' => [[[0, 0], [0, 6]], [[4, 0], [0, 3.5]], [[1.2, 2.6], [4, 6]]],
        'L' => [[[0, 0], [0, 6], [4, 6]]],
        'M' => [[[0, 6], [0, 0], [2, 3.5], [4, 0], [4, 6]]],
        'N' => [[[0, 6], [0, 0], [4, 6], [4, 0]]],
        'P' => [[[0, 6], [0, 0], [3, 0], [4, 1], [4, 2.5], [3, 3.5], [0, 3.5]]],
        'R' => [[[0, 6], [0, 0], [3, 0], [4, 1], [4, 2.3], [3, 3.2], [0, 3.2]], [[2, 3.2], [4, 6]]],
        'T' => [[[0, 0], [4, 0]], [[2, 0], [2, 6]]],
        'U' => [[[0, 0], [0, 5], [1, 6], [3, 6], [4, 5], [4, 0]]],
        'W' => [[[0, 0], [1, 6], [2, 2], [3, 6], [4, 0]]],
        'X' => [[[0, 0], [4, 6]], [[4, 0], [0, 6]]],
        'Y' => [[[0, 0], [2, 3], [4, 0]], [[2, 3], [2, 6]]],
        '3' => [[[0, 0], [4, 0], [2, 2.5], [4, 3.5], [4, 5], [3, 6], [1, 6], [0, 5]]],
        '4' => [[[3, 6], [3, 0], [0, 4], [4, 4]]],
    ];

    public static function aktif(): bool
    {
        return (bool) config('captcha.aktif');
    }

    public static function buat(string $form): string
    {
        $karakter = array_map('strval', array_keys(self::HURUF));
        $kode = '';
        for ($i = 0; $i < config('captcha.panjang'); $i++) {
            $kode .= $karakter[random_int(0, count($karakter) - 1)];
        }
        session()->put(self::kunci($form), [
            'kode' => $kode,
            'sampai' => now()->addMinutes(config('captcha.berlaku_menit'))->timestamp,
        ]);

        return self::gambar($kode);
    }

    public static function cocok(string $form, mixed $jawaban): bool
    {
        $data = session(self::kunci($form));

        return is_array($data) && is_string($jawaban)
            && $data['sampai'] >= now()->timestamp
            && hash_equals($data['kode'], strtoupper(trim($jawaban)));
    }

    public static function aturan(string $form): array
    {
        if (! self::aktif()) {
            return [];
        }

        return ['captcha' => ['bail', 'required', 'string', function (string $atribut, mixed $nilai, Closure $gagal) use ($form) {
            $cocok = self::cocok($form, $nilai);
            session()->forget(self::kunci($form));
            if (! $cocok) {
                $gagal(self::PESAN_SALAH);
            }
        }]];
    }

    public static function pesan(): array
    {
        return ['captcha.required' => self::PESAN_KOSONG, 'captcha.string' => self::PESAN_SALAH];
    }

    private static function kunci(string $form): string
    {
        return "captcha.{$form}";
    }

    private static function gambar(string $kode): string
    {
        $warna = ['#0A4D28', '#037A3B', '#48462E', '#6B5A22'];
        $acak = fn (float $min, float $maks) => $min + ($maks - $min) * random_int(0, 1000) / 1000;
        $garis = [];
        $langkah = (self::LEBAR - 20) / strlen($kode);

        foreach (str_split($kode) as $i => $huruf) {
            $pusatX = 10 + $langkah * ($i + .5) + $acak(-2, 2);
            $pusatY = self::TINGGI / 2 + $acak(-3, 3);
            $sudut = deg2rad($acak(-18, 18));
            $skala = $acak(4.2, 4.9);
            $cat = $warna[array_rand($warna)];
            foreach (self::HURUF[$huruf] as $goresan) {
                $titik = array_map(function (array $t) use ($pusatX, $pusatY, $sudut, $skala, $acak) {
                    $x = ($t[0] - 2) * $skala + $acak(-.7, .7);
                    $y = ($t[1] - 3) * $skala + $acak(-.7, .7);

                    return round($pusatX + $x * cos($sudut) - $y * sin($sudut), 1).' '.round($pusatY + $x * sin($sudut) + $y * cos($sudut), 1);
                }, $goresan);
                $garis[] = '<path d="M'.implode('L', $titik).'" stroke="'.$cat.'" stroke-width="2.6"/>';
            }
        }

        for ($i = 0; $i < 6; $i++) {
            $garis[] = sprintf('<path d="M%.1F %.1FQ%.1F %.1F %.1F %.1F" stroke="%s" stroke-width="1.1" opacity=".55"/>',
                $acak(0, 40), $acak(4, 48), $acak(50, 120), $acak(-10, 62), $acak(130, 170), $acak(4, 48), $warna[array_rand($warna)]);
        }
        shuffle($garis);

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::LEBAR.' '.self::TINGGI.'" fill="none" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Gambar kode CAPTCHA">'
            .implode('', $garis).'</svg>';
    }
}
