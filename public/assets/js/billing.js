/**
 * MYSLIP.IN — Dynamic Billing Grid, Type & Select Autocomplete, and Real-time Tax Calculator
 */

let itemRowCount = 0;
let currentHighlightedItemIndex = {};

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

/**
 * Shared safe opener for Quick Add Customer / Vendor / Account modals.
 * Prevents duplicate openings, trims & prefills the typed name, and preserves transaction state on close.
 */
function openQuickPartyModal(options) {
    if (!options || !options.modalId) return false;
    const modalEl = document.getElementById(options.modalId);
    if (!modalEl) return false;

    // Guard against duplicate openings from repeated Enter key presses
    if (modalEl.classList.contains('show') || modalEl.dataset.quickOpening === '1') {
        return false;
    }

    const trimmedName = (options.prefillName || '').trim();
    modalEl.dataset.quickOpening = '1';
    modalEl.dataset.pendingPrefill = trimmedName;
    if (options.returnFocusId) {
        modalEl.dataset.returnFocusId = options.returnFocusId;
    }

    if (options.alertId) {
        const alertEl = document.getElementById(options.alertId);
        if (alertEl) {
            alertEl.classList.add('d-none');
            alertEl.textContent = '';
        }
    }

    if (options.formId) {
        const formEl = document.getElementById(options.formId);
        if (formEl) formEl.reset();
    }

    if (options.nameInputId) {
        const nameInput = document.getElementById(options.nameInputId);
        if (nameInput) {
            nameInput.value = trimmedName;
        }
    }

    if (window.bootstrap && window.bootstrap.Modal) {
        const modalInstance = window.bootstrap.Modal.getOrCreateInstance(modalEl);
        modalInstance.show();
    } else {
        modalEl.dataset.quickOpening = '';
        return false;
    }

    return true;
}

/**
 * Type & Select Autocomplete for Customer and Vendor selection (with Smart Enter-to-Create)
 */
function initEntitySearch(config) {
    const searchInput = document.getElementById(config.inputId);
    const hiddenInput = document.getElementById(config.hiddenId);
    const dropdown = document.getElementById(config.dropdownId);
    const clearBtn = config.clearBtnId ? document.getElementById(config.clearBtnId) : null;
    const items = config.dataList || [];
    const quickCreate = config.quickCreate || null;
    let highlightedIndex = -1;

    if (!searchInput || !hiddenInput || !dropdown) return null;

    function normalizeText(str) {
        return String(str || '').trim().toLowerCase();
    }

    function findExactMatch(rawText) {
        const q = normalizeText(rawText);
        if (!q) return null;
        return items.find(it => normalizeText(it.name) === q) || null;
    }

    function filterEntities(rawQuery) {
        const query = normalizeText(rawQuery);
        if (!query) return items.slice();
        return items.filter(it =>
            (it.name && it.name.toLowerCase().includes(query)) ||
            (it.mobile && String(it.mobile).includes(query)) ||
            (it.gstin && it.gstin.toLowerCase().includes(query))
        );
    }

    function triggerQuickCreate(rawName) {
        if (!quickCreate) return false;
        const trimmed = String(rawName || '').trim();
        if (!trimmed) return false;
        dropdown.classList.add('d-none');
        highlightedIndex = -1;
        return openQuickPartyModal({
            modalId: quickCreate.modalId,
            formId: quickCreate.formId,
            nameInputId: quickCreate.nameInputId,
            alertId: quickCreate.alertId,
            prefillName: trimmed,
            returnFocusId: config.inputId
        });
    }

    function renderOptions(filteredList, rawQuery = '') {
        const trimmedQuery = String(rawQuery || '').trim();
        const hasExact = trimmedQuery ? !!findExactMatch(trimmedQuery) : false;
        const entityLabel = quickCreate?.label || (config.entityType === 'vendor' ? 'Vendor' : 'Customer');

        if (!filteredList.length) {
            if (quickCreate && trimmedQuery) {
                dropdown.innerHTML = `
                    <div class="p-3 text-center text-muted small">
                        <div class="mb-2"><i class="bi bi-search me-1"></i> No matching ${escapeHtml(config.entityType || 'entry')} found for <strong>"${escapeHtml(trimmedQuery)}"</strong></div>
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold type-select-create-btn">
                            <i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(trimmedQuery)}" as New ${escapeHtml(entityLabel)} <kbd class="ms-1 bg-primary text-white">Enter</kbd>
                        </button>
                    </div>
                `;
                dropdown.querySelector('.type-select-create-btn')?.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    triggerQuickCreate(trimmedQuery);
                });
            } else {
                dropdown.innerHTML = `<div class="p-3 text-center text-muted small"><i class="bi bi-search me-1"></i> No matching ${escapeHtml(config.entityType || 'entry')} found</div>`;
            }
            dropdown.classList.remove('d-none');
            return;
        }

        let html = '';
        filteredList.slice(0, 20).forEach((item, idx) => {
            const due = parseFloat(item.invoice_outstanding || item.bill_outstanding || 0);
            const dueLabel = config.entityType === 'vendor' ? 'Payable' : 'Due';
            html += `
                <div class="type-select-option ${idx === highlightedIndex ? 'active' : ''}" data-idx="${idx}" data-id="${item.id}">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="fw-bold text-dark">${escapeHtml(item.name)}</div>
                            <div class="text-muted small">
                                ${item.mobile ? '<i class="bi bi-phone me-1"></i>' + escapeHtml(item.mobile) : 'No Phone'}
                                ${item.state ? ' • ' + escapeHtml(item.state) : ''}
                                ${item.gstin ? ' • GST: ' + escapeHtml(item.gstin) : ''}
                            </div>
                        </div>
                        <div class="text-end ps-2">
                            <span class="badge ${due > 0 ? (config.entityType === 'vendor' ? 'bg-warning-subtle text-warning' : 'bg-danger-subtle text-danger') : 'bg-success-subtle text-success'}">
                                ${dueLabel}: ₹${due.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2})}
                            </span>
                        </div>
                    </div>
                </div>
            `;
        });

        if (quickCreate && trimmedQuery && !hasExact && !hiddenInput.value) {
            html += `
                <div class="border-top bg-light px-3 py-2 d-flex justify-content-between align-items-center small type-select-create-btn" style="cursor:pointer;">
                    <span class="text-primary fw-semibold"><i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(trimmedQuery)}" as New ${escapeHtml(entityLabel)}</span>
                    <span class="badge bg-primary-subtle text-primary">Press Enter</span>
                </div>
            `;
        }

        dropdown.innerHTML = html;
        dropdown.classList.remove('d-none');

        dropdown.querySelectorAll('.type-select-option').forEach(el => {
            el.addEventListener('mousedown', function(e) {
                e.preventDefault();
                const id = parseInt(this.getAttribute('data-id'), 10);
                const selItem = items.find(it => parseInt(it.id, 10) === id);
                if (selItem) {
                    selectEntity(selItem);
                }
            });
        });

        dropdown.querySelector('.type-select-create-btn')?.addEventListener('mousedown', function(e) {
            e.preventDefault();
            triggerQuickCreate(trimmedQuery);
        });
    }

    function selectEntity(item) {
        hiddenInput.value = item.id;
        searchInput.value = item.name + (item.mobile ? ` (${item.mobile})` : '');
        searchInput.classList.remove('is-invalid');
        if (clearBtn) clearBtn.classList.remove('d-none');
        dropdown.classList.add('d-none');
        highlightedIndex = -1;

        if (typeof config.onSelect === 'function') {
            config.onSelect(item);
        }
    }

    function clearEntity() {
        hiddenInput.value = '';
        searchInput.value = '';
        if (clearBtn) clearBtn.classList.add('d-none');
        dropdown.classList.add('d-none');
        highlightedIndex = -1;

        if (typeof config.onClear === 'function') {
            config.onClear();
        }
        searchInput.focus();
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', function(e) {
            e.preventDefault();
            clearEntity();
        });
    }

    searchInput.addEventListener('focus', function() {
        const query = hiddenInput.value ? '' : this.value;
        const filtered = filterEntities(query);
        highlightedIndex = -1;
        renderOptions(filtered, query);
    });

    searchInput.addEventListener('input', function() {
        if (hiddenInput.value) {
            hiddenInput.value = '';
            if (typeof config.onClear === 'function') {
                config.onClear();
            }
        }
        if (clearBtn) {
            clearBtn.classList.toggle('d-none', !this.value.trim());
        }

        const filtered = filterEntities(this.value);
        highlightedIndex = -1;
        renderOptions(filtered, this.value);
    });

    searchInput.addEventListener('keydown', function(e) {
        const options = dropdown.querySelectorAll('.type-select-option');
        const isDropdownOpen = !dropdown.classList.contains('d-none');

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!isDropdownOpen) {
                const query = hiddenInput.value ? '' : searchInput.value;
                renderOptions(filterEntities(query), query);
                const freshOpts = dropdown.querySelectorAll('.type-select-option');
                if (freshOpts.length) {
                    highlightedIndex = 0;
                    updateHighlight(freshOpts);
                }
                return;
            }
            if (options.length) {
                highlightedIndex = Math.min(highlightedIndex + 1, options.length - 1);
                updateHighlight(options);
            }
            return;
        }

        if (e.key === 'ArrowUp') {
            if (!isDropdownOpen || !options.length) return;
            e.preventDefault();
            highlightedIndex = Math.max(highlightedIndex - 1, 0);
            updateHighlight(options);
            return;
        }

        if (e.key === 'Escape') {
            dropdown.classList.add('d-none');
            highlightedIndex = -1;
            return;
        }

        if (e.key === 'Enter') {
            // Always prevent Enter inside Customer/Vendor search from accidentally submitting the transaction form
            e.preventDefault();

            // 1. If a suggestion is highlighted via keyboard navigation, always select it first
            //    (even when a previous/default customer or vendor is already selected)
            if (isDropdownOpen && highlightedIndex >= 0 && options[highlightedIndex]) {
                const id = parseInt(options[highlightedIndex].getAttribute('data-id'), 10);
                const selItem = items.find(it => parseInt(it.id, 10) === id);
                if (selItem) {
                    selectEntity(selItem);
                    return;
                }
            }

            // 2. If an existing customer/vendor is already selected and no new option is highlighted, advance
            if (hiddenInput.value) {
                dropdown.classList.add('d-none');
                if (typeof window.focusNextFormField === 'function') {
                    window.focusNextFormField(searchInput);
                }
                return;
            }

            const trimmed = searchInput.value.trim();
            if (!trimmed) {
                return;
            }

            // 3. If an exact case-insensitive match exists, select it (avoids duplicates)
            const exact = findExactMatch(trimmed);
            if (exact) {
                selectEntity(exact);
                return;
            }

            // 4. Otherwise open the existing Add New Customer/Vendor modal with trimmed name prefilled
            if (quickCreate) {
                triggerQuickCreate(trimmed);
            } else if (isDropdownOpen && options.length === 1) {
                const id = parseInt(options[0].getAttribute('data-id'), 10);
                const selItem = items.find(it => parseInt(it.id, 10) === id);
                if (selItem) selectEntity(selItem);
            }
        }
    });

    function updateHighlight(options) {
        options.forEach((el, idx) => {
            el.classList.toggle('active', idx === highlightedIndex);
            if (idx === highlightedIndex) {
                el.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    document.addEventListener('click', function(e) {
        if (!searchInput.contains(e.target) && !dropdown.contains(e.target) && (!clearBtn || !clearBtn.contains(e.target))) {
            dropdown.classList.add('d-none');
        }
    });

    return {
        selectEntity,
        clearEntity,
        findExactMatch
    };
}

/**
 * Type, Search & Select Autocomplete for All Ledger Account Heads (Receipts & Payments, with Smart Enter-to-Create)
 */
function initAccountSearch(config) {
    const searchInput = document.getElementById(config.inputId);
    const hiddenInput = document.getElementById(config.hiddenId);
    const dropdown = document.getElementById(config.dropdownId);
    const clearBtn = config.clearBtnId ? document.getElementById(config.clearBtnId) : null;
    const items = Array.isArray(config.dataList) ? config.dataList : [];
    const quickCreate = config.quickCreate || null;
    let highlightedIndex = -1;
    let currentFiltered = [];

    if (!searchInput || !hiddenInput || !dropdown) return null;

    const categoryBadgeClass = {
        assets: 'bg-primary-subtle text-primary',
        liabilities: 'bg-warning-subtle text-warning',
        income: 'bg-success-subtle text-success',
        expenses: 'bg-danger-subtle text-danger',
        capital: 'bg-info-subtle text-info'
    };

    function stripPartyPrefix(name) {
        return String(name || '').replace(/^(customer|vendor)\s*-\s*/i, '').trim().toLowerCase();
    }

    function findExactMatch(text) {
        const q = (text || '').trim().toLowerCase();
        if (!q) return null;
        return items.find(it => {
            const rawName = (it.name || '').trim().toLowerCase();
            return rawName === q || stripPartyPrefix(it.name) === q;
        }) || null;
    }

    function filterAccounts(rawQuery) {
        const query = (rawQuery || '').trim().toLowerCase();
        if (!query) return items.slice();

        const scored = [];
        for (const it of items) {
            const name = (it.name || '').toLowerCase();
            const stripped = stripPartyPrefix(it.name);
            const group = (it.group_name || '').toLowerCase();
            const category = (it.category || '').toLowerCase();
            const mobile = (it.mobile || '').toLowerCase();
            const gstin = (it.gstin || '').toLowerCase();
            const state = (it.state || '').toLowerCase();

            let score = 0;
            if (name === query || stripped === query) score = 100;
            else if (name.startsWith(query) || stripped.startsWith(query)) score = 80;
            else if (name.includes(query)) score = 60;
            else if (group.includes(query) || category.includes(query)) score = 40;
            else if (mobile.includes(query) || gstin.includes(query) || state.includes(query)) score = 30;

            if (score > 0) {
                scored.push({ it, score });
            }
        }

        scored.sort((a, b) => b.score - a.score || (a.it.name || '').localeCompare(b.it.name || ''));
        return scored.map(s => s.it);
    }

    function triggerQuickCreate(rawName) {
        if (!quickCreate) return false;
        const trimmed = String(rawName || '').trim();
        if (!trimmed) return false;
        dropdown.classList.add('d-none');
        highlightedIndex = -1;
        return openQuickPartyModal({
            modalId: quickCreate.modalId,
            formId: quickCreate.formId,
            nameInputId: quickCreate.nameInputId,
            alertId: quickCreate.alertId,
            prefillName: trimmed,
            returnFocusId: config.inputId
        });
    }

    function renderOptions(filteredList, rawQuery = '') {
        currentFiltered = filteredList.slice(0, 40);
        const trimmedQuery = String(rawQuery || '').trim();
        const hasExact = trimmedQuery ? !!findExactMatch(trimmedQuery) : false;
        const entityLabel = quickCreate?.label || 'Account';

        if (!currentFiltered.length) {
            if (quickCreate && trimmedQuery) {
                dropdown.innerHTML = `
                    <div class="p-3 text-center text-muted small">
                        <div class="mb-2"><i class="bi bi-search me-1"></i> No matching account found for <strong>"${escapeHtml(trimmedQuery)}"</strong></div>
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold type-select-create-btn">
                            <i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(trimmedQuery)}" as New ${escapeHtml(entityLabel)} <kbd class="ms-1 bg-primary text-white">Enter</kbd>
                        </button>
                    </div>
                `;
                dropdown.querySelector('.type-select-create-btn')?.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    triggerQuickCreate(trimmedQuery);
                });
            } else {
                dropdown.innerHTML = `<div class="p-3 text-center text-muted small"><i class="bi bi-search me-1"></i> No matching account head found</div>`;
            }
            dropdown.classList.remove('d-none');
            return;
        }

        let html = '';
        currentFiltered.forEach((item, idx) => {
            const bal = parseFloat(item.balance || 0);
            const side = item.balance_side || 'DR';
            const catClass = categoryBadgeClass[(item.category || '').toLowerCase()] || 'bg-secondary-subtle text-secondary';
            const balBadgeClass = bal > 0
                ? (side === 'DR' ? 'bg-primary-subtle text-primary' : 'bg-danger-subtle text-danger')
                : 'bg-light text-muted border';
            const balText = bal > 0
                ? `₹${bal.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2})} ${side}`
                : '₹0.00';

            const extraParts = [];
            if (item.mobile) extraParts.push(`<i class="bi bi-phone me-1"></i>${escapeHtml(item.mobile)}`);
            if (item.gstin) extraParts.push(`GST: ${escapeHtml(item.gstin)}`);

            html += `
                <div class="type-select-option ${idx === highlightedIndex ? 'active' : ''}" data-idx="${idx}" data-id="${item.id}">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <div class="min-w-0">
                            <div class="fw-bold text-dark text-truncate">${escapeHtml(item.name)}</div>
                            <div class="text-muted small d-flex flex-wrap align-items-center gap-1 mt-1" style="font-size: 0.75rem;">
                                <span class="badge ${catClass} fw-semibold">${escapeHtml(item.group_name || 'Account')}</span>
                                ${extraParts.length ? `<span>${extraParts.join(' • ')}</span>` : ''}
                            </div>
                        </div>
                        <div class="text-end flex-shrink-0">
                            <span class="badge ${balBadgeClass} fw-semibold">${balText}</span>
                        </div>
                    </div>
                </div>
            `;
        });

        if (quickCreate && trimmedQuery && !hasExact && !hiddenInput.value) {
            html += `
                <div class="border-top bg-light px-3 py-2 d-flex justify-content-between align-items-center small type-select-create-btn" style="cursor:pointer;">
                    <span class="text-primary fw-semibold"><i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(trimmedQuery)}" as New ${escapeHtml(entityLabel)}</span>
                    <span class="badge bg-primary-subtle text-primary">Press Enter</span>
                </div>
            `;
        }

        dropdown.innerHTML = html;
        dropdown.classList.remove('d-none');

        dropdown.querySelectorAll('.type-select-option').forEach(el => {
            el.addEventListener('mousedown', function(e) {
                e.preventDefault();
                const id = parseInt(this.getAttribute('data-id'), 10);
                const selItem = items.find(it => parseInt(it.id, 10) === id);
                if (selItem) {
                    selectAccount(selItem);
                }
            });
        });

        dropdown.querySelector('.type-select-create-btn')?.addEventListener('mousedown', function(e) {
            e.preventDefault();
            triggerQuickCreate(trimmedQuery);
        });
    }

    function selectAccount(item) {
        hiddenInput.value = item.id;
        searchInput.value = item.name;
        searchInput.classList.remove('is-invalid');
        if (clearBtn) clearBtn.classList.remove('d-none');
        dropdown.classList.add('d-none');
        highlightedIndex = -1;

        if (typeof config.onSelect === 'function') {
            config.onSelect(item);
        }
    }

    function clearAccount(focusInput = true) {
        hiddenInput.value = '';
        searchInput.value = '';
        if (clearBtn) clearBtn.classList.add('d-none');
        dropdown.classList.add('d-none');
        highlightedIndex = -1;

        if (typeof config.onClear === 'function') {
            config.onClear();
        }
        if (focusInput) {
            searchInput.focus();
        }
    }

    function updateHighlight(options) {
        options.forEach((el, idx) => {
            el.classList.toggle('active', idx === highlightedIndex);
            if (idx === highlightedIndex) {
                el.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', function(e) {
            e.preventDefault();
            clearAccount(true);
        });
    }

    searchInput.addEventListener('focus', function() {
        // When focused with an already-selected value, show all options so user can easily switch
        const query = hiddenInput.value ? '' : this.value;
        const filtered = filterAccounts(query);
        highlightedIndex = -1;
        renderOptions(filtered, query);
    });

    searchInput.addEventListener('input', function() {
        if (hiddenInput.value) {
            hiddenInput.value = '';
            if (typeof config.onClear === 'function') {
                config.onClear();
            }
        }
        if (clearBtn) {
            clearBtn.classList.toggle('d-none', !this.value.trim());
        }

        const filtered = filterAccounts(this.value);
        highlightedIndex = -1;
        renderOptions(filtered, this.value);
    });

    searchInput.addEventListener('keydown', function(e) {
        const options = dropdown.querySelectorAll('.type-select-option');
        const isDropdownOpen = !dropdown.classList.contains('d-none');

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!isDropdownOpen) {
                const query = hiddenInput.value ? '' : searchInput.value;
                renderOptions(filterAccounts(query), query);
                const freshOpts = dropdown.querySelectorAll('.type-select-option');
                if (freshOpts.length) {
                    highlightedIndex = 0;
                    updateHighlight(freshOpts);
                }
                return;
            }
            if (options.length) {
                highlightedIndex = Math.min(highlightedIndex + 1, options.length - 1);
                updateHighlight(options);
            }
            return;
        }

        if (e.key === 'ArrowUp') {
            if (!isDropdownOpen || !options.length) return;
            e.preventDefault();
            highlightedIndex = Math.max(highlightedIndex - 1, 0);
            updateHighlight(options);
            return;
        }

        if (e.key === 'Escape') {
            dropdown.classList.add('d-none');
            highlightedIndex = -1;
            return;
        }

        if (e.key === 'Enter') {
            // If already selected, close dropdown and let voucher navigation handle advancing fields
            if (hiddenInput.value) {
                dropdown.classList.add('d-none');
                return;
            }

            e.preventDefault();
            e.stopImmediatePropagation();

            const trimmed = searchInput.value.trim();
            if (!trimmed) {
                return;
            }

            // 1. If a suggestion is highlighted via keyboard, select it
            if (isDropdownOpen && highlightedIndex >= 0 && options[highlightedIndex]) {
                const id = parseInt(options[highlightedIndex].getAttribute('data-id'), 10);
                const selItem = items.find(it => parseInt(it.id, 10) === id);
                if (selItem) {
                    selectAccount(selItem);
                    return;
                }
            }

            // 2. If exact match (including stripped Customer - / Vendor - name), select it
            const exact = findExactMatch(trimmed);
            if (exact) {
                selectAccount(exact);
                return;
            }

            // 3. Otherwise open existing Add New modal prefilled with trimmed name
            if (quickCreate) {
                triggerQuickCreate(trimmed);
            } else if (isDropdownOpen && options.length === 1) {
                const id = parseInt(options[0].getAttribute('data-id'), 10);
                const selItem = items.find(it => parseInt(it.id, 10) === id);
                if (selItem) selectAccount(selItem);
            }
        }
    });

    document.addEventListener('click', function(e) {
        if (!searchInput.contains(e.target) && !dropdown.contains(e.target) && (!clearBtn || !clearBtn.contains(e.target))) {
            dropdown.classList.add('d-none');
        }
    });

    return {
        selectAccount,
        clearAccount,
        findExactMatch
    };
}

/**
 * Per-Row Auto Barcode Helpers (Purchase Entry when Enable Barcode + Allow Duplicate Barcodes are enabled)
 */
function isPurchaseAutoRowBarcodeActive() {
    return window.IS_PURCHASE === true && window.PURCHASE_AUTO_ROW_BARCODE === true;
}

function formatPurchaseRowBarcode(seqNum) {
    const cfg = window.BARCODE_SEQ_CONFIG || {};
    const prefix = (cfg.usePrefix && cfg.prefix) ? String(cfg.prefix).trim() : '';
    return prefix + String(Math.max(1, parseInt(seqNum, 10) || 1));
}

function getUsedPurchaseRowBarcodes(excludeRowId = null) {
    const used = new Set();
    document.querySelectorAll('#billingItemsBody tr.billing-row').forEach(r => {
        if (excludeRowId && r.id === `row_${excludeRowId}`) return;
        const val = (r.querySelector('.item-barcode-input')?.value || '').trim();
        if (val) used.add(val.toLowerCase());
    });
    if (typeof window.getPurchaseRowAllocatedBarcodes === 'function') {
        window.getPurchaseRowAllocatedBarcodes(excludeRowId).forEach(bc => {
            const norm = String(bc || '').trim().toLowerCase();
            if (norm) used.add(norm);
        });
    }
    return used;
}

function allocateNextPurchaseRowBarcode(excludeRowId = null) {
    const cfg = window.BARCODE_SEQ_CONFIG || {};
    let seq = Math.max(1, parseInt(cfg.nextNumber || 1000, 10) || 1000);
    const used = getUsedPurchaseRowBarcodes(excludeRowId);
    let candidate = formatPurchaseRowBarcode(seq);
    let guard = 0;
    while (used.has(candidate.toLowerCase()) && guard < 10000) {
        seq++;
        candidate = formatPurchaseRowBarcode(seq);
        guard++;
    }
    return candidate;
}

function resequenceUnsavedPurchaseRowBarcodes() {
    if (!isPurchaseAutoRowBarcodeActive()) return;
    const cfg = window.BARCODE_SEQ_CONFIG || {};
    let seq = Math.max(1, parseInt(cfg.nextNumber || 1000, 10) || 1000);

    // Collect fixed (saved or manually edited) barcodes first so auto rows never collide with them
    const fixed = new Set();
    const rows = Array.from(document.querySelectorAll('#billingItemsBody tr.billing-row'));
    rows.forEach(r => {
        const isAuto = r.dataset.barcodeAuto === '1' && r.dataset.barcodeSaved !== '1' && r.dataset.barcodeManual !== '1';
        if (!isAuto) {
            const v = (r.querySelector('.item-barcode-input')?.value || '').trim();
            if (v) fixed.add(v.toLowerCase());
        }
    });
    if (typeof window.getPurchaseRowAllocatedBarcodes === 'function') {
        window.getPurchaseRowAllocatedBarcodes(null).forEach(bc => {
            const norm = String(bc || '').trim().toLowerCase();
            if (norm) fixed.add(norm);
        });
    }

    rows.forEach(r => {
        const itemId = (r.querySelector('.item-id-input')?.value || '').trim();
        const isAuto = r.dataset.barcodeAuto === '1' && r.dataset.barcodeSaved !== '1' && r.dataset.barcodeManual !== '1';
        if (!itemId || !isAuto) return;
        let candidate = formatPurchaseRowBarcode(seq);
        let guard = 0;
        while (fixed.has(candidate.toLowerCase()) && guard < 10000) {
            seq++;
            candidate = formatPurchaseRowBarcode(seq);
            guard++;
        }
        const bcInput = r.querySelector('.item-barcode-input');
        if (bcInput) bcInput.value = candidate;
        fixed.add(candidate.toLowerCase());
        seq++;
    });
}

function onPurchaseRowBarcodeManualInput(inputEl) {
    const row = inputEl ? inputEl.closest('tr.billing-row') : null;
    if (!row) return;
    row.dataset.barcodeAuto = '0';
    row.dataset.barcodeManual = '1';
    const autoFlag = row.querySelector('.item-barcode-auto');
    if (autoFlag) autoFlag.value = '0';
}

/**
 * Add a dynamic item billing row with Type & Select
 */
function addBillingRow(itemData = null, options = null) {
    itemRowCount++;
    const tbody = document.getElementById('billingItemsBody');
    if (!tbody) return null;

    const row = document.createElement('tr');
    row.id = `row_${itemRowCount}`;
    row.className = 'billing-row align-middle';
    row.dataset.discSource = 'percent';

    const isGst = window.GST_ENABLED === true;
    const isItemDiscount = (window.ENABLE_ITEM_DISCOUNT === true || window.ENABLE_AMOUNT_WISE_DISCOUNT === true);
    const isItemDiscountPct = (window.ENABLE_ITEM_DISCOUNT_PERCENT !== false);
    const showSetSalePriceBtn = (window.IS_PURCHASE === true && window.ENABLE_SET_SALE_PRICE_IN_PURCHASE === true && window.SET_SALE_PRICE_MODE !== 'grid');
    const showSetSalePriceGrid = (window.IS_PURCHASE === true && window.ENABLE_SET_SALE_PRICE_IN_PURCHASE === true && window.SET_SALE_PRICE_MODE === 'grid');
    const showItemPicBtn = (window.IS_PURCHASE === true && window.ENABLE_ITEM_PICTURE_AGAINST_BARCODE === true);
    const showPurchaseBarcodeCol = isPurchaseAutoRowBarcodeActive();
    const canEditSalePrice = (window.CAN_EDIT_ITEM_PRICE !== false);
    const defaultDiscSource = (!isItemDiscountPct && isItemDiscount) ? 'amount' : 'percent';
    row.dataset.discSource = defaultDiscSource;
    row.dataset.salePriceSource = 'manual';

    row.innerHTML = `
        <td class="text-center row-index">${tbody.children.length + 1}</td>
        <td class="position-relative item-cell">
            ${window.IS_PURCHASE === true ? `<input type="hidden" name="items[${itemRowCount}][purchase_item_id]" class="item-purchase-line-id" value="">` : ''}
            <input type="hidden" name="items[${itemRowCount}][item_id]" class="item-select item-id-input" value="">
            <input type="hidden" name="items[${itemRowCount}][item_name]" class="item-name-input" value="">
            ${showPurchaseBarcodeCol ? '' : `<input type="hidden" name="items[${itemRowCount}][barcode]" class="item-barcode-input" value="">`}

            <div class="input-group input-group-sm">
                <input type="text" 
                       class="form-control form-control-sm item-search-input" 
                       placeholder="Type item name, code, barcode..." 
                       autocomplete="off" 
                       onfocus="openItemDropdown(${itemRowCount})" 
                       oninput="filterItemDropdown(this, ${itemRowCount})" 
                       onkeydown="navigateItemDropdown(event, ${itemRowCount})">
                ${showSetSalePriceBtn ? `
                <button type="button" class="btn btn-outline-success btn-set-sale-price p-0 px-2 d-none" onclick="openSalePriceModalForRow(${itemRowCount})" title="Set / Update Sale Price">
                    <i class="bi bi-tag-fill"></i>
                </button>` : ''}
                ${showItemPicBtn ? `
                <button type="button" class="btn btn-outline-primary btn-row-add-picture p-0 px-2 d-none" onclick="openPurchaseUnitPicturesModal(${itemRowCount})" title="Add / Manage Barcode-wise Item Pictures">
                    <i class="bi bi-camera-fill"></i> <span class="row-pic-count small fw-semibold">0/1</span>
                </button>` : ''}
                <button type="button" class="btn btn-outline-secondary btn-clear-row-item p-0 px-2 d-none" onclick="clearItemRowSelection(${itemRowCount})" title="Clear item">
                    <i class="bi bi-x"></i>
                </button>
            </div>
            <div class="item-dropdown-menu shadow-lg rounded-2 border d-none" id="itemDropdown_${itemRowCount}"></div>
        </td>
        ${showPurchaseBarcodeCol ? `
        <td>
            <input type="text" name="items[${itemRowCount}][barcode]" class="form-control form-control-sm text-center font-monospace fw-semibold text-primary item-barcode-input" data-enter-skip="true" placeholder="Auto" value="" oninput="onPurchaseRowBarcodeManualInput(this)" title="Auto-generated unique barcode for this row (click to customize)">
            <input type="hidden" name="items[${itemRowCount}][barcode_auto]" class="item-barcode-auto" value="0">
        </td>` : ''}
        ${isGst ? `
        <td>
            <input type="text" name="items[${itemRowCount}][hsn_sac]" class="form-control form-control-sm text-center item-hsn" placeholder="HSN/SAC">
        </td>` : ''}
        <td>
            <div class="input-group input-group-sm">
                <input type="number" name="items[${itemRowCount}][quantity]" class="form-control text-center item-qty" step="any" min="0" value="1" oninput="calculateBillingTotals(); if (window.ENABLE_ITEM_PICTURE_AGAINST_BARCODE === true && typeof window.onPurchaseRowUnitsChanged === 'function') window.onPurchaseRowUnitsChanged(${itemRowCount});">
                <span class="input-group-text item-unit-label">PCS</span>
                <input type="hidden" name="items[${itemRowCount}][unit_name]" class="item-unit-input" value="PCS">
            </div>
        </td>
        <td>
            <input type="number" name="items[${itemRowCount}][rate]" class="form-control form-control-sm text-end item-rate" step="0.01" min="0" value="0.00" oninput="calculateBillingTotals()">
            <input type="hidden" name="items[${itemRowCount}][discount_mode]" class="item-disc-mode" value="${defaultDiscSource}">
            ${isItemDiscountPct ? '' : `<input type="hidden" name="items[${itemRowCount}][discount_percent]" class="item-disc-pct" value="0">`}
            ${isItemDiscount ? '' : `<input type="hidden" name="items[${itemRowCount}][discount_amount]" class="item-disc-amt" value="0.00">`}
        </td>
        ${isItemDiscountPct ? `
        <td>
            <div class="input-group input-group-sm">
                <input type="number" name="items[${itemRowCount}][discount_percent]" class="form-control text-end item-disc-pct" step="0.01" min="0" max="100" value="0" oninput="onRowDiscountPercentInput(${itemRowCount})">
                <span class="input-group-text">%</span>
            </div>
        </td>` : ''}
        ${isItemDiscount ? `
        <td>
            <div class="input-group input-group-sm">
                <span class="input-group-text">₹</span>
                <input type="number" name="items[${itemRowCount}][discount_amount]" class="form-control text-end item-disc-amt" step="0.01" min="0" value="0.00" oninput="onRowDiscountAmountInput(${itemRowCount})">
            </div>
        </td>` : ''}
        <td>
            <input type="number" name="items[${itemRowCount}][taxable_amount]" class="form-control form-control-sm text-end item-taxable bg-light" step="0.01" value="0.00" readonly>
        </td>
        ${isGst ? `
        <td>
            <select name="items[${itemRowCount}][gst_rate]" class="form-select form-select-sm text-center item-gst-rate" onchange="calculateBillingTotals()">
                <option value="0">0%</option>
                <option value="5">5%</option>
                <option value="12">12%</option>
                <option value="18" selected>18%</option>
                <option value="28">28%</option>
            </select>
            <input type="hidden" name="items[${itemRowCount}][cgst_rate]" class="item-cgst-rate" value="0">
            <input type="hidden" name="items[${itemRowCount}][cgst_amount]" class="item-cgst-amt" value="0.00">
            <input type="hidden" name="items[${itemRowCount}][sgst_rate]" class="item-sgst-rate" value="0">
            <input type="hidden" name="items[${itemRowCount}][sgst_amount]" class="item-sgst-amt" value="0.00">
            <input type="hidden" name="items[${itemRowCount}][igst_rate]" class="item-igst-rate" value="0">
            <input type="hidden" name="items[${itemRowCount}][igst_amount]" class="item-igst-amt" value="0.00">
        </td>` : ''}
        <td>
            <input type="number" name="items[${itemRowCount}][total_amount]" class="form-control form-control-sm text-end item-total fw-bold bg-light" step="0.01" value="0.00" readonly>
        </td>
        ${showSetSalePriceGrid ? `
        <td>
            <div class="input-group input-group-sm">
                <input type="number" name="items[${itemRowCount}][sale_markup_percent]" class="form-control text-end item-sale-pct" step="0.01" value="0.00" oninput="onRowSaleMarkupPercentInput(${itemRowCount})" ${canEditSalePrice ? '' : 'readonly title="Requires items.edit permission"'}>
                <span class="input-group-text">%</span>
            </div>
            <input type="hidden" name="items[${itemRowCount}][sale_price_mode]" class="item-sale-price-mode" value="manual">
            <input type="hidden" name="items[${itemRowCount}][sale_price_modified]" class="item-sale-price-modified" value="0">
        </td>
        <td>
            <div class="input-group input-group-sm">
                <span class="input-group-text text-success fw-semibold">₹</span>
                <input type="number" name="items[${itemRowCount}][sale_price]" class="form-control text-end fw-bold text-success item-sale-price" step="0.01" min="0" value="0.00" oninput="onRowSalePriceInput(${itemRowCount})" ${canEditSalePrice ? '' : 'readonly title="Requires items.edit permission"'}>
            </div>
        </td>` : ''}
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger border-0" onclick="removeBillingRow(${itemRowCount})">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;

    tbody.appendChild(row);

    if (itemData) {
        populateRowWithItem(itemRowCount, itemData);
    }

    calculateBillingTotals();

    if (!itemData && options && options.focusItem === true) {
        const searchInput = row.querySelector('.item-search-input');
        if (searchInput) {
            setTimeout(() => {
                searchInput.focus();
                if (typeof searchInput.select === 'function') {
                    try { searchInput.select(); } catch (err) {}
                }
                try { searchInput.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (err) {}
            }, 0);
        }
    }

    return row;
}

function closeAllItemDropdowns() {
    document.querySelectorAll('.item-dropdown-menu').forEach(el => el.classList.add('d-none'));
}

function openItemDropdown(rowId) {
    closeAllItemDropdowns();
    const row = document.getElementById(`row_${rowId}`);
    if (!row) return;

    const input = row.querySelector('.item-search-input');
    filterItemDropdown(input, rowId);
}

function findExactCatalogItem(rawQuery) {
    const q = String(rawQuery || '').trim().toLowerCase();
    if (!q) return null;
    const items = window.AVAILABLE_ITEMS || [];
    return items.find(it =>
        (it.name && it.name.trim().toLowerCase() === q) ||
        (it.code && it.code.trim().toLowerCase() === q) ||
        (it.barcode && it.barcode.trim().toLowerCase() === q)
    ) || null;
}

function openQuickProductModalFromRow(rowId, rawName) {
    const trimmed = String(rawName || '').trim();
    if (!trimmed) return false;
    const modalEl = document.getElementById('quickProductModal');
    if (!modalEl) return false;

    const dropdown = document.getElementById(`itemDropdown_${rowId}`);
    if (dropdown) dropdown.classList.add('d-none');
    currentHighlightedItemIndex[rowId] = -1;

    modalEl.dataset.targetRowId = String(rowId);
    modalEl.dataset.justCreatedRowId = '';

    return openQuickPartyModal({
        modalId: 'quickProductModal',
        formId: 'quickProductForm',
        nameInputId: 'quickProductName',
        alertId: 'quickProductAlert',
        prefillName: trimmed
    });
}
window.openQuickProductModalFromRow = openQuickProductModalFromRow;

function filterItemDropdown(input, rowId) {
    const dropdown = document.getElementById(`itemDropdown_${rowId}`);
    const row = document.getElementById(`row_${rowId}`);
    if (!dropdown || !row) return;

    const idInput = row.querySelector('.item-id-input');
    const nameInput = row.querySelector('.item-name-input');
    const clearBtn = row.querySelector('.btn-clear-row-item');

    if (idInput && idInput.value && nameInput && input.value !== nameInput.value) {
        idInput.value = '';
    }
    if (clearBtn) {
        clearBtn.classList.toggle('d-none', !input.value.trim());
    }

    const rawTrimmed = input.value.trim();
    const query = rawTrimmed.toLowerCase();
    const items = window.AVAILABLE_ITEMS || [];
    const isPurchase = window.IS_PURCHASE === true;
    const canQuickCreate = !!document.getElementById('quickProductModal');
    const hasExact = rawTrimmed ? !!findExactCatalogItem(rawTrimmed) : false;

    const filtered = query ? items.filter(it => 
        (it.name && it.name.toLowerCase().includes(query)) ||
        (it.code && it.code.toLowerCase().includes(query)) ||
        (it.barcode && it.barcode.toLowerCase().includes(query)) ||
        (it.hsn_sac && it.hsn_sac.toLowerCase().includes(query))
    ) : items;

    currentHighlightedItemIndex[rowId] = -1;

    if (!filtered.length) {
        if (canQuickCreate && rawTrimmed) {
            dropdown.innerHTML = `
                <div class="p-3 text-center text-muted small">
                    <div class="mb-2"><i class="bi bi-search me-1"></i> No items found matching <strong>"${escapeHtml(rawTrimmed)}"</strong></div>
                    <button type="button" class="btn btn-sm btn-outline-success fw-semibold item-quick-create-btn">
                        <i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(rawTrimmed)}" as New Product <kbd class="ms-1 bg-success text-white">Enter</kbd>
                    </button>
                </div>
            `;
            dropdown.querySelector('.item-quick-create-btn')?.addEventListener('mousedown', function(e) {
                e.preventDefault();
                openQuickProductModalFromRow(rowId, rawTrimmed);
            });
        } else {
            dropdown.innerHTML = `<div class="p-3 text-center text-muted small"><i class="bi bi-search me-1"></i> No items found matching "${escapeHtml(rawTrimmed)}"</div>`;
        }
        dropdown.classList.remove('d-none');
        return;
    }

    let html = '';
    const showPurchaseCost = (!isPurchase && window.SHOW_PURCHASE_COST_IN_SALES === true);
    filtered.slice(0, 25).forEach((it, idx) => {
        const rate = parseFloat(isPurchase ? (it.purchase_rate || 0) : (it.selling_rate || 0));
        const stock = parseFloat(it.current_stock || 0);
        const purchaseCostIncl = showPurchaseCost ? computePurchaseCostInclTax(it) : 0;
        html += `
            <div class="item-dropdown-option p-2 border-bottom d-flex justify-content-between align-items-center" 
                 data-item-id="${it.id}" 
                 data-idx="${idx}"
                 onmousedown="selectRowItem(${rowId}, ${it.id})">
                <div class="flex-grow-1 me-2">
                    <div class="fw-bold text-dark item-name">${escapeHtml(it.name)}</div>
                    <div class="text-muted small">
                        ${it.code ? '<span class="me-2">Code: ' + escapeHtml(it.code) + '</span>' : ''}
                        ${it.barcode ? '<span class="me-2"><i class="bi bi-upc-scan"></i> ' + escapeHtml(it.barcode) + '</span>' : ''}
                        ${it.hsn_sac ? '<span class="me-2">HSN: ' + escapeHtml(it.hsn_sac) + '</span>' : ''}
                        <span>GST: ${it.gst_rate || 0}%</span>
                        ${showPurchaseCost ? `<span class="ms-2 badge bg-warning-subtle text-dark border border-warning-subtle fw-semibold" title="Purchase Cost (Tax Included)">Cost: ₹${purchaseCostIncl.toFixed(2)}</span>` : ''}
                    </div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="fw-bold text-primary">₹${rate.toFixed(2)}</div>
                    <span class="badge ${stock > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-muted'}">
                        Stock: ${stock} ${escapeHtml(it.unit_name || 'PCS')}
                    </span>
                </div>
            </div>
        `;
    });

    if (canQuickCreate && rawTrimmed && !hasExact && (!idInput || !idInput.value)) {
        html += `
            <div class="border-top bg-light px-3 py-2 d-flex justify-content-between align-items-center small item-quick-create-btn" style="cursor:pointer;">
                <span class="text-success fw-semibold"><i class="bi bi-plus-circle-fill me-1"></i> Add "${escapeHtml(rawTrimmed)}" as New Product</span>
                <span class="badge bg-success-subtle text-success">Press Enter</span>
            </div>
        `;
    }

    dropdown.innerHTML = html;
    dropdown.classList.remove('d-none');

    dropdown.querySelector('.item-quick-create-btn')?.addEventListener('mousedown', function(e) {
        e.preventDefault();
        openQuickProductModalFromRow(rowId, rawTrimmed);
    });
}

function navigateItemDropdown(event, rowId) {
    const row = document.getElementById(`row_${rowId}`);
    const dropdown = document.getElementById(`itemDropdown_${rowId}`);
    const searchInput = row ? row.querySelector('.item-search-input') : null;
    const idInput = row ? row.querySelector('.item-id-input') : null;
    const isDropdownOpen = !!(dropdown && !dropdown.classList.contains('d-none'));
    const canQuickCreate = !!document.getElementById('quickProductModal');

    if (!isDropdownOpen) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            openItemDropdown(rowId);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            event.stopPropagation();
            const rawQuery = searchInput ? String(searchInput.value || '').trim() : '';
            const hasSelectedId = !!(idInput && String(idInput.value || '').trim());
            if (!hasSelectedId && !rawQuery) {
                if (typeof window.focusGridNarration === 'function') {
                    window.focusGridNarration(searchInput || event.target);
                }
            } else if (hasSelectedId) {
                if (typeof window.focusNextFormField === 'function') {
                    window.focusNextFormField(searchInput || event.target);
                }
            } else {
                const exact = findExactCatalogItem(rawQuery);
                if (exact) {
                    selectRowItem(rowId, exact.id);
                } else if (canQuickCreate) {
                    openQuickProductModalFromRow(rowId, rawQuery);
                }
            }
        }
        return;
    }

    const options = dropdown.querySelectorAll('.item-dropdown-option');
    let idx = currentHighlightedItemIndex[rowId] ?? -1;

    if (event.key === 'ArrowDown') {
        if (!options.length) return;
        event.preventDefault();
        idx = Math.min(idx + 1, options.length - 1);
        currentHighlightedItemIndex[rowId] = idx;
        updateItemOptionHighlight(dropdown, idx);
    } else if (event.key === 'ArrowUp') {
        if (!options.length) return;
        event.preventDefault();
        idx = Math.max(idx - 1, 0);
        currentHighlightedItemIndex[rowId] = idx;
        updateItemOptionHighlight(dropdown, idx);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        event.stopPropagation();

        // 1. If user explicitly highlighted a suggestion via Arrow keys, select it
        if (idx >= 0 && options[idx]) {
            const itemId = parseInt(options[idx].getAttribute('data-item-id'), 10);
            selectRowItem(rowId, itemId);
            return;
        }

        const rawQuery = searchInput ? String(searchInput.value || '').trim() : '';
        const hasSelectedId = !!(idInput && String(idInput.value || '').trim());

        // 2. Empty Item Description with no highlighted suggestion -> close dropdown & jump to Narration
        if (!hasSelectedId && !rawQuery) {
            dropdown.classList.add('d-none');
            currentHighlightedItemIndex[rowId] = -1;
            if (typeof window.focusGridNarration === 'function') {
                window.focusGridNarration(searchInput || event.target);
            }
            return;
        }

        // 3. Item already selected -> close dropdown & advance to next editable field in row
        if (hasSelectedId) {
            dropdown.classList.add('d-none');
            currentHighlightedItemIndex[rowId] = -1;
            if (typeof window.focusNextFormField === 'function') {
                window.focusNextFormField(searchInput || event.target);
            }
            return;
        }

        // 4. Exact case-insensitive match by name/code/barcode -> select existing item (avoids duplicates)
        const exact = findExactCatalogItem(rawQuery);
        if (exact) {
            selectRowItem(rowId, exact.id);
            return;
        }

        // 5. No exact match -> open existing Quick Add Product modal prefilled with typed name
        if (canQuickCreate) {
            openQuickProductModalFromRow(rowId, rawQuery);
        } else if (options.length === 1) {
            const itemId = parseInt(options[0].getAttribute('data-item-id'), 10);
            selectRowItem(rowId, itemId);
        }
    } else if (event.key === 'Escape') {
        dropdown.classList.add('d-none');
        currentHighlightedItemIndex[rowId] = -1;
    }
}

function updateItemOptionHighlight(dropdown, activeIdx) {
    const options = dropdown.querySelectorAll('.item-dropdown-option');
    options.forEach((el, i) => {
        el.classList.toggle('active', i === activeIdx);
        if (i === activeIdx) {
            el.scrollIntoView({ block: 'nearest' });
        }
    });
}

function selectRowItem(rowId, itemId) {
    const row = document.getElementById(`row_${rowId}`);
    if (!row) return;

    const items = window.AVAILABLE_ITEMS || [];
    const item = items.find(it => parseInt(it.id) === parseInt(itemId));
    if (!item) return;

    const isPurchase = window.IS_PURCHASE === true;
    const rate = parseFloat(isPurchase ? (item.purchase_rate || 0) : (item.selling_rate || 0));

    row.querySelector('.item-id-input').value = item.id;
    row.querySelector('.item-name-input').value = item.name;
    const bcInput = row.querySelector('.item-barcode-input');
    if (isPurchaseAutoRowBarcodeActive()) {
        if (row.dataset.barcodeSaved !== '1' && row.dataset.barcodeManual !== '1') {
            if (!bcInput.value.trim()) {
                bcInput.value = allocateNextPurchaseRowBarcode(rowId);
            }
            row.dataset.barcodeAuto = '1';
            const autoFlag = row.querySelector('.item-barcode-auto');
            if (autoFlag) autoFlag.value = '1';
        }
    } else if (bcInput) {
        bcInput.value = item.barcode || '';
    }

    const searchInput = row.querySelector('.item-search-input');
    searchInput.value = item.name;
    searchInput.classList.remove('is-invalid');

    const clearBtn = row.querySelector('.btn-clear-row-item');
    if (clearBtn) clearBtn.classList.remove('d-none');

    const salePriceBtn = row.querySelector('.btn-set-sale-price');
    if (salePriceBtn) {
        salePriceBtn.classList.remove('d-none');
        const currentSale = parseFloat(item.selling_rate || 0);
        salePriceBtn.title = `Sale Price: ₹${currentSale.toFixed(2)} — Click to Set / Update`;
    }

    const hsnInput = row.querySelector('.item-hsn');
    if (hsnInput) hsnInput.value = item.hsn_sac || '';

    const unit = item.unit_name || 'PCS';
    const unitLabel = row.querySelector('.item-unit-label');
    const unitInput = row.querySelector('.item-unit-input');
    if (unitLabel) unitLabel.innerText = unit;
    if (unitInput) unitInput.value = unit;

    const rateInput = row.querySelector('.item-rate');
    if (rateInput) rateInput.value = rate.toFixed(2);

    const gstSelect = row.querySelector('.item-gst-rate');
    if (gstSelect) {
        gstSelect.value = parseFloat(item.gst_rate || 0);
    }

    // Initialize inline Sale Price & Markup % in Purchase Item Grid mode
    const salePriceInput = row.querySelector('.item-sale-price');
    const salePctInput = row.querySelector('.item-sale-pct');
    if (salePriceInput && salePctInput) {
        const currentSale = Math.max(0, parseFloat(item.selling_rate || 0) || 0);
        salePriceInput.value = currentSale > 0 ? currentSale.toFixed(2) : rate.toFixed(2);
        row.dataset.salePriceSource = 'manual';
        const spMode = row.querySelector('.item-sale-price-mode');
        const spMod = row.querySelector('.item-sale-price-modified');
        if (spMode) spMode.value = 'manual';
        if (spMod) spMod.value = '0';
    }

    const dropdown = document.getElementById(`itemDropdown_${rowId}`);
    if (dropdown) dropdown.classList.add('d-none');

    if (window.ENABLE_ITEM_PICTURE_AGAINST_BARCODE === true && typeof window.onPurchaseRowUnitsChanged === 'function') {
        window.onPurchaseRowUnitsChanged(rowId);
    }

    calculateBillingTotals();

    // Auto-advance focus to Quantity field for rapid billing
    const qtyInput = row.querySelector('.item-qty');
    if (qtyInput) {
        setTimeout(() => {
            qtyInput.focus();
            qtyInput.select();
        }, 50);
    }
}

function clearItemRowSelection(rowId) {
    const row = document.getElementById(`row_${rowId}`);
    if (!row) return;

    row.querySelector('.item-id-input').value = '';
    row.querySelector('.item-name-input').value = '';
    row.querySelector('.item-barcode-input').value = '';
    row.dataset.barcodeAuto = '0';
    row.dataset.barcodeManual = '0';
    row.dataset.barcodeSaved = '0';
    const autoFlagClear = row.querySelector('.item-barcode-auto');
    if (autoFlagClear) autoFlagClear.value = '0';
    resequenceUnsavedPurchaseRowBarcodes();

    const searchInput = row.querySelector('.item-search-input');
    searchInput.value = '';

    const clearBtn = row.querySelector('.btn-clear-row-item');
    if (clearBtn) clearBtn.classList.add('d-none');

    const salePriceBtn = row.querySelector('.btn-set-sale-price');
    if (salePriceBtn) {
        salePriceBtn.classList.add('d-none');
        salePriceBtn.classList.remove('btn-success', 'text-white');
        salePriceBtn.classList.add('btn-outline-success');
        salePriceBtn.title = 'Set / Update Sale Price';
    }
    row.dataset.salePricePromptedKey = '';

    const hsnInput = row.querySelector('.item-hsn');
    if (hsnInput) hsnInput.value = '';

    const rateInput = row.querySelector('.item-rate');
    if (rateInput) rateInput.value = '0.00';

    const isItemDiscount = (window.ENABLE_ITEM_DISCOUNT === true || window.ENABLE_AMOUNT_WISE_DISCOUNT === true);
    const isItemDiscountPct = (window.ENABLE_ITEM_DISCOUNT_PERCENT !== false);
    const defaultDiscSource = (!isItemDiscountPct && isItemDiscount) ? 'amount' : 'percent';

    const discInput = row.querySelector('.item-disc-pct');
    if (discInput) discInput.value = '0';

    const discAmtInput = row.querySelector('.item-disc-amt');
    if (discAmtInput) discAmtInput.value = '0.00';

    const discModeInput = row.querySelector('.item-disc-mode');
    if (discModeInput) discModeInput.value = defaultDiscSource;
    row.dataset.discSource = defaultDiscSource;

    const salePctInput = row.querySelector('.item-sale-pct');
    const salePriceInput = row.querySelector('.item-sale-price');
    const saleModeInput = row.querySelector('.item-sale-price-mode');
    const saleModInput = row.querySelector('.item-sale-price-modified');
    if (salePctInput) {
        salePctInput.value = '0.00';
        salePctInput.classList.remove('border-warning', 'bg-warning-subtle');
    }
    if (salePriceInput) {
        salePriceInput.value = '0.00';
        salePriceInput.classList.remove('border-warning', 'bg-warning-subtle');
    }
    if (saleModeInput) saleModeInput.value = 'manual';
    if (saleModInput) saleModInput.value = '0';
    row.dataset.salePriceSource = 'manual';

    const dropdown = document.getElementById(`itemDropdown_${rowId}`);
    if (dropdown) dropdown.classList.add('d-none');

    if (window.ENABLE_ITEM_PICTURE_AGAINST_BARCODE === true && typeof window.onPurchaseRowUnitsChanged === 'function') {
        window.onPurchaseRowUnitsChanged(rowId);
    }

    calculateBillingTotals();
    searchInput.focus();
}

function populateRowWithItem(rowId, itemData) {
    if (!itemData) return;
    const row = document.getElementById(`row_${rowId}`);
    if (row && itemData.barcode) {
        row.dataset.barcodeSaved = '1';
        row.dataset.barcodeAuto = '0';
        row.dataset.barcodeManual = '0';
    }
    const itemId = itemData.item_id || itemData.id;
    if (itemId) {
        selectRowItem(rowId, itemId);
    }
    if (!row) return;

    if (itemId && row.querySelector('.item-id-input')) {
        row.querySelector('.item-id-input').value = itemId;
    }
    if (window.IS_PURCHASE === true && itemData.purchase_id && itemData.id && row.querySelector('.item-purchase-line-id')) {
        row.querySelector('.item-purchase-line-id').value = itemData.id;
    }
    if (itemData.item_name) {
        if (row.querySelector('.item-name-input')) row.querySelector('.item-name-input').value = itemData.item_name;
        if (row.querySelector('.item-search-input')) row.querySelector('.item-search-input').value = itemData.item_name;
        if (row.querySelector('.btn-clear-row-item')) row.querySelector('.btn-clear-row-item').classList.remove('d-none');
    }
    if (itemData.barcode && row.querySelector('.item-barcode-input')) {
        row.querySelector('.item-barcode-input').value = itemData.barcode;
        row.dataset.barcodeSaved = '1';
        row.dataset.barcodeAuto = '0';
        row.dataset.barcodeManual = '0';
        const autoFlagPop = row.querySelector('.item-barcode-auto');
        if (autoFlagPop) autoFlagPop.value = '0';
    }
    if (itemData.hsn_sac !== undefined && row.querySelector('.item-hsn')) {
        row.querySelector('.item-hsn').value = itemData.hsn_sac || '';
    }
    if (itemData.unit_name) {
        if (row.querySelector('.item-unit-label')) row.querySelector('.item-unit-label').innerText = itemData.unit_name;
        if (row.querySelector('.item-unit-input')) row.querySelector('.item-unit-input').value = itemData.unit_name;
    }
    if (itemData.quantity !== undefined && row.querySelector('.item-qty')) {
        row.querySelector('.item-qty').value = parseFloat(itemData.quantity);
    }
    if (itemData.rate !== undefined && row.querySelector('.item-rate')) {
        row.querySelector('.item-rate').value = parseFloat(itemData.rate).toFixed(2);
    }
    if (itemData.discount_percent !== undefined && row.querySelector('.item-disc-pct')) {
        row.querySelector('.item-disc-pct').value = parseFloat(itemData.discount_percent) || 0;
    }
    if (itemData.discount_amount !== undefined && row.querySelector('.item-disc-amt')) {
        const savedDiscAmt = Math.max(0, parseFloat(itemData.discount_amount) || 0);
        const savedDiscPct = Math.max(0, parseFloat(itemData.discount_percent) || 0);
        const savedQty = Math.max(0, parseFloat(itemData.quantity) || 0);
        const savedRate = Math.max(0, parseFloat(itemData.rate) || 0);
        const savedGross = Math.round((savedQty * savedRate + Number.EPSILON) * 100) / 100;
        const pctDerivedAmt = Math.round(((savedGross * savedDiscPct) / 100 + Number.EPSILON) * 100) / 100;

        const isItemDiscount = (window.ENABLE_ITEM_DISCOUNT === true || window.ENABLE_AMOUNT_WISE_DISCOUNT === true);
        const isItemDiscountPct = (window.ENABLE_ITEM_DISCOUNT_PERCENT !== false);

        row.querySelector('.item-disc-amt').value = savedDiscAmt.toFixed(2);
        if (isItemDiscount && (!isItemDiscountPct || (savedDiscAmt > 0 && (savedDiscPct <= 0 || Math.abs(pctDerivedAmt - savedDiscAmt) > 0.005)))) {
            row.dataset.discSource = 'amount';
            const modeInput = row.querySelector('.item-disc-mode');
            if (modeInput) modeInput.value = 'amount';
        } else {
            row.dataset.discSource = 'percent';
            const modeInput = row.querySelector('.item-disc-mode');
            if (modeInput) modeInput.value = 'percent';
        }
    }
    if (itemData.gst_rate !== undefined && row.querySelector('.item-gst-rate')) {
        row.querySelector('.item-gst-rate').value = parseFloat(itemData.gst_rate);
    }
    if (window.ENABLE_ITEM_PICTURE_AGAINST_BARCODE === true && typeof window.onPurchaseRowUnitsChanged === 'function') {
        window.onPurchaseRowUnitsChanged(rowId, Array.isArray(itemData.unit_barcodes) ? itemData.unit_barcodes : null);
    }
    calculateBillingTotals();
}

function onRowDiscountPercentInput(rowId) {
    const row = document.getElementById(`row_${rowId}`);
    if (row) {
        row.dataset.discSource = 'percent';
        const modeInput = row.querySelector('.item-disc-mode');
        if (modeInput) modeInput.value = 'percent';
    }
    calculateBillingTotals({ activeRowId: rowId, activeField: 'percent' });
}

function onRowDiscountAmountInput(rowId) {
    const row = document.getElementById(`row_${rowId}`);
    if (row) {
        row.dataset.discSource = 'amount';
        const modeInput = row.querySelector('.item-disc-mode');
        if (modeInput) modeInput.value = 'amount';
    }
    calculateBillingTotals({ activeRowId: rowId, activeField: 'amount' });
}

function onRowSaleMarkupPercentInput(rowId) {
    const row = document.getElementById(`row_${rowId}`);
    if (!row) return;
    row.dataset.salePriceSource = 'percentage';
    const modeInput = row.querySelector('.item-sale-price-mode');
    const modInput = row.querySelector('.item-sale-price-modified');
    if (modeInput) modeInput.value = 'percentage';
    if (modInput) modInput.value = '1';
    calculateBillingTotals({ activeRowId: rowId, activeField: 'sale_pct' });
}

function onRowSalePriceInput(rowId) {
    const row = document.getElementById(`row_${rowId}`);
    if (!row) return;
    row.dataset.salePriceSource = 'manual';
    const modeInput = row.querySelector('.item-sale-price-mode');
    const modInput = row.querySelector('.item-sale-price-modified');
    if (modeInput) modeInput.value = 'manual';
    if (modInput) modInput.value = '1';
    calculateBillingTotals({ activeRowId: rowId, activeField: 'sale_price' });
}

function syncRowGridSalePrice(row, unitCostBasis, unitCostWithGst, isEditingThisRow, activeField) {
    const pctInput = row.querySelector('.item-sale-pct');
    const priceInput = row.querySelector('.item-sale-price');
    if (!pctInput || !priceInput) return;

    const costBasis = Math.max(0, roundCurrency(unitCostBasis));
    const costWithGst = Math.max(0, roundCurrency(unitCostWithGst));
    const source = (row.dataset.salePriceSource === 'percentage' || row.querySelector('.item-sale-price-mode')?.value === 'percentage')
        ? 'percentage'
        : 'manual';

    let belowCost = false;

    if (source === 'percentage') {
        const rawPct = parseFloat(pctInput.value);
        if (Number.isFinite(rawPct)) {
            const safePct = rawPct < -100 ? -100 : rawPct;
            const res = calculateSalePriceTwoWay({
                costBasis,
                source: 'percentage',
                markupPercent: safePct
            });
            if (!(isEditingThisRow && activeField === 'sale_price')) {
                priceInput.value = res.salePrice.toFixed(2);
            }
            belowCost = res.belowCost;
        }
    } else {
        const rawPrice = parseFloat(priceInput.value);
        if (Number.isFinite(rawPrice)) {
            let safePrice = rawPrice;
            let clamped = false;
            if (safePrice < 0) {
                safePrice = 0;
                clamped = true;
            }
            const res = calculateSalePriceTwoWay({
                costBasis,
                source: 'manual',
                salePrice: safePrice
            });
            if (clamped) {
                priceInput.value = '0.00';
            }
            if (!(isEditingThisRow && activeField === 'sale_pct')) {
                pctInput.value = res.markupPercent.toFixed(2);
            }
            belowCost = res.belowCost;
        }
    }

    const baseTip = `Cost Basis: ₹${costBasis.toFixed(2)} | Cost + GST: ₹${costWithGst.toFixed(2)}`;
    const tipText = belowCost ? `${baseTip} — Warning: Sale Price is below Purchase Cost Basis` : baseTip;
    pctInput.title = tipText;
    priceInput.title = tipText;
    priceInput.classList.toggle('border-warning', belowCost);
    priceInput.classList.toggle('bg-warning-subtle', belowCost);
}

function onItemSelectChange(selectElem, rowId) {
    // Kept for backward compatibility if any static view uses native select
    const option = selectElem.options[selectElem.selectedIndex];
    if (option && option.value) {
        selectRowItem(rowId, option.value);
    }
}

function removeBillingRow(rowId) {
    const row = document.getElementById(`row_${rowId}`);
    if (row) {
        if (window.ENABLE_ITEM_PICTURE_AGAINST_BARCODE === true && typeof window.onPurchaseRowRemoved === 'function') {
            window.onPurchaseRowRemoved(rowId);
        }
        row.remove();
        updateRowIndices();
        resequenceUnsavedPurchaseRowBarcodes();
        calculateBillingTotals();
    }
}

function updateRowIndices() {
    const rows = document.querySelectorAll('#billingItemsBody tr');
    rows.forEach((r, idx) => {
        const indexCol = r.querySelector('.row-index');
        if (indexCol) indexCol.innerText = idx + 1;
    });
}

function roundCurrency(val) {
    if (!Number.isFinite(val)) return 0.00;
    return Math.round((val + Number.EPSILON) * 100) / 100;
}

/**
 * Compute Purchase Cost (Tax Included) for display in Sales item dropdown when enabled in Global Settings.
 * - If GST is disabled, item GST rate is 0%, or Purchase Tax Inclusive Pricing is already enabled, returns purchase_rate as-is.
 * - Otherwise adds item GST% on top of exclusive purchase_rate.
 */
function computePurchaseCostInclTax(item) {
    const baseCost = Math.max(0, parseFloat(item?.purchase_rate || 0) || 0);
    const gstRate = Math.max(0, parseFloat(item?.gst_rate || 0) || 0);
    const isGst = window.GST_ENABLED === true;
    const isPurchaseTaxIncl = window.PURCHASE_TAX_INCLUSIVE === true;
    if (!isGst || gstRate <= 0 || isPurchaseTaxIncl) {
        return roundCurrency(baseCost);
    }
    return roundCurrency(baseCost * (1 + (gstRate / 100)));
}
window.computePurchaseCostInclTax = computePurchaseCostInclTax;

/**
 * Shared two-way Sale Price <-> Profit/Markup Percentage calculator (Cloud + Offline).
 * Handles zero cost safely without division errors and prevents circular updates.
 */
function calculateSalePriceTwoWay(params) {
    const costBasis = Math.max(0, roundCurrency(parseFloat(params?.costBasis || 0) || 0));
    const source = params?.source === 'percentage' ? 'percentage' : 'manual';

    if (source === 'percentage') {
        const rawPct = parseFloat(params?.markupPercent);
        const pct = Number.isFinite(rawPct) ? roundCurrency(rawPct) : 0.00;
        const salePrice = Math.max(0, roundCurrency(costBasis * (1 + (pct / 100))));
        return {
            costBasis,
            markupPercent: pct,
            salePrice,
            belowCost: costBasis > 0 && salePrice < costBasis
        };
    }

    const rawPrice = parseFloat(params?.salePrice);
    const salePrice = Number.isFinite(rawPrice) ? Math.max(0, roundCurrency(rawPrice)) : 0.00;
    const markupPercent = costBasis > 0
        ? roundCurrency(((salePrice - costBasis) / costBasis) * 100)
        : 0.00;
    return {
        costBasis,
        markupPercent,
        salePrice,
        belowCost: costBasis > 0 && salePrice < costBasis
    };
}
window.calculateSalePriceTwoWay = calculateSalePriceTwoWay;

/**
 * Compute live unit Cost Basis for a Purchase grid row consistent with GstEngine & StockEngine.
 * Unit Cost Basis = Net Taxable Amount / Quantity (excludes recoverable Input GST ITC).
 */
function computePurchaseRowCostBasis(row) {
    if (!row) return null;
    calculateBillingTotals();
    const qty = Math.max(0, parseFloat(row.querySelector('.item-qty')?.value || 0) || 0);
    const rate = Math.max(0, parseFloat(row.querySelector('.item-rate')?.value || 0) || 0);
    const discPct = Math.max(0, parseFloat(row.querySelector('.item-disc-pct')?.value || 0) || 0);
    const discAmt = Math.max(0, parseFloat(row.querySelector('.item-disc-amt')?.value || 0) || 0);
    const discMode = row.querySelector('.item-disc-mode')?.value || 'percent';
    const taxable = Math.max(0, parseFloat(row.querySelector('.item-taxable')?.value || 0) || 0);
    const gstRate = window.GST_ENABLED === true ? Math.max(0, parseFloat(row.querySelector('.item-gst-rate')?.value || 0) || 0) : 0;
    const lineTotal = Math.max(0, parseFloat(row.querySelector('.item-total')?.value || 0) || 0);
    const taxAmt = Math.max(0, roundCurrency(lineTotal - taxable));
    const unitCostBasis = qty > 0 ? roundCurrency(taxable / qty) : roundCurrency(rate);
    const unitTaxAmt = qty > 0 ? roundCurrency(taxAmt / qty) : (window.GST_ENABLED === true && gstRate > 0 ? roundCurrency((unitCostBasis * gstRate) / 100) : 0);
    const unitCostWithGst = qty > 0 ? roundCurrency(lineTotal / qty) : roundCurrency(unitCostBasis + unitTaxAmt);

    return {
        qty,
        rate: roundCurrency(rate),
        discPct: roundCurrency(discPct),
        discAmt: roundCurrency(discAmt),
        discMode,
        taxable: roundCurrency(taxable),
        gstRate,
        taxAmt,
        unitTaxAmt,
        lineTotal: roundCurrency(lineTotal),
        unitCostBasis,
        unitCostWithGst,
        gstEnabled: window.GST_ENABLED === true,
        taxInclusive: window.GST_ENABLED === true && window.TAX_INCLUSIVE === true
    };
}
window.computePurchaseRowCostBasis = computePurchaseRowCostBasis;

function calculateBillingTotals(context = null) {
    const rows = document.querySelectorAll('#billingItemsBody tr');
    const isGst = window.GST_ENABLED === true;
    const isInterstate = window.IS_INTERSTATE === true;
    const isTaxInclusive = isGst && window.TAX_INCLUSIVE === true;
    const isItemDiscount = (window.ENABLE_ITEM_DISCOUNT === true || window.ENABLE_AMOUNT_WISE_DISCOUNT === true);
    const isItemDiscountPct = (window.ENABLE_ITEM_DISCOUNT_PERCENT !== false);
    const activeRowId = context && context.activeRowId ? `row_${context.activeRowId}` : null;
    const activeField = context && context.activeField ? context.activeField : null;

    let grossTotal = 0.00;
    let itemDiscountTotal = 0.00;
    let taxableTotal = 0.00;
    let cgstTotal = 0.00;
    let sgstTotal = 0.00;
    let igstTotal = 0.00;

    rows.forEach(r => {
        const qtyInput = r.querySelector('.item-qty');
        const rateInput = r.querySelector('.item-rate');
        const discPctInput = r.querySelector('.item-disc-pct');
        const discAmtInput = r.querySelector('.item-disc-amt');
        const discModeInput = r.querySelector('.item-disc-mode');
        const gstRateInput = r.querySelector('.item-gst-rate');

        const qty = Math.max(0, parseFloat(qtyInput?.value || 0) || 0);
        const rate = Math.max(0, parseFloat(rateInput?.value || 0) || 0);
        const gstRate = Math.max(0, parseFloat(gstRateInput?.value || 0) || 0);

        const lineGross = roundCurrency(qty * rate);
        const isEditingThisRow = activeRowId && r.id === activeRowId;

        let discSource = 'none';
        if (isItemDiscount && !isItemDiscountPct) {
            discSource = 'amount';
        } else if (!isItemDiscount && isItemDiscountPct) {
            discSource = 'percent';
        } else if (isItemDiscount && isItemDiscountPct) {
            discSource = (r.dataset.discSource === 'amount' || discModeInput?.value === 'amount') ? 'amount' : 'percent';
        }

        let discPct = 0.00;
        let lineDisc = 0.00;

        if (discSource === 'none') {
            if (discPctInput) discPctInput.value = '0';
            if (discAmtInput) discAmtInput.value = '0.00';
            if (discModeInput) discModeInput.value = 'percent';
        } else if (discSource === 'amount') {
            const rawAmt = parseFloat(discAmtInput?.value || 0);
            let safeAmt = Number.isFinite(rawAmt) ? rawAmt : 0;
            let amtClamped = false;

            if (safeAmt < 0) {
                safeAmt = 0;
                amtClamped = true;
            }
            if (lineGross <= 0) {
                if (safeAmt > 0) amtClamped = true;
                safeAmt = 0;
            } else if (safeAmt > lineGross) {
                safeAmt = lineGross;
                amtClamped = true;
            }

            lineDisc = roundCurrency(safeAmt);
            discPct = lineGross > 0 ? roundCurrency((lineDisc / lineGross) * 100) : 0.00;

            if (discAmtInput && (amtClamped || !(isEditingThisRow && activeField === 'amount'))) {
                discAmtInput.value = lineDisc.toFixed(2);
            }
            if (discPctInput && !(isEditingThisRow && activeField === 'percent')) {
                discPctInput.value = discPct.toFixed(2);
            }
            if (discModeInput) discModeInput.value = 'amount';
        } else {
            const rawPct = parseFloat(discPctInput?.value || 0);
            let safePct = Number.isFinite(rawPct) ? rawPct : 0;
            let pctClamped = false;

            if (safePct < 0) {
                safePct = 0;
                pctClamped = true;
            } else if (safePct > 100) {
                safePct = 100;
                pctClamped = true;
            }

            discPct = roundCurrency(safePct);
            lineDisc = lineGross > 0 ? roundCurrency((lineGross * discPct) / 100) : 0.00;
            if (lineDisc > lineGross) {
                lineDisc = lineGross;
            }

            if (discPctInput && pctClamped) {
                discPctInput.value = discPct.toFixed(2);
            }
            if (discAmtInput && !(isEditingThisRow && activeField === 'amount')) {
                discAmtInput.value = lineDisc.toFixed(2);
            }
            if (discModeInput) discModeInput.value = 'percent';
        }

        const netAfterDiscount = Math.max(0, roundCurrency(lineGross - lineDisc));

        let lineTaxable = netAfterDiscount;
        let lineCgstRate = 0, lineCgstAmt = 0;
        let lineSgstRate = 0, lineSgstAmt = 0;
        let lineIgstRate = 0, lineIgstAmt = 0;
        let lineTaxAmt = 0;
        let lineTotal = netAfterDiscount;

        if (isGst && gstRate > 0) {
            if (isTaxInclusive) {
                lineTaxable = roundCurrency(netAfterDiscount / (1 + (gstRate / 100)));
                lineTaxAmt = roundCurrency(netAfterDiscount - lineTaxable);
                if (isInterstate) {
                    lineIgstRate = gstRate;
                    lineIgstAmt = lineTaxAmt;
                } else {
                    lineCgstRate = roundCurrency(gstRate / 2);
                    lineSgstRate = roundCurrency(gstRate / 2);
                    lineCgstAmt = roundCurrency(lineTaxAmt / 2);
                    lineSgstAmt = roundCurrency(lineTaxAmt - lineCgstAmt);
                    lineTaxAmt = roundCurrency(lineCgstAmt + lineSgstAmt);
                }
                lineTotal = netAfterDiscount;
            } else {
                if (isInterstate) {
                    lineIgstRate = gstRate;
                    lineIgstAmt = roundCurrency((lineTaxable * gstRate) / 100);
                    lineTaxAmt = lineIgstAmt;
                } else {
                    const totalLineTax = roundCurrency((lineTaxable * gstRate) / 100);
                    lineCgstRate = roundCurrency(gstRate / 2);
                    lineCgstAmt = roundCurrency(totalLineTax / 2);
                    lineSgstRate = roundCurrency(gstRate / 2);
                    lineSgstAmt = roundCurrency(totalLineTax / 2);
                    lineTaxAmt = roundCurrency(lineCgstAmt + lineSgstAmt);
                }
                lineTotal = roundCurrency(lineTaxable + lineTaxAmt);
            }
        }

        if (r.querySelector('.item-taxable')) r.querySelector('.item-taxable').value = lineTaxable.toFixed(2);
        if (r.querySelector('.item-cgst-rate')) r.querySelector('.item-cgst-rate').value = lineCgstRate.toFixed(2);
        if (r.querySelector('.item-cgst-amt')) r.querySelector('.item-cgst-amt').value = lineCgstAmt.toFixed(2);
        if (r.querySelector('.item-sgst-rate')) r.querySelector('.item-sgst-rate').value = lineSgstRate.toFixed(2);
        if (r.querySelector('.item-sgst-amt')) r.querySelector('.item-sgst-amt').value = lineSgstAmt.toFixed(2);
        if (r.querySelector('.item-igst-rate')) r.querySelector('.item-igst-rate').value = lineIgstRate.toFixed(2);
        if (r.querySelector('.item-igst-amt')) r.querySelector('.item-igst-amt').value = lineIgstAmt.toFixed(2);
        if (r.querySelector('.item-total')) r.querySelector('.item-total').value = lineTotal.toFixed(2);

        if (window.IS_PURCHASE === true && window.ENABLE_SET_SALE_PRICE_IN_PURCHASE === true && window.SET_SALE_PRICE_MODE === 'grid') {
            const unitCostBasis = qty > 0 ? roundCurrency(lineTaxable / qty) : roundCurrency(rate);
            const unitCostWithGst = qty > 0 ? roundCurrency(lineTotal / qty) : roundCurrency(unitCostBasis);
            syncRowGridSalePrice(r, unitCostBasis, unitCostWithGst, isEditingThisRow, activeField);
        }

        grossTotal += lineGross;
        itemDiscountTotal += lineDisc;
        taxableTotal += lineTaxable;
        cgstTotal += lineCgstAmt;
        sgstTotal += lineSgstAmt;
        igstTotal += lineIgstAmt;
    });

    // Bill-level discount
    const billDiscPct = parseFloat(document.getElementById('billDiscountPercent')?.value || 0);
    let billDiscAmt = 0;
    if (billDiscPct > 0) {
        billDiscAmt = (taxableTotal * billDiscPct) / 100;
        taxableTotal = Math.max(0, taxableTotal - billDiscAmt);
    }
    const billDiscAmtElem = document.getElementById('billDiscountAmount');
    if (billDiscAmtElem) billDiscAmtElem.value = billDiscAmt.toFixed(2);

    const totalTax = cgstTotal + sgstTotal + igstTotal;
    const preRoundTotal = taxableTotal + totalTax;
    const grandTotal = Math.round(preRoundTotal);
    const roundOff = grandTotal - preRoundTotal;

    // Update Form Totals
    setElemVal('displayGrossAmount', grossTotal.toFixed(2));
    setElemVal('inputGrossAmount', grossTotal.toFixed(2));
    setElemVal('displayTaxableAmount', taxableTotal.toFixed(2));
    setElemVal('inputTaxableAmount', taxableTotal.toFixed(2));

    if (isGst) {
        setElemVal('displayCgstAmount', cgstTotal.toFixed(2));
        setElemVal('inputCgstAmount', cgstTotal.toFixed(2));
        setElemVal('displaySgstAmount', sgstTotal.toFixed(2));
        setElemVal('inputSgstAmount', sgstTotal.toFixed(2));
        setElemVal('displayIgstAmount', igstTotal.toFixed(2));
        setElemVal('inputIgstAmount', igstTotal.toFixed(2));
        setElemVal('displayTotalTaxAmount', totalTax.toFixed(2));
        setElemVal('inputTotalTaxAmount', totalTax.toFixed(2));
    }

    setElemVal('displayRoundOff', roundOff.toFixed(2));
    setElemVal('inputRoundOff', roundOff.toFixed(2));
    setElemVal('displayGrandTotal', grandTotal.toFixed(2));
    setElemVal('inputGrandTotal', grandTotal.toFixed(2));

    // Calculate Paid / Balance
    const paidInput = document.getElementById('inputPaidAmount');
    let paidAmt = parseFloat(paidInput?.value || 0);
    
    const paymentMode = document.getElementById('paymentModeSelect')?.value;
    if ((paymentMode === 'cash' || paymentMode === 'upi' || paymentMode === 'bank') && paidInput && paidInput.dataset.manual !== 'true') {
        paidAmt = grandTotal;
        paidInput.value = grandTotal.toFixed(2);
    }

    const balanceAmt = Math.max(0, grandTotal - paidAmt);
    setElemVal('displayBalanceAmount', balanceAmt.toFixed(2));
    setElemVal('inputBalanceAmount', balanceAmt.toFixed(2));

    if (typeof window.recalculateBillAdjustments === 'function') {
        window.recalculateBillAdjustments();
    }
}

function setElemVal(id, val) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.tagName === 'INPUT' || el.tagName === 'SELECT') {
        el.value = val;
    } else {
        el.innerText = val;
    }
}

// Barcode Scan Handler with automatic quantity merge
function handleBarcodeScan(barcode) {
    barcode = barcode.trim();
    if (!barcode) return;

    const existingRows = document.querySelectorAll('#billingItemsBody tr');
    for (let r of existingRows) {
        const rowBarcode = r.querySelector('.item-barcode-input')?.value;
        if (rowBarcode && rowBarcode.toLowerCase() === barcode.toLowerCase()) {
            const qtyInput = r.querySelector('.item-qty');
            if (qtyInput) {
                qtyInput.value = (parseFloat(qtyInput.value || 0) + 1).toFixed(2);
                calculateBillingTotals();
                showToast(`Increased quantity for item: ${r.querySelector('.item-name-input')?.value}`, 'info');
                return;
            }
        }
    }

    if (window.AVAILABLE_ITEMS) {
        const match = window.AVAILABLE_ITEMS.find(i => i.barcode && i.barcode.toLowerCase() === barcode.toLowerCase());
        if (match) {
            addBillingRow();
            const newRow = document.querySelector('#billingItemsBody tr:last-child');
            const rowId = parseInt(newRow.id.replace('row_', ''));
            selectRowItem(rowId, match.id);
            showToast(`Added: ${match.name}`, 'success');
            return;
        }
    }

    // Fallback to server lookup (resolves per-row Purchase auto-generated barcodes stored in item_barcodes)
    const lookupBase = (window.APP_URL || '').replace(/\/$/, '');
    fetch(`${lookupBase}/items/barcode/${encodeURIComponent(barcode)}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
    .then(r => r.json())
    .then(res => {
        if (res && res.success && res.item) {
            const matched = res.item;
            if (Array.isArray(window.AVAILABLE_ITEMS) && !window.AVAILABLE_ITEMS.find(i => parseInt(i.id, 10) === parseInt(matched.id, 10))) {
                window.AVAILABLE_ITEMS.push(matched);
            }
            addBillingRow();
            const newRow = document.querySelector('#billingItemsBody tr:last-child');
            const rowId = parseInt(newRow.id.replace('row_', ''));
            selectRowItem(rowId, matched.id);
            // Apply matched batch barcode & batch rate if present
            const bcEl = newRow.querySelector('.item-barcode-input');
            if (bcEl && !isPurchaseAutoRowBarcodeActive()) {
                bcEl.value = matched.barcode || barcode;
            }
            const rateEl = newRow.querySelector('.item-rate');
            const batchRate = window.IS_PURCHASE === true ? parseFloat(matched.purchase_rate || 0) : parseFloat(matched.selling_rate || 0);
            if (rateEl && batchRate > 0) {
                rateEl.value = batchRate.toFixed(2);
                calculateBillingTotals();
            }
            showToast(`Added: ${matched.name} [${barcode}]`, 'success');
        } else {
            showToast(`No item found matching barcode [${barcode}]`, 'warning');
        }
    })
    .catch(() => {
        showToast(`No item found matching barcode [${barcode}]`, 'warning');
    });
}

// Global click to close item dropdowns
document.addEventListener('click', function(e) {
    if (!e.target.closest('.item-cell')) {
        closeAllItemDropdowns();
    }
});
