<?php
/**
 * REST API Khusus Penjualan LSI (Laptop Second Indonesia) — KLA Computer Kediri
 * Hak Akses: HANYA Super Admin (requireSuperAdminApi)
 * Input transaksi langsung tanpa nomor faktur, tersimpan terpisah di tabel `penjualan_lsi`.
 *
 * Endpoint:
 *   GET  ?action=list   -> Daftar transaksi LSI + KPI ringkasan + daftar opsi Nama Sales
 *   POST ?action=create -> Simpan transaksi LSI baru
 *   POST ?action=update -> Perbarui transaksi LSI
 *   POST ?action=delete -> Hapus transaksi LSI
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

function lsiJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function lsiReadBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return $_POST;
}

function lsiEnsureTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `penjualan_lsi` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `nama_sales` VARCHAR(150) NOT NULL,
          `tanggal_transaksi` DATE NOT NULL,
          `nama_barang` VARCHAR(255) NOT NULL,
          `qty` INT UNSIGNED NOT NULL DEFAULT 1,
          `jumlah` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `tier_harga` ENUM('Pricetag', 'Nett') NOT NULL DEFAULT 'Pricetag',
          `nama_customer` VARCHAR(150) NOT NULL,
          `no_whatsapp` VARCHAR(30) NOT NULL,
          `created_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_lsi_tanggal` (`tanggal_transaksi`),
          KEY `idx_lsi_sales` (`nama_sales`),
          KEY `idx_lsi_tier` (`tier_harga`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function lsiParseDate($raw): ?string
{
    $str = trim((string)($raw ?? ''));
    if ($str === '') {
        return null;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $str, $m)) {
        if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return $str;
        }
    }
    return null;
}

function lsiParseFinanceAmount($raw): ?float
{
    if ($raw === null) {
        return null;
    }
    if (is_int($raw) || is_float($raw)) {
        return $raw >= 0 ? round((float)$raw, 2) : null;
    }
    $str = trim((string)$raw);
    if ($str === '') {
        return null;
    }
    // Hapus awalan Rp, spasi, titik pemisah ribuan
    $clean = preg_replace('/[^0-9,.-]/', '', $str);
    if ($clean === null || $clean === '' || str_starts_with($clean, '-')) {
        return null;
    }
    // Format Indonesia: "4.500.000" atau "4.500.000,50"
    if (str_contains($clean, '.') && str_contains($clean, ',')) {
        if (strrpos($clean, ',') > strrpos($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }
    } elseif (str_contains($clean, '.')) {
        $parts = explode('.', $clean);
        if (count($parts) > 2 || strlen(end($parts)) === 3) {
            $clean = str_replace('.', '', $clean);
        }
    } elseif (str_contains($clean, ',')) {
        $parts = explode(',', $clean);
        if (count($parts) > 2 || strlen(end($parts)) === 3) {
            $clean = str_replace(',', '', $clean);
        } else {
            $clean = str_replace(',', '.', $clean);
        }
    }

    if (!is_numeric($clean)) {
        return null;
    }
    $val = (float)$clean;
    return $val >= 0 ? round($val, 2) : null;
}

function lsiNormalizeWhatsapp($raw): ?string
{
    $str = trim((string)($raw ?? ''));
    if ($str === '') {
        return null;
    }
    $digits = preg_replace('/\D+/', '', $str);
    if ($digits === null || $digits === '') {
        return null;
    }
    // Hilangkan awalan 62 atau 0 berulang agar konsisten diawali +62
    if (str_starts_with($digits, '62')) {
        $digits = substr($digits, 2);
    }
    $digits = ltrim($digits, '0');
    if (strlen($digits) < 8 || strlen($digits) > 15) {
        return null;
    }
    return '+62' . $digits;
}

function lsiValidatePayload(array $input): array
{
    $namaSales = trim((string)($input['nama_sales'] ?? ''));
    if ($namaSales === '' || mb_strlen($namaSales) > 150) {
        lsiJson(['success' => false, 'message' => 'Nama Sales wajib dipilih.'], 422);
    }

    $tanggalRaw = trim((string)($input['tanggal_transaksi'] ?? ''));
    $tanggal = $tanggalRaw === '' ? date('Y-m-d') : lsiParseDate($tanggalRaw);
    if ($tanggal === null) {
        lsiJson(['success' => false, 'message' => 'Format Tanggal Transaksi tidak valid (YYYY-MM-DD).'], 422);
    }

    $namaBarang = trim((string)($input['nama_barang'] ?? ''));
    if ($namaBarang === '' || mb_strlen($namaBarang) > 255) {
        lsiJson(['success' => false, 'message' => 'Nama Barang wajib diisi (maksimal 255 karakter).'], 422);
    }

    $qtyRaw = $input['qty'] ?? '';
    $qtyStr = is_scalar($qtyRaw) ? trim((string)$qtyRaw) : '';
    if ($qtyStr === '' || !preg_match('/^\d+$/', $qtyStr) || (int)$qtyStr < 1) {
        lsiJson(['success' => false, 'message' => 'Qty wajib diisi angka bulat minimal 1.'], 422);
    }
    $qty = (int)$qtyStr;

    $jumlah = lsiParseFinanceAmount($input['jumlah'] ?? null);
    if ($jumlah === null || $jumlah <= 0) {
        lsiJson(['success' => false, 'message' => 'Jumlah (Rp) wajib diisi nominal lebih dari 0.'], 422);
    }

    $tierHarga = trim((string)($input['tier_harga'] ?? ''));
    if (!in_array($tierHarga, ['Pricetag', 'Nett'], true)) {
        lsiJson(['success' => false, 'message' => 'Tier Harga wajib dipilih (Pricetag atau Nett).'], 422);
    }

    $namaCustomer = trim((string)($input['nama_customer'] ?? ''));
    if ($namaCustomer === '' || mb_strlen($namaCustomer) > 150) {
        lsiJson(['success' => false, 'message' => 'Nama Customer wajib diisi (maksimal 150 karakter).'], 422);
    }

    $noWhatsapp = lsiNormalizeWhatsapp($input['no_whatsapp'] ?? '');
    if ($noWhatsapp === null) {
        lsiJson(['success' => false, 'message' => 'No. WhatsApp wajib diisi nomor valid diawali +62 (minimal 8 digit setelah +62).'], 422);
    }

    return [
        'nama_sales'        => $namaSales,
        'tanggal_transaksi' => $tanggal,
        'nama_barang'       => $namaBarang,
        'qty'               => $qty,
        'jumlah'            => $jumlah,
        'tier_harga'        => $tierHarga,
        'nama_customer'     => $namaCustomer,
        'no_whatsapp'       => $noWhatsapp,
    ];
}

function lsiFetchSalesOptions(PDO $pdo): array
{
    $names = [];
    $queries = [
        "SELECT DISTINCT TRIM(nama_sales) AS nm FROM penjualan WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
        "SELECT DISTINCT TRIM(COALESCE(NULLIF(nama_sales, ''), nama_lengkap)) AS nm FROM users WHERE role = 'sales' AND is_active = 1",
        "SELECT DISTINCT TRIM(nama_sales) AS nm FROM target_sales WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
        "SELECT DISTINCT TRIM(nama_sales) AS nm FROM penjualan_lsi WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
    ];
    foreach ($queries as $sql) {
        try {
            foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $nm) {
                $clean = trim((string)$nm);
                if ($clean !== '') {
                    $names[$clean] = $clean;
                }
            }
        } catch (Throwable $e) {
            // Abaikan jika salah satu tabel pendukung belum terisi
        }
    }
    $list = array_values($names);
    natcasesort($list);
    return array_values($list);
}

$currentUser = requireSuperAdminApi();
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

try {
    $pdo = getDbConnection();
    lsiEnsureTable($pdo);

    switch ($action) {
        case 'list': {
            $whereParts = ['1=1'];
            $params = [];

            $dateFrom = lsiParseDate($_GET['date_from'] ?? '');
            $dateTo = lsiParseDate($_GET['date_to'] ?? '');
            $sales = trim((string)($_GET['sales'] ?? 'ALL'));
            $tier = trim((string)($_GET['tier_harga'] ?? 'ALL'));
            $search = trim((string)($_GET['search'] ?? ''));

            if ($dateFrom !== null) {
                $whereParts[] = 'tanggal_transaksi >= :date_from';
                $params[':date_from'] = $dateFrom;
            }
            if ($dateTo !== null) {
                $whereParts[] = 'tanggal_transaksi <= :date_to';
                $params[':date_to'] = $dateTo;
            }
            if ($sales !== '' && $sales !== 'ALL') {
                $whereParts[] = 'nama_sales = :sales';
                $params[':sales'] = $sales;
            }
            if (in_array($tier, ['Pricetag', 'Nett'], true)) {
                $whereParts[] = 'tier_harga = :tier_harga';
                $params[':tier_harga'] = $tier;
            }
            if ($search !== '') {
                $whereParts[] = '(nama_barang LIKE :q1 OR nama_customer LIKE :q2 OR nama_sales LIKE :q3 OR no_whatsapp LIKE :q4)';
                $like = '%' . $search . '%';
                $params[':q1'] = $like;
                $params[':q2'] = $like;
                $params[':q3'] = $like;
                $params[':q4'] = $like;
            }

            $whereSql = implode(' AND ', $whereParts);

            // KPI Ringkasan
            $kpiStmt = $pdo->prepare("
                SELECT
                    COUNT(*) AS total_transaksi,
                    COALESCE(SUM(qty), 0) AS total_qty,
                    COALESCE(SUM(jumlah), 0) AS total_jumlah,
                    COALESCE(SUM(CASE WHEN tier_harga = 'Pricetag' THEN qty ELSE 0 END), 0) AS pricetag_qty,
                    COALESCE(SUM(CASE WHEN tier_harga = 'Pricetag' THEN jumlah ELSE 0 END), 0) AS pricetag_jumlah,
                    COALESCE(SUM(CASE WHEN tier_harga = 'Nett' THEN qty ELSE 0 END), 0) AS nett_qty,
                    COALESCE(SUM(CASE WHEN tier_harga = 'Nett' THEN jumlah ELSE 0 END), 0) AS nett_jumlah
                FROM penjualan_lsi
                WHERE {$whereSql}
            ");
            $kpiStmt->execute($params);
            $kpiRow = $kpiStmt->fetch() ?: [];

            // Ringkasan Hari Ini (Revenue LSI Hari Ini & Unit LSI Terjual Hari Ini)
            $todayDate = date('Y-m-d');
            $todayConds = ['tanggal_transaksi = :today_date'];
            $todayParams = [':today_date' => $todayDate];
            if ($sales !== '' && $sales !== 'ALL') {
                $todayConds[] = 'nama_sales = :today_sales';
                $todayParams[':today_sales'] = $sales;
            }
            $todayStmt = $pdo->prepare("
                SELECT
                    COUNT(*) AS today_transaksi,
                    COALESCE(SUM(qty), 0) AS today_unit,
                    COALESCE(SUM(jumlah), 0) AS today_revenue,
                    COALESCE(SUM(CASE WHEN tier_harga = 'Pricetag' THEN qty ELSE 0 END), 0) AS today_pricetag_qty,
                    COALESCE(SUM(CASE WHEN tier_harga = 'Nett' THEN qty ELSE 0 END), 0) AS today_nett_qty
                FROM penjualan_lsi
                WHERE " . implode(' AND ', $todayConds) . "
            ");
            $todayStmt->execute($todayParams);
            $todayRow = $todayStmt->fetch() ?: [];

            $totalRows = (int)($kpiRow['total_transaksi'] ?? 0);
            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = min(100, max(5, (int)($_GET['per_page'] ?? 20)));
            $totalPages = max(1, (int)ceil($totalRows / $perPage));
            if ($page > $totalPages) {
                $page = $totalPages;
            }
            $offset = ($page - 1) * $perPage;

            $allowedSort = ['tanggal_transaksi', 'nama_sales', 'nama_barang', 'qty', 'jumlah', 'tier_harga', 'nama_customer', 'id'];
            $sortBy = in_array($_GET['sort_by'] ?? '', $allowedSort, true) ? $_GET['sort_by'] : 'tanggal_transaksi';
            $sortDir = strtoupper((string)($_GET['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

            $dataStmt = $pdo->prepare("
                SELECT id, nama_sales, tanggal_transaksi, nama_barang, qty, jumlah, tier_harga, nama_customer, no_whatsapp, created_by, created_at
                FROM penjualan_lsi
                WHERE {$whereSql}
                ORDER BY {$sortBy} {$sortDir}, id DESC
                LIMIT :limit OFFSET :offset
            ");
            foreach ($params as $k => $v) {
                $dataStmt->bindValue($k, $v);
            }
            $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $dataStmt->execute();
            $rows = $dataStmt->fetchAll();

            $formattedRows = array_map(static function (array $r): array {
                return [
                    'id'                => (int)$r['id'],
                    'nama_sales'        => (string)$r['nama_sales'],
                    'tanggal_transaksi' => (string)$r['tanggal_transaksi'],
                    'nama_barang'       => (string)$r['nama_barang'],
                    'qty'               => (int)$r['qty'],
                    'jumlah'            => (float)$r['jumlah'],
                    'tier_harga'        => (string)$r['tier_harga'],
                    'nama_customer'     => (string)$r['nama_customer'],
                    'no_whatsapp'       => (string)$r['no_whatsapp'],
                    'created_by'        => $r['created_by'],
                    'created_at'        => $r['created_at'],
                ];
            }, $rows);

            lsiJson([
                'success' => true,
                'kpi'     => [
                    'total_transaksi'    => $totalRows,
                    'total_qty'          => (int)($kpiRow['total_qty'] ?? 0),
                    'total_jumlah'       => (float)($kpiRow['total_jumlah'] ?? 0),
                    'pricetag_qty'       => (int)($kpiRow['pricetag_qty'] ?? 0),
                    'pricetag_jumlah'    => (float)($kpiRow['pricetag_jumlah'] ?? 0),
                    'nett_qty'           => (int)($kpiRow['nett_qty'] ?? 0),
                    'nett_jumlah'        => (float)($kpiRow['nett_jumlah'] ?? 0),
                    'today_date'         => $todayDate,
                    'today_transaksi'    => (int)($todayRow['today_transaksi'] ?? 0),
                    'today_unit'         => (int)($todayRow['today_unit'] ?? 0),
                    'today_revenue'      => (float)($todayRow['today_revenue'] ?? 0),
                    'today_pricetag_qty' => (int)($todayRow['today_pricetag_qty'] ?? 0),
                    'today_nett_qty'     => (int)($todayRow['today_nett_qty'] ?? 0),
                ],
                'sales_options' => lsiFetchSalesOptions($pdo),
                'data'          => $formattedRows,
                'pagination'    => [
                    'page'        => $page,
                    'per_page'    => $perPage,
                    'total'       => $totalRows,
                    'total_pages' => $totalPages,
                ],
            ]);
            break;
        }

        case 'create': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                lsiJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = lsiReadBody();
            $valid = lsiValidatePayload($input);

            $stmt = $pdo->prepare("
                INSERT INTO penjualan_lsi (
                    nama_sales, tanggal_transaksi, nama_barang, qty, jumlah, tier_harga, nama_customer, no_whatsapp, created_by
                ) VALUES (
                    :nama_sales, :tanggal_transaksi, :nama_barang, :qty, :jumlah, :tier_harga, :nama_customer, :no_whatsapp, :created_by
                )
            ");
            $stmt->execute([
                ':nama_sales'        => $valid['nama_sales'],
                ':tanggal_transaksi' => $valid['tanggal_transaksi'],
                ':nama_barang'       => $valid['nama_barang'],
                ':qty'               => $valid['qty'],
                ':jumlah'            => $valid['jumlah'],
                ':tier_harga'        => $valid['tier_harga'],
                ':nama_customer'     => $valid['nama_customer'],
                ':no_whatsapp'       => $valid['no_whatsapp'],
                ':created_by'        => (string)($currentUser['username'] ?? 'super_admin'),
            ]);

            lsiJson([
                'success' => true,
                'message' => 'Transaksi Penjualan LSI berhasil disimpan.',
                'id'      => (int)$pdo->lastInsertId(),
            ], 201);
            break;
        }

        case 'update': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                lsiJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = lsiReadBody();
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                lsiJson(['success' => false, 'message' => 'ID transaksi LSI tidak valid.'], 422);
            }
            $valid = lsiValidatePayload($input);

            $stmt = $pdo->prepare("
                UPDATE penjualan_lsi
                SET nama_sales = :nama_sales,
                    tanggal_transaksi = :tanggal_transaksi,
                    nama_barang = :nama_barang,
                    qty = :qty,
                    jumlah = :jumlah,
                    tier_harga = :tier_harga,
                    nama_customer = :nama_customer,
                    no_whatsapp = :no_whatsapp
                WHERE id = :id
            ");
            $stmt->execute([
                ':nama_sales'        => $valid['nama_sales'],
                ':tanggal_transaksi' => $valid['tanggal_transaksi'],
                ':nama_barang'       => $valid['nama_barang'],
                ':qty'               => $valid['qty'],
                ':jumlah'            => $valid['jumlah'],
                ':tier_harga'        => $valid['tier_harga'],
                ':nama_customer'     => $valid['nama_customer'],
                ':no_whatsapp'       => $valid['no_whatsapp'],
                ':id'                => $id,
            ]);

            if ($stmt->rowCount() === 0) {
                $exists = $pdo->prepare('SELECT id FROM penjualan_lsi WHERE id = :id LIMIT 1');
                $exists->execute([':id' => $id]);
                if ($exists->fetchColumn() === false) {
                    lsiJson(['success' => false, 'message' => 'Data transaksi LSI tidak ditemukan.'], 404);
                }
            }

            lsiJson([
                'success' => true,
                'message' => 'Transaksi Penjualan LSI berhasil diperbarui.',
            ]);
            break;
        }

        case 'delete': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                lsiJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = lsiReadBody();
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                lsiJson(['success' => false, 'message' => 'ID transaksi LSI tidak valid.'], 422);
            }

            $stmt = $pdo->prepare('DELETE FROM penjualan_lsi WHERE id = :id');
            $stmt->execute([':id' => $id]);

            if ($stmt->rowCount() === 0) {
                lsiJson(['success' => false, 'message' => 'Data transaksi LSI tidak ditemukan.'], 404);
            }

            lsiJson([
                'success' => true,
                'message' => 'Transaksi Penjualan LSI berhasil dihapus.',
            ]);
            break;
        }

        default:
            lsiJson(['success' => false, 'message' => 'Aksi API tidak dikenal.'], 400);
    }
} catch (Throwable $e) {
    lsiJson([
        'success' => false,
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage(),
    ], 500);
}
