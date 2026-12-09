<?php
// includes/xlsx.php — penulis berkas Excel (.xlsx) sederhana, tanpa library tambahan.
// Berkas .xlsx pada dasarnya zip berisi beberapa berkas XML. Kelas ini membuat isi minimal yang dibutuhkan
// agar Excel, LibreOffice, dan Google Sheets bisa membukanya. Butuh ekstensi PHP "zip" (ZipArchive).
//
// Contoh:
//   $x = new SimpleXlsx();
//   $x->addSheet('Peserta', [
//       ['Nama', 'NIM', 'Hadir'],              // baris judul
//       ['Budi', '2025001', 3],
//       ['Siti', '2025002', ['v' => 0.75, 's' => 'percent']],   // sel dengan gaya
//   ], ['header_row' => 1, 'widths' => [30, 14, 10]]);
//   $x->download('peserta.xlsx');
//
// Nilai sel: teks (string), angka (int/float), true/false, atau null (kosong).
// Teks selalu disimpan sebagai teks, jadi NIM berawalan nol tidak berubah dan isi seperti "=1+1" tidak dijalankan.

final class SimpleXlsx
{
    /** Nama gaya => nomor di styles.xml */
    private const STYLES = ['normal' => 0, 'header' => 1, 'bold' => 2, 'title' => 3, 'percent' => 4];

    private array $sheets = [];

    /**
     * Tambah satu lembar.
     * Opsi:
     *   header_row  nomor baris judul (mulai 1). Baris itu diberi gaya judul, dibekukan, dan diberi filter.
     *   widths      daftar lebar kolom (satuan karakter), urut dari kolom A
     */
    public function addSheet(string $name, array $rows, array $options = []): void
    {
        $this->sheets[] = ['name' => $this->uniqueName($name), 'rows' => array_values($rows), 'options' => $options];
    }

    /** Kirim ke browser sebagai unduhan, lalu hentikan skrip. */
    public function download(string $filename): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            $this->save($tmp);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
            header('Content-Length: ' . filesize($tmp));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($tmp);
        } finally {
            @unlink($tmp);
        }
        exit;
    }

    /** Simpan ke jalur berkas. */
    public function save(string $path): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Ekstensi PHP "zip" belum aktif.');
        }
        if (!$this->sheets) {
            throw new RuntimeException('Belum ada lembar.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas sementara tidak bisa dibuat.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        foreach ($this->sheets as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $this->sheetXml($sheet, $i === 0));
        }
        $zip->close();
    }

    // ---------- Bagian-bagian berkas ----------

    private function contentTypes(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        foreach ($this->sheets as $i => $_) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" '
                . 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return $xml . '</Types>';
    }

    private function workbookXml(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        foreach ($this->sheets as $i => $sheet) {
            $xml .= '<sheet name="' . $this->esc($sheet['name']) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        }
        return $xml . '</sheets></workbook>';
    }

    private function workbookRels(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($this->sheets as $i => $_) {
            $xml .= '<Relationship Id="rId' . ($i + 1) . '" '
                . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
                . 'Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
        }
        $xml .= '<Relationship Id="rId' . (count($this->sheets) + 1) . '" '
            . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return $xml . '</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="4">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF022060"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1">'
            . '<alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="9" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function sheetXml(array $sheet, bool $selected): string
    {
        $options   = $sheet['options'];
        $headerRow = isset($options['header_row']) ? (int) $options['header_row'] : 0;

        $rowsXml = '';
        $maxCol  = 0;
        foreach ($sheet['rows'] as $index => $row) {
            $r     = $index + 1;
            $cells = '';
            $c     = 0;
            foreach (array_values((array) $row) as $cell) {
                $c++;
                $value = $cell;
                $style = null;
                if (is_array($cell)) {
                    $value = $cell['v'] ?? null;
                    $style = $cell['s'] ?? null;
                }
                if ($style === null && $r === $headerRow) {
                    $style = 'header';
                }
                $cells .= $this->cellXml($c, $r, $value, $style);
            }
            $maxCol  = max($maxCol, $c);
            $rowsXml .= '<row r="' . $r . '">' . $cells . '</row>';
        }

        $lastRow = max(1, count($sheet['rows']));
        $lastCol = $this->colName(max(1, $maxCol));

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="A1:' . $lastCol . $lastRow . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"' . ($selected ? ' tabSelected="1"' : '') . '>';
        if ($headerRow > 0) {
            $xml .= '<pane ySplit="' . $headerRow . '" topLeftCell="A' . ($headerRow + 1) . '" activePane="bottomLeft" state="frozen"/>'
                . '<selection pane="bottomLeft"/>';
        }
        $xml .= '</sheetView></sheetViews>';

        if (!empty($options['widths'])) {
            $xml .= '<cols>';
            foreach (array_values($options['widths']) as $i => $width) {
                $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) $width . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>' . $rowsXml . '</sheetData>';
        if ($headerRow > 0 && $lastRow >= $headerRow) {
            $xml .= '<autoFilter ref="A' . $headerRow . ':' . $lastCol . $lastRow . '"/>';
        }
        return $xml . '</worksheet>';
    }

    private function cellXml(int $col, int $row, $value, ?string $style): string
    {
        $ref = $this->colName($col) . $row;
        $s   = ($style !== null && isset(self::STYLES[$style]) && self::STYLES[$style] > 0)
            ? ' s="' . self::STYLES[$style] . '"' : '';

        if ($value === null || $value === '') {
            return $s === '' ? '' : '<c r="' . $ref . '"' . $s . '/>';
        }
        if (is_bool($value)) {
            return '<c r="' . $ref . '"' . $s . ' t="b"><v>' . ($value ? 1 : 0) . '</v></c>';
        }
        if (is_int($value)) {
            return '<c r="' . $ref . '"' . $s . '><v>' . $value . '</v></c>';
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                return '';
            }
            // Titik desimal selalu "." tanpa memandang pengaturan bahasa server.
            $text = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
            return '<c r="' . $ref . '"' . $s . '><v>' . ($text === '' || $text === '-' ? '0' : $text) . '</v></c>';
        }

        $text = $this->cleanText((string) $value);
        return '<c r="' . $ref . '"' . $s . ' t="inlineStr"><is><t xml:space="preserve">' . $this->esc($text) . '</t></is></c>';
    }

    // ---------- Bantu ----------

    /** Hapus karakter yang tidak boleh ada di XML dan potong sesuai batas sel Excel (32767 karakter). */
    private function cleanText(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? '';
        return mb_substr($text, 0, 32767);
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** 1 -> A, 26 -> Z, 27 -> AA */
    private function colName(int $n): string
    {
        $name = '';
        while ($n > 0) {
            $n--;
            $name = chr(65 + $n % 26) . $name;
            $n = intdiv($n, 26);
        }
        return $name;
    }

    /** Nama lembar: maksimal 31 karakter, tanpa []:*?/\, dan tidak kembar. */
    private function uniqueName(string $name): string
    {
        $name = trim(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $name));
        $name = mb_substr($name === '' ? 'Lembar' : $name, 0, 31);
        $base = $name;
        $n    = 2;
        $taken = array_map(fn($s) => mb_strtolower($s['name']), $this->sheets);
        while (in_array(mb_strtolower($name), $taken, true)) {
            $suffix = ' (' . $n++ . ')';
            $name   = mb_substr($base, 0, 31 - mb_strlen($suffix)) . $suffix;
        }
        return $name;
    }
}
