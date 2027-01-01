<?php
/* Feature: sign in, sign up, users, profile, field staff. */
require 'db.php';

switch ($action) {

case 'login':
    $user = select_one("SELECT user_id, password_hash FROM `User` WHERE email = ?", [trim($in['email'] ?? '')]);
    // password_verify() reads the salt stored inside the hash, hashes what was typed the same way, and compares.
    if (!$user || !password_verify($in['password'] ?? '', $user['password_hash'])) fail('Wrong email or password.');
    session_regenerate_id(true); // new session id after login, so an old stolen id is useless
    $_SESSION['user_id'] = $user['user_id'];
    reply(['user_id' => $user['user_id']]);

case 'logout':
    $_SESSION = [];
    session_destroy();
    reply(['ok' => true]);

case 'register':
    $role = $in['role'] ?? '';
    // Nobody can sign up as Admin or Field_Staff; those accounts are created by the team.
    if (!in_array($role, ['Patient', 'Doctor'], true)) fail('You can only sign up as a patient or a doctor.');
    if (strlen($in['password'] ?? '') < 8) fail('Password must be at least 8 characters.');
    // Two INSERTs that must both happen or neither: a transaction.
    $db->begin_transaction();
    try {
        run_sql("INSERT INTO `User` (nid, first_name, last_name, email, phone, password_hash, dob, address)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$in['nid'], $in['first_name'], $in['last_name'], $in['email'], $in['phone'],
                 password_hash($in['password'], PASSWORD_DEFAULT), $in['dob'], $in['address']]);
        $user_id = new_id();
        if ($role === 'Doctor')
            // is_verified is left out, so it gets its DEFAULT 0: an admin must verify the BMDC number.
            run_sql("INSERT INTO Doctor (user_id, bmdc_reg_no, specialization) VALUES (?, ?, ?)",
                    [$user_id, $in['bmdc_reg_no'], $in['specialization']]);
        else
            run_sql("INSERT INTO Patient (user_id, blood_group, emergency_contact) VALUES (?, ?, ?)",
                    [$user_id, $in['blood_group'], $in['emergency_contact']]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        $key = duplicate_key($e); // which UNIQUE column was repeated
        if ($key) fail('That ' . ($key === 'bmdc_reg_no' ? 'BMDC number' : $key) . ' is already registered.');
        throw $e;
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user_id;
    reply(['user_id' => $user_id]);

case 'users':
    // A user can be in several role tables at once (overlapping specialization in the EER),
    // so we LEFT JOIN each role table: no match gives NULL, and CONCAT_WS skips NULLs.
    // Age comes from the v_user_age view (a derived attribute). password_hash is never sent.
    $users = select(
        "SELECT u.user_id, u.nid, u.first_name, u.last_name, u.email, u.phone, u.dob, u.address, u.age,
                CONCAT_WS(',', IF(a.user_id IS NULL, NULL, 'Admin'),
                               IF(d.user_id IS NULL, NULL, 'Doctor'),
                               IF(f.user_id IS NULL, NULL, 'Field_Staff'),
                               IF(p.user_id IS NULL, NULL, 'Patient')) AS roles
         FROM v_user_age u
         LEFT JOIN Admin a       ON a.user_id = u.user_id
         LEFT JOIN Doctor d      ON d.user_id = u.user_id
         LEFT JOIN Field_Staff f ON f.user_id = u.user_id
         LEFT JOIN Patient p     ON p.user_id = u.user_id
         ORDER BY u.user_id");
    // Privacy: everyone may see names and roles (screens show "Dr. X", "for Y").
    // Full details (NID, email, phone, date of birth, address) only for yourself and admins.
    // A rider/collector also gets the phone and address of patients in the jobs assigned to them.
    $is_admin = has_role('Admin');
    $my_patients = array_column(select(
        "SELECT patient_id FROM `Order` WHERE delivery_staff_id = ?
         UNION
         SELECT patient_id FROM Lab_Booking WHERE collector_staff_id = ?", [me(), me()]), 'patient_id');
    $public  = array_flip(['user_id', 'first_name', 'last_name', 'roles']);
    $contact = array_flip(['user_id', 'first_name', 'last_name', 'roles', 'phone', 'address']);
    foreach ($users as &$u) {
        $u['roles'] = $u['roles'] === '' ? [] : explode(',', $u['roles']);
        if ($is_admin || $u['user_id'] == me()) continue;                     // full row
        $u = array_intersect_key($u, in_array($u['user_id'], $my_patients) ? $contact : $public);
    }
    reply($users);

case 'profile':
    // The signed-in user's rows in each role table (null if they don't have that role).
    reply([
        'Patient'     => select_one("SELECT * FROM Patient WHERE user_id = ?", [me()]),
        'Doctor'      => select_one("SELECT * FROM Doctor WHERE user_id = ?", [me()]),
        'Field_Staff' => select_one("SELECT * FROM Field_Staff WHERE user_id = ?", [me()]),
    ]);

case 'updateUser':
    $u = $in['patch'];
    try {
        run_sql("UPDATE `User` SET first_name = ?, last_name = ?, dob = ?, email = ?, phone = ?, address = ?
                 WHERE user_id = ?",
                [$u['first_name'], $u['last_name'], $u['dob'], $u['email'], $u['phone'], $u['address'], me()]);
    } catch (Throwable $e) {
        $key = duplicate_key($e);
        if ($key) fail("That $key is already registered.");
        throw $e;
    }
    // WHERE user_id = me() means these only change rows that belong to you.
    $extra = $in['extra'] ?? [];
    if (isset($extra['Patient']))
        run_sql("UPDATE Patient SET blood_group = ?, emergency_contact = ? WHERE user_id = ?",
                [$extra['Patient']['blood_group'], $extra['Patient']['emergency_contact'], me()]);
    if (isset($extra['Doctor']))
        run_sql("UPDATE Doctor SET specialization = ? WHERE user_id = ?", [$extra['Doctor']['specialization'], me()]);
    if (isset($extra['Field_Staff']))
        run_sql("UPDATE Field_Staff SET is_available = ? WHERE user_id = ?", [$extra['Field_Staff']['is_available'] ? 1 : 0, me()]);
    reply(['ok' => true]);

case 'staff':
    reply(select("SELECT f.user_id, f.staff_type, f.is_available, CONCAT(u.first_name, ' ', u.last_name) AS name
                  FROM Field_Staff f JOIN `User` u ON u.user_id = f.user_id
                  ORDER BY f.user_id"));

case 'setAvailable':
    need_role('Field_Staff');
    run_sql("UPDATE Field_Staff SET is_available = ? WHERE user_id = ?", [$in['is_available'] ? 1 : 0, me()]);
    reply(['ok' => true]);

default:
    fail('Unknown action.');
}
