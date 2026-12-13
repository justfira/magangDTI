@if ($pulangAwal)
    <details class="pr-pulang-awal" @if ($errors->any()) open @endif>
        <summary class="btn">Check-out · Pulang lebih awal</summary>
@endif
<form class="form" method="POST" action="{{ route('peserta.presensi.checkout') }}" data-butuh-lokasi>
    @csrf
    @if ($pulangAwal)
        <div class="alert alert-info">Anda akan check-out sebelum jadwal pulang pukul {{ $jamPulang }}.
            Isi keperluan dan keterangan agar mentor mengetahui alasannya. Lakukan check-out sebelum meninggalkan kantor.</div>
        <label>Keperluan
            <select name="keperluan_pulang" required>
                <option value="">Pilih keperluan</option>
                @foreach (\App\Services\KehadiranService::KEPERLUAN_PULANG as $keperluan)
                    <option value="{{ $keperluan }}" @selected(old('keperluan_pulang') === $keperluan)>{{ $keperluan }}</option>
                @endforeach
            </select>
        </label>
        <label>Keterangan
            <textarea name="keterangan_pulang" rows="3" minlength="10" maxlength="1000" required
                placeholder="Contoh: Ada kelas Basis Data pukul 13.00 di kampus.">{{ old('keterangan_pulang') }}</textarea>
        </label>
        <p class="redup">Waktu keluar dan alasan dicatat untuk mentor. Check-out ini mengakhiri presensi hari ini.</p>
        <button class="btn" type="submit">Konfirmasi Check-out</button>
    @else
        <button class="pr-tombol-besar pr-tombol-keluar" type="submit">Check-out<small>Pulang</small></button>
    @endif
</form>
@if ($pulangAwal)
    </details>
@endif
