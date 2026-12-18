<?php
/* Feature: home lab tests. */
require 'db.php';

switch ($action) {

case 'tests':
    reply(select("SELECT test_id, test_name, category, price FROM Lab_Test ORDER BY test_id"));

case 'bookings':
    // Patients see their own bookings, collectors the ones assigned to them, admins all of them.
    $visible = "b.patient_id = ? OR b.collector_staff_id = ? OR EXISTS (SELECT 1 FROM Admin WHERE user_id = ?)";
    $params = [me(), me(), me()];
    reply([
        // GROUP BY + SUM adds up the tests in each booking. LEFT JOIN keeps a booking even if it has no tests.
        'bookings' => select("SELECT b.*, COALESCE(SUM(t.booked_price), 0) AS total
                              FROM Lab_Booking b
                              LEFT JOIN Lab_Booking_Tests t ON t.booking_id = b.booking_id
                              WHERE $visible
                              GROUP BY b.booking_id
                              ORDER BY b.booking_id DESC", $params),
        'tests'    => select("SELECT t.booking_id, t.test_id, t.booked_price, lt.test_name, lt.category
                              FROM Lab_Booking_Tests t
                              JOIN Lab_Test lt ON lt.test_id = t.test_id
                              JOIN Lab_Booking b ON b.booking_id = t.booking_id
                              WHERE $visible", $params),
    ]);

case 'bookLab':
    need_role('Patient');
    if (empty($in['test_ids'])) fail('Pick at least one test.');
    if (($in['booking_date'] ?? '') < date('Y-m-d')) fail('Pick a date from today onwards.');
    $db->begin_transaction();
    try {
        // status is left out, so it gets its DEFAULT 'Pending'.
        run_sql("INSERT INTO Lab_Booking (booking_date, collection_slot, patient_id) VALUES (?, ?, ?)",
                [$in['booking_date'], $in['collection_slot'], me()]);
        $booking_id = new_id();
        foreach ($in['test_ids'] as $test_id) {
            // INSERT ... SELECT copies the test's price today into booked_price,
            // so changing a test's price later doesn't change old bookings.
            $added = run_sql("INSERT INTO Lab_Booking_Tests (booking_id, test_id, booked_price)
                              SELECT ?, test_id, price FROM Lab_Test WHERE test_id = ?", [$booking_id, $test_id]);
            if (!$added) fail('One of those tests does not exist.');
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    reply(['booking_id' => $booking_id]);

case 'updateBooking':
    $id = $in['id'];
    if (has_role('Admin')) {
        if (array_key_exists('collector_staff_id', $in)) {
            $collector = $in['collector_staff_id'] ?: null;
            // The foreign key only checks Field_Staff; PHP checks the person is a lab collector.
            if ($collector && !select_one("SELECT 1 FROM Field_Staff WHERE user_id = ? AND staff_type = 'Lab_Collector'", [$collector]))
                fail('That person is not a lab collector.');
            run_sql("UPDATE Lab_Booking SET collector_staff_id = ?, admin_id = ? WHERE booking_id = ?", [$collector, me(), $id]);
        }
        if (isset($in['report_url'])) {
            if (!preg_match('#^https?://#i', $in['report_url'])) fail('The report link must start with http:// or https://');
            run_sql("UPDATE Lab_Booking SET report_url = ?, admin_id = ? WHERE booking_id = ?", [$in['report_url'], me(), $id]);
        }
        if (isset($in['status']))
            run_sql("UPDATE Lab_Booking SET status = ?, admin_id = ? WHERE booking_id = ?", [$in['status'], me(), $id]);
        reply(['ok' => true]);
    }
    // A collector may only move their own booking one step: Assigned -> Collected -> Processing.
    $next = ['Assigned' => 'Collected', 'Collected' => 'Processing'];
    $booking = select_one("SELECT status FROM Lab_Booking WHERE booking_id = ? AND collector_staff_id = ?", [$id, me()]);
    if (!$booking) fail('This booking is not assigned to you.', 403);
    if (($next[$booking['status']] ?? null) !== ($in['status'] ?? null)) fail('That status change is not allowed.');
    run_sql("UPDATE Lab_Booking SET status = ? WHERE booking_id = ?", [$in['status'], $id]);
    reply(['ok' => true]);

case 'addTest':
    need_role('Admin');
    try {
        run_sql("INSERT INTO Lab_Test (test_name, category, price) VALUES (?, ?, ?)",
                [$in['test_name'], $in['category'], $in['price']]);
    } catch (Throwable $e) {
        if (duplicate_key($e)) fail('That test already exists.'); // test_name is UNIQUE
        throw $e;
    }
    reply(['test_id' => new_id()]);

default:
    fail('Unknown action.');
}
