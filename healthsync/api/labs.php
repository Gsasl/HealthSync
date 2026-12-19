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
    $isStaff = in_array('Field_Staff', $roles, true);

    $tests = array_map(fn($r) => [
        'test_id' => (int)$r['test_id'],
        'test_name' => $r['test_name'],
        'category' => $r['category'],
        'price' => (float)$r['price'],
    ], $pdo->query('SELECT * FROM Lab_Test ORDER BY test_id')->fetchAll());

    if ($isAdmin) {
        $rows = $pdo->query('SELECT * FROM Lab_Booking ORDER BY booking_id DESC')->fetchAll();
    } else {
        $stmt = $pdo->prepare(
            'SELECT * FROM Lab_Booking WHERE patient_id = ?' . ($isStaff ? ' OR collector_staff_id = ?' : '') . ' ORDER BY booking_id DESC'
        );
        $stmt->execute($isStaff ? [$uid, $uid] : [$uid]);
        $rows = $stmt->fetchAll();
    }

    $bookings = array_map(fn($r) => [
        'booking_id' => (int)$r['booking_id'],
        'booking_date' => $r['booking_date'],
        'collection_slot' => $r['collection_slot'],
        'status' => $r['status'],
        'report_url' => $r['report_url'],
        'collector_staff_id' => $r['collector_staff_id'] !== null ? (int)$r['collector_staff_id'] : null,
        'admin_id' => $r['admin_id'] !== null ? (int)$r['admin_id'] : null,
        'patient_id' => (int)$r['patient_id'],
    ], $rows);

    $bt = [];
    if ($bookings) {
        $ids = array_column($bookings, 'booking_id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $tStmt = $pdo->prepare("SELECT * FROM Lab_Booking_Tests WHERE booking_id IN ({$ph})");
        $tStmt->execute($ids);
        $bt = array_map(fn($r) => [
            'booking_id' => (int)$r['booking_id'],
            'test_id' => (int)$r['test_id'],
            'booked_price' => (float)$r['booked_price'],
        ], $tStmt->fetchAll());
    }

    json_ok([
        'Lab_Test' => $tests,
        'Lab_Booking' => $bookings,
        'Lab_Booking_Tests' => $bt,
    ]);
}

if ($m === 'POST' && ($action === 'book' || $action === '')) {
    $uid = require_role('Patient');
    $in = read_json();
    $date = valid_date(str_field($in, 'booking_date', true, 10), 'booking date');
    if ($date < today_date()) {
        json_err('Pick a date from today onwards.', 400);
    }
    $slot = str_field($in, 'collection_slot', true, 50);
    $testIds = $in['test_ids'] ?? [];
    if (!is_array($testIds) || !count($testIds)) {
        json_err('Pick at least one test.', 400);
    }
    $testIds = array_values(array_unique(array_map('intval', $testIds)));

    $pdo->beginTransaction();
    try {
        $tStmt = $pdo->prepare('SELECT test_id, price FROM Lab_Test WHERE test_id = ?');
        $chosen = [];
        foreach ($testIds as $tid) {
            $tStmt->execute([$tid]);
            $row = $tStmt->fetch();
            if (!$row) {
                $pdo->rollBack();
                json_err("Lab test #{$tid} not found.", 404);
            }
            $chosen[] = [
                'test_id' => (int)$row['test_id'],
                'price' => (float)$row['price'],
            ];
        }

        $ins = $pdo->prepare(
            'INSERT INTO Lab_Booking (booking_date, collection_slot, status, report_url, collector_staff_id, admin_id, patient_id)
             VALUES (?, ?, "Pending", NULL, NULL, NULL, ?)'
        );
        $ins->execute([$date, $slot, $uid]);
        $bid = (int)$pdo->lastInsertId();

        $btIns = $pdo->prepare('INSERT INTO Lab_Booking_Tests (booking_id, test_id, booked_price) VALUES (?, ?, ?)');
        foreach ($chosen as $c) {
            $btIns->execute([$bid, $c['test_id'], $c['price']]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    json_ok(['booking_id' => $bid], 201);
}

if ($m === 'POST' && $action === 'test') {
    require_role('Admin');
    $in = read_json();
    $name = str_field($in, 'test_name', true, 120);
    $cat = str_field($in, 'category', true, 60);
    $price = float_field($in, 'price', true, 0.0);

    $chk = $pdo->prepare('SELECT 1 FROM Lab_Test WHERE LOWER(test_name) = LOWER(?) LIMIT 1');
    $chk->execute([$name]);
    if ($chk->fetchColumn()) {
        json_err('That test already exists.', 409);
    }

    $pdo->prepare('INSERT INTO Lab_Test (test_name, category, price) VALUES (?, ?, ?)')->execute([$name, $cat, $price]);
    json_ok(['test_id' => (int)$pdo->lastInsertId()], 201);
}

if (($m === 'PATCH' || $m === 'POST') && $action === 'update') {
    $uid = require_role('Admin', 'Field_Staff');
    $in = read_json();
    $bid = int_field($in, 'booking_id', true, 1);
    $patch = is_array($in['patch'] ?? null) ? $in['patch'] : $in;

    $stmt = $pdo->prepare('SELECT * FROM Lab_Booking WHERE booking_id = ?');
    $stmt->execute([$bid]);
    $booking = $stmt->fetch();
    if (!$booking) {
        json_err('Lab booking not found.', 404);
    }

    $isAdmin = has_role($uid, 'Admin');
    $validStatus = ['Pending', 'Assigned', 'Collected', 'Processing', 'Report_Ready', 'Cancelled'];

    if (!$isAdmin) {
        if ((int)$booking['collector_staff_id'] !== $uid) {
            json_err('This booking is not assigned to you.', 403);
        }
        $next = str_field($patch, 'status', true, 20);
        $allowedNext = [
            'Assigned' => 'Collected',
            'Collected' => 'Processing',
        ];
        if (($allowedNext[$booking['status']] ?? null) !== $next) {
            json_err('Invalid lab booking status transition.', 400);
        }
        $pdo->prepare('UPDATE Lab_Booking SET status = ? WHERE booking_id = ?')->execute([$next, $bid]);
        json_ok(['ok' => true]);
    }

    $sets = ['admin_id = ?'];
    $params = [$uid];

    if (array_key_exists('status', $patch)) {
        $st = str_field($patch, 'status', true, 20);
        if (!in_array($st, $validStatus, true)) {
            json_err('Invalid lab booking status.', 400);
        }
        $sets[] = 'status = ?';
        $params[] = $st;
    }

    if (array_key_exists('collector_staff_id', $patch)) {
        $col = ($patch['collector_staff_id'] === null || $patch['collector_staff_id'] === '') ? null : (int)$patch['collector_staff_id'];
        if ($col !== null) {
            $cChk = $pdo->prepare('SELECT 1 FROM Field_Staff WHERE user_id = ? AND staff_type = "Lab_Collector"');
            $cChk->execute([$col]);
            if (!$cChk->fetchColumn()) {
                json_err('Selected user is not a lab collector.', 400);
            }
        }
        $sets[] = 'collector_staff_id = ?';
        $params[] = $col;
    }

    if (array_key_exists('report_url', $patch)) {
        $url = trim((string)($patch['report_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            json_err('Report link must start with http:// or https://.', 400);
        }
        $sets[] = 'report_url = ?';
        $params[] = $url === '' ? null : mb_substr($url, 0, 255);
    }

    $params[] = $bid;
    $pdo->prepare('UPDATE Lab_Booking SET ' . implode(', ', $sets) . ' WHERE booking_id = ?')->execute($params);
    json_ok(['ok' => true]);
}

json_err('Unknown labs action.', 404);
