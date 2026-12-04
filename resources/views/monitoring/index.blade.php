@extends('layouts.app')
@section('judul', 'Monitoring Program Magang')
@push('css')
<style>
    .tabel-gulir { overflow-x: auto; }
    .kartu-tabel > nav { padding: 4px 22px 18px; }
    .tabel-gulir table { min-width: 840px; }
    .tabel-rapi th, .tabel-rapi td { padding: 16px 11px; vertical-align: top; }
    .tabel-rapi td { line-height: 1.5; overflow-wrap: break-word; }
    .tabel-rapi .status { font-size: 12px; padding: 3px 9px; gap: 6px; white-space: nowrap; }
    .tabel-rapi .btn, .tabel-rapi .tanggal { white-space: nowrap; }
    .tabel-rapi .tumpuk { display: grid; gap: 7px; justify-items: start; }
    .tabel-gulir table.tabel-angka { min-width: 620px; }
    .ringkasan-monitoring { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .isi-kartu { padding: 0 22px; }
    .isi-kartu .form label { max-width: 320px; }
    @media (max-width: 1000px) { .ringkasan-monitoring { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; } }
</style>
@endpush
@section('konten')
<div class="kepala-halaman">
    <h1>Monitoring Program Magang</h1>
    <p class="sub-judul">
        {{ now()->translatedFormat('l, d F Y') }} ·
        {{ $cakupanKasi ? 'Seksi '.($daftarSeksi->first()?->nama_seksi ?? '-') : 'Semua seksi' }} · hanya-baca
    </p>
</div>

<div class="grid-kartu ringkasan-monitoring">
    @foreach ($ringkasan as $label => $nilai)
        <div class="kartu angka">
            <div class="nilai">{{ $nilai }}</div>
            <div class="label">{{ $label }}</div>
        </div>
    @endforeach
</div>

<div class="kartu kartu-tabel">
    <div class="kartu-kepala"><h2>Peserta per Seksi</h2></div>
    @if (empty($perSeksi))
        <p class="redup isi-kartu">Belum ada data seksi.</p>
    @else
        <div class="tabel-wadah tabel-gulir">
        <table class="tabel-rapi tabel-angka">
            <thead>
                <tr><th>Seksi</th>@foreach ($daftarStatus as $s)<th>{{ $s }}</th>@endforeach<th>Total</th></tr>
            </thead>
            <tbody>
            @foreach ($perSeksi as $baris)
                <tr>
                    <td>{{ $baris['nama'] }}</td>
                    @foreach ($daftarStatus as $s)<td>{{ $baris['jumlah'][$s] }}</td>@endforeach
                    <td><b>{{ array_sum($baris['jumlah']) }}</b></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</div>

<div class="kartu kartu-tabel">
    <div class="kartu-kepala"><h2>Daftar Peserta</h2></div>

    <div class="isi-kartu">
    <div class="tab-bar">
        <a class="tab {{ $filterStatus === null ? 'aktif' : '' }}" href="{{ route('monitoring', array_filter(['seksi' => $filterSeksi])) }}">Semua status</a>
        @foreach ($daftarStatus as $s)
            <a class="tab {{ $filterStatus === $s ? 'aktif' : '' }}" href="{{ route('monitoring', array_filter(['seksi' => $filterSeksi, 'status' => $s])) }}">{{ $s }}</a>
        @endforeach
    </div>

    @unless ($cakupanKasi)
        <form class="form" method="GET" action="{{ route('monitoring') }}">
            @if ($filterStatus)<input type="hidden" name="status" value="{{ $filterStatus }}">@endif
            <label>Seksi
                <select name="seksi" onchange="this.form.submit()">
                    <option value="">Semua seksi</option>
                    @foreach ($daftarSeksi as $s)
                        <option value="{{ $s->id_seksi }}" @selected($filterSeksi === $s->id_seksi)>{{ $s->nama_seksi }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><div class="aksi"><button class="btn btn-garis btn-kecil">Terapkan</button></div></noscript>
        </form>
    @endunless
    </div>

    @if ($peserta->isEmpty())
        <div class="kosong">
            <b>Belum ada data peserta</b>
            Tidak ada peserta yang sesuai dengan filter ini.
        </div>
    @else
        <div class="tabel-wadah tabel-gulir">
        <table class="tabel-rapi">
            <thead>
                <tr><th>Peserta</th><th>Mentor</th><th>Periode</th><th>Status</th><th>Presensi</th><th>Penyelesaian</th></tr>
            </thead>
            <tbody>
            @foreach ($peserta as $p)
                <tr>
                    <td>
                        <b>{{ $p->pengguna?->nama_lengkap ?? '-' }}</b><br>
                        <small class="redup">{{ $p->seksi?->nama_seksi ?? 'Seksi belum ditetapkan' }}</small>
                    </td>
                    <td>{{ $p->mentor?->pengguna?->nama_lengkap ?? 'Belum ditetapkan' }}</td>
                    <td>
                        <span class="tanggal">{{ $p->tanggal_mulai?->format('d/m/Y') ?? '-' }} –</span><br>
                        <span class="tanggal">{{ $p->tanggal_selesai?->format('d/m/Y') ?? '-' }}</span>
                    </td>
                    <td>
                        <span class="status {{ match ($p->status_magang) { 'Aktif' => 'status-info', 'Selesai' => 'status-sukses', 'Dihentikan' => 'status-gagal', default => 'status-netral' } }}">{{ $p->status_magang }}</span>
                    </td>
                    <td>
                        <div class="tumpuk">
                            <span class="tanggal"><span class="redup">Hari hadir</span> {{ $p->hadir_periode_count }} hari</span>
                            <span class="tanggal"><span class="redup">Hari ini</span>
                                @if ($p->status_magang !== 'Aktif')
                                    <span class="redup">-</span>
                                @elseif ($p->hadir_hari_ini)
                                    <span class="status status-sukses">Sudah</span>
                                @else
                                    <span class="status status-peringatan">Belum</span>
                                @endif
                            </span>
                        </div>
                    </td>
                    <td>@include('kepala-seksi.penyelesaian._status', ['penyelesaian' => $p->penyelesaianMagang->first()])</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        {{ $peserta->links() }}
    @endif
</div>
<p class="petunjuk">Hari hadir = jumlah hari dalam periode magang dengan presensi lengkap (check-in dan check-out), susulan, atau koreksi. Presensi hari ini hanya ditampilkan untuk peserta berstatus Aktif.</p>
@endsection
