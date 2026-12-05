@extends('layouts.app')
@section('judul', 'Ganti Password')
@section('konten')
<div class="kepala-halaman">
    <div>
        <p class="kicker">Akun</p>
        <h1>Ganti Password</h1>
        <p class="sub-judul">Masukkan password lama, lalu buat password baru untuk akun Anda.</p>
    </div>
</div>

<form class="kartu form form-kartu" method="POST" action="{{ route('password.update') }}" autocomplete="off">
    @csrf
    @method('PUT')

    <div class="form-bagian">
        <div class="form-bagian-ket">
            <h2><span class="ikon-bulat"><x-ikon nama="kunci" /></span> Password</h2>
            <p>{{ \App\Support\AturanKataSandi::PETUNJUK }}</p>
        </div>
        <div class="form-bagian-isi">
            <label>Password lama
                <span class="input-ikon"><x-ikon nama="kunci" />
                    <input type="password" name="password_lama" autocomplete="current-password" required @class(['salah' => $errors->has('password_lama')])>
                </span>
                @error('password_lama')<span class="pesan-salah">{{ $message }}</span>@enderror
            </label>
            <div class="dua-kolom">
                <label>Password baru
                    <span class="input-ikon"><x-ikon nama="kunci" />
                        <input type="password" name="password" id="password-baru" autocomplete="new-password" required @class(['salah' => $errors->has('password')])>
                    </span>
                    @error('password')<span class="pesan-salah">{{ $message }}</span>@enderror
                </label>
                <label>Ulangi password baru
                    <span class="input-ikon"><x-ikon nama="kunci" />
                        <input type="password" name="password_confirmation" autocomplete="new-password" required>
                    </span>
                </label>
            </div>
            <ul class="syarat-sandi" id="syarat-sandi" aria-live="polite">
                <li data-syarat="panjang">Minimal 8 karakter</li>
                <li data-syarat="huruf">Mengandung huruf</li>
                <li data-syarat="angka">Mengandung angka</li>
                <li data-syarat="simbol">Mengandung karakter khusus (! @ # ? dll.)</li>
            </ul>
        </div>
    </div>

    <div class="form-kaki">
        <a class="btn btn-halus" href="{{ route('dashboard') }}">Batal</a>
        <button class="btn"><x-ikon nama="centang-saja" /> Simpan Password</button>
    </div>
</form>

@include('partials.syarat-sandi', ['input' => 'password-baru', 'daftar' => 'syarat-sandi'])
@endsection
