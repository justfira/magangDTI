<?php

namespace App\Http\Controllers\Mentor;

use App\Http\Controllers\Controller;
use App\Models\PengajuanKehadiran;
use App\Models\PesertaMagang;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PresensiBimbinganController extends Controller
{
    public function index(Request $request): View
    {
        $mentor = $this->pegawaiLogin();
        abort_unless($mentor, 403, 'Data pegawai mentor belum tersedia.');
        $data = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'cari' => ['nullable', 'string', 'max:150'],
        ]);
        $tanggal = ! empty($data['tanggal']) ? Carbon::createFromFormat('!Y-m-d', $data['tanggal']) : today();
        $cari = trim($data['cari'] ?? '');

        $peserta = PesertaMagang::where('id_mentor', $mentor->id_pegawai)
            ->with([
                'pengguna', 'seksi',
                'presensi' => fn ($q) => $q->whereDate('tanggal', $tanggal),
                'pengajuanKehadiran' => fn ($q) => $q->whereDate('tanggal_kegiatan', $tanggal)->latest('id_pengajuan_kehadiran'),
            ])
            ->when($cari !== '', fn ($q) => $q->whereHas('pengguna', fn ($u) => $u
                ->where(fn ($nama) => $nama->where('nama_lengkap', 'like', '%'.$cari.'%')->orWhere('email', 'like', '%'.$cari.'%'))))
            ->orderBy('id_peserta_magang')->paginate(20)->withQueryString();

        $peserta->through(function (PesertaMagang $peserta) use ($tanggal) {
            $presensi = $peserta->presensi->first();
            $pengajuan = $peserta->pengajuanKehadiran->firstWhere('status', '!=', 'Ditolak')
                ?? $peserta->pengajuanKehadiran->first();
            $susulan = $pengajuan?->jenis === 'SUSULAN' && $pengajuan->status === 'Menunggu Verifikasi'
                ? $pengajuan : null;
            $status = match (true) {
                $presensi !== null => $presensi->waktu_checkin && $presensi->waktu_checkout ? 'Hadir' : 'Belum check-out',
                $pengajuan?->status === PengajuanKehadiran::DINAS_LUAR => $tanggal->lt(today()) ? 'Dinas luar tidak dilanjutkan' : 'Dinas Luar',
                $pengajuan?->status === 'Menunggu Verifikasi' => 'Menunggu Verifikasi',
                $pengajuan?->jenis === 'IZIN' && $pengajuan->status === 'Disetujui' => 'Izin disetujui',
                $pengajuan?->status === 'Ditolak' => 'Pengajuan ditolak',
                $pengajuan?->status === 'Disetujui' => 'Presensi susulan belum tercatat',
                $tanggal->lt($peserta->tanggal_mulai) || $tanggal->gt($peserta->tanggal_selesai) => 'Di luar periode magang',
                $tanggal->gt(today()) => 'Belum waktunya presensi',
                $tanggal->isToday() => 'Belum check-in',
                default => 'Tidak ada presensi',
            };

            return [
                'peserta' => $peserta, 'presensi' => $presensi, 'pengajuan' => $pengajuan, 'status' => $status,
                'masuk' => $presensi?->waktu_checkin ?? $susulan?->waktu_pengajuan,
                'keluar' => $presensi?->waktu_checkout ?? $susulan?->waktu_checkout,
                'catatanPulang' => $presensi ?? $susulan,
            ];
        });

        return view('mentor.presensi.index', compact('peserta', 'tanggal', 'cari'));
    }
}
