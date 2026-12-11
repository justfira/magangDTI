@extends('layouts.app')
@section('judul', 'Akun & Hak Akses')
@push('css')
<style>
    .hak-ringkas { padding: 0; margin-bottom: 18px; }
    .hak-ringkas > summary { list-style: none; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 20px; font-weight: 600; }
    .hak-ringkas > summary::-webkit-details-marker { display: none; }
    .hak-ringkas > summary small { font-weight: 400; color: var(--redup); }
    .hak-ringkas > summary .ikon { transition: transform .2s; }
    .hak-ringkas[open] > summary .ikon { transform: rotate(180deg); }
    .hak-ringkas .peran-grid { padding: 0 20px 20px; margin: 0; }
    .kartu-peran.terpilih { box-shadow: 0 0 0 2px var(--utama); }
    .kartu-peran-aksi { display: flex; gap: 8px; flex-wrap: wrap; }
</style>
@endpush
@section('konten')
<div class="kepala-halaman">
    <div>
        <p class="kicker">Pengguna &amp; keamanan</p>
        <h1>Akun &amp; Hak Akses</h1>
        <p class="sub-judul">Tambah akun pegawai, atur peran (hak akses), dan aktifkan atau nonaktifkan akses pengguna.</p>
    </div>
    <div class="kepala-aksi">
        <a class="btn" href="{{ route('superadmin.akun.create') }}"><x-ikon nama="tambah-orang" /> Tambah Akun Pegawai</a>
    </div>
</div>

<div class="info-kotak">
    <x-ikon nama="perisai" />
    <p>Setiap penambahan, perubahan, penonaktifan, atau pengaktifan akun wajib diverifikasi dengan password Anda. Hak akses ditentukan oleh peran akun dan dijaga di sisi server.</p>
</div>

<details class="kartu hak-ringkas" @if (! request()->filled('peran')) open @endif>
    <summary>
        <span>Hak akses tiap peran <small>· menu yang bisa dibuka dan jumlah akunnya</small></span>
        <x-ikon nama="chevron-bawah" />
    </summary>
    <div class="peran-grid">
        @foreach ($daftarPeran as $p)
            @php $warna = ['', 'kuning', 'peru', 'olive'][$loop->index % 4]; @endphp
            <article @class(['kartu', 'kartu-peran', 'terpilih' => request('peran') === $p->kode_peran])>
                <div class="kartu-peran-kepala">
                    <span class="ikon-bulat {{ $warna }}"><x-ikon nama="perisai" /></span>
                    <div>
                        <h2>{{ $p->nama_peran }}</h2>
                        <code>{{ $p->kode_peran }}</code>
                    </div>
                </div>
                <div class="chip-grup">
                    @forelse ($menuPeran[$p->kode_peran] ?? [] as $menu)
                        <span class="chip">{{ $menu }}</span>
                    @empty
                        <span class="redup">—</span>
                    @endforelse
                </div>
                <div class="kartu-peran-angka">
                    <div><div class="n">{{ $p->jumlah_aktif }}</div><div class="l">Akun aktif</div></div>
                    <div><div class="n">{{ $p->jumlah_nonaktif }}</div><div class="l">Akun nonaktif</div></div>
                </div>
                <div class="kartu-peran-aksi">
                    <a class="btn btn-halus btn-kecil" href="{{ route('superadmin.akun.index', ['peran' => $p->kode_peran]) }}"><x-ikon nama="filter" /> Lihat akun</a>
                    @if (in_array($p->kode_peran, \App\Support\Peran::PEGAWAI, true))
                        <a class="btn btn-garis btn-kecil" href="{{ route('superadmin.akun.create', ['peran' => $p->kode_peran]) }}"><x-ikon nama="tambah-orang" /> Tambah</a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</details>

<form class="kartu filter-bar" method="GET" action="{{ route('superadmin.akun.index') }}">
    <label>Cari nama / email
        <span class="input-ikon">
            <x-ikon nama="cari" />
            <input name="cari" value="{{ request('cari') }}" placeholder="Ketik nama atau email">
        </span>
    </label>
    <label>Peran
        <select name="peran">
            <option value="">Semua peran</option>
            @foreach ($daftarPeran as $p)
                <option value="{{ $p->kode_peran }}" @selected(request('peran') === $p->kode_peran)>{{ $p->nama_peran }}</option>
            @endforeach
        </select>
    </label>
    <label>Status
        <select name="status">
            <option value="">Semua status</option>
            @foreach (['Aktif', 'Nonaktif'] as $s)
                <option @selected(request('status') === $s)>{{ $s }}</option>
            @endforeach
        </select>
    </label>
    <div class="aksi">
        <a class="btn btn-halus" href="{{ route('superadmin.akun.index') }}" title="Atur ulang"><x-ikon nama="atur-ulang" /> Atur ulang</a>
        <button class="btn"><x-ikon nama="filter" /> Terapkan</button>
    </div>
</form>

<div class="kartu kartu-tabel">
    <div class="tabel-wadah">
    <table>
        <thead><tr><th>Pengguna</th><th>Peran</th><th>Seksi / NIP</th><th>Status</th><th class="aksi-tabel">Aksi</th></tr></thead>
        <tbody>
        @forelse ($akun as $a)
            @php
                $pegawai = in_array($a->kodePeran(), \App\Support\Peran::PEGAWAI, true);
                $varianInisial = 'v'.(crc32($a->kodePeran() ?? '') % 5);
                $peranTampil = $a->namaPeranTampil();
                $pesertaAktif = ! $pegawai ? $a->pesertaMagang->sortByDesc('id_peserta_magang')->first() : null;
            @endphp
            <tr>
                <td>
                    <div class="sel-utama">
                        <span class="inisial {{ $varianInisial }}">{{ mb_strtoupper(mb_substr($a->nama_lengkap, 0, 1)) }}</span>
                        <div>
                            <b>{{ $a->nama_lengkap }}@if ($a->is(auth()->user())) <small class="redup" style="display:inline">(Anda)</small>@endif</b>
                            <small>{{ $a->email }}</small>
                        </div>
                    </div>
                </td>
                <td><span class="chip {{ ($pegawai || $peranTampil === 'Peserta Magang') ? 'chip-hijau' : '' }}">{{ $peranTampil }}</span></td>
                <td>
                    @if ($a->pegawai)
                        {{ $a->pegawai->seksi?->nama_seksi ?? '—' }}<br><small class="redup">{{ $a->pegawai->nip ?? '—' }}</small>
                    @else
                        <span class="redup">—</span>
                    @endif
                </td>
                <td><span class="status {{ $a->isAktif() ? 'status-sukses' : 'status-gagal' }}">{{ $a->status_akun }}</span></td>
                <td class="aksi-tabel">
                    @if ($pegawai)
                        <a class="btn btn-garis btn-kecil" href="{{ route('superadmin.akun.edit', $a) }}"><x-ikon nama="ubah" /> Ubah</a>
                    @elseif ($pesertaAktif)
                        <a class="btn btn-garis btn-kecil" href="{{ route('superadmin.akun.peserta.detail', $pesertaAktif) }}"><x-ikon nama="mata" /> Detail</a>
                    @endif
                    @unless ($a->is(auth()->user()))
                        @if ($a->isAktif())
                            <form method="POST" action="{{ route('superadmin.akun.nonaktifkan', $a) }}"
                                  data-dialog-aksi data-sandi="1" data-jenis="bahaya" data-tombol="Ya, Nonaktifkan"
                                  data-judul="Nonaktifkan akun ini?"
                                  data-pesan="Pengguna tidak akan bisa login, dan sesi yang sedang berjalan langsung diakhiri. Akun bisa diaktifkan kembali kapan saja."
                                  data-rincian="{{ json_encode(['Nama' => $a->nama_lengkap, 'Email' => $a->email, 'Peran' => $peranTampil]) }}">@csrf
                                <button class="btn btn-kecil btn-garis-bahaya">Nonaktifkan</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('superadmin.akun.aktifkan', $a) }}"
                                  data-dialog-aksi data-sandi="1" data-tombol="Ya, Aktifkan"
                                  data-judul="Aktifkan kembali akun ini?"
                                  data-pesan="Pengguna akan bisa login lagi dengan peran dan password yang sama seperti sebelumnya."
                                  data-rincian="{{ json_encode(['Nama' => $a->nama_lengkap, 'Email' => $a->email, 'Peran' => $peranTampil]) }}">@csrf
                                <button class="btn btn-kecil btn-garis">Aktifkan</button>
                            </form>
                        @endif
                    @endunless
                </td>
            </tr>
        @empty
            <tr><td colspan="5">
                <div class="kosong">
                    <div class="ilustrasi"><x-ikon nama="cari" /></div>
                    <b>Tidak ada akun yang cocok.</b>
                    Coba ubah kata kunci atau filter pencarian.
                </div>
            </td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $akun->links() }}
</div>
@include('partials.dialog-aksi')
@endsection
