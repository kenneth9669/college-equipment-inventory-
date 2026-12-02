/**
 * College Equipment Inventory Management System
 * Shared Frontend JavaScript Helpers (Tabler UI — Milestone 2)
 *
 * File: assets/js/app.js
 * Handles Tabler modals (archive, restore, category/department/location delete),
 * quantity & derived availability validation, password confirmation,
 * synchronized live table filtering, alerts, and QR label printing.
 */

'use strict';

document.addEventListener('DOMContentLoaded', () => {
    initTablerDeleteModals();
    initRejectBorrowingModal();
    initBorrowingFormValidation();
    initDeleteConfirmations();
    initQuantityAndAvailabilityValidation();
    initPasswordConfirmation();
    initPasswordVisibilityToggles();
    initFormValidation();
    initEquipmentFilter();
    initAutoDismissAlerts();
    initQrCodeHelpers();
});

/**
 * 1. Reusable Button Loading Indicator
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

    window.setTimeout(() => {
        button.disabled = true;
    }, 0);
}

/**
 * 2. Tabler Confirmation Modals (Archive, Restore, Category/Department/Location Delete)
 */
function initTablerDeleteModals() {
    if (typeof bootstrap === 'undefined' || !bootstrap.Modal) {
        return;
    }

    // A. Equipment Archive Modal (#deleteEquipmentModal)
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
                if (eqNameEl) eqNameEl.textContent = eqName;
                if (eqTagEl) eqTagEl.textContent = eqTag;
                eqIdInput.value = eqId;
                eqForm.setAttribute('action', `delete_equipment.php?id=${encodeURIComponent(eqId)}`);
                eqModal.show();
            });
        });
    }

    // B. Equipment Restore Modal (#restoreEquipmentModal)
    const restoreModalEl = document.getElementById('restoreEquipmentModal');
    if (restoreModalEl) {
        const resModal = bootstrap.Modal.getOrCreateInstance(restoreModalEl);
        const resNameEl = document.getElementById('modalRestoreEquipmentName');
        const resTagEl = document.getElementById('modalRestoreEquipmentTag');
        const resIdInput = document.getElementById('modalRestoreEquipmentId');

        document.querySelectorAll('form[data-restore-equipment]').forEach((form) => {
            form.addEventListener('submit', (event) => {
                const eqId = form.getAttribute('data-equipment-id') || '';
                const eqTag = form.getAttribute('data-equipment-tag') || '';
                const eqName = form.getAttribute('data-equipment-name') || 'this item';

                if (!eqId || !resIdInput) {
                    return;
                }

                event.preventDefault();
                if (resNameEl) resNameEl.textContent = eqName;
                if (resTagEl) resTagEl.textContent = eqTag;
                resIdInput.value = eqId;
                resModal.show();
            });
        });
    }

    // C. Category Delete Modal (#deleteCategoryModal)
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
                    populateEntityDeleteMessage(catMsgEl, catName, catCount);
                }

                catModal.show();
            });
        });
    }

    // D. Generic Entity Delete Modals (Departments & Locations)
    document.querySelectorAll('form[data-delete-entity]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const modalSelector = form.getAttribute('data-modal-target') || '';
            const entityId = form.getAttribute('data-entity-id') || '';
            const entityName = form.getAttribute('data-entity-name') || 'this record';
            const entityCount = parseInt(form.getAttribute('data-entity-count') || '0', 10);

            if (!modalSelector || !entityId) {
                return;
            }

            const modalEl = document.querySelector(modalSelector);
            if (!modalEl) {
                return;
            }

            const idInput = modalEl.querySelector('[data-modal-entity-id]');
            const msgEl = modalEl.querySelector('[data-modal-entity-message]');
            if (!idInput) {
                return;
            }

            event.preventDefault();
            idInput.value = entityId;
            if (msgEl) {
                populateEntityDeleteMessage(msgEl, entityName, entityCount);
            }

            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    });
}

function populateEntityDeleteMessage(containerEl, entityName, assignedCount) {
    containerEl.textContent = '';
    containerEl.appendChild(document.createTextNode('Are you sure you want to delete '));
    const strong = document.createElement('strong');
    strong.textContent = entityName;
    containerEl.appendChild(strong);
    containerEl.appendChild(document.createTextNode('?'));

    if (assignedCount > 0) {
        const note = document.createElement('div');
        note.className = 'text-danger small mt-2';
        note.textContent = `Note: ${assignedCount} equipment record(s) (active or archived) reference this entry and must be reassigned first.`;
        containerEl.appendChild(note);
    }
}

/**
 * 2b. Tabler Reject Borrowing Request Modal (#rejectBorrowingModal)
 */
function initRejectBorrowingModal() {
    if (typeof bootstrap === 'undefined' || !bootstrap.Modal) {
        return;
    }

    const modalEl = document.getElementById('rejectBorrowingModal');
    if (!modalEl) {
        return;
    }

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const idInput = document.getElementById('modalRejectBorrowingId');
    const refSpan = document.getElementById('modalRejectBorrowingRef');
    const remarksInput = document.getElementById('modalRejectRemarks');

    document.querySelectorAll('[data-reject-borrowing]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const reqId = btn.getAttribute('data-request-id') || '';
            const reqRef = btn.getAttribute('data-request-ref') || '';
            if (!reqId || !idInput) return;

            idInput.value = reqId;
            if (refSpan) refSpan.textContent = reqRef;
            if (remarksInput) remarksInput.value = '';
            modal.show();
        });
    });
}

/**
 * 2c. Borrowing Request Form Validation (submit_borrowing.php)
 */
function initBorrowingFormValidation() {
    const eqSelect = document.getElementById('borrowEquipmentSelect');
    const qtyInput = document.getElementById('requested_qty');
    const hintEl = document.getElementById('borrowAvailableHint');
    const qtyFeedback = document.getElementById('requestedQtyFeedback');
    const borrowDateInput = document.getElementById('borrow_date');
    const returnDateInput = document.getElementById('expected_return_date');

    if (eqSelect && qtyInput) {
        const syncBorrowQty = () => {
            const opt = eqSelect.options[eqSelect.selectedIndex];
            const avail = opt ? parseInt(opt.getAttribute('data-available-qty') || '', 10) : NaN;
            const reqQty = parseInt(qtyInput.value, 10);

            if (!Number.isNaN(avail) && avail > 0) {
                qtyInput.setAttribute('max', String(avail));
                if (hintEl) {
                    hintEl.textContent = `Currently available stock for selected item: ${avail} unit(s).`;
                }
            } else {
                qtyInput.removeAttribute('max');
            }

            if (qtyInput.value === '') {
                qtyInput.setCustomValidity('');
            } else if (Number.isNaN(reqQty) || reqQty < 1) {
                qtyInput.setCustomValidity('Requested quantity must be at least 1.');
                if (qtyFeedback) qtyFeedback.textContent = 'Requested quantity must be at least 1.';
            } else if (!Number.isNaN(avail) && reqQty > avail) {
                qtyInput.setCustomValidity(`Requested quantity cannot exceed available stock (${avail}).`);
                if (qtyFeedback) qtyFeedback.textContent = `Requested quantity cannot exceed available stock (${avail}).`;
            } else {
                qtyInput.setCustomValidity('');
            }
        };

        eqSelect.addEventListener('change', syncBorrowQty);
        qtyInput.addEventListener('input', syncBorrowQty);
        syncBorrowQty();
    }

    if (borrowDateInput && returnDateInput) {
        const syncDates = () => {
            if (borrowDateInput.value) {
                returnDateInput.setAttribute('min', borrowDateInput.value);
            }
            if (borrowDateInput.value && returnDateInput.value && returnDateInput.value < borrowDateInput.value) {
                returnDateInput.setCustomValidity('Expected Return Date must be on or after the Borrow Date.');
            } else {
                returnDateInput.setCustomValidity('');
            }
        };

        borrowDateInput.addEventListener('change', syncDates);
        returnDateInput.addEventListener('change', syncDates);
        syncDates();
    }
}

/**
 * 3. Fallback Delete Confirmation Dialog
 */
function initDeleteConfirmations() {
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-confirm') || 'Are you sure you want to continue?';
            if (!window.confirm(message)) {
                event.preventDefault();
                event.stopPropagation();
            }
        });
    });
}

/**
 * 4. Equipment Quantity Bounds & Live Derived Availability Preview
 * Validates 0 <= available_qty <= total_qty and total_qty >= 1, and updates
 * the read-only #derivedAvailabilityBadge using the exact server formula.
 */
function initQuantityAndAvailabilityValidation() {
    const totalInput = document.getElementById('total_qty');
    const availInput = document.getElementById('available_qty');
    const condSelect = document.getElementById('condition_status');
    const feedbackEl = document.getElementById('availableQtyFeedback');
    const previewBadge = document.getElementById('derivedAvailabilityBadge');

    if (!totalInput || !availInput) {
        return;
    }

    const computeDerivedStatus = (condition, totalQty, availQty) => {
        if (condition === 'Needs Repair') {
            return { label: 'Maintenance', badge: 'bg-red-lt' };
        }
        if (availQty <= 0) {
            return { label: 'All Borrowed', badge: 'bg-purple-lt' };
        }
        if (availQty < totalQty && (availQty === 1 || availQty * 3 <= totalQty)) {
            return { label: 'Low Stock', badge: 'bg-orange-lt' };
        }
        return { label: 'Available', badge: 'bg-green-lt' };
    };

    const syncQuantities = () => {
        const totalVal = parseInt(totalInput.value, 10);
        const availVal = parseInt(availInput.value, 10);

        if (!Number.isNaN(totalVal) && totalVal >= 1) {
            availInput.setAttribute('max', String(totalVal));
        } else {
            availInput.removeAttribute('max');
        }

        if (availInput.value === '') {
            availInput.setCustomValidity('');
            if (feedbackEl) {
                feedbackEl.textContent = 'Please enter the Available Quantity.';
            }
        } else if (Number.isNaN(availVal) || availVal < 0) {
            availInput.setCustomValidity('Available Quantity cannot be negative.');
            if (feedbackEl) {
                feedbackEl.textContent = 'Available Quantity cannot be negative.';
            }
        } else if (!Number.isNaN(totalVal) && totalVal >= 1 && availVal > totalVal) {
            availInput.setCustomValidity(`Available Quantity cannot exceed Total Quantity (${totalVal}).`);
            if (feedbackEl) {
                feedbackEl.textContent = `Available Quantity cannot exceed Total Quantity (${totalVal}).`;
            }
        } else {
            availInput.setCustomValidity('');
            if (feedbackEl) {
                feedbackEl.textContent = 'Available Quantity must be between 0 and Total Quantity.';
            }
        }

        if (previewBadge && !Number.isNaN(totalVal) && totalVal >= 1 && !Number.isNaN(availVal) && availVal >= 0) {
            const cond = condSelect ? condSelect.value : 'Good';
            const derived = computeDerivedStatus(cond, totalVal, Math.min(availVal, totalVal));
            previewBadge.className = `badge ${derived.badge}`;
            previewBadge.textContent = derived.label;
        }
    };

    totalInput.addEventListener('input', syncQuantities);
    availInput.addEventListener('input', syncQuantities);
    if (condSelect) {
        condSelect.addEventListener('change', syncQuantities);
    }

    const form = availInput.closest('form');
    if (form) {
        form.addEventListener('submit', syncQuantities, true);
    }

    syncQuantities();
}

/**
 * 5. Password Confirmation Match Validation (Administrator Profile)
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
 * 5b. Show / Hide Password Visibility Toggles (Login & Registration)
 */
function initPasswordVisibilityToggles() {
    document.querySelectorAll('[data-password-toggle]').forEach((toggleBtn) => {
        toggleBtn.addEventListener('click', () => {
            const selector = toggleBtn.getAttribute('data-password-toggle') || '';
            const input = selector ? document.querySelector(selector) : null;
            if (!input) {
                return;
            }

            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';

            const icon = toggleBtn.querySelector('i');
            if (icon) {
                icon.classList.toggle('ti-eye', !isHidden);
                icon.classList.toggle('ti-eye-off', isHidden);
            }

            const nextLabel = isHidden ? 'Hide password' : 'Show password';
            toggleBtn.setAttribute('aria-label', nextLabel);
            toggleBtn.setAttribute('title', nextLabel);
        });
    });
}

/**
 * 6. Client-Side Form Validation & Double-Submit Guard
 */
function initFormValidation() {
    const modalForms = [
        '#modalDeleteEquipmentForm',
        '#modalRestoreEquipmentForm',
        '#modalDeleteCategoryForm',
        '#modalDeleteDepartmentForm',
        '#modalDeleteLocationForm',
        '#modalRejectBorrowingForm',
    ].join(', ');

    const forms = document.querySelectorAll(`form.needs-validation, ${modalForms}`);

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
 * 7. Instant Equipment Table Search & Multi-Filter (Progressive Enhancement)
 * Synchronizes search, department, location, category, availability, condition,
 * and pagination between client-side filtering and server-side reloads.
 */
function initEquipmentFilter() {
    const filterForm = document.getElementById('equipmentFilterForm');
    if (!filterForm) {
        return;
    }

    const searchInput = document.getElementById('equipmentSearch');
    const departmentSelect = document.getElementById('departmentFilter');
    const locationSelect = document.getElementById('locationFilter');
    const categorySelect = document.getElementById('categoryFilter');
    const availabilitySelect = document.getElementById('availabilityFilter');
    const conditionEl = document.getElementById('conditionFilter');
    const tableBody = document.getElementById('equipmentTableBody');
    const recordCountBadge = document.getElementById('equipmentRecordCount');
    const paginationSummary = document.getElementById('equipmentPaginationSummary');

    const serverSearch = (filterForm.getAttribute('data-server-search') || '').trim().toLowerCase();
    const serverDepartment = (filterForm.getAttribute('data-server-department') || '').trim();
    const serverLocation = (filterForm.getAttribute('data-server-location') || '').trim();
    const serverCategory = (filterForm.getAttribute('data-server-category') || '').trim();
    const serverAvailability = (filterForm.getAttribute('data-server-availability') || '').trim().toLowerCase();
    const serverCondition = (filterForm.getAttribute('data-server-condition') || '').trim().toLowerCase();
    const serverPaginated = filterForm.getAttribute('data-server-paginated') === 'true';

    const hasAnyServerFilter =
        serverSearch !== '' ||
        serverDepartment !== '' ||
        serverLocation !== '' ||
        serverCategory !== '' ||
        serverAvailability !== '' ||
        serverCondition !== '';

    let searchReloadTimer = null;

    const requiresServerReload = () => {
        if (serverPaginated) {
            return true;
        }

        const keyword = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const selectedDept = departmentSelect ? departmentSelect.value.trim() : '';
        const selectedLoc = locationSelect ? locationSelect.value.trim() : '';
        const selectedCat = categorySelect ? categorySelect.value.trim() : '';
        const selectedAvail = availabilitySelect ? availabilitySelect.value.trim().toLowerCase() : '';
        const selectedCond = conditionEl ? conditionEl.value.trim().toLowerCase() : '';

        if (serverDepartment !== '' && selectedDept !== serverDepartment) return true;
        if (serverLocation !== '' && selectedLoc !== serverLocation) return true;
        if (serverCategory !== '' && selectedCat !== serverCategory) return true;
        if (serverAvailability !== '' && selectedAvail !== serverAvailability) return true;
        if (serverCondition !== '' && selectedCond !== serverCondition) return true;
        if (serverSearch !== '' && (keyword === '' || !keyword.includes(serverSearch))) return true;

        if (!tableBody && hasAnyServerFilter) {
            return (
                keyword !== serverSearch ||
                selectedDept !== serverDepartment ||
                selectedLoc !== serverLocation ||
                selectedCat !== serverCategory ||
                selectedAvail !== serverAvailability ||
                selectedCond !== serverCondition
            );
        }

        return false;
    };

    const applyFilters = () => {
        if (!tableBody || serverPaginated) {
            return;
        }

        const keyword = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const selectedDept = departmentSelect ? departmentSelect.value.trim() : '';
        const selectedLoc = locationSelect ? locationSelect.value.trim() : '';
        const selectedCat = categorySelect ? categorySelect.value.trim() : '';
        const selectedAvail = availabilitySelect ? availabilitySelect.value.trim().toLowerCase() : '';
        const selectedCond = conditionEl ? conditionEl.value.trim().toLowerCase() : '';
        const emptyFilterRow = document.getElementById('emptyFilterRow');

        const rows = tableBody.querySelectorAll('tr[data-search]');
        let visibleCount = 0;

        rows.forEach((row) => {
            const rowSearch = (row.getAttribute('data-search') || '').toLowerCase();
            const rowDept = (row.getAttribute('data-department') || '').trim();
            const rowLoc = (row.getAttribute('data-location') || '').trim();
            const rowCat = (row.getAttribute('data-category') || '').trim();
            const rowAvail = (row.getAttribute('data-availability') || '').trim().toLowerCase();
            const rowCond = (row.getAttribute('data-condition') || '').trim().toLowerCase();

            const matchesKeyword = keyword === '' || rowSearch.includes(keyword);
            const matchesDept = selectedDept === '' || rowDept === selectedDept;
            const matchesLoc = selectedLoc === '' || rowLoc === selectedLoc;
            const matchesCat = selectedCat === '' || rowCat === selectedCat;
            const matchesAvail = selectedAvail === '' || rowAvail === selectedAvail;
            const matchesCond = selectedCond === '' || rowCond === selectedCond;

            if (matchesKeyword && matchesDept && matchesLoc && matchesCat && matchesAvail && matchesCond) {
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

            if (requiresServerReload()) {
                searchReloadTimer = window.setTimeout(() => {
                    filterForm.submit();
                }, 350);
                return;
            }

            applyFilters();
        });
    }

    [departmentSelect, locationSelect, categorySelect, availabilitySelect].forEach((selectEl) => {
        if (!selectEl) return;
        selectEl.addEventListener('change', () => {
            if (requiresServerReload()) {
                filterForm.submit();
                return;
            }
            applyFilters();
        });
    });

    if (tableBody && !serverPaginated) {
        applyFilters();
        window.addEventListener('pageshow', applyFilters);
    }
}

/**
 * 8. Auto-Dismiss Success Alerts
 */
function initAutoDismissAlerts() {
    if (typeof bootstrap === 'undefined' || !bootstrap.Alert) {
        return;
    }

    document.querySelectorAll('.alert-success.alert-dismissible').forEach((alertEl) => {
        window.setTimeout(() => {
            bootstrap.Alert.getOrCreateInstance(alertEl).close();
        }, 4500);
    });
}

/**
 * 9. QR Code Display & Print Helpers
 */
function initQrCodeHelpers() {
    document.querySelectorAll('[data-print-qr], #printQrBtn').forEach((btn) => {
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
        if (qrLoading) qrLoading.classList.add('d-none');
        qrImage.classList.remove('d-none');
    };

    const showQrError = () => {
        if (qrLoading) qrLoading.classList.add('d-none');
        qrImage.classList.add('d-none');
        if (qrError) qrError.classList.remove('d-none');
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
