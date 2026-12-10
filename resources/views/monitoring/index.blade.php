@extends('layouts.app')
@section('judul', 'Monitoring Program Magang')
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
    .tabel-gulir table.tabel-angka { min-width: 620px; }
    .ringkasan-monitoring { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .isi-kartu { padding: 0 22px; }
    .isi-kartu .form label { max-width: 320px; }
    @media (max-width: 1000px) { .ringkasan-monitoring { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; } }

    /* Rekap presensi per peserta: chip H/I/T/A + persentase + bar. */
    .rekap { display: grid; gap: 8px; min-width: 200px; }
    .rekap-chip { display: flex; flex-wrap: wrap; gap: 5px; }
    .rekap-chip span {
        display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; border-radius: 999px;
        font-size: 11.5px; font-weight: 600; border: 1px solid; white-space: nowrap; cursor: help;
    }
    .rekap-chip .h { background: #E3F4E9; color: var(--sukses, #037A3B); border-color: rgba(3, 122, 59, .25); }
    .rekap-chip .i { background: #E4F0EF; color: var(--info, #0E6E63); border-color: rgba(14, 110, 99, .25); }
    .rekap-chip .t { background: #FBF3CD; color: var(--peringatan); border-color: rgba(205, 175, 20, .45); }
    .rekap-chip .a { background: #FBEAEA; color: var(--gagal, #B23A3A); border-color: rgba(178, 58, 58, .25); }
    .rekap-persen { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
    .rekap-persen b { font-size: 15px; font-variant-numeric: tabular-nums; }
    .rekap-persen b.baik { color: var(--sukses, #037A3B); }
    .rekap-persen b.cukup { color: var(--peringatan); }
    .rekap-persen b.kurang { color: var(--gagal, #B23A3A); }
    .rekap-bar { height: 6px; border-radius: 999px; background: var(--olive-muda); overflow: hidden; }
    .rekap-bar > span { display: block; height: 100%; border-radius: inherit; background: var(--utama); }
    .rekap-bar > span.cukup { background: #D9B51F; }
    .rekap-bar > span.kurang { background: var(--gagal, #B23A3A); }
    .rekap small { font-size: 12px; color: var(--redup); }
    .rekap .hari-ini { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--redup); }

    /* Tombol "i" di judul kolom Presensi + kotak penjelasan. */
    .judul-info { display: inline-flex; align-items: center; gap: 6px; }
    .tombol-info {
        width: 18px; height: 18px; padding: 0; border-radius: 50%; cursor: pointer;
        display: inline-grid; place-items: center; border: 1px solid var(--garis-kuat); background: #fff;
        color: var(--utama-tua); font: italic 700 11.5px/1 Georgia, 'Times New Roman', serif; text-transform: none; letter-spacing: 0;
        transition: background .15s, border-color .15s, color .15s;
    }
    .tombol-info:hover, .tombol-info[aria-expanded="true"] { background: var(--utama); border-color: var(--utama); color: #fff; }
    .kotak-info {
        position: fixed; z-index: 60; padding: 14px 16px 12px; border-radius: 14px;
        background: var(--permukaan); border: 1px solid var(--garis); box-shadow: var(--bayangan-kuat);
        font-size: 13px; line-height: 1.5; color: var(--teks); text-align: left;
    }
    .kotak-info[hidden] { display: none; }
    .kotak-info-kepala { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
    .kotak-info-kepala b { font-size: 14px; }
    .tutup-info { border: 0; background: none; font-size: 20px; line-height: 1; color: var(--redup); cursor: pointer; padding: 0 2px; }
    .tutup-info:hover { color: var(--teks); }
    .daftar-arti { list-style: none; margin: 0; padding: 0; display: grid; gap: 7px; }
    .daftar-arti li { display: flex; gap: 9px; align-items: flex-start; }
    .daftar-arti .rekap-chip span { min-width: 26px; justify-content: center; cursor: default; }
    .contoh-info { margin: 10px 0 8px; padding: 8px 10px; border-radius: 10px; background: var(--permukaan-2); border: 1px solid var(--garis); }
    .catatan-info { margin: 0; padding-left: 16px; color: var(--redup); font-size: 12.5px; }
    .catatan-info b.baik { color: var(--sukses, #037A3B); }
    .catatan-info b.cukup { color: var(--peringatan); }
    .catatan-info b.kurang { color: var(--gagal, #B23A3A); }
    /* Kartu ekspor laporan bulanan. */
    .laporan-bulanan { display: flex; justify-content: space-between; align-items: flex-end; gap: 14px 24px; flex-wrap: wrap; }
    .laporan-bulanan h2 { margin: 0 0 4px; }
    .laporan-bulanan .laporan-teks p { margin: 0; font-size: 13.5px; }
    .form-ekspor { display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap; }
    .kartu .form-ekspor label { margin: 0; }
    .form-ekspor select[name=bln] { min-width: 150px; }
    .form-ekspor select[name=tahun] { min-width: 100px; }
    .form-ekspor .btn .ikon { width: 17px; height: 17px; }
</style>
@endpush
@section('konten')
<div class="kepala-halaman">
    <h1>Monitoring Program Magang</h1>
    <p class="sub-judul">
        {{ now()->translatedFormat('l, d F Y') }} ·
        {{ $cakupanKasi ? 'Seksi '.($daftarSeksi->first()?->nama_seksi ?? '-') : 'Semua seksi' }}
    </p>
</div>

<div class="grid-kartu ringkasan-monitoring">
    @foreach ($ringkasan as $label => $nilai)
        <div class="kartu angka">
            <div class="nilai">{{ $nilai }}</div>
            <div class="label">{{ $label }}</div>
        </div>
    @endforeach
</div>

{{-- Ekspor Excel laporan bulanan (rekap presensi & penyelesaian per bulan). --}}
<div class="kartu laporan-bulanan">
    <div class="laporan-teks">
        <h2>Laporan Bulanan</h2>
        <p class="redup">Unduh rekap presensi dan penyelesaian magang per bulan dalam format Excel{{ $cakupanKasi ? ' untuk seksi Anda' : '' }}.</p>
    </div>
    <form method="GET" action="{{ route('monitoring.ekspor') }}" class="form-ekspor">
        @php
            // Pilihan awal: bulan dari input sebelumnya (bila ada), selain itu bulan berjalan.
            $terpilih = preg_match('/^(\d{4})-(\d{2})$/', (string) old('bulan'), $m) ? [(int) $m[1], (int) $m[2]] : [now()->year, now()->month];
        @endphp
        <label>Bulan
            <select name="bln" class="{{ $errors->has('bulan') ? 'salah' : '' }}" data-bulan-ini="{{ now()->month }}">
                @foreach (range(1, 12) as $b)
                    <option value="{{ sprintf('%02d', $b) }}" @selected($terpilih[1] === $b)>{{ \Illuminate\Support\Carbon::create(2000, $b, 1)->locale('id')->translatedFormat('F') }}</option>
                @endforeach
            </select>
        </label>
        <label>Tahun
            <select name="tahun" class="{{ $errors->has('bulan') ? 'salah' : '' }}" data-tahun-ini="{{ now()->year }}">
                @foreach (range(now()->year, $tahunAwalLaporan) as $t)
                    <option value="{{ $t }}" @selected($terpilih[0] === $t)>{{ $t }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn"><x-ikon nama="berkas" /> Ekspor Excel</button>
    </form>
</div>
<script>
// Bulan yang belum terjadi pada tahun berjalan tidak bisa dipilih (server tetap memvalidasi).
(function () {
    var tahun = document.querySelector('.form-ekspor select[name=tahun]');
    var bulan = document.querySelector('.form-ekspor select[name=bln]');
    if (!tahun || !bulan) { return; }
    function sesuaikan() {
        var batas = tahun.value === tahun.dataset.tahunIni ? parseInt(bulan.dataset.bulanIni, 10) : 12;
        Array.prototype.forEach.call(bulan.options, function (o) { o.disabled = parseInt(o.value, 10) > batas; });
        if (bulan.selectedOptions[0] && bulan.selectedOptions[0].disabled) { bulan.value = String(batas).padStart(2, '0'); }
    }
    tahun.addEventListener('change', sesuaikan);
    sesuaikan();
})();
</script>

<div class="kartu kartu-tabel">
    <div class="kartu-kepala"><h2>Peserta per Seksi</h2></div>
    @if (empty($perSeksi))
        <p class="redup isi-kartu">Belum ada data seksi.</p>
    @else
        <div class="tabel-wadah tabel-gulir">
        <table class="tabel-rapi tabel-angka">
            <thead>
                <tr><th>Seksi</th>@foreach ($daftarStatus as $s)<th>{{ $s }}</th>@endforeach<th>Total</th></tr>
            </thead>
            <tbody>
            @foreach ($perSeksi as $baris)
                <tr>
                    <td>{{ $baris['nama'] }}</td>
                    @foreach ($daftarStatus as $s)<td>{{ $baris['jumlah'][$s] }}</td>@endforeach
                    <td><b>{{ array_sum($baris['jumlah']) }}</b></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</div>

<div class="kartu kartu-tabel">
    <div class="kartu-kepala"><h2>Daftar Peserta</h2></div>

    <div class="isi-kartu">
    <div class="tab-bar">
        <a class="tab {{ $filterStatus === null ? 'aktif' : '' }}" href="{{ route('monitoring', array_filter(['seksi' => $filterSeksi])) }}">Semua status</a>
        @foreach ($daftarStatus as $s)
            <a class="tab {{ $filterStatus === $s ? 'aktif' : '' }}" href="{{ route('monitoring', array_filter(['seksi' => $filterSeksi, 'status' => $s])) }}">{{ $s }}</a>
        @endforeach
    </div>

    @unless ($cakupanKasi)
        <form class="form" method="GET" action="{{ route('monitoring') }}">
            @if ($filterStatus)<input type="hidden" name="status" value="{{ $filterStatus }}">@endif
            <label>Seksi
                <select name="seksi" onchange="this.form.submit()">
                    <option value="">Semua seksi</option>
                    @foreach ($daftarSeksi as $s)
                        <option value="{{ $s->id_seksi }}" @selected($filterSeksi === $s->id_seksi)>{{ $s->nama_seksi }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><div class="aksi"><button class="btn btn-garis btn-kecil">Terapkan</button></div></noscript>
        </form>
    @endunless
    </div>

    @if ($peserta->isEmpty())
        <div class="kosong">
            <b>Belum ada data peserta</b>
            Tidak ada peserta yang sesuai dengan filter ini.
        </div>
    @else
        <div class="tabel-wadah tabel-gulir">
        <table class="tabel-rapi">
            <thead>
                <tr><th>Peserta</th><th>Mentor</th><th>Periode</th><th>Status</th><th><span class="judul-info">Presensi
                    <button type="button" class="tombol-info" data-info="info-presensi" aria-expanded="false" aria-controls="info-presensi" title="Apa arti H, I, T, A?">i</button>
                </span></th><th>Penyelesaian</th></tr>
            </thead>
            <tbody>
            @foreach ($peserta as $p)
                <tr>
                    <td>
                        <b>{{ $p->pengguna?->nama_lengkap ?? '-' }}</b><br>
                        <small class="redup">{{ $p->seksi?->nama_seksi ?? 'Seksi belum ditetapkan' }}</small>
                    </td>
                    <td>{{ $p->mentor?->pengguna?->nama_lengkap ?? 'Belum ditetapkan' }}</td>
                    <td>
                        <span class="tanggal">{{ $p->tanggal_mulai?->format('d/m/Y') ?? '-' }} –</span><br>
                        <span class="tanggal">{{ $p->tanggal_selesai?->format('d/m/Y') ?? '-' }}</span>
                    </td>
                    <td>
                        <span class="status {{ $p->kelasStatusTampilan() }}">{{ $p->statusBerdasarkanTanggal() }}</span>
                    </td>
                    <td>
                        @php
                            $r = $p->rekap_presensi;
                            $tingkat = $r['persen'] === null ? '' : ($r['persen'] >= 80 ? 'baik' : ($r['persen'] >= 60 ? 'cukup' : 'kurang'));
                        @endphp
                        <div class="rekap">
                            <div class="rekap-chip">
                                <span class="h" title="Hadir (presensi lengkap atau susulan)">H {{ $r['hadir'] }}</span>
                                <span class="i" title="Izin disetujui mentor">I {{ $r['izin'] }}</span>
                                <span class="t" title="Check-in tanpa check-out (belum dikoreksi)">T {{ $r['tanpa_checkout'] }}</span>
                                <span class="a" title="Alpa: hari kerja tanpa catatan presensi atau izin">A {{ $r['alpa'] }}</span>
                            </div>
                            @if ($r['persen'] === null)
                                <small>Belum ada hari kerja yang berjalan</small>
                            @else
                                <div class="rekap-persen">
                                    <b class="{{ $tingkat }}">{{ number_format($r['persen'], 1, ',', '.') }}%</b>
                                    <small>Hadir {{ $r['hadir'] }} dari {{ $r['total'] }} hari kerja</small>
                                </div>
                                <div class="rekap-bar" role="img" aria-label="Kehadiran {{ $r['persen'] }} persen">
                                    <span class="{{ $tingkat }}" style="width: {{ $r['persen'] }}%"></span>
                                </div>
                            @endif
                            @if ($p->status_magang === 'Aktif')
                                <span class="hari-ini">Hari ini
                                    @if ($p->hadir_hari_ini)
                                        <span class="status status-sukses">Sudah presensi</span>
                                    @else
                                        <span class="status status-peringatan">Belum presensi</span>
                                    @endif
                                </span>
                            @endif
                        </div>
                    </td>
                    <td>@include('kepala-seksi.penyelesaian._status', ['penyelesaian' => $p->penyelesaianMagang->first()])</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        {{ $peserta->links() }}
    @endif
</div>
{{-- Penjelasan kolom Presensi: muncul saat tombol "i" diklik (bahasa sederhana). --}}
<div class="kotak-info" id="info-presensi" role="dialog" aria-label="Penjelasan presensi" hidden>
    <div class="kotak-info-kepala">
        <b>Cara membaca presensi</b>
        <button type="button" class="tutup-info" aria-label="Tutup">×</button>
    </div>
    <ul class="daftar-arti">
        <li><span class="rekap-chip"><span class="h">H</span></span><span><b>Hadir.</b> Datang dan sudah absen masuk dan pulang (absen susulan yang disetujui juga dihitung hadir).</span></li>
        <li><span class="rekap-chip"><span class="i">I</span></span><span><b>Izin.</b> Tidak datang, tapi sudah diizinkan mentor.</span></li>
        <li><span class="rekap-chip"><span class="t">T</span></span><span><b>Lupa absen pulang.</b> Sudah absen masuk, tapi tidak absen pulang. Belum dihitung hadir.</span></li>
        <li><span class="rekap-chip"><span class="a">A</span></span><span><b>Tidak hadir.</b> Tidak absen dan tidak izin.</span></li>
    </ul>
    <div class="contoh-info">
        <b>Angka persen</b> = berapa kali hadir dari semua hari kerja.<br>
        Contoh: hadir 18 dari 20 hari kerja = <b>90%</b>.
    </div>
    <ul class="catatan-info">
        <li>Hari kerja = Senin sampai Jumat. Tanggal merah belum dihitung libur.</li>
        <li>Hari ini baru ikut dihitung setelah peserta absen pulang atau izin.</li>
        <li>Warna persen: <b class="baik">hijau</b> 80% ke atas, <b class="cukup">kuning</b> 60–79%, <b class="kurang">merah</b> di bawah 60%.</li>
    </ul>
</div>

<script>
// Tombol "i": buka/tutup kotak penjelasan. Posisi mengikuti tombol (kotak diletakkan di luar tabel agar tidak terpotong).
(function () {
    var kotak = document.getElementById('info-presensi');
    if (!kotak) { return; }
    var tombolSemua = document.querySelectorAll('[data-info="info-presensi"]');
    var pembuka = null;   // tombol yang terakhir membuka kotak; posisi kotak selalu mengikuti tombol ini

    function tutup() {
        kotak.hidden = true;
        pembuka = null;
        tombolSemua.forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    }
    function letakkan() {
        if (!pembuka) { return; }
        var r = pembuka.getBoundingClientRect();
        var lebar = Math.min(340, window.innerWidth - 32);
        kotak.style.width = lebar + 'px';
        kotak.style.left = Math.max(16, Math.min(r.left + r.width / 2 - lebar / 2, window.innerWidth - lebar - 16)) + 'px';
        var bawah = r.bottom + 8;
        kotak.style.top = (bawah + kotak.offsetHeight > window.innerHeight - 8 ? Math.max(8, r.top - kotak.offsetHeight - 8) : bawah) + 'px';
    }

    tombolSemua.forEach(function (tombol) {
        tombol.addEventListener('click', function (e) {
            e.stopPropagation();
            if (!kotak.hidden && pembuka === tombol) { tutup(); return; }
            tombolSemua.forEach(function (b) { b.setAttribute('aria-expanded', b === tombol ? 'true' : 'false'); });
            pembuka = tombol;
            kotak.hidden = false;
            letakkan();
        });
    });
    kotak.querySelector('.tutup-info').addEventListener('click', tutup);
    kotak.addEventListener('click', function (e) { e.stopPropagation(); });
    document.addEventListener('click', tutup);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { tutup(); } });
    window.addEventListener('resize', letakkan);
    window.addEventListener('scroll', letakkan, true);
})();
</script>
@endsection
