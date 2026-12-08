<?php
/**
 * Logout — Hapus sesi login & arahkan ke halaman login
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

clearAuthSession();
header('Location: login.php?logged_out=1');
exit;
