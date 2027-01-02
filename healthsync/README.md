# HealthSync (Live PHP + MariaDB App)

**Stack:** HTML5, CSS3, Vanilla JavaScript (ES6+), Vanilla PHP 8.2 + PDO (raw prepared SQL, no ORM), MariaDB / MySQL (XAMPP).

> Note: `Site/frontend/` is only the static `localStorage` preview deployment. Run `healthsync/` for the live database-backed application.

## XAMPP + MariaDB Setup

1. Copy the `healthsync/` folder into your XAMPP `htdocs/` directory (`htdocs/healthsync`).
2. Start **Apache** and **MySQL/MariaDB** from the XAMPP Control Panel.
3. Open **phpMyAdmin** (`http://localhost/phpmyadmin`) and import `Site/DB/HealthSync_db_1.sql` — this creates the `healthsync` database with 19 strict-3NF tables, 2 derived-attribute views (`v_user_age`, `v_order_totals`), and Dhaka seed data.
4. Verify the database credentials in `healthsync/api/db.php` (defaults: host `localhost`, database `healthsync`, user `root`, empty password `''`).
5. Open `http://localhost/healthsync/` in your browser.

## Demo Accounts

There are 6 one-click demo buttons on the sign-in page (or type any seeded email with any non-empty password):

| Role | Name | Email |
|---|---|---|
| Patient | Rafiqul Islam | `rafiqul.islam@gmail.com` |
| Doctor | Dr. Mahbubur Rahman | `dr.mahbub@healthsync.bd` |
| Admin | Tanvir Ahmed | `tanvir.admin@healthsync.bd` |
| Delivery Rider | Rahim Mia | `rahim.rider@healthsync.bd` |
| Lab Collector | Sajib Hossain | `sajib.lab@healthsync.bd` |
| Unverified Doctor | Dr. Arifur Rashid | `dr.arifur@healthsync.bd` |

## Screens & Files

Every role also has a Profile screen, and multi-role users (`Tanvir Ahmed`, `Dr. Mahbubur Rahman`) can switch active roles from the sidebar or Profile page.

| Role | Screens |
|---|---|
| Patient | Home with refill reminders, doctor search & booking, appointments, health record (add/remove entries), prescriptions, medicines with cheaper generics, cart & Rx-validated checkout, orders, home lab tests |
| Doctor | Appointments, patient record, write prescription (allergy & duplicate-generic warnings), issued prescriptions with status, add/edit chambers |
| Admin | Analytics dashboard, orders & rider assignment, lab bookings & reports, inventory & expiry alerts, catalog (medicines, generic drugs, lab tests), prescription safety review, doctor verification |
| Field staff | Assigned deliveries or sample collections, status updates, availability toggle |

- `index.html` — app shell (`?v=12` cache-busting)
- `api/*.php` — PDO endpoints (`db.php`, `auth.php`, `users.php`, `appointments.php`, `medicines.php`, `prescriptions.php`, `orders.php`, `labs.php`, `admin.php`)
- `js/api.js` — `fetch()` data layer talking to `api/*.php`
- `js/app.js` — screens, router, modals, and actions
- `js/ux.js` — icons, page hints, home shortcuts, step indicators, and illustrations
- `css/style.css` — light/dark responsive styles
- `fonts/` — Inter, bundled so it works offline

Icons are [Solar](https://icon-sets.iconify.design/solar/) by 480 Design, CC BY 4.0.

Font is [Inter](https://rsms.me/inter/) (SIL Open Font License).
