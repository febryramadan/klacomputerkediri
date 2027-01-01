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

function plAgingPeriodScore(string $periode): int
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
    return $year > 0 ? (($year * 100) + $month) : 0;
}

function plStripColorSuffix(string $name): string
{
    $clean = trim($name);
    if (str_contains($clean, ' - ')) {
        $stripped = preg_replace('/\s+-\s+[^-]+$/u', '', $clean);
        if (is_string($stripped) && trim($stripped) !== '') {
            return trim($stripped);
        }
    }
    return $clean;
}

function plCompactAlnum(string $str): string
{
    $lower = mb_strtolower(trim($str));
    $out = preg_replace('/[^a-z0-9]+/u', '', $lower);
    return is_string($out) ? $out : '';
}

function plStripBrandPrefix(string $name, string $brand): string
{
    $clean = trim($name);
    $b = trim($brand);
    if ($b !== '' && stripos($clean, $b) === 0) {
        $rest = trim(substr($clean, strlen($b)));
        if ($rest !== '') {
            return $rest;
        }
    }
    return $clean;
}

/**
 * Menentukan apakah suatu baris `price_list` termasuk kategori Komponen PC.
 */
function plIsKomponenPcCategory(string $kategori, string $namaBarang = '', string $jenis = ''): bool
{
    $k = strtoupper(trim($kategori));
    $j = strtoupper(trim($jenis));
    $n = strtoupper(trim($namaBarang));
    $combined = $k . ' ' . $j;

    // Kategori yang secara eksplisit selalu masuk PL Komponen PC
    if (
        str_contains($k, 'MONITOR OFFICE') ||
        str_contains($k, 'MNRO') ||
        str_contains($k, 'RECEIVER') ||
        str_contains($k, 'RCVR')
    ) {
        return true;
    }

    // Pengecualian eksplisit agar Laptop, Aksesoris umum, Printer, Software, dll. tidak ikut masuk
    $excludePatterns = [
        'LAPTOP', 'NOTEBOOK', 'TABLET', 'HANDPHONE', 'SMARTPHONE', 'AKSESORIS HANDPHONE',
        'PRINTER', 'SCANNER', 'PROYEKTOR', 'PROJECTOR', 'COOLING PAD', 'COOLINGPAD',
        'FLASHDISK', 'FLASH DISK', 'MEMORY CARD', 'MICRO SD', 'MICROSD', 'SD CARD',
        'TAS ', 'BACKPACK', 'SLEEVE', 'MOUSE', 'KEYBOARD', 'HEADSET', 'HEADPHONE',
        'EARPHONE', 'SPEAKER', 'WEBCAM', 'SCREENGUARD', 'SCREEN GUARD', 'SOFTWARE',
        'ANTIVIRUS', 'NORTON', 'MICROSOFT OFFICE', 'OFFICE 365', 'WINDOWS', 'JASA', 'BONUS', 'KLA CARE', 'KLA PROTECT',
        'KABEL', 'CABLE', 'ADAPTER', 'ADAPTOR', 'CHARGER', 'USB HUB', 'GAMEPAD',
        'STYLUS', 'CONVERTER', 'ENCLOSURE', 'SUPPLIES', 'TINTA', 'TONER', 'KERTAS',
        'ALL IN ONE', 'AIO -', 'PC/AIO', 'MINI PC',
    ];
    foreach ($excludePatterns as $ex) {
        if (str_contains($k, $ex)) {
            return false;
        }
    }

    // Kategori Komponen PC (inti rakitan, pendingin, storage internal, PSU, casing, monitor, receiver, UPS)
    $includePatterns = [
        'PROCESSOR', 'PROSESOR', 'CPU', 'PRC -', 'PRO -',
        'MOTHERBOARD', 'MAINBOARD', 'MOBO', 'MB -', 'MBD -',
        'RAM', 'MEMORY', 'MEMORI', 'SODIMM', 'DIMM', 'DDR3', 'DDR4', 'DDR5',
        'VGA', 'GPU', 'GRAPHIC', 'RADEON', 'GEFORCE',
        'SSD', 'HDD', 'HARDDISK', 'HARD DISK', 'NVME', 'STORAGE',
        'POWER SUPPLY', 'POWERSUPPLY', 'PSU',
        'CASING', 'CASE PC', 'PC CASE', 'CHASSIS',
        'COOLER', 'COOLING', 'WATER COOL', 'LIQUID COOL', 'HEATSINK',
        'FAN CASING', 'CASE FAN', 'FAN PC', 'THERMAL', 'PASTA',
        'MONITOR', 'MONITOR OFFICE', 'MNRO', 'MNR',
        'RECEIVER', 'RCVR',
        'UPS', 'STABILIZER', 'STAVOL',
        'LAN CARD', 'WIFI CARD', 'NETWORK CARD', 'SOUND CARD', 'PCI', 'OPTICAL', 'DVD',
        'KOMPONEN', 'PC RAKITAN',
    ];
    foreach ($includePatterns as $inc) {
        if (str_contains($combined, $inc)) {
            return true;
        }
    }

    // Fallback: jika kategori umum seperti "LAINNYA" / "SPAREPART", cek nama barang
    if ($k === '' || $k === 'LAINNYA' || str_contains($k, 'PART')) {
        if (preg_match('/\b(PROCESSOR|RYZEN|CORE\s+I[3579]|MOTHERBOARD|MAINBOARD|DDR[45]|SODIMM|NVME|SSD|HDD|RTX|GTX|RX\s*\d{3,4}|PSU|POWER\s*SUPPLY|CASING|CPU\s*COOLER|AIO\s*COOLER|THERMAL\s*PASTE|MONITOR|UPS)\b/i', $n)) {
            return true;
        }
    }

    return false;
}

/**
 * Ekstrak kode SKU / model khas (minimal 7 karakter kombinasi huruf & angka) untuk fallback pencocokan laptop aging.
 */
function plExtractModelCodes(string $name): array
{
    $ignore = [
        'WINDOWS11', 'WINDOWS10', 'W11HOME', 'W11PRO', 'OHS2021', 'OHS2024',
        'LPDDR4X', 'LPDDR5X', 'DDR43200', 'DDR54800', 'DDR55600',
        'SSD256GB', 'SSD512GB', 'SSD128GB', 'SSD1TB', 'NVME512', 'NVME256',
    ];
    $tokens = preg_split('/[^A-Za-z0-9]+/', strtoupper($name)) ?: [];
    $codes = [];
    foreach ($tokens as $tok) {
        $len = strlen($tok);
        if ($len < 7 || $len > 22) {
            continue;
        }
        if (!preg_match('/[A-Z]/', $tok) || !preg_match('/\d/', $tok)) {
            continue;
        }
        if (in_array($tok, $ignore, true)) {
            continue;
        }
        // Abaikan pola kapasitas memori/storage seperti 16GB512GB atau 8GB256GB
        if (preg_match('/^\d+(GB|TB|MB|HZ|WH|W)$/i', $tok)) {
            continue;
        }
        $codes[$tok] = true;
    }
    return array_keys($codes);
}

/**
 * Memuat indeks Laptop Aging aktif (belum terjual pada periode terbaru) dari tabel `laptop_aging`.
 */
function plLoadActiveAgingIndex(PDO $pdo): array
{
    $empty = [
        'periode'    => null,
        'exact_map'  => [],
        'code_map'   => [],
        'entries'    => [],
    ];

    try {
        $rawPeriods = $pdo->query("
            SELECT periode, MAX(updated_at) AS last_updated
            FROM laptop_aging
            GROUP BY periode
        ")->fetchAll();
    } catch (Throwable $e) {
        return $empty;
    }

    if (empty($rawPeriods)) {
        return $empty;
    }

    usort($rawPeriods, static function (array $a, array $b): int {
        $sa = plAgingPeriodScore((string)$a['periode']);
        $sb = plAgingPeriodScore((string)$b['periode']);
        if ($sa !== $sb) {
            return $sb <=> $sa;
        }
        return strcmp((string)$b['last_updated'], (string)$a['last_updated']);
    });

    $latestPeriode = (string)$rawPeriods[0]['periode'];

    $stmt = $pdo->prepare("
        SELECT nama_barang, brand, umur_hari, umur_label
        FROM laptop_aging
        WHERE periode = :periode
          AND (sales IS NULL OR TRIM(sales) = '')
          AND tanggal_terjual IS NULL
    ");
    $stmt->execute([':periode' => $latestPeriode]);
    $rows = $stmt->fetchAll();

    // Kelompokkan per produk unik agar jumlah unit & umur maksimum terakumulasi rapi
    $grouped = [];
    foreach ($rows as $r) {
        $nm = trim((string)($r['nama_barang'] ?? ''));
        if ($nm === '') {
            continue;
        }
        $br = strtoupper(trim((string)($r['brand'] ?? '')));
        $days = (int)($r['umur_hari'] ?? 0);
        $base = plStripColorSuffix($nm);
        $noBrand = plStripBrandPrefix($base, $br);
        $key = $br . '|' . plCompactAlnum($noBrand);

        if (!isset($grouped[$key])) {
            $grouped[$key] = [
                'nama_barang' => $nm,
                'brand'       => $br,
                'qty'         => 0,
                'max_days'    => 0,
                'umur_label'  => (string)($r['umur_label'] ?? ''),
                'keys'        => [],
                'codes'       => [],
            ];
        }
        $grouped[$key]['qty']++;
        if ($days >= $grouped[$key]['max_days']) {
            $grouped[$key]['max_days'] = $days;
            if (!empty($r['umur_label'])) {
                $grouped[$key]['umur_label'] = (string)$r['umur_label'];
            }
        }

        $variants = array_unique(array_filter([
            plCompactAlnum($nm),
            plCompactAlnum($base),
            plCompactAlnum($noBrand),
            $br !== '' ? plCompactAlnum($br . ' ' . $noBrand) : '',
        ]));
        foreach ($variants as $v) {
            $grouped[$key]['keys'][$v] = true;
        }
        foreach (plExtractModelCodes($base) as $c) {
            $grouped[$key]['codes'][$c] = true;
        }
    }

    $exactMap = [];
    $codeMap = [];
    $entries = [];
    foreach ($grouped as $g) {
        $info = [
            'qty'        => $g['qty'],
            'max_days'   => $g['max_days'],
            'umur_label' => $g['umur_label'],
            'periode'    => $latestPeriode,
            'brand'      => $g['brand'],
            'base_key'   => plCompactAlnum(plStripBrandPrefix(plStripColorSuffix($g['nama_barang']), $g['brand'])),
        ];
        $entries[] = $info;
        foreach (array_keys($g['keys']) as $k) {
            if (!isset($exactMap[$k]) || $info['max_days'] > $exactMap[$k]['max_days']) {
                $exactMap[$k] = $info;
            }
        }
        foreach (array_keys($g['codes']) as $code) {
            $ck = ($g['brand'] !== '' ? $g['brand'] . '|' : '') . $code;
            if (!isset($codeMap[$ck]) || $info['max_days'] > $codeMap[$ck]['max_days']) {
                $codeMap[$ck] = $info;
            }
            if (!isset($codeMap[$code]) || $info['max_days'] > $codeMap[$code]['max_days']) {
                $codeMap[$code] = $info;
            }
        }
    }

    return [
        'periode'   => $latestPeriode,
        'exact_map' => $exactMap,
        'code_map'  => $codeMap,
        'entries'   => $entries,
    ];
}

function plMatchAgingInfo(array $row, array $agingIndex): ?array
{
    $katUpper = strtoupper(trim((string)($row['kategori'] ?? '')));
    if ($katUpper !== 'LAPTOP' && !str_contains($katUpper, 'LAPTOP')) {
        return null;
    }
    if (empty($agingIndex['entries'])) {
        return null;
    }

    $nm = trim((string)($row['nama_barang'] ?? ''));
    $br = strtoupper(trim((string)($row['brand'] ?? '')));
    $base = plStripColorSuffix($nm);
    $noBrand = plStripBrandPrefix($base, $br);

    $candidates = array_unique(array_filter([
        plCompactAlnum($nm),
        plCompactAlnum($base),
        plCompactAlnum($noBrand),
        $br !== '' ? plCompactAlnum($br . ' ' . $noBrand) : '',
    ]));

    // 1. Cocokkan exact normalized key
    foreach ($candidates as $cand) {
        if (isset($agingIndex['exact_map'][$cand])) {
            return $agingIndex['exact_map'][$cand];
        }
    }

    // 2. Cocokkan kode SKU / model khas (dengan brand sama terlebih dahulu)
    $codes = plExtractModelCodes($base);
    foreach ($codes as $code) {
        if ($br !== '' && isset($agingIndex['code_map'][$br . '|' . $code])) {
            return $agingIndex['code_map'][$br . '|' . $code];
        }
    }
    foreach ($codes as $code) {
        if (isset($agingIndex['code_map'][$code])) {
            $m = $agingIndex['code_map'][$code];
            if ($br === '' || $m['brand'] === '' || $m['brand'] === $br) {
                return $m;
            }
        }
    }

    // 3. Cocokkan substring nama dasar pada brand yang sama (minimal 12 karakter agar tidak false positive)
    $plBaseKey = plCompactAlnum($noBrand);
    if (strlen($plBaseKey) >= 12) {
        foreach ($agingIndex['entries'] as $entry) {
            if ($br !== '' && $entry['brand'] !== '' && $entry['brand'] !== $br) {
                continue;
            }
            $agKey = $entry['base_key'];
            if (strlen($agKey) >= 12 && (str_contains($plBaseKey, $agKey) || str_contains($agKey, $plBaseKey))) {
                return $entry;
            }
        }
    }

    return null;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? ($method === 'POST' ? 'sync' : 'list');

if ($action === 'sync') {
    $currentUser = requireSuperAdminApi();
} else {
    $currentUser = requireAuthApi();
}

$isSuperAdmin = ($currentUser['role'] ?? '') === 'super_admin';
$canViewHd = in_array(($currentUser['role'] ?? ''), ['super_admin', 'cs'], true);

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

    if ($action === 'pc_packages') {
        require_once __DIR__ . '/../includes/pc_builder.php';
        $includeMonitor = ($_GET['include_monitor'] ?? '0') === '1';

        $stmt = $pdo->prepare("
            SELECT id, urutan, kategori, brand, nama_barang, jenis, spesifikasi, stok,
                   harga_hd, harga_h1, harga_h2, synced_at
            FROM price_list
            WHERE kode_cabang = :cabang
            ORDER BY urutan ASC
        ");
        $stmt->execute([':cabang' => $cabang]);
        $allRows = $stmt->fetchAll();

        $pcRows = [];
        $latestSyncedAt = null;
        foreach ($allRows as $r) {
            if (!plIsKomponenPcCategory((string)$r['kategori'], (string)$r['nama_barang'], (string)($r['jenis'] ?? ''))) {
                continue;
            }
            $pcRows[] = $r;
            if ($r['synced_at'] && ($latestSyncedAt === null || $r['synced_at'] > $latestSyncedAt)) {
                $latestSyncedAt = $r['synced_at'];
            }
        }

        $built = pcbBuildPackages($pcRows, $includeMonitor, $canViewHd);

        plApiJson([
            'success'         => true,
            'kode_cabang'     => $cabang,
            'can_view_hd'     => $canViewHd,
            'include_monitor' => $includeMonitor,
            'synced_at'       => $latestSyncedAt,
            'stock_summary'   => $built['stock_summary'],
            'missing_slots'   => $built['missing_slots'],
            'packages'        => $built['packages'],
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
        $group = strtolower(trim((string)($_GET['group'] ?? 'all')));
        $isKomponenPcGroup = ($group === 'komponen_pc');
        $promoOnly = ($_GET['promo_only'] ?? '0') === '1';
        $laptopAgingFilter = strtolower(trim((string)($_GET['laptop_aging'] ?? 'all')));
        if (!in_array($laptopAgingFilter, ['all', 'aging', 'non_aging'], true)) {
            $laptopAgingFilter = 'all';
        }

        if ($kategori !== '' && $kategori !== 'ALL') {
            $whereParts[] = 'kategori = :kategori';
            $params[':kategori'] = $kategori;
        }
        if ($laptopAgingFilter !== 'all') {
            // Filter Laptop: Aging / Non-Aging fokus pada produk kategori Laptop
            $whereParts[] = "UPPER(kategori) LIKE '%LAPTOP%'";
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

        $allowedSort = ['urutan', 'kategori', 'brand', 'nama_barang', 'stok', 'harga_hd', 'harga_h1', 'harga_h2'];
        $sortBy = in_array($_GET['sort_by'] ?? '', $allowedSort, true) ? $_GET['sort_by'] : 'urutan';
        if (!$canViewHd && $sortBy === 'harga_hd') {
            $sortBy = 'urutan';
        }
        $sortDir = strtoupper((string)($_GET['sort_dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

        // Muat indeks Laptop Aging aktif (periode terbaru, status belum terjual)
        $agingIndex = plLoadActiveAgingIndex($pdo);

        $allStmt = $pdo->prepare("
            SELECT id, urutan, kategori, brand, nama_barang, jenis, spesifikasi, stok,
                   harga_hd, harga_h1, harga_h2, harga_hd_coret, harga_h1_coret, harga_h2_coret, synced_at
            FROM price_list
            WHERE {$whereSql}
            ORDER BY {$sortBy} {$sortDir}, urutan ASC
        ");
        foreach ($params as $k => $v) {
            $allStmt->bindValue($k, $v);
        }
        $allStmt->execute();
        $allRows = $allStmt->fetchAll();

        $filteredItems = [];
        $totalStok = 0;
        $kategoriSet = [];
        $brandSet = [];
        $promoCount = 0;
        $agingCount = 0;
        $latestSyncedAt = null;

        foreach ($allRows as $r) {
            if ($isKomponenPcGroup && !plIsKomponenPcCategory((string)$r['kategori'], (string)$r['nama_barang'], (string)($r['jenis'] ?? ''))) {
                continue;
            }
            $agingInfo = plMatchAgingInfo($r, $agingIndex);
            $isAging = $agingInfo !== null;

            if ($laptopAgingFilter === 'aging' && !$isAging) {
                continue;
            }
            if ($laptopAgingFilter === 'non_aging' && $isAging) {
                continue;
            }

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
                'is_aging'       => $isAging,
                'aging_qty'      => $isAging ? (int)$agingInfo['qty'] : 0,
                'aging_max_days' => $isAging ? (int)$agingInfo['max_days'] : 0,
                'aging_periode'  => $isAging ? (string)$agingInfo['periode'] : null,
                'synced_at'      => $r['synced_at'],
            ];
            if ($canViewHd) {
                $item['harga_hd'] = (float)$r['harga_hd'];
                $item['harga_hd_coret'] = $r['harga_hd_coret'] !== null ? (float)$r['harga_hd_coret'] : null;
            }

            $filteredItems[] = $item;
            $totalStok += $item['stok'];
            $kategoriSet[$item['kategori']] = true;
            if ($item['brand'] !== '') {
                $brandSet[$item['brand']] = true;
            }
            if ($r['harga_h2_coret'] !== null || $r['harga_h1_coret'] !== null || $r['harga_hd_coret'] !== null) {
                $promoCount++;
            }
            if ($isAging) {
                $agingCount++;
            }
            if ($r['synced_at'] && ($latestSyncedAt === null || $r['synced_at'] > $latestSyncedAt)) {
                $latestSyncedAt = $r['synced_at'];
            }
        }

        $totalRows = count($filteredItems);

        $perPageRaw = strtoupper(trim((string)($_GET['per_page'] ?? '50')));
        $showAll = ($perPageRaw === 'ALL');
        $perPage = $showAll ? max(1, $totalRows) : min(200, max(10, (int)$perPageRaw));
        $page = $showAll ? 1 : max(1, (int)($_GET['page'] ?? 1));
        $totalPages = $showAll ? 1 : max(1, (int)ceil($totalRows / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $formattedRows = $showAll ? $filteredItems : array_slice($filteredItems, $offset, $perPage);

        // Opsi dropdown kategori & brand dari keseluruhan price_list cabang (atau khusus Komponen PC)
        if ($isKomponenPcGroup) {
            $allPcStmt = $pdo->prepare("
                SELECT kategori, brand, nama_barang, jenis
                FROM price_list
                WHERE kode_cabang = :cabang
                ORDER BY urutan ASC
            ");
            $allPcStmt->execute([':cabang' => $cabang]);
            $pcKatMap = [];
            $pcBrandMap = [];
            foreach ($allPcStmt->fetchAll() as $pcR) {
                if (!plIsKomponenPcCategory((string)$pcR['kategori'], (string)$pcR['nama_barang'], (string)($pcR['jenis'] ?? ''))) {
                    continue;
                }
                $kVal = trim((string)$pcR['kategori']);
                $bVal = trim((string)($pcR['brand'] ?? ''));
                if ($kVal !== '' && !isset($pcKatMap[$kVal])) {
                    $pcKatMap[$kVal] = true;
                }
                if ($bVal !== '' && !isset($pcBrandMap[$bVal])) {
                    $pcBrandMap[$bVal] = true;
                }
            }
            $kategoriOptions = array_keys($pcKatMap);
            $brandOptions = array_keys($pcBrandMap);
            natcasesort($brandOptions);
            $brandOptions = array_values($brandOptions);
        } else {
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
        }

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
            'can_view_hd'     => $canViewHd,
            'erp_configured'  => $cfg['configured'],
            'auto_sync_error' => $autoSyncError,
            'last_sync'       => $lastLog,
            'aging_periode'   => $agingIndex['periode'],
            'kpi'             => [
                'total_items'    => $totalRows,
                'total_stok'     => $totalStok,
                'total_kategori' => count($kategoriSet),
                'total_brand'    => count($brandSet),
                'promo_count'    => $promoCount,
                'aging_count'    => $agingCount,
                'synced_at'      => $latestSyncedAt ?? ($lastLog['created_at'] ?? null),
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
