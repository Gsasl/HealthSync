/* HealthSync data layer.
 * Connects the UI directly to the vanilla PHP + MariaDB API (api/*.php).
 * All reads come from MariaDB via fetch() and all writes persist via prepared SQL.
 * Table and column names match DB/HealthSync_db_1.sql exactly.
 */
const emptyState = () => ({
  User: [],
  Admin: [],
  Doctor: [],
  Field_Staff: [],
  Patient: [],
  Patient_History: [],
  Chamber_Location: [],
  Chamber: [],
  Appointment: [],
  booked_slots: [],
  Generic_Drug: [],
  Medicine: [],
  Medicine_Batch: [],
  Prescription: [],
  Prescription_Medicine: [],
  Order: [],
  Order_Items: [],
  Lab_Test: [],
  Lab_Booking: [],
  Lab_Booking_Tests: [],
  dashboard: null,
});

let state = emptyState();

const today = () => {
  const d = new Date();
  d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
  return d.toISOString().slice(0, 10);
};
const addDays = (iso, n) => {
  const d = new Date(iso + 'T00:00:00Z');
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
};
const fail = msg => { throw new Error(msg); };

async function req(path, opts = {}) {
  const init = {
    method: opts.method || (opts.body !== undefined ? 'POST' : 'GET'),
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  };
  if (opts.body !== undefined) {
    init.headers['Content-Type'] = 'application/json';
    init.body = JSON.stringify(opts.body);
  }
  const res = await fetch(`api/${path}`, init);
  let data = null;
  try {
    data = await res.json();
  } catch {
    throw new Error(`Invalid server response (${res.status}).`);
  }
  if (!res.ok) {
    throw new Error(data?.error || `Request failed (${res.status}).`);
  }
  return data;
}

const API = {
  /* server sync */
  clear() { state = emptyState(); },

  async refreshUsers() {
    Object.assign(state, await req('users.php'));
  },
  async refreshAppointments() {
    Object.assign(state, await req('appointments.php'));
  },
  async refreshMedicines() {
    Object.assign(state, await req('medicines.php'));
  },
  async refreshPrescriptions() {
    Object.assign(state, await req('prescriptions.php'));
  },
  async refreshOrders() {
    Object.assign(state, await req('orders.php'));
  },
  async refreshLabs() {
    Object.assign(state, await req('labs.php'));
  },
  async refreshDashboard() {
    if (state.Admin.some(a => a.user_id === session?.id)) {
      state.dashboard = await req('admin.php?action=dashboard');
    } else {
      state.dashboard = null;
    }
  },
  async sync() {
    await Promise.all([
      API.refreshUsers(),
      API.refreshAppointments(),
      API.refreshMedicines(),
      API.refreshPrescriptions(),
      API.refreshOrders(),
      API.refreshLabs(),
    ]);
    await API.refreshDashboard();
  },

  /* auth & session */
  async session() {
    const res = await req('auth.php?action=me');
    return res.authenticated ? res.session : null;
  },
  async login(email, password = '') {
    const res = await req('auth.php?action=login', { body: { email, password } });
    return res.session;
  },
  async demoLogin(user_id) {
    const res = await req('auth.php?action=demo', { body: { user_id } });
    return res.session;
  },
  async register(u, role, extra) {
    const res = await req('auth.php?action=register', { body: { ...u, role, ...extra } });
    return res.session;
  },
  async switchRole(role) {
    const res = await req('auth.php?action=switch_role', { body: { role } });
    return res.session;
  },
  async logout() {
    await req('auth.php?action=logout', { body: {} });
    API.clear();
  },

  /* users & roles */
  user: id => state.User.find(u => u.user_id === id),
  roleRow: (table, id) => state[table]?.find(r => r.user_id === id),
  name: id => { const u = API.user(id); return u ? u.first_name + ' ' + u.last_name : '—'; },
  roles: id => ['Admin', 'Doctor', 'Field_Staff', 'Patient'].filter(t => state[t].some(r => r.user_id === id)),
  age(u) { // derived attribute from SQL view v_user_age
    if (u && typeof u.age === 'number') return u.age;
    const t = today(); let a = +t.slice(0, 4) - +u.dob.slice(0, 4);
    return t.slice(5) < u.dob.slice(5) ? a - 1 : a;
  },
  async updateUser(id, patch, extra) {
    await req('users.php?action=update', { method: 'PATCH', body: { user_id: id, patch, extra } });
    await API.refreshUsers();
  },

  /* doctors & appointments */
  locations: () => state.Chamber_Location,
  async saveChamber(doctor_id, chamber_no, row, location) {
    await req('users.php?action=chamber', { body: { doctor_id, chamber_no, ...row, location } });
    await API.refreshUsers();
  },
  doctors: () => state.Doctor.map(d => ({ ...d, name: API.name(d.user_id), chambers: API.chambers(d.user_id) })),
  chambers: id => state.Chamber.filter(c => c.doctor_id === id)
    .map(c => ({ ...c, location: state.Chamber_Location.find(l => l.chamber_name === c.chamber_name)?.location })),
  appointments: f => state.Appointment.filter(f).sort((a, b) => b.appointment_date.localeCompare(a.appointment_date)),
  bookedSlots: f => state.booked_slots.filter(f),
  async book(row) {
    await req('appointments.php?action=book', { body: row });
    await API.refreshAppointments();
  },
  async setAppointment(id, status) {
    await req('appointments.php?action=status', { method: 'PATCH', body: { appointment_id: id, status } });
    await Promise.all([API.refreshAppointments(), API.refreshDashboard()]);
  },

  /* health record */
  history: pid => state.Patient_History.filter(h => h.patient_id === pid),
  async addHistory(patient_id, history_type, description) {
    await req('users.php?action=history', { body: { patient_id, history_type, description } });
    await API.refreshUsers();
  },
  async deleteHistory(history_id) {
    await req('users.php?action=delete_history', { method: 'DELETE', body: { history_id } });
    await API.refreshUsers();
  },
  patient: id => ({ ...state.Patient.find(p => p.user_id === id), ...API.user(id) }),

  /* medicines & stock */
  medicines: () => state.Medicine,
  medicine: id => state.Medicine.find(m => m.medicine_id === id),
  batches: () => state.Medicine_Batch.map(b => ({ ...API.medicine(b.medicine_id), ...b })),
  async addBatch(row) {
    await req('medicines.php?action=batch', { body: row });
    await API.refreshMedicines();
  },
  async setPrice(id, price) {
    await req('medicines.php?action=price', { method: 'PATCH', body: { medicine_id: id, unit_price: price } });
    await API.refreshMedicines();
  },

  /* prescriptions */
  prescriptions: f => state.Prescription.filter(f).map(p => ({
    ...p,
    items: state.Prescription_Medicine
      .filter(i => i.prescription_id === p.prescription_id)
      .map(i => ({ ...API.medicine(i.medicine_id), ...i })),
  })).sort((a, b) => b.issue_date.localeCompare(a.issue_date)),
  warnings(patient_id, medicine_ids, doctor_id, skipRx = null) {
    const out = [];
    const allergies = API.history(patient_id).filter(h => h.history_type === 'Allergy');
    const active = API.prescriptions(p => p.patient_id === patient_id && p.status === 'Active' && p.prescription_id !== skipRx);
    for (const id of medicine_ids) {
      const m = API.medicine(id);
      if (!m) continue;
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
  async issue(rx, items) {
    if (!items.length) fail('Add at least one medicine.');
    const res = await req('prescriptions.php?action=issue', { body: { ...rx, items } });
    await API.refreshPrescriptions();
    return res;
  },
  async setRxStatus(id, status) {
    await req('prescriptions.php?action=status', { method: 'PATCH', body: { prescription_id: id, status } });
    await API.refreshPrescriptions();
  },

  /* catalog */
  generics: () => state.Generic_Drug,
  async addGeneric(row) {
    await req('medicines.php?action=generic', { body: row });
    await API.refreshMedicines();
  },
  async addMedicine(row) {
    await req('medicines.php?action=medicine', { body: row });
    await API.refreshMedicines();
  },
  async addTest(row) {
    await req('labs.php?action=test', { body: row });
    await API.refreshLabs();
  },

  /* orders */
  orders: f => state.Order.filter(f).map(o => {
    const items = state.Order_Items
      .filter(i => i.order_id === o.order_id)
      .map(i => ({ ...API.medicine(i.medicine_id), ...i }));
    // total_amount comes directly from SQL view v_order_totals
    return { ...o, items };
  }).sort((a, b) => b.order_id - a.order_id),
  async placeOrder(patient_id, cart, payment_method, prescription_id) {
    const res = await req('orders.php?action=place', {
      body: { patient_id, cart, payment_method, prescription_id },
    });
    await Promise.all([API.refreshOrders(), API.refreshMedicines(), API.refreshDashboard()]);
    return res.order_id;
  },
  async updateOrder(id, patch) {
    await req('orders.php?action=update', { method: 'PATCH', body: { order_id: id, patch } });
    await Promise.all([API.refreshOrders(), API.refreshDashboard()]);
  },

  /* lab */
  tests: () => state.Lab_Test,
  bookings: f => state.Lab_Booking.filter(f).map(b => {
    const tests = state.Lab_Booking_Tests
      .filter(t => t.booking_id === b.booking_id)
      .map(t => ({ ...state.Lab_Test.find(x => x.test_id === t.test_id), ...t }));
    return { ...b, tests, total: tests.reduce((s, t) => s + t.booked_price, 0) };
  }).sort((a, b) => b.booking_id - a.booking_id),
  async bookLab(patient_id, booking_date, collection_slot, testIds) {
    if (!testIds.length) fail('Pick at least one test.');
    await req('labs.php?action=book', {
      body: { patient_id, booking_date, collection_slot, test_ids: testIds },
    });
    await Promise.all([API.refreshLabs(), API.refreshDashboard()]);
  },
  async updateBooking(id, patch) {
    await req('labs.php?action=update', { method: 'PATCH', body: { booking_id: id, patch } });
    await Promise.all([API.refreshLabs(), API.refreshDashboard()]);
  },

  /* staff & admin */
  dashboard: () => state.dashboard,
  staff: type => state.Field_Staff.filter(s => !type || s.staff_type === type).map(s => ({ ...s, name: API.name(s.user_id) })),
  async setAvailable(id, v) {
    await req('admin.php?action=staff_availability', { body: { user_id: id, is_available: v ? 1 : 0 } });
    await API.refreshUsers();
  },
  async verifyDoctor(id, v) {
    await req('admin.php?action=verify_doctor', { body: { doctor_id: id, is_verified: v ? 1 : 0 } });
    await API.refreshUsers();
  },
};
