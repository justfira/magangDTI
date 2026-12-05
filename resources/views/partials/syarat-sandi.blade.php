{{-- Tanda centang langsung pada daftar syarat password saat diketik. Validasi sebenarnya tetap di server. --}}
<script>
(function () {
    var input = document.getElementById(@json($input));
    var daftar = document.getElementById(@json($daftar));
    if (! input || ! daftar) { return; }
    var uji = {
        panjang: function (v) { return v.length >= 8; },
        huruf: function (v) { return /[A-Za-z]/.test(v); },
        angka: function (v) { return /[0-9]/.test(v); },
        simbol: function (v) { return /[^A-Za-z0-9]/.test(v); }
    };
    function periksa() {
        daftar.querySelectorAll('[data-syarat]').forEach(function (li) {
            li.classList.toggle('terpenuhi', uji[li.dataset.syarat](input.value));
        });
    }
    input.addEventListener('input', periksa);
    periksa();
})();
</script>
