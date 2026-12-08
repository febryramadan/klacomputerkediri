<?php
/**
 * Helper Autentikasi, Sesi, CSRF, dan Hak Akses (RBAC)
 * Dashboard Penjualan — KLA Computer Kediri
 */

declare(strict_types=1);

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('KLA_SALES_SID');
    session_start();
}

function getCsrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    startSecureSession();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

function getCurrentUser(): ?array
{
    startSecureSession();
    if (empty($_SESSION['auth_user']) || !is_array($_SESSION['auth_user'])) {
        return null;
    }
    return $_SESSION['auth_user'];
}

function isSuperAdmin(): bool
{
    $user = getCurrentUser();
    return $user !== null && ($user['role'] ?? '') === 'super_admin';
}

function setAuthUser(array $userRow): void
{
    startSecureSession();
    session_regenerate_id(true);
    $_SESSION['auth_user'] = [
        'id'           => (int)$userRow['id'],
        'username'     => (string)$userRow['username'],
        'nama_lengkap' => (string)$userRow['nama_lengkap'],
        'role'         => (string)$userRow['role'],
        'nama_sales'   => $userRow['nama_sales'] !== null ? (string)$userRow['nama_sales'] : null,
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function clearAuthSession(): void
{
    startSecureSession();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'] ?? '',
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
}

/**
 * Wajib login untuk halaman HTML (redirect ke login.php jika belum login).
 */
function requireAuthPage(): array
{
    $user = getCurrentUser();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

/**
 * Wajib login untuk endpoint JSON API (balas HTTP 401 jika belum login).
 * Langsung lepaskan session lock agar request API lain tidak saling menunggu.
 */
function requireAuthApi(): array
{
    $user = getCurrentUser();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if ($user === null) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success'    => false,
            'error_type' => 'unauthorized',
            'message'    => 'Sesi login telah berakhir. Silakan login kembali.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    return $user;
}

/**
 * Wajib Super Admin untuk endpoint API sensitif (balas HTTP 403 jika bukan super_admin).
 */
function requireSuperAdminApi(): array
{
    $user = requireAuthApi();
    if (($user['role'] ?? '') !== 'super_admin') {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success'    => false,
            'error_type' => 'forbidden',
            'message'    => 'Akses ditolak. Fitur ini hanya tersedia untuk Super Admin.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    return $user;
}
