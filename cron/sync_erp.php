<?php
/**
 * CLI Cron Job Script — Sinkronisasi Otomatis ERP KLA Computer (Cabang Kediri · Offline)
 * Jadwal cPanel Cron Job: setiap 10 menit (Minute: every 10 min)
 * Perintah: /usr/local/bin/php -q /home/klacomputerkeff9/public_html/cron/sync_erp.php >/dev/null 2>&1
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

require_once __DIR__ . '/../includes/erp_sync.php';
require_once __DIR__ . '/../includes/erp_store_manager_sync.php';

$exitCode = 0;

try {
    $pdo = getDbConnection();
    $res = erpSyncPenjualan($pdo, [
        'date_from' => date('Y-m-01'),
        'date_to'   => date('Y-m-d'),
        'trigger'   => 'erp_auto',
    ]);

    echo sprintf(
        "[%s] OK | %s..%s | faktur=%d | replaced=%d | inserted=%d | omzet=%.0f\n",
        $res['synced_at'],
        $res['date_from'],
        $res['date_to'],
        $res['total_faktur'],
        $res['rows_replaced'],
        $res['rows_inserted'],
        $res['total_omzet']
    );
} catch (Throwable $e) {
    fwrite(STDERR, sprintf("[%s] ERROR | %s\n", date('Y-m-d H:i:s'), $e->getMessage()));
    $exitCode = 1;
}

// Otomatis sinkronkan Report Store Manager (ERP Finance -> Report Kasir Offline) sekali sehari saat >= 22:00 WIB
try {
    $smrAuto = smrMaybeAutoSyncDaily2200('cron_auto_2200', false);
    if (!empty($smrAuto['ran']) && !empty($smrAuto['result'])) {
        $r = $smrAuto['result'];
        echo sprintf(
            "[%s] SMR AUTO 22:00 OK | date=%s | file=%s | sheet=%s (%s) | total_sheets=%d | rows=%d\n",
            $r['synced_at'],
            $r['date'],
            $r['file_name'],
            $r['sheet_name'],
            $r['action'],
            $r['total_sheets'],
            $r['data_rows']
        );
    }
} catch (Throwable $e) {
    fwrite(STDERR, sprintf("[%s] SMR AUTO 22:00 ERROR | %s\n", date('Y-m-d H:i:s'), $e->getMessage()));
}

exit($exitCode);
