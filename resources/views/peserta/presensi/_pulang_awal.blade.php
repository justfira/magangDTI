@if ($presensi->keperluan_pulang)
    <div class="pr-catatan-pulang">
        <strong>Pulang lebih awal — {{ $presensi->keperluan_pulang }}</strong>
        <div>{{ $presensi->keterangan_pulang }}</div>
        <small class="redup">Catatan saat check-out; jadwal pulang {{ $presensi->jam_pulang_normal }}.</small>
    </div>
@endif
