@extends('layouts.app')
@section('judul', 'Izin & Presensi Susulan')
@section('konten')
<link rel="stylesheet" href="{{ asset('css/presensi.css') }}">

<div class="judul-aksi">
    <h1>Izin &amp; Presensi Susulan</h1>
    <div class="aksi">
        <a class="btn btn-garis" href="{{ route('peserta.kehadiran.create', ['jenis' => 'SUSULAN']) }}">+ Dinas Luar / Presensi Susulan</a>
        <a class="btn" href="{{ route('peserta.kehadiran.create', ['jenis' => 'IZIN']) }}">+ Ajukan Izin</a>
    </div>
</div>

@if ($informasiHariIni)
    <div class="alert alert-info">{{ $informasiHariIni }} Izin untuk tanggal lain tetap dapat diajukan.</div>
@endif

<div class="kartu">
    <div class="pr-tabel pr-tumpuk">
        <table>
            <thead><tr><th>Tanggal</th><th>Jenis</th><th>Alasan</th><th>Status</th><th>Catatan Mentor</th></tr></thead>
            <tbody>
            @forelse ($pengajuan as $p)
                <tr>
                    <td data-label="Tanggal">{{ $p->tanggal_kegiatan->translatedFormat('D, d M Y') }}</td>
                    <td data-label="Jenis">@include('peserta.presensi._badge', ['status' => $p->jenis === 'IZIN' ? 'Izin' : 'SUSULAN',
                        'label' => $p->jenis === 'IZIN' ? 'Izin' : 'Presensi susulan'])</td>
                    <td data-label="Alasan">{{ \Illuminate\Support\Str::limit($p->alasan, 80) }}</td>
                    <td data-label="Status">
                        @if ($p->dinasLuarKedaluwarsa())
                            @include('peserta.presensi._badge', ['status' => 'Kedaluwarsa', 'label' => 'Tidak diajukan'])
                        @else
                            @include('peserta.presensi._badge', ['status' => $p->status])
                        @endif
                        @if ($p->status === \App\Models\PengajuanKehadiran::DINAS_LUAR && $p->tanggal_kegiatan->isToday())
                            <div><a href="{{ route('peserta.kehadiran.create', ['jenis' => 'SUSULAN']) }}">Sudah kembali? Ajukan presensi susulan</a></div>
                        @endif
                        @if ($p->jenis === 'SUSULAN' && $p->status === 'Menunggu Verifikasi')
                            <div class="redup">{{ $p->waktu_checkout ? 'Check-out: '.$p->waktu_checkout->format('H:i') : 'Belum check-out' }}</div>
                            @if ($p->tanggal_kegiatan->isToday() && ! $p->waktu_checkout)
                                <a href="{{ route('peserta.presensi.index') }}">Check-out saat pulang</a>
                            @endif
                        @endif
                    </td>
                    <td data-label="Catatan mentor">{{ $p->catatan_keputusan ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="redup">Belum ada pengajuan. Ajukan izin jika tidak dapat hadir. Jika hari ini Anda bertugas
                    di luar kantor, lapor dinas luar dari lokasi kegiatan lalu ajukan presensi susulan setelah kembali ke kantor.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $pengajuan->links() }}
</div>
@endsection
