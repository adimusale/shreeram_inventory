# ShreeRamSoft Inventory ERP
### Professional Computer & Laptop Shop Inventory Management System

---

## 1. Overview

**ShreeRamSoft Inventory ERP** is a full-featured, enterprise-grade inventory management and billing ERP specifically engineered for computer, laptop sales, accessories, and repair service centers. 

Built with **Core PHP 8.2+**, **MySQL / MariaDB (InnoDB)**, and **Bootstrap 5**, it provides guaranteed stock accuracy, auditable transaction ledger traceability, multi-unit conversions (e.g., boxes to pieces), mandatory engineer attribution, and role-based access control.

---

## 2. Technical Stack

- **Backend**: Core PHP 8.2+ (Object-Oriented & Procedural helpers, PDO prepared statements, strict typing)
- **Database**: MySQL / MariaDB (InnoDB engine, foreign keys, row-level `FOR UPDATE` transaction locks)
- **Frontend**: Bootstrap 5.3.3, Bootstrap Icons 1.11.3, Chart.js 4.4.1, Native JavaScript & Fetch API
- **Design Language**: Modern ERP aesthetic with Navy Blue primary (`#0f172a`), professional blue accents (`#2563eb`), subtle shadows, rounded cards, responsive collapsible sidebar, and live IST clock.
- **Environment**: Windows 11, XAMPP (Apache & MySQL)

---

## 3. Architecture & Stock Calculation Engine

### The Auditable Single Source of Truth
The inventory calculation is powered by `includes/StockEngine.php`, following the exact mathematical formula:

$$\text{Current Stock} = \text{Opening} + \text{Stock In} - \text{Sales} - \text{Office Issues} - \text{Repair Usage} - \text{Damaged} - \text{Other Stock Out} + \text{Reusable Returns} \pm \text{Adjustments}$$

### Core Guarantees:
1. **Zero Negative Stock**: Negative balances are strictly prevented at both client-side and server-side. If a requested issue exceeds available stock, an `UnderflowException` is thrown, aborting the transaction.
2. **Atomic Row-Level Locking**: Stock balance records are locked with `SELECT ... FOR UPDATE` inside active database transactions, preventing concurrent overselling and race conditions.
3. **Multi-Unit Resolution**: Automatic packaging conversion (e.g., 1 Box = 10 Keyboards; 2 boxes received = +20 base pieces).
4. **Permanent Audit Trail**: Every movement records Previous Stock, Quantity In/Out, New Stock, Attributed Engineer, Logged-in User, Reference Number, and Remarks in `stock_transactions`.
5. **Reconciliation Mechanism**: Administrative audit tool compares live balance snapshots with the mathematical sum of the ledger, detecting and automatically repairing any discrepancies.

---

## 4. Default System Credentials

| Role | Username | Password | Full Name / Description |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin` | `Admin@123` | Full access to all 18 modules, settings, users & audit logs |
| **Engineer 1** | `rahul` | `Rahul@123` | Rahul Sharma (Field Engineer, Stock Out, Personal Sales) |
| **Engineer 2** | `amit` | `Amit@123` | Amit Verma (Field Engineer, Office & Client Issues) |
| **Shop Staff** | `staff` | `Staff@123` | Store Operations, Stock In, Products, Reports |

*Note: The login page includes convenient one-click demo credentials buttons for immediate evaluation.*

---

## 5. Local XAMPP Setup & Application URLs

### Prerequisites:
1. Start **Apache** and **MySQL** from XAMPP Control Panel.
2. Ensure the project is located at: `C:\xampp\htdocs\shreeram_inventory` (or `C:\xampp1\htdocs\shreeram_inventory`).

### Database Installation:
The database schema and seeds are located in the `database/` directory:
- `database/install.sql`: Complete DDL schema creating all 23 InnoDB tables, foreign keys, and indexes.
- `database/seed.sql`: Initial master seed data (users, engineers, categories, brands, units, suppliers, customers, offices, starter products, and settings).

If running via command line:
```bash
mysql -u root -e "source C:/xampp1/htdocs/shreeram_inventory/database/install.sql;"
mysql -u root -e "source C:/xampp1/htdocs/shreeram_inventory/database/seed.sql;"
```

### URLs:
- **ERP Application**: [http://localhost/shreeram_inventory/](http://localhost/shreeram_inventory/)
- **phpMyAdmin**: [http://localhost/phpmyadmin/](http://localhost/phpmyadmin/)

---

## 6. Directory Structure

```
shreeram_inventory/
├── index.php                 # Entry point routing to dashboard or login
├── login.php                 # Secure login portal with password_verify & demo accounts
├── logout.php                # Session destruction with audit trail
├── dashboard.php             # Executive & Engineer KPI analytics with Chart.js
│
├── config/
│   ├── database.php          # Database PDO connection singleton (UTF-8, IST timezone)
│   ├── constants.php         # Application constants, roles, and movement types
│   └── app.php               # Bootstrap, secure session settings & timezone
│
├── includes/
│   ├── header.php            # HTML layout header, Bootstrap 5 & Chart.js
│   ├── sidebar.php           # Persistent collapsible navigation (18 modules)
│   ├── navbar.php            # Topbar with live IST clock, alerts & profile
│   ├── footer.php            # Footer and script bundles
│   ├── auth_check.php        # Role-based access control (RBAC) & session guard
│   ├── functions.php         # Indian Rupee formatting, XSS escaping, notifications
│   ├── csrf.php              # CSRF token generator & validator
│   └── StockEngine.php       # Atomic inventory engine & auditable stock ledger
│
├── modules/
│   ├── products/             # Product master, SKU validation, stock history ledger
│   ├── categories/           # Category master with live product counts
│   ├── stock_in/             # Dedicated Stock In receipts ledger
│   ├── stock_out/            # Stock Out vouchers with mandatory engineer attribution
│   ├── inventory/            # Current stock, physical adjustments, and reconciliation
│   ├── purchases/            # Multi-product purchase orders & supplier invoices
│   ├── sales/                # Multi-product POS sales invoices & printable bills
│   ├── engineers/            # Engineer directory, login management & performance
│   ├── suppliers/            # Vendor directory, procurement totals & balances
│   ├── customers/            # Customer master & receivables
│   ├── offices/              # Corporate clients & AMC contract records
│   ├── returns/              # Reusable vs damaged return processing
│   ├── reports/              # 19 comprehensive business reports with CSV export
│   ├── users/                # Administrative user management & role control
│   └── settings/             # Shop branding, thresholds, audit logs & SQL backup
│
├── api/
│   └── get_product_stock.php # Real-time AJAX stock & price lookup endpoint
│
├── assets/
│   ├── css/erp.css           # Custom ERP design system & print styles
│   └── js/erp.js             # Sidebar persistence, live clock & table search
│
├── database/
│   ├── install.sql           # Complete MySQL database creation script
│   └── seed.sql              # Initial system seeds and starter catalog
│
└── tests/
    └── run_tests.php         # Automated test suite (All 16 mandatory test cases)
```

---

## 7. Automated Test Suite (16 Mandatory Test Cases)

To verify the complete business logic and inventory engine, run the automated test suite directly via PHP CLI:

```bash
php tests/run_tests.php
```

Or view it through your browser (when logged in as Admin):
`http://localhost/shreeram_inventory/tests/run_tests.php`

### Test Verification Summary:
- **TEST 01**: Opening stock calculation (10 keyboards added -> 10 available) — **PASS**
- **TEST 02**: Purchase entry increment (10 purchased -> 20 available) — **PASS**
- **TEST 03**: Engineer Rahul sale attribution (2 keyboards sold -> 18 available) — **PASS**
- **TEST 04**: Engineer Amit office issue (3 keyboards issued to client -> 15 available) — **PASS**
- **TEST 05**: Reusable return (+1 reusable keyboard -> 16 available) — **PASS**
- **TEST 06**: Damaged component quarantine (1 damaged keyboard -> 15 available, 1 damaged) — **PASS**
- **TEST 07**: Negative stock prevention on oversell attempt (Reject 20 qty request) — **PASS**
- **TEST 08**: Rahul's performance report verification (2 keyboards sale appears) — **PASS**
- **TEST 09**: Amit's office report separated from sales (3 office issue distinct) — **PASS**
- **TEST 10**: Role-based access control (Engineer blocked from Admin pages) — **PASS**
- **TEST 11**: Duplicate form submission prevention — **PASS**
- **TEST 12**: ACID atomic transaction rollback upon error — **PASS**
- **TEST 13**: Mathematical reconciliation of ledger against snapshot balance — **PASS**
- **TEST 14**: Custom date range reporting filter accuracy — **PASS**
- **TEST 15**: Multi-unit packaging conversion (2 boxes of 10 = +20 base units) — **PASS**
- **TEST 16**: Concurrent stock-out protection (Row locks & non-negative guard) — **PASS**

---

## 8. Backup and Restore Guide

### Exporting Backup:
1. Log in as **Administrator**.
2. Go to **Settings** (`modules/settings/index.php`).
3. Click **"Download Database Backup (.SQL)"**.
4. The system instantaneously generates a complete SQL dump with `DROP TABLE IF EXISTS` and row-level inserts.

### Restoring Backup:
1. Open **phpMyAdmin** at `http://localhost/phpmyadmin/`.
2. Select or create database `shreeram_inventory`.
3. Click the **Import** tab.
4. Browse to your `.sql` backup file and click **Go**.
