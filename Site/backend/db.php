<?php
/* Shared by every backend file: connects to MySQL and gives a few small helpers.
 *
 * How a request works:
 *   api.js sends  POST backend/<file>.php?action=<name>  with a JSON body
 *   the file runs the SQL for that action and answers with JSON
 *   errors come back as {"error": "..."} with an HTTP error code
 *
 * Every query uses a prepared statement (? placeholders). User input is sent separately
 * from the SQL text, so it can never change the query (this is what stops SQL injection).
 */

// Change these if your MySQL is not the XAMPP default (user root, no password).
const DB_HOST = 'localhost';
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'healthsync';

date_default_timezone_set('Asia/Dhaka'); // XAMPP's PHP defaults to Europe/Berlin
ini_set('display_errors', '0');          // errors go out as JSON, not as HTML
header('Content-Type: application/json');
// The session cookie: JavaScript can't read it (httponly), and other websites can't send it with
// their POSTs (samesite). On a real HTTPS server also add 'secure' => true.
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();                         // remembers who is signed in ($_SESSION['user_id'])

class AppError extends Exception {}

/* Turns any error into a JSON answer that api.js shows as a red toast. */
set_exception_handler(function (Throwable $e) {
    $status = 500;
    $msg = 'Server error.';
    if ($e instanceof AppError) {
        $status = $e->getCode();
        $msg = $e->getMessage();
    } elseif ($e instanceof mysqli_sql_exception) {
        $status = 400;
        $msg = match ($e->getCode()) {
            1062             => 'That already exists.',                    // UNIQUE / PRIMARY KEY
            1451             => 'Something else still uses this record.',  // FOREIGN KEY ... RESTRICT
            1452             => 'A linked record does not exist.',         // FOREIGN KEY
            4025, 3819       => 'A value is not allowed.',                 // CHECK constraint
            1265, 1292, 1366 => 'A value has the wrong format.',           // bad ENUM / date / number
            2002             => 'Cannot reach MySQL. Start it in the XAMPP Control Panel.',
            1049             => 'Database healthsync not found. Import Site/DB/HealthSync_db_1.sql first.',
            default          => null,
        };
        if ($msg === null) { $status = 500; $msg = 'Database error.'; }
    }
    if ($status >= 500) error_log((string) $e);
    http_response_code($status);
    echo json_encode(['error' => $msg]);
});

/* Stop with a message for the user. 400 = bad request, 401 = not signed in, 403 = not allowed. */
function fail($msg, $status = 400) { throw new AppError($msg, $status); }

/* Send the answer and stop. */
function reply($data) { echo json_encode($data); exit; }

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // every SQL error becomes an exception
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$db->set_charset('utf8mb4');
// XAMPP's MariaDB is not strict by default: a wrong ENUM value would be saved as '' silently.
// Strict mode makes MySQL reject bad values instead.
$db->query("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
$db->query("SET time_zone = '+06:00'"); // so CURDATE() is today's date in Bangladesh

/* Runs a SELECT and returns all rows as arrays. */
function select($sql, $params = []) {
    global $db;
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->get_result();
    // MySQL sends DECIMAL (money) as text; turn it into a number so JavaScript can add it up.
    $decimals = [];
    foreach ($result->fetch_fields() as $f) if ($f->type == MYSQLI_TYPE_NEWDECIMAL) $decimals[] = $f->name;
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        foreach ($decimals as $c) if ($row[$c] !== null) $row[$c] = (float) $row[$c];
        $rows[] = $row;
    }
    return $rows;
}

/* Runs a SELECT and returns the first row, or null if there is none. */
function select_one($sql, $params = []) { return select($sql, $params)[0] ?? null; }

/* Runs an INSERT / UPDATE / DELETE and returns how many rows it changed. */
function run_sql($sql, $params = []) {
    global $db;
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->affected_rows;
}

/* The AUTO_INCREMENT id MySQL gave the last INSERT. Never guess it with MAX(id) + 1. */
function new_id() { global $db; return $db->insert_id; }

/* The signed-in user's id. The browser never gets to choose this. */
function me() { return $_SESSION['user_id'] ?? fail('Please sign in again.', 401); }

/* Is the user in this role table? (Admin, Doctor, Field_Staff or Patient)
 * $table is always a fixed word from our own code, never user input. */
function has_role($table, $user_id = null) {
    return select_one("SELECT 1 FROM `$table` WHERE user_id = ?", [$user_id ?? me()]) !== null;
}
function need_role($table) { if (!has_role($table)) fail('You are not allowed to do that.', 403); }

/* If $e is a duplicate-key error (1062), returns the key's name, e.g. 'email'. */
function duplicate_key(Throwable $e) {
    if ($e instanceof mysqli_sql_exception && $e->getCode() == 1062
        && preg_match("/for key '(?:\\w+\\.)?(\\w+)'/", $e->getMessage(), $m)) return $m[1];
    return null;
}

/* Read the request. */
// Only JSON requests are accepted. A form on another website can't send Content-Type: application/json
// to us without the browser asking our permission first (which we never give), so this blocks
// cross-site request forgery (CSRF): another site making your browser act while you're signed in here.
if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) fail('Requests must be JSON.', 415);
$action = $_GET['action'] ?? '';
$in = json_decode(file_get_contents('php://input'), true) ?? [];

// Everything except signing in, signing up and signing out needs a signed-in user.
if (!in_array($action, ['login', 'register', 'logout'], true)) me();
