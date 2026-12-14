<?php
/**
 * CLI Cron Job Script — Update Otomatis Report Store Manager (ERP Finance -> Report Kasir)
 *
 * Jadwal cPanel Cron Job: Setiap hari jam 22:00 WIB
 *   0 22 * * * /usr/local/bin/php -q /home/klacomputerkeff9/public_html/cron/sync_store_manager_report.php >/dev/null 2>&1
 *
 * Catatan:
 *   - Tanpa argumen: menarik Report Kasir hari ini (WIB), filter Cabang aktif & Status Penjualan Offline,
 *     lalu menambahkan/memperbarui sheet bernama angka tanggal hari ini (1..31) pada workbook bulanan di folder `report/`.
 *   - Dengan argumen tanggal opsional: php cron/sync_store_manager_report.php 2026-12-14
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: CLI only.');
}

require_once __DIR__ . '/../includes/erp_store_manager_sync.php';

$targetDate = null;
if (isset($argv[1]) && trim((string)$argv[1]) !== '') {
    $targetDate = trim((string)$argv[1]);
}

try {
    $res = smrSyncReportKasirForDate($targetDate, [
        'trigger' => $targetDate !== null ? 'cron_cli_date' : 'cron_2200',
    ]);

    echo sprintf(
        "[%s] SMR OK | date=%s | cabang=%s | file=%s | sheet=%s (%s) | total_sheets=%d | rows=%d\n",
        $res['synced_at'],
        $res['date'],
        $res['kode_cabang'],
        $res['file_name'],
        $res['sheet_name'],
        $res['action'],
        $res['total_sheets'],
        $res['data_rows']
    );
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, sprintf("[%s] SMR ERROR | %s\n", date('Y-m-d H:i:s'), $e->getMessage()));
    exit(1);
}
