# Changelog — College Equipment Inventory Management System

All notable project milestones, assessments, and implementation changes are recorded in this file.

---

## [0.3.0] — 2026-12-02 — Milestone 1: Tabler UI Frontend Refactoring

### Design System & Shared Layout
- Integrated local **Tabler Core `1.0.0-beta20`** (`assets/vendor/tabler/core/tabler.min.css`, `tabler.min.js`) and **Tabler Icons Webfont** (`assets/vendor/tabler/icons/tabler-icons.min.css` + font files) with zero npm/build tooling and full offline reliability.
- Refactored `includes/header.php`, `includes/sidebar.php`, `includes/footer.php`, `includes/helpers.php`, and `includes/auth.php`:
  - Adopted `layout-fluid`, `.page`, dark `.navbar-vertical` (`data-bs-theme="dark"`), and `<main class="page-wrapper">` in exact sibling order for Tabler layout offsets.
  - Added grouped vertical navigation (`Overview`, `Inventory Management`, `Analytics & Account`) with consistent active route highlighting and mobile collapse menu.
  - Implemented top navigation bar displaying administrator avatar initials, database-backed full name (`admin_full_name` hydrated on login and synced on profile update), `Administrator` role badge, profile link, and CSRF-protected POST logout (plus mobile user dropdown).

### Page Refactoring & UI Standardization
- Refactored `login.php` (`.page-center`, `.container-tight`, `.card-md`, `.input-icon`) and `profile.php` (`.avatar-xl`, `.datagrid`, card-footer actions).
- Refactored `dashboard.php` with Tabler KPI stat cards, `.table-vcenter .table-hover` tables, `.bg-*-lt` tinted badges, and `.empty` states.
- Refactored `equipment.php`, `add_equipment.php`, `view_equipment.php`, `edit_equipment.php`, and `delete_equipment.php` with `.page-header` / `.page-pretitle` / `.page-title` / `.btn-list`, `.datagrid` detail views, server-side pagination (`.pagination`) synchronized with live JS filtering, and progressive-enhancement Tabler danger confirmation modal (`#deleteEquipmentModal`).
- Refactored `categories.php` with split form/table cards and Tabler danger confirmation modal (`#deleteCategoryModal` including in-use equipment warning).
- Refactored `reports.php` (`.subheader` KPI cards, Tabler-colored Chart.js doughnut/bar charts, `.progress-xs` bars, print header) and `scan_qr.php` (`html5-qrcode` scanner card + manual lookup + `.datagrid` match card).
- Streamlined `assets/css/style.css` and `assets/js/app.js` for Tabler Core `1.0.0-beta20` modals, pagination summary sync, and print layout.

### Verification
- Added `tests/verify_milestone1.php` (`29/29` passed, including automated crawl of all `35` internal links and `7` POST actions) and re-ran `tests/verify_milestone0.php` (`64/64` passed), `php -l` (`23/23` files passed), and `node --check` (`0` errors).

---

## [0.2.0] — 2026-12-02 — Milestone 0: Stabilization & Live Runtime Verification

### Environment, Bug Fixes & Security Hardening
- Started XAMPP Apache 2.4.71 & MariaDB 10.11.19, linked `C:\xampp\htdocs\equipment_inventory` via NTFS junction, and imported `sql/database.sql`.
- Fixed `login.php` duplicate `</main>`, synchronized `equipment.php` + `assets/js/app.js` search/filters, added client-side `asset_tag` pattern & password-match validation, and extracted `includes/helpers.php`.
- Added `.htaccess` sensitive-file/directory `HTTP 403` blocks, HTTP security headers, CSRF-protected POST `logout.php`, login/password session & CSRF rotation, and `CEI_DB_*` / `config/database.local.php` override support.

---

## [0.1.0] — 2026-12-01 (`d5617dc` — `initial`)

### Initial Application Baseline
- Initial single-administrator PHP 8 + MySQL/PDO + Bootstrap 5 CRUD inventory system, SQL schema/seed data, QRServer & `html5-qrcode` integration, Chart.js reports, documentation, and PowerPoint presentation deck.
