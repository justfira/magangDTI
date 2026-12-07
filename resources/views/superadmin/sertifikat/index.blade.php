@extends('layouts.app')
@section('judul', 'Sertifikat Magang')
@push('css')
<style>
    .cetak-baris { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .cetak-baris form { margin: 0; }
    .cadangan { margin-top: 12px; }
    .cadangan > summary { cursor: pointer; font-size: 13px; color: var(--redup); }
    .cadangan > summary:hover { color: var(--teks); }
    .cadangan[open] > summary { margin-bottom: 10px; }
    .cadangan .form { min-width: 220px; }

    /* Dialog konfirmasi cetak ulang (pengganti confirm() bawaan browser). */
    .dialog-konfirmasi {
        border: 0; padding: 0; border-radius: var(--radius, 18px);
        width: min(460px, calc(100vw - 32px));
        background: var(--permukaan); color: var(--teks);
        box-shadow: var(--bayangan-kuat);
    }
    .dialog-konfirmasi::backdrop { background: rgba(4, 48, 26, .38); backdrop-filter: blur(3px); }
    .dialog-konfirmasi[open] { animation: dialog-muncul .18s ease-out; }
    @keyframes dialog-muncul { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: none; } }
    .dialog-konfirmasi .isi { display: flex; gap: 16px; padding: 24px 24px 18px; }
    .dialog-konfirmasi .ikon-bulat {
        flex-shrink: 0; width: 44px; height: 44px; border-radius: 14px;
        display: grid; place-items: center; background: var(--kuning-muda); color: var(--peringatan);
    }
    .dialog-konfirmasi .ikon-bulat .ikon { width: 22px; height: 22px; }
    .dialog-konfirmasi h2 { margin: 2px 0 6px; font-size: 17px; }
    .dialog-konfirmasi p { margin: 0; font-size: 14px; color: var(--redup); line-height: 1.55; }
    .dialog-konfirmasi .rincian {
        margin: 14px 0 0; padding: 12px 14px; border-radius: 12px;
        background: var(--permukaan-2); border: 1px solid var(--garis); font-size: 13.5px;
    }
    .dialog-konfirmasi .rincian div + div { margin-top: 4px; }
    .dialog-konfirmasi .rincian span { color: var(--redup); }
    .dialog-konfirmasi .rincian b { overflow-wrap: anywhere; }
    .dialog-konfirmasi ul { margin: 12px 0 0; padding-left: 18px; font-size: 13.5px; color: var(--redup); line-height: 1.6; }
    .dialog-konfirmasi .kaki {
        display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;
        padding: 14px 24px 20px; border-top: 1px solid var(--garis); background: var(--permukaan-2);
        border-radius: 0 0 var(--radius, 18px) var(--radius, 18px);
    }
    @media (max-width: 480px) { .dialog-konfirmasi .kaki .btn { flex: 1; } }
    .btn[disabled] { opacity: .7; cursor: progress; }

    /* Pemilih file unggah manual: kotak pilih, lalu kartu file terpilih (Lihat / Ganti / Hapus). */
    .unggah-file { margin-bottom: 16px; }
    .unggah-file .judul-isian { display: block; margin-bottom: 8px; font-weight: 600; font-size: 13.5px; color: var(--olive); }
    .unggah-file .judul-isian small { font-weight: 500; }
    .kartu .unggah-file label.pilih-file {
        display: flex; align-items: center; gap: 12px; margin: 0; padding: 12px 14px; cursor: pointer;
        border: 1.5px dashed var(--garis-kuat); border-radius: 14px; background: var(--permukaan-2);
        font-weight: 500; color: var(--teks); transition: border-color .15s, background .15s;
    }
    .kartu .unggah-file label.pilih-file:hover,
    .kartu .unggah-file label.pilih-file:focus-within { border-color: var(--utama); background: var(--hijau-lembut); }
    .kartu .unggah-file label.pilih-file.salah { border-color: var(--gagal); background: #fdf6f6; }
    .pilih-file .ikon-unggah {
        flex-shrink: 0; width: 38px; height: 38px; border-radius: 11px; display: grid; place-items: center;
        background: var(--hijau-lembut); color: var(--utama-tua);
    }
    .pilih-file .ikon-unggah .ikon { width: 19px; height: 19px; }
    .pilih-file .teks-pilih b { display: block; font-size: 14px; color: var(--utama-tua); }
    .pilih-file .teks-pilih small { display: block; font-size: 12px; color: var(--redup); }

    .file-terpilih {
        display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 10px 12px; align-items: center;
        padding: 12px 14px; border: 1px solid rgba(2, 154, 76, .3); border-radius: 14px; background: var(--hijau-lembut);
    }
    .file-terpilih[hidden], .pesan-file[hidden], .pilih-file[hidden] { display: none !important; }
    .lencana-pdf {
        width: 38px; height: 44px; border-radius: 8px; display: grid; place-items: center;
        background: #fff; border: 1px solid rgba(178, 58, 58, .3); color: var(--gagal, #B23A3A);
        font-size: 11px; font-weight: 700; letter-spacing: .5px;
    }
    .info-file { min-width: 0; }
    .info-file .nama-file {
        display: block; max-width: 100%; padding: 0; border: 0; background: none; cursor: pointer; text-align: left;
        font: inherit; font-size: 14px; font-weight: 600; color: var(--teks); overflow-wrap: anywhere;
    }
    .info-file .nama-file:hover { color: var(--utama-tua); text-decoration: underline; }
    .info-file .ukuran-file { font-size: 12px; color: var(--redup); }
    .aksi-file { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 6px; }
    .aksi-file .ikon { width: 15px; height: 15px; }
    .pesan-file { margin: 8px 0 0; font-size: 13px; color: var(--gagal, #B23A3A); }
    .catatan-nomor {
        display: flex; gap: 8px; align-items: flex-start; margin: -6px 0 14px; padding: 9px 11px;
        border-radius: 10px; background: #E4F0EF; color: #0E6E63; font-size: 12.5px; line-height: 1.5;
    }
    .catatan-nomor .ikon { flex-shrink: 0; width: 16px; height: 16px; margin-top: 1px; }
    .lihat-tersimpan { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .lihat-tersimpan .ikon { width: 15px; height: 15px; }
    .dialog-pratinjau .kaki a[hidden] { display: none; }

    /* Dialog pratinjau PDF sebelum diunggah. */
    .dialog-pratinjau { width: min(960px, calc(100vw - 32px)); }
    .dialog-pratinjau .kepala-pratinjau { padding: 16px 22px; border-bottom: 1px solid var(--garis); }
    .dialog-pratinjau .kepala-pratinjau b { display: block; font-size: 15px; overflow-wrap: anywhere; }
    .dialog-pratinjau .kepala-pratinjau small { color: var(--redup); font-size: 12.5px; }
    .dialog-pratinjau iframe { display: block; width: 100%; height: min(72vh, 820px); border: 0; background: var(--olive-muda); }
</style>
@endpush
@section('konten')
<div class="kepala-halaman">
    <h1>Sertifikat Magang</h1>
</div>

<div class="tab-bar">
    @foreach ($daftarTab as $kunci => $label)
        <a class="tab {{ $tab === $kunci ? 'aktif' : '' }}" href="{{ route('superadmin.sertifikat.index', ['tab' => $kunci]) }}">
            {{ $label }}@if ($kunci === 'belum' && $jumlahBelum) ({{ $jumlahBelum }})@endif
        </a>
    @endforeach
</div>

<div class="kartu">
@if ($penyelesaian->isEmpty())
    <div class="kosong">
        @if ($tab === 'belum')
            <b>Tidak ada sertifikat yang perlu dicetak</b>
            Semua penyelesaian yang disetujui sudah memiliki sertifikat.
        @else
            <b>Belum ada sertifikat</b>
            Sertifikat yang sudah dicetak atau diunggah akan tampil di sini.
        @endif
    </div>
@else
<table>
    <thead>
        <tr>
            <th>Peserta</th><th>Seksi</th><th>Periode</th><th>Disetujui</th>
            @if ($tab === 'sudah')<th>Sertifikat</th>@endif
            <th>Aksi</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($penyelesaian as $p)
        @php
            $peserta = $p->pesertaMagang;
            $bag = $errors->getBag('sertifikat_'.$p->id_penyelesaian);
            $pakaiOld = $bag->any();
            $adaFile = $p->path_sertifikat !== null;
        @endphp
        <tr>
            <td><b>{{ $peserta?->pengguna?->nama_lengkap ?? '-' }}</b></td>
            <td>{{ $peserta?->seksi?->nama_seksi ?? '-' }}</td>
            <td>{{ $peserta?->tanggal_mulai?->format('d/m/Y') ?? '-' }} – {{ $peserta?->tanggal_selesai?->format('d/m/Y') ?? '-' }}</td>
            <td>{{ $p->waktu_keputusan?->format('d/m/Y') ?? '-' }}</td>
            @if ($tab === 'sudah')
                <td>
                    <b>{{ $p->nomor_sertifikat }}</b><br>
                    <small class="redup">{{ $p->waktu_unggah?->format('d/m/Y H:i') ?? '-' }} · {{ $p->pengunggah?->pengguna?->nama_lengkap ?? '-' }}</small>
                    @if ($p->tautan_lihat)
                        <div class="lihat-tersimpan" data-tersimpan
                             data-url="{{ $p->tautan_lihat }}"
                             data-nama="{{ $peserta?->pengguna?->nama_lengkap ?? 'Peserta' }}"
                             data-nomor="{{ $p->nomor_sertifikat }}"
                             data-file="sertifikat-{{ \Illuminate\Support\Str::slug($p->nomor_sertifikat ?: (string) $p->id_penyelesaian) }}.pdf">
                            <button type="button" class="btn btn-garis btn-kecil" data-aksi="lihat-tersimpan"><x-ikon nama="mata" /> Lihat</button>
                            <button type="button" class="btn btn-halus btn-kecil" data-aksi="unduh-tersimpan">Unduh</button>
                        </div>
                        <p class="pesan-file" hidden></p>
                    @else
                        <p class="pesan-file">File tidak ditemukan di penyimpanan. Silakan cetak atau unggah ulang.</p>
                    @endif
                </td>
            @endif
            <td>
                @if ($pakaiOld)
                    <div class="alert alert-gagal"><ul>@foreach ($bag->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif

                <div class="cetak-baris">
                    <form method="POST" action="{{ route('superadmin.sertifikat.unggah', $p) }}" class="form-cetak"
                          @if ($adaFile) data-konfirmasi data-nama="{{ $peserta?->pengguna?->nama_lengkap ?? '-' }}" data-nomor="{{ $p->nomor_sertifikat }}" @endif>
                        @csrf
                        <input type="hidden" name="aksi" value="cetak">
                        <button class="btn btn-kecil {{ $adaFile ? 'btn-garis' : '' }}">{{ $adaFile ? 'Cetak Ulang' : 'Cetak Sertifikat' }}</button>
                    </form>
                </div>

                <details class="cadangan" @if ($bag->hasAny(['nomor_sertifikat', 'file_sertifikat'])) open @endif>
                    <summary>Unggah manual (cadangan)</summary>
                    <form class="form form-unggah" method="POST" action="{{ route('superadmin.sertifikat.unggah', $p) }}" enctype="multipart/form-data">
                        @csrf
                        <label>Nomor sertifikat <small class="redup">{{ $p->nomor_sertifikat ? '(nomor saat ini)' : '(boleh dikosongkan)' }}</small>
                            <input name="nomor_sertifikat" maxlength="100"
                                   value="{{ $pakaiOld ? old('nomor_sertifikat') : $p->nomor_sertifikat }}"
                                   placeholder="Kosongkan agar dibuat otomatis"
                                   class="{{ $bag->has('nomor_sertifikat') ? 'salah' : '' }}">
                        </label>
                        <p class="catatan-nomor">
                            <x-ikon nama="info" />
                            <span>Sistem <b>tidak menulis</b> nomor ke dalam file yang diunggah. Pastikan nomor
                                {!! $p->nomor_sertifikat ? '<b>'.e($p->nomor_sertifikat).'</b>' : 'yang dipakai' !!} sudah tercetak di PDF.
                                Agar nomor otomatis tercantum, gunakan tombol <b>{{ $adaFile ? 'Cetak Ulang' : 'Cetak Sertifikat' }}</b>.</span>
                        </p>
                        <div class="unggah-file" data-unggah>
                            <span class="judul-isian">File PDF <small class="redup">(maks. 5 MB)</small></span>
                            <label class="pilih-file {{ $bag->has('file_sertifikat') ? 'salah' : '' }}">
                                <input type="file" name="file_sertifikat" accept="application/pdf,.pdf" required class="sr-only">
                                <span class="ikon-unggah"><x-ikon nama="berkas" /></span>
                                <span class="teks-pilih"><b>Pilih file PDF</b><small>Klik untuk memilih dari komputer</small></span>
                            </label>
                            <div class="file-terpilih" hidden>
                                <span class="lencana-pdf">PDF</span>
                                <div class="info-file">
                                    <button type="button" class="nama-file" data-aksi="lihat" title="Lihat isi file"></button>
                                    <small class="ukuran-file"></small>
                                </div>
                                <div class="aksi-file">
                                    <button type="button" class="btn btn-garis btn-kecil" data-aksi="lihat"><x-ikon nama="mata" /> Lihat</button>
                                    <button type="button" class="btn btn-halus btn-kecil" data-aksi="ganti">Ganti</button>
                                    <button type="button" class="btn btn-halus btn-kecil" data-aksi="hapus">Hapus</button>
                                </div>
                            </div>
                            <p class="pesan-file" hidden></p>
                        </div>
                        @if ($adaFile)
                            <p class="petunjuk">File lama akan diganti dengan file baru.</p>
                        @endif
                        <div class="aksi"><button class="btn btn-kecil btn-garis" data-teks="{{ $adaFile ? 'Unggah Ulang' : 'Unggah' }}">{{ $adaFile ? 'Unggah Ulang' : 'Unggah' }}</button></div>
                    </form>
                </details>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
{{ $penyelesaian->links() }}
@endif
</div>

<dialog class="dialog-konfirmasi" id="dialog-cetak-ulang" aria-labelledby="dialog-cetak-ulang-judul">
    <form method="dialog">
        <div class="isi">
            <span class="ikon-bulat"><x-ikon nama="peringatan" /></span>
            <div>
                <h2 id="dialog-cetak-ulang-judul">Cetak ulang sertifikat?</h2>
                <p>Sistem akan membuat PDF baru dari template dan mengganti file yang lama.</p>
                <div class="rincian">
                    <div><span>Peserta:</span> <b data-isi="nama">-</b></div>
                    <div><span>Nomor:</span> <b data-isi="nomor">-</b> <span>(tetap sama)</span></div>
                </div>
                <ul>
                    <li>File sertifikat lama dihapus setelah file baru tersimpan.</li>
                    <li>Peserta mendapat notifikasi bahwa sertifikatnya diperbarui.</li>
                </ul>
            </div>
        </div>
        <div class="kaki">
            <button class="btn btn-garis" value="batal" autofocus>Batal</button>
            <button class="btn" value="ya">Ya, Cetak Ulang</button>
        </div>
    </form>
</dialog>

<dialog class="dialog-konfirmasi dialog-pratinjau" id="dialog-pratinjau" aria-labelledby="dialog-pratinjau-judul">
    <form method="dialog">
        <div class="kepala-pratinjau">
            <b id="dialog-pratinjau-judul" data-isi="nama">-</b>
            <small data-isi="ukuran">Pratinjau sebelum diunggah. File belum tersimpan.</small>
        </div>
        <iframe title="Pratinjau file PDF"></iframe>
        <div class="kaki">
            <a class="btn btn-garis" data-isi="unduh" hidden>Unduh</a>
            <a class="btn btn-garis" data-isi="tab" target="_blank" rel="noopener">Buka di tab baru</a>
            <button class="btn" value="tutup" autofocus>Tutup</button>
        </div>
    </form>
</dialog>

<script>
// Pemilih file unggah manual: cek format & ukuran di browser, lalu file bisa dilihat dulu sebelum diunggah.
(function () {
    var MAKS = 5 * 1024 * 1024;   // sama dengan validasi server (max:5120 KB)
    var pratinjau = document.getElementById('dialog-pratinjau');
    var frame = pratinjau ? pratinjau.querySelector('iframe') : null;

    function ukuran(b) {
        return b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
    }

    var urlTersimpan = null;   // blob dari file yang sudah tersimpan di server (dilepas saat dialog ditutup)

    /** Tampilkan PDF di dialog. namaUnduh diisi untuk file tersimpan (tombol Unduh muncul). */
    function bukaPratinjau(url, judul, keterangan, namaUnduh) {
        if (!pratinjau || typeof pratinjau.showModal !== 'function') { window.open(url, '_blank'); return; }
        pratinjau.querySelector('[data-isi="nama"]').textContent = judul;
        pratinjau.querySelector('[data-isi="ukuran"]').textContent = keterangan;
        pratinjau.querySelector('[data-isi="tab"]').href = url;
        var unduh = pratinjau.querySelector('[data-isi="unduh"]');
        unduh.hidden = !namaUnduh;
        if (namaUnduh) { unduh.href = url; unduh.download = namaUnduh; }
        frame.src = url;
        pratinjau.showModal();
    }

    /**
     * File yang sudah tersimpan diambil lewat fetch (tautan bertanda tangan), lalu ditampilkan sebagai blob.
     * Dibuka langsung, route file Laravel mengirim header CSP "sandbox" yang membuat penampil PDF browser menolak tampil.
     */
    function ambilTersimpan(wadah) {
        var pesan = wadah.parentNode.querySelector('.pesan-file');
        pesan.hidden = true;
        return fetch(wadah.dataset.url, { credentials: 'same-origin' }).then(function (res) {
            if (!res.ok) { throw new Error(res.status === 403 || res.status === 404 ? 'kedaluwarsa' : 'gagal'); }
            return res.blob();
        }).then(function (blob) {
            return { blob: blob, url: URL.createObjectURL(new Blob([blob], { type: 'application/pdf' })) };
        }).catch(function (e) {
            pesan.textContent = e.message === 'kedaluwarsa'
                ? 'Tautan file sudah kedaluwarsa. Muat ulang halaman, lalu coba lagi.'
                : 'File gagal dibuka. Periksa koneksi, lalu coba lagi.';
            pesan.hidden = false;
            return null;
        });
    }

    document.querySelectorAll('[data-tersimpan]').forEach(function (wadah) {
        wadah.addEventListener('click', function (e) {
            var tombol = e.target.closest('[data-aksi]');
            if (!tombol || tombol.disabled) { return; }
            var aksi = tombol.getAttribute('data-aksi');
            var teksAsli = tombol.innerHTML;
            tombol.disabled = true;
            tombol.textContent = 'Memuat…';
            ambilTersimpan(wadah).then(function (hasil) {
                tombol.disabled = false;
                tombol.innerHTML = teksAsli;
                if (!hasil) { return; }
                if (aksi === 'unduh-tersimpan') {
                    var a = document.createElement('a');
                    a.href = hasil.url; a.download = wadah.dataset.file;
                    document.body.appendChild(a); a.click(); a.remove();
                    setTimeout(function () { URL.revokeObjectURL(hasil.url); }, 10000);
                    return;
                }
                if (urlTersimpan) { URL.revokeObjectURL(urlTersimpan); }
                urlTersimpan = hasil.url;
                bukaPratinjau(hasil.url, 'Sertifikat ' + wadah.dataset.nama,
                    'No. ' + wadah.dataset.nomor + ' · ' + ukuran(hasil.blob.size) + ' · file yang tersimpan saat ini', wadah.dataset.file);
            });
        });
    });

    document.querySelectorAll('[data-unggah]').forEach(function (wadah) {
        var input = wadah.querySelector('input[type=file]');
        var kotak = wadah.querySelector('.pilih-file');
        var kartu = wadah.querySelector('.file-terpilih');
        var pesan = wadah.querySelector('.pesan-file');
        var url = null;

        function bersihkan() {
            if (url) { URL.revokeObjectURL(url); url = null; }
            input.value = '';
            kartu.hidden = true;
            kotak.hidden = false;
        }
        function salah(teks) {
            bersihkan();
            pesan.textContent = teks;
            pesan.hidden = false;
            kotak.classList.add('salah');
        }

        input.addEventListener('change', function () {
            var f = input.files && input.files[0];
            pesan.hidden = true;
            kotak.classList.remove('salah');
            if (!f) { bersihkan(); return; }
            if (!/\.pdf$/i.test(f.name) && f.type !== 'application/pdf') { salah('File harus berformat PDF.'); return; }
            if (f.size > MAKS) { salah('Ukuran file ' + ukuran(f.size) + ', melebihi batas 5 MB.'); return; }

            if (url) { URL.revokeObjectURL(url); }
            url = URL.createObjectURL(f);
            wadah.querySelector('.nama-file').textContent = f.name;
            wadah.querySelector('.ukuran-file').textContent = ukuran(f.size) + ' · siap diunggah';
            kotak.hidden = true;
            kartu.hidden = false;
        });

        wadah.addEventListener('click', function (e) {
            var tombol = e.target.closest('[data-aksi]');
            if (!tombol) { return; }
            var aksi = tombol.getAttribute('data-aksi');
            if (aksi === 'ganti') { input.click(); }
            if (aksi === 'hapus') { bersihkan(); }
            if (aksi === 'lihat' && url) {
                if (!pratinjau || typeof pratinjau.showModal !== 'function') { window.open(url, '_blank'); return; }
                var f = input.files[0];
                bukaPratinjau(url, f.name, ukuran(f.size) + ' · pratinjau sebelum diunggah, file belum tersimpan.', null);
            }
        });

        var form = wadah.closest('form');
        form.addEventListener('submit', function (e) {
            if (!input.files || !input.files[0]) {
                e.preventDefault();
                pesan.textContent = 'Pilih file PDF sertifikat terlebih dahulu.';
                pesan.hidden = false;
                kotak.classList.add('salah');
                return;
            }
            var tombol = form.querySelector('.aksi button');
            tombol.disabled = true;
            tombol.textContent = 'Mengunggah…';
        });
    });

    if (pratinjau) {
        pratinjau.addEventListener('close', function () {
            frame.removeAttribute('src');
            if (urlTersimpan) { URL.revokeObjectURL(urlTersimpan); urlTersimpan = null; }
        });
        pratinjau.addEventListener('click', function (e) { if (e.target === pratinjau) { pratinjau.close(); } });
    }
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form.form-unggah .aksi button[disabled]').forEach(function (b) {
            b.disabled = false;
            b.textContent = b.dataset.teks || b.textContent.replace('Mengunggah…', 'Unggah');
        });
    });
})();
</script>

<script>
(function () {
    var dialog = document.getElementById('dialog-cetak-ulang');
    var formAktif = null;

    function kirim(form) {
        var tombol = form.querySelector('button');
        tombol.disabled = true;                       // cegah klik ganda
        tombol.textContent = 'Mencetak…';
        form.submit();
    }

    document.querySelectorAll('form.form-cetak').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!form.hasAttribute('data-konfirmasi')) {   // cetak pertama: langsung kirim
                e.preventDefault();
                kirim(form);
                return;
            }
            e.preventDefault();
            if (!dialog || typeof dialog.showModal !== 'function') {   // browser lama: tetap aman
                if (window.confirm('Cetak ulang sertifikat untuk ' + form.dataset.nama + '? File lama akan diganti.')) { kirim(form); }
                return;
            }
            formAktif = form;
            dialog.querySelector('[data-isi="nama"]').textContent = form.dataset.nama || '-';
            dialog.querySelector('[data-isi="nomor"]').textContent = form.dataset.nomor || '-';
            dialog.showModal();
        });
    });

    // Kembali ke halaman ini lewat tombol Back: pulihkan tombol yang tadi dinonaktifkan.
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form.form-cetak button[disabled]').forEach(function (b) {
            b.disabled = false;
            b.textContent = b.closest('form').hasAttribute('data-konfirmasi') ? 'Cetak Ulang' : 'Cetak Sertifikat';
        });
    });

    if (dialog) {
        dialog.addEventListener('close', function () {
            if (dialog.returnValue === 'ya' && formAktif) { kirim(formAktif); }
            formAktif = null;
        });
        dialog.addEventListener('click', function (e) {   // klik di luar kotak = batal
            if (e.target === dialog) { dialog.close('batal'); }
        });
    }
})();
</script>
@endsection
