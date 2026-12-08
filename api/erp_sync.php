<?php
/**
 * REST API Sinkronisasi ERP KLA Computer (Khusus Super Admin)
 *   GET  ?action=status   -> Status konfigurasi ERP & riwayat sync terakhir
 *   POST ?action=sync_now -> Tarik & sinkronkan data bulan berjalan dari ERP sekarang juga
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/erp_sync.php';

$currentUser = requireSuperAdminApi();

function erpApiJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($method === 'POST' ? 'sync_now' : 'status');

try {
    $pdo = getDbConnection();
    $cfg = getErpConfig();

    if ($action === 'status' && $method === 'GET') {
        $last = $pdo->query("
            SELECT id, filename, sync_mode, date_from, date_to, total_faktur, rows_replaced, rows_inserted, total_omzet, created_at
            FROM import_logs
            WHERE sync_mode IN ('erp_auto', 'erp_manual')
            ORDER BY id DESC
            LIMIT 1
        ")->fetch();

        erpApiJson([
            'success'          => true,
            'configured'       => $cfg['configured'],
            'kode_cabang'      => $cfg['kode_cabang'],
            'kode_marketplace' => $cfg['kode_marketplace'],
            'last_sync'        => $last ?: null,
        ]);
    }

    if ($action === 'sync_now' && $method === 'POST') {
        $raw = file_get_contents('php://input');
        $body = ($raw && is_array($dec = json_decode($raw, true))) ? $dec : [];

        $res = erpSyncPenjualan($pdo, [
            'date_from' => trim((string)($body['date_from'] ?? '')),
            'date_to'   => trim((string)($body['date_to'] ?? '')),
            'trigger'   => 'erp_manual',
        ]);

        erpApiJson([
            'success' => true,
            'message' => $res['message'],
            'data'    => $res,
        ]);
    }

    erpApiJson(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
} catch (Throwable $e) {
    erpApiJson([
        'success' => false,
        'message' => $e->getMessage(),
    ], 500);
}
