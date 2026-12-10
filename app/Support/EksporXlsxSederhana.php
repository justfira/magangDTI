<?php

namespace App\Support;

use DateTimeInterface;
use RuntimeException;
use ZipArchive;

/**
 * Pembuat berkas .xlsx (Office Open XML) minimal memakai ZipArchive bawaan PHP — tanpa pustaka tambahan.
 * Dipakai ekspor laporan bulanan Monitoring (Modul F).
 *
 * Pemakaian:
 *   (new EksporXlsxSederhana)
 *       ->tambahSheet('Rekap', $baris, lebarKolom: [6, 28], bekuBaris: 1, gabung: ['A1:E1'], tinggiBaris: [1 => 30], garisBantu: false)
 *       ->simpan($path);
 *
 * Sel boleh berupa nilai biasa (string/int/float/null/DateTimeInterface) atau ['v' => nilai, 's' => gaya].
 * Gaya yang tersedia: lihat konstanta GAYA. Teks selalu ditulis sebagai inline string (bukan rumus); teks yang
 * diawali = + - @ diberi quotePrefix agar tetap teks murni walau sel itu disunting di Excel (cegah formula injection).
 */
final class EksporXlsxSederhana
{
    /**
     * Gaya sel: [numFmtId, fontId, fillId, borderId, perataan horizontal, bungkus teks].
     * Font: 0 biasa, 1 tebal, 2 judul hijau, 3 miring abu, 4 tebal putih 14, 5 abu kecil, 6 tebal hijau, 7 angka besar hijau.
     * Fill: 2 hijau muda, 3 hijau tua, 4 krem.  Border: 1 garis tipis, 2 garis bawah hijau.
     * NumFmt: 164 tanggal, 165 tanggal+jam, 166 persen 0.0%.
     */
    private const GAYA = [
        'biasa' => [0, 0, 0, 0, null, false],
        'judul' => [0, 2, 0, 0, null, false],
        'tebal' => [0, 1, 0, 0, null, false],
        'catatan' => [0, 3, 0, 0, null, true],
        'header' => [0, 1, 2, 1, 'center', true],
        'sel' => [0, 0, 0, 1, 'left', false],
        'sel-bungkus' => [0, 0, 0, 1, 'left', true],
        'angka' => [0, 0, 0, 1, 'center', false],
        'tanggal' => [164, 0, 0, 1, 'center', false],
        'persen' => [166, 0, 0, 1, 'center', false],
        'waktu' => [165, 0, 0, 0, 'left', false],
        'persen-polos' => [166, 0, 0, 0, 'left', false],
        // Gaya laporan (sheet Ringkasan)
        'pita' => [0, 4, 3, 0, 'left', false],
        'subjudul' => [0, 5, 0, 0, 'left', false],
        'bagian' => [0, 6, 0, 2, 'left', false],
        'label' => [0, 1, 4, 1, 'left', false],
        'nilai' => [0, 0, 0, 1, 'left', false],
        'nilai-waktu' => [165, 0, 0, 1, 'left', false],
        'angka-besar' => [0, 7, 0, 1, 'center', false],
        'persen-besar' => [166, 7, 0, 1, 'center', false],
        'kotak-catatan' => [0, 3, 4, 1, 'left', true],
    ];

    private array $sheet = [];

    /**
     * @param  array<int, array<int, mixed>>  $baris  baris → sel
     * @param  array<int, float>  $lebarKolom  lebar per kolom (satuan karakter Excel), urut dari kolom A
     * @param  int  $bekuBaris  jumlah baris teratas yang dibekukan (0 = tidak)
     * @param  array<int, string>  $gabung  rentang sel yang digabung, mis. 'A1:E1'
     * @param  array<int, float>  $tinggiBaris  nomor baris (mulai 1) → tinggi dalam point
     * @param  bool  $garisBantu  tampilkan garis bantu (gridlines) Excel
     */
    public function tambahSheet(string $nama, array $baris, array $lebarKolom = [], int $bekuBaris = 0,
        array $gabung = [], array $tinggiBaris = [], bool $garisBantu = true): self
    {
        $nama = mb_substr(trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $nama)), 0, 31) ?: 'Sheet'.(count($this->sheet) + 1);
        $this->sheet[] = [
            'nama' => $nama, 'baris' => $baris, 'lebar' => $lebarKolom, 'beku' => max(0, $bekuBaris),
            'gabung' => array_values(array_filter($gabung, fn ($r) => preg_match('/^[A-Z]+\d+:[A-Z]+\d+$/', $r))),
            'tinggi' => $tinggiBaris, 'garis' => $garisBantu,
        ];

        return $this;
    }

    /** Tulis berkas .xlsx ke $path. Melempar RuntimeException bila ZipArchive tidak tersedia atau gagal menulis. */
    public function simpan(string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip tidak aktif; berkas Excel tidak dapat dibuat.');
        }
        if ($this->sheet === []) {
            throw new RuntimeException('Tidak ada sheet untuk diekspor.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas Excel tidak dapat dibuat.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>'));
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        foreach ($this->sheet as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->sheetXml($sheet));
        }

        if (! $zip->close()) {
            throw new RuntimeException('Berkas Excel gagal ditulis.');
        }
    }

    // ------------------------------------------------------------------ bagian-bagian XML

    private function contentTypesXml(): string
    {
        $sheet = '';
        foreach (array_keys($this->sheet) as $i) {
            $sheet .= '<Override PartName="/xl/worksheets/sheet'.($i + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $this->xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$sheet.'</Types>');
    }

    private function workbookXml(): string
    {
        $sheet = '';
        foreach ($this->sheet as $i => $s) {
            $sheet .= '<sheet name="'.$this->esc($s['nama']).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return $this->xml('<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView/></bookViews><sheets>'.$sheet.'</sheets></workbook>');
    }

    private function workbookRelsXml(): string
    {
        $rel = '';
        foreach (array_keys($this->sheet) as $i) {
            $rel .= '<Relationship Id="rId'.($i + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($i + 1).'.xml"/>';
        }
        $rel .= '<Relationship Id="rId'.(count($this->sheet) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return $this->xml('<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rel.'</Relationships>');
    }

    private function stylesXml(): string
    {
        $tipis = '<color rgb="FFD3D6C0"/>';
        $font = fn (string $isi) => '<font>'.$isi.'<name val="Calibri"/><family val="2"/></font>';
        $fill = fn (string $rgb) => '<fill><patternFill patternType="solid"><fgColor rgb="'.$rgb.'"/><bgColor indexed="64"/></patternFill></fill>';

        // Setiap gaya punya dua xf: biasa (indeks genap) dan versi quotePrefix (indeks ganjil) untuk teks berawalan = + - @.
        $cellXfs = '';
        foreach (self::GAYA as [$fmt, $fontId, $fillId, $borderId, $horizontal, $bungkus]) {
            // Teks rata kiri diberi jarak dalam (indent) agar tidak menempel ke garis sel.
            $align = '<alignment vertical="center"'.($horizontal ? ' horizontal="'.$horizontal.'"' : '')
                .($horizontal === 'left' ? ' indent="1"' : '').($bungkus ? ' wrapText="1"' : '').'/>';
            foreach (['', ' quotePrefix="1"'] as $tambahan) {
                $cellXfs .= '<xf numFmtId="'.$fmt.'" fontId="'.$fontId.'" fillId="'.$fillId.'" borderId="'.$borderId.'" xfId="0"'
                    .($fmt ? ' applyNumberFormat="1"' : '').($fontId ? ' applyFont="1"' : '').($fillId ? ' applyFill="1"' : '')
                    .($borderId ? ' applyBorder="1"' : '').' applyAlignment="1"'.$tambahan.'>'.$align.'</xf>';
            }
        }

        return $this->xml('<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="3"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy hh:mm"/>'
            .'<numFmt numFmtId="166" formatCode="0.0%"/></numFmts>'
            .'<fonts count="8">'
            .$font('<sz val="11"/>')
            .$font('<b/><sz val="11"/><color rgb="FF25261B"/>')
            .$font('<b/><sz val="14"/><color rgb="FF0A4D28"/>')
            .$font('<i/><sz val="10"/><color rgb="FF5E5E4C"/>')
            .$font('<b/><sz val="14"/><color rgb="FFFFFFFF"/>')
            .$font('<sz val="10"/><color rgb="FF727260"/>')
            .$font('<b/><sz val="11"/><color rgb="FF0A4D28"/>')
            .$font('<b/><sz val="16"/><color rgb="FF0A4D28"/>')
            .'</fonts>'
            .'<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .$fill('FFE3F4E9').$fill('FF0A4D28').$fill('FFF7F7EF').'</fills>'
            .'<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin">'.$tipis.'</left><right style="thin">'.$tipis.'</right><top style="thin">'.$tipis.'</top><bottom style="thin">'.$tipis.'</bottom><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="medium"><color rgb="FF029A4C"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.(count(self::GAYA) * 2).'">'.$cellXfs.'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>');
    }

    private function sheetXml(array $sheet): string
    {
        $pane = '';
        if ($sheet['beku'] > 0) {
            $sel = 'A'.($sheet['beku'] + 1);
            $pane = '<pane ySplit="'.$sheet['beku'].'" topLeftCell="'.$sel.'" activePane="bottomLeft" state="frozen"/>'
                .'<selection pane="bottomLeft" activeCell="'.$sel.'" sqref="'.$sel.'"/>';
        }

        $kolom = '';
        foreach (array_values($sheet['lebar']) as $i => $lebar) {
            $kolom .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$this->angka((float) $lebar).'" customWidth="1"/>';
        }

        $data = '';
        foreach (array_values($sheet['baris']) as $r => $baris) {
            $sel = '';
            foreach (array_values((array) $baris) as $c => $isi) {
                $sel .= $this->sel($this->namaKolom($c).($r + 1), $isi);
            }
            $tinggi = $sheet['tinggi'][$r + 1] ?? null;
            $data .= '<row r="'.($r + 1).'"'.($tinggi ? ' ht="'.$this->angka((float) $tinggi).'" customHeight="1"' : '').'>'.$sel.'</row>';
        }

        $gabung = '';
        if ($sheet['gabung'] !== []) {
            $gabung = '<mergeCells count="'.count($sheet['gabung']).'">'
                .implode('', array_map(fn ($r) => '<mergeCell ref="'.$r.'"/>', $sheet['gabung'])).'</mergeCells>';
        }

        return $this->xml('<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews><sheetView'.($sheet['garis'] ? '' : ' showGridLines="0"').' workbookViewId="0">'.$pane.'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="18"/>'
            .($kolom !== '' ? '<cols>'.$kolom.'</cols>' : '')
            .'<sheetData>'.$data.'</sheetData>'
            .$gabung
            .'<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            .'</worksheet>');
    }

    /** Satu sel <c>. Tanggal → angka seri Excel; angka → <v>; teks → inline string (tidak pernah rumus). */
    private function sel(string $ref, mixed $isi): string
    {
        $gaya = 'biasa';
        if (is_array($isi)) {
            $gaya = $isi['s'] ?? 'biasa';
            $isi = $isi['v'] ?? null;
        }
        $urutan = array_search($gaya, array_keys(self::GAYA), true);
        $s = $urutan === false ? 0 : $urutan * 2;

        if ($isi === null || $isi === '') {
            return $s ? '<c r="'.$ref.'" s="'.$s.'"/>' : '';
        }
        if ($isi instanceof DateTimeInterface) {
            return '<c r="'.$ref.'" s="'.$s.'"><v>'.$this->angka($this->seriExcel($isi)).'</v></c>';
        }
        if (is_int($isi) || is_float($isi)) {
            return is_finite((float) $isi) ? '<c r="'.$ref.'" s="'.$s.'"><v>'.$this->angka((float) $isi).'</v></c>' : '';
        }
        if (is_bool($isi)) {
            $isi = $isi ? 'Ya' : 'Tidak';
        }

        $teks = (string) $isi;
        if (preg_match('/^[=+\-@\t\r]/', $teks)) {   // cegah formula injection: versi quotePrefix dari gaya yang sama
            $s++;
        }

        return '<c r="'.$ref.'" s="'.$s.'" t="inlineStr"><is><t xml:space="preserve">'.$this->esc($teks).'</t></is></c>';
    }

    /** Nomor seri tanggal Excel (sistem 1900): hari sejak 30-12-1899, waktu lokal sebagai pecahan hari. */
    private function seriExcel(DateTimeInterface $t): float
    {
        return 25569 + ($t->getTimestamp() + $t->getOffset()) / 86400;
    }

    private function namaKolom(int $indeks): string
    {
        $nama = '';
        for ($n = $indeks + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $nama = chr(65 + ($n - 1) % 26).$nama;
        }

        return $nama;
    }

    private function angka(float $nilai): string
    {
        $teks = rtrim(rtrim(sprintf('%.10F', $nilai), '0'), '.');

        return $teks === '' || $teks === '-0' ? '0' : $teks;
    }

    /** Escape XML + buang karakter yang tidak sah di XML 1.0. */
    private function esc(string $teks): string
    {
        $teks = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $teks) ?? '';

        return htmlspecialchars($teks, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function xml(string $isi): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n".$isi;
    }
}
