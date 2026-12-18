/* HealthSync data layer.
 * The screens (app.js) talk to the database ONLY through this file.
 * Each API function sends one request to a PHP file in ../backend/, which runs the SQL
 * and answers in JSON:
 *   auth.php          sign in, sign up, users, profile, field staff
 *   appointments.php  doctors, chambers, appointments
 *   records.php       health record, prescriptions
 *   pharmacy.php      medicines, stock, orders
 *   labs.php          home lab tests
 * Open the site through Apache (http://localhost/HealthSync/Site/frontend/), not by double-clicking.
 */
const BACKEND = '../backend/';
const today = () => { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 10); };
const addDays = (iso, n) => { const d = new Date(iso + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };

// ponytail: synchronous requests, because every screen in app.js expects an answer straight away.
// Browsers print a deprecation warning for this. If the screens are ever made async, switch to fetch() + await.
function send(file, action, data) {
  const xhr = new XMLHttpRequest();
  xhr.open('POST', `${BACKEND}${file}.php?action=${action}`, false); // false = wait for the answer
  xhr.setRequestHeader('Content-Type', 'application/json');
  try { xhr.send(JSON.stringify(data ?? {})); }
  catch { throw new Error('Cannot reach the server. Is Apache running in XAMPP?'); }
  if (xhr.status === 401) { // the PHP session ended: go back to the sign-in screen
    localStorage.removeItem('healthsync-session');
    location.reload();
    throw new Error('Please sign in again.');
  }
  let body;
  try { body = JSON.parse(xhr.responseText); }
  catch { throw new Error('The server sent something unexpected. Open the site through http://localhost/.'); }
  if (xhr.status !== 200) throw new Error(body.error || 'Something went wrong.');
  return body;
}

// Reads are cached until the next change or page switch, so one screen asks for each list only once.
const cache = {};
const clearCache = () => { for (const k in cache) delete cache[k]; };
const get = (file, action, data) => cache[file + action + JSON.stringify(data ?? {})] ??= send(file, action, data);
const post = (file, action, data) => { clearCache(); return send(file, action, data); };
addEventListener('hashchange', clearCache);

const API = {
  /* users & roles: auth.php */
  user: id => get('auth', 'users').find(u => u.user_id === id),
  name: id => { const u = API.user(id); return u ? u.first_name + ' ' + u.last_name : '—'; },
  roles: id => API.user(id)?.roles || [],
  age: u => u.age, // derived attribute, computed by the v_user_age view
  roleRow: table => get('auth', 'profile')[table], // my row in Patient / Doctor / Field_Staff
  login: (email, password) => post('auth', 'login', { email, password }),
  logout: () => post('auth', 'logout'),
  register: (u, role, extra) => post('auth', 'register', { ...u, ...extra, role }),
  updateUser: (id, patch, extra) => post('auth', 'updateUser', { patch, extra }),
  staff: type => get('auth', 'staff').filter(s => !type || s.staff_type === type),
  setAvailable: (id, v) => post('auth', 'setAvailable', { is_available: v ? 1 : 0 }),

  /* doctors & appointments: appointments.php */
  doctors: () => get('appointments', 'doctors').map(d => ({ ...d, chambers: API.chambers(d.user_id) })),
  chambers: id => get('appointments', 'chambers').filter(c => c.doctor_id === id),
  locations: () => get('appointments', 'locations'),
  appointments: f => get('appointments', 'appointments').filter(f), // only my own (all for admins)
  takenSlots: (doctor_id, chamber_no, appointment_date) => get('appointments', 'takenSlots', { doctor_id, chamber_no, appointment_date }),
  book: row => post('appointments', 'book', row),
  setAppointment: (id, status) => post('appointments', 'setAppointment', { id, status }),
  saveChamber: (doctor_id, chamber_no, row, location) => post('appointments', 'saveChamber', { chamber_no, ...row, location }),
  verifyDoctor: (id, v) => post('appointments', 'verifyDoctor', { id, is_verified: v ? 1 : 0 }),

  /* health record & prescriptions: records.php */
  history: pid => get('records', 'history', { patient_id: pid }),
  addHistory: (patient_id, history_type, description) => post('records', 'addHistory', { history_type, description }),
  patient: id => get('records', 'patient', { patient_id: id }),
  prescriptions: f => {
    const { prescriptions, items } = get('records', 'prescriptions');
    return prescriptions.filter(f).map(p => ({
      ...p, items: items.filter(i => i.prescription_id === p.prescription_id).map(i => ({ ...API.medicine(i.medicine_id), ...i })),
    }));
  },
  // Safety warnings shown while prescribing or checking out. They only warn, they don't block.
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
  issue: (rx, items) => post('records', 'issue', { ...rx, items }),
  setRxStatus: (id, status) => post('records', 'setRxStatus', { id, status }),

  /* medicines, stock & orders: pharmacy.php */
  medicines: () => get('pharmacy', 'medicines'),
  medicine: id => API.medicines().find(m => m.medicine_id === id),
  batches: () => get('pharmacy', 'batches').map(b => ({ ...b, ...API.medicine(b.medicine_id) })),
  addBatch: row => post('pharmacy', 'addBatch', row),
  setPrice: (id, price) => post('pharmacy', 'setPrice', { id, price }),
  generics: () => get('pharmacy', 'generics'),
  addGeneric: row => post('pharmacy', 'addGeneric', row),
  addMedicine: row => post('pharmacy', 'addMedicine', row),
  orders: f => {
    const { orders, items } = get('pharmacy', 'orders');
    return orders.filter(f).map(o => ({
      ...o, items: items.filter(i => i.order_id === o.order_id).map(i => ({ ...API.medicine(i.medicine_id), ...i })),
    }));
  },
  placeOrder: (patient_id, cart, payment_method, prescription_id) =>
    post('pharmacy', 'placeOrder', { cart, payment_method, prescription_id }).order_id,
  updateOrder: (id, patch) => post('pharmacy', 'updateOrder', { id, ...patch }),

  /* admin dashboard: analytics.php (all totals done with SQL GROUP BY) */
  analytics: () => get('analytics', 'dashboard'),

  /* home lab tests: labs.php */
  tests: () => get('labs', 'tests'),
  addTest: row => post('labs', 'addTest', row),
  bookings: f => {
    const { bookings, tests } = get('labs', 'bookings');
    return bookings.filter(f).map(b => ({ ...b, tests: tests.filter(t => t.booking_id === b.booking_id) }));
  },
  bookLab: (patient_id, booking_date, collection_slot, testIds) => post('labs', 'bookLab', { booking_date, collection_slot, test_ids: testIds }),
  updateBooking: (id, patch) => post('labs', 'updateBooking', { id, ...patch }),
};
