<?php

namespace App\Services;

/**
 * Validasi lokasi presensi (UC-08, UC-09). Titik, radius, dan batas akurasi kantor DTI
 * diambil dari config/presensi.php (.env), bukan dari tabel.
 * Area kantor DTI bisa terdiri dari beberapa titik (KANTOR_TITIK_LAIN), dan bisa ditambah lokasi lain lewat PRESENSI_LOKASI_TAMBAHAN
 * (mis. lokasi uji coba di laptop pengembang).
 */
class GeofenceService
{
    /** Jarak dua koordinat dalam meter (rumus haversine). */
    public function jarakMeter(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /**
     * Semua lokasi yang sah untuk presensi: titik utama kantor DTI, titik lain di area kantor (KANTOR_TITIK_LAIN),
     * dan lokasi tambahan (PRESENSI_LOKASI_TAMBAHAN). Format keduanya: "Nama|lat|long|radius;Nama 2|lat|long" (radius opsional, bawaan = radius kantor).
     *
     * @return list<array{nama: string, latitude: float, longitude: float, radius_meter: float}>
     */
    public function lokasiPresensi(): array
    {
        $kantor = config('presensi.kantor');
        $daftar = [[
            'nama' => (string) $kantor['nama'],
            'latitude' => (float) $kantor['latitude'],
            'longitude' => (float) $kantor['longitude'],
            'radius_meter' => (float) $kantor['radius_meter'],
        ]];

        $semuaBaris = explode(';', config('presensi.kantor.titik_lain').';'.config('presensi.lokasi_tambahan'));
        foreach ($semuaBaris as $baris) {
            $bagian = array_map('trim', explode('|', $baris));
            if (count($bagian) < 3 || ! is_numeric($bagian[1]) || ! is_numeric($bagian[2])) {
                continue;                                                    // baris kosong / salah tulis diabaikan
            }
            $daftar[] = [
                'nama' => $bagian[0] !== '' ? $bagian[0] : 'Lokasi tambahan',
                'latitude' => (float) $bagian[1],
                'longitude' => (float) $bagian[2],
                'radius_meter' => isset($bagian[3]) && is_numeric($bagian[3]) ? (float) $bagian[3] : (float) $kantor['radius_meter'],
            ];
        }

        return $daftar;
    }

    /**
     * Lokasi presensi yang paling dekat (diukur dari tepi radiusnya).
     *
     * @return array{lokasi: array{nama: string, latitude: float, longitude: float, radius_meter: float}, jarak: float, di_dalam: bool}
     */
    public function terdekat(float $lat, float $lon): array
    {
        $hasil = null;
        foreach ($this->lokasiPresensi() as $lokasi) {
            $jarak = $this->jarakMeter($lat, $lon, $lokasi['latitude'], $lokasi['longitude']);
            if (! $hasil || $jarak - $lokasi['radius_meter'] < $hasil['jarak'] - $hasil['lokasi']['radius_meter']) {
                $hasil = ['lokasi' => $lokasi, 'jarak' => $jarak];
            }
        }
        $hasil['di_dalam'] = $hasil['jarak'] <= $hasil['lokasi']['radius_meter'];

        return $hasil;
    }

    /** @return array{valid: bool, jarak: float, pesan: string} */
    public function periksa(float $lat, float $lon, float $akurasi): array
    {
        $terdekat = $this->terdekat($lat, $lon);

        if ($akurasi > (float) config('presensi.kantor.batas_akurasi_meter')) {
            return ['valid' => false, 'jarak' => $terdekat['jarak'], 'pesan' => 'Akurasi lokasi terlalu rendah, coba lagi di area terbuka.'];
        }
        if (! $terdekat['di_dalam']) {
            return ['valid' => false, 'jarak' => $terdekat['jarak'], 'pesan' => 'Lokasi Anda berada di luar radius kantor DTI.'];
        }

        return ['valid' => true, 'jarak' => $terdekat['jarak'], 'pesan' => 'Lokasi valid ('.$terdekat['lokasi']['nama'].').'];
    }
}
