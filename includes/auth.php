<?php
/**
 * Helper Autentikasi, Sesi, CSRF, dan Hak Akses (RBAC)
 * Dashboard Penjualan — KLA Computer Kediri
 *
 * Kebijakan Sesi:
 *   - User Super Admin & Sales TIDAK ter-logout otomatis selama hari yang sama
 *     (tahan terhadap idle/timeout PHP 24 menit maupun restart browser mobile).
 *   - Sesi berakhir & logout otomatis tepat ketika melewati jam 12 malam (00:00 WIB / Asia/Jakarta).
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

const AUTH_COOKIE_NAME = 'KLA_AUTH_TOKEN';

function authIsHttpsRequest(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
}

function getNextMidnightTimestamp(): int
{
    $tz = new DateTimeZone('Asia/Jakarta');
    $nextMidnight = new DateTimeImmutable('tomorrow 00:00:00', $tz);
    return $nextMidnight->getTimestamp();
}

function getAuthSigningSecret(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    if (defined('AUTH_SECRET') && is_string(AUTH_SECRET) && strlen(AUTH_SECRET) >= 32) {
        $cached = AUTH_SECRET;
        return $cached;
    }

    $envSecret = getenv('AUTH_SECRET');
    if (is_string($envSecret) && strlen(trim($envSecret)) >= 32) {
        $cached = trim($envSecret);
        return $cached;
    }

    $secretFile = __DIR__ . '/../config/.auth_secret.key';
    if (is_readable($secretFile)) {
        $content = trim((string)@file_get_contents($secretFile));
        if (strlen($content) >= 32) {
            $cached = $content;
            return $cached;
        }
    }

    $generated = bin2hex(random_bytes(32));
    @file_put_contents($secretFile, $generated);
    @chmod($secretFile, 0600);
    $cached = $generated;
    return $cached;
}

function authBase64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function authBase64UrlDecode(string $data): ?string
{
    $remainder = strlen($data) % 4;
    if ($remainder > 0) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    $decoded = base64_decode(strtr($data, '-_', '+/'), true);
    return $decoded === false ? null : $decoded;
}

function issueAuthCookie(array $userPayload, string $loginDate, int $expiresAt): void
{
    if (headers_sent()) {
        return;
    }

    $body = [
        'user'       => [
            'id'           => (int)$userPayload['id'],
            'username'     => (string)$userPayload['username'],
            'nama_lengkap' => (string)$userPayload['nama_lengkap'],
            'role'         => (string)$userPayload['role'],
            'nama_sales'   => $userPayload['nama_sales'] !== null ? (string)$userPayload['nama_sales'] : null,
        ],
        'login_date' => $loginDate,
        'exp'        => $expiresAt,
    ];

    $encoded = authBase64UrlEncode((string)json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $sig = hash_hmac('sha256', $encoded, getAuthSigningSecret());
    $token = $encoded . '.' . $sig;

    setcookie(AUTH_COOKIE_NAME, $token, [
        'expires'  => $expiresAt,
        'path'     => '/',
        'secure'   => authIsHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[AUTH_COOKIE_NAME] = $token;
}

function clearAuthCookie(): void
{
    unset($_COOKIE[AUTH_COOKIE_NAME]);
    if (headers_sent()) {
        return;
    }
    setcookie(AUTH_COOKIE_NAME, '', [
        'expires'  => time() - 42000,
        'path'     => '/',
        'secure'   => authIsHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function readValidAuthCookie(): ?array
{
    $raw = $_COOKIE[AUTH_COOKIE_NAME] ?? '';
    if (!is_string($raw) || $raw === '' || !str_contains($raw, '.')) {
        return null;
    }

    [$encoded, $sig] = explode('.', $raw, 2);
    if ($encoded === '' || $sig === '') {
        return null;
    }

    $expectedSig = hash_hmac('sha256', $encoded, getAuthSigningSecret());
    if (!hash_equals($expectedSig, $sig)) {
        return null;
    }

    $json = authBase64UrlDecode($encoded);
    if ($json === null) {
        return null;
    }

    $payload = json_decode($json, true);
    if (!is_array($payload) || empty($payload['user']) || !is_array($payload['user'])) {
        return null;
    }

    $today = date('Y-m-d');
    $loginDate = (string)($payload['login_date'] ?? '');
    $exp = (int)($payload['exp'] ?? 0);

    // Otomatis kadaluarsa bila sudah melewati jam 12 malam (ganti hari WIB)
    if ($loginDate !== $today || $exp <= time()) {
        return null;
    }

    return [
        'user'       => $payload['user'],
        'login_date' => $loginDate,
        'exp'        => $exp,
    ];
}

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Simpan sesi di folder privat proyek agar tidak ikut dibersihkan GC 24 menit di /tmp shared hosting
    $sessionDir = __DIR__ . '/../config/.sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0700, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        $htaccess = $sessionDir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }
        @ini_set('session.save_path', $sessionDir);
    }

    $ttlUntilMidnight = max(60, getNextMidnightTimestamp() - time());
    @ini_set('session.gc_maxlifetime', '86400');
    @ini_set('session.cookie_lifetime', (string)$ttlUntilMidnight);

    session_set_cookie_params([
        'lifetime' => $ttlUntilMidnight,
        'path'     => '/',
        'secure'   => authIsHttpsRequest(),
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

$GLOBALS['__auth_expired_midnight'] = false;

function getCurrentUser(): ?array
{
    startSecureSession();

    $today = date('Y-m-d');
    $now = time();

    if (!empty($_SESSION['auth_user']) && is_array($_SESSION['auth_user'])) {
        $loginDate = (string)($_SESSION['auth_login_date'] ?? '');
        $expiresAt = (int)($_SESSION['auth_expires_at'] ?? 0);

        // Migrasi halus sesi lama yang belum menyimpan tanggal login
        if ($loginDate === '' || $expiresAt === 0) {
            $loginDate = $today;
            $expiresAt = getNextMidnightTimestamp();
            $_SESSION['auth_login_date'] = $loginDate;
            $_SESSION['auth_expires_at'] = $expiresAt;
            issueAuthCookie($_SESSION['auth_user'], $loginDate, $expiresAt);
        }

        // Logout otomatis jika sudah melewati jam 12 malam (00:00 WIB)
        if ($loginDate !== $today || $now >= $expiresAt) {
            $GLOBALS['__auth_expired_midnight'] = true;
            clearAuthSession();
            return null;
        }

        $user = $_SESSION['auth_user'];
        $user['login_date'] = $loginDate;
        $user['session_expires_at'] = $expiresAt;
        return $user;
    }

    // Jika sesi PHP terhapus di siang hari (mis. idle/restart browser HP), pulihkan dari cookie bertanda tangan
    $cookieAuth = readValidAuthCookie();
    if ($cookieAuth !== null) {
        $_SESSION['auth_user'] = $cookieAuth['user'];
        $_SESSION['auth_login_date'] = $cookieAuth['login_date'];
        $_SESSION['auth_expires_at'] = $cookieAuth['exp'];
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        $user = $cookieAuth['user'];
        $user['login_date'] = $cookieAuth['login_date'];
        $user['session_expires_at'] = $cookieAuth['exp'];
        return $user;
    }

    // Jika cookie ada tetapi sudah lewat tengah malam, bersihkan
    if (!empty($_COOKIE[AUTH_COOKIE_NAME])) {
        $GLOBALS['__auth_expired_midnight'] = true;
        clearAuthCookie();
    }

    return null;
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

    $today = date('Y-m-d');
    $expiresAt = getNextMidnightTimestamp();

    $authUser = [
        'id'           => (int)$userRow['id'],
        'username'     => (string)$userRow['username'],
        'nama_lengkap' => (string)$userRow['nama_lengkap'],
        'role'         => (string)$userRow['role'],
        'nama_sales'   => $userRow['nama_sales'] !== null ? (string)$userRow['nama_sales'] : null,
    ];

    $_SESSION['auth_user'] = $authUser;
    $_SESSION['auth_login_date'] = $today;
    $_SESSION['auth_expires_at'] = $expiresAt;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    // Perbarui masa berlaku cookie sesi PHP & cookie autentikasi persisten tepat sampai jam 00:00 WIB
    if (!headers_sent()) {
        setcookie(session_name(), session_id(), [
            'expires'  => $expiresAt,
            'path'     => '/',
            'secure'   => authIsHttpsRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    issueAuthCookie($authUser, $today, $expiresAt);
}

function refreshAuthUserSession(array $updatedFields): void
{
    startSecureSession();
    if (empty($_SESSION['auth_user']) || !is_array($_SESSION['auth_user'])) {
        return;
    }
    foreach (['nama_lengkap', 'nama_sales'] as $key) {
        if (array_key_exists($key, $updatedFields)) {
            $_SESSION['auth_user'][$key] = $updatedFields[$key];
        }
    }
    $loginDate = (string)($_SESSION['auth_login_date'] ?? date('Y-m-d'));
    $expiresAt = (int)($_SESSION['auth_expires_at'] ?? getNextMidnightTimestamp());
    issueAuthCookie($_SESSION['auth_user'], $loginDate, $expiresAt);
}

function clearAuthSession(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        startSecureSession();
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies') && !headers_sent()) {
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
    clearAuthCookie();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Wajib login untuk halaman HTML (redirect ke login.php jika belum login / lewat jam 12 malam).
 */
function requireAuthPage(): array
{
    $user = getCurrentUser();
    if ($user === null) {
        $suffix = !empty($GLOBALS['__auth_expired_midnight']) ? '?expired=1' : '';
        header('Location: login.php' . $suffix);
        exit;
    }
    return $user;
}

/**
 * Wajib login untuk endpoint JSON API (balas HTTP 401 jika belum login / lewat jam 12 malam).
 * Langsung lepaskan session lock agar request API lain tidak saling menunggu.
 */
function requireAuthApi(): array
{
    $user = getCurrentUser();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if ($user === null) {
        $isMidnight = !empty($GLOBALS['__auth_expired_midnight']);
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success'    => false,
            'error_type' => $isMidnight ? 'midnight_expired' : 'unauthorized',
            'message'    => $isMidnight
                ? 'Sesi login telah berakhir otomatis karena melewati jam 12 malam (00:00 WIB). Silakan login kembali.'
                : 'Sesi login telah berakhir. Silakan login kembali.',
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
