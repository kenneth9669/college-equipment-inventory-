# College Equipment Inventory Management System

## 1. PowerPoint Slide Outline

### Slide 1 - Title
- College Equipment Inventory Management System
- Using PHP, MySQL, and QR Code API Integration
- Presenter name
- College and course
- Date

### Slide 2 - Introduction
- Digital equipment inventory for a college
- Current problem: paper lists and scattered spreadsheets
- Solution: centralized and searchable database system

### Slide 3 - Background of the Project
- Colleges manage laptops, projectors, laboratory tools, networking devices, and audio equipment
- Manual records are difficult to update and verify
- A web system makes equipment information available through a single interface

### Slide 4 - Statement of the Problem
- Equipment details may be lost or duplicated
- Asset location and condition are difficult to track
- Finding an item takes too much time
- Inaccurate lists make maintenance decisions harder

### Slide 5 - Project Objectives
- Provide secure administrator access
- Manage equipment records with CRUD operations
- Organize records by category
- Track location and condition
- Search, scan, report, and print equipment information
- Protect data using secure PHP and database practices

### Slide 6 - Project Description and Purpose
- One-administrator web-based inventory system
- PHP and PDO connect the interface to MySQL
- Asset tags provide unique equipment identifiers
- QRServer generates labels
- html5-qrcode supports camera scanning
- Purpose: maintain accurate and accessible equipment information

### Slide 7 - Target Users and Scope
- Target users: college administrators and equipment managers
- Included: login, dashboard, CRUD, categories, QR features, reports, profile
- Not included: loans, purchasing, notifications, multiple roles, approvals, and advanced analytics

### Slide 8 - Technologies Used
- PHP and XAMPP
- MySQL/MariaDB and PDO
- HTML, CSS, JavaScript, and Bootstrap
- QRServer API
- html5-qrcode
- Chart.js

### Slide 9 - Main System Features
- Dashboard summaries
- Equipment and category management
- Search and filters
- QR generation and lookup
- Reports and printing
- Administrator profile management

### Slide 10 - Database Overview
- Database: `college_equipment_inventory`
- `admins`: administrator account and hashed password
- `categories`: equipment categories
- `equipment_records`: equipment details and category relationship
- `equipment_records.category_id` references `categories.id`
- Category deletion is restricted while equipment is assigned

### Slide 11 - QR Code Integration
- An asset tag is sent to QRServer
- Example: `CEI-2026-001`
- QRServer creates a PNG label
- The QR code encodes only the asset tag
- Manual lookup and html5-qrcode scanning both search the MySQL database
- Physical camera scanning requires permission and a working webcam

### Slide 12 - Security and Data Protection
- Session-based administrator authentication
- Hashed passwords and `password_verify()`
- CSRF tokens on POST operations
- PDO prepared statements
- Server-side validation
- Safe HTML output escaping
- Protected CRUD pages

### Slide 13 - System Testing and Results
- PHP syntax validation passed
- Protected-page and unauthorized-access tests passed
- Equipment CRUD and search/filter tests passed
- Category restriction test passed
- Profile and password tests passed
- QRServer generation and manual lookup passed
- Reports and XAMPP localhost deployment passed
- Physical camera test remains device-dependent

### Slide 14 - Live System Demonstration
- Open `http://localhost/equipment_inventory/`
- Log in
- Dashboard
- Add/view/edit/search
- QR code and manual lookup
- Categories
- Reports
- Profile
- Log out

### Slide 15 - Conclusion and Recommendations
- The system is a practical college equipment inventory solution
- Core CRUD and reporting features are functional
- Recommendations: change the sample password, use HTTPS, use controlled database credentials, make database backups, and test camera scanning on the final device

---

## 2. Complete Presentation Script

### Slide 1 - Opening

“Good day, panelists and fellow students. My name is ___. My project is entitled College Equipment Inventory Management System Using PHP, MySQL, and QR Code API Integration.”

“This system helps a college keep equipment records organized, searchable, and easy to update.”

### Slide 2 - Introduction

“The project is a web-based inventory system for managing college equipment. It replaces manual lists or scattered spreadsheets with one database-connected application.”

“The administrator can add equipment, view details, edit information, delete records, search inventory, manage categories, and print reports.”

### Slide 3 - Background

“Colleges have many types of equipment, such as laptops, projectors, networking devices, laboratory instruments, and audio equipment.”

“These items have unique asset tags, locations, conditions, and serial numbers. Keeping this information on paper or in separate files may lead to duplicate or outdated records.”

“Our system provides a single place where authorized users can manage the complete equipment list.”

### Slide 4 - Problem

“One problem is that manual inventory records are difficult to update and verify. Another problem is finding the location and condition of a particular item quickly.”

“The system addresses these problems by storing records in MySQL and allowing quick search, filters, QR lookup, and reports.”

### Slide 5 - Objectives

“The objectives are to provide administrator login, equipment CRUD operations, category management, search and filtering, QR code features, inventory reports, and account profile management.”

“The system also applies basic security such as password hashing, CSRF protection, session login, and prepared database statements.”

### Slide 6 - Description and Purpose

“This is an administrator-based CRUD system. CRUD means Create, Read, Update, and Delete.”

“PHP processes requests, PDO connects securely to MySQL, and Bootstrap provides a responsive interface.”

“QRServer generates QR codes from asset tags. The scanning page uses html5-qrcode to read those codes through a supported browser camera.”

### Slide 7 - Users and Scope

“The main users are college administrators and equipment managers.”

“The system is intentionally limited to administrator-controlled inventory. It does not include loans, purchases, role-based approval, notifications, or advanced analytics.”

“This focused scope makes the system practical for a college final project.”

### Slide 8 - Technologies

“The project uses PHP and XAMPP for the local web server. MySQL stores the records, and PDO manages database queries.”

“HTML, CSS, JavaScript, and Bootstrap build the responsive interface.”

“QRServer creates the QR images. html5-qrcode reads QR codes using the browser camera, while Chart.js displays report summaries.”

### Slide 9 - Features

“The dashboard shows total equipment, condition counts, recent records, and category summaries.”

“The equipment module supports add, view, edit, delete, search, and filters.”

“Category management organizes equipment, while reports show totals and repair items. Profile management allows the administrator to update name, email, and password.”

### Slide 10 - Database

“The database is named `college_equipment_inventory` and contains three main tables.”

“The `admins` table stores login information and the password hash.”

“The `categories` table stores category names and descriptions.”

“The `equipment_records` table stores the asset tag, name, category, serial number, location, condition, notes, and timestamps.”

“Each equipment record is connected to a category through `category_id`. A category cannot be deleted while equipment is assigned to it.”

### Slide 11 - QR Integration

“When an administrator opens an equipment record, the system sends the asset tag to QRServer.”

“For example, the tag `CEI-2026-001` is encoded into a QR image. The label contains only the asset tag, not private personal information.”

“The user can scan it or enter the tag manually. Both methods search the MySQL database and open the matching record.”

### Slide 12 - Security

“Protected pages require a logged-in administrator.”

“Passwords are not stored in plain text. They are hashed and verified using PHP password functions.”

“Every POST form uses a CSRF token.”

“Database variables are used with PDO prepared statements. Inputs are validated, and values displayed in HTML are escaped.”

### Slide 13 - Testing

“The project was tested in XAMPP.”

“PHP syntax checks passed. The login, protected pages, equipment CRUD, category restriction, report summaries, profile updates, and password change features were tested.”

“QRServer generated QR images, and manual tag lookup was confirmed.”

“Physical camera scanning still needs testing with a webcam because it depends on the browser, device, and permission.”

### Slide 14 - Demonstration

“Now I will demonstrate the system through the XAMPP localhost deployment.”

### Slide 15 - Conclusion

“In conclusion, this project provides a practical and organized way to manage college equipment records.”

“It combines CRUD functions, database security, categories, reports, and QR integration in one focused system.”

“Future improvements may include database backups, HTTPS hosting, user roles, borrowing records, and testing QR scanning on a real webcam.”

“Thank you. I am ready to answer questions.”

---

## 3. Live Demonstration Guide

### Preparation Before the Demonstration

1. Start Apache and MySQL from XAMPP.
2. Open `http://localhost/equipment_inventory/`.
3. Confirm 5 categories and 5 equipment records are available.
4. Use a realistic sample item, such as a laptop or projector.
5. Keep Add, Equipment, Categories, Reports, Profile, and QR pages bookmarked or visible.
6. Have a QR image open if camera testing is unavailable.

### Step 1 - Open the System

**What to click:**
- Open the browser and enter `http://localhost/equipment_inventory/`.

**What to say:**
- “This is the localhost XAMPP deployment of the system.”
- “If I am not logged in, the entry page redirects me to the login page.”

### Step 2 - Log In

**What to show:**
- Use the demonstration administrator credentials.
- Click **Sign In**.

**What to say:**
- “The administrator account is required to access the protected pages.”
- “The login uses a PDO prepared statement and password verification.”

**Presentation note:** do not expose a production password. Change the sample password before the final presentation and use the new test credential privately.

### Step 3 - Dashboard

**What to click:**
- Dashboard is the first page after login.

**What to show:**
- Total equipment.
- Good, Fair, and Needs Repair counts.
- Recent equipment records.
- Category summary.

**What to say:**
- “The dashboard provides a quick inventory overview.”
- “These values come directly from the MySQL database.”

### Step 4 - Add Equipment

**What to click:**
- Add Equipment.
- Enter an asset tag, name, category, serial number, location, condition, and notes.

**Example record:**
- Asset Tag: `PRESENT-2026-001`
- Name: `Presentation Projector`
- Category: `Projectors & Displays`
- Serial Number: `PRES-TEST-001`
- Location: `Presentation Room`
- Condition: `Good`

**What to say:**
- “This form validates required fields and the asset-tag format.”
- “The asset tag must be unique.”
- “The submitted values are inserted into `equipment_records` using PDO.”

**Before submission:** explain that POST requests are protected by CSRF.

### Step 5 - View and Edit

**What to click:**
- Submit the form.
- Open the new record with **View**.
- Show the equipment details and generated QR code.
- Click **Edit**.
- Change a visible field, such as location or condition.
- Save and return to details.

**What to say:**
- “The system reads the record by ID and displays the complete database information.”
- “The edit page preloads the current values.”
- “The update statement changes the equipment record and the database timestamp.”

### Step 6 - Search and Filter

**What to click:**
- Return to Equipment Records.
- Enter the presentation asset tag or item name.
- Choose a category and condition.
- Reset the filters.

**What to say:**
- “Search and filters narrow the equipment list.”
- “The server executes prepared WHERE conditions, while JavaScript provides instant table filtering.”

### Step 7 - Generate QR Code

**What to click:**
- Open equipment details for the presentation item.
- Point out the QR image and asset tag.
- Optionally click **Open QR Image** or **Print QR Code**.

**What to say:**
- “The QR code is generated by QRServer.”
- “It contains only `PRESENT-2026-001`, not the full equipment record.”

### Step 8 - Scan QR Code

**What to click:**
- Open **Scan QR Code**.
- Enter `PRESENT-2026-001` in Manual Asset Tag Lookup.
- Search.

**What to say:**
- “Manual lookup is useful when a webcam is unavailable.”
- “The lookup uses a prepared query and finds the matching record.”

**Camera demonstration:**
- Click **Start Scanner**.
- Allow camera permission.
- Scan a printed QR code.

**What to say:**
- “html5-qrcode starts the browser camera and reads the QR value.”
- “After scanning, the page submits the asset tag for MySQL lookup.”

**Honest limitation:** if no camera is available, say that the browser controls were tested but physical scanning is pending the actual webcam.

### Step 9 - Manage Categories

**What to click:**
- Open Categories.
- Create a temporary presentation category.
- Edit or show an existing category.
- Try to delete a category that contains equipment.

**What to say:**
- “Categories organize equipment records.”
- “The system prevents deletion of a category that is still assigned to equipment.”

**If deleting temporary category:** delete only after no equipment references it.

### Step 10 - View Reports

**What to click:**
- Open Reports.
- Point to the condition cards.
- Show category and location tables.
- Show the Needs Repair section.
- Click Print Report.

**What to say:**
- “The report uses live MySQL aggregates.”
- “The print layout hides navigation controls and presents the report cleanly.”

### Step 11 - Update Profile

**What to click:**
- Open Administrator Profile.
- Show account information.
- Demonstrate email validation or name update.
- Explain password-change fields.

**What to say:**
- “The profile page supports name and email changes.”
- “A password change requires the current password.”
- “The new password is hashed before it is saved.”

**Do not change the real password during the demonstration unless it is properly restored afterward.**

### Step 12 - Log Out

**What to click:**
- Click Logout.

**What to say:**
- “Logout clears session data and returns to the login page.”
- “The protected pages then become inaccessible again.”

---

## 4. Possible Panel Questions and Answers

### 1. Why did you develop this system?

“We developed it to replace disorganized manual or spreadsheet inventory records with a centralized web-based system.”

### 2. What specific problem does it solve?

“It helps administrators find equipment information, location, condition, category, and QR identity from one database.”

### 3. What does CRUD mean?

“CRUD means Create, Read, Update, and Delete. Our system uses these operations to manage equipment records.”

### 4. Why did you choose PHP?

“PHP works well with XAMPP and MySQL, is beginner-friendly, and supports server-side web application development.”

### 5. Why did you choose MySQL?

“MySQL is suitable for structured inventory records and works reliably with PHP through PDO.”

### 6. Why did you use PDO instead of direct SQL functions?

“PDO supports prepared statements and secure options. This reduces SQL injection risk and makes database code consistent.”

### 7. What is the database structure?

“It has `admins`, `categories`, and `equipment_records`. `equipment_records.category_id` is linked to `categories.id`.”

### 8. How does equipment deletion work?

“The administrator opens a delete confirmation page. PHP validates the ID and CSRF token, then executes a prepared DELETE statement.”

### 9. Why cannot an in-use category be deleted?

“The foreign key uses `ON DELETE RESTRICT`. This protects equipment records from losing their category.”

### 10. How is login protected?

“The system uses PHP sessions, secure session cookies, password verification, and administrator state checks on protected pages.”

### 11. How are passwords stored?

“Passwords are stored as hashes generated by `password_hash()`. Login checks them with `password_verify()`.”

### 12. What is CSRF protection?

“It is a random session token included in POST forms. It prevents unauthorized requests submitted without the application's valid form.”

### 13. How does the QR code integration work?

“The system sends the asset tag to QRServer, and the API returns a PNG image. The image encodes only the asset tag.”

### 14. Is QRServer integration useful for record management?

“Yes. It creates physical labels that can be scanned or used for manual lookup of the matching MySQL record.”

### 15. Does the QR code contain all equipment details?

“No. It contains only the asset tag for privacy and simplicity. Other details are retrieved securely from the database.”

### 16. How does camera scanning work?

“html5-qrcode accesses the browser camera and reads the decoded text. The page submits that text as an asset tag for database lookup.”

### 17. What are the QR camera limitations?

“The user needs a webcam, browser permission, internet access for the library if loaded from CDN, and localhost or HTTPS for camera access.”

### 18. How are report totals calculated?

“The reports use SQL aggregate functions and CASE expressions to count total equipment and condition categories.”

### 19. How does search work?

“Search values are placed in named PDO parameters. The WHERE conditions use matching SQL expressions.”

### 20. How did you test the system?

“We tested PHP syntax, login, unauthorized access, CRUD operations, category restrictions, reports, profile changes, password changes, QR generation, manual lookup, and XAMPP deployment.”

### 21. Did you test every feature?

“The completed features were tested except physical camera decoding with a real webcam. QRServer and manual lookup were tested successfully.”

### 22. What are the system limitations?

“It supports one administrator, does not include loans or purchasing, needs internet for external CDN/API resources, and has not yet had public hosting or real-camera testing.”

### 23. What improvements would you add?

“I would add HTTPS hosting, database backups, a non-root database account, more administrators with controlled roles, borrowing records, and optional barcode support.”

### 24. Why is Bootstrap used?

“Bootstrap provides responsive layouts, forms, tables, buttons, cards, navigation, and alerts without writing every component manually.”

### 25. How can the system be deployed?

“The project can be placed in a PHP hosting folder, a database can be created, and the database credentials can be configured in the host environment.”

### 26. What happens if the QR API is offline?

“The existing equipment data remains available. QR generation may fail to display, but manual asset-tag lookup can still work.”

### 27. How is invalid input handled?

“Both browser validation and PHP server-side validation check required fields, lengths, formats, selected categories, and duplicate asset tags.”

### 28. What makes a good final presentation answer?

“A good answer should explain what was implemented, how it works with the database or security code, and clearly state any limitation.”
