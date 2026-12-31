<?php
/**
 * Halaman Login — Sistem Informasi Store KLA Computer Kediri
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

startSecureSession();

$existingUser = getCurrentUser();
if ($existingUser !== null) {
    $dest = ($existingUser['role'] ?? '') === 'super_admin' ? 'index.php' : 'sales.php';
    header('Location: ' . $dest);
    exit;
}

$errorMsg = '';
$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $usernameVal = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!verifyCsrfToken($csrf)) {
        $errorMsg = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } elseif ($usernameVal === '' || $password === '') {
        $errorMsg = 'Masukkan username dan password Anda.';
    } else {
        try {
            $pdo = getDbConnection();
            $stmt = $pdo->prepare('
                SELECT id, username, password_hash, nama_lengkap, role, nama_sales, is_active
                FROM users
                WHERE username = :username
                LIMIT 1
            ');
            $stmt->execute([':username' => $usernameVal]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, (string)$user['password_hash'])) {
                $errorMsg = 'Username atau password salah. Periksa lalu coba lagi.';
            } elseif ((int)$user['is_active'] !== 1) {
                $errorMsg = 'Akun Anda sedang dinonaktifkan. Hubungi Super Admin.';
            } else {
                $upd = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
                $upd->execute([':id' => $user['id']]);

                setAuthUser($user);
                $dest = ($user['role'] ?? '') === 'super_admin' ? 'index.php' : 'sales.php';
                header('Location: ' . $dest);
                exit;
            }
        } catch (PDOException $e) {
            $errorMsg = 'Gagal terhubung ke database MySQL (XAMPP). Pastikan service MySQL aktif di XAMPP Control Panel.';
        }
    }
}

$csrfToken = getCsrfToken();
$loggedOutNotice = isset($_GET['logged_out']);
$midnightExpiredNotice = isset($_GET['expired']);
$branch = getBranchConfig();
$fullNameEsc = htmlspecialchars($branch['full_name'], ENT_QUOTES, 'UTF-8');
$systemTitleEsc = htmlspecialchars($branch['system_title'], ENT_QUOTES, 'UTF-8');
$logoPathEsc = htmlspecialchars($branch['logo_path'], ENT_QUOTES, 'UTF-8');
$footerCreditEsc = htmlspecialchars($branch['footer_credit'], ENT_QUOTES, 'UTF-8');
$storeTargetEsc = htmlspecialchars(formatBranchIDR((float)($branch['store_monthly_target'] ?? 2050000000)), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#4F6BF0">
    <title>Masuk — <?= $systemTitleEsc ?></title>
    <link rel="icon" type="image/png" href="assets/img/favicon-kla.png?v=<?= filemtime(__DIR__ . '/assets/img/favicon-kla.png') ?>">
    <link rel="shortcut icon" href="favicon.ico?v=<?= filemtime(__DIR__ . '/favicon.ico') ?>">
    <link rel="apple-touch-icon" href="assets/img/favicon-kla.png?v=<?= filemtime(__DIR__ . '/assets/img/favicon-kla.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/glassmorphism_theme.css?v=<?= filemtime(__DIR__ . '/assets/css/glassmorphism_theme.css') ?>">
</head>
<body class="glass-login-body">
    <div class="glass-login-orb orb-a" aria-hidden="true"></div>
    <div class="glass-login-orb orb-b" aria-hidden="true"></div>

    <main class="glass-login-stage">
        <section class="glass-login-card glass" aria-label="Halaman masuk sistem">
            <!-- Panel Kiri: Gradasi Biru ke Violet + Pratinjau Kartu KPI Kaca -->
            <div class="glass-login-aside">
                <div>
                    <div class="glass-aside-badge">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
                        <span>Sistem Informasi Store</span>
                    </div>
                    <h1 class="glass-aside-title"><?= $fullNameEsc ?></h1>
                    <p class="glass-aside-desc">
                        Pantau omzet penjualan, pencapaian sales, stok aging, report SOA, dan CRM WhatsApp dalam satu dashboard terpadu.
                    </p>
                </div>

                <div class="glass-kpi-preview" aria-hidden="true">
                    <div class="glass-kpi-preview-head">
                        <span>Pratinjau Performa Store</span>
                        <span class="glass-kpi-preview-pill">Sinkron ERP</span>
                    </div>
                    <div class="glass-kpi-preview-grid">
                        <div class="glass-kpi-mini">
                            <span>Target Bulanan</span>
                            <strong><?= $storeTargetEsc ?></strong>
                        </div>
                        <div class="glass-kpi-mini">
                            <span>Modul Terpadu</span>
                            <strong>Sales &amp; CS</strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Panel Kanan: Form Masuk -->
            <div class="glass-login-form-panel">
                <div class="glass-login-brand">
                    <div class="glass-login-logo-box">
                        <img src="<?= $logoPathEsc ?>" alt="Logo <?= $fullNameEsc ?>">
                    </div>
                </div>

                <h2 class="glass-login-heading">Masuk ke akun</h2>
                <p class="glass-login-sub">Gunakan username dan password yang terdaftar.</p>

                <?php if ($midnightExpiredNotice && $errorMsg === ''): ?>
                    <div class="glass-login-alert is-info" role="status">
                        Sesi login telah berakhir otomatis karena sudah melewati jam 12 malam (00:00 WIB). Silakan masuk kembali.
                    </div>
                <?php elseif ($loggedOutNotice && $errorMsg === ''): ?>
                    <div class="glass-login-alert is-info" role="status">
                        Anda telah berhasil keluar dari sistem.
                    </div>
                <?php endif; ?>

                <?php if ($errorMsg !== ''): ?>
                    <div class="glass-login-alert is-error" role="alert">
                        <?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" class="glass-login-form" id="glassLoginForm" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="glass-field-group">
                        <label for="loginUsername" class="glass-field-label">Username</label>
                        <div class="glass-input-wrap">
                            <span class="glass-input-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            </span>
                            <input
                                type="text"
                                id="loginUsername"
                                name="username"
                                value="<?= htmlspecialchars($usernameVal, ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="Masukkan username"
                                autocomplete="username"
                                required
                                autofocus
                            >
                        </div>
                    </div>

                    <div class="glass-field-group">
                        <label for="loginPassword" class="glass-field-label">Password</label>
                        <div class="glass-input-wrap">
                            <span class="glass-input-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            </span>
                            <input
                                type="password"
                                id="loginPassword"
                                name="password"
                                placeholder="Masukkan password"
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="glass-eye-btn" id="btnTogglePwd" aria-label="Tampilkan password">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="glass-login-meta">
                        <label class="glass-remember">
                            <input type="checkbox" id="chkRememberUser">
                            <span>Ingat saya</span>
                        </label>
                        <span class="glass-forgot" title="Hubungi Super Admin untuk reset password">Lupa password?</span>
                    </div>

                    <button type="submit" class="glass-submit-btn" id="btnLoginSubmit">Masuk</button>
                </form>
            </div>
        </section>

        <footer class="glass-login-footer">
            <?= $footerCreditEsc ?>
        </footer>
    </main>

    <script>
        (function () {
            const pwdInput = document.getElementById('loginPassword');
            const toggleBtn = document.getElementById('btnTogglePwd');
            const userInput = document.getElementById('loginUsername');
            const rememberChk = document.getElementById('chkRememberUser');
            const form = document.getElementById('glassLoginForm');
            const submitBtn = document.getElementById('btnLoginSubmit');
            const STORAGE_KEY = 'kla_saved_username';

            toggleBtn.addEventListener('click', function () {
                const isPwd = pwdInput.type === 'password';
                pwdInput.type = isPwd ? 'text' : 'password';
                toggleBtn.setAttribute('aria-label', isPwd ? 'Sembunyikan password' : 'Tampilkan password');
            });

            try {
                const saved = localStorage.getItem(STORAGE_KEY);
                if (saved && !userInput.value) {
                    userInput.value = saved;
                    rememberChk.checked = true;
                } else if (saved && userInput.value === saved) {
                    rememberChk.checked = true;
                }
            } catch (_) {}

            form.addEventListener('submit', function () {
                try {
                    if (rememberChk.checked && userInput.value.trim()) {
                        localStorage.setItem(STORAGE_KEY, userInput.value.trim());
                    } else {
                        localStorage.removeItem(STORAGE_KEY);
                    }
                } catch (_) {}
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Memeriksa...';
                }
            });
        })();
    </script>
</body>
</html>
