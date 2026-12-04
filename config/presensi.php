<?php

/**
 * Parameter geofence kantor DTI (pengganti tabel lokasi_kantor — kantor hanya satu).
 * Nilai radius & akurasi masih menunggu konfirmasi DTI; ubah di file .env.
 */
return [
    'kantor' => [
        'nama' => env('KANTOR_NAMA', 'Kantor DTI Universitas Andalas'),
        'latitude' => env('KANTOR_LAT', -0.9147),
        'longitude' => env('KANTOR_LONG', 100.4583),
        'radius_meter' => env('KANTOR_RADIUS_METER', 100),
        'batas_akurasi_meter' => env('KANTOR_BATAS_AKURASI_METER', 50),
    ],

    // Laporan dinas luar (tahap 1 presensi susulan): lokasi dicatat sebagai bukti, tidak dibatasi radius kantor.
    'dinas_luar' => [
        'batas_akurasi_meter' => env('DINAS_LUAR_BATAS_AKURASI_METER', 200),
        'maks_foto_kb' => 5120,     // batas di server; foto dari kamera diperkecil di browser sebelum dikirim
    ],
];
