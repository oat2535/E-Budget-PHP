<?php

namespace App\Services;

use ZipArchive;

class XlsxExportService
{
    public const EXPORT_COLUMNS = [
        ['row_order', 'row_order', 'int', 10],
        ['general_ledger_code', 'general_ledger_code', 'str', 18],
        ['gl_name', 'gl_name', 'str', 42],
        ['actual_value', 'Act จริง', 'num', 16],
        ['per_month_value', 'ต่อเดือน', 'num', 15],
        ['annualized_value', '12', 'num', 16],
        ['sales_ratio', 'สัดส่วน/ยอดขาย', 'num', 16],
        ['growth_rate', '% การโต', 'num', 13],
        ['january', 'Jan', 'num', 15],
        ['february', 'Feb', 'num', 15],
        ['march', 'Mar', 'num', 15],
        ['april', 'Apr', 'num', 15],
        ['may', 'May', 'num', 15],
        ['june', 'Jun', 'num', 15],
        ['july', 'Jul', 'num', 15],
        ['august', 'Aug', 'num', 15],
        ['september', 'Sep', 'num', 15],
        ['october', 'Oct', 'num', 15],
        ['november', 'Nov', 'num', 15],
        ['december', 'Dec', 'num', 15],
        ['total', 'Total', 'num', 17],
        ['pct_jan', '% Jan', 'num', 12],
        ['pct_feb', '% Feb', 'num', 12],
        ['pct_mar', '% Mar', 'num', 12],
        ['pct_apr', '% Apr', 'num', 12],
        ['pct_may', '% May', 'num', 12],
        ['pct_jun', '% Jun', 'num', 12],
        ['pct_jul', '% Jul', 'num', 12],
        ['pct_aug', '% Aug', 'num', 12],
        ['pct_sep', '% Sep', 'num', 12],
        ['pct_oct', '% Oct', 'num', 12],
        ['pct_nov', '% Nov', 'num', 12],
        ['pct_dec', '% Dec', 'num', 12],
        ['pct_total', '% Total', 'num', 12],
    ];

    public static function colLetter(int $colIndex1Based): string
    {
        $letters = '';
        $n = $colIndex1Based;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem) . $letters;
            $n = intdiv($n - 1, 26);
        }
        return $letters;
    }

    public static function sanitizeText(?string $val): string
    {
        if ($val === null) {
            return '';
        }
        $cleaned = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', '', $val);
        return htmlspecialchars($cleaned, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    public static function styleForRow(array $row, string $kind): int
    {
        $code = $row['general_ledger_code'] ?? '';
        $isPnlSummary = ! empty($row['is_pnl_summary']) && in_array($code, ['FH1-H3', 'SP-B', 'H6', 'H8', 'FH8'], true);

        if ($isPnlSummary) {
            $base = 11;
        } elseif (($row['row_type'] ?? '') === 'subtotal') {
            $base = 8;
        } elseif (($row['row_type'] ?? '') === 'header') {
            $base = 5;
        } else {
            $base = 2;
        }

        if ($kind === 'int') {
            return $base;
        }
        if ($kind === 'str') {
            return $base + 1;
        }
        return $base + 2;
    }

    public static function buildDashboardXlsx(array $dashboardPayload): string
    {
        $rows = $dashboardPayload['rows'] ?? [];
        $lastColLetter = self::colLetter(count(self::EXPORT_COLUMNS));
        $lastRowNum = count($rows) + 1;

        $parts = [];
        $parts[] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $parts[] = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        $parts[] = "<dimension ref=\"A1:{$lastColLetter}{$lastRowNum}\"/>";
        $parts[] = '<sheetViews><sheetView tabSelected="1" workbookViewId="0"><pane xSplit="3" ySplit="1" topLeftCell="D2" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>';
        $parts[] = '<sheetFormatPr defaultRowHeight="19"/>';
        $parts[] = '<cols>';
        foreach (self::EXPORT_COLUMNS as $idx => $col) {
            $colNum = $idx + 1;
            $parts[] = "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$col[3]}\" customWidth=\"1\"/>";
        }
        $parts[] = '</cols>';
        $parts[] = '<sheetData>';

        // Header Row (Row 1)
        $parts[] = '<row r="1" ht="26" customHeight="1">';
        foreach (self::EXPORT_COLUMNS as $idx => $col) {
            $ref = self::colLetter($idx + 1) . '1';
            $headerLabel = self::sanitizeText($col[1]);
            $parts[] = "<c r=\"{$ref}\" s=\"1\" t=\"inlineStr\"><is><t>{$headerLabel}</t></is></c>";
        }
        $parts[] = '</row>';

        // Data Rows
        foreach ($rows as $rowIdx => $row) {
            $rowNum = $rowIdx + 2;
            $rowHeight = (($row['row_type'] ?? '') === 'header' || ! empty($row['is_pnl_summary'])) ? '22' : '20';
            $parts[] = "<row r=\"{$rowNum}\" ht=\"{$rowHeight}\" customHeight=\"1\">";

            foreach (self::EXPORT_COLUMNS as $colIdx => $col) {
                $ref = self::colLetter($colIdx + 1) . $rowNum;
                $key = $col[0];
                $kind = $col[2];
                $style = self::styleForRow($row, $kind);
                $rawVal = $row[$key] ?? null;

                if ($rawVal === null && array_key_exists($key, $row)) {
                    // A blank cell (e.g. a month without tax) stays empty instead of reading 0.
                    $parts[] = "<c r=\"{$ref}\" s=\"{$style}\"/>";
                } elseif ($kind === 'int') {
                    $intVal = (int) $rawVal;
                    $parts[] = "<c r=\"{$ref}\" s=\"{$style}\"><v>{$intVal}</v></c>";
                } elseif ($kind === 'str') {
                    $textVal = self::sanitizeText($rawVal);
                    $parts[] = "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t>{$textVal}</t></is></c>";
                } else {
                    $numVal = (float) ($rawVal ?? 0);
                    $formatted = number_format($numVal, 2, '.', '');
                    $parts[] = "<c r=\"{$ref}\" s=\"{$style}\"><v>{$formatted}</v></c>";
                }
            }

            $parts[] = '</row>';
        }

        $parts[] = '</sheetData></worksheet>';

        return self::package(implode('', $parts), 'Dashboard');
    }

    /** The Summary page's table: previous year, budget year and their difference. */
    public static function buildSummaryXlsx(array $summary): string
    {
        $widths = [46, 17, 12, 17, 12, 17, 14];
        // Columns B-G: true = percentage
        $isPct = [false, true, false, true, false, true];
        // Row type => [text style, amount style, percentage style]
        $styles = ['item' => [3, 14, 15], 'subtotal' => [6, 16, 17], 'result' => [9, 18, 19]];

        $text = fn (string $ref, int $style, string $value) => "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t>".self::sanitizeText($value).'</t></is></c>';
        $blank = fn (string $ref, int $style) => "<c r=\"{$ref}\" s=\"{$style}\"/>";
        $row = fn (int $number, array $cells) => "<row r=\"{$number}\" ht=\"20\" customHeight=\"1\">".implode('', $cells).'</row>';

        $sheetRows = [
            $row(1, [
                $text('A1', 1, 'รายละเอียด'),
                $text('B1', 1, 'ปี '.$summary['previous_label']), $blank('C1', 1),
                $text('D1', 1, 'ปี '.$summary['current_label']), $blank('E1', 1),
                $text('F1', 1, 'ผลต่าง'), $blank('G1', 1),
            ]),
            $row(2, array_map(
                fn (string $column, string $label) => $text("{$column}2", 1, $label),
                ['A', 'B', 'C', 'D', 'E', 'F', 'G'],
                ['', 'ยอด (บาท)', 'สัดส่วน', 'ยอด (บาท)', 'สัดส่วน', 'ยอด (บาท)', '% การเปลี่ยน']
            )),
        ];

        $number = 2;
        $section = null;
        foreach ($summary['rows'] as $line) {
            if ($line['section'] !== $section) {
                $section = $line['section'];
                $number++;
                $sheetRows[] = $row($number, array_merge(
                    [$text("A{$number}", 12, $summary['sections'][$section])],
                    array_map(fn (string $column) => $blank($column.$number, 12), ['B', 'C', 'D', 'E', 'F', 'G'])
                ));
            }

            $number++;
            [$textStyle, $amountStyle, $pctStyle] = $styles[$line['type']] ?? $styles['item'];
            $values = [
                $line['previous']['amount'] ?? null,
                $line['previous']['pct'] ?? null,
                $line['current']['amount'],
                $line['current']['pct'],
                $line['diff'],
                $line['change_pct'],
            ];
            $cells = [$text("A{$number}", $textStyle, $line['label'])];
            foreach ($values as $index => $value) {
                $ref = self::colLetter($index + 2).$number;
                $style = $isPct[$index] ? $pctStyle : $amountStyle;
                // Excel keeps percentages as fractions; a missing figure stays an empty cell, not 0.
                $cells[] = $value === null
                    ? $blank($ref, $style)
                    : "<c r=\"{$ref}\" s=\"{$style}\"><v>".round($isPct[$index] ? $value / 100 : $value, $isPct[$index] ? 6 : 2).'</v></c>';
            }
            $sheetRows[] = $row($number, $cells);
        }

        $cols = '';
        foreach ($widths as $index => $width) {
            $column = $index + 1;
            $cols .= "<col min=\"{$column}\" max=\"{$column}\" width=\"{$width}\" customWidth=\"1\"/>";
        }

        return self::package(
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            ."<dimension ref=\"A1:G{$number}\"/>"
            .'<sheetViews><sheetView tabSelected="1" workbookViewId="0"><pane xSplit="1" ySplit="2" topLeftCell="B3" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="19"/>'
            ."<cols>{$cols}</cols>"
            .'<sheetData>'.implode('', $sheetRows).'</sheetData>'
            .'<mergeCells count="4"><mergeCell ref="A1:A2"/><mergeCell ref="B1:C1"/><mergeCell ref="D1:E1"/><mergeCell ref="F1:G1"/></mergeCells>'
            .'</worksheet>',
            'Summary'
        );
    }

    /**
     * A Summary sub-page (VET / NON VET / FIX ASSET / EXPENSE): its sections stacked on one sheet,
     * each with a title band, a header row, then rows of Jan–Dec + Total as real numbers.
     */
    public static function buildBreakdownXlsx(array $breakdown): string
    {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Total'];
        $labelColumns = max(1, ...array_map(fn (array $s) => count($s['label_headers']), $breakdown['sections']));
        $lastColumn = self::colLetter($labelColumns + count($months));
        // Row type => [text style, number style for counts, number style for money]
        $styles = ['group' => [6, 6, 6], 'item' => [3, 14, 4], 'subtotal' => [6, 16, 7], 'total' => [9, 18, 10]];

        $text = fn (string $ref, int $style, string $value) => "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t>".self::sanitizeText($value).'</t></is></c>';
        $blank = fn (string $ref, int $style) => "<c r=\"{$ref}\" s=\"{$style}\"/>";
        $row = fn (int $number, array $cells) => "<row r=\"{$number}\" ht=\"20\" customHeight=\"1\">".implode('', $cells).'</row>';
        // One label (or blank) per label column, then the given cells for each month column.
        $band = function (int $number, int $style, array $labels, ?callable $monthCell = null) use ($text, $blank, $labelColumns, $months): array {
            $cells = [];
            for ($c = 1; $c <= $labelColumns + count($months); $c++) {
                $ref = self::colLetter($c).$number;
                if ($c <= $labelColumns) {
                    $cells[] = isset($labels[$c - 1]) ? $text($ref, $style, (string) $labels[$c - 1]) : $blank($ref, $style);
                } else {
                    $cells[] = $monthCell ? $monthCell($ref, $c - $labelColumns - 1) : $blank($ref, $style);
                }
            }

            return $cells;
        };

        $heading = 'Summary · '.$breakdown['title'].' — '.$breakdown['branch']['code'].' '.$breakdown['branch']['name']
            .' · ปีงบประมาณ '.$breakdown['year_label']
            .($breakdown['cost_center'] ? ' · Cost Center: '.$breakdown['cost_center'] : '');
        $sheetRows = [$row(1, [$text('A1', 9, $heading)])];
        $merges = ["<mergeCell ref=\"A1:{$lastColumn}1\"/>"];
        $number = 1;

        foreach ($breakdown['sections'] as $section) {
            $number += 2;
            $sheetRows[] = $row($number, $band($number, 12, [$section['title'].' ('.$section['unit_label'].')']));
            $merges[] = "<mergeCell ref=\"A{$number}:{$lastColumn}{$number}\"/>";

            $number++;
            $headerLabels = array_pad($section['label_headers'], $labelColumns, '');
            $sheetRows[] = $row($number, $band($number, 1, $headerLabels, fn (string $ref, int $i) => $text($ref, 1, $months[$i])));

            if ($section['rows'] === []) {
                $number++;
                $sheetRows[] = $row($number, [$text("A{$number}", 3, 'ไม่มีข้อมูล')]);
                continue;
            }

            foreach ($section['rows'] as $line) {
                $number++;
                [$textStyle, $countStyle, $moneyStyle] = $styles[$line['type']] ?? $styles['item'];
                $numberStyle = $section['unit'] === 'count' ? $countStyle : $moneyStyle;
                $values = $line['months'] === null ? null : array_merge($line['months'], [$line['total']]);
                $sheetRows[] = $row($number, $band(
                    $number,
                    $textStyle,
                    $line['labels'],
                    $values === null ? null : fn (string $ref, int $i) => "<c r=\"{$ref}\" s=\"{$numberStyle}\"><v>".round((float) $values[$i], 2).'</v></c>'
                ));
            }
        }

        $cols = '';
        for ($c = 1; $c <= $labelColumns + count($months); $c++) {
            $width = $c <= $labelColumns ? ($c === 1 ? 40 : 30) : ($c === $labelColumns + count($months) ? 16 : 13);
            $cols .= "<col min=\"{$c}\" max=\"{$c}\" width=\"{$width}\" customWidth=\"1\"/>";
        }
        $firstNumber = self::colLetter($labelColumns + 1);

        return self::package(
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            ."<dimension ref=\"A1:{$lastColumn}{$number}\"/>"
            ."<sheetViews><sheetView tabSelected=\"1\" workbookViewId=\"0\"><pane xSplit=\"{$labelColumns}\" ySplit=\"1\" topLeftCell=\"{$firstNumber}2\" activePane=\"bottomRight\" state=\"frozen\"/></sheetView></sheetViews>"
            .'<sheetFormatPr defaultRowHeight="19"/>'
            ."<cols>{$cols}</cols>"
            .'<sheetData>'.implode('', $sheetRows).'</sheetData>'
            .'<mergeCells count="'.count($merges).'">'.implode('', $merges).'</mergeCells>'
            .'</worksheet>',
            mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $breakdown['title']), 0, 31)
        );
    }

    /** Zips one worksheet into an .xlsx file, in memory. */
    protected static function package(string $sheetXml, string $sheetName): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new ZipArchive();
        $zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml', self::getContentTypesXml());
        $zip->addFromString('_rels/.rels', self::getRelsXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::getWorkbookRelsXml());
        $zip->addFromString('xl/workbook.xml', self::getWorkbookXml($sheetName));
        $zip->addFromString('xl/styles.xml', self::getStylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        $zip->close();
        $binary = file_get_contents($tempFile);
        @unlink($tempFile);

        return $binary;
    }

    protected static function getContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    protected static function getRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    protected static function getWorkbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $sheetName . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    protected static function getWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    protected static function getStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="4">'
            . '<numFmt numFmtId="164" formatCode="#,##0.00;[Red]-#,##0.00"/>'
            . '<numFmt numFmtId="165" formatCode="0"/>'
            . '<numFmt numFmtId="166" formatCode="#,##0;[Red]-#,##0"/>'
            . '<numFmt numFmtId="167" formatCode="0.00%;[Red]-0.00%"/>'
            . '</numFmts>'
            . '<fonts count="3">'
            . '<font><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="6">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF2F7"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF7F3E8"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            . '</cellStyleXfs>'
            . '<cellXfs count="20">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="165" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="165" fontId="1" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="1" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="165" fontId="1" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="1" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="167" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="166" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="167" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="166" fontId="1" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="167" fontId="1" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1">'
            . '<cellStyle name="Normal" xfId="0" builtinId="0"/>'
            . '</cellStyles>'
            . '</styleSheet>';
    }
}
