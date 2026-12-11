@extends('layouts.app')
@section('judul', 'Permohonan Institusi')
@push('css')
    <link rel="stylesheet" href="{{ asset('css/permohonan.css') }}">
@endpush
@section('konten')
@php
    $kelasStatus = fn (string $s) => match ($s) {
        'Diajukan' => 'status-peringatan',
        'Perlu Perbaikan' => 'status-gagal',
        'Lengkap' => 'status-info',
        'Selesai Diputuskan' => 'status-sukses',
        default => 'status-netral',
    };
    $tautanTab = fn (?string $s) => route('superadmin.permohonan.index', array_filter([
        'status' => $s, 'cari' => $cari ?: null, 'sumber' => request('sumber'),
    ]));
@endphp

<div class="kepala-halaman">
    <div>
        <p class="kicker">Rekrutmen · Jalur Institusi</p>
        <h1>Permohonan Institusi</h1>
    </div>
    <div class="kepala-aksi">
        <button type="button" class="btn btn-garis" id="btn-pengaturan-kuota" onclick="bukaModalKuota()"><x-ikon nama="pengaturan" /> Pengaturan Kuota ({{ $maksPeserta }})</button>
        <a class="btn btn-garis" href="{{ route('publik.permohonan.create') }}" target="_blank" rel="noopener"><x-ikon nama="mata" /> Lihat Form Publik</a>
        <a class="btn" href="{{ route('superadmin.permohonan.create') }}"><x-ikon nama="plus" /> Tambah Permohonan</a>
    </div>
</div>

<div class="statistik-grid">
    <div class="stat">
        <span class="ikon-bulat"><x-ikon nama="gedung" /></span>
        <div class="nilai">{{ $ringkasan['total'] }}</div>
        <div class="label">Total permohonan</div>
    </div>
    <div class="stat stat--kuning">
        <span class="ikon-bulat"><x-ikon nama="jam" /></span>
        <div class="nilai">{{ $ringkasan['diajukan'] }}</div>
        <div class="label">Diajukan · menunggu diperiksa</div>
    </div>
    <div class="stat stat--peru">
        <span class="ikon-bulat"><x-ikon nama="kotak-masuk" /></span>
        <div class="nilai">{{ $ringkasan['online'] }}</div>
        <div class="label">Masuk lewat form online</div>
    </div>
</div>

<nav class="tab-bar" aria-label="Filter status">
    <a class="tab {{ $status === null ? 'aktif' : '' }}" href="{{ $tautanTab(null) }}">Semua ({{ $ringkasan['total'] }})</a>
    @foreach (\App\Models\Pengajuan::STATUS as $s)
        <a class="tab {{ $status === $s ? 'aktif' : '' }}" href="{{ $tautanTab($s) }}">{{ $s }} ({{ (int) ($jumlahPerStatus[$s] ?? 0) }})</a>
    @endforeach
</nav>

<form class="kartu filter-bar filter-bar--3" method="GET" action="{{ route('superadmin.permohonan.index') }}">
    @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    <label>Cari institusi / nomor surat
        <span class="input-ikon">
            <x-ikon nama="cari" />
            <input name="cari" value="{{ $cari }}" placeholder="Ketik nama institusi atau nomor surat">
        </span>
    </label>
    <label>Sumber
        <select name="sumber">
            <option value="">Semua sumber</option>
            <option value="admin" @selected(request('sumber') === 'admin')>Dicatat Superadmin</option>
            <option value="online" @selected(request('sumber') === 'online')>Form online institusi</option>
        </select>
    </label>
    <div class="aksi">
        <a class="btn btn-halus" href="{{ route('superadmin.permohonan.index') }}"><x-ikon nama="atur-ulang" /> Atur ulang</a>
        <button class="btn"><x-ikon nama="filter" /> Terapkan</button>
    </div>
</form>

<div class="kartu kartu-tabel">
    <div class="tabel-wadah">
    <table>
        <thead><tr><th>Institusi</th><th>Tanggal surat</th><th>Peserta</th><th>Sumber</th><th>Status</th><th class="aksi-tabel">Aksi</th></tr></thead>
        <tbody>
        @forelse ($permohonan as $p)
            <tr>
                <td>
                    <div class="sel-utama">
                        <span class="inisial v{{ $loop->index % 5 }}"><x-ikon nama="gedung" /></span>
                        <div>
                            <b>{{ $p->nama_institusi }}</b>
                            <small>No. {{ $p->nomor_surat }} · {{ $p->kode_pengajuan }}</small>
                        </div>
                    </div>
                </td>
                <td><span class="sel-ikon"><x-ikon nama="kalender" />{{ $p->tanggal_surat?->format('d/m/Y') ?? '—' }}</span></td>
                <td><span class="angka-pil">{{ $p->calon_peserta_count }}</span> <small class="redup">peserta</small></td>
                <td>
                    @if ($p->dicatat_oleh)
                        <span class="chip">Dicatat admin</span>
                    @else
                        <span class="chip chip-hijau">Form online</span>
                    @endif
                </td>
                <td><span class="status {{ $kelasStatus($p->status_pengajuan) }}">{{ $p->status_pengajuan }}</span></td>
                <td class="aksi-tabel"><a class="btn btn-garis btn-kecil" href="{{ route('superadmin.permohonan.show', $p) }}"><x-ikon nama="mata" /> Detail</a></td>
            </tr>
        @empty
            <tr><td colspan="6">
                <div class="kosong">
                    <div class="ilustrasi"><x-ikon nama="gedung" /></div>
                    @if ($cari !== '' || $status || request('sumber'))
                        <b>Tidak ada permohonan yang cocok.</b>
                        Coba ubah kata kunci atau filter.
                    @else
                        <b>Belum ada permohonan institusi.</b>
                        Catat surat pengajuan pertama, atau bagikan tautan form online ke institusi.
                        <br><a class="btn" href="{{ route('superadmin.permohonan.create') }}"><x-ikon nama="plus" /> Tambah Permohonan</a>
                    @endif
                </div>
            </td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $permohonan->links() }}
</div>

<dialog class="dialog-aksi" id="modal-pengaturan-kuota" aria-labelledby="judul-modal-kuota">
    <form method="POST" action="{{ route('superadmin.permohonan.kuota') }}">
        @csrf
        @method('PUT')
        <div class="isi">
            <span class="dialog-ikon"><x-ikon nama="pengaturan" /></span>
            <div class="dialog-badan">
                <h2 id="judul-modal-kuota">Pengaturan Kuota Pendaftar</h2>
                <p>Atur batas maksimal pendaftar dalam satu form permohonan institusi (berlaku otomatis untuk form publik dan form Superadmin, minimal 1 peserta).</p>
                <div style="margin-top: 12px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <span class="status status-info">Aktif: {{ $maksPeserta }} peserta per form</span>
                    @if ($rekamKuota?->updated_at)
                        <span class="redup" style="font-size: 12px;">
                            Diperbarui {{ \Illuminate\Support\Carbon::parse($rekamKuota->updated_at)->translatedFormat('d M Y, H:i') }}
                            @if ($rekamKuota->diperbaruiOleh)
                                oleh {{ $rekamKuota->diperbaruiOleh->nama_lengkap }}
                            @endif
                        </span>
                    @endif
                </div>
                <label class="dialog-sandi" for="kuota_maks_peserta">
                    Maksimal pendaftar per form <span class="wajib">*</span>
                    <input id="kuota_maks_peserta"
                           name="kuota_maks_peserta"
                           type="number"
                           min="1"
                           step="1"
                           required
                           value="{{ old('kuota_maks_peserta', $maksPeserta) }}"
                           @class(['salah' => $errors->has('kuota_maks_peserta')])>
                    @error('kuota_maks_peserta')
                        <span class="pesan-salah">{{ $message }}</span>
                    @enderror
                </label>
            </div>
        </div>
        <div class="kaki">
            <button type="button" class="btn btn-garis" onclick="tutupModalKuota()">Batal</button>
            <button type="submit" class="btn"><x-ikon nama="centang-saja" /> Simpan Kuota</button>
        </div>
    </form>
</dialog>

<script>
function bukaModalKuota() {
    var modal = document.getElementById('modal-pengaturan-kuota');
    if (modal && typeof modal.showModal === 'function') {
        modal.showModal();
        var inp = document.getElementById('kuota_maks_peserta');
        if (inp) { inp.focus(); inp.select(); }
    }
}
function tutupModalKuota() {
    var modal = document.getElementById('modal-pengaturan-kuota');
    if (modal && modal.open) { modal.close(); }
}
document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('modal-pengaturan-kuota');
    if (!modal) { return; }
    modal.addEventListener('click', function (e) {
        if (e.target === modal) { tutupModalKuota(); }
    });
    @if ($errors->has('kuota_maks_peserta'))
        bukaModalKuota();
    @endif
});
</script>
@endsection
