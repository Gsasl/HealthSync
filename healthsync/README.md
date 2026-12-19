# HealthSync frontend

HTML, CSS and vanilla JavaScript (ES6+). No React or any other framework, no npm, no install, no build step.

**Run it:** double-click `index.html`, or `python3 -m http.server -d frontend` and open http://localhost:8000

It runs on the seed data from `DB/HealthSync_db_1.sql` and keeps changes in the browser's localStorage. Use the demo buttons on the sign-in page. Passwords are not checked until a backend exists.

Light and dark mode. Layouts: bottom tabs on phones, icon rail on tablets, full sidebar on desktop.

## Screens

Every role also has a Profile screen.

| Role | Screens |
|---|---|
| Patient | home with refill reminders, doctor search and booking, appointments, health record, prescriptions, medicines with cheaper generics, cart and checkout (Rx validated), orders, home lab tests |
| Doctor | appointments, patient record, write prescription (allergy and duplicate-generic warnings), issued prescriptions with status, add/edit chambers |
| Admin | analytics dashboard, orders and rider assignment, lab bookings and reports, inventory and expiry alerts, catalog (medicines, generic drugs, lab tests), prescription safety review, doctor verification |
| Field staff | assigned deliveries or sample collections, status updates, availability |

## Files

- `js/api.js` - the data layer. **Backend: replace the functions in `API` with `fetch()` calls.** Column names match the schema.
- `js/app.js` - screens and routing
- `js/data.js` - generated from the SQL: `python3 frontend/tools/sql_to_data.py`
- `js/ux.js` - icons on buttons, page hints, home shortcuts, steps and illustrations
- `css/style.css` - styles
- `fonts/` - Inter, bundled so it works offline

## Notes for the backend

- almost all data goes through `js/api.js`, but the profile page in `js/app.js` reads the role tables from `db` directly (look for `db[t]`). move that into the api when you hook it up.
- All checks here (roles, Rx validation, stock, slot uniqueness, verified doctor) are for the UI only. The server must enforce them again.
- `Prescription.doctor_id` is `NOT NULL`, so a patient-uploaded prescription scan cannot validate an order. Scans are stored as `External_Report` history for now.
- There is no discount column, so the UI has price editing but no discounts.

Icons are [Solar](https://icon-sets.iconify.design/solar/) by 480 Design, CC BY 4.0.

Font is [Inter](https://rsms.me/inter/) (SIL Open Font License).
