<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = db();
$action = $_GET['action'] ?? '';
$m = method();

if ($m === 'GET') {
    $uid = require_auth();
    $isAdmin = has_role($uid, 'Admin');

    $generics = array_map(fn($r) => [
        'generic_name' => $r['generic_name'],
        'category' => $r['category'],
        'requires_prescription' => (int)$r['requires_prescription'],
        'is_emergency' => (int)$r['is_emergency'],
    ], $pdo->query('SELECT * FROM Generic_Drug ORDER BY generic_name')->fetchAll());

    $meds = array_map(fn($r) => [
        'medicine_id' => (int)$r['medicine_id'],
        'brand_name' => $r['brand_name'],
        'generic_name' => $r['generic_name'],
        'manufacturer' => $r['manufacturer'],
        'unit_price' => (float)$r['unit_price'],
        'reorder_level' => (int)$r['reorder_level'],
        'category' => $r['category'],
        'requires_prescription' => (int)$r['requires_prescription'],
        'is_emergency' => (int)$r['is_emergency'],
        'stock' => (int)$r['stock'],
    ], $pdo->query(
        'SELECT m.*, g.category, g.requires_prescription, g.is_emergency,
                COALESCE(SUM(CASE WHEN b.expiry_date >= CURDATE() THEN b.stock_qty ELSE 0 END), 0) AS stock
         FROM Medicine m
         JOIN Generic_Drug g ON g.generic_name = m.generic_name
         LEFT JOIN Medicine_Batch b ON b.medicine_id = m.medicine_id
         GROUP BY m.medicine_id
         ORDER BY m.medicine_id'
    )->fetchAll());

    $batches = [];
    if ($isAdmin) {
        $batches = array_map(fn($r) => [
            'medicine_id' => (int)$r['medicine_id'],
            'batch_no' => $r['batch_no'],
            'expiry_date' => $r['expiry_date'],
            'stock_qty' => (int)$r['stock_qty'],
            'cost_price' => (float)$r['cost_price'],
            'admin_id' => (int)$r['admin_id'],
        ], $pdo->query('SELECT * FROM Medicine_Batch ORDER BY expiry_date ASC, medicine_id ASC')->fetchAll());
    }

    json_ok([
        'Generic_Drug' => $generics,
        'Medicine' => $meds,
        'Medicine_Batch' => $batches,
    ]);
}

if ($m === 'POST' && $action === 'batch') {
    $uid = require_role('Admin');
    $in = read_json();
    $medId = int_field($in, 'medicine_id', true, 1);
    $batchNo = str_field($in, 'batch_no', true, 40);
    $expiry = valid_date(str_field($in, 'expiry_date', true, 10), 'expiry date');
    $qty = int_field($in, 'stock_qty', true, 1);
    $cost = float_field($in, 'cost_price', true, 0.0);

    $chk = $pdo->prepare('SELECT 1 FROM Medicine_Batch WHERE medicine_id = ? AND batch_no = ? LIMIT 1');
    $chk->execute([$medId, $batchNo]);
    if ($chk->fetchColumn()) {
        json_err('That batch number already exists for this medicine.', 409);
    }

    $ins = $pdo->prepare(
        'INSERT INTO Medicine_Batch (medicine_id, batch_no, expiry_date, stock_qty, cost_price, admin_id)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([$medId, $batchNo, $expiry, $qty, $cost, $uid]);
    json_ok(['ok' => true], 201);
}

if (($m === 'PATCH' || $m === 'POST') && $action === 'price') {
    require_role('Admin');
    $in = read_json();
    $medId = int_field($in, 'medicine_id', true, 1);
    $price = float_field($in, 'unit_price', true, 0.0);

    $upd = $pdo->prepare('UPDATE Medicine SET unit_price = ? WHERE medicine_id = ?');
    $upd->execute([$price, $medId]);
    if (!$upd->rowCount()) {
        $chk = $pdo->prepare('SELECT 1 FROM Medicine WHERE medicine_id = ?');
        $chk->execute([$medId]);
        if (!$chk->fetchColumn()) {
            json_err('Medicine not found.', 404);
        }
    }
    json_ok(['ok' => true]);
}

if ($m === 'POST' && $action === 'generic') {
    require_role('Admin');
    $in = read_json();
    $name = str_field($in, 'generic_name', true, 100);
    $cat = str_field($in, 'category', true, 60);
    $reqRx = !empty($in['requires_prescription']) ? 1 : 0;
    $isEm = !empty($in['is_emergency']) ? 1 : 0;

    $chk = $pdo->prepare('SELECT 1 FROM Generic_Drug WHERE LOWER(generic_name) = LOWER(?) LIMIT 1');
    $chk->execute([$name]);
    if ($chk->fetchColumn()) {
        json_err('That generic drug already exists.', 409);
    }

    $pdo->prepare(
        'INSERT INTO Generic_Drug (generic_name, category, requires_prescription, is_emergency) VALUES (?, ?, ?, ?)'
    )->execute([$name, $cat, $reqRx, $isEm]);
    json_ok(['ok' => true], 201);
}

if ($m === 'POST' && $action === 'medicine') {
    require_role('Admin');
    $in = read_json();
    $brand = str_field($in, 'brand_name', true, 120);
    $generic = str_field($in, 'generic_name', true, 100);
    $mfr = str_field($in, 'manufacturer', true, 120);
    $price = float_field($in, 'unit_price', true, 0.0);
    $reorder = int_field($in, 'reorder_level', true, 0);

    $pdo->prepare(
        'INSERT INTO Medicine (brand_name, generic_name, manufacturer, unit_price, reorder_level) VALUES (?, ?, ?, ?, ?)'
    )->execute([$brand, $generic, $mfr, $price, $reorder]);
    json_ok(['medicine_id' => (int)$pdo->lastInsertId()], 201);
}

json_err('Unknown medicines action.', 404);
