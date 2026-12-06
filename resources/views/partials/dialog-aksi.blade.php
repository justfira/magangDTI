{{--
    Dialog konfirmasi untuk form aksi penting. Pakai pada <form data-dialog-aksi ...>:
      data-judul    judul dialog
      data-pesan    penjelasan singkat
      data-tombol   teks tombol konfirmasi (default "Lanjutkan")
      data-jenis    "bahaya" untuk aksi merusak (warna merah)
      data-rincian  JSON {"Label": "Nilai", ...} yang ditampilkan sebagai ringkasan
      data-sandi    "1" = wajib mengetik password Superadmin; dikirim sebagai verifikasi_password
--}}
<dialog class="dialog-aksi" id="dialog-aksi" aria-labelledby="dialog-aksi-judul" aria-describedby="dialog-aksi-pesan">
    <form method="dialog" id="dialog-aksi-form">
        <div class="isi">
            <span class="dialog-ikon"><x-ikon nama="perisai" /></span>
            <div class="dialog-badan">
                <h2 id="dialog-aksi-judul"></h2>
                <p id="dialog-aksi-pesan"></p>
                <dl class="rincian" id="dialog-aksi-rincian"></dl>
                <label class="dialog-sandi" id="dialog-aksi-blok-sandi" hidden>Masukkan password Anda untuk verifikasi
                    <span class="input-ikon"><x-ikon nama="kunci" />
                        <input type="password" id="dialog-aksi-sandi" autocomplete="current-password">
                    </span>
                    <span class="pesan-salah" id="dialog-aksi-salah" hidden>Password wajib diisi.</span>
                </label>
            </div>
        </div>
        <div class="kaki">
            <button type="button" class="btn btn-halus" value="batal" id="dialog-aksi-batal">Batal</button>
            <button type="submit" class="btn" value="ya" id="dialog-aksi-ya">Lanjutkan</button>
        </div>
    </form>
</dialog>

<script>
(function () {
    var dialog = document.getElementById('dialog-aksi');
    if (! dialog || typeof dialog.showModal !== 'function') { return; }   // browser lama: form langsung terkirim
    var judul = document.getElementById('dialog-aksi-judul');
    var pesan = document.getElementById('dialog-aksi-pesan');
    var rincian = document.getElementById('dialog-aksi-rincian');
    var blokSandi = document.getElementById('dialog-aksi-blok-sandi');
    var sandi = document.getElementById('dialog-aksi-sandi');
    var salah = document.getElementById('dialog-aksi-salah');
    var tombolYa = document.getElementById('dialog-aksi-ya');
    var formAsal = null;

    function isiRincian(json) {
        rincian.innerHTML = '';
        if (! json) { return; }
        var data = {};
        try { data = JSON.parse(json); } catch (e) { return; }
        Object.keys(data).forEach(function (label) {
            var dt = document.createElement('dt'); dt.textContent = label;
            var dd = document.createElement('dd'); dd.textContent = data[label];
            rincian.appendChild(dt); rincian.appendChild(dd);
        });
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (! form.matches('form[data-dialog-aksi]') || form.dataset.terkonfirmasi === '1') { return; }
        e.preventDefault();
        formAsal = form;
        var bahaya = form.dataset.jenis === 'bahaya';
        dialog.classList.toggle('bahaya', bahaya);
        tombolYa.className = bahaya ? 'btn btn-bahaya' : 'btn';
        tombolYa.textContent = form.dataset.tombol || 'Lanjutkan';
        judul.textContent = form.dataset.judul || 'Lanjutkan tindakan ini?';
        pesan.textContent = form.dataset.pesan || '';
        isiRincian(form.dataset.rincian);
        var perluSandi = form.dataset.sandi === '1';
        blokSandi.hidden = ! perluSandi;
        sandi.value = '';
        sandi.required = perluSandi;
        salah.hidden = true;
        dialog.showModal();
        (perluSandi ? sandi : tombolYa).focus();
    }, true);

    document.getElementById('dialog-aksi-batal').addEventListener('click', function () { dialog.close(); });

    document.getElementById('dialog-aksi-form').addEventListener('submit', function (e) {
        if (! formAsal) { return; }
        if (! blokSandi.hidden && sandi.value === '') {
            e.preventDefault(); salah.hidden = false; sandi.focus(); return;
        }
        if (! blokSandi.hidden) {
            var tersembunyi = formAsal.querySelector('input[name="verifikasi_password"]');
            if (! tersembunyi) {
                tersembunyi = document.createElement('input');
                tersembunyi.type = 'hidden'; tersembunyi.name = 'verifikasi_password';
                formAsal.appendChild(tersembunyi);
            }
            tersembunyi.value = sandi.value;
        }
        formAsal.dataset.terkonfirmasi = '1';
        if (typeof formAsal.requestSubmit === 'function') { formAsal.requestSubmit(); } else { formAsal.submit(); }
        sandi.value = '';
    });
})();
</script>
