/* HealthSync UI. Hash router + one render function per screen. All data goes through API (api.js). */
const $ = (s, el = document) => el.querySelector(s);
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const tk = n => '৳' + Number(n).toLocaleString('en-BD', { maximumFractionDigits: 2 });
const day = iso => new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
const label = s => s.replace(/_/g, ' ');
const TONE = { Completed: 'ok', Delivered: 'ok', Report_Ready: 'ok', Active: 'ok', Fulfilled: 'ok', Cancelled: 'bad', Expired: 'bad', Pending: 'warn', Scheduled: 'warn', Assigned: 'warn', Processing: 'warn', Collected: 'warn', Verified: 'warn', Dispatched: 'warn' };
const badge = s => `<span class="badge ${TONE[s] || ''}">${esc(label(s))}</span>`;
const opts = (list, sel) => list.map(o => `<option ${o === sel ? 'selected' : ''} value="${esc(o)}">${esc(label(o))}</option>`).join('');
const head = (title, sub = '', right = '') => `<div class="head"><div><h1>${title}</h1><div class="muted">${sub}</div></div>${right}</div>`;
const empty = t => `<div class="empty">${t}</div>`;
const table = (cols, rows) => rows.length ? `<div class="tablewrap"><table><thead><tr>${cols.map(c => `<th>${c}</th>`).join('')}</tr></thead><tbody>${rows.map(r => `<tr>${r.map((c, i) => `<td data-label="${esc(cols[i])}"><div>${c}</div></td>`).join('')}</tr>`).join('')}</tbody></table></div>` : empty('Nothing here yet.');
const safeLink = u => /^https?:\/\//i.test(u || '') ? `<a href="${esc(u)}" target="_blank" rel="noopener">Open report</a>` : esc(u);

const by = id => id ? esc(API.name(id)) : '<span class="muted">—</span>';
const I = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
const ICONS = {
  home: I('<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>'),
  doctors: I('<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4M11 8v6M8 11h6"/>'),
  appointments: I('<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>'),
  record: I('<path d="M12 20S4 15 4 9a4 4 0 0 1 8-1 4 4 0 0 1 8 1c0 6-8 11-8 11z"/>'),
  prescriptions: I('<rect x="5" y="3" width="14" height="18" rx="3"/><path d="M9 8h6M9 12h6M9 16h3"/>'),
  medicines: I('<rect x="2.5" y="8.5" width="19" height="7" rx="3.5" transform="rotate(-40 12 12)"/><path d="M9.5 9.5l5 5"/>'),
  orders: I('<path d="M4 8l8-5 8 5v8l-8 5-8-5z"/><path d="M4 8l8 5 8-5M12 13v8"/>'),
  labs: I('<path d="M9 3h6M10 3v6L4.5 19a1.5 1.5 0 0 0 1.3 2h12.4a1.5 1.5 0 0 0 1.3-2L14 9V3M7.5 15h9"/>'),
  chambers: I('<path d="M4 21V5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v16M2 21h20M12 7v6M9 10h6"/>'),
  inventory: I('<path d="M3 7h18v14H3zM3 7l2-4h14l2 4M9 12h6"/>'),
  catalog: I('<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><path d="M17.5 14v7M14 17.5h7"/>'),
  safety: I('<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M12 8v5M12 16.5v.1"/>'),
  profile: I('<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>'),
  more: I('<path d="M5 12h.1M12 12h.1M19 12h.1" stroke-width="3"/>'),
};
const av = name => `<span class="av" aria-hidden="true">${esc(name.replace(/^Dr\. /, '').split(' ').map(w => w[0]).slice(0, 2).join(''))}</span>`;
const stat = (icon, lab, val, href) => `<${href ? `a href="#${href}"` : 'div'} class="card stat"><span class="ico">${ICONS[icon]}</span><span class="muted small">${lab}</span><b>${val}</b></${href ? 'a' : 'div'}>`;
function track(status) {
  if (status === 'Cancelled') return badge(status);
  const steps = ['Pending', 'Verified', 'Dispatched', 'Delivered'], at = steps.indexOf(status);
  return `<div class="track" role="img" aria-label="${status}, step ${at + 1} of 4">${steps.map((_, i) => `<i class="${i <= at ? 'on' : ''}"></i>`).join('')}<span>${status}</span></div>`;
}
let session = JSON.parse(localStorage.getItem('healthsync-session') || 'null');
let cart = JSON.parse(localStorage.getItem('healthsync-cart') || '{}');
const me = () => session.id;
const keep = () => { localStorage.setItem('healthsync-session', JSON.stringify(session)); keepCart(); };
const keepCart = () => localStorage.setItem('healthsync-cart', JSON.stringify(cart));

function toast(msg, bad) {
  $('.toast')?.remove();
  const t = Object.assign(document.createElement('div'), { className: 'toast' + (bad ? ' bad' : ''), textContent: msg });
  t.setAttribute('role', 'status'); document.body.append(t); setTimeout(() => t.remove(), 3500);
}
function run(fn, ok) {
  try { fn(); $('#modal').close(); render(); if (ok) toast(ok); }
  catch (e) { $('#modal').close(); toast(e.message, true); }
}
function modal(html, onSubmit, submit = 'Save') {
  const d = $('#modal');
  d.innerHTML = `<form class="stack">${html}<div class="row"><button class="btn">${onSubmit ? submit : 'OK'}</button><button type="button" class="btn ghost" data-close>Cancel</button></div></form>`;
  $('[data-close]', d).onclick = () => d.close();
  $('form', d).onsubmit = e => { e.preventDefault(); onSubmit ? onSubmit(new FormData(e.target), e.target) : d.close(); };
  d.showModal(); return d;
}

/* visiting_hours "Sat-Wed 5:00 PM - 9:00 PM" -> days + 30-minute slots */
function parseHours(s) {
  const D = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const m = s.match(/^(\w{3})(?:-(\w{3}))?\s+(\d+):(\d+)\s*(AM|PM)\s*-\s*(\d+):(\d+)\s*(AM|PM)$/i);
  if (!m) return { days: [0, 1, 2, 3, 4, 5, 6], slots: [s] };
  const a = D.indexOf(m[1]), b = m[2] ? D.indexOf(m[2]) : a, days = [];
  for (let i = a; ; i = (i + 1) % 7) { days.push(i); if (i === b) break; }
  const mins = (h, mm, p) => (h % 12 + (/pm/i.test(p) ? 12 : 0)) * 60 + +mm, slots = [];
  for (let t = mins(+m[3], m[4], m[5]); t < mins(+m[6], m[7], m[8]); t += 30)
    slots.push(`${Math.floor(t / 60) % 12 || 12}:${String(t % 60).padStart(2, '0')} ${t < 720 ? 'AM' : 'PM'}`);
  return { days, slots };
}

/* ---------- patient ---------- */
const patient = {
  home() {
    const id = me(), t = today();
    const appts = API.appointments(a => a.patient_id === id && a.status === 'Scheduled' && a.appointment_date >= t);
    const orders = API.orders(o => o.patient_id === id && !['Delivered', 'Cancelled'].includes(o.order_status));
    const refills = API.prescriptions(p => p.patient_id === id && p.status === 'Active').flatMap(p => p.items.map(i => ({ ...i, due: addDays(p.issue_date, i.duration_days) }))).sort((a, b) => a.due.localeCompare(b.due));
    return head(`Hi, ${esc(API.user(id).first_name)}`, 'Here is what is coming up.') + `
      <div class="grid">
        ${stat('appointments', 'Upcoming appointments', appts.length, 'appointments')}
        ${stat('orders', 'Orders in progress', orders.length, 'orders')}
        ${stat('labs', 'Lab reports ready', API.bookings(b => b.patient_id === id && b.status === 'Report_Ready').length, 'labs')}
      </div>
      <h2>Refill and dosage reminders</h2>
      ${table(['Medicine', 'Dosage', 'Refill by'], refills.map(r => [esc(r.brand_name), esc(r.dosage), `${day(r.due)} ${r.due < t ? '<span class="badge bad">Overdue</span>' : r.due <= addDays(t, 7) ? '<span class="badge warn">This week</span>' : ''}`]))}`;
  },
  doctors() {
    return head('Find a doctor', 'Search by name, or filter by specialization, hospital and fee.') + `
      <input id="dq" type="search" placeholder="Search doctors…" aria-label="Search doctors" style="margin-bottom:10px">
      <div class="two" style="grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));margin-bottom:14px">
        <select id="spec" aria-label="Specialization"><option value="">All specializations</option>${opts([...new Set(API.doctors().map(d => d.specialization))])}</select>
        <select id="hosp" aria-label="Hospital"><option value="">All hospitals</option>${opts([...new Set(API.doctors().flatMap(d => d.chambers.map(c => c.chamber_name)))])}</select>
        <input id="fee" type="number" min="0" placeholder="Maximum fee (৳)" aria-label="Maximum fee">
      </div><div class="grid" id="list"></div>`;
  },
  appointments() {
    return head('My appointments', '', '<a class="btn" href="#doctors">Book new</a>') +
      table(['Date', 'Time', 'Doctor', 'Chamber', 'Status', ''], API.appointments(a => a.patient_id === me()).map(a => [day(a.appointment_date), esc(a.time_slot), 'Dr. ' + esc(API.name(a.doctor_id)), esc(API.chambers(a.doctor_id).find(c => c.chamber_no === a.chamber_no)?.chamber_name), badge(a.status),
        a.status === 'Scheduled' ? `<button class="btn danger" data-act="cancelAppt" data-id="${a.appointment_id}">Cancel</button>` : '']));
  },
  record() {
    const p = API.patient(me()), h = API.history(me());
    return head('My health record', '', '<button class="btn" data-act="addHistory">Add to record</button>') + `
      <div class="grid"><div class="card"><h3>Profile</h3>
        <div>${esc(p.first_name)} ${esc(p.last_name)}, ${API.age(p)} years</div>
        <div>Blood group <span class="badge bad">${esc(p.blood_group)}</span></div>
        <div>Emergency contact: ${esc(p.emergency_contact)}</div>
        <div class="muted small">NID ${esc(p.nid)}<br>${esc(p.address)}</div></div>
      ${['Allergy', 'Chronic_Condition', 'Past_Surgery', 'Medication_History', 'External_Report'].map(k => `<div class="card"><h3>${label(k)}</h3>${h.filter(x => x.history_type === k).map(x => `<div style="overflow-wrap:anywhere">${safeLink(x.description)}${k === 'External_Report' ? ` <span class="muted small">${esc(x.description.split('/').pop())}</span>` : ''}</div>`).join('') || '<span class="muted">None recorded</span>'}</div>`).join('')}</div>`;
  },
  prescriptions() {
    return head('My prescriptions') + rxCards(API.prescriptions(p => p.patient_id === me()));
  },
  medicines() {
    return head('Medicines', 'Search by brand, generic name, manufacturer or category.', `<a class="btn" href="#cart">Cart (<span id="count">${Object.values(cart).reduce((a, b) => a + b, 0)}</span>)</a>`) + `
      <input id="q" type="search" placeholder="Try Paracetamol, Square, Respiratory…" aria-label="Search medicines" style="margin-bottom:14px"><div class="grid" id="list"></div>`;
  },
  cart() {
    const lines = Object.entries(cart).map(([id, q]) => ({ ...API.medicine(+id), q }));
    if (!lines.length) return head('Cart') + empty('Your cart is empty. <a href="#medicines">Browse medicines</a>');
    const needRx = lines.filter(l => l.requires_prescription);
    const rx = API.prescriptions(p => p.patient_id === me() && p.status === 'Active');
    const warns = API.warnings(me(), lines.map(l => l.medicine_id), null).filter(w => w.kind === 'Allergy');
    return head('Checkout') + table(['Medicine', 'Price', 'Quantity', 'Subtotal', ''], lines.map(l => [`${esc(l.brand_name)} ${l.requires_prescription ? '<span class="badge warn">Rx</span>' : ''}`, tk(l.unit_price),
      `<div class="row" style="flex-wrap:nowrap"><button class="btn ghost" data-act="qty" data-id="${l.medicine_id}" data-d="-1" aria-label="Less">−</button>${l.q}<button class="btn ghost" data-act="qty" data-id="${l.medicine_id}" data-d="1" aria-label="More">+</button></div>`,
      tk(l.q * l.unit_price), `<button class="btn danger" data-act="qty" data-id="${l.medicine_id}" data-d="-999">Remove</button>`])) + `
      <h2>Total: ${tk(lines.reduce((s, l) => s + l.q * l.unit_price, 0))}</h2>
      ${warns.map(w => `<div class="alert bad" style="margin-bottom:10px">⚠ ${esc(w.text)}</div>`).join('')}
      <form class="stack card" id="checkout" style="max-width:520px">
        <label class="f">Prescription ${needRx.length ? '(required for ' + needRx.map(l => esc(l.brand_name)).join(', ') + ')' : '(optional)'}
          <select name="rx"><option value="">None</option>${rx.map(p => `<option value="${p.prescription_id}">Rx #${p.prescription_id} · ${esc(p.diagnosis)} · Dr. ${esc(API.name(p.doctor_id))}</option>`).join('')}</select></label>
        <label class="f">Payment method<select name="pay">${opts(['bKash', 'Nagad', 'Cash on Delivery', 'Card'])}</select></label>
        <button class="btn">Place order</button></form>`;
  },
  orders() {
    return head('My orders') + table(['Order', 'Date', 'Items', 'Total', 'Payment', 'Status'], API.orders(o => o.patient_id === me()).map(o => ['#' + o.order_id, day(o.order_date), o.items.map(i => `${esc(i.brand_name)} × ${i.quantity}`).join('<br>'), tk(o.total_amount), esc(o.payment_method), track(o.order_status)]));
  },
  labs() {
    return head('Home lab tests', 'Pick your tests and a collection slot.') + `
      <form class="card stack" id="labform">
        <div class="grid">${API.tests().map(t => `<label class="row"><input type="checkbox" name="t" value="${t.test_id}"><span>${esc(t.test_name)}<br><span class="muted small">${esc(t.category)} · ${tk(t.price)}</span></span></label>`).join('')}</div>
        <div class="two"><label class="f">Collection date<input type="date" name="date" min="${today()}" required></label>
        <label class="f">Time<select name="slot">${opts(['07:30 AM - 08:30 AM', '08:00 AM - 09:00 AM', '08:30 AM - 09:30 AM', '09:00 AM - 10:00 AM', '10:00 AM - 11:00 AM'])}</select></label></div>
        <div><button class="btn">Book home collection</button></div></form>
      <h2>My bookings</h2>` +
      table(['Booking', 'Date', 'Tests', 'Total', 'Status', 'Report'], API.bookings(b => b.patient_id === me()).map(b => ['#' + b.booking_id, `${day(b.booking_date)}<br><span class="muted small">${esc(b.collection_slot)}</span>`, b.tests.map(t => esc(t.test_name)).join('<br>'), tk(b.total), badge(b.status), b.report_url ? safeLink(b.report_url) : '—']));
  },
};

function rxCards(list, own) {
  return list.length ? `<div class="grid">${list.map(p => `<div class="card">
    <div class="row between"><h3>Rx #${p.prescription_id}</h3>${badge(p.status)}</div>
    <div>${esc(p.diagnosis)}</div>
    <div class="muted small">${day(p.issue_date)} · Dr. ${esc(API.name(p.doctor_id))} · for ${esc(API.name(p.patient_id))}</div>
    ${p.items.map(i => `<div class="small"><b>${esc(i.brand_name)}</b> (${esc(i.generic_name)})<br>${esc(i.dosage)} · ${i.duration_days} days</div>`).join('')}
    ${own ? `<label class="f">Status<select data-change="rxStatus" data-id="${p.prescription_id}">${opts(['Active', 'Fulfilled', 'Expired'], p.status)}</select></label>` : ''}
  </div>`).join('')}</div>` : empty('No prescriptions.');
}

/* ---------- doctor ---------- */
const doctor = {
  home() {
    const rows = API.appointments(a => a.doctor_id === me());
    const d = API.doctors().find(x => x.user_id === me());
    return head(`Dr. ${esc(d.name)}`, `${esc(d.specialization)} · ${esc(d.bmdc_reg_no)}`) +
      (d.is_verified ? '' : '<div class="alert" style="margin-bottom:14px">Your BMDC registration is waiting for admin verification. You can’t issue prescriptions yet, and patients won’t see you in search.</div>') +
      table(['Date', 'Time', 'Patient', 'Chamber', 'Status', ''], rows.map(a => [day(a.appointment_date), esc(a.time_slot), esc(API.name(a.patient_id)), esc(d.chambers.find(c => c.chamber_no === a.chamber_no)?.chamber_name), badge(a.status),
        `<div class="row"><a class="btn ghost" href="#patient/${a.patient_id}">Record</a>${a.status === 'Scheduled' ? `<button class="btn" data-act="apptDone" data-id="${a.appointment_id}">Complete</button>` : ''}</div>`]));
  },
  patient(arg) {
    const id = +arg, d = API.doctors().find(x => x.user_id === me());
    if (!API.appointments(a => a.doctor_id === me() && a.patient_id === id).length) return empty('This patient has no appointment with you.');
    const p = API.patient(id), h = API.history(id);
    return head(esc(API.name(id)), `${API.age(p)} years · Blood group ${esc(p.blood_group)} · Emergency ${esc(p.emergency_contact)}`, d.is_verified ? `<button class="btn" data-act="newRx" data-id="${id}">Write prescription</button>` : '') + `
      <div class="grid">${['Allergy', 'Chronic_Condition', 'Past_Surgery', 'Medication_History', 'External_Report'].map(k => `<div class="card"><h3>${label(k)}</h3>${h.filter(x => x.history_type === k).map(x => `<div style="overflow-wrap:anywhere">${safeLink(x.description)}</div>`).join('') || '<span class="muted">None recorded</span>'}</div>`).join('')}</div>
      <h2>Prescriptions</h2>${rxCards(API.prescriptions(x => x.patient_id === id))}`;
  },
  prescriptions() {
    return head('Prescriptions I issued') + rxCards(API.prescriptions(p => p.doctor_id === me()), true);
  },
  chambers() {
    return head('My chambers', '', '<button class="btn" data-act="chamber">Add chamber</button>') + `<div class="grid">${API.chambers(me()).map(c => `<div class="card"><h3>${esc(c.chamber_name)}</h3><div class="muted small">${esc(c.location)}</div><div>${esc(c.visiting_hours)}</div><div>Consultation fee ${tk(c.consultation_fee)}</div><div><button class="btn ghost" data-act="chamber" data-id="${c.chamber_no}">Edit</button></div></div>`).join('')}</div>`;
  },
};

/* ---------- admin ---------- */
const assignSelect = (act, id, type, current) => `<select data-change="${act}" data-id="${id}" aria-label="Assign staff"><option value="">Unassigned</option>${API.staff(type).map(s => `<option value="${s.user_id}" ${s.user_id === current ? 'selected' : ''} ${!s.is_available && s.user_id !== current ? 'disabled' : ''}>${esc(s.name)}${s.is_available ? '' : ' (unavailable)'}</option>`).join('')}</select>`;
const admin = {
  home() {
    const orders = API.orders(o => o.order_status !== 'Cancelled');
    const month = {}, cat = {}, spend = {}, visits = {};
    for (const o of orders) {
      month[o.order_date.slice(0, 7)] = (month[o.order_date.slice(0, 7)] || 0) + o.total_amount;
      spend[o.patient_id] = (spend[o.patient_id] || 0) + o.total_amount;
      for (const i of o.items) cat[i.category] = (cat[i.category] || 0) + i.quantity;
    }
    for (const a of API.appointments(a => a.status === 'Completed')) visits[a.doctor_id] = (visits[a.doctor_id] || 0) + 1;
    const chart = (title, obj, name, fmt, sortKey) => {
      const e = Object.entries(obj).sort(sortKey ? (a, b) => a[0].localeCompare(b[0]) : (a, b) => b[1] - a[1]).slice(0, 6), max = Math.max(1, ...e.map(x => x[1]));
      return `<div class="card"><h3>${title}</h3>${e.map(([k, v]) => `<div><div class="row between small"><span>${esc(name(k))}</span><b>${fmt(v)}</b></div><div class="bar" style="width:${v / max * 100}%"></div></div>`).join('') || '<span class="muted">No data</span>'}</div>`;
    };
    return head('Dashboard', 'Revenue excludes cancelled orders.') + `
      <div class="grid">
        ${stat('medicines', 'Medicine revenue', tk(orders.reduce((s, o) => s + o.total_amount, 0)))}
        ${stat('orders', 'Orders', orders.length, 'orders')}
        ${stat('labs', 'Lab bookings', API.bookings(b => b.status !== 'Cancelled').length, 'labs')}
      </div><h2>Analytics</h2><div class="grid">
        ${chart('Monthly revenue', month, k => k, tk, true)}
        ${chart('Top-selling categories', cat, k => k, v => v + ' units')}
        ${chart('Completed consultations', visits, k => 'Dr. ' + API.name(+k), v => v)}
        ${chart('High-value patients', spend, k => API.name(+k), tk)}
      </div>`;
  },
  orders() {
    return head('Orders', 'Assign riders and move orders along.') + table(['Order', 'Patient', 'Items', 'Total', 'Rx', 'Processed by', 'Rider', 'Status'], API.orders(() => true).map(o => ['#' + o.order_id + `<br><span class="muted small">${day(o.order_date)}</span>`, esc(API.name(o.patient_id)), o.items.map(i => `${esc(i.brand_name)} × ${i.quantity}`).join('<br>'), tk(o.total_amount), o.prescription_id ? '#' + o.prescription_id : 'OTC', by(o.admin_id),
      assignSelect('rider', o.order_id, 'Delivery_Rider', o.delivery_staff_id),
      `<select data-change="orderStatus" data-id="${o.order_id}" aria-label="Order status">${opts(['Pending', 'Verified', 'Dispatched', 'Delivered', 'Cancelled'], o.order_status)}</select>`]));
  },
  labs() {
    return head('Lab bookings', 'Assign collectors and attach reports.') + table(['Booking', 'Patient', 'Tests', 'Assigned by', 'Collector', 'Status', 'Report'], API.bookings(() => true).map(b => ['#' + b.booking_id + `<br><span class="muted small">${day(b.booking_date)}</span>`, esc(API.name(b.patient_id)), b.tests.map(t => esc(t.test_name)).join('<br>'), by(b.admin_id),
      assignSelect('collector', b.booking_id, 'Lab_Collector', b.collector_staff_id),
      `<select data-change="labStatus" data-id="${b.booking_id}" aria-label="Booking status">${opts(['Pending', 'Assigned', 'Collected', 'Processing', 'Report_Ready', 'Cancelled'], b.status)}</select>`,
      `${b.report_url ? safeLink(b.report_url) + '<br>' : ''}<button class="btn ghost" data-act="report" data-id="${b.booking_id}">${b.report_url ? 'Replace' : 'Attach'}</button>`]));
  },
  inventory() {
    const t = today(), soon = addDays(t, 60), meds = API.medicines(), low = meds.filter(m => m.stock < m.reorder_level).sort((a, b) => b.is_emergency - a.is_emergency);
    return head('Pharmacy inventory', 'Stock counts exclude expired batches.', '<button class="btn" data-act="addBatch">Add stock</button>') + `
      <h2 style="margin-top:0">Low-stock alerts</h2>${table(['Medicine', 'Usable stock', 'Reorder level', ''], low.map(m => [esc(m.brand_name), m.stock, m.reorder_level, m.is_emergency ? '<span class="badge bad">Emergency drug</span>' : '<span class="badge warn">Low</span>']))}
      <h2>Batches</h2>${table(['Medicine', 'Batch', 'Expiry', 'Qty', 'Cost', 'Managed by'], API.batches().sort((a, b) => a.expiry_date.localeCompare(b.expiry_date)).map(b => [esc(b.brand_name), esc(b.batch_no), `${day(b.expiry_date)} ${b.expiry_date < t ? '<span class="badge bad">Expired</span>' : b.expiry_date <= soon ? '<span class="badge warn">Within 60 days</span>' : ''}`, b.stock_qty, tk(b.cost_price), by(b.admin_id)]))}
      <h2>Prices</h2>${table(['Medicine', 'Generic', 'Unit price', ''], meds.map(m => [esc(m.brand_name), esc(m.generic_name), tk(m.unit_price), `<button class="btn ghost" data-act="price" data-id="${m.medicine_id}">Edit</button>`]))}`;
  },
  catalog() {
    return head('Catalog', 'Generic drugs, medicines and lab tests.') + `
      <div class="head"><h3>Medicines</h3><button class="btn" data-act="addMedicine">Add medicine</button></div>
      ${table(['Brand', 'Generic', 'Manufacturer', 'Price', 'Reorder level'], API.medicines().map(m => [esc(m.brand_name), esc(m.generic_name), esc(m.manufacturer), tk(m.unit_price), m.reorder_level]))}
      <div class="head" style="margin:26px 0 12px"><h3>Generic drugs</h3><button class="btn" data-act="addGeneric">Add generic drug</button></div>
      ${table(['Generic name', 'Category', 'Prescription', 'Emergency'], API.generics().map(g => [esc(g.generic_name), esc(g.category), g.requires_prescription ? 'Required' : 'OTC', g.is_emergency ? '<span class="badge bad">Yes</span>' : 'No']))}
      <div class="head" style="margin:26px 0 12px"><h3>Lab tests</h3><button class="btn" data-act="addTest">Add lab test</button></div>
      ${table(['Test', 'Category', 'Price'], API.tests().map(t => [esc(t.test_name), esc(t.category), tk(t.price)]))}`;
  },
  safety() {
    const rows = API.prescriptions(p => p.status === 'Active').flatMap(p => API.warnings(p.patient_id, p.items.map(i => i.medicine_id), p.doctor_id, p.prescription_id).map(w => [badge(w.kind).replace('badge ', 'badge bad '), esc(API.name(p.patient_id)), `#${p.prescription_id} · Dr. ${esc(API.name(p.doctor_id))}`, esc(w.text)]));
    return head('Prescription safety review', 'Active prescriptions with an allergy match, or the same generic drug from another doctor.') + table(['Flag', 'Patient', 'Prescription', 'Why'], rows);
  },
  doctors() {
    return head('Doctor verification', 'Check the BMDC number before verifying.') + table(['Doctor', 'BMDC no.', 'Specialization', 'Status', ''], API.doctors().map(d => [esc(d.name), esc(d.bmdc_reg_no), esc(d.specialization), d.is_verified ? '<span class="badge ok">Verified</span>' : '<span class="badge warn">Waiting</span>', `<button class="btn ${d.is_verified ? 'danger' : ''}" data-act="verify" data-id="${d.user_id}">${d.is_verified ? 'Revoke' : 'Verify'}</button>`]));
  },
};

/* ---------- field staff ---------- */
const staff = {
  home() {
    const s = API.staff().find(x => x.user_id === me()), rider = s.staff_type === 'Delivery_Rider';
    const jobs = rider ? API.orders(o => o.delivery_staff_id === me()) : API.bookings(b => b.collector_staff_id === me());
    return head(rider ? 'My deliveries' : 'My sample collections', esc(s.name), `<button class="btn ${s.is_available ? '' : 'ghost'}" data-act="available">${s.is_available ? '● Available' : '○ Unavailable'}</button>`) +
      (jobs.length ? `<div class="grid">${jobs.map(j => {
        const u = API.user(j.patient_id), st = rider ? j.order_status : j.status;
        const next = rider ? { Verified: 'Dispatched', Dispatched: 'Delivered' }[st] : { Assigned: 'Collected', Collected: 'Processing' }[st];
        return `<div class="card"><div class="row between"><h3>${rider ? 'Order #' + j.order_id : 'Booking #' + j.booking_id}</h3>${badge(st)}</div>
          <div>${esc(API.name(j.patient_id))} · <a href="tel:${esc(u.phone)}">${esc(u.phone)}</a></div><div class="muted small">${esc(u.address)}</div>
          <div class="small">${rider ? j.items.map(i => `${esc(i.brand_name)} × ${i.quantity}`).join('<br>') + `<br><b>${tk(j.total_amount)}</b> · ${esc(j.payment_method)}` : `${day(j.booking_date)} · ${esc(j.collection_slot)}<br>` + j.tests.map(t => esc(t.test_name)).join('<br>')}</div>
          ${next ? `<div><button class="btn" data-act="advance" data-id="${rider ? j.order_id : j.booking_id}" data-to="${next}">Mark ${label(next).toLowerCase()}</button></div>` : ''}</div>`;
      }).join('')}</div>` : empty('No jobs assigned to you.'));
  },
};

function profile() {
  const u = API.user(me()), roles = API.roles(me());
  const sub = t => db[t].find(r => r.user_id === me());
  const f = (name, lab, value, attrs = '') => `<label class="f">${lab}<input name="${name}" value="${esc(value)}" ${attrs}></label>`;
  return head('My profile', roles.map(label).join(' · '), '<button class="btn ghost" data-act="signout">Sign out</button>') + `
    <form class="card stack" id="profile" style="max-width:640px">
      <div class="two">${f('first_name', 'First name', u.first_name, 'maxlength="50" required')}${f('last_name', 'Last name', u.last_name, 'maxlength="50" required')}</div>
      <div class="two">${f('', 'User ID', u.user_id, 'disabled')}${f('', 'NID', u.nid, 'disabled')}</div>
      <div class="two">${f('dob', 'Date of birth', u.dob, `type="date" max="${today()}" required`)}${f('', 'Age (derived)', API.age(u), 'disabled')}</div>
      <div class="two">${f('email', 'Email', u.email, 'type="email" maxlength="100" required')}${f('phone', 'Phone', u.phone, 'type="tel" maxlength="20" required')}</div>
      ${f('address', 'Address', u.address, 'maxlength="255" required')}
      ${roles.includes('Patient') ? `<h3>Patient</h3><div class="two"><label class="f">Blood group<select name="blood_group">${opts(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], sub('Patient').blood_group)}</select></label>${f('emergency_contact', 'Emergency contact', sub('Patient').emergency_contact, 'type="tel" maxlength="20" required')}</div>` : ''}
      ${roles.includes('Doctor') ? `<h3>Doctor</h3><div class="two">${f('', 'BMDC registration no.', sub('Doctor').bmdc_reg_no, 'disabled')}${f('specialization', 'Specialization', sub('Doctor').specialization, 'maxlength="100" required')}</div><div>${sub('Doctor').is_verified ? '<span class="badge ok">Verified</span>' : '<span class="badge warn">Waiting for verification</span>'}</div>` : ''}
      ${roles.includes('Field_Staff') ? `<h3>Field staff</h3><div class="two">${f('', 'Staff type', label(sub('Field_Staff').staff_type), 'disabled')}<label class="f">Availability<select name="is_available"><option value="1">Available</option><option value="0" ${sub('Field_Staff').is_available ? '' : 'selected'}>Unavailable</option></select></label></div>` : ''}
      ${roles.length > 1 ? `<label class="f">Using HealthSync as<select data-role>${opts(roles, session.role)}</select></label>` : ''}
      <div><button class="btn">Save changes</button></div></form>`;
}
for (const v of [patient, doctor, admin, staff]) v.profile = profile;

const ROLES = {
  Patient: { views: patient, nav: [['home', 'Home'], ['doctors', 'Find a doctor'], ['appointments', 'Appointments'], ['record', 'Health record'], ['prescriptions', 'Prescriptions'], ['medicines', 'Medicines'], ['orders', 'Orders'], ['labs', 'Lab tests'], ['profile', 'Profile']] },
  Doctor: { views: doctor, nav: [['home', 'Appointments'], ['prescriptions', 'Prescriptions'], ['chambers', 'Chambers'], ['profile', 'Profile']] },
  Admin: { views: admin, nav: [['home', 'Dashboard'], ['orders', 'Orders'], ['labs', 'Lab bookings'], ['inventory', 'Inventory'], ['catalog', 'Catalog'], ['safety', 'Safety review'], ['doctors', 'Doctors'], ['profile', 'Profile']] },
  Field_Staff: { views: staff, nav: [['home', 'My jobs'], ['profile', 'Profile']] },
};

/* ---------- actions ---------- */
const num = el => +el.dataset.id;
const actions = {
  cancelAppt: el => confirm('Cancel this appointment?') && run(() => API.setAppointment(num(el), 'Cancelled'), 'Appointment cancelled'),
  apptDone: el => run(() => API.setAppointment(num(el), 'Completed'), 'Marked completed'),
  verify: el => run(() => API.verifyDoctor(num(el), el.textContent === 'Verify'), 'Updated'),
  available: () => run(() => API.setAvailable(me(), !API.staff().find(s => s.user_id === me()).is_available)),
  advance: el => run(() => session.role && (API.staff().find(s => s.user_id === me()).staff_type === 'Delivery_Rider' ? API.updateOrder(num(el), { order_status: el.dataset.to }) : API.updateBooking(num(el), { status: el.dataset.to })), 'Status updated'),
  qty(el) {
    const id = num(el), n = (cart[id] || 0) + +el.dataset.d;
    if (n <= 0) delete cart[id]; else cart[id] = Math.min(n, API.medicine(id).stock);
    keepCart();
    render();
  },
  add(el) {
    const m = API.medicine(num(el));
    if ((cart[m.medicine_id] || 0) >= m.stock) return toast('No more in stock', true);
    cart[m.medicine_id] = (cart[m.medicine_id] || 0) + 1; keepCart();
    $('#count').textContent = Object.values(cart).reduce((a, b) => a + b, 0);
    toast(m.brand_name + ' added to cart');
  },
  signout() { session = null; cart = {}; keep(); render(); },
  more() { $('.sheet').classList.toggle('open'); },
  chamber(el) {
    const no = +el.dataset.id || null, c = no ? API.chambers(me()).find(x => x.chamber_no === no) : {};
    modal(`<h3>${no ? 'Edit chamber' : 'Add chamber'}</h3>
      <label class="f">Chamber name<input name="n" list="locs" maxlength="120" value="${esc(c.chamber_name)}" required></label>
      <datalist id="locs">${API.locations().map(l => `<option value="${esc(l.chamber_name)}">`).join('')}</datalist>
      <label class="f">Address (only needed for a new chamber name)<input name="l" maxlength="255"></label>
      <label class="f">Visiting hours<input name="h" maxlength="100" placeholder="Sat-Wed 5:00 PM - 9:00 PM" value="${esc(c.visiting_hours)}" required></label>
      <label class="f">Consultation fee (৳)<input name="f" type="number" min="0" step="0.01" value="${esc(c.consultation_fee)}" required></label>`,
      f => run(() => API.saveChamber(me(), no, { chamber_name: f.get('n').trim(), visiting_hours: f.get('h').trim(), consultation_fee: +f.get('f') }, f.get('l').trim()), 'Chamber saved'));
  },
  addGeneric() {
    modal(`<h3>Add generic drug</h3>
      <label class="f">Generic name<input name="n" maxlength="100" required></label>
      <label class="f">Category<input name="c" maxlength="60" required></label>
      <label class="row"><input type="checkbox" name="rx"> Requires a prescription</label>
      <label class="row"><input type="checkbox" name="em"> Emergency drug</label>`,
      f => run(() => API.addGeneric({ generic_name: f.get('n').trim(), category: f.get('c').trim(), requires_prescription: f.has('rx') ? 1 : 0, is_emergency: f.has('em') ? 1 : 0 }), 'Generic drug added'));
  },
  addMedicine() {
    modal(`<h3>Add medicine</h3>
      <label class="f">Brand name<input name="b" maxlength="120" required></label>
      <label class="f">Generic drug<select name="g">${opts(API.generics().map(g => g.generic_name))}</select></label>
      <label class="f">Manufacturer<input name="m" maxlength="120" required></label>
      <div class="two"><label class="f">Unit price (৳)<input name="p" type="number" min="0" step="0.01" required></label>
      <label class="f">Reorder level<input name="r" type="number" min="0" required></label></div>`,
      f => run(() => API.addMedicine({ brand_name: f.get('b').trim(), generic_name: f.get('g'), manufacturer: f.get('m').trim(), unit_price: +f.get('p'), reorder_level: +f.get('r') }), 'Medicine added'));
  },
  addTest() {
    modal(`<h3>Add lab test</h3>
      <label class="f">Test name<input name="n" maxlength="120" required></label>
      <label class="f">Category<input name="c" maxlength="60" required></label>
      <label class="f">Price (৳)<input name="p" type="number" min="0" step="0.01" required></label>`,
      f => run(() => API.addTest({ test_name: f.get('n').trim(), category: f.get('c').trim(), price: +f.get('p') }), 'Lab test added'));
  },
  addHistory() {
    modal(`<h3>Add to health record</h3>
      <label class="f">Type<select name="type">${opts(['Allergy', 'Chronic_Condition', 'Past_Surgery', 'Medication_History', 'External_Report'])}</select></label>
      <label class="f">Description (for a report or prescription scan, paste its link)<input name="text" maxlength="255" required></label>`,
      f => run(() => API.addHistory(me(), f.get('type'), f.get('text').trim()), 'Added to your record'));
  },
  report(el) {
    modal(`<h3>Lab report for booking #${num(el)}</h3><label class="f">Report link<input name="url" type="url" maxlength="255" placeholder="https://" required></label>`,
      f => run(() => API.updateBooking(num(el), { report_url: f.get('url'), status: 'Report_Ready', admin_id: me() }), 'Report attached'));
  },
  price(el) {
    const m = API.medicine(num(el));
    modal(`<h3>${esc(m.brand_name)}</h3><label class="f">Unit price (৳)<input name="p" type="number" min="0" step="0.01" value="${m.unit_price}" required></label>`,
      f => run(() => API.setPrice(m.medicine_id, +f.get('p')), 'Price updated'));
  },
  addBatch() {
    modal(`<h3>Add stock</h3>
      <label class="f">Medicine<select name="m">${API.medicines().map(m => `<option value="${m.medicine_id}">${esc(m.brand_name)}</option>`).join('')}</select></label>
      <label class="f">Batch number<input name="b" maxlength="40" required></label>
      <label class="f">Expiry date<input name="e" type="date" min="${today()}" required></label>
      <div class="two"><label class="f">Quantity<input name="q" type="number" min="1" required></label>
      <label class="f">Cost price (৳)<input name="c" type="number" min="0" step="0.01" required></label></div>`,
      f => run(() => API.addBatch({ medicine_id: +f.get('m'), batch_no: f.get('b').trim(), expiry_date: f.get('e'), stock_qty: +f.get('q'), cost_price: +f.get('c'), admin_id: me() }), 'Stock added'));
  },
  book(el) {
    const c = API.chambers(num(el)).find(x => x.chamber_no === +el.dataset.no), h = parseHours(c.visiting_hours);
    const d = modal(`<h3>Book Dr. ${esc(API.name(c.doctor_id))}</h3><div class="muted small">${esc(c.chamber_name)} · ${esc(c.visiting_hours)} · ${tk(c.consultation_fee)}</div>
      <label class="f">Date<input name="date" type="date" min="${today()}" required></label>
      <label class="f">Time slot<select name="slot" required><option value="">Pick a date first</option></select></label>`,
      f => run(() => API.book({ patient_id: me(), doctor_id: c.doctor_id, chamber_no: c.chamber_no, appointment_date: f.get('date'), time_slot: f.get('slot') }), 'Appointment booked'), 'Confirm booking');
    $('[name=date]', d).onchange = e => {
      const date = e.target.value, open = h.days.includes(new Date(date + 'T00:00:00').getDay());
      const taken = new Set(API.appointments(a => a.doctor_id === c.doctor_id && a.chamber_no === c.chamber_no && a.appointment_date === date).map(a => a.time_slot));
      const free = open ? h.slots.filter(s => !taken.has(s)) : [];
      $('[name=slot]', d).innerHTML = free.length ? opts(free) : `<option value="">${open ? 'Fully booked that day' : 'Chamber is closed that day'}</option>`;
    };
  },
  newRx(el) {
    const pid = num(el), meds = API.medicines();
    const line = () => `<div class="card rxline">
      <label class="f">Medicine<select class="med">${meds.map(m => `<option value="${m.medicine_id}">${esc(m.brand_name)} (${esc(m.generic_name)})</option>`).join('')}</select></label>
      <div class="two"><label class="f">Dosage<input class="dose" maxlength="80" placeholder="1 tab twice daily" required></label>
      <label class="f">Days<input class="days" type="number" min="1" value="7" required></label></div></div>`;
    const d = modal(`<h3>Prescription for ${esc(API.name(pid))}</h3>
      <label class="f">Diagnosis<input name="dx" maxlength="200" required></label>
      <div id="lines" style="display:grid;gap:10px">${line()}</div>
      <div><button type="button" class="btn ghost" id="more">+ Another medicine</button></div><div id="warns" style="display:grid;gap:8px"></div>`,
      f => run(() => API.issue({ diagnosis: f.get('dx').trim(), patient_id: pid, doctor_id: me() },
        [...d.querySelectorAll('.rxline')].map(l => ({ medicine_id: +$('.med', l).value, dosage: $('.dose', l).value.trim(), duration_days: +$('.days', l).value }))), 'Prescription issued'), 'Issue prescription');
    const check = () => $('#warns', d).innerHTML = API.warnings(pid, [...d.querySelectorAll('.med')].map(s => +s.value), me()).map(w => `<div class="alert bad">⚠ ${esc(w.text)}</div>`).join('');
    $('#more', d).onclick = () => { $('#lines', d).insertAdjacentHTML('beforeend', line()); check(); };
    $('#lines', d).onchange = check; check();
  },
};
const changes = {
  rxStatus: (id, v) => API.setRxStatus(id, v),
  rider: (id, v) => API.updateOrder(id, { delivery_staff_id: v ? +v : null, admin_id: me() }),
  orderStatus: (id, v) => API.updateOrder(id, { order_status: v, admin_id: me() }),
  collector: (id, v) => API.updateBooking(id, { collector_staff_id: v ? +v : null, admin_id: me() }),
  labStatus: (id, v) => API.updateBooking(id, { status: v, admin_id: me() }),
};

/* ---------- screens with live filtering ---------- */
function wire(page) {
  if (page === 'profile') {
    $('#profile').onsubmit = e => {
      e.preventDefault();
      const { blood_group, emergency_contact, specialization, is_available, ...u } = Object.fromEntries(new FormData(e.target)), extra = {};
      if (blood_group) extra.Patient = { blood_group, emergency_contact };
      if (specialization) extra.Doctor = { specialization };
      if (is_available) extra.Field_Staff = { is_available: +is_available };
      run(() => API.updateUser(me(), u, extra), 'Profile saved');
    };
    if ($('[data-role]')) $('[data-role]').onchange = e => switchRole(e.target.value);
  }
  if (session.role !== 'Patient') return;
  if (page === 'doctors') {
    const draw = () => {
      const q = $('#dq').value.trim().toLowerCase(), s = $('#spec').value, h = $('#hosp').value, max = +$('#fee').value || Infinity;
      const cards = API.doctors().filter(d => d.is_verified && d.user_id !== me() && d.name.toLowerCase().includes(q) && (!s || d.specialization === s))
        .map(d => ({ ...d, chambers: d.chambers.filter(c => (!h || c.chamber_name === h) && c.consultation_fee <= max) })).filter(d => d.chambers.length);
      $('#list').innerHTML = cards.map(d => `<div class="card"><div class="person">${av(d.name)}<div><h3>Dr. ${esc(d.name)}</h3><div class="muted small">${esc(d.specialization)}</div></div></div><div><span class="badge ok">✓ BMDC verified</span></div>
        ${d.chambers.map(c => `<div class="row between" style="border-top:1px solid var(--line);padding-top:10px"><div class="small" style="flex:1;min-width:150px"><b>${esc(c.chamber_name)}</b><br>${esc(c.visiting_hours)}<br>${tk(c.consultation_fee)}</div><button class="btn" data-act="book" data-id="${d.user_id}" data-no="${c.chamber_no}">Book</button></div>`).join('')}</div>`).join('') || empty('No doctors match those filters.');
    };
    ['dq', 'spec', 'hosp', 'fee'].forEach(id => $('#' + id).oninput = draw); draw();
  }
  if (page === 'medicines') {
    const draw = () => {
      const q = $('#q').value.trim().toLowerCase(), all = API.medicines();
      $('#list').innerHTML = all.filter(m => [m.brand_name, m.generic_name, m.manufacturer, m.category].join(' ').toLowerCase().includes(q)).map(m => {
        const alt = all.filter(x => x.generic_name === m.generic_name && x.unit_price < m.unit_price && x.stock > 0).sort((a, b) => a.unit_price - b.unit_price);
        return `<div class="card"><div class="row between"><h3>${esc(m.brand_name)}</h3>${m.requires_prescription ? '<span class="badge warn">Prescription</span>' : '<span class="badge ok">OTC</span>'}</div>
          <div class="muted small">${esc(m.generic_name)} · ${esc(m.category)}<br>${esc(m.manufacturer)}</div>
          ${alt.length ? `<details class="small"><summary>${alt.length} cheaper alternative${alt.length > 1 ? 's' : ''}</summary>${alt.map(a => `<div>${esc(a.brand_name)}: ${tk(a.unit_price)}</div>`).join('')}</details>` : ''}
          <div class="row between" style="margin-top:auto"><b>${tk(m.unit_price)}</b><button class="btn" data-act="add" data-id="${m.medicine_id}" ${m.stock ? '' : 'disabled'}>${m.stock ? 'Add to cart' : 'Out of stock'}</button></div></div>`;
      }).join('') || empty('No medicines match that search.');
    };
    $('#q').oninput = draw; draw();
  }
  if (page === 'cart' && $('#checkout')) $('#checkout').onsubmit = e => {
    e.preventDefault(); const f = new FormData(e.target);
    try { const id = API.placeOrder(me(), cart, f.get('pay'), +f.get('rx') || null); cart = {}; keepCart(); location.hash = 'orders'; toast(`Order #${id} placed`); }
    catch (err) { toast(err.message, true); }
  };
  if (page === 'labs') $('#labform').onsubmit = e => {
    e.preventDefault(); const f = new FormData(e.target);
    run(() => API.bookLab(me(), f.get('date'), f.get('slot'), f.getAll('t').map(Number)), 'Home collection booked');
  };
}

/* ---------- auth ---------- */
function enter(user) {
  session = { id: user.user_id, role: API.roles(user.user_id)[0] }; cart = {}; keep();
  history.replaceState(null, '', '#home'); render();
}
function authScreen(register) {
  const demos = [['Patient', 14], ['Doctor', 8], ['Admin', 1], ['Delivery rider', 3], ['Lab collector', 6], ['Unverified doctor', 13]];
  $('#app').innerHTML = `<div class="auth"><section class="hero"><div class="logo"><i>+</i>HealthSync</div>
    <div><h2>Your health, in one place.</h2><p>Book doctors, order medicines and get lab tests done at home.</p>
    <ul><li>${ICONS.doctors}<span>BMDC-verified doctors</span></li><li>${ICONS.medicines}<span>Prescription-checked pharmacy</span></li><li>${ICONS.labs}<span>Home sample collection</span></li><li>${ICONS.record}<span>One health record</span></li></ul></div></section>
  <div class="card"><div class="logo"><i>+</i>HealthSync</div>
    ${register ? `<h1>Create an account</h1><form class="stack" id="reg">
      <label class="f">I am a<select name="role"><option>Patient</option><option>Doctor</option></select></label>
      <div class="two"><label class="f">First name<input name="first_name" maxlength="50" required></label><label class="f">Last name<input name="last_name" maxlength="50" required></label></div>
      <label class="f">NID<input name="nid" maxlength="20" required></label>
      <label class="f">Email<input name="email" type="email" maxlength="100" required></label>
      <label class="f">Phone<input name="phone" type="tel" maxlength="20" required></label>
      <div class="two"><label class="f">Date of birth<input name="dob" type="date" max="${today()}" required></label><label class="f">Password<input name="password" type="password" minlength="8" autocomplete="new-password" required></label></div>
      <label class="f">Address<input name="address" maxlength="255" required></label>
      <div id="extra" class="stack" style="display:grid;gap:12px"></div>
      <button class="btn">Create account</button></form><button class="btn ghost" id="swap">I already have an account</button>`
    : `<div><h1>Welcome back</h1><div class="muted">Sign in to continue.</div></div><form class="stack" id="login">
      <label class="f">Email<input name="email" type="email" autocomplete="username" required></label>
      <label class="f">Password<input name="password" type="password" autocomplete="current-password" required></label>
      <button class="btn">Sign in</button></form><button class="btn ghost" id="swap">Create an account</button>
      <div><div class="muted small" style="margin-bottom:8px">Or try a demo account, one tap and you’re in</div>
      <div class="demo">${demos.map(([n, id]) => `<button class="btn ghost" data-demo="${id}">${n}</button>`).join('')}</div></div>`}
  </div></div>`;
  $('#swap').onclick = () => authScreen(!register);
  if (register) {
    const extra = () => $('#extra').innerHTML = $('[name=role]').value === 'Doctor'
      ? '<label class="f">BMDC registration number<input name="bmdc_reg_no" maxlength="30" required></label><label class="f">Specialization<input name="specialization" maxlength="100" required></label>'
      : `<label class="f">Blood group<select name="blood_group">${opts(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])}</select></label><label class="f">Emergency contact<input name="emergency_contact" type="tel" maxlength="20" required></label>`;
    $('[name=role]').onchange = extra; extra();
    $('#reg').onsubmit = e => {
      e.preventDefault(); const f = Object.fromEntries(new FormData(e.target));
      const { role, bmdc_reg_no, specialization, blood_group, emergency_contact, ...u } = f;
      try { enter(API.register(u, role, role === 'Doctor' ? { bmdc_reg_no, specialization } : { blood_group, emergency_contact })); }
      catch (err) { toast(err.message, true); }
    };
  } else {
    $('#login').onsubmit = e => { e.preventDefault(); try { enter(API.login(new FormData(e.target).get('email'))); } catch (err) { toast(err.message, true); } };
    document.querySelectorAll('[data-demo]').forEach(b => b.onclick = () => enter(API.user(+b.dataset.demo)));
  }
}

/* ---------- router ---------- */
function switchRole(r) { session.role = r; keep(); history.replaceState(null, '', '#home'); render(); }
const link = (k, n, page) => `<a href="#${k}" class="${k === page ? 'on' : ''}">${ICONS[k] || ''}<span>${n}</span></a>`;
function tabbar(nav, page) { // phone: up to 5 tabs, the rest under "More"
  const fits = nav.length <= 5, main = fits ? nav : nav.slice(0, 4), rest = fits ? [] : nav.slice(4);
  return `<nav class="tabs">${main.map(([k, n]) => link(k, n, page)).join('')}${fits ? '' : `<button data-act="more" class="${rest.some(([k]) => k === page) ? 'on' : ''}">${ICONS.more}<span>More</span></button>`}</nav>
    ${fits ? '' : `<div class="sheet">${rest.map(([k, n]) => link(k, n, page)).join('')}</div>`}`;
}
function render() {
  if (!session || !API.user(session.id)) return authScreen(false);
  const role = ROLES[session.role], roles = API.roles(session.id);
  let [page, arg] = (location.hash.slice(1) || 'home').split('/');
  if (!Object.hasOwn(role.views, page)) page = 'home';
  $('#app').innerHTML = `<div class="shell"><aside class="side"><div class="logo"><i>+</i>HealthSync</div>
    <nav class="nav">${role.nav.map(([k, n]) => link(k, n, page)).join('')}</nav>
    <div class="me"><div class="who person">${av(API.name(session.id))}<b>${esc(API.name(session.id))}</b></div>
      ${roles.length > 1 ? `<select id="role" aria-label="Switch role">${opts(roles, session.role)}</select>` : `<div class="muted">${label(session.role)}</div>`}
      <button class="btn ghost" id="out">Sign out</button></div></aside>
    <main>${role.views[page](arg)}</main>${tabbar(role.nav, page)}</div>`;
  $('#out').onclick = () => { session = null; cart = {}; keep(); render(); };
  if ($('#role')) $('#role').onchange = e => switchRole(e.target.value);
  wire(page);
}
document.addEventListener('click', e => { const el = e.target.closest('[data-act]'); if (el) actions[el.dataset.act](el); });
document.addEventListener('change', e => { const el = e.target.closest('[data-change]'); if (el) run(() => changes[el.dataset.change](num(el), el.value), 'Saved'); });
function paintTheme() {
  const dark = document.documentElement.dataset.theme === 'dark', b = $('#theme');
  b.innerHTML = dark ? I('<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5L19 19M19 5l-1.5 1.5M6.5 17.5L5 19"/>') : I('<path d="M20 14.5A8.5 8.5 0 1 1 9.5 4a7 7 0 0 0 10.5 10.5z"/>');
  b.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
}
$('#theme').onclick = () => {
  const r = document.documentElement;
  localStorage.setItem('healthsync-theme', r.dataset.theme = r.dataset.theme === 'dark' ? 'light' : 'dark');
  paintTheme();
};
paintTheme();
addEventListener('hashchange', () => { render(); scrollTo(0, 0); });
render();
