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
 * Template PDF saat ini SEMENTARA (dibuat langsung oleh PHP, tanpa pustaka tambahan), menunggu desain resmi DTI.
 * Saat desain final datang, cukup ganti buatPdf(); data yang dicetak disusun di satu tempat: dataSertifikat().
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
            'nomor_sertifikat' => [
                'required', 'string', 'max:100',
                Rule::unique('penyelesaian_magang', 'nomor_sertifikat')->ignore($penyelesaian->id_penyelesaian, 'id_penyelesaian'),
            ],
            'file_sertifikat' => ['required', 'file', 'mimes:pdf', 'max:5120'],
        ], [
            'nomor_sertifikat.required' => 'Nomor sertifikat wajib diisi.',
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

                $terkunci->update([
                    'nomor_sertifikat' => trim($data['nomor_sertifikat']),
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
     * TEMPLATE SEMENTARA: PDF A4 lanskap dibuat langsung (huruf standar Helvetica, tanpa pustaka tambahan).
     * Ganti method ini dengan desain resmi DTI (mis. Blade + dompdf) setelah template dikonfirmasi.
     */
    private function buatPdf(array $d): string
    {
        $lebar = 842;   // A4 lanskap dalam satuan point
        $tinggi = 595;
        $tengah = $lebar / 2;
        $isi = '';

        // Bingkai ganda hijau.
        $isi .= "0.008 0.478 0.231 RG 3 w 20 20 802 555 re S\n";
        $isi .= "0.8 w 30 30 782 535 re S\n";

        $isi .= $this->teks('F2', 34, 'SERTIFIKAT', $tengah, 478, 'tengah', '0.008 0.478 0.231');
        $isi .= $this->teks('F1', 13, 'Magang '.$d['instansi'], $tengah, 452, 'tengah');
        $isi .= $this->teks('F1', 11, 'Nomor: '.$d['nomor'], $tengah, 430, 'tengah', '0.35 0.35 0.3');

        $isi .= $this->teks('F1', 13, 'Diberikan kepada:', $tengah, 392, 'tengah');
        $isi .= $this->teks('F2', 28, $d['nama'], $tengah, 352, 'tengah', '0.1 0.1 0.08', 700);
        $isi .= "0.6 0.6 0.55 RG 0.8 w ".($tengah - 220)." 342 m ".($tengah + 220)." 342 l S\n";
        $isi .= $this->teks('F1', 12, $d['nomor_induk'].'  ·  '.$d['jurusan'].', '.$d['institusi'], $tengah, 320, 'tengah', '0.3 0.3 0.25', 740);

        $kalimat = 'telah menyelesaikan '.($d['program'] ? 'program '.$d['program'] : 'program magang').' di Seksi '.$d['seksi'];
        $isi .= $this->teks('F1', 13, $kalimat, $tengah, 285, 'tengah', '0.1 0.1 0.08', 740);
        $isi .= $this->teks('F1', 13, 'pada periode '.$d['periode'].'.', $tengah, 266, 'tengah', '0.1 0.1 0.08', 740);

        // Blok tanda tangan (kanan bawah).
        $ttd = 640;
        $isi .= $this->teks('F1', 11, $d['tempat_tanggal'], $ttd, 205, 'tengah');
        $isi .= $this->teks('F1', 11, $d['jabatan'].',', $ttd, 189, 'tengah');
        $isi .= $this->teks('F2', 11, $d['penandatangan'], $ttd, 118, 'tengah', '0.1 0.1 0.08', 300);
        if ($d['nip']) {
            $isi .= $this->teks('F1', 10, 'NIP. '.$d['nip'], $ttd, 103, 'tengah');
        }

        $isi .= $this->teks('F3', 8, 'Dibuat otomatis oleh Sistem Pengelolaan Magang DTI. Template sementara, menunggu desain resmi DTI.', $tengah, 42, 'tengah', '0.55 0.55 0.5');

        $font = fn (string $nama) => "<< /Type /Font /Subtype /Type1 /BaseFont /{$nama} /Encoding /WinAnsiEncoding >>";
        $objek = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$lebar} {$tinggi}] /Contents 4 0 R"
                .' /Resources << /Font << /F1 5 0 R /F2 6 0 R /F3 7 0 R >> >> >>',
            4 => '<< /Length '.strlen($isi)." >>\nstream\n{$isi}endstream",
            5 => $font('Helvetica'),
            6 => $font('Helvetica-Bold'),
            7 => $font('Helvetica-Oblique'),
            8 => '<< /Title ('.$this->pdfString('Sertifikat Magang '.$d['nomor']).') /Producer (Sistem Pengelolaan Magang DTI) >>',
        ];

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

        return $pdf.'trailer'."\n".'<< /Size '.(count($objek) + 1).' /Root 1 0 R /Info 8 0 R >>'."\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** Satu baris teks; ukuran huruf diperkecil otomatis bila lebih lebar dari $maks point. */
    private function teks(string $font, float $ukuran, string $teks, float $x, float $y, string $rata = 'kiri', string $warna = '0.15 0.15 0.12', ?float $maks = null): string
    {
        $mentah = $this->keWinAnsi($teks);
        $lebar = $this->lebarTeks($font, $mentah, $ukuran);
        if ($maks !== null && $lebar > $maks) {
            $ukuran = max(7, $ukuran * $maks / $lebar);
            $lebar = $this->lebarTeks($font, $mentah, $ukuran);
        }
        $x = $rata === 'tengah' ? $x - $lebar / 2 : $x;

        return sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $warna, $font, $ukuran, $x, $y, $this->escape($mentah));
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

    /** Lebar teks (point) memakai metrik standar Helvetica (AFM) untuk karakter 32–126; karakter lain dianggap 556. */
    private function lebarTeks(string $font, string $teks, float $ukuran): float
    {
        static $tabel = [];
        $tabel['F1'] ??= array_map('intval', explode(' ', '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584'));
        $tabel['F2'] ??= array_map('intval', explode(' ', '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584'));
        $metrik = $tabel[$font === 'F2' ? 'F2' : 'F1'];

        $total = 0;
        foreach (str_split($teks) as $c) {
            $kode = ord($c);
            $total += ($kode >= 32 && $kode <= 126) ? $metrik[$kode - 32] : 556;
        }

        return $total * $ukuran / 1000;
    }
}
