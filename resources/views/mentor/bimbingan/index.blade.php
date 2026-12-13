@extends('layouts.app')
@section('judul', 'Peserta Bimbingan')
@section('konten')

@php
    $statusMagangKelas = [
        'Aktif'       => 'status-sukses',
        'Belum Mulai' => 'status-peringatan',
        'Selesai'     => 'status-info',
        'Dihentikan'  => 'status-gagal',
    ];
    $adaFilter = $cari !== '' || $statusAktif !== null || $jalurAktif !== null;
@endphp

<div class="kepala-halaman">
    <div>
        <p class="kicker">
            Pembimbingan
            @if ($pegawai->seksi)
                &middot; Seksi {{ $pegawai->seksi->nama_seksi }}
            @endif
        </p>
        <h1>Peserta Bimbingan</h1>
    </div>
</div>

@if ($ringkasan['total'] === 0)
    <div class="kartu">
        <div class="kosong">
            <div class="ilustrasi"><x-ikon nama="pengguna" /></div>
            <b>Belum Ada Peserta Bimbingan</b>
            Saat ini belum ada peserta magang yang ditugaskan kepada Anda.
            Peserta bimbingan akan ditampilkan di halaman ini setelah proses penempatan mentor selesai.
        </div>
    </div>
@else

    <div class="statistik-grid">
        <div class="stat">
            <span class="ikon-bulat"><x-ikon nama="pengguna" /></span>
            <div class="nilai">{{ $ringkasan['total'] }}</div>
            <div class="label">Total peserta bimbingan</div>
        </div>
        <div class="stat stat--olive">
            <span class="ikon-bulat"><x-ikon nama="centang" /></span>
            <div class="nilai">{{ $ringkasan['aktif'] }}</div>
            <div class="label">Sedang aktif magang</div>
        </div>
        <div class="stat stat--kuning">
            <span class="ikon-bulat"><x-ikon nama="jam" /></span>
            <div class="nilai">{{ $ringkasan['belum_mulai'] }}</div>
            <div class="label">Belum mulai</div>
        </div>
        <div class="stat stat--peru">
            <span class="ikon-bulat"><x-ikon nama="medali" /></span>
            <div class="nilai">{{ $ringkasan['selesai'] }}</div>
            <div class="label">Magang selesai</div>
        </div>
    </div>

    <form class="kartu filter-bar" method="GET" action="{{ route('mentor.bimbingan.index') }}">
        <label>Cari peserta
            <span class="input-ikon">
                <x-ikon nama="cari" />
                <input name="cari"
                       value="{{ $cari }}"
                       placeholder="Nama, NIM/NIS, institusi, atau prodi"
                       autocomplete="off">
            </span>
        </label>
        <label>Status magang
            <select name="status">
                <option value="">Semua status</option>
                @foreach (\App\Models\PesertaMagang::STATUS as $s)
                    <option value="{{ $s }}" @selected($statusAktif === $s)>{{ $s }}</option>
                @endforeach
            </select>
        </label>
        <label>Jalur magang
            <select name="jalur">
                <option value="">Semua jalur</option>
                <option value="DTI" @selected($jalurAktif === 'DTI')>Rekrutmen DTI</option>
                <option value="INSTITUSI" @selected($jalurAktif === 'INSTITUSI')>Institusi</option>
            </select>
        </label>
        <div class="aksi">
            @if ($adaFilter)
                <a class="btn btn-halus" href="{{ route('mentor.bimbingan.index') }}" title="Atur ulang filter">
                    <x-ikon nama="atur-ulang" /> Atur ulang
                </a>
            @endif
            <button class="btn" type="submit"><x-ikon nama="filter" /> Terapkan</button>
        </div>
    </form>

    <div class="kartu kartu-tabel">
        <div class="kartu-kepala">
            <div class="kartu-judul">
                <span class="ikon-bulat"><x-ikon nama="pengguna" /></span>
                <div>
                    <h2>Daftar peserta bimbingan</h2>
                    <p>
                        @if ($adaFilter)
                            Menampilkan {{ $pesertaBimbingan->total() }} peserta yang sesuai filter.
                        @else
                            Total {{ $pesertaBimbingan->total() }} peserta magang di bawah bimbingan Anda.
                        @endif
                    </p>
                </div>
            </div>
        </div>

        <div class="tabel-wadah">
            <table>
                <thead>
                    <tr>
                        <th>Peserta</th>
                        <th>Institusi &amp; Prodi</th>
                        <th>Seksi &amp; Periode</th>
                        <th>Ringkasan Pembimbingan</th>
                        <th>Status</th>
                        <th class="aksi-tabel">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($pesertaBimbingan as $p)
                    @php
                        $calon     = $p->calonPeserta();
                        $pengajuan = $calon?->pengajuan;
                        $jalur     = $pengajuan?->jalur;
                        $nama      = $calon?->nama_lengkap ?? $p->pengguna?->nama_lengkap ?? '—';
                        $institusi = $calon?->institusi_asal ?: ($pengajuan?->nama_institusi ?: '—');
                        $prodi     = $calon?->jurusan_prodi;
                        $evaluasi  = $p->evaluasiPeserta;
                    @endphp
                    <tr>
                        <td>
                            <div class="sel-utama">
                                <span class="inisial v{{ abs(crc32($nama)) % 5 }}">
                                    {{ mb_strtoupper(mb_substr($nama, 0, 1)) }}
                                </span>
                                <div>
                                    <b>{{ $nama }}</b>
                                    @if ($calon?->nomor_induk_pendidikan)
                                        <small>{{ $calon->nomor_induk_pendidikan }}</small>
                                    @endif
                                    @if ($p->pengguna?->email)
                                        <small>{{ $p->pengguna->email }}</small>
                                    @endif
                                    @if ($calon?->no_hp)
                                        <small>{{ $calon->no_hp }}</small>
                                    @endif
                                </div>
                            </div>
                        </td>

                        <td>
                            <span class="chip {{ $jalur === 'DTI' ? 'chip-hijau' : '' }}">
                                {{ $jalur === 'DTI' ? 'Rekrutmen DTI' : ($jalur === 'INSTITUSI' ? 'Institusi' : '—') }}
                            </span>
                            <div style="margin-top:5px;font-weight:500">{{ $institusi }}</div>
                            @if ($prodi)
                                <small class="redup" style="display:block">{{ $prodi }}</small>
                            @endif
                            @if ($jalur === 'DTI' && $pengajuan?->program?->nama_program)
                                <small class="redup" style="display:block">{{ $pengajuan->program->nama_program }}</small>
                            @endif
                        </td>

                        <td>
                            @if ($p->seksi)
                                <div style="font-weight:500">{{ $p->seksi->nama_seksi }}</div>
                            @else
                                <span class="redup">—</span>
                            @endif
                            <small class="redup" style="display:block;white-space:nowrap;margin-top:3px">
                                <x-ikon nama="kalender" />
                                {{ $p->tanggal_mulai?->format('d M Y') ?? '—' }} &ndash; {{ $p->tanggal_selesai?->format('d M Y') ?? '—' }}
                            </small>
                            @if ($p->tanggal_penempatan)
                                <small class="redup" style="display:block">
                                    Ditempatkan {{ $p->tanggal_penempatan->format('d M Y') }}
                                </small>
                            @endif
                        </td>

                        <td>
                            <div class="chip-grup">
                                <span class="angka-pil">{{ $p->tugas_selesai_count }}/{{ $p->tugas_count }} tugas selesai</span>
                                <span class="chip">{{ $p->logbook_disetujui_count }} logbook disetujui</span>
                            </div>
                            @if ($evaluasi)
                                <small class="redup" style="display:block;margin-top:5px">
                                    Evaluasi: <b>{{ $evaluasi->status_evaluasi }}</b>
                                </small>
                            @endif
                            @if ($p->presensi->isNotEmpty())
                                <details style="margin-top:8px">
                                    <summary>Pulang lebih awal (5 catatan terbaru)</summary>
                                    @foreach ($p->presensi as $catatanPresensi)
                                        <div style="margin-top:8px">
                                            <b>{{ $catatanPresensi->tanggal->format('d/m/Y') }} · {{ $catatanPresensi->waktu_checkout?->format('H:i') }}</b>
                                            @include('peserta.presensi._pulang_awal', ['presensi' => $catatanPresensi])
                                        </div>
                                    @endforeach
                                </details>
                            @endif
                        </td>

                        <td>
                            <span class="status {{ $p->kelasStatusTampilan() }}">
                                {{ $p->statusBerdasarkanTanggal() }}
                            </span>
                        </td>

                        <td class="aksi-tabel">
                            <div style="display:inline-flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">
                                <a class="btn btn-garis btn-kecil" href="{{ route('mentor.presensi.index', ['cari' => $p->pengguna->email]) }}">Presensi</a>
                                <a class="btn btn-garis btn-kecil"
                                   href="{{ route('mentor.tugas.index', ['q' => $nama]) }}"
                                   title="Lihat tugas peserta ini">
                                    <x-ikon nama="tugas" /> Tugas
                                </a>
                                @if ($p->status_magang === 'Aktif')
                                    <a class="btn btn-kecil"
                                       href="{{ route('mentor.evaluasi.edit', $p) }}"
                                       title="Catat atau lihat evaluasi peserta">
                                        <x-ikon nama="medali" /> Evaluasi
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="kosong">
                                <div class="ilustrasi"><x-ikon nama="cari" /></div>
                                <b>Tidak ada peserta yang cocok.</b>
                                Tidak ditemukan peserta bimbingan yang sesuai dengan kata kunci atau filter yang dipilih.
                                <br>
                                <a class="btn btn-halus" href="{{ route('mentor.bimbingan.index') }}">
                                    <x-ikon nama="atur-ulang" /> Tampilkan semua peserta
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($pesertaBimbingan->hasPages())
            <div class="pagination-bar">
                {{ $pesertaBimbingan->links() }}
            </div>
        @endif
    </div>

@endif
@endsection
