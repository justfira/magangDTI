@extends('layouts.app')
@section('judul', 'Detail Peserta Magang')
@section('konten')
@php
    $jalurKode = $pengajuan?->jalur;
    $jalurTampil = match ($jalurKode) {
        'INSTITUSI' => 'Institusi',
        'DTI'       => 'Reguler (DTI)',
        default     => $jalurKode ?? '—',
    };
    $namaPeserta = $calon?->nama_lengkap ?? $akun?->nama_lengkap ?? 'Peserta Magang';
    $statusTampil = $peserta->statusBerdasarkanTanggal();
    $kelasStatus  = $peserta->kelasStatusTampilan();
    $entriAktivasi = $riwayat->firstWhere('jenis_aktivitas', \App\Models\RiwayatAktivitasAkun::JENIS_AKTIVASI);
    $waktuAktivasi = $entriAktivasi?->created_at ?? $peserta->created_at;
    $adminAktivasi = $entriAktivasi?->pelaku?->nama_lengkap;
@endphp

@if (session('reset_password_berhasil'))
    @include('superadmin.akun._modal-kredensial', ['dataModal' => session('reset_password_berhasil')])
@endif

<div class="kepala-halaman">
    <div>
        <a class="tautan-kembali" href="{{ route('superadmin.akun.diterima', ['tab' => 'riwayat']) }}">
            <x-ikon nama="kembali" /> Kembali ke daftar peserta
        </a>
        <div class="pd-judul-baris">
            <h1>{{ $namaPeserta }}</h1>
            <span class="status {{ $kelasStatus }}">{{ $statusTampil }}</span>
        </div>
    </div>
    <div class="kepala-aksi">
        <a class="btn btn-garis" href="{{ route('superadmin.akun.diterima', ['tab' => 'riwayat']) }}">
            <x-ikon nama="kembali" /> Tutup
        </a>
    </div>
</div>

<div class="pd-grid">
    {{-- 1. Informasi Pribadi --}}
    <section class="kartu pd-kartu" aria-labelledby="pd-pribadi">
        <div class="kartu-kepala">
            <div class="kartu-judul">
                <span class="ikon-bulat"><x-ikon nama="pengguna" /></span>
                <div>
                    <h2 id="pd-pribadi">Informasi Pribadi</h2>
                    <p>Data identitas peserta dari pengajuan penerimaan.</p>
                </div>
            </div>
        </div>
        <dl class="pd-daftar">
            <div>
                <dt>Nama Lengkap</dt>
                <dd>{{ $calon?->nama_lengkap ?? $akun?->nama_lengkap ?? '—' }}</dd>
            </div>
            <div>
                <dt>NIM / Nomor Induk</dt>
                <dd>{{ $calon?->nomor_induk_pendidikan ?: '—' }}</dd>
            </div>
            <div>
                <dt>Email Peserta</dt>
                <dd>{{ $calon?->email ?: '—' }}</dd>
            </div>
            <div>
                <dt>Nomor HP</dt>
                <dd>{{ $calon?->no_hp ?: '—' }}</dd>
            </div>
            <div>
                <dt>Program Studi / Jurusan</dt>
                <dd>{{ $calon?->jurusan_prodi ?: '—' }}</dd>
            </div>
            <div>
                <dt>Institusi / Perguruan Tinggi Asal</dt>
                <dd>{{ $calon?->institusi_asal ?: ($pengajuan?->nama_institusi ?: '—') }}</dd>
            </div>
        </dl>
    </section>

    {{-- 2. Informasi Institusi dan Program Magang --}}
    <section class="kartu pd-kartu" aria-labelledby="pd-program">
        <div class="kartu-kepala">
            <div class="kartu-judul">
                <span class="ikon-bulat olive"><x-ikon nama="koper" /></span>
                <div>
                    <h2 id="pd-program">Informasi Institusi &amp; Program Magang</h2>
                    <p>Detail jalur pendaftaran, keputusan, dan periode pelaksanaan.</p>
                </div>
            </div>
        </div>
        <dl class="pd-daftar">
            <div>
                <dt>Jalur Pendaftaran</dt>
                <dd>
                    <span class="status {{ $jalurKode === 'INSTITUSI' ? 'status-info' : 'status-netral' }}">
                        {{ $jalurTampil }}
                    </span>
                </dd>
            </div>
            <div>
                <dt>Kode Pengajuan</dt>
                <dd>{{ $pengajuan?->kode_pengajuan ?: '—' }}</dd>
            </div>
            <div>
                <dt>Nama Program Magang</dt>
                <dd>{{ $pengajuan?->program?->nama_program ?: ($jalurKode === 'INSTITUSI' ? 'Magang Jalur Institusi' : '—') }}</dd>
            </div>
            <div>
                <dt>Tanggal Keputusan Diterima</dt>
                <dd>{{ $keputusan?->waktu_keputusan?->translatedFormat('d M Y, H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt>Tanggal Mulai Magang</dt>
                <dd>{{ $peserta->tanggal_mulai?->translatedFormat('d M Y') ?? '—' }}</dd>
            </div>
            <div>
                <dt>Tanggal Selesai Magang</dt>
                <dd>{{ $peserta->tanggal_selesai?->translatedFormat('d M Y') ?? '—' }}</dd>
            </div>
            <div>
                <dt>Status Peserta Saat Ini</dt>
                <dd><span class="status {{ $kelasStatus }}">{{ $statusTampil }}</span></dd>
            </div>
            <div>
                <dt>Penempatan Seksi &amp; Mentor</dt>
                <dd>
                    @if ($peserta->seksi || $peserta->mentor)
                        {{ $peserta->seksi?->nama_seksi ?? '—' }}
                        @if ($peserta->mentor?->pengguna)
                            · Pembimbing: {{ $peserta->mentor->pengguna->nama_lengkap }}
                        @endif
                    @else
                        <span class="redup">Menunggu penempatan Kepala Seksi</span>
                    @endif
                </dd>
            </div>
        </dl>
    </section>

    {{-- 3. Informasi Akun --}}
    <section class="kartu pd-kartu" aria-labelledby="pd-akun">
        <div class="kartu-kepala">
            <div class="kartu-judul">
                <span class="ikon-bulat kuning"><x-ikon nama="kunci" /></span>
                <div>
                    <h2 id="pd-akun">Informasi Akun</h2>
                    <p>Kredensial login dan pengelolaan password sementara.</p>
                </div>
            </div>
        </div>
        <dl class="pd-daftar">
            <div>
                <dt>Email Login</dt>
                <dd>{{ $akun?->email ?? '—' }}</dd>
            </div>
            <div>
                <dt>Status Akun</dt>
                <dd>
                    @if ($akun)
                        <span class="status {{ $akun->isAktif() ? 'status-sukses' : 'status-gagal' }}">
                            {{ $akun->status_akun }}
                        </span>
                    @else
                        —
                    @endif
                </dd>
            </div>
            <div>
                <dt>Tanggal Akun Dibuat</dt>
                <dd>{{ $akun?->created_at?->translatedFormat('d M Y, H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt>Tanggal Akun Diaktifkan</dt>
                <dd>{{ $waktuAktivasi ? \Illuminate\Support\Carbon::parse($waktuAktivasi)->translatedFormat('d M Y, H:i') : '—' }}</dd>
            </div>
        </dl>

        <div class="pd-sandi-kotak">
            <p class="redup">
                Password peserta disimpan secara terenkripsi dan tidak pernah ditampilkan ulang dari database.
                Jika peserta belum menerima atau lupa password sementara, buat ulang password sementara baru di bawah ini.
            </p>
            @if ($akun && $akun->kodePeran() === \App\Support\Peran::PESERTA)
                <button type="button"
                        class="btn btn-garis"
                        onclick="bukaModalResetPassword()">
                    <x-ikon nama="atur-ulang" /> Buat Ulang Password Sementara
                </button>
            @endif
        </div>
    </section>

    {{-- 4. Riwayat Aktivasi & Aktivitas Akun --}}
    <section class="kartu pd-kartu" aria-labelledby="pd-riwayat">
        <div class="kartu-kepala">
            <div class="kartu-judul">
                <span class="ikon-bulat peru"><x-ikon nama="jam" /></span>
                <div>
                    <h2 id="pd-riwayat">Riwayat Aktivasi &amp; Aktivitas Akun</h2>
                    <p>Catatan waktu aktivasi, admin pelaksana, dan riwayat reset password.</p>
                </div>
            </div>
        </div>

        <dl class="pd-daftar pd-daftar--ringkas">
            <div>
                <dt>Waktu Aktivasi Peserta</dt>
                <dd>{{ $waktuAktivasi ? \Illuminate\Support\Carbon::parse($waktuAktivasi)->translatedFormat('d M Y, H:i') : '—' }}</dd>
            </div>
            <div>
                <dt>Admin Pengaktivasi</dt>
                <dd>{{ $adminAktivasi ?? 'Tercatat sebelum audit terperinci' }}</dd>
            </div>
        </dl>

        @if ($riwayat->isNotEmpty())
            <ul class="pd-timeline">
                @foreach ($riwayat as $item)
                    <li class="pd-timeline-item">
                        <div class="pd-timeline-kepala">
                            <span class="status {{ $item->jenis_aktivitas === \App\Models\RiwayatAktivitasAkun::JENIS_RESET_PASSWORD ? 'status-peringatan' : 'status-sukses' }}">
                                {{ $item->labelJenis() }}
                            </span>
                            <span class="redup pd-waktu">
                                {{ $item->created_at?->translatedFormat('d M Y, H:i') ?? '—' }}
                            </span>
                        </div>
                        <p class="pd-timeline-ket">{{ $item->keterangan }}</p>
                        @if ($item->pelaku)
                            <small class="redup">Oleh: {{ $item->pelaku->nama_lengkap }}</small>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <div class="pd-riwayat-kosong">
                <p class="redup">
                    Peserta diaktifkan pada {{ $peserta->created_at?->translatedFormat('d M Y, H:i') ?? '—' }}.
                    Aktivitas reset password atau perubahan berikutnya akan tercatat di sini.
                </p>
            </div>
        @endif
    </section>
</div>

@if ($akun && $akun->kodePeran() === \App\Support\Peran::PESERTA)
<dialog class="dialog-aksi bahaya" id="modal-konfirmasi-reset-password" aria-labelledby="judul-konf-reset">
    <form method="POST" action="{{ route('superadmin.akun.peserta.reset-password', $peserta) }}">
        @csrf
        <div class="isi">
            <span class="dialog-ikon"><x-ikon nama="atur-ulang" /></span>
            <div class="dialog-badan">
                <h2 id="judul-konf-reset">Buat Ulang Password Sementara?</h2>
                <p>
                    Sistem akan menghasilkan password sementara baru dan langsung menggantikan password lama akun ini.
                    Password sebelumnya tidak akan dapat digunakan lagi untuk login.
                </p>
                <dl class="rincian">
                    <dt>Nama Peserta</dt>
                    <dd>{{ $namaPeserta }}</dd>
                    <dt>Email Login</dt>
                    <dd>{{ $akun->email }}</dd>
                </dl>
            </div>
        </div>
        <div class="kaki">
            <button type="button" class="btn btn-garis" onclick="tutupModalResetPassword()">Batal</button>
            <button type="submit" class="btn"><x-ikon nama="atur-ulang" /> Ya, Buat Password Baru</button>
        </div>
    </form>
</dialog>
@endif

<style>
.pd-judul-baris {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.pd-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}
.pd-kartu {
    padding: 20px 22px;
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.pd-kartu .kartu-kepala {
    padding: 0 0 12px;
    border-bottom: 1px solid var(--garis, #e5e7eb);
}
.pd-daftar {
    margin: 0;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 16px;
}
.pd-daftar dt {
    font-size: 12px;
    color: var(--redup, #6b7280);
    margin-bottom: 3px;
}
.pd-daftar dd {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: anywhere;
}
.pd-sandi-kotak {
    margin-top: auto;
    padding: 14px 16px;
    border-radius: 12px;
    background: var(--permukaan-2, #f8faf8);
    border: 1px solid var(--garis, #e5e7eb);
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 10px;
}
.pd-sandi-kotak p {
    margin: 0;
    font-size: 13px;
    line-height: 1.5;
}
.pd-timeline {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.pd-timeline-item {
    padding: 11px 14px;
    border-radius: 10px;
    background: var(--permukaan-2, #f8faf8);
    border: 1px solid var(--garis, #e5e7eb);
}
.pd-timeline-kepala {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 6px;
}
.pd-waktu {
    font-size: 12px;
}
.pd-timeline-ket {
    margin: 0 0 4px;
    font-size: 13.5px;
    line-height: 1.45;
}
.pd-riwayat-kosong {
    padding: 12px 14px;
    border-radius: 10px;
    background: var(--permukaan-2, #f8faf8);
    border: 1px dashed var(--garis-kuat, #d1d5db);
}
.pd-riwayat-kosong p {
    margin: 0;
    font-size: 13px;
}
@media (max-width: 920px) {
    .pd-grid { grid-template-columns: 1fr; }
}
@media (max-width: 560px) {
    .pd-daftar { grid-template-columns: 1fr; }
}
</style>

<script>
function bukaModalResetPassword() {
    var modal = document.getElementById('modal-konfirmasi-reset-password');
    if (modal && typeof modal.showModal === 'function') {
        modal.showModal();
    }
}
function tutupModalResetPassword() {
    var modal = document.getElementById('modal-konfirmasi-reset-password');
    if (modal && modal.open) {
        modal.close();
    }
}
document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('modal-konfirmasi-reset-password');
    if (!modal) { return; }
    modal.addEventListener('click', function (e) {
        if (e.target === modal) { tutupModalResetPassword(); }
    });
});
</script>
@endsection
