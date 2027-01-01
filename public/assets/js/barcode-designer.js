/**
 * MYSLIP.IN — Advanced Visual Barcode Label Designer (Millimetre-Based Drag, Resize, Undo/Redo & Live Preview)
 */
(function() {
    'use strict';

    const INIT = window.BCD_INIT;
    if (!INIT || !INIT.activeTemplate) return;

    const MM_TO_PX_BASE = 3.7795275591; // CSS standard 96dpi: 1mm = 3.7795px
    let zoom = 2.0; // Default 200% for crisp ergonomic editing
    let showGrid = true;
    let templates = Array.isArray(INIT.templates) ? INIT.templates : [];
    let currentTemplateId = parseInt(INIT.activeTemplate.id || 0, 10);
    let state = cloneDeep(INIT.activeTemplate.template);
    let selectedElId = null;
    let sampleData = cloneDeep(INIT.defaultSampleData || {});

    const undoStack = [];
    const redoStack = [];
    const MAX_UNDO = 40;

    const canvas = document.getElementById('bcdCanvas');
    const rulerH = document.getElementById('bcdRulerH');
    const rulerV = document.getElementById('bcdRulerV');
    const guideV = document.getElementById('bcdGuideV');
    const guideH = document.getElementById('bcdGuideH');
    const livePreview = document.getElementById('bcdLivePreview');
    const propsForm = document.getElementById('bcdPropsForm');
    const noSelection = document.getElementById('bcdNoSelection');
    const selectedBadge = document.getElementById('bcdSelectedTypeBadge');

    function cloneDeep(obj) {
        return JSON.parse(JSON.stringify(obj));
    }
    function roundMm(v) {
        return Math.round((Number(v) + Number.EPSILON) * 100) / 100;
    }
    function snapMm(v) {
        const step = Math.max(0.2, parseFloat(state.grid_size_mm || 1.0) || 1.0);
        return roundMm(Math.round(v / step) * step);
    }
    function pxPerMm() {
        return MM_TO_PX_BASE * zoom;
    }

    function pushUndo() {
        undoStack.push(cloneDeep(state));
        if (undoStack.length > MAX_UNDO) undoStack.shift();
        redoStack.length = 0;
    }

    function getSelectedEl() {
        if (!selectedElId || !Array.isArray(state.elements)) return null;
        return state.elements.find(e => e.id === selectedElId) || null;
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function resolveElText(el, data) {
        const raw = el.type === 'dynamic_field' ? (data[el.field] ?? '') : (el.text ?? '');
        let out = (el.caption || '') + raw;
        const maxC = parseInt(el.max_chars || 0, 10);
        if (maxC > 0 && out.length > maxC) out = out.slice(0, maxC);
        return out;
    }

    function renderElementInnerHtml(el, data, scaleFactor) {
        if (el.type === 'barcode') {
            const bcVal = String(data[el.field] || data.BARCODE || 'MSP1000').trim();
            const sym = el.symbology || INIT.barcodeConfig?.symbology || 'CODE128';
            const svg = window.MyslipBarcodeEncoder
                ? window.MyslipBarcodeEncoder.renderSvg(bcVal, sym, { barColor: el.color || '#000000', bgColor: el.bg_color || 'transparent' })
                : '<div class="small text-center">BARCODE</div>';
            const capSizePt = (parseFloat(el.caption_font_size || 7) || 7) * scaleFactor;
            const capFont = el.font_family || 'Courier New';
            const capFallback = capFont === 'Courier New' ? 'monospace' : 'sans-serif';
            const capDecor = [];
            if (el.underline) capDecor.push('underline');
            if (el.strikeout) capDecor.push('line-through');
            const capDecorCss = capDecor.length ? `text-decoration:${capDecor.join(' ')};` : '';
            const rot = parseInt(el.rotation || 0, 10);
            const rotStyle = rot ? `transform:rotate(${rot}deg);` : '';
            return `<div style="width:100%;height:100%;display:flex;flex-direction:column;justify-content:center;${rotStyle}">
                <div style="flex:1 1 auto;min-height:0;width:100%;">${svg}</div>
                ${el.show_text !== false ? `<div style="flex:0 0 auto;text-align:${escapeHtml(el.align || 'center')};font-size:${capSizePt}pt;font-family:'${escapeHtml(capFont)}',${capFallback};font-weight:${escapeHtml(el.font_weight || 'normal')};font-style:${escapeHtml(el.font_style || 'normal')};${capDecorCss}color:${escapeHtml(el.color || '#000000')};line-height:1.1;margin-top:1px;white-space:nowrap;">${escapeHtml((el.caption || '') + bcVal)}</div>` : ''}
            </div>`;
        }
        if (el.type === 'image') {
            const src = data.COMPANY_LOGO || '';
            if (src) {
                return `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;"><img src="${escapeHtml(src)}" style="max-width:100%;max-height:100%;object-fit:contain;" draggable="false"></div>`;
            }
            return `<div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:${7 * scaleFactor}pt;color:#64748b;border:1px dashed #94a3b8;">LOGO</div>`;
        }

        const txt = resolveElText(el, data);
        const fontPt = (parseFloat(el.font_size || 8) || 8) * scaleFactor;
        const decor = [];
        if (el.underline) decor.push('underline');
        if (el.strikeout) decor.push('line-through');
        const wrapCss = el.wrap ? 'white-space:normal;word-break:break-word;' : 'white-space:nowrap;text-overflow:ellipsis;';
        const orientCss = el.orientation === 'vertical' ? 'writing-mode:vertical-rl;text-orientation:mixed;' : '';
        return `<div style="width:100%;height:100%;overflow:hidden;line-height:1.15;font-family:'${escapeHtml(el.font_family || 'Arial')}',sans-serif;font-size:${fontPt}pt;font-weight:${escapeHtml(el.font_weight || 'normal')};font-style:${escapeHtml(el.font_style || 'normal')};color:${escapeHtml(el.color || '#000000')};text-align:${escapeHtml(el.align || 'left')};${decor.length ? 'text-decoration:' + decor.join(' ') + ';' : ''}${wrapCss}${orientCss}">${escapeHtml(txt)}</div>`;
    }

    function renderRulers() {
        const wMm = parseFloat(state.label_width_mm || 50);
        const hMm = parseFloat(state.label_height_mm || 25);
        const scale = pxPerMm();
        rulerH.style.width = `${wMm * scale}px`;
        rulerV.style.height = `${hMm * scale}px`;

        let hHtml = '';
        for (let m = 0; m <= wMm; m += 5) {
            hHtml += `<span style="position:absolute;left:${m * scale}px;top:0;border-left:1px solid #94a3b8;padding-left:2px;height:100%;">${m}</span>`;
        }
        rulerH.innerHTML = hHtml;

        let vHtml = '';
        for (let m = 0; m <= hMm; m += 5) {
            vHtml += `<span style="position:absolute;top:${m * scale}px;left:0;border-top:1px solid #94a3b8;padding-left:2px;width:100%;">${m}</span>`;
        }
        rulerV.innerHTML = vHtml;
    }

    function renderCanvas() {
        const wMm = parseFloat(state.label_width_mm || 50);
        const hMm = parseFloat(state.label_height_mm || 25);
        const scale = pxPerMm();
        const gridPx = Math.max(2, (parseFloat(state.grid_size_mm || 1) || 1) * scale);

        canvas.style.width = `${wMm * scale}px`;
        canvas.style.height = `${hMm * scale}px`;
        canvas.style.backgroundColor = state.background_color || '#ffffff';
        canvas.style.backgroundSize = `${gridPx}px ${gridPx}px`;
        canvas.classList.toggle('show-grid', showGrid);
        document.getElementById('bcdZoomLabel').textContent = `${Math.round(zoom * 100)}%`;
        document.getElementById('bcdPreviewDimsText').textContent = `${wMm} × ${hMm} mm`;

        renderRulers();

        // Remove old element nodes while preserving guides
        canvas.querySelectorAll('.bcd-el').forEach(n => n.remove());

        const els = (state.elements || []).slice().sort((a, b) => (a.z_index || 1) - (b.z_index || 1));
        els.forEach(el => {
            const div = document.createElement('div');
            div.className = 'bcd-el' + (el.id === selectedElId ? ' selected' : '') + (el.visible === false ? ' el-hidden' : '');
            div.dataset.id = el.id;
            div.style.left = `${(parseFloat(el.left_mm) || 0) * scale}px`;
            div.style.top = `${(parseFloat(el.top_mm) || 0) * scale}px`;
            div.style.width = `${(parseFloat(el.width_mm) || 10) * scale}px`;
            div.style.height = `${(parseFloat(el.height_mm) || 5) * scale}px`;
            div.style.zIndex = String(el.z_index || 1);
            if (el.bg_color && el.bg_color !== 'transparent') div.style.backgroundColor = el.bg_color;
            if (el.draw_box) div.style.boxShadow = `inset 0 0 0 ${Math.max(1, (parseFloat(el.border_width) || 0.2) * scale)}px ${el.border_color || '#000'}`;

            div.innerHTML = renderElementInnerHtml(el, sampleData, zoom) + '<div class="bcd-resize-handle"></div>';
            bindElementPointerEvents(div, el);
            canvas.appendChild(div);
        });

        renderLivePreview();
    }

    function renderLivePreview() {
        const wMm = parseFloat(state.label_width_mm || 50);
        const hMm = parseFloat(state.label_height_mm || 25);
        const previewScale = 1.4; // Readable crisp live preview
        const pxScale = MM_TO_PX_BASE * previewScale;

        livePreview.style.width = `${wMm * pxScale}px`;
        livePreview.style.height = `${hMm * pxScale}px`;
        livePreview.style.backgroundColor = state.background_color || '#ffffff';
        livePreview.style.border = state.border_enabled ? `1px solid ${state.border_color || '#cccccc'}` : '1px dashed #94a3b8';

        let html = '';
        const els = (state.elements || []).slice().sort((a, b) => (a.z_index || 1) - (b.z_index || 1));
        els.forEach(el => {
            if (el.visible === false) return;
            const bgCss = (el.bg_color && el.bg_color !== 'transparent') ? `background:${escapeHtml(el.bg_color)};` : '';
            const boxCss = el.draw_box ? `border:${Math.max(1, (parseFloat(el.border_width) || 0.2) * pxScale)}px solid ${escapeHtml(el.border_color || '#000')};` : '';
            html += `<div style="position:absolute;left:${(el.left_mm || 0) * pxScale}px;top:${(el.top_mm || 0) * pxScale}px;width:${(el.width_mm || 10) * pxScale}px;height:${(el.height_mm || 5) * pxScale}px;z-index:${el.z_index || 1};overflow:hidden;${bgCss}${boxCss}">${renderElementInnerHtml(el, sampleData, previewScale)}</div>`;
        });
        livePreview.innerHTML = html;
    }

    function syncPropsPanel() {
        const el = getSelectedEl();
        if (!el) {
            propsForm.classList.add('d-none');
            noSelection.classList.remove('d-none');
            selectedBadge.textContent = 'Canvas';
            document.getElementById('bcdCanvasBg').value = state.background_color || '#ffffff';
            document.getElementById('bcdCanvasBorder').checked = !!state.border_enabled;
            document.getElementById('bcdGridStep').value = String(state.grid_size_mm || 1);
            return;
        }

        noSelection.classList.add('d-none');
        propsForm.classList.remove('d-none');
        selectedBadge.textContent = el.type.replace('_', ' ').toUpperCase();

        const isBarcode = el.type === 'barcode';
        const isDynamic = el.type === 'dynamic_field';
        const isStatic = el.type === 'static_text';
        const isImage = el.type === 'image';

        document.getElementById('propFieldRow').classList.toggle('d-none', !(isDynamic || isBarcode));
        document.getElementById('propStaticTextRow').classList.toggle('d-none', !isStatic);
        document.getElementById('propCaptionRow').classList.toggle('d-none', isImage);
        document.getElementById('propBarcodeSection').classList.toggle('d-none', !isBarcode);
        document.getElementById('propTextSection').classList.toggle('d-none', isImage);
        const txtTitle = document.getElementById('propTextSectionTitle');
        if (txtTitle) txtTitle.textContent = isBarcode ? 'Barcode Number Typography' : 'Typography';
        document.getElementById('propFontFamilyWrap')?.classList.toggle('col-12', isBarcode);
        document.getElementById('propFontFamilyWrap')?.classList.toggle('col-7', !isBarcode);
        document.getElementById('propFontSizeWrap')?.classList.toggle('d-none', isBarcode);
        document.getElementById('propOrientWrap')?.classList.toggle('d-none', isBarcode);
        document.getElementById('propWrapToggle')?.classList.toggle('d-none', isBarcode);
        document.getElementById('propMaxCharsWrap')?.classList.toggle('d-none', isBarcode);

        document.getElementById('propField').value = el.field || 'ITEM_NAME';
        document.getElementById('propStaticText').value = el.text || '';
        document.getElementById('propCaption').value = el.caption || '';
        document.getElementById('propTop').value = el.top_mm ?? 0;
        document.getElementById('propLeft').value = el.left_mm ?? 0;
        document.getElementById('propWidth').value = el.width_mm ?? 20;
        document.getElementById('propHeight').value = el.height_mm ?? 6;

        document.getElementById('propSymbology').value = el.symbology || 'CODE128';
        document.getElementById('propRotation').value = String(el.rotation || 0);
        document.getElementById('propCaptionSize').value = el.caption_font_size ?? 7;
        document.getElementById('propShowText').checked = el.show_text !== false;

        document.getElementById('propFontFamily').value = el.font_family || 'Arial';
        document.getElementById('propFontSize').value = el.font_size ?? 8;
        document.getElementById('propAlign').value = el.align || 'left';
        document.getElementById('propOrientation').value = el.orientation || 'horizontal';
        document.getElementById('propBold').checked = el.font_weight === 'bold';
        document.getElementById('propItalic').checked = el.font_style === 'italic';
        document.getElementById('propUnderline').checked = !!el.underline;
        document.getElementById('propStrikeout').checked = !!el.strikeout;
        document.getElementById('propWrap').checked = !!el.wrap;
        document.getElementById('propMaxChars').value = el.max_chars ?? 0;

        document.getElementById('propColor').value = el.color && el.color.startsWith('#') ? el.color : '#000000';
        const isTransparent = !el.bg_color || el.bg_color === 'transparent';
        document.getElementById('propBgTransparent').checked = isTransparent;
        document.getElementById('propBgColor').value = isTransparent ? '#ffffff' : el.bg_color;
        document.getElementById('propDrawBox').checked = !!el.draw_box;
        document.getElementById('propBorderWidth').value = el.border_width ?? 0.2;
        document.getElementById('propBorderColor').value = el.border_color || '#000000';
        document.getElementById('propVisible').checked = el.visible !== false;
    }

    function selectElement(id) {
        selectedElId = id;
        renderCanvas();
        syncPropsPanel();
    }

    function bindElementPointerEvents(div, el) {
        div.addEventListener('mousedown', function(e) {
            e.stopPropagation();
            const isResize = e.target.classList.contains('bcd-resize-handle');
            if (selectedElId !== el.id) {
                selectedElId = el.id;
                renderCanvas();
                syncPropsPanel();
                // Re-grab live element node after re-render
                div = canvas.querySelector(`.bcd-el[data-id="${el.id}"]`) || div;
            }

            pushUndo();
            const startX = e.clientX;
            const startY = e.clientY;
            const origLeft = parseFloat(el.left_mm) || 0;
            const origTop = parseFloat(el.top_mm) || 0;
            const origW = parseFloat(el.width_mm) || 10;
            const origH = parseFloat(el.height_mm) || 5;
            const scale = pxPerMm();
            const maxW = parseFloat(state.label_width_mm || 50);
            const maxH = parseFloat(state.label_height_mm || 25);

            function onMove(ev) {
                const dxMm = (ev.clientX - startX) / scale;
                const dyMm = (ev.clientY - startY) / scale;
                if (isResize) {
                    el.width_mm = Math.max(2, Math.min(maxW - el.left_mm, snapMm(origW + dxMm)));
                    el.height_mm = Math.max(2, Math.min(maxH - el.top_mm, snapMm(origH + dyMm)));
                } else {
                    let nextL = Math.max(0, Math.min(maxW - el.width_mm, snapMm(origLeft + dxMm)));
                    let nextT = Math.max(0, Math.min(maxH - el.height_mm, snapMm(origTop + dyMm)));
                    // Center alignment guides
                    const centerX = roundMm((maxW - el.width_mm) / 2);
                    const centerY = roundMm((maxH - el.height_mm) / 2);
                    if (Math.abs(nextL - centerX) <= 0.6) {
                        nextL = centerX;
                        guideV.style.left = `${(maxW / 2) * scale}px`;
                        guideV.style.display = 'block';
                    } else {
                        guideV.style.display = 'none';
                    }
                    if (Math.abs(nextT - centerY) <= 0.6) {
                        nextT = centerY;
                        guideH.style.top = `${(maxH / 2) * scale}px`;
                        guideH.style.display = 'block';
                    } else {
                        guideH.style.display = 'none';
                    }
                    el.left_mm = nextL;
                    el.top_mm = nextT;
                }
                renderCanvas();
                syncPropsPanel();
            }
            function onUp() {
                guideV.style.display = 'none';
                guideH.style.display = 'none';
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onUp);
            }
            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
        });

        div.addEventListener('dblclick', function(e) {
            e.stopPropagation();
            selectElement(el.id);
            const focusTarget = el.type === 'static_text'
                ? document.getElementById('propStaticText')
                : document.getElementById('propCaption');
            if (focusTarget) focusTarget.focus();
        });
    }

    canvas.addEventListener('mousedown', () => selectElement(null));

    // Bind property panel edits
    function bindProp(id, handler, evt = 'input') {
        document.getElementById(id)?.addEventListener(evt, function() {
            const el = getSelectedEl();
            if (!el) return;
            handler(el, this);
            renderCanvas();
        });
    }

    bindProp('propField', (el, inp) => { el.field = inp.value; }, 'change');
    bindProp('propStaticText', (el, inp) => { el.text = inp.value; });
    bindProp('propCaption', (el, inp) => { el.caption = inp.value; });
    bindProp('propTop', (el, inp) => { el.top_mm = Math.max(0, roundMm(parseFloat(inp.value) || 0)); });
    bindProp('propLeft', (el, inp) => { el.left_mm = Math.max(0, roundMm(parseFloat(inp.value) || 0)); });
    bindProp('propWidth', (el, inp) => { el.width_mm = Math.max(2, roundMm(parseFloat(inp.value) || 2)); });
    bindProp('propHeight', (el, inp) => { el.height_mm = Math.max(2, roundMm(parseFloat(inp.value) || 2)); });
    bindProp('propSymbology', (el, inp) => { el.symbology = inp.value; }, 'change');
    bindProp('propRotation', (el, inp) => { el.rotation = parseInt(inp.value, 10) || 0; }, 'change');
    bindProp('propCaptionSize', (el, inp) => { el.caption_font_size = Math.max(4, parseFloat(inp.value) || 7); });
    bindProp('propShowText', (el, inp) => { el.show_text = inp.checked; }, 'change');
    bindProp('propFontFamily', (el, inp) => { el.font_family = inp.value; }, 'change');
    bindProp('propFontSize', (el, inp) => { el.font_size = Math.max(4, parseFloat(inp.value) || 8); });
    bindProp('propAlign', (el, inp) => { el.align = inp.value; }, 'change');
    bindProp('propOrientation', (el, inp) => { el.orientation = inp.value; }, 'change');
    bindProp('propBold', (el, inp) => { el.font_weight = inp.checked ? 'bold' : 'normal'; }, 'change');
    bindProp('propItalic', (el, inp) => { el.font_style = inp.checked ? 'italic' : 'normal'; }, 'change');
    bindProp('propUnderline', (el, inp) => { el.underline = inp.checked; }, 'change');
    bindProp('propStrikeout', (el, inp) => { el.strikeout = inp.checked; }, 'change');
    bindProp('propWrap', (el, inp) => { el.wrap = inp.checked; }, 'change');
    bindProp('propMaxChars', (el, inp) => { el.max_chars = Math.max(0, parseInt(inp.value, 10) || 0); });
    bindProp('propColor', (el, inp) => { el.color = inp.value; });
    bindProp('propBgColor', (el, inp) => {
        document.getElementById('propBgTransparent').checked = false;
        el.bg_color = inp.value;
    });
    bindProp('propBgTransparent', (el, inp) => {
        el.bg_color = inp.checked ? 'transparent' : document.getElementById('propBgColor').value;
    }, 'change');
    bindProp('propDrawBox', (el, inp) => { el.draw_box = inp.checked; }, 'change');
    bindProp('propBorderWidth', (el, inp) => { el.border_width = Math.max(0.1, parseFloat(inp.value) || 0.2); });
    bindProp('propBorderColor', (el, inp) => { el.border_color = inp.value; });
    bindProp('propVisible', (el, inp) => { el.visible = inp.checked; }, 'change');

    // Canvas-level properties
    document.getElementById('bcdCanvasBg')?.addEventListener('input', function() { state.background_color = this.value; renderCanvas(); });
    document.getElementById('bcdCanvasBorder')?.addEventListener('change', function() { state.border_enabled = this.checked; renderCanvas(); });
    document.getElementById('bcdGridStep')?.addEventListener('change', function() { state.grid_size_mm = parseFloat(this.value) || 1; renderCanvas(); });

    document.getElementById('bcdLabelW')?.addEventListener('input', function() {
        state.label_width_mm = Math.max(10, Math.min(300, parseFloat(this.value) || 50));
        renderCanvas();
    });
    document.getElementById('bcdLabelH')?.addEventListener('input', function() {
        state.label_height_mm = Math.max(10, Math.min(300, parseFloat(this.value) || 25));
        renderCanvas();
    });
    document.getElementById('bcdPresetSelect')?.addEventListener('change', function() {
        if (!this.value) return;
        const [w, h] = this.value.split('x').map(Number);
        if (w >= 10 && h >= 10) {
            pushUndo();
            state.label_width_mm = w;
            state.label_height_mm = h;
            document.getElementById('bcdLabelW').value = w;
            document.getElementById('bcdLabelH').value = h;
            renderCanvas();
        }
    });

    // Add Control handlers
    document.querySelectorAll('.bcd-add-ctrl').forEach(btn => {
        btn.addEventListener('click', function() {
            pushUndo();
            const type = this.dataset.type;
            const field = this.dataset.field || 'ITEM_NAME';
            const wMm = parseFloat(state.label_width_mm || 50);
            const hMm = parseFloat(state.label_height_mm || 25);
            const nextZ = (state.elements || []).reduce((m, e) => Math.max(m, e.z_index || 1), 0) + 1;
            const newId = 'el_' + Date.now().toString(36) + '_' + Math.floor(Math.random() * 999);

            const el = {
                id: newId,
                type,
                field: type === 'barcode' ? 'BARCODE' : (type === 'image' ? 'COMPANY_LOGO' : field),
                symbology: INIT.barcodeConfig?.symbology || 'CODE128',
                caption: '',
                text: type === 'static_text' ? 'Custom Text' : '',
                show_text: true,
                caption_font_size: 7,
                top_mm: roundMm(Math.min(hMm - 6, 2)),
                left_mm: 2,
                width_mm: roundMm(Math.min(wMm - 4, type === 'barcode' ? (wMm - 4) : (type === 'image' ? 12 : 28))),
                height_mm: type === 'barcode' ? 10 : (type === 'image' ? 8 : 4),
                orientation: 'horizontal',
                rotation: 0,
                align: type === 'barcode' ? 'center' : 'left',
                font_family: 'Arial',
                font_size: 8,
                font_weight: field === 'ITEM_NAME' || field === 'SALE_PRICE' ? 'bold' : 'normal',
                font_style: 'normal',
                underline: false,
                strikeout: false,
                color: '#000000',
                bg_color: 'transparent',
                max_chars: 0,
                wrap: false,
                draw_box: false,
                border_width: 0.2,
                border_color: '#000000',
                visible: true,
                z_index: nextZ
            };
            state.elements = state.elements || [];
            state.elements.push(el);
            selectElement(el.id);
        });
    });

    // Toolbar actions
    document.getElementById('btnBcdUndo')?.addEventListener('click', () => {
        if (!undoStack.length) return;
        redoStack.push(cloneDeep(state));
        state = undoStack.pop();
        selectedElId = null;
        renderCanvas();
        syncPropsPanel();
    });
    document.getElementById('btnBcdRedo')?.addEventListener('click', () => {
        if (!redoStack.length) return;
        undoStack.push(cloneDeep(state));
        state = redoStack.pop();
        selectedElId = null;
        renderCanvas();
        syncPropsPanel();
    });
    document.getElementById('btnBcdAlignLeft')?.addEventListener('click', () => {
        const el = getSelectedEl(); if (!el) return;
        pushUndo(); el.left_mm = 1; renderCanvas(); syncPropsPanel();
    });
    document.getElementById('btnBcdAlignCenter')?.addEventListener('click', () => {
        const el = getSelectedEl(); if (!el) return;
        pushUndo(); el.left_mm = roundMm(Math.max(0, (state.label_width_mm - el.width_mm) / 2)); renderCanvas(); syncPropsPanel();
    });
    document.getElementById('btnBcdAlignRight')?.addEventListener('click', () => {
        const el = getSelectedEl(); if (!el) return;
        pushUndo(); el.left_mm = roundMm(Math.max(0, state.label_width_mm - el.width_mm - 1)); renderCanvas(); syncPropsPanel();
    });
    document.getElementById('btnBcdForward')?.addEventListener('click', () => {
        const el = getSelectedEl(); if (!el) return;
        pushUndo(); el.z_index = (el.z_index || 1) + 1; renderCanvas();
    });
    document.getElementById('btnBcdBackward')?.addEventListener('click', () => {
        const el = getSelectedEl(); if (!el) return;
        pushUndo(); el.z_index = Math.max(1, (el.z_index || 1) - 1); renderCanvas();
    });
    document.getElementById('btnBcdDupEl')?.addEventListener('click', () => {
        const el = getSelectedEl(); if (!el) return;
        pushUndo();
        const copy = cloneDeep(el);
        copy.id = 'el_' + Date.now().toString(36);
        copy.top_mm = roundMm(Math.min(state.label_height_mm - copy.height_mm, copy.top_mm + 2));
        copy.left_mm = roundMm(Math.min(state.label_width_mm - copy.width_mm, copy.left_mm + 2));
        copy.z_index = (el.z_index || 1) + 1;
        state.elements.push(copy);
        selectElement(copy.id);
    });
    document.getElementById('btnBcdDelEl')?.addEventListener('click', () => {
        const el = getSelectedEl(); if (!el) return;
        pushUndo();
        state.elements = state.elements.filter(x => x.id !== el.id);
        selectElement(null);
    });
    document.getElementById('btnBcdZoomIn')?.addEventListener('click', () => { zoom = Math.min(4.0, roundMm(zoom + 0.25)); renderCanvas(); });
    document.getElementById('btnBcdZoomOut')?.addEventListener('click', () => { zoom = Math.max(1.0, roundMm(zoom - 0.25)); renderCanvas(); });
    document.getElementById('btnBcdToggleGrid')?.addEventListener('click', () => { showGrid = !showGrid; renderCanvas(); });
    document.getElementById('btnBcdResetDefault')?.addEventListener('click', () => {
        if (!confirm('Reset current canvas layout to the default retail barcode layout?')) return;
        pushUndo();
        const w = parseFloat(state.label_width_mm || 50);
        const h = parseFloat(state.label_height_mm || 25);
        const innerW = roundMm(w - 4);
        state.elements = [
            { id: 'el_company', type: 'dynamic_field', field: 'COMPANY_NAME', caption: '', text: '', top_mm: 1, left_mm: 2, width_mm: innerW, height_mm: 3.6, orientation: 'horizontal', align: 'center', font_family: 'Arial', font_size: 8, font_weight: 'bold', font_style: 'normal', color: '#111111', bg_color: 'transparent', visible: true, z_index: 1 },
            { id: 'el_item', type: 'dynamic_field', field: 'ITEM_NAME', caption: '', text: '', top_mm: 4.8, left_mm: 2, width_mm: innerW, height_mm: 3.8, orientation: 'horizontal', align: 'center', font_family: 'Arial', font_size: 7.5, font_weight: 'bold', font_style: 'normal', color: '#000000', bg_color: 'transparent', visible: true, z_index: 2 },
            { id: 'el_bc', type: 'barcode', field: 'BARCODE', symbology: INIT.barcodeConfig?.symbology || 'CODE128', caption: '', show_text: true, caption_font_size: 7, top_mm: 8.8, left_mm: 2, width_mm: innerW, height_mm: roundMm(Math.max(8, h - 14.5)), rotation: 0, align: 'center', color: '#000000', bg_color: 'transparent', visible: true, z_index: 3 },
            { id: 'el_sale', type: 'dynamic_field', field: 'SALE_PRICE', caption: 'Price: ', text: '', top_mm: roundMm(h - 4.8), left_mm: 2, width_mm: roundMm(innerW / 2), height_mm: 3.8, orientation: 'horizontal', align: 'left', font_family: 'Arial', font_size: 8, font_weight: 'bold', font_style: 'normal', color: '#000000', bg_color: 'transparent', visible: true, z_index: 4 },
            { id: 'el_mrp', type: 'dynamic_field', field: 'MRP', caption: 'MRP: ', text: '', top_mm: roundMm(h - 4.8), left_mm: roundMm(2 + innerW / 2), width_mm: roundMm(innerW / 2), height_mm: 3.8, orientation: 'horizontal', align: 'right', font_family: 'Arial', font_size: 7.5, font_weight: 'normal', font_style: 'normal', color: '#111111', bg_color: 'transparent', visible: true, z_index: 5 }
        ];
        selectElement(null);
    });

    // Keyboard shortcuts inside designer
    document.addEventListener('keydown', function(e) {
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
        if (e.ctrlKey && e.key.toLowerCase() === 'z') { e.preventDefault(); document.getElementById('btnBcdUndo')?.click(); return; }
        if (e.ctrlKey && e.key.toLowerCase() === 'y') { e.preventDefault(); document.getElementById('btnBcdRedo')?.click(); return; }
        const el = getSelectedEl();
        if (!el) return;
        if (e.key === 'Delete') { e.preventDefault(); document.getElementById('btnBcdDelEl')?.click(); return; }
        const step = e.shiftKey ? 1.0 : 0.5;
        if (e.key === 'ArrowLeft') { e.preventDefault(); el.left_mm = Math.max(0, roundMm(el.left_mm - step)); renderCanvas(); syncPropsPanel(); }
        if (e.key === 'ArrowRight') { e.preventDefault(); el.left_mm = roundMm(Math.min(state.label_width_mm - el.width_mm, el.left_mm + step)); renderCanvas(); syncPropsPanel(); }
        if (e.key === 'ArrowUp') { e.preventDefault(); el.top_mm = Math.max(0, roundMm(el.top_mm - step)); renderCanvas(); syncPropsPanel(); }
        if (e.key === 'ArrowDown') { e.preventDefault(); el.top_mm = roundMm(Math.min(state.label_height_mm - el.height_mm, el.top_mm + step)); renderCanvas(); syncPropsPanel(); }
    });

    // Sample Item selector for Live Preview
    document.getElementById('bcdSampleItemSelect')?.addEventListener('change', function() {
        const idx = parseInt(this.value, 10);
        if (idx < 0 || !INIT.sampleItems[idx]) {
            sampleData = cloneDeep(INIT.defaultSampleData || {});
        } else {
            const it = INIT.sampleItems[idx];
            const bc = (it.barcode || '').trim() || INIT.defaultSampleData.BARCODE || 'MSP1000';
            sampleData = Object.assign({}, INIT.defaultSampleData, {
                BARCODE: bc,
                BARCODE_NUMBER: bc,
                ITEM_NAME: it.name || '',
                ITEM_CODE: it.code || '',
                ITEM_DESCRIPTION: it.description || '',
                HSN_SAC: it.hsn_sac || '',
                UNIT: it.unit_name || 'PCS',
                ITEM_GROUP: it.group_name || '',
                PURCHASE_PRICE: '₹' + (parseFloat(it.purchase_rate || 0)).toFixed(2),
                SALE_PRICE: '₹' + (parseFloat(it.selling_rate || 0)).toFixed(2),
                MRP: '₹' + (parseFloat(it.mrp > 0 ? it.mrp : (it.selling_rate || 0))).toFixed(2),
                GST_PERCENTAGE: (parseFloat(it.gst_rate || 0)) + '%'
            });
        }
        renderCanvas();
    });

    // Template CRUD API helpers
    function refreshTemplateSelect(list, activeId) {
        templates = list;
        currentTemplateId = parseInt(activeId || 0, 10);
        const sel = document.getElementById('bcdTemplateSelect');
        if (sel) {
            sel.innerHTML = templates.map(t => `<option value="${t.id}" ${parseInt(t.id, 10) === currentTemplateId ? 'selected' : ''}>${escapeHtml(t.name)}${t.is_default ? ' ★' : ''}</option>`).join('');
        }
        const printBtn = document.getElementById('btnPreviewPrintTop');
        if (printBtn) printBtn.href = `${INIT.urls.printTest}?template_id=${currentTemplateId}`;
    }

    document.getElementById('bcdTemplateSelect')?.addEventListener('change', function() {
        const id = parseInt(this.value, 10);
        const match = templates.find(t => parseInt(t.id, 10) === id);
        if (match) {
            currentTemplateId = id;
            state = cloneDeep(match.template);
            document.getElementById('bcdTemplateName').value = match.name;
            document.getElementById('bcdLabelW').value = state.label_width_mm;
            document.getElementById('bcdLabelH').value = state.label_height_mm;
            const printBtn = document.getElementById('btnPreviewPrintTop');
            if (printBtn) printBtn.href = `${INIT.urls.printTest}?template_id=${id}`;
            selectElement(null);
        }
    });

    async function saveTemplateToServer(saveAsNew) {
        const nameInp = document.getElementById('bcdTemplateName');
        let tplName = String(nameInp?.value || '').trim();
        if (saveAsNew) {
            const prompted = prompt('Enter new template name:', tplName ? (tplName + ' Copy') : 'Custom Barcode Label');
            if (!prompted || !prompted.trim()) return;
            tplName = prompted.trim();
            if (nameInp) nameInp.value = tplName;
        }
        if (!tplName) {
            alert('Please enter a template name.');
            nameInp?.focus();
            return;
        }
        const fd = new FormData();
        fd.append('_token', INIT.csrfToken);
        fd.append('id', saveAsNew ? '0' : String(currentTemplateId));
        fd.append('name', tplName);
        fd.append('template_json', JSON.stringify(state));

        const resp = await fetch(INIT.urls.save, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: fd });
        const res = await resp.json();
        if (!resp.ok || !res.success) {
            alert(res.message || 'Failed to save template.');
            return;
        }
        if (res.data && res.data.templates && res.data.template) {
            refreshTemplateSelect(res.data.templates, res.data.template.id);
        }
        if (typeof showToast === 'function') showToast(res.message || 'Template saved.', 'success');
    }

    document.getElementById('btnBcdSave')?.addEventListener('click', () => saveTemplateToServer(false));
    document.getElementById('btnBcdSaveAs')?.addEventListener('click', () => saveTemplateToServer(true));
    document.getElementById('btnBcdNew')?.addEventListener('click', () => {
        const name = prompt('Enter name for new template:', 'Custom Label');
        if (!name || !name.trim()) return;
        currentTemplateId = 0;
        document.getElementById('bcdTemplateName').value = name.trim();
        state.elements = [];
        selectElement(null);
    });
    document.getElementById('btnBcdDuplicate')?.addEventListener('click', async () => {
        if (!currentTemplateId) return;
        const fd = new FormData();
        fd.append('_token', INIT.csrfToken);
        fd.append('id', String(currentTemplateId));
        const resp = await fetch(INIT.urls.duplicate, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: fd });
        const res = await resp.json();
        if (res.success && res.data) {
            refreshTemplateSelect(res.data.templates, res.data.template.id);
            state = cloneDeep(res.data.template.template);
            document.getElementById('bcdTemplateName').value = res.data.template.name;
            selectElement(null);
            if (typeof showToast === 'function') showToast(res.message, 'success');
        }
    });
    document.getElementById('btnBcdSetDefault')?.addEventListener('click', async () => {
        if (!currentTemplateId) return;
        const fd = new FormData();
        fd.append('_token', INIT.csrfToken);
        fd.append('id', String(currentTemplateId));
        const resp = await fetch(INIT.urls.setDefault, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: fd });
        const res = await resp.json();
        if (res.success && res.data) {
            refreshTemplateSelect(res.data.templates, res.data.template.id);
            if (typeof showToast === 'function') showToast(res.message, 'success');
        }
    });
    document.getElementById('btnBcdDeleteTpl')?.addEventListener('click', async () => {
        if (!currentTemplateId || !confirm('Delete this barcode label template?')) return;
        const fd = new FormData();
        fd.append('_token', INIT.csrfToken);
        fd.append('id', String(currentTemplateId));
        const resp = await fetch(INIT.urls.deleteTpl, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, body: fd });
        const res = await resp.json();
        if (!resp.ok || !res.success) {
            alert(res.message || 'Unable to delete template.');
            return;
        }
        if (res.data && res.data.active_template) {
            refreshTemplateSelect(res.data.templates, res.data.active_template.id);
            state = cloneDeep(res.data.active_template.template);
            document.getElementById('bcdTemplateName').value = res.data.active_template.name;
            selectElement(null);
            if (typeof showToast === 'function') showToast('Template deleted.', 'success');
        }
    });

    // Boot
    renderCanvas();
    syncPropsPanel();
})();
