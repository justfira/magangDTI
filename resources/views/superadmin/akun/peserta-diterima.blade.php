@extends('layouts.app')
@section('judul', 'Aktivasi Peserta Magang')
@section('konten')

<div class="kepala-halaman">
    <div>
        <p class="kicker">Manajemen Akun</p>
        <h1>Aktivasi Peserta Magang</h1>
    </div>
    <div class="kepala-aksi">
        <a class="btn btn-garis" href="{{ route('superadmin.akun.index') }}">
            <x-ikon nama="pengguna" /> Kelola Akun Pegawai
        </a>
    </div>
</div>

@if (session('aktivasi_berhasil'))
    @include('superadmin.akun._modal-kredensial', ['dataModal' => session('aktivasi_berhasil')])
@endif

<div class="tab-bar">
    @foreach ($daftarTab as $kunci => $label)
        <a class="tab {{ $tab === $kunci ? 'aktif' : '' }}"
           href="{{ route('superadmin.akun.diterima', array_filter(['tab' => $kunci, 'cari' => $cari])) }}">
            {{ $label }}
            @if ($kunci === 'menunggu' && $jumlahMenunggu > 0)
                <span class="badge-tab">{{ $jumlahMenunggu }}</span>
            @endif
        </a>
    @endforeach
</div>

<form class="kartu filter-bar" method="GET" action="{{ route('superadmin.akun.diterima') }}">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <label>{{ $tab === 'riwayat' ? 'Cari peserta magang' : 'Cari calon peserta' }}
        <span class="input-ikon">
            <x-ikon nama="cari" />
            <input name="cari"
                   value="{{ $cari }}"
                   placeholder="Nama, email, atau institusi/program"
                   autocomplete="off">
        </span>
    </label>
    <div class="aksi">
        @if ($cari !== '')
            <a class="btn btn-halus" href="{{ route('superadmin.akun.diterima', ['tab' => $tab]) }}">
                <x-ikon nama="atur-ulang" /> Atur ulang
            </a>
        @endif
        <button class="btn"><x-ikon nama="cari" /> Cari</button>
    </div>
</form>

<div class="kartu kartu-tabel">

    @if ($cari !== '')
        <div class="kartu-kepala" style="padding:12px 22px 0">
            <div class="kartu-judul">
                <span class="ikon-bulat"><x-ikon nama="cari" /></span>
                <div>
                    <h2 style="font-size:14px;margin:0">Hasil pencarian</h2>
                    <p style="margin:0;font-size:12.5px;color:var(--redup)">
                        {{ $keputusan->total() }} {{ $tab === 'riwayat' ? 'peserta magang' : 'calon peserta' }} ditemukan
                        untuk &ldquo;<b>{{ $cari }}</b>&rdquo;
                    </p>
                </div>
            </div>
        </div>
    @endif

    <div class="tabel-wadah">
        <table>
            <thead>
                <tr>
                    <th>{{ $tab === 'riwayat' ? 'Peserta Magang' : 'Calon Peserta' }}</th>
                    <th>Email</th>
                    <th>Institusi / Program</th>
                    <th>Jalur</th>
                    <th>Tanggal Keputusan</th>
                    @if ($tab === 'riwayat')
                        <th>Tanggal Mulai</th>
                        <th>Tanggal Selesai</th>
                        <th>Status Magang</th>
                        <th class="aksi-tabel">Aksi</th>
                    @else
                        <th>Periode Magang</th>
                        <th class="aksi-tabel">Aksi</th>
                    @endif
                </tr>
            </thead>
            <tbody>

            @forelse ($keputusan as $k)
                @php
                    $c     = $k->calon;
                    $p     = $c?->pengajuan;
                    $jalur = $p?->jalur ?? '—';
                    $pm    = $k->pesertaMagang;

                    $labelSumber = $jalur === 'INSTITUSI'
                        ? ($p?->nama_institusi ?? '—')
                        : ($p?->diajukanOleh?->nama_lengkap ?? '—');

                    $modalId = 'modal-aktivasi-' . $k->id_keputusan;

                    $periodeMulai   = $p?->periodeMulaiMagang();
                    $periodeSelesai = $p?->periodeSelesaiMagang();
                    if ($jalur === 'DTI' && (! $periodeMulai || ! $periodeSelesai)) {
                        $hariIniDti     = \Illuminate\Support\Carbon::today(\App\Models\PesertaMagang::ZONA_WAKTU);
                        $periodeMulai   = $periodeMulai ?? $hariIniDti;
                        $periodeSelesai = $periodeSelesai ?? $hariIniDti->copy()->addMonths(3);
                    }
                    $periodeValid        = $periodeMulai !== null && $periodeSelesai !== null && ! $periodeSelesai->lt($periodeMulai);
                    $periodeMulaiLabel   = $periodeMulai?->copy()->locale('id')->translatedFormat('d F Y') ?? '—';
                    $periodeSelesaiLabel = $periodeSelesai?->copy()->locale('id')->translatedFormat('d F Y') ?? '—';

                    $statusTampil = $pm?->statusBerdasarkanTanggal();
                    $kelasStatus  = $pm?->kelasStatusTampilan() ?? 'status-netral';
                @endphp

                <tr>
                    <td>
                        <div class="sel-utama">
                            <span class="inisial v{{ abs(crc32($c?->nama_lengkap ?? '')) % 5 }}">
                                {{ mb_strtoupper(mb_substr($c?->nama_lengkap ?? '?', 0, 1)) }}
                            </span>
                            <div>
                                <b>{{ $c?->nama_lengkap ?? '—' }}</b>
                                @if ($c?->nomor_induk_pendidikan)
                                    <small class="redup">{{ $c->nomor_induk_pendidikan }}</small>
                                @endif
                            </div>
                        </div>
                    </td>

                    <td>
                        <span style="font-size:13px">{{ $c?->email ?? '—' }}</span>
                        @if ($tab === 'riwayat' && $pm?->pengguna)
                            <small class="redup" style="display:block">Akun: {{ $pm->pengguna->email }}</small>
                        @endif
                    </td>

                    <td>
                        <span>{{ $labelSumber }}</span>
                        @if ($c?->jurusan_prodi)
                            <small class="redup" style="display:block">{{ $c->jurusan_prodi }}</small>
                        @endif
                    </td>

                    <td>
                        <span class="status {{ $jalur === 'INSTITUSI' ? 'status-info' : 'status-netral' }}">
                            {{ $jalur }}
                        </span>
                    </td>

                    <td>
                        <span style="font-size:13px">
                            {{ $k->waktu_keputusan?->format('d M Y') ?? '—' }}
                        </span>
                    </td>

                    @if ($tab === 'riwayat')
                        <td>{{ $pm?->tanggal_mulai?->format('d M Y') ?? '—' }}</td>

                        <td>{{ $pm?->tanggal_selesai?->format('d M Y') ?? '—' }}</td>

                        <td>
                            <span class="status {{ $kelasStatus }}">
                                {{ $statusTampil ?? '—' }}
                            </span>
                        </td>

                        <td class="aksi-tabel">
                            @if ($pm)
                                <a class="btn btn-garis btn-kecil"
                                   href="{{ route('superadmin.akun.peserta.detail', $pm) }}">
                                    <x-ikon nama="mata" /> Detail
                                </a>
                            @endif
                        </td>

                    @else
                        <td>
                            @if ($periodeValid)
                                <span style="font-size:13px">{{ $periodeMulai->format('d M Y') }} – {{ $periodeSelesai->format('d M Y') }}</span>
                            @else
                                <span class="status status-peringatan">Belum diisi</span>
                            @endif
                        </td>
                        <td class="aksi-tabel">
                            <button type="button"
                                    class="btn btn-kecil"
                                    onclick="bukaPanel('{{ $modalId }}')">
                                <x-ikon nama="centang-saja" /> Aktifkan
                            </button>
                        </td>
                    @endif
                </tr>

                @if ($tab === 'menunggu')
                <tr class="baris-panel" id="baris-{{ $modalId }}" style="display:none">
                    <td colspan="7" style="padding:0">
                        <div class="panel-rekomendasi">

                            <div class="panel-rek-kepala">
                                <span class="ikon-bulat hijau"><x-ikon nama="centang-saja" /></span>
                                <div>
                                    <b>Aktivasi untuk {{ $c?->nama_lengkap }}</b>
                                    <small class="redup">
                                        {{ $p?->kode_pengajuan ?? '—' }}
                                        &mdash;
                                        @if ($jalur === 'INSTITUSI')
                                            Institusi: {{ $p?->nama_institusi ?? '—' }}
                                        @else
                                            Pendaftar: {{ $p?->diajukanOleh?->nama_lengkap ?? '—' }}
                                        @endif
                                        &mdash; Jalur <b>{{ $jalur }}</b>
                                    </small>
                                </div>
                                <button type="button"
                                        class="btn-tutup-modal"
                                        onclick="tutupPanel('{{ $modalId }}')"
                                        title="Tutup">
                                    <x-ikon nama="silang" />
                                </button>
                            </div>

                            @if ($jalur === 'INSTITUSI')
                                <div class="kartu-info" style="margin:12px 20px 0;padding:10px 14px;background:rgba(234,179,8,.08);border-left:3px solid #ca8a04;border-radius:0 4px 4px 0;font-size:13px">
                                    <b>Catatan jalur INSTITUSI:</b> Jika email <code>{{ $c?->email }}</code>
                                    belum terdaftar, sistem akan membuat akun baru dengan peran PESERTA
                                    dan menampilkan password sementara setelah aktivasi.
                                    Periode magang diambil otomatis dari formulir pendaftaran institusi.
                                </div>
                            @endif

                            <form method="POST"
                                  id="form-{{ $modalId }}"
                                  action="{{ route('superadmin.akun.aktivasi', $k) }}"
                                  data-mulai="{{ $periodeMulaiLabel }}"
                                  data-selesai="{{ $periodeSelesaiLabel }}"
                                  onsubmit="return konfirmasiAktivasi(this, '{{ $c?->nama_lengkap ?? 'peserta ini' }}')">
                                @csrf

                                <div class="panel-rek-isi">
                                    <div>
                                        <span class="redup" style="display:block;font-size:12px;margin-bottom:4px">Tanggal Mulai Magang</span>
                                        <b style="font-size:14.5px">{{ $periodeMulaiLabel }}</b>
                                    </div>
                                    <div>
                                        <span class="redup" style="display:block;font-size:12px;margin-bottom:4px">Tanggal Selesai Magang</span>
                                        <b style="font-size:14.5px">{{ $periodeSelesaiLabel }}</b>
                                    </div>
                                </div>
                                <p class="redup" style="margin:4px 20px 0;font-size:12.5px">
                                    @if ($periodeValid)
                                        Periode magang ditetapkan otomatis dari data pendaftaran {{ $jalur === 'INSTITUSI' ? 'institusi' : 'program' }}.
                                    @else
                                        <span style="color:var(--gagal)">Periode magang belum tersedia pada data pendaftaran ini sehingga aktivasi belum dapat diproses.</span>
                                    @endif
                                </p>

                                <div class="panel-rek-kaki">
                                    <button type="button"
                                            class="btn btn-garis"
                                            onclick="tutupPanel('{{ $modalId }}')">
                                        Batal
                                    </button>
                                    <button type="submit" class="btn" @disabled(! $periodeValid)>
                                        <x-ikon nama="centang-saja" /> Simpan &amp; Aktifkan
                                    </button>
                                </div>
                            </form>

                        </div>
                    </td>
                </tr>
                @endif

            @empty
                <tr>
                    <td colspan="{{ $tab === 'riwayat' ? 9 : 7 }}" class="kosong">
                        <div class="empty-state">
                            <x-ikon nama="{{ $tab === 'menunggu' ? 'centang' : 'berkas' }}" />
                            <p>
                                @if ($cari !== '')
                                    Tidak ada {{ $tab === 'riwayat' ? 'peserta magang' : 'calon peserta' }} ditemukan untuk pencarian &ldquo;<b>{{ $cari }}</b>&rdquo;.
                                @elseif ($tab === 'menunggu')
                                    Semua calon peserta yang diterima sudah diaktifkan.
                                @else
                                    Belum ada peserta magang yang sudah diaktifkan.
                                @endif
                            </p>
                        </div>
                    </td>
                </tr>
            @endforelse

            </tbody>
        </table>
    </div>

    @if ($keputusan->hasPages())
        <div class="pagination-bar">
            {{ $keputusan->links() }}
        </div>
    @endif

</div>

<dialog class="dialog-aksi" id="modal-konfirmasi-aktivasi" aria-labelledby="judul-konf-aktivasi">
    <div class="isi">
        <span class="dialog-ikon"><x-ikon nama="centang-saja" /></span>
        <div class="dialog-badan">
            <h2 id="judul-konf-aktivasi">Konfirmasi Aktivasi Peserta</h2>
            <p id="ket-konf-aktivasi">Pastikan tanggal mulai dan selesai magang sudah sesuai.</p>
            <dl class="rincian">
                <dt>Peserta</dt>
                <dd id="konf-nama-peserta">—</dd>
                <dt>Tanggal Mulai</dt>
                <dd id="konf-tgl-mulai">—</dd>
                <dt>Tanggal Selesai</dt>
                <dd id="konf-tgl-selesai">—</dd>
            </dl>
        </div>
    </div>
    <div class="kaki">
        <button type="button" class="btn btn-garis" onclick="tutupModalKonfirmasi()">Batal</button>
        <button type="button" class="btn" id="btn-lanjut-aktivasi" onclick="kirimFormAktivasi()">
            <x-ikon nama="centang-saja" /> Ya, Aktifkan
        </button>
    </div>
</dialog>

<style>
.panel-rekomendasi {
    background: var(--permukaan, #f9fafb);
    border-top: 2px solid var(--utama, #166534);
    padding: 0 0 16px;
}
.panel-rek-kepala {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 20px;
    border-bottom: 1px solid var(--batas, #e5e7eb);
}
.panel-rek-kepala .btn-tutup-modal {
    margin-left: auto;
    background: none;
    border: none;
    cursor: pointer;
    color: var(--redup, #6b7280);
    padding: 4px;
    display: flex;
    align-items: center;
}
.panel-rek-isi {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    padding: 16px 20px 8px;
}
@media (max-width: 600px) {
    .panel-rek-isi { grid-template-columns: 1fr; }
}
.panel-rek-isi label { display: flex; flex-direction: column; gap: 6px; font-size: 13.5px; font-weight: 500; }
.panel-rek-isi input[type=date] {
    border: 1.5px solid var(--batas, #d1d5db);
    border-radius: 6px;
    padding: 7px 10px;
    font-size: 14px;
    width: 100%;
}
.panel-rek-kaki {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding: 12px 20px 0;
}
.ikon-bulat.hijau { background: rgba(22,101,52,.12); color: var(--utama, #166534); }
.err-pilih {
    display: none;
    color: var(--gagal, #dc2626);
    font-size: 12.5px;
    font-weight: 500;
    margin: 4px 0 0;
    padding: 5px 10px;
    background: rgba(220,38,38,.07);
    border-left: 3px solid var(--gagal, #dc2626);
    border-radius: 0 4px 4px 0;
}
.status-info { background: rgba(37,99,235,.1); color: #1d4ed8; }
.badge-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 20px;
    height: 18px;
    padding: 0 5px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    background: var(--utama, #166534);
    color: #fff;
    margin-left: 6px;
    vertical-align: middle;
}
.tab.aktif .badge-tab { background: #fff; color: var(--utama, #166534); }
</style>

<script>
function bukaPanel(id) {
    document.querySelectorAll('.baris-panel').forEach(function (el) {
        el.style.display = 'none';
    });
    var baris = document.getElementById('baris-' + id);
    if (baris) {
        baris.style.display = '';
        baris.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function tutupPanel(id) {
    var baris = document.getElementById('baris-' + id);
    if (baris) baris.style.display = 'none';
}

var formAktivasiTertunda = null;

function konfirmasiAktivasi(form, nama) {
    if (form.dataset.sudahKonfirmasi === '1') {
        return true;
    }
    var mulai   = form.dataset.mulai || '—';
    var selesai = form.dataset.selesai || '—';

    var modal = document.getElementById('modal-konfirmasi-aktivasi');
    if (!modal || typeof modal.showModal !== 'function') {
        return true;
    }

    formAktivasiTertunda = form;
    document.getElementById('konf-nama-peserta').textContent = nama;
    document.getElementById('konf-tgl-mulai').textContent = mulai;
    document.getElementById('konf-tgl-selesai').textContent = selesai;
    modal.showModal();
    return false;
}

function tutupModalKonfirmasi() {
    var modal = document.getElementById('modal-konfirmasi-aktivasi');
    if (modal && modal.open) { modal.close(); }
    formAktivasiTertunda = null;
}

function kirimFormAktivasi() {
    if (!formAktivasiTertunda) { return; }
    var form = formAktivasiTertunda;
    form.dataset.sudahKonfirmasi = '1';
    tutupModalKonfirmasi();
    form.submit();
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.baris-panel').forEach(function (el) {
            el.style.display = 'none';
        });
    }
});
</script>

@endsection
