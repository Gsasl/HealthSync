# HealthSync: backend and viva guide

This guide explains how the backend works, line by line where it matters, so every member can explain and change their part during the viva.

**How to use it:** read sections 1–4 together as a group. Then each person studies their own feature (section 5), runs the practice queries (section 9), and does the live-change drills (section 10) **by hand**. Reading isn't enough: examiners usually ask you to change something live.

---

## 1. Running it

1. Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.
2. Put the repo in `C:\xampp\htdocs\HealthSync` (Apache only serves files from `htdocs`).
3. Import the database: phpMyAdmin (`http://localhost/phpmyadmin`) → house icon → **Import** → `Site/DB/HealthSync_db_1.sql` → **Import**. You should see *"44 queries executed"*.
   Re-importing **wipes everything** and starts again from the seed data. Use it to reset before a demo.
4. Open **http://localhost/HealthSync/Site/frontend/**
   Don't double-click `index.html` anymore. The page has to come from Apache, or the PHP can't run.

**Demo logins.** Every seed user's password is `demo123`. You can also use the one-tap buttons.

| Role | Email |
|---|---|
| Patient | rafiqul.islam@gmail.com |
| Doctor | dr.mahbub@healthsync.bd |
| Admin | tanvir.admin@healthsync.bd |
| Delivery rider | rahim.rider@healthsync.bd |
| Lab collector | sajib.lab@healthsync.bd |
| Unverified doctor | dr.arifur@healthsync.bd |

If MySQL isn't running, the site shows *"Cannot reach MySQL. Start it in the XAMPP Control Panel."*
If the database isn't imported, it shows *"Database healthsync not found."*

---

## 2. The big picture

```
 Browser                                     Apache + PHP                     MySQL (MariaDB)
 ┌───────────────────────┐   POST JSON   ┌──────────────────────┐   SQL    ┌──────────────────┐
 │ app.js  (screens)     │ ────────────▶ │ backend/<feature>.php │ ───────▶ │ healthsync       │
 │   ↓ calls API.xxx()   │               │   require 'db.php'    │          │ 19 tables        │
 │ api.js  (data layer)  │ ◀──────────── │   switch ($action)    │ ◀─────── │ 2 views          │
 └───────────────────────┘   JSON answer └──────────────────────┘   rows   └──────────────────┘
```

- **`Site/frontend/js/app.js`** draws the screens. It never talks to the server itself. It calls functions like `API.book(...)`.
- **`Site/frontend/js/api.js`** is the only file that talks to the server. Each `API` function sends one request: `POST backend/<file>.php?action=<name>` with a JSON body.
- **`Site/backend/<file>.php`** reads the action, runs the SQL for it and answers with JSON. Errors come back as `{"error": "..."}` and the screen shows them as a red toast.
- **No ORM.** Every query is plain SQL written by us, run with `mysqli` prepared statements.

### One request, traced from end to end: booking an appointment

1. The patient picks a slot and clicks **Confirm booking**. `app.js` calls
   `API.book({ patient_id, doctor_id: 8, chamber_no: 1, appointment_date: '2026-12-23', time_slot: '5:30 PM' })`
2. `api.js` → `post('appointments', 'book', row)` → `send()` sends
   `POST ../backend/appointments.php?action=book` with that object as JSON.
3. `appointments.php` runs `require 'db.php'`. That file connects to MySQL, starts the session, reads `$action = 'book'` and `$in = {...}`, and checks that someone is signed in.
4. `case 'book':` runs:
   - `need_role('Patient')`: are you in the `Patient` table?
   - Is the date today or later? (PHP check)
   - `SELECT is_verified FROM Doctor WHERE user_id = ?`: is the doctor verified? (PHP check)
   - `INSERT INTO Appointment (...) VALUES (?, ?, ?, ?, ?)`, with **`patient_id = me()`**, the id from the session. The browser's `patient_id` is **ignored**, so nobody can book for someone else.
   - If MySQL throws **error 1062** (duplicate entry for `uq_chamber_slot`), PHP turns it into *"That slot is already taken."*
5. PHP sends back `{"appointment_id": 17}`. `api.js` clears its cache, and `app.js` redraws the screen and shows "Appointment booked".

If you can explain these 5 steps, you can explain every feature. They all work the same way.

---

## 3. Who owns what (suggested split)

Each person owns **one PHP file**: the screens it powers, every SQL query in it, and the rules it checks. Agree on this as a group. If you're 3 people, one person takes both Labs and Auth.

| Part | File | Screens | SQL ideas to be ready for |
|---|---|---|---|
| **A. Appointments** | `Site/backend/appointments.php` | Find a doctor, booking, my appointments, doctor's appointments and chambers, admin doctor verification | JOIN across 4 tables, composite UNIQUE key, weak entity (Chamber), INSERT…SELECT with MAX()+1 |
| **B. Pharmacy & orders** | `Site/backend/pharmacy.php` | Medicines, cart and checkout, my orders, admin orders, inventory, catalog, rider deliveries | LEFT JOIN + GROUP BY + SUM, **transaction**, `SELECT … FOR UPDATE`, view `v_order_totals`, first-expiry-first-out stock |
| **C. Records & prescriptions** | `Site/backend/records.php` | Health record, prescriptions, doctor writes a prescription, safety review | M:N bridge table, transaction, `EXISTS` subqueries for who-may-see-what, view `v_user_age` |
| **D. Labs + sign-in** | `Site/backend/labs.php` + `Site/backend/auth.php` | Home lab tests, admin lab bookings, collector jobs, sign in, sign up, profile | INSERT…SELECT (price snapshot), password hashing, sessions, transaction on sign-up, LEFT JOIN for overlapping roles |
| **B or D. Analytics** (feature 13) | `Site/backend/analytics.php` | Admin dashboard | GROUP BY + SUM/COUNT, 4-table JOIN, a subquery with ORDER BY … LIMIT, aggregating over a view |
| **Everyone** | `Site/backend/db.php`, `Site/frontend/js/api.js` | everything | prepared statements, error codes, strict mode |

---

## 4. The shared files, explained

### `Site/backend/db.php`, which every feature file `require`s first

| Line(s) | What it does | Why (viva answer) |
|---|---|---|
| `const DB_HOST … DB_NAME` | connection settings | change these on the real server (craftik.bd) |
| `date_default_timezone_set('Asia/Dhaka')` | PHP's clock | XAMPP's PHP defaults to **Europe/Berlin**, which would make "today" wrong |
| `session_start()` | turns on PHP sessions | after login, `$_SESSION['user_id']` remembers who you are. The browser only holds a random session cookie, never your id |
| `set_exception_handler(...)` | turns every error into JSON | turns MySQL error codes into readable messages: 1062 duplicate, 1451/1452 foreign key, 4025 CHECK, 1265/1292 bad value |
| `mysqli_report(... STRICT)` | every SQL error throws an exception | so errors can't be silently ignored |
| `SET SESSION sql_mode = 'STRICT_ALL_TABLES,…'` | strict mode | **we found that XAMPP's MariaDB isn't strict.** Without this, `payment_method = 'Bitcoin'` (not in the ENUM) would be saved as `''` with only a warning. With it, MySQL rejects it |
| `SET time_zone = '+06:00'` | MySQL's clock | so `CURDATE()` is Bangladesh's date |
| `select()`, `select_one()` | run a SELECT with `?` placeholders | also turns DECIMAL (money) into numbers. MySQL sends DECIMAL as text, and JavaScript would *join* `"12" + "50"` into `"1250"` |
| `run_sql()` | INSERT/UPDATE/DELETE, returns rows changed | "rows changed = 0" is how we notice "not yours" or "already done" |
| `new_id()` | `$db->insert_id` | the AUTO_INCREMENT id MySQL **actually** gave. Never use `MAX(id)+1`: two people could get the same number, and ids can have gaps |
| `me()` | the signed-in user's id, or a 401 error | the one source of "who is asking". We never trust an id sent by the browser |
| `has_role()` / `need_role()` | `SELECT 1 FROM Admin WHERE user_id = ?` | a user's role is "which role tables have their id" (overlapping specialization) |
| `duplicate_key()` | reads the key name out of a 1062 error | gives specific messages like "That email is already registered." |
| last line | `if (!in_array($action, ['login','register','logout'])) me();` | every action except those three needs you to be signed in |

**Prepared statements stop SQL injection.** Compare:
```php
// DANGEROUS: never do this
$db->query("SELECT * FROM `User` WHERE email = '$email'");
// typing   ' OR '1'='1   as the email turns it into  WHERE email = '' OR '1'='1'  (every user!)

// SAFE: what we do everywhere
select("SELECT * FROM `User` WHERE email = ?", [$email]);
// the SQL and the value travel separately; the value can never become SQL
```

### `Site/frontend/js/api.js`

- `send(file, action, data)` makes the HTTP request. It's **synchronous** (`xhr.open(..., false)`), because Ifty's screens expect answers straight away. That let us connect the backend without rewriting `app.js`. Browsers print a deprecation warning for synchronous requests. The proper upgrade would be `fetch()` + `async/await` everywhere in `app.js`.
- `get()` caches read results until the next change (`post()`) or the next page switch, so one screen asks for each list only once.
- A **401** answer means your PHP session ended, so it clears the saved login and reloads to the sign-in screen.
- Some functions still take a `patient_id` or `doctor_id` argument they don't use. That's on purpose: `app.js` still passes them, but **the server uses the session id instead.**

### Small changes in `app.js`
- Login now sends the **password** (before, it only sent the email).
- Demo buttons log in for real with `demo123` (before, they skipped the password).
- Sign out also ends the PHP session (`API.logout()`).
- The profile page reads its role rows through `API.roleRow()` instead of the old in-browser data.
- `index.html` no longer loads `data.js`, because the data now comes from MySQL.

---

## 5. Every action, feature by feature

**Read the PHP file next to this section.** Each `case` has comments that explain it.

### A. `appointments.php`

| Action | SQL idea | Rules |
|---|---|---|
| `doctors` | `Doctor JOIN User`, because the name lives in `User` (a Doctor **is a** User) | none |
| `chambers` | `Chamber JOIN Chamber_Location` (the address is stored once, for 3NF) | none |
| `appointments` | `SELECT … WHERE patient_id = ? OR doctor_id = ? OR EXISTS (admin)` | who sees which doctor is health information, so you get **only your own** appointments (admins get all) |
| `takenSlots` | `SELECT time_slot … WHERE doctor_id = ? AND chamber_no = ? AND appointment_date = ?` | the booking form learns *which* times are taken, never *by whom*. Cancelled rows count too, because the UNIQUE key still includes them |
| `book` | `INSERT INTO Appointment` | PHP: patient only, date not in the past, doctor verified. **DB: `UNIQUE (doctor_id, chamber_no, appointment_date, time_slot)`** |
| `setAppointment` | `UPDATE … WHERE appointment_id = ? AND patient_id = ? AND status = 'Scheduled'` | one WHERE does three checks: right appointment, it's yours, still Scheduled. 0 rows changed → error |
| `saveChamber` | add the location if it's new, then `UPDATE` or `INSERT … SELECT COALESCE(MAX(chamber_no),0)+1` | Chamber is a **weak entity** (double box in our EER): its key is `(doctor_id, chamber_no)`, numbered 1, 2, 3 per doctor |
| `verifyDoctor` | `UPDATE Doctor SET is_verified = ?` | admin only |

### B. `pharmacy.php`

`medicines`, the most important read query to understand:
```sql
SELECT m.*, g.category, g.requires_prescription, g.is_emergency,
       COALESCE(SUM(b.stock_qty), 0) AS stock
FROM Medicine m
JOIN Generic_Drug g ON g.generic_name = m.generic_name
LEFT JOIN Medicine_Batch b ON b.medicine_id = m.medicine_id AND b.expiry_date >= CURDATE()
GROUP BY m.medicine_id, g.generic_name
```
- `JOIN Generic_Drug`: whether a prescription is needed is a property of the **generic** drug, not the brand (3NF: it depends on `generic_name`).
- `LEFT JOIN` (not `JOIN`): a medicine with **no** valid batch still appears, with stock 0. A plain JOIN would hide it.
- The expiry check is **inside the `ON`**, not in `WHERE`. In `WHERE` it would turn the LEFT JOIN back into an inner join and hide out-of-stock medicines.
- `GROUP BY` + `SUM`: one row per medicine, adding up all its batches.

`placeOrder`, the most important write. **It's one transaction:**
```
BEGIN
  check the prescription (if given) is Active and yours   ← FOR UPDATE: locked until COMMIT
  for each cart line:
      read price + requires_prescription from the DB   ← never trust the browser's price
      SELECT batches ... ORDER BY expiry_date FOR UPDATE   ← lock the stock rows
      enough stock?  needs Rx and Rx includes it?  already bought with this Rx?
  INSERT INTO `Order`             (status gets DEFAULT 'Pending')
  INSERT INTO Order_Items ...     (price copied in: old orders keep old prices)
  UPDATE Medicine_Batch SET stock_qty = stock_qty - ?   (oldest expiry first = FEFO)
COMMIT          — any error anywhere → ROLLBACK, nothing changes
```
- **Why a transaction:** the order, its items and the stock change must all happen or none of them. Without it, a crash halfway could leave an order with no items, or stock taken with no order.
- **Why `FOR UPDATE`:** if two patients buy the last box at the same moment, the second waits until the first commits, then sees the new stock. Without the lock, both could pass the stock check.

`updateOrder`: an admin can assign a rider (PHP checks the person really is a `Delivery_Rider`, which a foreign key can't check) and change the status. A rider can only move **their own** order one step: Verified → Dispatched → Delivered.

`orders` uses the view **`v_order_totals`**, which works out `total_amount` (a derived attribute) with `SUM(quantity * price)` over `Order_Items`.

### C. `records.php`

- `can_see_patient()`: you can read a health record if you **are** the patient, **or** you're an admin, **or** you're a doctor with an appointment with that patient.
- `prescriptions` writes the same rule in SQL with `EXISTS`, so MySQL filters the rows:
  ```sql
  WHERE p.patient_id = ? OR p.doctor_id = ?
     OR EXISTS (SELECT 1 FROM Admin WHERE user_id = ?)
     OR EXISTS (SELECT 1 FROM Appointment a WHERE a.doctor_id = ? AND a.patient_id = p.patient_id)
  ```
- `issue` is a transaction: one `Prescription` row plus one `Prescription_Medicine` row per medicine. It checks the doctor is verified and has an appointment with the patient. **PRIMARY KEY (prescription_id, medicine_id)** stops the same medicine appearing twice.
- **Prescription_Medicine is the M:N bridge**: one prescription has many medicines, and one medicine is on many prescriptions. Its extra columns (`dosage`, `duration_days`) belong to the **pair**, not to either side.
- Allergy and duplicate warnings (`API.warnings` in `api.js`) only **warn**. They run in the browser and don't block.

### D. `labs.php` + `auth.php`

- `bookLab` copies the price with **INSERT … SELECT**:
  ```sql
  INSERT INTO Lab_Booking_Tests (booking_id, test_id, booked_price)
  SELECT ?, test_id, price FROM Lab_Test WHERE test_id = ?
  ```
  `booked_price` is a snapshot, so changing a test's price later doesn't change old bookings. 0 rows inserted means the test doesn't exist.
- `bookings` adds up each booking: `LEFT JOIN Lab_Booking_Tests … GROUP BY b.booking_id` with `SUM(booked_price)`.
- `updateBooking`: admin assigns a collector (PHP checks `staff_type = 'Lab_Collector'`), attaches a report (link must start with http/https, which stops `javascript:` links) and sets the status. A collector moves only their own job: Assigned → Collected → Processing.
- `login`: `SELECT password_hash … WHERE email = ?` then `password_verify()`, then `session_regenerate_id(true)`. The email match ignores case because the column's collation is `utf8mb4_unicode_ci` (the `ci` means case-insensitive).
- `register`: only **Patient** or **Doctor** (nobody can make themselves an Admin). A transaction runs `INSERT User` then `INSERT Patient/Doctor`. `password_hash()` stores a salted bcrypt hash. A new doctor gets `is_verified` DEFAULT 0.
- `users`: `LEFT JOIN` all four role tables plus `CONCAT_WS` builds each user's role list. `CONCAT_WS` skips NULLs, so a user with no row in `Admin` just doesn't get "Admin". `password_hash` is **never** sent to the browser.
  **Privacy:** what you get back depends on who you are:

  | You are | You see about other people |
  |---|---|
  | admin | everything |
  | rider / collector | name, roles, **phone and address** of patients in jobs assigned to you (found with a `UNION` of `Order` and `Lab_Booking`) |
  | anyone else | name and roles only |

  You always see your own full row. A doctor gets a patient's details from `records.php?action=patient`, which checks the doctor has an appointment with that patient.

### Analytics: `analytics.php` (feature 13)

One action, `dashboard` (admin only). **Every number on the admin dashboard is worked out by MySQL**, so the screen only draws the bars. Cancelled orders and bookings are left out everywhere with `WHERE … <> 'Cancelled'`.

| Card | SQL idea |
|---|---|
| Revenue, order count | `COUNT(*)` and `SUM(total_amount)` over the view `v_order_totals` |
| Monthly revenue | `GROUP BY DATE_FORMAT(order_date, '%Y-%m')`. An **inner query** takes the 6 newest months (`ORDER BY month DESC LIMIT 6`), then the outer query sorts them oldest first |
| Top-selling categories | `Order_Items → Order → Medicine → Generic_Drug` (4-table JOIN), then `GROUP BY g.category` with `SUM(quantity)` |
| Completed consultations | `Appointment JOIN User`, `WHERE status = 'Completed'`, `GROUP BY doctor`, `COUNT(*)` |
| High-value patients | `v_order_totals JOIN User`, `GROUP BY patient`, `SUM(total_amount)`, `ORDER BY spent DESC LIMIT 6` |

Why GROUP BY includes the name columns too (`GROUP BY a.doctor_id, u.first_name, u.last_name`): in strict SQL, every selected column must either be grouped or aggregated. MySQL 8's `ONLY_FULL_GROUP_BY` mode enforces this, and your hosting server might run MySQL 8.

We checked the SQL against the old JavaScript version of the dashboard on the seed data. All 7 numbers matched exactly.

---

## 6. Schema concepts you will be asked about

| Concept | Where in HealthSync |
|---|---|
| **Specialization / IS-A (overlapping)** | `User` → `Admin`, `Doctor`, `Field_Staff`, `Patient`. Each subclass table's primary key is also a foreign key to `User(user_id)`. **Overlapping**: one person can be in several (Tanvir is Admin + Patient, Dr. Mahbubur is Doctor + Patient) |
| **Weak entity** | `Chamber` (key `doctor_id, chamber_no`) and `Medicine_Batch` (key `medicine_id, batch_no`). Both are double boxes in our EER. They can't exist without their owner, hence `ON DELETE CASCADE` |
| **M:N relationship → bridge table** | `Prescription_Medicine`, `Order_Items`, `Lab_Booking_Tests` (composite primary keys) |
| **Derived attribute → view** | age → `v_user_age` (`TIMESTAMPDIFF(YEAR, dob, CURDATE())`), order total → `v_order_totals` |
| **Multivalued attribute → own table** | allergies, chronic conditions, surgeries, … → `Patient_History(history_type, description)` |
| **3NF decomposition** | `Chamber_Location` (location depends on `chamber_name`, not on the doctor), `Generic_Drug` (category and Rx rule depend on the generic, not the brand) |
| **Composite UNIQUE** | `uq_chamber_slot (doctor_id, chamber_no, appointment_date, time_slot)` |
| **ENUM / DEFAULT / CHECK** | statuses are ENUMs with DEFAULTs, prices and quantities have `CHECK (… >= 0)` |
| **ON DELETE choices** | `CASCADE`: delete a user → their Patient row goes too. `RESTRICT`: you can't delete a patient who has appointments or orders (history must stay). `SET NULL`: delete a rider → orders stay, `delivery_staff_id` becomes NULL |

---

## 7. Which rules live in the database and which in PHP

| Rule | Where | How |
|---|---|---|
| No double booking | **database** | `UNIQUE uq_chamber_slot` → error 1062 |
| No duplicate email / phone / NID / BMDC number | **database** | `UNIQUE` columns |
| Linked rows must exist | **database** | foreign keys → 1452 |
| Price, stock, quantity ≥ 0 | **database** | `CHECK` |
| Status is one of a fixed list | **database** | `ENUM` + strict mode |
| Same medicine twice on one prescription or order | **database** | composite primary key |
| No booking or lab date in the past | **PHP** | a CHECK can't use `CURDATE()` (its answer changes every day) |
| Only verified doctors can be booked or prescribe | **PHP** | a foreign key can't look at `is_verified` in another table |
| Rider must be a Delivery_Rider, collector a Lab_Collector | **PHP** | a foreign key only checks the person is in `Field_Staff` |
| Rx-only medicine needs an active prescription that includes it | **PHP** (in the order transaction) | needs several tables |
| One prescription buys each Rx-only medicine **once** (cancelled orders don't count) | **PHP** + `FOR UPDATE` on the prescription | there's no "prescribed quantity" column, so partial refills can't be tracked |
| Requests must be JSON (blocks cross-site request forgery) | **PHP** (`db.php`) | a form on another website can't send `Content-Type: application/json` to us |
| Enough stock, and FEFO deduction | **PHP** + `FOR UPDATE` | sums several batch rows |
| You can only change **your own** things | **PHP** | `WHERE … = me()` + `need_role()` |
| Slot must be within visiting hours | **browser only** (for now) | `visiting_hours` is free text like `'Sat-Wed 5:00 PM - 9:00 PM'` |

**Why both layers?** The database is the last line of defence, and some rules are impossible to write there. PHP has to check everything again because anyone can send a request without using our website.

---

## 8. What we found while verifying the SQL

1. **The seed passwords were fake.** `$2b$12$hashAdminNusrat002` only *looks* like bcrypt. `password_verify()` would always fail, so nobody could log in. Fix: a real hash of `demo123`, applied with an `UPDATE` at the end of the `.sql` file.
2. **XAMPP's MariaDB isn't in strict mode**, so bad ENUM values were silently saved as `''`. Fix: `db.php` turns strict mode on for every connection.
3. **PHP's timezone was Europe/Berlin.** Fix: set to Asia/Dhaka (PHP) and +06:00 (MySQL).
4. **Table names are lowercase on Windows** (`lower_case_table_names=1`). Always write them exactly as in the schema (`User`, `Lab_Booking`) so the code also works on a Linux server.
5. **AUTO_INCREMENT doesn't always give back an id after a failed insert.** When we tested the double-booking rule by hand, the rejected insert used up appointment id 17, so the next booking got 18. Ids are unique and increasing, not gap-free. That's why the code uses `new_id()` and never `MAX(id) + 1`.
6. **The database doesn't stop past dates or unverified doctors.** We showed that with test inserts in phpMyAdmin. Those rules are checked in PHP now.

---

## 9. Practice queries (all tested on the seed data)

Run these in phpMyAdmin → `healthsync` → **SQL**. Then try changing them yourself.

```sql
-- 1. Revenue per month (GROUP BY on a view)
SELECT DATE_FORMAT(order_date, '%Y-%m') AS month, SUM(total_amount) AS revenue
FROM v_order_totals WHERE order_status <> 'Cancelled'
GROUP BY month ORDER BY month;

-- 2. Busiest doctors (JOIN + COUNT)
SELECT CONCAT(u.first_name, ' ', u.last_name) AS doctor, COUNT(*) AS appointments
FROM Appointment a JOIN `User` u ON u.user_id = a.doctor_id
GROUP BY a.doctor_id ORDER BY appointments DESC;

-- 3. Medicines below their reorder level (LEFT JOIN + GROUP BY + HAVING)
SELECT m.brand_name, m.reorder_level, COALESCE(SUM(b.stock_qty), 0) AS stock
FROM Medicine m
LEFT JOIN Medicine_Batch b ON b.medicine_id = m.medicine_id AND b.expiry_date >= CURDATE()
GROUP BY m.medicine_id HAVING stock < m.reorder_level;

-- 4. Patients who never ordered (NOT EXISTS)
SELECT u.first_name, u.last_name FROM Patient p JOIN `User` u ON u.user_id = p.user_id
WHERE NOT EXISTS (SELECT 1 FROM `Order` o WHERE o.patient_id = p.user_id);

-- 5. Top 3 medicines sold
SELECT m.brand_name, SUM(i.quantity) AS sold
FROM Order_Items i JOIN Medicine m ON m.medicine_id = i.medicine_id
GROUP BY m.medicine_id ORDER BY sold DESC LIMIT 3;

-- 6. How much each patient spent
SELECT CONCAT(u.first_name, ' ', u.last_name) AS patient, COUNT(*) AS orders, SUM(o.total_amount) AS spent
FROM v_order_totals o JOIN `User` u ON u.user_id = o.patient_id
WHERE o.order_status <> 'Cancelled' GROUP BY o.patient_id ORDER BY spent DESC;

-- 7. Batches expiring in the next 60 days
SELECT m.brand_name, b.batch_no, b.expiry_date
FROM Medicine_Batch b JOIN Medicine m ON m.medicine_id = b.medicine_id
WHERE b.expiry_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 60 DAY;

-- 8. People with more than one role (UNION ALL + HAVING) → shows overlapping specialization
SELECT u.user_id, u.first_name, COUNT(*) AS roles
FROM `User` u JOIN (SELECT user_id FROM Admin UNION ALL SELECT user_id FROM Doctor
                    UNION ALL SELECT user_id FROM Field_Staff UNION ALL SELECT user_id FROM Patient) r
  ON r.user_id = u.user_id
GROUP BY u.user_id HAVING roles > 1;
```

**Break-it tests** (each should fail with an error, and you should be able to say why):
```sql
-- 1062: double booking. Appointment #1 already holds this slot
INSERT INTO Appointment (appointment_date, time_slot, patient_id, doctor_id, chamber_no)
VALUES ('2026-10-12', '5:30 PM', 15, 8, 1);
-- 1452: patient 999 does not exist
INSERT INTO Appointment (appointment_date, time_slot, patient_id, doctor_id, chamber_no)
VALUES ('2027-01-10', '6:00 PM', 999, 8, 1);
-- 4025 (CHECK): negative price
UPDATE Medicine SET unit_price = -5 WHERE medicine_id = 1;
-- 1451 (RESTRICT): patient 14 has appointments and orders, so they can't be deleted
DELETE FROM Patient WHERE user_id = 14;
```

---

## 10. Live-change drills. Do these by hand, then undo them

The examiner may say "change X now". Practise each one. Hints are in the collapsed sections.

1. **Show the doctor's phone number on the Find a doctor cards.** (Owner A)
   <details><summary>Hint</summary>Add <code>u.phone</code> to the <code>doctors</code> SELECT in <code>appointments.php</code>, then show <code>d.phone</code> where <code>app.js</code> draws the doctor card (search for <code>draw = () =></code> under <code>page === 'doctors'</code>).</details>
2. **Don't allow bookings more than 30 days ahead.** (A)
   <details><summary>Hint</summary>In <code>case 'book'</code>, after the past-date check: <code>if ($in['appointment_date'] > date('Y-m-d', strtotime('+30 days'))) fail('...');</code></details>
3. **A patient can only cancel if the appointment is at least 1 day away.** (A)
   <details><summary>Hint</summary>Add <code>AND appointment_date > CURDATE()</code> to the cancel UPDATE's WHERE.</details>
4. **Limit each order line to at most 10 boxes.** (B)
   <details><summary>Hint</summary>In <code>placeOrder</code> next to <code>if ($qty &lt; 1)</code>, add <code>if ($qty &gt; 10) fail(...)</code>. Or in the database: <code>ALTER TABLE Order_Items ADD CHECK (quantity &lt;= 10);</code>. Be ready to say which is better and why.</details>
5. **When an admin cancels an order, put the stock back.** (B)
   <details><summary>Hint</summary>In <code>updateOrder</code>, if the new status is <code>Cancelled</code>: in a transaction, for each <code>Order_Items</code> row add the quantity back to a batch with <code>UPDATE Medicine_Batch SET stock_qty = stock_qty + ? …</code>.</details>
6. **Doctors can't prescribe more than 30 days of a medicine.** (C)
   <details><summary>Hint</summary>Database way: <code>ALTER TABLE Prescription_Medicine ADD CHECK (duration_days &lt;= 30);</code>. PHP way: check in the <code>issue</code> loop.</details>
7. **Show how many history entries each patient has.** (C)
   <details><summary>Hint</summary><code>SELECT patient_id, COUNT(*) FROM Patient_History GROUP BY patient_id;</code></details>
8. **No lab bookings on Fridays.** (D)
   <details><summary>Hint</summary>In <code>bookLab</code>: <code>if (date('N', strtotime($in['booking_date'])) == 5) fail('...');</code> (<code>N</code>: 1 = Monday … 7 = Sunday).</details>
9. **Lock an account after a wrong password.** (D, harder)
   <details><summary>Hint</summary>Needs a new column such as <code>failed_logins INT DEFAULT 0</code> on <code>User</code>. Discuss it, don't build it live.</details>

---

## 11. Likely viva questions, with short answers

1. **Why didn't you use an ORM?** The course requires raw SQL. Every query is written by hand and run as a prepared statement.
2. **What is a prepared statement?** The SQL is sent with `?` placeholders, and the values are sent separately. A value can never change the SQL, so it stops SQL injection.
3. **How do you know who is logged in?** A PHP session. After `password_verify()` succeeds we store `$_SESSION['user_id']`. The browser only has a random session cookie.
4. **Why ignore the `patient_id` the browser sends?** Anyone can edit a request in the browser tools. The server uses `me()`, the id from the session.
5. **How are passwords stored?** As bcrypt hashes with `password_hash()`. Each hash has a random salt built in, so the same password gives different hashes. `password_verify()` reads the salt back out and compares.
6. **What happens if two people book the same slot?** The `UNIQUE` key makes MySQL reject the second one with error 1062. PHP shows "That slot is already taken."
7. **Why do you need a transaction in placeOrder?** The order, its items and the stock update must all happen or none of them. An error at any step means `ROLLBACK`.
8. **What does `FOR UPDATE` do?** It locks the selected rows until `COMMIT`, so two buyers can't both take the last box.
9. **Difference between JOIN and LEFT JOIN?** A JOIN keeps only matching rows. A LEFT JOIN keeps every row from the left table and fills NULLs where nothing matches. We use it so medicines with no stock still show up.
10. **WHERE vs HAVING?** WHERE filters rows before grouping. HAVING filters groups after `GROUP BY` (for example `HAVING stock < reorder_level`).
11. **Why is the expiry check inside the LEFT JOIN's ON?** In WHERE, NULL rows would be dropped and the LEFT JOIN would act like an inner join.
12. **What is a view, and why use one?** A saved SELECT. It works out derived attributes (age, order total) so they're never stored and can't go out of date.
13. **Why is age not a column?** It changes every year. Storing it would make it wrong over time, so it's derived from `dob`.
14. **Explain your specialization.** `User` is the superclass. `Admin`, `Doctor`, `Field_Staff` and `Patient` are subclasses, each with `user_id` as both its primary key and a foreign key to `User`. It's overlapping, because one user can have several roles.
15. **What's a weak entity in your design?** `Chamber` and `Medicine_Batch`. They're identified only together with their owner (doctor or medicine), so their key is composite.
16. **Why does `Order_Items` store `price` when `Medicine` already has `unit_price`?** It's a snapshot of the price at purchase time. Old orders must not change when prices change. `booked_price` does the same for lab tests.
17. **Why `Chamber_Location` as a separate table?** For 3NF. Location depends on `chamber_name`, not on `(doctor_id, chamber_no)`. If it lived in `Chamber`, it would repeat for every doctor at the same hospital.
18. **CASCADE vs RESTRICT vs SET NULL?** CASCADE deletes the children too (weak entities, role rows). RESTRICT blocks the delete while children exist (patients with orders). SET NULL keeps the child and clears the link (a deleted rider's orders).
19. **Why can't the "no past dates" rule be a CHECK?** A CHECK must give the same answer for a row every time. `CURDATE()` changes daily, so MySQL won't allow it there. PHP checks it instead.
20. **Why can't a foreign key ensure the doctor is verified?** A foreign key only checks that the referenced row exists. It can't look at another column (`is_verified`). PHP checks it.
21. **Why do ids have gaps?** AUTO_INCREMENT can use up an id even when the insert is rejected (our appointment id 17), and it never reuses ids.
22. **What is strict mode, and why turn it on?** Without it, MySQL turns bad values (a wrong ENUM, a bad date) into empty or zero values with only a warning. Strict mode rejects them with an error.
23. **What happens if MySQL is down?** `db.php` catches error 2002 and the screen shows "Cannot reach MySQL…".
24. **Is the frontend checking enough?** No. Frontend checks only make the screens friendlier. Every important rule is checked again in PHP or the database, because requests can be sent without our website.
25. **Why are table names in backticks (`` `User` ``, `` `Order` ``)?** `USER` and `ORDER` are SQL keywords (`ORDER BY`), so they have to be quoted.
26. **What is CSRF, and how do you stop it?** Cross-site request forgery: another website makes your browser send a request to our site while you're logged in, and the browser attaches your cookie. We accept only JSON requests (a cross-site JSON request needs our permission, which we never give), and the session cookie is `SameSite=Lax` and `HttpOnly`.
27. **Can a patient buy a prescription-only medicine twice with one prescription?** No. `placeOrder` checks earlier non-cancelled orders on that prescription and locks the prescription row with `FOR UPDATE`, so two orders can't race past the check.
28. **Can a patient see other patients' details or appointments?** No. `auth.php` sends other users' names and roles only. `appointments` returns only your own rows. The booking form uses `takenSlots`, which returns times without patient ids.
29. **Where's the SQL behind your dashboard?** In `Site/backend/analytics.php`. Each chart is one GROUP BY query (monthly revenue, top categories, consultations per doctor, top patients). The browser only draws the bars.

---

## 12. Known limitations, to be honest about if asked

- `api.js` uses **synchronous** requests so the existing screens could stay as they are. Browsers warn about this. The upgrade is `fetch()` + `async/await`.
- **A cancelled appointment still blocks its slot**, because `uq_chamber_slot` doesn't look at `status`. Fixing it needs a schema change (for example, deleting cancelled rows instead, or a unique key that ignores them). That's a good thing to discuss if asked.
- The visiting-hours check happens only in the browser. A server check would need PHP to parse the `visiting_hours` text the same way `parseHours()` does in `app.js`.
- Cancelling an order doesn't return its stock (drill 5).
- The database settings in `db.php` are XAMPP's defaults (root, no password). The real server needs its own user and password.
- **Cloudflare (`wrangler.jsonc`) only serves static files.** It can't run PHP or MySQL, so the Cloudflare copy can't sign in or load data. Demo on XAMPP. A live version needs PHP hosting with MySQL.
- **Before putting this on a public website (craftik.bd):** every seed account, **including Admin**, has the published password `demo123`, and the sign-in page has one-tap demo buttons. On a public site anyone could log in as Admin. Change the admin password (and remove the demo buttons) first, and add `'secure' => true` to the session cookie settings in `db.php` when the site uses HTTPS.

---

## 13. What changed

| File | Change |
|---|---|
| `Site/DB/HealthSync_db_1.sql` | real bcrypt hash: all seed users log in with `demo123` |
| `Site/backend/db.php` | **new**: connection, helpers, errors, sessions |
| `Site/backend/auth.php` | **new**: login, register, users, profile, staff |
| `Site/backend/appointments.php` | **new**: doctors, chambers, booking |
| `Site/backend/records.php` | **new**: health record, prescriptions |
| `Site/backend/pharmacy.php` | **new**: medicines, stock, orders |
| `Site/backend/labs.php` | **new**: lab tests and bookings |
| `Site/backend/analytics.php` | **new**: admin dashboard numbers, all SQL GROUP BY |
| `Site/frontend/js/api.js` | rewritten: talks to PHP instead of localStorage |
| `Site/frontend/js/app.js` | 6 small edits (password on login, demo logins, logout ×2, profile, booking form uses `takenSlots`) |
| `Site/frontend/index.html` | stopped loading `data.js` |
