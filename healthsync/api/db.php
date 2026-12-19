<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Dhaka');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function json_ok(mixed $data = ['ok' => true], int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_err(string $message, int $code = 400): never {
    http_response_code($code);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

set_exception_handler(function (Throwable $e): never {
    if ($e instanceof PDOException) {
        $sqlState = $e->errorInfo[0] ?? '';
        $errCode = (int)($e->errorInfo[1] ?? 0);
        if ($errCode === 1062) {
            json_err('A record with that unique value already exists.', 409);
        }
        if ($errCode === 1451 || $errCode === 1452) {
            json_err('Referenced record constraint failed.', 409);
        }
        if ($errCode === 3819 || $sqlState === '45000') {
            json_err('A database constraint rejected the input.', 400);
        }
        json_err('Database error: ' . $e->getMessage(), 500);
    }
    json_err('Server error: ' . $e->getMessage(), 500);
});

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = 'localhost';
    $dbname = 'healthsync';
    $user = 'root';
    $pass = '';

    try {
        $pdo = new PDO(
            "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]
        );
    } catch (PDOException $e) {
        json_err('Could not connect to database: ' . $e->getMessage(), 500);
    }
    return $pdo;
}

function read_json(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        json_err('Invalid JSON request body.', 400);
    }
    return $decoded;
}

function method(): string {
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function require_method(string ...$allowed): string {
    $m = method();
    if (!in_array($m, $allowed, true)) {
        json_err('Method not allowed.', 405);
    }
    return $m;
}

function today_date(): string {
    return date('Y-m-d');
}

function str_field(array $in, string $key, bool $required = true, int $maxLen = 255): string {
    $v = trim((string)($in[$key] ?? ''));
    if ($required && $v === '') {
        json_err("Missing required field: {$key}.", 400);
    }
    if (mb_strlen($v) > $maxLen) {
        json_err("Field {$key} must be at most {$maxLen} characters.", 400);
    }
    return $v;
}

function int_field(array $in, string $key, bool $required = true, ?int $min = null): ?int {
    if (!array_key_exists($key, $in) || $in[$key] === null || $in[$key] === '') {
        if ($required) {
            json_err("Missing required field: {$key}.", 400);
        }
        return null;
    }
    if (!is_numeric($in[$key])) {
        json_err("Field {$key} must be an integer.", 400);
    }
    $v = (int)$in[$key];
    if ($min !== null && $v < $min) {
        json_err("Field {$key} must be at least {$min}.", 400);
    }
    return $v;
}

function float_field(array $in, string $key, bool $required = true, ?float $min = null): ?float {
    if (!array_key_exists($key, $in) || $in[$key] === null || $in[$key] === '') {
        if ($required) {
            json_err("Missing required field: {$key}.", 400);
        }
        return null;
    }
    if (!is_numeric($in[$key])) {
        json_err("Field {$key} must be a number.", 400);
    }
    $v = (float)$in[$key];
    if ($min !== null && $v < $min) {
        json_err("Field {$key} must be at least {$min}.", 400);
    }
    return $v;
}

function valid_date(string $date, string $label = 'date'): string {
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        json_err("Invalid {$label} format (expected YYYY-MM-DD).", 400);
    }
    return $date;
}

function cast_user(array $u): array {
    unset($u['password_hash']);
    $u['user_id'] = (int)$u['user_id'];
    if (array_key_exists('age', $u)) {
        $u['age'] = (int)$u['age'];
    }
    return $u;
}

function user_roles(PDO $pdo, int $userId): array {
    $roles = [];
    foreach (['Admin', 'Doctor', 'Field_Staff', 'Patient'] as $table) {
        $stmt = $pdo->prepare("SELECT 1 FROM `{$table}` WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        if ($stmt->fetchColumn()) {
            $roles[] = $table;
        }
    }
    return $roles;
}

function current_user_id(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function require_auth(): int {
    $uid = current_user_id();
    if (!$uid) {
        json_err('Authentication required.', 401);
    }
    $stmt = db()->prepare('SELECT user_id FROM `User` WHERE user_id = ?');
    $stmt->execute([$uid]);
    if (!$stmt->fetchColumn()) {
        session_unset();
        session_destroy();
        json_err('Session expired. Please sign in again.', 401);
    }
    return $uid;
}

function require_role(string ...$allowed): int {
    $uid = require_auth();
    $roles = user_roles(db(), $uid);
    foreach ($allowed as $r) {
        if (in_array($r, $roles, true)) {
            return $uid;
        }
    }
    json_err('You do not have permission for this action.', 403);
}

function has_role(int $uid, string $role): bool {
    return in_array($role, user_roles(db(), $uid), true);
}

function check_rx_warnings(PDO $pdo, int $patientId, array $medicineIds, ?int $doctorId, ?int $skipRxId = null): array {
    if (!$medicineIds) {
        return [];
    }
    $ids = array_values(array_unique(array_map('intval', $medicineIds)));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $medStmt = $pdo->prepare("SELECT medicine_id, brand_name, generic_name FROM Medicine WHERE medicine_id IN ({$placeholders})");
    $medStmt->execute($ids);
    $meds = [];
    foreach ($medStmt->fetchAll() as $m) {
        $meds[(int)$m['medicine_id']] = $m;
    }

    $allergyStmt = $pdo->prepare("SELECT description FROM Patient_History WHERE patient_id = ? AND history_type = 'Allergy'");
    $allergyStmt->execute([$patientId]);
    $allergies = $allergyStmt->fetchAll(PDO::FETCH_COLUMN);

    $rxSql = "
        SELECT p.prescription_id, p.doctor_id, u.first_name, u.last_name, m.brand_name, m.generic_name
        FROM Prescription p
        JOIN Prescription_Medicine pm ON pm.prescription_id = p.prescription_id
        JOIN Medicine m ON m.medicine_id = pm.medicine_id
        JOIN `User` u ON u.user_id = p.doctor_id
        WHERE p.patient_id = ? AND p.status = 'Active'
    ";
    $rxParams = [$patientId];
    if ($skipRxId !== null) {
        $rxSql .= ' AND p.prescription_id <> ?';
        $rxParams[] = $skipRxId;
    }
    $rxStmt = $pdo->prepare($rxSql);
    $rxStmt->execute($rxParams);
    $activeItems = $rxStmt->fetchAll();

    $out = [];
    foreach ($ids as $id) {
        if (!isset($meds[$id])) {
            continue;
        }
        $m = $meds[$id];
        foreach ($allergies as $desc) {
            if (stripos((string)$desc, $m['generic_name']) !== false) {
                $out[] = [
                    'kind' => 'Allergy',
                    'medicine_id' => $id,
                    'text' => "{$m['brand_name']} contains {$m['generic_name']}, and this patient is allergic to {$desc}.",
                ];
            }
        }
        foreach ($activeItems as $ai) {
            if ((int)$ai['doctor_id'] !== $doctorId && strcasecmp($ai['generic_name'], $m['generic_name']) === 0) {
                $docName = $ai['first_name'] . ' ' . $ai['last_name'];
                $out[] = [
                    'kind' => 'Duplicate',
                    'medicine_id' => $id,
                    'text' => "{$m['generic_name']} is already prescribed as {$ai['brand_name']} by Dr. {$docName} (Rx #{$ai['prescription_id']}).",
                ];
            }
        }
    }
    return $out;
}
