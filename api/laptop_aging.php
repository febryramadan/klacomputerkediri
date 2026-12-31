<?php
/**
 * REST API Khusus List Laptop Aging — KLA Computer Kediri
 * Hak Akses: HANYA Super Admin (requireSuperAdminApi)
 * Data disimpan terpisah di tabel `laptop_aging` & `laptop_aging_imports`
 * (tidak tergabung dengan tabel `penjualan` utama).
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/aging_sync.php';
require_once __DIR__ . '/../includes/aging_enrichment.php';

function agingJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function agingReadJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function agingParseDate($raw): ?string
{
    if ($raw === null) {
        return null;
    }
    if (is_int($raw) || is_float($raw) || (is_string($raw) && is_numeric(trim($raw)))) {
        $num = (float)$raw;
        if ($num >= 25000 && $num <= 80000) {
            $unix = (int)round(($num - 25569) * 86400);
            return gmdate('Y-m-d', $unix);
        }
    }

    $str = trim((string)$raw);
    if ($str === '' || $str === '-') {
        return null;
    }

    // YYYY-MM-DD
    if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', $str, $m)) {
        $y = (int)$m[1];
        $mo = (int)$m[2];
        $d = (int)$m[3];
        if (checkdate($mo, $d, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }

    // DD-MM-YYYY atau DD/MM/YYYY (termasuk typo 5 digit tahun seperti 27-04-20267 -> 2026)
    if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4,5})/', $str, $m)) {
        $d = (int)$m[1];
        $mo = (int)$m[2];
        $yStr = $m[3];
        if (strlen($yStr) > 4) {
            $yStr = substr($yStr, 0, 4);
        }
        $y = (int)$yStr;
        if ($y >= 2000 && $y <= 2100 && checkdate($mo, $d, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
    }

    return null;
}

function agingParsePrice($raw): float
{
    if ($raw === null || $raw === '') {
        return 0.0;
    }
    if (is_int($raw) || is_float($raw)) {
        return max(0.0, (float)$raw);
    }
    $str = trim((string)$raw);
    if ($str === '' || $str === '-') {
        return 0.0;
    }
    $clean = preg_replace('/[^0-9.,-]/', '', $str);
    if ($clean === '' || $clean === null) {
        return 0.0;
    }
    // Deteksi format Indonesia/US: "12,500,000" atau "12.500.000"
    if (substr_count($clean, ',') >= 1 && substr_count($clean, '.') === 0) {
        $parts = explode(',', $clean);
        if (strlen(end($parts)) === 3) {
            $clean = str_replace(',', '', $clean);
        } else {
            $clean = str_replace(',', '.', $clean);
        }
    } elseif (substr_count($clean, '.') >= 1 && substr_count($clean, ',') === 0) {
        $parts = explode('.', $clean);
        if (strlen(end($parts)) === 3) {
            $clean = str_replace('.', '', $clean);
        }
    } elseif (substr_count($clean, ',') >= 1 && substr_count($clean, '.') >= 1) {
        if (strrpos($clean, ',') > strrpos($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }
    }
    $val = (float)$clean;
    return $val > 0 ? round($val, 2) : 0.0;
}

function agingParseDays($raw): int
{
    if ($raw === null || $raw === '') {
        return 0;
    }
    if (is_int($raw) || is_float($raw)) {
        return max(0, (int)round($raw));
    }
    if (preg_match('/(\d+)/', (string)$raw, $m)) {
        return max(0, (int)$m[1]);
    }
    return 0;
}

function agingPeriodSortScore(string $periode): int
{
    $months = [
        'januari' => 1, 'jan' => 1, 'january' => 1,
        'februari' => 2, 'feb' => 2, 'february' => 2,
        'maret' => 3, 'mar' => 3, 'march' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'jun' => 6, 'june' => 6,
        'juli' => 7, 'jul' => 7, 'july' => 7,
        'agustus' => 8, 'agt' => 8, 'aug' => 8, 'august' => 8,
        'september' => 9, 'sep' => 9,
        'oktober' => 10, 'okt' => 10, 'oct' => 10, 'october' => 10,
        'november' => 11, 'nov' => 11,
        'desember' => 12, 'des' => 12, 'dec' => 12, 'december' => 12,
    ];
    $lower = mb_strtolower(trim($periode));
    $year = 0;
    $month = 0;
    if (preg_match('/(20\d{2})/', $lower, $ym)) {
        $year = (int)$ym[1];
    }
    foreach ($months as $name => $num) {
        if (str_contains($lower, $name)) {
            $month = $num;
            break;
        }
    }
    if ($year > 0) {
        return ($year * 100) + $month;
    }
    return 0;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($method === 'GET' ? 'list' : '');

// Hak akses:
// - GET list (lihat daftar & filter): semua user login (Super Admin & Sales)
// - Semua aksi tulis (upload Excel, edit, hapus): HANYA Super Admin
if ($method === 'GET' && ($action === '' || $action === 'list')) {
    $currentUser = requireAuthApi();
} else {
    $currentUser = requireSuperAdminApi();
}
$isSuperAdmin = ($currentUser['role'] ?? '') === 'super_admin';

try {
    $pdo = getDbConnection();
} catch (Throwable $e) {
    agingJson([
        'success' => false,
        'message' => 'Gagal terhubung ke database MySQL.',
        'details' => $e->getMessage(),
    ], 500);
}

// =========================================================================
// GET ?action=list : Ambil data tabel, ringkasan, filter & riwayat upload
// =========================================================================
if ($method === 'GET' && ($action === '' || $action === 'list')) {
    // Lengkapi otomatis Brand, Spesifikasi, dan Umur SN yang masih kosong dari kamus SKU / Price List / Excel Januari 2027
    enrichLaptopAgingMetadata($pdo);

    // Sinkronisasi otomatis status Terjual / Belum Terjual berdasarkan SN di data transaksi penjualan
    $snSyncInfo = syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);

    // Ambil daftar semua periode (sheet) yang ada
    $rawPeriods = $pdo->query("
        SELECT periode, COUNT(*) AS total_rows, MAX(updated_at) AS last_updated
        FROM laptop_aging
        GROUP BY periode
    ")->fetchAll();

    usort($rawPeriods, static function (array $a, array $b): int {
        $sa = agingPeriodSortScore((string)$a['periode']);
        $sb = agingPeriodSortScore((string)$b['periode']);
        if ($sa !== $sb) {
            return $sb <=> $sa;
        }
        return strcmp((string)$b['last_updated'], (string)$a['last_updated']);
    });

    $periods = array_map(static function (array $p): array {
        return [
            'periode'      => (string)$p['periode'],
            'total_rows'   => (int)$p['total_rows'],
            'last_updated' => (string)$p['last_updated'],
        ];
    }, $rawPeriods);

    $requestedPeriode = trim((string)($_GET['periode'] ?? ''));
    if (!$isSuperAdmin) {
        // User sales selalu melihat periode terbaru (filter Periode/Sheet khusus Super Admin)
        $activePeriode = !empty($periods) ? $periods[0]['periode'] : 'ALL';
    } elseif ($requestedPeriode === '' || $requestedPeriode === 'LATEST') {
        $activePeriode = !empty($periods) ? $periods[0]['periode'] : 'ALL';
    } else {
        $activePeriode = $requestedPeriode;
    }

    $brand  = trim((string)($_GET['brand'] ?? 'ALL'));
    $status = trim((string)($_GET['status'] ?? 'ALL'));
    $search = trim((string)($_GET['search'] ?? ''));

    // Daftar brand berdasarkan periode aktif
    $brandParams = [];
    $brandWhere = '';
    if ($activePeriode !== 'ALL' && $activePeriode !== '') {
        $brandWhere = 'WHERE periode = :periode';
        $brandParams[':periode'] = $activePeriode;
    }
    $brandStmt = $pdo->prepare("
        SELECT DISTINCT brand
        FROM laptop_aging
        {$brandWhere}
        ORDER BY brand ASC
    ");
    $brandStmt->execute($brandParams);
    $brands = array_values(array_filter(
        $brandStmt->fetchAll(PDO::FETCH_COLUMN),
        static fn($v) => trim((string)$v) !== ''
    ));

    // Bangun klausa WHERE utama
    $where = [];
    $params = [];

    if ($activePeriode !== 'ALL' && $activePeriode !== '') {
        $where[] = 'periode = :periode';
        $params[':periode'] = $activePeriode;
    }
    if ($brand !== '' && $brand !== 'ALL') {
        $where[] = 'brand = :brand';
        $params[':brand'] = $brand;
    }
    if ($status === 'available') {
        $where[] = "( (sales IS NULL OR TRIM(sales) = '') AND tanggal_terjual IS NULL )";
    } elseif ($status === 'sold') {
        $where[] = "( (sales IS NOT NULL AND TRIM(sales) <> '') OR tanggal_terjual IS NOT NULL )";
    } elseif ($status === 'priority') {
        $where[] = 'umur_hari >= 150';
    }
    if ($search !== '') {
        $where[] = '(nama_barang LIKE :q1 OR sn LIKE :q2 OR brand LIKE :q3 OR spesifikasi LIKE :q4 OR sales LIKE :q5 OR kategori LIKE :q6)';
        $like = '%' . $search . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
        $params[':q5'] = $like;
        $params[':q6'] = $like;
    }

    $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

    // Ringkasan KPI Aging (mengikuti filter aktif)
    $sumStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_unit,
            SUM(CASE WHEN (sales IS NULL OR TRIM(sales) = '') AND tanggal_terjual IS NULL THEN 1 ELSE 0 END) AS tersedia_unit,
            SUM(CASE WHEN (sales IS NOT NULL AND TRIM(sales) <> '') OR tanggal_terjual IS NOT NULL THEN 1 ELSE 0 END) AS terjual_unit,
            COALESCE(SUM(CASE WHEN (sales IS NULL OR TRIM(sales) = '') AND tanggal_terjual IS NULL THEN harga ELSE 0 END), 0) AS total_nilai_tersedia,
            COALESCE(SUM(harga), 0) AS total_nilai_semua,
            COALESCE(ROUND(AVG(umur_hari)), 0) AS avg_umur_hari,
            COALESCE(MAX(umur_hari), 0) AS max_umur_hari,
            SUM(CASE WHEN umur_hari >= 150 THEN 1 ELSE 0 END) AS prioritas_unit
        FROM laptop_aging
        {$whereSql}
    ");
    $sumStmt->execute($params);
    $sumRow = $sumStmt->fetch() ?: [];

    // Rekap per Brand
    $bbStmt = $pdo->prepare("
        SELECT
            COALESCE(NULLIF(TRIM(brand), ''), 'LAINNYA') AS brand,
            COUNT(*) AS total,
            SUM(CASE WHEN (sales IS NULL OR TRIM(sales) = '') AND tanggal_terjual IS NULL THEN 1 ELSE 0 END) AS tersedia,
            SUM(CASE WHEN (sales IS NOT NULL AND TRIM(sales) <> '') OR tanggal_terjual IS NOT NULL THEN 1 ELSE 0 END) AS terjual
        FROM laptop_aging
        {$whereSql}
        GROUP BY COALESCE(NULLIF(TRIM(brand), ''), 'LAINNYA')
        ORDER BY total DESC, brand ASC
    ");
    $bbStmt->execute($params);
    $brandBreakdown = array_map(static function (array $r): array {
        return [
            'brand'    => (string)$r['brand'],
            'total'    => (int)$r['total'],
            'tersedia' => (int)$r['tersedia'],
            'terjual'  => (int)$r['terjual'],
        ];
    }, $bbStmt->fetchAll());

    // Best Sell Out Aging: 1 nama sales dengan penjualan laptop aging terbanyak (mengikuti periode & brand aktif)
    $bestWhere = [
        "sales IS NOT NULL",
        "TRIM(sales) <> ''",
        "UPPER(TRIM(sales)) <> 'MARKETPLACE'",
    ];
    $bestParams = [];
    if ($activePeriode !== 'ALL' && $activePeriode !== '') {
        $bestWhere[] = 'periode = :b_periode';
        $bestParams[':b_periode'] = $activePeriode;
    }
    if ($brand !== '' && $brand !== 'ALL') {
        $bestWhere[] = 'brand = :b_brand';
        $bestParams[':b_brand'] = $brand;
    }
    $bestStmt = $pdo->prepare("
        SELECT
            TRIM(sales) AS nama_sales,
            COALESCE(harga, 0) AS harga,
            COALESCE(umur_hari, 0) AS umur_hari
        FROM laptop_aging
        WHERE " . implode(' AND ', $bestWhere) . "
    ");
    $bestStmt->execute($bestParams);
    $bestAgg = [];
    foreach ($bestStmt->fetchAll() as $bRow) {
        $rawSales = trim((string)($bRow['nama_sales'] ?? ''));
        $cleanSales = trim((string)preg_replace('/\s*-\s*promotor$/i', '', $rawSales));
        if ($cleanSales === '' || strtoupper($cleanSales) === 'MARKETPLACE') {
            continue;
        }
        $key = strtoupper($cleanSales);
        if (!isset($bestAgg[$key])) {
            $bestAgg[$key] = [
                'nama_sales'  => $cleanSales,
                'total_unit'  => 0,
                'total_nilai' => 0.0,
                'max_umur'    => 0,
            ];
        }
        $bestAgg[$key]['total_unit']++;
        $bestAgg[$key]['total_nilai'] += (float)$bRow['harga'];
        $bestAgg[$key]['max_umur'] = max($bestAgg[$key]['max_umur'], (int)$bRow['umur_hari']);
    }
    $bestSellOut = null;
    if (!empty($bestAgg)) {
        $bestList = array_values($bestAgg);
        usort($bestList, static function (array $a, array $b): int {
            if ($b['total_unit'] !== $a['total_unit']) {
                return $b['total_unit'] <=> $a['total_unit'];
            }
            if ($b['total_nilai'] !== $a['total_nilai']) {
                return $b['total_nilai'] <=> $a['total_nilai'];
            }
            if ($b['max_umur'] !== $a['max_umur']) {
                return $b['max_umur'] <=> $a['max_umur'];
            }
            return strnatcasecmp($a['nama_sales'], $b['nama_sales']);
        });
        $top = $bestList[0];
        $bestSellOut = [
            'nama_sales'  => $top['nama_sales'],
            'total_unit'  => $top['total_unit'],
            'total_nilai' => $top['total_nilai'],
        ];
    }

    // Sorting & Pagination
    $allowedSort = [
        'no_urut'         => 'no_urut',
        'nama_barang'     => 'nama_barang',
        'brand'           => 'brand',
        'umur_hari'       => 'umur_hari',
        'harga'           => 'harga',
        'tanggal_masuk'   => 'tanggal_masuk',
        'tanggal_terjual' => 'tanggal_terjual',
        'sales'           => 'sales',
    ];
    $sortByKey = (string)($_GET['sort_by'] ?? 'umur_hari');
    $sortCol = $allowedSort[$sortByKey] ?? 'umur_hari';
    $sortDir = strtoupper((string)($_GET['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPageRaw = (string)($_GET['per_page'] ?? '25');
    $totalRows = (int)($sumRow['total_unit'] ?? 0);

    if ($perPageRaw === 'ALL') {
        $perPage = max(1, $totalRows);
        $page = 1;
        $totalPages = 1;
        $offset = 0;
    } else {
        $perPage = max(5, min(200, (int)$perPageRaw));
        $totalPages = max(1, (int)ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
    }

    $dataStmt = $pdo->prepare("
        SELECT
            id, periode, no_urut, nama_barang, kategori, brand, sn,
            tanggal_masuk, umur_hari, umur_label, spesifikasi,
            sales, tanggal_terjual, harga, updated_at
        FROM laptop_aging
        {$whereSql}
        ORDER BY {$sortCol} {$sortDir}, id ASC
        LIMIT {$perPage} OFFSET {$offset}
    ");
    $dataStmt->execute($params);
    $priceMap = agingBuildPriceListPriceMap($pdo);
    $rows = array_map(static function (array $r) use ($priceMap): array {
        $isSold = (trim((string)($r['sales'] ?? '')) !== '') || !empty($r['tanggal_terjual']);
        $umurHari = (int)$r['umur_hari'];
        $namaBarang = (string)$r['nama_barang'];
        $brandStr = (string)($r['brand'] ?? '');
        $tiers = agingLookupPriceTiers($namaBarang, $brandStr, $priceMap);
        $rawHarga = (float)$r['harga'];
        $hargaH2 = $tiers['harga_h2'] > 0 ? $tiers['harga_h2'] : $rawHarga;
        return [
            'id'              => (int)$r['id'],
            'periode'         => (string)$r['periode'],
            'no_urut'         => $r['no_urut'] !== null ? (int)$r['no_urut'] : null,
            'nama_barang'     => $namaBarang,
            'kategori'        => (string)($r['kategori'] ?? 'Laptop'),
            'brand'           => $brandStr,
            'sn'              => (string)($r['sn'] ?? ''),
            'tanggal_masuk'   => $r['tanggal_masuk'],
            'umur_hari'       => $umurHari,
            'umur_label'      => (string)($r['umur_label'] ?: ($umurHari . ' Hari')),
            'is_prioritas'    => $umurHari >= 150,
            'spesifikasi'     => (string)($r['spesifikasi'] ?? ''),
            'sales'           => (string)($r['sales'] ?? ''),
            'tanggal_terjual' => $r['tanggal_terjual'],
            'harga'           => $hargaH2,
            'harga_hd'        => $tiers['harga_hd'],
            'harga_h1'        => $tiers['harga_h1'],
            'harga_h2'        => $hargaH2,
            'is_sold'         => $isSold,
            'updated_at'      => (string)$r['updated_at'],
        ];
    }, $dataStmt->fetchAll());

    $logs = $isSuperAdmin
        ? $pdo->query("
            SELECT id, filename, periode, sync_mode, rows_replaced, rows_inserted, uploaded_by, created_at
            FROM laptop_aging_imports
            ORDER BY id DESC
            LIMIT 8
        ")->fetchAll()
        : [];

    $salesOptions = [];
    if ($isSuperAdmin) {
        $optRows = $pdo->query("
            SELECT DISTINCT TRIM(sales) AS s FROM laptop_aging WHERE sales IS NOT NULL AND TRIM(sales) <> ''
            UNION
            SELECT DISTINCT TRIM(nama_sales) AS s FROM penjualan WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''
            UNION
            SELECT DISTINCT TRIM(nama_sales) AS s FROM users WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''
            ORDER BY s ASC
        ")->fetchAll(PDO::FETCH_COLUMN);
        $salesOptions = array_values(array_unique(array_filter(array_map('trim', $optRows), static fn($v) => $v !== '')));
        if (!in_array('MARKETPLACE', $salesOptions, true)) {
            $salesOptions[] = 'MARKETPLACE';
        }
    }

    agingJson([
        'success'        => true,
        'periods'        => $periods,
        'active_periode' => $activePeriode,
        'brands'         => $brands,
        'sales_options'  => $salesOptions,
        'summary'        => [
            'total_unit'           => (int)($sumRow['total_unit'] ?? 0),
            'tersedia_unit'        => (int)($sumRow['tersedia_unit'] ?? 0),
            'terjual_unit'         => (int)($sumRow['terjual_unit'] ?? 0),
            'total_nilai_tersedia' => (float)($sumRow['total_nilai_tersedia'] ?? 0),
            'total_nilai_semua'    => (float)($sumRow['total_nilai_semua'] ?? 0),
            'avg_umur_hari'        => (int)($sumRow['avg_umur_hari'] ?? 0),
            'max_umur_hari'        => (int)($sumRow['max_umur_hari'] ?? 0),
            'prioritas_unit'       => (int)($sumRow['prioritas_unit'] ?? 0),
            'brand_breakdown'      => $brandBreakdown,
            'best_sell_out'        => $bestSellOut,
        ],
        'rows'           => $rows,
        'pagination'     => [
            'page'       => $page,
            'per_page'   => $perPageRaw === 'ALL' ? 'ALL' : $perPage,
            'total_rows' => $totalRows,
            'total_pages'=> $totalPages,
        ],
        'recent_imports' => $logs,
    ]);
}

// =========================================================================
// POST ?action=sync_excel : Upload & Sinkronisasi Khusus Excel Laptop Aging
// =========================================================================
if ($method === 'POST' && $action === 'sync_excel') {
    $body = agingReadJsonBody();
    $filename = trim((string)($body['filename'] ?? 'laptop-aging.xlsx'));
    $mode = (string)($body['mode'] ?? 'replace_periode');
    $sheets = $body['sheets'] ?? [];

    if (!in_array($mode, ['replace_periode', 'upsert_sn', 'replace_all'], true)) {
        $mode = 'replace_periode';
    }
    if (!is_array($sheets) || empty($sheets)) {
        agingJson(['success' => false, 'message' => 'Tidak ada data sheet yang dikirim dari file Excel.'], 422);
    }

    $rowsReplaced = 0;
    $rowsInserted = 0;
    $rowsUpdated = 0;
    $importedPeriods = [];

    $insertStmt = $pdo->prepare("
        INSERT INTO laptop_aging
            (periode, no_urut, nama_barang, kategori, brand, sn, tanggal_masuk, umur_hari, umur_label, spesifikasi, sales, tanggal_terjual, harga)
        VALUES
            (:periode, :no_urut, :nama_barang, :kategori, :brand, :sn, :tanggal_masuk, :umur_hari, :umur_label, :spesifikasi, :sales, :tanggal_terjual, :harga)
    ");

    $findSnStmt = $pdo->prepare("
        SELECT id FROM laptop_aging WHERE periode = :periode AND sn = :sn LIMIT 1
    ");

    $updateSnStmt = $pdo->prepare("
        UPDATE laptop_aging
        SET no_urut = :no_urut,
            nama_barang = :nama_barang,
            kategori = :kategori,
            brand = :brand,
            tanggal_masuk = :tanggal_masuk,
            umur_hari = :umur_hari,
            umur_label = :umur_label,
            spesifikasi = :spesifikasi,
            sales = :sales,
            tanggal_terjual = :tanggal_terjual,
            harga = :harga
        WHERE id = :id
    ");

    $pdo->beginTransaction();
    try {
        if ($mode === 'replace_all') {
            $rowsReplaced += (int)$pdo->exec('DELETE FROM laptop_aging');
        }

        foreach ($sheets as $sheet) {
            $periode = trim((string)($sheet['periode'] ?? ''));
            $sheetRows = $sheet['rows'] ?? [];
            if ($periode === '' || !is_array($sheetRows) || empty($sheetRows)) {
                continue;
            }

            // Sanitasi & filter baris valid terlebih dulu
            $cleanRows = [];
            foreach ($sheetRows as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $namaBarang = trim((string)($r['nama_barang'] ?? ''));
                if ($namaBarang === '') {
                    continue;
                }
                // Lewati baris rekap seperti BRAND/MERK
                $upperNama = mb_strtoupper($namaBarang);
                if (in_array($upperNama, ['BRAND/MERK', 'BRAND', 'TOTAL', 'GRAND TOTAL'], true)) {
                    continue;
                }

                $noUrut = isset($r['no_urut']) && $r['no_urut'] !== '' && is_numeric($r['no_urut'])
                    ? (int)$r['no_urut']
                    : null;
                $kategori = trim((string)($r['kategori'] ?? 'Laptop'));
                if ($kategori === '') {
                    $kategori = 'Laptop';
                }
                $brand = mb_strtoupper(trim((string)($r['brand'] ?? '')));
                $sn = trim((string)($r['sn'] ?? ''));
                $tglMasuk = agingParseDate($r['tanggal_masuk'] ?? null);
                $umurHari = agingParseDays($r['umur_sn'] ?? ($r['umur_hari'] ?? 0));
                $umurLabel = trim((string)($r['umur_label'] ?? ''));
                if ($umurLabel === '') {
                    $umurLabel = $umurHari > 0 ? ($umurHari . ' Hari') : '-';
                }
                $spesifikasi = trim((string)($r['spesifikasi'] ?? ''));
                $sales = trim((string)($r['sales'] ?? ''));
                $tglTerjual = agingParseDate($r['tanggal_terjual'] ?? null);
                $harga = agingParsePrice($r['harga'] ?? 0);

                $cleanRows[] = [
                    'periode'         => mb_substr($periode, 0, 100),
                    'no_urut'         => $noUrut,
                    'nama_barang'     => mb_substr($namaBarang, 0, 255),
                    'kategori'        => mb_substr($kategori, 0, 100),
                    'brand'           => $brand !== '' ? mb_substr($brand, 0, 100) : null,
                    'sn'              => $sn !== '' ? mb_substr($sn, 0, 120) : null,
                    'tanggal_masuk'   => $tglMasuk,
                    'umur_hari'       => $umurHari,
                    'umur_label'      => mb_substr($umurLabel, 0, 50),
                    'spesifikasi'     => $spesifikasi !== '' ? $spesifikasi : null,
                    'sales'           => $sales !== '' ? mb_substr($sales, 0, 150) : null,
                    'tanggal_terjual' => $tglTerjual,
                    'harga'           => $harga,
                ];
            }

            if (empty($cleanRows)) {
                continue;
            }

            $importedPeriods[] = $periode;

            if ($mode === 'replace_periode') {
                $delStmt = $pdo->prepare('DELETE FROM laptop_aging WHERE periode = :periode');
                $delStmt->execute([':periode' => $periode]);
                $rowsReplaced += $delStmt->rowCount();
            }

            foreach ($cleanRows as $cr) {
                if ($mode === 'upsert_sn' && $cr['sn'] !== null) {
                    $findSnStmt->execute([
                        ':periode' => $cr['periode'],
                        ':sn'      => $cr['sn'],
                    ]);
                    $existingId = $findSnStmt->fetchColumn();
                    if ($existingId !== false) {
                        $updateSnStmt->execute([
                            ':no_urut'         => $cr['no_urut'],
                            ':nama_barang'     => $cr['nama_barang'],
                            ':kategori'        => $cr['kategori'],
                            ':brand'           => $cr['brand'],
                            ':tanggal_masuk'   => $cr['tanggal_masuk'],
                            ':umur_hari'       => $cr['umur_hari'],
                            ':umur_label'      => $cr['umur_label'],
                            ':spesifikasi'     => $cr['spesifikasi'],
                            ':sales'           => $cr['sales'],
                            ':tanggal_terjual' => $cr['tanggal_terjual'],
                            ':harga'           => $cr['harga'],
                            ':id'              => (int)$existingId,
                        ]);
                        $rowsUpdated++;
                        continue;
                    }
                }

                $insertStmt->execute([
                    ':periode'         => $cr['periode'],
                    ':no_urut'         => $cr['no_urut'],
                    ':nama_barang'     => $cr['nama_barang'],
                    ':kategori'        => $cr['kategori'],
                    ':brand'           => $cr['brand'],
                    ':sn'              => $cr['sn'],
                    ':tanggal_masuk'   => $cr['tanggal_masuk'],
                    ':umur_hari'       => $cr['umur_hari'],
                    ':umur_label'      => $cr['umur_label'],
                    ':spesifikasi'     => $cr['spesifikasi'],
                    ':sales'           => $cr['sales'],
                    ':tanggal_terjual' => $cr['tanggal_terjual'],
                    ':harga'           => $cr['harga'],
                ]);
                $rowsInserted++;
            }
        }

        if ($rowsInserted === 0 && $rowsUpdated === 0) {
            $pdo->rollBack();
            agingJson([
                'success' => false,
                'message' => 'Tidak ada baris laptop aging valid yang dapat disimpan. Periksa kolom Nama Barang pada file Excel.',
            ], 422);
        }

        // Catat log upload khusus laptop aging
        $logStmt = $pdo->prepare("
            INSERT INTO laptop_aging_imports
                (filename, periode, sync_mode, rows_replaced, rows_inserted, uploaded_by)
            VALUES
                (:filename, :periode, :sync_mode, :rows_replaced, :rows_inserted, :uploaded_by)
        ");
        $logStmt->execute([
            ':filename'      => mb_substr($filename, 0, 255),
            ':periode'       => mb_substr(implode(', ', $importedPeriods), 0, 255),
            ':sync_mode'     => $mode,
            ':rows_replaced' => $rowsReplaced,
            ':rows_inserted' => $rowsInserted + $rowsUpdated,
            ':uploaded_by'   => (string)($currentUser['username'] ?? 'super_admin'),
        ]);

        $pdo->commit();

        // Lengkapi otomatis Brand, Spesifikasi, dan Umur SN bila ada kolom yang kosong pada file Excel
        enrichLaptopAgingMetadata($pdo);

        // Sinkronkan status terjual secara otomatis berdasarkan SN di tabel penjualan
        $snSync = syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);
        $snSyncNote = '';
        if (!empty($snSync['ran'])) {
            $syncParts = [];
            if (($snSync['marked_sold'] ?? 0) > 0) {
                $syncParts[] = $snSync['marked_sold'] . ' ditandai terjual';
            }
            if (($snSync['reverted_unmatched'] ?? 0) > 0) {
                $syncParts[] = $snSync['reverted_unmatched'] . ' dikoreksi belum terjual';
            }
            if (!empty($syncParts)) {
                $snSyncNote = ' · Sync SN: ' . implode(', ', $syncParts) . '.';
            }
        }

        // Pilih periode terbaru dari yang baru di-upload
        usort($importedPeriods, static fn($a, $b) => agingPeriodSortScore($b) <=> agingPeriodSortScore($a));

        agingJson([
            'success'          => true,
            'message'          => sprintf(
                'Berhasil update List Laptop Aging (%d sheet): %d masuk%s, %d data lama diganti.%s',
                count($importedPeriods),
                $rowsInserted,
                $rowsUpdated > 0 ? (", {$rowsUpdated} diperbarui") : '',
                $rowsReplaced,
                $snSyncNote
            ),
            'rows_inserted'    => $rowsInserted,
            'rows_updated'     => $rowsUpdated,
            'rows_replaced'    => $rowsReplaced,
            'sn_sync'          => $snSync,
            'imported_periods' => $importedPeriods,
            'latest_periode'   => $importedPeriods[0] ?? 'ALL',
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        agingJson([
            'success' => false,
            'message' => 'Gagal menyimpan data Excel Laptop Aging.',
            'details' => $e->getMessage(),
        ], 500);
    }
}

// =========================================================================
// POST ?action=update_row : Edit unit & status (Terjual / Stok Aging)
// =========================================================================
if ($method === 'POST' && $action === 'update_row') {
    $body = agingReadJsonBody();
    $id = (int)($body['id'] ?? 0);
    $namaBarang = trim((string)($body['nama_barang'] ?? ''));

    if ($id <= 0 || $namaBarang === '') {
        agingJson(['success' => false, 'message' => 'ID dan Nama Barang wajib diisi.'], 422);
    }

    $status = strtolower(trim((string)($body['status'] ?? '')));
    $salesRaw = trim((string)($body['sales'] ?? ''));
    $tglTerjualRaw = agingParseDate($body['tanggal_terjual'] ?? null);

    if ($status === 'available' || $status === 'stok_aging') {
        $salesVal = null;
        $tglTerjualVal = null;
    } elseif ($status === 'sold' || $status === 'terjual') {
        if ($salesRaw === '') {
            agingJson(['success' => false, 'message' => 'Nama Sales wajib diisi jika status diubah menjadi Terjual.'], 422);
        }
        $salesVal = mb_substr($salesRaw, 0, 150);
        $tglTerjualVal = $tglTerjualRaw ?: date('Y-m-d');
    } else {
        $salesVal = $salesRaw !== '' ? mb_substr($salesRaw, 0, 150) : null;
        $tglTerjualVal = $tglTerjualRaw;
    }

    $umurHari = agingParseDays($body['umur_hari'] ?? 0);
    $stmt = $pdo->prepare("
        UPDATE laptop_aging
        SET nama_barang = :nama_barang,
            kategori = :kategori,
            brand = :brand,
            sn = :sn,
            tanggal_masuk = :tanggal_masuk,
            umur_hari = :umur_hari,
            umur_label = :umur_label,
            spesifikasi = :spesifikasi,
            sales = :sales,
            tanggal_terjual = :tanggal_terjual,
            harga = :harga
        WHERE id = :id
    ");
    $stmt->execute([
        ':nama_barang'     => mb_substr($namaBarang, 0, 255),
        ':kategori'        => mb_substr(trim((string)($body['kategori'] ?? 'Laptop')) ?: 'Laptop', 0, 100),
        ':brand'           => ($b = mb_strtoupper(trim((string)($body['brand'] ?? '')))) !== '' ? mb_substr($b, 0, 100) : null,
        ':sn'              => ($s = trim((string)($body['sn'] ?? ''))) !== '' ? mb_substr($s, 0, 120) : null,
        ':tanggal_masuk'   => agingParseDate($body['tanggal_masuk'] ?? null),
        ':umur_hari'       => $umurHari,
        ':umur_label'      => $umurHari > 0 ? ($umurHari . ' Hari') : '-',
        ':spesifikasi'     => ($sp = trim((string)($body['spesifikasi'] ?? ''))) !== '' ? $sp : null,
        ':sales'           => $salesVal,
        ':tanggal_terjual' => $tglTerjualVal,
        ':harga'           => agingParsePrice($body['harga'] ?? 0),
        ':id'              => $id,
    ]);

    $statusText = ($salesVal !== null || $tglTerjualVal !== null) ? 'Terjual' : 'Stok Aging';
    agingJson([
        'success' => true,
        'message' => "Data unit laptop aging berhasil diperbarui (Status: {$statusText}).",
    ]);
}

// =========================================================================
// POST ?action=delete_row : Hapus 1 baris unit laptop aging
// =========================================================================
if ($method === 'POST' && $action === 'delete_row') {
    $body = agingReadJsonBody();
    $id = (int)($body['id'] ?? 0);
    if ($id <= 0) {
        agingJson(['success' => false, 'message' => 'ID tidak valid.'], 422);
    }
    $stmt = $pdo->prepare('DELETE FROM laptop_aging WHERE id = :id');
    $stmt->execute([':id' => $id]);
    agingJson(['success' => true, 'message' => 'Unit laptop aging berhasil dihapus.']);
}

// =========================================================================
// POST ?action=delete_periode : Hapus semua data pada 1 periode
// =========================================================================
if ($method === 'POST' && $action === 'delete_periode') {
    $body = agingReadJsonBody();
    $periode = trim((string)($body['periode'] ?? ''));
    if ($periode === '' || $periode === 'ALL') {
        agingJson(['success' => false, 'message' => 'Pilih periode spesifik yang ingin dihapus.'], 422);
    }
    $stmt = $pdo->prepare('DELETE FROM laptop_aging WHERE periode = :periode');
    $stmt->execute([':periode' => $periode]);
    agingJson([
        'success' => true,
        'message' => sprintf('Berhasil menghapus %d unit pada periode %s.', $stmt->rowCount(), $periode),
    ]);
}

// =========================================================================
// POST ?action=sync_sn : Sinkronisasi manual SN List Laptop Aging dengan Data Transaksi
// =========================================================================
if ($method === 'POST' && $action === 'sync_sn') {
    require_once __DIR__ . '/../includes/erp_sync.php';

    // Selalu tarik transaksi terbaru bulan berjalan dari ERP terlebih dahulu (jika ERP dikonfigurasi)
    // agar SN penjualan terbaru langsung masuk sebelum mencocokkan List Laptop Aging.
    $erpTriggered = false;
    $erpErrorMsg = null;
    $erpCfg = getErpConfig();
    if (!empty($erpCfg['configured'])) {
        try {
            erpSyncPenjualan($pdo, [
                'date_from' => date('Y-m-01'),
                'date_to'   => date('Y-m-d'),
                'trigger'   => 'erp_manual',
            ]);
            $erpTriggered = true;
        } catch (Throwable $e) {
            $erpErrorMsg = $e->getMessage();
        }
    }

    $snSync = syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);

    if (empty($snSync['ran'])) {
        $errDetail = $erpErrorMsg ? (' Detail ERP: ' . $erpErrorMsg) : '';
        agingJson([
            'success' => false,
            'message' => 'Belum ada data transaksi dengan nomor SN di database.' . $errDetail,
            'sn_sync' => $snSync,
        ], 422);
    }

    $erpNote = $erpTriggered ? ' (data transaksi & SN terbaru sudah ditarik dari ERP)' : '';
    agingJson([
        'success'       => true,
        'erp_triggered' => $erpTriggered,
        'sn_sync'       => $snSync,
        'message'       => sprintf(
            'Sinkronisasi SN selesai%s — %d SN cocok: %d baru ditandai Terjual, %d diselaraskan sales/tanggal, %d tanpa transaksi dikoreksi menjadi Stok Aging.',
            $erpNote,
            (int)($snSync['total_matched'] ?? 0),
            (int)($snSync['marked_sold'] ?? 0),
            (int)($snSync['updated_match'] ?? 0),
            (int)($snSync['reverted_unmatched'] ?? 0)
        ),
    ]);
}

agingJson(['success' => false, 'message' => 'Action API tidak dikenali.'], 400);
