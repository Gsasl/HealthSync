# HealthSync — Integrated Healthcare & E-Pharmacy Platform

**Course:** CSE370 — Database Systems (Fall 2026)  
**Stack:** HTML5, CSS3, Vanilla JavaScript (ES6+), Vanilla PHP 8.2 + PDO (Raw SQL, No ORM), MariaDB / MySQL (InnoDB)  
**Live Local App:** `healthsync/` (Apache + MariaDB via XAMPP)  
**Database & Diagrams:** `Site/DB/` (`HealthSync_db_1.sql`, `EER_HealthSync.drawio.xml`, `healthSync_Schema.xml`)  
**Google Drive Archive (EER, Schema & Code):** https://drive.google.com/drive/folders/1NB7D9srGpMi8bkkfoDgNKgiScC3J7H9V

---

## 1. Introduction

HealthSync is an all-in-one digital healthcare and e-pharmacy web platform built for CSE370 (Database Systems) to connect patients, doctors, pharmacy staff, and home diagnostic services in a single system.

* **The Idea:** Instead of using separate apps for booking doctors, keeping medical history, buying medicines, and getting lab tests, HealthSync manages the entire care journey under one shared database.
* **Who Uses It (Four Overlapping Roles):**
  * **Patients:** Find verified doctors, book visits, maintain health records, order medicines, and book home lab tests.
  * **Doctors:** View booked patients' medical history, manage chamber schedules, and issue electronic prescriptions.
  * **Admins:** Verify doctor credentials, manage medicine stock and pricing, assign field staff, review unsafe prescriptions, and monitor live analytics.
  * **Field Staff:** Delivery riders who fulfill medicine orders and lab collectors who pick up home samples.
  * *Flexible Roles:* A single account can hold multiple roles simultaneously (for example, a Doctor or Admin can also switch into a Patient view).
* **Key Safeguards Built In:**
  * **No Double-Booking:** Occupied appointment slots are blocked at both the PHP API and database `UNIQUE` constraint levels.
  * **Prescription Safety Warnings:** Cross-table SQL checks flag patient allergies and duplicate generic drugs prescribed by different doctors.
  * **Prescription & Expiry Checks:** Restricted medicines require an active prescription, expired stock is never counted, and checkout deducts the oldest usable batch first (FEFO) inside a row-locked transaction.
* **Technical Focus (CSE370 Compliance):**
  * Built with vanilla HTML, CSS, JavaScript, and PHP (PDO) using **raw SQL only**—no frameworks and no ORMs.
  * Backed by a strictly normalized (**3NF**) MariaDB database with **19 InnoDB tables**, **27 foreign keys**, **2 SQL views** (`v_user_age`, `v_order_totals`), full CRUD (`GET`, `POST`, `PATCH`, `DELETE`), and **6 multi-table ACID transactions**.

---

## 2. Team & Contribution Distribution

| Member | Primary Ownership | Database Tables & Views | Backend Endpoints |
| :--- | :--- | :--- | :--- |
| **Member G** | Core Architecture, Auth, Doctor Scheduling & Patient Health Records | `User`, `Admin`, `Doctor`, `Field_Staff`, `Patient`, `Chamber_Location`, `Chamber`, `Appointment`, `Patient_History`, `v_user_age` | `api/db.php` (core), `api/auth.php`, `api/users.php`, `api/appointments.php` |
| **Member S** | Prescriptions, Clinical Safety Engine, E-Pharmacy & FEFO Inventory | `Generic_Drug`, `Medicine`, `Medicine_Batch`, `Prescription`, `Prescription_Medicine`, `Order`, `Order_Items`, `v_order_totals` | `api/prescriptions.php`, `api/medicines.php`, `api/orders.php`, `check_rx_warnings()` in `api/db.php` |
| **Member I** | Home Diagnostic Labs, Admin SQL Analytics, Verification Governance & UX Layer | `Lab_Test`, `Lab_Booking`, `Lab_Booking_Tests`, Schema/EER Constraints & Seed Dataset | `api/labs.php`, `api/admin.php`, Field-Staff `UNION` scoping in `api/users.php` |

### Project Features (3 Per Member)

* **Member G**
  1. **Overlapping Role Authentication & Profile Management:** Patient/Doctor registration with `password_hash()`, session regeneration, one-click demo sign-in, and live multi-role switching (`Admin`, `Doctor`, `Field_Staff`, `Patient`).
  2. **Verified Doctor Search, Weak-Entity Chambers & Slot Booking:** Filter verified doctors by specialization, hospital, and fee; manage chambers (`Chamber_Location` + `Chamber`); parse 30-minute visiting slots; prevent double-booking (`uq_chamber_slot` / HTTP `409`) and self-booking.
  3. **Unified Health Record & Role-Scoped Privacy:** Full CRUD on `Patient_History` (`Allergy`, `Chronic_Condition`, `Past_Surgery`, `Medication_History`, `External_Report`, including ownership-checked `DELETE`), dynamic age via `v_user_age`, and server-side NID/contact masking.
* **Member S**
  1. **BMDC-Verified Prescribing & Clinical Safety Engine:** Restrict prescribing to verified doctors (`is_verified = 1`), issue multi-medicine prescriptions atomically, and flag patient allergies and cross-doctor duplicate generics (`check_rx_warnings()`).
  2. **Expiry-Aware Pharmacy Inventory & Catalog Management:** Exclude expired batches (`expiry_date >= CURDATE()`), highlight emergency low-stock and 60-day expiry alerts, show cheaper generic alternatives, and manage generics, brands, batches, and unit prices.
  3. **Rx-Gated Checkout, FEFO Deduction & Delivery State Machine:** Validate active prescriptions, lock batches via `SELECT ... FOR UPDATE`, snapshot unit prices into `Order_Items`, deduct stock oldest-expiry-first, compute totals via `v_order_totals`, and enforce rider transitions (`Verified -> Dispatched -> Delivered`).
* **Member I**
  1. **Home Diagnostic Lab Booking & Report Delivery:** Multi-test home collection bookings with snapshotted `booked_price`, collector assignment (`Lab_Collector` check), collector state machine (`Assigned -> Collected -> Processing`), and HTTPS-validated `report_url` attachment (`Report_Ready`).
  2. **Live 6-Query Admin Analytics Dashboard:** Real-time SQL reporting for non-cancelled medicine revenue, active lab bookings, monthly revenue trends, 4-table top-selling drug categories, completed consultations per doctor, high-value patients, and operational work queues.
  3. **BMDC Doctor Verification, Field Staff Governance & UX Layer:** Admin approval/revocation of doctor credentials (`Doctor.is_verified`), field staff availability toggles (`Field_Staff.is_available`), and the responsive offline-ready UX layer (`js/ux.js`, Solar icons, bundled Inter font, light/dark themes).

---

## 3. Repository Structure

```text
HealthSync/
├── README.md                          # Project overview, normalization & setup guide
├── LICENSE                            # License
├── healthsync/                        # LIVE CSE370 APP (deploy this folder to XAMPP htdocs/)
│   ├── index.html                     # Single-page app shell
│   ├── README.md                      # XAMPP + MariaDB quick-start notes
│   ├── api/                           # 9 vanilla PHP 8.2 + PDO endpoints (No ORM)
│   │   ├── db.php                     # PDO singleton, error mapping, RBAC, check_rx_warnings()
│   │   ├── auth.php                   # Login, register (ACID), demo login, role switch, logout
│   │   ├── users.php                  # v_user_age, privacy scoping, profile, history CRUD, chambers
│   │   ├── appointments.php           # Slot checks, double-booking guard, status updates
│   │   ├── prescriptions.php          # Verified prescribing (ACID), safety warnings, status
│   │   ├── medicines.php              # Expiry-filtered stock, batches, pricing, catalog
│   │   ├── orders.php                 # v_order_totals, FOR UPDATE FEFO checkout, rider states
│   │   ├── labs.php                   # Home lab booking (ACID), collector states, report links
│   │   └── admin.php                  # 6-query analytics dashboard, verify_doctor, availability
│   ├── css/style.css                  # Responsive desktop/tablet/mobile styles + dark mode
│   ├── fonts/Inter-var.woff2          # Bundled offline Inter typeface
│   └── js/
│       ├── api.js                     # fetch() client talking to api/*.php
│       ├── app.js                     # Hash router, role screens, modals & forms
│       └── ux.js                      # Icons, step bars, quick tiles & SVG illustrations
├── Site/
│   ├── DB/
│   │   ├── HealthSync_db_1.sql        # Strict-3NF DDL (19 InnoDB tables, 2 views) + Dhaka seed data
│   │   ├── EER_HealthSync.drawio.xml  # Conceptual EER diagram (open in diagrams.net)
│   │   └── healthSync_Schema.xml      # Relational schema diagram (open in diagrams.net)
│   └── frontend/                      # Standalone static preview build (Cloudflare Workers)
└── wrangler.jsonc                     # Static preview deployment config
```

> **Evaluator Note:** Run **`healthsync/`** on XAMPP + MariaDB for full PHP/PDO database evaluation. `Site/frontend/` is only a standalone static preview and is not connected to MariaDB.

---

## 4. Database Design & Normalization Summary

* **1NF (Atomic Values):** Composite `User.full_name` splits into `first_name` and `last_name`; the five multivalued `Patient_History` attributes in the EER diagram are consolidated into atomic rows in `Patient_History (history_id, history_type, description, patient_id)`.
* **2NF (No Partial Dependencies):** All 14 single-key tables trivially satisfy 2NF; across all 5 composite-key tables (`Chamber`, `Medicine_Batch`, `Prescription_Medicine`, `Order_Items`, `Lab_Booking_Tests`), every non-key attribute depends on the full composite key.
* **3NF (No Transitive Dependencies):**
  * `Chamber_Location (chamber_name, location)` removes `chamber_name -> location` from `Chamber`.
  * `Generic_Drug (generic_name, category, requires_prescription, is_emergency)` removes `generic_name -> ...` from `Medicine`.
  * Derived attributes (`age`, `total_amount`) are computed dynamically via SQL views `v_user_age` and `v_order_totals`, while `Order_Items.price` and `Lab_Booking_Tests.booked_price` snapshot historical transaction prices.

---

## 5. Local Setup (XAMPP + MariaDB)

1. Start **Apache** (port `80`) and **MySQL / MariaDB** (port `3306`) in the XAMPP Control Panel.
2. Copy the `healthsync/` folder into `<XAMPP_ROOT>/htdocs/healthsync/`.
3. Open `http://localhost/phpmyadmin/`, click **Import**, select `Site/DB/HealthSync_db_1.sql`, and click **Import** (automatically creates the `healthsync` database with 19 InnoDB tables, 2 views, and realistic Dhaka seed data).
4. Verify credentials in `healthsync/api/db.php` (defaults: `localhost`, DB `healthsync`, user `root`, empty password).
5. Open `http://localhost/healthsync/` in your browser.

### One-Click Demo Accounts

| Button | User ID | Role(s) | Key Workflows to Test |
| :--- | :---: | :--- | :--- |
| **Patient** | `14` | `Patient` | Upcoming appointment, refill reminders, health record CRUD, cheaper generics, Rx-gated FEFO checkout, home labs |
| **Doctor** | `8` | `Doctor`, `Patient` | Overlapping role switch, patient history, live Aspirin allergy warning, weak-entity chamber management |
| **Admin** | `1` | `Admin`, `Patient` | 6-query SQL analytics dashboard, Safety Review alerts, expired batch exclusion, order/lab assignment, BMDC verification |
| **Delivery rider** | `3` | `Field_Staff` (`Delivery_Rider`) | Strict delivery transitions (`Verified -> Dispatched -> Delivered`), availability toggle |
| **Lab collector** | `6` | `Field_Staff` (`Lab_Collector`) | Strict collection transitions (`Assigned -> Collected -> Processing`) |
| **Unverified doctor** | `13` | `Doctor` (`is_verified = 0`) | Hidden from patient search and blocked from prescribing (`403`) until verified by Admin |

---

## 6. Verification Status

The live XAMPP deployment was verified end-to-end across all 6 stages:
* **Static & Schema Checks:** 0 PHP syntax errors across all 9 `api/*.php` files; valid XML in both Draw.io diagrams; 19 InnoDB tables, 27 FKs, 6 unique indexes, and 2 views verified in `information_schema`.
* **HTTP / ACID Integration:** 37/37 automated assertions passing across `GET`, `POST`, `PATCH`, and `DELETE` (including FEFO multi-batch deduction, transaction rollbacks, RBAC/IDOR `401`/`403` guards, `409` double-booking blocks, historical price immutability, and SQL injection parameterization).
* **Browser E2E:** All 6 demo roles, sidebar routes, mobile (`390×844`) bottom tabs, and light/dark theme switching verified in headless Chrome with 0 console or network errors.

---

## 7. Conclusion

HealthSync fulfills the core objectives of CSE370 (Database Systems) by translating a real-world, multi-role healthcare scenario into a conceptual EER model, a strict 3NF relational schema, an InnoDB MariaDB database with views and integrity constraints, and a zero-ORM PHP PDO application. Dividing work vertically across all three team members ensured balanced ownership of database design, raw SQL backend logic, and frontend user workflows.

During development, AI tools were used selectively to assist with repetitive scaffolding, code verification, and bug checking. To ensure thorough comprehension of the system, the team consolidated the overall architecture using The Odin Project and technical walkthroughs, building hands-on experience in practical implementation, standard development practices, and systematic debugging.

---

## 8. References

Andersson, R. (n.d.). *Inter typeface* [Font software]. https://rsms.me/inter/

Elmasri, R., & Navathe, S. B. (2016). *Fundamentals of database systems* (7th ed.). Pearson.

480 Design. (n.d.). *Solar icon set* [Icon library]. Iconify. https://icon-sets.iconify.design/solar/

HealthSync Project Team. (2026a). *HealthSync* [Computer software]. GitHub. https://github.com/Gsasl/HealthSync

HealthSync Project Team. (2026b). *HealthSync: EER diagram, relational schema, and source code* [Google Drive folder]. Google Drive. https://drive.google.com/drive/folders/1NB7D9srGpMi8bkkfoDgNKgiScC3J7H9V

JGraph Ltd. (n.d.). *draw.io (diagrams.net)* [Computer software]. https://www.diagrams.net/

MariaDB Foundation. (n.d.). *MariaDB knowledge base: InnoDB, views, and transactions*. https://mariadb.com/kb/en/

PHP Documentation Group. (n.d.). *PHP manual: PHP Data Objects (PDO)*. The PHP Group. https://www.php.net/manual/en/book.pdo.php

Silberschatz, A., Korth, H. F., & Sudarshan, S. (2020). *Database system concepts* (7th ed.). McGraw-Hill Education.

The Odin Project. (n.d.-a). *Foundations course*. https://www.theodinproject.com/paths/foundations/courses/foundations

The Odin Project. (n.d.-b). *Full stack JavaScript*. https://www.theodinproject.com/paths/full-stack-javascript

The Odin Project. (n.d.-c). *Intermediate HTML and CSS*. https://www.theodinproject.com/paths/full-stack-javascript/courses/intermediate-html-and-css
