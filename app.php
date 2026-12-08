<?php
declare(strict_types=1);

date_default_timezone_set('America/Panama');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('session.use_strict_mode', '1');
session_name('intake_session');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function db(): mysqli {
    static $conn;
    if (!$conn) {
        $conn = new mysqli(getenv('INTAKE_DB_HOST') ?: 'localhost', getenv('INTAKE_DB_USER') ?: 'root', getenv('INTAKE_DB_PASSWORD') ?: '', getenv('INTAKE_DB_NAME') ?: 'intake', (int)(getenv('INTAKE_DB_PORT') ?: 3306), getenv('INTAKE_DB_SOCKET') ?: null);
        $conn->set_charset('utf8mb4');
    }
    return $conn;
}
function execq(string $sql, string $types = '', ...$args): mysqli_stmt {
    $stmt = db()->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$args);
    $stmt->execute();
    return $stmt;
}
function rows(string $sql, string $types = '', ...$args): array {
    return execq($sql, $types, ...$args)->get_result()->fetch_all(MYSQLI_ASSOC);
}
function uid(): int { return (int)($_SESSION['uid'] ?? 0); }
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function t(string $es, string $en): string { return ($_SESSION['lang'] ?? 'es') === 'en' ? $en : $es; }
function csrf(): string {
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';
}
function redir(string $page): never { header('Location: index.php?page='.$page, true, 303); exit; }
function fail(string $message): never { throw new DomainException($message); }
function signout(): never {
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time()-86400, 'path' => $p['path'], 'domain' => $p['domain'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
    redir('login');
}
