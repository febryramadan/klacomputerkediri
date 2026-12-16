<?php
/**
 * Sinkronisasi Otomatis antara Data Penjualan (`penjualan`) dan List Laptop Aging (`laptop_aging`)
 * berdasarkan nomor Serial Number (SN).
 *
 * Aturan Sinkronisasi:
 *  1. Normalisasi SN: huruf kapital & tanpa spasi berlebih.
 *  2. Jika SN di `laptop_aging` ditemukan di `penjualan`, status otomatis menjadi Terjual
 *     dengan `sales` = `penjualan.nama_sales` dan `tanggal_terjual` = `penjualan.tanggal_transaksi`.
 *  3. Jika opsi `reconcile_unmatched` aktif dan `penjualan` sudah memiliki data SN:
 *     laptop aging yang berstatus Terjual (di dalam periode/rentang tanggal yang tercakup di `penjualan`)
 *     namun SN-nya TIDAK ditemukan di `penjualan` akan otomatis diperbaiki kembali menjadi
 *     Belum Terjual / Stok Aging (`sales = NULL, tanggal_terjual = NULL`),
 *     sehingga status terjual di List Laptop Aging 100% match dengan Data Transaksi.
 */

declare(strict_types=1);

function agingNormalizeSnKey(?string $sn): string
{
    $clean = strtoupper(trim((string)$sn));
    if ($clean === '' || $clean === '-' || $clean === 'NAN') {
        return '';
    }
    $compact = preg_replace('/[^A-Z0-9]/', '', $clean);
    return is_string($compact) ? $compact : $clean;
}

/**
 * Menghasilkan daftar kunci SN (termasuk multi-SN dan suffix 8 karakter untuk barcode Lenovo 1S...).
 * @return string[]
 */
function agingExtractSnKeys(?string $rawSn): array
{
    $raw = trim((string)$rawSn);
    if ($raw === '' || $raw === '-' || strtoupper($raw) === 'NAN') {
        return [];
    }
    $parts = preg_split('/[\r\n,;\/|]+/', $raw) ?: [$raw];
    $keys = [];
    foreach ($parts as $part) {
        $norm = agingNormalizeSnKey($part);
        if ($norm === '' || strlen($norm) < 4) {
            continue;
        }
        $keys[$norm] = $norm;
        // Barcode Lenovo sering diawali "1S" + 10 char MTM + 8 char SN (total >= 18 char)
        if (str_starts_with($norm, '1S') && strlen($norm) >= 18) {
            $short = substr($norm, -8);
            if ($short !== '' && strlen($short) === 8) {
                $keys[$short] = $short;
            }
        }
    }
    return array_values($keys);
}

function agingPeriodeToYearMonth(string $periode): ?string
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
    if ($year > 0 && $month >= 1 && $month <= 12) {
        return sprintf('%04d-%02d', $year, $month);
    }
    return null;
}

/**
 * Jalankan sinkronisasi SN antara `penjualan` dan `laptop_aging`.
 *
 * @param PDO   $pdo
 * @param array $opts ['reconcile_unmatched' => bool, 'periode' => string|null]
 * @return array
 */
function syncLaptopAgingWithPenjualan(PDO $pdo, array $opts = []): array
{
    $reconcileUnmatched = array_key_exists('reconcile_unmatched', $opts)
        ? (bool)$opts['reconcile_unmatched']
        : true;
    $filterPeriode = isset($opts['periode']) ? trim((string)$opts['periode']) : '';

    $result = [
        'ran'                => false,
        'reason'             => '',
        'penjualan_sn_count' => 0,
        'total_matched'      => 0,
        'marked_sold'        => 0,
        'updated_match'      => 0,
        'reverted_unmatched' => 0,
    ];

    try {
        // Pastikan kedua tabel dan kolom `sn` pada `penjualan` tersedia
        $hasAging = $pdo->query("SHOW TABLES LIKE 'laptop_aging'")->fetchColumn() !== false;
        if (!$hasAging) {
            $result['reason'] = 'no_aging_table';
            return $result;
        }
        $penjualanCols = $pdo->query("SHOW COLUMNS FROM `penjualan`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('sn', $penjualanCols, true)) {
            $result['reason'] = 'no_sn_column';
            return $result;
        }

        // Ambil seluruh transaksi penjualan yang memiliki SN valid (terbaru lebih diutamakan)
        $txStmt = $pdo->query("
            SELECT id, TRIM(nama_sales) AS nama_sales, tanggal_transaksi, sn
            FROM penjualan
            WHERE sn IS NOT NULL AND TRIM(sn) <> '' AND TRIM(sn) <> '-'
            ORDER BY tanggal_transaksi DESC, id DESC
        ");
        $soldBySn = [];
        $coveredMonths = [];
        $minTxDate = null;

        foreach ($txStmt->fetchAll() as $tx) {
            $snKeys = agingExtractSnKeys($tx['sn'] ?? '');
            if (empty($snKeys)) {
                continue;
            }
            $tgl = trim((string)($tx['tanggal_transaksi'] ?? ''));
            if ($tgl !== '' && strlen($tgl) >= 7) {
                $coveredMonths[substr($tgl, 0, 7)] = true;
                if ($minTxDate === null || $tgl < $minTxDate) {
                    $minTxDate = $tgl;
                }
            }
            foreach ($snKeys as $idx => $snKey) {
                // Key pertama adalah SN penuh (prioritas utama); key berikutnya alias (mis. 8 char Lenovo)
                if (!isset($soldBySn[$snKey])) {
                    $soldBySn[$snKey] = [
                        'nama_sales'        => trim((string)($tx['nama_sales'] ?? '')),
                        'tanggal_transaksi' => $tgl !== '' ? $tgl : null,
                        'is_primary'        => ($idx === 0),
                    ];
                }
            }
        }

        $result['penjualan_sn_count'] = count($soldBySn);

        // Pengaman: jangan mereset status terjual lama apabila kolom SN di penjualan belum terisi sama sekali
        if (empty($soldBySn)) {
            $result['reason'] = 'no_sn_in_penjualan';
            return $result;
        }

        $result['ran'] = true;

        $agSql = 'SELECT id, periode, sn, sales, tanggal_terjual FROM laptop_aging';
        $agParams = [];
        if ($filterPeriode !== '' && $filterPeriode !== 'ALL') {
            $agSql .= ' WHERE periode = :periode';
            $agParams[':periode'] = $filterPeriode;
        }
        $agStmt = $pdo->prepare($agSql);
        $agStmt->execute($agParams);
        $agingRows = $agStmt->fetchAll();

        $markStmt = $pdo->prepare('
            UPDATE laptop_aging
            SET sales = :sales,
                tanggal_terjual = :tanggal_terjual
            WHERE id = :id
        ');
        $revertStmt = $pdo->prepare('
            UPDATE laptop_aging
            SET sales = NULL,
                tanggal_terjual = NULL
            WHERE id = :id
        ');

        foreach ($agingRows as $row) {
            $rowSnKeys = agingExtractSnKeys($row['sn'] ?? '');
            if (empty($rowSnKeys)) {
                continue;
            }

            $matchedTx = null;
            foreach ($rowSnKeys as $rk) {
                if (isset($soldBySn[$rk])) {
                    $matchedTx = $soldBySn[$rk];
                    break;
                }
            }

            $curSales = trim((string)($row['sales'] ?? ''));
            $curTgl = !empty($row['tanggal_terjual']) ? trim((string)$row['tanggal_terjual']) : '';
            $isCurrentlySold = ($curSales !== '' || $curTgl !== '');

            if ($matchedTx !== null) {
                $result['total_matched']++;
                $txSales = $matchedTx['nama_sales'];
                $txTgl = $matchedTx['tanggal_transaksi'];

                if (!$isCurrentlySold) {
                    $markStmt->execute([
                        ':sales'           => $txSales !== '' ? $txSales : null,
                        ':tanggal_terjual' => $txTgl,
                        ':id'              => (int)$row['id'],
                    ]);
                    $result['marked_sold']++;
                } elseif (strcasecmp($curSales, $txSales) !== 0 || $curTgl !== (string)$txTgl) {
                    $markStmt->execute([
                        ':sales'           => $txSales !== '' ? $txSales : null,
                        ':tanggal_terjual' => $txTgl,
                        ':id'              => (int)$row['id'],
                    ]);
                    $result['updated_match']++;
                }
            } elseif ($reconcileUnmatched && $isCurrentlySold) {
                // Hanya koreksi baris dalam cakupan periode/tanggal yang sudah tersinkron di `penjualan`
                $rowYm = agingPeriodeToYearMonth((string)($row['periode'] ?? ''));
                $tglYm = ($curTgl !== '' && strlen($curTgl) >= 7) ? substr($curTgl, 0, 7) : null;

                $inCoveredScope = ($tglYm !== null && isset($coveredMonths[$tglYm]))
                    || ($rowYm !== null && isset($coveredMonths[$rowYm]))
                    || ($curTgl !== '' && $minTxDate !== null && $curTgl >= $minTxDate)
                    || ($rowYm === null && $curTgl === '');

                if ($inCoveredScope) {
                    $revertStmt->execute([':id' => (int)$row['id']]);
                    $result['reverted_unmatched']++;
                }
            }
        }
    } catch (Throwable $e) {
        $result['reason'] = 'error: ' . $e->getMessage();
    }

    return $result;
}
