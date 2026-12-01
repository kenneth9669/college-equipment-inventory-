/**
 * College Equipment Inventory Management System
 * Shared Frontend JavaScript Helpers
 *
 * File: assets/js/app.js
 * Loaded at the bottom of includes/footer.php after Bootstrap 5.3.3 JS Bundle.
 */

'use strict';

document.addEventListener('DOMContentLoaded', () => {
    initDeleteConfirmations();
    initFormValidation();
    initEquipmentFilter();
    initAutoDismissAlerts();
    initQrCodeHelpers();
});

/**
 * 1. Reusable Button Loading Indicator
 * Adds a Bootstrap spinner and prevents accidental double-clicks.
 *
 * @param {HTMLButtonElement|null} button
 * @param {string} loadingText
 */
function setButtonLoading(button, loadingText = 'Please wait...') {
    if (!button) {
        return;
    }

    if (!button.dataset.originalHtml) {
        button.dataset.originalHtml = button.innerHTML;
    }

    button.innerHTML =
        `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>` +
        `${loadingText}`;

    // Disable on the next event loop tick so any submit button name/value still sends in POST
    window.setTimeout(() => {
        button.disabled = true;
    }, 0);
}

/**
 * 2. Delete Confirmation Dialog
 * Intercepts forms or links with a [data-confirm] attribute to prevent accidental deletes.
 */
function initDeleteConfirmations() {
    const confirmForms = document.querySelectorAll('form[data-confirm]');
    confirmForms.forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-confirm') || 'Are you sure you want to delete this record?';
            if (!window.confirm(message)) {
                event.preventDefault();
                event.stopPropagation();
            }
        });
    });

    const confirmLinks = document.querySelectorAll('a[data-confirm], button[data-confirm]');
    confirmLinks.forEach((element) => {
        // Skip buttons inside a form that already handles data-confirm
        if (element.closest('form[data-confirm]')) {
            return;
        }

        element.addEventListener('click', (event) => {
            const message = element.getAttribute('data-confirm') || 'Are you sure you want to continue?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
}

/**
 * 3. Bootstrap 5 Client-Side Form Validation & Double-Submit Guard
 * Provides instant field feedback while PHP still performs full server-side validation.
 */
function initFormValidation() {
    const forms = document.querySelectorAll('form.needs-validation');

    forms.forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
                form.classList.add('was-validated');
                return;
            }

            form.classList.add('was-validated');
            form.dataset.submitting = 'true';

            const submitButton = form.querySelector('button[type="submit"]');
            if (submitButton) {
                const customLoading = submitButton.getAttribute('data-loading-text') || 'Saving...';
                setButtonLoading(submitButton, customLoading);
            }
        });
    });
}

/**
 * 4. Instant Equipment Table Search & Filter (Progressive Enhancement)
 * Synchronizes server-side GET filters with client-side row filtering and
 * keeps the displayed equipment record count accurate after every change.
 */
function initEquipmentFilter() {
    const filterForm = document.getElementById('equipmentFilterForm');
    const searchInput = document.getElementById('equipmentSearch');
    const categorySelect = document.getElementById('categoryFilter');
    const conditionSelect = document.getElementById('conditionFilter');
    const tableBody = document.getElementById('equipmentTableBody');
    const recordCountBadge = document.getElementById('equipmentRecordCount');

    if (!searchInput && !categorySelect && !conditionSelect) {
        return;
    }

    const serverCategory = filterForm
        ? (filterForm.getAttribute('data-server-category') || '').trim()
        : '';
    const serverCondition = filterForm
        ? (filterForm.getAttribute('data-server-condition') || '').trim().toLowerCase()
        : '';

    const needsServerReloadForCategory = () => {
        if (!categorySelect || serverCategory === '') {
            return false;
        }
        return categorySelect.value.trim() !== serverCategory;
    };

    const needsServerReloadForCondition = () => {
        if (!conditionSelect || serverCondition === '') {
            return false;
        }
        return conditionSelect.value.trim().toLowerCase() !== serverCondition;
    };

    const applyFilters = () => {
        if (!tableBody) {
            return;
        }

        const keyword = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const selectedCategory = categorySelect ? categorySelect.value.trim() : '';
        const selectedCondition = conditionSelect ? conditionSelect.value.trim().toLowerCase() : '';
        const emptyFilterRow = document.getElementById('emptyFilterRow');

        const rows = tableBody.querySelectorAll('tr[data-search]');
        let visibleCount = 0;

        rows.forEach((row) => {
            const rowSearch = (row.getAttribute('data-search') || '').toLowerCase();
            const rowCategory = (row.getAttribute('data-category') || '').trim();
            const rowCondition = (row.getAttribute('data-condition') || '').toLowerCase();

            const matchesKeyword = keyword === '' || rowSearch.includes(keyword);
            const matchesCategory = selectedCategory === '' || rowCategory === selectedCategory;
            const matchesCondition = selectedCondition === '' || rowCondition === selectedCondition;

            if (matchesKeyword && matchesCategory && matchesCondition) {
                row.classList.remove('d-none');
                visibleCount += 1;
            } else {
                row.classList.add('d-none');
            }
        });

        if (emptyFilterRow) {
            emptyFilterRow.classList.toggle('d-none', visibleCount > 0);
        }

        if (recordCountBadge) {
            recordCountBadge.textContent = `${visibleCount} record${visibleCount === 1 ? '' : 's'}`;
        }
    };

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    if (categorySelect) {
        categorySelect.addEventListener('change', () => {
            if (needsServerReloadForCategory() && filterForm) {
                filterForm.submit();
                return;
            }
            applyFilters();
        });
    }

    if (conditionSelect) {
        conditionSelect.addEventListener('change', () => {
            if (needsServerReloadForCondition() && filterForm) {
                filterForm.submit();
                return;
            }
            applyFilters();
        });
    }

    if (tableBody) {
        applyFilters();
        window.addEventListener('pageshow', applyFilters);
    }
}

/**
 * 5. Auto-Dismiss Success Alerts
 * Automatically closes dismissible success banners after 4.5 seconds.
 * Error alerts stay open until dismissed manually by the administrator.
 */
function initAutoDismissAlerts() {
    if (typeof bootstrap === 'undefined' || !bootstrap.Alert) {
        return;
    }

    const successAlerts = document.querySelectorAll('.alert-success.alert-dismissible');
    successAlerts.forEach((alertEl) => {
        window.setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alertEl);
            bsAlert.close();
        }, 4500);
    });
}

/**
 * 6. QR Code Display & Print Helpers
 * Handles printing the QR label and showing real loading/error states for QRServer images.
 */
function initQrCodeHelpers() {
    const printButtons = document.querySelectorAll('[data-print-qr], #printQrBtn');
    printButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            window.print();
        });
    });

    const qrImage = document.getElementById('qrImage');
    const qrLoading = document.getElementById('qrLoading');
    const qrError = document.getElementById('qrError');

    if (!qrImage) {
        return;
    }

    const showQrLoaded = () => {
        if (qrLoading) {
            qrLoading.classList.add('d-none');
        }
        qrImage.classList.remove('d-none');
    };

    const showQrError = () => {
        if (qrLoading) {
            qrLoading.classList.add('d-none');
        }
        qrImage.classList.add('d-none');
        if (qrError) {
            qrError.classList.remove('d-none');
        }
    };

    if (qrImage.complete) {
        if (qrImage.naturalWidth > 0) {
            showQrLoaded();
        } else {
            showQrError();
        }
        return;
    }

    qrImage.addEventListener('load', showQrLoaded);
    qrImage.addEventListener('error', showQrError);
}
