<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Tabel `pengajuan_kehadiran` — Pengajuan IZIN atau presensi SUSULAN, diverifikasi mentor peserta (UC-09, UC-11).
 */
class PengajuanKehadiran extends Model
{
    protected $table = 'pengajuan_kehadiran';

    protected $primaryKey = 'id_pengajuan_kehadiran';

    public $timestamps = false;
    public const JENIS = ['IZIN', 'SUSULAN'];
    /** Izin selalu sehari penuh (datang terlambat/pulang cepat cukup lewat jam check-in/check-out). 'Sebagian' hanya untuk data lama. */
    public const JENIS_IZIN = ['Penuh'];
    /** 'Dinas Luar' = tahap 1 presensi susulan: peserta sudah melapor dari lokasi kegiatan, belum kembali ke kantor. */
    public const DINAS_LUAR = 'Dinas Luar';
    public const STATUS = ['Dinas Luar', 'Menunggu Verifikasi', 'Disetujui', 'Ditolak'];

    protected $fillable = [
        'id_peserta_magang',
        'jenis',
        'tanggal_kegiatan',
        'jenis_izin',
        'alasan',
        'keterangan',
        'path_lampiran',
        'latitude',
        'longitude',
        'akurasi_meter',
        'lat_dinas',
        'long_dinas',
        'akurasi_dinas',
        'waktu_lapor_dinas',
        'waktu_pengajuan',
        'status',
        'catatan_keputusan',
        'waktu_keputusan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_kegiatan' => 'date',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'akurasi_meter' => 'decimal:2',
            'lat_dinas' => 'decimal:7',
            'long_dinas' => 'decimal:7',
            'akurasi_dinas' => 'decimal:2',
            'waktu_lapor_dinas' => 'datetime',
            'waktu_pengajuan' => 'datetime',
            'waktu_keputusan' => 'datetime'
        ];
    }

    /** Laporan dinas luar yang tidak dilanjutkan menjadi presensi susulan sampai hari berganti. */
    public function dinasLuarKedaluwarsa(): bool
    {
        return $this->status === self::DINAS_LUAR && $this->tanggal_kegiatan->lt(today());
    }

    public function pesertaMagang(): BelongsTo
    {
        return $this->belongsTo(PesertaMagang::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function presensi(): HasOne
    {
        return $this->hasOne(Presensi::class, 'id_pengajuan_kehadiran', 'id_pengajuan_kehadiran');
    }
}
