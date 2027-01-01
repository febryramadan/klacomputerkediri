<?php
/**
 * REST API Target Store — KLA Computer Kediri
 * Mengelola target bulanan store:
 *   - Revenue Store
 *   - Revenue Laptop
 *   - Revenue Aksesoris
 *   - Margin Store
 *   - Qty Laptop
 *
 * Endpoint:
 *   GET  ?action=get&bulan=M&tahun=Y -> Ambil target store periode terpilih + realisasi + riwayat semua periode
 *   POST ?action=save                -> Simpan / perbarui target store (Super Admin)
 *   POST ?action=delete              -> Hapus target store berdasarkan id (Super Admin)
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

function tsJson(array $payload, int $status = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function tsReadBody(): array
{
    $raw = (string)file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function tsEnsureTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `target_store` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `periode_bulan` TINYINT UNSIGNED NOT NULL,
          `periode_tahun` SMALLINT UNSIGNED NOT NULL,
          `revenue_store` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `revenue_laptop` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `revenue_aksesoris` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `margin_store` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `qty_laptop` INT NOT NULL DEFAULT 0,
          `updated_by` VARCHAR(100) DEFAULT NULL,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_target_store_periode` (`periode_bulan`, `periode_tahun`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function tsParseMoney($raw): float
{
    if (is_int($raw) || is_float($raw)) {
        return max(0.0, round((float)$raw, 2));
    }
    $clean = preg_replace('/[^0-9]/', '', (string)$raw);
    return $clean !== '' && $clean !== null ? max(0.0, (float)$clean) : 0.0;
}

function tsMonthNameId(int $m): string
{
    $map = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    return $map[$m] ?? ('Bulan ' . $m);
}

$action = trim((string)($_GET['action'] ?? 'get'));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET' && ($action === 'get' || $action === 'list')) {
    $currentUser = requireAuthApi();
} else {
    $currentUser = requireSuperAdminApi();
}

try {
    $pdo = getDbConnection();
    tsEnsureTable($pdo);

    if ($method === 'GET' && ($action === 'get' || $action === 'list')) {
        $bulan = (int)($_GET['bulan'] ?? date('n'));
        $tahun = (int)($_GET['tahun'] ?? date('Y'));
        if ($bulan < 1 || $bulan > 12) $bulan = (int)date('n');
        if ($tahun < 2020 || $tahun > 2100) $tahun = (int)date('Y');

        $branch = getBranchConfig();
        $defaultStoreTarget = (float)($branch['store_monthly_target'] ?? 2050000000);

        $st = $pdo->prepare('
            SELECT id, periode_bulan, periode_tahun, revenue_store, revenue_laptop,
                   revenue_aksesoris, margin_store, qty_laptop, updated_by, updated_at
            FROM target_store
            WHERE periode_bulan = :b AND periode_tahun = :y
            LIMIT 1
        ');
        $st->execute([':b' => $bulan, ':y' => $tahun]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        $target = [
            'id'                => $row ? (int)$row['id'] : null,
            'periode_bulan'     => $bulan,
            'periode_tahun'     => $tahun,
            'periode_label'     => tsMonthNameId($bulan) . ' ' . $tahun,
            'revenue_store'     => $row ? (float)$row['revenue_store'] : $defaultStoreTarget,
            'revenue_laptop'    => $row ? (float)$row['revenue_laptop'] : 0.0,
            'revenue_aksesoris' => $row ? (float)$row['revenue_aksesoris'] : 0.0,
            'margin_store'      => $row ? (float)$row['margin_store'] : 0.0,
            'qty_laptop'        => $row ? (int)$row['qty_laptop'] : 0,
            'updated_by'        => $row ? (string)($row['updated_by'] ?? '') : '',
            'updated_at'        => $row ? (string)($row['updated_at'] ?? '') : '',
            'is_configured'     => (bool)$row,
        ];

        // Hitung realisasi bulan terpilih dari penjualan + penjualan_lsi
        $dateStart = sprintf('%04d-%02d-01', $tahun, $bulan);
        $dateEnd = date('Y-m-t', strtotime($dateStart));
        $laptopCond = "(
            UPPER(COALESCE(kelompok, '')) LIKE 'LAP -%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%LAPTOP%'
            OR UPPER(COALESCE(kelompok, '')) LIKE 'TAB -%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%TABLET%'
            OR UPPER(COALESCE(kelompok, '')) LIKE 'PRO -%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%PROSESOR%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%PROCESSOR%'
            OR UPPER(COALESCE(kelompok, '')) LIKE 'PC -%'
            OR UPPER(COALESCE(kelompok, '')) LIKE 'AIO -%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%PC/AIO%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%ALL IN ONE%'
        )";

        $realStmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(jumlah), 0) AS rev_store,
                COALESCE(SUM(CASE WHEN {$laptopCond} THEN jumlah ELSE 0 END), 0) AS rev_laptop,
                COALESCE(SUM(CASE WHEN NOT {$laptopCond} THEN jumlah ELSE 0 END), 0) AS rev_aksesoris,
                COALESCE(SUM(CASE WHEN {$laptopCond} THEN qty ELSE 0 END), 0) AS qty_laptop
            FROM penjualan
            WHERE tanggal_transaksi BETWEEN :d1 AND :d2
        ");
        $realStmt->execute([':d1' => $dateStart, ':d2' => $dateEnd]);
        $real = $realStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $lsiRev = 0.0;
        $lsiQty = 0;
        try {
            $hasLsi = $pdo->query("SHOW TABLES LIKE 'penjualan_lsi'")->fetchColumn() !== false;
            if ($hasLsi) {
                $lsiStmt = $pdo->prepare('
                    SELECT COALESCE(SUM(jumlah), 0) AS rev, COALESCE(SUM(qty), 0) AS qty
                    FROM penjualan_lsi
                    WHERE tanggal_transaksi BETWEEN :d1 AND :d2
                ');
                $lsiStmt->execute([':d1' => $dateStart, ':d2' => $dateEnd]);
                $lr = $lsiStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $lsiRev = (float)($lr['rev'] ?? 0);
                $lsiQty = (int)($lr['qty'] ?? 0);
            }
        } catch (Throwable $e) {
            // Abaikan jika penjualan_lsi tidak ada
        }

        $realisasi = [
            'revenue_store'     => round((float)($real['rev_store'] ?? 0) + $lsiRev, 2),
            'revenue_laptop'    => round((float)($real['rev_laptop'] ?? 0) + $lsiRev, 2),
            'revenue_aksesoris' => round((float)($real['rev_aksesoris'] ?? 0), 2),
            'qty_laptop'        => (int)($real['qty_laptop'] ?? 0) + $lsiQty,
        ];

        $histStmt = $pdo->query('
            SELECT id, periode_bulan, periode_tahun, revenue_store, revenue_laptop,
                   revenue_aksesoris, margin_store, qty_laptop, updated_by, updated_at
            FROM target_store
            ORDER BY periode_tahun DESC, periode_bulan DESC
        ');
        $history = array_map(static function (array $h): array {
            $m = (int)$h['periode_bulan'];
            $y = (int)$h['periode_tahun'];
            return [
                'id'                => (int)$h['id'],
                'periode_bulan'     => $m,
                'periode_tahun'     => $y,
                'periode_label'     => tsMonthNameId($m) . ' ' . $y,
                'revenue_store'     => (float)$h['revenue_store'],
                'revenue_laptop'    => (float)$h['revenue_laptop'],
                'revenue_aksesoris' => (float)$h['revenue_aksesoris'],
                'margin_store'      => (float)$h['margin_store'],
                'qty_laptop'        => (int)$h['qty_laptop'],
                'updated_by'        => (string)($h['updated_by'] ?? ''),
                'updated_at'        => (string)($h['updated_at'] ?? ''),
            ];
        }, $histStmt->fetchAll(PDO::FETCH_ASSOC));

        tsJson([
            'success'   => true,
            'target'    => $target,
            'realisasi' => $realisasi,
            'history'   => $history,
        ]);
    }

    if ($method === 'POST' && $action === 'save') {
        $input = tsReadBody();
        $bulan = (int)($input['periode_bulan'] ?? date('n'));
        $tahun = (int)($input['periode_tahun'] ?? date('Y'));
        if ($bulan < 1 || $bulan > 12) {
            tsJson(['success' => false, 'message' => 'Periode bulan tidak valid (1-12).'], 422);
        }
        if ($tahun < 2020 || $tahun > 2100) {
            tsJson(['success' => false, 'message' => 'Periode tahun tidak valid.'], 422);
        }

        $revStore = tsParseMoney($input['revenue_store'] ?? 0);
        $revLaptop = tsParseMoney($input['revenue_laptop'] ?? 0);
        $revAksesoris = tsParseMoney($input['revenue_aksesoris'] ?? 0);
        $marginStore = tsParseMoney($input['margin_store'] ?? 0);
        $qtyLaptop = max(0, (int)preg_replace('/[^0-9]/', '', (string)($input['qty_laptop'] ?? '0')));

        if ($revStore <= 0 && ($revLaptop + $revAksesoris) > 0) {
            $revStore = $revLaptop + $revAksesoris;
        }
        if ($revStore <= 0) {
            tsJson(['success' => false, 'message' => 'Revenue Store wajib diisi lebih dari 0.'], 422);
        }
        if ($revLaptop <= 0) {
            $revLaptop = round($revStore * 0.92, 0);
        }
        if ($revAksesoris <= 0) {
            $revAksesoris = max(0.0, $revStore - $revLaptop);
        }
        if ($marginStore <= 0) {
            $marginStore = round($revStore * 0.12, 0);
        }

        $updBy = (string)($currentUser['username'] ?? 'admin');
        $stmt = $pdo->prepare('
            INSERT INTO target_store
                (periode_bulan, periode_tahun, revenue_store, revenue_laptop, revenue_aksesoris, margin_store, qty_laptop, updated_by)
            VALUES
                (:b, :y, :rs, :rl, :ra, :ms, :ql, :ub)
            ON DUPLICATE KEY UPDATE
                revenue_store = VALUES(revenue_store),
                revenue_laptop = VALUES(revenue_laptop),
                revenue_aksesoris = VALUES(revenue_aksesoris),
                margin_store = VALUES(margin_store),
                qty_laptop = VALUES(qty_laptop),
                updated_by = VALUES(updated_by)
        ');
        $stmt->execute([
            ':b'  => $bulan,
            ':y'  => $tahun,
            ':rs' => $revStore,
            ':rl' => $revLaptop,
            ':ra' => $revAksesoris,
            ':ms' => $marginStore,
            ':ql' => $qtyLaptop,
            ':ub' => $updBy,
        ]);

        tsJson([
            'success' => true,
            'message' => 'Target Store ' . tsMonthNameId($bulan) . ' ' . $tahun . ' berhasil disimpan dan disinkronkan ke Dashboard.',
        ]);
    }

    if ($method === 'POST' && $action === 'delete') {
        $input = tsReadBody();
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            tsJson(['success' => false, 'message' => 'ID Target Store tidak valid.'], 422);
        }
        $del = $pdo->prepare('DELETE FROM target_store WHERE id = :id');
        $del->execute([':id' => $id]);
        tsJson(['success' => true, 'message' => 'Data Target Store berhasil dihapus.']);
    }

    tsJson(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
} catch (Throwable $e) {
    tsJson(['success' => false, 'message' => 'Gagal memproses Target Store: ' . $e->getMessage()], 500);
}
