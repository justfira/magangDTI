<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Tabel `peserta_magang` — Hanya dibuat dari keputusan penerimaan. Pusat semua kegiatan magang (UC-06, UC-17).
 */
class PesertaMagang extends Model
{
    protected $table = 'peserta_magang';

    protected $primaryKey = 'id_peserta_magang';

    const UPDATED_AT = null;
    public const STATUS = ['Belum Mulai', 'Aktif', 'Selesai', 'Dihentikan'];
    public const ZONA_WAKTU = 'Asia/Jakarta';

    protected $fillable = [
        'id_keputusan',
        'id_pengguna',
        'id_seksi',
        'id_mentor',
        'ditetapkan_oleh',
        'tanggal_penempatan',
        'tanggal_mulai',
        'tanggal_selesai',
        'status_magang',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_penempatan' => 'date',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date'
        ];
    }

    public function keputusan(): BelongsTo
    {
        return $this->belongsTo(KeputusanPenerimaan::class, 'id_keputusan', 'id_keputusan');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }

    public function seksi(): BelongsTo
    {
        return $this->belongsTo(Seksi::class, 'id_seksi', 'id_seksi');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'id_mentor', 'id_pegawai');
    }

    public function ditetapkanOleh(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'ditetapkan_oleh', 'id_pegawai');
    }

    public function tugas(): HasMany
    {
        return $this->hasMany(Tugas::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function pengajuanKehadiran(): HasMany
    {
        return $this->hasMany(PengajuanKehadiran::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function logbook(): HasMany
    {
        return $this->hasMany(Logbook::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function evaluasiPeserta(): HasOne
    {
        return $this->hasOne(EvaluasiPeserta::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function penyelesaianMagang(): HasMany
    {
        return $this->hasMany(PenyelesaianMagang::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function riwayatAktivitasAkun(): HasMany
    {
        return $this->hasMany(RiwayatAktivitasAkun::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    /** Data diri peserta diambil dari calon_peserta lewat keputusan penerimaan. */
    public function calonPeserta(): ?CalonPeserta
    {
        return $this->keputusan?->calon;
    }

    public function scopeAktif($query)
    {
        return $query->where('status_magang', 'Aktif');
    }

    /** Peserta yang sedang berlangsung sesuai status DB atau periode tanggal magang (WIB). */
    public function scopeBerlangsung($query, ?CarbonInterface $referensi = null)
    {
        $hariIni = ($referensi
            ? Carbon::instance($referensi)->timezone(self::ZONA_WAKTU)
            : Carbon::today(self::ZONA_WAKTU))->toDateString();

        return $query->whereNotIn('status_magang', ['Selesai', 'Dihentikan'])
            ->where(function ($q) use ($hariIni) {
                $q->where('status_magang', 'Aktif')
                    ->orWhere(function ($periode) use ($hariIni) {
                        $periode->whereDate('tanggal_mulai', '<=', $hariIni)
                            ->whereDate('tanggal_selesai', '>=', $hariIni);
                    });
            });
    }

    /** Pemeriksa tugas, logbook, izin/susulan, dan evaluasi = mentor peserta ini. */
    public function dibimbingOleh(?Pegawai $pegawai): bool
    {
        return $pegawai !== null && $this->id_mentor === $pegawai->id_pegawai;
    }

    /**
     * Tentukan status tampilan magang secara otomatis berdasarkan tanggal mulai & selesai
     * menggunakan zona waktu Indonesia (WIB / Asia/Jakarta).
     *
     * - Dihentikan tetap "Dihentikan"
     * - Selesai (final) tetap "Selesai"
     * - Sebelum tanggal_mulai -> "Belum Dimulai"
     * - Dari tanggal_mulai sampai tanggal_selesai -> "Sedang Berlangsung"
     * - Setelah tanggal_selesai -> "Selesai"
     */
    public function statusBerdasarkanTanggal(?CarbonInterface $referensi = null): string
    {
        if ($this->status_magang === 'Dihentikan') {
            return 'Dihentikan';
        }

        if ($this->status_magang === 'Selesai') {
            return 'Selesai';
        }

        $hariIni = ($referensi
            ? Carbon::instance($referensi)->timezone(self::ZONA_WAKTU)
            : Carbon::today(self::ZONA_WAKTU))->startOfDay();

        $mulai = $this->tanggal_mulai
            ? Carbon::parse($this->tanggal_mulai->toDateString(), self::ZONA_WAKTU)->startOfDay()
            : null;
        $selesai = $this->tanggal_selesai
            ? Carbon::parse($this->tanggal_selesai->toDateString(), self::ZONA_WAKTU)->startOfDay()
            : null;

        if ($mulai !== null && $hariIni->lt($mulai)) {
            return 'Belum Dimulai';
        }

        if ($selesai !== null && $hariIni->gt($selesai)) {
            return 'Selesai';
        }

        if ($mulai !== null && $selesai !== null && $hariIni->gte($mulai) && $hariIni->lte($selesai)) {
            return 'Sedang Berlangsung';
        }

        return match ($this->status_magang) {
            'Belum Mulai' => 'Belum Dimulai',
            'Aktif'       => 'Sedang Berlangsung',
            default       => (string) $this->status_magang,
        };
    }

    /** Kelas badge CSS yang sesuai dengan status tampilan berbasis tanggal. */
    public function kelasStatusTampilan(?CarbonInterface $referensi = null): string
    {
        return match ($this->statusBerdasarkanTanggal($referensi)) {
            'Sedang Berlangsung' => 'status-sukses',
            'Belum Dimulai'      => 'status-peringatan',
            'Selesai'            => 'status-info',
            'Dihentikan'         => 'status-gagal',
            default              => 'status-netral',
        };
    }
}
