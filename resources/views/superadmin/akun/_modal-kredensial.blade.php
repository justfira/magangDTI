@props(['dataModal'])

@if (is_array($dataModal))
<dialog class="modal-kredensial" id="modal-kredensial-hasil" aria-labelledby="mk-judul">
    <div class="mk-kartu">
        <button type="button" class="mk-tutup-silang" onclick="tutupModalKredensial()" aria-label="Tutup pop-up">
            <x-ikon nama="silang" />
        </button>

        <div class="mk-kepala">
            <span class="mk-ikon-lingkaran" aria-hidden="true">
                <x-ikon nama="centang-saja" />
            </span>
            <div>
                <h2 id="mk-judul">{{ $dataModal['judul'] ?? 'Peserta Berhasil Diaktifkan' }}</h2>
                <p>{{ $dataModal['keterangan'] ?? '' }}</p>
            </div>
        </div>

        <div class="mk-badan">
            <section class="mk-seksi" aria-label="Informasi peserta">
                <h3>Informasi Peserta</h3>
                <dl class="mk-daftar">
                    <div>
                        <dt>Nama Lengkap</dt>
                        <dd>{{ $dataModal['nama'] ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt>NIM / Nomor Induk</dt>
                        <dd>{{ $dataModal['nim'] ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt>Email Peserta</dt>
                        <dd>{{ $dataModal['email_peserta'] ?? '—' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="mk-seksi" aria-label="Informasi akun">
                <h3>Informasi Akun Login</h3>

                <div class="mk-baris-salin">
                    <div class="mk-nilai-grup">
                        <span class="mk-label">Email Login</span>
                        <span class="mk-nilai mk-mono" id="mk-teks-email">{{ $dataModal['email_login'] ?? '—' }}</span>
                    </div>
                    @if (! empty($dataModal['email_login']) && ($dataModal['email_login'] ?? '') !== '—')
                        <button type="button"
                                class="btn btn-garis btn-kecil mk-btn-salin"
                                data-salin-target="mk-teks-email"
                                onclick="salinTeksModal(this, 'Salin Email')">
                            <x-ikon nama="salin" /> <span>Salin Email</span>
                        </button>
                    @endif
                </div>

                @if (! empty($dataModal['password_sementara']))
                    <div class="mk-baris-salin mk-baris-sandi">
                        <div class="mk-nilai-grup">
                            <span class="mk-label">Password Sementara</span>
                            <span class="mk-nilai mk-mono mk-sandi" id="mk-teks-sandi">{{ $dataModal['password_sementara'] }}</span>
                        </div>
                        <button type="button"
                                class="btn btn-garis btn-kecil mk-btn-salin"
                                data-salin-target="mk-teks-sandi"
                                onclick="salinTeksModal(this, 'Salin Password')">
                            <x-ikon nama="salin" /> <span>Salin Password</span>
                        </button>
                    </div>

                    <div class="mk-catatan-kuning">
                        <x-ikon nama="info" />
                        <span>
                            Harap sampaikan email dan password sementara ini kepada peserta secara langsung.
                            Password disimpan terenkripsi; jika hilang, Anda dapat membuat ulang password sementara dari halaman <b>Detail Peserta</b>.
                        </span>
                    </div>
                @else
                    <div class="mk-catatan-netral">
                        <x-ikon nama="info" />
                        <span>
                            Peserta menggunakan akun yang sudah terdaftar sebelumnya sehingga tidak dibuat password baru.
                        </span>
                    </div>
                @endif
            </section>
        </div>

        <div class="mk-kaki">
            @if (($dataModal['mode'] ?? '') === 'aktivasi' && ! empty($dataModal['id_peserta']))
                <a class="btn btn-garis" href="{{ route('superadmin.akun.peserta.detail', $dataModal['id_peserta']) }}">
                    <x-ikon nama="mata" /> Lihat Detail Peserta
                </a>
            @endif
            <button type="button" class="btn" onclick="tutupModalKredensial()">
                <x-ikon nama="centang-saja" /> Selesai / Tutup
            </button>
        </div>
    </div>
</dialog>

<style>
.modal-kredensial {
    border: 0;
    padding: 0;
    margin: auto;
    width: min(560px, calc(100vw - 28px));
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    border-radius: 18px;
    background: var(--permukaan, #ffffff);
    color: var(--teks, #1b241d);
    box-shadow: 0 28px 70px -14px rgba(4, 48, 26, .38);
}
.modal-kredensial::backdrop {
    background: rgba(4, 48, 26, .48);
    backdrop-filter: blur(4px);
}
.modal-kredensial[open] {
    animation: mk-masuk .22s cubic-bezier(.16, 1, .3, 1);
}
@keyframes mk-masuk {
    from { opacity: 0; transform: translateY(12px) scale(.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}
.mk-kartu {
    position: relative;
    display: flex;
    flex-direction: column;
}
.mk-tutup-silang {
    position: absolute;
    top: 16px;
    right: 16px;
    width: 34px;
    height: 34px;
    border: 1px solid var(--garis, #e5e7eb);
    border-radius: 10px;
    background: #fff;
    color: var(--redup, #6b7280);
    display: grid;
    place-items: center;
    cursor: pointer;
}
.mk-tutup-silang:hover {
    background: var(--permukaan-2, #f8faf8);
    color: var(--teks, #1b241d);
}
.mk-kepala {
    display: flex;
    align-items: flex-start;
    gap: 16px;
    padding: 24px 48px 18px 24px;
    border-bottom: 1px solid var(--garis, #e5e7eb);
    background: linear-gradient(135deg, rgba(22, 101, 52, .07), rgba(234, 179, 8, .05));
}
.mk-ikon-lingkaran {
    flex-shrink: 0;
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: #dcfce7;
    border: 2px solid #86efac;
    color: #15803d;
    display: grid;
    place-items: center;
}
.mk-ikon-lingkaran .ikon {
    width: 24px;
    height: 24px;
    stroke-width: 2.4;
}
.mk-kepala h2 {
    margin: 0 0 6px;
    font-size: 18px;
    line-height: 1.3;
    color: #14532d;
}
.mk-kepala p {
    margin: 0;
    font-size: 13.5px;
    line-height: 1.5;
    color: var(--redup, #556056);
}
.mk-badan {
    padding: 18px 24px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.mk-seksi {
    border: 1px solid var(--garis, #e5e7eb);
    border-radius: 12px;
    padding: 14px 16px;
    background: var(--permukaan-2, #f9fafb);
}
.mk-seksi h3 {
    margin: 0 0 10px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .05em;
    text-transform: uppercase;
    color: var(--utama-tua, #166534);
}
.mk-daftar {
    margin: 0;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px 14px;
}
.mk-daftar dt {
    font-size: 11.5px;
    color: var(--redup, #6b7280);
    margin-bottom: 2px;
}
.mk-daftar dd {
    margin: 0;
    font-size: 13.5px;
    font-weight: 600;
    overflow-wrap: anywhere;
}
.mk-baris-salin {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 10px;
    background: #fff;
    border: 1px solid var(--garis-kuat, #d1d5db);
}
.mk-baris-salin + .mk-baris-salin {
    margin-top: 10px;
}
.mk-baris-sandi {
    border-color: rgba(22, 101, 52, .35);
    background: #f3faf5;
}
.mk-nilai-grup {
    min-width: 0;
    flex: 1;
}
.mk-label {
    display: block;
    font-size: 11.5px;
    color: var(--redup, #6b7280);
    margin-bottom: 2px;
}
.mk-nilai {
    display: block;
    font-size: 14px;
    font-weight: 600;
    overflow-wrap: anywhere;
}
.mk-mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
}
.mk-sandi {
    font-size: 15.5px;
    letter-spacing: .04em;
    color: #14532d;
}
.mk-btn-salin {
    flex-shrink: 0;
}
.mk-btn-salin.tersalin {
    background: #dcfce7;
    border-color: #16a34a;
    color: #15803d;
}
.mk-catatan-kuning,
.mk-catatan-netral {
    margin-top: 10px;
    padding: 10px 12px;
    border-radius: 10px;
    font-size: 12.5px;
    line-height: 1.5;
    display: flex;
    align-items: flex-start;
    gap: 8px;
}
.mk-catatan-kuning {
    background: var(--kuning-muda, #fef3c7);
    border: 1px solid rgba(202, 138, 4, .35);
    color: #78350f;
}
.mk-catatan-netral {
    background: #eef2f6;
    border: 1px solid #cbd5e1;
    color: #334155;
}
.mk-catatan-kuning .ikon,
.mk-catatan-netral .ikon {
    flex-shrink: 0;
    width: 16px;
    height: 16px;
    margin-top: 2px;
}
.mk-kaki {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
    padding: 14px 24px 20px;
    border-top: 1px solid var(--garis, #e5e7eb);
    background: var(--permukaan-2, #f9fafb);
    border-radius: 0 0 18px 18px;
}
@media (max-width: 600px) {
    .mk-kepala { padding: 20px 44px 16px 18px; }
    .mk-badan { padding: 14px 18px; }
    .mk-daftar { grid-template-columns: 1fr; }
    .mk-baris-salin { flex-direction: column; align-items: stretch; }
    .mk-kaki { padding: 14px 18px 18px; }
    .mk-kaki .btn { flex: 1; justify-content: center; }
}
</style>

<script>
function tutupModalKredensial() {
    var modal = document.getElementById('modal-kredensial-hasil');
    if (modal && modal.open) {
        modal.close();
    }
}

function salinTeksModal(tombol, labelAsal) {
    var targetId = tombol.getAttribute('data-salin-target');
    var el = targetId ? document.getElementById(targetId) : null;
    if (!el) { return; }
    var teks = (el.textContent || '').trim();
    if (!teks) { return; }

    var tandaiTersalin = function () {
        var span = tombol.querySelector('span');
        tombol.classList.add('tersalin');
        if (span) { span.textContent = 'Tersalin!'; }
        setTimeout(function () {
            tombol.classList.remove('tersalin');
            if (span) { span.textContent = labelAsal; }
        }, 1800);
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(teks).then(tandaiTersalin).catch(function () {
            salinFallback(teks);
            tandaiTersalin();
        });
    } else {
        salinFallback(teks);
        tandaiTersalin();
    }
}

function salinFallback(teks) {
    var area = document.createElement('textarea');
    area.value = teks;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(area);
}

document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('modal-kredensial-hasil');
    if (!modal || typeof modal.showModal !== 'function') { return; }
    if (!modal.open) {
        modal.showModal();
    }
    modal.addEventListener('click', function (e) {
        if (e.target === modal) { tutupModalKredensial(); }
    });
});
</script>
@endif
