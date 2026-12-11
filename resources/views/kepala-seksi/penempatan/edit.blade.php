@extends('layouts.app')
@section('judul', 'Atur Penempatan Peserta')
@section('konten')

{{-- ===== KEPALA HALAMAN ===== --}}
<div class="kepala-halaman">
    <div>
        <p class="kicker">Seksi {{ $seksiKasi?->nama_seksi ?? '—' }}</p>
        <h1>Atur Penempatan Peserta</h1>
    </div>
    <div>
        <a class="btn btn-garis" href="{{ route('kasi.penempatan.index') }}">
            <x-ikon nama="kembali" /> Kembali ke Daftar
        </a>
    </div>
</div>

@php
    $calon  = $peserta->keputusan?->calon;
    $pengaj = $calon?->pengajuan;
    $jalur  = $pengaj?->jalur ?? '—';

    $labelSumber = $jalur === 'INSTITUSI'
        ? ($pengaj?->nama_institusi ?? $calon?->institusi_asal ?? '—')
        : ($pengaj?->diajukanOleh?->nama_lengkap ?? '—');

    $mentorTerpilihId = old('id_mentor');
    $mentorTerpilih   = $mentorTerpilihId
        ? $daftarMentor->firstWhere('id_pegawai', (int) $mentorTerpilihId)
        : null;
@endphp

{{-- ===== LAYOUT DUA KOLOM ===== --}}
<div class="layout-dua-kolom">

    {{-- ── KOLOM KIRI: Informasi Peserta ── --}}
    <div class="kolom-kiri">
        <div class="kartu">
            <div class="kartu-kepala">
                <div class="kartu-judul">
                    <span class="ikon-bulat"><x-ikon nama="pengguna" /></span>
                    <div>
                        <h2>Informasi Peserta</h2>
                    </div>
                </div>
            </div>
            <div class="kartu-isi">

                {{-- Avatar + nama --}}
                <div class="profil-ringkas">
                    <span class="inisial v{{ abs(crc32($calon?->nama_lengkap ?? '')) % 5 }} inisial-besar">
                        {{ mb_strtoupper(mb_substr($calon?->nama_lengkap ?? '?', 0, 1)) }}
                    </span>
                    <div>
                        <div class="nama-peserta">{{ $calon?->nama_lengkap ?? '—' }}</div>
                        <div class="redup" style="font-size:13px">{{ $peserta->pengguna?->email ?? '—' }}</div>
                        <span class="status {{ $peserta->kelasStatusTampilan() }}" style="margin-top:6px;display:inline-flex">
                            {{ $peserta->statusBerdasarkanTanggal() }}
                        </span>
                    </div>
                </div>

                <div class="pemisah"></div>

                {{-- Detail peserta --}}
                <dl class="detail-list">
                    <dt><x-ikon nama="berkas" /> Nomor Induk</dt>
                    <dd>{{ $calon?->nomor_induk_pendidikan ?? '—' }}</dd>

                    <dt><x-ikon nama="kode" /> Institusi / Program</dt>
                    <dd>
                        {{ $labelSumber }}
                        @if ($calon?->jurusan_prodi)
                            <small class="redup" style="display:block">{{ $calon->jurusan_prodi }}</small>
                        @endif
                    </dd>

                    <dt><x-ikon nama="tugas" /> Jalur Pendaftaran</dt>
                    <dd>
                        <span class="status {{ $jalur === 'INSTITUSI' ? 'status-info' : 'status-netral' }}">
                            {{ $jalur }}
                        </span>
                    </dd>

                    @if ($calon?->no_hp)
                        <dt><x-ikon nama="pengguna" /> Nomor HP</dt>
                        <dd>{{ $calon->no_hp }}</dd>
                    @endif

                    <dt><x-ikon nama="papan-centang" /> Periode Magang</dt>
                    <dd>
                        {{ $peserta->tanggal_mulai?->format('d M Y') ?? '—' }}
                        <span class="redup">&ndash;</span>
                        {{ $peserta->tanggal_selesai?->format('d M Y') ?? '—' }}
                    </dd>
                </dl>

            </div>
        </div>
    </div>

    {{-- ── KOLOM KANAN: Form Penempatan ── --}}
    <div class="kolom-kanan">
        <div class="kartu kartu-form-penempatan">
            <div class="kartu-kepala">
                <div class="kartu-judul">
                    <span class="ikon-bulat"><x-ikon nama="tambah-orang" /></span>
                    <div>
                        <h2>Penempatan Mentor</h2>
                    </div>
                </div>
            </div>
            <div class="kartu-isi">

                {{-- Info seksi (read-only) --}}
                <div class="panel-seksi-tujuan" style="margin-bottom:18px">
                    <span class="ikon-bulat" style="flex-shrink:0"><x-ikon nama="perisai" /></span>
                    <div>
                        <div class="panel-seksi-label">Seksi Tujuan</div>
                        <div class="panel-seksi-nilai">{{ $seksiKasi?->nama_seksi ?? '—' }}</div>
                    </div>
                </div>

                @if ($daftarMentor->isEmpty())
                    {{-- Empty state: tidak ada mentor --}}
                    <div class="kosong" style="padding:32px 16px">
                        <div class="ilustrasi"><x-ikon nama="pengguna" /></div>
                        <b>Tidak ada mentor aktif</b>
                        Belum ada pegawai berperan Mentor yang aktif di
                        <b>{{ $seksiKasi?->nama_seksi ?? 'seksi Anda' }}</b> saat ini.
                        Hubungi Superadmin untuk menambahkan atau mengaktifkan mentor.
                    </div>
                @else
                    {{-- Form penempatan --}}
                    <form
                        id="form-penempatan"
                        method="POST"
                        action="{{ route('kasi.penempatan.update', $peserta) }}"
                    >
                        @csrf
                        @method('PUT')

                        {{-- Pilih mentor --}}
                        <div class="grup-form {{ $errors->has('id_mentor') ? 'grup-form-error' : '' }}">
                            <label for="id_mentor" class="label-form">
                                Mentor Pembimbing <span class="wajib">*</span>
                            </label>

                            {{-- Select asli (tetap sinkron untuk submit & fallback tanpa JS) --}}
                            <select
                                id="id_mentor"
                                name="id_mentor"
                                class="select-mentor-asli @error('id_mentor') salah @enderror"
                                required
                            >
                                <option value="" disabled {{ old('id_mentor') ? '' : 'selected' }}>
                                    — Pilih mentor —
                                </option>
                                @foreach ($daftarMentor as $mentor)
                                    <option
                                        value="{{ $mentor->id_pegawai }}"
                                        {{ (string) old('id_mentor') === (string) $mentor->id_pegawai ? 'selected' : '' }}
                                    >
                                        {{ $mentor->pengguna?->nama_lengkap ?? '—' }}@if ($mentor->jabatan) ({{ $mentor->jabatan }})@endif
                                    </option>
                                @endforeach
                            </select>

                            {{-- Dropdown modern kustom (diaktifkan lewat JS) --}}
                            <div class="mentor-dropdown" id="mentor-dropdown" hidden>
                                <button
                                    type="button"
                                    class="mentor-trigger {{ $errors->has('id_mentor') ? 'salah' : '' }}"
                                    id="mentor-trigger"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="mentor-menu"
                                >
                                    <span class="mentor-trigger-konten" id="mentor-trigger-konten">
                                        @if ($mentorTerpilih)
                                            @php $namaTerpilih = $mentorTerpilih->pengguna?->nama_lengkap ?? '—'; @endphp
                                            <span class="mentor-avatar v{{ abs(crc32($namaTerpilih)) % 5 }}">
                                                {{ mb_strtoupper(mb_substr($namaTerpilih, 0, 1)) }}
                                            </span>
                                            <span class="mentor-trigger-teks">
                                                <span class="mentor-trigger-nama">{{ $namaTerpilih }}</span>
                                                @if ($mentorTerpilih->jabatan || $mentorTerpilih->pengguna?->email)
                                                    <span class="mentor-trigger-sub">
                                                        {{ $mentorTerpilih->jabatan ?: $mentorTerpilih->pengguna?->email }}
                                                    </span>
                                                @endif
                                            </span>
                                        @else
                                            <span class="mentor-placeholder">Pilih mentor pembimbing...</span>
                                        @endif
                                    </span>
                                    <span class="mentor-chevron" aria-hidden="true">
                                        <x-ikon nama="chevron-bawah" />
                                    </span>
                                </button>

                                <div class="mentor-menu" id="mentor-menu" role="listbox" aria-label="Daftar mentor pembimbing" hidden>
                                    @if ($daftarMentor->count() > 5)
                                        <div class="mentor-cari-wadah">
                                            <span class="mentor-cari-ikon"><x-ikon nama="cari" /></span>
                                            <input
                                                type="text"
                                                id="mentor-cari-input"
                                                class="mentor-cari-input"
                                                placeholder="Cari nama atau jabatan mentor..."
                                                autocomplete="off"
                                            >
                                        </div>
                                    @endif

                                    <div class="mentor-opsi-daftar" id="mentor-opsi-daftar">
                                        @foreach ($daftarMentor as $mentor)
                                            @php
                                                $namaMentor = $mentor->pengguna?->nama_lengkap ?? '—';
                                                $subMentor  = collect([$mentor->jabatan, $mentor->pengguna?->email])->filter()->implode(' · ');
                                                $isSelected = (string) old('id_mentor') === (string) $mentor->id_pegawai;
                                            @endphp
                                            <button
                                                type="button"
                                                role="option"
                                                aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                                                class="mentor-opsi {{ $isSelected ? 'terpilih' : '' }}"
                                                data-value="{{ $mentor->id_pegawai }}"
                                                data-nama="{{ $namaMentor }}"
                                                data-sub="{{ $mentor->jabatan ?: ($mentor->pengguna?->email ?? '') }}"
                                                data-inisial="{{ mb_strtoupper(mb_substr($namaMentor, 0, 1)) }}"
                                                data-varian="v{{ abs(crc32($namaMentor)) % 5 }}"
                                                data-cari="{{ mb_strtolower($namaMentor.' '.$subMentor) }}"
                                            >
                                                <span class="mentor-avatar v{{ abs(crc32($namaMentor)) % 5 }}">
                                                    {{ mb_strtoupper(mb_substr($namaMentor, 0, 1)) }}
                                                </span>
                                                <span class="mentor-opsi-teks">
                                                    <span class="mentor-opsi-nama">{{ $namaMentor }}</span>
                                                    @if ($subMentor !== '')
                                                        <span class="mentor-opsi-sub">{{ $subMentor }}</span>
                                                    @endif
                                                </span>
                                                <span class="mentor-opsi-cek" aria-hidden="true">
                                                    <x-ikon nama="centang-saja" />
                                                </span>
                                            </button>
                                        @endforeach
                                    </div>

                                    <div class="mentor-opsi-kosong" id="mentor-opsi-kosong" hidden>
                                        Mentor tidak ditemukan.
                                    </div>
                                </div>
                            </div>

                            @error('id_mentor')
                                <p class="pesan-error">{{ $message }}</p>
                            @enderror
                            <p class="pesan-error" id="mentor-error-klien" hidden></p>
                        </div>

                        {{-- Konfirmasi & aksi --}}
                        <div class="panel-konfirmasi">
                            <div class="panel-rek-isi" style="font-size:13px;color:var(--redup)">
                                <x-ikon nama="perisai" />
                                <span>
                                    Setelah disimpan, penempatan ini <b>tidak dapat diubah</b>
                                    melalui halaman ini.
                                </span>
                            </div>
                        </div>

                        <div class="grup-aksi" style="margin-top:20px">
                            <button type="submit" class="btn" id="btn-simpan">
                                <x-ikon nama="centang-saja" /> Simpan Penempatan
                            </button>
                        </div>

                    </form>
                @endif

            </div>
        </div>
    </div>

</div>

@if ($daftarMentor->isNotEmpty())
<dialog class="dialog-aksi" id="modal-konfirmasi-penempatan" aria-labelledby="judul-konf-penempatan">
    <div class="isi">
        <span class="dialog-ikon"><x-ikon nama="lokasi" /></span>
        <div class="dialog-badan">
            <h2 id="judul-konf-penempatan">Konfirmasi Penempatan</h2>
            <p>Apakah Anda yakin ingin menetapkan penempatan peserta berikut?</p>
            <dl class="rincian">
                <dt>Peserta</dt>
                <dd id="konf-penempatan-peserta">{{ $calon?->nama_lengkap ?? '—' }}</dd>
                <dt>Mentor Pembimbing</dt>
                <dd id="konf-penempatan-mentor">—</dd>
                <dt>Seksi Tujuan</dt>
                <dd>{{ $seksiKasi?->nama_seksi ?? '—' }}</dd>
            </dl>
            <div class="konf-peringatan" role="note">
                <x-ikon nama="peringatan" />
                <div>
                    <b>Perhatian:</b> Setelah penempatan disimpan, data penempatan tidak dapat diubah melalui halaman ini.
                </div>
            </div>
        </div>
    </div>
    <div class="kaki">
        <button type="button" class="btn btn-garis" id="btn-batal-konf-penempatan">Batal</button>
        <button type="button" class="btn" id="btn-ya-konf-penempatan">
            <x-ikon nama="centang-saja" /> Ya, Simpan Penempatan
        </button>
    </div>
</dialog>
@endif

{{-- ===== CSS TAMBAHAN ===== --}}
<style>
.konf-peringatan {
    margin-top: 12px;
    padding: 10px 12px;
    border-radius: 10px;
    background: var(--kuning-muda, #fef3c7);
    border: 1px solid rgba(202, 138, 4, .35);
    color: #78350f;
    font-size: 12.5px;
    line-height: 1.5;
    display: flex;
    align-items: flex-start;
    gap: 8px;
}
.konf-peringatan .ikon {
    width: 16px;
    height: 16px;
    flex-shrink: 0;
    margin-top: 2px;
}
/* Layout dua kolom */
.layout-dua-kolom {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    align-items: start;
}
@media (max-width: 860px) {
    .layout-dua-kolom { grid-template-columns: 1fr; }
    .kolom-kiri { order: 2; }
    .kolom-kanan { order: 1; }
}

/* Profil ringkas */
.profil-ringkas {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 16px;
}
.nama-peserta {
    font-size: 16px;
    font-weight: 700;
    color: var(--teks, #25261B);
}
.inisial-besar {
    width: 52px;
    height: 52px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    font-weight: 700;
    flex-shrink: 0;
}

/* Pemisah */
.pemisah {
    border: none;
    border-top: 1px solid var(--garis, #E6E7DA);
    margin: 14px 0;
}

/* Detail list */
.detail-list {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: 10px 16px;
    font-size: 13.5px;
    margin: 0;
}
.detail-list dt {
    display: flex;
    align-items: center;
    gap: 5px;
    color: var(--redup, #727260);
    font-weight: 500;
    white-space: nowrap;
}
.detail-list dd {
    margin: 0;
    color: var(--teks, #25261B);
    font-weight: 500;
    word-break: break-word;
}

/* Panel seksi tujuan */
.panel-seksi-tujuan {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 12px;
    background: var(--hijau-lembut, #F1F8F2);
    border: 1px solid rgba(2, 154, 76, .18);
}
.panel-seksi-label {
    font-size: 11.5px;
    font-weight: 600;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: var(--utama-tua, #037A3B);
}
.panel-seksi-nilai {
    font-size: 14.5px;
    font-weight: 700;
    color: var(--teks, #25261B);
}

/* Panel konfirmasi */
.panel-konfirmasi {
    background: rgba(237, 209, 48, .12);
    border: 1px solid rgba(156, 131, 59, .26);
    border-radius: 10px;
    padding: 11px 14px;
}
.panel-rek-isi {
    display: flex;
    align-items: flex-start;
    gap: 10px;
}

/* Form & Dropdown Mentor */
.kartu-form-penempatan {
    overflow: visible;
    position: relative;
}
.grup-form {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 16px;
}
.label-form {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--olive, #48462E);
    margin: 0;
}
.wajib { color: var(--gagal, #B23A3A); }

.select-mentor-asli {
    margin-top: 2px;
    min-height: 46px;
    background-color: var(--permukaan-2, #FAFAF4);
    border: 1.5px solid var(--garis-kuat, #D3D6C0);
    border-radius: var(--radius-kecil, 12px);
    padding: 10px 40px 10px 14px;
    font-size: 14px;
    line-height: 1.4;
}
.select-mentor-asli.diperkaya {
    display: none;
}

.mentor-dropdown {
    position: relative;
    width: 100%;
    z-index: 40;
}
.mentor-dropdown[hidden] {
    display: none;
}
.mentor-trigger {
    width: 100%;
    min-height: 50px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 9px 14px;
    border: 1.5px solid var(--garis-kuat, #D3D6C0);
    border-radius: var(--radius-kecil, 12px);
    background: var(--permukaan-2, #FAFAF4);
    color: var(--teks, #25261B);
    font: inherit;
    font-size: 14px;
    text-align: left;
    cursor: pointer;
    transition: border-color .15s, box-shadow .15s, background .15s;
}
.mentor-trigger:hover {
    border-color: #bfc3a6;
    background: #fff;
}
.mentor-trigger:focus,
.mentor-dropdown.terbuka .mentor-trigger {
    outline: none;
    background: #fff;
    border-color: var(--utama, #029A4C);
    box-shadow: 0 0 0 4px rgba(2, 154, 76, .14);
}
.mentor-trigger.salah,
.grup-form-error .mentor-trigger {
    border-color: var(--gagal, #B23A3A);
    background: #fdf6f6;
}
.mentor-trigger-konten {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
    min-width: 0;
}
.mentor-placeholder {
    color: var(--redup, #727260);
    font-weight: 400;
}
.mentor-trigger-teks {
    display: flex;
    flex-direction: column;
    min-width: 0;
    gap: 1px;
}
.mentor-trigger-nama {
    font-weight: 600;
    color: var(--teks, #25261B);
    line-height: 1.35;
    white-space: normal;
    word-break: break-word;
}
.mentor-trigger-sub {
    font-size: 12px;
    color: var(--redup, #727260);
    line-height: 1.3;
    white-space: normal;
    word-break: break-word;
}
.mentor-chevron {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--redup, #727260);
    flex-shrink: 0;
    transition: transform .18s ease;
}
.mentor-dropdown.terbuka .mentor-chevron {
    transform: rotate(180deg);
    color: var(--utama, #029A4C);
}

.mentor-menu {
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    right: 0;
    z-index: 120;
    background: #fff;
    border: 1.5px solid var(--garis-kuat, #D3D6C0);
    border-radius: 14px;
    box-shadow: 0 18px 40px -8px rgba(28, 36, 28, .18), 0 4px 12px rgba(28, 36, 28, .06);
    padding: 6px;
}
.mentor-menu[hidden] {
    display: none;
}
.mentor-cari-wadah {
    position: relative;
    padding: 4px 4px 8px;
    border-bottom: 1px solid var(--garis, #E6E7DA);
    margin-bottom: 4px;
}
.mentor-cari-ikon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-60%);
    color: var(--redup, #727260);
    pointer-events: none;
    display: inline-flex;
}
.mentor-cari-input {
    margin: 0;
    width: 100%;
    padding: 8px 12px 8px 36px;
    font-size: 13.5px;
    border-radius: 9px;
    border: 1px solid var(--garis-kuat, #D3D6C0);
    background: var(--permukaan-2, #FAFAF4);
}
.mentor-opsi-daftar {
    max-height: 260px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 3px;
}
.mentor-opsi {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: var(--teks, #25261B);
    font: inherit;
    text-align: left;
    cursor: pointer;
    transition: background .12s ease;
}
.mentor-opsi:hover,
.mentor-opsi:focus-visible {
    outline: none;
    background: var(--permukaan-2, #FAFAF4);
}
.mentor-opsi.terpilih {
    background: var(--hijau-muda, #E5F4EA);
}
.mentor-avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    font-weight: 700;
    flex-shrink: 0;
    background: var(--hijau-muda, #E5F4EA);
    color: var(--utama-tua, #037A3B);
}
.mentor-avatar.v1 { background: var(--kuning-muda, #FBF4CF); color: #7a5f04; }
.mentor-avatar.v2 { background: var(--peru-muda, #F5EEDB); color: #6e5921; }
.mentor-avatar.v3 { background: #E4F0EF; color: var(--info, #0E6E63); }
.mentor-avatar.v4 { background: var(--olive-muda, #EEEDE3); color: var(--olive, #48462E); }

.mentor-opsi-teks {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-width: 0;
    gap: 2px;
}
.mentor-opsi-nama {
    font-size: 14px;
    font-weight: 600;
    color: var(--teks, #25261B);
    line-height: 1.35;
    white-space: normal;
    word-break: break-word;
}
.mentor-opsi-sub {
    font-size: 12px;
    color: var(--redup, #727260);
    line-height: 1.35;
    white-space: normal;
    word-break: break-word;
}
.mentor-opsi-cek {
    color: var(--utama, #029A4C);
    display: inline-flex;
    align-items: center;
    opacity: 0;
    flex-shrink: 0;
}
.mentor-opsi.terpilih .mentor-opsi-cek {
    opacity: 1;
}
.mentor-opsi-kosong {
    padding: 18px 12px;
    text-align: center;
    font-size: 13px;
    color: var(--redup, #727260);
}

.pesan-error {
    font-size: 12.5px;
    color: var(--gagal, #B23A3A);
    margin: 2px 0 0;
}
.grup-aksi {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}
</style>

{{-- ===== JS: Dropdown kustom Mentor & konfirmasi submit ===== --}}
<script>
(function () {
    var form       = document.getElementById('form-penempatan');
    var select     = document.getElementById('id_mentor');
    var dropdown   = document.getElementById('mentor-dropdown');
    var trigger    = document.getElementById('mentor-trigger');
    var triggerIsi = document.getElementById('mentor-trigger-konten');
    var menu       = document.getElementById('mentor-menu');
    var cariInput  = document.getElementById('mentor-cari-input');
    var kosongMsg  = document.getElementById('mentor-opsi-kosong');
    var errKlien   = document.getElementById('mentor-error-klien');
    var opsiList   = dropdown ? Array.from(dropdown.querySelectorAll('.mentor-opsi')) : [];

    if (select && dropdown && trigger && menu) {
        select.classList.add('diperkaya');
        select.removeAttribute('required');
        dropdown.hidden = false;

        function tutupMenu() {
            menu.hidden = true;
            dropdown.classList.remove('terbuka');
            trigger.setAttribute('aria-expanded', 'false');
        }

        function bukaMenu() {
            menu.hidden = false;
            dropdown.classList.add('terbuka');
            trigger.setAttribute('aria-expanded', 'true');
            if (cariInput) {
                cariInput.value = '';
                saringOpsi('');
                setTimeout(function () { cariInput.focus(); }, 20);
            }
        }

        function saringOpsi(kata) {
            var q = (kata || '').trim().toLowerCase();
            var terlihat = 0;
            opsiList.forEach(function (btn) {
                var cocok = q === '' || (btn.dataset.cari || '').indexOf(q) !== -1;
                btn.hidden = !cocok;
                if (cocok) terlihat++;
            });
            if (kosongMsg) kosongMsg.hidden = terlihat > 0;
        }

        function pilihOpsi(btn) {
            var val     = btn.dataset.value || '';
            var nama    = btn.dataset.nama || '';
            var sub     = btn.dataset.sub || '';
            var inisial = btn.dataset.inisial || '?';
            var varian  = btn.dataset.varian || '';

            select.value = val;

            opsiList.forEach(function (item) {
                var aktif = item === btn;
                item.classList.toggle('terpilih', aktif);
                item.setAttribute('aria-selected', aktif ? 'true' : 'false');
            });

            triggerIsi.innerHTML = '';
            var av = document.createElement('span');
            av.className = 'mentor-avatar ' + varian;
            av.textContent = inisial;

            var wrap = document.createElement('span');
            wrap.className = 'mentor-trigger-teks';

            var elNama = document.createElement('span');
            elNama.className = 'mentor-trigger-nama';
            elNama.textContent = nama;
            wrap.appendChild(elNama);

            if (sub) {
                var elSub = document.createElement('span');
                elSub.className = 'mentor-trigger-sub';
                elSub.textContent = sub;
                wrap.appendChild(elSub);
            }

            triggerIsi.appendChild(av);
            triggerIsi.appendChild(wrap);

            trigger.classList.remove('salah');
            if (errKlien) {
                errKlien.hidden = true;
                errKlien.textContent = '';
            }

            tutupMenu();
            trigger.focus();
        }

        trigger.addEventListener('click', function () {
            if (menu.hidden) {
                bukaMenu();
            } else {
                tutupMenu();
            }
        });

        opsiList.forEach(function (btn) {
            btn.addEventListener('click', function () {
                pilihOpsi(btn);
            });
        });

        if (cariInput) {
            cariInput.addEventListener('input', function () {
                saringOpsi(cariInput.value);
            });
        }

        document.addEventListener('click', function (e) {
            if (!dropdown.contains(e.target)) {
                tutupMenu();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !menu.hidden) {
                tutupMenu();
                trigger.focus();
            }
        });
    }

    var modalKonf = document.getElementById('modal-konfirmasi-penempatan');
    var btnBatal  = document.getElementById('btn-batal-konf-penempatan');
    var btnYa     = document.getElementById('btn-ya-konf-penempatan');
    var btnSimpan = document.getElementById('btn-simpan');
    var elPeserta = document.getElementById('konf-penempatan-peserta');
    var elMentor  = document.getElementById('konf-penempatan-mentor');
    var sedangMengirim = false;

    function tutupModalKonf() {
        if (modalKonf && modalKonf.open) {
            modalKonf.close();
        }
    }

    if (btnBatal) {
        btnBatal.addEventListener('click', tutupModalKonf);
    }

    if (modalKonf) {
        modalKonf.addEventListener('click', function (e) {
            if (e.target === modalKonf && !sedangMengirim) {
                tutupModalKonf();
            }
        });
    }

    if (btnYa) {
        btnYa.addEventListener('click', function () {
            if (!form || sedangMengirim) { return; }
            sedangMengirim = true;
            btnYa.disabled = true;
            btnYa.textContent = 'Menyimpan...';
            if (btnBatal) { btnBatal.disabled = true; }
            if (btnSimpan) { btnSimpan.disabled = true; }
            form.dataset.terkonfirmasi = '1';
            tutupModalKonf();
            form.submit();
        });
    }

    form?.addEventListener('submit', function (e) {
        if (sedangMengirim || form.dataset.terkonfirmasi === '1') {
            return;
        }
        if (!select || !select.value) {
            e.preventDefault();
            if (trigger) trigger.classList.add('salah');
            if (errKlien) {
                errKlien.textContent = 'Mentor wajib dipilih.';
                errKlien.hidden = false;
            }
            if (dropdown && !dropdown.hidden && trigger) {
                trigger.focus();
            }
            return;
        }

        if (!modalKonf || typeof modalKonf.showModal !== 'function') {
            return;
        }

        e.preventDefault();
        var opsiTerpilih = select.options[select.selectedIndex];
        var labelMentor = (opsiTerpilih?.text || '').trim();
        var namaPeserta = @json($calon?->nama_lengkap ?? '—');

        if (elPeserta) { elPeserta.textContent = namaPeserta; }
        if (elMentor)  { elMentor.textContent  = labelMentor || '—'; }
        modalKonf.showModal();
        if (btnYa) { btnYa.focus(); }
    });
})();
</script>

@endsection
