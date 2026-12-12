<?php

namespace App\Support;

final class Peran
{
    public const SUPERADMIN = 'SUPERADMIN';
    public const MENTOR = 'MENTOR';
    public const KEPALA_SEKSI = 'KEPALA_SEKSI';
    public const DIREKTUR = 'DIREKTUR';
    public const PESERTA = 'PESERTA';

    public const PEGAWAI = [self::SUPERADMIN, self::MENTOR, self::KEPALA_SEKSI, self::DIREKTUR];
}
