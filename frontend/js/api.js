/* HealthSync data layer.
 * The UI talks to the database ONLY through this file. Today it reads the seed data
 * (data.js) and keeps changes in localStorage. To connect the real backend, replace the
 * body of each function in `API` with a fetch() to your endpoint; the screens stay as they are.
 * Table and column names match DB/HealthSync_db_1.sql exactly.
 */
const KEY = 'healthsync-demo-v1';
let db = JSON.parse(localStorage.getItem(KEY) || 'null') || structuredClone(SEED);
const save = () => localStorage.setItem(KEY, JSON.stringify(db));
const nextId = (t, col) => Math.max(0, ...db[t].map(r => r[col])) + 1;
const today = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 10); };
const addDays = (iso, n) => { const d = new Date(iso + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
const fail = msg => { throw new Error(msg); };

const API = {
  reset() { db = structuredClone(SEED); save(); },

  /* users & roles */
  user: id => db.User.find(u => u.user_id === id),
  name: id => { const u = API.user(id); return u ? u.first_name + ' ' + u.last_name : '—'; },
  roles: id => ['Admin', 'Doctor', 'Field_Staff', 'Patient'].filter(t => db[t].some(r => r.user_id === id)),
  age(u) { // derived attribute (v_user_age)
    const t = today(); let a = +t.slice(0, 4) - +u.dob.slice(0, 4);
    return t.slice(5) < u.dob.slice(5) ? a - 1 : a;
  },
  login(email) {
    return db.User.find(u => u.email.toLowerCase() === email.trim().toLowerCase()) || fail('No account with that email.');
  },
  register(u, role, extra) {
    for (const k of ['nid', 'email', 'phone'])
      if (db.User.some(x => x[k] === u[k])) fail('That ' + k + ' is already registered.');
    if (role === 'Doctor' && db.Doctor.some(d => d.bmdc_reg_no === extra.bmdc_reg_no)) fail('That BMDC number is already registered.');
    const { password, ...cols } = u; // the backend hashes this into password_hash
    const user_id = nextId('User', 'user_id');
    db.User.push({ user_id, ...cols });
    db[role].push(role === 'Doctor' ? { user_id, ...extra, is_verified: 0 } : { user_id, ...extra });
    save(); return API.user(user_id);
  },

  updateUser(id, patch, extra) {
    for (const k of ['email', 'phone'])
      if (db.User.some(x => x.user_id !== id && x[k] === patch[k])) fail('That ' + k + ' is already registered.');
    Object.assign(API.user(id), patch);
    for (const [t, cols] of Object.entries(extra)) Object.assign(db[t].find(r => r.user_id === id), cols);
    save();
  },

  /* doctors & appointments */
  locations: () => db.Chamber_Location,
  saveChamber(doctor_id, chamber_no, row, location) {
    const loc = db.Chamber_Location.find(l => l.chamber_name === row.chamber_name);
    if (!loc) { if (!location) fail('Enter the address of the new chamber.'); db.Chamber_Location.push({ chamber_name: row.chamber_name, location }); }
    if (chamber_no) Object.assign(db.Chamber.find(c => c.doctor_id === doctor_id && c.chamber_no === chamber_no), row);
    else db.Chamber.push({ doctor_id, chamber_no: Math.max(0, ...db.Chamber.filter(c => c.doctor_id === doctor_id).map(c => c.chamber_no)) + 1, ...row });
    save();
  },
  doctors: () => db.Doctor.map(d => ({ ...d, name: API.name(d.user_id), chambers: API.chambers(d.user_id) })),
  chambers: id => db.Chamber.filter(c => c.doctor_id === id)
    .map(c => ({ ...c, location: db.Chamber_Location.find(l => l.chamber_name === c.chamber_name)?.location })),
  appointments: f => db.Appointment.filter(f).sort((a, b) => b.appointment_date.localeCompare(a.appointment_date)),
  book(row) {
    if (row.appointment_date < today()) fail('Pick a date from today onwards.');
    if (db.Appointment.some(a => ['doctor_id', 'chamber_no', 'appointment_date', 'time_slot'].every(k => a[k] === row[k])))
      fail('That slot is already taken.');
    db.Appointment.push({ appointment_id: nextId('Appointment', 'appointment_id'), status: 'Scheduled', ...row }); save();
  },
  setAppointment(id, status) { db.Appointment.find(a => a.appointment_id === id).status = status; save(); },

  /* health record */
  history: pid => db.Patient_History.filter(h => h.patient_id === pid),
  addHistory(patient_id, history_type, description) {
    db.Patient_History.push({ history_id: nextId('Patient_History', 'history_id'), history_type, description, patient_id }); save();
  },
  patient: id => ({ ...db.Patient.find(p => p.user_id === id), ...API.user(id) }),

  /* medicines & stock */
  medicines: () => db.Medicine.map(m => {
    const g = db.Generic_Drug.find(x => x.generic_name === m.generic_name);
    const stock = db.Medicine_Batch.filter(b => b.medicine_id === m.medicine_id && b.expiry_date >= today()).reduce((s, b) => s + b.stock_qty, 0);
    return { ...m, ...g, stock };
  }),
  medicine: id => API.medicines().find(m => m.medicine_id === id),
  batches: () => db.Medicine_Batch.map(b => ({ ...b, ...API.medicine(b.medicine_id) })),
  addBatch(row) {
    if (db.Medicine_Batch.some(b => b.medicine_id === row.medicine_id && b.batch_no === row.batch_no)) fail('That batch number already exists for this medicine.');
    db.Medicine_Batch.push(row); save();
  },
  setPrice(id, price) { db.Medicine.find(m => m.medicine_id === id).unit_price = price; save(); },

  /* prescriptions */
  prescriptions: f => db.Prescription.filter(f).map(p => ({
    ...p, items: db.Prescription_Medicine.filter(i => i.prescription_id === p.prescription_id).map(i => ({ ...API.medicine(i.medicine_id), ...i }))
  })).sort((a, b) => b.issue_date.localeCompare(a.issue_date)),
  warnings(patient_id, medicine_ids, doctor_id, skipRx = null) {
    const out = [];
    const allergies = API.history(patient_id).filter(h => h.history_type === 'Allergy');
    const active = API.prescriptions(p => p.patient_id === patient_id && p.status === 'Active' && p.prescription_id !== skipRx);
    for (const id of medicine_ids) {
      const m = API.medicine(id);
      for (const a of allergies)
        if (a.description.toLowerCase().includes(m.generic_name.toLowerCase()))
          out.push({ kind: 'Allergy', text: `${m.brand_name} contains ${m.generic_name}, and this patient is allergic to ${a.description}.` });
      for (const p of active)
        if (p.doctor_id !== doctor_id)
          for (const i of p.items.filter(i => i.generic_name === m.generic_name))
            out.push({ kind: 'Duplicate', text: `${m.generic_name} is already prescribed as ${i.brand_name} by Dr. ${API.name(p.doctor_id)} (Rx #${p.prescription_id}).` });
    }
    return out;
  },
  issue(rx, items) {
    if (!items.length) fail('Add at least one medicine.');
    if (new Set(items.map(i => i.medicine_id)).size !== items.length) fail('The same medicine is listed twice.');
    const prescription_id = nextId('Prescription', 'prescription_id');
    db.Prescription.push({ prescription_id, issue_date: today(), status: 'Active', ...rx });
    for (const i of items) db.Prescription_Medicine.push({ prescription_id, ...i });
    save();
  },

  setRxStatus(id, status) { db.Prescription.find(p => p.prescription_id === id).status = status; save(); },

  /* catalog */
  generics: () => db.Generic_Drug,
  addGeneric(row) {
    if (db.Generic_Drug.some(g => g.generic_name.toLowerCase() === row.generic_name.toLowerCase())) fail('That generic drug already exists.');
    db.Generic_Drug.push(row); save();
  },
  addMedicine(row) { db.Medicine.push({ medicine_id: nextId('Medicine', 'medicine_id'), ...row }); save(); },
  addTest(row) {
    if (db.Lab_Test.some(t => t.test_name.toLowerCase() === row.test_name.toLowerCase())) fail('That test already exists.');
    db.Lab_Test.push({ test_id: nextId('Lab_Test', 'test_id'), ...row }); save();
  },

  /* orders */
  orders: f => db.Order.filter(f).map(o => {
    const items = db.Order_Items.filter(i => i.order_id === o.order_id).map(i => ({ ...API.medicine(i.medicine_id), ...i }));
    return { ...o, items, total_amount: items.reduce((s, i) => s + i.quantity * i.price, 0) }; // derived (v_order_totals)
  }).sort((a, b) => b.order_id - a.order_id),
  placeOrder(patient_id, cart, payment_method, prescription_id) {
    const rx = prescription_id && API.prescriptions(p => p.prescription_id === prescription_id && p.patient_id === patient_id && p.status === 'Active')[0];
    const lines = Object.entries(cart).map(([id, quantity]) => ({ ...API.medicine(+id), quantity }));
    if (!lines.length) fail('Your cart is empty.');
    for (const l of lines) {
      if (l.quantity > l.stock) fail(`Only ${l.stock} of ${l.brand_name} in stock.`);
      if (l.requires_prescription && !rx?.items.some(i => i.medicine_id === l.medicine_id)) fail(`${l.brand_name} needs an active prescription that includes it.`);
    }
    const order_id = nextId('Order', 'order_id');
    db.Order.push({ order_id, order_date: today(), order_status: 'Pending', payment_method, delivery_staff_id: null, admin_id: null, patient_id, prescription_id: prescription_id || null });
    for (const l of lines) {
      db.Order_Items.push({ order_id, medicine_id: l.medicine_id, quantity: l.quantity, price: l.unit_price });
      let left = l.quantity; // first-expiry, first-out
      for (const b of db.Medicine_Batch.filter(b => b.medicine_id === l.medicine_id && b.expiry_date >= today()).sort((a, b) => a.expiry_date.localeCompare(b.expiry_date))) {
        const take = Math.min(left, b.stock_qty); b.stock_qty -= take; left -= take;
      }
    }
    save(); return order_id;
  },
  updateOrder(id, patch) { Object.assign(db.Order.find(o => o.order_id === id), patch); save(); },

  /* lab */
  tests: () => db.Lab_Test,
  bookings: f => db.Lab_Booking.filter(f).map(b => {
    const tests = db.Lab_Booking_Tests.filter(t => t.booking_id === b.booking_id).map(t => ({ ...db.Lab_Test.find(x => x.test_id === t.test_id), ...t }));
    return { ...b, tests, total: tests.reduce((s, t) => s + t.booked_price, 0) };
  }).sort((a, b) => b.booking_id - a.booking_id),
  bookLab(patient_id, booking_date, collection_slot, testIds) {
    if (!testIds.length) fail('Pick at least one test.');
    if (!booking_date || booking_date < today()) fail('Pick a date from today onwards.');
    const booking_id = nextId('Lab_Booking', 'booking_id');
    db.Lab_Booking.push({ booking_id, booking_date, collection_slot, status: 'Pending', report_url: null, collector_staff_id: null, admin_id: null, patient_id });
    for (const id of testIds) db.Lab_Booking_Tests.push({ booking_id, test_id: id, booked_price: db.Lab_Test.find(t => t.test_id === id).price });
    save();
  },
  updateBooking(id, patch) { Object.assign(db.Lab_Booking.find(b => b.booking_id === id), patch); save(); },

  /* staff & admin */
  staff: type => db.Field_Staff.filter(s => !type || s.staff_type === type).map(s => ({ ...s, name: API.name(s.user_id) })),
  setAvailable(id, v) { db.Field_Staff.find(s => s.user_id === id).is_available = v ? 1 : 0; save(); },
  verifyDoctor(id, v) { db.Doctor.find(d => d.user_id === id).is_verified = v ? 1 : 0; save(); },
};
