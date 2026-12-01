# User Manual — College Equipment Inventory Management System

This guide explains how **Administrators**, **Staff**, and **Students** use the College Equipment Inventory Management System.

---

## 1. Roles & Permissions Overview

| Capability | Administrator | Staff | Student |
|---|:---:|:---:|:---:|
| Browse active equipment & QR lookup (`equipment.php`, `scan_qr.php`, `view_equipment.php`) | Yes | Yes | Yes |
| Submit borrowing requests & view own history (`submit_borrowing.php`, `my_borrowings.php`, `borrowing_history.php`) | Yes | Yes | Yes |
| Add/edit/archive/restore equipment (`add_equipment.php`, `edit_equipment.php`, `delete_equipment.php`, `archived_equipment.php`) | Yes | Yes | No |
| Manage categories, departments & locations (`categories.php`, `departments.php`, `locations.php`) | Yes | Yes | No |
| Approve, reject, release & receive returns (`manage_borrowings.php`, `release_equipment.php`, `returns.php`) | Yes | Yes | No |
| Manage maintenance records (`maintenance.php`) & view reports (`reports.php`) | Yes | Yes | No |
| Manage system user accounts & view activity audit logs (`users.php`, `activity_logs.php`) | Yes | No | No |

---

## 2. Signing In & First-Login Password Change

1. Navigate to `login.php` and enter your username and password.
2. Accounts with a newly created or reset temporary password are automatically redirected to **My Profile** (`profile.php`) and must set a personal password (8–72 characters) before accessing other pages.
3. Repeated failed login attempts trigger a temporary 5-minute cooldown (`HTTP 429`).
4. Always sign out using the **Logout** action in the top-right user menu (`POST logout.php`).

---

## 3. Administrator Guide

### User Management (`users.php`)
- **Create Account:** Click **New User**, enter a unique username, full name, role (`Administrator`, `Staff`, or `Student`), optional department, ID number, and email. A CSPRNG temporary password is generated and displayed **once** — share it securely with the user.
- **Edit Account:** Click **Edit** on any user row to update full name, role, department, ID number, or email.
- **Reset Password:** Click **Reset Password** to issue a new one-time temporary password and require a password change on next login.
- **Activate / Deactivate:** Deactivated users cannot log in, and any existing active session is terminated on their next request.
- **Safety Protections:** You cannot deactivate or demote your own account, nor deactivate/demote the last active Administrator.

### Activity Logs (`activity_logs.php`)
- Filter audit events by free-text search (actor, action, details), **Entity** (`user`, `equipment`, `category`, `department`, `location`, `borrowing`, `maintenance`), **Action**, and **Date Range**.
- Passwords, password hashes, session IDs, and CSRF tokens are never stored in the log.

---

## 4. Staff Guide

### Inventory, Categories, Departments & Locations
- **Equipment Records (`equipment.php`, `add_equipment.php`, `edit_equipment.php`):** Maintain `asset_tag`, `name`, category, department, structured location (`Building -> Room -> Storage Area`), `total_qty`, `available_qty` (`0 <= available_qty <= total_qty`), and `condition_status` (`Good`, `Fair`, `Needs Repair`). Availability statuses (`Available`, `Low Stock`, `All Borrowed`, `Maintenance`) are derived automatically.
- **Soft Archiving (`delete_equipment.php`, `archived_equipment.php`):** Archiving removes obsolete equipment from active lists and blocks new borrowing while preserving historical borrowing and maintenance records. Archived items can be restored at any time.
- **Departments & Locations (`departments.php`, `locations.php`, `categories.php`):** Deletion is blocked whenever any active or archived equipment record still references a category, department, or location. Editing a location automatically synchronizes the denormalized summary shown on equipment records.

### Borrowing Review, Release & Returns
1. **Review Requests (`manage_borrowings.php`):** View `Pending` requests, inspect borrower and requested quantities, and click **Approve** or **Reject** (rejection requires remarks). Approval holds the request as `Approved` without reducing `available_qty`.
2. **Release Equipment (`release_equipment.php`):** Physically hand over approved items and confirm the released quantity (`1 .. requested_qty`, constrained by `available_qty`). Releasing decrements `available_qty` transactionally and records a release entry.
3. **Process Returns (`returns.php`):** Record full or partial returns (`Good`, `Damaged`, or `Incomplete`):
   - **Good:** Increases `available_qty` (up to `total_qty`).
   - **Damaged / Incomplete:** Excludes returned units from `available_qty` and automatically creates an **Open** maintenance record linked to the equipment and return record.
4. **Overdue Loans:** Released or partially returned requests past `expected_return_date` are highlighted automatically as **Overdue** on `dashboard.php`, `manage_borrowings.php`, and `returns.php`.

### Maintenance Records (`maintenance.php`)
- View return-linked or manually logged maintenance tickets, filter by status/source/assignee, click **Log Maintenance Issue** for manual inspections, and click **Update** to assign Staff/Admins and move status through `Open` -> `In Progress` -> `Resolved` (resolution notes are required when resolving). Resolving a maintenance record documents completion without automatically altering inventory quantities.

---

## 5. Student Guide

1. **Browse Equipment (`equipment.php` / `scan_qr.php`):** Search by name, asset tag, category, department, or location, or scan an equipment QR label (`scan_qr.php` or manual Asset Tag entry).
2. **Submit Borrowing Request (`submit_borrowing.php`):** Select available non-archived equipment, enter quantity (`<= available_qty`), borrow date, expected return date (`>= borrow_date`), and purpose. Receive a unique `BRW-YYYYMMDD-XXXXXX` reference code.
3. **Track & Cancel (`my_borrowings.php`, `view_borrowing.php`, `borrowing_history.php`):** Track request status (`Pending`, `Approved`, `Released`, `Partially Returned`, `Returned`, `Overdue`, `Rejected`, `Cancelled`). Unreleased `Pending` or `Approved` requests may be cancelled by their owner before physical release.
