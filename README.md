# HealthSync

The Health app connects the DBMS concepts into a real life deployment

Our CSE370 project. Patients can book doctors, order medicine and get lab tests done at home.

## Built with

- HTML
- CSS
- JavaScript (vanilla JS, ES6+). no React, no framework, no npm, no build step
- PHP 8 + MySQL/MariaDB (XAMPP). plain SQL with prepared statements, no ORM

## Run it (XAMPP)

1. Put this folder in `C:\xampp\htdocs\HealthSync` and start **Apache** and **MySQL** in the XAMPP Control Panel
2. phpMyAdmin → **Import** → `Site/DB/HealthSync_db_1.sql` (re-import any time to reset the data)
3. Open http://localhost/HealthSync/Site/frontend/

> **Cloudflare note:** `wrangler.jsonc` publishes `Site/frontend` to Cloudflare as static files. Cloudflare can't run PHP or MySQL, so the online copy can't sign in or load any data. Use XAMPP for the demo. A live version needs PHP hosting (for example cPanel) with a MySQL database.

## Folders

- `Site/frontend/` - the website (screens in `js/app.js`, data layer in `js/api.js`)
- `Site/backend/` - PHP, one file per feature, all SQL lives here
- `Site/DB/` - EER diagram, schema and the sql file
- `Courseware/` - lecture slides

## Progress

- [x] frontend
- [x] database
- [x] backend

**Read [`VIVA_GUIDE.md`](VIVA_GUIDE.md)**: how everything works, who owns which part, likely viva questions and practice drills.

## Demo logins

There are one-tap demo buttons on the login page. You can also type these. The password for all of them is `demo123`.

| Role | Email |
|---|---|
| Patient | rafiqul.islam@gmail.com |
| Doctor | dr.mahbub@healthsync.bd |
| Admin | tanvir.admin@healthsync.bd |
| Delivery rider | rahim.rider@healthsync.bd |
| Lab collector | sajib.lab@healthsync.bd |
| Unverified doctor | dr.arifur@healthsync.bd |
