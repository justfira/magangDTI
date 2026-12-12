@extends('layouts.app')
@section('judul', 'Daftar Tugas')
@section('konten')
<div class="kepala-halaman">
    <div>
        <p class="kicker">Kegiatan Magang</p>
        <h1>Tugas dan Proyek Saya</h1>
    </div>
</div>

<div class="statistik-grid">
    <div class="stat">
        <span class="ikon-bulat"><x-ikon nama="tugas" /></span>
        <div class="nilai">{{ $totalTugas }}</div>
        <div class="label">Total Tugas</div>
    </div>
    <div class="stat stat--olive">
        <span class="ikon-bulat olive"><x-ikon nama="jam" /></span>
        <div class="nilai">{{ $tugasDitugaskan }}</div>
        <div class="label">Ditugaskan</div>
    </div>
    <div class="stat stat--kuning">
        <span class="ikon-bulat kuning"><x-ikon nama="papan-centang" /></span>
        <div class="nilai">{{ $tugasDiserahkan }}</div>
        <div class="label">Diserahkan</div>
    </div>
    <div class="stat stat--peru">
        <span class="ikon-bulat peru"><x-ikon nama="centang" /></span>
        <div class="nilai">{{ $tugasSelesai }}</div>
        <div class="label">Selesai</div>
    </div>
</div>

<div class="kartu kartu-tabel">
    <div class="kartu-kepala" style="padding: 16px 20px;">
        <form method="GET" action="{{ route('peserta.tugas.index') }}" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; width: 100%;">
            <div style="flex: 1; min-width: 220px; position: relative;">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari judul tugas..." style="margin: 0; padding-left: 36px;">
                <span style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: var(--redup); pointer-events: none;">
                    <x-ikon nama="cari" />
                </span>
            </div>
            <select name="status" style="margin: 0; width: auto; min-width: 220px;">
                <option value="">Semua Status ({{ $totalTugas }})</option>
                <option value="belum_dikerjakan" @selected(request('status') === 'belum_dikerjakan')>Belum Dikerjakan ({{ $tugasBelumDikerjakan }})</option>
                <option value="Diserahkan" @selected(request('status') === 'Diserahkan')>Diserahkan ({{ $tugasDiserahkan }})</option>
                <option value="Perlu Perbaikan" @selected(request('status') === 'Perlu Perbaikan')>Perlu Perbaikan ({{ $tugasPerluPerbaikan }})</option>
                <option value="terlambat" @selected(request('status') === 'terlambat')>Terlambat ({{ $tugasTerlambat }})</option>
                <option value="Selesai" @selected(request('status') === 'Selesai')>Selesai ({{ $tugasSelesai }})</option>
            </select>
            <button class="btn btn-garis btn-kecil" type="submit"><x-ikon nama="filter" /> Filter</button>
            @if (request()->hasAny(['q', 'status', 'tab']))
                <a class="btn btn-halus btn-kecil" href="{{ route('peserta.tugas.index') }}">Reset</a>
            @endif
        </form>
    </div>

    <div class="tabel-wadah">
        <table>
            <thead>
                <tr>
                    <th>Judul Tugas</th>
                    <th>Mentor Pembimbing</th>
                    <th>Tenggat</th>
                    <th>Progres</th>
                    <th>Status</th>
                    <th class="aksi-tabel">Aksi</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($daftarTugas as $tugas)
                @php
                    $namaMentor = $tugas->pesertaMagang?->mentor?->pengguna?->nama_lengkap ?? 'Mentor';
                    $urutanAktif = $tugas->urutanProgresTerakhir();
                    $kelasStatus = match ($tugas->status) {
                        'Diserahkan' => 'status-peringatan',
                        'Selesai' => 'status-sukses',
                        'Perlu Perbaikan' => 'status-gagal',
                        default => 'status-netral',
                    };
                @endphp
                <tr>
                    <td>
                        <div class="sel-utama">
                            <span class="inisial v{{ $loop->index % 5 }}"><x-ikon nama="tugas" /></span>
                            <div>
                                <b>{{ $tugas->judul }}</b>
                                <small class="redup" style="display:block; max-width: 320px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $tugas->deskripsi }}</small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <b>{{ $namaMentor }}</b>
                    </td>
                    <td>
                        <div><span class="sel-ikon"><x-ikon nama="kalender" />{{ $tugas->tenggat?->format('d/m/Y') }}</span></div>
                        @if ($tugas->tenggat)
                            <small class="redup" style="display: block; margin-top: 2px; padding-left: 22px;">{{ $tugas->tenggat->format('H:i') }} WIB</small>
                        @endif
                    </td>
                    <td>
                        <span class="chip">Progres ke-{{ $urutanAktif }} dari {{ $tugas->jumlah_progres }}</span>
                    </td>
                    <td>
                        @if ($tugas->apakahMelewatiTenggat())
                            <span class="status status-netral">Belum Dikerjakan</span>
                            <div style="margin-top: 4px;">
                                <span class="chip" style="font-size: 11px; font-weight: 600; background: rgba(239, 68, 68, 0.12); color: var(--gagal);">Terlambat</span>
                            </div>
                        @else
                            <span class="status {{ $kelasStatus }}">{{ $tugas->status }}</span>
                            @if (in_array($tugas->status, ['Diserahkan', 'Selesai'], true) && $tugas->progresTerakhir())
                                <div style="margin-top: 4px;">
                                    @if ($tugas->progresTerakhir()->apakahTerlambat())
                                        <span class="chip" style="font-size: 11px; font-weight: 600; background: rgba(239, 68, 68, 0.12); color: var(--gagal);">Terlambat</span>
                                    @else
                                        <span class="chip" style="font-size: 11px; font-weight: 600; background: rgba(34, 197, 94, 0.12); color: var(--sukses);">Tepat Waktu</span>
                                    @endif
                                </div>
                            @endif
                        @endif
                        @if ($tugas->status === 'Selesai' && $tugas->nilai !== null)
                            <div style="margin-top: 4px;">
                                <span class="chip" style="font-size: 11px; font-weight: 700; color: var(--sukses);">
                                    <x-ikon nama="medali" style="width: 12px; height: 12px; vertical-align: -1px;" /> Nilai: {{ $tugas->nilai }}
                                </span>
                            </div>
                        @endif
                    </td>
                    <td class="aksi-tabel">
                        <a class="btn btn-garis btn-kecil" href="{{ route('peserta.tugas.show', $tugas) }}">
                            <x-ikon nama="mata" /> Detail dan Progres
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <div class="kosong">
                            <div class="ilustrasi"><x-ikon nama="tugas" /></div>
                            <b>Belum ada tugas</b>
                            Anda belum memiliki tugas yang diberikan oleh mentor pembimbing.
                        </div>
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $daftarTugas->links() }}
</div>
@endsection
