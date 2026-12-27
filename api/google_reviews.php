<?php
/**
 * REST API Rekap Google Review — KLA Computer Kediri
 * Mengelola input & rekap Google Review per sales per bulan berjalan
 * menggunakan tabel `sales_google_reviews`.
 *
 * Endpoint (Super Admin):
 *   GET  ?action=rekap&bulan=<1..12>&tahun=<YYYY> -> Rekap & riwayat harian Google Review
 *   POST ?action=save                              -> Simpan / perbarui Google Review harian per sales
 *   POST ?action=delete                            -> Hapus entri harian Google Review
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$currentUser = requireAuthApi();
$userRole = (string)($currentUser['role'] ?? '');
$isSuperAdmin = ($userRole === 'super_admin');
$isSalesUser = ($userRole === 'sales');
if (!$isSuperAdmin && !$isSalesUser) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Akses ditolak.'], JSON_UNESCAPED_UNICODE);
    exit;
}

function grJson(array $payload, int $status = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    http_response_code($status);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        http_response_code(500);
        $json = json_encode([
            'success' => false,
            'message' => 'Gagal mengonversi respons ke JSON: ' . json_last_error_msg(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    echo $json;
    exit;
}

function grMonthNameId(int $month): string
{
    $names = [
        1  => 'Januari',
        2  => 'Februari',
        3  => 'Maret',
        4  => 'April',
        5  => 'Mei',
        6  => 'Juni',
        7  => 'Juli',
        8  => 'Agustus',
        9  => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];
    return $names[$month] ?? 'Bulan';
}

function grReadJsonBody(): array
{
    $raw = (string)file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

$action = trim((string)($_GET['action'] ?? 'rekap'));

try {
    $pdo = getDbConnection();
    if ($action === 'rekap') {
        if (!$isSuperAdmin) {
            grJson(['success' => false, 'message' => 'Hanya Super Admin yang dapat melihat rekap seluruh tim.'], 403);
        }
        $bulan = (int)($_GET['bulan'] ?? date('n'));
        $tahun = (int)($_GET['tahun'] ?? date('Y'));
        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int)date('n');
        }
        if ($tahun < 2020 || $tahun > 2100) {
            $tahun = (int)date('Y');
        }

        $today = date('Y-m-d');
        $monthStart = sprintf('%04d-%02d-01', $tahun, $bulan);
        $monthEnd = date('Y-m-t', strtotime($monthStart));

        // 1. Kumpulkan seluruh nama sales yang ada di database (penjualan, users, target_sales, penjualan_lsi, sales_google_reviews)
        $salesMap = [];
        $salesQueries = [
            "SELECT DISTINCT TRIM(nama_sales) AS nm FROM penjualan WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
            "SELECT DISTINCT TRIM(COALESCE(NULLIF(nama_sales, ''), nama_lengkap)) AS nm FROM users WHERE role = 'sales' AND is_active = 1",
            "SELECT DISTINCT TRIM(nama_sales) AS nm FROM target_sales WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
            "SELECT DISTINCT TRIM(nama_sales) AS nm FROM penjualan_lsi WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
            "SELECT DISTINCT TRIM(nama_sales) AS nm FROM sales_google_reviews WHERE nama_sales IS NOT NULL AND TRIM(nama_sales) <> ''",
        ];
        foreach ($salesQueries as $sql) {
            try {
                foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $nm) {
                    $clean = trim((string)$nm);
                    if ($clean !== '') {
                        $key = mb_strtolower($clean);
                        if (!isset($salesMap[$key])) {
                            $salesMap[$key] = $clean;
                        }
                    }
                }
            } catch (Throwable $ignored) {
                // Abaikan jika salah satu tabel pendukung belum ada/kosong
            }
        }

        // 2. Ambil seluruh catatan Google Review pada bulan & tahun terpilih
        $grStmt = $pdo->prepare("
            SELECT id, TRIM(nama_sales) AS nama_sales, tanggal, review_count, updated_at
            FROM sales_google_reviews
            WHERE tanggal BETWEEN :start_date AND :end_date
            ORDER BY tanggal DESC, nama_sales ASC
        ");
        $grStmt->execute([':start_date' => $monthStart, ':end_date' => $monthEnd]);
        $dailyEntries = [];

        $perSales = [];
        foreach ($grStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $nm = trim((string)($r['nama_sales'] ?? ''));
            if ($nm === '') {
                continue;
            }
            $key = mb_strtolower($nm);
            if (!isset($salesMap[$key])) {
                $salesMap[$key] = $nm;
            }
            $canonicalName = $salesMap[$key];
            $tgl = (string)$r['tanggal'];
            $cnt = max(0, (int)$r['review_count']);
            $upd = (string)($r['updated_at'] ?? '');

            $dailyEntries[] = [
                'id'           => (int)$r['id'],
                'nama_sales'   => $canonicalName,
                'tanggal'      => $tgl,
                'review_count' => $cnt,
                'updated_at'   => $upd,
            ];

            if (!isset($perSales[$key])) {
                $perSales[$key] = [
                    'nama_sales'   => $canonicalName,
                    'today_count'  => 0,
                    'month_total'  => 0,
                    'days_logged'  => 0,
                    'last_updated' => $upd,
                ];
            }
            $perSales[$key]['month_total'] += $cnt;
            if ($tgl === $today) {
                $perSales[$key]['today_count'] += $cnt;
            }
            if ($cnt > 0) {
                $perSales[$key]['days_logged']++;
            }
            if ($upd > $perSales[$key]['last_updated']) {
                $perSales[$key]['last_updated'] = $upd;
            }
        }

        // Lengkapi sales yang belum memiliki catatan review di bulan ini
        foreach ($salesMap as $key => $canonicalName) {
            if (!isset($perSales[$key])) {
                $perSales[$key] = [
                    'nama_sales'   => $canonicalName,
                    'today_count'  => 0,
                    'month_total'  => 0,
                    'days_logged'  => 0,
                    'last_updated' => '',
                ];
            }
        }

        $summary = array_values($perSales);
        usort($summary, static function (array $a, array $b): int {
            if ($b['month_total'] !== $a['month_total']) {
                return $b['month_total'] <=> $a['month_total'];
            }
            return strnatcasecmp($a['nama_sales'], $b['nama_sales']);
        });

        $grandTotal = 0;
        $todayTotal = 0;
        foreach ($summary as $row) {
            $grandTotal += $row['month_total'];
            $todayTotal += $row['today_count'];
        }

        foreach ($summary as &$row) {
            $row['share_pct'] = $grandTotal > 0 ? round(($row['month_total'] / $grandTotal) * 100, 1) : 0.0;
        }
        unset($row);

        $salesCount = count($summary);
        $avgPerSales = $salesCount > 0 ? round($grandTotal / $salesCount, 1) : 0.0;
        $topRow = $summary[0] ?? null;
        $topSales = ($topRow && $topRow['month_total'] > 0) ? $topRow['nama_sales'] : '-';
        $topCount = ($topRow && $topRow['month_total'] > 0) ? (int)$topRow['month_total'] : 0;

        $salesList = array_values($salesMap);
        natcasesort($salesList);
        $salesList = array_values($salesList);

        $monthName = grMonthNameId($bulan);
        grJson([
            'success'       => true,
            'bulan'         => $bulan,
            'tahun'         => $tahun,
            'month_name'    => $monthName,
            'period_label'  => $monthName . ' ' . $tahun,
            'today'         => $today,
            'sales_list'    => $salesList,
            'summary'       => $summary,
            'daily_entries' => $dailyEntries,
            'totals'        => [
                'grand_total'   => $grandTotal,
                'today_total'   => $todayTotal,
                'sales_count'   => $salesCount,
                'avg_per_sales' => $avgPerSales,
                'top_sales'     => $topSales,
                'top_count'     => $topCount,
            ],
        ]);
    }

    if ($action === 'save') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            grJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $input = grReadJsonBody();
        $linkedSales = trim((string)($currentUser['nama_sales'] ?? ''));
        $reqSales = trim((string)($input['nama_sales'] ?? ''));
        $namaSales = (!$isSuperAdmin && $linkedSales !== '')
            ? $linkedSales
            : ($reqSales !== '' ? $reqSales : trim((string)($currentUser['nama_lengkap'] ?? '')));
        $tanggal = trim((string)($input['tanggal'] ?? ''));
        $reviewCount = max(0, (int)($input['review_count'] ?? 0));

        if ($namaSales === '') {
            grJson(['success' => false, 'message' => 'Nama sales wajib dipilih.'], 422);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            grJson(['success' => false, 'message' => 'Format tanggal tidak valid (YYYY-MM-DD).'], 422);
        }

        $stmt = $pdo->prepare("
            INSERT INTO sales_google_reviews (nama_sales, tanggal, review_count)
            VALUES (:sales, :tanggal, :review_count)
            ON DUPLICATE KEY UPDATE review_count = VALUES(review_count)
        ");
        $stmt->execute([
            ':sales'        => $namaSales,
            ':tanggal'      => $tanggal,
            ':review_count' => $reviewCount,
        ]);

        // Hitung ulang total bulan berjalan untuk sales terkait agar Report Harian & Rekap Admin selalu identik
        $monthStart = substr($tanggal, 0, 7) . '-01';
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $totStmt = $pdo->prepare("
            SELECT COALESCE(SUM(review_count), 0)
            FROM sales_google_reviews
            WHERE LOWER(TRIM(nama_sales)) = LOWER(TRIM(:sales))
              AND tanggal BETWEEN :d1 AND :d2
        ");
        $totStmt->execute([':sales' => $namaSales, ':d1' => $monthStart, ':d2' => $monthEnd]);
        $monthTotal = (int)$totStmt->fetchColumn();

        grJson([
            'success'     => true,
            'message'     => sprintf('Google Review %s (%s) = %d berhasil disimpan ke Rekap Google Review.', $namaSales, $tanggal, $reviewCount),
            'review_today'=> $reviewCount,
            'month_total' => $monthTotal,
            'month_prev'  => max(0, $monthTotal - $reviewCount),
        ]);
    }

    if ($action === 'set_total') {
        if (!$isSuperAdmin) {
            grJson(['success' => false, 'message' => 'Hanya Super Admin yang dapat mengubah total manual.'], 403);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            grJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $input = grReadJsonBody();
        $namaSales = trim((string)($input['nama_sales'] ?? ''));
        $bulan = (int)($input['bulan'] ?? date('n'));
        $tahun = (int)($input['tahun'] ?? date('Y'));
        $totalCount = max(0, (int)($input['total_count'] ?? 0));

        if ($namaSales === '') {
            grJson(['success' => false, 'message' => 'Nama sales tidak valid.'], 422);
        }
        if ($bulan < 1 || $bulan > 12 || $tahun < 2020 || $tahun > 2100) {
            grJson(['success' => false, 'message' => 'Periode bulan/tahun tidak valid.'], 422);
        }

        $monthStart = sprintf('%04d-%02d-01', $tahun, $bulan);
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $today = date('Y-m-d');
        $targetDate = ($bulan === (int)date('n') && $tahun === (int)date('Y')) ? $today : $monthEnd;

        $pdo->beginTransaction();
        try {
            if ($totalCount === 0) {
                $delStmt = $pdo->prepare('
                    DELETE FROM sales_google_reviews
                    WHERE LOWER(TRIM(nama_sales)) = LOWER(:sales)
                      AND tanggal BETWEEN :start_date AND :end_date
                ');
                $delStmt->execute([
                    ':sales'      => $namaSales,
                    ':start_date' => $monthStart,
                    ':end_date'   => $monthEnd,
                ]);
            } else {
                $otherStmt = $pdo->prepare('
                    SELECT COALESCE(SUM(review_count), 0) AS other_sum
                    FROM sales_google_reviews
                    WHERE LOWER(TRIM(nama_sales)) = LOWER(:sales)
                      AND tanggal BETWEEN :start_date AND :end_date
                      AND tanggal <> :target_date
                ');
                $otherStmt->execute([
                    ':sales'       => $namaSales,
                    ':start_date'  => $monthStart,
                    ':end_date'    => $monthEnd,
                    ':target_date' => $targetDate,
                ]);
                $otherSum = (int)$otherStmt->fetchColumn();

                if ($totalCount >= $otherSum) {
                    $newTargetVal = $totalCount - $otherSum;
                    $upsert = $pdo->prepare('
                        INSERT INTO sales_google_reviews (nama_sales, tanggal, review_count)
                        VALUES (:sales, :tanggal, :review_count)
                        ON DUPLICATE KEY UPDATE review_count = VALUES(review_count)
                    ');
                    $upsert->execute([
                        ':sales'        => $namaSales,
                        ':tanggal'      => $targetDate,
                        ':review_count' => $newTargetVal,
                    ]);
                } else {
                    $delStmt = $pdo->prepare('
                        DELETE FROM sales_google_reviews
                        WHERE LOWER(TRIM(nama_sales)) = LOWER(:sales)
                          AND tanggal BETWEEN :start_date AND :end_date
                    ');
                    $delStmt->execute([
                        ':sales'      => $namaSales,
                        ':start_date' => $monthStart,
                        ':end_date'   => $monthEnd,
                    ]);
                    $ins = $pdo->prepare('
                        INSERT INTO sales_google_reviews (nama_sales, tanggal, review_count)
                        VALUES (:sales, :tanggal, :review_count)
                    ');
                    $ins->execute([
                        ':sales'        => $namaSales,
                        ':tanggal'      => $targetDate,
                        ':review_count' => $totalCount,
                    ]);
                }
            }
            $pdo->commit();
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }

        grJson([
            'success' => true,
            'message' => sprintf(
                'Total Google Review %s (%s %d) berhasil diubah menjadi %d.',
                $namaSales,
                grMonthNameId($bulan),
                $tahun,
                $totalCount
            ),
        ]);
    }

    if ($action === 'delete') {
        if (!$isSuperAdmin) {
            grJson(['success' => false, 'message' => 'Hanya Super Admin yang dapat menghapus entri.'], 403);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            grJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $input = grReadJsonBody();
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            grJson(['success' => false, 'message' => 'ID entri tidak valid.'], 422);
        }

        $stmt = $pdo->prepare('DELETE FROM sales_google_reviews WHERE id = :id');
        $stmt->execute([':id' => $id]);

        grJson([
            'success' => true,
            'message' => 'Entri Google Review berhasil dihapus.',
        ]);
    }

    grJson(['success' => false, 'message' => 'Action API tidak dikenali.'], 400);
} catch (Throwable $e) {
    grJson(['success' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()], 500);
}
