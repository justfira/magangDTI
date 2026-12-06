@extends('layouts.guest')

@section('judul', 'Permohonan Terkirim — DTI Universitas Andalas')
@section('kelas-body', 'guest-lp')

@push('css')
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}">
    <link rel="stylesheet" href="{{ asset('css/permohonan.css') }}">
    <style>
        .inst-kode { position: relative; }
        .inst-salin { margin-top: 10px; }
        .inst-verifikasi {
            margin: 18px 0 0; padding: 16px 18px; border-radius: 14px;
            border: 1.5px solid var(--peringatan); background: var(--kuning-muda);
        }
        .inst-verifikasi.selesai { border-color: var(--utama); background: var(--hijau-lembut); }
        .inst-verifikasi h2 { margin: 0 0 6px; font-size: 15.5px; display: flex; align-items: center; gap: 8px; }
        .inst-verifikasi p { margin: 0 0 10px; font-size: 14px; }
        .inst-verifikasi .langkah { display: flex; flex-direction: column; gap: 10px; }
        .inst-verifikasi .langkah-no { display: inline-grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; background: var(--olive); color: #fff; font-size: 12px; font-weight: 700; flex-shrink: 0; }
        .inst-verifikasi .baris { display: flex; align-items: center; gap: 10px; font-size: 14px; }
        .inst-verifikasi .baris.redup-langkah { opacity: .55; }
        .inst-kirim-aksi .btn[aria-disabled="true"] { opacity: .5; pointer-events: none; }
        #dialog-kode .kode-input { font-family: var(--publik-mono, monospace); font-size: 18px; letter-spacing: .08em; text-transform: uppercase; text-align: center; }
    </style>
@endpush

@section('nav-kanan')
    <a class="tautan" href="{{ route('informasi-program') }}" data-perlu-verifikasi>Program Magang</a>
    <a class="btn btn-garis" href="{{ route('publik.permohonan.create') }}" data-perlu-verifikasi>Form Institusi</a>
@endsection

@section('konten')
<div class="publik">
    <section class="publik-bagian publik-bagian--terang inst-terkirim">
        <div class="publik-wadah">
            <div class="inst-kartu inst-sukses">
                <span class="inst-sukses-ikon"><x-ikon nama="centang-saja" /></span>
                <p class="publik-label">Permohonan terkirim</p>
                <h1>Terima kasih, permohonan Anda sudah kami terima.</h1>
                <p>Simpan kode berikut. Kode ini dipakai untuk mengecek status permohonan dan mengirim perbaikan bila diminta. <b>Kode tidak bisa ditampilkan lagi setelah halaman ini ditutup.</b></p>

                <div class="inst-kode" aria-label="Kode permohonan">
                    <span class="inst-kode-label">Kode permohonan</span>
                    <span class="inst-kode-nilai" id="kode-permohonan">{{ $ringkas['kode'] }}</span>
                </div>
                <button type="button" class="btn btn-garis btn-kecil inst-salin" id="tombol-salin"><x-ikon nama="berkas" /> <span>Salin kode</span></button>

                <dl class="dl-rinci inst-ringkas">
                    <dt>Institusi</dt><dd>{{ $ringkas['institusi'] }}</dd>
                    <dt>Nomor surat</dt><dd>{{ $ringkas['nomor_surat'] }}</dd>
                    <dt>Jumlah peserta</dt><dd>{{ $ringkas['jumlah_peserta'] }} orang</dd>
                    <dt>Status</dt><dd><span class="status status-peringatan">Diajukan</span></dd>
                </dl>

                <div class="info-kotak">
                    <x-ikon nama="info" />
                    <p>Pantau status, catatan perbaikan, dan hasil keputusan di halaman <b>Cek Status</b> dengan kode di atas dan email narahubung <b>{{ $ringkas['email'] }}</b>.</p>
                </div>

                <div class="inst-verifikasi" id="kotak-verifikasi" role="region" aria-labelledby="judul-verifikasi">
                    <h2 id="judul-verifikasi"><x-ikon nama="peringatan" /> Pastikan kode sudah disimpan</h2>
                    <p id="teks-verifikasi">Selesaikan dua langkah berikut sebelum meninggalkan halaman ini.</p>
                    <div class="langkah">
                        <label class="baris">
                            <span class="langkah-no">1</span>
                            <input type="checkbox" id="centang-simpan">
                            <span>Saya sudah mencatat atau menyimpan kode permohonan di atas.</span>
                        </label>
                        <div class="baris redup-langkah" id="baris-langkah-2">
                            <span class="langkah-no">2</span>
                            <button type="button" class="btn btn-kecil" id="tombol-verifikasi" disabled>Ketik ulang kode untuk konfirmasi</button>
                        </div>
                    </div>
                </div>

                <div class="inst-kirim-aksi">
                    <a class="btn" href="{{ route('publik.permohonan.cek', ['kode' => $ringkas['kode']]) }}" data-perlu-verifikasi aria-disabled="true">Cek Status Permohonan</a>
                    <a class="btn btn-garis" href="{{ route('informasi-program') }}" data-perlu-verifikasi aria-disabled="true">Kembali ke Beranda</a>
                    <a class="btn btn-halus" href="{{ route('publik.permohonan.create') }}" data-perlu-verifikasi aria-disabled="true">Kirim Permohonan Lain</a>
                </div>
            </div>
        </div>
    </section>
</div>

<dialog class="dialog-aksi" id="dialog-kode" aria-labelledby="dialog-kode-judul">
    <form method="dialog" id="form-kode">
        <div class="isi">
            <span class="dialog-ikon"><x-ikon nama="kunci" /></span>
            <div class="dialog-badan">
                <h2 id="dialog-kode-judul">Konfirmasi kode permohonan</h2>
                <p>Ketik ulang kode permohonan Anda <b>tanpa menyalin dari halaman</b>, untuk memastikan kode sudah benar-benar tersimpan.</p>
                <label class="dialog-sandi">Kode permohonan
                    <input type="text" id="input-kode" class="kode-input" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="40">
                    <span class="pesan-salah" id="kode-salah" hidden>Kode tidak sama. Periksa kembali catatan Anda.</span>
                </label>
            </div>
        </div>
        <div class="kaki">
            <button type="button" class="btn btn-halus" id="kode-batal">Batal</button>
            <button type="submit" class="btn">Konfirmasi</button>
        </div>
    </form>
</dialog>

<script>
(function () {
    var kode = @json($ringkas['kode']);
    var terverifikasi = false;
    var centang = document.getElementById('centang-simpan');
    var tombolVerifikasi = document.getElementById('tombol-verifikasi');
    var baris2 = document.getElementById('baris-langkah-2');
    var kotak = document.getElementById('kotak-verifikasi');
    var dialog = document.getElementById('dialog-kode');
    var input = document.getElementById('input-kode');
    var salah = document.getElementById('kode-salah');

    function normal(v) { return (v || '').toUpperCase().replace(/\s+/g, ''); }

    // Salin kode
    document.getElementById('tombol-salin').addEventListener('click', function () {
        var label = this.querySelector('span');
        if (navigator.clipboard) {
            navigator.clipboard.writeText(kode).then(function () { label.textContent = 'Kode tersalin'; setTimeout(function () { label.textContent = 'Salin kode'; }, 2000); });
        }
    });

    // Langkah 1 → membuka langkah 2
    centang.addEventListener('change', function () {
        tombolVerifikasi.disabled = ! centang.checked;
        baris2.classList.toggle('redup-langkah', ! centang.checked);
    });

    // Langkah 2: ketik ulang kode
    tombolVerifikasi.addEventListener('click', function () {
        input.value = ''; salah.hidden = true;
        if (typeof dialog.showModal === 'function') { dialog.showModal(); input.focus(); }
        else if (normal(window.prompt('Ketik ulang kode permohonan Anda:')) === normal(kode)) { selesai(); }
    });
    document.getElementById('kode-batal').addEventListener('click', function () { dialog.close(); });
    input.addEventListener('paste', function (e) { e.preventDefault(); salah.textContent = 'Ketik kode secara manual, jangan ditempel.'; salah.hidden = false; });
    document.getElementById('form-kode').addEventListener('submit', function (e) {
        if (normal(input.value) !== normal(kode)) {
            e.preventDefault();
            salah.textContent = 'Kode tidak sama. Periksa kembali catatan Anda.';
            salah.hidden = false; input.focus(); input.select();
            return;
        }
        selesai();
    });

    function selesai() {
        terverifikasi = true;
        kotak.classList.add('selesai');
        document.getElementById('judul-verifikasi').lastChild.textContent = ' Kode sudah terverifikasi';
        document.getElementById('teks-verifikasi').textContent = 'Terima kasih. Simpan kode ' + kode + ' sampai permohonan selesai diproses.';
        centang.disabled = true;
        tombolVerifikasi.disabled = true;
        tombolVerifikasi.textContent = 'Terverifikasi';
        document.querySelectorAll('[data-perlu-verifikasi]').forEach(function (a) { a.removeAttribute('aria-disabled'); });
    }

    // Cegah meninggalkan halaman sebelum dua langkah selesai.
    document.addEventListener('click', function (e) {
        var tautan = e.target.closest('a[href]');
        if (! tautan || terverifikasi) { return; }
        e.preventDefault();
        kotak.scrollIntoView({ behavior: 'smooth', block: 'center' });
        (centang.checked ? tombolVerifikasi : centang).focus();
    });
    window.addEventListener('beforeunload', function (e) {
        if (! terverifikasi) { e.preventDefault(); e.returnValue = ''; }
    });
})();
</script>
@endsection
