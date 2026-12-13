@extends('layouts.app')
@section('judul', 'Verifikasi Izin & Presensi Susulan')
@section('konten')
<link rel="stylesheet" href="{{ asset('css/presensi.css') }}">

<h1>Verifikasi Izin &amp; Presensi Susulan</h1>

@php
    $tautan = fn (?string $s, ?string $j) => route('mentor.kehadiran.index', array_filter(['status' => $s, 'jenis' => $j]));
@endphp
<nav class="pr-tab" aria-label="Filter status">
    <a href="{{ $tautan(null, $jenis) }}" class="{{ $status ? '' : 'aktif' }}">Semua ({{ $total }})</a>
    @foreach (\App\Models\PengajuanKehadiran::STATUS as $s)
        <a href="{{ $tautan($s, $jenis) }}" class="{{ $status === $s ? 'aktif' : '' }}">{{ $s }} ({{ $jumlah[$s] ?? 0 }})</a>
    @endforeach
</nav>
<nav class="pr-tab" aria-label="Filter jenis">
    <a href="{{ $tautan($status, null) }}" class="{{ $jenis ? '' : 'aktif' }}">Semua jenis</a>
    <a href="{{ $tautan($status, 'SUSULAN') }}" class="{{ $jenis === 'SUSULAN' ? 'aktif' : '' }}">Presensi susulan</a>
    <a href="{{ $tautan($status, 'IZIN') }}" class="{{ $jenis === 'IZIN' ? 'aktif' : '' }}">Izin</a>
</nav>

@forelse ($pengajuan as $p)
    @php
        $garis = ['Menunggu Verifikasi' => 'pr-garis-tunggu', 'Disetujui' => 'pr-garis-sukses', 'Ditolak' => 'pr-garis-gagal'][$p->status] ?? '';
        $peta = fn ($lat, $lon) => 'https://www.google.com/maps?q='.$lat.','.$lon;
    @endphp
    <article class="kartu pr-pengajuan {{ $garis }}">
        <div class="pr-kepala">
            <h2>{{ $p->pesertaMagang->pengguna->nama_lengkap }}</h2>
            <div>
                @include('peserta.presensi._badge', ['status' => $p->jenis === 'IZIN' ? 'Izin' : 'SUSULAN',
                    'label' => $p->jenis === 'IZIN' ? 'Izin' : 'Presensi susulan'])
                @if ($p->dinasLuarKedaluwarsa())
                    @include('peserta.presensi._badge', ['status' => 'Kedaluwarsa', 'label' => 'Tidak diajukan'])
                @else
                    @include('peserta.presensi._badge', ['status' => $p->status])
                @endif
            </div>
        </div>
        <dl class="pr-meta">
            <dt>Tanggal kegiatan</dt><dd>{{ $p->tanggal_kegiatan->translatedFormat('l, d F Y') }}</dd>
            @if ($p->jenis === 'SUSULAN' && $p->waktu_lapor_dinas)
                <dt>Kegiatan dinas luar</dt><dd>{{ $p->alasan }}</dd>
                <dt>Lapor dinas luar</dt><dd>{{ $p->waktu_lapor_dinas->translatedFormat('d M Y, H:i') }}</dd>
                <dt>Lokasi kegiatan</dt>
                <dd><a href="{{ $peta($p->lat_dinas, $p->long_dinas) }}" target="_blank" rel="noopener">{{ $p->lat_dinas }}, {{ $p->long_dinas }}</a>
                    <span class="redup">(akurasi ± {{ round($p->akurasi_dinas) }} m)</span></dd>
                <dt>Foto bukti</dt>
                <dd><a href="{{ route('mentor.kehadiran.lampiran', $p) }}" target="_blank" rel="noopener">
                    <img class="pr-foto" src="{{ route('mentor.kehadiran.lampiran', $p) }}" alt="Foto bukti dinas luar {{ $p->pesertaMagang->pengguna->nama_lengkap }}" loading="lazy"></a></dd>
                @if ($p->status !== \App\Models\PengajuanKehadiran::DINAS_LUAR)
                    <dt>Kembali ke kantor</dt><dd>{{ $p->waktu_pengajuan->translatedFormat('d M Y, H:i') }}</dd>
                @endif
            @else
                <dt>Diajukan</dt><dd>{{ $p->waktu_pengajuan->translatedFormat('d M Y, H:i') }}</dd>
                <dt>Alasan</dt><dd>{{ $p->alasan }}</dd>
            @endif
            @if ($p->keterangan)<dt>Keterangan</dt><dd>{{ $p->keterangan }}</dd>@endif
            @if ($p->jenis === 'SUSULAN' && $p->status !== \App\Models\PengajuanKehadiran::DINAS_LUAR)
                <dt>Check-out</dt>
                <dd>{{ ($p->status === 'Disetujui' ? $p->presensi?->waktu_checkout : $p->waktu_checkout)?->format('d/m/Y H:i') ?? 'Belum check-out' }}</dd>
                <dt>Catatan pulang</dt>
                <dd>@include('peserta.presensi._pulang_awal', ['presensi' => $p->presensi ?? $p])</dd>
            @endif
            @if ($p->jenis === 'IZIN')
                <dt>Bukti pendukung</dt>
                <dd>@if ($p->path_lampiran)
                        <a href="{{ route('mentor.kehadiran.lampiran', $p) }}" target="_blank" rel="noopener">Lihat lampiran</a>
                    @else <span class="redup">Tidak ada (opsional)</span> @endif</dd>
            @elseif ($p->latitude !== null)
                <dt>Lokasi pengajuan</dt>
                <dd>{{ $p->latitude }}, {{ $p->longitude }} <span class="redup">(kantor DTI, akurasi ± {{ round($p->akurasi_meter) }} m)</span></dd>
            @endif
            @if ($p->catatan_keputusan)<dt>Catatan keputusan</dt><dd>{{ $p->catatan_keputusan }}</dd>@endif
        </dl>

        @if ($p->status === \App\Models\PengajuanKehadiran::DINAS_LUAR)
            <p class="pr-catatan">{{ $p->dinasLuarKedaluwarsa()
                ? 'Peserta tidak mengajukan presensi susulan pada hari itu, sehingga tidak tercatat hadir.'
                : 'Peserta sedang dinas luar. Pengajuan dapat diverifikasi setelah peserta kembali ke kantor DTI dan mengajukan presensi susulan.' }}</p>
        @elseif ($p->status === 'Menunggu Verifikasi')
            <div class="pr-keputusan">
                <form class="form" method="POST" action="{{ route('mentor.kehadiran.setujui', $p) }}">@csrf
                    <label>Catatan (opsional) <textarea name="catatan_keputusan"></textarea></label>
                    <button class="btn">Setujui</button>
                </form>
                <form class="form" method="POST" action="{{ route('mentor.kehadiran.tolak', $p) }}">@csrf
                    <label>Alasan penolakan (wajib) <textarea name="catatan_keputusan"></textarea></label>
                    <button class="btn btn-garis">Tolak</button>
                </form>
            </div>
        @endif
    </article>
@empty
    <div class="kartu"><p class="redup">Tidak ada pengajuan untuk filter ini.</p></div>
@endforelse
{{ $pengajuan->links() }}
@endsection
