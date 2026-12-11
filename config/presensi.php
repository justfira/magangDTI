<?php

/**
 * Parameter geofence kantor DTI (pengganti tabel lokasi_kantor — kantor hanya satu).
 * Lingkaran presensi: diameter 200 m (radius 100 m), akurasi GPS maksimal 100 m.
 * Nilai di bawah dapat dikonfigurasi melalui .env pada tiap lingkungan.
 */
return [
    'kantor' => [
        'nama' => env('KANTOR_NAMA', 'Kantor DTI Universitas Andalas'),
        // titik utama: Gedung DTI Unand (Plus Code 3FP6+J44), Limau Manis
        'latitude' => env('KANTOR_LAT', -0.9134875),
        'longitude' => env('KANTOR_LONG', 100.4603281),
        // Radius diukur dari pusat ke tepi; diameter lingkaran = 2 x radius.
        'radius_meter' => env('KANTOR_RADIUS_METER', 100),
        'batas_akurasi_meter' => env('KANTOR_BATAS_AKURASI_METER', 100),
        // titik lain di area kantor DTI (gedung DTI bergabung dengan perpustakaan), format "Nama|lat|long|radius;..."
        'titik_lain' => env('KANTOR_TITIK_LAIN', 'Parkiran DTI|-0.9136875|100.4605156|100;Perpustakaan Unand|-0.9133625|100.4604219|100'),
    ],

    // Lokasi presensi tambahan di luar area kantor DTI (mis. lokasi uji coba), format "Nama|lat|long|radius;Nama 2|lat|long" (radius opsional).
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
