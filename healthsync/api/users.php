<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = db();
$action = $_GET['action'] ?? '';
$m = method();

if ($m === 'GET') {
    $uid = require_auth();
    $roles = user_roles($pdo, $uid);
    $isAdmin = in_array('Admin', $roles, true);
    $isDoctor = in_array('Doctor', $roles, true);
    $isStaff = in_array('Field_Staff', $roles, true);

    // Derived age comes directly from the v_user_age view
    $usersRaw = $pdo->query('SELECT * FROM v_user_age ORDER BY user_id')->fetchAll();
    $users = [];
    foreach ($usersRaw as $u) {
        $cu = cast_user($u);
        $id = $cu['user_id'];
        // Hide other users' NID from non-admins
        if (!$isAdmin && $id !== $uid) {
            $cu['nid'] = '';
        }
        $users[] = $cu;
    }

    $admins = array_map(
        fn($r) => ['user_id' => (int)$r['user_id']],
        $pdo->query('SELECT user_id FROM Admin ORDER BY user_id')->fetchAll()
    );

    $doctors = array_map(
        fn($r) => [
            'user_id' => (int)$r['user_id'],
            'bmdc_reg_no' => $r['bmdc_reg_no'],
            'specialization' => $r['specialization'],
            'is_verified' => (int)$r['is_verified'],
        ],
        $pdo->query('SELECT user_id, bmdc_reg_no, specialization, is_verified FROM Doctor ORDER BY user_id')->fetchAll()
    );

    $staff = array_map(
        fn($r) => [
            'user_id' => (int)$r['user_id'],
            'staff_type' => $r['staff_type'],
            'is_available' => (int)$r['is_available'],
        ],
        $pdo->query('SELECT user_id, staff_type, is_available FROM Field_Staff ORDER BY user_id')->fetchAll()
    );

    if ($isAdmin) {
        $patients = $pdo->query('SELECT user_id, blood_group, emergency_contact FROM Patient ORDER BY user_id')->fetchAll();
        $history = $pdo->query('SELECT history_id, history_type, description, patient_id FROM Patient_History ORDER BY history_id')->fetchAll();
    } elseif ($isDoctor) {
        $pStmt = $pdo->prepare(
            'SELECT DISTINCT p.user_id, p.blood_group, p.emergency_contact
             FROM Patient p
             LEFT JOIN Appointment a ON a.patient_id = p.user_id AND a.doctor_id = ?
             WHERE p.user_id = ? OR a.patient_id IS NOT NULL
             ORDER BY p.user_id'
        );
        $pStmt->execute([$uid, $uid]);
        $patients = $pStmt->fetchAll();

        $hStmt = $pdo->prepare(
            'SELECT DISTINCT ph.history_id, ph.history_type, ph.description, ph.patient_id
             FROM Patient_History ph
             LEFT JOIN Appointment a ON a.patient_id = ph.patient_id AND a.doctor_id = ?
             WHERE ph.patient_id = ? OR a.patient_id IS NOT NULL
             ORDER BY ph.history_id'
        );
        $hStmt->execute([$uid, $uid]);
        $history = $hStmt->fetchAll();
    } else {
        $pStmt = $pdo->prepare('SELECT user_id, blood_group, emergency_contact FROM Patient WHERE user_id = ?');
        $pStmt->execute([$uid]);
        $patients = $pStmt->fetchAll();

        $hStmt = $pdo->prepare('SELECT history_id, history_type, description, patient_id FROM Patient_History WHERE patient_id = ? ORDER BY history_id');
        $hStmt->execute([$uid]);
        $history = $hStmt->fetchAll();
    }

    $patients = array_map(fn($r) => [
        'user_id' => (int)$r['user_id'],
        'blood_group' => $r['blood_group'],
        'emergency_contact' => $r['emergency_contact'],
    ], $patients);

    $history = array_map(fn($r) => [
        'history_id' => (int)$r['history_id'],
        'history_type' => $r['history_type'],
        'description' => $r['description'],
        'patient_id' => (int)$r['patient_id'],
    ], $history);

    $locations = $pdo->query('SELECT chamber_name, location FROM Chamber_Location ORDER BY chamber_name')->fetchAll();
    $chambers = array_map(fn($r) => [
        'doctor_id' => (int)$r['doctor_id'],
        'chamber_no' => (int)$r['chamber_no'],
        'chamber_name' => $r['chamber_name'],
        'visiting_hours' => $r['visiting_hours'],
        'consultation_fee' => (float)$r['consultation_fee'],
    ], $pdo->query('SELECT doctor_id, chamber_no, chamber_name, visiting_hours, consultation_fee FROM Chamber ORDER BY doctor_id, chamber_no')->fetchAll());

    // Keep contact details scoped for privacy while preserving UI lookups
    if (!$isAdmin) {
        $relatedIds = [$uid => true];
        if ($isDoctor) {
            foreach ($patients as $p) {
                $relatedIds[$p['user_id']] = true;
            }
        }
        if ($isStaff) {
            $sStmt = $pdo->prepare(
                'SELECT patient_id FROM `Order` WHERE delivery_staff_id = ?
                 UNION
                 SELECT patient_id FROM Lab_Booking WHERE collector_staff_id = ?'
            );
            $sStmt->execute([$uid, $uid]);
            foreach ($sStmt->fetchAll(PDO::FETCH_COLUMN) as $pid) {
                $relatedIds[(int)$pid] = true;
            }
        }
        foreach ($users as &$u) {
            if (!isset($relatedIds[$u['user_id']])) {
                $u['email'] = '';
                $u['phone'] = '';
                $u['address'] = '';
            }
        }
        unset($u);
    }

    json_ok([
        'User' => $users,
        'Admin' => $admins,
        'Doctor' => $doctors,
        'Field_Staff' => $staff,
        'Patient' => $patients,
        'Patient_History' => $history,
        'Chamber_Location' => $locations,
        'Chamber' => $chambers,
    ]);
}

if (($m === 'PATCH' || $m === 'POST') && ($action === 'update' || $action === '')) {
    $uid = require_auth();
    $in = read_json();
    $patch = is_array($in['patch'] ?? null) ? $in['patch'] : $in;
    $extra = is_array($in['extra'] ?? null) ? $in['extra'] : [];

    $firstName = str_field($patch, 'first_name', true, 50);
    $lastName = str_field($patch, 'last_name', true, 50);
    $dob = valid_date(str_field($patch, 'dob', true, 10), 'date of birth');
    if ($dob > today_date()) {
        json_err('Date of birth cannot be in the future.', 400);
    }
    $email = strtolower(str_field($patch, 'email', true, 100));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_err('Enter a valid email address.', 400);
    }
    $phone = str_field($patch, 'phone', true, 20);
    $address = str_field($patch, 'address', true, 255);

    foreach (['email' => $email, 'phone' => $phone] as $col => $val) {
        $chk = $pdo->prepare("SELECT 1 FROM `User` WHERE user_id <> ? AND {$col} = ? LIMIT 1");
        $chk->execute([$uid, $val]);
        if ($chk->fetchColumn()) {
            json_err("That {$col} is already registered.", 409);
        }
    }

    $roles = user_roles($pdo, $uid);

    $pdo->beginTransaction();
    try {
        $upd = $pdo->prepare(
            'UPDATE `User` SET first_name = ?, last_name = ?, dob = ?, email = ?, phone = ?, address = ? WHERE user_id = ?'
        );
        $upd->execute([$firstName, $lastName, $dob, $email, $phone, $address, $uid]);

        if (isset($extra['Patient']) && is_array($extra['Patient']) && in_array('Patient', $roles, true)) {
            $bg = str_field($extra['Patient'], 'blood_group', true, 4);
            if (!in_array($bg, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
                $pdo->rollBack();
                json_err('Invalid blood group.', 400);
            }
            $ec = str_field($extra['Patient'], 'emergency_contact', true, 20);
            $pdo->prepare('UPDATE Patient SET blood_group = ?, emergency_contact = ? WHERE user_id = ?')->execute([$bg, $ec, $uid]);
        }

        if (isset($extra['Doctor']) && is_array($extra['Doctor']) && in_array('Doctor', $roles, true)) {
            $spec = str_field($extra['Doctor'], 'specialization', true, 100);
            $pdo->prepare('UPDATE Doctor SET specialization = ? WHERE user_id = ?')->execute([$spec, $uid]);
        }

        if (isset($extra['Field_Staff']) && is_array($extra['Field_Staff']) && in_array('Field_Staff', $roles, true)) {
            $avail = !empty($extra['Field_Staff']['is_available']) ? 1 : 0;
            $pdo->prepare('UPDATE Field_Staff SET is_available = ? WHERE user_id = ?')->execute([$avail, $uid]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    json_ok(['ok' => true]);
}

if ($m === 'POST' && $action === 'history') {
    $uid = require_role('Patient', 'Admin');
    $in = read_json();
    $patientId = has_role($uid, 'Admin') ? (int_field($in, 'patient_id', false, 1) ?? $uid) : $uid;
    $type = str_field($in, 'history_type', true, 40);
    $valid = ['Allergy', 'Chronic_Condition', 'Past_Surgery', 'Medication_History', 'External_Report'];
    if (!in_array($type, $valid, true)) {
        json_err('Invalid health record type.', 400);
    }
    $desc = str_field($in, 'description', true, 255);

    $ins = $pdo->prepare('INSERT INTO Patient_History (history_type, description, patient_id) VALUES (?, ?, ?)');
    $ins->execute([$type, $desc, $patientId]);
    json_ok(['history_id' => (int)$pdo->lastInsertId()], 201);
}

if (($m === 'DELETE' || $m === 'POST') && $action === 'delete_history') {
    $uid = require_role('Patient', 'Admin');
    $in = read_json();
    $historyId = int_field($in, 'history_id', true, 1);

    $stmt = $pdo->prepare('SELECT patient_id FROM Patient_History WHERE history_id = ?');
    $stmt->execute([$historyId]);
    $ownerId = $stmt->fetchColumn();
    if ($ownerId === false) {
        json_err('Health record entry not found.', 404);
    }
    if (!has_role($uid, 'Admin') && (int)$ownerId !== $uid) {
        json_err('You do not have permission to delete this health record entry.', 403);
    }

    $pdo->prepare('DELETE FROM Patient_History WHERE history_id = ?')->execute([$historyId]);
    json_ok(['ok' => true]);
}

if ($m === 'POST' && $action === 'chamber') {
    $uid = require_role('Doctor');
    $in = read_json();
    $chamberNo = int_field($in, 'chamber_no', false, 1);
    $name = str_field($in, 'chamber_name', true, 120);
    $location = str_field($in, 'location', false, 255);
    $hours = str_field($in, 'visiting_hours', true, 100);
    $fee = float_field($in, 'consultation_fee', true, 0.0);

    $pdo->beginTransaction();
    try {
        $locChk = $pdo->prepare('SELECT 1 FROM Chamber_Location WHERE chamber_name = ? LIMIT 1');
        $locChk->execute([$name]);
        if (!$locChk->fetchColumn()) {
            if ($location === '') {
                $pdo->rollBack();
                json_err('Enter the address of the new chamber.', 400);
            }
            $pdo->prepare('INSERT INTO Chamber_Location (chamber_name, location) VALUES (?, ?)')->execute([$name, $location]);
        }

        if ($chamberNo !== null) {
            $own = $pdo->prepare('SELECT 1 FROM Chamber WHERE doctor_id = ? AND chamber_no = ?');
            $own->execute([$uid, $chamberNo]);
            if (!$own->fetchColumn()) {
                $pdo->rollBack();
                json_err('Chamber not found.', 404);
            }
            $pdo->prepare(
                'UPDATE Chamber SET chamber_name = ?, visiting_hours = ?, consultation_fee = ? WHERE doctor_id = ? AND chamber_no = ?'
            )->execute([$name, $hours, $fee, $uid, $chamberNo]);
            $savedNo = $chamberNo;
        } else {
            $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(chamber_no), 0) + 1 FROM Chamber WHERE doctor_id = ?');
            $maxStmt->execute([$uid]);
            $savedNo = (int)$maxStmt->fetchColumn();
            $pdo->prepare(
                'INSERT INTO Chamber (doctor_id, chamber_no, chamber_name, visiting_hours, consultation_fee) VALUES (?, ?, ?, ?, ?)'
            )->execute([$uid, $savedNo, $name, $hours, $fee]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    json_ok(['chamber_no' => $savedNo]);
}

json_err('Unknown users action.', 404);
