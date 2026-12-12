<?php
/**
 * หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น — Security layer
 * Session bootstrap (httponly/samesite/secure), CSRF token, login rate-limit, audit log
 */

function svc_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('svc_session');
    session_start();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}

function verify_csrf(?string $token): bool {
    return is_string($token) && $token !== '' && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function client_ip(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function record_login_attempt(PDO $pdo, string $ip): void {
    $stmt = $pdo->prepare('INSERT INTO login_attempts (ip) VALUES (?)');
    $stmt->execute([$ip]);
}

function recent_login_attempt_count(PDO $pdo, string $ip, int $minutes = 15): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= datetime('now', ?)");
    $stmt->execute([$ip, '-' . $minutes . ' minutes']);
    return (int)$stmt->fetchColumn();
}

function write_audit_log(PDO $pdo, string $actor, string $action, string $detail = ''): void {
    $stmt = $pdo->prepare('INSERT INTO audit_log (actor, action, detail) VALUES (?, ?, ?)');
    $stmt->execute([$actor, $action, $detail]);
}

function fetch_audit_log(PDO $pdo, int $limit = 200): array {
    $stmt = $pdo->prepare('SELECT * FROM audit_log ORDER BY id DESC LIMIT ' . (int)$limit);
    $stmt->execute();
    return $stmt->fetchAll();
}
