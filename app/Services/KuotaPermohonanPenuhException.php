<?php

namespace App\Services;

use RuntimeException;

/** Dilempar bila jumlah pendaftar dalam form permohonan institusi melebihi kuota aktif. */
class KuotaPermohonanPenuhException extends RuntimeException
{
}
