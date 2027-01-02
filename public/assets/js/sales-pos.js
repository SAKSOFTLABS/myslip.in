/**
 * MYSLIP.IN — Dedicated Barcode-Based Sales POS Engine
 * Continuous barcode scanning, auto-refocus, keyboard navigation,
 * customer selection strictly at save stage, and reuse of existing Settlement Window.
 */
(function () {
    'use strict';

    const CFG = window.SALES_POS_CONFIG;
    if (!CFG) return;

    const CURR = CFG.currency || '₹';
    let cart = []; // [{ uid, item_id, item_name, barcode, barcode_id, is_unique_unit, unit_name, rate, quantity, gst_rate, discount_percent, discount_amount, discount_mode, available_stock, remaining_batch_qty }]
    let customers = Array.isArray(CFG.customers) ? CFG.customers.slice() : [];
    let selectedCustomerId = CFG.defaultWalkInCustomerId ? Number(CFG.defaultWalkInCustomerId) : 0;
    let submitToken = CFG.submitToken || '';
    let isSaving = false;
    let isScanning = false;
    let soundEnabled = true;
    let searchResults = [];
    let searchActiveIdx = -1;
    let searchTimer = null;
    let pendingReopenCustomerOnQcClose = false;
    let uidCounter = 1;

    // DOM elements
    const scanInput = document.getElementById('posBarcodeInput');
    const searchDropdown = document.getElementById('posSearchDropdown');
    const scanFeedback = document.getElementById('posScanFeedback');
    const cartBody = document.getElementById('posCartBody');
    const invoiceDateEl = document.getElementById('posInvoiceDate');
    const invoiceNoPreviewEl = document.getElementById('posInvoiceNoPreview');

    const btnSaveProceed = document.getElementById('posBtnSaveProceed');
    const btnClearBill = document.getElementById('posBtnClearBill');
    const btnSearchItem = document.getElementById('posBtnSearchItem');
    const btnToggleSound = document.getElementById('posBtnToggleSound');
    const soundIcon = document.getElementById('posSoundIcon');

    const custModalEl = document.getElementById('posCustomerModal');
    const custSearchInput = document.getElementById('customerSearchInput');
    const custHiddenInput = document.getElementById('customerSelect');
    const custDropdownEl = document.getElementById('customerDropdownList');
    const custInfoBadge = document.getElementById('customerInfoBadge');
    const custModalAlert = document.getElementById('posCustModalAlert');
    const selectedCustLabel = document.getElementById('posSelectedCustLabel');
    const btnConfirmCustomer = document.getElementById('posBtnConfirmCustomer');
    const btnOpenQuickCust = document.getElementById('posBtnOpenQuickCustomer');
    const directPayModeEl = document.getElementById('posDirectPaymentMode');
    const directPaidWrap = document.getElementById('posDirectPaidWrap');
    const directPaidInput = document.getElementById('posDirectPaidAmount');

    const qcModalEl = document.getElementById('quickCustomerModal');
    const qcForm = document.getElementById('quickCustomerForm');
    const qcAlert = document.getElementById('quickCustomerAlert');
    const qcSubmitBtn = document.getElementById('btnSubmitQuickCustomer');
    let customerSearchApi = null;
    let qcJustCreated = false;
    let suppressAutoFocusOnSelect = false;

    const successModalEl = document.getElementById('posSuccessModal');

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function num(v) {
        const n = parseFloat(v);
        return Number.isFinite(n) ? n : 0;
    }
    function round2(v) {
        return Math.round((num(v) + Number.EPSILON) * 100) / 100;
    }
    function fmtMoney(v) {
        return `${CURR} ${round2(v).toFixed(2)}`;
    }
    function fmtQty(v) {
        const n = num(v);
        return Math.floor(n) === n ? String(Math.round(n)) : n.toFixed(3).replace(/\.?0+$/, '');
    }

    function playBeep(ok) {
        if (!soundEnabled) return;
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = ok ? 'sine' : 'square';
            osc.frequency.value = ok ? 920 : 280;
            gain.gain.value = 0.08;
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + (ok ? 0.07 : 0.18));
        } catch (e) { /* audio optional */ }
    }

    function focusScanner(selectAll = false) {
        if (!scanInput) return;
        // Don't steal focus while a modal is open
        if (document.querySelector('.modal.show')) return;
        setTimeout(() => {
            if (document.querySelector('.modal.show')) return;
            scanInput.focus();
            if (selectAll) scanInput.select();
        }, 20);
    }

    let feedbackTimer = null;
    function showFeedback(type, msg) {
        if (!scanFeedback) return;
        const cls = type === 'success'
            ? 'text-success fw-semibold'
            : (type === 'warning' ? 'text-warning fw-semibold' : 'text-danger fw-semibold');
        const icon = type === 'success'
            ? 'bi-check-circle-fill'
            : (type === 'warning' ? 'bi-exclamation-triangle-fill' : 'bi-x-circle-fill');
        scanFeedback.className = `mt-2 small ${cls}`;
        scanFeedback.innerHTML = `<i class="bi ${icon} me-1"></i>${esc(msg)}`;
        clearTimeout(feedbackTimer);
        feedbackTimer = setTimeout(() => {
            scanFeedback.classList.add('d-none');
        }, type === 'danger' ? 6000 : 3500);
    }

    function hideSearchDropdown() {
        if (!searchDropdown) return;
        searchDropdown.classList.add('d-none');
        searchDropdown.innerHTML = '';
        searchResults = [];
        searchActiveIdx = -1;
    }

    function getSelectedCustomer() {
        if (!selectedCustomerId) return null;
        return customers.find(c => Number(c.id) === Number(selectedCustomerId)) || null;
    }

    function isInterstateCurrent() {
        const cust = getSelectedCustomer();
        if (!cust || !cust.state_code) return false;
        return String(cust.state_code).trim() !== String(CFG.companyStateCode || '').trim();
    }

    /* =========================================================================
     * LIVE LINE & BILL CALCULATIONS (Preview Only — Server Recalculates!)
     * ========================================================================= */
    function computeLine(line) {
        const qty = Math.max(0, num(line.quantity));
        const rate = Math.max(0, num(line.rate));
        const gross = round2(qty * rate);
        const gstRate = CFG.collectGst ? Math.max(0, num(line.gst_rate)) : 0;

        let discPct = 0;
        let discAmt = 0;
        if (CFG.canApplyDiscount && (CFG.enableItemDiscount || CFG.enableItemDiscountPercent)) {
            if (line.discount_mode === 'amount' && CFG.enableItemDiscount) {
                discAmt = Math.min(gross, Math.max(0, round2(line.discount_amount)));
                discPct = gross > 0 ? round2((discAmt / gross) * 100) : 0;
            } else if (CFG.enableItemDiscountPercent) {
                discPct = Math.min(100, Math.max(0, round2(line.discount_percent)));
                discAmt = round2((gross * discPct) / 100);
            }
        }

        const afterDisc = round2(Math.max(0, gross - discAmt));
        let taxable = afterDisc;
        let totalTax = 0;
        let totalAmt = afterDisc;

        if (CFG.collectGst && gstRate > 0) {
            if (CFG.taxInclusive) {
                taxable = round2(afterDisc / (1 + gstRate / 100));
                totalTax = round2(afterDisc - taxable);
                totalAmt = afterDisc;
            } else {
                taxable = afterDisc;
                totalTax = round2((taxable * gstRate) / 100);
                totalAmt = round2(taxable + totalTax);
            }
        }
        return { gross, discPct, discAmt, taxable, totalTax, totalAmt };
    }

    function computeTotals() {
        let itemCount = cart.length;
        let totalQty = 0;
        let subtotal = 0;
        let discTotal = 0;
        let taxableTotal = 0;
        let taxTotal = 0;

        cart.forEach(line => {
            const c = computeLine(line);
            totalQty += num(line.quantity);
            subtotal += c.gross;
            discTotal += c.discAmt;
            taxableTotal += c.taxable;
            taxTotal += c.totalTax;
        });

        let adjSigned = 0;
        if (CFG.enableBillAdjustments) {
            const tbody = document.getElementById('billAdjustmentsBody');
            const masters = (window.BILL_ADJ_CONFIG && Array.isArray(window.BILL_ADJ_CONFIG.masters))
                ? window.BILL_ADJ_CONFIG.masters : [];
            if (tbody && masters.length > 0) {
                tbody.querySelectorAll('tr').forEach(tr => {
                    const sel = tr.querySelector('select');
                    const pctEl = tr.querySelector('.ba-pct-input');
                    const amtEl = tr.querySelector('.ba-amt-input');
                    const master = sel ? masters.find(m => String(m.id) === String(sel.value)) : null;
                    if (!master) return;
                    const baseAmt = master.calc_base === 'item_subtotal'
                        ? subtotal
                        : (master.calc_base === 'voucher_total_before_adjustments' ? (taxableTotal + taxTotal) : taxableTotal);
                    let amt = 0;
                    if (tr.dataset.inputMode === 'percent' && pctEl) {
                        const pct = Math.max(0, Math.min(100, num(pctEl.value)));
                        amt = baseAmt > 0 ? round2((baseAmt * pct) / 100) : 0;
                        if (amtEl && document.activeElement !== amtEl) amtEl.value = (pct > 0 || amt > 0) ? amt.toFixed(2) : '';
                    } else if (amtEl) {
                        amt = Math.max(0, round2(amtEl.value));
                        if (pctEl && document.activeElement !== pctEl) pctEl.value = (baseAmt > 0 && amt > 0) ? ((amt / baseAmt) * 100).toFixed(2) : '';
                    }
                    adjSigned += (master.nature === 'deduction') ? -amt : amt;
                });
            }
        }

        const preRound = round2(taxableTotal + taxTotal + adjSigned);
        const grandTotal = Math.round(preRound);
        const roundOff = round2(grandTotal - preRound);

        return {
            itemCount,
            totalQty: round2(totalQty),
            subtotal: round2(subtotal),
            discTotal: round2(discTotal),
            taxableTotal: round2(taxableTotal),
            taxTotal: round2(taxTotal),
            adjSigned: round2(adjSigned),
            preRound,
            roundOff,
            grandTotal,
        };
    }

    function updateSummaryUI() {
        const t = computeTotals();
        const set = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
        set('posSumItemCount', String(t.itemCount));
        set('posSumTotalQty', fmtQty(t.totalQty));
        set('posSumSubtotal', fmtMoney(t.subtotal));
        set('posSumDiscount', fmtMoney(t.discTotal));
        set('posSumGst', fmtMoney(t.taxTotal));
        set('posSumRoundOff', fmtMoney(t.roundOff));
        set('posSumGrandTotal', fmtMoney(t.grandTotal));

        const adjWrap = document.getElementById('posSumAdjWrap');
        if (adjWrap) {
            adjWrap.classList.toggle('d-none', t.adjSigned === 0);
            set('posSumAdj', (t.adjSigned >= 0 ? '+' : '') + fmtMoney(t.adjSigned));
        }

        // Notify optional Bill Adjustments widget of current base totals
        if (CFG.enableBillAdjustments && typeof window.calculateBillingTotals === 'function') {
            // Avoid recursion; Bill Adjustments reads hidden summary inputs if present
        }
        return t;
    }

    /* =========================================================================
     * CART RENDERING & MUTATION
     * ========================================================================= */
    function renderCart(flashUid = null) {
        if (!cartBody) return;
        if (cart.length === 0) {
            const colCount = 6 + (CFG.enableItemDiscountPercent ? 1 : 0) + (CFG.enableItemDiscount ? 1 : 0) + (CFG.collectGst ? 1 : 0);
            cartBody.innerHTML = `<tr id="posEmptyRow"><td colspan="${colCount}" class="text-center py-5 text-muted">
                <i class="bi bi-upc-scan display-5 d-block mb-2 text-primary opacity-50"></i>
                <div class="fw-semibold text-dark">Ready to scan!</div>
                <div class="small">Point your barcode scanner at an item or press <kbd>F4</kbd> to search manually. Customer is selected when saving.</div>
            </td></tr>`;
            updateSummaryUI();
            return;
        }

        cartBody.innerHTML = cart.map((line, idx) => {
            const c = computeLine(line);
            const flashCls = (flashUid && line.uid === flashUid) ? 'pos-row-flash' : '';
            const rateAttr = CFG.canEditRate ? '' : 'readonly tabindex="-1" class="form-control form-control-sm text-end bg-light"';
            const rateHtml = CFG.canEditRate
                ? `<input type="number" class="form-control form-control-sm text-end fw-semibold pos-rate-input" min="0" step="0.01" value="${round2(line.rate).toFixed(2)}">`
                : `<input type="number" ${rateAttr} value="${round2(line.rate).toFixed(2)}" title="Rate edit permission required">`;
            const bcBadge = line.barcode
                ? `<span class="badge bg-light text-dark border font-monospace">${esc(line.barcode)}</span>${line.is_unique_unit ? ' <span class="badge bg-info-subtle text-info-emphasis" title="Unique unit barcode">1-PC</span>' : ''}`
                : '<span class="text-muted small">—</span>';
            const stockWarn = (line.available_stock !== null && line.available_stock !== undefined && num(line.quantity) > num(line.available_stock))
                ? `<div class="text-danger" style="font-size:0.7rem;"><i class="bi bi-exclamation-circle"></i> Stock: ${fmtQty(line.available_stock)}</div>`
                : '';

            return `<tr data-uid="${esc(line.uid)}" class="${flashCls}">
                <td class="ps-3 text-muted fw-semibold">${idx + 1}</td>
                <td>
                    <div class="fw-semibold text-dark">${esc(line.item_name)}</div>
                    ${stockWarn}
                </td>
                <td>${bcBadge}</td>
                <td class="text-center">
                    <div class="pos-qty-box">
                        <button type="button" class="pos-qty-dec" ${line.is_unique_unit ? 'disabled' : ''}>−</button>
                        <input type="number" class="pos-qty-input" min="0.001" step="any" value="${fmtQty(line.quantity)}" ${line.is_unique_unit ? 'readonly' : ''}>
                        <button type="button" class="pos-qty-inc" ${line.is_unique_unit ? 'disabled' : ''}>+</button>
                    </div>
                    <span class="text-muted small ms-1">${esc(line.unit_name || 'PCS')}</span>
                </td>
                <td class="text-end">${rateHtml}</td>
                ${CFG.enableItemDiscountPercent ? `<td class="text-end"><input type="number" class="form-control form-control-sm text-end pos-disc-pct-input" min="0" max="100" step="0.01" value="${c.discPct > 0 ? c.discPct.toFixed(2) : ''}" placeholder="0"></td>` : ''}
                ${CFG.enableItemDiscount ? `<td class="text-end"><input type="number" class="form-control form-control-sm text-end pos-disc-amt-input" min="0" step="0.01" value="${c.discAmt > 0 ? c.discAmt.toFixed(2) : ''}" placeholder="0.00"></td>` : ''}
                ${CFG.collectGst ? `<td class="text-center"><span class="badge bg-light text-dark border">${num(line.gst_rate)}%</span></td>` : ''}
                <td class="text-end fw-bold text-dark">${c.totalAmt.toFixed(2)}</td>
                <td class="text-center pe-3">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 pos-remove-btn" title="Remove item">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </td>
            </tr>`;
        }).join('');

        updateSummaryUI();
    }

    function addItemToCart(item, opts = {}) {
        const itemId = Number(item.id || 0);
        if (!itemId) return;

        const barcode = String(opts.barcode ?? item.barcode ?? '').trim();
        const isUniqueUnit = !!opts.is_unique_unit;
        const barcodeId = opts.barcode_id ?? null;
        const availStock = (item.available_stock !== undefined) ? num(item.available_stock) : (item.current_stock !== undefined ? num(item.current_stock) : null);
        const remBatch = (opts.remaining_batch_qty !== undefined && opts.remaining_batch_qty !== null) ? num(opts.remaining_batch_qty) : null;

        // Unique unit barcode guard: never increment qty for an individually tracked 1-piece barcode
        if (isUniqueUnit && barcode !== '') {
            const existsUnique = cart.find(l => l.barcode && l.barcode.toLowerCase() === barcode.toLowerCase());
            if (existsUnique) {
                playBeep(false);
                showFeedback('warning', `Unique barcode [${barcode}] is already added to this bill.`);
                return false;
            }
            if (remBatch !== null && remBatch <= 0) {
                playBeep(false);
                showFeedback('danger', `Unique barcode [${barcode}] is out of stock / already sold.`);
                return false;
            }
        }

        // For quantity-based items (non-unique), repeated scan increments quantity on the matching line
        if (!isUniqueUnit) {
            const match = cart.find(l =>
                !l.is_unique_unit &&
                Number(l.item_id) === itemId &&
                String(l.barcode || '').toLowerCase() === barcode.toLowerCase()
            );
            if (match) {
                const nextQty = round2(num(match.quantity) + 1);
                if (availStock !== null && availStock >= 0 && nextQty > availStock) {
                    showFeedback('warning', `Low stock for ${match.item_name}: Available ${fmtQty(availStock)}, Bill Qty ${fmtQty(nextQty)}.`);
                } else {
                    showFeedback('success', `Updated: ${match.item_name} → Qty ${fmtQty(nextQty)}`);
                }
                match.quantity = nextQty;
                playBeep(true);
                renderCart(match.uid);
                return true;
            }
        }

        const newLine = {
            uid: 'pos_' + (uidCounter++),
            item_id: itemId,
            item_name: String(item.name || 'Item'),
            barcode: barcode,
            barcode_id: barcodeId,
            is_unique_unit: isUniqueUnit,
            unit_name: String(item.unit_name || 'PCS'),
            rate: round2(item.selling_rate ?? 0),
            quantity: 1,
            gst_rate: num(item.gst_rate ?? 0),
            discount_percent: 0,
            discount_amount: 0,
            discount_mode: 'percent',
            available_stock: availStock,
            remaining_batch_qty: remBatch,
        };
        cart.push(newLine);
        playBeep(true);

        if (availStock !== null && availStock < 1) {
            showFeedback('warning', `Added ${newLine.item_name} (Current stock: ${fmtQty(availStock)}).`);
        } else {
            showFeedback('success', `Added: ${newLine.item_name}${barcode ? ' [' + barcode + ']' : ''} — ${fmtMoney(newLine.rate)}`);
        }
        renderCart(newLine.uid);
        return true;
    }

    // Delegated cart row event listeners
    if (cartBody) {
        cartBody.addEventListener('click', e => {
            const tr = e.target.closest('tr[data-uid]');
            if (!tr) return;
            const line = cart.find(l => l.uid === tr.dataset.uid);
            if (!line) return;

            if (e.target.closest('.pos-remove-btn')) {
                cart = cart.filter(l => l.uid !== line.uid);
                renderCart();
                focusScanner();
            } else if (e.target.closest('.pos-qty-inc') && !line.is_unique_unit) {
                line.quantity = round2(num(line.quantity) + 1);
                renderCart(line.uid);
                focusScanner();
            } else if (e.target.closest('.pos-qty-dec') && !line.is_unique_unit) {
                const next = round2(num(line.quantity) - 1);
                if (next <= 0) {
                    cart = cart.filter(l => l.uid !== line.uid);
                    renderCart();
                } else {
                    line.quantity = next;
                    renderCart(line.uid);
                }
                focusScanner();
            }
        });

        cartBody.addEventListener('change', e => {
            const tr = e.target.closest('tr[data-uid]');
            if (!tr) return;
            const line = cart.find(l => l.uid === tr.dataset.uid);
            if (!line) return;

            if (e.target.classList.contains('pos-qty-input') && !line.is_unique_unit) {
                const q = Math.max(0.001, num(e.target.value));
                line.quantity = q;
                renderCart();
                focusScanner();
            } else if (e.target.classList.contains('pos-rate-input') && CFG.canEditRate) {
                line.rate = Math.max(0, round2(e.target.value));
                renderCart();
            } else if (e.target.classList.contains('pos-disc-pct-input')) {
                line.discount_mode = 'percent';
                line.discount_percent = Math.min(100, Math.max(0, round2(e.target.value)));
                line.discount_amount = 0;
                renderCart();
            } else if (e.target.classList.contains('pos-disc-amt-input')) {
                line.discount_mode = 'amount';
                line.discount_amount = Math.max(0, round2(e.target.value));
                line.discount_percent = 0;
                renderCart();
            }
        });

        // Pressing Enter inside any inline edit input jumps cleanly back to barcode scanner!
        cartBody.addEventListener('keydown', e => {
            if (e.key === 'Enter' && e.target.tagName === 'INPUT') {
                e.preventDefault();
                e.target.dispatchEvent(new Event('change', { bubbles: true }));
                focusScanner();
            }
        });
    }

    /* =========================================================================
     * BARCODE SCANNING & MANUAL ITEM SEARCH
     * ========================================================================= */
    async function processBarcodeScan(rawCode) {
        const code = String(rawCode || '').trim();
        if (!code) return;
        if (isScanning) return;
        isScanning = true;

        hideSearchDropdown();
        try {
            const url = `${CFG.urls.lookup}?code=${encodeURIComponent(code)}`;
            const resp = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const res = await resp.json();

            if (!resp.ok || !res.success || !res.item) {
                playBeep(false);
                showFeedback('danger', res.message || `Barcode '${code}' not found. Try manual search (F4).`);
                return;
            }
            addItemToCart(res.item, {
                barcode: res.barcode || code,
                barcode_id: res.barcode_id || null,
                is_unique_unit: !!res.is_unique_unit,
                remaining_batch_qty: res.remaining_batch_qty,
            });
        } catch (err) {
            playBeep(false);
            showFeedback('danger', `Lookup failed for '${code}'. Check connection and try again.`);
        } finally {
            isScanning = false;
            if (scanInput) {
                scanInput.value = '';
                focusScanner();
            }
        }
    }

    async function performManualItemSearch(query) {
        const q = String(query || '').trim();
        if (q.length < 1) {
            hideSearchDropdown();
            return;
        }
        try {
            const resp = await fetch(`${CFG.urls.searchItems}?q=${encodeURIComponent(q)}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const res = await resp.json();
            if (!res.success || !Array.isArray(res.items) || res.items.length === 0) {
                searchResults = [];
                searchDropdown.innerHTML = `<div class="p-3 text-muted small text-center">No matching items found for "${esc(q)}"</div>`;
                searchDropdown.classList.remove('d-none');
                return;
            }
            searchResults = res.items.slice(0, 15);
            searchActiveIdx = 0;
            renderSearchDropdown();
        } catch (err) {
            hideSearchDropdown();
        }
    }

    function renderSearchDropdown() {
        if (!searchResults.length) {
            hideSearchDropdown();
            return;
        }
        searchDropdown.innerHTML = searchResults.map((it, idx) => `
            <div class="pos-search-item ${idx === searchActiveIdx ? 'active' : ''}" data-idx="${idx}">
                <div>
                    <div class="fw-semibold text-dark">${esc(it.name)}</div>
                    <div class="text-muted small">
                        ${it.barcode ? `<span class="font-monospace">${esc(it.barcode)}</span> &bull; ` : ''}
                        Stock: ${fmtQty(it.current_stock ?? 0)} ${esc(it.unit_name || 'PCS')}
                    </div>
                </div>
                <div class="text-end fw-bold text-primary text-nowrap">${fmtMoney(it.selling_rate ?? 0)}</div>
            </div>
        `).join('');
        searchDropdown.classList.remove('d-none');
    }

    if (searchDropdown) {
        searchDropdown.addEventListener('mousedown', e => {
            const row = e.target.closest('.pos-search-item');
            if (!row) return;
            e.preventDefault();
            const it = searchResults[Number(row.dataset.idx)];
            if (it) {
                addItemToCart(it, { barcode: it.barcode || '' });
                scanInput.value = '';
                hideSearchDropdown();
                focusScanner();
            }
        });
    }

    if (scanInput) {
        scanInput.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown' && searchResults.length > 0 && !searchDropdown.classList.contains('d-none')) {
                e.preventDefault();
                searchActiveIdx = (searchActiveIdx + 1) % searchResults.length;
                renderSearchDropdown();
                return;
            }
            if (e.key === 'ArrowUp' && searchResults.length > 0 && !searchDropdown.classList.contains('d-none')) {
                e.preventDefault();
                searchActiveIdx = (searchActiveIdx - 1 + searchResults.length) % searchResults.length;
                renderSearchDropdown();
                return;
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                e.stopPropagation();
                // If user actively selected an item via arrow keys from dropdown, add it
                if (!searchDropdown.classList.contains('d-none') && searchActiveIdx >= 0 && searchResults[searchActiveIdx] && scanInput.dataset.manualSearch === '1') {
                    const it = searchResults[searchActiveIdx];
                    addItemToCart(it, { barcode: it.barcode || '' });
                    scanInput.value = '';
                    scanInput.dataset.manualSearch = '0';
                    hideSearchDropdown();
                    focusScanner();
                    return;
                }
                // Default scanner Enter -> exact barcode lookup
                scanInput.dataset.manualSearch = '0';
                processBarcodeScan(scanInput.value);
                return;
            }
            if (e.key === 'Escape') {
                hideSearchDropdown();
                scanInput.value = '';
                scanInput.dataset.manualSearch = '0';
            }
        });

        scanInput.addEventListener('input', () => {
            const val = scanInput.value.trim();
            clearTimeout(searchTimer);
            // Fast manual search suggestion only when user pauses typing 260ms (never blocks fast scanner bursts!)
            if (val.length >= 2 && /[a-zA-Z\s]/.test(val)) {
                searchTimer = setTimeout(() => {
                    scanInput.dataset.manualSearch = '1';
                    performManualItemSearch(val);
                }, 260);
            } else {
                scanInput.dataset.manualSearch = '0';
                hideSearchDropdown();
            }
        });
    }

    if (btnSearchItem) {
        btnSearchItem.addEventListener('click', () => {
            scanInput.dataset.manualSearch = '1';
            const q = scanInput.value.trim();
            if (q) {
                performManualItemSearch(q);
            } else {
                performManualItemSearch(' ');
            }
            scanInput.focus();
        });
    }

    document.addEventListener('click', e => {
        if (!e.target.closest('#posBarcodeInput') && !e.target.closest('#posSearchDropdown') && !e.target.closest('#posBtnSearchItem')) {
            hideSearchDropdown();
        }
    });

    /* =========================================================================
     * CUSTOMER SELECTION — REUSES EXACT NORMAL SALES ENTRY `initEntitySearch()`
     * ========================================================================= */
    function onPosCustomerSelected(cust) {
        if (!cust) return;
        selectedCustomerId = Number(cust.id);
        if (custModalAlert) custModalAlert.classList.add('d-none');
        if (selectedCustLabel) {
            selectedCustLabel.textContent = cust.name + (cust.mobile ? ` (${cust.mobile})` : '');
        }
        if (custInfoBadge) {
            const parts = [];
            if (cust.state) parts.push(`<i class="bi bi-geo-alt me-1"></i>${esc(cust.state)}`);
            if (cust.gstin) parts.push(`<i class="bi bi-shield-check me-1"></i>${esc(cust.gstin)}`);
            const due = num(cust.invoice_outstanding || 0);
            parts.push(`<span class="${due > 0 ? 'text-danger fw-semibold' : 'text-success'}">Due: ${fmtMoney(due)}</span>`);
            custInfoBadge.innerHTML = parts.join(' &nbsp;&bull;&nbsp; ');
        }
        window.IS_INTERSTATE = isInterstateCurrent();
        if (suppressAutoFocusOnSelect) return;
        // Move focus cleanly to Payment Mode (if shown) or Confirm button — never accidentally auto-save
        setTimeout(() => {
            if (directPayModeEl) {
                directPayModeEl.focus();
            } else if (btnConfirmCustomer) {
                btnConfirmCustomer.focus();
            }
        }, 25);
    }

    function onPosCustomerCleared() {
        selectedCustomerId = 0;
        if (selectedCustLabel) selectedCustLabel.textContent = 'None selected';
        if (custInfoBadge) custInfoBadge.innerHTML = '';
        window.IS_INTERSTATE = false;
    }

    if (typeof window.initEntitySearch === 'function' && custSearchInput && custHiddenInput && custDropdownEl) {
        customerSearchApi = window.initEntitySearch({
            inputId: 'customerSearchInput',
            hiddenId: 'customerSelect',
            dropdownId: 'customerDropdownList',
            clearBtnId: 'btnClearCustomer',
            dataList: customers,
            entityType: 'customer',
            onSelect: onPosCustomerSelected,
            onClear: onPosCustomerCleared,
            quickCreate: qcModalEl ? {
                modalId: 'quickCustomerModal',
                formId: 'quickCustomerForm',
                nameInputId: 'quickCustomerName',
                alertId: 'quickCustomerAlert',
                label: 'Customer',
            } : null,
        });
        window.customerSearchApi = customerSearchApi;
    }

    // Pressing Escape while dropdown is open closes ONLY the dropdown (keeps Customer modal open).
    // Pressing Enter when a customer is ALREADY selected (and dropdown is closed) immediately
    // advances to "Continue to Payment Settlement" (or Save Invoice when settlement is OFF).
    if (custSearchInput && custDropdownEl) {
        custSearchInput.addEventListener('keydown', e => {
            if (e.key === 'Escape' && !custDropdownEl.classList.contains('d-none')) {
                e.preventDefault();
                e.stopPropagation();
                custDropdownEl.classList.add('d-none');
                return;
            }
            if (e.key === 'Enter' && custHiddenInput && custHiddenInput.value && selectedCustomerId > 0 && custDropdownEl.classList.contains('d-none')) {
                e.preventDefault();
                e.stopPropagation();
                proceedAfterCustomerSelected();
            }
        }, true);
    }

    // Also allow pressing Enter inside the Customer modal (when a customer is selected, dropdown closed,
    // and focus is not on Cancel/Close/Back/+ buttons) to proceed cleanly to Payment Settlement.
    if (custModalEl) {
        custModalEl.addEventListener('keydown', e => {
            if (e.key !== 'Enter') return;
            if (!custHiddenInput || !custHiddenInput.value || selectedCustomerId <= 0) return;
            if (custDropdownEl && !custDropdownEl.classList.contains('d-none')) return;
            if (qcModalEl && qcModalEl.classList.contains('show')) return;
            const tgt = e.target;
            if (tgt && tgt.closest('button') && tgt.closest('button').id !== 'posBtnConfirmCustomer') return;
            if (tgt === custSearchInput) return; // handled above
            e.preventDefault();
            e.stopPropagation();
            proceedAfterCustomerSelected();
        });
    }

    if (directPayModeEl && directPaidWrap) {
        directPayModeEl.addEventListener('change', () => {
            const m = directPayModeEl.value;
            directPaidWrap.classList.toggle('d-none', m !== 'credit' && m !== 'cheque');
        });
    }

    function openCustomerModal() {
        if (!CFG.canCreateSale) {
            showFeedback('danger', 'You do not have permission to create sales invoices.');
            return;
        }
        if (cart.length === 0) {
            playBeep(false);
            showFeedback('warning', 'Scan or add at least one item before saving the bill.');
            focusScanner();
            return;
        }
        const t = updateSummaryUI();
        document.getElementById('posCustModalTotal').textContent = fmtMoney(t.grandTotal);
        document.getElementById('posCustModalItems').textContent = `${t.itemCount} item${t.itemCount === 1 ? '' : 's'} (${fmtQty(t.totalQty)} qty)`;
        custModalAlert.classList.add('d-none');

        // Pre-populate default Walk-in customer only when nothing selected yet
        // Suppress button auto-focus so cursor stays in the Customer search box with dropdown ready
        suppressAutoFocusOnSelect = true;
        try {
            if (!selectedCustomerId && CFG.defaultWalkInCustomerId) {
                const defCust = customers.find(c => Number(c.id) === Number(CFG.defaultWalkInCustomerId));
                if (defCust && customerSearchApi) {
                    customerSearchApi.selectEntity(defCust);
                }
            } else if (selectedCustomerId) {
                const cur = getSelectedCustomer();
                if (cur && customerSearchApi) {
                    customerSearchApi.selectEntity(cur);
                }
            }
        } finally {
            suppressAutoFocusOnSelect = false;
        }

        const m = window.bootstrap?.Modal?.getOrCreateInstance(custModalEl);
        if (m) m.show();
    }

    if (custModalEl) {
        custModalEl.addEventListener('shown.bs.modal', () => {
            if (custSearchInput) {
                custSearchInput.focus();
                custSearchInput.select();
            }
        });
        custModalEl.addEventListener('hidden.bs.modal', () => {
            if (custDropdownEl) custDropdownEl.classList.add('d-none');
            if (!pendingReopenCustomerOnQcClose) {
                focusScanner();
            }
        });
    }

    // Quick New Customer workflow — reuses exact Sales Entry modal & Enter-to-Create behavior
    if (btnOpenQuickCust && qcModalEl) {
        btnOpenQuickCust.addEventListener('click', () => {
            const typed = custSearchInput ? custSearchInput.value.trim() : '';
            if (typeof window.openQuickPartyModal === 'function') {
                window.openQuickPartyModal({
                    modalId: 'quickCustomerModal',
                    formId: 'quickCustomerForm',
                    nameInputId: 'quickCustomerName',
                    alertId: 'quickCustomerAlert',
                    prefillName: typed,
                    returnFocusId: 'customerSearchInput',
                });
            }
        });
    }

    if (qcModalEl) {
        qcModalEl.addEventListener('show.bs.modal', () => {
            // Hide Customer modal cleanly underneath when Quick Customer opens via Enter or "+" button
            const cm = window.bootstrap?.Modal?.getInstance(custModalEl);
            if (cm && custModalEl.classList.contains('show')) {
                pendingReopenCustomerOnQcClose = true;
                cm.hide();
            }
        });
        qcModalEl.addEventListener('shown.bs.modal', () => {
            qcModalEl.dataset.quickOpening = '';
            const nameEl = document.getElementById('quickCustomerName');
            if (nameEl) {
                nameEl.focus();
                nameEl.select();
            }
        });
        qcModalEl.addEventListener('hidden.bs.modal', () => {
            qcModalEl.dataset.quickOpening = '';
            if (pendingReopenCustomerOnQcClose) {
                pendingReopenCustomerOnQcClose = false;
                const cm = window.bootstrap?.Modal?.getOrCreateInstance(custModalEl);
                if (cm) cm.show();
                if (qcJustCreated) {
                    qcJustCreated = false;
                    // Return straight to the Customer modal with newly created customer auto-selected
                    setTimeout(() => {
                        if (btnConfirmCustomer) btnConfirmCustomer.focus();
                    }, 180);
                }
            }
        });
    }

    if (qcForm) {
        qcForm.addEventListener('submit', async e => {
            e.preventDefault();
            const origHtml = qcSubmitBtn.innerHTML;
            qcAlert.classList.add('d-none');
            qcSubmitBtn.disabled = true;
            qcSubmitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating...';

            try {
                const resp = await fetch(CFG.urls.quickCustomer, {
                    method: 'POST',
                    body: new FormData(qcForm),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const rawText = await resp.text();
                let res;
                try {
                    res = JSON.parse(rawText);
                } catch (parseErr) {
                    qcAlert.textContent = 'Server returned an unexpected response. Please try again.';
                    qcAlert.classList.remove('d-none');
                    return;
                }
                if (!res.success || !res.data) {
                    qcAlert.textContent = res.error || res.message || 'Failed to create customer.';
                    qcAlert.classList.remove('d-none');
                    return;
                }
                const nc = res.data;
                const newCustObj = {
                    id: Number(nc.id),
                    name: String(nc.name || ''),
                    mobile: String(nc.mobile || ''),
                    gstin: String(nc.gstin || ''),
                    state: String(nc.state || ''),
                    state_code: String(nc.state_code || ''),
                    invoice_outstanding: 0,
                };
                customers.unshift(newCustObj);
                selectedCustomerId = newCustObj.id;
                qcJustCreated = true;

                if (customerSearchApi && typeof customerSearchApi.selectEntity === 'function') {
                    customerSearchApi.selectEntity(newCustObj);
                } else {
                    onPosCustomerSelected(newCustObj);
                }

                qcForm.reset();
                const qm = window.bootstrap?.Modal?.getInstance(qcModalEl);
                if (qm) qm.hide();
            } catch (err) {
                qcAlert.textContent = 'Network error while creating customer. Please try again.';
                qcAlert.classList.remove('d-none');
            } finally {
                qcSubmitBtn.disabled = false;
                qcSubmitBtn.innerHTML = origHtml;
            }
        });
    }

    /* =========================================================================
     * SAVE WORKFLOW: CUSTOMER -> OPTIONAL SETTLEMENT WINDOW -> ATOMIC SAVE
     * ========================================================================= */
    function proceedAfterCustomerSelected() {
        const cust = getSelectedCustomer();
        if (!cust) {
            custModalAlert.textContent = 'Please select an existing customer or click New Customer to create one.';
            custModalAlert.classList.remove('d-none');
            return;
        }
        custModalAlert.classList.add('d-none');

        const totals = updateSummaryUI();
        const cm = window.bootstrap?.Modal?.getInstance(custModalEl);

        if (CFG.enableSettlementWindow && typeof window.openVoucherSettlementModal === 'function') {
            if (cm) cm.hide();
            setTimeout(() => {
                window.openVoucherSettlementModal(
                    totals.grandTotal,
                    entries => submitPosSale(cust.id, true, entries),
                    { confirmLabel: '<i class="bi bi-check2-circle me-1"></i> Confirm Settlement &amp; Save' }
                );
            }, 180);
            return;
        }

        // Settlement Window disabled -> save directly with selected payment mode
        submitPosSale(cust.id, false, []);
    }

    if (btnConfirmCustomer) {
        btnConfirmCustomer.addEventListener('click', proceedAfterCustomerSelected);
    }

    async function submitPosSale(customerId, usedSettlementWindow, settlementEntries) {
        if (isSaving) return;
        isSaving = true;
        const origBtnHtml = btnConfirmCustomer ? btnConfirmCustomer.innerHTML : '';
        if (btnConfirmCustomer) {
            btnConfirmCustomer.disabled = true;
            btnConfirmCustomer.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
        }

        try {
            const fd = new FormData();
            fd.append('_token', CFG.csrfToken);
            fd.append('submit_token', submitToken);
            fd.append('customer_id', String(customerId));
            fd.append('invoice_date', invoiceDateEl?.value || new Date().toISOString().slice(0, 10));
            fd.append('sales_type', CFG.isCompositionSale ? 'bill_of_supply' : 'tax_invoice');

            if (usedSettlementWindow) {
                fd.append('settlement_window_used', '1');
                (settlementEntries || []).forEach((s, i) => {
                    fd.append(`settlements[${i}][payment_mode]`, String(s.payment_mode || 'cash'));
                    fd.append(`settlements[${i}][account_id]`, String(s.account_id || ''));
                    fd.append(`settlements[${i}][amount]`, String(s.amount || 0));
                    if (s.reference_no) fd.append(`settlements[${i}][reference_no]`, String(s.reference_no));
                });
            } else {
                const pm = directPayModeEl ? directPayModeEl.value : 'cash';
                fd.append('payment_mode', pm);
                fd.append('paid_amount', directPaidInput ? String(num(directPaidInput.value)) : '0');
            }

            cart.forEach((line, idx) => {
                const c = computeLine(line);
                fd.append(`items[${idx}][item_id]`, String(line.item_id));
                fd.append(`items[${idx}][item_name]`, String(line.item_name));
                fd.append(`items[${idx}][barcode]`, String(line.barcode || ''));
                fd.append(`items[${idx}][unit_name]`, String(line.unit_name || 'PCS'));
                fd.append(`items[${idx}][quantity]`, String(line.quantity));
                fd.append(`items[${idx}][rate]`, String(round2(line.rate)));
                fd.append(`items[${idx}][discount_mode]`, String(line.discount_mode || 'percent'));
                fd.append(`items[${idx}][discount_percent]`, String(c.discPct));
                fd.append(`items[${idx}][discount_amount]`, String(c.discAmt));
                fd.append(`items[${idx}][gst_rate]`, String(CFG.collectGst ? line.gst_rate : 0));
            });

            // Forward Bill Adjustments rows if enabled
            if (CFG.enableBillAdjustments) {
                document.querySelectorAll('#billAdjustmentsBody input, #billAdjustmentsBody select').forEach(inp => {
                    if (inp.name) fd.append(inp.name, inp.value);
                });
            }

            const resp = await fetch(CFG.urls.store, {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const rawText = await resp.text();
            let res;
            try {
                res = JSON.parse(rawText);
            } catch (parseErr) {
                playBeep(false);
                const swModal = window.bootstrap?.Modal?.getInstance(document.getElementById('voucherSettlementModal'));
                if (swModal) swModal.hide();
                const cm = window.bootstrap?.Modal?.getOrCreateInstance(custModalEl);
                custModalAlert.textContent = `Server returned an unexpected response (HTTP ${resp.status}). Your scanned items are preserved — please retry.`;
                custModalAlert.classList.remove('d-none');
                if (cm) cm.show();
                showFeedback('danger', 'Unexpected server response — cart preserved.');
                return;
            }
            if (res.next_submit_token) {
                submitToken = res.next_submit_token;
            }

            if (!resp.ok || !res.success) {
                playBeep(false);
                // Preserve cart completely so user can retry!
                const swModal = window.bootstrap?.Modal?.getInstance(document.getElementById('voucherSettlementModal'));
                if (swModal) swModal.hide();
                const cm = window.bootstrap?.Modal?.getOrCreateInstance(custModalEl);
                custModalAlert.textContent = res.message || 'Failed to save invoice. Your scanned items are preserved — please retry.';
                custModalAlert.classList.remove('d-none');
                if (cm) cm.show();
                showFeedback('danger', res.message || 'Invoice save failed. Cart preserved.');
                return;
            }

            // Verified save success -> reset cart & close modals cleanly
            const cmInst = window.bootstrap?.Modal?.getInstance(custModalEl);
            if (cmInst) cmInst.hide();
            const swInst = window.bootstrap?.Modal?.getInstance(document.getElementById('voucherSettlementModal'));
            if (swInst) swInst.hide();

            if (invoiceNoPreviewEl && res.next_invoice_number) {
                invoiceNoPreviewEl.value = res.next_invoice_number;
            }

            cart = [];
            if (directPaidInput) directPaidInput.value = '0.00';
            const baBody = document.getElementById('billAdjustmentsBody');
            if (baBody) baBody.innerHTML = '';
            selectedCustomerId = CFG.defaultWalkInCustomerId ? Number(CFG.defaultWalkInCustomerId) : 0;
            if (customerSearchApi && typeof customerSearchApi.clearEntity === 'function') {
                customerSearchApi.clearEntity();
            } else {
                onPosCustomerCleared();
            }
            renderCart();

            // Show Success Modal with Print / View / New Bill
            document.getElementById('posSavedInvNo').textContent = res.invoice_number || ('#' + res.sale_id);
            document.getElementById('posSavedSummary').innerHTML =
                `Total: <strong>${fmtMoney(res.grand_total)}</strong> &nbsp;|&nbsp; Paid: <strong class="text-success">${fmtMoney(res.paid_amount)}</strong>` +
                (num(res.balance_amount) > 0 ? ` &nbsp;|&nbsp; Balance: <strong class="text-danger">${fmtMoney(res.balance_amount)}</strong>` : ' &nbsp;|&nbsp; <span class="badge bg-success">PAID</span>');
            const warnEl = document.getElementById('posSavedWarnings');
            if (warnEl) {
                if (Array.isArray(res.warnings) && res.warnings.length > 0) {
                    warnEl.textContent = res.warnings.join(' ');
                    warnEl.classList.remove('d-none');
                } else {
                    warnEl.classList.add('d-none');
                }
            }
            const printBtn = document.getElementById('posSavedPrintBtn');
            if (printBtn) printBtn.href = res.print_url || '#';
            const viewBtn = document.getElementById('posSavedViewBtn');
            if (viewBtn) viewBtn.href = res.view_url || '#';

            playBeep(true);
            const sm = window.bootstrap?.Modal?.getOrCreateInstance(successModalEl);
            if (sm) sm.show();
        } catch (err) {
            playBeep(false);
            custModalAlert.textContent = 'Network interruption while saving invoice. Your scanned items are safely preserved — please retry.';
            custModalAlert.classList.remove('d-none');
            const cm = window.bootstrap?.Modal?.getOrCreateInstance(custModalEl);
            if (cm) cm.show();
            showFeedback('danger', 'Network error — cart preserved for retry.');
        } finally {
            isSaving = false;
            if (btnConfirmCustomer) {
                btnConfirmCustomer.disabled = false;
                btnConfirmCustomer.innerHTML = origBtnHtml;
            }
        }
    }

    if (successModalEl) {
        const getSuccessActions = () => Array.from(successModalEl.querySelectorAll('.pos-success-action'));

        successModalEl.addEventListener('shown.bs.modal', () => {
            const printBtn = document.getElementById('posSavedPrintBtn');
            const fallbackBtn = document.getElementById('posBtnNewBill');
            (printBtn || fallbackBtn || getSuccessActions()[0])?.focus();
        });

        successModalEl.addEventListener('keydown', e => {
            const actions = getSuccessActions();
            if (!actions.length) return;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                e.preventDefault();
                const idx = actions.indexOf(document.activeElement);
                const next = idx < 0 ? 0 : (idx + 1) % actions.length;
                actions[next].focus();
            } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                e.preventDefault();
                const idx = actions.indexOf(document.activeElement);
                const prev = idx < 0 ? actions.length - 1 : (idx - 1 + actions.length) % actions.length;
                actions[prev].focus();
            }
        });

        successModalEl.addEventListener('hidden.bs.modal', () => {
            focusScanner();
        });
    }

    /* =========================================================================
     * ACTION BUTTONS & GLOBAL KEYBOARD SHORTCUTS
     * ========================================================================= */
    if (btnSaveProceed) {
        btnSaveProceed.addEventListener('click', openCustomerModal);
    }

    if (btnClearBill) {
        btnClearBill.addEventListener('click', () => {
            if (cart.length === 0) {
                focusScanner();
                return;
            }
            if (window.confirm('Clear all scanned items from the current POS bill?')) {
                cart = [];
                const baBody = document.getElementById('billAdjustmentsBody');
                if (baBody) baBody.innerHTML = '';
                renderCart();
                showFeedback('warning', 'Bill cleared. Ready to scan.');
                focusScanner();
            }
        });
    }

    if (btnToggleSound) {
        btnToggleSound.addEventListener('click', () => {
            soundEnabled = !soundEnabled;
            soundIcon.className = soundEnabled ? 'bi bi-volume-up-fill' : 'bi bi-volume-mute-fill text-muted';
            focusScanner();
        });
    }

    document.addEventListener('keydown', e => {
        const modalOpen = !!document.querySelector('.modal.show');
        if (e.key === 'F2') {
            e.preventDefault();
            if (!modalOpen) focusScanner(true);
        } else if (e.key === 'F4') {
            e.preventDefault();
            if (!modalOpen && btnSearchItem) btnSearchItem.click();
        } else if (e.key === 'F9' || (e.ctrlKey && e.key === 'Enter')) {
            e.preventDefault();
            if (!modalOpen) openCustomerModal();
        }
    });

    // Recompute POS live totals when user edits optional Bill Adjustments grid
    document.getElementById('billAdjustmentsBody')?.addEventListener('input', () => updateSummaryUI());
    document.getElementById('billAdjustmentsBody')?.addEventListener('change', () => updateSummaryUI());
    document.getElementById('billAdjustmentsBody')?.addEventListener('click', () => setTimeout(updateSummaryUI, 20));

    // Initial boot: render empty cart & focus barcode scanner immediately
    renderCart();
    focusScanner();
})();
