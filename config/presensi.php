<?php

return [
    'kantor' => [
        'nama' => env('KANTOR_NAMA', 'Kantor DTI Universitas Andalas'),
        'latitude' => env('KANTOR_LAT', -0.9134875),
        'longitude' => env('KANTOR_LONG', 100.4603281),
        'radius_meter' => env('KANTOR_RADIUS_METER', 100),
        'batas_akurasi_meter' => env('KANTOR_BATAS_AKURASI_METER', 100),
        'titik_lain' => env('KANTOR_TITIK_LAIN', 'Parkiran DTI|-0.9136875|100.4605156|100;Perpustakaan Unand|-0.9133625|100.4604219|100'),
    ],

    'lokasi_tambahan' => env('PRESENSI_LOKASI_TAMBAHAN', ''),

    'hari_kerja' => array_map('intval', explode(',', (string) env('PRESENSI_HARI_KERJA', '1,2,3,4,5'))),
    'jam_mulai' => env('PRESENSI_JAM_MULAI', '06:00'),
    'jam_selesai' => env('PRESENSI_JAM_SELESAI', '18:00'),
    'jam_pulang' => env('PRESENSI_JAM_PULANG', '16:00'),
    'jam_masuk' => env('PRESENSI_JAM_MASUK', '08:00'),

    'dinas_luar' => [
        'batas_akurasi_meter' => env('DINAS_LUAR_BATAS_AKURASI_METER', 200),
        'maks_foto_kb' => 5120,
    ],
];
