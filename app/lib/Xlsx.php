<?php
/**
 * Minimal streaming .xlsx reader.
 * Uses only PHP's built-in ZipArchive and XMLReader, so it works on shared
 * hosting without Composer and without loading the whole workbook in memory.
 *
 * Reads the value Excel last calculated for each cell (never the formula),
 * and remembers whether the cell held a formula.
 */
declare(strict_types=1);

class XlsxReader
{
    private ZipArchive $zip;
    private string $path;
    private array $sheets = [];      // sheet name => zip entry path
    private ?array $strings = null;  // shared strings
    private array $tmpFiles = [];

    public function __construct(string $path)
    {
        if (!class_exists('ZipArchive')) throw new RuntimeException('The PHP "zip" extension is not enabled on this server.');
        if (!class_exists('XMLReader')) throw new RuntimeException('The PHP "xmlreader" extension is not enabled on this server.');
        $this->path = $path;
        $this->zip = new ZipArchive();
        if ($this->zip->open($path) !== true) throw new RuntimeException('This file could not be opened as an Excel workbook (.xlsx).');
        $this->loadWorkbook();
    }

    public function __destruct()
    {
        foreach ($this->tmpFiles as $f) @unlink($f);
        @$this->zip->close();
    }

    public function sheetNames(): array { return array_keys($this->sheets); }
    public function hasSheet(string $name): bool { return isset($this->sheets[$name]); }

    private function entry(string $name): ?string
    {
        $s = $this->zip->getFromName($name);
        return $s === false ? null : $s;
    }

    private function loadWorkbook(): void
    {
        $wb = $this->entry('xl/workbook.xml');
        $rels = $this->entry('xl/_rels/workbook.xml.rels');
        if ($wb === null || $rels === null) throw new RuntimeException('The workbook structure is not valid (.xlsx files only; .xls and .xlsb are not supported).');
        $relMap = [];
        $rx = new XMLReader();
        $rx->XML($rels);
        while ($rx->read()) {
            if ($rx->nodeType === XMLReader::ELEMENT && $rx->localName === 'Relationship') {
                $t = $rx->getAttribute('Target');
                $t = ltrim(str_replace('\\', '/', $t), '/');
                if (strpos($t, 'xl/') !== 0) $t = 'xl/' . $t;
                $relMap[$rx->getAttribute('Id')] = $t;
            }
        }
        $rx->close();
        $x = new XMLReader();
        $x->XML($wb);
        while ($x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'sheet') {
                $rid = $x->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships') ?? $x->getAttribute('r:id');
                if ($rid && isset($relMap[$rid])) $this->sheets[$x->getAttribute('name')] = $relMap[$rid];
            }
        }
        $x->close();
    }

    private function loadStrings(): void
    {
        if ($this->strings !== null) return;
        $this->strings = [];
        $file = $this->extract('xl/sharedStrings.xml');
        if ($file === null) return;
        $x = new XMLReader();
        $x->open($file);
        $cur = null;
        while ($x->read()) {
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'si') { $cur = ''; }
            elseif ($x->nodeType === XMLReader::ELEMENT && $x->localName === 't' && $cur !== null) { $cur .= $x->readString(); }
            elseif ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'rPh') { $x->next(); } // skip phonetic runs
            elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'si') { $this->strings[] = $cur; $cur = null; }
        }
        $x->close();
    }

    /** Copy a zip entry to a temp file so XMLReader can stream it. */
    private function extract(string $entry): ?string
    {
        $in = $this->zip->getStream($entry);
        if (!$in) return null;
        $tmpDir = defined('STORAGE_DIR') && is_writable(STORAGE_DIR . '/tmp') ? STORAGE_DIR . '/tmp' : sys_get_temp_dir();
        $tmp = tempnam($tmpDir, 'xlsx');
        $out = fopen($tmp, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($in); fclose($out);
        $this->tmpFiles[] = $tmp;
        return $tmp;
    }

    public static function colIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) $n = $n * 26 + (ord($ch) - 64);
        return $n;
    }
    public static function colLetter(int $n): string
    {
        $s = '';
        while ($n > 0) { $m = ($n - 1) % 26; $s = chr(65 + $m) . $s; $n = intdiv($n - 1, 26); }
        return $s;
    }

    /**
     * Stream a sheet row by row.
     * $onRow(int $rowNum, array $cells) — cells: [colIndex => ['v'=>value,'f'=>?formulaText,'t'=>type]]
     * Return false from $onRow to stop early.
     * $wantCols: optional set [colIndex => true]; other columns are skipped cheaply.
     */
    public function eachRow(string $sheet, callable $onRow, ?array $wantCols = null, int $fromRow = 1): void
    {
        if (!isset($this->sheets[$sheet])) throw new RuntimeException("Sheet \"$sheet\" was not found in the workbook.");
        $this->loadStrings();
        $file = $this->extract($this->sheets[$sheet]);
        if ($file === null) throw new RuntimeException("Sheet \"$sheet\" could not be read.");
        $x = new XMLReader();
        $x->open($file, null, LIBXML_NONET | LIBXML_COMPACT);
        $rowNum = 0; $cells = [];
        $advance = true;
        while (true) {
            if ($advance && !$x->read()) break;
            $advance = true;
            if ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'row') {
                $ra = $x->getAttribute('r');
                $rowNum = ($ra !== null && $ra !== '') ? (int)$ra : $rowNum + 1;   // some exports (e.g. OMS) write rows without numbers
                $cells = []; $lastCol = 0;
                if ($x->isEmptyElement) {
                    if ($rowNum >= $fromRow && $onRow($rowNum, []) === false) break;
                    continue;
                }
                if ($rowNum < $fromRow) { if (!$x->next()) break; $advance = false; continue; }
            } elseif ($x->nodeType === XMLReader::ELEMENT && $x->localName === 'c') {
                $ref = (string)$x->getAttribute('r');
                if ($ref !== '' && preg_match('/^([A-Z]+)/', $ref, $m)) $col = self::colIndex($m[1]);
                else $col = ($lastCol ?? 0) + 1;                                   // ... and cells without a reference: take them in order
                $lastCol = $col;
                if ($x->isEmptyElement) continue;
                if ($wantCols !== null && !isset($wantCols[$col])) { if (!$x->next()) break; $advance = false; continue; }
                $type = $x->getAttribute('t') ?: 'n';
                $node = $x->expand();
                $v = null; $f = null; $isText = null;
                foreach ($node->childNodes as $ch) {
                    $nn = $ch->localName ?: $ch->nodeName;                         // works with a namespace prefix too (x:v, x:is)
                    if ($nn === 'v') $v = $ch->textContent;
                    elseif ($nn === 'f') $f = $ch->textContent === '' ? '(shared)' : $ch->textContent;
                    elseif ($nn === 'is') $isText = $ch->textContent;
                }
                $val = null;
                if ($type === 's' && $v !== null && $v !== '') $val = $this->strings[(int)$v] ?? '';
                elseif ($type === 'inlineStr') $val = $isText ?? '';
                elseif ($type === 'str') $val = $v;
                elseif ($type === 'b') $val = ($v === '1') ? 'TRUE' : 'FALSE';
                elseif ($type === 'e') $val = ['error' => $v];
                elseif ($v !== null && $v !== '') $val = is_numeric($v) ? (float)$v : $v;
                if ($val !== null || $f !== null) $cells[$col] = ['v' => $val, 'f' => $f, 't' => $type];
                if (!$x->next()) break;
                $advance = false;
            } elseif ($x->nodeType === XMLReader::END_ELEMENT && $x->localName === 'row') {
                if ($onRow($rowNum, $cells) === false) break;
            }
        }
        $x->close();
    }

    /** Excel serial date -> Y-m-d */
    public static function serialToDate(float $serial): string
    {
        $base = new DateTimeImmutable('1899-12-30');
        return $base->add(new DateInterval('P' . (int)floor($serial) . 'D'))->format('Y-m-d');
    }
}
