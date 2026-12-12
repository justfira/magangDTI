<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tugas extends Model
{
    protected $table = 'tugas';

    protected $primaryKey = 'id_tugas';

    const UPDATED_AT = null;
    public const STATUS = ['Ditugaskan', 'Diserahkan', 'Perlu Perbaikan', 'Selesai'];

    protected $fillable = [
        'id_peserta_magang',
        'judul',
        'deskripsi',
        'tenggat',
        'jumlah_progres',
        'judul_progres',
        'status',
        'nilai',
        'catatan_nilai',
        'path_dokumen',
    ];

    protected function casts(): array
    {
        return [
            'tenggat' => 'datetime',
            'jumlah_progres' => 'integer',
            'judul_progres' => 'array',
            'nilai' => 'float',
        ];
    }

    public function pesertaMagang(): BelongsTo
    {
        return $this->belongsTo(PesertaMagang::class, 'id_peserta_magang', 'id_peserta_magang');
    }

    public function progresTugas(): HasMany
    {
        return $this->hasMany(ProgresTugas::class, 'id_tugas', 'id_tugas')->orderBy('urutan', 'asc');
    }

    public function progresTerakhir(): ?ProgresTugas
    {
        if ($this->relationLoaded('progresTugas')) {
            return $this->progresTugas->sortByDesc('urutan')->first();
        }

        return $this->progresTugas()->reorder('urutan', 'desc')->first();
    }

    public function urutanProgresTerakhir(): int
    {
        return (int) ($this->progresTugas()->max('urutan') ?? 0);
    }

    public function urutanProgresBerikutnya(): int
    {
        return $this->urutanProgresTerakhir() + 1;
    }

    public function apakahBolehKirimProgres(): bool
    {
        return in_array($this->status, ['Ditugaskan', 'Perlu Perbaikan'], true);
    }

    public function apakahMelewatiTenggat(): bool
    {
        if (in_array($this->status, ['Selesai', 'Diserahkan'], true)) {
            return false;
        }

        return $this->tenggat !== null && now()->isAfter($this->tenggat);
    }

    public function judulProgresKe(int $urutan): string
    {
        $daftar = $this->judul_progres ?? [];
        return !empty($daftar[$urutan - 1]) ? $daftar[$urutan - 1] : "Progres ke-{$urutan}";
    }
}
