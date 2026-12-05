/**
 * assets/js/main.js
 * ──────────────────────────────────────────────────────────────────
 * BSCS Academic Advising System v9.0 — Global Frontend JavaScript
 *
 * PURPOSE:
 *   All shared client-side logic for the authenticated application.
 *   This file is loaded on every page inside the main layout.
 *
 * SECTIONS:
 *   1. Mobile menu toggle
 *   2. Grade input validation  ← CRITICAL FIX in v9.0 (see below)
 *   3. Flash message auto-dismiss
 *   4. Delete confirmation
 *   5. Student table live search
 *   6. Grade table keyboard navigation
 *   7. Real-time clock
 *   8. Reports page filtering
 *
 * ── CHANGES IN v9.0 ───────────────────────────────────────────────
 *
 *  CRITICAL FIX — Grade Validation:
 *    The previous validator accepted grades from 1.0 to 5.0 (GPE scale).
 *    But the system now uses RAW grades from 1 to 100 (Philippine 100-point scale).
 *    The old validator was incorrectly rejecting valid inputs like "85" or "91"
 *    because it thought they were out of the 1.0–5.0 range.
 *
 *    FIXED: Validator now accepts integers 1–100.
 *    - 75–100 = PASSING (green row highlight)
 *    - 1–74   = FAILING (red row highlight)
 *    - "INC" or "DRP" = valid special codes (neutral row)
 *    - blank / "-"    = skip (no highlight)
 *
 * SECURITY:
 *   - No eval() calls
 *   - No innerHTML with unsanitized user data
 *   - All DOM text set via textContent or createTextNode()
 */

'use strict';

// Run all initializers when the page is fully loaded
document.addEventListener('DOMContentLoaded', function () {
    initMobileMenu();
    initGradeInputs();
    initFlashAutoDismiss();
    initDeleteForms();
    initStudentSearch();
    initGradeKeyboardNav();
    initRealtimeClock();
    initReportsFilter();
});


// ══════════════════════════════════════════════════════════════════════
// 1. MOBILE MENU TOGGLE
// ══════════════════════════════════════════════════════════════════════

/**
 * initMobileMenu()
 *
 * Handles the hamburger button that shows/hides the sidebar on mobile.
 * Supports: click toggle, Escape key, overlay click to close.
 */
function initMobileMenu() {
    const toggle  = document.getElementById('mobileMenuToggle');
    const menu    = document.getElementById('mobileMenu');

    if (!toggle || !menu) return;  // Not present on this page — skip

    function openMenu() {
        menu.classList.add('open');
        menu.setAttribute('aria-hidden', 'false');
        toggle.setAttribute('aria-expanded', 'true');
        const icon = toggle.querySelector('i');
        if (icon) icon.className = 'bi bi-x-lg';
    }

    function closeMenu() {
        menu.classList.remove('open');
        menu.setAttribute('aria-hidden', 'true');
        toggle.setAttribute('aria-expanded', 'false');
        const icon = toggle.querySelector('i');
        if (icon) icon.className = 'bi bi-list';
    }

    // Toggle on hamburger click
    toggle.addEventListener('click', function (e) {
        e.stopPropagation();
        menu.classList.contains('open') ? closeMenu() : openMenu();
    });

    // Close when clicking anywhere outside the navigation
    document.addEventListener('click', function (e) {
        const topnav = document.querySelector('.topnav');
        if (topnav && !topnav.contains(e.target)) closeMenu();
    });

    // Close on Escape key (accessibility)
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && menu.classList.contains('open')) {
            closeMenu();
            toggle.focus();
        }
    });

    // Close when a mobile nav link is clicked (after navigation)
    menu.querySelectorAll('.mobile-nav-link').forEach(function (link) {
        link.addEventListener('click', closeMenu);
    });
} // end of initMobileMenu()


// ══════════════════════════════════════════════════════════════════════
// 2. GRADE INPUT VALIDATION
// ══════════════════════════════════════════════════════════════════════

/**
 * initGradeInputs()
 *
 * Attaches real-time validation to all .grade-input fields.
 * Gives immediate visual feedback (green/red) as the teacher types.
 *
 * This mirrors the server-side Grade::validate() logic in PHP
 * so the user sees errors BEFORE clicking Save.
 */
function initGradeInputs() {
    const inputs = document.querySelectorAll('.grade-input');
    if (!inputs.length) return;

    inputs.forEach(function (input) {
        // Validate when leaving the field
        input.addEventListener('blur', function () {
            validateGradeInput(input);
        });

        // Clear validation state while the user is still typing
        input.addEventListener('input', function () {
            input.classList.remove('is-invalid', 'is-valid');
            resetRowColor(input);
        });

        // Auto-uppercase INC and DRP
        input.addEventListener('change', function () {
            const v = input.value.trim().toUpperCase();
            if (v === 'INC' || v === 'DRP') {
                input.value = v;
            }
        });
    });
} // end of initGradeInputs()

/**
 * validateGradeInput()
 *
 * Validates a single grade field on the grade entry worksheet.
 *
 * ── VALID INPUTS (Silay Institute 100-point system) ─────────────────
 *  - Blank or "-"     → Skip (no highlight)
 *  - "INC"            → Incomplete (valid, no highlight)
 *  - "DRP"            → Dropped (valid, no highlight)
 *  - 75–100           → PASSING (green row highlight)   ← FIX v9: now checks raw grade
 *  - 1–74             → FAILING (red row highlight)
 *  - anything else    → INVALID (red error state)
 *
 * FIX v9.0: Previous version validated against GPE scale (1.0–5.0).
 * Now correctly validates against raw grade scale (1–100).
 *
 * @param {HTMLInputElement} input  The grade field to validate
 */
function validateGradeInput(input) {
    const raw = input.value.trim().toUpperCase();

    // Blank or dash = not entered yet — clear all validation state
    if (raw === '' || raw === '-' || raw === '\u2014' || raw === '\u2013') {
        input.classList.remove('is-valid', 'is-invalid');
        resetRowColor(input);
        return;
    }

    // Text codes INC (Incomplete) and DRP (Dropped) are always valid
    if (raw === 'INC' || raw === 'DRP') {
        setValid(input);
        resetRowColor(input);  // No pass/fail color for these codes
        return;
    }

    // Grades are whole numbers on the official 100-point scale.
    const val = /^\d+$/.test(raw) ? parseInt(raw, 10) : NaN;
    if (!isNaN(val) && val >= 1 && val <= 100) {
        setValid(input);

        // Raw grade 75 or above = PASSING (green row)
        // Raw grade below 75   = FAILING (red row)
        const isFailingGrade = val < 75;
        updateRowColor(input, isFailingGrade);
    } else {
        // Not a valid grade — show error state
        setInvalid(input);
        resetRowColor(input);
    }
} // end of validateGradeInput()

/** Mark a field as valid (Bootstrap green styling) */
function setValid(input)   {
    input.classList.add('is-valid');
    input.classList.remove('is-invalid');
} // end of setValid()

/** Mark a field as invalid (Bootstrap red styling) */
function setInvalid(input) {
    input.classList.add('is-invalid');
    input.classList.remove('is-valid');
} // end of setInvalid()

/**
 * updateRowColor()
 *
 * Colors the table row containing this input.
 *
 * @param {HTMLInputElement} input   The grade field
 * @param {boolean}          failed  true = failing grade (red), false = passing (green)
 */
function updateRowColor(input, failed) {
    const row = input.closest('tr');
    if (!row) return;
    row.classList.remove('table-danger-subtle', 'table-success-subtle');
    row.classList.add(failed ? 'table-danger-subtle' : 'table-success-subtle');
} // end of updateRowColor()

/** Remove any pass/fail color from the row */
function resetRowColor(input) {
    const row = input.closest('tr');
    if (row) {
        row.classList.remove('table-danger-subtle', 'table-success-subtle');
    }
} // end of resetRowColor()


// ══════════════════════════════════════════════════════════════════════
// 3. FLASH MESSAGE AUTO-DISMISS
// ══════════════════════════════════════════════════════════════════════

/**
 * initFlashAutoDismiss()
 *
 * Automatically hides success and info alert messages after 5 seconds.
 * Danger/warning alerts stay visible because they need attention.
 */
function initFlashAutoDismiss() {
    document.querySelectorAll('.alert-success, .alert-info').forEach(function (alert) {
        const timer = setTimeout(function () {
            if (!document.body.contains(alert)) return;

            if (window.bootstrap && window.bootstrap.Alert) {
                try {
                    window.bootstrap.Alert.getOrCreateInstance(alert).close();
                } catch (e) {
                    alert.remove();
                }
            } else {
                // Fallback fade-out if Bootstrap JS is not available
                alert.style.transition = 'opacity 0.4s ease';
                alert.style.opacity    = '0';
                setTimeout(function () {
                    if (document.body.contains(alert)) alert.remove();
                }, 450);
            }
        }, 5000);  // 5 seconds

        // If user manually closes the alert, cancel the auto-dismiss timer
        alert.addEventListener('closed.bs.alert', function () {
            clearTimeout(timer);
        });
    });
} // end of initFlashAutoDismiss()


// ══════════════════════════════════════════════════════════════════════
// 4. DELETE CONFIRMATION
// ══════════════════════════════════════════════════════════════════════

/**
 * initDeleteForms()
 *
 * Intercepts delete form submissions and shows a confirmation dialog.
 * Prevents accidental deletions by requiring an explicit confirmation.
 *
 * To use: add class="delete-form" and data-name="Student Name" to your <form>
 */
function initDeleteForms() {
    document.querySelectorAll('form.delete-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            const name      = form.dataset.name || 'this record';
            const confirmed = window.confirm(
                'Delete "' + name + '"?\n\n'
                + 'All associated grades will also be permanently removed.\n'
                + 'This action cannot be undone.'
            );

            if (!confirmed) {
                e.preventDefault();  // Cancel the form submission
            }
        });
    });
} // end of initDeleteForms()


// ══════════════════════════════════════════════════════════════════════
// 5. STUDENT TABLE LIVE SEARCH
// ══════════════════════════════════════════════════════════════════════

/**
 * initStudentSearch()
 *
 * Filters the student table in real-time as the user types.
 * Matches against the student's name or student number.
 *
 * Works on:
 *  - students.php  (uses #studentSearch input)
 *  - manage_section.php  (uses #sectionSearch input)
 */
function initStudentSearch() {
    // Try to find the search input on whichever page we're on
    const searchInput = document.getElementById('studentSearch')
                     || document.getElementById('sectionSearch');
    const table       = document.getElementById('studentTable');
    const noResults   = document.getElementById('noSearchResults');

    if (!searchInput || !table) return;

    searchInput.addEventListener('input', function () {
        const query  = searchInput.value.toLowerCase().trim();
        const rows   = table.querySelectorAll('tbody tr[data-name], tbody tr.student-row');
        let visible  = 0;

        rows.forEach(function (row) {
            const name  = (row.dataset.name || '').toLowerCase();
            const no    = (row.dataset.no   || '').toLowerCase();

            // Show the row if it matches the query (or if query is empty)
            const match = !query || name.includes(query) || no.includes(query);
            row.style.display = match ? '' : 'none';

            if (match) visible++;
        });

        // Show "no results" message if nothing matches
        if (noResults) {
            noResults.style.display = (visible === 0 && query) ? '' : 'none';
        }

        // Update the count badge
        const countBadge = document.getElementById('studentCount');
        if (countBadge) {
            if (query) {
                countBadge.textContent = visible;
            } else {
                // Restore original count when search is cleared
                countBadge.textContent = countBadge.dataset.total || countBadge.textContent;
            }
        }
    });

    // Pressing Escape clears the search
    searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
            searchInput.blur();
        }
    });
} // end of initStudentSearch()


// ══════════════════════════════════════════════════════════════════════
// 6. GRADE TABLE KEYBOARD NAVIGATION
// ══════════════════════════════════════════════════════════════════════

/**
 * initGradeKeyboardNav()
 *
 * Pressing Enter in a grade input moves focus to the next grade field.
 * Pressing Enter on the last field focuses the Save button.
 *
 * This speeds up data entry when entering many grades at once.
 */
function initGradeKeyboardNav() {
    const form = document.getElementById('gradeForm');
    if (!form) return;

    // Get all visible, enabled grade inputs
    const inputs = Array.from(form.querySelectorAll('.grade-input')).filter(
        function (i) { return !i.disabled && i.offsetParent !== null; }
    );

    if (!inputs.length) return;

    inputs.forEach(function (input, index) {
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();

                const next = inputs[index + 1];
                if (next) {
                    next.focus();
                    next.select();   // Select text so typing replaces it immediately
                } else {
                    // Last field — focus the Save button
                    const saveBtn = document.getElementById('saveGradesBtn');
                    if (saveBtn) saveBtn.focus();
                }
            }
        });
    });
} // end of initGradeKeyboardNav()


// ══════════════════════════════════════════════════════════════════════
// 7. REAL-TIME CLOCK
// ══════════════════════════════════════════════════════════════════════

/**
 * initRealtimeClock()
 *
 * Updates the #realtime-clock element every second with the current time.
 * Automatically stops the interval if the element is removed from the DOM.
 */
function initRealtimeClock() {
    const clockEl = document.getElementById('realtime-clock');
    if (!clockEl) return;

    const options = {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true   // 12-hour format (02:30:00 PM)
    };

    function tick() {
        if (!document.body.contains(clockEl)) {
            clearInterval(clockInterval);
            return;
        }
        clockEl.textContent = new Date().toLocaleTimeString('en-US', options);
    }

    tick();  // Show immediately — don't wait 1 second for first render
    const clockInterval = setInterval(tick, 1000);
} // end of initRealtimeClock()


// ══════════════════════════════════════════════════════════════════════
// 8. REPORTS PAGE FILTERING
// ══════════════════════════════════════════════════════════════════════

/**
 * initReportsFilter()
 *
 * Initializes the text search and risk-level filter buttons on the Reports page.
 * Only activates if the #reportSearch input exists on the page.
 *
 * Features:
 *  - Type in the search box to filter by name, student number, or risk level
 *  - Click a risk stat card to filter by risk level (HIGH/MEDIUM/LOW)
 *  - Click the same card again to clear the filter
 *  - Press Escape to clear the search
 */
function initReportsFilter() {
    const searchInput = document.getElementById('reportSearch');
    if (!searchInput) return;  // Not on the reports page — skip
    const yearFilter = document.getElementById('reportYearFilter');
    const sectionFilter = document.getElementById('reportSectionFilter');
    const riskFilter = document.getElementById('reportRiskFilter');

    // Text search listener
    searchInput.addEventListener('input', function () {
        applyReportFilters();
    });

    // Escape to clear search
    searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            searchInput.value = '';
            applyReportFilters();
        }
    });

    [yearFilter, sectionFilter, riskFilter].forEach(function (filter) {
        if (filter) {
            filter.addEventListener('change', function () {
                if (filter === riskFilter) {
                    document.body.dataset.activeRiskFilter = riskFilter.value;
                    updateActiveRiskButtons();
                }
                applyReportFilters();
            });
        }
    });

    // Risk-level filter buttons (stat cards with data-risk-filter attribute)
    document.querySelectorAll('[data-risk-filter]').forEach(function (el) {
        el.addEventListener('click', function () {
            const riskLevel = el.dataset.riskFilter;
            const current   = document.body.dataset.activeRiskFilter || '';

            // Toggle: clicking the same filter again clears it
            document.body.dataset.activeRiskFilter = (current === riskLevel) ? '' : riskLevel;
            if (riskFilter) riskFilter.value = document.body.dataset.activeRiskFilter;
            updateActiveRiskButtons();

            applyReportFilters();
        });
    });
} // end of initReportsFilter()

/**
 * applyReportFilters()
 *
 * Applies both the text search AND the risk-level filter at the same time.
 * A student card is visible only if it matches BOTH filters.
 */
function applyReportFilters() {
    const searchInput = document.getElementById('reportSearch');
    const query       = searchInput ? searchInput.value.toLowerCase().trim() : '';
    const activeRisk  = (document.body.dataset.activeRiskFilter || '').toUpperCase();
    const yearFilter = document.getElementById('reportYearFilter');
    const sectionFilter = document.getElementById('reportSectionFilter');
    const activeYear = yearFilter ? yearFilter.value : '';
    const activeSection = sectionFilter ? sectionFilter.value.toLowerCase() : '';
    const items       = document.querySelectorAll('.report-item');
    const noResults = document.getElementById('reportNoResults');
    let visibleCount = 0;

    items.forEach(function (item) {
        const name  = (item.dataset.name || '').toLowerCase();
        const id    = (item.dataset.id   || '').toLowerCase();
        const risk  = (item.dataset.risk  || '').toUpperCase();
        const year = item.dataset.year || '';
        const section = (item.dataset.section || '').toLowerCase();

        const textMatch = !query || name.includes(query) || id.includes(query);
        const riskMatch = !activeRisk || risk === activeRisk;
        const yearMatch = !activeYear || year === activeYear;
        const sectionMatch = !activeSection || section === activeSection;
        const matches = textMatch && riskMatch && yearMatch && sectionMatch;

        item.style.display = matches ? '' : 'none';
        if (matches) visibleCount++;
    });

    if (noResults) noResults.classList.toggle('d-none', visibleCount > 0);
} // end of applyReportFilters()

function updateActiveRiskButtons() {
    const activeRisk = document.body.dataset.activeRiskFilter || '';
    document.querySelectorAll('[data-risk-filter]').forEach(function (button) {
        button.classList.toggle('report-filter-active', button.dataset.riskFilter === activeRisk);
    });
} // end of updateActiveRiskButtons()

/**
 * filterByRisk()
 *
 * Legacy public function kept for backward compatibility.
 * Used if any button still has onclick="filterByRisk('HIGH')".
 * Delegates to the new applyReportFilters() system.
 *
 * @param {string} riskLevel  'HIGH', 'MEDIUM', or 'LOW'
 */
function filterByRisk(riskLevel) {
    document.body.dataset.activeRiskFilter = riskLevel;
    const searchInput = document.getElementById('reportSearch');
    if (searchInput) searchInput.value = '';
    applyReportFilters();
} // end of filterByRisk()

/**
 * filterReports()
 *
 * Legacy public function for backward compatibility.
 * Used if any input still has onkeyup="filterReports()".
 */
function filterReports() {
    applyReportFilters();
} // end of filterReports()
