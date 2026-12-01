# College Equipment Inventory Management System

## Project Description

The College Equipment Inventory Management System is a web-based CRUD application for managing college equipment records. It is built with PHP, MySQL/PDO, HTML, CSS, JavaScript, and Bootstrap 5.

The application allows an administrator to manage equipment, categories, reports, and administrator profile information. QRServer is used to generate QR codes from equipment asset tags, and html5-qrcode provides browser camera-scanner support.

## Project Purpose

The system provides a central, database-based record of college equipment so that equipment details, locations, categories, conditions, and maintenance needs can be viewed and updated quickly.

## Objectives

- Maintain accurate equipment records in MySQL.
- Provide administrator login and protected administration pages.
- Support creating, viewing, editing, deleting, searching, and filtering equipment records.
- Organize equipment using categories.
- Generate printable QR labels for asset tags.
- Search for equipment manually or with a browser camera scanner.
- Display inventory summaries and condition reports.
- Protect administrator account information and passwords.

## Scope and Limitations

### Included

- One administrator account.
- Equipment CRUD operations.
- Category CRUD operations.
- Equipment search and filters.
- Equipment condition tracking.
- QR code generation using QRServer.
- Manual asset-tag lookup.
- Browser camera QR scanning where supported.
- Reports, charts, grouped summaries, and printing.
- Administrator name, email, and password management.
- XAMPP local deployment.

### Excluded

- Multiple administrator roles.
- Equipment loans or borrowing.
- Purchase management.
- Notifications and approval workflows.
- Advanced analytics.
- Mobile application development.
- Permanent backup automation.

The administrator must use a browser with camera support for physical QR scanning. Camera functionality is also limited by browser permissions and secure-context requirements.

## Target Users

- College administrators.
- Laboratory and department equipment managers.
- Information technology or inventory staff.

## System Features

### Administrator Authentication

- Secure PHP session login.
- Password verification using `password_verify()`.
- Password storage using `password_hash()`.
- Session ID regeneration after login.
- Protected pages that redirect unauthorized visitors to login.

### Equipment Management

- Add, view, edit, and delete equipment.
- Unique asset tags.
- Category selection.
- Serial number, location, condition, and notes fields.
- Server-side and browser form validation.

### Category Management

- Add, edit, search, and delete categories.
- Categories cannot be deleted while equipment records reference them.

### QR Features

- QRServer generates a QR code containing only the equipment asset tag.
- Asset-tag details can be searched manually.
- html5-qrcode provides camera scanning in supported browsers.

### Reports

- Total equipment count.
- Category count.
- Good, Fair, and Needs Repair totals.
- Equipment grouped by category and location.
- Equipment currently marked for repair.
- Chart.js visual summaries.
- Printable report and QR label support.

### Administrator Profile

- View account information.
- Update administrator name and email.
- Validate email format.
- Change password with current-password verification.
- Protect profile forms with CSRF tokens.

## Hardware and Software Requirements

### Required Hardware

- Computer with at least 4 GB RAM recommended.
- Internet connection for Bootstrap, icons, Chart.js, QRServer, and html5-qrcode CDNs.
- Webcam or camera-enabled device for physical QR scanning.

### Required Software

- Windows.
- XAMPP.
- Apache web server.
- PHP 8.x.
- MySQL or MariaDB.
- Modern web browser.
- Optional: QR printer or standard printer for equipment labels and reports.

## Database Description

Database name:

```text
college_equipment_inventory
```

### `admins`

Stores administrator accounts.

| Field | Type | Description |
|---|---|---|
| `id` | INT UNSIGNED | Primary key and automatic identifier |
| `username` | VARCHAR(50) | Unique administrator login name |
| `full_name` | VARCHAR(100) | Administrator display name |
| `email` | VARCHAR(150) | Administrator email address |
| `password_hash` | VARCHAR(255) | Securely hashed password |
| `created_at` | TIMESTAMP | Account creation time |

### `categories`

Stores equipment categories.

| Field | Type | Description |
|---|---|---|
| `id` | INT UNSIGNED | Primary key |
| `name` | VARCHAR(80) | Unique category name |
| `description` | VARCHAR(255) | Optional category description |
| `created_at` | TIMESTAMP | Category creation time |

### `equipment_records`

Stores equipment inventory records.

| Field | Type | Description |
|---|---|---|
| `id` | INT UNSIGNED | Primary key |
| `asset_tag` | VARCHAR(50) | Unique equipment identifier |
| `name` | VARCHAR(150) | Equipment name |
| `category_id` | INT UNSIGNED | Foreign key to `categories.id` |
| `serial_number` | VARCHAR(100) | Optional serial number |
| `location` | VARCHAR(120) | Equipment location |
| `condition_status` | ENUM | Good, Fair, or Needs Repair |
| `notes` | TEXT | Optional maintenance or inventory notes |
| `created_at` | TIMESTAMP | Record creation time |
| `updated_at` | TIMESTAMP | Most recent update time |

The `fk_equipment_category` foreign key uses `ON UPDATE CASCADE` and `ON DELETE RESTRICT`, preventing deletion of categories that still have equipment records.

## Main Project Files

- `config/database.php` - PDO database connection.
- `includes/auth.php` - Session and administrator authentication.
- `includes/csrf.php` - CSRF token generation and verification.
- `includes/header.php` - Shared page header and navigation.
- `includes/sidebar.php` - Shared sidebar navigation.
- `includes/footer.php` - Shared footer and JavaScript loading.
- `dashboard.php` - Dashboard summary.
- `equipment.php` - Equipment list, search, and filters.
- `add_equipment.php` - Add equipment.
- `view_equipment.php` - Equipment details and QR label.
- `edit_equipment.php` - Edit equipment.
- `delete_equipment.php` - Confirm and delete equipment.
- `scan_qr.php` - Manual lookup and camera QR scanning.
- `categories.php` - Category management.
- `reports.php` - Inventory reports and charts.
- `profile.php` - Administrator profile and password management.
- `sql/database.sql` - Database structure and sample data.

## System Testing

### PHP and Database

- All PHP source files passed PHP syntax validation.
- The live database contained the expected three tables.
- The live database contained 1 administrator, 5 categories, and 5 equipment records.
- PDO connection and prepared queries were tested successfully.

### Authentication and Security

- Unauthenticated users were redirected from protected pages to login.
- Injection-style login input was rejected.
- Authenticated POST requests without a CSRF token returned HTTP 403.
- Password values were stored in bcrypt hash format.
- Session login and password verification were tested.

### Equipment CRUD

Reversible tests covered:

- Creating temporary equipment.
- Viewing the created record.
- Editing its name, category, location, serial number, and condition.
- Search and combined category/condition filtering.
- Deleting the temporary record.
- Restoring the equipment count to 5.

### Category Management

Reversible tests covered category creation, update, and deletion. Deleting an in-use category was blocked by the application and foreign-key relationship, and the category count was restored to 5.

### QR Code Features

- QRServer returned HTTP 200 and an image for a tested asset tag.
- Equipment detail pages generated QR URLs containing the correct asset tag.
- Manual Asset Tag lookup found existing records.
- Missing Asset Tags displayed a clear not-found message.
- Browser scanner controls loaded and manual lookup worked in the browser.
- Physical decoding requires a working webcam and browser permission.

### Reports

- Report page returned HTTP 200.
- Category, condition, location, and repair summaries matched the database.
- Chart.js CDN returned HTTP 200.
- Report tables rendered in the browser.

### Administrator Profile

- Invalid email addresses were rejected.
- Valid profile updates worked.
- Incorrect current passwords were rejected.
- Password changes worked.
- Test profile values and the original password were restored.

### XAMPP Deployment

The application was copied to:

```text
C:\xampp\htdocs\equipment_inventory
```

The exact tested URL was:

```text
http://localhost/equipment_inventory/
```

The entry point redirected to login, and browser login successfully reached the dashboard.

## Security Recommendations

- Change the sample administrator password immediately after installation.
- Use a non-root MySQL user for a real deployment.
- Set database credentials with environment variables or a protected host-specific configuration file.
- Enable HTTPS for public deployment.
- Keep PHP and MySQL dependencies updated.
- Replace CDN dependencies with locally hosted copies if internet independence is required.
- Schedule database backups.

## Conclusion

The College Equipment Inventory Management System provides a practical PHP and MySQL CRUD solution for managing college equipment. It includes protected administrator access, equipment and category management, inventory reports, profile maintenance, and QR code support. The database-backed CRUD operations and major application paths were tested successfully in XAMPP. Physical camera QR decoding should be confirmed on the final computer or device with an available webcam.
