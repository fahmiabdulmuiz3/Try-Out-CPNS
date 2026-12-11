<?php
/**
 * Helper Autentikasi, RBAC, Brute-Force Protection, Remember Me, Activity Log
 */

function log_activity(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, ?string $description = null): void
{
    try {
        $pdo = getDB();
        $stmt = $pdo->prepare('INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, ip_address) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $action, $entityType, $entityId, $description, get_client_ip()]);
    } catch (Throwable $e) {
        error_log('Activity log failed: ' . $e->getMessage());
    }
}

function is_login_throttled(string $identifier, int $maxAttempts = 5, int $windowMinutes = 15): bool
{
    $pdo = getDB();
    $ip = get_client_ip();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE (identifier = ? OR ip_address = ?) AND attempted_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)');
    $stmt->execute([strtolower($identifier), $ip, $windowMinutes]);
    return (int)$stmt->fetchColumn() >= $maxAttempts;
}

function record_login_attempt(string $identifier): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare('INSERT INTO login_attempts (identifier, ip_address) VALUES (?, ?)');
    $stmt->execute([strtolower($identifier), get_client_ip()]);
}

function clear_login_attempts(string $identifier): void
{
    $pdo = getDB();
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ? OR ip_address = ?');
    $stmt->execute([strtolower($identifier), get_client_ip()]);
}

function login_user(array $user, bool $remember = false): void
{
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['logged_in_at'] = time();

    $pdo = getDB();
    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);

    if ($remember) {
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $validatorHash = hash('sha256', $validator);
        $expiresAt = date('Y-m-d H:i:s', time() + 86400 * 30);

        $stmt = $pdo->prepare('UPDATE users SET remember_selector = ?, remember_validator_hash = ?, remember_expires_at = ? WHERE id = ?');
        $stmt->execute([$selector, $validatorHash, $expiresAt, (int)$user['id']]);

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie('cpns_remember', $selector . ':' . $validator, [
            'expires' => time() + 86400 * 30,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    log_activity((int)$user['id'], 'login', 'users', (int)$user['id'], 'Login berhasil sebagai ' . $user['role']);
}

function check_remember_me(): void
{
    if (!empty($_SESSION['user_id']) || empty($_COOKIE['cpns_remember'])) {
        return;
    }
    $parts = explode(':', $_COOKIE['cpns_remember'], 2);
    if (count($parts) !== 2) {
        return;
    }
    [$selector, $validator] = $parts;
    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE remember_selector = ? AND remember_expires_at > NOW() AND is_active = 1 LIMIT 1');
    $stmt->execute([$selector]);
    $user = $stmt->fetch();
    if ($user && !empty($user['remember_validator_hash']) && hash_equals($user['remember_validator_hash'], hash('sha256', $validator))) {
        login_user($user, false);
    }
}

function logout_user(): void
{
    $userId = $_SESSION['user_id'] ?? null;
    if ($userId) {
        try {
            $pdo = getDB();
            $pdo->prepare('UPDATE users SET remember_selector = NULL, remember_validator_hash = NULL, remember_expires_at = NULL WHERE id = ?')->execute([(int)$userId]);
            log_activity((int)$userId, 'logout', 'users', (int)$userId, 'Pengguna logout dari sistem');
        } catch (Throwable $e) {
            // ignore
        }
    }

    if (isset($_COOKIE['cpns_remember'])) {
        setcookie('cpns_remember', '', time() - 3600, '/');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function current_user(): ?array
{
    if (PHP_SAPI !== 'cli') {
        check_remember_me();
    }
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cachedUser = null;
    if ($cachedUser !== null && (int)$cachedUser['id'] === (int)$_SESSION['user_id']) {
        return $cachedUser;
    }

    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT u.*, p.phone, p.gender, p.birth_date, p.province, p.city, p.education_level, p.target_formation, p.bio, p.avatar_path FROM users u LEFT JOIN participant_profiles p ON p.user_id = u.id WHERE u.id = ? LIMIT 1');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || (int)$user['is_active'] !== 1) {
        logout_user();
        return null;
    }
    $cachedUser = $user;
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses halaman ini.');
        redirect(base_url('auth/login.php'));
    }
    return $user;
}

function require_role(string $role): array
{
    $user = require_login();
    if ($user['role'] !== $role) {
        http_response_code(403);
        set_flash('danger', 'Anda tidak memiliki hak akses ke halaman tersebut.');
        if ($user['role'] === 'admin') {
            redirect(base_url('admin/dashboard.php'));
        }
        redirect(base_url('peserta/dashboard.php'));
    }
    return $user;
}
