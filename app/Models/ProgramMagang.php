<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Tabel `program_magang` — Program & periode rekrutmen jalur DTI (UC-02).
 */
class ProgramMagang extends Model
{
    protected $table = 'program_magang';

    protected $primaryKey = 'id_program';

    public const STATUS = ['Draft', 'Dipublikasikan', 'Ditutup'];

    protected $fillable = [
        'dibuat_oleh',
        'nama_program',
        'tanggal_buka',
        'tanggal_tutup',
        'tanggal_mulai_magang',
        'tanggal_selesai_magang',
        'kuota',
        'informasi',
        'persyaratan',
        'status_publikasi',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_buka' => 'date',
            'tanggal_tutup' => 'date',
            'tanggal_mulai_magang' => 'date',
            'tanggal_selesai_magang' => 'date',
            'kuota' => 'integer',
        ];
    }

    public function isBuka(): bool
    {
        if ($this->status_publikasi !== 'Dipublikasikan') {
            return false;
        }

        $today = today();
        return $this->tanggal_buka <= $today && $this->tanggal_tutup >= $today;
    }

    /** Calon yang sudah berstatus Diterima; inilah yang mengisi kuota. */
    public function calonDiterima(): HasManyThrough
    {
        return $this->hasManyThrough(CalonPeserta::class, Pengajuan::class, 'id_program', 'id_pengajuan', 'id_program', 'id_pengajuan')
            ->whereHas('keputusanPenerimaan', fn (Builder $q) => $q->where('keputusan', 'Diterima'));
    }

    /** Jumlah kuota terpakai. Untuk daftar, muat dulu dengan withCount('calonDiterima') agar tidak query berulang. */
    public function kuotaTerisi(): int
    {
        return (int) ($this->calon_diterima_count ?? $this->calonDiterima()->count());
    }

    /** Sisa kuota; null = program lama yang kuotanya belum diatur (tidak dibatasi). */
    public function sisaKuota(): ?int
    {
        return $this->kuota === null ? null : max(0, $this->kuota - $this->kuotaTerisi());
    }

    public function kuotaPenuh(): bool
    {
        return $this->sisaKuota() === 0;
    }

    /** Alasan pendaftaran tidak bisa dilakukan; null = boleh mendaftar. */
    public function alasanTidakBisaDaftar(): ?string
    {
        return match (true) {
            ! $this->isBuka() => 'Pendaftaran ditutup.',
            $this->kuotaPenuh() => 'Kuota program magang ini sudah penuh.',
            default => null,
        };
    }

    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'dibuat_oleh', 'id_pegawai');
    }

    public function syaratDokumenProgram(): HasMany
    {
        return $this->hasMany(SyaratDokumenProgram::class, 'id_program', 'id_program');
    }

    public function pengajuan(): HasMany
    {
        return $this->hasMany(Pengajuan::class, 'id_program', 'id_program');
    }
}
