<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = db();
$action = $_GET['action'] ?? '';
$m = method();

if ($m === 'GET' && ($action === 'dashboard' || $action === '')) {
    require_role('Admin');

    $summary = $pdo->query(
        'SELECT COALESCE(SUM(total_amount), 0) AS revenue, COUNT(*) AS orders_count
         FROM v_order_totals
         WHERE order_status <> "Cancelled"'
    )->fetch();

    $labCount = (int)$pdo->query(
        'SELECT COUNT(*) FROM Lab_Booking WHERE status <> "Cancelled"'
    )->fetchColumn();

    $monthly = $pdo->query(
        'SELECT DATE_FORMAT(order_date, "%Y-%m") AS month, SUM(total_amount) AS revenue
         FROM v_order_totals
         WHERE order_status <> "Cancelled"
         GROUP BY month
         ORDER BY month ASC'
    )->fetchAll();

    $categories = $pdo->query(
        'SELECT g.category, SUM(oi.quantity) AS units
         FROM Order_Items oi
         JOIN `Order` o ON o.order_id = oi.order_id
         JOIN Medicine m ON m.medicine_id = oi.medicine_id
         JOIN Generic_Drug g ON g.generic_name = m.generic_name
         WHERE o.order_status <> "Cancelled"
         GROUP BY g.category
         ORDER BY units DESC'
    )->fetchAll();

    $consults = $pdo->query(
        'SELECT a.doctor_id, CONCAT(u.first_name, " ", u.last_name) AS doctor_name, COUNT(*) AS visits
         FROM Appointment a
         JOIN `User` u ON u.user_id = a.doctor_id
         WHERE a.status = "Completed"
         GROUP BY a.doctor_id, doctor_name
         ORDER BY visits DESC'
    )->fetchAll();

    $patients = $pdo->query(
        'SELECT o.patient_id, CONCAT(u.first_name, " ", u.last_name) AS patient_name, SUM(o.total_amount) AS spent
         FROM v_order_totals o
         JOIN `User` u ON u.user_id = o.patient_id
         WHERE o.order_status <> "Cancelled"
         GROUP BY o.patient_id, patient_name
         ORDER BY spent DESC'
    )->fetchAll();

    json_ok([
        'revenue' => (float)$summary['revenue'],
        'orders_count' => (int)$summary['orders_count'],
        'lab_bookings_count' => $labCount,
        'monthly' => array_map(fn($r) => ['month' => $r['month'], 'revenue' => (float)$r['revenue']], $monthly),
        'categories' => array_map(fn($r) => ['category' => $r['category'], 'units' => (int)$r['units']], $categories),
        'consults' => array_map(fn($r) => ['doctor_id' => (int)$r['doctor_id'], 'doctor_name' => $r['doctor_name'], 'visits' => (int)$r['visits']], $consults),
        'patients' => array_map(fn($r) => ['patient_id' => (int)$r['patient_id'], 'patient_name' => $r['patient_name'], 'spent' => (float)$r['spent']], $patients),
    ]);
}

if ($m === 'POST' && $action === 'verify_doctor') {
    require_role('Admin');
    $in = read_json();
    $docId = int_field($in, 'doctor_id', true, 1);
    $verified = !empty($in['is_verified']) ? 1 : 0;

    $upd = $pdo->prepare('UPDATE Doctor SET is_verified = ? WHERE user_id = ?');
    $upd->execute([$verified, $docId]);
    json_ok(['ok' => true, 'is_verified' => $verified]);
}

if ($m === 'POST' && $action === 'staff_availability') {
    $uid = require_role('Field_Staff', 'Admin');
    $in = read_json();
    $targetId = has_role($uid, 'Admin') ? (int_field($in, 'user_id', false, 1) ?? $uid) : $uid;
    $available = !empty($in['is_available']) ? 1 : 0;

    $upd = $pdo->prepare('UPDATE Field_Staff SET is_available = ? WHERE user_id = ?');
    $upd->execute([$available, $targetId]);
    json_ok(['ok' => true, 'is_available' => $available]);
}

json_err('Unknown admin action.', 404);
