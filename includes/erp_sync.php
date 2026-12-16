<?php
/**
 * Library Sinkronisasi Otomatis ERP KLA Computer (https://erp.kla.co.id/)
 * Menarik data Report Laba Rugi Per Nota secara langsung via endpoint JSON Laravel
 * lalu menyinkronkannya secara transaksional ke tabel `penjualan`.
 *
 * Kredensial dibaca HANYA dari config/config.local.php (tidak masuk Git)
 * atau Environment Variables:
 *   ERP_BASE_URL, ERP_USERNAME, ERP_PASSWORD, ERP_KODE_CABANG, ERP_KODE_MARKETPLACE
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/aging_sync.php';

function getErpConfig(): array
{
    $baseUrl = defined('ERP_BASE_URL')
        ? (string)ERP_BASE_URL
        : (string)(getenv('ERP_BASE_URL') ?: 'https://erp.kla.co.id');
    $username = defined('ERP_USERNAME')
        ? (string)ERP_USERNAME
        : (string)(getenv('ERP_USERNAME') ?: '');
    $password = defined('ERP_PASSWORD')
        ? (string)ERP_PASSWORD
        : (string)(getenv('ERP_PASSWORD') ?: '');
    $cabang = defined('ERP_KODE_CABANG')
        ? (string)ERP_KODE_CABANG
        : (string)(getenv('ERP_KODE_CABANG') ?: 'C14');
    $marketplace = defined('ERP_KODE_MARKETPLACE')
        ? (string)ERP_KODE_MARKETPLACE
        : (string)(getenv('ERP_KODE_MARKETPLACE') ?: 'OFF');

    return [
        'base_url'         => rtrim($baseUrl, '/'),
        'username'         => trim($username),
        'password'         => $password,
        'kode_cabang'      => trim($cabang) !== '' ? trim($cabang) : 'C14',
        'kode_marketplace' => trim($marketplace) !== '' ? trim($marketplace) : 'OFF',
        'configured'       => trim($username) !== '' && $password !== '',
    ];
}

function erpCurlRequest(string $url, string $cookieFile, ?array $postFields = null, array $headers = []): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi PHP cURL tidak aktif pada server.');
    }

    $ch = curl_init($url);
    $curlOpts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_COOKIEJAR      => $cookieFile,
        CURLOPT_COOKIEFILE     => $cookieFile,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 75,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; KLA-Kediri-AutoSync/1.0)',
    ];
    if (!ini_get('curl.cainfo') && is_readable('C:\\xampp\\apache\\bin\\curl-ca-bundle.crt')) {
        $curlOpts[CURLOPT_CAINFO] = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
    }
    curl_setopt_array($ch, $curlOpts);

    if ($postFields !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
    }

    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    $body = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('Gagal menghubungi ERP (' . $url . '): ' . $curlErr);
    }

    return ['code' => $httpCode, 'body' => (string)$body];
}

function erpExtractCsrf(string $html): ?string
{
    if (preg_match('/<meta\s+name=["\']csrf-token["\']\s+content=["\']([^"\']+)["\']/i', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/<meta\s+content=["\']([^"\']+)["\']\s+name=["\']csrf-token["\']/i', $html, $m)) {
        return $m[1];
    }
    return null;
}

function erpCleanCell($val): string
{
    if ($val === null) {
        return '';
    }
    $str = html_entity_decode(strip_tags((string)$val), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim($str);
}

function erpParseAmount($val): float
{
    $s = erpCleanCell($val);
    if ($s === '' || $s === '-') {
        return 0.0;
    }
    // ERP format: "10,810,810" atau "260,000" atau "-26,000"
    $clean = preg_replace('/[^0-9.,-]/', '', $s);
    if ($clean === null || $clean === '') {
        return 0.0;
    }
    $clean = str_replace(',', '', $clean);
    if (!is_numeric($clean)) {
        return 0.0;
    }
    $num = (float)$clean;
    return $num < 0 ? 0.0 : round($num, 2);
}

function erpFetchSoaByFaktur(
    string $base,
    string $cookieFile,
    string $csrfFallback,
    array $cfg,
    string $monthStart,
    string $monthEnd
): array {
    $rpPage = erpCurlRequest($base . '/dashboard/report/penjualan', $cookieFile);
    $rpCsrf = ($rpPage['code'] === 200 ? erpExtractCsrf($rpPage['body']) : null) ?: $csrfFallback;

    $res = erpCurlRequest(
        $base . '/dashboard/report/ajax-datatable-report-penjualan',
        $cookieFile,
        [
            'tanggal_start'    => $monthStart,
            'tanggal_end'      => $monthEnd,
            'kode_sales'       => '',
            'kode_cabang'      => $cfg['kode_cabang'],
            'kode_soa'         => '',
            'kode_marketplace' => $cfg['kode_marketplace'],
        ],
        [
            'X-CSRF-TOKEN: ' . $rpCsrf,
            'X-Requested-With: XMLHttpRequest',
            'Accept: application/json',
        ]
    );

    if ($res['code'] !== 200) {
        return [];
    }
    $json = json_decode($res['body'], true);
    if (!is_array($json) || !isset($json['data']) || !is_array($json['data'])) {
        return [];
    }

    $map = [];
    foreach ($json['data'] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $faktur = erpCleanCell($row[1] ?? '');
        $soa = erpCleanCell($row[8] ?? '');
        if ($faktur === '' || $soa === '' || $soa === '-') {
            continue;
        }
        $key = strtoupper($faktur);
        if (!isset($map[$key])) {
            $map[$key] = mb_substr($soa, 0, 120);
        }
    }
    return $map;
}

/**
 * Backfill otomatis kolom `soa` di tabel `penjualan` untuk bulan berjalan jika masih ada faktur yang kosong.
 */
function erpSyncMissingSoaForMonth(PDO $pdo, ?string $refDate = null, int $cooldownSeconds = 120): int
{
    $cfg = getErpConfig();
    if (!$cfg['configured']) {
        return 0;
    }

    $ts = $refDate ? strtotime($refDate) : time();
    if ($ts === false) {
        $ts = time();
    }
    $monthStart = date('Y-m-01', $ts);
    $monthEnd = date('Y-m-t', $ts);

    $stampFile = __DIR__ . '/../config/.erp_soa_backfill.ts';
    $stampKey = date('Y-m', $ts);
    if (is_readable($stampFile)) {
        $rawStamp = trim((string)@file_get_contents($stampFile));
        if ($rawStamp !== '' && str_contains($rawStamp, '|')) {
            [$prevKey, $prevTs] = explode('|', $rawStamp, 2);
            if ($prevKey === $stampKey && (time() - (int)$prevTs) < $cooldownSeconds) {
                return 0;
            }
        }
    }
    @file_put_contents($stampFile, $stampKey . '|' . time());

    $base = $cfg['base_url'];
    $cookieFile = __DIR__ . '/../config/.erp_soa_cookie_' . getmypid() . '_' . mt_rand(1000, 9999) . '.tmp';
    try {
        $loginPage = erpCurlRequest($base . '/', $cookieFile);
        $csrfLogin = erpExtractCsrf($loginPage['body']);
        if (!$csrfLogin) {
            return 0;
        }
        $loginRes = erpCurlRequest(
            $base . '/auth/login',
            $cookieFile,
            ['username' => $cfg['username'], 'password' => $cfg['password']],
            ['X-CSRF-TOKEN: ' . $csrfLogin, 'X-Requested-With: XMLHttpRequest', 'Accept: application/json']
        );
        $loginJson = json_decode($loginRes['body'], true);
        if ($loginRes['code'] !== 200 || !is_array($loginJson) || (int)($loginJson['status'] ?? 0) !== 1) {
            return 0;
        }

        $soaMap = erpFetchSoaByFaktur($base, $cookieFile, $csrfLogin, $cfg, $monthStart, $monthEnd);
        if (empty($soaMap)) {
            return 0;
        }

        $updated = 0;
        $upd = $pdo->prepare("
            UPDATE penjualan
            SET soa = :soa
            WHERE no_faktur = :no_faktur
              AND (soa IS NULL OR TRIM(soa) = '')
        ");
        foreach ($soaMap as $fakturUpper => $soaVal) {
            $upd->execute([
                ':soa'       => $soaVal,
                ':no_faktur' => $fakturUpper,
            ]);
            $updated += $upd->rowCount();
        }
        return $updated;
    } catch (Throwable $ignored) {
        return 0;
    } finally {
        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }
    }
}

/**
 * Sinkronisasi realtime 1 hari dari ERP saat halaman Report Harian / Preview Report Sales dibuka
 * agar transaksi & SOA terbaru langsung muncul tanpa menunggu cron 10 menit.
 */
function erpRealtimeSyncForReport(PDO $pdo, string $targetDate, int $cooldownSeconds = 10): ?array
{
    $cfg = getErpConfig();
    if (!$cfg['configured']) {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
        $targetDate = date('Y-m-d');
    }
    $today = date('Y-m-d');
    if ($targetDate > $today) {
        return null;
    }

    $stampFile = __DIR__ . '/../config/.erp_realtime_report.ts';
    $lockFile = __DIR__ . '/../config/.erp_realtime_report.lock';

    if (is_readable($stampFile)) {
        $raw = trim((string)@file_get_contents($stampFile));
        if ($raw !== '' && str_contains($raw, '|')) {
            [$prevDate, $prevTs] = explode('|', $raw, 2);
            if ($prevDate === $targetDate && (time() - (int)$prevTs) < $cooldownSeconds) {
                return null;
            }
        }
    }

    $fp = @fopen($lockFile, 'c+');
    if ($fp === false) {
        return null;
    }

    try {
        if (!@flock($fp, LOCK_EX | LOCK_NB)) {
            return null;
        }

        // Re-check setelah mendapatkan lock
        if (is_readable($stampFile)) {
            $raw = trim((string)@file_get_contents($stampFile));
            if ($raw !== '' && str_contains($raw, '|')) {
                [$prevDate, $prevTs] = explode('|', $raw, 2);
                if ($prevDate === $targetDate && (time() - (int)$prevTs) < $cooldownSeconds) {
                    return null;
                }
            }
        }

        $res = erpSyncPenjualan($pdo, [
            'date_from' => $targetDate,
            'date_to'   => $targetDate,
            'trigger'   => 'erp_auto',
        ]);
        @file_put_contents($stampFile, $targetDate . '|' . time());
        return $res;
    } catch (Throwable $ignored) {
        return null;
    } finally {
        @flock($fp, LOCK_UN);
        @fclose($fp);
    }
}

/**
 * Menarik data dari ERP KLA dan menyinkronkannya ke tabel `penjualan`.
 *
 * @param PDO   $pdo
 * @param array $opts ['date_from' => 'Y-m-d', 'date_to' => 'Y-m-d', 'trigger' => 'erp_auto'|'erp_manual']
 * @return array
 */
function erpSyncPenjualan(PDO $pdo, array $opts = []): array
{
    $cfg = getErpConfig();
    if (!$cfg['configured']) {
        throw new RuntimeException('Kredensial ERP belum dikonfigurasi pada config/config.local.php (ERP_USERNAME & ERP_PASSWORD).');
    }

    $dateTo = trim((string)($opts['date_to'] ?? ''));
    if ($dateTo === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $dateTo = date('Y-m-d');
    }

    $dateFrom = trim((string)($opts['date_from'] ?? ''));
    if ($dateFrom === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $dateFrom = date('Y-m-01', strtotime($dateTo));
    }

    if ($dateFrom > $dateTo) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    }

    $trigger = ($opts['trigger'] ?? 'erp_auto') === 'erp_manual' ? 'erp_manual' : 'erp_auto';

    // Cookie file sementara di folder config/ (aman di dalam open_basedir shared hosting)
    $cookieFile = __DIR__ . '/../config/.erp_cookie_' . bin2hex(random_bytes(6)) . '.tmp';

    try {
        $base = $cfg['base_url'];

        // 1. Buka halaman login ERP untuk sesi & CSRF token awal
        $loginPage = erpCurlRequest($base . '/', $cookieFile);
        if ($loginPage['code'] !== 200) {
            throw new RuntimeException('Halaman login ERP mengembalikan HTTP ' . $loginPage['code']);
        }
        $csrfLogin = erpExtractCsrf($loginPage['body']);
        if (!$csrfLogin) {
            throw new RuntimeException('CSRF token tidak ditemukan pada halaman login ERP.');
        }

        // 2. Autentikasi ke ERP (/auth/login)
        $loginRes = erpCurlRequest(
            $base . '/auth/login',
            $cookieFile,
            [
                'username' => $cfg['username'],
                'password' => $cfg['password'],
            ],
            [
                'X-CSRF-TOKEN: ' . $csrfLogin,
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json',
            ]
        );
        $loginJson = json_decode($loginRes['body'], true);
        if ($loginRes['code'] !== 200 || !is_array($loginJson) || (int)($loginJson['status'] ?? 0) !== 1) {
            $errDetail = is_array($loginJson) ? (string)($loginJson['message'] ?? '') : '';
            throw new RuntimeException('Login ke ERP gagal (HTTP ' . $loginRes['code'] . ($errDetail !== '' ? ': ' . $errDetail : '') . ').');
        }

        // 3. Buka halaman laporan untuk mendapatkan CSRF token aktif setelah login
        $reportPage = erpCurlRequest($base . '/dashboard/report/laba-rugi-pernota', $cookieFile);
        if ($reportPage['code'] !== 200) {
            throw new RuntimeException('Gagal membuka halaman laporan ERP (HTTP ' . $reportPage['code'] . ').');
        }
        $csrfReport = erpExtractCsrf($reportPage['body']) ?: $csrfLogin;

        // 4. Tarik data JSON 30 kolom dari endpoint DataTables ERP
        $dtRes = erpCurlRequest(
            $base . '/dashboard/report/ajax-datatable-laba-rugi-pernota',
            $cookieFile,
            [
                'tanggal_start'    => $dateFrom,
                'tanggal_end'      => $dateTo,
                'kode_cabang'      => $cfg['kode_cabang'],
                'kode_barang'      => '',
                'kode_kategori'    => '',
                'kode_marketplace' => $cfg['kode_marketplace'],
            ],
            [
                'X-CSRF-TOKEN: ' . $csrfReport,
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json',
            ]
        );

        if ($dtRes['code'] !== 200) {
            throw new RuntimeException('Endpoint data laporan ERP mengembalikan HTTP ' . $dtRes['code'] . '.');
        }

        $dtJson = json_decode($dtRes['body'], true);
        if (!is_array($dtJson) || !isset($dtJson['data']) || !is_array($dtJson['data'])) {
            throw new RuntimeException('Format respon JSON ERP tidak valid (key `data` tidak ditemukan).');
        }

        // 4B. Tarik mapping SOA (Source of Acquisition) per Nomor Faktur dari Report Penjualan bulan berjalan
        $soaByFaktur = [];
        try {
            $soaMonthStart = date('Y-m-01', strtotime($dateFrom));
            $soaMonthEnd = date('Y-m-t', strtotime($dateTo));
            $soaByFaktur = erpFetchSoaByFaktur($base, $cookieFile, $csrfReport, $cfg, $soaMonthStart, $soaMonthEnd);
        } catch (Throwable $ignored) {
            $soaByFaktur = [];
        }

        $rawRows = $dtJson['data'];
        $records = [];
        $fakturSet = [];
        $totalOmzet = 0.0;

        foreach ($rawRows as $row) {
            if (!is_array($row) || count($row) < 26) {
                continue;
            }
            $namaSales = erpCleanCell($row[1] ?? '');
            $noFaktur = erpCleanCell($row[2] ?? '');
            $tanggal = erpCleanCell($row[4] ?? '');
            $status = erpCleanCell($row[5] ?? '');
            $namaCustomer = erpCleanCell($row[6] ?? '');
            $namaBarang = erpCleanCell($row[8] ?? '');
            $qty = (int)round((float)str_replace(',', '', erpCleanCell($row[10] ?? '1')));
            $jumlah = erpParseAmount($row[13] ?? 0);
            $hargaH = erpCleanCell($row[22] ?? '-');
            $kelompok = erpCleanCell($row[24] ?? '');
            $merk = erpCleanCell($row[25] ?? '');
            $sn = erpCleanCell($row[29] ?? '');
            if ($sn === '-' || strtoupper($sn) === 'NAN') {
                $sn = '';
            }

            // Pengaman ganda: jika filter OFF aktif, pastikan hanya transaksi Offline
            if (strtoupper($cfg['kode_marketplace']) === 'OFF' && $status !== '' && strcasecmp($status, 'Offline') !== 0) {
                continue;
            }

            if ($namaSales === '' || $namaBarang === '') {
                continue;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
                $ts = strtotime($tanggal);
                if ($ts === false) {
                    continue;
                }
                $tanggal = date('Y-m-d', $ts);
            }
            if ($qty <= 0) {
                $qty = 1;
            }
            if ($hargaH === '') {
                $hargaH = '-';
            }

            if ($noFaktur !== '') {
                $fakturSet[$noFaktur] = true;
            }
            $totalOmzet += $jumlah;

            $records[] = [
                'nama_sales'        => $namaSales,
                'tanggal_transaksi' => $tanggal,
                'nama_barang'       => $namaBarang,
                'qty'               => $qty,
                'jumlah'            => $jumlah,
                'harga_h'           => $hargaH,
                'no_faktur'         => $noFaktur !== '' ? $noFaktur : null,
                'nama_customer'     => $namaCustomer !== '' ? $namaCustomer : null,
                'kelompok'          => $kelompok !== '' ? $kelompok : null,
                'merk'              => $merk !== '' ? $merk : null,
                'sn'                => $sn !== '' ? mb_substr($sn, 0, 120) : null,
                'soa'               => ($noFaktur !== '' && isset($soaByFaktur[strtoupper($noFaktur)]))
                    ? $soaByFaktur[strtoupper($noFaktur)]
                    : null,
            ];
        }

        // Pengaman: jika rentang tanggal berjalan kosong dari ERP, jangan menghapus data tanpa sengaja jika sebelumnya ada >0
        if (empty($records)) {
            return [
                'date_from'     => $dateFrom,
                'date_to'       => $dateTo,
                'kode_cabang'   => $cfg['kode_cabang'],
                'marketplace'   => $cfg['kode_marketplace'],
                'total_faktur'  => 0,
                'rows_replaced' => 0,
                'rows_inserted' => 0,
                'total_omzet'   => 0.0,
                'synced_at'     => date('Y-m-d H:i:s'),
                'message'       => "Tidak ada data transaksi Offline pada rentang {$dateFrom} s/d {$dateTo}. Database tidak diubah.",
            ];
        }

        $fakturs = array_keys($fakturSet);

        // 5. Sinkronisasi transaksional (mode faktur_date: ganti rentang tanggal + faktur terkait agar 0 duplikat)
        $pdo->beginTransaction();
        try {
            $delRange = $pdo->prepare('DELETE FROM penjualan WHERE tanggal_transaksi BETWEEN ? AND ?');
            $delRange->execute([$dateFrom, $dateTo]);
            $rowsReplaced = $delRange->rowCount();

            foreach (array_chunk($fakturs, 400) as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                $delFak = $pdo->prepare("DELETE FROM penjualan WHERE no_faktur IN ({$placeholders})");
                $delFak->execute($chunk);
                $rowsReplaced += $delFak->rowCount();
            }

            $ins = $pdo->prepare("
                INSERT INTO penjualan
                    (nama_sales, tanggal_transaksi, nama_barang, qty, jumlah, harga_h, no_faktur, nama_customer, kelompok, merk, sn, soa)
                VALUES
                    (:nama_sales, :tanggal_transaksi, :nama_barang, :qty, :jumlah, :harga_h, :no_faktur, :nama_customer, :kelompok, :merk, :sn, :soa)
            ");

            foreach ($records as $r) {
                $ins->execute([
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
                    ':sn'                => $r['sn'],
                    ':soa'               => $r['soa'],
                ]);
            }

            if (!empty($soaByFaktur)) {
                $updSoa = $pdo->prepare("
                    UPDATE penjualan
                    SET soa = :soa
                    WHERE no_faktur = :no_faktur
                      AND (soa IS NULL OR soa <> :soa2)
                ");
                foreach ($soaByFaktur as $fakUpper => $soaVal) {
                    $updSoa->execute([
                        ':soa'       => $soaVal,
                        ':soa2'      => $soaVal,
                        ':no_faktur' => $fakUpper,
                    ]);
                }
            }

            $rowsInserted = count($records);
            $logLabel = ($trigger === 'erp_manual' ? 'ERP MANUAL SYNC' : 'ERP AUTO-SYNC')
                . sprintf(' (%s · %s)', $cfg['kode_cabang'], $cfg['kode_marketplace']);

            $logStmt = $pdo->prepare("
                INSERT INTO import_logs
                    (filename, sync_mode, date_from, date_to, total_faktur, rows_replaced, rows_inserted, total_omzet)
                VALUES
                    (:filename, :sync_mode, :date_from, :date_to, :total_faktur, :rows_replaced, :rows_inserted, :total_omzet)
            ");
            $logStmt->execute([
                ':filename'      => $logLabel,
                ':sync_mode'     => $trigger,
                ':date_from'     => $dateFrom,
                ':date_to'       => $dateTo,
                ':total_faktur'  => count($fakturs),
                ':rows_replaced' => $rowsReplaced,
                ':rows_inserted' => $rowsInserted,
                ':total_omzet'   => round($totalOmzet, 2),
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // 6. Sinkronisasi otomatis status terjual List Laptop Aging berdasarkan SN transaksi
        $agingSync = syncLaptopAgingWithPenjualan($pdo, ['reconcile_unmatched' => true]);
        $agingNote = '';
        if (!empty($agingSync['ran'])) {
            $parts = [];
            if (($agingSync['marked_sold'] ?? 0) > 0) {
                $parts[] = $agingSync['marked_sold'] . ' aging ditandai terjual';
            }
            if (($agingSync['updated_match'] ?? 0) > 0) {
                $parts[] = $agingSync['updated_match'] . ' aging diselaraskan';
            }
            if (($agingSync['reverted_unmatched'] ?? 0) > 0) {
                $parts[] = $agingSync['reverted_unmatched'] . ' aging dikoreksi belum terjual';
            }
            if (!empty($parts)) {
                $agingNote = ' · Sync SN Aging: ' . implode(', ', $parts) . '.';
            }
        }

        return [
            'date_from'     => $dateFrom,
            'date_to'       => $dateTo,
            'kode_cabang'   => $cfg['kode_cabang'],
            'marketplace'   => $cfg['kode_marketplace'],
            'total_faktur'  => count($fakturs),
            'rows_replaced' => $rowsReplaced,
            'rows_inserted' => $rowsInserted,
            'total_omzet'   => round($totalOmzet, 2),
            'aging_sync'    => $agingSync,
            'synced_at'     => date('Y-m-d H:i:s'),
            'message'       => sprintf(
                'Sync ERP berhasil (%s s/d %s): %d baris / %d faktur diperbarui.%s',
                $dateFrom,
                $dateTo,
                $rowsInserted,
                count($fakturs),
                $agingNote
            ),
        ];
    } finally {
        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }
    }
}
