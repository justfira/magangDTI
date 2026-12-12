@php
    $kelas = match ($status) {
        'Disetujui', 'Hadir', 'Selesai' => 'pr-sukses',
        'Menunggu Verifikasi', 'Belum check-out', 'Sudah check-in' => 'pr-tunggu',
        'Ditolak' => 'pr-gagal',
        'SUSULAN', 'KOREKSI', 'Izin', 'Dinas Luar' => 'pr-info',
        default => 'pr-netral',
    };
@endphp
<span class="pr-badge {{ $kelas }}">{{ $label ?? $status }}</span>
