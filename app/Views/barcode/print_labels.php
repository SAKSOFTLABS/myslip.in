<?php
/**
 * Exact Physical-Millimetre Barcode Label Print Layout Engine
 * Renders ONLY the barcode labels (zero dashboard/transaction chrome) for thermal rolls & sheet printers.
 *
 * Thermal-Roll Anti-Rotation Fix:
 *  - On Windows thermal printers (Xprinter XP-TT426B, TSC, TVS, Zebra), declaring `@page { size: 78mm 25mm; }`
 *    where width > height causes Chromium to force DMORIENT_LANDSCAPE and rotate labels 90° sideways.
 *  - Defaulting thermal rolls to `@page { margin: 0; }` uses the printer driver's configured stock in Portrait
 *    with exact top-left (0,0) anchoring, zero 90° rotation, and exact single-row height (without adding gap).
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
$contentWidthMm = round(($cols * $lw) + (max(0, $cols - 1) * $hGap), 3);
$isSheet = ($paperType === 'sheet_labels');
// For thermal gap rolls, the printer's optical gap sensor handles the vertical gap between rows —
// do NOT add $vGap into the single-row height, otherwise rows drift across the gap and feed blank labels.
$pageHeightMm = $isSheet
    ? round($topMargin + ($rowsPerPage * $lh) + (max(0, $rowsPerPage - 1) * $vGap), 3)
    : round($topMargin + $lh, 3);

$elements = is_array($template['elements'] ?? null) ? $template['elements'] : [];
usort($elements, static fn($a, $b) => ((int)($a['z_index'] ?? 1)) <=> ((int)($b['z_index'] ?? 1)));

$chunksPerPage = $isSheet ? ($cols * $rowsPerPage) : $cols;
$pages = array_chunk($labels, max(1, $chunksPerPage));
$configuredPrinter = trim((string)($printerConfig['printer_name'] ?? ''));
$printingStyle = (string)($printerConfig['printing_style'] ?? 'browser');
$tplKey = 'myslip_bc_cal_' . (int)($templateRow['id'] ?? 0) . '_' . ($isSheet ? 'sheet' : 'roll');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'Print Barcode Labels') ?></title>
    <style>
        :root {
            --cal-left-mm: <?= $leftMargin ?>mm;
            --cal-top-mm: <?= $topMargin ?>mm;
        }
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
            gap: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
            font-size: 13px;
        }
        .print-toolbar .meta { color: #cbd5e1; }
        .print-toolbar .meta strong { color: #ffffff; }
        .print-toolbar .actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .cal-bar {
            background: #1e293b;
            color: #e2e8f0;
            padding: 7px 18px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 12px;
            border-bottom: 1px solid #334155;
        }
        .cal-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }
        .cal-controls label {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #cbd5e1;
        }
        .cal-controls input[type="number"],
        .cal-controls select {
            background: #0f172a;
            color: #ffffff;
            border: 1px solid #475569;
            border-radius: 4px;
            padding: 3px 6px;
            font-size: 12px;
        }
        .cal-controls input[type="number"] { width: 58px; text-align: right; }
        .setup-hint {
            background: #fef3c7;
            color: #78350f;
            border-bottom: 1px solid #fcd34d;
            padding: 7px 18px;
            font-size: 12px;
            line-height: 1.4;
        }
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
        .btn-xs-bar {
            border: 1px solid #475569;
            background: #334155;
            color: #f8fafc;
            border-radius: 4px;
            padding: 3px 8px;
            font-size: 11px;
            cursor: pointer;
        }

        .preview-stage {
            padding: 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
        }
        .label-page {
            position: relative;
            width: <?= $contentWidthMm ?>mm;
            <?= $isSheet ? "min-height: {$pageHeightMm}mm;" : "height: {$lh}mm;" ?>
            background: #ffffff;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.14);
            overflow: hidden;
            page-break-after: always;
            break-after: page;
        }
        .label-page:last-child {
            page-break-after: auto;
            break-after: auto;
        }
        .label-grid {
            position: relative;
            left: var(--cal-left-mm);
            top: var(--cal-top-mm);
            width: <?= $contentWidthMm ?>mm;
            display: grid;
            grid-template-columns: repeat(<?= $cols ?>, <?= $lw ?>mm);
            column-gap: <?= $hGap ?>mm;
            row-gap: <?= $vGap ?>mm;
            align-content: start;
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

        @media print {
            html, body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
                width: <?= $isSheet ? 'auto' : ($contentWidthMm . 'mm') ?> !important;
            }
            .no-print { display: none !important; }
            .preview-stage {
                padding: 0 !important;
                margin: 0 !important;
                gap: 0 !important;
                display: block !important;
                align-items: flex-start !important;
            }
            .label-page {
                box-shadow: none !important;
                margin: 0 !important;
                padding: 0 !important;
                width: <?= $contentWidthMm ?>mm !important;
                <?= $isSheet ? '' : "height: {$lh}mm !important; max-height: {$lh}mm !important;" ?>
                overflow: hidden !important;
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                page-break-after: always !important;
                break-after: page !important;
            }
            .label-page:last-child {
                page-break-after: auto !important;
                break-after: auto !important;
            }
            .barcode-sticker {
                outline: none !important;
            }
        }
    </style>
    <style id="dynamicPageRule">
        @page {
            <?= $isSheet ? 'size: A4 portrait;' : '' ?>
            margin: 0mm !important;
        }
    </style>
</head>
<body>
    <div class="print-toolbar no-print">
        <div class="meta">
            <strong><?= e($templateRow['name'] ?? 'Barcode Labels') ?></strong>
            &nbsp;|&nbsp; Labels: <strong><?= count($labels) ?></strong>
            &nbsp;|&nbsp; Sticker: <strong><?= $lw ?> × <?= $lh ?> mm</strong>
            &nbsp;|&nbsp; Row: <strong><?= $contentWidthMm ?> × <?= $lh ?> mm</strong> (<?= $cols ?>/row)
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

    <div class="cal-bar no-print">
        <div class="cal-controls">
            <?php if (!$isSheet): ?>
            <label title="Use Printer Stock prevents Chrome from auto-rotating wide rolls (e.g. 78x25mm) by 90 degrees">
                Page Mode:
                <select id="calPageMode" onchange="applyCalibration()">
                    <option value="driver_stock">Printer Driver Stock (Recommended — No 90° Auto-Rotate)</option>
                    <option value="css_exact">Force CSS Size (<?= $contentWidthMm ?> × <?= $lh ?> mm)</option>
                </select>
            </label>
            <?php endif; ?>
            <label title="Horizontal print offset in mm (negative shifts left, positive shifts right)">
                Left Offset (mm):
                <input type="number" id="calLeftMm" step="0.5" min="-15" max="30" value="<?= $leftMargin ?>" oninput="applyCalibration()">
            </label>
            <label title="Vertical print offset in mm (negative shifts up, positive shifts down)">
                Top Offset (mm):
                <input type="number" id="calTopMm" step="0.5" min="-15" max="30" value="<?= $topMargin ?>" oninput="applyCalibration()">
            </label>
            <label title="Rotate labels only if your printer driver prints sideways">
                Rotate:
                <select id="calRotate" onchange="applyCalibration()">
                    <option value="0">0° (Normal)</option>
                    <option value="90">90°</option>
                    <option value="180">180°</option>
                    <option value="270">270°</option>
                </select>
            </label>
            <button type="button" class="btn-xs-bar" onclick="resetCalibration()">Reset</button>
        </div>
        <div style="color:#94a3b8;font-size:11px;">Adjustments save automatically for this template</div>
    </div>

    <?php if (!$isSheet): ?>
    <div class="setup-hint no-print">
        <strong>Thermal Roll Checklist (Xprinter / TSC / Zebra):</strong>
        1) In Windows <em>Printer Preferences → Page Setup</em>, set your stock size to <strong>Width = <?= $contentWidthMm ?> mm</strong> (or <?= round($contentWidthMm + 2, 1) ?> mm), <strong>Height = <?= $lh ?> mm</strong>, <strong>Orientation = Portrait</strong>, Media = <strong>Labels with Gaps (<?= $vGap ?> mm)</strong>.
        &nbsp;2) In the Chrome Print dialog, select that <strong><?= $contentWidthMm ?>×<?= $lh ?>mm Stock</strong>, set <strong>Layout = Portrait</strong>, <strong>Margins = None</strong>, <strong>Scale = Default (100%)</strong>, and uncheck <strong>Headers and footers</strong>.
    </div>
    <?php endif; ?>

    <div class="preview-stage">
        <?php foreach ($pages as $pageLabels): ?>
            <div class="label-page">
                <div class="label-grid">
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
                                    <?php if ($showText):
                                        $bcFont = (string)($el['font_family'] ?? 'Courier New');
                                        $bcFallback = ($bcFont === 'Courier New') ? 'monospace' : 'sans-serif';
                                        $bcDecor = [];
                                        if (!empty($el['underline'])) $bcDecor[] = 'underline';
                                        if (!empty($el['strikeout'])) $bcDecor[] = 'line-through';
                                        $bcDecorCss = !empty($bcDecor) ? ('text-decoration:' . implode(' ', $bcDecor) . ';') : '';
                                    ?>
                                        <div style="flex:0 0 auto;text-align:<?= e($el['align'] ?? 'center') ?>;font-size:<?= $capSize ?>pt;font-family:'<?= e($bcFont) ?>',<?= $bcFallback ?>;font-weight:<?= e($el['font_weight'] ?? 'normal') ?>;font-style:<?= e($el['font_style'] ?? 'normal') ?>;<?= $bcDecorCss ?>color:<?= e($el['color'] ?? '#000000') ?>;line-height:1.1;margin-top:0.3mm;white-space:nowrap;">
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
            </div>
        <?php endforeach; ?>
    </div>

    <script>
    const CAL_STORAGE_KEY = <?= json_encode($tplKey) ?>;
    const IS_SHEET = <?= $isSheet ? 'true' : 'false' ?>;
    const CONTENT_W_MM = <?= json_encode($contentWidthMm) ?>;
    const LABEL_H_MM = <?= json_encode($lh) ?>;
    const DEFAULT_LEFT_MM = <?= json_encode($leftMargin) ?>;
    const DEFAULT_TOP_MM = <?= json_encode($topMargin) ?>;

    function applyCalibration(save = true) {
        const leftEl = document.getElementById('calLeftMm');
        const topEl = document.getElementById('calTopMm');
        const rotEl = document.getElementById('calRotate');
        const modeEl = document.getElementById('calPageMode');

        const leftMm = parseFloat(leftEl?.value ?? DEFAULT_LEFT_MM) || 0;
        const topMm = parseFloat(topEl?.value ?? DEFAULT_TOP_MM) || 0;
        const rot = parseInt(rotEl?.value ?? '0', 10) || 0;
        const mode = modeEl ? modeEl.value : (IS_SHEET ? 'sheet' : 'driver_stock');

        document.documentElement.style.setProperty('--cal-left-mm', leftMm + 'mm');
        document.documentElement.style.setProperty('--cal-top-mm', topMm + 'mm');

        document.querySelectorAll('.label-grid').forEach(grid => {
            if (rot === 0) {
                grid.style.transform = '';
                grid.style.transformOrigin = '';
            } else {
                grid.style.transformOrigin = 'center center';
                grid.style.transform = `rotate(${rot}deg)`;
            }
        });

        const ruleEl = document.getElementById('dynamicPageRule');
        if (ruleEl) {
            if (IS_SHEET) {
                ruleEl.textContent = '@page { size: A4 portrait; margin: 0mm !important; }';
            } else if (mode === 'css_exact') {
                ruleEl.textContent = `@page { size: ${CONTENT_W_MM}mm ${LABEL_H_MM}mm; margin: 0mm !important; }`;
            } else {
                // Use Windows printer driver's configured stock in Portrait — stops Chrome from auto-rotating 90 deg!
                ruleEl.textContent = '@page { margin: 0mm !important; }';
            }
        }

        if (save) {
            try {
                localStorage.setItem(CAL_STORAGE_KEY, JSON.stringify({ leftMm, topMm, rot, mode }));
            } catch (e) {}
        }
    }

    function resetCalibration() {
        const leftEl = document.getElementById('calLeftMm');
        const topEl = document.getElementById('calTopMm');
        const rotEl = document.getElementById('calRotate');
        const modeEl = document.getElementById('calPageMode');
        if (leftEl) leftEl.value = DEFAULT_LEFT_MM;
        if (topEl) topEl.value = DEFAULT_TOP_MM;
        if (rotEl) rotEl.value = '0';
        if (modeEl) modeEl.value = 'driver_stock';
        try { localStorage.removeItem(CAL_STORAGE_KEY); } catch (e) {}
        applyCalibration(false);
    }

    (function restoreCalibration() {
        try {
            const raw = localStorage.getItem(CAL_STORAGE_KEY);
            if (!raw) return;
            const cfg = JSON.parse(raw);
            if (cfg && typeof cfg === 'object') {
                const leftEl = document.getElementById('calLeftMm');
                const topEl = document.getElementById('calTopMm');
                const rotEl = document.getElementById('calRotate');
                const modeEl = document.getElementById('calPageMode');
                if (leftEl && cfg.leftMm !== undefined) leftEl.value = cfg.leftMm;
                if (topEl && cfg.topMm !== undefined) topEl.value = cfg.topMm;
                if (rotEl && cfg.rot !== undefined) rotEl.value = String(cfg.rot);
                if (modeEl && cfg.mode) modeEl.value = cfg.mode;
                applyCalibration(false);
            }
        } catch (e) {}
    })();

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
