@extends('layouts.app')
@section('judul', $program->exists ? 'Ubah Program' : 'Tambah Program')
@section('konten')
<div class="kepala-halaman">
    <div>
        <a class="tautan-kembali" href="{{ route('superadmin.program-magang.index') }}"><x-ikon nama="kembali" /> Kembali ke daftar program</a>
        <h1>{{ $program->exists ? 'Ubah Program Magang' : 'Tambah Program Magang' }}</h1>
        <p class="sub-judul">Lengkapi informasi program. Program hanya tampil di halaman publik bila berstatus <b>Dipublikasikan</b> dan berada dalam periode pendaftaran.</p>
    </div>
</div>
<form class="kartu form form-kartu" method="POST"
      action="{{ $program->exists ? route('superadmin.program-magang.update', $program) : route('superadmin.program-magang.store') }}">
    @csrf
    @if ($program->exists) @method('PUT') @endif

    <div class="form-bagian">
        <div class="form-bagian-ket">
            <h2><span class="ikon-bulat"><x-ikon nama="koper" /></span> Informasi program</h2>
            <p>Nama, periode pendaftaran, dan periode pelaksanaan magang yang akan dilihat calon peserta.</p>
        </div>
        <div class="form-bagian-isi">
            <label>Nama program <input name="nama_program" value="{{ old('nama_program', $program->nama_program) }}" maxlength="150" placeholder="mis. Magang Reguler Semester Genap"></label>
            <p class="label-kelompok">Periode pendaftaran</p>
            <div class="dua-kolom">
                <label>Tanggal buka <input type="date" name="tanggal_buka" id="tanggal_buka" value="{{ old('tanggal_buka', $program->tanggal_buka?->format('Y-m-d')) }}"></label>
                <label>Tanggal tutup <input type="date" name="tanggal_tutup" id="tanggal_tutup" value="{{ old('tanggal_tutup', $program->tanggal_tutup?->format('Y-m-d')) }}"></label>
            </div>
            <p class="label-kelompok">Periode magang</p>
            <div class="dua-kolom">
                <label>Tanggal mulai magang <span class="wajib">*</span>
                    <input type="date" name="tanggal_mulai_magang" id="tanggal_mulai_magang" value="{{ old('tanggal_mulai_magang', $program->tanggal_mulai_magang?->format('Y-m-d')) }}" @class(['salah' => $errors->has('tanggal_mulai_magang')])>
                    @error('tanggal_mulai_magang')<span class="pesan-salah">{{ $message }}</span>@enderror
                </label>
                <label>Tanggal selesai magang <span class="wajib">*</span>
                    <input type="date" name="tanggal_selesai_magang" id="tanggal_selesai_magang" value="{{ old('tanggal_selesai_magang', $program->tanggal_selesai_magang?->format('Y-m-d')) }}" @class(['salah' => $errors->has('tanggal_selesai_magang')])>
                    @error('tanggal_selesai_magang')<span class="pesan-salah">{{ $message }}</span>@enderror
                </label>
            </div>
            <small class="petunjuk" id="info-durasi">Magang dimulai setelah pendaftaran ditutup. Tanggal ini dipakai sebagai isian awal saat mengaktifkan peserta.</small>
            <label>Kuota peserta <span class="wajib">*</span>
                <input type="number" name="kuota" min="1" max="1000" step="1" inputmode="numeric" value="{{ old('kuota', $program->kuota) }}" placeholder="mis. 10" @class(['salah' => $errors->has('kuota')])>
                @error('kuota')<span class="pesan-salah">{{ $message }}</span>@enderror
                <small class="redup">Jumlah maksimal peserta yang diterima. Pendaftaran otomatis tertutup bila kuota sudah penuh.</small>
            </label>
            <label>Informasi <textarea name="informasi" rows="3" placeholder="Deskripsi singkat program">{{ old('informasi', $program->informasi) }}</textarea></label>
        </div>
    </div>

    <div class="form-bagian">
        <div class="form-bagian-ket">
            <h2><span class="ikon-bulat kuning"><x-ikon nama="berkas" /></span> Persyaratan</h2>
            <p>Ketentuan umum dan berkas yang wajib diunggah calon peserta saat mendaftar.</p>
        </div>
        <div class="form-bagian-isi">
            <label>Persyaratan (teks) <textarea name="persyaratan" rows="3" placeholder="mis. Mahasiswa aktif minimal semester 5">{{ old('persyaratan', $program->persyaratan) }}</textarea></label>
            @if ($program->exists && $program->syaratDokumenProgram->isNotEmpty())
                <div class="info-kotak">
                    <x-ikon nama="info" />
                    <div>
                        <p><b>Syarat dokumen saat ini:</b></p>
                        <div class="chip-grup" style="margin-top:8px">
                            @foreach ($program->syaratDokumenProgram->sortBy('urutan') as $syarat)
                                <span class="chip">{{ $syarat->nama_syarat }}</span>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
            <label>Tambah syarat dokumen
                <textarea name="syarat_baru" rows="3" placeholder="Satu per baris, mis.&#10;KTM&#10;CV&#10;Transkrip">{{ old('syarat_baru') }}</textarea>
                <small class="redup">Tulis satu syarat per baris, mis. KTM / CV / Transkrip.</small>
            </label>
        </div>
    </div>

    <div class="form-bagian">
        <div class="form-bagian-ket">
            <h2><span class="ikon-bulat olive"><x-ikon nama="mata" /></span> Publikasi</h2>
            <p>Draft hanya terlihat oleh admin. Ditutup menghentikan pendaftaran baru.</p>
        </div>
        <div class="form-bagian-isi">
            <label>Status publikasi
                <select name="status_publikasi">
                    @foreach (\App\Models\ProgramMagang::STATUS as $s)
                        <option @selected(old('status_publikasi', $program->status_publikasi) === $s)>{{ $s }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    <div class="form-kaki">
        <a class="btn btn-halus" href="{{ route('superadmin.program-magang.index') }}">Batal</a>
        <button class="btn"><x-ikon nama="centang-saja" /> Simpan</button>
    </div>
</form>

<script>
// Batas tanggal mengikuti urutan: buka ≤ tutup ≤ mulai magang < selesai magang; tampilkan lama magang.
(function () {
    var buka = document.getElementById('tanggal_buka'), tutup = document.getElementById('tanggal_tutup');
    var mulai = document.getElementById('tanggal_mulai_magang'), selesai = document.getElementById('tanggal_selesai_magang');
    var info = document.getElementById('info-durasi'), teksAwal = info.textContent;
    function atur() {
        tutup.min = buka.value || '';
        mulai.min = tutup.value || buka.value || '';
        selesai.min = mulai.value || mulai.min;
        if (mulai.value && selesai.value && selesai.value > mulai.value) {
            var hari = Math.round((new Date(selesai.value) - new Date(mulai.value)) / 86400000) + 1;
            var bulan = Math.round(hari / 30.4 * 10) / 10;
            info.textContent = 'Lama magang: ' + hari + ' hari (± ' + String(bulan).replace('.', ',') + ' bulan).';
        } else {
            info.textContent = teksAwal;
        }
    }
    [buka, tutup, mulai, selesai].forEach(function (el) { el.addEventListener('change', atur); });
    atur();
})();
</script>
@endsection
