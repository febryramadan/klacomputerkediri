<?php
/**
 * Konfigurasi Terpusat Identitas Cabang — Sistem Informasi Store KLA Computer
 *
 * Untuk menyiapkan website bagi cabang baru, cukup salin:
 *   cabang-baru/config.local.example.php  -->  config/config.local.php
 * lalu ubah konstanta cabang (atau set melalui Environment Variables di hosting/Render/Railway).
 *
 * Jika tidak diatur di config.local.php / Environment Variables, nilai bawaan
 * tetap menggunakan Cabang Kediri (C14) sehingga instalasi utama tidak berubah.
 */

declare(strict_types=1);

if (is_readable(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

function branchReadString(string $constName, string $envName, string $default): string
{
    if (defined($constName)) {
        $v = trim((string)constant($constName));
        if ($v !== '') {
            return $v;
        }
    }
    $env = getenv($envName);
    if ($env !== false && trim((string)$env) !== '') {
        return trim((string)$env);
    }
    return $default;
}

function branchReadFloat(string $constName, string $envName, float $default): float
{
    $raw = null;
    if (defined($constName)) {
        $raw = constant($constName);
    } else {
        $env = getenv($envName);
        if ($env !== false && trim((string)$env) !== '') {
            $raw = $env;
        }
    }
    if ($raw === null) {
        return $default;
    }
    if (is_int($raw) || is_float($raw)) {
        return max(0.0, (float)$raw);
    }
    $digits = preg_replace('/[^\d.]/', '', (string)$raw);
    return ($digits !== null && $digits !== '' && is_numeric($digits))
        ? max(0.0, (float)$digits)
        : $default;
}

function branchReadBool(string $constName, string $envName, bool $default): bool
{
    if (defined($constName)) {
        return (bool)constant($constName);
    }
    $env = getenv($envName);
    if ($env !== false && trim((string)$env) !== '') {
        return in_array(strtolower(trim((string)$env)), ['1', 'true', 'yes', 'on'], true);
    }
    return $default;
}

function getBranchConfig(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $branchName = branchReadString('BRANCH_NAME', 'BRANCH_NAME', 'Kediri');
    $brandName = branchReadString('APP_BRAND_NAME', 'APP_BRAND_NAME', 'KLA Computer');
    $branchLabel = branchReadString('BRANCH_SHORT_LABEL', 'BRANCH_SHORT_LABEL', 'Cabang ' . $branchName);
    $fullName = branchReadString('APP_FULL_NAME', 'APP_FULL_NAME', $brandName . ' ' . $branchName);
    $systemTitle = branchReadString('APP_SYSTEM_TITLE', 'APP_SYSTEM_TITLE', 'Sistem Informasi Store ' . $fullName);
    $kodeCabang = branchReadString('ERP_KODE_CABANG', 'ERP_KODE_CABANG', 'C14');
    $kodeMarketplace = branchReadString('ERP_KODE_MARKETPLACE', 'ERP_KODE_MARKETPLACE', 'OFF');
    $storeTarget = branchReadFloat('STORE_MONTHLY_TARGET', 'STORE_MONTHLY_TARGET', 2050000000.0);
    $logoPath = branchReadString('BRANCH_LOGO_PATH', 'BRANCH_LOGO_PATH', 'assets/img/logo-kla-kediri-crop.png');
    $faviconPath = branchReadString('BRANCH_FAVICON_PATH', 'BRANCH_FAVICON_PATH', 'assets/img/favicon-kla.png');
    $footerCredit = branchReadString('APP_FOOTER_CREDIT', 'APP_FOOTER_CREDIT', 'Created by Febry Ramadan');

    // Jangan auto-seed CSV transaksi demo Kediri pada cabang baru kecuali diaktifkan eksplisit
    $isKediriDefault = strcasecmp($branchName, 'Kediri') === 0 && strcasecmp($kodeCabang, 'C14') === 0;
    $autoSeedDemoCsv = branchReadBool('AUTO_SEED_DEMO_CSV', 'AUTO_SEED_DEMO_CSV', $isKediriDefault);

    // Akun Super Admin awal saat tabel users masih kosong
    $adminUsername = branchReadString('DEFAULT_ADMIN_USERNAME', 'DEFAULT_ADMIN_USERNAME', 'febryramadan');
    $adminPassword = branchReadString('DEFAULT_ADMIN_PASSWORD', 'DEFAULT_ADMIN_PASSWORD', 'owner1995*');
    $adminFullName = branchReadString('DEFAULT_ADMIN_NAME', 'DEFAULT_ADMIN_NAME', 'Febry Ramadan');

    $cached = [
        'branch_name'            => $branchName,
        'branch_label'           => $branchLabel,
        'brand_name'             => $brandName,
        'full_name'              => $fullName,
        'system_title'           => $systemTitle,
        'kode_cabang'            => $kodeCabang,
        'kode_marketplace'       => $kodeMarketplace,
        'store_monthly_target'   => $storeTarget,
        'logo_path'              => $logoPath,
        'favicon_path'           => $faviconPath,
        'footer_credit'          => $footerCredit,
        'auto_seed_demo_csv'     => $autoSeedDemoCsv,
        'default_admin_username' => $adminUsername,
        'default_admin_password' => $adminPassword,
        'default_admin_name'     => $adminFullName,
    ];

    return $cached;
}

/**
 * Subset konfigurasi publik yang aman dikirim ke frontend (window.APP_CONFIG).
 */
function getBranchPublicConfig(): array
{
    $cfg = getBranchConfig();
    return [
        'branch_name'          => $cfg['branch_name'],
        'branch_label'         => $cfg['branch_label'],
        'brand_name'           => $cfg['brand_name'],
        'full_name'            => $cfg['full_name'],
        'system_title'         => $cfg['system_title'],
        'kode_cabang'          => $cfg['kode_cabang'],
        'kode_marketplace'     => $cfg['kode_marketplace'],
        'store_monthly_target' => $cfg['store_monthly_target'],
        'logo_path'            => $cfg['logo_path'],
    ];
}

function formatBranchIDR(float $amount): string
{
    return 'Rp ' . number_format((int)round($amount), 0, ',', '.');
}
