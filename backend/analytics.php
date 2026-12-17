<?php
/* Feature 13: admin analytics dashboard. Every number is worked out by MySQL with GROUP BY,
 * not in JavaScript. Cancelled orders and bookings are left out everywhere. Read-only. */
require 'db.php';

switch ($action) {

case 'dashboard':
    need_role('Admin');

    // The three totals at the top. total_amount comes from the v_order_totals view (SUM(quantity * price)).
    $totals = select_one("SELECT COUNT(*) AS orders, COALESCE(SUM(total_amount), 0) AS revenue
                          FROM v_order_totals WHERE order_status <> 'Cancelled'");
    $labs = select_one("SELECT COUNT(*) AS lab_bookings FROM Lab_Booking WHERE status <> 'Cancelled'");

    reply([
        'revenue'      => $totals['revenue'],
        'orders'       => $totals['orders'],
        'lab_bookings' => $labs['lab_bookings'],

        // Monthly revenue: the latest 6 months, shown oldest first.
        // The inner query picks the 6 newest months, the outer one puts them back in date order.
        'monthly' => select("SELECT month, revenue FROM (
                                 SELECT DATE_FORMAT(order_date, '%Y-%m') AS month, SUM(total_amount) AS revenue
                                 FROM v_order_totals
                                 WHERE order_status <> 'Cancelled'
                                 GROUP BY month
                                 ORDER BY month DESC
                                 LIMIT 6
                             ) AS last_six
                             ORDER BY month"),

        // Top-selling categories: units sold, grouped by the generic drug's category (4 tables joined).
        'categories' => select("SELECT g.category, SUM(i.quantity) AS units
                                FROM Order_Items i
                                JOIN `Order` o       ON o.order_id = i.order_id
                                JOIN Medicine m      ON m.medicine_id = i.medicine_id
                                JOIN Generic_Drug g  ON g.generic_name = m.generic_name
                                WHERE o.order_status <> 'Cancelled'
                                GROUP BY g.category
                                ORDER BY units DESC
                                LIMIT 6"),

        // Completed consultations per doctor.
        'consultations' => select("SELECT CONCAT('Dr. ', u.first_name, ' ', u.last_name) AS doctor, COUNT(*) AS visits
                                   FROM Appointment a
                                   JOIN `User` u ON u.user_id = a.doctor_id
                                   WHERE a.status = 'Completed'
                                   GROUP BY a.doctor_id, u.first_name, u.last_name
                                   ORDER BY visits DESC
                                   LIMIT 6"),

        // High-value patients: who spent the most on (non-cancelled) orders.
        'patients' => select("SELECT CONCAT(u.first_name, ' ', u.last_name) AS patient, SUM(o.total_amount) AS spent
                              FROM v_order_totals o
                              JOIN `User` u ON u.user_id = o.patient_id
                              WHERE o.order_status <> 'Cancelled'
                              GROUP BY o.patient_id, u.first_name, u.last_name
                              ORDER BY spent DESC
                              LIMIT 6"),
    ]);

default:
    fail('Unknown action.');
}
