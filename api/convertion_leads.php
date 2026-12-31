<?php
/**
 * REST API Convertion Leads Sales — KLA Computer Kediri
 * Semua angka (Total Leads, Total Deal, Total Loss, % Convertion Deal)
 * dihitung murni dari input manual pada menu Convertion Leads Sales.
 *
 * Endpoint (Super Admin):
 *   GET  ?action=rekap&bulan=<1..12|ALL>&tahun=<YYYY> -> Rekap convertion, grafik, ranking & riwayat
 *   POST ?action=create                               -> Simpan catatan Deal atau Loss
 *   POST ?action=delete                               -> Hapus catatan berdasarkan id
 *   POST ?action=reset_period                         -> Reset seluruh angka periode terpilih menjadi 0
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

function clResolveDateRange(string $bulanRaw, int $tahun, string $tanggalRaw = 'ALL'): array
{
    if ($tahun < 2020 || $tahun > 2100) {
        $tahun = (int)date('Y');
    }
    if (strtoupper(trim($bulanRaw)) === 'ALL') {
        return [
            'tanggal'      => 'ALL',
            'bulan'        => 'ALL',
            'tahun'        => $tahun,
            'date_start'   => sprintf('%04d-01-01', $tahun),
            'date_end'     => sprintf('%04d-12-31', $tahun),
            'period_label' => 'Tahun ' . $tahun,
        ];
    }
    $bulanInt = (int)$bulanRaw;
    if ($bulanInt < 1 || $bulanInt > 12) {
        $bulanInt = (int)date('n');
    }
    $dateStart = sprintf('%04d-%02d-01', $tahun, $bulanInt);
    $maxDay = (int)date('t', strtotime($dateStart));

    $tglClean = strtoupper(trim($tanggalRaw));
    if ($tglClean !== '' && $tglClean !== 'ALL' && ctype_digit($tglClean)) {
        $dayInt = (int)$tglClean;
        if ($dayInt >= 1 && $dayInt <= $maxDay) {
            $exactDate = sprintf('%04d-%02d-%02d', $tahun, $bulanInt, $dayInt);
            return [
                'tanggal'      => $dayInt,
                'bulan'        => $bulanInt,
                'tahun'        => $tahun,
                'date_start'   => $exactDate,
                'date_end'     => $exactDate,
                'period_label' => $dayInt . ' ' . clMonthNameId($bulanInt) . ' ' . $tahun,
            ];
        }
    }

    return [
        'tanggal'      => 'ALL',
        'bulan'        => $bulanInt,
        'tahun'        => $tahun,
        'date_start'   => $dateStart,
        'date_end'     => date('Y-m-t', strtotime($dateStart)),
        'period_label' => clMonthNameId($bulanInt) . ' ' . $tahun,
    ];
}

$action = trim((string)($_GET['action'] ?? 'rekap'));

try {
    $pdo = getDbConnection();

    if ($action === 'sales_daily') {
        $tanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }
        $linkedSales = trim((string)($currentUser['nama_sales'] ?? ''));
        $fallbackName = trim((string)($currentUser['nama_lengkap'] ?? ''));
        $reqSales = trim((string)($_GET['nama_sales'] ?? ''));
        $namaSales = $isSuperAdmin
            ? ($reqSales !== '' ? $reqSales : $linkedSales)
            : ($linkedSales !== '' ? $linkedSales : ($reqSales !== '' ? $reqSales : $fallbackName));

        $entries = [];
        $totalDeal = 0;
        $totalLoss = 0;

        if ($namaSales !== '') {
            $stmt = $pdo->prepare("
                SELECT id, tanggal, TRIM(nama_sales) AS nama_sales,
                       COALESCE(NULLIF(TRIM(status), ''), 'Loss') AS status,
                       COALESCE(qty, 1) AS qty,
                       jenis_loss, keterangan, created_by, created_at
                FROM convertion_leads_loss
                WHERE tanggal = :tanggal
                  AND LOWER(TRIM(nama_sales)) = LOWER(TRIM(:sales))
                ORDER BY id DESC
            ");
            $stmt->execute([
                ':tanggal' => $tanggal,
                ':sales'   => $namaSales,
            ]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $st = strcasecmp(trim((string)($r['status'] ?? 'Loss')), 'Deal') === 0 ? 'Deal' : 'Loss';
                $q = max(1, (int)($r['qty'] ?? 1));
                $jl = trim((string)($r['jenis_loss'] ?? ''));
                if ($st === 'Deal') {
                    $totalDeal += $q;
                } else {
                    if ($jl === '') $jl = 'Lainnya';
                    $totalLoss += $q;
                }
                $entries[] = [
                    'id'         => (int)$r['id'],
                    'tanggal'    => (string)$r['tanggal'],
                    'nama_sales' => (string)$r['nama_sales'],
                    'status'     => $st,
                    'qty'        => $q,
                    'jenis_loss' => $st === 'Deal' ? '-' : $jl,
                    'keterangan' => (string)($r['keterangan'] ?? ''),
                    'created_by' => (string)($r['created_by'] ?? ''),
                    'created_at' => (string)($r['created_at'] ?? ''),
                ];
            }
        }

        clJson([
            'success'         => true,
            'tanggal'         => $tanggal,
            'nama_sales'      => $namaSales,
            'loss_categories' => CL_LOSS_CATEGORIES,
            'summary'         => [
                'total_leads' => $totalDeal + $totalLoss,
                'total_deal'  => $totalDeal,
                'total_loss'  => $totalLoss,
            ],
            'entries'         => $entries,
        ]);
    }

    if ($action === 'rekap') {
        if (!$isSuperAdmin) {
            clJson(['success' => false, 'message' => 'Hanya Super Admin yang dapat melihat rekap seluruh tim.'], 403);
        }
        $period = clResolveDateRange(
            (string)($_GET['bulan'] ?? (string)date('n')),
            (int)($_GET['tahun'] ?? date('Y')),
            (string)($_GET['tanggal'] ?? 'ALL')
        );

        // 1. Ambil daftar nama sales dari tabel `users` dengan role = 'sales'
        $salesMap = [];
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

        // 2. Ambil seluruh catatan input manual (Deal & Loss) pada periode terpilih
        $stmt = $pdo->prepare("
            SELECT id, tanggal, TRIM(nama_sales) AS nama_sales,
                   COALESCE(NULLIF(TRIM(status), ''), 'Loss') AS status,
                   COALESCE(qty, 1) AS qty,
                   jenis_loss, keterangan, created_by, created_at
            FROM convertion_leads_loss
            WHERE tanggal BETWEEN :d1 AND :d2
            ORDER BY tanggal DESC, id DESC
        ");
        $stmt->execute([':d1' => $period['date_start'], ':d2' => $period['date_end']]);

        $entries = [];
        $dealBySales = [];
        $lossBySales = [];
        $lossByJenis = [];
        foreach (CL_LOSS_CATEGORIES as $cat) {
            $lossByJenis[$cat] = 0;
        }

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sname = trim((string)($r['nama_sales'] ?? ''));
            $skey = mb_strtolower($sname);
            if ($sname !== '' && !isset($salesMap[$skey])) {
                $salesMap[$skey] = $sname;
            }
            $canonicalSales = $salesMap[$skey] ?? $sname;
            $status = strcasecmp(trim((string)($r['status'] ?? 'Loss')), 'Deal') === 0 ? 'Deal' : 'Loss';
            $qty = max(1, (int)($r['qty'] ?? 1));
            $jenis = trim((string)($r['jenis_loss'] ?? ''));

            if ($status === 'Deal') {
                $dealBySales[$skey] = ($dealBySales[$skey] ?? 0) + $qty;
            } else {
                if ($jenis === '') {
                    $jenis = 'Lainnya';
                }
                if (!array_key_exists($jenis, $lossByJenis)) {
                    $lossByJenis[$jenis] = 0;
                }
                $lossBySales[$skey] = ($lossBySales[$skey] ?? 0) + $qty;
                $lossByJenis[$jenis] += $qty;
            }

            $entries[] = [
                'id'         => (int)$r['id'],
                'tanggal'    => (string)$r['tanggal'],
                'nama_sales' => $canonicalSales,
                'status'     => $status,
                'qty'        => $qty,
                'jenis_loss' => $status === 'Deal' ? '-' : $jenis,
                'keterangan' => (string)($r['keterangan'] ?? ''),
                'created_by' => (string)($r['created_by'] ?? ''),
                'created_at' => (string)($r['created_at'] ?? ''),
            ];
        }

        // 3. Susun rekap per sales (semua angka mulai dari 0 sampai diinput user)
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

        // 4. Grafik Line: Total Loss per Sales
        $lineCards = $salesCards;
        usort($lineCards, static fn(array $a, array $b): int => strnatcasecmp($a['nama_sales'], $b['nama_sales']));
        $lineChart = [
            'labels' => array_map(static fn(array $c): string => $c['nama_sales'], $lineCards),
            'values' => array_map(static fn(array $c): int => (int)$c['total_loss'], $lineCards),
        ];

        // 5. Grafik Bar: Total Loss per Jenis
        $barChart = [
            'labels' => array_keys($lossByJenis),
            'values' => array_values($lossByJenis),
        ];

        // 6. Tabel Ranking Jenis Loss Terbanyak & Persentase Porsi Terhadap Total Tim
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

        // Daftar sales khusus dropdown (role = 'sales' aktif)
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
            'tanggal'         => $period['tanggal'],
            'bulan'           => $period['bulan'],
            'tahun'           => $period['tahun'],
            'period_label'    => $period['period_label'],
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
        $linkedSales = trim((string)($currentUser['nama_sales'] ?? ''));
        $reqSales = trim((string)($input['nama_sales'] ?? ''));
        $namaSales = (!$isSuperAdmin && $linkedSales !== '')
            ? $linkedSales
            : ($reqSales !== '' ? $reqSales : trim((string)($currentUser['nama_lengkap'] ?? '')));
        $statusRaw = trim((string)($input['status'] ?? 'Loss'));
        $status = strcasecmp($statusRaw, 'Deal') === 0 ? 'Deal' : 'Loss';
        $qty = max(1, (int)($input['qty'] ?? 1));
        $jenisLoss = trim((string)($input['jenis_loss'] ?? ''));
        $keterangan = trim((string)($input['keterangan'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            clJson(['success' => false, 'message' => 'Tanggal tidak valid (wajib YYYY-MM-DD).'], 422);
        }
        if ($namaSales === '') {
            clJson(['success' => false, 'message' => 'Nama Sales wajib dipilih.'], 422);
        }
        if ($status === 'Loss' && !in_array($jenisLoss, CL_LOSS_CATEGORIES, true)) {
            clJson(['success' => false, 'message' => 'Kategori Jenis Loss wajib dipilih.'], 422);
        }

        $stmt = $pdo->prepare("
            INSERT INTO convertion_leads_loss (tanggal, nama_sales, status, qty, jenis_loss, keterangan, created_by)
            VALUES (:tanggal, :nama_sales, :status, :qty, :jenis_loss, :keterangan, :created_by)
        ");
        $stmt->execute([
            ':tanggal'    => $tanggal,
            ':nama_sales' => $namaSales,
            ':status'     => $status,
            ':qty'        => $qty,
            ':jenis_loss' => $status === 'Deal' ? null : $jenisLoss,
            ':keterangan' => $keterangan !== '' ? $keterangan : null,
            ':created_by' => (string)($currentUser['username'] ?? 'admin'),
        ]);

        clJson([
            'success' => true,
            'message' => sprintf('Data %s (%d) untuk %s berhasil disimpan.', $status, $qty, $namaSales),
        ]);
    }

    if ($action === 'sync_daily') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            clJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $input = clReadBody();
        $tanggal = trim((string)($input['tanggal'] ?? ''));
        $linkedSales = trim((string)($currentUser['nama_sales'] ?? ''));
        $reqSales = trim((string)($input['nama_sales'] ?? ''));
        $namaSales = (!$isSuperAdmin && $linkedSales !== '')
            ? $linkedSales
            : ($reqSales !== '' ? $reqSales : trim((string)($currentUser['nama_lengkap'] ?? '')));
        $dealQty = max(0, (int)($input['deal_qty'] ?? 0));
        $lossesRaw = is_array($input['losses'] ?? null) ? $input['losses'] : [];

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            clJson(['success' => false, 'message' => 'Tanggal tidak valid (wajib YYYY-MM-DD).'], 422);
        }
        if ($namaSales === '') {
            clJson(['success' => false, 'message' => 'Nama Sales wajib dipilih.'], 422);
        }

        $cleanLosses = [];
        foreach ($lossesRaw as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $jenis = trim((string)($item['jenis_loss'] ?? ''));
            $ket = trim((string)($item['keterangan'] ?? ''));
            if (!in_array($jenis, CL_LOSS_CATEGORIES, true)) {
                clJson([
                    'success' => false,
                    'message' => sprintf('Loss #%d: Jenis Loss wajib dipilih.', $idx + 1),
                ], 422);
            }
            if ($ket === '') {
                clJson([
                    'success' => false,
                    'message' => sprintf('Loss #%d: Keterangan Loss wajib diisi.', $idx + 1),
                ], 422);
            }
            $cleanLosses[] = [
                'jenis_loss' => $jenis,
                'keterangan' => mb_substr($ket, 0, 500),
            ];
        }

        $actor = (string)($currentUser['username'] ?? 'sales');
        $pdo->beginTransaction();
        try {
            $delStmt = $pdo->prepare("
                DELETE FROM convertion_leads_loss
                WHERE tanggal = :tanggal
                  AND LOWER(TRIM(nama_sales)) = LOWER(TRIM(:sales))
            ");
            $delStmt->execute([':tanggal' => $tanggal, ':sales' => $namaSales]);

            $insStmt = $pdo->prepare("
                INSERT INTO convertion_leads_loss (tanggal, nama_sales, status, qty, jenis_loss, keterangan, created_by)
                VALUES (:tanggal, :nama_sales, :status, :qty, :jenis_loss, :keterangan, :created_by)
            ");

            if ($dealQty > 0) {
                $insStmt->execute([
                    ':tanggal'    => $tanggal,
                    ':nama_sales' => $namaSales,
                    ':status'     => 'Deal',
                    ':qty'        => $dealQty,
                    ':jenis_loss' => null,
                    ':keterangan' => 'Auto sync dari Report Harian',
                    ':created_by' => $actor,
                ]);
            }

            foreach ($cleanLosses as $lossItem) {
                $insStmt->execute([
                    ':tanggal'    => $tanggal,
                    ':nama_sales' => $namaSales,
                    ':status'     => 'Loss',
                    ':qty'        => 1,
                    ':jenis_loss' => $lossItem['jenis_loss'],
                    ':keterangan' => $lossItem['keterangan'],
                    ':created_by' => $actor,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }

        $lossTotal = count($cleanLosses);
        clJson([
            'success' => true,
            'message' => sprintf(
                'Convertion Leads (%d Deal, %d Loss) untuk %s berhasil disimpan ke Rekap Admin.',
                $dealQty,
                $lossTotal,
                $namaSales
            ),
            'summary' => [
                'total_leads' => $dealQty + $lossTotal,
                'total_deal'  => $dealQty,
                'total_loss'  => $lossTotal,
            ],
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

        if (!$isSuperAdmin) {
            $linkedSales = trim((string)($currentUser['nama_sales'] ?? ''));
            $ownNames = array_filter([
                mb_strtolower($linkedSales),
                mb_strtolower(trim((string)($currentUser['nama_lengkap'] ?? ''))),
            ]);
            $chk = $pdo->prepare('SELECT TRIM(nama_sales) FROM convertion_leads_loss WHERE id = :id LIMIT 1');
            $chk->execute([':id' => $id]);
            $owner = mb_strtolower(trim((string)$chk->fetchColumn()));
            if ($owner === '' || (!empty($ownNames) && !in_array($owner, $ownNames, true))) {
                clJson(['success' => false, 'message' => 'Anda hanya dapat menghapus catatan milik Anda sendiri.'], 403);
            }
        }

        $stmt = $pdo->prepare('DELETE FROM convertion_leads_loss WHERE id = :id');
        $stmt->execute([':id' => $id]);

        clJson([
            'success' => true,
            'message' => 'Catatan berhasil dihapus.',
        ]);
    }

    if ($action === 'reset_period') {
        if (!$isSuperAdmin) {
            clJson(['success' => false, 'message' => 'Hanya Super Admin yang dapat me-reset periode.'], 403);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            clJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $input = clReadBody();
        $period = clResolveDateRange(
            (string)($input['bulan'] ?? (string)date('n')),
            (int)($input['tahun'] ?? date('Y'))
        );

        $stmt = $pdo->prepare('DELETE FROM convertion_leads_loss WHERE tanggal BETWEEN :d1 AND :d2');
        $stmt->execute([':d1' => $period['date_start'], ':d2' => $period['date_end']]);

        clJson([
            'success' => true,
            'message' => sprintf('Seluruh angka Convertion Leads (%s) berhasil di-reset ke 0.', $period['period_label']),
        ]);
    }

    clJson(['success' => false, 'message' => 'Action API tidak dikenali.'], 400);
} catch (Throwable $e) {
    clJson(['success' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()], 500);
}
