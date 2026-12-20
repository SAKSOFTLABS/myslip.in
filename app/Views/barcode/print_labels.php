<?php
/**
 * Exact Physical-Millimetre Barcode Label Print Layout Engine
 * Renders ONLY the barcode labels (zero dashboard/transaction chrome) for thermal rolls & sheet printers.
 */
use App\Services\BarcodeEncoder;

$cols = max(1, (int)($printerConfig['labels_per_row'] ?? 2));
$rowsPerPage = max(1, (int)($printerConfig['rows_per_page'] ?? 1));
$paperType = (string)($printerConfig['paper_type'] ?? 'continuous_roll');
$topMargin = (float)($printerConfig['top_margin_mm'] ?? 0.0);
$leftMargin = (float)($printerConfig['left_margin_mm'] ?? 0.0);
$hGap = (float)($printerConfig['horizontal_gap_mm'] ?? 2.0);
$vGap = (float)($printerConfig['vertical_gap_mm'] ?? 2.0);
$lw = (float)($labelWidthMm ?? $template['label_width_mm'] ?? 50.0);
$lh = (float)($labelHeightMm ?? $template['label_height_mm'] ?? 25.0);

$rowWidthMm = round($leftMargin + ($cols * $lw) + (max(0, $cols - 1) * $hGap), 3);
$isSheet = ($paperType === 'sheet_labels');
$pageHeightMm = $isSheet
    ? round($topMargin + ($rowsPerPage * $lh) + (max(0, $rowsPerPage - 1) * $vGap), 3)
    : round($topMargin + $lh + $vGap, 3);

$elements = is_array($template['elements'] ?? null) ? $template['elements'] : [];
usort($elements, static fn($a, $b) => ((int)($a['z_index'] ?? 1)) <=> ((int)($b['z_index'] ?? 1)));

$chunksPerPage = $isSheet ? ($cols * $rowsPerPage) : $cols;
$pages = array_chunk($labels, max(1, $chunksPerPage));
$configuredPrinter = trim((string)($printerConfig['printer_name'] ?? ''));
$printingStyle = (string)($printerConfig['printing_style'] ?? 'browser');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'Print Barcode Labels') ?></title>
    <style>
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            background: #e2e8f0;
            font-family: Arial, Helvetica, sans-serif;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .print-toolbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: #0f172a;
            color: #ffffff;
            padding: 10px 18px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
            font-size: 13px;
        }
        .print-toolbar .meta { color: #cbd5e1; }
        .print-toolbar .meta strong { color: #ffffff; }
        .print-toolbar .actions { display: flex; gap: 8px; align-items: center; }
        .btn-bar {
            border: none;
            border-radius: 6px;
            padding: 7px 14px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-primary-bar { background: #2563eb; color: #ffffff; }
        .btn-primary-bar:hover { background: #1d4ed8; }
        .btn-secondary-bar { background: #334155; color: #f8fafc; }
        .btn-secondary-bar:hover { background: #475569; }

        .preview-stage {
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
        }
        .label-page {
            width: <?= $rowWidthMm ?>mm;
            <?= $isSheet ? "min-height: {$pageHeightMm}mm;" : '' ?>
            padding-top: <?= $topMargin ?>mm;
            padding-left: <?= $leftMargin ?>mm;
            background: #ffffff;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.14);
            display: grid;
            grid-template-columns: repeat(<?= $cols ?>, <?= $lw ?>mm);
            column-gap: <?= $hGap ?>mm;
            row-gap: <?= $vGap ?>mm;
            align-content: start;
            page-break-after: always;
            break-after: page;
        }
        .label-page:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .barcode-sticker {
            position: relative;
            width: <?= $lw ?>mm;
            height: <?= $lh ?>mm;
            overflow: hidden;
            background: <?= e($template['background_color'] ?? '#ffffff') ?>;
            <?= !empty($template['border_enabled']) ? ('border: 0.2mm solid ' . e($template['border_color'] ?? '#cccccc') . ';') : 'outline: 0.15mm dashed #cbd5e1;' ?>
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .sticker-el {
            position: absolute;
            overflow: hidden;
            line-height: 1.15;
        }
        @page {
            size: <?= $isSheet ? 'A4 portrait' : ($rowWidthMm . 'mm ' . $pageHeightMm . 'mm') ?>;
            margin: 0;
        }
        @media print {
            html, body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print { display: none !important; }
            .preview-stage {
                padding: 0 !important;
                gap: 0 !important;
                display: block !important;
            }
            .label-page {
                box-shadow: none !important;
                margin: 0 !important;
            }
            .barcode-sticker {
                outline: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="print-toolbar no-print">
        <div class="meta">
            <strong><?= e($templateRow['name'] ?? 'Barcode Labels') ?></strong>
            &nbsp;|&nbsp; Labels: <strong><?= count($labels) ?></strong>
            &nbsp;|&nbsp; Size: <strong><?= $lw ?> × <?= $lh ?> mm</strong>
            &nbsp;|&nbsp; Per Row: <strong><?= $cols ?></strong>
            &nbsp;|&nbsp; Paper: <strong><?= e(ucwords(str_replace('_', ' ', $paperType))) ?></strong>
            <?php if ($configuredPrinter !== ''): ?>
                &nbsp;|&nbsp; Printer: <strong><?= e($configuredPrinter) ?></strong>
            <?php endif; ?>
            <?php if (!empty($isCalibration)): ?>
                &nbsp;<span style="background:#f59e0b;color:#111;padding:2px 7px;border-radius:4px;font-weight:700;">CALIBRATION TEST</span>
            <?php endif; ?>
        </div>
        <div class="actions">
            <button type="button" class="btn-bar btn-primary-bar" onclick="triggerBarcodePrint()">Print Labels (<?= count($labels) ?>)</button>
            <button type="button" class="btn-bar btn-secondary-bar" onclick="window.close()">Close</button>
        </div>
    </div>

    <div class="preview-stage">
        <?php foreach ($pages as $pageLabels): ?>
            <div class="label-page">
                <?php foreach ($pageLabels as $data): ?>
                    <div class="barcode-sticker">
                        <?php foreach ($elements as $el):
                            if (empty($el['visible'])) continue;
                            $type = $el['type'] ?? 'static_text';
                            $top = (float)($el['top_mm'] ?? 0);
                            $left = (float)($el['left_mm'] ?? 0);
                            $w = (float)($el['width_mm'] ?? 20);
                            $h = (float)($el['height_mm'] ?? 6);
                            $z = (int)($el['z_index'] ?? 1);
                            $bg = ($el['bg_color'] ?? 'transparent') !== 'transparent' ? ('background:' . e($el['bg_color']) . ';') : '';
                            $boxCss = !empty($el['draw_box'])
                                ? ('border:' . (float)($el['border_width'] ?? 0.2) . 'mm solid ' . e($el['border_color'] ?? '#000000') . ';')
                                : '';
                            $baseStyle = "top:{$top}mm;left:{$left}mm;width:{$w}mm;height:{$h}mm;z-index:{$z};{$bg}{$boxCss}";
                        ?>
                            <?php if ($type === 'barcode'):
                                $srcKey = $el['field'] ?? 'BARCODE';
                                $bcVal = trim((string)($data[$srcKey] ?? $data['BARCODE'] ?? ''));
                                $sym = (string)($el['symbology'] ?? $barcodeConfig['symbology'] ?? 'CODE128');
                                $showText = !empty($el['show_text']);
                                $capSize = (float)($el['caption_font_size'] ?? 7);
                                $rot = (int)($el['rotation'] ?? 0);
                                $rotCss = $rot !== 0 ? "transform:rotate({$rot}deg);transform-origin:center center;" : '';
                                $svgHtml = BarcodeEncoder::renderSvg($bcVal, $sym, [
                                    'bar_color' => $el['color'] ?? '#000000',
                                    'bg_color' => $el['bg_color'] ?? 'transparent',
                                ]);
                            ?>
                                <div class="sticker-el" style="<?= $baseStyle ?>display:flex;flex-direction:column;justify-content:center;align-items:stretch;<?= $rotCss ?>">
                                    <div style="flex:1 1 auto;min-height:0;width:100%;"><?= $svgHtml ?></div>
                                    <?php if ($showText): ?>
                                        <div style="flex:0 0 auto;text-align:<?= e($el['align'] ?? 'center') ?>;font-size:<?= $capSize ?>pt;font-family:monospace;color:<?= e($el['color'] ?? '#000000') ?>;line-height:1.1;margin-top:0.3mm;white-space:nowrap;">
                                            <?= e(($el['caption'] ?? '') . $bcVal) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php elseif ($type === 'image'):
                                $imgSrc = trim((string)($data['COMPANY_LOGO'] ?? ''));
                            ?>
                                <?php if ($imgSrc !== ''): ?>
                                    <div class="sticker-el" style="<?= $baseStyle ?>display:flex;align-items:center;justify-content:center;">
                                        <img src="<?= e($imgSrc) ?>" alt="Logo" style="max-width:100%;max-height:100%;object-fit:contain;">
                                    </div>
                                <?php endif; ?>
                            <?php else:
                                $rawVal = ($type === 'dynamic_field')
                                    ? (string)($data[$el['field'] ?? 'ITEM_NAME'] ?? '')
                                    : (string)($el['text'] ?? '');
                                $textOut = (string)($el['caption'] ?? '') . $rawVal;
                                $maxChars = (int)($el['max_chars'] ?? 0);
                                if ($maxChars > 0 && mb_strlen($textOut) > $maxChars) {
                                    $textOut = mb_substr($textOut, 0, $maxChars);
                                }
                                $decor = [];
                                if (!empty($el['underline'])) $decor[] = 'underline';
                                if (!empty($el['strikeout'])) $decor[] = 'line-through';
                                $decorCss = !empty($decor) ? ('text-decoration:' . implode(' ', $decor) . ';') : '';
                                $wrapCss = !empty($el['wrap']) ? 'white-space:normal;word-break:break-word;' : 'white-space:nowrap;text-overflow:ellipsis;';
                                $orientCss = (($el['orientation'] ?? 'horizontal') === 'vertical')
                                    ? 'writing-mode:vertical-rl;text-orientation:mixed;'
                                    : '';
                                $textStyle = $baseStyle
                                    . 'font-family:\'' . e($el['font_family'] ?? 'Arial') . '\',sans-serif;'
                                    . 'font-size:' . (float)($el['font_size'] ?? 8) . 'pt;'
                                    . 'font-weight:' . e($el['font_weight'] ?? 'normal') . ';'
                                    . 'font-style:' . e($el['font_style'] ?? 'normal') . ';'
                                    . 'color:' . e($el['color'] ?? '#000000') . ';'
                                    . 'text-align:' . e($el['align'] ?? 'left') . ';'
                                    . $decorCss . $wrapCss . $orientCss;
                            ?>
                                <div class="sticker-el" style="<?= $textStyle ?>"><?= e($textOut) ?></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <script>
    function triggerBarcodePrint() {
        const printerName = <?= json_encode($configuredPrinter) ?>;
        const style = <?= json_encode($printingStyle) ?>;
        if (window.myslipDesktop && typeof window.myslipDesktop.printLabels === 'function' && style === 'windows' && printerName) {
            window.myslipDesktop.printLabels({ deviceName: printerName, silent: false }).catch(() => window.print());
            return;
        }
        window.print();
    }
    </script>
</body>
</html>
