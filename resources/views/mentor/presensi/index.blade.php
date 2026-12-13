@extends('layouts.app')
@section('judul', 'Presensi Peserta Bimbingan')
@section('konten')
<link rel="stylesheet" href="{{ asset('css/presensi.css') }}">

<div class="judul-aksi">
    <h1>Presensi Peserta Bimbingan</h1>
    <a class="btn btn-garis" href="{{ route('mentor.kehadiran.index') }}">Verifikasi Izin &amp; Susulan</a>
</div>
<p class="redup">Pantau kehadiran peserta bimbingan Anda. Peserta yang belum melakukan presensi tetap ditampilkan.</p>

<div class="kartu">
    <form method="GET" action="{{ route('mentor.presensi.index') }}" class="dua-kolom">
        <label>Tanggal <input type="date" name="tanggal" value="{{ $tanggal->toDateString() }}" required></label>
        <label>Cari peserta <input name="cari" value="{{ $cari }}" maxlength="150" placeholder="Nama atau email peserta"></label>
        <div class="aksi">
            <button class="btn" type="submit">Tampilkan</button>
            <a href="{{ route('mentor.presensi.index') }}">Hari ini / Atur ulang</a>
        </div>
    </form>
</div>

<div class="kartu">
    <h2>{{ $tanggal->translatedFormat('l, d F Y') }}</h2>
    <p class="redup">{{ $peserta->total() }} peserta sesuai filter.</p>
    <div class="pr-tabel pr-tumpuk">
        <table>
            <thead><tr><th>Peserta</th><th>Check-in</th><th>Check-out</th><th>Status</th><th>Sumber</th><th>Keterangan</th></tr></thead>
            <tbody>
            @forelse ($peserta as $baris)
                <tr>
                    <td data-label="Peserta">
                        <b>{{ $baris['peserta']->pengguna->nama_lengkap }}</b>
                        <div class="redup">{{ $baris['peserta']->pengguna->email }}</div>
                        <small class="redup">{{ $baris['peserta']->seksi?->nama_seksi ?? 'Belum ditempatkan' }}</small>
                    </td>
                    <td data-label="Check-in">
                        {{ $baris['masuk']?->format('H:i') ?? '—' }}
                        @if (! $baris['presensi'] && $baris['masuk'])<small class="redup">(diajukan)</small>@endif
                    </td>
                    <td data-label="Check-out">{{ $baris['keluar']?->format('H:i') ?? '—' }}</td>
                    <td data-label="Status">@include('peserta.presensi._badge', ['status' => $baris['status']])</td>
                    <td data-label="Sumber">
                        @if ($baris['presensi'])
                            @include('peserta.presensi._badge', ['status' => $baris['presensi']->sumber])
                        @else — @endif
                    </td>
                    <td data-label="Keterangan">
                        @if ($baris['catatanPulang'])
                            @include('peserta.presensi._pulang_awal', ['presensi' => $baris['catatanPulang']])
                        @endif
                        @if ($baris['pengajuan'])
                            <div><b>{{ $baris['pengajuan']->jenis === 'IZIN' ? 'Izin' : 'Presensi susulan' }}</b> · {{ $baris['pengajuan']->status }}</div>
                            <div>{{ $baris['pengajuan']->alasan }}</div>
                            @if ($baris['pengajuan']->catatan_keputusan)
                                <div class="redup">Catatan mentor: {{ $baris['pengajuan']->catatan_keputusan }}</div>
                            @endif
                        @elseif (! $baris['catatanPulang']?->keperluan_pulang)
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="redup">Tidak ada peserta bimbingan yang sesuai filter.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $peserta->links() }}
    <p class="pr-catatan">Hadir berarti check-in dan check-out lengkap. Susulan yang masih menunggu verifikasi belum dihitung hadir meskipun sudah check-out. “Tidak ada presensi” tidak otomatis berarti alpa. Koreksi jam dilakukan oleh superadmin.</p>
</div>
@endsection
