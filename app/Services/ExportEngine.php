<?php
namespace App\Services;

/**
 * Clean CSV & Excel Exporter with Company Metadata Support
 */
class ExportEngine
{
    /**
     * Export data rows to a formatted CSV file (UTF-8 BOM for Excel compatibility)
     */
    public static function exportCsv(
        string $filename,
        array $headers,
        array $rows,
        ?array $summaryRow = null,
        array $metaLines = []
    ): void {
        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');

        // Output UTF-8 BOM for Microsoft Excel compatibility
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

        // Optional metadata header rows (Company Name, Report Title, Date Range, etc.)
        if (!empty($metaLines)) {
            foreach ($metaLines as $line) {
                fputcsv($output, is_array($line) ? $line : [(string)$line]);
            }
            fputcsv($output, []); // Blank separator row
        }

        // Write column headers
        fputcsv($output, $headers);

        // Write data rows
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }

        // Write optional summary row
        if ($summaryRow) {
            fputcsv($output, $summaryRow);
        }

        fclose($output);
        exit;
    }

    /**
     * Export structured financial report to Microsoft Excel (.xls) with clean styling & company metadata
     */
    public static function exportExcel(
        string $filename,
        string $title,
        array $metaLines,
        array $headers,
        array $rows,
        ?array $summaryRow = null,
        array $rightAlignCols = []
    ): void {
        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $colCount = max(1, count($headers));
        $esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

        echo "\xEF\xBB\xBF";
        echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
        echo '<head><meta charset="UTF-8"><style>';
        echo 'body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; }';
        echo 'table { border-collapse: collapse; width: 100%; }';
        echo 'th, td { border: 1px solid #cbd5e1; padding: 6px 8px; vertical-align: middle; }';
        echo 'th { background: #1e293b; color: #ffffff; font-weight: bold; text-align: left; }';
        echo '.meta-title { font-size: 14pt; font-weight: bold; border: none; background: #f8fafc; }';
        echo '.meta-line { font-size: 10pt; color: #475569; border: none; background: #f8fafc; }';
        echo '.num { text-align: right; mso-number-format:"\#\,\#\#0\.00"; }';
        echo '.summary td { background: #e2e8f0; font-weight: bold; border-top: 2px solid #334155; }';
        echo '</style></head><body>';

        echo '<table>';
        echo '<tr><td colspan="' . $colCount . '" class="meta-title">' . $esc($title) . '</td></tr>';
        foreach ($metaLines as $line) {
            $text = is_array($line) ? implode(' | ', $line) : (string)$line;
            echo '<tr><td colspan="' . $colCount . '" class="meta-line">' . $esc($text) . '</td></tr>';
        }
        echo '<tr><td colspan="' . $colCount . '" style="border:none; height:8px;"></td></tr>';

        echo '<thead><tr>';
        foreach ($headers as $idx => $h) {
            $align = in_array($idx, $rightAlignCols, true) ? ' style="text-align:right;"' : '';
            echo '<th' . $align . '>' . $esc($h) . '</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ($rows as $row) {
            echo '<tr>';
            foreach (array_values($row) as $idx => $cell) {
                $isNum = in_array($idx, $rightAlignCols, true);
                $cls = $isNum ? ' class="num"' : '';
                echo '<td' . $cls . '>' . $esc($cell) . '</td>';
            }
            echo '</tr>';
        }

        if ($summaryRow) {
            echo '<tr class="summary">';
            foreach (array_values($summaryRow) as $idx => $cell) {
                $isNum = in_array($idx, $rightAlignCols, true);
                $cls = $isNum ? ' class="num"' : '';
                echo '<td' . $cls . '>' . $esc($cell) . '</td>';
            }
            echo '</tr>';
        }

        echo '</tbody></table></body></html>';
        exit;
    }
}
