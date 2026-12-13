<div id="bukti-kegiatan">
    <strong>Foto bukti kegiatan (wajib)</strong>
    <p class="redup" role="status">Ambil foto langsung di lokasi kegiatan. Izinkan akses kamera saat diminta.</p>
    <video class="pr-pratinjau" aria-label="Tampilan kamera" muted playsinline hidden></video>
    <img class="pr-pratinjau" alt="Pratinjau foto bukti" hidden>
    <button class="btn btn-garis" type="button" data-kamera>Buka Kamera</button>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const tempat = document.getElementById('bukti-kegiatan');
    const form = tempat.closest('form');
    const kamera = tempat.querySelector('button');
    const kirim = form.querySelector('button[type="submit"]');
    const video = tempat.querySelector('video');
    const gambar = tempat.querySelector('img');
    const info = tempat.querySelector('[role="status"]');
    let foto = null;

    function tutup() {
        video.srcObject?.getTracks().forEach(track => track.stop());
        video.srcObject = null;
        video.hidden = true;
        kamera.textContent = 'Buka Kamera';
    }

    function hapusFoto() {
        if (foto) URL.revokeObjectURL(gambar.src);
        gambar.removeAttribute('src');
        gambar.hidden = true;
        foto = null;
        kirim.disabled = true;
    }

    async function buka() {
        hapusFoto();
        info.textContent = 'Membuka kamera…';
        video.srcObject = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } }, audio: false
        });
        video.hidden = false;
        await video.play();
        kamera.textContent = 'Ambil Foto';
        info.textContent = 'Arahkan kamera ke kegiatan Anda, lalu tekan Ambil Foto.';
    }

    async function ambil() {
        const { videoWidth: lebar, videoHeight: tinggi } = video;
        if (!lebar || !tinggi || video.readyState < 2 || video.srcObject.active === false) throw new Error();
        const skala = Math.min(1, 1280 / Math.max(lebar, tinggi));
        const kanvas = document.createElement('canvas');
        kanvas.width = Math.round(lebar * skala);
        kanvas.height = Math.round(tinggi * skala);
        kanvas.getContext('2d').drawImage(video, 0, 0, kanvas.width, kanvas.height);
        tutup();
        const hasil = await new Promise(resolve => kanvas.toBlob(resolve, 'image/jpeg', 0.8));
        if (!hasil || hasil.size > {{ $maksFotoKb }} * 1024) throw new Error();
        foto = hasil;
        gambar.src = URL.createObjectURL(foto);
        gambar.hidden = false;
        kamera.textContent = 'Ambil Ulang';
        info.textContent = 'Periksa foto sebelum mengirim laporan.';
        kirim.disabled = false;
    }

    kamera.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia || !window.FormDataEvent) {
            info.textContent = 'Kamera memerlukan browser terbaru dan koneksi HTTPS atau localhost.';
            return;
        }
        kamera.disabled = true;
        try {
            if (video.srcObject) await ambil();
            else await buka();
        } catch (err) {
            tutup();
            info.textContent = err.name === 'NotAllowedError'
                ? 'Izinkan akses kamera di pengaturan browser, lalu coba lagi.'
                : 'Foto belum berhasil diambil. Pastikan kamera tersedia dan coba lagi.';
        } finally {
            kamera.disabled = false;
        }
    });

    form.addEventListener('formdata', event => {
        if (foto) event.formData.set('foto', foto, 'kegiatan.jpg');
    });
    window.addEventListener('pagehide', () => {
        tutup();
        hapusFoto();
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        kamera.disabled = false;
        delete form.dataset.lokasiSiap;
        info.textContent = 'Ambil foto baru di lokasi kegiatan.';
    });
});
</script>
