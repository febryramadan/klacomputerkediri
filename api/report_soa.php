<?php
/**
 * REST API Report SOA — KLA Computer Kediri
 * Menarik data langsung dari ERP KLA (erp.kla.co.id):
 *   Dashboard -> Report -> Report Penjualan
 *   Filter: Tanggal [bulan & tahun], Cabang [Kediri / C14], SOA [Semua SOA], Transaksi [Offline / OFF]
 *
 * Ketentuan Agregasi:
 *   - 1 Nomor Faktur = 1 SOA & 1 Total Transaksi (agregasi seluruh baris pada faktur tsb).
 *   - Kategori [Laptop] mencakup kelompok barang: Laptop, Tablet, Prosesor, PC/AIO.
 *   - Selain kategori tersebut masuk kategori [Aksesoris].
 *
 * Endpoint (Super Admin):
 *   GET ?action=report&bulan=<1..12>&tahun=<YYYY>
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/erp_sync.php';

$currentUser = requireSuperAdminApi();

function soaJson(array $payload, int $status = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    http_response_code($status);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        http_response_code(500);
        $json = json_encode([
            'success' => false,
            'message' => 'Gagal mengonversi respons ke JSON.',
        ], JSON_UNESCAPED_UNICODE);
    }
    echo $json;
    exit;
}

/**
 * Parser angka rupiah dari Report Penjualan ERP yang memakai titik sebagai pemisah ribuan
 * (contoh: "10.810.810", "7.000.000", "260,000", atau "0").
 */
function soaParseAmount(mixed $val): float
{
    $s = erpCleanCell($val);
    if ($s === '' || $s === '-') {
        return 0.0;
    }
    $clean = preg_replace('/[^0-9.,-]/', '', $s);
    if ($clean === null || $clean === '') {
        return 0.0;
    }

    // Jika format Indonesia dengan titik ribuan (contoh: 10.810.810 atau 1.250.000,00)
    if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $clean)) {
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);
    } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $clean)) {
        // Format US/Inggris dengan koma ribuan (contoh: 10,810,810.00)
        $clean = str_replace(',', '', $clean);
    } else {
        // Fallback: buang semua pemisah ribuan jika lebih dari satu titik/koma
        if (substr_count($clean, '.') > 1) {
            $clean = str_replace('.', '', $clean);
        }
        if (substr_count($clean, ',') > 1) {
            $clean = str_replace(',', '', $clean);
        }
        $clean = str_replace(',', '.', $clean);
    }

    if (!is_numeric($clean)) {
        return 0.0;
    }
    $num = (float)$clean;
    return $num < 0 ? 0.0 : round($num, 2);
}

/**
 * Menentukan apakah Kelompok Barang ERP termasuk kategori [Laptop]
 * (Laptop, Tablet, Prosesor, PC/AIO). Selain itu masuk [Aksesoris].
 */
function soaIsLaptopCategory(string $kelompok): bool
{
    $k = strtoupper(trim($kelompok));
    if ($k === '') {
        return false;
    }

    // Cek kode prefix ERP yang lazim (mis. "LAP - LAPTOP", "TBLT - TABLET", "PRC - PROCESSOR", "PC/AIO - PC/AIO")
    if (
        str_starts_with($k, 'LAP')
        || str_starts_with($k, 'TBLT')
        || str_starts_with($k, 'TAB')
        || str_starts_with($k, 'PRC')
        || str_starts_with($k, 'PROC')
        || str_starts_with($k, 'PC/AIO')
        || str_starts_with($k, 'AIO')
    ) {
        return true;
    }

    // Cek kata kunci eksplisit (hindari "AKSESORIS LAPTOP" masuk kategori Laptop)
    if (str_contains($k, 'AKSESORIS') || str_contains($k, 'ACC') || str_contains($k, 'BONUS') || str_contains($k, 'BNS')) {
        return false;
    }

    return str_contains($k, 'LAPTOP')
        || str_contains($k, 'NOTEBOOK')
        || str_contains($k, 'TABLET')
        || str_contains($k, 'PROCESSOR')
        || str_contains($k, 'PROSESOR')
        || str_contains($k, 'PC/AIO')
        || str_contains($k, 'ALL IN ONE');
}

function soaIsBonusCategory(string $kelompok): bool
{
    $k = strtoupper(trim($kelompok));
    return $k !== '' && (str_starts_with($k, 'BNS') || str_contains($k, 'BONUS'));
}

function soaFetchErpReportPenjualan(string $monthStart, string $monthEnd): array
{
    $cfg = getErpConfig();
    if (!$cfg['configured']) {
        throw new RuntimeException('Kredensial ERP belum dikonfigurasi pada server (config.local.php / ENV).');
    }

    $base = $cfg['base_url'];
    $cookieFile = __DIR__ . '/../config/.erp_soa_report_cookie_' . getmypid() . '_' . mt_rand(1000, 9999) . '.tmp';

    try {
        $loginPage = erpCurlRequest($base . '/', $cookieFile);
        $csrfLogin = erpExtractCsrf($loginPage['body']);
        if (!$csrfLogin) {
            throw new RuntimeException('Gagal mengambil CSRF token halaman login ERP.');
        }

        $loginRes = erpCurlRequest(
            $base . '/auth/login',
            $cookieFile,
            ['username' => $cfg['username'], 'password' => $cfg['password']],
            [
                'X-CSRF-TOKEN: ' . $csrfLogin,
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json',
            ]
        );
        $loginJson = json_decode($loginRes['body'], true);
        if ($loginRes['code'] !== 200 || !is_array($loginJson) || (int)($loginJson['status'] ?? 0) !== 1) {
            throw new RuntimeException('Login ke ERP gagal. Periksa kredensial ERP pada server.');
        }

        $rpPage = erpCurlRequest($base . '/dashboard/report/penjualan', $cookieFile);
        $rpCsrf = ($rpPage['code'] === 200 ? erpExtractCsrf($rpPage['body']) : null) ?: $csrfLogin;

        $res = erpCurlRequest(
            $base . '/dashboard/report/ajax-datatable-report-penjualan',
            $cookieFile,
            [
                'tanggal_start'    => $monthStart,
                'tanggal_end'      => $monthEnd,
                'kode_sales'       => '',
                'kode_cabang'      => $cfg['kode_cabang'],
                'kode_soa'         => '',
                'kode_marketplace' => $cfg['kode_marketplace'], // OFF = Offline
            ],
            [
                'X-CSRF-TOKEN: ' . $rpCsrf,
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json',
            ]
        );

        if ($res['code'] !== 200) {
            throw new RuntimeException('Endpoint Report Penjualan ERP mengembalikan HTTP ' . $res['code'] . '.');
        }

        $json = json_decode($res['body'], true);
        if (!is_array($json) || !isset($json['data']) || !is_array($json['data'])) {
            throw new RuntimeException('Format respons Report Penjualan ERP tidak valid.');
        }

        // Agregasi 1 Nomor Faktur = 1 SOA & Total Transaksinya
        $fakturMap = [];
        foreach ($json['data'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $noFaktur = erpCleanCell($row[1] ?? '');
            if ($noFaktur === '') {
                continue;
            }
            $key = strtoupper($noFaktur);
            $tanggal = erpCleanCell($row[2] ?? '');
            $sales = erpCleanCell($row[3] ?? '');
            $customer = erpCleanCell($row[7] ?? '');
            $soaRaw = erpCleanCell($row[8] ?? '');
            $soa = ($soaRaw === '' || $soaRaw === '-') ? 'Tanpa SOA' : $soaRaw;
            $kelompok = erpCleanCell($row[19] ?? '');
            $qty = max(0, (int)preg_replace('/[^\d]/', '', erpCleanCell($row[21] ?? '0')));
            // Kolom [29] = Jumlah IDR pada respons DataTable Report Penjualan ERP
            $jumlah = soaParseAmount($row[29] ?? ($row[28] ?? 0));
            $isLaptop = soaIsLaptopCategory($kelompok);
            $isBonus = soaIsBonusCategory($kelompok);

            if (!isset($fakturMap[$key])) {
                $fakturMap[$key] = [
                    'no_faktur'       => $noFaktur,
                    'tanggal'         => $tanggal,
                    'nama_sales'      => $sales,
                    'nama_customer'   => $customer,
                    'soa'             => $soa,
                    'has_laptop'      => $isLaptop,
                    'total_transaksi' => 0.0,
                    'total_qty'       => 0,
                    'laptop_qty'      => 0,
                    'aksesoris_qty'   => 0,
                    'item_count'      => 0,
                ];
            } else {
                if ($fakturMap[$key]['soa'] === 'Tanpa SOA' && $soa !== 'Tanpa SOA') {
                    $fakturMap[$key]['soa'] = $soa;
                }
                if ($isLaptop) {
                    $fakturMap[$key]['has_laptop'] = true;
                }
            }

            $fakturMap[$key]['total_transaksi'] += $jumlah;
            $fakturMap[$key]['total_qty'] += $qty;
            if ($isLaptop) {
                $fakturMap[$key]['laptop_qty'] += $qty;
            } elseif (!$isBonus) {
                $fakturMap[$key]['aksesoris_qty'] += $qty;
            }
            $fakturMap[$key]['item_count'] += 1;
        }

        $invoices = [];
        foreach ($fakturMap as $inv) {
            $invoices[] = [
                'no_faktur'       => $inv['no_faktur'],
                'tanggal'         => $inv['tanggal'],
                'nama_sales'      => $inv['nama_sales'],
                'nama_customer'   => $inv['nama_customer'],
                'soa'             => $inv['soa'],
                'kategori'        => $inv['has_laptop'] ? 'Laptop' : 'Aksesoris',
                'total_transaksi' => round((float)$inv['total_transaksi'], 2),
                'total_qty'       => (int)$inv['total_qty'],
                'laptop_qty'      => (int)$inv['laptop_qty'],
                'aksesoris_qty'   => (int)$inv['aksesoris_qty'],
                'item_count'      => (int)$inv['item_count'],
            ];
        }

        // Urutkan terbaru dulu, lalu nomor faktur descending
        usort($invoices, static function (array $a, array $b): int {
            $cmp = strcmp($b['tanggal'], $a['tanggal']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return strcmp($b['no_faktur'], $a['no_faktur']);
        });

        return [
            'invoices'      => $invoices,
            'raw_row_count' => count($json['data']),
            'kode_cabang'   => $cfg['kode_cabang'],
            'transaksi'     => 'Offline',
            'fetched_at'    => date('H:i:s'),
        ];
    } finally {
        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }
    }
}

$action = trim((string)($_GET['action'] ?? 'report'));

try {
    if ($action === 'report') {
        $bulan = (int)($_GET['bulan'] ?? date('n'));
        $tahun = (int)($_GET['tahun'] ?? date('Y'));
        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int)date('n');
        }
        if ($tahun < 2020 || $tahun > 2100) {
            $tahun = (int)date('Y');
        }

        $monthStart = sprintf('%04d-%02d-01', $tahun, $bulan);
        $monthEnd = date('Y-m-t', strtotime($monthStart));

        $result = soaFetchErpReportPenjualan($monthStart, $monthEnd);

        soaJson([
            'success' => true,
            'periode' => [
                'bulan'      => $bulan,
                'tahun'      => $tahun,
                'date_from'  => $monthStart,
                'date_to'    => $monthEnd,
            ],
            'meta' => [
                'kode_cabang'   => $result['kode_cabang'],
                'transaksi'     => $result['transaksi'],
                'raw_row_count' => $result['raw_row_count'],
                'total_faktur'  => count($result['invoices']),
                'fetched_at'    => $result['fetched_at'],
            ],
            'invoices' => $result['invoices'],
        ]);
    }

    soaJson(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
} catch (Throwable $e) {
    soaJson([
        'success' => false,
        'message' => 'Gagal menarik Report SOA dari ERP: ' . $e->getMessage(),
    ], 500);
}
