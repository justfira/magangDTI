{{-- CAPTCHA. Pakai di dalam form: include 'partials.captcha' dengan data form = 'login' atau 'pendaftaran'. Lihat App\Support\Captcha. --}}
@if (\App\Support\Captcha::aktif())
<div class="captcha" data-captcha data-baru="{{ route('captcha.baru', $form) }}" data-cek="{{ route('captcha.cek', $form) }}">
    <label for="captcha-{{ $form }}">Kode CAPTCHA <span class="wajib">*</span></label>
    <div class="captcha-baris">
        <span class="captcha-gambar" data-captcha-gambar>{!! \App\Support\Captcha::buat($form) !!}</span>
        <button type="button" class="captcha-ganti" data-captcha-ganti aria-label="Ganti kode CAPTCHA" title="Ganti kode"><x-ikon nama="atur-ulang" /></button>
        <input type="text" name="captcha" id="captcha-{{ $form }}" maxlength="{{ config('captcha.panjang') }}" placeholder="Ketik kode" autocomplete="off" autocapitalize="characters" spellcheck="false" required @class(['salah' => $errors->has('captcha')])>
    </div>
    <span class="pesan-salah" data-captcha-pesan role="alert">@error('captcha'){{ $message }}@enderror</span>
</div>
<script>
(function () {
    document.querySelectorAll('[data-captcha]').forEach(function (kotak) {
        var form = kotak.closest('form'), isian = kotak.querySelector('input'), pesan = kotak.querySelector('[data-captcha-pesan]');
        var sedangCek = false;
        function ambil(url, opsi) {
            opsi = opsi || {};
            opsi.headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
            return fetch(url, opsi).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); });
        }
        function pasang(svg) {
            kotak.querySelector('[data-captcha-gambar]').innerHTML = svg;
            isian.value = '';
            isian.focus();
        }
        kotak.querySelector('[data-captcha-ganti]').addEventListener('click', function () {
            ambil(kotak.dataset.baru).then(function (d) { pesan.textContent = ''; isian.classList.remove('salah'); pasang(d.svg); })
                .catch(function () { pesan.textContent = 'Kode gagal diganti, coba beberapa saat lagi.'; });
        });
        // Cek kode dulu agar isian & berkas tidak hilang bila kodenya salah. Bila pengecekan gagal, kirim seperti biasa.
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (sedangCek) return;
            sedangCek = true;
            var data = new FormData();
            data.append('captcha', isian.value);
            data.append('_token', form.querySelector('[name=_token]').value);
            ambil(kotak.dataset.cek, { method: 'POST', body: data }).then(function (d) {
                if (d.cocok) { form.submit(); return; }
                sedangCek = false;
                pesan.textContent = d.pesan;
                isian.classList.add('salah');
                pasang(d.svg);
            }).catch(function () { form.submit(); });
        });
        // Kembali lewat tombol Back browser: halaman lama membawa kode yang sudah hangus.
        window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
    });
})();
</script>
@endif
