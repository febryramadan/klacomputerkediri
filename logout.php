<?php
/**
 * Logout — Hapus sesi login & arahkan ke halaman login
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

clearAuthSession();
$dest = isset($_GET['expired']) ? 'login.php?expired=1' : 'login.php?logged_out=1';
header('Location: ' . $dest);
exit;
