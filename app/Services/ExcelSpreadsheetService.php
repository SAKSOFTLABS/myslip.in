<?php
namespace App\Services;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Zero-Dependency Excel (.xlsx, .xls, .csv) Reader & .xlsx Template Generator
 * Works identically in Cloud and Offline (zero-internet) deployments using built-in PHP ZipArchive & SimpleXML.
 */
class ExcelSpreadsheetService
{
    /**
     * Parse an uploaded .xlsx, .xls (BIFF8 / SpreadsheetML XML / HTML-xls), or .csv file.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>, format: string, total_rows: int}
     */
    public static function parseFile(string $filePath, string $originalName = ''): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('Uploaded spreadsheet file could not be read.');
        }

        $ext = strtolower(pathinfo($originalName ?: $filePath, PATHINFO_EXTENSION));
        $head = (string)file_get_contents($filePath, false, null, 0, 512);

        // Detect by magic bytes + extension
        if (str_starts_with($head, "PK\x03\x04") || $ext === 'xlsx') {
            $rawRows = self::readXlsx($filePath);
            $format = 'xlsx';
        } elseif (str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            $rawRows = self::readBinaryXls($filePath);
            $format = 'xls';
        } elseif ($ext === 'xls' && (stripos($head, '<?xml') !== false || stripos($head, '<Workbook') !== false)) {
            $rawRows = self::readSpreadsheetMlXml($filePath);
            $format = 'xls';
        } elseif ($ext === 'xls' && (stripos($head, '<html') !== false || stripos($head, '<table') !== false)) {
            $rawRows = self::readHtmlTable($filePath);
            $format = 'xls';
        } elseif ($ext === 'csv') {
            $rawRows = self::readCsv($filePath);
            $format = 'csv';
        } else {
            throw new RuntimeException('Unsupported spreadsheet format. Please upload a valid Excel (.xlsx or .xls) file.');
        }

        // Trim completely blank leading/trailing rows
        $cleanRows = [];
        foreach ($rawRows as $r) {
            $hasVal = false;
            foreach ($r as $v) {
                if (trim((string)$v) !== '') {
                    $hasVal = true;
                    break;
                }
            }
            if ($hasVal) {
                $cleanRows[] = $r;
            }
        }

        if (count($cleanRows) < 1) {
            throw new RuntimeException('The uploaded Excel file appears to be empty.');
        }

        $headerRow = array_shift($cleanRows);
        // Determine max column count across headers and data rows
        $colCount = count($headerRow);
        foreach ($cleanRows as $r) {
            if (count($r) > $colCount) {
                $colCount = count($r);
            }
        }

        // Normalize headers (ensure every column has a readable label)
        $headers = [];
        for ($i = 0; $i < $colCount; $i++) {
            $h = trim((string)($headerRow[$i] ?? ''));
            $headers[$i] = $h !== '' ? $h : ('Column ' . self::colIndexToLetter($i));
        }

        // Pad every data row to `$colCount`
        $normalizedRows = [];
        foreach ($cleanRows as $r) {
            $rowOut = [];
            for ($i = 0; $i < $colCount; $i++) {
                $rowOut[$i] = trim((string)($r[$i] ?? ''));
            }
            $normalizedRows[] = $rowOut;
        }

        return [
            'headers' => $headers,
            'rows' => $normalizedRows,
            'format' => $format,
            'total_rows' => count($normalizedRows),
        ];
    }

    /* =========================================================================
     * 1. NATIVE .XLSX GENERATOR (REAL MICROSOFT EXCEL OPENXML WORKBOOK)
     * ========================================================================= */

    public static function generateXlsxBinary(array $headers, array $sampleRows = [], string $sheetName = 'Import Items'): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP ZipArchive extension is required to generate .xlsx files.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'myslip_xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Unable to allocate temporary file for Excel template.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Unable to create Excel (.xlsx) archive.');
        }

        $safeSheet = preg_replace('/[\\\\\/\?\*\[\]:]/', '', substr($sheetName, 0, 31)) ?: 'Sheet1';
        $xmlEsc = static fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        // Build worksheet rows
        $allRows = array_merge([$headers], $sampleRows);
        $colWidths = [];
        foreach ($headers as $ci => $h) {
            $colWidths[$ci] = max(14, min(36, strlen((string)$h) + 6));
        }
        foreach ($sampleRows as $sr) {
            foreach ($sr as $ci => $val) {
                $colWidths[$ci] = max($colWidths[$ci] ?? 14, min(38, strlen((string)$val) + 4));
            }
        }

        $colsXml = '<cols>';
        foreach ($colWidths as $ci => $w) {
            $idx = $ci + 1;
            $colsXml .= "<col min=\"{$idx}\" max=\"{$idx}\" width=\"{$w}\" customWidth=\"1\"/>";
        }
        $colsXml .= '</cols>';

        $sheetDataXml = '<sheetData>';
        foreach ($allRows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $isHeader = ($rIdx === 0);
            $styleAttr = $isHeader ? ' s="1"' : '';
            $htAttr = $isHeader ? ' ht="22" customHeight="1"' : '';
            $sheetDataXml .= "<row r=\"{$rowNum}\"{$htAttr}>";
            foreach ($row as $cIdx => $val) {
                $ref = self::colIndexToLetter((int)$cIdx) . $rowNum;
                if (!$isHeader && is_numeric($val) && !preg_match('/^0\d+/', (string)$val) && strlen((string)$val) < 12) {
                    $sheetDataXml .= "<c r=\"{$ref}\"><v>" . $xmlEsc((string)$val) . "</v></c>";
                } else {
                    $sheetDataXml .= "<c r=\"{$ref}\" t=\"inlineStr\"{$styleAttr}><is><t>" . $xmlEsc((string)$val) . "</t></is></c>";
                }
            }
            $sheetDataXml .= '</row>';
        }
        $sheetDataXml .= '</sheetData>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . $colsXml
            . $sheetDataXml
            . '</worksheet>';

        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $xmlEsc($safeSheet) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';

        $wbRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';

        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $relsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binary = (string)file_get_contents($tmpFile);
        @unlink($tmpFile);
        return $binary;
    }

    /* =========================================================================
     * 2. NATIVE .XLSX READER (OpenXML)
     * ========================================================================= */

    private static function readXlsx(string $filePath): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP ZipArchive extension is required to read .xlsx files.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Failed to open .xlsx file. Please verify the file is a valid Excel workbook.');
        }

        try {
            // Load Shared Strings table if present
            $sharedStrings = [];
            $ssXmlStr = $zip->getFromName('xl/sharedStrings.xml');
            if (is_string($ssXmlStr) && $ssXmlStr !== '') {
                $prevErr = libxml_use_internal_errors(true);
                $ssXml = simplexml_load_string($ssXmlStr);
                libxml_clear_errors();
                libxml_use_internal_errors($prevErr);
                if ($ssXml instanceof SimpleXMLElement) {
                    foreach ($ssXml->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string)$si->t;
                        } else {
                            $buf = '';
                            foreach ($si->r as $run) {
                                $buf .= (string)$run->t;
                            }
                            $sharedStrings[] = $buf;
                        }
                    }
                }
            }

            // Locate first worksheet (handles workbook.xml target mapping cleanly)
            $sheetPath = 'xl/worksheets/sheet1.xml';
            $wbStr = $zip->getFromName('xl/workbook.xml');
            $wbRelsStr = $zip->getFromName('xl/_rels/workbook.xml.rels');
            if (is_string($wbStr) && is_string($wbRelsStr)) {
                $prevErr = libxml_use_internal_errors(true);
                $wbXml = simplexml_load_string($wbStr);
                $relsXml = simplexml_load_string($wbRelsStr);
                libxml_clear_errors();
                libxml_use_internal_errors($prevErr);

                if ($wbXml instanceof SimpleXMLElement && $relsXml instanceof SimpleXMLElement) {
                    $relMap = [];
                    foreach ($relsXml->Relationship as $rel) {
                        $relMap[(string)$rel['Id']] = (string)$rel['Target'];
                    }
                    $sheets = $wbXml->sheets->sheet ?? [];
                    if (count($sheets) > 0) {
                        $attrs = $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                        $rId = (string)($attrs['id'] ?? '');
                        if ($rId !== '' && isset($relMap[$rId])) {
                            $target = ltrim($relMap[$rId], '/');
                            $sheetPath = str_starts_with($target, 'xl/') ? $target : ('xl/' . $target);
                        }
                    }
                }
            }

            $sheetXmlStr = $zip->getFromName($sheetPath);
            if (!is_string($sheetXmlStr) || $sheetXmlStr === '') {
                $sheetXmlStr = $zip->getFromName('xl/worksheets/sheet1.xml');
            }
            if (!is_string($sheetXmlStr) || $sheetXmlStr === '') {
                throw new RuntimeException('Could not locate worksheet data inside the .xlsx file.');
            }

            $prevErr = libxml_use_internal_errors(true);
            $sheetXml = simplexml_load_string($sheetXmlStr);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErr);

            if (!$sheetXml instanceof SimpleXMLElement || !isset($sheetXml->sheetData)) {
                throw new RuntimeException('Worksheet XML inside .xlsx file is malformed.');
            }

            $rows = [];
            foreach ($sheetXml->sheetData->row as $rowNode) {
                $rowArr = [];
                $colCursor = 0;
                foreach ($rowNode->c as $cell) {
                    $ref = (string)$cell['r'];
                    if (preg_match('/^([A-Z]+)\d+$/i', $ref, $cm)) {
                        $colIdx = self::colLetterToIndex($cm[1]);
                    } else {
                        $colIdx = $colCursor;
                    }
                    $colCursor = $colIdx + 1;

                    $type = (string)$cell['t'];
                    $val = '';
                    if ($type === 's') {
                        $idx = (int)$cell->v;
                        $val = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($cell->is->t)) {
                            $val = (string)$cell->is->t;
                        } else {
                            foreach ($cell->is->r as $run) {
                                $val .= (string)$run->t;
                            }
                        }
                    } elseif ($type === 'b') {
                        $val = ((string)$cell->v === '1') ? 'TRUE' : 'FALSE';
                    } else {
                        $val = isset($cell->v) ? (string)$cell->v : '';
                    }

                    $rowArr[$colIdx] = $val;
                }
                if (!empty($rowArr)) {
                    $maxIdx = max(array_keys($rowArr));
                    $dense = [];
                    for ($i = 0; $i <= $maxIdx; $i++) {
                        $dense[$i] = $rowArr[$i] ?? '';
                    }
                    $rows[] = $dense;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /* =========================================================================
     * 3. NATIVE .XLS READER (Binary BIFF8 OLE2 + SpreadsheetML XML + HTML-XLS)
     * ========================================================================= */

    private static function readBinaryXls(string $filePath): array
    {
        $data = (string)file_get_contents($filePath);
        $stream = self::extractOleWorkbookStream($data);
        if ($stream === null || $stream === '') {
            throw new RuntimeException('Unable to read Workbook stream from binary .xls file. Please re-save as .xlsx if encrypted or password-protected.');
        }

        $len = strlen($stream);
        $pos = 0;
        $sst = [];
        $inFirstSheet = false;
        $sheetCount = 0;
        $grid = [];

        while ($pos + 4 <= $len) {
            $recType = unpack('v', substr($stream, $pos, 2))[1];
            $recLen = unpack('v', substr($stream, $pos + 2, 2))[1];
            $pos += 4;
            if ($pos + $recLen > $len) {
                break;
            }
            $recData = substr($stream, $pos, $recLen);
            $pos += $recLen;

            // BOF (0x0809): detect Workbook Globals (0x0005) vs Worksheet (0x0010)
            if ($recType === 0x0809 && $recLen >= 4) {
                $subType = unpack('v', substr($recData, 2, 2))[1];
                if ($subType === 0x0010) {
                    $sheetCount++;
                    $inFirstSheet = ($sheetCount === 1);
                }
            } elseif ($recType === 0x000A) { // EOF
                if ($inFirstSheet) {
                    break;
                }
            } elseif ($recType === 0x00FC) { // SST (Shared String Table, with CONTINUE 0x003C)
                $chunks = [$recData];
                while ($pos + 4 <= $len) {
                    $nextType = unpack('v', substr($stream, $pos, 2))[1];
                    if ($nextType !== 0x003C) {
                        break;
                    }
                    $nextLen = unpack('v', substr($stream, $pos + 2, 2))[1];
                    $pos += 4;
                    $chunks[] = substr($stream, $pos, $nextLen);
                    $pos += $nextLen;
                }
                $sst = self::parseBiff8Sst($chunks);
            } elseif ($inFirstSheet) {
                if ($recType === 0x00FD && $recLen >= 10) { // LABELSST
                    $r = unpack('v', substr($recData, 0, 2))[1];
                    $c = unpack('v', substr($recData, 2, 2))[1];
                    $idx = unpack('V', substr($recData, 6, 4))[1];
                    $grid[$r][$c] = $sst[$idx] ?? '';
                } elseif ($recType === 0x0204 && $recLen >= 8) { // LABEL
                    $r = unpack('v', substr($recData, 0, 2))[1];
                    $c = unpack('v', substr($recData, 2, 2))[1];
                    $sLen = unpack('v', substr($recData, 6, 2))[1];
                    $flags = $recLen > 8 ? ord($recData[8]) : 0;
                    $isUtf16 = ($flags & 0x01) !== 0;
                    $raw = substr($recData, 9, $isUtf16 ? ($sLen * 2) : $sLen);
                    $grid[$r][$c] = $isUtf16 ? mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE') : $raw;
                } elseif ($recType === 0x0203 && $recLen >= 14) { // NUMBER (IEEE 754 double)
                    $r = unpack('v', substr($recData, 0, 2))[1];
                    $c = unpack('v', substr($recData, 2, 2))[1];
                    $num = unpack('d', substr($recData, 6, 8))[1];
                    $grid[$r][$c] = self::formatNumericCell($num);
                } elseif ($recType === 0x027E && $recLen >= 10) { // RK
                    $r = unpack('v', substr($recData, 0, 2))[1];
                    $c = unpack('v', substr($recData, 2, 2))[1];
                    $rk = unpack('V', substr($recData, 6, 4))[1];
                    $grid[$r][$c] = self::formatNumericCell(self::decodeRkNumber($rk));
                } elseif ($recType === 0x00BD && $recLen >= 10) { // MULRK
                    $r = unpack('v', substr($recData, 0, 2))[1];
                    $firstCol = unpack('v', substr($recData, 2, 2))[1];
                    $lastCol = unpack('v', substr($recData, $recLen - 2, 2))[1];
                    $offset = 4;
                    for ($c = $firstCol; $c <= $lastCol && ($offset + 6) <= ($recLen - 2); $c++) {
                        $rk = unpack('V', substr($recData, $offset + 2, 4))[1];
                        $grid[$r][$c] = self::formatNumericCell(self::decodeRkNumber($rk));
                        $offset += 6;
                    }
                } elseif ($recType === 0x0006 && $recLen >= 14) { // FORMULA cached numeric result
                    $r = unpack('v', substr($recData, 0, 2))[1];
                    $c = unpack('v', substr($recData, 2, 2))[1];
                    $b6 = ord($recData[12]);
                    $b7 = ord($recData[13]);
                    if (!($b6 === 0xFF && $b7 === 0xFF)) {
                        $num = unpack('d', substr($recData, 6, 8))[1];
                        $grid[$r][$c] = self::formatNumericCell($num);
                    }
                }
            }
        }

        if (empty($grid)) {
            throw new RuntimeException('No readable cells found in binary .xls workbook. Please re-save as .xlsx and try again.');
        }

        ksort($grid);
        $rows = [];
        foreach ($grid as $rCells) {
            $maxC = max(array_keys($rCells));
            $dense = [];
            for ($c = 0; $c <= $maxC; $c++) {
                $dense[$c] = (string)($rCells[$c] ?? '');
            }
            $rows[] = $dense;
        }
        return $rows;
    }

    private static function extractOleWorkbookStream(string $data): ?string
    {
        $len = strlen($data);
        if ($len < 512) return null;

        $sectorShift = unpack('v', substr($data, 30, 2))[1];
        $sectorSize = 1 << $sectorShift;
        if ($sectorSize < 64 || $sectorSize > 4096) return null;

        $miniSectorShift = unpack('v', substr($data, 32, 2))[1];
        $miniSectorSize = 1 << $miniSectorShift;
        $firstDirSector = unpack('V', substr($data, 48, 4))[1];
        $miniCutoff = unpack('V', substr($data, 56, 4))[1];
        $firstMiniFatSector = unpack('V', substr($data, 60, 4))[1];
        $firstDifatSector = unpack('V', substr($data, 68, 4))[1];
        $numDifatSectors = unpack('V', substr($data, 72, 4))[1];

        // Build DIFAT list of FAT sectors
        $fatSectors = [];
        for ($i = 0; $i < 109; $i++) {
            $s = unpack('V', substr($data, 76 + $i * 4, 4))[1];
            if ($s < 0xFFFFFFFC) $fatSectors[] = $s;
        }
        $difatSec = $firstDifatSector;
        $entriesPerSec = (int)($sectorSize / 4);
        for ($d = 0; $d < $numDifatSectors && $difatSec < 0xFFFFFFFC; $d++) {
            $off = ($difatSec + 1) * $sectorSize;
            if ($off + $sectorSize > $len) break;
            for ($i = 0; $i < $entriesPerSec - 1; $i++) {
                $s = unpack('V', substr($data, $off + $i * 4, 4))[1];
                if ($s < 0xFFFFFFFC) $fatSectors[] = $s;
            }
            $difatSec = unpack('V', substr($data, $off + ($entriesPerSec - 1) * 4, 4))[1];
        }

        // Load FAT
        $fat = [];
        foreach ($fatSectors as $fs) {
            $off = ($fs + 1) * $sectorSize;
            if ($off + $sectorSize > $len) continue;
            $vals = unpack('V*', substr($data, $off, $sectorSize));
            foreach ($vals as $v) {
                $fat[] = $v;
            }
        }

        $readChain = static function (int $startSec) use ($data, $fat, $sectorSize, $len): string {
            $buf = '';
            $sec = $startSec;
            $guard = 0;
            while ($sec < 0xFFFFFFFC && $guard++ < 100000) {
                $off = ($sec + 1) * $sectorSize;
                if ($off + $sectorSize > $len) break;
                $buf .= substr($data, $off, $sectorSize);
                $sec = $fat[$sec] ?? 0xFFFFFFFE;
            }
            return $buf;
        };

        // Read Directory Entries
        $dirBytes = $readChain($firstDirSector);
        $dirCount = intdiv(strlen($dirBytes), 128);
        $rootStart = null;
        $rootSize = 0;
        $wbStart = null;
        $wbSize = 0;

        for ($i = 0; $i < $dirCount; $i++) {
            $entry = substr($dirBytes, $i * 128, 128);
            $nameLen = unpack('v', substr($entry, 64, 2))[1];
            if ($nameLen < 2 || $nameLen > 64) continue;
            $nameUtf16 = substr($entry, 0, $nameLen - 2);
            $name = strtolower(mb_convert_encoding($nameUtf16, 'UTF-8', 'UTF-16LE'));
            $entryType = ord($entry[66]);
            $startSec = unpack('V', substr($entry, 116, 4))[1];
            $streamSize = unpack('V', substr($entry, 120, 4))[1];

            if ($entryType === 5) { // Root Entry
                $rootStart = $startSec;
                $rootSize = $streamSize;
            } elseif ($name === 'workbook' || $name === 'book') {
                $wbStart = $startSec;
                $wbSize = $streamSize;
            }
        }

        if ($wbStart === null || $wbSize <= 0) return null;

        if ($wbSize < $miniCutoff && $rootStart !== null) {
            // Read from Mini-Stream
            $miniStream = substr($readChain($rootStart), 0, $rootSize);
            $miniFatBytes = $readChain($firstMiniFatSector);
            $miniFat = array_values(unpack('V*', $miniFatBytes));
            $buf = '';
            $sec = $wbStart;
            $guard = 0;
            while ($sec < 0xFFFFFFFC && $guard++ < 100000) {
                $buf .= substr($miniStream, $sec * $miniSectorSize, $miniSectorSize);
                $sec = $miniFat[$sec] ?? 0xFFFFFFFE;
            }
            return substr($buf, 0, $wbSize);
        }

        return substr($readChain($wbStart), 0, $wbSize);
    }

    private static function parseBiff8Sst(array $chunks): array
    {
        if (empty($chunks) || strlen($chunks[0]) < 8) return [];
        $uniqueCount = unpack('V', substr($chunks[0], 4, 4))[1];
        $chunkIdx = 0;
        $pos = 8;

        $readBytes = static function (int $n) use ($chunks, &$chunkIdx, &$pos): string {
            $out = '';
            while ($n > 0 && $chunkIdx < count($chunks)) {
                $avail = strlen($chunks[$chunkIdx]) - $pos;
                if ($avail <= 0) {
                    $chunkIdx++;
                    $pos = 0;
                    continue;
                }
                $take = min($n, $avail);
                $out .= substr($chunks[$chunkIdx], $pos, $take);
                $pos += $take;
                $n -= $take;
            }
            return $out;
        };

        $strings = [];
        for ($i = 0; $i < $uniqueCount && $chunkIdx < count($chunks); $i++) {
            $hdr = $readBytes(3);
            if (strlen($hdr) < 3) break;
            $charCount = unpack('v', substr($hdr, 0, 2))[1];
            $flags = ord($hdr[2]);
            $isUtf16 = ($flags & 0x01) !== 0;
            $hasExt = ($flags & 0x04) !== 0;
            $hasRich = ($flags & 0x08) !== 0;

            $richRuns = $hasRich ? unpack('v', $readBytes(2))[1] : 0;
            $extSize = $hasExt ? unpack('V', $readBytes(4))[1] : 0;

            $str = '';
            $rem = $charCount;
            while ($rem > 0 && $chunkIdx < count($chunks)) {
                $avail = strlen($chunks[$chunkIdx]) - $pos;
                if ($avail <= 0) {
                    $chunkIdx++;
                    $pos = 0;
                    if ($chunkIdx >= count($chunks)) break;
                    // CONTINUE record starts with a 1-byte compression flag for split strings!
                    $contFlag = ord($chunks[$chunkIdx][0]);
                    $isUtf16 = ($contFlag & 0x01) !== 0;
                    $pos = 1;
                    $avail = strlen($chunks[$chunkIdx]) - $pos;
                }
                $bytesPerChar = $isUtf16 ? 2 : 1;
                $charsHere = min($rem, intdiv($avail, $bytesPerChar));
                if ($charsHere <= 0) break;
                $raw = substr($chunks[$chunkIdx], $pos, $charsHere * $bytesPerChar);
                $pos += $charsHere * $bytesPerChar;
                $str .= $isUtf16 ? mb_convert_encoding($raw, 'UTF-8', 'UTF-16LE') : mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
                $rem -= $charsHere;
            }

            if ($richRuns > 0) $readBytes($richRuns * 4);
            if ($extSize > 0) $readBytes($extSize);
            $strings[] = $str;
        }
        return $strings;
    }

    private static function decodeRkNumber(int $rk): float
    {
        $isDiv100 = ($rk & 0x01) !== 0;
        $isInt = ($rk & 0x02) !== 0;
        if ($isInt) {
            $signed = $rk >> 2;
            if ($rk & 0x80000000) {
                $signed |= (~0 << 30);
            }
            $val = (float)$signed;
        } else {
            $raw = "\x00\x00\x00\x00" . pack('V', $rk & 0xFFFFFFFC);
            $val = unpack('d', $raw)[1];
        }
        return $isDiv100 ? ($val / 100.0) : $val;
    }

    private static function formatNumericCell(float $num): string
    {
        if (abs($num - round($num)) < 1e-9) {
            return (string)(int)round($num);
        }
        return rtrim(rtrim(sprintf('%.6f', $num), '0'), '.');
    }

    private static function readSpreadsheetMlXml(string $filePath): array
    {
        $prevErr = libxml_use_internal_errors(true);
        $xml = simplexml_load_file($filePath);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);
        if (!$xml instanceof SimpleXMLElement) {
            throw new RuntimeException('Invalid SpreadsheetML XML .xls file.');
        }
        $rows = [];
        $ns = 'urn:schemas-microsoft-com:office:spreadsheet';
        $xml->registerXPathNamespace('ss', $ns);
        $rowNodes = $xml->xpath('//ss:Worksheet[1]//ss:Table/ss:Row') ?: [];
        foreach ($rowNodes as $rNode) {
            $rowArr = [];
            $colIdx = 0;
            foreach ($rNode->children($ns)->Cell as $cell) {
                $attrs = $cell->attributes($ns);
                if (isset($attrs['Index'])) {
                    $colIdx = max(0, (int)$attrs['Index'] - 1);
                }
                $dataNode = $cell->children($ns)->Data;
                $rowArr[$colIdx] = $dataNode ? (string)$dataNode : '';
                $colIdx++;
            }
            if (!empty($rowArr)) {
                $maxC = max(array_keys($rowArr));
                $dense = [];
                for ($i = 0; $i <= $maxC; $i++) $dense[$i] = $rowArr[$i] ?? '';
                $rows[] = $dense;
            }
        }
        return $rows;
    }

    private static function readHtmlTable(string $filePath): array
    {
        $html = (string)file_get_contents($filePath);
        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $rows = [];
        foreach ($dom->getElementsByTagName('tr') as $tr) {
            $r = [];
            foreach ($tr->childNodes as $cell) {
                if ($cell instanceof \DOMElement && in_array(strtolower($cell->tagName), ['th', 'td'], true)) {
                    $r[] = trim($cell->textContent);
                }
            }
            if (!empty($r)) $rows[] = $r;
        }
        return $rows;
    }

    private static function readCsv(string $filePath): array
    {
        $rows = [];
        $fh = fopen($filePath, 'rb');
        if (!$fh) {
            throw new RuntimeException('Unable to open CSV file.');
        }
        $first = true;
        while (($line = fgetcsv($fh)) !== false) {
            if ($first && isset($line[0])) {
                $line[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$line[0]);
                $first = false;
            }
            $rows[] = array_map(static fn($v) => (string)$v, $line);
        }
        fclose($fh);
        return $rows;
    }

    public static function colIndexToLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }

    public static function colLetterToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $idx = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $idx = $idx * 26 + (ord($letters[$i]) - 64);
        }
        return max(0, $idx - 1);
    }
}
