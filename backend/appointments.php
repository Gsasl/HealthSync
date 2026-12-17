<?php
/* Feature: doctors, chambers and appointments. */
require 'db.php';

switch ($action) {

case 'doctors':
    // The doctor's name lives in User: a Doctor IS-A User (EER specialization), so we JOIN.
    reply(select("SELECT d.user_id, d.bmdc_reg_no, d.specialization, d.is_verified,
                         CONCAT(u.first_name, ' ', u.last_name) AS name
                  FROM Doctor d
                  JOIN `User` u ON u.user_id = d.user_id
                  ORDER BY d.user_id"));

case 'chambers':
    // The address lives in Chamber_Location (3NF: location depends on chamber_name, not on the doctor).
    reply(select("SELECT c.doctor_id, c.chamber_no, c.chamber_name, c.visiting_hours, c.consultation_fee, l.location
                  FROM Chamber c
                  JOIN Chamber_Location l ON l.chamber_name = c.chamber_name
                  ORDER BY c.doctor_id, c.chamber_no"));

case 'locations':
    reply(select("SELECT chamber_name, location FROM Chamber_Location ORDER BY chamber_name"));

case 'appointments':
    // Who sees which doctor is health information: only your own appointments (as patient or doctor), or all for admins.
    reply(select("SELECT appointment_id, appointment_date, time_slot, status, patient_id, doctor_id, chamber_no
                  FROM Appointment
                  WHERE patient_id = ? OR doctor_id = ? OR EXISTS (SELECT 1 FROM Admin WHERE user_id = ?)
                  ORDER BY appointment_date DESC, appointment_id DESC", [me(), me(), me()]));

case 'takenSlots':
    // For the booking form: which times are already used at this chamber on this day, without saying by whom.
    // Cancelled rows count too, because the UNIQUE key uq_chamber_slot still includes them.
    reply(array_column(select("SELECT time_slot FROM Appointment
                               WHERE doctor_id = ? AND chamber_no = ? AND appointment_date = ?",
                              [$in['doctor_id'], $in['chamber_no'], $in['appointment_date']]), 'time_slot'));

case 'book':
    need_role('Patient');
    // Rules the database CAN'T enforce, so PHP checks them first:
    // 1. no booking in the past (a CHECK can't use CURDATE(), because its answer changes every day)
    if (($in['appointment_date'] ?? '') < date('Y-m-d')) fail('Pick a date from today onwards.');
    // 2. only verified doctors (a foreign key can't look at is_verified in another table)
    $doctor = select_one("SELECT is_verified FROM Doctor WHERE user_id = ?", [$in['doctor_id']]);
    if (!$doctor || !$doctor['is_verified']) fail('This doctor is not verified yet.');
    // The rule the database DOES enforce: UNIQUE (doctor_id, chamber_no, appointment_date, time_slot).
    // patient_id comes from the session (me()), never from the browser, so you can't book for someone else.
    try {
        run_sql("INSERT INTO Appointment (appointment_date, time_slot, patient_id, doctor_id, chamber_no)
                 VALUES (?, ?, ?, ?, ?)",
                [$in['appointment_date'], $in['time_slot'], me(), $in['doctor_id'], $in['chamber_no']]);
    } catch (Throwable $e) {
        if (duplicate_key($e)) fail('That slot is already taken.'); // error 1062 on uq_chamber_slot
        throw $e;
    }
    reply(['appointment_id' => new_id()]);

case 'setAppointment':
    // A patient may cancel their own appointment; a doctor may complete their own.
    // Only a Scheduled appointment can change. The WHERE clause checks all of that in one go.
    if ($in['status'] === 'Cancelled')
        $changed = run_sql("UPDATE Appointment SET status = 'Cancelled'
                            WHERE appointment_id = ? AND patient_id = ? AND status = 'Scheduled'", [$in['id'], me()]);
    elseif ($in['status'] === 'Completed')
        $changed = run_sql("UPDATE Appointment SET status = 'Completed'
                            WHERE appointment_id = ? AND doctor_id = ? AND status = 'Scheduled'", [$in['id'], me()]);
    else
        fail('Unknown status.');
    if (!$changed) fail('You can only change your own scheduled appointments.');
    reply(['ok' => true]);

case 'saveChamber':
    need_role('Doctor');
    // A new hospital/chamber name needs its address stored once in Chamber_Location first (foreign key).
    if (!select_one("SELECT 1 FROM Chamber_Location WHERE chamber_name = ?", [$in['chamber_name']])) {
        if (empty($in['location'])) fail('Enter the address of the new chamber.');
        run_sql("INSERT INTO Chamber_Location (chamber_name, location) VALUES (?, ?)", [$in['chamber_name'], $in['location']]);
    }
    if (!empty($in['chamber_no']))
        run_sql("UPDATE Chamber SET chamber_name = ?, visiting_hours = ?, consultation_fee = ?
                 WHERE doctor_id = ? AND chamber_no = ?",
                [$in['chamber_name'], $in['visiting_hours'], $in['consultation_fee'], me(), $in['chamber_no']]);
    else
        // Chamber is a weak entity: its key is (doctor_id, chamber_no), numbered 1, 2, 3... per doctor.
        run_sql("INSERT INTO Chamber (doctor_id, chamber_no, chamber_name, visiting_hours, consultation_fee)
                 SELECT ?, COALESCE(MAX(chamber_no), 0) + 1, ?, ?, ? FROM Chamber WHERE doctor_id = ?",
                [me(), $in['chamber_name'], $in['visiting_hours'], $in['consultation_fee'], me()]);
    reply(['ok' => true]);

case 'verifyDoctor':
    need_role('Admin');
    run_sql("UPDATE Doctor SET is_verified = ? WHERE user_id = ?", [$in['is_verified'] ? 1 : 0, $in['id']]);
    reply(['ok' => true]);

default:
    fail('Unknown action.');
}
