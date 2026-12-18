<?php
/* Feature: health record and prescriptions. */
require 'db.php';

/* Who may read a patient's health record: the patient, an admin,
 * or a doctor who has (or had) an appointment with that patient. */
function can_see_patient($patient_id) {
    return $patient_id == me() || has_role('Admin')
        || select_one("SELECT 1 FROM Appointment WHERE doctor_id = ? AND patient_id = ?", [me(), $patient_id]);
}

switch ($action) {

case 'history':
    if (!can_see_patient($in['patient_id'])) fail('You cannot see this health record.', 403);
    reply(select("SELECT history_id, history_type, description, patient_id
                  FROM Patient_History WHERE patient_id = ? ORDER BY history_id", [$in['patient_id']]));

case 'patient':
    if (!can_see_patient($in['patient_id'])) fail('You cannot see this health record.', 403);
    // Patient columns + User columns + the derived age from the v_user_age view.
    reply(select_one("SELECT u.user_id, u.nid, u.first_name, u.last_name, u.email, u.phone, u.dob, u.address, u.age,
                             p.blood_group, p.emergency_contact
                      FROM Patient p
                      JOIN v_user_age u ON u.user_id = p.user_id
                      WHERE p.user_id = ?", [$in['patient_id']]));

case 'addHistory':
    need_role('Patient');
    run_sql("INSERT INTO Patient_History (history_type, description, patient_id) VALUES (?, ?, ?)",
            [$in['history_type'], $in['description'], me()]);
    reply(['history_id' => new_id()]);

case 'prescriptions':
    // Same visibility rule as the health record, written as SQL so MySQL does the filtering.
    $visible = "p.patient_id = ? OR p.doctor_id = ?
                OR EXISTS (SELECT 1 FROM Admin WHERE user_id = ?)
                OR EXISTS (SELECT 1 FROM Appointment a WHERE a.doctor_id = ? AND a.patient_id = p.patient_id)";
    $params = [me(), me(), me(), me()];
    reply([
        'prescriptions' => select("SELECT p.* FROM Prescription p WHERE $visible
                                   ORDER BY p.issue_date DESC, p.prescription_id DESC", $params),
        'items'         => select("SELECT pm.* FROM Prescription_Medicine pm
                                   JOIN Prescription p ON p.prescription_id = pm.prescription_id
                                   WHERE $visible", $params),
    ]);

case 'issue':
    need_role('Doctor');
    $doctor = select_one("SELECT is_verified FROM Doctor WHERE user_id = ?", [me()]);
    if (!$doctor['is_verified']) fail('Your BMDC registration is not verified yet.');
    if (!select_one("SELECT 1 FROM Appointment WHERE doctor_id = ? AND patient_id = ?", [me(), $in['patient_id']]))
        fail('This patient has no appointment with you.');
    if (empty($in['items'])) fail('Add at least one medicine.');
    // One Prescription row + one Prescription_Medicine row per medicine: all or nothing (transaction).
    $db->begin_transaction();
    try {
        run_sql("INSERT INTO Prescription (issue_date, diagnosis, patient_id, doctor_id) VALUES (CURDATE(), ?, ?, ?)",
                [$in['diagnosis'], $in['patient_id'], me()]);
        $prescription_id = new_id();
        foreach ($in['items'] as $item)
            run_sql("INSERT INTO Prescription_Medicine (prescription_id, medicine_id, dosage, duration_days)
                     VALUES (?, ?, ?, ?)",
                    [$prescription_id, $item['medicine_id'], $item['dosage'], $item['duration_days']]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        // PRIMARY KEY (prescription_id, medicine_id): the same medicine can't be on one prescription twice.
        if (duplicate_key($e)) fail('The same medicine is listed twice.');
        throw $e;
    }
    reply(['prescription_id' => $prescription_id]);

case 'setRxStatus':
    $changed = run_sql("UPDATE Prescription SET status = ? WHERE prescription_id = ? AND doctor_id = ?",
                       [$in['status'], $in['id'], me()]);
    if (!$changed && !select_one("SELECT 1 FROM Prescription WHERE prescription_id = ? AND doctor_id = ?", [$in['id'], me()]))
        fail('You can only change prescriptions you issued.', 403);
    reply(['ok' => true]);

default:
    fail('Unknown action.');
}
