<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = db();
$action = $_GET['action'] ?? '';
$m = method();

if ($m === 'GET' && $action === 'warnings') {
    $uid = require_auth();
    $patientId = int_field($_GET, 'patient_id', true, 1);
    $rawIds = trim((string)($_GET['medicine_ids'] ?? ''));
    $ids = $rawIds === '' ? [] : array_values(array_filter(array_map('intval', explode(',', $rawIds)), fn($x) => $x > 0));
    $doctorId = int_field($_GET, 'doctor_id', false, 1);
    $skipRx = int_field($_GET, 'skip_rx', false, 1);

    $roles = user_roles($pdo, $uid);
    if (!in_array('Admin', $roles, true) && !in_array('Doctor', $roles, true) && $patientId !== $uid) {
        json_err('Forbidden.', 403);
    }

    json_ok(['warnings' => check_rx_warnings($pdo, $patientId, $ids, $doctorId, $skipRx)]);
}

if ($m === 'GET') {
    $uid = require_auth();
    $roles = user_roles($pdo, $uid);
    $isAdmin = in_array('Admin', $roles, true);
    $isDoctor = in_array('Doctor', $roles, true);

    if ($isAdmin) {
        $rxRows = $pdo->query('SELECT * FROM Prescription ORDER BY issue_date DESC, prescription_id DESC')->fetchAll();
    } elseif ($isDoctor) {
        $stmt = $pdo->prepare(
            'SELECT DISTINCT p.*
             FROM Prescription p
             LEFT JOIN Appointment a ON a.patient_id = p.patient_id AND a.doctor_id = ?
             WHERE p.doctor_id = ? OR p.patient_id = ? OR a.patient_id IS NOT NULL
             ORDER BY p.issue_date DESC, p.prescription_id DESC'
        );
        $stmt->execute([$uid, $uid, $uid]);
        $rxRows = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare('SELECT * FROM Prescription WHERE patient_id = ? ORDER BY issue_date DESC, prescription_id DESC');
        $stmt->execute([$uid]);
        $rxRows = $stmt->fetchAll();
    }

    $prescriptions = array_map(fn($r) => [
        'prescription_id' => (int)$r['prescription_id'],
        'issue_date' => $r['issue_date'],
        'diagnosis' => $r['diagnosis'],
        'status' => $r['status'],
        'patient_id' => (int)$r['patient_id'],
        'doctor_id' => (int)$r['doctor_id'],
    ], $rxRows);

    $items = [];
    if ($prescriptions) {
        $ids = array_column($prescriptions, 'prescription_id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $iStmt = $pdo->prepare("SELECT * FROM Prescription_Medicine WHERE prescription_id IN ({$ph})");
        $iStmt->execute($ids);
        $items = array_map(fn($r) => [
            'prescription_id' => (int)$r['prescription_id'],
            'medicine_id' => (int)$r['medicine_id'],
            'dosage' => $r['dosage'],
            'duration_days' => (int)$r['duration_days'],
        ], $iStmt->fetchAll());
    }

    json_ok([
        'Prescription' => $prescriptions,
        'Prescription_Medicine' => $items,
    ]);
}

if ($m === 'POST' && ($action === 'issue' || $action === '')) {
    $uid = require_role('Doctor');
    $docChk = $pdo->prepare('SELECT is_verified FROM Doctor WHERE user_id = ?');
    $docChk->execute([$uid]);
    if (!(int)$docChk->fetchColumn()) {
        json_err('Only BMDC-verified doctors can issue prescriptions.', 403);
    }

    $in = read_json();
    $patientId = int_field($in, 'patient_id', true, 1);
    $diagnosis = str_field($in, 'diagnosis', true, 200);
    $items = $in['items'] ?? [];
    if (!is_array($items) || !count($items)) {
        json_err('Add at least one medicine.', 400);
    }

    $seen = [];
    $cleanItems = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            json_err('Invalid medicine item.', 400);
        }
        $mid = int_field($item, 'medicine_id', true, 1);
        if (isset($seen[$mid])) {
            json_err('The same medicine is listed twice.', 400);
        }
        $seen[$mid] = true;
        $dosage = str_field($item, 'dosage', true, 80);
        $days = int_field($item, 'duration_days', true, 1);
        $cleanItems[] = [
            'medicine_id' => $mid,
            'dosage' => $dosage,
            'duration_days' => $days,
        ];
    }

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            'INSERT INTO Prescription (issue_date, diagnosis, status, patient_id, doctor_id) VALUES (?, ?, "Active", ?, ?)'
        );
        $ins->execute([today_date(), $diagnosis, $patientId, $uid]);
        $rxId = (int)$pdo->lastInsertId();

        $iIns = $pdo->prepare(
            'INSERT INTO Prescription_Medicine (prescription_id, medicine_id, dosage, duration_days) VALUES (?, ?, ?, ?)'
        );
        foreach ($cleanItems as $ci) {
            $iIns->execute([$rxId, $ci['medicine_id'], $ci['dosage'], $ci['duration_days']]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $warnings = check_rx_warnings($pdo, $patientId, array_column($cleanItems, 'medicine_id'), $uid, $rxId);
    json_ok(['prescription_id' => $rxId, 'warnings' => $warnings], 201);
}

if (($m === 'PATCH' || $m === 'POST') && $action === 'status') {
    $uid = require_role('Doctor', 'Admin');
    $in = read_json();
    $rxId = int_field($in, 'prescription_id', true, 1);
    $status = str_field($in, 'status', true, 20);
    if (!in_array($status, ['Active', 'Fulfilled', 'Expired'], true)) {
        json_err('Invalid prescription status.', 400);
    }

    $stmt = $pdo->prepare('SELECT doctor_id FROM Prescription WHERE prescription_id = ?');
    $stmt->execute([$rxId]);
    $ownerDoc = $stmt->fetchColumn();
    if ($ownerDoc === false) {
        json_err('Prescription not found.', 404);
    }
    if (!has_role($uid, 'Admin') && (int)$ownerDoc !== $uid) {
        json_err('You can only update prescriptions you issued.', 403);
    }

    $pdo->prepare('UPDATE Prescription SET status = ? WHERE prescription_id = ?')->execute([$status, $rxId]);
    json_ok(['ok' => true]);
}

json_err('Unknown prescriptions action.', 404);
