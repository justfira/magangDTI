@extends('layouts.app')
@section('judul', 'Evaluasi Saya')
@section('konten')
@php
    $statusKelas = [
        'Memenuhi' => 'status-sukses',
        'Sudah Dinilai' => 'status-sukses',
        'Belum Dinilai' => 'status-peringatan',
        'Belum Memenuhi' => 'status-gagal',
    ];
@endphp

<div class="kepala-halaman">
    <div>
        <p class="kicker">Aktivitas Magang</p>
        <h1>Evaluasi Saya</h1>
        <p class="sub-judul">Lihat hasil evaluasi dari mentor pembimbing beserta catatannya.</p>
    </div>
</div>

@forelse ($daftar as $item)
    @php
        $peserta = $item['peserta'];
        $evaluasi = $item['evaluasi'];
        $jalur = $item['jalur'];
    @endphp
    <div class="kartu">
        <div class="kartu-kepala">
            <div class="kartu-judul">
                <span class="ikon-bulat"><x-ikon nama="medali" /></span>
                <div>
                    <h2>Magang {{ $peserta->seksi?->nama_seksi ? 'di '.$peserta->seksi->nama_seksi : '' }}</h2>
                    <p>Mentor: {{ $peserta->mentor?->pengguna?->nama_lengkap ?? 'Belum ditetapkan' }}</p>
                </div>
            </div>
            @if ($evaluasi)
                <span class="status {{ $statusKelas[$evaluasi->status_evaluasi] ?? 'status-netral' }}">{{ $evaluasi->status_evaluasi }}</span>
            @else
                <span class="status status-netral">Belum Dievaluasi</span>
            @endif
        </div>

        <table>
            <tr>
                <th style="width:210px">Periode Magang</th>
                <td>{{ $peserta->tanggal_mulai?->translatedFormat('d M Y') ?? '-' }} – {{ $peserta->tanggal_selesai?->translatedFormat('d M Y') ?? '-' }}</td>
            </tr>
            <tr>
                <th>Jalur Magang</th>
                <td>{{ $jalur === 'DTI' ? 'Rekrutmen DTI' : ($jalur === 'INSTITUSI' ? 'Institusi' : '-') }}</td>
            </tr>
            <tr>
                <th>Waktu Evaluasi</th>
                <td>{{ $evaluasi?->waktu_evaluasi?->translatedFormat('d M Y, H:i') ?? 'Belum ada' }}</td>
            </tr>
            <tr>
                <th>Catatan Mentor</th>
                <td style="white-space:pre-line">{{ filled($evaluasi?->catatan) ? $evaluasi->catatan : '-' }}</td>
            </tr>
        </table>

        @if ($evaluasi?->status_evaluasi === 'Belum Memenuhi')
            <div class="alert alert-peringatan" style="margin-top:16px">
                <x-ikon nama="peringatan" />
                <div>Tugas Anda belum memenuhi. Baca catatan mentor di atas, lengkapi tugas yang masih kurang, lalu konfirmasikan kepada mentor agar evaluasi dapat diperbarui.</div>
            </div>
        @elseif (! $evaluasi)
            <div class="info-kotak" style="margin-top:16px">
                <x-ikon nama="info" />
                <p>Mentor belum mencatat evaluasi. Hasilnya akan muncul di halaman ini setelah dicatat.</p>
            </div>
        @endif
    </div>
@empty
    <div class="kartu">
        <div class="kosong">
            <div class="ilustrasi"><x-ikon nama="medali" /></div>
            <b>Belum ada data magang.</b>
            Hasil evaluasi akan tampil setelah Anda ditempatkan sebagai peserta magang.
        </div>
    </div>
@endforelse
@endsection
