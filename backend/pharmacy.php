<?php
/* Feature: medicines, stock and e-pharmacy orders. */
require 'db.php';

switch ($action) {

case 'medicines':
    // Each medicine + its generic drug's details + how much unexpired stock is left.
    // LEFT JOIN keeps medicines that have no batch at all (their SUM is NULL, COALESCE makes it 0).
    reply(select("SELECT m.medicine_id, m.brand_name, m.generic_name, m.manufacturer, m.unit_price, m.reorder_level,
                         g.category, g.requires_prescription, g.is_emergency,
                         COALESCE(SUM(b.stock_qty), 0) AS stock
                  FROM Medicine m
                  JOIN Generic_Drug g ON g.generic_name = m.generic_name
                  LEFT JOIN Medicine_Batch b ON b.medicine_id = m.medicine_id AND b.expiry_date >= CURDATE()
                  GROUP BY m.medicine_id, g.generic_name
                  ORDER BY m.medicine_id"));

case 'batches':
    reply(select("SELECT medicine_id, batch_no, expiry_date, stock_qty, cost_price, admin_id
                  FROM Medicine_Batch ORDER BY expiry_date"));

case 'generics':
    reply(select("SELECT generic_name, category, requires_prescription, is_emergency
                  FROM Generic_Drug ORDER BY generic_name"));

case 'orders':
    // Patients see their own orders, riders the ones assigned to them, admins all of them.
    // total_amount comes from the v_order_totals view (a derived attribute: SUM(quantity * price)).
    $visible = "patient_id = ? OR delivery_staff_id = ? OR EXISTS (SELECT 1 FROM Admin WHERE user_id = ?)";
    $params = [me(), me(), me()];
    reply([
        'orders' => select("SELECT * FROM v_order_totals WHERE $visible ORDER BY order_id DESC", $params),
        'items'  => select("SELECT i.* FROM Order_Items i
                            JOIN `Order` o ON o.order_id = i.order_id
                            WHERE $visible", $params),
    ]);

case 'placeOrder':
    need_role('Patient');
    $cart = $in['cart'] ?? [];                       // { medicine_id: quantity, ... }
    if (!$cart) fail('Your cart is empty.');
    $rx = $in['prescription_id'] ?: null;
    // Everything below happens in ONE transaction: either the whole order is saved and the stock
    // goes down, or (on any error) nothing changes at all.
    $db->begin_transaction();
    try {
        // FOR UPDATE locks the prescription until COMMIT, so two orders can't use it at the same moment.
        if ($rx && !select_one("SELECT 1 FROM Prescription WHERE prescription_id = ? AND patient_id = ? AND status = 'Active'
                                FOR UPDATE", [$rx, me()]))
            fail('That prescription is not active, or it is not yours.');

        $lines = [];
        foreach ($cart as $medicine_id => $qty) {
            $qty = (int) $qty;
            if ($qty < 1) fail('Quantity must be at least 1.');
            // The price comes from the database, never from the browser, so nobody can change it.
            $med = select_one("SELECT m.brand_name, m.unit_price, g.requires_prescription
                               FROM Medicine m JOIN Generic_Drug g ON g.generic_name = m.generic_name
                               WHERE m.medicine_id = ?", [$medicine_id]);
            if (!$med) fail('A medicine in your cart no longer exists.');
            // FOR UPDATE locks these batch rows until COMMIT, so two people can't buy the same last box.
            // Oldest expiry first: that is the order we take stock from (first-expiry, first-out).
            $batches = select("SELECT batch_no, stock_qty FROM Medicine_Batch
                               WHERE medicine_id = ? AND expiry_date >= CURDATE() AND stock_qty > 0
                               ORDER BY expiry_date
                               FOR UPDATE", [$medicine_id]);
            $stock = array_sum(array_column($batches, 'stock_qty'));
            if ($qty > $stock) fail("Only $stock of {$med['brand_name']} in stock.");
            if ($med['requires_prescription'] && !($rx && select_one(
                    "SELECT 1 FROM Prescription_Medicine WHERE prescription_id = ? AND medicine_id = ?", [$rx, $medicine_id])))
                fail("{$med['brand_name']} needs an active prescription that includes it.");
            // One prescription lets you buy each prescription-only medicine once (the schema has no
            // "prescribed quantity" column, so we can't allow partial refills). Cancelled orders don't count.
            if ($med['requires_prescription'] && select_one(
                    "SELECT 1 FROM Order_Items i JOIN `Order` o ON o.order_id = i.order_id
                     WHERE o.prescription_id = ? AND i.medicine_id = ? AND o.order_status <> 'Cancelled'", [$rx, $medicine_id]))
                fail("{$med['brand_name']} was already bought with prescription #$rx. Ask your doctor for a new prescription.");
            $lines[] = ['medicine_id' => $medicine_id, 'qty' => $qty, 'price' => $med['unit_price'], 'batches' => $batches];
        }

        // order_status is left out, so it gets its DEFAULT 'Pending'.
        run_sql("INSERT INTO `Order` (order_date, payment_method, patient_id, prescription_id) VALUES (CURDATE(), ?, ?, ?)",
                [$in['payment_method'], me(), $rx]);
        $order_id = new_id();

        foreach ($lines as $line) {
            // Order_Items keeps the price at the time of buying, so later price changes don't change old orders.
            run_sql("INSERT INTO Order_Items (order_id, medicine_id, quantity, price) VALUES (?, ?, ?, ?)",
                    [$order_id, $line['medicine_id'], $line['qty'], $line['price']]);
            $left = $line['qty'];
            foreach ($line['batches'] as $batch) {
                if ($left == 0) break;
                $take = min($left, $batch['stock_qty']);
                run_sql("UPDATE Medicine_Batch SET stock_qty = stock_qty - ? WHERE medicine_id = ? AND batch_no = ?",
                        [$take, $line['medicine_id'], $batch['batch_no']]);
                $left -= $take;
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    reply(['order_id' => $order_id]);

case 'updateOrder':
    $id = $in['id'];
    if (has_role('Admin')) {
        if (array_key_exists('delivery_staff_id', $in)) {
            $rider = $in['delivery_staff_id'] ?: null;
            // The foreign key only checks that this person is Field_Staff; PHP checks they are a rider.
            if ($rider && !select_one("SELECT 1 FROM Field_Staff WHERE user_id = ? AND staff_type = 'Delivery_Rider'", [$rider]))
                fail('That person is not a delivery rider.');
            run_sql("UPDATE `Order` SET delivery_staff_id = ?, admin_id = ? WHERE order_id = ?", [$rider, me(), $id]);
        }
        if (isset($in['order_status']))
            run_sql("UPDATE `Order` SET order_status = ?, admin_id = ? WHERE order_id = ?", [$in['order_status'], me(), $id]);
        reply(['ok' => true]);
    }
    // A rider may only move their own order one step: Verified -> Dispatched -> Delivered.
    $next = ['Verified' => 'Dispatched', 'Dispatched' => 'Delivered'];
    $order = select_one("SELECT order_status FROM `Order` WHERE order_id = ? AND delivery_staff_id = ?", [$id, me()]);
    if (!$order) fail('This order is not assigned to you.', 403);
    if (($next[$order['order_status']] ?? null) !== ($in['order_status'] ?? null)) fail('That status change is not allowed.');
    run_sql("UPDATE `Order` SET order_status = ? WHERE order_id = ?", [$in['order_status'], $id]);
    reply(['ok' => true]);

case 'addBatch':
    need_role('Admin');
    try {
        run_sql("INSERT INTO Medicine_Batch (medicine_id, batch_no, expiry_date, stock_qty, cost_price, admin_id)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$in['medicine_id'], $in['batch_no'], $in['expiry_date'], $in['stock_qty'], $in['cost_price'], me()]);
    } catch (Throwable $e) {
        // PRIMARY KEY (medicine_id, batch_no)
        if (duplicate_key($e)) fail('That batch number already exists for this medicine.');
        throw $e;
    }
    reply(['ok' => true]);

case 'setPrice':
    need_role('Admin');
    run_sql("UPDATE Medicine SET unit_price = ? WHERE medicine_id = ?", [$in['price'], $in['id']]);
    reply(['ok' => true]);

case 'addGeneric':
    need_role('Admin');
    try {
        run_sql("INSERT INTO Generic_Drug (generic_name, category, requires_prescription, is_emergency) VALUES (?, ?, ?, ?)",
                [$in['generic_name'], $in['category'], $in['requires_prescription'] ? 1 : 0, $in['is_emergency'] ? 1 : 0]);
    } catch (Throwable $e) {
        // generic_name is the PRIMARY KEY. The table's collation (utf8mb4_unicode_ci) ignores case,
        // so 'paracetamol' counts as a duplicate of 'Paracetamol'.
        if (duplicate_key($e)) fail('That generic drug already exists.');
        throw $e;
    }
    reply(['ok' => true]);

case 'addMedicine':
    need_role('Admin');
    run_sql("INSERT INTO Medicine (brand_name, generic_name, manufacturer, unit_price, reorder_level) VALUES (?, ?, ?, ?, ?)",
            [$in['brand_name'], $in['generic_name'], $in['manufacturer'], $in['unit_price'], $in['reorder_level']]);
    reply(['medicine_id' => new_id()]);

default:
    fail('Unknown action.');
}
