<?php
/**
 * REST API Price List Cabang Kediri — KLA Computer Kediri
 * Sumber data: https://erp.kla.co.id/ (Dashboard -> Pricelist Barang -> Filter Cabang Kediri -> Export Price List)
 *
 * Endpoint:
 *   GET  ?action=list -> Daftar Price List tersimpan (filter kategori, brand, pencarian, paginasi)
 *                        Otomatis menarik dari ERP pada akses pertama jika tabel masih kosong.
 *   POST ?action=sync -> Tarik ulang data Price List terbaru dari ERP Cabang Kediri (Khusus Super Admin)
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/erp_pricelist_sync.php';

function plApiJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($method === 'POST' ? 'sync' : 'list');

if ($action === 'sync') {
    $currentUser = requireSuperAdminApi();
} else {
    $currentUser = requireAuthApi();
}

$isSuperAdmin = ($currentUser['role'] ?? '') === 'super_admin';

try {
    $pdo = getDbConnection();
    ensurePriceListTables($pdo);
    $cfg = getErpConfig();
    $cabang = $cfg['kode_cabang'] ?: 'C14';

    if ($action === 'sync') {
        if ($method !== 'POST') {
            plApiJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $res = erpSyncPriceList($pdo, [
            'kode_cabang' => $cabang,
            'synced_by'   => (string)($currentUser['username'] ?? 'super_admin'),
        ]);
        plApiJson([
            'success' => true,
            'message' => $res['message'],
            'data'    => $res,
        ]);
    }

    if ($action === 'list') {
        // Jika tabel masih kosong dan ERP sudah dikonfigurasi, otomatis tarik sekali agar langsung terisi
        $existingCount = (int)$pdo->query('SELECT COUNT(*) FROM price_list')->fetchColumn();
        $autoSyncError = null;
        if ($existingCount === 0 && $cfg['configured'] && ($_GET['auto_sync'] ?? '1') !== '0') {
            try {
                erpSyncPriceList($pdo, [
                    'kode_cabang' => $cabang,
                    'synced_by'   => 'auto_init',
                ]);
            } catch (Throwable $syncErr) {
                $autoSyncError = $syncErr->getMessage();
            }
        }

        $whereParts = ['kode_cabang = :cabang'];
        $params = [':cabang' => $cabang];

        $kategori = trim((string)($_GET['kategori'] ?? 'ALL'));
        $brand = trim((string)($_GET['brand'] ?? 'ALL'));
        $search = trim((string)($_GET['search'] ?? ''));
        $promoOnly = ($_GET['promo_only'] ?? '0') === '1';

        if ($kategori !== '' && $kategori !== 'ALL') {
            $whereParts[] = 'kategori = :kategori';
            $params[':kategori'] = $kategori;
        }
        if ($brand !== '' && $brand !== 'ALL') {
            $whereParts[] = 'brand = :brand';
            $params[':brand'] = $brand;
        }
        if ($promoOnly) {
            $whereParts[] = '(harga_h2_coret IS NOT NULL OR harga_h1_coret IS NOT NULL OR harga_hd_coret IS NOT NULL)';
        }
        if ($search !== '') {
            $whereParts[] = '(nama_barang LIKE :q1 OR spesifikasi LIKE :q2 OR brand LIKE :q3 OR kategori LIKE :q4 OR jenis LIKE :q5)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        $whereSql = implode(' AND ', $whereParts);

        // KPI sesuai filter
        $kpiStmt = $pdo->prepare("
            SELECT
                COUNT(*) AS total_items,
                COALESCE(SUM(stok), 0) AS total_stok,
                COUNT(DISTINCT kategori) AS total_kategori,
                COUNT(DISTINCT NULLIF(brand, '')) AS total_brand,
                SUM(CASE WHEN harga_h2_coret IS NOT NULL OR harga_h1_coret IS NOT NULL OR harga_hd_coret IS NOT NULL THEN 1 ELSE 0 END) AS promo_count,
                MAX(synced_at) AS synced_at
            FROM price_list
            WHERE {$whereSql}
        ");
        $kpiStmt->execute($params);
        $kpiRow = $kpiStmt->fetch() ?: [];

        $totalRows = (int)($kpiRow['total_items'] ?? 0);

        $perPageRaw = strtoupper(trim((string)($_GET['per_page'] ?? '50')));
        $showAll = ($perPageRaw === 'ALL');
        $perPage = $showAll ? max(1, $totalRows) : min(200, max(10, (int)$perPageRaw));
        $page = $showAll ? 1 : max(1, (int)($_GET['page'] ?? 1));
        $totalPages = $showAll ? 1 : max(1, (int)ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $allowedSort = ['urutan', 'kategori', 'brand', 'nama_barang', 'stok', 'harga_hd', 'harga_h1', 'harga_h2'];
        $sortBy = in_array($_GET['sort_by'] ?? '', $allowedSort, true) ? $_GET['sort_by'] : 'urutan';
        if (!$isSuperAdmin && $sortBy === 'harga_hd') {
            $sortBy = 'urutan';
        }
        $sortDir = strtoupper((string)($_GET['sort_dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

        $dataStmt = $pdo->prepare("
            SELECT id, urutan, kategori, brand, nama_barang, jenis, spesifikasi, stok,
                   harga_hd, harga_h1, harga_h2, harga_hd_coret, harga_h1_coret, harga_h2_coret, synced_at
            FROM price_list
            WHERE {$whereSql}
            ORDER BY {$sortBy} {$sortDir}, urutan ASC
            LIMIT :limit OFFSET :offset
        ");
        foreach ($params as $k => $v) {
            $dataStmt->bindValue($k, $v);
        }
        $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();
        $rows = $dataStmt->fetchAll();

        $formattedRows = array_map(static function (array $r) use ($isSuperAdmin): array {
            $item = [
                'id'             => (int)$r['id'],
                'urutan'         => (int)$r['urutan'],
                'kategori'       => (string)$r['kategori'],
                'brand'          => $r['brand'] !== null ? (string)$r['brand'] : '',
                'nama_barang'    => (string)$r['nama_barang'],
                'jenis'          => $r['jenis'] !== null ? (string)$r['jenis'] : '',
                'spesifikasi'    => $r['spesifikasi'] !== null ? (string)$r['spesifikasi'] : '',
                'stok'           => (int)$r['stok'],
                'harga_h1'       => (float)$r['harga_h1'],
                'harga_h2'       => (float)$r['harga_h2'],
                'harga_h1_coret' => $r['harga_h1_coret'] !== null ? (float)$r['harga_h1_coret'] : null,
                'harga_h2_coret' => $r['harga_h2_coret'] !== null ? (float)$r['harga_h2_coret'] : null,
                'synced_at'      => $r['synced_at'],
            ];
            if ($isSuperAdmin) {
                $item['harga_hd'] = (float)$r['harga_hd'];
                $item['harga_hd_coret'] = $r['harga_hd_coret'] !== null ? (float)$r['harga_hd_coret'] : null;
            }
            return $item;
        }, $rows);

        // Opsi dropdown kategori & brand dari keseluruhan price_list cabang
        $katStmt = $pdo->prepare("
            SELECT kategori
            FROM price_list
            WHERE kode_cabang = :cabang
            GROUP BY kategori
            ORDER BY MIN(urutan) ASC
        ");
        $katStmt->execute([':cabang' => $cabang]);
        $kategoriOptions = $katStmt->fetchAll(PDO::FETCH_COLUMN);

        $brandStmt = $pdo->prepare("
            SELECT DISTINCT brand
            FROM price_list
            WHERE kode_cabang = :cabang AND brand IS NOT NULL AND TRIM(brand) <> ''
            ORDER BY brand ASC
        ");
        $brandStmt->execute([':cabang' => $cabang]);
        $brandOptions = $brandStmt->fetchAll(PDO::FETCH_COLUMN);

        $lastLog = $pdo->query("
            SELECT kode_cabang, total_items, total_kategori, synced_by, created_at
            FROM price_list_sync_logs
            ORDER BY id DESC
            LIMIT 1
        ")->fetch() ?: null;

        plApiJson([
            'success'         => true,
            'kode_cabang'     => $cabang,
            'is_super_admin'  => $isSuperAdmin,
            'erp_configured'  => $cfg['configured'],
            'auto_sync_error' => $autoSyncError,
            'last_sync'       => $lastLog,
            'kpi'             => [
                'total_items'    => $totalRows,
                'total_stok'     => (int)($kpiRow['total_stok'] ?? 0),
                'total_kategori' => (int)($kpiRow['total_kategori'] ?? 0),
                'total_brand'    => (int)($kpiRow['total_brand'] ?? 0),
                'promo_count'    => (int)($kpiRow['promo_count'] ?? 0),
                'synced_at'      => $kpiRow['synced_at'] ?? ($lastLog['created_at'] ?? null),
            ],
            'filters'         => [
                'kategori' => $kategoriOptions,
                'brand'    => $brandOptions,
            ],
            'data'            => $formattedRows,
            'pagination'      => [
                'page'        => $page,
                'per_page'    => $showAll ? 'ALL' : $perPage,
                'total'       => $totalRows,
                'total_pages' => $totalPages,
            ],
        ]);
    }

    plApiJson(['success' => false, 'message' => 'Action API tidak dikenal.'], 400);
} catch (Throwable $e) {
    plApiJson([
        'success' => false,
        'message' => $e->getMessage(),
    ], 500);
}
