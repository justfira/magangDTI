@extends('layouts.app')
@section('judul', 'Penyelesaian Magang')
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
</style>
@endpush
@section('konten')
<div class="kepala-halaman">
    <h1>Penyelesaian Magang</h1>
    <p class="sub-judul">Tinjau kegiatan peserta di seksi Anda, lalu beri rekomendasi penyelesaian.</p>
</div>

<div class="tab-bar">
    @foreach ($daftarTab as $kunci => $label)
        <a class="tab {{ $tab === $kunci ? 'aktif' : '' }}" href="{{ route('kasi.penyelesaian.index', ['tab' => $kunci]) }}">{{ $label }}</a>
    @endforeach
</div>

<div class="kartu kartu-tabel">
@if ($peserta->isEmpty())
    <div class="kosong">
        <b>Belum ada peserta</b>
        @if ($tab === 'ditinjau')
            Tidak ada peserta yang masa magangnya sudah berakhir atau berakhir dalam {{ $hariMenjelang }} hari.
        @elseif ($tab === 'selesai')
            Tidak ada peserta yang sudah selesai di seksi Anda.
        @else
            Tidak ada peserta yang sedang magang di seksi Anda.
        @endif
    </div>
@else
<div class="tabel-wadah tabel-gulir">
<table class="tabel-rapi">
    <thead>
        <tr>
            <th>Peserta</th><th>Mentor</th><th>Masa Magang</th><th>Kegiatan</th><th>Evaluasi</th><th>Penyelesaian</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($peserta as $p)
        <tr>
            <td>
                <b>{{ $p->pengguna?->nama_lengkap ?? '-' }}</b><br>
                <small class="redup">{{ $p->keputusan?->calon?->institusi_asal ?? '-' }}</small>
            </td>
            <td>{{ $p->mentor?->pengguna?->nama_lengkap ?? 'Belum ditetapkan' }}</td>
            <td>
                <div class="tumpuk">
                    <div>
                        <span class="tanggal"><span class="redup">Selesai</span> {{ $p->tanggal_selesai?->format('d/m/Y') ?? '-' }}</span><br>
                        <small class="redup tanggal">mulai {{ $p->tanggal_mulai?->format('d/m/Y') ?? '-' }}</small>
                    </div>
                    @if ($tanda = $penanda[$p->id_peserta_magang] ?? null)
                        <span class="status {{ $tanda[0] }}">{{ $tanda[1] }}</span>
                    @else
                        <span class="redup">-</span>
                    @endif
                </div>
            </td>
            <td>
                <span class="tanggal"><span class="redup">Tugas</span> {{ $p->tugas_selesai_count }}/{{ $p->tugas_count }}</span><br>
                <span class="tanggal"><span class="redup">Hadir</span> {{ $p->presensi_count }} hari</span><br>
                <span class="tanggal"><span class="redup">Logbook</span> {{ $p->logbook_disetujui_count }}/{{ $p->logbook_count }}</span>
            </td>
            <td>
                @if ($p->evaluasiPeserta)
                    <span class="status {{ in_array($p->evaluasiPeserta->status_evaluasi, ['Memenuhi', 'Sudah Dinilai']) ? 'status-sukses' : 'status-peringatan' }}">{{ $p->evaluasiPeserta->status_evaluasi }}</span>
                @else
                    <span class="redup">Belum ada</span>
                @endif
            </td>
            <td>
                <div class="tumpuk">
                    @include('kepala-seksi.penyelesaian._status', ['penyelesaian' => $p->penyelesaianMagang->sortByDesc('id_penyelesaian')->first()])
                    <a class="btn btn-garis btn-kecil" href="{{ route('kasi.penyelesaian.show', $p) }}">Tinjau</a>
                </div>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
{{ $peserta->links() }}
@endif
</div>
<p class="petunjuk">
    Diurutkan menurut tanggal selesai magang (yang sudah lewat/terdekat di atas). Penanda dihitung dari tanggal hari ini;
    peserta yang menunggu keputusan Direktur atau sudah disetujui tidak diberi penanda.
    Tugas dan logbook ditampilkan sebagai jumlah selesai/disetujui dari total. Hadir = jumlah hari dalam periode magang dengan presensi lengkap (check-in dan check-out), susulan, atau koreksi.
</p>
@endsection
