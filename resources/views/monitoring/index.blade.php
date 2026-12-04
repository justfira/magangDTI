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

    /* Rekap presensi per peserta: chip H/I/T/A + persentase + bar. */
    .rekap { display: grid; gap: 8px; min-width: 200px; }
    .rekap-chip { display: flex; flex-wrap: wrap; gap: 5px; }
    .rekap-chip span {
        display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; border-radius: 999px;
        font-size: 11.5px; font-weight: 600; border: 1px solid; white-space: nowrap; cursor: help;
    }
    .rekap-chip .h { background: #E3F4E9; color: var(--sukses, #037A3B); border-color: rgba(3, 122, 59, .25); }
    .rekap-chip .i { background: #E4F0EF; color: var(--info, #0E6E63); border-color: rgba(14, 110, 99, .25); }
    .rekap-chip .t { background: #FBF3CD; color: var(--peringatan); border-color: rgba(205, 175, 20, .45); }
    .rekap-chip .a { background: #FBEAEA; color: var(--gagal, #B23A3A); border-color: rgba(178, 58, 58, .25); }
    .rekap-persen { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
    .rekap-persen b { font-size: 15px; font-variant-numeric: tabular-nums; }
    .rekap-persen b.baik { color: var(--sukses, #037A3B); }
    .rekap-persen b.cukup { color: var(--peringatan); }
    .rekap-persen b.kurang { color: var(--gagal, #B23A3A); }
    .rekap-bar { height: 6px; border-radius: 999px; background: var(--olive-muda); overflow: hidden; }
    .rekap-bar > span { display: block; height: 100%; border-radius: inherit; background: var(--utama); }
    .rekap-bar > span.cukup { background: #D9B51F; }
    .rekap-bar > span.kurang { background: var(--gagal, #B23A3A); }
    .rekap small { font-size: 12px; color: var(--redup); }
    .rekap .hari-ini { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--redup); }
    .legenda-rekap { display: flex; flex-wrap: wrap; gap: 6px 14px; align-items: center; }
</style>
@endpush
@section('konten')
<div class="kepala-halaman">
    <h1>Monitoring Program Magang</h1>
    <p class="sub-judul">
        {{ now()->translatedFormat('l, d F Y') }} ·
        {{ $cakupanKasi ? 'Seksi '.($daftarSeksi->first()?->nama_seksi ?? '-') : 'Semua seksi' }}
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
                        @php
                            $r = $p->rekap_presensi;
                            $tingkat = $r['persen'] === null ? '' : ($r['persen'] >= 80 ? 'baik' : ($r['persen'] >= 60 ? 'cukup' : 'kurang'));
                        @endphp
                        <div class="rekap">
                            <div class="rekap-chip">
                                <span class="h" title="Hadir (presensi lengkap atau susulan)">H {{ $r['hadir'] }}</span>
                                <span class="i" title="Izin disetujui mentor">I {{ $r['izin'] }}</span>
                                <span class="t" title="Check-in tanpa check-out (belum dikoreksi)">T {{ $r['tanpa_checkout'] }}</span>
                                <span class="a" title="Alpa: hari kerja tanpa catatan presensi atau izin">A {{ $r['alpa'] }}</span>
                            </div>
                            @if ($r['persen'] === null)
                                <small>Belum ada hari kerja yang berjalan</small>
                            @else
                                <div class="rekap-persen">
                                    <b class="{{ $tingkat }}">{{ number_format($r['persen'], 1, ',', '.') }}%</b>
                                    <small>Hadir {{ $r['hadir'] }} dari {{ $r['total'] }} hari kerja</small>
                                </div>
                                <div class="rekap-bar" role="img" aria-label="Kehadiran {{ $r['persen'] }} persen">
                                    <span class="{{ $tingkat }}" style="width: {{ $r['persen'] }}%"></span>
                                </div>
                            @endif
                            @if ($p->status_magang === 'Aktif')
                                <span class="hari-ini">Hari ini
                                    @if ($p->hadir_hari_ini)
                                        <span class="status status-sukses">Sudah presensi</span>
                                    @else
                                        <span class="status status-peringatan">Belum presensi</span>
                                    @endif
                                </span>
                            @endif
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
<div class="petunjuk legenda-rekap">
    <span class="rekap-chip"><span class="h">H</span></span> Hadir (lengkap atau susulan)
    <span class="rekap-chip"><span class="i">I</span></span> Izin disetujui
    <span class="rekap-chip"><span class="t">T</span></span> Tanpa check-out
    <span class="rekap-chip"><span class="a">A</span></span> Alpa
</div>
<p class="petunjuk">Persentase = hadir ÷ hari kerja sejak tanggal mulai sampai hari ini (atau tanggal selesai). Hari kerja mengikuti pengaturan presensi dan belum memperhitungkan libur nasional; hari ini baru dihitung setelah peserta hadir lengkap atau izin.</p>
@endsection
