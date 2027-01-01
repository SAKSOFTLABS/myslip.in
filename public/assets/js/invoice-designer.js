/**
 * MYSLIP.IN — Visual Drag & Drop Invoice Designer Engine
 * Millimetre-accurate canvas, HTML5 element drag-and-drop, resize, snap guides,
 * dynamic item table column editor, undo/redo, zoom, save/export/import & draft preview.
 */
(function () {
    'use strict';
    if (!window.CID_INIT) return;

    const INIT = window.CID_INIT;
    const BASE_PX_PER_MM = 3.2; // Crisp visual scale on screen at 100% zoom

    let designId = parseInt(INIT.designId || 0, 10) || 0;
    let isActive = !!INIT.isActive;
    let state = deepClone(INIT.designState || {});
    let selectedId = null;
    let zoomPct = state.is_thermal ? 140 : (state.paper_width_mm > 220 ? 80 : 100);
    let showGrid = true;

    let undoStack = [];
    let redoStack = [];
    let dragState = null;

    const canvasEl = document.getElementById('cidCanvas');
    const rulerHEl = document.getElementById('cidRulerH');
    const rulerVEl = document.getElementById('cidRulerV');
    const marginBoxEl = document.getElementById('cidMarginBox');
    const guideVEl = document.getElementById('cidGuideV');
    const guideHEl = document.getElementById('cidGuideH');

    function deepClone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    function pxPerMm() {
        return BASE_PX_PER_MM * (zoomPct / 100);
    }

    function snapMm(val) {
        const step = Math.max(0.5, parseFloat(state.grid_step_mm || 2) || 2);
        return Math.round(val / step) * step;
    }

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function notify(msg, type = 'success') {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
        } else {
            alert(msg);
        }
    }

    function pushHistory() {
        undoStack.push(deepClone(state));
        if (undoStack.length > 50) undoStack.shift();
        redoStack = [];
    }

    function getSelected() {
        if (!selectedId || !Array.isArray(state.elements)) return null;
        return state.elements.find(e => e.id === selectedId) || null;
    }

    function renderRulers() {
        const scale = pxPerMm();
        const wMm = parseFloat(state.paper_width_mm || 210);
        const hMm = parseFloat(state.paper_height_mm || 297);
        const wPx = Math.round(wMm * scale);
        const hPx = Math.round(hMm * scale);
        const major = wMm <= 90 ? 10 : 20;

        if (rulerHEl) {
            rulerHEl.style.width = wPx + 'px';
            let ticks = '';
            for (let mm = 0; mm <= wMm; mm += 5) {
                const left = Math.round(mm * scale);
                const isMajor = (mm % major === 0);
                ticks += `<div style="position:absolute;left:${left}px;bottom:0;width:1px;height:${isMajor ? 10 : 5}px;background:#64748b;"></div>`;
                if (isMajor) {
                    ticks += `<span style="position:absolute;left:${left + 2}px;top:1px;">${mm}</span>`;
                }
            }
            rulerHEl.innerHTML = ticks;
        }
        if (rulerVEl) {
            rulerVEl.style.height = hPx + 'px';
            let ticks = '';
            for (let mm = 0; mm <= hMm; mm += 5) {
                const top = Math.round(mm * scale);
                const isMajor = (mm % major === 0);
                ticks += `<div style="position:absolute;top:${top}px;right:0;height:1px;width:${isMajor ? 10 : 5}px;background:#64748b;"></div>`;
                if (isMajor) {
                    ticks += `<span style="position:absolute;top:${top + 1}px;left:1px;font-size:8px;">${mm}</span>`;
                }
            }
            rulerVEl.innerHTML = ticks;
        }
    }

    function resolveSampleDisplay(el) {
        const fields = (INIT.sampleCtx && INIT.sampleCtx.fields) ? INIT.sampleCtx.fields : {};
        if (el.type === 'static_text') return el.text || 'Custom Text';
        if (el.type === 'page_number') return (el.prefix || '') + 'Page 1' + (el.suffix || '');
        const raw = fields[el.binding] || `{${el.binding || 'field'}}`;
        return (el.prefix || '') + raw + (el.suffix || '');
    }

    function buildSampleTablePreviewHtml(el, scale) {
        const tc = el.table_config || {};
        const cols = (Array.isArray(tc.columns) ? tc.columns : (INIT.tableColumnLibrary || [])).filter(c => c.visible);
        const visCols = cols.length ? cols : [
            { key: 'sr_no', label: '#', width_pct: 8, align: 'center' },
            { key: 'item_name', label: 'Item', width_pct: 48, align: 'left' },
            { key: 'quantity', label: 'Qty', width_pct: 14, align: 'center' },
            { key: 'rate', label: 'Rate', width_pct: 15, align: 'right' },
            { key: 'item_total', label: 'Total', width_pct: 15, align: 'right' }
        ];
        const sumW = visCols.reduce((a, c) => a + Math.max(1, parseFloat(c.width_pct || 10)), 0);
        const hdrFsPx = Math.max(6, (parseFloat(tc.header_font_size ?? 8.5) * 0.3528) * scale);
        const hdrFw = (tc.header_bold === undefined || tc.header_bold) ? '700' : '400';
        const hdrFst = tc.header_italic ? 'italic' : 'normal';
        const rowFsPx = Math.max(6, (parseFloat(tc.row_font_size ?? 8.5) * 0.3528) * scale);
        const rowFw = tc.row_bold ? '700' : '400';
        const rowFst = tc.row_italic ? 'italic' : 'normal';
        const rowCol = tc.row_color || '#0f172a';
        const padPx = Math.max(1.5, parseFloat(tc.cell_padding ?? 2) * scale);
        const bStyle = (tc.border_style || 'solid').toLowerCase();
        const bCol = tc.border_color || '#cbd5e1';
        const bWidthMm = (tc.border_width !== undefined && tc.border_width !== null && tc.border_width !== '') ? parseFloat(tc.border_width) : 0.3;
        const borderCss = (bStyle !== 'none' && bWidthMm > 0)
            ? `${Math.max(0.75, bWidthMm * scale).toFixed(2)}px ${bStyle} ${esc(bCol)}`
            : 'none';
        const items = (INIT.sampleCtx && Array.isArray(INIT.sampleCtx.items)) ? INIT.sampleCtx.items.slice(0, 4) : [];
        const layoutMode = (tc.layout_mode || 'standard').toLowerCase();

        if (layoutMode === 'thermal_compact') {
            const allCols = Array.isArray(tc.columns) ? tc.columns : [];
            const itemCol = allCols.find(c => c.key === 'item_name');
            const priceCol = allCols.find(c => c.key === 'item_total');
            const itemLbl = (itemCol && itemCol.label) ? itemCol.label : 'ITEM';
            const priceLbl = (priceCol && priceCol.label) ? priceCol.label : 'PRICE';
            const ruleCss = (bStyle !== 'none' && bWidthMm > 0)
                ? `${Math.max(0.75, bWidthMm * scale).toFixed(2)}px ${bStyle} ${esc(bCol)}`
                : '1px dashed #000000';
            const subFsPx = Math.max(5.5, rowFsPx * 0.88);

            let th = `<table style="width:100%;border-collapse:collapse;table-layout:fixed;font-family:'${esc(el.font_family || 'Courier New')}',monospace;border:none;pointer-events:none;">`;
            th += `<thead><tr>`;
            th += `<th style="width:68%;background:${esc(tc.header_bg || '#ffffff')};color:${esc(tc.header_color || '#000000')};font-size:${hdrFsPx}px;font-weight:${hdrFw};font-style:${hdrFst};padding:${padPx}px 0;text-align:left;border:none;border-top:${ruleCss};border-bottom:${ruleCss};">${esc(itemLbl)}</th>`;
            th += `<th style="width:32%;background:${esc(tc.header_bg || '#ffffff')};color:${esc(tc.header_color || '#000000')};font-size:${hdrFsPx}px;font-weight:${hdrFw};font-style:${hdrFst};padding:${padPx}px 0;text-align:right;border:none;border-top:${ruleCss};border-bottom:${ruleCss};">${esc(priceLbl)}</th>`;
            th += `</tr></thead><tbody>`;
            items.forEach(it => {
                const amt = Number(it.total_amount || 0).toFixed(2);
                const rate = Number(it.rate || 0).toFixed(2);
                const qty = it.quantity ?? 1;
                th += `<tr><td style="font-size:${rowFsPx}px;font-weight:${rowFw};font-style:${rowFst};color:${esc(rowCol)};text-align:left;padding:${padPx}px 2px 0 0;border:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(it.item_name || 'Sample Item')}</td>`;
                th += `<td style="font-size:${rowFsPx}px;font-weight:${rowFw};font-style:${rowFst};color:${esc(rowCol)};text-align:right;padding:${padPx}px 0 0 0;border:none;white-space:nowrap;">${esc(amt)}</td></tr>`;
                th += `<tr><td colspan="2" style="font-size:${subFsPx}px;color:#475569;text-align:left;padding:0 0 ${padPx}px ${Math.max(8, 3.5 * scale)}px;border:none;">${esc(String(qty))} x ${esc(rate)}</td></tr>`;
            });
            th += `</tbody></table>`;
            th += `<div style="position:absolute;bottom:2px;right:4px;font-size:8px;background:rgba(37,99,235,0.85);color:#fff;padding:1px 4px;border-radius:3px;pointer-events:none;">Thermal Compact (Auto-expands)</div>`;
            return th;
        }

        const isThermalTable = layoutMode === 'thermal_table';
        const tblBorderCss = isThermalTable ? 'none' : borderCss;
        const ruleCssTh = (bStyle !== 'none' && bWidthMm > 0)
            ? `${Math.max(0.75, bWidthMm * scale).toFixed(2)}px ${bStyle} ${esc(bCol)}`
            : '1px solid #000000';
        const thBorderCss = isThermalTable ? `border:none;border-top:${ruleCssTh};border-bottom:${ruleCssTh};` : `border:${borderCss};`;
        const tdBorderCss = isThermalTable ? 'border:none;' : `border:${borderCss};`;
        const tblBottomCss = isThermalTable ? `border-bottom:${ruleCssTh};` : '';
        const ffFb = (el.font_family === 'Courier New' || el.font_family === 'Consolas') ? 'monospace' : 'sans-serif';

        let html = `<table style="width:100%;border-collapse:collapse;table-layout:fixed;font-family:'${esc(el.font_family || 'Segoe UI')}',${ffFb};border:${tblBorderCss};${tblBottomCss}pointer-events:none;">`;
        html += '<thead><tr>';
        visCols.forEach(c => {
            const pct = ((Math.max(1, parseFloat(c.width_pct || 10)) / sumW) * 100).toFixed(1);
            html += `<th style="width:${pct}%;background:${esc(tc.header_bg || '#1e293b')};color:${esc(tc.header_color || '#ffffff')};font-size:${hdrFsPx}px;font-weight:${hdrFw};font-style:${hdrFst};padding:${padPx}px ${isThermalTable ? 1 : padPx}px;text-align:${esc(c.align || 'left')};${thBorderCss}overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(c.label)}</th>`;
        });
        html += '</tr></thead><tbody>';

        items.forEach((it, idx) => {
            const bg = (!isThermalTable && tc.striped_rows && idx % 2 === 1) ? '#f8fafc' : '#ffffff';
            html += `<tr style="background:${bg};">`;
            visCols.forEach(c => {
                let v = '';
                switch (c.key) {
                    case 'sr_no': v = String(idx + 1); break;
                    case 'item_name': v = it.item_name || 'Sample Item'; break;
                    case 'item_description': v = it.description || 'Details'; break;
                    case 'item_code': v = it.item_code || 'ITM-001'; break;
                    case 'hsn_sac': v = it.hsn_sac || '8471'; break;
                    case 'quantity': v = String(it.quantity ?? 1); break;
                    case 'unit': v = it.unit_name || 'PCS'; break;
                    case 'rate': v = Number(it.rate || 0).toFixed(2); break;
                    case 'discount_percent': v = Number(it.discount_percent || 0) + '%'; break;
                    case 'discount_amount': v = Number(it.discount_amount || 0).toFixed(2); break;
                    case 'taxable_amount': v = Number(it.taxable_amount || 0).toFixed(2); break;
                    case 'gst_percent': v = Number(it.gst_rate || 0) + '%'; break;
                    case 'cgst': v = Number(it.cgst_amount || 0).toFixed(2); break;
                    case 'sgst': v = Number(it.sgst_amount || 0).toFixed(2); break;
                    case 'igst': v = Number(it.igst_amount || 0).toFixed(2); break;
                    case 'item_total': v = Number(it.total_amount || 0).toFixed(2); break;
                }
                html += `<td style="font-size:${rowFsPx}px;font-weight:${rowFw};font-style:${rowFst};color:${esc(rowCol)};padding:${padPx}px ${isThermalTable ? 1 : padPx}px;text-align:${esc(c.align || 'left')};${tdBorderCss}overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${esc(v)}</td>`;
            });
            html += '</tr>';
        });
        html += '</tbody></table>';
        html += `<div style="position:absolute;bottom:2px;right:4px;font-size:9px;background:rgba(37,99,235,0.85);color:#fff;padding:1px 5px;border-radius:3px;pointer-events:none;">Dynamic Item Table (Auto-expands for all invoice items)</div>`;
        return html;
    }

    function renderCanvas() {
        if (!canvasEl) return;
        const scale = pxPerMm();
        const wMm = parseFloat(state.paper_width_mm || 210);
        const hMm = parseFloat(state.paper_height_mm || 297);
        const wPx = Math.round(wMm * scale);
        const hPx = Math.round(hMm * scale);

        canvasEl.style.width = wPx + 'px';
        canvasEl.style.height = hPx + 'px';
        canvasEl.style.backgroundColor = state.background_color || '#ffffff';
        const gridPx = Math.max(4, (parseFloat(state.grid_step_mm || 2) || 2) * scale);
        canvasEl.style.backgroundSize = `${gridPx}px ${gridPx}px`;
        canvasEl.classList.toggle('show-grid', showGrid);

        // Margin outline
        if (marginBoxEl && state.margins) {
            const m = state.margins;
            marginBoxEl.style.top = (parseFloat(m.top || 0) * scale) + 'px';
            marginBoxEl.style.left = (parseFloat(m.left || 0) * scale) + 'px';
            marginBoxEl.style.right = (parseFloat(m.right || 0) * scale) + 'px';
            marginBoxEl.style.bottom = (parseFloat(m.bottom || 0) * scale) + 'px';
        }

        renderRulers();

        // Remove old nodes
        canvasEl.querySelectorAll('.cid-node').forEach(n => n.remove());

        const els = (state.elements || []).slice().sort((a, b) => (a.z_index || 1) - (b.z_index || 1));
        els.forEach(el => {
            const node = document.createElement('div');
            node.className = 'cid-node' + (el.id === selectedId ? ' selected' : '') + (el.visible === false ? ' node-hidden' : '');
            node.dataset.id = el.id;
            node.style.left = (parseFloat(el.x_mm || 0) * scale) + 'px';
            node.style.top = (parseFloat(el.y_mm || 0) * scale) + 'px';
            node.style.width = Math.max(4, parseFloat(el.w_mm || 20) * scale) + 'px';
            node.style.height = Math.max(4, parseFloat(el.h_mm || 6) * scale) + 'px';
            node.style.zIndex = String(el.z_index || 2);

            if (el.type === 'line_h') {
                const lbw = (el.border_width !== undefined && el.border_width !== null && el.border_width !== '') ? parseFloat(el.border_width) : 0.4;
                node.style.border = 'none';
                node.style.borderTop = (el.border_style === 'none' || lbw <= 0)
                    ? 'none'
                    : `${Math.max(0.75, lbw * scale).toFixed(2)}px ${el.border_style || 'solid'} ${el.border_color || '#0f172a'}`;
            } else if (el.type === 'line_v') {
                const lbw = (el.border_width !== undefined && el.border_width !== null && el.border_width !== '') ? parseFloat(el.border_width) : 0.4;
                node.style.border = 'none';
                node.style.borderLeft = (el.border_style === 'none' || lbw <= 0)
                    ? 'none'
                    : `${Math.max(0.75, lbw * scale).toFixed(2)}px ${el.border_style || 'solid'} ${el.border_color || '#0f172a'}`;
            } else {
                node.style.backgroundColor = el.bg_transparent === false ? (el.bg_color || '#ffffff') : 'transparent';
                const ebw = parseFloat(el.border_width || 0);
                if (el.border_style && el.border_style !== 'none' && ebw > 0) {
                    node.style.border = `${Math.max(0.75, ebw * scale).toFixed(2)}px ${el.border_style} ${el.border_color || '#94a3b8'}`;
                } else {
                    node.style.border = 'none';
                }
                if (parseFloat(el.border_radius || 0) > 0) {
                    node.style.borderRadius = (parseFloat(el.border_radius) * scale) + 'px';
                }
                if (parseFloat(el.padding || 0) > 0) {
                    node.style.padding = (parseFloat(el.padding) * scale) + 'px';
                }
            }

            if (el.type === 'item_table') {
                node.innerHTML = buildSampleTablePreviewHtml(el, scale);
            } else if (el.type === 'company_logo') {
                const logoUrl = INIT.sampleCtx?.logo_url || '';
                node.innerHTML = logoUrl
                    ? `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;pointer-events:none;"><img src="${esc(logoUrl)}" style="max-width:100%;max-height:100%;object-fit:contain;"></div>`
                    : `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:#f1f5f9;color:#64748b;font-size:10px;pointer-events:none;"><i class="bi bi-image me-1"></i>Company Logo</div>`;
            } else if (el.type === 'signature') {
                const sigUrl = INIT.sampleCtx?.signature_url || '';
                node.innerHTML = sigUrl
                    ? `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;pointer-events:none;"><img src="${esc(sigUrl)}" style="max-width:100%;max-height:100%;object-fit:contain;"></div>`
                    : `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#64748b;font-size:10px;pointer-events:none;"><i class="bi bi-pen me-1"></i>Digital Signature</div>`;
            } else if (el.type === 'image') {
                node.innerHTML = el.image_data
                    ? `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;pointer-events:none;"><img src="${esc(el.image_data)}" style="max-width:100%;max-height:100%;object-fit:contain;"></div>`
                    : `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:#fef3c7;color:#92400e;font-size:10px;pointer-events:none;"><i class="bi bi-stamp me-1"></i>Upload Image</div>`;
            } else if (el.type === 'upi_qr' || el.type === 'qr_code') {
                node.innerHTML = `<div style="width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;background:#f8fafc;border:1px solid #cbd5e1;color:#0f172a;font-size:9px;pointer-events:none;"><i class="bi bi-qr-code fs-4"></i><span>${el.type === 'upi_qr' ? 'UPI QR' : 'QR Code'}</span></div>`;
            } else if (el.type !== 'line_h' && el.type !== 'line_v' && el.type !== 'rectangle') {
                const fsPx = Math.max(7, (parseFloat(el.font_size || 9) * 0.3528) * scale);
                const justify = el.align === 'center' ? 'center' : (el.align === 'right' ? 'flex-end' : 'flex-start');
                const alignItems = el.valign === 'middle' ? 'center' : (el.valign === 'bottom' ? 'flex-end' : 'flex-start');
                const wrapCss = el.wrap ? 'white-space:pre-wrap;word-break:break-word;' : 'white-space:nowrap;text-overflow:ellipsis;';
                node.style.display = 'flex';
                node.style.alignItems = alignItems;
                node.style.justifyContent = justify;
                node.style.fontFamily = `'${el.font_family || 'Segoe UI'}', sans-serif`;
                node.style.fontSize = fsPx + 'px';
                node.style.fontWeight = el.bold ? '700' : '400';
                node.style.fontStyle = el.italic ? 'italic' : 'normal';
                node.style.textDecoration = el.underline ? 'underline' : 'none';
                node.style.color = el.color || '#0f172a';
                node.style.textAlign = el.align || 'left';
                node.innerHTML = `<span style="width:100%;overflow:hidden;pointer-events:none;${wrapCss}">${esc(resolveSampleDisplay(el))}</span>`;
            }

            const handle = document.createElement('div');
            handle.className = 'cid-resize-se';
            node.appendChild(handle);
            canvasEl.appendChild(node);
        });

        const zLbl = document.getElementById('cidZoomLabel');
        if (zLbl) zLbl.textContent = zoomPct + '%';
    }

    function syncPropertiesPanel() {
        const el = getSelected();
        const pageProps = document.getElementById('cidPageProps');
        const elProps = document.getElementById('cidElementProps');
        const badge = document.getElementById('cidPropBadge');

        if (!el) {
            pageProps?.classList.remove('d-none');
            elProps?.classList.add('d-none');
            if (badge) badge.textContent = 'Page';
            document.getElementById('cidMarginTop').value = state.margins?.top ?? 8;
            document.getElementById('cidMarginBottom').value = state.margins?.bottom ?? 8;
            document.getElementById('cidMarginLeft').value = state.margins?.left ?? 8;
            document.getElementById('cidMarginRight').value = state.margins?.right ?? 8;
            document.getElementById('cidPageBg').value = state.background_color || '#ffffff';
            document.getElementById('cidGridStep').value = String(state.grid_step_mm ?? 2);
            return;
        }

        pageProps?.classList.add('d-none');
        elProps?.classList.remove('d-none');
        if (badge) badge.textContent = el.type.replace('_', ' ').toUpperCase();

        document.getElementById('cidPropBindingWrap').classList.toggle('d-none', el.type !== 'field');
        document.getElementById('cidPropStaticTextWrap').classList.toggle('d-none', el.type !== 'static_text');
        const showAffix = (el.type === 'field' || el.type === 'page_number');
        document.getElementById('cidPropPrefixWrap').classList.toggle('d-none', !showAffix);
        document.getElementById('cidPropSuffixWrap').classList.toggle('d-none', !showAffix);
        document.getElementById('cidPropQrWrap').classList.toggle('d-none', el.type !== 'qr_code');
        document.getElementById('cidPropImageWrap').classList.toggle('d-none', el.type !== 'image');

        const isTextual = ['field', 'static_text', 'page_number'].includes(el.type);
        document.getElementById('cidPropTypoSection').classList.toggle('d-none', !isTextual);
        document.getElementById('cidPropAppearSection').classList.toggle('d-none', el.type === 'item_table');
        document.getElementById('cidPropTableSection').classList.toggle('d-none', el.type !== 'item_table');

        if (el.type === 'field') document.getElementById('propCidBinding').value = el.binding || 'company.name';
        if (el.type === 'static_text') document.getElementById('propCidText').value = el.text || '';
        document.getElementById('propCidPrefix').value = el.prefix || '';
        document.getElementById('propCidSuffix').value = el.suffix || '';
        if (el.type === 'qr_code') document.getElementById('propCidQrVal').value = el.qr_value || '';

        document.getElementById('propCidX').value = el.x_mm ?? 0;
        document.getElementById('propCidY').value = el.y_mm ?? 0;
        document.getElementById('propCidW').value = el.w_mm ?? 20;
        document.getElementById('propCidH').value = el.h_mm ?? 6;
        document.getElementById('propCidVisible').checked = el.visible !== false;

        document.getElementById('propCidFont').value = el.font_family || 'Segoe UI';
        document.getElementById('propCidFontSize').value = el.font_size ?? 9;
        document.getElementById('propCidAlign').value = el.align || 'left';
        document.getElementById('propCidValign').value = el.valign || 'top';
        document.getElementById('propCidBold').checked = !!el.bold;
        document.getElementById('propCidItalic').checked = !!el.italic;
        document.getElementById('propCidUnderline').checked = !!el.underline;
        document.getElementById('propCidWrap').checked = !!el.wrap;

        document.getElementById('propCidColor').value = el.color || '#0f172a';
        document.getElementById('propCidBg').value = el.bg_color || '#ffffff';
        document.getElementById('propCidBgTrans').checked = el.bg_transparent !== false;
        document.getElementById('propCidBorderStyle').value = el.border_style || 'none';
        document.getElementById('propCidBorderW').value = el.border_width ?? 0;
        document.getElementById('propCidBorderCol').value = el.border_color || '#94a3b8';
        document.getElementById('propCidPadding').value = el.padding ?? 0;
        document.getElementById('propCidRadius').value = el.border_radius ?? 0;

        if (el.type === 'item_table') {
            renderTableProperties(el);
        }
    }

    function renderTableProperties(el) {
        if (!el.table_config) {
            el.table_config = {
                header_bg: '#1e293b', header_color: '#ffffff', header_font_size: 8.5,
                header_bold: true, header_italic: false,
                row_font_size: 8.5, row_bold: false, row_italic: false, row_color: '#0f172a',
                border_style: 'solid', border_color: '#cbd5e1', border_width: 0.3,
                cell_padding: 2, striped_rows: true,
                repeat_header: true, number_format: 'indian',
                columns: deepClone(INIT.tableColumnLibrary || [])
            };
        }
        const tc = el.table_config;
        const layoutSel = document.getElementById('propTblLayout');
        if (layoutSel) layoutSel.value = tc.layout_mode || 'standard';
        document.getElementById('propTblFont').value = el.font_family || 'Segoe UI';
        document.getElementById('propTblHdrBg').value = tc.header_bg || '#1e293b';
        document.getElementById('propTblHdrCol').value = tc.header_color || '#ffffff';
        document.getElementById('propTblHdrFs').value = tc.header_font_size ?? 8.5;
        document.getElementById('propTblHdrBold').checked = tc.header_bold !== false;
        document.getElementById('propTblHdrItalic').checked = !!tc.header_italic;
        document.getElementById('propTblRowFs').value = tc.row_font_size ?? 8.5;
        document.getElementById('propTblRowCol').value = tc.row_color || '#0f172a';
        document.getElementById('propTblRowBold').checked = !!tc.row_bold;
        document.getElementById('propTblRowItalic').checked = !!tc.row_italic;
        document.getElementById('propTblBorderStyle').value = tc.border_style || 'solid';
        document.getElementById('propTblBorderW').value = (tc.border_width !== undefined && tc.border_width !== null) ? tc.border_width : 0.3;
        document.getElementById('propTblBorderCol').value = tc.border_color || '#cbd5e1';
        document.getElementById('propTblPad').value = tc.cell_padding ?? 2;
        document.getElementById('propTblNumFmt').value = tc.number_format || 'indian';
        document.getElementById('propTblStriped').checked = !!tc.striped_rows;
        document.getElementById('propTblRepeatHdr').checked = tc.repeat_header !== false;

        const list = document.getElementById('cidTblColsList');
        if (!list) return;
        list.innerHTML = (tc.columns || []).map((c, idx) => `
            <div class="cid-col-row" data-col-idx="${idx}">
                <input type="checkbox" class="form-check-input cid-col-vis mt-0" ${c.visible ? 'checked' : ''} title="Show/Hide Column">
                <input type="text" class="form-control form-control-sm py-0 px-1 cid-col-lbl" value="${esc(c.label)}" style="font-size:0.72rem;">
                <input type="number" class="form-control form-control-sm py-0 px-1 text-end cid-col-w" value="${c.width_pct}" min="3" max="70" step="1" title="Width %" style="font-size:0.72rem;">
                <select class="form-select form-select-sm py-0 px-1 cid-col-al" style="font-size:0.7rem;">
                    <option value="left" ${c.align === 'left' ? 'selected' : ''}>L</option>
                    <option value="center" ${c.align === 'center' ? 'selected' : ''}>C</option>
                    <option value="right" ${c.align === 'right' ? 'selected' : ''}>R</option>
                </select>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary py-0 px-1 cid-col-up" title="Move Up" ${idx === 0 ? 'disabled' : ''}><i class="bi bi-arrow-up" style="font-size:0.65rem;"></i></button>
                    <button type="button" class="btn btn-outline-secondary py-0 px-1 cid-col-dn" title="Move Down" ${idx === tc.columns.length - 1 ? 'disabled' : ''}><i class="bi bi-arrow-down" style="font-size:0.65rem;"></i></button>
                </div>
            </div>
        `).join('');
    }

    function createElementFromSpec(spec, dropXMm = null, dropYMm = null) {
        pushHistory();
        const m = state.margins || { top: 8, left: 8, right: 8, bottom: 8 };
        const maxW = Math.max(10, parseFloat(state.paper_width_mm || 210) - parseFloat(m.left || 0) - parseFloat(m.right || 0));
        const type = spec.el_type || 'field';
        const defW = Math.min(maxW, parseFloat(spec.default_w || 55));
        const defH = parseFloat(spec.default_h || 6.5);
        const x = dropXMm !== null ? snapMm(Math.max(0, Math.min(state.paper_width_mm - defW, dropXMm))) : parseFloat(m.left || 8);
        const y = dropYMm !== null ? snapMm(Math.max(0, Math.min(state.paper_height_mm - defH, dropYMm))) : snapMm(parseFloat(m.top || 8) + ((state.elements.length % 10) * 8));

        const maxZ = (state.elements || []).reduce((mx, e) => Math.max(mx, e.z_index || 1), 1);
        const newEl = {
            id: 'el_' + Date.now() + '_' + Math.floor(Math.random() * 999),
            type: type,
            binding: spec.key || '',
            text: type === 'static_text' ? 'Custom Label' : '',
            prefix: spec.prefix || '',
            suffix: '',
            x_mm: x,
            y_mm: y,
            w_mm: defW,
            h_mm: defH,
            z_index: maxZ + 1,
            visible: true,
            font_family: state.is_thermal ? 'Courier New' : 'Segoe UI',
            font_size: spec.font_size || (state.is_thermal ? 8.5 : 9),
            bold: !!spec.bold,
            italic: false,
            underline: false,
            align: spec.align || 'left',
            valign: 'top',
            wrap: !!spec.wrap,
            color: '#0f172a',
            bg_color: '#ffffff',
            bg_transparent: true,
            border_style: (type === 'line_h' || type === 'line_v' || type === 'rectangle') ? 'solid' : 'none',
            border_color: (type === 'line_h' || type === 'line_v') ? '#0f172a' : '#94a3b8',
            border_width: (type === 'line_h' || type === 'line_v' || type === 'rectangle') ? 0.4 : 0,
            border_radius: 0,
            padding: 0,
            margin: 0
        };
        if (type === 'item_table') {
            newEl.table_config = {
                header_bg: '#1e293b', header_color: '#ffffff', header_font_size: 8.5, row_font_size: 8.5,
                border_color: '#cbd5e1', border_width: 0.3, cell_padding: 2.0, striped_rows: true,
                repeat_header: true, number_format: 'indian',
                columns: deepClone(INIT.tableColumnLibrary || [])
            };
        }
        state.elements.push(newEl);
        selectedId = newEl.id;
        renderCanvas();
        syncPropertiesPanel();
    }

    // Left Library Drag & Click
    const libEl = document.getElementById('cidElementsLibrary');
    if (libEl) {
        libEl.addEventListener('dragstart', e => {
            const item = e.target.closest('.cid-lib-item');
            if (!item) return;
            e.dataTransfer.setData('application/x-myslip-el', item.dataset.elSpec || '{}');
            e.dataTransfer.effectAllowed = 'copy';
        });
        libEl.addEventListener('click', e => {
            const item = e.target.closest('.cid-lib-item');
            if (!item) return;
            try {
                const spec = JSON.parse(item.dataset.elSpec || '{}');
                createElementFromSpec(spec);
            } catch (err) {}
        });
    }

    // Library search filter
    document.getElementById('cidLibSearch')?.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('#cidElementsLibrary .cid-lib-item').forEach(it => {
            const match = !q || (it.dataset.search || '').includes(q);
            it.classList.toggle('d-none', !match);
        });
        document.querySelectorAll('#cidElementsLibrary .cid-lib-group').forEach(g => {
            const anyVis = g.querySelector('.cid-lib-item:not(.d-none)');
            g.classList.toggle('d-none', !anyVis);
        });
    });

    // Drop onto Canvas
    if (canvasEl) {
        canvasEl.addEventListener('dragover', e => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'copy';
            canvasEl.classList.add('drag-over');
        });
        canvasEl.addEventListener('dragleave', () => canvasEl.classList.remove('drag-over'));
        canvasEl.addEventListener('drop', e => {
            e.preventDefault();
            canvasEl.classList.remove('drag-over');
            const raw = e.dataTransfer.getData('application/x-myslip-el');
            if (!raw) return;
            try {
                const spec = JSON.parse(raw);
                const rect = canvasEl.getBoundingClientRect();
                const scale = pxPerMm();
                const xMm = (e.clientX - rect.left) / scale;
                const yMm = (e.clientY - rect.top) / scale;
                createElementFromSpec(spec, xMm, yMm);
            } catch (err) {}
        });

        // Select / Drag Move / Corner Resize on Canvas
        canvasEl.addEventListener('mousedown', e => {
            const node = e.target.closest('.cid-node');
            if (!node) {
                selectedId = null;
                renderCanvas();
                syncPropertiesPanel();
                return;
            }
            const id = node.dataset.id;
            selectedId = id;
            const el = getSelected();
            if (!el) return;
            const isResize = e.target.classList.contains('cid-resize-se');
            pushHistory();
            dragState = {
                mode: isResize ? 'resize' : 'move',
                id,
                startX: e.clientX,
                startY: e.clientY,
                origX: parseFloat(el.x_mm || 0),
                origY: parseFloat(el.y_mm || 0),
                origW: parseFloat(el.w_mm || 20),
                origH: parseFloat(el.h_mm || 6)
            };
            renderCanvas();
            syncPropertiesPanel();
            e.preventDefault();
        });
    }

    document.addEventListener('mousemove', e => {
        if (!dragState) return;
        const el = (state.elements || []).find(item => item.id === dragState.id);
        if (!el) return;
        const scale = pxPerMm();
        const dxMm = (e.clientX - dragState.startX) / scale;
        const dyMm = (e.clientY - dragState.startY) / scale;

        if (dragState.mode === 'move') {
            let nx = snapMm(dragState.origX + dxMm);
            let ny = snapMm(dragState.origY + dyMm);
            nx = Math.max(0, Math.min(state.paper_width_mm - el.w_mm, nx));
            ny = Math.max(0, Math.min(state.paper_height_mm - el.h_mm, ny));

            // Center alignment snap guide
            const centerX = state.paper_width_mm / 2;
            const elCenter = nx + (el.w_mm / 2);
            if (Math.abs(elCenter - centerX) <= 1.5) {
                nx = Math.round((centerX - el.w_mm / 2) * 10) / 10;
                if (guideVEl) { guideVEl.style.left = (centerX * scale) + 'px'; guideVEl.style.display = 'block'; }
            } else if (guideVEl) {
                guideVEl.style.display = 'none';
            }

            el.x_mm = Math.round(nx * 100) / 100;
            el.y_mm = Math.round(ny * 100) / 100;
        } else {
            let nw = snapMm(dragState.origW + dxMm);
            let nh = snapMm(dragState.origH + dyMm);
            el.w_mm = Math.round(Math.max(el.type === 'line_v' ? 0.5 : 4, Math.min(state.paper_width_mm - el.x_mm, nw)) * 100) / 100;
            el.h_mm = Math.round(Math.max(el.type === 'line_h' ? 0.5 : 3, Math.min(state.paper_height_mm - el.y_mm, nh)) * 100) / 100;
        }
        renderCanvas();
        syncPropertiesPanel();
    });

    document.addEventListener('mouseup', () => {
        if (!dragState) return;
        dragState = null;
        if (guideVEl) guideVEl.style.display = 'none';
        if (guideHEl) guideHEl.style.display = 'none';
    });

    // Paper & Page Property Bindings
    document.getElementById('cidPaperFormat')?.addEventListener('change', function () {
        const key = this.value;
        const p = INIT.paperPresets && INIT.paperPresets[key];
        if (!p) return;
        pushHistory();
        state.paper_format = key;
        if (key !== 'custom') {
            state.paper_width_mm = p.width_mm;
            state.paper_height_mm = p.height_mm;
            state.orientation = p.orientation;
            state.is_thermal = !!p.is_thermal;
            state.margins = deepClone(p.margins);
            document.getElementById('cidPaperW').value = p.width_mm;
            document.getElementById('cidPaperH').value = p.height_mm;
            document.getElementById('cidIsThermal').checked = !!p.is_thermal;
            zoomPct = p.is_thermal ? 140 : (p.width_mm > 220 ? 80 : 100);
        }
        renderCanvas();
        syncPropertiesPanel();
    });

    function syncPaperDimsFromInputs() {
        pushHistory();
        const w = Math.max(40, Math.min(420, parseFloat(document.getElementById('cidPaperW').value || 210) || 210));
        const h = Math.max(40, Math.min(600, parseFloat(document.getElementById('cidPaperH').value || 297) || 297));
        state.paper_width_mm = w;
        state.paper_height_mm = h;
        state.orientation = w > h ? 'landscape' : 'portrait';
        state.is_thermal = !!document.getElementById('cidIsThermal').checked;
        state.paper_format = 'custom';
        document.getElementById('cidPaperFormat').value = 'custom';
        renderCanvas();
    }
    document.getElementById('cidPaperW')?.addEventListener('change', syncPaperDimsFromInputs);
    document.getElementById('cidPaperH')?.addEventListener('change', syncPaperDimsFromInputs);
    document.getElementById('cidIsThermal')?.addEventListener('change', () => {
        pushHistory();
        state.is_thermal = !!document.getElementById('cidIsThermal').checked;
        renderCanvas();
    });

    ['Top', 'Bottom', 'Left', 'Right'].forEach(side => {
        document.getElementById('cidMargin' + side)?.addEventListener('change', function () {
            pushHistory();
            if (!state.margins) state.margins = { top: 8, right: 8, bottom: 8, left: 8 };
            state.margins[side.toLowerCase()] = Math.max(0, Math.min(50, parseFloat(this.value || 0) || 0));
            renderCanvas();
        });
    });
    document.getElementById('cidPageBg')?.addEventListener('input', function () {
        state.background_color = this.value;
        renderCanvas();
    });
    document.getElementById('cidGridStep')?.addEventListener('change', function () {
        state.grid_step_mm = parseFloat(this.value || 2) || 2;
        renderCanvas();
    });

    // Element Property Bindings
    function bindProp(id, evt, handler) {
        document.getElementById(id)?.addEventListener(evt, function () {
            const el = getSelected();
            if (!el) return;
            handler(el, this);
            renderCanvas();
        });
    }
    bindProp('propCidBinding', 'change', (el, inp) => { el.binding = inp.value; });
    bindProp('propCidText', 'input', (el, inp) => { el.text = inp.value; });
    bindProp('propCidPrefix', 'input', (el, inp) => { el.prefix = inp.value; });
    bindProp('propCidSuffix', 'input', (el, inp) => { el.suffix = inp.value; });
    bindProp('propCidQrVal', 'input', (el, inp) => { el.qr_value = inp.value; });
    bindProp('propCidX', 'input', (el, inp) => { el.x_mm = Math.max(0, parseFloat(inp.value || 0) || 0); });
    bindProp('propCidY', 'input', (el, inp) => { el.y_mm = Math.max(0, parseFloat(inp.value || 0) || 0); });
    bindProp('propCidW', 'input', (el, inp) => { el.w_mm = Math.max(0.5, parseFloat(inp.value || 10) || 10); });
    bindProp('propCidH', 'input', (el, inp) => { el.h_mm = Math.max(0.5, parseFloat(inp.value || 5) || 5); });
    bindProp('propCidVisible', 'change', (el, inp) => { el.visible = inp.checked; });
    bindProp('propCidFont', 'change', (el, inp) => { el.font_family = inp.value; });
    bindProp('propCidFontSize', 'input', (el, inp) => { el.font_size = Math.max(5, Math.min(48, parseFloat(inp.value || 9) || 9)); });
    bindProp('propCidAlign', 'change', (el, inp) => { el.align = inp.value; });
    bindProp('propCidValign', 'change', (el, inp) => { el.valign = inp.value; });
    bindProp('propCidBold', 'change', (el, inp) => { el.bold = inp.checked; });
    bindProp('propCidItalic', 'change', (el, inp) => { el.italic = inp.checked; });
    bindProp('propCidUnderline', 'change', (el, inp) => { el.underline = inp.checked; });
    bindProp('propCidWrap', 'change', (el, inp) => { el.wrap = inp.checked; });
    bindProp('propCidColor', 'input', (el, inp) => { el.color = inp.value; });
    bindProp('propCidBg', 'input', (el, inp) => { el.bg_color = inp.value; el.bg_transparent = false; document.getElementById('propCidBgTrans').checked = false; });
    bindProp('propCidBgTrans', 'change', (el, inp) => { el.bg_transparent = inp.checked; });
    bindProp('propCidBorderStyle', 'change', (el, inp) => {
        el.border_style = inp.value;
        if (inp.value !== 'none' && (!el.border_width || parseFloat(el.border_width) <= 0)) {
            el.border_width = 0.3;
            document.getElementById('propCidBorderW').value = 0.3;
        }
    });
    const onElBorderWidth = (el, inp) => {
        const val = parseFloat(inp.value);
        el.border_width = isNaN(val) ? 0 : Math.max(0, Math.min(5, val));
        if (el.border_width > 0 && (!el.border_style || el.border_style === 'none')) {
            el.border_style = 'solid';
            document.getElementById('propCidBorderStyle').value = 'solid';
        }
    };
    bindProp('propCidBorderW', 'input', onElBorderWidth);
    bindProp('propCidBorderW', 'change', onElBorderWidth);
    bindProp('propCidBorderCol', 'input', (el, inp) => {
        el.border_color = inp.value;
        if (!el.border_style || el.border_style === 'none') {
            el.border_style = 'solid';
            document.getElementById('propCidBorderStyle').value = 'solid';
            if (!el.border_width || parseFloat(el.border_width) <= 0) {
                el.border_width = 0.3;
                document.getElementById('propCidBorderW').value = 0.3;
            }
        }
    });
    bindProp('propCidPadding', 'input', (el, inp) => { const v = parseFloat(inp.value); el.padding = isNaN(v) ? 0 : Math.max(0, v); });
    bindProp('propCidRadius', 'input', (el, inp) => { const v = parseFloat(inp.value); el.border_radius = isNaN(v) ? 0 : Math.max(0, v); });

    // Custom Image / Stamp Upload (safe client-side raster data URI)
    document.getElementById('propCidImageUpload')?.addEventListener('change', function () {
        const el = getSelected();
        const file = this.files && this.files[0];
        if (!el || el.type !== 'image' || !file) return;
        if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
            notify('Only PNG, JPEG, or WebP images are supported.', 'warning');
            return;
        }
        if (file.size > 524288) {
            notify('Image exceeds 512 KB limit. Please resize or compress it first.', 'warning');
            return;
        }
        const reader = new FileReader();
        reader.onload = () => {
            pushHistory();
            el.image_data = String(reader.result || '');
            renderCanvas();
        };
        reader.readAsDataURL(file);
    });

    // Item Table Config Bindings
    function bindTblProp(id, evt, handler) {
        document.getElementById(id)?.addEventListener(evt, function () {
            const el = getSelected();
            if (!el || el.type !== 'item_table' || !el.table_config) return;
            handler(el.table_config, this, el);
            renderCanvas();
        });
    }
    bindTblProp('propTblLayout', 'change', (tc, inp) => { tc.layout_mode = inp.value; });
    bindTblProp('propTblFont', 'change', (tc, inp, el) => { el.font_family = inp.value; });
    bindTblProp('propTblHdrBg', 'input', (tc, inp) => { tc.header_bg = inp.value; });
    bindTblProp('propTblHdrCol', 'input', (tc, inp) => { tc.header_color = inp.value; });
    bindTblProp('propTblHdrBold', 'change', (tc, inp) => { tc.header_bold = inp.checked; });
    bindTblProp('propTblHdrItalic', 'change', (tc, inp) => { tc.header_italic = inp.checked; });
    const onTblHdrFs = (tc, inp) => { const v = parseFloat(inp.value); if (!isNaN(v)) tc.header_font_size = Math.max(5, Math.min(24, v)); };
    bindTblProp('propTblHdrFs', 'input', onTblHdrFs);
    bindTblProp('propTblHdrFs', 'change', onTblHdrFs);
    bindTblProp('propTblRowCol', 'input', (tc, inp) => { tc.row_color = inp.value; });
    bindTblProp('propTblRowBold', 'change', (tc, inp) => { tc.row_bold = inp.checked; });
    bindTblProp('propTblRowItalic', 'change', (tc, inp) => { tc.row_italic = inp.checked; });
    const onTblRowFs = (tc, inp) => { const v = parseFloat(inp.value); if (!isNaN(v)) tc.row_font_size = Math.max(5, Math.min(24, v)); };
    bindTblProp('propTblRowFs', 'input', onTblRowFs);
    bindTblProp('propTblRowFs', 'change', onTblRowFs);
    bindTblProp('propTblBorderStyle', 'change', (tc, inp) => {
        tc.border_style = inp.value;
        if (inp.value !== 'none' && (!tc.border_width || parseFloat(tc.border_width) <= 0)) {
            tc.border_width = 0.3;
            document.getElementById('propTblBorderW').value = 0.3;
        }
    });
    const onTblBorderW = (tc, inp) => {
        const v = parseFloat(inp.value);
        tc.border_width = isNaN(v) ? 0 : Math.max(0, Math.min(3, v));
        if (tc.border_width > 0 && tc.border_style === 'none') {
            tc.border_style = 'solid';
            document.getElementById('propTblBorderStyle').value = 'solid';
        }
    };
    bindTblProp('propTblBorderW', 'input', onTblBorderW);
    bindTblProp('propTblBorderW', 'change', onTblBorderW);
    bindTblProp('propTblBorderCol', 'input', (tc, inp) => {
        tc.border_color = inp.value;
        if (tc.border_style === 'none') {
            tc.border_style = 'solid';
            document.getElementById('propTblBorderStyle').value = 'solid';
            if (!tc.border_width || parseFloat(tc.border_width) <= 0) {
                tc.border_width = 0.3;
                document.getElementById('propTblBorderW').value = 0.3;
            }
        }
    });
    const onTblPad = (tc, inp) => { const v = parseFloat(inp.value); if (!isNaN(v)) tc.cell_padding = Math.max(0.5, Math.min(6, v)); };
    bindTblProp('propTblPad', 'input', onTblPad);
    bindTblProp('propTblPad', 'change', onTblPad);
    bindTblProp('propTblNumFmt', 'change', (tc, inp) => { tc.number_format = inp.value; });
    bindTblProp('propTblStriped', 'change', (tc, inp) => { tc.striped_rows = inp.checked; });
    bindTblProp('propTblRepeatHdr', 'change', (tc, inp) => { tc.repeat_header = inp.checked; });

    const tblColsList = document.getElementById('cidTblColsList');
    if (tblColsList) {
        tblColsList.addEventListener('input', e => {
            const row = e.target.closest('.cid-col-row');
            const el = getSelected();
            if (!row || !el || el.type !== 'item_table') return;
            const idx = parseInt(row.dataset.colIdx, 10);
            const col = el.table_config.columns[idx];
            if (!col) return;
            if (e.target.classList.contains('cid-col-lbl')) col.label = e.target.value;
            if (e.target.classList.contains('cid-col-w')) col.width_pct = Math.max(3, Math.min(70, parseFloat(e.target.value || 10) || 10));
            renderCanvas();
        });
        tblColsList.addEventListener('change', e => {
            const row = e.target.closest('.cid-col-row');
            const el = getSelected();
            if (!row || !el || el.type !== 'item_table') return;
            const idx = parseInt(row.dataset.colIdx, 10);
            const col = el.table_config.columns[idx];
            if (!col) return;
            if (e.target.classList.contains('cid-col-vis')) col.visible = e.target.checked;
            if (e.target.classList.contains('cid-col-al')) col.align = e.target.value;
            renderCanvas();
        });
        tblColsList.addEventListener('click', e => {
            const up = e.target.closest('.cid-col-up');
            const dn = e.target.closest('.cid-col-dn');
            if (!up && !dn) return;
            const row = e.target.closest('.cid-col-row');
            const el = getSelected();
            if (!row || !el || el.type !== 'item_table') return;
            const idx = parseInt(row.dataset.colIdx, 10);
            const cols = el.table_config.columns;
            const swap = up ? idx - 1 : idx + 1;
            if (swap < 0 || swap >= cols.length) return;
            pushHistory();
            [cols[idx], cols[swap]] = [cols[swap], cols[idx]];
            renderTableProperties(el);
            renderCanvas();
        });
    }

    // Toolbar Actions: Undo, Redo, Align, Layer, Duplicate, Delete, Zoom, Grid
    function doUndo() {
        if (!undoStack.length) return;
        redoStack.push(deepClone(state));
        state = undoStack.pop();
        renderCanvas();
        syncPropertiesPanel();
    }
    function doRedo() {
        if (!redoStack.length) return;
        undoStack.push(deepClone(state));
        state = redoStack.pop();
        renderCanvas();
        syncPropertiesPanel();
    }
    function doDuplicateSelected() {
        const el = getSelected();
        if (!el) return;
        pushHistory();
        const copy = deepClone(el);
        copy.id = 'el_' + Date.now() + '_' + Math.floor(Math.random() * 999);
        copy.x_mm = Math.min(state.paper_width_mm - copy.w_mm, (copy.x_mm || 0) + 4);
        copy.y_mm = Math.min(state.paper_height_mm - copy.h_mm, (copy.y_mm || 0) + 4);
        copy.z_index = (copy.z_index || 1) + 1;
        state.elements.push(copy);
        selectedId = copy.id;
        renderCanvas();
        syncPropertiesPanel();
    }
    function doDeleteSelected() {
        if (!selectedId) return;
        pushHistory();
        state.elements = (state.elements || []).filter(e => e.id !== selectedId);
        selectedId = null;
        renderCanvas();
        syncPropertiesPanel();
    }

    document.getElementById('btnCidUndo')?.addEventListener('click', doUndo);
    document.getElementById('btnCidRedo')?.addEventListener('click', doRedo);
    document.getElementById('btnCidDupEl')?.addEventListener('click', doDuplicateSelected);
    document.getElementById('btnCidDelEl')?.addEventListener('click', doDeleteSelected);
    document.getElementById('btnCidAlignLeft')?.addEventListener('click', () => {
        const el = getSelected(); if (!el) return; pushHistory();
        el.x_mm = parseFloat(state.margins?.left || 0); renderCanvas(); syncPropertiesPanel();
    });
    document.getElementById('btnCidAlignCenter')?.addEventListener('click', () => {
        const el = getSelected(); if (!el) return; pushHistory();
        el.x_mm = Math.round(((state.paper_width_mm - el.w_mm) / 2) * 100) / 100; renderCanvas(); syncPropertiesPanel();
    });
    document.getElementById('btnCidAlignRight')?.addEventListener('click', () => {
        const el = getSelected(); if (!el) return; pushHistory();
        el.x_mm = Math.max(0, Math.round((state.paper_width_mm - parseFloat(state.margins?.right || 0) - el.w_mm) * 100) / 100);
        renderCanvas(); syncPropertiesPanel();
    });
    document.getElementById('btnCidForward')?.addEventListener('click', () => {
        const el = getSelected(); if (!el) return; pushHistory();
        el.z_index = Math.min(100, (el.z_index || 1) + 1); renderCanvas();
    });
    document.getElementById('btnCidBackward')?.addEventListener('click', () => {
        const el = getSelected(); if (!el) return; pushHistory();
        el.z_index = Math.max(1, (el.z_index || 1) - 1); renderCanvas();
    });
    document.getElementById('btnCidZoomIn')?.addEventListener('click', () => { zoomPct = Math.min(200, zoomPct + 15); renderCanvas(); });
    document.getElementById('btnCidZoomOut')?.addEventListener('click', () => { zoomPct = Math.max(40, zoomPct - 15); renderCanvas(); });
    document.getElementById('btnCidZoomReset')?.addEventListener('click', () => { zoomPct = 100; renderCanvas(); });
    document.getElementById('btnCidToggleGrid')?.addEventListener('click', function () {
        showGrid = !showGrid;
        this.classList.toggle('active', showGrid);
        renderCanvas();
    });

    // Keyboard shortcuts inside Designer (when not typing in inputs)
    document.addEventListener('keydown', e => {
        const tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) return;
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') { e.preventDefault(); doUndo(); return; }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y') { e.preventDefault(); doRedo(); return; }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'd') { e.preventDefault(); doDuplicateSelected(); return; }
        if (e.key === 'Delete' || e.key === 'Backspace') { if (selectedId) { e.preventDefault(); doDeleteSelected(); } return; }
        const el = getSelected();
        if (!el) return;
        const step = e.shiftKey ? 5 : 1;
        if (e.key === 'ArrowLeft') { e.preventDefault(); el.x_mm = Math.max(0, el.x_mm - step); renderCanvas(); syncPropertiesPanel(); }
        if (e.key === 'ArrowRight') { e.preventDefault(); el.x_mm = Math.min(state.paper_width_mm - el.w_mm, el.x_mm + step); renderCanvas(); syncPropertiesPanel(); }
        if (e.key === 'ArrowUp') { e.preventDefault(); el.y_mm = Math.max(0, el.y_mm - step); renderCanvas(); syncPropertiesPanel(); }
        if (e.key === 'ArrowDown') { e.preventDefault(); el.y_mm = Math.min(state.paper_height_mm - el.h_mm, el.y_mm + step); renderCanvas(); syncPropertiesPanel(); }
    });

    // Persistence: Save, Save As, Set Default, Switch, Duplicate, Delete, Export, Import, Preview
    async function saveDesign({ saveAsNew = false, setActiveFlag = false } = {}) {
        let name = (document.getElementById('cidDesignName')?.value || '').trim();
        if (saveAsNew) {
            const prompted = prompt('Enter a name for the new invoice design:', name ? name + ' (Copy)' : 'Custom Invoice Design');
            if (prompted === null) return;
            name = prompted.trim();
        }
        if (!name) {
            notify('Please enter a design name.', 'warning');
            return;
        }
        const docType = document.getElementById('cidDocType')?.value || 'sales_invoice';

        const fd = new FormData();
        fd.append('_token', INIT.csrfToken);
        fd.append('name', name);
        fd.append('document_type', docType);
        fd.append('design_id', String(designId));
        if (saveAsNew) fd.append('save_as_new', '1');
        if (setActiveFlag) fd.append('set_active', '1');
        fd.append('design_json', JSON.stringify(state));

        try {
            const res = await fetch(INIT.urls.save, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            const json = await res.json();
            if (!res.ok || !json.success || !json.data) {
                notify((json && json.message) ? json.message : 'Failed to save design.', 'danger');
                return;
            }
            const saved = json.data.design;
            designId = parseInt(saved.id, 10);
            isActive = !!saved.is_active;
            document.getElementById('cidDesignName').value = saved.name;
            document.getElementById('btnCidExport').disabled = false;
            document.getElementById('btnCidDuplicate').disabled = false;
            document.getElementById('btnCidDelete').disabled = false;

            const actBtn = document.getElementById('btnCidSetActive');
            if (actBtn) {
                actBtn.classList.toggle('btn-success', isActive);
                actBtn.classList.toggle('btn-outline-success', !isActive);
                actBtn.innerHTML = `<i class="bi bi-check2-circle me-1"></i> ${isActive ? 'Active Default' : 'Set Default'}`;
            }

            // Refresh switcher dropdown
            const sel = document.getElementById('cidDesignSwitch');
            if (sel && Array.isArray(json.data.designs)) {
                sel.innerHTML = '<option value="0">-- New / Unsaved Design --</option>' + json.data.designs.map(d =>
                    `<option value="${d.id}" ${parseInt(d.id, 10) === designId ? 'selected' : ''}>${esc(d.name)}${d.is_active ? ' ★ Active' : ''}</option>`
                ).join('');
            }
            if (window.history && window.history.replaceState) {
                window.history.replaceState({}, '', `${INIT.urls.designer}?id=${designId}`);
            }
            notify(json.message || 'Design saved!', 'success');
        } catch (err) {
            notify('Server error while saving design.', 'danger');
        }
    }

    document.getElementById('btnCidSave')?.addEventListener('click', () => saveDesign({ saveAsNew: false, setActiveFlag: false }));
    document.getElementById('btnCidSaveAs')?.addEventListener('click', () => saveDesign({ saveAsNew: true, setActiveFlag: false }));
    document.getElementById('btnCidSetActive')?.addEventListener('click', () => saveDesign({ saveAsNew: false, setActiveFlag: true }));

    document.getElementById('cidDesignSwitch')?.addEventListener('change', function () {
        const id = parseInt(this.value || '0', 10);
        if (id > 0) {
            window.location.href = `${INIT.urls.designer}?id=${id}`;
        } else {
            window.location.href = INIT.urls.designer;
        }
    });

    document.getElementById('btnCidDuplicate')?.addEventListener('click', async () => {
        if (designId <= 0) return;
        const fd = new FormData();
        fd.append('_token', INIT.csrfToken);
        const res = await fetch(`${INIT.urls.duplicate}${designId}`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: fd
        });
        const json = await res.json();
        if (res.ok && json.success && json.data?.design) {
            notify(json.message || 'Duplicated!', 'success');
            window.location.href = `${INIT.urls.designer}?id=${json.data.design.id}`;
        } else {
            notify(json.message || 'Duplicate failed.', 'danger');
        }
    });

    document.getElementById('btnCidDelete')?.addEventListener('click', async () => {
        if (designId <= 0) return;
        if (!confirm('Delete this custom invoice design permanently?')) return;
        const fd = new FormData();
        fd.append('_token', INIT.csrfToken);
        const res = await fetch(`${INIT.urls.deleteDesign}${designId}`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            body: fd
        });
        const json = await res.json();
        if (res.ok && json.success) {
            notify('Design deleted.', 'success');
            window.location.href = INIT.urls.gallery;
        } else {
            notify(json.message || 'Delete failed.', 'danger');
        }
    });

    document.getElementById('btnCidExport')?.addEventListener('click', () => {
        if (designId <= 0) {
            notify('Please save your design first before exporting.', 'warning');
            return;
        }
        window.location.href = `${INIT.urls.exportDesign}${designId}`;
    });

    document.getElementById('btnCidOpenImport')?.addEventListener('click', () => {
        if (typeof window.openImportInvoiceDesignModal === 'function') {
            window.openImportInvoiceDesignModal();
        }
    });

    function submitDraftPreview(sampleCount = 3) {
        const form = document.getElementById('cidDraftPreviewForm');
        if (!form) return;
        document.getElementById('cidDraftName').value = (document.getElementById('cidDesignName')?.value || 'Custom Invoice').trim();
        document.getElementById('cidDraftDocType').value = document.getElementById('cidDocType')?.value || 'sales_invoice';
        document.getElementById('cidDraftSampleItems').value = String(sampleCount);
        document.getElementById('cidDraftJson').value = JSON.stringify(state);
        form.submit();
    }

    document.getElementById('btnCidPreviewDraft')?.addEventListener('click', () => submitDraftPreview(3));
    document.querySelectorAll('.cid-preview-count').forEach(a => {
        a.addEventListener('click', e => {
            e.preventDefault();
            submitDraftPreview(parseInt(a.dataset.count || '3', 10) || 3);
        });
    });

    // Initial render
    renderCanvas();
    syncPropertiesPanel();
})();
