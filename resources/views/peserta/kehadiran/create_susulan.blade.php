@extends('layouts.app')
@section('judul', 'Presensi Susulan')
@section('konten')
<link rel="stylesheet" href="{{ asset('css/presensi.css') }}">
<h1>Presensi Susulan</h1>

<div class="kartu">
    <p class="redup">Untuk hari ketika Anda bertugas di luar kantor DTI dan tidak bisa check-in biasa. Ada dua langkah pada
        <b>hari yang sama</b>: (1) lapor dinas luar dari lokasi kegiatan dengan foto bukti, lalu (2) setelah kembali ke kantor DTI,
        ajukan presensi susulan. Mentor memeriksa foto dan lokasi Anda sebelum menyetujui.</p>

    <ol class="pr-langkah" aria-label="Langkah presensi susulan">
        <li class="{{ $dinasLuar ? 'selesai' : 'aktif' }}">1. Lapor dinas luar {{ $dinasLuar ? '✓' : '' }}</li>
        <li class="{{ $dinasLuar ? 'aktif' : '' }}">2. Ajukan setelah kembali ke kantor</li>
        <li>3. Verifikasi mentor</li>
    </ol>

    @if ($alasanTidakBoleh)
        <div class="alert alert-info">{{ $alasanTidakBoleh }}</div>
    @elseif ($sudahHadir)
        <div class="alert alert-info">Kehadiran Anda hari ini sudah tercatat, presensi susulan tidak diperlukan.</div>
    @elseif ($adaPengajuanAktif && ! $dinasLuar)
        <div class="alert alert-info"><span>Sudah ada pengajuan izin atau presensi susulan untuk hari ini.
            Lihat statusnya di <a href="{{ route('peserta.kehadiran.index') }}">riwayat pengajuan</a>.</span></div>
    @elseif ($diLuarJam)
        <div class="alert alert-info">{{ $diLuarJam }}</div>
    @elseif ($dinasLuar)
        {{-- Langkah 2: sudah melapor dinas luar, sekarang mengajukan dari kantor DTI --}}
        <h2>Laporan dinas luar hari ini</h2>
        <dl class="pr-meta">
            <dt>Kegiatan</dt><dd>{{ $dinasLuar->alasan }}</dd>
            <dt>Dilaporkan</dt><dd>{{ $dinasLuar->waktu_lapor_dinas->translatedFormat('l, d F Y, H:i') }}</dd>
            <dt>Lokasi kegiatan</dt><dd>{{ $dinasLuar->lat_dinas }}, {{ $dinasLuar->long_dinas }}
                <span class="redup">(akurasi ± {{ round($dinasLuar->akurasi_dinas) }} m)</span></dd>
            <dt>Foto bukti</dt><dd>Terlampir ✓</dd>
        </dl>

        <form class="form" method="POST" action="{{ route('peserta.kehadiran.store') }}" data-butuh-lokasi>
            @csrf
            <input type="hidden" name="jenis" value="SUSULAN">
            <label>Catatan setelah kembali (opsional)
                <textarea name="keterangan" rows="2" placeholder="Contoh: instalasi selesai, kembali ke kantor pukul 14.00.">{{ old('keterangan') }}</textarea>
            </label>
            <p class="redup">Tekan tombol di bawah <b>setelah Anda berada di kantor DTI</b>. Lokasi Anda akan diperiksa
                (lingkaran kantor berdiameter {{ round(2 * config('presensi.kantor.radius_meter')) }} m, radius {{ config('presensi.kantor.radius_meter') }} m dari titik lokasi, atau lokasi presensi lain sesuai radius yang ditetapkan). Akurasi GPS maksimal {{ config('presensi.kantor.batas_akurasi_meter') }} m.</p>
            <div class="aksi">
                <a href="{{ route('peserta.kehadiran.index') }}">Batal</a>
                <button class="btn">Ajukan Presensi Susulan</button>
            </div>
        </form>
        @include('peserta.presensi._lokasi')
    @else
        {{-- Langkah 1: lapor dinas luar dari lokasi kegiatan --}}
        <h2>Lapor dinas luar</h2>
        <p class="redup">Isi formulir ini <b>saat Anda masih di lokasi kegiatan</b>. Lokasi dan waktu laporan dicatat otomatis
            sebagai bukti. Jika Anda sudah berada di kantor DTI, cukup check-in biasa di menu Presensi.</p>
        <form class="form" method="POST" action="{{ route('peserta.kehadiran.store') }}" enctype="multipart/form-data" data-butuh-lokasi>
            @csrf
            <input type="hidden" name="jenis" value="DINAS_LUAR">
            <label>Kegiatan dinas luar
                <textarea name="alasan" rows="3" placeholder="Contoh: mendampingi tim DTI instalasi jaringan di Fakultas Teknik.">{{ old('alasan') }}</textarea>
            </label>
            <label>Foto bukti kegiatan (wajib)
                <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment"
                       data-kompres-foto data-pratinjau="#pratinjau-foto">
            </label>
            <img id="pratinjau-foto" class="pr-pratinjau" alt="Pratinjau foto bukti" hidden>
            <p class="redup">Ambil foto di lokasi kegiatan. Foto diperkecil otomatis sebelum dikirim
                (maks. {{ intdiv($maksFotoKb, 1024) }} MB) dan hanya dapat dilihat oleh mentor Anda.</p>
            <div class="aksi">
                <a href="{{ route('peserta.kehadiran.index') }}">Batal</a>
                <button class="btn">Kirim Laporan Dinas Luar</button>
            </div>
        </form>
        @include('peserta.kehadiran._kompres_foto')
        @include('peserta.presensi._lokasi')
    @endif
</div>
@endsection
