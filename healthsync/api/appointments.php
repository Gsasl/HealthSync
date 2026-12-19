<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = db();
$action = $_GET['action'] ?? '';
$m = method();

if ($m === 'GET' && $action === 'slots') {
    require_auth();
    $docId = int_field($_GET, 'doctor_id', true, 1);
    $chamberNo = int_field($_GET, 'chamber_no', true, 1);
    $date = valid_date(str_field($_GET, 'date', true, 10), 'appointment date');

    $stmt = $pdo->prepare(
        'SELECT time_slot FROM Appointment WHERE doctor_id = ? AND chamber_no = ? AND appointment_date = ?'
    );
    $stmt->execute([$docId, $chamberNo, $date]);
    json_ok(['taken' => $stmt->fetchAll(PDO::FETCH_COLUMN)]);
}

if ($m === 'GET') {
    $uid = require_auth();
    $roles = user_roles($pdo, $uid);
    $isAdmin = in_array('Admin', $roles, true);
    $isDoctor = in_array('Doctor', $roles, true);

    if ($isAdmin) {
        $rows = $pdo->query('SELECT * FROM Appointment ORDER BY appointment_date DESC, appointment_id DESC')->fetchAll();
    } else {
        $stmt = $pdo->prepare(
            'SELECT * FROM Appointment WHERE patient_id = ?' . ($isDoctor ? ' OR doctor_id = ?' : '') . ' ORDER BY appointment_date DESC, appointment_id DESC'
        );
        $stmt->execute($isDoctor ? [$uid, $uid] : [$uid]);
        $rows = $stmt->fetchAll();
    }

    $appointments = array_map(fn($r) => [
        'appointment_id' => (int)$r['appointment_id'],
        'appointment_date' => $r['appointment_date'],
        'time_slot' => $r['time_slot'],
        'status' => $r['status'],
        'patient_id' => (int)$r['patient_id'],
        'doctor_id' => (int)$r['doctor_id'],
        'chamber_no' => (int)$r['chamber_no'],
    ], $rows);

    // Expose booked slot keys without leaking other patients' identities
    $slotsRaw = $pdo->query(
        'SELECT doctor_id, chamber_no, appointment_date, time_slot FROM Appointment ORDER BY appointment_date DESC'
    )->fetchAll();
    $bookedSlots = array_map(fn($r) => [
        'doctor_id' => (int)$r['doctor_id'],
        'chamber_no' => (int)$r['chamber_no'],
        'appointment_date' => $r['appointment_date'],
        'time_slot' => $r['time_slot'],
    ], $slotsRaw);

    json_ok([
        'Appointment' => $appointments,
        'booked_slots' => $bookedSlots,
    ]);
}

if ($m === 'POST' && ($action === 'book' || $action === '')) {
    $uid = require_role('Patient');
    $in = read_json();
    $docId = int_field($in, 'doctor_id', true, 1);
    $chamberNo = int_field($in, 'chamber_no', true, 1);
    $date = valid_date(str_field($in, 'appointment_date', true, 10), 'appointment date');
    $slot = str_field($in, 'time_slot', true, 40);

    if ($date < today_date()) {
        json_err('Pick a date from today onwards.', 400);
    }
    if ($docId === $uid) {
        json_err('You cannot book an appointment with yourself.', 400);
    }

    $docChk = $pdo->prepare('SELECT is_verified FROM Doctor WHERE user_id = ?');
    $docChk->execute([$docId]);
    $verified = $docChk->fetchColumn();
    if ($verified === false) {
        json_err('Doctor not found.', 404);
    }
    if (!(int)$verified) {
        json_err('This doctor is not yet verified.', 400);
    }

    $chChk = $pdo->prepare('SELECT 1 FROM Chamber WHERE doctor_id = ? AND chamber_no = ?');
    $chChk->execute([$docId, $chamberNo]);
    if (!$chChk->fetchColumn()) {
        json_err('Chamber not found.', 404);
    }

    $taken = $pdo->prepare(
        'SELECT 1 FROM Appointment WHERE doctor_id = ? AND chamber_no = ? AND appointment_date = ? AND time_slot = ? LIMIT 1'
    );
    $taken->execute([$docId, $chamberNo, $date, $slot]);
    if ($taken->fetchColumn()) {
        json_err('That slot is already taken.', 409);
    }

    $ins = $pdo->prepare(
        'INSERT INTO Appointment (appointment_date, time_slot, status, patient_id, doctor_id, chamber_no)
         VALUES (?, ?, "Scheduled", ?, ?, ?)'
    );
    $ins->execute([$date, $slot, $uid, $docId, $chamberNo]);
    json_ok(['appointment_id' => (int)$pdo->lastInsertId()], 201);
}

if (($m === 'PATCH' || $m === 'POST') && $action === 'status') {
    $uid = require_auth();
    $in = read_json();
    $id = int_field($in, 'appointment_id', true, 1);
    $status = str_field($in, 'status', true, 20);
    if (!in_array($status, ['Scheduled', 'Completed', 'Cancelled'], true)) {
        json_err('Invalid appointment status.', 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM Appointment WHERE appointment_id = ?');
    $stmt->execute([$id]);
    $appt = $stmt->fetch();
    if (!$appt) {
        json_err('Appointment not found.', 404);
    }

    $roles = user_roles($pdo, $uid);
    $isAdmin = in_array('Admin', $roles, true);
    $isOwnerPatient = (int)$appt['patient_id'] === $uid;
    $isOwnerDoctor = (int)$appt['doctor_id'] === $uid;

    if (!$isAdmin && !($isOwnerPatient && $status === 'Cancelled') && !$isOwnerDoctor) {
        json_err('You do not have permission to update this appointment.', 403);
    }

    $pdo->prepare('UPDATE Appointment SET status = ? WHERE appointment_id = ?')->execute([$status, $id]);
    json_ok(['ok' => true]);
}

json_err('Unknown appointments action.', 404);
