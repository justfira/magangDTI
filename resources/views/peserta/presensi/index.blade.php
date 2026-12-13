@extends('layouts.app')
@section('judul', 'Presensi Harian')
@section('konten')
<link rel="stylesheet" href="{{ asset('css/presensi.css') }}">

<div class="judul-aksi">
    <h1>Presensi Harian</h1>
    <div class="aksi">
        <a class="btn btn-garis" href="{{ route('peserta.kehadiran.index') }}">Izin &amp; Presensi Susulan</a>
    </div>
</div>

@php
    $dinasLuar = $susulan?->status === \App\Models\PengajuanKehadiran::DINAS_LUAR ? $susulan : null;
    $susulanMenunggu = $susulan?->status === 'Menunggu Verifikasi' ? $susulan : null;
    $status = match (true) {
        ! $hariIni && $dinasLuar => 'Dinas Luar',
        ! $hariIni && $susulan => 'Menunggu Verifikasi',
        ! $hariIni => 'Belum check-in',
        $hariIni->belumCheckout() => 'Sudah check-in',
        default => 'Hadir',
    };
@endphp

<div class="kartu">
    <div class="pr-hari-ini">
        <div>
            <p class="pr-tanggal">{{ today()->translatedFormat('l, d F Y') }}</p>
            <p class="redup">Jadwal magang: {{ config('presensi.jam_masuk') }}–{{ $jamPulang }} (waktu server)</p>
            <p class="pr-jam" id="pr-jam" data-server="{{ now()->timestamp * 1000 }}">{{ now()->format('H:i:s') }}</p>
            <div class="pr-ringkas">
                <div><span>Status</span>@include('peserta.presensi._badge', ['status' => $status])</div>
                <div><span>Check-in{{ $susulanMenunggu ? ' (diajukan)' : '' }}</span><b>{{ ($hariIni?->waktu_checkin ?? $susulanMenunggu?->waktu_pengajuan)?->format('H:i') ?? '--:--' }}</b></div>
                <div><span>Check-out</span><b>{{ ($hariIni?->waktu_checkout ?? $susulanMenunggu?->waktu_checkout)?->format('H:i') ?? '--:--' }}</b></div>
                @if ($hariIni && $hariIni->sumber !== 'REGULER')
                    <div><span>Sumber</span>@include('peserta.presensi._badge', ['status' => $hariIni->sumber])</div>
                @endif
            </div>
        </div>

        @unless ($alasanTidakBoleh)
            <div>
                @if (! $hariIni && $dinasLuar)
                    <a class="pr-tombol-besar pr-tombol-masuk pr-tombol-tautan" href="{{ route('peserta.kehadiran.create', ['jenis' => 'SUSULAN']) }}">Presensi Susulan<small>Sudah kembali?</small></a>
                @elseif (! $hariIni && ! $susulan && ! $diLuarJam)
                    <form method="POST" action="{{ route('peserta.presensi.checkin') }}" data-butuh-lokasi>@csrf
                        <button class="pr-tombol-besar pr-tombol-masuk">Check-in<small>Masuk</small></button>
                    </form>
                @elseif ($hariIni?->belumCheckout() || ($susulanMenunggu && ! $susulanMenunggu->waktu_checkout))
                    @include('peserta.presensi._checkout')
                @endif
            </div>
        @endunless
    </div>

    @if ($dinasLuar && ! $alasanTidakBoleh)
        <div class="alert alert-info" style="margin-top:16px"><span>Anda melapor dinas luar pukul {{ $dinasLuar->waktu_lapor_dinas->format('H:i') }}.
            Setelah kembali ke kantor DTI hari ini, ajukan <a href="{{ route('peserta.kehadiran.create', ['jenis' => 'SUSULAN']) }}">presensi susulan</a>
            (bukan check-in biasa).</span></div>
    @elseif ($susulan && ! $alasanTidakBoleh)
        <div class="alert alert-info" style="margin-top:16px"><span>Presensi susulan Anda hari ini sedang menunggu verifikasi mentor.
            Lihat statusnya di <a href="{{ route('peserta.kehadiran.index') }}">riwayat pengajuan</a>.</span></div>
        <div class="alert alert-info">{{ $susulanMenunggu?->waktu_checkout ? 'Check-out sudah tercatat. Kehadiran akan dihitung setelah mentor menyetujui.' : 'Tetap lakukan check-out dari kantor saat pulang, meskipun mentor belum memverifikasi.' }}</div>
    @elseif ($hariIni?->dariSusulan() && $hariIni->belumCheckout())
        <div class="alert alert-info" style="margin-top:16px">Presensi susulan sudah disetujui. Anda wajib check-out dari kantor saat pulang agar dihitung sebagai hari hadir.</div>
    @elseif (! $hariIni && $diLuarJam && ! $alasanTidakBoleh)
        <div class="alert alert-info" style="margin-top:16px">{{ $diLuarJam }}</div>
    @endif
    @if ($hariIni || $susulanMenunggu)
        @include('peserta.presensi._pulang_awal', ['presensi' => $hariIni ?? $susulanMenunggu])
    @endif
    @if ($alasanTidakBoleh)
        <div class="alert alert-info" style="margin-top:16px">{{ $alasanTidakBoleh }}</div>
    @else
        @include('peserta.presensi._lokasi')
    @endif
</div>

<div class="kartu">
    <h2>Riwayat {{ today()->translatedFormat('F Y') }}</h2>
    <div class="pr-tabel pr-tumpuk">
        <table>
            <thead><tr><th>Tanggal</th><th>Check-in</th><th>Check-out</th><th>Sumber</th><th>Keterangan</th></tr></thead>
            <tbody>
            @forelse ($riwayat as $p)
                <tr>
                    <td data-label="Tanggal">{{ $p->tanggal->translatedFormat('D, d M') }}</td>
                    <td data-label="Check-in">{{ $p->waktu_checkin?->format('H:i') ?? '—' }}</td>
                    <td data-label="Check-out">{{ $p->waktu_checkout?->format('H:i') ?? '—' }}</td>
                    <td data-label="Sumber">@include('peserta.presensi._badge', ['status' => $p->sumber])</td>
                    <td data-label="Keterangan">
                        @include('peserta.presensi._badge', ['status' => $p->belumCheckout() ? 'Belum check-out' : 'Hadir'])
                        @include('peserta.presensi._pulang_awal', ['presensi' => $p])
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="redup">Belum ada presensi bulan ini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
(function () {
    const el = document.getElementById('pr-jam');
    const selisih = Number(el.dataset.server) - Date.now();
    const dua = (n) => String(n).padStart(2, '0');
    setInterval(() => {
        const t = new Date(Date.now() + selisih);
        el.textContent = `${dua(t.getHours())}:${dua(t.getMinutes())}:${dua(t.getSeconds())}`;
    }, 1000);
})();
</script>
@endsection
