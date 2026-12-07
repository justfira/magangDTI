<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Pegawai;
use App\Models\PenyelesaianMagang;
use App\Support\Notifikasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Sertifikat (Superadmin) (UC-15) — SUDAH DIIMPLEMENTASIKAN.
 * Aktor  : Superadmin
 * Tabel  : penyelesaian_magang
 *
 * Aturan:
 *  - Hanya penyelesaian dengan keputusan 'Disetujui' yang boleh diberi sertifikat (A1; dijaga juga CHECK di DB).
 *  - Cara utama: tombol Cetak — sistem membuat nomor otomatis (FORMAT_NOMOR) dan PDF dari template.
 *    Cetak ulang memakai nomor yang sama dan mengganti file PDF-nya.
 *  - Cadangan: unggah PDF manual (maks. 5 MB) dengan nomor diketik sendiri.
 *  - File disimpan di disk privat 'local' (storage/app/private/sertifikat); file lama dihapus setelah file baru tersimpan.
 *
 * Template PDF dibuat langsung oleh PHP (tanpa pustaka tambahan) dengan logo Unand. Bila desain resmi DTI datang,
 * cukup ganti buatPdf(); data yang dicetak disusun di satu tempat: dataSertifikat().
 */
class SertifikatController extends Controller
{
    private const DISK = 'local';
    private const FOLDER = 'sertifikat';
    private const TAB = ['belum' => 'Belum Ada Sertifikat', 'sudah' => 'Sudah Ada Sertifikat'];

    /**
     * Format nomor sertifikat otomatis — SATU-SATUNYA tempat untuk mengubah format (menunggu konfirmasi DTI).
     * {urut} = nomor urut per tahun (diisi nol di depan sepanjang DIGIT_URUT), {tahun} = tahun pengesahan Direktur.
     */
    private const FORMAT_NOMOR = '{urut}/DTI/MAG/{tahun}';
    private const DIGIT_URUT = 3;

    /** Teks tetap pada sertifikat (sementara, menunggu konfirmasi DTI). */
    private const KOTA_TERBIT = 'Padang';
    private const JABATAN_PENANDATANGAN = 'Direktur Teknologi Informasi';
    private const INSTANSI = 'Direktorat Teknologi Informasi Universitas Andalas';

    /**
     * Sertifikat Magang — GET /superadmin/sertifikat
     * Daftar penyelesaian Disetujui, dipisah menurut ada/tidaknya file sertifikat.
     */
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), array_keys(self::TAB), true) ? $request->query('tab') : 'belum';

        $penyelesaian = PenyelesaianMagang::query()
            ->where('keputusan', 'Disetujui')
            ->with(['pesertaMagang.pengguna', 'pesertaMagang.seksi', 'pengunggah.pengguna'])
            ->when($tab === 'belum', fn (Builder $q) => $q->whereNull('path_sertifikat')->orderBy('waktu_keputusan'))
            ->when($tab === 'sudah', fn (Builder $q) => $q->whereNotNull('path_sertifikat')->orderByDesc('waktu_unggah'))
            ->paginate(10)
            ->withQueryString();

        // Tautan lihat/unduh sertifikat yang sudah tersimpan (bertanda tangan, berlaku sementara).
        $disk = Storage::disk(self::DISK);
        $penyelesaian->getCollection()->each(fn (PenyelesaianMagang $p) => $p->setAttribute(
            'tautan_lihat',
            $p->path_sertifikat && $disk->exists($p->path_sertifikat) ? $this->tautanSementara($p->path_sertifikat) : null,
        ));

        $jumlahBelum = PenyelesaianMagang::where('keputusan', 'Disetujui')->whereNull('path_sertifikat')->count();

        return view('superadmin.sertifikat.index', [
            'penyelesaian' => $penyelesaian,
            'tab' => $tab,
            'daftarTab' => self::TAB,
            'jumlahBelum' => $jumlahBelum,
        ]);
    }

    /**
     * Cetak atau Unggah Sertifikat — POST /superadmin/sertifikat/{penyelesaian}/unggah
     *  - aksi=cetak : buat nomor otomatis (bila belum ada) + PDF dari template.
     *  - selain itu : unggah manual (cadangan) — validasi PDF & nomor.
     * Keduanya mengisi nomor_sertifikat, path_sertifikat, id_pengunggah, waktu_unggah dan memberi notifikasi peserta.
     */
    public function unggah(Request $request, PenyelesaianMagang $penyelesaian): RedirectResponse
    {
        // A1: sertifikat hanya untuk penyelesaian yang disetujui Direktur.
        if ($penyelesaian->keputusan !== 'Disetujui') {
            return redirect()->route('superadmin.sertifikat.index')
                ->withErrors(['sertifikat' => 'Sertifikat hanya dapat dibuat untuk penyelesaian yang sudah disetujui Direktur.']);
        }

        $pengunggah = $this->pegawaiLogin();
        abort_if($pengunggah === null, 403, 'Akun Anda tidak terdaftar sebagai pegawai.');

        if ($request->input('aksi') === 'cetak') {
            return $this->cetak($penyelesaian, $pengunggah);
        }

        // Error bag per baris agar pesan & isian lama hanya muncul di baris yang dikirim.
        $data = $request->validateWithBag('sertifikat_'.$penyelesaian->id_penyelesaian, [
            // Boleh dikosongkan: nomor dibuat otomatis (format sama dengan tombol Cetak).
            'nomor_sertifikat' => [
                'nullable', 'string', 'max:100',
                Rule::unique('penyelesaian_magang', 'nomor_sertifikat')->ignore($penyelesaian->id_penyelesaian, 'id_penyelesaian'),
            ],
            'file_sertifikat' => ['required', 'file', 'mimes:pdf', 'max:5120'],
        ], [
            'nomor_sertifikat.max' => 'Nomor sertifikat maksimal 100 karakter.',
            'nomor_sertifikat.unique' => 'Nomor sertifikat sudah dipakai oleh sertifikat lain.',
            'file_sertifikat.required' => 'File sertifikat (PDF) wajib dipilih.',
            'file_sertifikat.file' => 'File sertifikat gagal diunggah. Silakan coba lagi.',
            'file_sertifikat.mimes' => 'File sertifikat harus berformat PDF.',
            'file_sertifikat.max' => 'Ukuran file sertifikat maksimal 5 MB.',
        ]);

        $disk = Storage::disk(self::DISK);
        $bag = 'sertifikat_'.$penyelesaian->id_penyelesaian;

        // Nama file dibuat sistem (bukan dari nama asli) agar aman dan unik.
        $pathBaru = $request->file('file_sertifikat')->storeAs(self::FOLDER, $this->namaFileBaru($penyelesaian), self::DISK);
        if ($pathBaru === false) {
            return back()->withInput()->withErrors(['file_sertifikat' => 'File sertifikat gagal disimpan. Silakan coba lagi.'], $bag);
        }

        try {
            $pathLama = DB::transaction(function () use ($penyelesaian, $data, $pathBaru, $pengunggah) {
                // Kunci baris agar dua unggahan bersamaan tidak meninggalkan file yatim.
                $terkunci = PenyelesaianMagang::whereKey($penyelesaian->id_penyelesaian)->lockForUpdate()->firstOrFail();
                $lama = $terkunci->path_sertifikat;

                // Nomor: yang diketik, atau nomor lama, atau dibuat otomatis bila keduanya kosong.
                $nomor = trim((string) ($data['nomor_sertifikat'] ?? ''))
                    ?: ($terkunci->nomor_sertifikat ?: $this->nomorBerikutnya($this->tahunNomor($terkunci)));

                $terkunci->update([
                    'nomor_sertifikat' => $nomor,
                    'path_sertifikat' => $pathBaru,
                    'id_pengunggah' => $pengunggah->id_pegawai,
                    'waktu_unggah' => now(),
                ]);

                // Notifikasi ikut transaksi: bila gagal, unggahan juga batal tersimpan.
                $this->beritahuPeserta($terkunci, $lama !== null);

                return $lama;
            });
        } catch (UniqueConstraintViolationException) {
            // Nomor yang sama baru saja dipakai unggahan lain (lolos validasi, ditolak UNIQUE di database).
            $disk->delete($pathBaru);

            return back()->withInput()->withErrors(['nomor_sertifikat' => 'Nomor sertifikat sudah dipakai oleh sertifikat lain.'], $bag);
        } catch (Throwable $e) {
            $disk->delete($pathBaru);   // basis data gagal → jangan tinggalkan file yatim
            throw $e;
        }

        return $this->selesai($penyelesaian, $pathLama, $pathBaru, $pathLama !== null ? 'sertifikat_diunggah_ulang' : 'sertifikat_diunggah',
            $pathLama !== null ? 'Sertifikat berhasil diunggah ulang' : 'Sertifikat berhasil diunggah');
    }

    /**
     * Cetak / cetak ulang otomatis: nomor dibuat sistem (dipertahankan bila sudah ada), PDF dibuat dari template.
     * Bila dua cetakan bersamaan mendapat nomor sama, UNIQUE menolak salah satunya dan nomor dihitung ulang.
     */
    private function cetak(PenyelesaianMagang $penyelesaian, Pegawai $pencetak): RedirectResponse
    {
        $disk = Storage::disk(self::DISK);
        $bag = 'sertifikat_'.$penyelesaian->id_penyelesaian;

        for ($percobaan = 1; ; $percobaan++) {
            $pathBaru = null;
            try {
                $pathLama = DB::transaction(function () use ($penyelesaian, $pencetak, $disk, &$pathBaru) {
                    $terkunci = PenyelesaianMagang::whereKey($penyelesaian->id_penyelesaian)->lockForUpdate()->firstOrFail();
                    $terkunci->load([
                        'pesertaMagang.pengguna', 'pesertaMagang.seksi', 'pesertaMagang.keputusan.calon.pengajuan.program', 'direktur.pengguna',
                    ]);
                    $lama = $terkunci->path_sertifikat;
                    $nomor = $terkunci->nomor_sertifikat ?: $this->nomorBerikutnya($this->tahunNomor($terkunci));

                    $path = self::FOLDER.'/'.$this->namaFileBaru($terkunci);
                    if (! $disk->put($path, $this->buatPdf($this->dataSertifikat($terkunci, $nomor)))) {
                        throw new \RuntimeException('File sertifikat gagal disimpan.');
                    }
                    $pathBaru = $path;

                    $terkunci->update([
                        'nomor_sertifikat' => $nomor,
                        'path_sertifikat' => $path,
                        'id_pengunggah' => $pencetak->id_pegawai,
                        'waktu_unggah' => now(),
                    ]);
                    $this->beritahuPeserta($terkunci, $lama !== null);

                    return $lama;
                });
                break;
            } catch (UniqueConstraintViolationException $e) {
                if ($pathBaru) {
                    $disk->delete($pathBaru);
                }
                if ($percobaan >= 3) {
                    return back()->withErrors(['sertifikat' => 'Nomor sertifikat bentrok dengan cetakan lain. Silakan klik Cetak sekali lagi.'], $bag);
                }
            } catch (Throwable $e) {
                if ($pathBaru) {
                    $disk->delete($pathBaru);
                }
                report($e);

                return back()->withErrors(['sertifikat' => 'Sertifikat gagal dibuat. Silakan coba lagi.'], $bag);
            }
        }

        return $this->selesai($penyelesaian, $pathLama, $pathBaru, $pathLama !== null ? 'sertifikat_dicetak_ulang' : 'sertifikat_dicetak',
            $pathLama !== null ? 'Sertifikat berhasil dicetak ulang' : 'Sertifikat berhasil dicetak');
    }

    /** Langkah setelah transaksi berhasil: hapus file lama, catat log, kembali ke daftar. */
    private function selesai(PenyelesaianMagang $penyelesaian, ?string $pathLama, string $pathBaru, string $peristiwa, string $pesan): RedirectResponse
    {
        if ($pathLama !== null && $pathLama !== $pathBaru) {
            Storage::disk(self::DISK)->delete($pathLama);
        }

        $penyelesaian->refresh()->load('pesertaMagang.pengguna');
        Log::channel('aktivitas')->info($peristiwa, [
            'id_penyelesaian' => $penyelesaian->id_penyelesaian,
            'nomor_sertifikat' => $penyelesaian->nomor_sertifikat,
            'oleh' => auth()->id(),
        ]);

        $nama = $penyelesaian->pesertaMagang?->pengguna?->nama_lengkap ?? 'peserta';

        return redirect()->route('superadmin.sertifikat.index', ['tab' => 'sudah'])
            ->with('sukses', "{$pesan} untuk {$nama} (No. {$penyelesaian->nomor_sertifikat}).");
    }

    /** Notifikasi berupa teks biasa (tidak bisa diklik), jadi arahkan ke menu, bukan menulis alamat web. */
    private function beritahuPeserta(PenyelesaianMagang $penyelesaian, bool $diperbarui): void
    {
        if ($idPeserta = $penyelesaian->pesertaMagang?->id_pengguna) {
            $nomor = $penyelesaian->nomor_sertifikat ? " (No. {$penyelesaian->nomor_sertifikat})" : '';
            Notifikasi::kirim(
                $idPeserta,
                'SERTIFIKAT_TERSEDIA',
                $diperbarui
                    ? "Sertifikat magang Anda{$nomor} telah diperbarui. Silakan unduh versi terbaru melalui menu Sertifikat."
                    : "Sertifikat magang Anda{$nomor} sudah tersedia. Silakan unduh melalui menu Sertifikat.",
                'penyelesaian_magang',
                $penyelesaian->id_penyelesaian,
            );
        }
    }

    /**
     * Tautan sementara ke file privat lewat route bawaan Laravel `storage.local` (aktif karena disk 'local' memakai
     * 'serve' => true). Ditandatangani & kedaluwarsa 30 menit; dibuat relatif agar tetap sah di host mana pun
     * (localhost / 127.0.0.1 / server DTI), karena tanda tangan Laravel hanya mencakup path + query.
     */
    private function tautanSementara(string $path): string
    {
        $url = Storage::disk(self::DISK)->temporaryUrl($path, now()->addMinutes(30));
        $bagian = parse_url($url);

        return ($bagian['path'] ?? '/').(isset($bagian['query']) ? '?'.$bagian['query'] : '');
    }

    private function namaFileBaru(PenyelesaianMagang $penyelesaian): string
    {
        return 'sertifikat-'.$penyelesaian->id_penyelesaian.'-'.Str::uuid().'.pdf';
    }

    // ------------------------------------------------------------------ nomor otomatis

    /** Tahun pada nomor = tahun pengesahan Direktur, agar nomor & tanggal di sertifikat konsisten saat dicetak ulang. */
    private function tahunNomor(PenyelesaianMagang $penyelesaian): int
    {
        return (int) ($penyelesaian->waktu_keputusan ?? now())->year;
    }

    private function susunNomor(int $urut, int $tahun): string
    {
        return strtr(self::FORMAT_NOMOR, [
            '{urut}' => str_pad((string) $urut, self::DIGIT_URUT, '0', STR_PAD_LEFT),
            '{tahun}' => (string) $tahun,
        ]);
    }

    /**
     * Nomor urut berikutnya untuk tahun tersebut = urut terbesar yang sudah dipakai + 1.
     * Hanya nomor yang cocok dengan FORMAT_NOMOR yang dihitung (nomor manual lain diabaikan).
     */
    private function nomorBerikutnya(int $tahun): string
    {
        $pola = '/^'.strtr(preg_quote(self::FORMAT_NOMOR, '/'), ['\{urut\}' => '(\d+)', '\{tahun\}' => $tahun]).'$/';
        $like = strtr(self::FORMAT_NOMOR, ['{urut}' => '%', '{tahun}' => (string) $tahun]);

        $terbesar = PenyelesaianMagang::where('nomor_sertifikat', 'like', $like)
            ->lockForUpdate()
            ->pluck('nomor_sertifikat')
            ->map(fn ($n) => preg_match($pola, (string) $n, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return $this->susunNomor($terbesar + 1, $tahun);
    }

    // ------------------------------------------------------------------ isi & template sertifikat

    /** Semua data yang dicetak pada sertifikat, disusun di satu tempat (template cukup membaca array ini). */
    private function dataSertifikat(PenyelesaianMagang $penyelesaian, string $nomor): array
    {
        $peserta = $penyelesaian->pesertaMagang;
        $calon = $peserta?->keputusan?->calon;
        $tanggal = fn (?Carbon $t) => $t ? $t->locale('id')->translatedFormat('j F Y') : '-';

        return [
            'nomor' => $nomor,
            'nama' => $peserta?->pengguna?->nama_lengkap ?? $calon?->nama_lengkap ?? '-',
            'nomor_induk' => $calon?->nomor_induk_pendidikan ?? '-',
            'jurusan' => $calon?->jurusan_prodi ?? '-',
            'institusi' => $calon?->institusi_asal ?? '-',
            'program' => $calon?->pengajuan?->program?->nama_program,
            'seksi' => $peserta?->seksi?->nama_seksi ?? '-',
            'periode' => $tanggal($peserta?->tanggal_mulai).' s.d. '.$tanggal($peserta?->tanggal_selesai),
            'tempat_tanggal' => self::KOTA_TERBIT.', '.$tanggal($penyelesaian->waktu_keputusan),
            'jabatan' => self::JABATAN_PENANDATANGAN,
            'instansi' => self::INSTANSI,
            'penandatangan' => $penyelesaian->direktur?->pengguna?->nama_lengkap ?? '-',
            'nip' => $penyelesaian->direktur?->nip,
        ];
    }

    /**
     * Template sertifikat: PDF A4 lanskap dibuat langsung oleh PHP (tanpa pustaka tambahan).
     * Bingkai hijau-emas, logo Universitas Andalas (kepala + watermark samar), huruf standar Times & Helvetica.
     * Bila nanti memakai desain resmi DTI (mis. Blade + dompdf), cukup ganti method ini; datanya dari dataSertifikat().
     */
    private function buatPdf(array $d): string
    {
        $W = 842;   // A4 lanskap dalam satuan point
        $H = 595;
        $cx = $W / 2;
        $krem = '0.992 0.988 0.965';
        $hijau = '0.039 0.302 0.157';
        $emas = '0.725 0.588 0.231';
        $tinta = '0.13 0.13 0.11';
        $abu = '0.40 0.40 0.35';
        $s = '';

        // ---- Latar & bingkai: pita hijau, garis emas ganda, ornamen sudut.
        $s .= "{$krem} rg 0 0 {$W} {$H} re f\n";
        $s .= "{$hijau} rg 14 14 ".($W - 28).' '.($H - 28)." re f\n";
        $s .= "{$krem} rg 26 26 ".($W - 52).' '.($H - 52)." re f\n";
        $s .= "{$emas} RG 1.2 w 34 34 ".($W - 68).' '.($H - 68)." re S\n";
        $s .= "0.5 w 39 39 ".($W - 78).' '.($H - 78)." re S\n";
        foreach ([[34, 34], [$W - 34, 34], [34, $H - 34], [$W - 34, $H - 34]] as [$x, $y]) {
            $s .= "{$emas} rg ".$this->belahKetupat($x, $y, 7)." f\n";
        }

        // ---- Logo: watermark samar di tengah, lalu logo kepala.
        $logo = $this->logoUnand();
        if ($logo) {
            $s .= sprintf("q /GSw gs %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q\n", 300, 300, $cx - 150, 150);
            $s .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q\n", 66, 66, $cx - 33, 476);
        }

        // ---- Kepala.
        $s .= $this->teks('F2', 12.5, 'UNIVERSITAS ANDALAS', $cx, 457, 'tengah', $hijau, null, 2.4);
        $s .= $this->teks('F1', 9, 'DIREKTORAT TEKNOLOGI INFORMASI', $cx, 443, 'tengah', $abu, null, 1.8);
        $s .= $this->garisHias($cx, 430, 95, $emas);

        $s .= $this->teks('F4', 42, 'SERTIFIKAT', $cx, 386, 'tengah', $hijau, null, 7);
        $s .= $this->teks('F2', 10.5, 'PENYELESAIAN MAGANG', $cx, 365, 'tengah', $emas, null, 4);
        $s .= $this->teks('F1', 10, 'Nomor: '.$d['nomor'], $cx, 346, 'tengah', $abu);

        // ---- Penerima.
        $s .= $this->teks('F3', 14, 'Diberikan kepada', $cx, 314, 'tengah', $tinta);
        $s .= $this->teks('F4', 30, $d['nama'], $cx, 276, 'tengah', $hijau, 640);
        $s .= "{$emas} RG 0.9 w ".($cx - 210).' 264 m '.($cx + 210)." 264 l S\n";
        $s .= $this->teks('F1', 10.5, $d['nomor_induk'].'  ·  '.$d['jurusan'].'  ·  '.$d['institusi'], $cx, 247, 'tengah', $abu, 620);

        $program = $d['program'] ? 'program '.$d['program'] : 'program magang';
        $s .= $this->teks('F3', 13.5, 'atas keberhasilannya menyelesaikan '.$program.' di Seksi '.$d['seksi'].',', $cx, 216, 'tengah', $tinta, 680);
        $s .= $this->teks('F3', 13.5, $d['instansi'].', pada periode '.$d['periode'].'.', $cx, 197, 'tengah', $tinta, 680);

        // ---- Tanda tangan (kanan bawah).
        $tx = 618;
        $s .= $this->teks('F3', 12, $d['tempat_tanggal'], $tx, 154, 'tengah', $tinta);
        $s .= $this->teks('F3', 12, $d['jabatan'].',', $tx, 139, 'tengah', $tinta);
        $s .= $this->teks('F3', 12, 'Universitas Andalas', $tx, 125, 'tengah', $tinta);
        $s .= $this->teks('F4', 12.5, $d['penandatangan'], $tx, 76, 'tengah', $tinta, 300);
        $lebarNama = min(300, $this->lebarTeks('F4', $this->keWinAnsi($d['penandatangan']), 12.5));
        $s .= "{$tinta} RG 0.6 w ".($tx - $lebarNama / 2).' 72 m '.($tx + $lebarNama / 2)." 72 l S\n";
        if ($d['nip']) {
            $s .= $this->teks('F1', 9.5, 'NIP. '.$d['nip'], $tx, 59, 'tengah', $abu);
        }

        // ---- Susun berkas PDF.
        $font = fn (string $nama) => "<< /Type /Font /Subtype /Type1 /BaseFont /{$nama} /Encoding /WinAnsiEncoding >>";
        $sumberGambar = $logo ? ' /XObject << /Im1 10 0 R >> /ExtGState << /GSw 12 0 R >>' : '';
        $objek = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$W} {$H}] /Contents 4 0 R"
                .' /Resources << /Font << /F1 5 0 R /F2 6 0 R /F3 7 0 R /F4 8 0 R >>'.$sumberGambar.' >> >>',
            4 => '<< /Length '.strlen($s)." >>\nstream\n{$s}endstream",
            5 => $font('Helvetica'),
            6 => $font('Helvetica-Bold'),
            7 => $font('Times-Roman'),
            8 => $font('Times-Bold'),
            9 => '<< /Title ('.$this->pdfString('Sertifikat Magang '.$d['nomor']).') /Producer (Sistem Pengelolaan Magang DTI) >>',
        ];
        if ($logo) {
            [$rgb, $alfa, $lg, $tg] = $logo;
            $objek[10] = "<< /Type /XObject /Subtype /Image /Width {$lg} /Height {$tg} /ColorSpace /DeviceRGB /BitsPerComponent 8"
                .' /Filter /FlateDecode /SMask 11 0 R /Length '.strlen($rgb)." >>\nstream\n{$rgb}\nendstream";
            $objek[11] = "<< /Type /XObject /Subtype /Image /Width {$lg} /Height {$tg} /ColorSpace /DeviceGray /BitsPerComponent 8"
                .' /Filter /FlateDecode /Length '.strlen($alfa)." >>\nstream\n{$alfa}\nendstream";
            $objek[12] = '<< /Type /ExtGState /ca 0.055 /CA 0.055 >>';
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posisi = [];
        foreach ($objek as $no => $badan) {
            $posisi[$no] = strlen($pdf);
            $pdf .= "{$no} 0 obj\n{$badan}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.(count($objek) + 1)."\n0000000000 65535 f \n";
        foreach ($posisi as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n".'<< /Size '.(count($objek) + 1).' /Root 1 0 R /Info 9 0 R >>'."\nstartxref\n{$xref}\n%%EOF\n";
    }

    /**
     * Logo Unand (public/images/logo-unand.png) diubah menjadi data gambar PDF: [RGB terkompresi, alfa terkompresi, lebar, tinggi].
     * Hasilnya disimpan sementara di memori proses agar cetak berikutnya tidak memproses ulang. Null bila logo/GD tidak tersedia.
     */
    private function logoUnand(): ?array
    {
        static $hasil = false;
        if ($hasil !== false) {
            return $hasil;
        }
        $hasil = null;

        $file = public_path('images/logo-unand.png');
        if (! is_file($file) || ! function_exists('imagecreatefrompng')) {
            return null;
        }
        $asli = @imagecreatefrompng($file);
        if (! $asli) {
            return null;
        }

        $sisi = 420;   // cukup tajam untuk dicetak, ukuran PDF tetap kecil
        $gambar = imagecreatetruecolor($sisi, $sisi);
        imagealphablending($gambar, false);
        imagesavealpha($gambar, true);
        imagefill($gambar, 0, 0, imagecolorallocatealpha($gambar, 0, 0, 0, 127));
        imagecopyresampled($gambar, $asli, 0, 0, 0, 0, $sisi, $sisi, imagesx($asli), imagesy($asli));

        $rgb = '';
        $alfa = '';
        for ($y = 0; $y < $sisi; $y++) {
            for ($x = 0; $x < $sisi; $x++) {
                $c = imagecolorat($gambar, $x, $y);
                $rgb .= chr(($c >> 16) & 0xFF).chr(($c >> 8) & 0xFF).chr($c & 0xFF);
                $alfa .= chr(255 - (int) round((($c >> 24) & 0x7F) * 255 / 127));
            }
        }
        imagedestroy($asli);
        imagedestroy($gambar);

        return $hasil = [gzcompress($rgb, 9), gzcompress($alfa, 9), $sisi, $sisi];
    }

    /** Garis hias: garis emas – belah ketupat – garis emas, berpusat di (x, y). */
    private function garisHias(float $x, float $y, float $panjang, string $warna): string
    {
        return "{$warna} RG {$warna} rg 0.8 w ".($x - $panjang).' '.$y.' m '.($x - 10).' '.$y.' l S '
            .($x + 10).' '.$y.' m '.($x + $panjang).' '.$y." l S\n".$this->belahKetupat($x, $y, 4)." f\n";
    }

    private function belahKetupat(float $x, float $y, float $r): string
    {
        return sprintf('%.2F %.2F m %.2F %.2F l %.2F %.2F l %.2F %.2F l h', $x, $y + $r, $x + $r, $y, $x, $y - $r, $x - $r, $y);
    }

    /**
     * Satu baris teks; ukuran huruf diperkecil otomatis bila lebih lebar dari $maks point.
     * $spasi = jarak antarhuruf (point), untuk judul berhuruf kapital yang direnggangkan.
     */
    private function teks(string $font, float $ukuran, string $teks, float $x, float $y, string $rata = 'kiri', string $warna = '0.15 0.15 0.12', ?float $maks = null, float $spasi = 0): string
    {
        $mentah = $this->keWinAnsi($teks);
        $lebar = $this->lebarTeks($font, $mentah, $ukuran) + $spasi * max(0, strlen($mentah) - 1);
        if ($maks !== null && $lebar > $maks) {
            $skala = $maks / $lebar;
            $ukuran = max(7, $ukuran * $skala);
            $spasi *= $skala;
            $lebar = $this->lebarTeks($font, $mentah, $ukuran) + $spasi * max(0, strlen($mentah) - 1);
        }
        $x = $rata === 'tengah' ? $x - $lebar / 2 : $x;

        return sprintf("BT %s rg /%s %.2F Tf %.2F Tc %.2F %.2F Td (%s) Tj ET\n", $warna, $font, $ukuran, $spasi, $x, $y, $this->escape($mentah));
    }

    private function pdfString(string $teks): string
    {
        return $this->escape($this->keWinAnsi($teks));
    }

    private function keWinAnsi(string $teks): string
    {
        $hasil = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $teks);

        return $hasil === false ? preg_replace('/[^\x20-\x7E]/', '?', $teks) : $hasil;
    }

    private function escape(string $teks): string
    {
        return strtr($teks, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
    }

    /**
     * Lebar teks (point) memakai metrik standar AFM untuk karakter 32–126:
     * F1 Helvetica, F2 Helvetica-Bold, F3 Times-Roman, F4 Times-Bold. Karakter lain memakai lebar rata-rata.
     */
    private function lebarTeks(string $font, string $teks, float $ukuran): float
    {
        static $tabel = [];
        $tabel['F1'] ??= array_map('intval', explode(' ', '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584'));
        $tabel['F2'] ??= array_map('intval', explode(' ', '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584'));
        $tabel['F3'] ??= array_map('intval', explode(' ', '250 333 408 500 500 833 778 180 333 333 500 564 250 333 250 278 500 500 500 500 500 500 500 500 500 500 278 278 564 564 564 444 921 722 667 667 722 611 556 722 722 333 389 722 611 889 722 722 556 722 667 556 611 722 722 944 722 722 611 333 278 333 469 500 333 444 500 444 500 444 333 500 500 278 278 500 278 778 500 500 500 500 333 389 278 500 500 722 500 500 444 480 200 480 541'));
        $tabel['F4'] ??= array_map('intval', explode(' ', '250 333 555 500 500 1000 833 278 333 333 500 570 250 333 250 278 500 500 500 500 500 500 500 500 500 500 333 333 570 570 570 500 930 722 667 722 722 667 611 778 778 389 500 778 667 944 722 778 611 778 722 556 667 722 722 1000 722 722 667 333 278 333 581 500 333 500 556 444 556 444 333 500 556 278 333 556 278 833 556 500 556 556 444 389 333 556 500 722 500 500 444 394 220 394 520'));
        $metrik = $tabel[$font] ?? $tabel['F1'];
        $lain = in_array($font, ['F3', 'F4'], true) ? 500 : 556;

        $total = 0;
        foreach (str_split($teks) as $c) {
            $kode = ord($c);
            $total += ($kode >= 32 && $kode <= 126) ? $metrik[$kode - 32] : $lain;
        }

        return $total * $ukuran / 1000;
    }
}
