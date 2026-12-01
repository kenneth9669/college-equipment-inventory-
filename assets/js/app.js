/**
 * College Equipment Inventory Management System
 * Shared Frontend JavaScript Helpers (Tabler UI 1.0.0-beta20)
 *
 * File: assets/js/app.js
 * Loaded at the bottom of includes/footer.php after Tabler Core JS.
 */

'use strict';

document.addEventListener('DOMContentLoaded', () => {
    initTablerDeleteModals();
    initDeleteConfirmations();
    initPasswordConfirmation();
    initFormValidation();
    initEquipmentFilter();
    initAutoDismissAlerts();
    initQrCodeHelpers();
});

/**
 * 1. Reusable Button Loading Indicator
 * Adds a spinner and prevents accidental double-clicks.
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
        `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>` +
        `${loadingText}`;

    // Disable on the next event loop tick so any submit button name/value still sends in POST
    window.setTimeout(() => {
        button.disabled = true;
    }, 0);
}

/**
 * 2. Tabler Danger Confirmation Modals (Equipment & Category Deletion)
 * Progressively enhances delete triggers with Tabler's modal-sm danger dialog
 * while keeping standard server-side CSRF-protected POST endpoints intact.
 */
function initTablerDeleteModals() {
    if (typeof bootstrap === 'undefined' || !bootstrap.Modal) {
        return;
    }

    // A. Equipment Delete Modal (#deleteEquipmentModal)
    const equipmentModalEl = document.getElementById('deleteEquipmentModal');
    if (equipmentModalEl) {
        const eqModal = bootstrap.Modal.getOrCreateInstance(equipmentModalEl);
        const eqNameEl = document.getElementById('modalDeleteEquipmentName');
        const eqTagEl = document.getElementById('modalDeleteEquipmentTag');
        const eqIdInput = document.getElementById('modalDeleteEquipmentId');
        const eqForm = document.getElementById('modalDeleteEquipmentForm');

        document.querySelectorAll('[data-delete-equipment]').forEach((trigger) => {
            trigger.addEventListener('click', (event) => {
                const eqId = trigger.getAttribute('data-equipment-id') || '';
                const eqTag = trigger.getAttribute('data-equipment-tag') || '';
                const eqName = trigger.getAttribute('data-equipment-name') || 'this equipment record';

                if (!eqId || !eqIdInput || !eqForm) {
                    return;
                }

                event.preventDefault();
                if (eqNameEl) {
                    eqNameEl.textContent = eqName;
                }
                if (eqTagEl) {
                    eqTagEl.textContent = eqTag;
                }
                eqIdInput.value = eqId;
                eqForm.setAttribute('action', `delete_equipment.php?id=${encodeURIComponent(eqId)}`);
                eqModal.show();
            });
        });
    }

    // B. Category Delete Modal (#deleteCategoryModal)
    const categoryModalEl = document.getElementById('deleteCategoryModal');
    if (categoryModalEl) {
        const catModal = bootstrap.Modal.getOrCreateInstance(categoryModalEl);
        const catMsgEl = document.getElementById('modalDeleteCategoryMessage');
        const catIdInput = document.getElementById('modalDeleteCategoryId');

        document.querySelectorAll('form[data-delete-category]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                const catId = form.getAttribute('data-category-id') || '';
                const catName = form.getAttribute('data-category-name') || 'this category';
                const catCount = parseInt(form.getAttribute('data-category-count') || '0', 10);

                if (!catId || !catIdInput) {
                    return;
                }

                event.preventDefault();
                catIdInput.value = catId;

                if (catMsgEl) {
                    catMsgEl.textContent = '';
                    catMsgEl.appendChild(document.createTextNode('Are you sure you want to delete '));
                    const strong = document.createElement('strong');
                    strong.textContent = catName;
                    catMsgEl.appendChild(strong);
                    catMsgEl.appendChild(document.createTextNode('?'));

                    if (catCount > 0) {
                        const note = document.createElement('div');
                        note.className = 'text-danger small mt-2';
                        note.textContent = `Note: ${catCount} equipment record(s) are currently assigned to this category and must be reassigned before deletion will succeed.`;
                        catMsgEl.appendChild(note);
                    }
                }

                catModal.show();
            });
        });
    }
}

/**
 * 3. Fallback Delete Confirmation Dialog
 * Intercepts forms or links with a [data-confirm] attribute.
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
 * 4. Password Confirmation Match Validation (Administrator Profile)
 * Ensures #confirmPassword matches #newPassword before form submission.
 */
function initPasswordConfirmation() {
    const newPasswordInput = document.getElementById('newPassword');
    const confirmPasswordInput = document.getElementById('confirmPassword');
    const feedbackEl = document.getElementById('confirmPasswordFeedback');

    if (!newPasswordInput || !confirmPasswordInput) {
        return;
    }

    const syncPasswordValidity = () => {
        const newVal = newPasswordInput.value;
        const confirmVal = confirmPasswordInput.value;

        if (confirmVal === '') {
            confirmPasswordInput.setCustomValidity('');
            if (feedbackEl) {
                feedbackEl.textContent = 'Please confirm the new password.';
            }
            return;
        }

        if (newVal !== confirmVal) {
            confirmPasswordInput.setCustomValidity('New password and confirmation do not match.');
            if (feedbackEl) {
                feedbackEl.textContent = 'New password and confirmation do not match.';
            }
        } else {
            confirmPasswordInput.setCustomValidity('');
            if (feedbackEl) {
                feedbackEl.textContent = 'Please confirm the new password.';
            }
        }
    };

    newPasswordInput.addEventListener('input', syncPasswordValidity);
    confirmPasswordInput.addEventListener('input', syncPasswordValidity);

    const parentForm = confirmPasswordInput.closest('form');
    if (parentForm) {
        parentForm.addEventListener('submit', syncPasswordValidity, true);
    }
}

/**
 * 5. Client-Side Form Validation & Double-Submit Guard
 * Provides instant field feedback while PHP still performs full server-side validation.
 */
function initFormValidation() {
    const forms = document.querySelectorAll('form.needs-validation, #modalDeleteEquipmentForm, #modalDeleteCategoryForm');

    forms.forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.submitting === 'true') {
                event.preventDefault();
                return;
            }

            if (form.classList.contains('needs-validation') && !form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
                form.classList.add('was-validated');
                return;
            }

            if (form.classList.contains('needs-validation')) {
                form.classList.add('was-validated');
            }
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
 * 6. Instant Equipment Table Search & Filter (Progressive Enhancement)
 * Synchronizes server-side GET filters & pagination with client-side row filtering
 * and reloads from the server whenever a filter widens beyond the loaded dataset.
 */
function initEquipmentFilter() {
    const filterForm = document.getElementById('equipmentFilterForm');
    const searchInput = document.getElementById('equipmentSearch');
    const categorySelect = document.getElementById('categoryFilter');
    const conditionSelect = document.getElementById('conditionFilter');
    const tableBody = document.getElementById('equipmentTableBody');
    const recordCountBadge = document.getElementById('equipmentRecordCount');
    const paginationSummary = document.getElementById('equipmentPaginationSummary');

    if (!searchInput && !categorySelect && !conditionSelect) {
        return;
    }

    const serverSearch = filterForm
        ? (filterForm.getAttribute('data-server-search') || '').trim().toLowerCase()
        : '';
    const serverCategory = filterForm
        ? (filterForm.getAttribute('data-server-category') || '').trim()
        : '';
    const serverCondition = filterForm
        ? (filterForm.getAttribute('data-server-condition') || '').trim().toLowerCase()
        : '';
    const serverPaginated = filterForm
        ? filterForm.getAttribute('data-server-paginated') === 'true'
        : false;

    const hasAnyServerFilter =
        serverSearch !== '' || serverCategory !== '' || serverCondition !== '';

    let searchReloadTimer = null;

    const requiresServerReload = () => {
        if (!filterForm) {
            return false;
        }

        if (serverPaginated) {
            return true;
        }

        const keyword = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const selectedCategory = categorySelect ? categorySelect.value.trim() : '';
        const selectedCondition = conditionSelect ? conditionSelect.value.trim().toLowerCase() : '';

        if (serverCategory !== '' && selectedCategory !== serverCategory) {
            return true;
        }

        if (serverCondition !== '' && selectedCondition !== serverCondition) {
            return true;
        }

        if (serverSearch !== '' && (keyword === '' || !keyword.includes(serverSearch))) {
            return true;
        }

        if (!tableBody && hasAnyServerFilter) {
            return (
                keyword !== serverSearch ||
                selectedCategory !== serverCategory ||
                selectedCondition !== serverCondition
            );
        }

        return false;
    };

    const applyFilters = () => {
        if (!tableBody || serverPaginated) {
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

        if (paginationSummary) {
            const from = visibleCount > 0 ? 1 : 0;
            paginationSummary.textContent =
                `Showing ${from} to ${visibleCount} of ${visibleCount} entr${visibleCount === 1 ? 'y' : 'ies'}`;
        }
    };

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            if (searchReloadTimer !== null) {
                window.clearTimeout(searchReloadTimer);
                searchReloadTimer = null;
            }

            if (requiresServerReload() && filterForm) {
                searchReloadTimer = window.setTimeout(() => {
                    filterForm.submit();
                }, 350);
                return;
            }

            applyFilters();
        });
    }

    if (categorySelect) {
        categorySelect.addEventListener('change', () => {
            if (requiresServerReload() && filterForm) {
                filterForm.submit();
                return;
            }
            applyFilters();
        });
    }

    if (conditionSelect) {
        conditionSelect.addEventListener('change', () => {
            if (requiresServerReload() && filterForm) {
                filterForm.submit();
                return;
            }
            applyFilters();
        });
    }

    if (tableBody && !serverPaginated) {
        applyFilters();
        window.addEventListener('pageshow', applyFilters);
    }
}

/**
 * 7. Auto-Dismiss Success Alerts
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
 * 8. QR Code Display & Print Helpers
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
