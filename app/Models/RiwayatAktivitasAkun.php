<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel `riwayat_aktivitas_akun` — Jejak audit aktivasi peserta dan reset password sementara oleh Superadmin.
 */
class RiwayatAktivitasAkun extends Model
{
    protected $table = 'riwayat_aktivitas_akun';

    protected $primaryKey = 'id_riwayat';

    public const UPDATED_AT = null;

    public const JENIS_AKTIVASI = 'AKTIVASI_PESERTA';

    public const JENIS_RESET_PASSWORD = 'RESET_PASSWORD_SEMENTARA';

    protected $fillable = [
        'id_peserta_magang',
        'id_pengguna',
        'dilakukan_oleh',
        'jenis_aktivitas',
        'keterangan',
        'created_at',
    ];

    public function pesertaMagang(): BelongsTo
    {
        return $this->belongsTo(PesertaMagang::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }

    public function pelaku(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'dilakukan_oleh', 'id_pengguna');
    }

    /** Label ringkas jenis aktivitas untuk tampilan UI. */
    public function labelJenis(): string
    {
        return match ($this->jenis_aktivitas) {
            self::JENIS_AKTIVASI => 'Aktivasi Peserta',
            self::JENIS_RESET_PASSWORD => 'Reset Password Sementara',
            default => $this->jenis_aktivitas,
        };
    }

    /** Catat peristiwa aktivitas akun (tanpa menyimpan data sensitif seperti password). */
    public static function catat(
        int $idPengguna,
        ?int $idPesertaMagang,
        ?int $dilakukanOleh,
        string $jenis,
        string $keterangan
    ): self {
        return self::create([
            'id_pengguna' => $idPengguna,
            'id_peserta_magang' => $idPesertaMagang,
            'dilakukan_oleh' => $dilakukanOleh,
            'jenis_aktivitas' => $jenis,
            'keterangan' => $keterangan,
            'created_at' => now(),
        ]);
    }
}
