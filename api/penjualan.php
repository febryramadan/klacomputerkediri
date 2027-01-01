<?php
/**
 * REST API Dashboard Penjualan KLA Computer Kediri
 * Endpoint:
 *   GET  ?action=dashboard   -> Ringkasan KPI, grafik tren harian, performa sales, distribusi Harga (H), top barang
 *   GET  ?action=list        -> Data transaksi terfilter + sorting + pagination
 *   GET  ?action=export_csv  -> Unduh CSV hasil filter
 *   POST ?action=create      -> Tambah transaksi baru
 *   POST ?action=update      -> Ubah transaksi berdasarkan id
 *   POST ?action=delete      -> Hapus transaksi berdasarkan id
 *   POST ?action=import_csv  -> Import file CSV ke database
 *   POST ?action=reset_seed  -> Kembalikan data awal 210 baris dari CSV laporan
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/aging_sync.php';
require_once __DIR__ . '/../includes/erp_sync.php';

$action = $_GET['action'] ?? $_POST['action'] ?? 'dashboard';

if ($action !== 'export_csv') {
    header('Content-Type: application/json; charset=utf-8');
}

// Proteksi Autentikasi & Hak Akses
$adminOnlyActions = [
    'list', 'export_csv', 'targets', 'daily_report_all',
    'create', 'update', 'delete',
    'import_csv', 'preview_sync', 'sync_excel', 'import_logs',
    'save_target', 'delete_target', 'reset_seed',
];
if (in_array($action, $adminOnlyActions, true)) {
    $authUser = requireSuperAdminApi();
} else {
    $authUser = requireAuthApi();
    if (($authUser['role'] ?? '') === 'cs' && $action !== 'dashboard') {
        http_response_code(403);
        echo json_encode([
            'success'    => false,
            'error_type' => 'forbidden',
            'message'    => 'Akses ditolak untuk akun User CS.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

function jsonResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getIndonesianMonthName(int $bulan): string
{
    $names = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    return $names[$bulan] ?? (string)$bulan;
}

function resolveTargetPeriodFromQuery(array $query): array
{
    $bulanRaw = (int)($query['target_bulan'] ?? $query['bulan'] ?? 0);
    $tahunRaw = (int)($query['target_tahun'] ?? $query['tahun'] ?? 0);
    if ($bulanRaw >= 1 && $bulanRaw <= 12 && $tahunRaw >= 2000 && $tahunRaw <= 2100) {
        return [$bulanRaw, $tahunRaw];
    }

    foreach (['date_from', 'date_to'] as $k) {
        $d = trim((string)($query[$k] ?? ''));
        if ($d !== '' && preg_match('/^(\d{4})-(\d{2})-\d{2}$/', $d, $m)) {
            $y = (int)$m[1];
            $mo = (int)$m[2];
            if ($mo >= 1 && $mo <= 12 && $y >= 2000 && $y <= 2100) {
                return [$mo, $y];
            }
        }
    }

    return [(int)date('n'), (int)date('Y')];
}

function fetchTargetSalesByPeriod(PDO $pdo, int $bulan, int $tahun): array
{
    $stmt = $pdo->prepare("
        SELECT id, nama_sales, periode_bulan, periode_tahun,
               target_all_revenue, target_laptop, target_aksesoris,
               target_qty_laptop, target_kla_care, target_norton, target_screen_guard, updated_at
        FROM target_sales
        WHERE periode_bulan = :bulan AND periode_tahun = :tahun
        ORDER BY nama_sales ASC
    ");
    $stmt->execute([
        ':bulan' => $bulan,
        ':tahun' => $tahun,
    ]);
    $rows = $stmt->fetchAll();

    $map = [];
    $list = [];
    foreach ($rows as $tr) {
        $item = [
            'id'                  => (int)$tr['id'],
            'nama_sales'          => (string)$tr['nama_sales'],
            'periode_bulan'       => (int)$tr['periode_bulan'],
            'periode_tahun'       => (int)$tr['periode_tahun'],
            'target_all_revenue'  => (float)$tr['target_all_revenue'],
            'target_laptop'       => (float)$tr['target_laptop'],
            'target_aksesoris'    => (float)$tr['target_aksesoris'],
            'target_qty_laptop'   => (int)$tr['target_qty_laptop'],
            'target_kla_care'     => (int)$tr['target_kla_care'],
            'target_norton'       => (int)$tr['target_norton'],
            'target_screen_guard' => (int)$tr['target_screen_guard'],
            'updated_at'          => $tr['updated_at'],
        ];
        $map[$item['nama_sales']] = $item;
        $list[] = $item;
    }

    return ['map' => $map, 'list' => $list];
}

function fetchAvailableTargetYears(PDO $pdo, int $activeYear): array
{
    $curYear = (int)date('Y');
    $years = [
        $curYear - 1 => true,
        $curYear     => true,
        $curYear + 1 => true,
        $activeYear  => true,
    ];
    foreach (["SELECT DISTINCT periode_tahun FROM target_sales", "SELECT DISTINCT YEAR(tanggal_transaksi) FROM penjualan"] as $sql) {
        try {
            foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $y) {
                $yi = (int)$y;
                if ($yi >= 2000 && $yi <= 2100) {
                    $years[$yi] = true;
                }
            }
        } catch (Throwable $e) {
            // Abaikan jika tabel kosong
        }
    }
    $list = array_keys($years);
    rsort($list, SORT_NUMERIC);
    return $list;
}

function buildFilterWhere(array $query): array
{
    $conditions = [];
    $params = [];

    $sales = trim((string)($query['sales'] ?? ''));
    if ($sales !== '' && $sales !== 'ALL') {
        $conditions[] = 'nama_sales = :sales';
        $params[':sales'] = $sales;
    }

    $hargaH = trim((string)($query['harga_h'] ?? ''));
    if ($hargaH !== '' && $hargaH !== 'ALL') {
        $conditions[] = 'harga_h = :harga_h';
        $params[':harga_h'] = $hargaH;
    }

    $dateFrom = trim((string)($query['date_from'] ?? ''));
    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $conditions[] = 'tanggal_transaksi >= :date_from';
        $params[':date_from'] = $dateFrom;
    }

    $dateTo = trim((string)($query['date_to'] ?? ''));
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $conditions[] = 'tanggal_transaksi <= :date_to';
        $params[':date_to'] = $dateTo;
    }

    $tipe = trim((string)($query['tipe'] ?? 'all'));
    if ($tipe === 'paid') {
        $conditions[] = 'jumlah > 0';
    } elseif ($tipe === 'bonus') {
        $conditions[] = 'jumlah <= 0';
    }

    $search = trim((string)($query['search'] ?? ''));
    if ($search !== '') {
        $conditions[] = '(nama_barang LIKE :search1 OR nama_sales LIKE :search2 OR no_faktur LIKE :search3 OR nama_customer LIKE :search4 OR harga_h LIKE :search5 OR sn LIKE :search6)';
        $like = '%' . $search . '%';
        $params[':search1'] = $like;
        $params[':search2'] = $like;
        $params[':search3'] = $like;
        $params[':search4'] = $like;
        $params[':search5'] = $like;
        $params[':search6'] = $like;
    }

    $whereSql = empty($conditions) ? '1=1' : implode(' AND ', $conditions);
    return [$whereSql, $params];
}

function buildLsiFilterWhere(array $query): array
{
    $lsiMode = strtolower(trim((string)($query['lsi_mode'] ?? 'with_lsi')));
    $hargaH = trim((string)($query['harga_h'] ?? ''));
    $tipe = trim((string)($query['tipe'] ?? 'all'));
    // Penjualan LSI dikecualikan jika mode without_lsi, filter harga_h spesifik, atau filter item bonus
    if ($lsiMode === 'without_lsi' || ($hargaH !== '' && $hargaH !== 'ALL') || $tipe === 'bonus') {
        return ['1=0', []];
    }

    $conditions = [];
    $params = [];

    $sales = trim((string)($query['sales'] ?? ''));
    if ($sales !== '' && $sales !== 'ALL') {
        $conditions[] = 'TRIM(nama_sales) = :lsi_sales';
        $params[':lsi_sales'] = $sales;
    }

    $dateFrom = trim((string)($query['date_from'] ?? ''));
    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $conditions[] = 'tanggal_transaksi >= :lsi_date_from';
        $params[':lsi_date_from'] = $dateFrom;
    }

    $dateTo = trim((string)($query['date_to'] ?? ''));
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $conditions[] = 'tanggal_transaksi <= :lsi_date_to';
        $params[':lsi_date_to'] = $dateTo;
    }

    $search = trim((string)($query['search'] ?? ''));
    if ($search !== '') {
        $conditions[] = '(nama_barang LIKE :lsi_s1 OR nama_sales LIKE :lsi_s2 OR nama_customer LIKE :lsi_s3 OR tier_harga LIKE :lsi_s4)';
        $like = '%' . $search . '%';
        $params[':lsi_s1'] = $like;
        $params[':lsi_s2'] = $like;
        $params[':lsi_s3'] = $like;
        $params[':lsi_s4'] = $like;
    }

    $whereSql = empty($conditions) ? '1=1' : implode(' AND ', $conditions);
    return [$whereSql, $params];
}

function getJsonBody(): array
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

function isProcessorCategory(?string $kelompok): bool
{
    $u = strtoupper(trim((string)$kelompok));
    if ($u === '') {
        return false;
    }
    if (
        str_contains($u, 'AKSESORIS')
        || str_contains($u, 'BONUS')
        || str_contains($u, 'FAN')
        || str_contains($u, 'COOLER')
        || str_contains($u, 'PASTA')
        || str_contains($u, 'THERMAL')
    ) {
        return false;
    }
    return str_starts_with($u, 'PRC -')
        || str_contains($u, 'PROCESSOR')
        || str_contains($u, 'PROSESOR');
}

function isPcAioCategory(?string $kelompok): bool
{
    $u = strtoupper(trim((string)$kelompok));
    if ($u === '') {
        return false;
    }
    if (str_contains($u, 'AKSESORIS') || str_contains($u, 'BONUS')) {
        return false;
    }
    return str_starts_with($u, 'PC/AIO -')
        || str_starts_with($u, 'PC/AIO')
        || str_starts_with($u, 'PC / AIO')
        || str_contains($u, 'PC/AIO')
        || str_contains($u, 'PC / AIO')
        || str_contains($u, 'PC AIO');
}

function isLaptopTabletCategory(?string $kelompok): bool
{
    $u = strtoupper(trim((string)$kelompok));
    if ($u === '') {
        return false;
    }
    if (str_contains($u, 'AKSESORIS') || str_contains($u, 'BONUS')) {
        return false;
    }
    if (
        str_starts_with($u, 'LAP -')
        || str_starts_with($u, 'TAB -')
        || str_starts_with($u, 'TBL -')
        || str_starts_with($u, 'TBLT -')
        || str_contains($u, 'LAPTOP')
        || str_contains($u, 'TABLET')
    ) {
        return true;
    }
    return isProcessorCategory($u) || isPcAioCategory($u);
}

function getPcAioSqlCond(): string
{
    return "(
        (
            UPPER(COALESCE(kelompok, '')) LIKE 'PC/AIO -%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%PC/AIO%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%PC / AIO%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%PC AIO%'
        )
        AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%AKSESORIS%'
        AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%BONUS%'
    )";
}

function getProcessorSqlCond(): string
{
    return "(
        (
            UPPER(COALESCE(kelompok, '')) LIKE 'PRC -%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%PROCESSOR%'
            OR UPPER(COALESCE(kelompok, '')) LIKE '%PROSESOR%'
        )
        AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%AKSESORIS%'
        AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%BONUS%'
        AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%FAN%'
        AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%COOLER%'
        AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%PASTA%'
        AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%THERMAL%'
    )";
}

function getPrimaryUnitSqlCond(): string
{
    $processorCond = getProcessorSqlCond();
    $pcAioCond = getPcAioSqlCond();
    return "(
        (
            (
                UPPER(COALESCE(kelompok, '')) LIKE 'LAP -%'
                OR UPPER(COALESCE(kelompok, '')) LIKE 'TAB -%'
                OR UPPER(COALESCE(kelompok, '')) LIKE 'TBL -%'
                OR UPPER(COALESCE(kelompok, '')) LIKE 'TBLT -%'
                OR UPPER(COALESCE(kelompok, '')) LIKE '%LAPTOP%'
                OR UPPER(COALESCE(kelompok, '')) LIKE '%TABLET%'
            )
            AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%AKSESORIS%'
            AND UPPER(COALESCE(kelompok, '')) NOT LIKE '%BONUS%'
        )
        OR {$processorCond}
        OR {$pcAioCond}
    )";
}

function normalizeUploadedRecords(array $rawRows): array
{
    $valid = [];
    $skipped = 0;

    foreach ($rawRows as $r) {
        if (!is_array($r)) {
            $skipped++;
            continue;
        }

        $sales = trim(preg_replace('/\s+/', ' ', (string)($r['nama_sales'] ?? '')));
        $tanggal = trim((string)($r['tanggal_transaksi'] ?? ''));
        $barang = html_entity_decode(trim((string)($r['nama_barang'] ?? '')), ENT_QUOTES, 'UTF-8');

        if ($sales === '' || strtoupper($sales) === 'NAN' || $barang === '' || strtoupper($barang) === 'NAN') {
            $skipped++;
            continue;
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $ts = strtotime($tanggal);
            if ($ts === false) {
                $skipped++;
                continue;
            }
            $tanggal = date('Y-m-d', $ts);
        }

        $qty = (int)round((float)($r['qty'] ?? 0));
        if ($qty <= 0) {
            $qty = 1;
        }

        $jumlahVal = $r['jumlah'] ?? 0;
        if (is_string($jumlahVal)) {
            $clean = str_replace(['Rp', 'rp', ' ', ','], '', $jumlahVal);
            $jumlah = is_numeric($clean) ? (float)$clean : 0.0;
        } else {
            $jumlah = (float)$jumlahVal;
        }
        if ($jumlah < 0) {
            $jumlah = 0.0;
        }

        $hargaH = trim((string)($r['harga_h'] ?? ''));
        if ($hargaH === '' || strtoupper($hargaH) === 'NAN') {
            $hargaH = '-';
        }

        $noFaktur = trim((string)($r['no_faktur'] ?? ''));
        $customer = trim((string)($r['nama_customer'] ?? ''));
        $kelompok = trim((string)($r['kelompok'] ?? ''));
        $merk = trim((string)($r['merk'] ?? ''));
        $sn = trim((string)($r['sn'] ?? ''));
        if ($sn === '-' || strtoupper($sn) === 'NAN') {
            $sn = '';
        }

        $valid[] = [
            'nama_sales'        => $sales,
            'tanggal_transaksi' => $tanggal,
            'nama_barang'       => $barang,
            'qty'               => $qty,
            'jumlah'            => round($jumlah, 2),
            'harga_h'           => $hargaH,
            'no_faktur'         => ($noFaktur !== '' && strtoupper($noFaktur) !== 'NAN') ? $noFaktur : null,
            'nama_customer'     => ($customer !== '' && strtoupper($customer) !== 'NAN') ? $customer : null,
            'kelompok'          => ($kelompok !== '' && strtoupper($kelompok) !== 'NAN') ? $kelompok : null,
            'merk'              => ($merk !== '' && strtoupper($merk) !== 'NAN') ? $merk : null,
            'sn'                => $sn !== '' ? mb_substr($sn, 0, 120) : null,
        ];
    }

    return ['records' => $valid, 'skipped' => $skipped];
}

function fetchExistingFakturSet(PDO $pdo, array $fakturs): array
{
    if (empty($fakturs)) {
        return [];
    }
    $existing = [];
    foreach (array_chunk($fakturs, 400) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '?'));
        $stmt = $pdo->prepare("SELECT DISTINCT no_faktur FROM penjualan WHERE no_faktur IN ({$placeholders})");
        $stmt->execute($chunk);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $f) {
            $existing[$f] = true;
        }
    }
    return $existing;
}

function analyzeSyncImpact(PDO $pdo, array $records, string $syncMode): array
{
    $dates = [];
    $fakturSet = [];
    $salesSet = [];
    $totalOmzet = 0.0;
    $totalQtyAll = 0;
    $qtyLaptopTablet = 0;

    foreach ($records as $r) {
        $dates[$r['tanggal_transaksi']] = true;
        if ($r['no_faktur'] !== null) {
            $fakturSet[$r['no_faktur']] = true;
        }
        $salesSet[$r['nama_sales']] = true;
        $totalOmzet += $r['jumlah'];
        $totalQtyAll += $r['qty'];
        if (isLaptopTabletCategory($r['kelompok'])) {
            $qtyLaptopTablet += $r['qty'];
        }
    }

    $dateKeys = array_keys($dates);
    sort($dateKeys);
    $dateFrom = $dateKeys[0] ?? null;
    $dateTo = $dateKeys[count($dateKeys) - 1] ?? null;
    $fakturs = array_keys($fakturSet);

    $existingFakturMap = fetchExistingFakturSet($pdo, $fakturs);
    $fakturExisting = count($existingFakturMap);
    $fakturNew = count($fakturs) - $fakturExisting;

    $totalDbRows = (int)$pdo->query('SELECT COUNT(*) FROM penjualan')->fetchColumn();
    $rowsToReplace = 0;

    if ($syncMode === 'replace_all') {
        $rowsToReplace = $totalDbRows;
    } elseif ($syncMode === 'date_range' && $dateFrom && $dateTo) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM penjualan WHERE tanggal_transaksi BETWEEN ? AND ?');
        $stmt->execute([$dateFrom, $dateTo]);
        $rowsToReplace = (int)$stmt->fetchColumn();
    } elseif ($syncMode === 'faktur_only') {
        foreach (array_chunk($fakturs, 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM penjualan WHERE no_faktur IN ({$placeholders})");
            $stmt->execute($chunk);
            $rowsToReplace += (int)$stmt->fetchColumn();
        }
    } elseif ($syncMode === 'faktur_date' && $dateFrom && $dateTo) {
        // Hitung baris dalam rentang tanggal + baris di luar rentang tanggal yang memiliki No. Faktur sama
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM penjualan WHERE tanggal_transaksi BETWEEN ? AND ?');
        $stmt->execute([$dateFrom, $dateTo]);
        $rowsToReplace = (int)$stmt->fetchColumn();

        foreach (array_chunk($fakturs, 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM penjualan
                 WHERE (tanggal_transaksi < ? OR tanggal_transaksi > ?)
                   AND no_faktur IN ({$placeholders})"
            );
            $stmt->execute(array_merge([$dateFrom, $dateTo], $chunk));
            $rowsToReplace += (int)$stmt->fetchColumn();
        }
    }

    $existingSales = $pdo->query('SELECT DISTINCT nama_sales FROM penjualan')->fetchAll(PDO::FETCH_COLUMN);
    $existingSalesMap = array_flip($existingSales);
    $newSales = [];
    foreach (array_keys($salesSet) as $sName) {
        if (!isset($existingSalesMap[$sName])) {
            $newSales[] = $sName;
        }
    }

    return [
        'sync_mode'         => $syncMode,
        'valid_rows'        => count($records),
        'date_from'         => $dateFrom,
        'date_to'           => $dateTo,
        'total_days'        => count($dateKeys),
        'fakturs'           => $fakturs,
        'total_faktur'      => count($fakturs),
        'faktur_existing'   => $fakturExisting,
        'faktur_new'        => $fakturNew,
        'total_db_rows'     => $totalDbRows,
        'rows_to_replace'   => $rowsToReplace,
        'rows_untouched'    => max(0, $totalDbRows - $rowsToReplace),
        'total_omzet'       => round($totalOmzet, 2),
        'total_qty_all'     => $totalQtyAll,
        'qty_laptop_tablet' => $qtyLaptopTablet,
        'new_sales'         => $newSales,
    ];
}

function executeSyncDelete(PDO $pdo, array $analysis, string $syncMode): int
{
    $deleted = 0;
    $dateFrom = $analysis['date_from'];
    $dateTo = $analysis['date_to'];
    $fakturs = $analysis['fakturs'];

    if ($syncMode === 'replace_all') {
        $deleted = (int)$pdo->exec('DELETE FROM penjualan');
    } elseif ($syncMode === 'date_range' && $dateFrom && $dateTo) {
        $stmt = $pdo->prepare('DELETE FROM penjualan WHERE tanggal_transaksi BETWEEN ? AND ?');
        $stmt->execute([$dateFrom, $dateTo]);
        $deleted = $stmt->rowCount();
    } elseif ($syncMode === 'faktur_only') {
        foreach (array_chunk($fakturs, 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $pdo->prepare("DELETE FROM penjualan WHERE no_faktur IN ({$placeholders})");
            $stmt->execute($chunk);
            $deleted += $stmt->rowCount();
        }
    } elseif ($syncMode === 'faktur_date' && $dateFrom && $dateTo) {
        // 1. Hapus semua baris lama dalam rentang tanggal laporan
        $stmt = $pdo->prepare('DELETE FROM penjualan WHERE tanggal_transaksi BETWEEN ? AND ?');
        $stmt->execute([$dateFrom, $dateTo]);
        $deleted += $stmt->rowCount();

        // 2. Hapus juga No. Faktur sama yang mungkin sebelumnya berada di tanggal berbeda (anti duplikat)
        foreach (array_chunk($fakturs, 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $pdo->prepare("DELETE FROM penjualan WHERE no_faktur IN ({$placeholders})");
            $stmt->execute($chunk);
            $deleted += $stmt->rowCount();
        }
    }

    return $deleted;
}

try {
    $pdo = getDbConnection();

    switch ($action) {
        case 'dashboard': {
            [$where, $params] = buildFilterWhere($_GET);

            // Kondisi kategori Laptop, Tablet, Prosesor & PC/AIO (mengecualikan aksesoris/bonus/fan)
            $laptopTabletCond = getPrimaryUnitSqlCond();
            $processorCond = getProcessorSqlCond();
            $pcAioCond = getPcAioSqlCond();

            // Kondisi KLA Care & KLA Protect Berbayar (Jumlah > 0)
            $klaServicePaidCond = "(
                (UPPER(COALESCE(nama_barang, '')) LIKE '%KLA CARE%'
                 OR UPPER(COALESCE(nama_barang, '')) LIKE '%KLA PROTECT%')
                AND jumlah > 0
            )";

            // 1. KPI Ringkasan Utama
            $kpiStmt = $pdo->prepare("
                SELECT
                    COUNT(*) AS total_transaksi,
                    COALESCE(SUM(qty), 0) AS total_qty,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} THEN qty ELSE 0 END), 0) AS qty_laptop_tablet,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND UPPER(COALESCE(kelompok, '')) LIKE '%LAP%' THEN qty ELSE 0 END), 0) AS qty_laptop,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND (UPPER(COALESCE(kelompok, '')) LIKE '%TAB%' OR UPPER(COALESCE(kelompok, '')) LIKE 'TBL -%' OR UPPER(COALESCE(kelompok, '')) LIKE 'TBLT -%') THEN qty ELSE 0 END), 0) AS qty_tablet,
                    COALESCE(SUM(CASE WHEN {$processorCond} THEN qty ELSE 0 END), 0) AS qty_prosesor,
                    COALESCE(SUM(CASE WHEN {$pcAioCond} THEN qty ELSE 0 END), 0) AS qty_pc_aio,
                    COALESCE(SUM(CASE WHEN {$klaServicePaidCond} THEN jumlah ELSE 0 END), 0) AS kla_service_omzet,
                    COALESCE(SUM(CASE WHEN {$klaServicePaidCond} THEN qty ELSE 0 END), 0) AS kla_service_qty,
                    COALESCE(SUM(CASE WHEN UPPER(COALESCE(nama_barang, '')) LIKE '%KLA CARE%' AND jumlah > 0 THEN qty ELSE 0 END), 0) AS kla_care_qty,
                    COALESCE(SUM(CASE WHEN UPPER(COALESCE(nama_barang, '')) LIKE '%KLA PROTECT%' AND jumlah > 0 THEN qty ELSE 0 END), 0) AS kla_protect_qty,
                    COALESCE(SUM(CASE WHEN UPPER(COALESCE(nama_barang, '')) LIKE '%KLA CARE%' AND jumlah > 0 THEN jumlah ELSE 0 END), 0) AS kla_care_omzet,
                    COALESCE(SUM(CASE WHEN UPPER(COALESCE(nama_barang, '')) LIKE '%KLA PROTECT%' AND jumlah > 0 THEN jumlah ELSE 0 END), 0) AS kla_protect_omzet,
                    COALESCE(SUM(jumlah), 0) AS total_omzet,
                    SUM(CASE WHEN jumlah > 0 THEN 1 ELSE 0 END) AS transaksi_berbayar,
                    SUM(CASE WHEN jumlah <= 0 THEN 1 ELSE 0 END) AS transaksi_bonus,
                    COALESCE(SUM(CASE WHEN jumlah > 0 THEN qty ELSE 0 END), 0) AS qty_berbayar,
                    COUNT(DISTINCT nama_sales) AS total_sales,
                    COUNT(DISTINCT tanggal_transaksi) AS total_hari,
                    MIN(tanggal_transaksi) AS min_filtered_date,
                    MAX(tanggal_transaksi) AS max_filtered_date
                FROM penjualan
                WHERE {$where}
            ");
            $kpiStmt->execute($params);
            $kpi = $kpiStmt->fetch();

            // 1A-LSI. Tambahkan Revenue & Unit Penjualan LSI (Laptop Second Indonesia) sesuai filter aktif
            [$lsiWhere, $lsiParams] = buildLsiFilterWhere($_GET);
            $lsiTotalTx = 0;
            $lsiTotalQty = 0;
            $lsiTotalOmzet = 0.0;
            $lsiMaxDate = null;
            if ($lsiWhere !== '1=0') {
                try {
                    $lsiKpiStmt = $pdo->prepare("
                        SELECT
                            COUNT(*) AS lsi_tx,
                            COALESCE(SUM(qty), 0) AS lsi_qty,
                            COALESCE(SUM(jumlah), 0) AS lsi_omzet,
                            MAX(tanggal_transaksi) AS lsi_max_date
                        FROM penjualan_lsi
                        WHERE {$lsiWhere}
                    ");
                    $lsiKpiStmt->execute($lsiParams);
                    $lsiKpiRow = $lsiKpiStmt->fetch() ?: [];
                    $lsiTotalTx = (int)($lsiKpiRow['lsi_tx'] ?? 0);
                    $lsiTotalQty = (int)($lsiKpiRow['lsi_qty'] ?? 0);
                    $lsiTotalOmzet = (float)($lsiKpiRow['lsi_omzet'] ?? 0);
                    $lsiMaxDate = $lsiKpiRow['lsi_max_date'] ?: null;
                } catch (Throwable $e) {
                    // Abaikan jika tabel penjualan_lsi belum tersedia
                }
            }

            $transaksiBerbayar = (int)$kpi['transaksi_berbayar'] + $lsiTotalTx;
            $totalOmzet = (float)$kpi['total_omzet'] + $lsiTotalOmzet;
            $kpi['total_transaksi'] = (int)$kpi['total_transaksi'] + $lsiTotalTx;
            $kpi['total_qty'] = (int)$kpi['total_qty'] + $lsiTotalQty;
            $kpi['qty_laptop_tablet'] = (int)$kpi['qty_laptop_tablet'] + $lsiTotalQty;
            $kpi['qty_laptop'] = (int)$kpi['qty_laptop'] + $lsiTotalQty;
            $kpi['qty_tablet'] = (int)$kpi['qty_tablet'];
            $kpi['qty_prosesor'] = (int)$kpi['qty_prosesor'];
            $kpi['qty_pc_aio'] = (int)$kpi['qty_pc_aio'];
            $kpi['lsi_transaksi'] = $lsiTotalTx;
            $kpi['lsi_qty'] = $lsiTotalQty;
            $kpi['lsi_omzet'] = $lsiTotalOmzet;
            $kpi['kla_service_omzet'] = (float)$kpi['kla_service_omzet'];
            $kpi['kla_service_qty'] = (int)$kpi['kla_service_qty'];
            $kpi['kla_care_qty'] = (int)$kpi['kla_care_qty'];
            $kpi['kla_protect_qty'] = (int)$kpi['kla_protect_qty'];
            $kpi['kla_care_omzet'] = (float)$kpi['kla_care_omzet'];
            $kpi['kla_protect_omzet'] = (float)$kpi['kla_protect_omzet'];
            $kpi['total_omzet'] = $totalOmzet;
            $kpi['transaksi_berbayar'] = $transaksiBerbayar;
            $kpi['transaksi_bonus'] = (int)$kpi['transaksi_bonus'];
            $kpi['qty_berbayar'] = (int)$kpi['qty_berbayar'] + $lsiTotalQty;
            $kpi['total_sales'] = (int)$kpi['total_sales'];
            $kpi['total_hari'] = (int)$kpi['total_hari'];
            $kpi['avg_berbayar'] = $transaksiBerbayar > 0 ? round($totalOmzet / $transaksiBerbayar, 2) : 0;

            if ($lsiMaxDate && (!$kpi['max_filtered_date'] || $lsiMaxDate > $kpi['max_filtered_date'])) {
                $kpi['max_filtered_date'] = $lsiMaxDate;
            }

            // Estimasi Revenue Sampai Akhir Bulan = (Total Revenue / Hari Berjalan) * Total Hari Bulan Berjalan
            $todayDateStr = date('Y-m-d');
            $filterDateFrom = trim((string)($_GET['date_from'] ?? ''));
            $filterDateTo = trim((string)($_GET['date_to'] ?? ''));
            $refEndDate = ($filterDateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDateTo))
                ? $filterDateTo
                : ($kpi['max_filtered_date'] ?: $todayDateStr);

            // Jika filter berakhir di akhir bulan berjalan (tanggal di masa depan), gunakan hari ini sebagai batas hari berjalan
            if ($refEndDate > $todayDateStr && substr($refEndDate, 0, 7) === substr($todayDateStr, 0, 7)) {
                $refEndDate = $todayDateStr;
            }

            $refEndTs = strtotime($refEndDate);
            $daysInMonth = (int)date('t', $refEndTs);
            $dayOfMonth = (int)date('j', $refEndTs);

            $elapsedDays = $dayOfMonth;
            if ($filterDateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterDateFrom)) {
                $fromTs = strtotime($filterDateFrom);
                if ($fromTs <= $refEndTs && date('Y-m', $fromTs) === date('Y-m', $refEndTs) && (int)date('j', $fromTs) > 1) {
                    $elapsedDays = max(1, (int)round(($refEndTs - $fromTs) / 86400) + 1);
                }
            }

            $kpi['hari_berjalan'] = $elapsedDays;
            $kpi['total_hari_bulan'] = $daysInMonth;
            $kpi['estimasi_akhir_bulan'] = $elapsedDays > 0 ? round(($totalOmzet / $elapsedDays) * $daysInMonth, 0) : 0;
            $kpi['estimasi_akhir_bulan_without_lsi'] = $elapsedDays > 0 ? round((max(0.0, $totalOmzet - $lsiTotalOmzet) / $elapsedDays) * $daysInMonth, 0) : 0;
            unset($kpi['min_filtered_date'], $kpi['max_filtered_date']);

            // 1B. Ringkasan Hari Ini (Revenue Hari Ini & Total Unit Hari Ini)
            $todayDate = date('Y-m-d');
            $todayConds = ['tanggal_transaksi = :today_date'];
            $todayParams = [':today_date' => $todayDate];
            $todaySalesFilter = trim((string)($_GET['sales'] ?? ''));
            if ($todaySalesFilter !== '' && $todaySalesFilter !== 'ALL') {
                $todayConds[] = 'nama_sales = :today_sales';
                $todayParams[':today_sales'] = $todaySalesFilter;
            }
            $todayStmt = $pdo->prepare("
                SELECT
                    COALESCE(SUM(jumlah), 0) AS today_revenue,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} THEN qty ELSE 0 END), 0) AS today_unit_laptop_tablet,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND UPPER(COALESCE(kelompok, '')) LIKE '%LAP%' THEN qty ELSE 0 END), 0) AS today_qty_laptop,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND (UPPER(COALESCE(kelompok, '')) LIKE '%TAB%' OR UPPER(COALESCE(kelompok, '')) LIKE 'TBL -%' OR UPPER(COALESCE(kelompok, '')) LIKE 'TBLT -%') THEN qty ELSE 0 END), 0) AS today_qty_tablet,
                    COALESCE(SUM(CASE WHEN {$processorCond} THEN qty ELSE 0 END), 0) AS today_qty_prosesor,
                    COALESCE(SUM(CASE WHEN {$pcAioCond} THEN qty ELSE 0 END), 0) AS today_qty_pc_aio,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND harga_h IN ('HD', '< HD') THEN qty ELSE 0 END), 0) AS today_hd_qty,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND harga_h = 'H1' THEN qty ELSE 0 END), 0) AS today_h1_qty,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND harga_h = 'H2' THEN qty ELSE 0 END), 0) AS today_h2_qty,
                    COALESCE(SUM(qty), 0) AS today_qty_all,
                    COUNT(DISTINCT NULLIF(TRIM(no_faktur), '')) AS today_faktur_count
                FROM penjualan
                WHERE " . implode(' AND ', $todayConds) . "
            ");
            $todayStmt->execute($todayParams);
            $todayRow = $todayStmt->fetch() ?: [];

            // 1B-LSI. Tambahkan Revenue & Unit Penjualan LSI Hari Ini (sesuai filter lsi_mode)
            $includeLsiToday = strtolower(trim((string)($_GET['lsi_mode'] ?? 'with_lsi'))) !== 'without_lsi';
            $todayLsiRevenue = 0.0;
            $todayLsiQty = 0;
            $todayLsiTx = 0;
            if ($includeLsiToday) {
                try {
                    $todayLsiConds = ['tanggal_transaksi = :today_date'];
                    $todayLsiParams = [':today_date' => $todayDate];
                    if ($todaySalesFilter !== '' && $todaySalesFilter !== 'ALL') {
                        $todayLsiConds[] = 'TRIM(nama_sales) = :today_sales';
                        $todayLsiParams[':today_sales'] = $todaySalesFilter;
                    }
                    $todayLsiStmt = $pdo->prepare("
                        SELECT
                            COUNT(*) AS today_lsi_tx,
                            COALESCE(SUM(qty), 0) AS today_lsi_qty,
                            COALESCE(SUM(jumlah), 0) AS today_lsi_revenue
                        FROM penjualan_lsi
                        WHERE " . implode(' AND ', $todayLsiConds) . "
                    ");
                    $todayLsiStmt->execute($todayLsiParams);
                    $todayLsiRow = $todayLsiStmt->fetch() ?: [];
                    $todayLsiTx = (int)($todayLsiRow['today_lsi_tx'] ?? 0);
                    $todayLsiQty = (int)($todayLsiRow['today_lsi_qty'] ?? 0);
                    $todayLsiRevenue = (float)($todayLsiRow['today_lsi_revenue'] ?? 0);
                } catch (Throwable $e) {
                    // Abaikan jika tabel penjualan_lsi belum tersedia
                }
            }

            $todayHdQty = (int)($todayRow['today_hd_qty'] ?? 0);
            $todayH1Qty = (int)($todayRow['today_h1_qty'] ?? 0);
            $todayH2Qty = (int)($todayRow['today_h2_qty'] ?? 0);
            $todayH2TotalQty = $todayHdQty + $todayH1Qty + $todayH2Qty;
            $kpi['today_date'] = $todayDate;
            $kpi['today_revenue'] = (float)($todayRow['today_revenue'] ?? 0) + $todayLsiRevenue;
            $kpi['today_unit_laptop_tablet'] = (int)($todayRow['today_unit_laptop_tablet'] ?? 0) + $todayLsiQty;
            $kpi['today_qty_laptop'] = (int)($todayRow['today_qty_laptop'] ?? 0) + $todayLsiQty;
            $kpi['today_qty_tablet'] = (int)($todayRow['today_qty_tablet'] ?? 0);
            $kpi['today_qty_prosesor'] = (int)($todayRow['today_qty_prosesor'] ?? 0);
            $kpi['today_qty_pc_aio'] = (int)($todayRow['today_qty_pc_aio'] ?? 0);
            $kpi['today_lsi_revenue'] = $todayLsiRevenue;
            $kpi['today_lsi_qty'] = $todayLsiQty;
            $kpi['today_lsi_tx'] = $todayLsiTx;
            $kpi['today_hd_qty'] = $todayHdQty;
            $kpi['today_h1_qty'] = $todayH1Qty;
            $kpi['today_h2_qty'] = $todayH2Qty;
            $kpi['today_h2_total_qty'] = $todayH2TotalQty;
            $kpi['today_h2_rate_pct'] = $todayH2TotalQty > 0 ? round(($todayH2Qty / $todayH2TotalQty) * 100, 2) : 0.0;
            $kpi['today_qty_all'] = (int)($todayRow['today_qty_all'] ?? 0) + $todayLsiQty;
            $kpi['today_faktur_count'] = (int)($todayRow['today_faktur_count'] ?? 0);

            // 2. Tren Penjualan Harian
            $laptopOnlyCond = "({$laptopTabletCond} AND UPPER(COALESCE(kelompok, '')) LIKE '%LAP%')";
            $dailyStmt = $pdo->prepare("
                SELECT
                    tanggal_transaksi,
                    COUNT(*) AS jumlah_baris,
                    SUM(CASE WHEN jumlah > 0 THEN 1 ELSE 0 END) AS baris_berbayar,
                    COALESCE(SUM(qty), 0) AS total_qty,
                    COALESCE(SUM(CASE WHEN {$laptopOnlyCond} THEN qty ELSE 0 END), 0) AS qty_laptop,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} THEN qty ELSE 0 END), 0) AS qty_laptop_tablet,
                    COALESCE(SUM(jumlah), 0) AS total_omzet
                FROM penjualan
                WHERE {$where}
                GROUP BY tanggal_transaksi
                ORDER BY tanggal_transaksi ASC
            ");
            $dailyStmt->execute($params);
            $dailyTrend = array_map(fn($r) => [
                'tanggal_transaksi' => $r['tanggal_transaksi'],
                'jumlah_baris'      => (int)$r['jumlah_baris'],
                'baris_berbayar'    => (int)$r['baris_berbayar'],
                'total_qty'         => (int)$r['total_qty'],
                'qty_laptop'        => (int)$r['qty_laptop'],
                'qty_laptop_tablet' => (int)$r['qty_laptop_tablet'],
                'total_omzet'       => (float)$r['total_omzet'],
            ], $dailyStmt->fetchAll());

            // Gabungkan tren harian dari penjualan_lsi
            if ($lsiWhere !== '1=0') {
                try {
                    $lsiDailyStmt = $pdo->prepare("
                        SELECT
                            tanggal_transaksi,
                            COUNT(*) AS lsi_baris,
                            COALESCE(SUM(qty), 0) AS lsi_qty,
                            COALESCE(SUM(jumlah), 0) AS lsi_omzet
                        FROM penjualan_lsi
                        WHERE {$lsiWhere}
                        GROUP BY tanggal_transaksi
                    ");
                    $lsiDailyStmt->execute($lsiParams);
                    $dailyMap = [];
                    foreach ($dailyTrend as $dt) {
                        $dailyMap[$dt['tanggal_transaksi']] = $dt;
                    }
                    foreach ($lsiDailyStmt->fetchAll() as $ld) {
                        $dKey = (string)$ld['tanggal_transaksi'];
                        $lBaris = (int)$ld['lsi_baris'];
                        $lQty = (int)$ld['lsi_qty'];
                        $lOmzet = (float)$ld['lsi_omzet'];
                        if (isset($dailyMap[$dKey])) {
                            $dailyMap[$dKey]['jumlah_baris'] += $lBaris;
                            $dailyMap[$dKey]['baris_berbayar'] += $lBaris;
                            $dailyMap[$dKey]['total_qty'] += $lQty;
                            $dailyMap[$dKey]['qty_laptop'] += $lQty;
                            $dailyMap[$dKey]['qty_laptop_tablet'] += $lQty;
                            $dailyMap[$dKey]['total_omzet'] += $lOmzet;
                        } else {
                            $dailyMap[$dKey] = [
                                'tanggal_transaksi' => $dKey,
                                'jumlah_baris'      => $lBaris,
                                'baris_berbayar'    => $lBaris,
                                'total_qty'         => $lQty,
                                'qty_laptop'        => $lQty,
                                'qty_laptop_tablet' => $lQty,
                                'total_omzet'       => $lOmzet,
                            ];
                        }
                    }
                    ksort($dailyMap);
                    $dailyTrend = array_values($dailyMap);
                    $kpi['total_hari'] = count($dailyTrend);
                } catch (Throwable $e) {
                    // Abaikan jika tabel penjualan_lsi belum tersedia
                }
            }

            // 3. Performa Per Nama Sales + Target Sales (sesuai periode bulan & tahun filter aktif)
            [$targetBulan, $targetTahun] = resolveTargetPeriodFromQuery($_GET);
            $targetBundle = fetchTargetSalesByPeriod($pdo, $targetBulan, $targetTahun);
            $targetMap = $targetBundle['map'];
            $targetsList = $targetBundle['list'];

            $salesStmt = $pdo->prepare("
                SELECT
                    nama_sales,
                    COUNT(*) AS total_baris,
                    SUM(CASE WHEN jumlah > 0 THEN 1 ELSE 0 END) AS baris_berbayar,
                    SUM(CASE WHEN jumlah <= 0 THEN 1 ELSE 0 END) AS baris_bonus,
                    COALESCE(SUM(qty), 0) AS total_qty,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} THEN qty ELSE 0 END), 0) AS qty_laptop,
                    COALESCE(SUM(jumlah), 0) AS total_omzet,
                    COALESCE(SUM(CASE WHEN {$laptopTabletCond} THEN jumlah ELSE 0 END), 0) AS omzet_laptop,
                    COALESCE(SUM(CASE WHEN NOT {$laptopTabletCond} THEN jumlah ELSE 0 END), 0) AS omzet_aksesoris,
                    SUM(CASE WHEN harga_h = 'H2' THEN 1 ELSE 0 END) AS h2_count,
                    SUM(CASE WHEN harga_h = 'H1' THEN 1 ELSE 0 END) AS h1_count,
                    SUM(CASE WHEN harga_h = 'HD' THEN 1 ELSE 0 END) AS hd_count,
                    SUM(CASE WHEN harga_h = '< HD' THEN 1 ELSE 0 END) AS under_hd_count,
                    COALESCE(SUM(CASE WHEN harga_h = 'H2' THEN jumlah ELSE 0 END), 0) AS h2_omzet,
                    COALESCE(SUM(CASE WHEN harga_h = 'H1' THEN jumlah ELSE 0 END), 0) AS h1_omzet,
                    COALESCE(SUM(CASE WHEN harga_h = 'HD' THEN jumlah ELSE 0 END), 0) AS hd_omzet,
                    COALESCE(SUM(CASE WHEN harga_h = '< HD' THEN jumlah ELSE 0 END), 0) AS under_hd_omzet
                FROM penjualan
                WHERE {$where}
                GROUP BY nama_sales
                ORDER BY total_omzet DESC
            ");
            $salesStmt->execute($params);
            $salesSummary = array_map(function ($r) use ($targetMap) {
                $totalOmzet = (float)$r['total_omzet'];
                $omzetLaptop = (float)$r['omzet_laptop'];
                $omzetAksesoris = (float)$r['omzet_aksesoris'];
                $t = $targetMap[$r['nama_sales']] ?? null;
                $targetAll = $t ? $t['target_all_revenue'] : 0.0;
                $targetLaptop = $t ? $t['target_laptop'] : 0.0;
                $targetAksesoris = $t ? $t['target_aksesoris'] : 0.0;
                $targetQtyLaptop = $t ? (int)($t['target_qty_laptop'] ?? 0) : 0;
                $qtyLaptop = (int)$r['qty_laptop'];

                return [
                    'nama_sales'               => $r['nama_sales'],
                    'total_baris'              => (int)$r['total_baris'],
                    'baris_berbayar'           => (int)$r['baris_berbayar'],
                    'baris_bonus'              => (int)$r['baris_bonus'],
                    'total_qty'                => (int)$r['total_qty'],
                    'qty_laptop'               => $qtyLaptop,
                    'total_omzet'              => $totalOmzet,
                    'omzet_laptop'             => $omzetLaptop,
                    'omzet_aksesoris'          => $omzetAksesoris,
                    'target_all_revenue'       => $targetAll,
                    'target_laptop'            => $targetLaptop,
                    'target_aksesoris'         => $targetAksesoris,
                    'target_qty_laptop'        => $targetQtyLaptop,
                    'pencapaian_all_pct'       => $targetAll > 0 ? round(($totalOmzet / $targetAll) * 100, 2) : null,
                    'pencapaian_laptop_pct'    => $targetLaptop > 0 ? round(($omzetLaptop / $targetLaptop) * 100, 2) : null,
                    'pencapaian_aksesoris_pct' => $targetAksesoris > 0 ? round(($omzetAksesoris / $targetAksesoris) * 100, 2) : null,
                    'pencapaian_qty_laptop_pct'=> $targetQtyLaptop > 0 ? round(($qtyLaptop / $targetQtyLaptop) * 100, 2) : null,
                    'h2_count'               => (int)$r['h2_count'],
                    'h1_count'               => (int)$r['h1_count'],
                    'hd_count'               => (int)$r['hd_count'],
                    'under_hd_count'         => (int)$r['under_hd_count'],
                    'h2_omzet'               => (float)$r['h2_omzet'],
                    'h1_omzet'               => (float)$r['h1_omzet'],
                    'hd_omzet'               => (float)$r['hd_omzet'],
                    'under_hd_omzet'         => (float)$r['under_hd_omzet'],
                    'lsi_baris'              => 0,
                    'lsi_qty'                => 0,
                    'lsi_omzet'              => 0.0,
                ];
            }, $salesStmt->fetchAll());

            // 3A-LSI. Gabungkan penjualan & unit LSI ke pencapaian masing-masing sales
            if ($lsiWhere !== '1=0') {
                try {
                    $lsiSalesStmt = $pdo->prepare("
                        SELECT
                            TRIM(nama_sales) AS nama_sales,
                            COUNT(*) AS lsi_baris,
                            COALESCE(SUM(qty), 0) AS lsi_qty,
                            COALESCE(SUM(jumlah), 0) AS lsi_omzet
                        FROM penjualan_lsi
                        WHERE {$lsiWhere}
                        GROUP BY TRIM(nama_sales)
                    ");
                    $lsiSalesStmt->execute($lsiParams);
                    $lsiSalesRows = $lsiSalesStmt->fetchAll();

                    if (!empty($lsiSalesRows)) {
                        $targetMapLower = [];
                        foreach ($targetMap as $tName => $tRow) {
                            $targetMapLower[strtolower(trim((string)$tName))] = $tRow;
                        }
                        $salesIdxByKey = [];
                        foreach ($salesSummary as $idx => $sr) {
                            $salesIdxByKey[strtolower(trim((string)$sr['nama_sales']))] = $idx;
                        }

                        foreach ($lsiSalesRows as $lr) {
                            $lsName = trim((string)$lr['nama_sales']);
                            if ($lsName === '') {
                                continue;
                            }
                            $lsKey = strtolower($lsName);
                            $lBaris = (int)$lr['lsi_baris'];
                            $lQty = (int)$lr['lsi_qty'];
                            $lOmzet = (float)$lr['lsi_omzet'];

                            if (isset($salesIdxByKey[$lsKey])) {
                                $i = $salesIdxByKey[$lsKey];
                                $salesSummary[$i]['total_baris'] += $lBaris;
                                $salesSummary[$i]['baris_berbayar'] += $lBaris;
                                $salesSummary[$i]['total_qty'] += $lQty;
                                $salesSummary[$i]['qty_laptop'] += $lQty;
                                $salesSummary[$i]['total_omzet'] += $lOmzet;
                                $salesSummary[$i]['omzet_laptop'] += $lOmzet;
                                $salesSummary[$i]['lsi_baris'] += $lBaris;
                                $salesSummary[$i]['lsi_qty'] += $lQty;
                                $salesSummary[$i]['lsi_omzet'] += $lOmzet;

                                $tAll = (float)$salesSummary[$i]['target_all_revenue'];
                                $tLap = (float)$salesSummary[$i]['target_laptop'];
                                $tQtyLap = (int)$salesSummary[$i]['target_qty_laptop'];
                                $salesSummary[$i]['pencapaian_all_pct'] = $tAll > 0 ? round(($salesSummary[$i]['total_omzet'] / $tAll) * 100, 2) : null;
                                $salesSummary[$i]['pencapaian_laptop_pct'] = $tLap > 0 ? round(($salesSummary[$i]['omzet_laptop'] / $tLap) * 100, 2) : null;
                                $salesSummary[$i]['pencapaian_qty_laptop_pct'] = $tQtyLap > 0 ? round(($salesSummary[$i]['qty_laptop'] / $tQtyLap) * 100, 2) : null;
                            } else {
                                $t = $targetMap[$lsName] ?? ($targetMapLower[$lsKey] ?? null);
                                $tAll = $t ? (float)$t['target_all_revenue'] : 0.0;
                                $tLap = $t ? (float)$t['target_laptop'] : 0.0;
                                $tAcc = $t ? (float)$t['target_aksesoris'] : 0.0;
                                $tQtyLap = $t ? (int)($t['target_qty_laptop'] ?? 0) : 0;

                                $salesIdxByKey[$lsKey] = count($salesSummary);
                                $salesSummary[] = [
                                    'nama_sales'                => $lsName,
                                    'total_baris'               => $lBaris,
                                    'baris_berbayar'            => $lBaris,
                                    'baris_bonus'               => 0,
                                    'total_qty'                 => $lQty,
                                    'qty_laptop'                => $lQty,
                                    'total_omzet'               => $lOmzet,
                                    'omzet_laptop'              => $lOmzet,
                                    'omzet_aksesoris'           => 0.0,
                                    'target_all_revenue'        => $tAll,
                                    'target_laptop'             => $tLap,
                                    'target_aksesoris'          => $tAcc,
                                    'target_qty_laptop'         => $tQtyLap,
                                    'pencapaian_all_pct'        => $tAll > 0 ? round(($lOmzet / $tAll) * 100, 2) : null,
                                    'pencapaian_laptop_pct'     => $tLap > 0 ? round(($lOmzet / $tLap) * 100, 2) : null,
                                    'pencapaian_aksesoris_pct'  => $tAcc > 0 ? 0.0 : null,
                                    'pencapaian_qty_laptop_pct' => $tQtyLap > 0 ? round(($lQty / $tQtyLap) * 100, 2) : null,
                                    'h2_count'                  => 0,
                                    'h1_count'                  => 0,
                                    'hd_count'                  => 0,
                                    'under_hd_count'            => 0,
                                    'h2_omzet'                  => 0.0,
                                    'h1_omzet'                  => 0.0,
                                    'hd_omzet'                  => 0.0,
                                    'under_hd_omzet'            => 0.0,
                                    'lsi_baris'                 => $lBaris,
                                    'lsi_qty'                   => $lQty,
                                    'lsi_omzet'                 => $lOmzet,
                                ];
                            }
                        }

                        usort($salesSummary, static fn($a, $b) => $b['total_omzet'] <=> $a['total_omzet']);
                        $kpi['total_sales'] = count($salesSummary);
                    }
                } catch (Throwable $e) {
                    // Abaikan jika tabel penjualan_lsi belum tersedia
                }
            }

            // 3B. Rekapitulasi H2 Rate Laptop (HD mencakup HD + < HD, khusus kategori Laptop/Tablet)
            $h2RateStmt = $pdo->prepare("
                SELECT
                    nama_sales,
                    COALESCE(SUM(CASE WHEN harga_h IN ('HD', '< HD') THEN qty ELSE 0 END), 0) AS hd_qty,
                    COALESCE(SUM(CASE WHEN harga_h = 'HD' THEN qty ELSE 0 END), 0) AS hd_only_qty,
                    COALESCE(SUM(CASE WHEN harga_h = '< HD' THEN qty ELSE 0 END), 0) AS under_hd_qty,
                    COALESCE(SUM(CASE WHEN harga_h = 'H1' THEN qty ELSE 0 END), 0) AS h1_qty,
                    COALESCE(SUM(CASE WHEN harga_h = 'H2' THEN qty ELSE 0 END), 0) AS h2_qty
                FROM penjualan
                WHERE {$where} AND {$laptopTabletCond}
                GROUP BY nama_sales
                ORDER BY
                    CASE WHEN (COALESCE(SUM(CASE WHEN harga_h IN ('HD', '< HD', 'H1', 'H2') THEN qty ELSE 0 END), 0)) > 0
                         THEN COALESCE(SUM(CASE WHEN harga_h = 'H2' THEN qty ELSE 0 END), 0) / COALESCE(SUM(CASE WHEN harga_h IN ('HD', '< HD', 'H1', 'H2') THEN qty ELSE 0 END), 0)
                         ELSE 0 END DESC,
                    COALESCE(SUM(qty), 0) DESC
            ");
            $h2RateStmt->execute($params);
            $h2RateLaptop = array_map(function ($r) {
                $hd = (int)$r['hd_qty'];
                $h1 = (int)$r['h1_qty'];
                $h2 = (int)$r['h2_qty'];
                $qty = $hd + $h1 + $h2;
                return [
                    'nama_sales'   => $r['nama_sales'],
                    'hd'           => $hd,
                    'hd_only'      => (int)$r['hd_only_qty'],
                    'under_hd'     => (int)$r['under_hd_qty'],
                    'h1'           => $h1,
                    'h2'           => $h2,
                    'qty'          => $qty,
                    'pct_hd'       => $qty > 0 ? round(($hd / $qty) * 100, 2) : 0.0,
                    'pct_h1'       => $qty > 0 ? round(($h1 / $qty) * 100, 2) : 0.0,
                    'pct_h2'       => $qty > 0 ? round(($h2 / $qty) * 100, 2) : 0.0,
                ];
            }, $h2RateStmt->fetchAll());

            // 3C. Rekapitulasi Komitmen Cross-Selling per Sales (KLA Care/Protect Berbayar, Anti Virus Norton, Screen Guard)
            $nortonCond = "(
                UPPER(COALESCE(nama_barang, '')) LIKE '%NORTON 360 STANDARD 1 DEVICE 1 YEAR%'
                OR UPPER(COALESCE(nama_barang, '')) LIKE '%NORTON 360 STANDARD 1 DEVICE 3 YEAR%'
                OR UPPER(COALESCE(nama_barang, '')) LIKE '%NORTON 360%'
            )";
            $screenGuardCond = "(
                UPPER(COALESCE(nama_barang, '')) LIKE '%SCREEN GUARD%'
                OR UPPER(COALESCE(nama_barang, '')) LIKE '%SCREENGUARD%'
                OR UPPER(COALESCE(kelompok, '')) LIKE 'SG -%'
                OR UPPER(COALESCE(kelompok, '')) LIKE '%SCREENGUARD%'
            )";

            $crossStmt = $pdo->prepare("
                SELECT
                    nama_sales,
                    COALESCE(SUM(CASE WHEN {$klaServicePaidCond} THEN qty ELSE 0 END), 0) AS kla_care_real,
                    COALESCE(SUM(CASE WHEN {$nortonCond} THEN qty ELSE 0 END), 0) AS norton_real,
                    COALESCE(SUM(CASE WHEN {$screenGuardCond} THEN qty ELSE 0 END), 0) AS screen_guard_real
                FROM penjualan
                WHERE {$where}
                GROUP BY nama_sales
                ORDER BY nama_sales ASC
            ");
            $crossStmt->execute($params);
            $crossSelling = array_map(function ($r) use ($targetMap) {
                $t = $targetMap[$r['nama_sales']] ?? null;
                $klaTarget = $t ? (int)$t['target_kla_care'] : 0;
                $nortonTarget = $t ? (int)$t['target_norton'] : 0;
                $sgTarget = $t ? (int)$t['target_screen_guard'] : 0;

                $klaReal = (int)$r['kla_care_real'];
                $nortonReal = (int)$r['norton_real'];
                $sgReal = (int)$r['screen_guard_real'];

                return [
                    'nama_sales'          => $r['nama_sales'],
                    'kla_care_target'     => $klaTarget,
                    'kla_care_real'       => $klaReal,
                    'kla_care_pct'        => $klaTarget > 0 ? round(($klaReal / $klaTarget) * 100, 2) : null,
                    'norton_target'       => $nortonTarget,
                    'norton_real'         => $nortonReal,
                    'norton_pct'          => $nortonTarget > 0 ? round(($nortonReal / $nortonTarget) * 100, 2) : null,
                    'screen_guard_target' => $sgTarget,
                    'screen_guard_real'   => $sgReal,
                    'screen_guard_pct'    => $sgTarget > 0 ? round(($sgReal / $sgTarget) * 100, 2) : null,
                ];
            }, $crossStmt->fetchAll());

            // 4. Distribusi Harga [Kolom H]
            $hargaStmt = $pdo->prepare("
                SELECT
                    harga_h,
                    COUNT(*) AS total_baris,
                    SUM(CASE WHEN jumlah > 0 THEN 1 ELSE 0 END) AS baris_berbayar,
                    COALESCE(SUM(qty), 0) AS total_qty,
                    COALESCE(SUM(jumlah), 0) AS total_omzet
                FROM penjualan
                WHERE {$where}
                GROUP BY harga_h
                ORDER BY FIELD(harga_h, 'H2', 'H1', 'HD', '< HD'), harga_h ASC
            ");
            $hargaStmt->execute($params);
            $hargaSummary = array_map(fn($r) => [
                'harga_h'        => $r['harga_h'],
                'total_baris'    => (int)$r['total_baris'],
                'baris_berbayar' => (int)$r['baris_berbayar'],
                'total_qty'      => (int)$r['total_qty'],
                'total_omzet'    => (float)$r['total_omzet'],
            ], $hargaStmt->fetchAll());

            // 5. Top 10 Barang berdasarkan Omzet (dan Top Qty untuk barang berbayar)
            $topOmzetStmt = $pdo->prepare("
                SELECT
                    nama_barang,
                    COALESCE(SUM(qty), 0) AS total_qty,
                    COALESCE(SUM(jumlah), 0) AS total_omzet,
                    COUNT(*) AS frekuensi,
                    GROUP_CONCAT(DISTINCT harga_h ORDER BY FIELD(harga_h, 'H2', 'H1', 'HD', '< HD') SEPARATOR ', ') AS daftar_h
                FROM penjualan
                WHERE {$where} AND jumlah > 0
                GROUP BY nama_barang
                ORDER BY total_omzet DESC, total_qty DESC
                LIMIT 10
            ");
            $topOmzetStmt->execute($params);
            $topProducts = array_map(fn($r) => [
                'nama_barang' => $r['nama_barang'],
                'total_qty'   => (int)$r['total_qty'],
                'total_omzet' => (float)$r['total_omzet'],
                'frekuensi'   => (int)$r['frekuensi'],
                'daftar_h'    => $r['daftar_h'] ?? '-',
            ], $topOmzetStmt->fetchAll());

            // 6. Metadata opsi filter (diambil dari keseluruhan tabel agar dropdown selalu lengkap)
            $salesListRaw = $pdo->query("SELECT DISTINCT TRIM(nama_sales) AS nm FROM penjualan WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''")->fetchAll(PDO::FETCH_COLUMN);
            try {
                $lsiSalesOpt = $pdo->query("SELECT DISTINCT TRIM(nama_sales) AS nm FROM penjualan_lsi WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''")->fetchAll(PDO::FETCH_COLUMN);
                $salesListRaw = array_merge($salesListRaw, $lsiSalesOpt);
            } catch (Throwable $e) {
                // Abaikan jika tabel penjualan_lsi belum tersedia
            }
            $salesList = array_values(array_unique(array_filter(array_map('trim', $salesListRaw), static fn($v) => $v !== '')));
            natcasesort($salesList);
            $salesList = array_values($salesList);
            $hargaList = $pdo->query("SELECT DISTINCT harga_h FROM penjualan ORDER BY FIELD(harga_h, 'H2', 'H1', 'HD', '< HD'), harga_h ASC")->fetchAll(PDO::FETCH_COLUMN);
            $dateRange = $pdo->query("SELECT MIN(tanggal_transaksi) AS min_date, MAX(tanggal_transaksi) AS max_date FROM penjualan")->fetch();

            // 4B. Target Store bulan berjalan (dari tabel target_store; fallback ke branch.store_monthly_target)
            $branchCfg = getBranchConfig();
            $defaultStoreRevTarget = (float)($branchCfg['store_monthly_target'] ?? 2050000000);
            $storeTargetPayload = [
                'periode_bulan'          => $targetBulan,
                'periode_tahun'          => $targetTahun,
                'revenue_store'          => $defaultStoreRevTarget,
                'revenue_laptop'         => 0.0,
                'revenue_aksesoris'      => 0.0,
                'margin_store'           => 0.0,
                'qty_laptop'             => 0,
                'real_revenue_store'     => (float)($kpi['total_omzet'] ?? 0),
                'real_revenue_laptop'    => 0.0,
                'real_revenue_aksesoris' => 0.0,
                'real_qty_laptop'        => (int)($kpi['qty_laptop_tablet'] ?? 0),
                'is_configured'          => false,
            ];
            try {
                $stRevStmt = $pdo->prepare("
                    SELECT
                        COALESCE(SUM(CASE WHEN {$laptopTabletCond} THEN jumlah ELSE 0 END), 0) AS rev_lap,
                        COALESCE(SUM(CASE WHEN NOT {$laptopTabletCond} THEN jumlah ELSE 0 END), 0) AS rev_aks
                    FROM penjualan
                    WHERE {$where}
                ");
                $stRevStmt->execute($params);
                $stRevRow = $stRevStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $storeTargetPayload['real_revenue_laptop'] = round((float)($stRevRow['rev_lap'] ?? 0) + (float)($kpi['lsi_omzet'] ?? 0), 2);
                $storeTargetPayload['real_revenue_aksesoris'] = round((float)($stRevRow['rev_aks'] ?? 0), 2);

                $hasTsTbl = $pdo->query("SHOW TABLES LIKE 'target_store'")->fetchColumn() !== false;
                if ($hasTsTbl) {
                    $tsRowStmt = $pdo->prepare('
                        SELECT revenue_store, revenue_laptop, revenue_aksesoris, margin_store, qty_laptop
                        FROM target_store
                        WHERE periode_bulan = :b AND periode_tahun = :y
                        LIMIT 1
                    ');
                    $tsRowStmt->execute([':b' => $targetBulan, ':y' => $targetTahun]);
                    $tsRow = $tsRowStmt->fetch(PDO::FETCH_ASSOC);
                    if ($tsRow) {
                        $storeTargetPayload['revenue_store'] = (float)$tsRow['revenue_store'] > 0
                            ? (float)$tsRow['revenue_store']
                            : $defaultStoreRevTarget;
                        $storeTargetPayload['revenue_laptop'] = (float)$tsRow['revenue_laptop'];
                        $storeTargetPayload['revenue_aksesoris'] = (float)$tsRow['revenue_aksesoris'];
                        $storeTargetPayload['margin_store'] = (float)$tsRow['margin_store'];
                        $storeTargetPayload['qty_laptop'] = (int)$tsRow['qty_laptop'];
                        $storeTargetPayload['is_configured'] = true;
                    }
                }
            } catch (Throwable $e) {
                // Gunakan default bila tabel target_store belum tersedia
            }

            if (($authUser['role'] ?? '') === 'cs') {
                // Akun User CS hanya menerima data Kartu Pencapaian Hari Ini & On Track Achievement Store
                jsonResponse([
                    'success'      => true,
                    'store_target' => $storeTargetPayload,
                    'kpi'          => [
                        'total_omzet'              => $kpi['total_omzet'],
                        'lsi_omzet'                => $kpi['lsi_omzet'],
                        'lsi_qty'                  => $kpi['lsi_qty'],
                        'today_date'               => $kpi['today_date'],
                        'today_revenue'            => $kpi['today_revenue'],
                        'today_unit_laptop_tablet' => $kpi['today_unit_laptop_tablet'],
                        'today_qty_laptop'         => $kpi['today_qty_laptop'],
                        'today_qty_tablet'         => $kpi['today_qty_tablet'],
                        'today_qty_prosesor'       => $kpi['today_qty_prosesor'],
                        'today_qty_pc_aio'         => $kpi['today_qty_pc_aio'],
                        'today_lsi_revenue'        => $kpi['today_lsi_revenue'],
                        'today_lsi_qty'            => $kpi['today_lsi_qty'],
                        'today_lsi_tx'             => $kpi['today_lsi_tx'],
                        'today_hd_qty'             => $kpi['today_hd_qty'],
                        'today_h1_qty'             => $kpi['today_h1_qty'],
                        'today_h2_qty'             => $kpi['today_h2_qty'],
                        'today_h2_total_qty'       => $kpi['today_h2_total_qty'],
                        'today_h2_rate_pct'        => $kpi['today_h2_rate_pct'],
                        'today_qty_all'            => $kpi['today_qty_all'],
                        'today_faktur_count'       => $kpi['today_faktur_count'],
                    ],
                    'filters' => [
                        'min_date' => $dateRange['min_date'] ?? null,
                        'max_date' => $dateRange['max_date'] ?? null,
                    ],
                ]);
            }

            if (($authUser['role'] ?? '') !== 'super_admin') {
                $mySalesName = trim((string)($authUser['nama_sales'] ?? ''));
                if ($mySalesName === '') {
                    $mySalesName = trim((string)($authUser['nama_lengkap'] ?? ''));
                }
                $mySalesKey = strtolower($mySalesName);
                $myTargetAll = 0.0;
                foreach ($targetMap as $tName => $tRow) {
                    if (strtolower(trim((string)$tName)) === $mySalesKey) {
                        $myTargetAll = (float)$tRow['target_all_revenue'];
                        break;
                    }
                }
                $myOmzet = 0.0;
                $myLsiOmzet = 0.0;
                foreach ($salesSummary as $sr) {
                    if (strtolower(trim((string)$sr['nama_sales'])) === $mySalesKey) {
                        $myOmzet = (float)$sr['total_omzet'];
                        $myLsiOmzet = (float)($sr['lsi_omzet'] ?? 0);
                        if ($myTargetAll <= 0 && (float)$sr['target_all_revenue'] > 0) {
                            $myTargetAll = (float)$sr['target_all_revenue'];
                        }
                        break;
                    }
                }
                $myEstimasiAkhirBulan = $elapsedDays > 0 ? round(($myOmzet / $elapsedDays) * $daysInMonth, 0) : 0.0;

                // Ringkasan Hari Ini khusus untuk sales yang sedang login
                $myTodayStmt = $pdo->prepare("
                    SELECT
                        COALESCE(SUM(jumlah), 0) AS today_revenue,
                        COALESCE(SUM(CASE WHEN {$laptopTabletCond} THEN qty ELSE 0 END), 0) AS today_unit_laptop_tablet,
                        COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND UPPER(COALESCE(kelompok, '')) LIKE '%LAP%' THEN qty ELSE 0 END), 0) AS today_qty_laptop,
                        COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND (UPPER(COALESCE(kelompok, '')) LIKE '%TAB%' OR UPPER(COALESCE(kelompok, '')) LIKE 'TBL -%' OR UPPER(COALESCE(kelompok, '')) LIKE 'TBLT -%') THEN qty ELSE 0 END), 0) AS today_qty_tablet,
                        COALESCE(SUM(CASE WHEN {$processorCond} THEN qty ELSE 0 END), 0) AS today_qty_prosesor,
                        COALESCE(SUM(CASE WHEN {$pcAioCond} THEN qty ELSE 0 END), 0) AS today_qty_pc_aio,
                        COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND harga_h IN ('HD', '< HD') THEN qty ELSE 0 END), 0) AS today_hd_qty,
                        COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND harga_h = 'H1' THEN qty ELSE 0 END), 0) AS today_h1_qty,
                        COALESCE(SUM(CASE WHEN {$laptopTabletCond} AND harga_h = 'H2' THEN qty ELSE 0 END), 0) AS today_h2_qty,
                        COALESCE(SUM(qty), 0) AS today_qty_all,
                        COUNT(DISTINCT NULLIF(TRIM(no_faktur), '')) AS today_faktur_count
                    FROM penjualan
                    WHERE tanggal_transaksi = :today_date
                      AND LOWER(TRIM(nama_sales)) = LOWER(TRIM(:my_sales))
                ");
                $myTodayStmt->execute([
                    ':today_date' => $todayDate,
                    ':my_sales'   => $mySalesName,
                ]);
                $myTodayRow = $myTodayStmt->fetch() ?: [];

                $myTodayLsiRev = 0.0;
                $myTodayLsiQty = 0;
                $myTodayLsiTx = 0;
                if ($includeLsi && $mySalesName !== '') {
                    try {
                        $myLsiTodayStmt = $pdo->prepare("
                            SELECT COALESCE(SUM(jumlah), 0) AS lsi_rev,
                                   COALESCE(SUM(qty), 0) AS lsi_qty,
                                   COUNT(*) AS lsi_tx
                            FROM penjualan_lsi
                            WHERE tanggal_transaksi = :today_date
                              AND LOWER(TRIM(nama_sales)) = LOWER(TRIM(:my_sales))
                        ");
                        $myLsiTodayStmt->execute([
                            ':today_date' => $todayDate,
                            ':my_sales'   => $mySalesName,
                        ]);
                        $myLsiRow = $myLsiTodayStmt->fetch() ?: [];
                        $myTodayLsiRev = (float)($myLsiRow['lsi_rev'] ?? 0);
                        $myTodayLsiQty = (int)($myLsiRow['lsi_qty'] ?? 0);
                        $myTodayLsiTx = (int)($myLsiRow['lsi_tx'] ?? 0);
                    } catch (Throwable $ignored) {
                    }
                }

                $myTodayHd = (int)($myTodayRow['today_hd_qty'] ?? 0);
                $myTodayH1 = (int)($myTodayRow['today_h1_qty'] ?? 0);
                $myTodayH2 = (int)($myTodayRow['today_h2_qty'] ?? 0);
                $myTodayH2Total = $myTodayHd + $myTodayH1 + $myTodayH2;
                $myTodayH2Rate = $myTodayH2Total > 0 ? round(($myTodayH2 / $myTodayH2Total) * 100, 2) : 0.0;

                // Akun sales menerima data harian & bulanan pribadi + tabel pencapaian tim
                jsonResponse([
                    'success'        => true,
                    'kpi'            => [
                        'total_omzet'                      => $kpi['total_omzet'],
                        'estimasi_akhir_bulan'             => $kpi['estimasi_akhir_bulan'],
                        'estimasi_akhir_bulan_without_lsi' => $kpi['estimasi_akhir_bulan_without_lsi'],
                        'hari_berjalan'                    => $kpi['hari_berjalan'],
                        'total_hari_bulan'                 => $kpi['total_hari_bulan'],
                        'lsi_omzet'                        => $kpi['lsi_omzet'],
                        'lsi_qty'                          => $kpi['lsi_qty'],
                        'today_date'                       => $kpi['today_date'],
                        'today_revenue'                    => $kpi['today_revenue'],
                        'today_unit_laptop_tablet'         => $kpi['today_unit_laptop_tablet'],
                        'today_qty_laptop'                 => $kpi['today_qty_laptop'],
                        'today_qty_tablet'                 => $kpi['today_qty_tablet'],
                        'today_qty_prosesor'               => $kpi['today_qty_prosesor'],
                        'today_qty_pc_aio'                 => $kpi['today_qty_pc_aio'],
                        'today_lsi_revenue'                => $kpi['today_lsi_revenue'],
                        'today_lsi_qty'                    => $kpi['today_lsi_qty'],
                        'today_lsi_tx'                     => $kpi['today_lsi_tx'],
                        'today_hd_qty'                     => $kpi['today_hd_qty'],
                        'today_h1_qty'                     => $kpi['today_h1_qty'],
                        'today_h2_qty'                     => $kpi['today_h2_qty'],
                        'today_h2_total_qty'               => $kpi['today_h2_total_qty'],
                        'today_h2_rate_pct'                => $kpi['today_h2_rate_pct'],
                        'today_qty_all'                    => $kpi['today_qty_all'],
                        'today_faktur_count'               => $kpi['today_faktur_count'],
                    ],
                    'my_today'       => [
                        'today_date'               => $todayDate,
                        'today_revenue'            => (float)($myTodayRow['today_revenue'] ?? 0) + $myTodayLsiRev,
                        'today_unit_laptop_tablet' => (int)($myTodayRow['today_unit_laptop_tablet'] ?? 0) + $myTodayLsiQty,
                        'today_qty_laptop'         => (int)($myTodayRow['today_qty_laptop'] ?? 0) + $myTodayLsiQty,
                        'today_qty_tablet'         => (int)($myTodayRow['today_qty_tablet'] ?? 0),
                        'today_qty_prosesor'       => (int)($myTodayRow['today_qty_prosesor'] ?? 0),
                        'today_qty_pc_aio'         => (int)($myTodayRow['today_qty_pc_aio'] ?? 0),
                        'today_lsi_revenue'        => $myTodayLsiRev,
                        'today_lsi_qty'            => $myTodayLsiQty,
                        'today_lsi_tx'             => $myTodayLsiTx,
                        'today_hd_qty'             => $myTodayHd,
                        'today_h1_qty'             => $myTodayH1,
                        'today_h2_qty'             => $myTodayH2,
                        'today_h2_total_qty'       => $myTodayH2Total,
                        'today_h2_rate_pct'        => $myTodayH2Rate,
                        'today_qty_all'            => (int)($myTodayRow['today_qty_all'] ?? 0) + $myTodayLsiQty,
                        'today_faktur_count'       => (int)($myTodayRow['today_faktur_count'] ?? 0) + $myTodayLsiTx,
                    ],
                    'my_achievement' => [
                        'nama_sales'           => $mySalesName,
                        'total_omzet'          => $myOmzet,
                        'lsi_omzet'            => $myLsiOmzet,
                        'estimasi_akhir_bulan' => $myEstimasiAkhirBulan,
                        'hari_berjalan'        => $kpi['hari_berjalan'],
                        'total_hari_bulan'     => $kpi['total_hari_bulan'],
                        'target_all_revenue'   => $myTargetAll,
                        'periode_bulan'        => $targetBulan,
                        'periode_tahun'        => $targetTahun,
                    ],
                    'sales_summary'  => $salesSummary,
                    'h2_rate_laptop' => $h2RateLaptop,
                    'cross_selling'  => $crossSelling,
                    'store_target'   => $storeTargetPayload,
                    'filters'        => [
                        'min_date' => $dateRange['min_date'] ?? null,
                        'max_date' => $dateRange['max_date'] ?? null,
                    ],
                ]);
            }

            jsonResponse([
                'success'        => true,
                'kpi'            => $kpi,
                'daily_trend'    => $dailyTrend,
                'sales_summary'  => $salesSummary,
                'h2_rate_laptop' => $h2RateLaptop,
                'cross_selling'  => $crossSelling,
                'targets'        => $targetsList,
                'store_target'   => $storeTargetPayload,
                'harga_summary' => $hargaSummary,
                'top_products'  => $topProducts,
                'filters'       => [
                    'sales'    => $salesList,
                    'harga_h'  => $hargaList,
                    'min_date' => $dateRange['min_date'] ?? null,
                    'max_date' => $dateRange['max_date'] ?? null,
                ],
            ]);
            break;
        }

        case 'daily_report': {
            $reqDateForSync = trim((string)($_GET['date'] ?? ''));
            $realtimeSyncDate = ($reqDateForSync !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqDateForSync))
                ? $reqDateForSync
                : date('Y-m-d');
            if (function_exists('erpRealtimeSyncForReport')) {
                erpRealtimeSyncForReport($pdo, $realtimeSyncDate, 10);
            }

            $salesList = $pdo->query("SELECT DISTINCT nama_sales FROM penjualan ORDER BY nama_sales ASC")->fetchAll(PDO::FETCH_COLUMN);

            $isSalesRole = ($authUser['role'] ?? '') !== 'super_admin';
            $linkedSales = trim((string)($authUser['nama_sales'] ?? ''));

            if ($isSalesRole && $linkedSales !== '') {
                $salesName = $linkedSales;
                $lockedSales = true;
            } else {
                $reqSales = trim((string)($_GET['sales'] ?? ''));
                $salesName = $reqSales !== '' ? $reqSales : ($salesList[0] ?? '');
                $lockedSales = false;
            }

            $reqDate = trim((string)($_GET['date'] ?? ''));
            if ($reqDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqDate)) {
                $reportDate = $reqDate;
            } else {
                // Default ke tanggal transaksi terakhir sales (atau tanggal hari ini jika belum ada transaksi)
                $maxDateStmt = $pdo->prepare('SELECT MAX(tanggal_transaksi) FROM penjualan WHERE nama_sales = :sales');
                $maxDateStmt->execute([':sales' => $salesName]);
                $latestForSales = $maxDateStmt->fetchColumn();
                $reportDate = $latestForSales ?: date('Y-m-d');
            }

            $reportTs = strtotime($reportDate);
            $monthStart = date('Y-m-01', $reportTs);
            $hariBerjalan = (int)date('j', $reportTs);
            $totalHariBulan = (int)date('t', $reportTs);

            // Target Sales sesuai bulan & tahun tanggal report
            $reportBulan = (int)date('n', $reportTs);
            $reportTahun = (int)date('Y', $reportTs);
            $targetStmt = $pdo->prepare('
                SELECT target_all_revenue, target_laptop, target_aksesoris
                FROM target_sales
                WHERE nama_sales = :sales
                  AND periode_bulan = :bulan
                  AND periode_tahun = :tahun
                LIMIT 1
            ');
            $targetStmt->execute([
                ':sales' => $salesName,
                ':bulan' => $reportBulan,
                ':tahun' => $reportTahun,
            ]);
            $targetRow = $targetStmt->fetch();

            $targetAll = $targetRow ? (float)$targetRow['target_all_revenue'] : 0.0;
            $targetLaptop = $targetRow ? (float)$targetRow['target_laptop'] : 0.0;
            $targetAksesoris = $targetRow ? (float)$targetRow['target_aksesoris'] : 0.0;

            // Realisasi MTD (dari tanggal 1 bulan berjalan s/d reportDate)
            $laptopCond = getPrimaryUnitSqlCond();

            $mtdStmt = $pdo->prepare("
                SELECT
                    COALESCE(SUM(jumlah), 0) AS total_revenue_mtd,
                    COALESCE(SUM(CASE WHEN {$laptopCond} THEN jumlah ELSE 0 END), 0) AS omzet_laptop_mtd,
                    COALESCE(SUM(CASE WHEN NOT {$laptopCond} THEN jumlah ELSE 0 END), 0) AS omzet_aksesoris_mtd
                FROM penjualan
                WHERE nama_sales = :sales
                  AND tanggal_transaksi BETWEEN :month_start AND :report_date
            ");
            $mtdStmt->execute([
                ':sales'       => $salesName,
                ':month_start' => $monthStart,
                ':report_date' => $reportDate,
            ]);
            $mtd = $mtdStmt->fetch();

            $totalRevenueMtd = (float)$mtd['total_revenue_mtd'];
            $omzetLaptopMtd = (float)$mtd['omzet_laptop_mtd'];
            $omzetAksesorisMtd = (float)$mtd['omzet_aksesoris_mtd'];

            // Tambahkan Realisasi MTD dari Penjualan LSI untuk sales ini
            try {
                $lsiMtdStmt = $pdo->prepare('
                    SELECT COALESCE(SUM(jumlah), 0) AS lsi_omzet_mtd
                    FROM penjualan_lsi
                    WHERE LOWER(TRIM(nama_sales)) = LOWER(TRIM(:sales))
                      AND tanggal_transaksi BETWEEN :month_start AND :report_date
                ');
                $lsiMtdStmt->execute([
                    ':sales'       => $salesName,
                    ':month_start' => $monthStart,
                    ':report_date' => $reportDate,
                ]);
                $lsiOmzetMtd = (float)($lsiMtdStmt->fetchColumn() ?: 0);
                $totalRevenueMtd += $lsiOmzetMtd;
                $omzetLaptopMtd += $lsiOmzetMtd;
            } catch (Throwable $e) {
                // Abaikan jika tabel penjualan_lsi belum tersedia
            }

            // Estimasi Akhir Bulan = (Realisasi Laptop + Realisasi Aksesoris) / Hari Berjalan * Total Hari Bulan
            $estimasiRealisasi = $hariBerjalan > 0
                ? round((($omzetLaptopMtd + $omzetAksesorisMtd) / $hariBerjalan) * $totalHariBulan, 0)
                : 0.0;
            // Target Prorata (opsional) = (Target Laptop + Target Aksesoris) / Total Hari Bulan * Hari Berjalan
            $targetProrata = $totalHariBulan > 0
                ? round((($targetLaptop + $targetAksesoris) / $totalHariBulan) * $hariBerjalan, 0)
                : 0.0;

            // Transaksi pada hari reportDate
            $dayStmt = $pdo->prepare("
                SELECT id, no_faktur, nama_barang, qty, jumlah, harga_h, kelompok, merk, nama_customer, COALESCE(soa, '') AS soa
                FROM penjualan
                WHERE nama_sales = :sales
                  AND tanggal_transaksi = :report_date
                ORDER BY no_faktur ASC,
                         CASE WHEN {$laptopCond} THEN 0 ELSE 1 END ASC,
                         jumlah DESC,
                         id ASC
            ");
            $dayStmt->execute([
                ':sales'       => $salesName,
                ':report_date' => $reportDate,
            ]);
            $dayRows = $dayStmt->fetchAll();

            // Jika ada faktur hari ini yang SOA-nya belum terisi di DB, tarik otomatis dari ERP Report Penjualan
            $hasMissingSoa = false;
            foreach ($dayRows as $drCheck) {
                if (trim((string)($drCheck['no_faktur'] ?? '')) !== '' && trim((string)($drCheck['soa'] ?? '')) === '') {
                    $hasMissingSoa = true;
                    break;
                }
            }
            if ($hasMissingSoa && function_exists('erpSyncMissingSoaForMonth')) {
                if (erpSyncMissingSoaForMonth($pdo, $reportDate) > 0) {
                    $dayStmt->execute([
                        ':sales'       => $salesName,
                        ':report_date' => $reportDate,
                    ]);
                    $dayRows = $dayStmt->fetchAll();
                }
            }

            // Transaksi Penjualan LSI pada hari reportDate untuk sales ini (tampil di seksi khusus LSI)
            $lsiSalesToday = [];
            $lsiRevenueHariIni = 0.0;
            try {
                $lsiDayStmt = $pdo->prepare('
                    SELECT id, nama_barang, qty, jumlah, tier_harga, nama_customer
                    FROM penjualan_lsi
                    WHERE LOWER(TRIM(nama_sales)) = LOWER(TRIM(:sales))
                      AND tanggal_transaksi = :report_date
                    ORDER BY id ASC
                ');
                $lsiDayStmt->execute([
                    ':sales'       => $salesName,
                    ':report_date' => $reportDate,
                ]);
                foreach ($lsiDayStmt->fetchAll() as $lr) {
                    $lsiAmt = (float)$lr['jumlah'];
                    $lsiRevenueHariIni += $lsiAmt;
                    $lsiSalesToday[] = [
                        'id'            => (int)$lr['id'],
                        'nama_barang'   => (string)$lr['nama_barang'],
                        'qty'           => (int)$lr['qty'],
                        'tier_harga'    => (string)($lr['tier_harga'] ?? 'Pricetag'),
                        'jumlah'        => $lsiAmt,
                        'nama_customer' => (string)($lr['nama_customer'] ?? ''),
                    ];
                }
            } catch (Throwable $e) {
                // Abaikan jika tabel penjualan_lsi belum tersedia
            }

            $revenueHariIni = $lsiRevenueHariIni;
            $dealLaptopHariIni = 0;
            $laptopH2Today = 0;
            $laptopH1Today = 0;
            $laptopHdToday = 0;
            $invoicesMap = [];

            foreach ($dayRows as $row) {
                $jumlah = (float)$row['jumlah'];
                $qty = (int)$row['qty'];
                $hargaH = trim((string)($row['harga_h'] ?? '-'));
                $isLaptop = isLaptopTabletCategory($row['kelompok']);
                $revenueHariIni += $jumlah;
                if ($isLaptop) {
                    $dealLaptopHariIni += $qty;
                    if ($hargaH === 'H2') {
                        $laptopH2Today += $qty;
                    } elseif ($hargaH === 'H1') {
                        $laptopH1Today += $qty;
                    } elseif ($hargaH === 'HD' || $hargaH === '< HD') {
                        $laptopHdToday += $qty;
                    }
                }

                $fakturKey = trim((string)($row['no_faktur'] ?? ''));
                if ($fakturKey === '') {
                    $fakturKey = 'TANPA FAKTUR #' . $row['id'];
                }
                $rowSoa = trim((string)($row['soa'] ?? ''));
                if (!isset($invoicesMap[$fakturKey])) {
                    $invoicesMap[$fakturKey] = [
                        'no_faktur'  => $fakturKey,
                        'soa'        => $rowSoa,
                        'has_laptop' => false,
                        'items'      => [],
                    ];
                } elseif ($invoicesMap[$fakturKey]['soa'] === '' && $rowSoa !== '') {
                    $invoicesMap[$fakturKey]['soa'] = $rowSoa;
                }
                if ($isLaptop) {
                    $invoicesMap[$fakturKey]['has_laptop'] = true;
                }

                $invoicesMap[$fakturKey]['items'][] = [
                    'qty'         => $qty,
                    'nama_barang' => $row['nama_barang'],
                    'merk'        => $row['merk'] ?? '',
                    'harga_h'     => $hargaH,
                    'jumlah'      => $jumlah,
                    'kelompok'    => $row['kelompok'] ?? '',
                    'is_laptop'   => $isLaptop,
                    'soa'         => $rowSoa,
                ];
            }

            // Urutkan ulang item dalam setiap faktur: Laptop selalu paling atas
            $invoices = [];
            $dealAksesorisHariIni = 0;
            foreach ($invoicesMap as $inv) {
                usort($inv['items'], function ($a, $b) {
                    if ($a['is_laptop'] !== $b['is_laptop']) {
                        return $a['is_laptop'] ? -1 : 1;
                    }
                    return $b['jumlah'] <=> $a['jumlah'];
                });
                if (!$inv['has_laptop']) {
                    $hasPaidAcc = false;
                    foreach ($inv['items'] as $it) {
                        if ($it['jumlah'] > 0) {
                            $hasPaidAcc = true;
                            break;
                        }
                    }
                    if ($hasPaidAcc) {
                        $dealAksesorisHariIni++;
                    }
                }
                $invoices[] = $inv;
            }

            // Google Review bulan berjalan (total 1 bulan penuh agar selalu sama dengan Rekap Google Review)
            $monthEnd = date('Y-m-t', $reportTs);
            $grMonthStmt = $pdo->prepare('
                SELECT COALESCE(SUM(review_count), 0)
                FROM sales_google_reviews
                WHERE LOWER(TRIM(nama_sales)) = LOWER(TRIM(:sales))
                  AND tanggal BETWEEN :month_start AND :month_end
            ');
            $grMonthStmt->execute([
                ':sales'       => $salesName,
                ':month_start' => $monthStart,
                ':month_end'   => $monthEnd,
            ]);
            $googleReviewMonthTotal = (int)$grMonthStmt->fetchColumn();

            $grTodayStmt = $pdo->prepare('
                SELECT COALESCE(SUM(review_count), 0)
                FROM sales_google_reviews
                WHERE LOWER(TRIM(nama_sales)) = LOWER(TRIM(:sales)) AND tanggal = :report_date
            ');
            $grTodayStmt->execute([
                ':sales'       => $salesName,
                ':report_date' => $reportDate,
            ]);
            $googleReviewToday = (int)$grTodayStmt->fetchColumn();
            $googleReviewPrev = max(0, $googleReviewMonthTotal - $googleReviewToday);

            // Sell Out Aging bulan berjalan dari tabel laptop_aging (status Sudah Terjual sesuai Nama Sales)
            $monthNamesId = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ];
            $reportMonthNum = (int)date('n', $reportTs);
            $reportYearStr = date('Y', $reportTs);
            $expectedPeriode = ($monthNamesId[$reportMonthNum] ?? '') . ' ' . $reportYearStr;

            $agingSoldStmt = $pdo->prepare("
                SELECT id, periode, nama_barang, brand, sn, umur_hari, sales, tanggal_terjual
                FROM laptop_aging
                WHERE (
                    (sales IS NOT NULL AND TRIM(sales) <> '')
                    OR tanggal_terjual IS NOT NULL
                )
                AND umur_hari >= 150
                AND (
                    (tanggal_terjual BETWEEN :month_start AND :report_date)
                    OR (tanggal_terjual IS NULL AND LOWER(TRIM(periode)) = LOWER(:expected_periode))
                )
                ORDER BY tanggal_terjual ASC, id ASC
            ");
            $agingSoldStmt->execute([
                ':month_start'      => $monthStart,
                ':report_date'      => $reportDate,
                ':expected_periode' => $expectedPeriode,
            ]);
            $agingCandidates = $agingSoldStmt->fetchAll();

            $normFullSales = mb_strtolower(trim((string)preg_replace('/\s*-\s*promotor$/i', '', $salesName)));
            $sellOutAging = [];
            $seenAgingKeys = [];
            foreach ($agingCandidates as $ag) {
                $agSalesRaw = trim((string)($ag['sales'] ?? ''));
                if ($agSalesRaw === '') {
                    continue;
                }
                $normAgSales = mb_strtolower(trim((string)preg_replace('/\s*-\s*promotor$/i', '', $agSalesRaw)));
                $matched = ($normAgSales === $normFullSales)
                    || (mb_strlen($normAgSales) >= 3 && str_contains($normFullSales, $normAgSales))
                    || (mb_strlen($normFullSales) >= 3 && str_contains($normAgSales, $normFullSales));

                if ($matched) {
                    $snNorm = function_exists('agingNormalizeSnKey')
                        ? agingNormalizeSnKey((string)($ag['sn'] ?? ''))
                        : strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string)($ag['sn'] ?? ''))));
                    $dedupKey = $snNorm !== ''
                        ? ('SN:' . $snNorm)
                        : ('ITEM:' . mb_strtolower(trim((string)$ag['nama_barang'])) . '|' . (string)($ag['tanggal_terjual'] ?? ''));
                    if (isset($seenAgingKeys[$dedupKey])) {
                        continue;
                    }
                    $seenAgingKeys[$dedupKey] = true;

                    $sellOutAging[] = [
                        'id'              => (int)$ag['id'],
                        'nama_barang'     => (string)$ag['nama_barang'],
                        'brand'           => (string)($ag['brand'] ?? ''),
                        'sn'              => (string)($ag['sn'] ?? ''),
                        'sales'           => $agSalesRaw,
                        'tanggal_terjual' => $ag['tanggal_terjual'],
                    ];
                }
            }

            jsonResponse([
                'success' => true,
                'report'  => [
                    'nama_sales'             => $salesName,
                    'locked_sales'           => $lockedSales,
                    'sales_list'             => $lockedSales ? [$salesName] : $salesList,
                    'report_date'            => $reportDate,
                    'hari_berjalan'          => $hariBerjalan,
                    'total_hari_bulan'       => $totalHariBulan,
                    'target_all_revenue'     => $targetAll,
                    'target_laptop'          => $targetLaptop,
                    'target_aksesoris'       => $targetAksesoris,
                    'total_revenue_mtd'      => $totalRevenueMtd,
                    'omzet_laptop_mtd'       => $omzetLaptopMtd,
                    'omzet_aksesoris_mtd'    => $omzetAksesorisMtd,
                    'estimasi_realisasi'     => $estimasiRealisasi,
                    'target_prorata'         => $targetProrata,
                    'revenue_hari_ini'       => $revenueHariIni,
                    'deal_laptop_hari_ini'   => $dealLaptopHariIni,
                    'deal_aksesoris_hari_ini'=> $dealAksesorisHariIni,
                    'laptop_h2_today'        => $laptopH2Today,
                    'laptop_h1_today'        => $laptopH1Today,
                    'laptop_hd_today'        => $laptopHdToday,
                    'google_review_prev'     => $googleReviewPrev,
                    'google_review_today'    => $googleReviewToday,
                    'sell_out_aging'         => $sellOutAging,
                    'lsi_sales_today'        => $lsiSalesToday,
                    'invoices'               => $invoices,
                ],
            ]);
            break;
        }

        case 'daily_report_all': {
            $reqDate = trim((string)($_GET['date'] ?? ''));
            $realtimeSyncDateAll = ($reqDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqDate))
                ? $reqDate
                : date('Y-m-d');
            if (function_exists('erpRealtimeSyncForReport')) {
                erpRealtimeSyncForReport($pdo, $realtimeSyncDateAll, 10);
            }

            if ($reqDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqDate)) {
                $reportDate = $reqDate;
            } else {
                $latestAll = $pdo->query('SELECT MAX(tanggal_transaksi) FROM penjualan')->fetchColumn();
                $reportDate = $latestAll ?: date('Y-m-d');
            }

            $reportTs = strtotime($reportDate);
            $monthStart = date('Y-m-01', $reportTs);
            $hariBerjalan = (int)date('j', $reportTs);
            $totalHariBulan = (int)date('t', $reportTs);

            // Daftar semua sales aktif (yang punya transaksi atau akun sales aktif terhubung)
            $salesRows = $pdo->query("
                SELECT DISTINCT TRIM(nama_sales) AS nama_sales
                FROM penjualan
                WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''
                UNION
                SELECT DISTINCT TRIM(nama_sales) AS nama_sales
                FROM users
                WHERE role = 'sales' AND is_active = 1 AND nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''
                ORDER BY nama_sales ASC
            ")->fetchAll(PDO::FETCH_COLUMN);
            $salesList = array_values(array_unique(array_filter(array_map('trim', $salesRows), static fn($v) => $v !== '')));

            // 1. Target semua sales sesuai bulan & tahun tanggal report
            $reportBulanAll = (int)date('n', $reportTs);
            $reportTahunAll = (int)date('Y', $reportTs);
            $targetAllStmt = $pdo->prepare('
                SELECT nama_sales, target_all_revenue, target_laptop, target_aksesoris
                FROM target_sales
                WHERE periode_bulan = :bulan AND periode_tahun = :tahun
            ');
            $targetAllStmt->execute([
                ':bulan' => $reportBulanAll,
                ':tahun' => $reportTahunAll,
            ]);
            $targetMap = [];
            foreach ($targetAllStmt->fetchAll() as $tr) {
                $targetMap[trim((string)$tr['nama_sales'])] = [
                    'target_all_revenue' => (float)$tr['target_all_revenue'],
                    'target_laptop'      => (float)$tr['target_laptop'],
                    'target_aksesoris'   => (float)$tr['target_aksesoris'],
                ];
            }

            // 2. Realisasi MTD per sales
            $laptopCond = getPrimaryUnitSqlCond();

            $mtdStmt = $pdo->prepare("
                SELECT
                    TRIM(nama_sales) AS nama_sales,
                    COALESCE(SUM(jumlah), 0) AS total_revenue_mtd,
                    COALESCE(SUM(CASE WHEN {$laptopCond} THEN jumlah ELSE 0 END), 0) AS omzet_laptop_mtd,
                    COALESCE(SUM(CASE WHEN NOT {$laptopCond} THEN jumlah ELSE 0 END), 0) AS omzet_aksesoris_mtd
                FROM penjualan
                WHERE tanggal_transaksi BETWEEN :month_start AND :report_date
                GROUP BY TRIM(nama_sales)
            ");
            $mtdStmt->execute([':month_start' => $monthStart, ':report_date' => $reportDate]);
            $mtdMap = [];
            foreach ($mtdStmt->fetchAll() as $m) {
                $mtdMap[$m['nama_sales']] = [
                    'total_revenue_mtd'   => (float)$m['total_revenue_mtd'],
                    'omzet_laptop_mtd'    => (float)$m['omzet_laptop_mtd'],
                    'omzet_aksesoris_mtd' => (float)$m['omzet_aksesoris_mtd'],
                ];
            }

            // 2B. Tambahkan Realisasi MTD dari Penjualan LSI per sales
            try {
                $lsiMtdAllStmt = $pdo->prepare('
                    SELECT TRIM(nama_sales) AS nama_sales, COALESCE(SUM(jumlah), 0) AS lsi_omzet_mtd
                    FROM penjualan_lsi
                    WHERE tanggal_transaksi BETWEEN :month_start AND :report_date
                    GROUP BY TRIM(nama_sales)
                ');
                $lsiMtdAllStmt->execute([':month_start' => $monthStart, ':report_date' => $reportDate]);
                $salesKeyToCanonical = [];
                foreach ($salesList as $sn) {
                    $salesKeyToCanonical[strtolower($sn)] = $sn;
                }
                foreach ($lsiMtdAllStmt->fetchAll() as $lm) {
                    $rawName = trim((string)$lm['nama_sales']);
                    if ($rawName === '') continue;
                    $canon = $salesKeyToCanonical[strtolower($rawName)] ?? $rawName;
                    if (!isset($salesKeyToCanonical[strtolower($rawName)])) {
                        $salesList[] = $canon;
                        $salesKeyToCanonical[strtolower($rawName)] = $canon;
                    }
                    $amt = (float)$lm['lsi_omzet_mtd'];
                    if (!isset($mtdMap[$canon])) {
                        $mtdMap[$canon] = ['total_revenue_mtd' => 0.0, 'omzet_laptop_mtd' => 0.0, 'omzet_aksesoris_mtd' => 0.0];
                    }
                    $mtdMap[$canon]['total_revenue_mtd'] += $amt;
                    $mtdMap[$canon]['omzet_laptop_mtd'] += $amt;
                }
            } catch (Throwable $e) {
                // Abaikan jika tabel penjualan_lsi belum tersedia
            }

            // 3. Semua transaksi pada tanggal reportDate
            $dayStmt = $pdo->prepare("
                SELECT id, TRIM(nama_sales) AS nama_sales, no_faktur, nama_barang, qty, jumlah, harga_h, kelompok, merk, COALESCE(soa, '') AS soa
                FROM penjualan
                WHERE tanggal_transaksi = :report_date
                ORDER BY nama_sales ASC, no_faktur ASC,
                         CASE WHEN {$laptopCond} THEN 0 ELSE 1 END ASC,
                         jumlah DESC, id ASC
            ");
            $dayStmt->execute([':report_date' => $reportDate]);
            $allDayRows = $dayStmt->fetchAll();
            $hasMissingSoaPreview = false;
            foreach ($allDayRows as $drCheck) {
                if (trim((string)($drCheck['no_faktur'] ?? '')) !== '' && trim((string)($drCheck['soa'] ?? '')) === '') {
                    $hasMissingSoaPreview = true;
                    break;
                }
            }
            if ($hasMissingSoaPreview && function_exists('erpSyncMissingSoaForMonth')) {
                if (erpSyncMissingSoaForMonth($pdo, $reportDate) > 0) {
                    $dayStmt->execute([':report_date' => $reportDate]);
                    $allDayRows = $dayStmt->fetchAll();
                }
            }
            $dayBySales = [];
            foreach ($allDayRows as $row) {
                $dayBySales[$row['nama_sales']][] = $row;
            }

            // 3B. Transaksi Penjualan LSI pada tanggal reportDate (disimpan terpisah per sales untuk seksi LSI)
            $lsiDayBySales = [];
            try {
                $lsiDayAllStmt = $pdo->prepare('
                    SELECT id, TRIM(nama_sales) AS nama_sales, nama_barang, qty, jumlah, tier_harga, nama_customer
                    FROM penjualan_lsi
                    WHERE tanggal_transaksi = :report_date
                    ORDER BY nama_sales ASC, id ASC
                ');
                $lsiDayAllStmt->execute([':report_date' => $reportDate]);
                $salesKeyToCanonDay = [];
                foreach ($salesList as $sn) {
                    $salesKeyToCanonDay[strtolower($sn)] = $sn;
                }
                foreach ($lsiDayAllStmt->fetchAll() as $lr) {
                    $rawName = trim((string)$lr['nama_sales']);
                    if ($rawName === '') continue;
                    $canon = $salesKeyToCanonDay[strtolower($rawName)] ?? $rawName;
                    if (!isset($salesKeyToCanonDay[strtolower($rawName)])) {
                        $salesList[] = $canon;
                        $salesKeyToCanonDay[strtolower($rawName)] = $canon;
                    }
                    $lsiDayBySales[$canon][] = [
                        'id'            => (int)$lr['id'],
                        'nama_barang'   => (string)$lr['nama_barang'],
                        'qty'           => (int)$lr['qty'],
                        'tier_harga'    => (string)($lr['tier_harga'] ?? 'Pricetag'),
                        'jumlah'        => (float)$lr['jumlah'],
                        'nama_customer' => (string)($lr['nama_customer'] ?? ''),
                    ];
                }
            } catch (Throwable $e) {
                // Abaikan jika tabel penjualan_lsi belum tersedia
            }

            // 4. Google Review per sales (total 1 bulan penuh agar sinkron dengan Rekap Google Review)
            $monthEnd = date('Y-m-t', $reportTs);
            $grStmt = $pdo->prepare("
                SELECT
                    TRIM(nama_sales) AS nama_sales,
                    COALESCE(SUM(review_count), 0) AS gr_month_total,
                    COALESCE(SUM(CASE WHEN tanggal = :rd1 THEN review_count ELSE 0 END), 0) AS gr_today
                FROM sales_google_reviews
                WHERE tanggal BETWEEN :ms2 AND :me2
                GROUP BY TRIM(nama_sales)
            ");
            $grStmt->execute([
                ':rd1' => $reportDate,
                ':ms2' => $monthStart,
                ':me2' => $monthEnd,
            ]);
            $grMap = [];
            foreach ($grStmt->fetchAll() as $g) {
                $todayCnt = (int)$g['gr_today'];
                $monthTot = (int)$g['gr_month_total'];
                $grMap[$g['nama_sales']] = [
                    'prev'  => max(0, $monthTot - $todayCnt),
                    'today' => $todayCnt,
                ];
            }

            // 5. Sell Out Aging bulan berjalan
            $monthNamesId = [
                1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
            ];
            $expectedPeriode = ($monthNamesId[(int)date('n', $reportTs)] ?? '') . ' ' . date('Y', $reportTs);
            $agingStmt = $pdo->prepare("
                SELECT id, periode, nama_barang, brand, sn, umur_hari, sales, tanggal_terjual
                FROM laptop_aging
                WHERE ((sales IS NOT NULL AND TRIM(sales) <> '') OR tanggal_terjual IS NOT NULL)
                  AND umur_hari >= 150
                  AND ((tanggal_terjual BETWEEN :ms AND :rd) OR (tanggal_terjual IS NULL AND LOWER(TRIM(periode)) = LOWER(:per)))
                ORDER BY tanggal_terjual ASC, id ASC
            ");
            $agingStmt->execute([':ms' => $monthStart, ':rd' => $reportDate, ':per' => $expectedPeriode]);
            $agingCandidates = $agingStmt->fetchAll();

            // Susun laporan per sales
            $reports = [];
            $teamRevenueToday = 0.0;
            $teamLaptopToday = 0;

            foreach ($salesList as $sName) {
                $t = $targetMap[$sName] ?? ['target_all_revenue' => 0.0, 'target_laptop' => 0.0, 'target_aksesoris' => 0.0];
                $m = $mtdMap[$sName] ?? ['total_revenue_mtd' => 0.0, 'omzet_laptop_mtd' => 0.0, 'omzet_aksesoris_mtd' => 0.0];
                $estimasiRealisasi = $hariBerjalan > 0
                    ? round((($m['omzet_laptop_mtd'] + $m['omzet_aksesoris_mtd']) / $hariBerjalan) * $totalHariBulan, 0)
                    : 0.0;

                $lsiSalesTodayList = $lsiDayBySales[$sName] ?? [];
                $lsiRevSalesToday = 0.0;
                $lsiUnitSalesToday = 0;
                foreach ($lsiSalesTodayList as $lsiIt) {
                    $lsiRevSalesToday += (float)$lsiIt['jumlah'];
                    $lsiUnitSalesToday += (int)$lsiIt['qty'];
                }

                $revenueHariIni = $lsiRevSalesToday;
                $dealLaptopHariIni = 0;
                $laptopH2Today = 0;
                $laptopH1Today = 0;
                $laptopHdToday = 0;
                $invoicesMap = [];

                foreach (($dayBySales[$sName] ?? []) as $row) {
                    $jumlah = (float)$row['jumlah'];
                    $qty = (int)$row['qty'];
                    $hargaH = trim((string)($row['harga_h'] ?? '-'));
                    $isLaptop = isLaptopTabletCategory($row['kelompok']);
                    $revenueHariIni += $jumlah;
                    if ($isLaptop) {
                        $dealLaptopHariIni += $qty;
                        if ($hargaH === 'H2') $laptopH2Today += $qty;
                        elseif ($hargaH === 'H1') $laptopH1Today += $qty;
                        elseif ($hargaH === 'HD' || $hargaH === '< HD') $laptopHdToday += $qty;
                    }

                    $fakturKey = trim((string)($row['no_faktur'] ?? ''));
                    if ($fakturKey === '') $fakturKey = 'TANPA FAKTUR #' . $row['id'];
                    $rowSoa = trim((string)($row['soa'] ?? ''));
                    if (!isset($invoicesMap[$fakturKey])) {
                        $invoicesMap[$fakturKey] = [
                            'no_faktur'  => $fakturKey,
                            'soa'        => $rowSoa,
                            'has_laptop' => false,
                            'items'      => [],
                        ];
                    } elseif ($invoicesMap[$fakturKey]['soa'] === '' && $rowSoa !== '') {
                        $invoicesMap[$fakturKey]['soa'] = $rowSoa;
                    }
                    if ($isLaptop) $invoicesMap[$fakturKey]['has_laptop'] = true;
                    $invoicesMap[$fakturKey]['items'][] = [
                        'qty'         => $qty,
                        'nama_barang' => $row['nama_barang'],
                        'merk'        => $row['merk'] ?? '',
                        'harga_h'     => $hargaH,
                        'jumlah'      => $jumlah,
                        'kelompok'    => $row['kelompok'] ?? '',
                        'is_laptop'   => $isLaptop,
                        'soa'         => $rowSoa,
                    ];
                }

                $invoices = [];
                $dealAksesorisHariIni = 0;
                foreach ($invoicesMap as $inv) {
                    usort($inv['items'], static function ($a, $b) {
                        if ($a['is_laptop'] !== $b['is_laptop']) return $a['is_laptop'] ? -1 : 1;
                        return $b['jumlah'] <=> $a['jumlah'];
                    });
                    if (!$inv['has_laptop']) {
                        foreach ($inv['items'] as $it) {
                            if ($it['jumlah'] > 0) {
                                $dealAksesorisHariIni++;
                                break;
                            }
                        }
                    }
                    $invoices[] = $inv;
                }

                $normFull = mb_strtolower(trim((string)preg_replace('/\s*-\s*promotor$/i', '', $sName)));
                $sellOutAging = [];
                $seenAgingKeys = [];
                foreach ($agingCandidates as $ag) {
                    $agSalesRaw = trim((string)($ag['sales'] ?? ''));
                    if ($agSalesRaw === '') continue;
                    $normAg = mb_strtolower(trim((string)preg_replace('/\s*-\s*promotor$/i', '', $agSalesRaw)));
                    $matched = ($normAg === $normFull)
                        || (mb_strlen($normAg) >= 3 && str_contains($normFull, $normAg))
                        || (mb_strlen($normFull) >= 3 && str_contains($normAg, $normFull));
                    if ($matched) {
                        $snNorm = function_exists('agingNormalizeSnKey')
                            ? agingNormalizeSnKey((string)($ag['sn'] ?? ''))
                            : strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string)($ag['sn'] ?? ''))));
                        $dedupKey = $snNorm !== ''
                            ? ('SN:' . $snNorm)
                            : ('ITEM:' . mb_strtolower(trim((string)$ag['nama_barang'])) . '|' . (string)($ag['tanggal_terjual'] ?? ''));
                        if (isset($seenAgingKeys[$dedupKey])) {
                            continue;
                        }
                        $seenAgingKeys[$dedupKey] = true;

                        $sellOutAging[] = [
                            'id'              => (int)$ag['id'],
                            'nama_barang'     => (string)$ag['nama_barang'],
                            'brand'           => (string)($ag['brand'] ?? ''),
                            'sn'              => (string)($ag['sn'] ?? ''),
                            'sales'           => $agSalesRaw,
                            'tanggal_terjual' => $ag['tanggal_terjual'],
                        ];
                    }
                }

                $gr = $grMap[$sName] ?? ['prev' => 0, 'today' => 0];
                $teamRevenueToday += $revenueHariIni;
                $teamLaptopToday += ($dealLaptopHariIni + $lsiUnitSalesToday);

                $reports[] = [
                    'nama_sales'              => $sName,
                    'report_date'             => $reportDate,
                    'hari_berjalan'           => $hariBerjalan,
                    'total_hari_bulan'        => $totalHariBulan,
                    'target_all_revenue'      => $t['target_all_revenue'],
                    'target_laptop'           => $t['target_laptop'],
                    'target_aksesoris'        => $t['target_aksesoris'],
                    'total_revenue_mtd'       => $m['total_revenue_mtd'],
                    'omzet_laptop_mtd'        => $m['omzet_laptop_mtd'],
                    'omzet_aksesoris_mtd'     => $m['omzet_aksesoris_mtd'],
                    'estimasi_realisasi'      => $estimasiRealisasi,
                    'revenue_hari_ini'        => $revenueHariIni,
                    'deal_laptop_hari_ini'    => $dealLaptopHariIni,
                    'deal_aksesoris_hari_ini' => $dealAksesorisHariIni,
                    'laptop_h2_today'         => $laptopH2Today,
                    'laptop_h1_today'         => $laptopH1Today,
                    'laptop_hd_today'         => $laptopHdToday,
                    'google_review_prev'      => $gr['prev'],
                    'google_review_today'     => $gr['today'],
                    'sell_out_aging'          => $sellOutAging,
                    'lsi_sales_today'         => $lsiSalesTodayList,
                    'invoices'                => $invoices,
                ];
            }

            // Urutkan berdasarkan Revenue Hari Ini terbanyak (tie-breaker Total Revenue MTD, lalu nama)
            usort($reports, static function ($a, $b) {
                if ($b['revenue_hari_ini'] !== $a['revenue_hari_ini']) {
                    return $b['revenue_hari_ini'] <=> $a['revenue_hari_ini'];
                }
                if ($b['total_revenue_mtd'] !== $a['total_revenue_mtd']) {
                    return $b['total_revenue_mtd'] <=> $a['total_revenue_mtd'];
                }
                return strcmp($a['nama_sales'], $b['nama_sales']);
            });

            $championName = null;
            $championRevenue = 0.0;
            foreach ($reports as $idx => &$rep) {
                $rep['rank'] = $idx + 1;
                $isChamp = ($idx === 0 && $rep['revenue_hari_ini'] > 0);
                $rep['is_champion'] = $isChamp;
                if ($isChamp) {
                    $championName = $rep['nama_sales'];
                    $championRevenue = $rep['revenue_hari_ini'];
                }
            }
            unset($rep);

            jsonResponse([
                'success' => true,
                'meta'    => [
                    'report_date'        => $reportDate,
                    'hari_berjalan'      => $hariBerjalan,
                    'total_hari_bulan'   => $totalHariBulan,
                    'active_sales_count' => count($reports),
                    'team_revenue_today' => $teamRevenueToday,
                    'team_laptop_today'  => $teamLaptopToday,
                    'champion_sales'     => $championName,
                    'champion_revenue'   => $championRevenue,
                ],
                'reports' => $reports,
            ]);
            break;
        }

        case 'save_google_review': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = getJsonBody();
            $isSalesRole = ($authUser['role'] ?? '') !== 'super_admin';
            $linkedSales = trim((string)($authUser['nama_sales'] ?? ''));

            $salesName = ($isSalesRole && $linkedSales !== '')
                ? $linkedSales
                : trim((string)($input['nama_sales'] ?? ''));
            $tanggal = trim((string)($input['tanggal'] ?? ''));
            $reviewCount = max(0, (int)($input['review_count'] ?? 0));

            if ($salesName === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
                jsonResponse(['success' => false, 'message' => 'Nama sales dan tanggal tidak valid.'], 422);
            }

            $stmt = $pdo->prepare('
                INSERT INTO sales_google_reviews (nama_sales, tanggal, review_count)
                VALUES (:sales, :tanggal, :review_count)
                ON DUPLICATE KEY UPDATE review_count = VALUES(review_count)
            ');
            $stmt->execute([
                ':sales'        => $salesName,
                ':tanggal'      => $tanggal,
                ':review_count' => $reviewCount,
            ]);

            jsonResponse([
                'success' => true,
                'message' => 'Google Review hari ini berhasil disimpan.',
            ]);
            break;
        }

        case 'list': {
            [$where, $params] = buildFilterWhere($_GET);

            $allowedSort = [
                'id'                => 'id',
                'nama_sales'        => 'nama_sales',
                'tanggal_transaksi' => 'tanggal_transaksi',
                'nama_barang'       => 'nama_barang',
                'qty'               => 'qty',
                'jumlah'            => 'jumlah',
                'harga_h'           => 'harga_h',
            ];
            $sortBy = $allowedSort[$_GET['sort_by'] ?? 'tanggal_transaksi'] ?? 'tanggal_transaksi';
            $sortDir = strtoupper((string)($_GET['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = min(200, max(5, (int)($_GET['per_page'] ?? 20)));
            $offset = ($page - 1) * $perPage;

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM penjualan WHERE {$where}");
            $countStmt->execute($params);
            $totalRows = (int)$countStmt->fetchColumn();

            $sumStmt = $pdo->prepare("SELECT COALESCE(SUM(qty),0) AS sum_qty, COALESCE(SUM(jumlah),0) AS sum_jumlah FROM penjualan WHERE {$where}");
            $sumStmt->execute($params);
            $totals = $sumStmt->fetch();

            $sql = "
                SELECT id, nama_sales, tanggal_transaksi, nama_barang, qty, jumlah, harga_h, no_faktur, nama_customer, kelompok, merk, sn
                FROM penjualan
                WHERE {$where}
                ORDER BY {$sortBy} {$sortDir}, id ASC
                LIMIT :limit OFFSET :offset
            ";
            $stmt = $pdo->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $rows = array_map(fn($r) => [
                'id'                => (int)$r['id'],
                'nama_sales'        => $r['nama_sales'],
                'tanggal_transaksi' => $r['tanggal_transaksi'],
                'nama_barang'       => $r['nama_barang'],
                'qty'               => (int)$r['qty'],
                'jumlah'            => (float)$r['jumlah'],
                'harga_h'           => $r['harga_h'],
                'no_faktur'         => $r['no_faktur'],
                'nama_customer'     => $r['nama_customer'],
                'kelompok'          => $r['kelompok'],
                'merk'              => $r['merk'],
                'sn'                => $r['sn'],
            ], $stmt->fetchAll());

            jsonResponse([
                'success'    => true,
                'data'       => $rows,
                'pagination' => [
                    'page'        => $page,
                    'per_page'    => $perPage,
                    'total_rows'  => $totalRows,
                    'total_pages' => max(1, (int)ceil($totalRows / $perPage)),
                ],
                'totals'     => [
                    'qty'    => (int)$totals['sum_qty'],
                    'jumlah' => (float)$totals['sum_jumlah'],
                ],
            ]);
            break;
        }

        case 'create': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = getJsonBody();

            $namaSales = trim((string)($input['nama_sales'] ?? ''));
            $tanggal = trim((string)($input['tanggal_transaksi'] ?? ''));
            $namaBarang = trim((string)($input['nama_barang'] ?? ''));
            $qty = (int)($input['qty'] ?? 0);
            $jumlah = (float)($input['jumlah'] ?? 0);
            $hargaH = trim((string)($input['harga_h'] ?? ''));
            $noFaktur = trim((string)($input['no_faktur'] ?? '')) ?: null;
            $namaCustomer = trim((string)($input['nama_customer'] ?? '')) ?: null;
            $kelompok = trim((string)($input['kelompok'] ?? '')) ?: null;
            $snRaw = trim((string)($input['sn'] ?? ''));
            $sn = ($snRaw !== '' && $snRaw !== '-') ? mb_substr($snRaw, 0, 120) : null;

            if ($namaSales === '' || $namaBarang === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $qty <= 0 || $hargaH === '') {
                jsonResponse(['success' => false, 'message' => 'Lengkapi seluruh kolom wajib: Nama Sales, Tanggal Transaksi, Nama Barang, Qty (> 0), dan Harga (Kolom H).'], 422);
            }

            $stmt = $pdo->prepare("
                INSERT INTO penjualan (nama_sales, tanggal_transaksi, nama_barang, qty, jumlah, harga_h, no_faktur, nama_customer, kelompok, sn)
                VALUES (:nama_sales, :tanggal_transaksi, :nama_barang, :qty, :jumlah, :harga_h, :no_faktur, :nama_customer, :kelompok, :sn)
            ");
            $stmt->execute([
                ':nama_sales'        => $namaSales,
                ':tanggal_transaksi' => $tanggal,
                ':nama_barang'       => $namaBarang,
                ':qty'               => $qty,
                ':jumlah'            => max(0, $jumlah),
                ':harga_h'           => $hargaH,
                ':no_faktur'         => $noFaktur,
                ':nama_customer'     => $namaCustomer,
                ':kelompok'          => $kelompok,
                ':sn'                => $sn,
            ]);

            $newTxId = (int)$pdo->lastInsertId();
            syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);

            jsonResponse([
                'success' => true,
                'message' => 'Data transaksi berhasil ditambahkan.',
                'id'      => $newTxId,
            ], 201);
            break;
        }

        case 'update': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = getJsonBody();

            $id = (int)($input['id'] ?? 0);
            $namaSales = trim((string)($input['nama_sales'] ?? ''));
            $tanggal = trim((string)($input['tanggal_transaksi'] ?? ''));
            $namaBarang = trim((string)($input['nama_barang'] ?? ''));
            $qty = (int)($input['qty'] ?? 0);
            $jumlah = (float)($input['jumlah'] ?? 0);
            $hargaH = trim((string)($input['harga_h'] ?? ''));
            $noFaktur = trim((string)($input['no_faktur'] ?? '')) ?: null;
            $namaCustomer = trim((string)($input['nama_customer'] ?? '')) ?: null;
            $kelompok = trim((string)($input['kelompok'] ?? '')) ?: null;
            $snRaw = trim((string)($input['sn'] ?? ''));
            $sn = ($snRaw !== '' && $snRaw !== '-') ? mb_substr($snRaw, 0, 120) : null;

            if ($id <= 0 || $namaSales === '' || $namaBarang === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $qty <= 0 || $hargaH === '') {
                jsonResponse(['success' => false, 'message' => 'Data tidak lengkap atau ID tidak valid.'], 422);
            }

            $stmt = $pdo->prepare("
                UPDATE penjualan
                SET nama_sales = :nama_sales,
                    tanggal_transaksi = :tanggal_transaksi,
                    nama_barang = :nama_barang,
                    qty = :qty,
                    jumlah = :jumlah,
                    harga_h = :harga_h,
                    no_faktur = :no_faktur,
                    nama_customer = :nama_customer,
                    kelompok = :kelompok,
                    sn = :sn
                WHERE id = :id
            ");
            $stmt->execute([
                ':id'                => $id,
                ':nama_sales'        => $namaSales,
                ':tanggal_transaksi' => $tanggal,
                ':nama_barang'       => $namaBarang,
                ':qty'               => $qty,
                ':jumlah'            => max(0, $jumlah),
                ':harga_h'           => $hargaH,
                ':no_faktur'         => $noFaktur,
                ':nama_customer'     => $namaCustomer,
                ':kelompok'          => $kelompok,
                ':sn'                => $sn,
            ]);

            syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);

            jsonResponse([
                'success' => true,
                'message' => 'Data transaksi berhasil diperbarui.',
            ]);
            break;
        }

        case 'delete': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = getJsonBody();
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                jsonResponse(['success' => false, 'message' => 'ID tidak valid.'], 422);
            }

            $stmt = $pdo->prepare('DELETE FROM penjualan WHERE id = :id');
            $stmt->execute([':id' => $id]);
            syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);

            jsonResponse([
                'success' => true,
                'message' => 'Data transaksi berhasil dihapus.',
            ]);
            break;
        }

        case 'import_csv': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
                jsonResponse(['success' => false, 'message' => 'File CSV gagal diunggah atau belum dipilih.'], 422);
            }

            $mode = ($_POST['mode'] ?? 'append') === 'replace' ? 'replace' : 'append';
            $records = parseSalesCsvFile($_FILES['csv_file']['tmp_name']);
            if (empty($records)) {
                jsonResponse(['success' => false, 'message' => 'Tidak ada baris transaksi valid yang ditemukan pada file CSV.'], 422);
            }

            $pdo->beginTransaction();
            try {
                if ($mode === 'replace') {
                    $pdo->exec('DELETE FROM penjualan');
                }
                $stmt = $pdo->prepare("
                    INSERT INTO penjualan
                        (nama_sales, tanggal_transaksi, nama_barang, qty, jumlah, harga_h, no_faktur, nama_customer, kelompok, merk, sn)
                    VALUES
                        (:nama_sales, :tanggal_transaksi, :nama_barang, :qty, :jumlah, :harga_h, :no_faktur, :nama_customer, :kelompok, :merk, :sn)
                ");
                foreach ($records as $r) {
                    $stmt->execute([
                        ':nama_sales'        => $r['nama_sales'],
                        ':tanggal_transaksi' => $r['tanggal_transaksi'],
                        ':nama_barang'       => $r['nama_barang'],
                        ':qty'               => $r['qty'],
                        ':jumlah'            => $r['jumlah'],
                        ':harga_h'           => $r['harga_h'],
                        ':no_faktur'         => $r['no_faktur'],
                        ':nama_customer'     => $r['nama_customer'],
                        ':kelompok'          => $r['kelompok'],
                        ':merk'              => $r['merk'],
                        ':sn'                => $r['sn'] ?? null,
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);

            jsonResponse([
                'success'  => true,
                'message'  => sprintf('Berhasil mengimpor %d baris transaksi (%s).', count($records), $mode === 'replace' ? 'Ganti Semua Data' : 'Tambahkan Data'),
                'imported' => count($records),
            ]);
            break;
        }

        case 'targets': {
            $bulanParam = trim((string)($_GET['bulan'] ?? ''));
            $tahunParam = trim((string)($_GET['tahun'] ?? ''));

            $curBulan = (int)date('n');
            $curTahun = (int)date('Y');

            $filterBulan = ($bulanParam === 'ALL') ? 'ALL' : (($bulanParam !== '' && ctype_digit($bulanParam) && (int)$bulanParam >= 1 && (int)$bulanParam <= 12) ? (int)$bulanParam : $curBulan);
            $filterTahun = ($tahunParam === 'ALL') ? 'ALL' : (($tahunParam !== '' && ctype_digit($tahunParam) && (int)$tahunParam >= 2000 && (int)$tahunParam <= 2100) ? (int)$tahunParam : $curTahun);

            $whereParts = ['1=1'];
            $tParams = [];
            if ($filterBulan !== 'ALL') {
                $whereParts[] = 'periode_bulan = :bulan';
                $tParams[':bulan'] = $filterBulan;
            }
            if ($filterTahun !== 'ALL') {
                $whereParts[] = 'periode_tahun = :tahun';
                $tParams[':tahun'] = $filterTahun;
            }
            $whereSql = implode(' AND ', $whereParts);

            $stmt = $pdo->prepare("
                SELECT id, nama_sales, periode_bulan, periode_tahun,
                       target_all_revenue, target_laptop, target_aksesoris,
                       target_qty_laptop, target_kla_care, target_norton, target_screen_guard, updated_at
                FROM target_sales
                WHERE {$whereSql}
                ORDER BY periode_tahun DESC, periode_bulan DESC, nama_sales ASC
            ");
            $stmt->execute($tParams);
            $rows = $stmt->fetchAll();

            // Gabungkan nama sales dari penjualan, users aktif, dan target_sales
            $salesNames = [];
            $salesQueries = [
                "SELECT DISTINCT TRIM(nama_sales) AS nm FROM penjualan WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
                "SELECT DISTINCT TRIM(COALESCE(NULLIF(nama_sales, ''), nama_lengkap)) AS nm FROM users WHERE role = 'sales' AND is_active = 1",
                "SELECT DISTINCT TRIM(nama_sales) AS nm FROM target_sales WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
            ];
            foreach ($salesQueries as $sq) {
                try {
                    foreach ($pdo->query($sq)->fetchAll(PDO::FETCH_COLUMN) as $nm) {
                        $clean = trim((string)$nm);
                        if ($clean !== '') {
                            $salesNames[$clean] = $clean;
                        }
                    }
                } catch (Throwable $e) {
                    // Abaikan jika tabel kosong
                }
            }
            $salesList = array_values($salesNames);
            natcasesort($salesList);
            $salesList = array_values($salesList);

            $activeYearInt = is_int($filterTahun) ? $filterTahun : $curTahun;

            jsonResponse([
                'success'         => true,
                'data'            => array_map(fn($r) => [
                    'id'                  => (int)$r['id'],
                    'nama_sales'          => $r['nama_sales'],
                    'periode_bulan'       => (int)$r['periode_bulan'],
                    'periode_tahun'       => (int)$r['periode_tahun'],
                    'target_all_revenue'  => (float)$r['target_all_revenue'],
                    'target_laptop'       => (float)$r['target_laptop'],
                    'target_aksesoris'    => (float)$r['target_aksesoris'],
                    'target_qty_laptop'   => (int)$r['target_qty_laptop'],
                    'target_kla_care'     => (int)$r['target_kla_care'],
                    'target_norton'       => (int)$r['target_norton'],
                    'target_screen_guard' => (int)$r['target_screen_guard'],
                    'updated_at'          => $r['updated_at'],
                ], $rows),
                'sales'           => $salesList,
                'available_years' => fetchAvailableTargetYears($pdo, $activeYearInt),
                'periode'         => [
                    'bulan' => $filterBulan,
                    'tahun' => $filterTahun,
                ],
            ]);
            break;
        }

        case 'save_target': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = getJsonBody();
            $namaSales = trim((string)($input['nama_sales'] ?? ''));
            $periodeBulan = (int)($input['periode_bulan'] ?? date('n'));
            $periodeTahun = (int)($input['periode_tahun'] ?? date('Y'));
            $rawRevenue = $input['target_all_revenue'] ?? 0;
            if (is_string($rawRevenue)) {
                $clean = preg_replace('/[^\d]/', '', $rawRevenue);
                $targetAll = $clean !== '' ? (float)$clean : 0.0;
            } else {
                $targetAll = max(0.0, (float)$rawRevenue);
            }

            $targetQtyLaptop = max(0, (int)($input['target_qty_laptop'] ?? 0));
            $targetKlaCare = max(0, (int)($input['target_kla_care'] ?? 0));
            $targetNorton = max(0, (int)($input['target_norton'] ?? 0));
            $targetScreenGuard = max(0, (int)($input['target_screen_guard'] ?? 0));

            if ($namaSales === '') {
                jsonResponse(['success' => false, 'message' => 'Pilih Nama Sales terlebih dahulu.'], 422);
            }
            if ($periodeBulan < 1 || $periodeBulan > 12) {
                jsonResponse(['success' => false, 'message' => 'Periode bulan tidak valid (1–12).'], 422);
            }
            if ($periodeTahun < 2000 || $periodeTahun > 2100) {
                jsonResponse(['success' => false, 'message' => 'Periode tahun tidak valid.'], 422);
            }
            if ($targetAll <= 0 && $targetQtyLaptop <= 0 && $targetKlaCare <= 0 && $targetNorton <= 0 && $targetScreenGuard <= 0) {
                jsonResponse(['success' => false, 'message' => 'Masukkan minimal satu nilai target lebih dari 0.'], 422);
            }

            $targetLaptop = round($targetAll * 0.90, 2);
            $targetAksesoris = round($targetAll * 0.10, 2);

            $stmt = $pdo->prepare("
                INSERT INTO target_sales
                    (nama_sales, periode_bulan, periode_tahun, target_all_revenue, target_laptop, target_aksesoris, target_qty_laptop, target_kla_care, target_norton, target_screen_guard)
                VALUES
                    (:nama_sales, :periode_bulan, :periode_tahun, :target_all, :target_laptop, :target_aksesoris, :target_qty_laptop, :target_kla_care, :target_norton, :target_screen_guard)
                ON DUPLICATE KEY UPDATE
                    target_all_revenue  = VALUES(target_all_revenue),
                    target_laptop       = VALUES(target_laptop),
                    target_aksesoris    = VALUES(target_aksesoris),
                    target_qty_laptop   = VALUES(target_qty_laptop),
                    target_kla_care     = VALUES(target_kla_care),
                    target_norton       = VALUES(target_norton),
                    target_screen_guard = VALUES(target_screen_guard)
            ");
            $stmt->execute([
                ':nama_sales'          => $namaSales,
                ':periode_bulan'       => $periodeBulan,
                ':periode_tahun'       => $periodeTahun,
                ':target_all'          => $targetAll,
                ':target_laptop'       => $targetLaptop,
                ':target_aksesoris'    => $targetAksesoris,
                ':target_qty_laptop'   => $targetQtyLaptop,
                ':target_kla_care'     => $targetKlaCare,
                ':target_norton'       => $targetNorton,
                ':target_screen_guard' => $targetScreenGuard,
            ]);

            $periodeLabel = getIndonesianMonthName($periodeBulan) . ' ' . $periodeTahun;

            jsonResponse([
                'success' => true,
                'message' => "Target sales untuk {$namaSales} ({$periodeLabel}) berhasil disimpan.",
                'data'    => [
                    'nama_sales'          => $namaSales,
                    'periode_bulan'       => $periodeBulan,
                    'periode_tahun'       => $periodeTahun,
                    'target_all_revenue'  => $targetAll,
                    'target_laptop'       => $targetLaptop,
                    'target_aksesoris'    => $targetAksesoris,
                    'target_qty_laptop'   => $targetQtyLaptop,
                    'target_kla_care'     => $targetKlaCare,
                    'target_norton'       => $targetNorton,
                    'target_screen_guard' => $targetScreenGuard,
                ],
            ]);
            break;
        }

        case 'delete_target': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = getJsonBody();
            $namaSales = trim((string)($input['nama_sales'] ?? ''));
            $id = (int)($input['id'] ?? 0);
            $periodeBulan = (int)($input['periode_bulan'] ?? 0);
            $periodeTahun = (int)($input['periode_tahun'] ?? 0);

            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM target_sales WHERE id = :id');
                $stmt->execute([':id' => $id]);
            } elseif ($namaSales !== '' && $periodeBulan >= 1 && $periodeBulan <= 12 && $periodeTahun >= 2000) {
                $stmt = $pdo->prepare('DELETE FROM target_sales WHERE nama_sales = :nama_sales AND periode_bulan = :bulan AND periode_tahun = :tahun');
                $stmt->execute([
                    ':nama_sales' => $namaSales,
                    ':bulan'      => $periodeBulan,
                    ':tahun'      => $periodeTahun,
                ]);
            } elseif ($namaSales !== '') {
                $stmt = $pdo->prepare('DELETE FROM target_sales WHERE nama_sales = :nama_sales');
                $stmt->execute([':nama_sales' => $namaSales]);
            } else {
                jsonResponse(['success' => false, 'message' => 'ID atau Nama Sales tidak valid.'], 422);
            }

            jsonResponse([
                'success' => true,
                'message' => 'Target sales berhasil dihapus.',
            ]);
            break;
        }

        case 'preview_sync': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = getJsonBody();
            $allowedModes = ['faktur_date', 'faktur_only', 'date_range', 'replace_all'];
            $syncMode = in_array($input['sync_mode'] ?? 'faktur_date', $allowedModes, true)
                ? $input['sync_mode']
                : 'faktur_date';
            $rawRows = is_array($input['rows'] ?? null) ? $input['rows'] : [];

            $normalized = normalizeUploadedRecords($rawRows);
            $records = $normalized['records'];
            if (empty($records)) {
                jsonResponse(['success' => false, 'message' => 'Tidak ada baris transaksi valid yang ditemukan. Periksa pemetaan kolom file Excel Anda.'], 422);
            }

            $analysis = analyzeSyncImpact($pdo, $records, $syncMode);
            unset($analysis['fakturs']);
            $analysis['skipped_rows'] = $normalized['skipped'];

            jsonResponse([
                'success' => true,
                'preview' => $analysis,
                'sample'  => array_slice($records, 0, 5),
            ]);
            break;
        }

        case 'sync_excel': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = getJsonBody();
            $allowedModes = ['faktur_date', 'faktur_only', 'date_range', 'replace_all'];
            $syncMode = in_array($input['sync_mode'] ?? 'faktur_date', $allowedModes, true)
                ? $input['sync_mode']
                : 'faktur_date';
            $filename = trim((string)($input['filename'] ?? 'upload-excel.xlsx'));
            $rawRows = is_array($input['rows'] ?? null) ? $input['rows'] : [];

            $normalized = normalizeUploadedRecords($rawRows);
            $records = $normalized['records'];
            if (empty($records)) {
                jsonResponse(['success' => false, 'message' => 'Tidak ada baris transaksi valid yang dapat disimpan.'], 422);
            }

            $analysis = analyzeSyncImpact($pdo, $records, $syncMode);
            if ($syncMode === 'faktur_only' && $analysis['total_faktur'] === 0) {
                jsonResponse(['success' => false, 'message' => 'Mode "Per No. Faktur" membutuhkan kolom No. Faktur yang terisi. Gunakan mode "Rentang Tanggal" atau "No. Faktur & Rentang Tanggal".'], 422);
            }

            $pdo->beginTransaction();
            try {
                $rowsReplaced = executeSyncDelete($pdo, $analysis, $syncMode);

                $insertStmt = $pdo->prepare("
                    INSERT INTO penjualan
                        (nama_sales, tanggal_transaksi, nama_barang, qty, jumlah, harga_h, no_faktur, nama_customer, kelompok, merk, sn)
                    VALUES
                        (:nama_sales, :tanggal_transaksi, :nama_barang, :qty, :jumlah, :harga_h, :no_faktur, :nama_customer, :kelompok, :merk, :sn)
                ");
                foreach ($records as $r) {
                    $insertStmt->execute([
                        ':nama_sales'        => $r['nama_sales'],
                        ':tanggal_transaksi' => $r['tanggal_transaksi'],
                        ':nama_barang'       => $r['nama_barang'],
                        ':qty'               => $r['qty'],
                        ':jumlah'            => $r['jumlah'],
                        ':harga_h'           => $r['harga_h'],
                        ':no_faktur'         => $r['no_faktur'],
                        ':nama_customer'     => $r['nama_customer'],
                        ':kelompok'          => $r['kelompok'],
                        ':merk'              => $r['merk'],
                        ':sn'                => $r['sn'] ?? null,
                    ]);
                }

                $logStmt = $pdo->prepare("
                    INSERT INTO import_logs
                        (filename, sync_mode, date_from, date_to, total_faktur, rows_replaced, rows_inserted, total_omzet)
                    VALUES
                        (:filename, :sync_mode, :date_from, :date_to, :total_faktur, :rows_replaced, :rows_inserted, :total_omzet)
                ");
                $logStmt->execute([
                    ':filename'      => substr($filename, 0, 255),
                    ':sync_mode'     => $syncMode,
                    ':date_from'     => $analysis['date_from'],
                    ':date_to'       => $analysis['date_to'],
                    ':total_faktur'  => $analysis['total_faktur'],
                    ':rows_replaced' => $rowsReplaced,
                    ':rows_inserted' => count($records),
                    ':total_omzet'   => $analysis['total_omzet'],
                ]);

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);

            $modeLabels = [
                'faktur_date' => 'No. Faktur & Rentang Tanggal',
                'faktur_only' => 'Per No. Faktur',
                'date_range'  => 'Per Rentang Tanggal',
                'replace_all' => 'Ganti Seluruh Data',
            ];

            jsonResponse([
                'success' => true,
                'message' => sprintf(
                    'Sinkronisasi berhasil (%s): %d baris baru/terupdate disimpan (%d baris lama diperbarui).',
                    $modeLabels[$syncMode],
                    count($records),
                    $rowsReplaced
                ),
                'summary' => [
                    'rows_inserted'   => count($records),
                    'rows_replaced'   => $rowsReplaced,
                    'total_faktur'    => $analysis['total_faktur'],
                    'faktur_existing' => $analysis['faktur_existing'],
                    'faktur_new'      => $analysis['faktur_new'],
                    'date_from'       => $analysis['date_from'],
                    'date_to'         => $analysis['date_to'],
                    'total_omzet'     => $analysis['total_omzet'],
                ],
            ]);
            break;
        }

        case 'import_logs': {
            $rows = $pdo->query("
                SELECT id, filename, sync_mode, date_from, date_to, total_faktur, rows_replaced, rows_inserted, total_omzet, created_at
                FROM import_logs
                ORDER BY id DESC
                LIMIT 10
            ")->fetchAll();

            jsonResponse([
                'success' => true,
                'data'    => array_map(fn($r) => [
                    'id'            => (int)$r['id'],
                    'filename'      => $r['filename'],
                    'sync_mode'     => $r['sync_mode'],
                    'date_from'     => $r['date_from'],
                    'date_to'       => $r['date_to'],
                    'total_faktur'  => (int)$r['total_faktur'],
                    'rows_replaced' => (int)$r['rows_replaced'],
                    'rows_inserted' => (int)$r['rows_inserted'],
                    'total_omzet'   => (float)$r['total_omzet'],
                    'created_at'    => $r['created_at'],
                ], $rows),
            ]);
            break;
        }

        case 'reset_seed': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                jsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $pdo->exec('TRUNCATE TABLE penjualan');
            $count = seedDefaultCsvData($pdo);
            syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);
            jsonResponse([
                'success' => true,
                'message' => "Data berhasil dikembalikan ke dataset awal ({$count} baris).",
                'count'   => $count,
            ]);
            break;
        }

        case 'export_csv': {
            [$where, $params] = buildFilterWhere($_GET);
            $stmt = $pdo->prepare("
                SELECT id, nama_sales, tanggal_transaksi, nama_barang, sn, qty, jumlah, harga_h, no_faktur, nama_customer
                FROM penjualan
                WHERE {$where}
                ORDER BY tanggal_transaksi ASC, id ASC
            ");
            $stmt->execute($params);

            $filename = 'laporan-penjualan-kla-' . date('Ymd-His') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');

            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel langsung membaca karakter dengan benar
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['No', 'Nama Sales', 'Tanggal Transaksi', 'Nama Barang', 'SN', 'Qty', 'Jumlah', 'Harga [Kolom H]', 'No. Faktur', 'Nama Customer']);

            $no = 1;
            while ($row = $stmt->fetch()) {
                fputcsv($out, [
                    $no++,
                    $row['nama_sales'],
                    $row['tanggal_transaksi'],
                    $row['nama_barang'],
                    $row['sn'] ?? '',
                    $row['qty'],
                    $row['jumlah'],
                    $row['harga_h'],
                    $row['no_faktur'] ?? '',
                    $row['nama_customer'] ?? '',
                ]);
            }
            fclose($out);
            exit;
        }

        default:
            jsonResponse(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
    }
} catch (PDOException $e) {
    jsonResponse([
        'success'    => false,
        'error_type' => 'database',
        'message'    => 'Gagal terhubung ke database MySQL (XAMPP). Pastikan service MySQL aktif di XAMPP Control Panel. Detail: ' . $e->getMessage(),
    ], 500);
} catch (Throwable $e) {
    jsonResponse([
        'success' => false,
        'message' => $e->getMessage(),
    ], 500);
}
