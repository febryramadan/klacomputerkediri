<?php
/**
 * REST API Convertion Leads Sales — KLA Computer Kediri
 * Mengukur persentase Deal dan Loss per sales, grafik Line (Loss per Sales),
 * grafik Bar (Loss per Jenis), tabel ranking jenis loss terbanyak & porsi terhadap total tim,
 * serta input/hapus catatan Loss harian per sales.
 *
 * Endpoint (Super Admin):
 *   GET  ?action=rekap&bulan=<1..12|ALL>&tahun=<YYYY> -> Rekap convertion, grafik, ranking & riwayat loss
 *   POST ?action=create                               -> Simpan catatan Loss baru
 *   POST ?action=delete                               -> Hapus catatan Loss berdasarkan id
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$currentUser = requireSuperAdminApi();

const CL_LOSS_CATEGORIES = [
    'No stock / Tidak ada unit yang di cari',
    'Discontinue / EOL',
    'Reject lising / Cicilan mahal',
    'Budgeting',
    'Survey / Pikir-pikir',
    'Cari second',
    'Tukar tambah tidak cocok',
    'Lainnya',
];

function clJson(array $payload, int $status = 200): void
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

function clMonthNameId(int $month): string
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

function clReadBody(): array
{
    $raw = (string)file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

$action = trim((string)($_GET['action'] ?? 'rekap'));

try {
    $pdo = getDbConnection();

    if ($action === 'rekap') {
        $bulanRaw = strtoupper(trim((string)($_GET['bulan'] ?? (string)date('n'))));
        $tahun = (int)($_GET['tahun'] ?? date('Y'));
        if ($tahun < 2020 || $tahun > 2100) {
            $tahun = (int)date('Y');
        }

        if ($bulanRaw === 'ALL') {
            $bulan = 'ALL';
            $dateStart = sprintf('%04d-01-01', $tahun);
            $dateEnd = sprintf('%04d-12-31', $tahun);
            $periodLabel = 'Tahun ' . $tahun;
        } else {
            $bulanInt = (int)$bulanRaw;
            if ($bulanInt < 1 || $bulanInt > 12) {
                $bulanInt = (int)date('n');
            }
            $bulan = $bulanInt;
            $dateStart = sprintf('%04d-%02d-01', $tahun, $bulanInt);
            $dateEnd = date('Y-m-t', strtotime($dateStart));
            $periodLabel = clMonthNameId($bulanInt) . ' ' . $tahun;
        }

        // 1. Ambil daftar nama sales dari tabel `users` dengan role = 'sales'
        $salesMap = []; // key lowercase => canonical name
        $userStmt = $pdo->query("
            SELECT TRIM(COALESCE(NULLIF(nama_sales, ''), nama_lengkap)) AS nm
            FROM users
            WHERE role = 'sales'
              AND is_active = 1
            ORDER BY 1 ASC
        ");
        foreach ($userStmt->fetchAll(PDO::FETCH_COLUMN) as $nm) {
            $clean = trim((string)$nm);
            if ($clean !== '') {
                $key = mb_strtolower($clean);
                if (!isset($salesMap[$key])) {
                    $salesMap[$key] = $clean;
                }
            }
        }

        // 2. Hitung Total Deal per sales dari transaksi berbayar (`penjualan` + `penjualan_lsi`)
        $dealBySales = [];
        $penjStmt = $pdo->prepare("
            SELECT
                LOWER(TRIM(nama_sales)) AS skey,
                TRIM(nama_sales) AS sname,
                COUNT(DISTINCT COALESCE(NULLIF(TRIM(no_faktur), ''), CONCAT('#', id))) AS deal_cnt
            FROM penjualan
            WHERE tanggal_transaksi BETWEEN :d1 AND :d2
              AND jumlah > 0
              AND TRIM(COALESCE(nama_sales, '')) <> ''
            GROUP BY LOWER(TRIM(nama_sales)), TRIM(nama_sales)
        ");
        $penjStmt->execute([':d1' => $dateStart, ':d2' => $dateEnd]);
        foreach ($penjStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $skey = (string)$row['skey'];
            $dealBySales[$skey] = ($dealBySales[$skey] ?? 0) + (int)$row['deal_cnt'];
        }

        try {
            $lsiStmt = $pdo->prepare("
                SELECT
                    LOWER(TRIM(nama_sales)) AS skey,
                    COUNT(*) AS deal_cnt
                FROM penjualan_lsi
                WHERE tanggal_transaksi BETWEEN :d1 AND :d2
                  AND jumlah > 0
                  AND TRIM(COALESCE(nama_sales, '')) <> ''
                GROUP BY LOWER(TRIM(nama_sales))
            ");
            $lsiStmt->execute([':d1' => $dateStart, ':d2' => $dateEnd]);
            foreach ($lsiStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $skey = (string)$row['skey'];
                $dealBySales[$skey] = ($dealBySales[$skey] ?? 0) + (int)$row['deal_cnt'];
            }
        } catch (Throwable $ignored) {
            // Abaikan jika tabel penjualan_lsi belum ada
        }

        // 3. Ambil seluruh catatan Loss pada periode terpilih
        $lossStmt = $pdo->prepare("
            SELECT id, tanggal, TRIM(nama_sales) AS nama_sales, jenis_loss, keterangan, created_by, created_at
            FROM convertion_leads_loss
            WHERE tanggal BETWEEN :d1 AND :d2
            ORDER BY tanggal DESC, id DESC
        ");
        $lossStmt->execute([':d1' => $dateStart, ':d2' => $dateEnd]);
        $entries = [];
        $lossBySales = [];
        $lossByJenis = [];
        foreach (CL_LOSS_CATEGORIES as $cat) {
            $lossByJenis[$cat] = 0;
        }

        foreach ($lossStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sname = trim((string)($r['nama_sales'] ?? ''));
            $skey = mb_strtolower($sname);
            if ($sname !== '' && !isset($salesMap[$skey])) {
                $salesMap[$skey] = $sname;
            }
            $canonicalSales = $salesMap[$skey] ?? $sname;
            $jenis = trim((string)($r['jenis_loss'] ?? 'Lainnya'));
            if (!array_key_exists($jenis, $lossByJenis)) {
                $lossByJenis[$jenis] = 0;
            }

            $lossBySales[$skey] = ($lossBySales[$skey] ?? 0) + 1;
            $lossByJenis[$jenis]++;

            $entries[] = [
                'id'         => (int)$r['id'],
                'tanggal'    => (string)$r['tanggal'],
                'nama_sales' => $canonicalSales,
                'jenis_loss' => $jenis,
                'keterangan' => (string)($r['keterangan'] ?? ''),
                'created_by' => (string)($r['created_by'] ?? ''),
                'created_at' => (string)($r['created_at'] ?? ''),
            ];
        }

        // 4. Susun rekap per sales (Total Leads = Total Deal + Total Loss, % Convertion Deal = (Deal / Leads) * 100)
        $salesCards = [];
        $teamDeal = 0;
        $teamLoss = 0;
        foreach ($salesMap as $skey => $canonicalName) {
            $deal = (int)($dealBySales[$skey] ?? 0);
            $loss = (int)($lossBySales[$skey] ?? 0);
            $leads = $deal + $loss;
            $convPct = $leads > 0 ? round(($deal / $leads) * 100, 1) : 0.0;

            $teamDeal += $deal;
            $teamLoss += $loss;

            $salesCards[] = [
                'nama_sales'     => $canonicalName,
                'total_leads'    => $leads,
                'total_deal'     => $deal,
                'total_loss'     => $loss,
                'convertion_pct' => $convPct,
            ];
        }

        usort($salesCards, static function (array $a, array $b): int {
            if ($b['convertion_pct'] !== $a['convertion_pct']) {
                return $b['convertion_pct'] <=> $a['convertion_pct'];
            }
            if ($b['total_deal'] !== $a['total_deal']) {
                return $b['total_deal'] <=> $a['total_deal'];
            }
            return strnatcasecmp($a['nama_sales'], $b['nama_sales']);
        });

        $teamLeads = $teamDeal + $teamLoss;
        $teamConvPct = $teamLeads > 0 ? round(($teamDeal / $teamLeads) * 100, 1) : 0.0;

        // 5. Data Grafik Line (Total Loss per Sales) - diurutkan alfabetis atau jumlah
        $lineCards = $salesCards;
        usort($lineCards, static fn(array $a, array $b): int => strnatcasecmp($a['nama_sales'], $b['nama_sales']));
        $lineChart = [
            'labels' => array_map(static fn(array $c): string => $c['nama_sales'], $lineCards),
            'values' => array_map(static fn(array $c): int => (int)$c['total_loss'], $lineCards),
        ];

        // 6. Data Grafik Bar (Total Loss per Jenis)
        $barChart = [
            'labels' => array_keys($lossByJenis),
            'values' => array_values($lossByJenis),
        ];

        // 7. Tabel Ranking Jenis Loss Terbanyak & Persentase Porsi Terhadap Total Tim
        $lossRanking = [];
        foreach ($lossByJenis as $jenis => $cnt) {
            $sharePct = $teamLoss > 0 ? round(($cnt / $teamLoss) * 100, 1) : 0.0;
            $lossRanking[] = [
                'jenis_loss' => $jenis,
                'total_loss' => (int)$cnt,
                'share_pct'  => $sharePct,
            ];
        }
        usort($lossRanking, static function (array $a, array $b): int {
            if ($b['total_loss'] !== $a['total_loss']) {
                return $b['total_loss'] <=> $a['total_loss'];
            }
            return strnatcasecmp($a['jenis_loss'], $b['jenis_loss']);
        });

        // Daftar sales khusus dropdown (hanya dari role = 'sales' aktif)
        $salesDropdown = [];
        $ddStmt = $pdo->query("
            SELECT DISTINCT TRIM(COALESCE(NULLIF(nama_sales, ''), nama_lengkap)) AS nm
            FROM users
            WHERE role = 'sales'
              AND is_active = 1
            ORDER BY 1 ASC
        ");
        foreach ($ddStmt->fetchAll(PDO::FETCH_COLUMN) as $nm) {
            $clean = trim((string)$nm);
            if ($clean !== '') {
                $salesDropdown[] = $clean;
            }
        }
        natcasesort($salesDropdown);
        $salesDropdown = array_values($salesDropdown);

        clJson([
            'success'         => true,
            'bulan'           => $bulan,
            'tahun'           => $tahun,
            'period_label'    => $periodLabel,
            'today'           => date('Y-m-d'),
            'loss_categories' => CL_LOSS_CATEGORIES,
            'sales_dropdown'  => $salesDropdown,
            'team_summary'    => [
                'total_leads'    => $teamLeads,
                'total_deal'     => $teamDeal,
                'total_loss'     => $teamLoss,
                'convertion_pct' => $teamConvPct,
            ],
            'sales_cards'     => $salesCards,
            'line_chart'      => $lineChart,
            'bar_chart'       => $barChart,
            'loss_ranking'    => $lossRanking,
            'entries'         => $entries,
        ]);
    }

    if ($action === 'create') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            clJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $input = clReadBody();
        $tanggal = trim((string)($input['tanggal'] ?? ''));
        $namaSales = trim((string)($input['nama_sales'] ?? ''));
        $jenisLoss = trim((string)($input['jenis_loss'] ?? ''));
        $keterangan = trim((string)($input['keterangan'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            clJson(['success' => false, 'message' => 'Tanggal tidak valid (wajib YYYY-MM-DD).'], 422);
        }
        if ($namaSales === '') {
            clJson(['success' => false, 'message' => 'Nama Sales wajib dipilih.'], 422);
        }
        if (!in_array($jenisLoss, CL_LOSS_CATEGORIES, true)) {
            clJson(['success' => false, 'message' => 'Kategori Jenis Loss tidak valid.'], 422);
        }

        $stmt = $pdo->prepare("
            INSERT INTO convertion_leads_loss (tanggal, nama_sales, jenis_loss, keterangan, created_by)
            VALUES (:tanggal, :nama_sales, :jenis_loss, :keterangan, :created_by)
        ");
        $stmt->execute([
            ':tanggal'    => $tanggal,
            ':nama_sales' => $namaSales,
            ':jenis_loss' => $jenisLoss,
            ':keterangan' => $keterangan !== '' ? $keterangan : null,
            ':created_by' => (string)($currentUser['username'] ?? 'admin'),
        ]);

        clJson([
            'success' => true,
            'message' => sprintf('Catatan Loss %s (%s) berhasil disimpan.', $namaSales, $jenisLoss),
        ]);
    }

    if ($action === 'delete') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            clJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $input = clReadBody();
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            clJson(['success' => false, 'message' => 'ID catatan tidak valid.'], 422);
        }

        $stmt = $pdo->prepare('DELETE FROM convertion_leads_loss WHERE id = :id');
        $stmt->execute([':id' => $id]);

        clJson([
            'success' => true,
            'message' => 'Catatan Loss berhasil dihapus.',
        ]);
    }

    clJson(['success' => false, 'message' => 'Action API tidak dikenali.'], 400);
} catch (Throwable $e) {
    clJson(['success' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()], 500);
}
