{{--
    Memperkecil foto di browser sebelum dikirim (sisi terpanjang maks. 1280 px, JPEG kualitas 0,8 → biasanya 200–400 KB),
    supaya hemat kuota peserta dan penyimpanan server. Pakai: <input type="file" data-kompres-foto data-pratinjau="#id-img">.
    Jika browser tidak mendukung, foto asli tetap dikirim dan dibatasi ukurannya oleh server.
--}}
<script>
(function () {
    const SISI_MAKS = 1280, KUALITAS = 0.8;
    const kb = (n) => Math.round(n / 1024) + ' KB';

    document.querySelectorAll('input[type=file][data-kompres-foto]').forEach((input) => {
        const info = document.createElement('p');
        info.className = 'pr-info-foto';
        input.insertAdjacentElement('afterend', info);
        const pratinjau = document.querySelector(input.dataset.pratinjau || '');

        input.addEventListener('change', () => {
            const asli = input.files[0];
            info.textContent = '';
            if (pratinjau) pratinjau.hidden = true;
            if (!asli || !asli.type.startsWith('image/')) return;

            const url = URL.createObjectURL(asli);
            const img = new Image();
            img.onload = () => {
                const skala = Math.min(1, SISI_MAKS / Math.max(img.width, img.height));
                const kanvas = document.createElement('canvas');
                kanvas.width = Math.round(img.width * skala);
                kanvas.height = Math.round(img.height * skala);
                kanvas.getContext('2d').drawImage(img, 0, 0, kanvas.width, kanvas.height);
                kanvas.toBlob((blob) => {
                    URL.revokeObjectURL(url);
                    let dipakai = asli;
                    if (blob && blob.size < asli.size && window.DataTransfer) {
                        dipakai = new File([blob], asli.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
                        const dt = new DataTransfer();
                        dt.items.add(dipakai);
                        input.files = dt.files;
                    }
                    info.textContent = dipakai === asli
                        ? 'Foto siap dikirim (' + kb(asli.size) + ').'
                        : 'Foto diperkecil otomatis: ' + kb(asli.size) + ' → ' + kb(dipakai.size) + '.';
                    if (pratinjau) { pratinjau.src = URL.createObjectURL(dipakai); pratinjau.hidden = false; }
                }, 'image/jpeg', KUALITAS);
            };
            img.onerror = () => { URL.revokeObjectURL(url); info.textContent = 'Foto akan dikirim apa adanya (' + kb(asli.size) + ').'; };
            img.src = url;
        });
    });
})();
</script>
