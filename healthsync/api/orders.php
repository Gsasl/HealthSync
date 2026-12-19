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

    // Query derived total_amount directly from the v_order_totals view
    if ($isAdmin) {
        $rows = $pdo->query('SELECT * FROM v_order_totals ORDER BY order_id DESC')->fetchAll();
    } else {
        $stmt = $pdo->prepare(
            'SELECT * FROM v_order_totals WHERE patient_id = ?' . ($isStaff ? ' OR delivery_staff_id = ?' : '') . ' ORDER BY order_id DESC'
        );
        $stmt->execute($isStaff ? [$uid, $uid] : [$uid]);
        $rows = $stmt->fetchAll();
    }

    $orders = array_map(fn($r) => [
        'order_id' => (int)$r['order_id'],
        'order_date' => $r['order_date'],
        'order_status' => $r['order_status'],
        'payment_method' => $r['payment_method'],
        'delivery_staff_id' => $r['delivery_staff_id'] !== null ? (int)$r['delivery_staff_id'] : null,
        'admin_id' => $r['admin_id'] !== null ? (int)$r['admin_id'] : null,
        'patient_id' => (int)$r['patient_id'],
        'prescription_id' => $r['prescription_id'] !== null ? (int)$r['prescription_id'] : null,
        'total_amount' => (float)$r['total_amount'],
    ], $rows);

    $items = [];
    if ($orders) {
        $ids = array_column($orders, 'order_id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $iStmt = $pdo->prepare("SELECT * FROM Order_Items WHERE order_id IN ({$ph})");
        $iStmt->execute($ids);
        $items = array_map(fn($r) => [
            'order_id' => (int)$r['order_id'],
            'medicine_id' => (int)$r['medicine_id'],
            'quantity' => (int)$r['quantity'],
            'price' => (float)$r['price'],
        ], $iStmt->fetchAll());
    }

    json_ok([
        'Order' => $orders,
        'Order_Items' => $items,
    ]);
}

if ($m === 'POST' && ($action === 'place' || $action === '')) {
    $uid = require_role('Patient');
    $in = read_json();
    $cart = $in['cart'] ?? [];
    $payment = str_field($in, 'payment_method', true, 30);
    $validPay = ['bKash', 'Nagad', 'Cash on Delivery', 'Card'];
    if (!in_array($payment, $validPay, true)) {
        json_err('Invalid payment method.', 400);
    }
    $rxId = int_field($in, 'prescription_id', false, 1);

    if (!is_array($cart) || !count($cart)) {
        json_err('Your cart is empty.', 400);
    }

    $lines = [];
    foreach ($cart as $midStr => $qtyVal) {
        $mid = (int)$midStr;
        $qty = (int)$qtyVal;
        if ($mid <= 0 || $qty <= 0) {
            continue;
        }
        $lines[$mid] = $qty;
    }
    if (!$lines) {
        json_err('Your cart is empty.', 400);
    }

    $pdo->beginTransaction();
    try {
        $rxMedIds = [];
        if ($rxId !== null) {
            $rxChk = $pdo->prepare(
                'SELECT prescription_id FROM Prescription WHERE prescription_id = ? AND patient_id = ? AND status = "Active"'
            );
            $rxChk->execute([$rxId, $uid]);
            if (!$rxChk->fetchColumn()) {
                $pdo->rollBack();
                json_err('Selected prescription is not active or does not belong to you.', 400);
            }
            $rxItemsStmt = $pdo->prepare('SELECT medicine_id FROM Prescription_Medicine WHERE prescription_id = ?');
            $rxItemsStmt->execute([$rxId]);
            $rxMedIds = array_map('intval', $rxItemsStmt->fetchAll(PDO::FETCH_COLUMN));
        }

        $medStmt = $pdo->prepare(
            'SELECT m.medicine_id, m.brand_name, m.unit_price, g.requires_prescription
             FROM Medicine m
             JOIN Generic_Drug g ON g.generic_name = m.generic_name
             WHERE m.medicine_id = ?'
        );
        $batchStmt = $pdo->prepare(
            'SELECT batch_no, stock_qty, expiry_date
             FROM Medicine_Batch
             WHERE medicine_id = ? AND expiry_date >= CURDATE() AND stock_qty > 0
             ORDER BY expiry_date ASC, batch_no ASC
             FOR UPDATE'
        );

        $preparedLines = [];
        foreach ($lines as $mid => $qty) {
            $medStmt->execute([$mid]);
            $med = $medStmt->fetch();
            if (!$med) {
                $pdo->rollBack();
                json_err("Medicine #{$mid} not found.", 404);
            }
            if ((int)$med['requires_prescription'] === 1 && !in_array($mid, $rxMedIds, true)) {
                $pdo->rollBack();
                json_err("{$med['brand_name']} needs an active prescription that includes it.", 400);
            }

            $batchStmt->execute([$mid]);
            $batches = $batchStmt->fetchAll();
            $totalStock = array_sum(array_map(fn($b) => (int)$b['stock_qty'], $batches));
            if ($qty > $totalStock) {
                $pdo->rollBack();
                json_err("Only {$totalStock} of {$med['brand_name']} in stock.", 409);
            }

            $preparedLines[] = [
                'medicine_id' => $mid,
                'quantity' => $qty,
                'price' => (float)$med['unit_price'],
                'batches' => $batches,
            ];
        }

        $ins = $pdo->prepare(
            'INSERT INTO `Order` (order_date, order_status, payment_method, delivery_staff_id, admin_id, patient_id, prescription_id)
             VALUES (?, "Pending", ?, NULL, NULL, ?, ?)'
        );
        $ins->execute([today_date(), $payment, $uid, $rxId]);
        $orderId = (int)$pdo->lastInsertId();

        $oiIns = $pdo->prepare('INSERT INTO Order_Items (order_id, medicine_id, quantity, price) VALUES (?, ?, ?, ?)');
        $bUpd = $pdo->prepare('UPDATE Medicine_Batch SET stock_qty = stock_qty - ? WHERE medicine_id = ? AND batch_no = ?');

        foreach ($preparedLines as $line) {
            $oiIns->execute([$orderId, $line['medicine_id'], $line['quantity'], $line['price']]);
            $left = $line['quantity'];
            foreach ($line['batches'] as $b) {
                if ($left <= 0) {
                    break;
                }
                $take = min($left, (int)$b['stock_qty']);
                $bUpd->execute([$take, $line['medicine_id'], $b['batch_no']]);
                $left -= $take;
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    json_ok(['order_id' => $orderId], 201);
}

if (($m === 'PATCH' || $m === 'POST') && $action === 'update') {
    $uid = require_role('Admin', 'Field_Staff');
    $in = read_json();
    $orderId = int_field($in, 'order_id', true, 1);
    $patch = is_array($in['patch'] ?? null) ? $in['patch'] : $in;

    $stmt = $pdo->prepare('SELECT * FROM `Order` WHERE order_id = ?');
    $stmt->execute([$orderId]);
    $ord = $stmt->fetch();
    if (!$ord) {
        json_err('Order not found.', 404);
    }

    $isAdmin = has_role($uid, 'Admin');
    $validStatus = ['Pending', 'Verified', 'Dispatched', 'Delivered', 'Cancelled'];

    if (!$isAdmin) {
        if ((int)$ord['delivery_staff_id'] !== $uid) {
            json_err('This order is not assigned to you.', 403);
        }
        $next = str_field($patch, 'order_status', true, 20);
        $allowedNext = [
            'Verified' => 'Dispatched',
            'Dispatched' => 'Delivered',
        ];
        if (($allowedNext[$ord['order_status']] ?? null) !== $next) {
            json_err('Invalid delivery status transition.', 400);
        }
        $pdo->prepare('UPDATE `Order` SET order_status = ? WHERE order_id = ?')->execute([$next, $orderId]);
        json_ok(['ok' => true]);
    }

    $sets = ['admin_id = ?'];
    $params = [$uid];

    if (array_key_exists('order_status', $patch)) {
        $st = str_field($patch, 'order_status', true, 20);
        if (!in_array($st, $validStatus, true)) {
            json_err('Invalid order status.', 400);
        }
        $sets[] = 'order_status = ?';
        $params[] = $st;
    }

    if (array_key_exists('delivery_staff_id', $patch)) {
        $rider = ($patch['delivery_staff_id'] === null || $patch['delivery_staff_id'] === '') ? null : (int)$patch['delivery_staff_id'];
        if ($rider !== null) {
            $rChk = $pdo->prepare('SELECT 1 FROM Field_Staff WHERE user_id = ? AND staff_type = "Delivery_Rider"');
            $rChk->execute([$rider]);
            if (!$rChk->fetchColumn()) {
                json_err('Selected user is not a delivery rider.', 400);
            }
        }
        $sets[] = 'delivery_staff_id = ?';
        $params[] = $rider;
    }

    $params[] = $orderId;
    $pdo->prepare('UPDATE `Order` SET ' . implode(', ', $sets) . ' WHERE order_id = ?')->execute($params);
    json_ok(['ok' => true]);
}

json_err('Unknown orders action.', 404);
