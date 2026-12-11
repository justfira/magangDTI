<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `pengaturan` — Menyimpan konfigurasi dinamis aplikasi oleh Superadmin.
 */
class Pengaturan extends Model
{
    protected $table = 'pengaturan';

    protected $primaryKey = 'kunci';

    public $incrementing = false;

    protected $keyType = 'string';

    public const CREATED_AT = null;

    protected $fillable = [
        'kunci',
        'nilai',
        'diperbarui_oleh',
        'updated_at',
    ];

    public function diperbaruiOleh(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'diperbarui_oleh', 'id_pengguna');
    }

    /** Ambil nilai integer positif (>= 1) dari pengaturan, atau fallback ke default. */
    public static function ambilInt(string $kunci, int $default): int
    {
        $nilai = self::whereKey($kunci)->value('nilai');

        return self::konversiIntPositif($nilai, $default);
    }

    /** Ambil nilai integer positif dengan row-level lock untuk dipakai di dalam transaksi. */
    public static function ambilIntTerkunci(string $kunci, int $default): int
    {
        $nilai = self::whereKey($kunci)->lockForUpdate()->value('nilai');

        return self::konversiIntPositif($nilai, $default);
    }

    /** Simpan atau perbarui pasangan kunci-nilai pengaturan. */
    public static function simpan(string $kunci, string|int $nilai, ?int $oleh = null): void
    {
        self::updateOrCreate(
            ['kunci' => $kunci],
            [
                'nilai'           => (string) $nilai,
                'diperbarui_oleh' => $oleh,
                'updated_at'      => now(),
            ]
        );
    }

    private static function konversiIntPositif(mixed $nilai, int $default): int
    {
        if (is_numeric($nilai) && (int) $nilai >= 1) {
            return (int) $nilai;
        }

        return max(1, $default);
    }
}
