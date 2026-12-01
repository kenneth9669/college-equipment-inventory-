# Feature Gap Analysis — College Equipment Inventory Management System

**Assessment Date:** December 2, 2026  
**Baseline Reference:** [PROJECT_DOCUMENTATION.md](PROJECT_DOCUMENTATION.md) vs. Institutional Equipment Management Standards

---

## 1. Scope Alignment Note

There are **two distinct requirement baselines** for this project that must be kept clearly separated:

1. **Original Documented Project Scope (`PROJECT_DOCUMENTATION.md`):** Explicitly scoped as a **single-administrator CRUD inventory system** with Equipment CRUD, Categories, QRServer QR labels, `html5-qrcode` scanner + manual lookup, Chart.js reports, and Admin Profile. It explicitly lists multi-role users, borrowing/loans, purchasing, approvals, notifications, and advanced analytics under **Excluded**.
2. **Full Institutional System Scope (Master Engineering Directive Phases 3, 4 & 10):** Encompasses multi-role RBAC (Admin, Lab Staff, Student), Departments & structured Locations, Quantity/Availability tracking, Borrowing & Approval workflows, Returns & Damage handling, Maintenance tracking, Audit Logging, and Exportable Reports.

Each feature below is classified strictly using the required categories:
- `REQUIRED BY PROJECT DOCUMENTATION`
- `ESSENTIAL FOR SYSTEM FUNCTIONALITY`
- `RECOMMENDED IMPROVEMENT`
- `OPTIONAL ENHANCEMENT`

---

## 2. Module-by-Module Gap Matrix

### Module A — Authentication & User Management

| Feature | Current State | Classification | Gap / Notes |
|---|---|---|---|
| Administrator login/logout & session protection | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Fix duplicate `</main>` in `login.php`; convert `logout.php` to CSRF-protected POST; regenerate session on password change. |
| Administrator profile & password change | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Add client-side password-match validation and max-length (72-byte bcrypt) validation. |
| Role-based access control (RBAC) | Not implemented | `RECOMMENDED IMPROVEMENT` *(Essential if borrowing is enabled)* | Requires `users` (or `role` column + `is_active` on `admins`/unified `users`) supporting Admin, Lab Staff, and Student roles. |
| Laboratory staff & student accounts | Not implemented | `RECOMMENDED IMPROVEMENT` *(Essential if borrowing is enabled)* | Explicitly excluded in original docs; required for Milestone 2/3 institutional expansion. |
| User management CRUD (create/deactivate/reset) | Not implemented | `RECOMMENDED IMPROVEMENT` | Needed once multiple accounts/roles exist. |

### Module B — Equipment Inventory

| Feature | Current State | Classification | Gap / Notes |
|---|---|---|---|
| Equipment CRUD & unique `asset_tag` | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Core CRUD is complete; add client-side `pattern` for `asset_tag`. |
| Category CRUD & `ON DELETE RESTRICT` | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Complete; verify live in MariaDB. |
| Search & combined filters | Partially implemented | `REQUIRED BY PROJECT DOCUMENTATION` | Fix `assets/js/app.js` ignoring `data-server-search` when server filter is active. |
| QR Code generation & scanning | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | QRServer label + `html5-qrcode` + manual lookup built; real webcam scan still untested. |
| Condition tracking (`Good`, `Fair`, `Needs Repair`) | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Complete. |
| Structured Locations & Departments tables | Not implemented (`location` is free text) | `RECOMMENDED IMPROVEMENT` | Prevents inconsistent location naming in reports (e.g., `"Lab 1"` vs `"Computer Lab 1"`). |
| Quantity, Available & Borrowed counts | Not implemented | `RECOMMENDED IMPROVEMENT` *(Essential if borrowing is enabled)* | Currently 1 row = 1 serialized item; needs quantity/availability columns for stock or loan tracking. |
| Soft delete / Equipment archiving | Not implemented (hard `DELETE`) | `ESSENTIAL FOR SYSTEM FUNCTIONALITY` *(Once history tables exist)* | Prevents loss of historical audit/borrowing/maintenance records. |
| Pagination for large inventories | Not implemented | `RECOMMENDED IMPROVEMENT` | `equipment.php` fetches all rows without `LIMIT`/`OFFSET`. |
| Equipment history timeline | Not implemented | `OPTIONAL ENHANCEMENT` | Useful once borrowing, returns, and maintenance tables exist. |

### Module C — Borrowing Management

| Feature | Current State | Classification | Gap / Notes |
|---|---|---|---|
| Borrowing requests (student/staff) | Not implemented | `RECOMMENDED IMPROVEMENT` | Excluded in original docs; core deliverable if expanding to Milestone 2. |
| Request approval & rejection workflow | Not implemented | `RECOMMENDED IMPROVEMENT` | Requires Lab Staff / Admin role + transactional availability checks. |
| Borrowing schedules & due dates | Not implemented | `RECOMMENDED IMPROVEMENT` | Needed to prevent conflicting reservations and track overdue returns. |
| Equipment release & borrowing history | Not implemented | `RECOMMENDED IMPROVEMENT` | Requires `borrowing_requests` and `borrowing_items` tables with transactional locking (`SELECT ... FOR UPDATE`). |
| Overdue tracking | Not implemented | `RECOMMENDED IMPROVEMENT` | Computed from `due_date < NOW()` on unreturned released items. |

### Module D — Returns Management

| Feature | Current State | Classification | Gap / Notes |
|---|---|---|---|
| Return processing & return dates | Not implemented | `RECOMMENDED IMPROVEMENT` | Pairs with Module C to restore available quantity atomically. |
| Return condition & damaged equipment reporting | Not implemented | `RECOMMENDED IMPROVEMENT` | Should update equipment condition and optionally open a maintenance record. |
| Incomplete / partial returns & return history | Not implemented | `RECOMMENDED IMPROVEMENT` | Track returned vs. borrowed quantities per line item. |

### Module E — Maintenance Management

| Feature | Current State | Classification | Gap / Notes |
|---|---|---|---|
| Repair visibility ("Needs Repair" report list) | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Existing `reports.php` lists all items with `condition_status = 'Needs Repair'`. |
| Maintenance requests & damage reports | Not implemented | `RECOMMENDED IMPROVEMENT` | Dedicated `maintenance_records` table tracking issue, assignee, status, and resolution. |
| Repair records, status & service history | Not implemented | `OPTIONAL ENHANCEMENT` | Preserves repair lifecycle instead of overwriting a single `notes` text field. |

### Module F — Reports & Analytics

| Feature | Current State | Classification | Gap / Notes |
|---|---|---|---|
| Inventory KPIs, condition charts, category & location summaries | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Complete in `reports.php`. |
| Printable report & QR label | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Print CSS works; consolidate duplicate print styles from `reports.php` into `style.css`. |
| Report filters (date range, category, condition, location) | Not implemented | `RECOMMENDED IMPROVEMENT` | Improves administrative usefulness for period reporting. |
| Exportable reports (CSV / Excel-compatible) | Not implemented | `RECOMMENDED IMPROVEMENT` | Native PHP `fputcsv()` export with formula-injection protection requires zero dependencies. |
| Borrowing, Return & Overdue reports | Not implemented | `RECOMMENDED IMPROVEMENT` | Dependent on Modules C & D. |

### Module G — Activity Logging

| Feature | Current State | Classification | Gap / Notes |
|---|---|---|---|
| Audit log of CRUD, login, borrowing & return actions | Not implemented | `RECOMMENDED IMPROVEMENT` | `activity_logs` table with actor, action, entity type/ID, timestamp, and summary. |

### Module H — API Integration

| Feature | Current State | Classification | Gap / Notes |
|---|---|---|---|
| **QRServer API** (`api.qrserver.com/v1/create-qr-code/`) | Implemented (unverified locally) | `REQUIRED BY PROJECT DOCUMENTATION` | Explicitly required by `PROJECT_DOCUMENTATION.md` and presentation title ("Using PHP, MySQL, and QR Code API Integration"). Encodes only `asset_tag` for privacy. |
| **html5-qrcode** browser camera decoding | Implemented (webcam untested) | `REQUIRED BY PROJECT DOCUMENTATION` | Client-side JS library; requires live webcam test on `http://localhost` or `https://`. |
| Local QR image caching / offline fallback | Not implemented | `OPTIONAL ENHANCEMENT` | Mitigates risk if QRServer is temporarily unreachable during a live demo. |
| Additional external APIs (Email/SMS/etc.) | Not implemented | `OPTIONAL ENHANCEMENT` | Not required by documentation; avoid adding unnecessary third-party dependencies. |

---

## 3. Summary Decision Gate

- **To complete the original documented college project cleanly:** Focus on **Milestone 0 (Stabilization & Local Runtime Verification)** + UI/security polish + presentation finalization (zero schema breaking changes required).
- **To upgrade into the full institutional platform (Milestones 1–6):** Approve the additive schema migrations in [DATABASE_ASSESSMENT.md](DATABASE_ASSESSMENT.md) and execute Milestones 0 through 6 sequentially.
