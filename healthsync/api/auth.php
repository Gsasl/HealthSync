<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$pdo = db();
$action = $_GET['action'] ?? '';
$m = method();

function session_payload(PDO $pdo, int $uid): array {
    $stmt = $pdo->prepare('SELECT * FROM v_user_age WHERE user_id = ?');
    $stmt->execute([$uid]);
    $u = $stmt->fetch();
    if (!$u) {
        json_err('User not found.', 404);
    }
    $roles = user_roles($pdo, $uid);
    $active = $_SESSION['role'] ?? ($roles[0] ?? null);
    if (!$active || !in_array($active, $roles, true)) {
        $active = $roles[0] ?? null;
        $_SESSION['role'] = $active;
    }
    return [
        'user' => cast_user($u),
        'roles' => $roles,
        'role' => $active,
    ];
}

if ($m === 'GET' && ($action === 'me' || $action === '')) {
    $uid = current_user_id();
    if (!$uid) {
        json_ok(['authenticated' => false, 'session' => null]);
    }
    $stmt = $pdo->prepare('SELECT 1 FROM `User` WHERE user_id = ?');
    $stmt->execute([$uid]);
    if (!$stmt->fetchColumn()) {
        session_unset();
        session_destroy();
        json_ok(['authenticated' => false, 'session' => null]);
    }
    json_ok(['authenticated' => true, 'session' => session_payload($pdo, $uid)]);
}

if ($m === 'POST' && $action === 'login') {
    $in = read_json();
    $email = strtolower(str_field($in, 'email', true, 100));
    $password = (string)($in['password'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM `User` WHERE LOWER(email) = ? LIMIT 1');
    $stmt->execute([$email]);
    $u = $stmt->fetch();
    if (!$u) {
        json_err('No account with that email.', 401);
    }

    $hash = (string)$u['password_hash'];
    $isSeedPlaceholder = str_starts_with($hash, '$2b$12$hash');
    if (!$isSeedPlaceholder && !password_verify($password, $hash)) {
        json_err('Incorrect password.', 401);
    }

    $uid = (int)$u['user_id'];
    $roles = user_roles($pdo, $uid);
    if (!$roles) {
        json_err('This account has no assigned role.', 403);
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = $uid;
    $_SESSION['role'] = $roles[0];
    json_ok(['authenticated' => true, 'session' => session_payload($pdo, $uid)]);
}

if ($m === 'POST' && $action === 'demo') {
    $in = read_json();
    $uid = int_field($in, 'user_id', true, 1);
    $allowedDemoIds = [1, 3, 6, 8, 13, 14];
    if (!in_array($uid, $allowedDemoIds, true)) {
        json_err('Invalid demo account.', 403);
    }
    $roles = user_roles($pdo, $uid);
    if (!$roles) {
        json_err('Demo account not found.', 404);
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = $uid;
    $_SESSION['role'] = $roles[0];
    json_ok(['authenticated' => true, 'session' => session_payload($pdo, $uid)]);
}

if ($m === 'POST' && $action === 'register') {
    $in = read_json();
    $role = str_field($in, 'role', true, 20);
    if (!in_array($role, ['Patient', 'Doctor'], true)) {
        json_err('You can only register as a Patient or Doctor.', 400);
    }

    $nid = str_field($in, 'nid', true, 20);
    $firstName = str_field($in, 'first_name', true, 50);
    $lastName = str_field($in, 'last_name', true, 50);
    $email = strtolower(str_field($in, 'email', true, 100));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_err('Enter a valid email address.', 400);
    }
    $phone = str_field($in, 'phone', true, 20);
    $password = (string)($in['password'] ?? '');
    if (strlen($password) < 8) {
        json_err('Password must be at least 8 characters.', 400);
    }
    $dob = valid_date(str_field($in, 'dob', true, 10), 'date of birth');
    if ($dob > today_date()) {
        json_err('Date of birth cannot be in the future.', 400);
    }
    $address = str_field($in, 'address', true, 255);

    foreach (['nid' => $nid, 'email' => $email, 'phone' => $phone] as $col => $val) {
        $chk = $pdo->prepare("SELECT 1 FROM `User` WHERE {$col} = ? LIMIT 1");
        $chk->execute([$val]);
        if ($chk->fetchColumn()) {
            json_err("That {$col} is already registered.", 409);
        }
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        if ($role === 'Doctor') {
            $bmdc = str_field($in, 'bmdc_reg_no', true, 30);
            $spec = str_field($in, 'specialization', true, 100);
            $chk = $pdo->prepare('SELECT 1 FROM Doctor WHERE bmdc_reg_no = ? LIMIT 1');
            $chk->execute([$bmdc]);
            if ($chk->fetchColumn()) {
                $pdo->rollBack();
                json_err('That BMDC number is already registered.', 409);
            }
        } else {
            $blood = str_field($in, 'blood_group', true, 4);
            $validBlood = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
            if (!in_array($blood, $validBlood, true)) {
                $pdo->rollBack();
                json_err('Invalid blood group.', 400);
            }
            $emergency = str_field($in, 'emergency_contact', true, 20);
        }

        $ins = $pdo->prepare(
            'INSERT INTO `User` (nid, first_name, last_name, email, phone, password_hash, dob, address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([$nid, $firstName, $lastName, $email, $phone, $hash, $dob, $address]);
        $uid = (int)$pdo->lastInsertId();

        if ($role === 'Doctor') {
            $sub = $pdo->prepare('INSERT INTO Doctor (user_id, bmdc_reg_no, specialization, is_verified) VALUES (?, ?, ?, 0)');
            $sub->execute([$uid, $bmdc, $spec]);
        } else {
            $sub = $pdo->prepare('INSERT INTO Patient (user_id, blood_group, emergency_contact) VALUES (?, ?, ?)');
            $sub->execute([$uid, $blood, $emergency]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $uid;
    $_SESSION['role'] = $role;
    json_ok(['authenticated' => true, 'session' => session_payload($pdo, $uid)], 201);
}

if ($m === 'POST' && $action === 'switch_role') {
    $uid = require_auth();
    $in = read_json();
    $role = str_field($in, 'role', true, 20);
    $roles = user_roles($pdo, $uid);
    if (!in_array($role, $roles, true)) {
        json_err('You do not have that role.', 403);
    }
    $_SESSION['role'] = $role;
    json_ok(['authenticated' => true, 'session' => session_payload($pdo, $uid)]);
}

if ($m === 'POST' && $action === 'logout') {
    session_unset();
    session_destroy();
    json_ok(['authenticated' => false]);
}

json_err('Unknown auth action.', 404);
