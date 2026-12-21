/**
 * MYSLIP.IN — Core Application JavaScript
 */

// Immediate restoration of sidebar state to prevent layout flashes
(function() {
    try {
        if (localStorage.getItem('myslip_sidebar_collapsed') === '1' && window.innerWidth >= 992) {
            document.documentElement.classList.add('sidebar-collapsed');
        }
    } catch(e) {}
})();

document.addEventListener('DOMContentLoaded', function() {
    // 1. Initialize Hierarchical & Collapsible Sidebar
    initSidebarNavigation();

    // 2. Global Keyboard Shortcuts
    document.addEventListener('keydown', function(e) {
        // F2 = Quick New Invoice
        if (e.key === 'F2') {
            e.preventDefault();
            window.location.href = window.APP_URL + '/sales/create';
        }
        // F4 = Focus Global / Table Search
        if (e.key === 'F4') {
            const searchInput = document.querySelector('input[type="search"], input[name="search"], #globalSearch');
            if (searchInput) {
                e.preventDefault();
                searchInput.focus();
                searchInput.select();
            }
        }
    });

    // 3. Auto-dismiss success/info alerts after 5 seconds (keep error/danger alerts visible)
    const alerts = document.querySelectorAll('.alert-dismissible:not(.alert-danger)');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            try {
                const bsAlert = bootstrap.Alert.getInstance(alert) || new bootstrap.Alert(alert);
                bsAlert.close();
            } catch(e) {}
        }, 5000);
    });

    // 4. Initialize dd-mm-yyyy Datepickers across all date inputs
    initGlobalDatepickers();

    // 5. Initialize Global Enter-Key Form Navigation (Enter -> Next Field, preserves Tab/Shift+Tab)
    initGlobalEnterNavigation();

    // 6. Initialize Global Escape-Key Navigation (Priority: Modal -> Dropdown/Autocomplete -> Safe Back)
    initGlobalEscapeNavigation();

    document.addEventListener('shown.bs.modal', function(e) {
        initGlobalDatepickers(e.target);
    });
});

/**
 * Shared Strict DD-MM-YYYY Date Utility (Cloud & Offline Editions)
 * - Always interprets DD-MM-YYYY, DD/MM/YYYY, DD.MM.YYYY in Day-Month-Year order (never MM-DD-YYYY).
 * - Strictly validates real calendar dates (rejects 29-02-2025, 32-01-2026, 13-13-2026 without rollover).
 * - Never relies on ambiguous `new Date(dateStr)` browser locale defaults.
 */
const MyslipDate = {
    isValidCalendarDate(day, month, year) {
        if (!Number.isInteger(day) || !Number.isInteger(month) || !Number.isInteger(year)) return false;
        if (year < 1000 || year > 9999) return false;
        if (month < 1 || month > 12) return false;
        if (day < 1 || day > 31) return false;
        const d = new Date(year, month - 1, day);
        return d.getFullYear() === year && (d.getMonth() + 1) === month && d.getDate() === day;
    },

    parse(rawStr, allowIso = true) {
        if (rawStr instanceof Date) {
            return isNaN(rawStr.getTime())
                ? null
                : new Date(rawStr.getFullYear(), rawStr.getMonth(), rawStr.getDate());
        }
        const s = String(rawStr || '').trim();
        if (!s || s === '0000-00-00' || s === '0000-00-00 00:00:00') return null;

        // 1. Explicit DD-MM-YYYY, DD/MM/YYYY, DD.MM.YYYY
        const dmy = s.match(/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/);
        if (dmy) {
            const day = parseInt(dmy[1], 10);
            const month = parseInt(dmy[2], 10);
            const year = parseInt(dmy[3], 10);
            if (!this.isValidCalendarDate(day, month, year)) return null;
            return new Date(year, month - 1, day);
        }

        // 2. Explicit YYYY-MM-DD (database / ISO format)
        if (allowIso) {
            const ymd = s.match(/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[T\s].*)?$/);
            if (ymd) {
                const year = parseInt(ymd[1], 10);
                const month = parseInt(ymd[2], 10);
                const day = parseInt(ymd[3], 10);
                if (!this.isValidCalendarDate(day, month, year)) return null;
                return new Date(year, month - 1, day);
            }
        }

        return null;
    },

    formatDisplay(dateObj) {
        if (!(dateObj instanceof Date) || isNaN(dateObj.getTime())) return '';
        const dd = String(dateObj.getDate()).padStart(2, '0');
        const mm = String(dateObj.getMonth() + 1).padStart(2, '0');
        const yyyy = String(dateObj.getFullYear());
        return `${dd}-${mm}-${yyyy}`;
    },

    formatDb(dateObj) {
        if (!(dateObj instanceof Date) || isNaN(dateObj.getTime())) return '';
        const dd = String(dateObj.getDate()).padStart(2, '0');
        const mm = String(dateObj.getMonth() + 1).padStart(2, '0');
        const yyyy = String(dateObj.getFullYear());
        return `${yyyy}-${mm}-${dd}`;
    }
};
window.MyslipDate = MyslipDate;

/**
 * Global Datepicker Initializer (enforces strict DD-MM-YYYY display & manual entry across all browsers/locales)
 */
function initGlobalDatepickers(root = document) {
    if (!window.__MYSLIP_DATE_SUBMIT_GUARD__) {
        window.__MYSLIP_DATE_SUBMIT_GUARD__ = true;
        document.addEventListener('submit', function(e) {
            const form = e.target;
            if (!form || !form.querySelectorAll) return;
            const altInputs = form.querySelectorAll('input.flatpickr-input[data-myslip-date-alt="1"]');
            for (let i = 0; i < altInputs.length; i++) {
                const alt = altInputs[i];
                if (typeof alt._myslipCommitDate === 'function') {
                    const ok = alt._myslipCommitDate({ report: true });
                    if (!ok) {
                        e.preventDefault();
                        e.stopPropagation();
                        alt.focus();
                        return;
                    }
                }
            }
        }, true);
    }

    if (typeof flatpickr !== 'undefined') {
        const dateInputs = root.querySelectorAll('input[type="date"], input.datepicker');
        dateInputs.forEach(function(el) {
            if (el._flatpickr) return;

            // Normalize any pre-existing DD-MM-YYYY initial value to Y-m-d before Flatpickr boots
            if (el.value) {
                const initParsed = MyslipDate.parse(el.value, true);
                if (initParsed) {
                    el.value = MyslipDate.formatDb(initParsed);
                }
            }

            flatpickr(el, {
                dateFormat: "Y-m-d",
                altInput: true,
                altFormat: "d-m-Y",
                allowInput: true,
                parseDate: function(dateStr, format) {
                    if (!dateStr) return null;
                    // Strictly parse DD-MM-YYYY (with -, /, .) or YYYY-MM-DD; NEVER fall back to US new Date(str)
                    return MyslipDate.parse(dateStr, true);
                },
                formatDate: function(dateObj, format) {
                    if (!(dateObj instanceof Date) || isNaN(dateObj.getTime())) return '';
                    if (format === 'Y-m-d') {
                        return MyslipDate.formatDb(dateObj);
                    }
                    if (format === 'd-m-Y') {
                        return MyslipDate.formatDisplay(dateObj);
                    }
                    return MyslipDate.formatDisplay(dateObj);
                },
                onReady: function(selectedDates, dateStr, instance) {
                    if (!instance.altInput) return;
                    const alt = instance.altInput;
                    alt.dataset.myslipDateAlt = '1';
                    alt.placeholder = "dd-mm-yyyy";
                    alt.setAttribute('autocomplete', 'off');
                    alt.setAttribute('inputmode', 'numeric');
                    alt.setAttribute('maxlength', '10');

                    if (el.classList.contains('form-control-sm') || el.closest('.input-group-sm')) {
                        alt.classList.add('form-control-sm');
                    }
                    if (el.hasAttribute('required')) {
                        alt.setAttribute('required', 'required');
                    }
                    if (el.hasAttribute('disabled')) {
                        alt.setAttribute('disabled', 'disabled');
                    }
                    if (el.hasAttribute('readonly')) {
                        alt.setAttribute('readonly', 'readonly');
                    }

                    function setInvalidState(invalidMsg) {
                        if (invalidMsg) {
                            alt.classList.add('is-invalid');
                            if (typeof alt.setCustomValidity === 'function') {
                                alt.setCustomValidity(invalidMsg);
                            }
                            alt.title = invalidMsg;
                        } else {
                            alt.classList.remove('is-invalid');
                            if (typeof alt.setCustomValidity === 'function') {
                                alt.setCustomValidity('');
                            }
                            alt.title = '';
                        }
                    }

                    const origSetDate = instance.setDate.bind(instance);
                    instance.setDate = function(date, triggerChange, format) {
                        if (typeof date === 'string') {
                            const trimmed = date.trim();
                            if (trimmed === '') {
                                setInvalidState('');
                                return origSetDate('', triggerChange, format);
                            }
                            const parsedStr = MyslipDate.parse(trimmed, true);
                            if (!parsedStr) {
                                // Prevent Flatpickr internal blur/documentClick/keydown from wiping or rolling over invalid input
                                el.value = '';
                                setInvalidState('Invalid date. Please use DD-MM-YYYY format (e.g. 13-12-2026).');
                                return;
                            }
                            setInvalidState('');
                            return origSetDate(parsedStr, triggerChange);
                        }
                        if (date instanceof Date && !isNaN(date.getTime())) {
                            setInvalidState('');
                        }
                        return origSetDate(date, triggerChange, format);
                    };

                    function commitManualDate(opts) {
                        if (alt.readOnly || alt.disabled) {
                            setInvalidState('');
                            return true;
                        }
                        const raw = alt.value.trim();
                        if (raw === '') {
                            setInvalidState('');
                            if (instance.selectedDates && instance.selectedDates.length > 0) {
                                instance.clear(true);
                            } else {
                                el.value = '';
                            }
                            return true;
                        }

                        const parsed = MyslipDate.parse(raw, true);
                        if (!parsed) {
                            // Reject invalid calendar date cleanly without rolling it over to another date
                            el.value = '';
                            const msg = 'Invalid date. Please use DD-MM-YYYY format (e.g. 13-12-2026).';
                            setInvalidState(msg);
                            if (opts && opts.report && typeof alt.reportValidity === 'function') {
                                alt.reportValidity();
                            }
                            return false;
                        }

                        setInvalidState('');
                        const normalizedDisplay = MyslipDate.formatDisplay(parsed);
                        const normalizedDb = MyslipDate.formatDb(parsed);
                        const prevDb = el.value;
                        // Commit strictly using Date object (never ambiguous string parsing)
                        origSetDate(parsed, prevDb !== normalizedDb);
                        alt.value = normalizedDisplay;
                        el.value = normalizedDb;
                        return true;
                    }

                    alt._myslipCommitDate = commitManualDate;

                    // While actively typing, clear validation error and never prematurely convert partial dates
                    alt.addEventListener('input', function() {
                        setInvalidState('');
                    });

                    // Prevent Flatpickr's internal keydown Enter from parsing via default string path before our strict commit
                    alt.addEventListener('keydown', function(e) {
                        if (e.key === 'Enter') {
                            const ok = commitManualDate({ report: true });
                            if (!ok) {
                                e.preventDefault();
                                e.stopImmediatePropagation();
                            }
                        }
                    }, true);

                    alt.addEventListener('blur', function() {
                        commitManualDate({ report: false });
                    });

                    instance.config.onChange.push(function() {
                        setInvalidState('');
                    });
                }
            });
        });
    }
}
window.initGlobalDatepickers = initGlobalDatepickers;

// Toast notification helper
function showToast(message, type = 'success') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
        container.style.zIndex = '9999';
        document.body.appendChild(container);
    }

    const toastEl = document.createElement('div');
    toastEl.className = `toast align-items-center text-white bg-${type === 'error' ? 'danger' : type} border-0 shadow`;
    toastEl.setAttribute('role', 'alert');
    toastEl.setAttribute('aria-live', 'assertive');
    toastEl.setAttribute('aria-atomic', 'true');

    toastEl.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">
                <i class="bi bi-info-circle me-2"></i> ${message}
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
        </div>
    `;

    container.appendChild(toastEl);
    const toast = new bootstrap.Toast(toastEl, { delay: 4000 });
    toast.show();
}

// Confirmation helper
function confirmAction(message, callback) {
    if (confirm(message)) {
        callback();
    }
}

/**
 * Hierarchical & Collapsible Sidebar Controller
 */
function initSidebarNavigation() {
    const appWrapper = document.querySelector('.app-wrapper') || document.body;
    const sidebar = document.querySelector('.app-sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const collapseBtn = document.getElementById('sidebarCollapseBtn');
    const collapseIcon = document.getElementById('sidebarCollapseIcon');
    const toggleBtn = document.getElementById('sidebarToggle');
    const closeMobileBtn = document.getElementById('sidebarCloseMobile');

    if (!sidebar) return;

    const isDesktop = () => window.innerWidth >= 992;
    const isCollapsed = () => localStorage.getItem('myslip_sidebar_collapsed') === '1';

    function setSidebarCollapsed(collapsed) {
        if (collapsed) {
            document.documentElement.classList.add('sidebar-collapsed');
            appWrapper.classList.add('sidebar-collapsed');
            localStorage.setItem('myslip_sidebar_collapsed', '1');
            if (collapseIcon) collapseIcon.className = 'bi bi-chevron-right';
        } else {
            document.documentElement.classList.remove('sidebar-collapsed');
            appWrapper.classList.remove('sidebar-collapsed');
            localStorage.setItem('myslip_sidebar_collapsed', '0');
            if (collapseIcon) collapseIcon.className = 'bi bi-chevron-left';
        }
        updateSidebarTooltips();
    }

    // Initialize state on desktop
    if (isDesktop() && isCollapsed()) {
        setSidebarCollapsed(true);
    } else if (isDesktop()) {
        setSidebarCollapsed(false);
    }

    function toggleSidebar() {
        if (isDesktop()) {
            const nextState = !appWrapper.classList.contains('sidebar-collapsed');
            setSidebarCollapsed(nextState);
        } else {
            const isOpen = sidebar.classList.toggle('show');
            if (backdrop) backdrop.classList.toggle('show', isOpen);
            document.body.classList.toggle('sidebar-open', isOpen);
        }
    }

    if (toggleBtn) {
        toggleBtn.onclick = function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleSidebar();
        };
    }

    if (collapseBtn) {
        collapseBtn.onclick = function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleSidebar();
        };
    }

    if (closeMobileBtn) {
        closeMobileBtn.onclick = function(e) {
            e.preventDefault();
            sidebar.classList.remove('show');
            if (backdrop) backdrop.classList.remove('show');
            document.body.classList.remove('sidebar-open');
        };
    }

    if (backdrop) {
        backdrop.onclick = function() {
            sidebar.classList.remove('show');
            backdrop.classList.remove('show');
            document.body.classList.remove('sidebar-open');
        };
    }

    // Expandable / Collapsible Main Menu Sections
    const menuToggles = sidebar.querySelectorAll('.menu-dropdown > .menu-toggle');
    menuToggles.forEach(function(toggle) {
        toggle.onclick = function(e) {
            e.preventDefault();
            e.stopPropagation();

            const parent = toggle.closest('.menu-dropdown');
            if (!parent) return;

            // If desktop is collapsed, clicking expands the sidebar so submenus can be comfortably explored
            if (isDesktop() && appWrapper.classList.contains('sidebar-collapsed')) {
                setSidebarCollapsed(false);
                parent.classList.add('open');
                return;
            }

            const isOpen = parent.classList.contains('open');

            // Enforce accordion: close other open dropdowns and their nested submenus
            sidebar.querySelectorAll('.menu-dropdown.open').forEach(function(other) {
                if (other !== parent) {
                    other.classList.remove('open');
                    other.querySelectorAll('.nested-dropdown.open').forEach(function(nd) {
                        nd.classList.remove('open');
                    });
                }
            });

            parent.classList.toggle('open', !isOpen);
        };
    });

    // Ensure only the active main menu and its active nested submenu start expanded
    (function syncInitialActiveMenus() {
        const activeNested = sidebar.querySelector('.nested-item.active');
        if (activeNested) {
            const parentNested = activeNested.closest('.nested-dropdown');
            if (parentNested) parentNested.classList.add('open', 'active');
            const parentDropdown = activeNested.closest('.menu-dropdown');
            if (parentDropdown) parentDropdown.classList.add('open', 'active');
        }
        const activeSub = sidebar.querySelector('.submenu-item.active');
        if (activeSub) {
            const parentDropdown = activeSub.closest('.menu-dropdown');
            if (parentDropdown) parentDropdown.classList.add('open', 'active');
        }
        sidebar.querySelectorAll('.menu-dropdown').forEach(function(dd) {
            if (!dd.classList.contains('active')) {
                dd.classList.remove('open');
                dd.querySelectorAll('.nested-dropdown.open').forEach(function(nd) {
                    nd.classList.remove('open');
                });
            }
        });
    })();

    // Auto-close mobile drawer when navigating (exclude nested submenu toggles)
    sidebar.querySelectorAll('.menu-link:not(.menu-toggle), .submenu-link:not(.nested-toggle), .nested-link').forEach(function(link) {
        link.addEventListener('click', function() {
            if (!isDesktop()) {
                sidebar.classList.remove('show');
                if (backdrop) backdrop.classList.remove('show');
                document.body.classList.remove('sidebar-open');
            }
        });
    });

    // Keyboard shortcut: Ctrl + B to toggle sidebar
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 'b' || e.key === 'B')) {
            const targetTag = (e.target.tagName || '').toLowerCase();
            if (targetTag !== 'input' && targetTag !== 'textarea' && targetTag !== 'select') {
                e.preventDefault();
                toggleSidebar();
            }
        }
    });

    // Handle window resize breakpoint
    let resizeTimer;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function() {
            if (isDesktop()) {
                sidebar.classList.remove('show');
                if (backdrop) backdrop.classList.remove('show');
                document.body.classList.remove('sidebar-open');
                if (isCollapsed()) {
                    setSidebarCollapsed(true);
                } else {
                    setSidebarCollapsed(false);
                }
            } else {
                updateSidebarTooltips();
            }
        }, 150);
    });

    updateSidebarTooltips();
}
window.initSidebarNavigation = initSidebarNavigation;

/**
 * Show tooltips for menu icons when sidebar is in collapsed mode
 */
function updateSidebarTooltips() {
    if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) return;
    const isDesktopCollapsed = window.innerWidth >= 992 && document.documentElement.classList.contains('sidebar-collapsed');

    document.querySelectorAll('.app-sidebar [data-bs-toggle="tooltip"]').forEach(function(el) {
        const instance = bootstrap.Tooltip.getInstance(el);
        if (instance) instance.dispose();

        if (isDesktopCollapsed) {
            new bootstrap.Tooltip(el, {
                boundary: 'window',
                trigger: 'hover',
                fallbackPlacements: ['right', 'bottom']
            });
        }
    });
}

/**
 * Global Enter-Key Navigation Utility for all MYSLIP.IN Transaction & Master Forms
 *
 * Behavior:
 *  - Pressing Enter in an eligible input/select moves focus to the next visible, enabled,
 *    editable field in logical DOM order (including dynamically added rows & Flatpickr inputs).
 *  - On the final field of a form, moves focus to the primary Save/Submit button instead of
 *    accidentally submitting; pressing Enter again while focused on Save activates it safely.
 *  - Preserves Tab / Shift+Tab, Textarea newlines, autocomplete/searchable dropdown selection,
 *    barcode scanners, GET search/filter forms, and Bootstrap modal focus boundaries.
 */
function initGlobalEnterNavigation() {
    if (window.__MYSLIP_ENTER_NAV_BOUND__) return;
    window.__MYSLIP_ENTER_NAV_BOUND__ = true;

    function isElementVisible(el) {
        if (!el || el.disabled) return false;
        if (el.getAttribute('tabindex') === '-1') return false;
        if (el.offsetParent === null) return false;
        const style = window.getComputedStyle(el);
        if (!style || style.display === 'none' || style.visibility === 'hidden') return false;
        const rect = el.getBoundingClientRect();
        return (rect.width > 0 || rect.height > 0);
    }

    function isReadOnlyControl(el) {
        if (!el.readOnly && !el.hasAttribute('readonly')) return false;
        // Flatpickr altInput can carry readonly if underlying input isn't readonly? Only treat as readonly if actually locked.
        return true;
    }

    function hasOpenAutocompleteDropdown(el) {
        const wrapper = el.closest('.type-select-wrapper, .item-search-wrapper, .item-cell, .journal-account-cell, .position-relative');
        if (!wrapper) return false;
        const openDropdown = wrapper.querySelector(
            '.type-select-dropdown:not(.d-none), .item-dropdown:not(.d-none), .item-dropdown-menu:not(.d-none), .item-autocomplete-dropdown.show, [role="listbox"]:not(.d-none)'
        );
        return !!openDropdown;
    }

    function closeFlatpickrIfOpen(el) {
        if (el._flatpickr && el._flatpickr.isOpen) {
            el._flatpickr.close();
            return;
        }
        // Flatpickr altInput sits immediately after the hidden original input holding _flatpickr
        const prev = el.previousElementSibling;
        if (prev && prev._flatpickr && prev._flatpickr.altInput === el && prev._flatpickr.isOpen) {
            prev._flatpickr.close();
        }
    }

    function getEligibleFields(form, activeModal) {
        const all = form.querySelectorAll('input, select, textarea');
        const fields = [];
        for (let i = 0; i < all.length; i++) {
            const el = all[i];
            const tag = el.tagName;
            if (tag === 'INPUT') {
                const type = (el.type || 'text').toLowerCase();
                if (type === 'hidden' || type === 'submit' || type === 'button' || type === 'reset' || type === 'image') {
                    continue;
                }
            }
            if (el.getAttribute('data-enter-skip') === 'true' || el.getAttribute('data-enter-nav') === 'off') {
                continue;
            }
            if (el.disabled || isReadOnlyControl(el)) {
                continue;
            }
            // Keep focus strictly inside the active modal (or outside modals when none is active)
            const elModal = el.closest('.modal');
            if (activeModal) {
                if (elModal !== activeModal) continue;
            } else if (elModal) {
                continue;
            }
            if (!isElementVisible(el)) {
                continue;
            }
            fields.push(el);
        }
        return fields;
    }

    function findPrimarySaveButton(form, activeModal) {
        const candidates = form.querySelectorAll('[data-enter-save="true"], button[type="submit"], input[type="submit"]');
        let fallback = null;
        for (let i = 0; i < candidates.length; i++) {
            const btn = candidates[i];
            if (btn.disabled) continue;
            const btnModal = btn.closest('.modal');
            if (activeModal ? (btnModal !== activeModal) : !!btnModal) continue;
            if (!isElementVisible(btn)) continue;
            if (btn.getAttribute('data-enter-save') === 'true') {
                return btn;
            }
            fallback = btn;
        }
        return fallback;
    }

    function focusControl(target) {
        if (!target) return false;
        target.focus();
        const tag = target.tagName;
        if (tag === 'INPUT') {
            const type = (target.type || 'text').toLowerCase();
            if (['text', 'number', 'email', 'tel', 'search', 'url', 'password'].includes(type) && typeof target.select === 'function') {
                try { target.select(); } catch (err) {}
            }
        }
        try {
            target.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        } catch (err) {}
        return true;
    }

    function getRowEligibleFields(row, activeModal) {
        if (!row) return [];
        const all = row.querySelectorAll('input, select, textarea');
        const fields = [];
        for (let i = 0; i < all.length; i++) {
            const el = all[i];
            const tag = el.tagName;
            if (tag === 'INPUT') {
                const type = (el.type || 'text').toLowerCase();
                if (type === 'hidden' || type === 'submit' || type === 'button' || type === 'reset' || type === 'image') {
                    continue;
                }
            }
            if (el.getAttribute('data-enter-skip') === 'true' || el.getAttribute('data-enter-nav') === 'off') {
                continue;
            }
            if (el.disabled || isReadOnlyControl(el)) {
                continue;
            }
            const elModal = el.closest('.modal');
            if (activeModal ? (elModal !== activeModal) : !!elModal) {
                continue;
            }
            if (!isElementVisible(el)) {
                continue;
            }
            fields.push(el);
        }
        return fields;
    }

    function findGridAddRowButton(form, activeModal) {
        if (!form) return null;
        const candidates = form.querySelectorAll('[data-grid-add-row="true"]');
        for (let i = 0; i < candidates.length; i++) {
            const btn = candidates[i];
            if (btn.disabled) continue;
            const btnModal = btn.closest('.modal');
            if (activeModal ? (btnModal !== activeModal) : !!btnModal) continue;
            if (isElementVisible(btn)) return btn;
        }
        return null;
    }

    function findGridNarrationField(form, gridTable, activeModal) {
        if (!form) return null;
        const explicit = form.querySelectorAll('[data-grid-narration="true"], textarea[name="notes"], textarea[name="narration"], textarea');
        for (let i = 0; i < explicit.length; i++) {
            const ta = explicit[i];
            if (ta.disabled || isReadOnlyControl(ta)) continue;
            const taModal = ta.closest('.modal');
            if (activeModal ? (taModal !== activeModal) : !!taModal) continue;
            if (gridTable && gridTable.contains(ta)) continue;
            if (isElementVisible(ta)) return ta;
        }
        // Fallback for item-grid forms without a narration textarea (e.g., Sales/Purchase Returns):
        // move focus to first eligible field after the grid or primary Save button.
        const allFields = getEligibleFields(form, activeModal);
        if (gridTable) {
            for (let i = 0; i < allFields.length; i++) {
                const f = allFields[i];
                if (!gridTable.contains(f) && (gridTable.compareDocumentPosition(f) & Node.DOCUMENT_POSITION_FOLLOWING)) {
                    return f;
                }
            }
        }
        return findPrimarySaveButton(form, activeModal);
    }

    function focusGridNarration(currentEl) {
        if (!currentEl) return false;
        const form = currentEl.form || currentEl.closest('form');
        if (!form) return false;
        const activeModal = currentEl.closest('.modal');
        const gridTable = currentEl.closest('table.billing-grid-table, table[data-item-grid="true"]');
        const target = findGridNarrationField(form, gridTable, activeModal);
        if (target) {
            target.focus();
            try { target.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (err) {}
            return true;
        }
        return false;
    }
    window.focusGridNarration = focusGridNarration;

    function isBlankGridItemInput(el) {
        if (!el || el.tagName !== 'INPUT') return false;
        if (!el.classList.contains('item-search-input') && !el.classList.contains('row-item-name')) {
            return false;
        }
        const row = el.closest('tr');
        if (!row) return false;
        const idInput = row.querySelector('.item-id-input, .row-item-id');
        const hasId = !!(idInput && String(idInput.value || '').trim() !== '');
        const hasText = String(el.value || '').trim() !== '';
        return !hasId && !hasText;
    }

    function focusNextFormField(currentEl) {
        if (!currentEl) return false;
        const form = currentEl.form || currentEl.closest('form');
        if (!form) return false;

        const activeModal = currentEl.closest('.modal');

        // Structured item-entry grid navigation (Sales, Purchase, Opening Stock, Returns)
        const gridTable = currentEl.closest('table.billing-grid-table, table[data-item-grid="true"]');
        const gridRow = gridTable ? currentEl.closest('tbody tr') : null;
        if (gridTable && gridRow) {
            // Rule: Empty Item Description -> jump directly to Narration (never add row)
            if (isBlankGridItemInput(currentEl)) {
                return focusGridNarration(currentEl);
            }

            const rowFields = getRowEligibleFields(gridRow, activeModal);
            const rowIdx = rowFields.indexOf(currentEl);
            if (rowIdx >= 0 && rowIdx < rowFields.length - 1) {
                return focusControl(rowFields[rowIdx + 1]);
            }

            // Completed last editable field of current row
            const tbody = gridRow.parentElement;
            const allRows = tbody ? Array.from(tbody.querySelectorAll('tr')) : [];
            const isLastRow = allRows.length > 0 && allRows[allRows.length - 1] === gridRow;

            if (isLastRow) {
                const addRowBtn = findGridAddRowButton(form, activeModal);
                if (addRowBtn) {
                    return focusControl(addRowBtn);
                }
            } else {
                const nextRow = allRows[allRows.indexOf(gridRow) + 1];
                if (nextRow) {
                    const nextRowFields = getRowEligibleFields(nextRow, activeModal);
                    if (nextRowFields.length > 0) {
                        return focusControl(nextRowFields[0]);
                    }
                }
            }
        }

        const fields = getEligibleFields(form, activeModal);
        const idx = fields.indexOf(currentEl);

        if (idx >= 0 && idx < fields.length - 1) {
            return focusControl(fields[idx + 1]);
        }

        // Last field in form: move focus to Save/Submit button instead of unexpectedly submitting
        const saveBtn = findPrimarySaveButton(form, activeModal);
        if (saveBtn) {
            return focusControl(saveBtn);
        }
        return false;
    }

    window.focusNextFormField = focusNextFormField;

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter') return;
        if (e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) return;
        if (e.defaultPrevented) return;

        const target = e.target;
        if (!target || !target.tagName) return;

        const tag = target.tagName;

        // Explicit Add Item Line button activation via Enter (single row creation, repeat-safe)
        if (tag === 'BUTTON' && target.getAttribute('data-grid-add-row') === 'true') {
            e.preventDefault();
            e.stopPropagation();
            if (e.repeat || target.dataset.gridAdding === '1') {
                return;
            }
            target.dataset.gridAdding = '1';
            try {
                target.click();
            } finally {
                setTimeout(function() {
                    target.dataset.gridAdding = '';
                }, 80);
            }
            return;
        }

        // Preserve normal Enter in textareas, buttons, links, and contenteditable controls
        if (tag === 'TEXTAREA' || tag === 'BUTTON' || tag === 'A' || target.isContentEditable) {
            return;
        }
        if (tag !== 'INPUT' && tag !== 'SELECT') {
            return;
        }

        if (tag === 'INPUT') {
            const type = (target.type || 'text').toLowerCase();
            if (type === 'submit' || type === 'button' || type === 'reset' || type === 'image' || type === 'file') {
                return;
            }
        }

        if (target.getAttribute('data-enter-nav') === 'off') {
            return;
        }

        const form = target.form || target.closest('form');
        if (!form) return;
        if (form.getAttribute('data-enter-nav') === 'off') return;

        // Leave explicit GET search/filter bars alone so pressing Enter submits table searches normally
        const method = (form.getAttribute('method') || '').toLowerCase();
        if (method === 'get' && form.getAttribute('data-enter-nav') !== 'on') {
            return;
        }

        // Never override open autocomplete/searchable dropdowns
        if (hasOpenAutocompleteDropdown(target)) {
            return;
        }

        // Commit & validate manual DD-MM-YYYY date entry before advancing on Enter
        if (typeof target._myslipCommitDate === 'function') {
            if (!target._myslipCommitDate({ report: true })) {
                e.preventDefault();
                return;
            }
        }

        // Close open Flatpickr calendar before moving to next field
        closeFlatpickrIfOpen(target);

        e.preventDefault();
        focusNextFormField(target);
    });
}
window.initGlobalEnterNavigation = initGlobalEnterNavigation;

/**
 * Global Escape-Key Navigation & Unsaved-Changes Guard (Cloud + Offline Standalone + Offline LAN)
 *
 * Strict Priority Order:
 *   1. Close topmost active modal / popup / nested overlay (without duplicate close events)
 *   2. Close active dropdown / autocomplete / Flatpickr calendar (preserving typed input value)
 *   3. Navigate back safely within MYSLIP.IN internal history (or module parent fallback),
 *      warning first with Stay / Discard confirmation if a POST form has unsaved edits.
 */
function initGlobalEscapeNavigation() {
    if (window.__MYSLIP_ESC_NAV_BOUND__) return;
    window.__MYSLIP_ESC_NAV_BOUND__ = true;

    const HISTORY_KEY = 'myslip_internal_nav_history_v1';
    const MAX_HISTORY = 30;
    const AUTH_SKIP_PATTERNS = ['/login', '/logout', '/register', '/forgot-password', '/reset-password'];
    const modalTriggerMap = new WeakMap();
    let pendingDiscardTarget = null;

    function getAppBasePrefix() {
        try {
            if (typeof window.APP_URL === 'string' && window.APP_URL.trim()) {
                const u = new URL(window.APP_URL, window.location.origin);
                return u.pathname.replace(/\/+$/, '');
            }
        } catch (err) {}
        const path = window.location.pathname || '';
        const pubIdx = path.indexOf('/public/');
        if (pubIdx !== -1) {
            return path.slice(0, pubIdx + 7);
        }
        if (path.endsWith('/public')) {
            return path;
        }
        return '';
    }

    function normalizeInternalUrl(rawUrl) {
        try {
            const parsed = new URL(rawUrl, window.location.origin);
            if (parsed.origin !== window.location.origin) return null;
            return parsed.pathname + parsed.search;
        } catch (err) {
            return null;
        }
    }

    function stripBasePrefix(pathname) {
        const base = getAppBasePrefix();
        let rel = pathname || '/';
        if (base && rel.startsWith(base)) {
            rel = rel.slice(base.length) || '/';
        }
        return rel.replace(/\/+$/, '') || '/';
    }

    function isAuthRoute(urlStr) {
        const lower = String(urlStr || '').toLowerCase();
        return AUTH_SKIP_PATTERNS.some(p => lower.includes(p));
    }

    function readHistoryStack() {
        try {
            const raw = sessionStorage.getItem(HISTORY_KEY);
            const arr = raw ? JSON.parse(raw) : [];
            return Array.isArray(arr) ? arr : [];
        } catch (err) {
            return [];
        }
    }

    function writeHistoryStack(arr) {
        try {
            sessionStorage.setItem(HISTORY_KEY, JSON.stringify(arr.slice(-MAX_HISTORY)));
        } catch (err) {}
    }

    function recordInternalPage(rawUrl) {
        const norm = normalizeInternalUrl(rawUrl || window.location.href);
        if (!norm || isAuthRoute(norm)) return;
        const stack = readHistoryStack();
        if (stack[stack.length - 1] !== norm) {
            stack.push(norm);
            writeHistoryStack(stack);
        }
    }

    // Track current page & hook SPA seamless navigation
    recordInternalPage(window.location.href);
    window.myslipOnPageNavigated = function(newUrl) {
        clearAllUnsavedFlags();
        recordInternalPage(newUrl || window.location.href);
    };

    // ==================== UNSAVED FORM CHANGES TRACKING ====================
    function isTrackedDataForm(form) {
        if (!form || form.tagName !== 'FORM') return false;
        if (form.closest('.modal')) return false;
        if (form.getAttribute('data-track-unsaved') === 'off') return false;
        const method = (form.getAttribute('method') || '').toLowerCase();
        if (method === 'get') return false;
        return true;
    }

    function markFormDirty(e) {
        if (e && e.isTrusted === false) return;
        const target = e ? e.target : null;
        if (!target) return;
        const form = target.form || (target.closest ? target.closest('form') : null);
        if (isTrackedDataForm(form)) {
            form.dataset.myslipDirty = '1';
        }
    }

    function clearAllUnsavedFlags() {
        document.querySelectorAll('form[data-myslip-dirty="1"]').forEach(function(f) {
            delete f.dataset.myslipDirty;
        });
    }

    function hasUnsavedFormChanges() {
        const forms = document.querySelectorAll('form[data-myslip-dirty="1"]');
        for (let i = 0; i < forms.length; i++) {
            const f = forms[i];
            if (isTrackedDataForm(f) && f.offsetParent !== null) {
                return true;
            }
        }
        return false;
    }

    document.addEventListener('input', markFormDirty, true);
    document.addEventListener('change', markFormDirty, true);
    document.addEventListener('submit', function(e) {
        if (e.target && e.target.tagName === 'FORM') {
            delete e.target.dataset.myslipDirty;
        }
    }, true);

    // ==================== MODAL TRIGGER & FOCUS RESTORATION ====================
    document.addEventListener('show.bs.modal', function(e) {
        const modalEl = e.target;
        if (!modalEl || modalEl.id === 'myslipUnsavedConfirmModal') return;
        const trigger = e.relatedTarget || document.activeElement;
        if (trigger && trigger !== document.body && !modalEl.contains(trigger)) {
            modalTriggerMap.set(modalEl, trigger);
        }
    });

    document.addEventListener('hidden.bs.modal', function(e) {
        const modalEl = e.target;
        if (!modalEl) return;
        delete modalEl.dataset.escClosing;
        if (modalEl.id === 'myslipUnsavedConfirmModal') {
            pendingDiscardTarget = null;
            return;
        }
        // Only restore trigger focus if no other modal is open and no specific field was intentionally focused
        if (!document.querySelector('.modal.show')) {
            const trigger = modalTriggerMap.get(modalEl);
            modalTriggerMap.delete(modalEl);
            if (trigger && typeof trigger.focus === 'function' && document.contains(trigger)) {
                const active = document.activeElement;
                if (!active || active === document.body) {
                    setTimeout(function() {
                        try { trigger.focus(); } catch (err) {}
                    }, 10);
                }
            }
        }
    });

    // ==================== OVERLAY & DROPDOWN HELPERS ====================
    function getTopmostModal() {
        const modals = Array.from(document.querySelectorAll('.modal.show'));
        if (!modals.length) return null;
        let top = modals[0];
        let topZ = parseInt(window.getComputedStyle(top).zIndex, 10) || 1055;
        for (let i = 1; i < modals.length; i++) {
            const z = parseInt(window.getComputedStyle(modals[i]).zIndex, 10) || 1055;
            if (z >= topZ) {
                top = modals[i];
                topZ = z;
            }
        }
        return top;
    }

    function closeOpenFlatpickr(scopeRoot) {
        const openCals = document.querySelectorAll('.flatpickr-calendar.open');
        if (!openCals.length) return false;
        let closedAny = false;
        const inputs = (scopeRoot || document).querySelectorAll('input');
        for (let i = 0; i < inputs.length; i++) {
            const fp = inputs[i]._flatpickr;
            if (fp && fp.isOpen) {
                fp.close();
                closedAny = true;
            }
        }
        if (!closedAny && !scopeRoot) {
            openCals.forEach(function(cal) { cal.classList.remove('open'); });
            closedAny = true;
        }
        return closedAny;
    }

    function closeOpenDropdowns(scopeRoot) {
        const root = scopeRoot || document;
        let closedAny = false;

        // 1. Custom autocomplete & searchable dropdowns
        const customOpen = root.querySelectorAll(
            '.type-select-dropdown:not(.d-none), .item-dropdown:not(.d-none), .item-autocomplete-dropdown.show, [role="listbox"]:not(.d-none)'
        );
        customOpen.forEach(function(dd) {
            // Skip dropdowns inside a hidden/other modal when checking main page
            if (!scopeRoot && dd.closest('.modal')) return;
            dd.classList.add('d-none');
            dd.classList.remove('show');
            dd.querySelectorAll('.active').forEach(function(opt) {
                opt.classList.remove('active');
            });
            closedAny = true;
        });

        // 2. Bootstrap dropdown menus (.dropdown-menu.show)
        const bsMenus = root.querySelectorAll('.dropdown-menu.show');
        bsMenus.forEach(function(menu) {
            if (!scopeRoot && menu.closest('.modal')) return;
            const parent = menu.closest('.dropdown, .btn-group, .dropup, .dropend, .dropstart') || menu.parentElement;
            const toggle = parent ? parent.querySelector('[data-bs-toggle="dropdown"]') : null;
            if (toggle && window.bootstrap && window.bootstrap.Dropdown) {
                const inst = window.bootstrap.Dropdown.getInstance(toggle);
                if (inst) {
                    inst.hide();
                    closedAny = true;
                    return;
                }
            }
            menu.classList.remove('show');
            if (toggle) toggle.setAttribute('aria-expanded', 'false');
            closedAny = true;
        });

        return closedAny;
    }

    function closeModalSafely(modalEl) {
        if (!modalEl || modalEl.dataset.escClosing === '1') return true;
        modalEl.dataset.escClosing = '1';
        if (window.bootstrap && window.bootstrap.Modal) {
            const inst = window.bootstrap.Modal.getInstance(modalEl) || window.bootstrap.Modal.getOrCreateInstance(modalEl);
            if (inst) {
                inst.hide();
                return true;
            }
        }
        const dismissBtn = modalEl.querySelector('[data-bs-dismiss="modal"]');
        if (dismissBtn) {
            dismissBtn.click();
            return true;
        }
        modalEl.classList.remove('show');
        delete modalEl.dataset.escClosing;
        return true;
    }

    // ==================== SAFE INTERNAL BACK RESOLUTION ====================
    function getModuleParentFallback(relPath) {
        const base = getAppBasePrefix();
        const mk = function(p) { return base + p; };

        if (relPath === '/' || relPath === '/dashboard' || relPath === '/sakadmin') {
            return null;
        }

        const rules = [
            [/^\/sales\/.+/, '/sales'],
            [/^\/purchases\/.+/, '/purchases'],
            [/^\/returns\/sales\/.+/, '/returns/sales'],
            [/^\/returns\/purchases\/.+/, '/returns/purchases'],
            [/^\/returns\/.+/, '/sales'],
            [/^\/vouchers\/receipts\/.+/, '/vouchers/receipts'],
            [/^\/vouchers\/payments\/.+/, '/vouchers/payments'],
            [/^\/vouchers\/journals\/.+/, '/vouchers/journals'],
            [/^\/vouchers\/.+/, '/dashboard'],
            [/^\/settings\/opening-stock\/.+/, '/settings/opening-stock'],
            [/^\/settings\/users\/.+/, '/settings/users'],
            [/^\/settings\/roles\/.+/, '/settings/roles'],
            [/^\/settings\/.+/, '/settings'],
            [/^\/items\/.+/, '/items'],
            [/^\/units(\/.*)?$/, '/items'],
            [/^\/groups(\/.*)?$/, '/items'],
            [/^\/customers\/.+/, '/customers'],
            [/^\/vendors\/.+/, '/vendors'],
            [/^\/accounts\/.+/, '/accounts'],
            [/^\/reports\/.+/, '/reports'],
            [/^\/sakadmin\/.+/, '/sakadmin'],
            [/^\/company\/.+/, '/dashboard'],
            [/^\/subscription(\/.*)?$/, '/dashboard'],
            [/^\/backup(\/.*)?$/, '/settings']
        ];

        for (let i = 0; i < rules.length; i++) {
            if (rules[i][0].test(relPath)) {
                return mk(rules[i][1]);
            }
        }

        // Top-level module listing page -> navigate back to Dashboard (or Super Admin home)
        if (relPath.startsWith('/sakadmin')) return mk('/sakadmin');
        return mk('/dashboard');
    }

    function findExplicitBackLinkUrl(currentNorm) {
        const body = document.querySelector('.content-body');
        if (!body) return null;
        const backIcons = body.querySelectorAll('a[href] .bi-arrow-left');
        for (let i = 0; i < backIcons.length; i++) {
            const link = backIcons[i].closest('a[href]');
            if (!link || link.closest('.modal')) continue;
            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) continue;
            const norm = normalizeInternalUrl(href);
            if (norm && norm !== currentNorm && !isAuthRoute(norm)) {
                return norm;
            }
        }
        return null;
    }

    function resolveInternalBackTarget() {
        const currentNorm = normalizeInternalUrl(window.location.href);
        const relPath = stripBasePrefix(window.location.pathname);

        // Already at root Dashboard or Super Admin home -> do not leave the app
        if (relPath === '/' || relPath === '/dashboard' || relPath === '/sakadmin') {
            return null;
        }

        // 1. Check our internal same-origin navigation history stack
        const stack = readHistoryStack();
        for (let i = stack.length - 1; i >= 0; i--) {
            if (stack[i] && stack[i] !== currentNorm && !isAuthRoute(stack[i])) {
                return { url: stack[i], fromStackIndex: i };
            }
        }

        // 2. Check same-origin document.referrer (strictly blocks external websites)
        if (document.referrer) {
            const refNorm = normalizeInternalUrl(document.referrer);
            if (refNorm && refNorm !== currentNorm && !isAuthRoute(refNorm)) {
                return { url: refNorm, fromStackIndex: -1 };
            }
        }

        // 3. Check explicit "Back to ..." button on the current page
        const backBtnUrl = findExplicitBackLinkUrl(currentNorm);
        if (backBtnUrl) {
            return { url: backBtnUrl, fromStackIndex: -1 };
        }

        // 4. Module parent / dashboard fallback
        const fallback = getModuleParentFallback(relPath);
        if (fallback && fallback !== currentNorm) {
            return { url: fallback, fromStackIndex: -1 };
        }

        return null;
    }

    function performSafeBackNavigation(targetInfo) {
        if (!targetInfo || !targetInfo.url) return;
        clearAllUnsavedFlags();

        if (typeof targetInfo.fromStackIndex === 'number' && targetInfo.fromStackIndex >= 0) {
            const stack = readHistoryStack();
            writeHistoryStack(stack.slice(0, targetInfo.fromStackIndex + 1));
        }

        const targetUrl = targetInfo.url;
        if (typeof window.myslipNavigateSeamless === 'function' && !targetUrl.includes('/sakadmin')) {
            window.myslipNavigateSeamless(targetUrl);
        } else {
            window.location.assign(targetUrl);
        }
    }

    // ==================== UNSAVED CHANGES CONFIRMATION MODAL ====================
    function getOrCreateUnsavedModal() {
        let modalEl = document.getElementById('myslipUnsavedConfirmModal');
        if (modalEl) return modalEl;

        modalEl = document.createElement('div');
        modalEl.className = 'modal fade';
        modalEl.id = 'myslipUnsavedConfirmModal';
        modalEl.tabIndex = -1;
        modalEl.setAttribute('aria-labelledby', 'myslipUnsavedConfirmTitle');
        modalEl.setAttribute('aria-hidden', 'true');
        modalEl.setAttribute('data-bs-backdrop', 'static');
        modalEl.setAttribute('data-bs-keyboard', 'false');
        modalEl.innerHTML = `
            <div class="modal-dialog modal-dialog-centered modal-sm" style="max-width: 420px;">
                <div class="modal-content shadow-lg border-0">
                    <div class="modal-header bg-warning-subtle text-warning-emphasis py-2 px-3">
                        <h6 class="modal-title fw-bold mb-0" id="myslipUnsavedConfirmTitle">
                            <i class="bi bi-exclamation-triangle-fill me-2"></i> Unsaved Changes
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-3 small text-dark">
                        You have unsaved changes on this form. Do you want to stay on this page or discard your changes and go back?
                    </div>
                    <div class="modal-footer bg-light py-2 px-3 d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-sm btn-primary fw-semibold px-3" id="btnMyslipStayOnPage" data-bs-dismiss="modal">
                            Stay on Page
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger fw-semibold px-3" id="btnMyslipDiscardChanges">
                            Discard Changes
                        </button>
                    </div>
                </div>
            </div>
        `;
        document.body.appendChild(modalEl);

        modalEl.addEventListener('shown.bs.modal', function() {
            document.getElementById('btnMyslipStayOnPage')?.focus();
        });

        modalEl.querySelector('#btnMyslipDiscardChanges')?.addEventListener('click', function() {
            const target = pendingDiscardTarget;
            pendingDiscardTarget = null;
            closeModalSafely(modalEl);
            if (target) {
                performSafeBackNavigation(target);
            }
        });

        return modalEl;
    }

    function showUnsavedConfirm(targetInfo) {
        pendingDiscardTarget = targetInfo;
        const modalEl = getOrCreateUnsavedModal();
        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            // Graceful fallback if Bootstrap JS is unavailable
            if (window.confirm('You have unsaved changes on this form. Discard changes and go back?')) {
                pendingDiscardTarget = null;
                performSafeBackNavigation(targetInfo);
            } else {
                pendingDiscardTarget = null;
            }
        }
    }

    // ==================== SINGLE CAPTURE-PHASE GLOBAL ESCAPE HANDLER ====================
    function handleGlobalEscape(e) {
        if (e.key !== 'Escape') return;
        if (e.ctrlKey || e.altKey || e.metaKey) return;

        // Priority 1A: If our own Unsaved Changes confirmation dialog is open, Esc = Stay on Page
        const unsavedModal = document.getElementById('myslipUnsavedConfirmModal');
        if (unsavedModal && unsavedModal.classList.contains('show')) {
            e.preventDefault();
            e.stopImmediatePropagation();
            pendingDiscardTarget = null;
            closeModalSafely(unsavedModal);
            return;
        }

        // Priority 1B: Active Bootstrap modal(s) — handle nested dropdown inside modal first, else close ONLY topmost modal
        const topModal = getTopmostModal();
        if (topModal) {
            e.preventDefault();
            e.stopImmediatePropagation();
            if (closeOpenFlatpickr(topModal) || closeOpenDropdowns(topModal)) {
                return;
            }
            closeModalSafely(topModal);
            return;
        }

        // Priority 1C: Active Tenant Popup overlay, Bootstrap Offcanvas, or Mobile Sidebar
        if (typeof window.myslipCloseTenantPopup === 'function' && window.myslipCloseTenantPopup()) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }

        const openOffcanvas = Array.from(document.querySelectorAll('.offcanvas.show'));
        if (openOffcanvas.length) {
            e.preventDefault();
            e.stopImmediatePropagation();
            const topOc = openOffcanvas[openOffcanvas.length - 1];
            if (window.bootstrap && window.bootstrap.Offcanvas) {
                (window.bootstrap.Offcanvas.getInstance(topOc) || window.bootstrap.Offcanvas.getOrCreateInstance(topOc)).hide();
            } else {
                topOc.classList.remove('show');
            }
            return;
        }

        const mobileSidebar = document.querySelector('.app-sidebar.show');
        if (mobileSidebar) {
            e.preventDefault();
            e.stopImmediatePropagation();
            mobileSidebar.classList.remove('show');
            document.getElementById('sidebarBackdrop')?.classList.remove('show');
            document.body.classList.remove('sidebar-open');
            return;
        }

        // Priority 2: Active Flatpickr calendar, Autocomplete dropdown, or Bootstrap dropdown
        if (closeOpenFlatpickr(null) || closeOpenDropdowns(null)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }

        // Priority 3: Safe Internal Back Navigation (never erase input values, never leave domain)
        e.preventDefault();
        const backTarget = resolveInternalBackTarget();
        if (!backTarget) {
            return;
        }

        if (hasUnsavedFormChanges()) {
            showUnsavedConfirm(backTarget);
        } else {
            performSafeBackNavigation(backTarget);
        }
    }

    document.addEventListener('keydown', handleGlobalEscape, true);

    // Expose public inspection/testing helpers
    window.myslipEscapeNav = {
        resolveInternalBackTarget,
        hasUnsavedFormChanges,
        clearAllUnsavedFlags,
        recordInternalPage
    };
}
window.initGlobalEscapeNavigation = initGlobalEscapeNavigation;
