<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DokumenPengajuan extends Model
{
    protected $table = 'dokumen_pengajuan';

    protected $primaryKey = 'id_dokumen';

    public $timestamps = false;
    public const HASIL = ['Sesuai', 'Tidak Sesuai'];

    public const MAKS_UKURAN_KB = 2048;
    public const MIMES_DOKUMEN = 'pdf';
    public const MIMES_FOTO = 'jpg,jpeg,png';

    public static function isSyaratFoto(string $namaSyarat): bool
    {
        return (bool) preg_match('/foto/i', $namaSyarat);
    }

    public static function getMimesUntukSyarat(string $namaSyarat): string
    {
        return self::isSyaratFoto($namaSyarat) ? self::MIMES_FOTO : self::MIMES_DOKUMEN;
    }

    public static function getDeskripsiFormat(string $namaSyarat): string
    {
        return self::isSyaratFoto($namaSyarat) ? 'JPG, JPEG, atau PNG (maks. 2 MB)' : 'PDF (maks. 2 MB)';
    }

    protected $fillable = [
        'id_pengajuan',
        'id_syarat',
        'jenis_dokumen',
        'nama_berkas',
        'path_berkas',
        'ukuran_bytes',
        'uploaded_at',
        'hasil_pemeriksaan',
        'catatan_pemeriksaan',
    ];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime'
        ];
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(Pengajuan::class, 'id_pengajuan', 'id_pengajuan');
    }

    public function syarat(): BelongsTo
    {
        return $this->belongsTo(SyaratDokumenProgram::class, 'id_syarat', 'id_syarat');
    }
}
