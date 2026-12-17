<?php
declare(strict_types=1);

/**
 * Pure-PHP 8.1+ Excel (.xlsx) generator with zero external dependencies.
 * Uses ZipArchive when available, and falls back to a built-in RFC 1951/ZIP writer
 * so exports succeed even on shared hosts without ext-zip.
 */
final class TimoXlsxWriter
{
    /**
     * Build a valid .xlsx binary payload from headers and rows.
     *
     * @param array<int, string> $headers
     * @param array<int, array<int, string|int|float>> $rows
     * @param array<int, int|float> $colWidths
     */
    public static function build(
        string $sheetTitle,
        array $headers,
        array $rows,
        bool $rtl = true,
        array $colWidths = []
    ): string {
        $safeTitle = self::sanitizeSheetTitle($sheetTitle);
        $sheetXml = self::buildWorksheetXml($headers, $rows, $rtl, $colWidths);
        $stylesXml = self::buildStylesXml();
        $workbookXml = self::buildWorkbookXml($safeTitle);

        $files = [
            '[Content_Types].xml' => self::contentTypesXml(),
            '_rels/.rels' => self::rootRelsXml(),
            'xl/workbook.xml' => $workbookXml,
            'xl/_rels/workbook.xml.rels' => self::workbookRelsXml(),
            'xl/styles.xml' => $stylesXml,
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ];

        if (class_exists('ZipArchive')) {
            return self::packWithZipArchive($files);
        }

        return self::packPurePhpZip($files);
    }

    /**
     * Stream an .xlsx download directly to the browser.
     *
     * @param array<int, string> $headers
     * @param array<int, array<int, string|int|float>> $rows
     * @param array<int, int|float> $colWidths
     */
    public static function outputDownload(
        string $filename,
        string $sheetTitle,
        array $headers,
        array $rows,
        bool $rtl = true,
        array $colWidths = []
    ): void {
        $binary = self::build($sheetTitle, $headers, $rows, $rtl, $colWidths);

        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) ?? 'export.xlsx';
        if (!str_ends_with(strtolower($safeFilename), '.xlsx')) {
            $safeFilename .= '.xlsx';
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: max-age=0, no-cache, must-revalidate');
        header('Pragma: public');

        echo $binary;
    }

    private static function sanitizeSheetTitle(string $title): string
    {
        $clean = str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', trim($title));
        if ($clean === '') {
            $clean = 'Users';
        }
        return mb_substr($clean, 0, 31, 'UTF-8');
    }

    private static function xmlEscape(string $value): string
    {
        // Strip invalid XML 1.0 control characters while preserving tab, LF, CR.
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function columnLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, string|int|float>> $rows
     * @param array<int, int|float> $colWidths
     */
    private static function buildWorksheetXml(
        array $headers,
        array $rows,
        bool $rtl,
        array $colWidths
    ): string {
        $colCount = max(1, count($headers));
        $lastCol = self::columnLetter($colCount - 1);
        $totalRows = 1 + count($rows);

        $parts = [];
        $parts[] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $parts[] = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $parts[] = '<sheetViews>';
        $parts[] = '<sheetView workbookViewId="0"' . ($rtl ? ' rightToLeft="1"' : '') . '>';
        $parts[] = '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>';
        $parts[] = '</sheetView>';
        $parts[] = '</sheetViews>';
        $parts[] = '<sheetFormatPr defaultRowHeight="20"/>';

        if (!empty($colWidths)) {
            $parts[] = '<cols>';
            for ($i = 0; $i < $colCount; $i++) {
                $width = isset($colWidths[$i]) ? (float)$colWidths[$i] : 18.0;
                $colNum = $i + 1;
                $parts[] = '<col min="' . $colNum . '" max="' . $colNum . '" width="' . $width . '" customWidth="1"/>';
            }
            $parts[] = '</cols>';
        }

        $parts[] = '<sheetData>';

        // Header row (style 1 = bold white on blue header)
        $parts[] = '<row r="1" ht="24" customHeight="1">';
        foreach (array_values($headers) as $cIdx => $hVal) {
            $ref = self::columnLetter($cIdx) . '1';
            $parts[] = '<c r="' . $ref . '" t="inlineStr" s="1"><is><t>' . self::xmlEscape((string)$hVal) . '</t></is></c>';
        }
        $parts[] = '</row>';

        // Data rows
        $rowNumber = 2;
        foreach ($rows as $row) {
            $parts[] = '<row r="' . $rowNumber . '">';
            foreach (array_values($row) as $cIdx => $cell) {
                $ref = self::columnLetter($cIdx) . $rowNumber;
                if (is_int($cell) || is_float($cell)) {
                    $parts[] = '<c r="' . $ref . '" s="2"><v>' . $cell . '</v></c>';
                } else {
                    $strVal = (string)$cell;
                    $parts[] = '<c r="' . $ref . '" t="inlineStr" s="2"><is><t xml:space="preserve">' . self::xmlEscape($strVal) . '</t></is></c>';
                }
            }
            $parts[] = '</row>';
            $rowNumber++;
        }

        $parts[] = '</sheetData>';
        $parts[] = '<autoFilter ref="A1:' . $lastCol . $totalRows . '"/>';
        $parts[] = '</worksheet>';

        return implode("\n", $parts);
    }

    private static function buildStylesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="2">
    <font>
      <sz val="11"/>
      <color theme="1"/>
      <name val="Tahoma"/>
    </font>
    <font>
      <b/>
      <sz val="11"/>
      <color rgb="FFFFFFFF"/>
      <name val="Tahoma"/>
    </font>
  </fonts>
  <fills count="3">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill>
      <patternFill patternType="solid">
        <fgColor rgb="FF0284C7"/>
        <bgColor indexed="64"/>
      </patternFill>
    </fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFE2E8F0"/></left>
      <right style="thin"><color rgb="FFE2E8F0"/></right>
      <top style="thin"><color rgb="FFE2E8F0"/></top>
      <bottom style="thin"><color rgb="FFE2E8F0"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="3">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">
      <alignment horizontal="center" vertical="center"/>
    </xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">
      <alignment vertical="center"/>
    </xf>
  </cellXfs>
  <cellStyles count="1">
    <cellStyle name="Normal" xfId="0" builtinId="0"/>
  </cellStyles>
</styleSheet>
XML;
    }

    private static function buildWorkbookXml(string $sheetTitle): string
    {
        $escaped = self::xmlEscape($sheetTitle);
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' . "\n"
            . '  <sheets>' . "\n"
            . '    <sheet name="' . $escaped . '" sheetId="1" r:id="rId1"/>' . "\n"
            . '  </sheets>' . "\n"
            . '</workbook>';
    }

    private static function contentTypesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>
XML;
    }

    private static function rootRelsXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>
XML;
    }

    private static function workbookRelsXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>
XML;
    }

    /**
     * @param array<string, string> $files
     */
    private static function packWithZipArchive(array $files): string
    {
        $tmpFile = @tempnam(sys_get_temp_dir(), 'timo_xlsx_');
        if ($tmpFile === false) {
            return self::packPurePhpZip($files);
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            return self::packPurePhpZip($files);
        }

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        $binary = @file_get_contents($tmpFile);
        @unlink($tmpFile);

        if ($binary === false) {
            return self::packPurePhpZip($files);
        }
        return $binary;
    }

    /**
     * Pure-PHP ZIP archive builder (uses DEFLATE if zlib is present, else STORE).
     *
     * @param array<string, string> $files
     */
    private static function packPurePhpZip(array $files): string
    {
        $localData = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;

        $useDeflate = function_exists('gzdeflate');
        $dosTime = self::dosTimestamp();

        foreach ($files as $name => $content) {
            $nameBytes = $name;
            $nameLen = strlen($nameBytes);
            $uncompressedLen = strlen($content);
            $crc = crc32($content);

            if ($useDeflate) {
                $compressed = gzdeflate($content, 6);
                if ($compressed !== false) {
                    $method = 8;
                    $payload = $compressed;
                } else {
                    $method = 0;
                    $payload = $content;
                }
            } else {
                $method = 0;
                $payload = $content;
            }
            $compressedLen = strlen($payload);

            // Local file header
            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                0x0800, // UTF-8 filename flag
                $method,
                $dosTime['time'],
                $dosTime['date'],
                $crc,
                $compressedLen,
                $uncompressedLen,
                $nameLen,
                0
            ) . $nameBytes;

            $localData .= $localHeader . $payload;

            // Central directory header
            $centralDir .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0x0800,
                $method,
                $dosTime['time'],
                $dosTime['date'],
                $crc,
                $compressedLen,
                $uncompressedLen,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $nameBytes;

            $offset += strlen($localHeader) + $compressedLen;
            $count++;
        }

        $centralSize = strlen($centralDir);
        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $count,
            $count,
            $centralSize,
            $offset,
            0
        );

        return $localData . $centralDir . $eocd;
    }

    /**
     * @return array{time: int, date: int}
     */
    private static function dosTimestamp(): array
    {
        $now = getdate();
        $year = max(1980, (int)$now['year']) - 1980;
        $date = ($year << 9) | ((int)$now['mon'] << 5) | (int)$now['mday'];
        $time = ((int)$now['hours'] << 11) | ((int)$now['minutes'] << 5) | ((int)$now['seconds'] >> 1);
        return ['time' => $time, 'date' => $date];
    }
}
