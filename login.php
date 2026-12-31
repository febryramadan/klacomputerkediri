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
                $errorMsg = 'Username atau password salah.';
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#03010E">
    <title>Login — <?= $systemTitleEsc ?></title>
    <link rel="icon" type="image/png" href="assets/img/favicon-kla.png?v=<?= filemtime(__DIR__ . '/assets/img/favicon-kla.png') ?>">
    <link rel="shortcut icon" href="favicon.ico?v=<?= filemtime(__DIR__ . '/favicon.ico') ?>">
    <link rel="apple-touch-icon" href="assets/img/favicon-kla.png?v=<?= filemtime(__DIR__ . '/assets/img/favicon-kla.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700;800&family=Urbanist:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/template_theme.css?v=<?= filemtime(__DIR__ . '/assets/css/template_theme.css') ?>">
</head>
<body class="cosmic-login-body">
    <!-- Latar Belakang Cosmic Purple & Gelombang -->
    <div class="cosmic-bg-layer" aria-hidden="true">
        <svg class="cosmic-bg-svg" viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <linearGradient id="bgSky" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#43107a"/>
                    <stop offset="48%" stop-color="#8b289f"/>
                    <stop offset="100%" stop-color="#190c3f"/>
                </linearGradient>
                <linearGradient id="bgPlanet" x1="0.2" y1="0" x2="0.8" y2="1">
                    <stop offset="0%" stop-color="#ffffff" stop-opacity="0.72"/>
                    <stop offset="55%" stop-color="#e392d5" stop-opacity="0.32"/>
                    <stop offset="100%" stop-color="#6b1d9b" stop-opacity="0.02"/>
                </linearGradient>
                <linearGradient id="bgWavePink" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#f068be"/>
                    <stop offset="100%" stop-color="#8b2397"/>
                </linearGradient>
                <linearGradient id="bgWaveDeep" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0%" stop-color="#5a1f98"/>
                    <stop offset="100%" stop-color="#190e3e"/>
                </linearGradient>
            </defs>

            <rect width="1440" height="900" fill="url(#bgSky)"/>

            <!-- Bintang-bintang latar -->
            <g fill="#ffffff">
                <circle cx="110" cy="128" r="3" opacity="0.85"/>
                <circle cx="230" cy="84" r="2" opacity="0.55"/>
                <circle cx="362" cy="88" r="2.5" opacity="0.8"/>
                <circle cx="102" cy="340" r="2.2" opacity="0.65"/>
                <circle cx="255" cy="245" r="3.2" opacity="0.9"/>
                <circle cx="315" cy="445" r="3" opacity="0.8"/>
                <circle cx="700" cy="52" r="2.4" opacity="0.75"/>
                <circle cx="868" cy="36" r="3.5" opacity="0.9"/>
                <circle cx="1095" cy="112" r="2" opacity="0.6"/>
                <circle cx="1162" cy="170" r="3" opacity="0.85"/>
                <circle cx="1325" cy="145" r="3.4" opacity="0.9"/>
                <circle cx="1220" cy="315" r="2.2" opacity="0.6"/>
                <circle cx="1365" cy="348" r="2.6" opacity="0.75"/>
                <circle cx="1115" cy="272" r="1.8" opacity="0.55"/>
            </g>

            <!-- Planet / Orb besar di sisi kiri belakang kartu -->
            <circle cx="430" cy="340" r="205" fill="url(#bgPlanet)"/>

            <!-- Gelombang pink-magenta -->
            <path d="M0,495 C230,490 420,580 700,565 C990,550 1190,415 1440,425 L1440,900 L0,900 Z" fill="url(#bgWavePink)"/>
            <!-- Gelombang ungu gelap -->
            <path d="M0,695 C270,610 530,660 820,625 C1070,595 1265,545 1440,590 L1440,900 L0,900 Z" fill="url(#bgWaveDeep)"/>
            <!-- Dasar navy malam -->
            <path d="M0,785 C380,760 720,810 1080,775 C1240,760 1350,748 1440,758 L1440,900 L0,900 Z" fill="#170d3b"/>
        </svg>
    </div>

    <!-- Ornamen Kecil Roket Ungu & Planet Mini (Referensi) -->
    <div class="cosmic-ornaments-layer" aria-hidden="true">
        <svg width="0" height="0" style="position:absolute" aria-hidden="true">
            <defs>
                <linearGradient id="rkBody" x1="0.1" y1="0" x2="0.9" y2="1">
                    <stop offset="0%" stop-color="#a855f7"/>
                    <stop offset="48%" stop-color="#6b21a8"/>
                    <stop offset="100%" stop-color="#3b0764"/>
                </linearGradient>
                <linearGradient id="rkFin" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0%" stop-color="#9333ea"/>
                    <stop offset="100%" stop-color="#3b0764"/>
                </linearGradient>
                <radialGradient id="rkWindow" cx="42%" cy="38%" r="58%">
                    <stop offset="0%" stop-color="#ffffff"/>
                    <stop offset="45%" stop-color="#7dd3fc"/>
                    <stop offset="82%" stop-color="#0284c7"/>
                    <stop offset="100%" stop-color="#0369a1"/>
                </radialGradient>
                <linearGradient id="rkFlameOuter" x1="0.5" y1="0" x2="0.5" y2="1">
                    <stop offset="0%" stop-color="#fde047"/>
                    <stop offset="55%" stop-color="#f97316"/>
                    <stop offset="100%" stop-color="#dc2626"/>
                </linearGradient>
                <linearGradient id="rkFlameInner" x1="0.5" y1="0" x2="0.5" y2="1">
                    <stop offset="0%" stop-color="#fef9c3"/>
                    <stop offset="65%" stop-color="#facc15"/>
                    <stop offset="100%" stop-color="#fb923c"/>
                </linearGradient>
                <radialGradient id="orbPurple" cx="35%" cy="30%" r="68%">
                    <stop offset="0%" stop-color="#d8b4fe"/>
                    <stop offset="55%" stop-color="#7e22ce"/>
                    <stop offset="100%" stop-color="#3b0764"/>
                </radialGradient>
                <radialGradient id="orbGold" cx="35%" cy="30%" r="68%">
                    <stop offset="0%" stop-color="#fef08a"/>
                    <stop offset="55%" stop-color="#f59e0b"/>
                    <stop offset="100%" stop-color="#c2410c"/>
                </radialGradient>
                <radialGradient id="orbCoral" cx="35%" cy="30%" r="68%">
                    <stop offset="0%" stop-color="#fda4af"/>
                    <stop offset="60%" stop-color="#e11d48"/>
                    <stop offset="100%" stop-color="#881337"/>
                </radialGradient>

                <g id="klaRocketSprite">
                    <!-- Sirip kanan & kiri -->
                    <path d="M27,66 C14,72 9,85 11,98 C19,93 26,88 32,86 Z" fill="url(#rkFin)"/>
                    <path d="M73,66 C86,72 91,85 89,98 C81,93 74,88 68,86 Z" fill="url(#rkFin)"/>
                    <!-- Sirip api samping kecil kuning-oranye -->
                    <path d="M27,82 C19,88 16,97 17,106 C24,101 30,96 34,91 Z" fill="url(#rkFlameOuter)"/>
                    <path d="M73,82 C81,88 84,97 83,106 C76,101 70,96 66,91 Z" fill="url(#rkFlameOuter)"/>
                    <!-- Api tengah berlapis -->
                    <path d="M36,89 C32,102 35,114 42,124 C45,117 47,125 50,132 C54,124 57,118 60,123 C66,113 68,101 64,89 Z" fill="url(#rkFlameOuter)"/>
                    <path d="M41,90 C39,100 41,109 46,116 C48,112 50,117 51,121 C54,115 56,110 58,113 C61,106 61,98 59,90 Z" fill="url(#rkFlameInner)"/>
                    <!-- Nozzle bawah -->
                    <path d="M36,85 L64,85 L61,93 L39,93 Z" fill="#2e1065"/>
                    <!-- Badan roket glossy -->
                    <path d="M50,6 C34,20 26,44 29,86 L71,86 C74,44 66,20 50,6 Z" fill="url(#rkBody)"/>
                    <!-- Highlight kilau kiri -->
                    <path d="M48,12 C37,24 32,45 34,82 L41,82 C39,48 43,27 50,15 Z" fill="#ffffff" opacity="0.16"/>
                    <!-- Bintang mini pada badan -->
                    <circle cx="38" cy="28" r="1.4" fill="#ffffff" opacity="0.75"/>
                    <circle cx="62" cy="64" r="1.2" fill="#ffffff" opacity="0.65"/>
                    <circle cx="36" cy="70" r="1.1" fill="#ffffff" opacity="0.6"/>
                    <!-- Jendela bulat bercahaya cyan -->
                    <circle cx="50" cy="44" r="14.5" fill="#2e1065"/>
                    <circle cx="50" cy="44" r="11.5" fill="url(#rkWindow)"/>
                    <ellipse cx="46.5" cy="40" rx="3.4" ry="2.2" transform="rotate(-25 46.5 40)" fill="#ffffff" opacity="0.82"/>
                </g>
            </defs>
        </svg>

        <!-- Roket kecil kiri atas -->
        <svg class="cosmic-ornament orn-rocket-left" viewBox="0 0 100 138">
            <use href="#klaRocketSprite"/>
        </svg>

        <!-- Roket kecil kanan tengah -->
        <svg class="cosmic-ornament orn-rocket-right" viewBox="0 0 100 138">
            <use href="#klaRocketSprite"/>
        </svg>

        <!-- Planet mini & titik kosmik dekoratif sisi kiri -->
        <svg class="cosmic-ornament orn-orb-1" viewBox="0 0 40 40"><circle cx="20" cy="20" r="17" fill="url(#orbPurple)"/></svg>
        <svg class="cosmic-ornament orn-orb-2" viewBox="0 0 30 30"><circle cx="15" cy="15" r="12" fill="url(#orbGold)"/></svg>
        <svg class="cosmic-ornament orn-orb-3" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="url(#orbCoral)"/></svg>

        <!-- Planet mini & titik kosmik dekoratif sisi kanan -->
        <svg class="cosmic-ornament orn-orb-4" viewBox="0 0 40 40"><circle cx="20" cy="20" r="16" fill="url(#orbPurple)"/></svg>
        <svg class="cosmic-ornament orn-orb-5" viewBox="0 0 28 28"><circle cx="14" cy="14" r="11" fill="url(#orbGold)"/></svg>
        <svg class="cosmic-ornament orn-orb-6" viewBox="0 0 20 20"><circle cx="10" cy="10" r="8" fill="url(#orbCoral)"/></svg>
    </div>

    <main class="cosmic-login-stage">
        <div class="cosmic-login-card">
            <!-- Bagian Atas: Banner Cosmic & Logo KLA Computer Kediri -->
            <div class="cosmic-hero">
                <svg class="cosmic-hero-svg" viewBox="0 0 460 250" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                    <defs>
                        <linearGradient id="heroSky" x1="0" y1="0" x2="0.1" y2="1">
                            <stop offset="0%" stop-color="#36095d"/>
                            <stop offset="52%" stop-color="#7c229b"/>
                            <stop offset="100%" stop-color="#c94ab0"/>
                        </linearGradient>
                        <linearGradient id="heroOrb" x1="0.2" y1="0" x2="0.8" y2="1">
                            <stop offset="0%" stop-color="#ffffff" stop-opacity="0.82"/>
                            <stop offset="55%" stop-color="#d88fd0" stop-opacity="0.34"/>
                            <stop offset="100%" stop-color="#6b1d9b" stop-opacity="0"/>
                        </linearGradient>
                        <linearGradient id="heroWave1" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#f26bc2" stop-opacity="0.92"/>
                            <stop offset="100%" stop-color="#7c2095" stop-opacity="0.95"/>
                        </linearGradient>
                        <linearGradient id="heroWave2" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#4e188a"/>
                            <stop offset="100%" stop-color="#210a4f"/>
                        </linearGradient>
                    </defs>
                    <rect width="460" height="250" fill="url(#heroSky)"/>
                    <g fill="#ffffff">
                        <circle cx="215" cy="24" r="1.5" opacity="0.8"/>
                        <circle cx="242" cy="48" r="1.8" opacity="0.65"/>
                        <circle cx="380" cy="34" r="2" opacity="0.85"/>
                        <circle cx="426" cy="22" r="1.6" opacity="0.7"/>
                        <circle cx="408" cy="78" r="1.4" opacity="0.6"/>
                        <circle cx="268" cy="96" r="1.5" opacity="0.7"/>
                    </g>
                    <circle cx="348" cy="84" r="56" fill="url(#heroOrb)"/>
                    <path d="M0,148 C115,168 205,198 315,165 C375,148 420,136 460,132 L460,250 L0,250 Z" fill="url(#heroWave1)"/>
                    <path d="M0,196 C110,224 225,180 335,176 C392,174 430,188 460,202 L460,250 L0,250 Z" fill="url(#heroWave2)"/>
                    <path d="M0,224 C150,214 310,236 460,220 L460,250 L0,250 Z" fill="#210a4f"/>
                </svg>

                <!-- Mini roket & titik ornamen di sudut kanan atas banner -->
                <svg class="cosmic-hero-rocket" viewBox="0 0 100 138" aria-hidden="true">
                    <use href="#klaRocketSprite"/>
                </svg>
                <span class="cosmic-hero-dot dot-gold" aria-hidden="true"></span>
                <span class="cosmic-hero-dot dot-coral" aria-hidden="true"></span>
                <span class="cosmic-hero-dot dot-purple" aria-hidden="true"></span>

                <div class="cosmic-hero-content">
                    <div class="kla-logo-badge">
                        <img src="<?= $logoPathEsc ?>" alt="Logo <?= $fullNameEsc ?>">
                    </div>
                    <span class="cosmic-welcome-kicker">WELCOME TO</span>
                    <h1 class="cosmic-welcome-title">Sistem Informasi Store<br><?= $fullNameEsc ?></h1>
                </div>
            </div>

            <!-- Bagian Bawah: Panel Putih Form Login -->
            <div class="cosmic-form-panel">
                <h2 class="cosmic-form-heading">USER LOGIN</h2>

                <?php if ($midnightExpiredNotice && $errorMsg === ''): ?>
                    <div class="cosmic-alert cosmic-alert-info">
                        Sesi login telah berakhir otomatis karena sudah melewati jam 12 malam (00:00 WIB). Silakan login kembali.
                    </div>
                <?php elseif ($loggedOutNotice && $errorMsg === ''): ?>
                    <div class="cosmic-alert cosmic-alert-info">
                        Anda telah berhasil keluar dari sistem.
                    </div>
                <?php endif; ?>

                <?php if ($errorMsg !== ''): ?>
                    <div class="cosmic-alert cosmic-alert-error">
                        <?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" class="cosmic-form" id="cosmicLoginForm" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="cosmic-pill-field">
                        <span class="cosmic-pill-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v1.2c0 .7.5 1.2 1.2 1.2h16.8c.7 0 1.2-.5 1.2-1.2v-1.2c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                        </span>
                        <input
                            type="text"
                            id="loginUsername"
                            name="username"
                            value="<?= htmlspecialchars($usernameVal, ENT_QUOTES, 'UTF-8') ?>"
                            placeholder="Username"
                            autocomplete="username"
                            required
                            autofocus
                        >
                    </div>

                    <div class="cosmic-pill-field">
                        <span class="cosmic-pill-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M18 10h-1V7A5 5 0 0 0 7 7v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2zm-9-3a3 3 0 0 1 6 0v3H9V7zm4 10.7V19h-2v-1.3a2 2 0 1 1 2 0z"/></svg>
                        </span>
                        <input
                            type="password"
                            id="loginPassword"
                            name="password"
                            placeholder="Password"
                            autocomplete="current-password"
                            required
                        >
                        <button type="button" class="cosmic-eye-btn" id="btnTogglePwd" aria-label="Tampilkan Password">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>

                    <div class="cosmic-form-meta">
                        <label class="cosmic-remember">
                            <input type="checkbox" id="chkRememberUser">
                            <span>Ingat username</span>
                        </label>
                        <span class="cosmic-help-note" title="Hubungi Super Admin untuk reset password">Lupa password?</span>
                    </div>

                    <button type="submit" class="cosmic-submit-btn">LOGIN</button>
                </form>
            </div>
        </div>

        <footer class="cosmic-login-footer">
            Created by Febry Ramadan
        </footer>
    </main>

    <script>
        (function () {
            const pwdInput = document.getElementById('loginPassword');
            const toggleBtn = document.getElementById('btnTogglePwd');
            const userInput = document.getElementById('loginUsername');
            const rememberChk = document.getElementById('chkRememberUser');
            const form = document.getElementById('cosmicLoginForm');
            const STORAGE_KEY = 'kla_saved_username';

            toggleBtn.addEventListener('click', function () {
                pwdInput.type = pwdInput.type === 'password' ? 'text' : 'password';
            });

            try {
                const saved = localStorage.getItem(STORAGE_KEY);
                if (saved && !userInput.value) {
                    userInput.value = saved;
                    rememberChk.checked = true;
                } else if (saved && userInput.value === saved) {
                    rememberChk.checked = true;
                }
                form.addEventListener('submit', function () {
                    if (rememberChk.checked && userInput.value.trim()) {
                        localStorage.setItem(STORAGE_KEY, userInput.value.trim());
                    } else {
                        localStorage.removeItem(STORAGE_KEY);
                    }
                });
            } catch (_) {}
        })();
    </script>
</body>
</html>
