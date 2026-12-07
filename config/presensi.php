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

    // Lokasi presensi tambahan selain kantor DTI, format "Nama|lat|long|radius;Nama 2|lat|long" (radius opsional).
    // Kosong = hanya kantor DTI. Isi di .env masing-masing, jangan menaruh koordinat pribadi di repo.
    'lokasi_tambahan' => env('PRESENSI_LOKASI_TAMBAHAN', ''),

    // Hari & jam presensi (nilai menunggu konfirmasi DTI). Hari: 1 = Senin ... 7 = Minggu (ISO).
    'hari_kerja' => array_map('intval', explode(',', (string) env('PRESENSI_HARI_KERJA', '1,2,3,4,5'))),
    'jam_mulai' => env('PRESENSI_JAM_MULAI', '06:00'),      // check-in, lapor dinas luar & presensi susulan paling awal
    'jam_selesai' => env('PRESENSI_JAM_SELESAI', '18:00'),  // ... dan paling akhir; check-out tetap bisa sampai akhir hari

    // Laporan dinas luar (tahap 1 presensi susulan): lokasi dicatat sebagai bukti, tidak dibatasi radius kantor.
    'dinas_luar' => [
        'batas_akurasi_meter' => env('DINAS_LUAR_BATAS_AKURASI_METER', 200),
        'maks_foto_kb' => 5120,     // batas di server; foto dari kamera diperkecil di browser sebelum dikirim
    ],
];
