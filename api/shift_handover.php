<?php
/**
 * REST API Serah Terima Setoran Shift — KLA Computer Kediri
 * Khusus role CS (dan Super Admin) untuk mencatat & melaporkan serah terima
 * uang setoran tunai antar CS dari Shift Pagi ke Shift Siang.
 *
 * Sumber Saldo Sistem:
 *   ERP KLA (erp.kla.co.id) -> Finance -> Report Kasir
 *   Filter Tanggal [Hari Ini / tanggal terpilih] -> Status Penjualan [Offline (1)]
 *   -> Total kolom [CASH] (`total_cash`).
 *
 * Endpoint:
 *   GET  ?action=list                         -> Daftar riwayat serah terima, ringkasan KPI, & daftar nama CS
 *   GET  ?action=erp_cash&tanggal=YYYY-MM-DD  -> Tarik Total kolom CASH (Offline) dari ERP Report Kasir
 *   POST ?action=save                         -> Simpan berita acara baru atau perbarui berita acara yang ada
 *   POST ?action=confirm                      -> Konfirmasi penerimaan uang setoran oleh CS Shift Siang
 *   POST ?action=delete                       -> Hapus data berita acara serah terima
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/erp_sync.php';

$currentUser = requireAuthApi();
$userRole = (string)($currentUser['role'] ?? '');
if (!in_array($userRole, ['cs', 'super_admin'], true)) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Akses ditolak. Menu Serah Terima Setoran Shift hanya tersedia untuk role CS.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function shJson(array $payload, int $status = 200): void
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

function shReadBody(): array
{
    $raw = (string)file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function ensureShiftHandoverTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `shift_cash_handovers` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `no_berita_acara` VARCHAR(40) NOT NULL,
          `tanggal` DATE NOT NULL,
          `waktu_serah_terima` TIME NOT NULL,
          `shift_asal` VARCHAR(40) NOT NULL DEFAULT 'Shift Pagi',
          `shift_tujuan` VARCHAR(40) NOT NULL DEFAULT 'Shift Siang',
          `cs_penyerah` VARCHAR(150) NOT NULL,
          `cs_penerima` VARCHAR(150) NOT NULL,
          `pecahan_json` TEXT NOT NULL,
          `total_fisik` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `saldo_sistem` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `modal_kasir` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `selisih` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `status_konfirmasi` ENUM('pending', 'confirmed') NOT NULL DEFAULT 'pending',
          `confirmed_at` DATETIME DEFAULT NULL,
          `confirmed_by` VARCHAR(150) DEFAULT NULL,
          `catatan` TEXT DEFAULT NULL,
          `created_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_no_ba` (`no_berita_acara`),
          KEY `idx_sch_tanggal` (`tanggal`),
          KEY `idx_sch_status` (`status_konfirmasi`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function shFetchErpCashTotal(string $tanggal): array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        throw new InvalidArgumentException('Format tanggal tidak valid (harus YYYY-MM-DD).');
    }

    $cfg = getErpConfig();
    if (!$cfg['configured']) {
        throw new RuntimeException('Kredensial ERP belum dikonfigurasi pada server (config.local.php / ENV).');
    }

    $base = $cfg['base_url'];
    $cookieFile = __DIR__ . '/../config/.erp_kasir_cookie_' . getmypid() . '_' . mt_rand(1000, 9999) . '.tmp';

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
            throw new RuntimeException('Login ke ERP gagal. Periksa kredensial ERP pada konfigurasi server.');
        }

        $reportPage = erpCurlRequest($base . '/finance/kasir/report', $cookieFile);
        $csrfReport = ($reportPage['code'] === 200 ? erpExtractCsrf($reportPage['body']) : null) ?: $csrfLogin;

        $res = erpCurlRequest(
            $base . '/finance/kasir/report/ajax_get_datatable_kasir_report',
            $cookieFile,
            [
                'draw'             => 1,
                'start'            => 0,
                'length'           => 500,
                'tanggal_start'    => $tanggal,
                'tanggal_end'      => $tanggal,
                'kode_cabang'      => $cfg['kode_cabang'],
                'status_penjualan' => '1', // 1 = Offline
            ],
            [
                'X-CSRF-TOKEN: ' . $csrfReport,
                'X-Requested-With: XMLHttpRequest',
                'Accept: application/json',
            ]
        );

        if ($res['code'] !== 200) {
            throw new RuntimeException('Endpoint Report Kasir ERP mengembalikan HTTP ' . $res['code'] . '.');
        }

        $json = json_decode($res['body'], true);
        if (!is_array($json)) {
            throw new RuntimeException('Respons Report Kasir ERP bukan JSON yang valid.');
        }

        $rows = isset($json['data']) && is_array($json['data']) ? $json['data'] : [];
        $recordsTotal = isset($json['recordsTotal']) ? (int)$json['recordsTotal'] : count($rows);
        $totalCash = 0.0;

        if (!empty($rows) && is_array($rows[0]) && array_key_exists('total_cash', $rows[0])) {
            $totalCash = erpParseAmount($rows[0]['total_cash']);
        } else {
            foreach ($rows as $row) {
                if (is_array($row) && isset($row['cash'])) {
                    $totalCash += erpParseAmount($row['cash']);
                }
            }
        }

        return [
            'tanggal'          => $tanggal,
            'total_cash'       => round($totalCash, 2),
            'records_total'    => $recordsTotal,
            'kode_cabang'      => $cfg['kode_cabang'],
            'status_penjualan' => 'Offline',
            'fetched_at'       => date('H:i:s'),
        ];
    } finally {
        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }
    }
}

function shFormatRow(array $row): array
{
    return [
        'id'                 => (int)$row['id'],
        'no_berita_acara'    => (string)$row['no_berita_acara'],
        'tanggal'            => (string)$row['tanggal'],
        'waktu_serah_terima' => substr((string)$row['waktu_serah_terima'], 0, 5),
        'shift_asal'         => (string)$row['shift_asal'],
        'shift_tujuan'       => (string)$row['shift_tujuan'],
        'cs_penyerah'        => (string)$row['cs_penyerah'],
        'cs_penerima'        => (string)$row['cs_penerima'],
        'total_fisik'        => (float)$row['total_fisik'],
        'saldo_sistem'       => (float)$row['saldo_sistem'],
        'modal_kasir'        => (float)$row['modal_kasir'],
        'selisih'            => (float)$row['selisih'],
        'status_konfirmasi'  => (string)$row['status_konfirmasi'],
        'confirmed_at'       => $row['confirmed_at'] !== null ? (string)$row['confirmed_at'] : null,
        'confirmed_by'       => $row['confirmed_by'] !== null ? (string)$row['confirmed_by'] : null,
        'catatan'            => (string)($row['catatan'] ?? ''),
        'created_by'         => (string)($row['created_by'] ?? ''),
        'created_at'         => (string)($row['created_at'] ?? ''),
        'updated_at'         => (string)($row['updated_at'] ?? ''),
    ];
}

function shGenerateNoBeritaAcara(PDO $pdo, string $tanggal): string
{
    $dateCompact = str_replace('-', '', $tanggal);
    $prefix = 'ST-' . $dateCompact . '-';
    $stmt = $pdo->prepare("
        SELECT no_berita_acara
        FROM shift_cash_handovers
        WHERE no_berita_acara LIKE :prefix
        ORDER BY no_berita_acara DESC
        LIMIT 1
    ");
    $stmt->execute([':prefix' => $prefix . '%']);
    $lastNo = (string)$stmt->fetchColumn();
    $nextSeq = 1;
    if ($lastNo !== '' && preg_match('/-(\d+)$/', $lastNo, $m)) {
        $nextSeq = ((int)$m[1]) + 1;
    }
    return $prefix . str_pad((string)$nextSeq, 3, '0', STR_PAD_LEFT);
}

$action = trim((string)($_GET['action'] ?? 'list'));

try {
    if ($action === 'erp_cash') {
        $tanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }
        $erpData = shFetchErpCashTotal($tanggal);
        shJson([
            'success' => true,
            'message' => 'Total CASH Offline ERP berhasil ditarik.',
            'data'    => $erpData,
        ]);
    }

    $pdo = getDbConnection();
    ensureShiftHandoverTable($pdo);

    if ($action === 'list') {
        $dateFrom = trim((string)($_GET['date_from'] ?? ''));
        $dateTo = trim((string)($_GET['date_to'] ?? ''));
        $status = trim((string)($_GET['status'] ?? 'ALL'));
        $search = trim((string)($_GET['search'] ?? ''));

        if ($dateFrom === '' && $dateTo === '') {
            $dateFrom = date('Y-m-01');
            $dateTo = date('Y-m-t');
        }

        $where = [];
        $params = [];
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'tanggal >= :date_from';
            $params[':date_from'] = $dateFrom;
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'tanggal <= :date_to';
            $params[':date_to'] = $dateTo;
        }
        if (in_array($status, ['pending', 'confirmed'], true)) {
            $where[] = 'status_konfirmasi = :status';
            $params[':status'] = $status;
        }
        if ($search !== '') {
            $where[] = '(no_berita_acara LIKE :q OR cs_penyerah LIKE :q2 OR cs_penerima LIKE :q3 OR catatan LIKE :q4)';
            $like = '%' . $search . '%';
            $params[':q'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $pdo->prepare("
            SELECT *
            FROM shift_cash_handovers
            {$whereSql}
            ORDER BY tanggal DESC, waktu_serah_terima DESC, id DESC
            LIMIT 300
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        $totalFisik = 0.0;
        $totalKlop = 0;
        $totalSelisih = 0;
        $totalPending = 0;
        $totalConfirmed = 0;

        foreach ($rows as $r) {
            $formatted = shFormatRow($r);
            $items[] = $formatted;
            $totalFisik += $formatted['total_fisik'];
            if (abs($formatted['selisih']) < 0.01) {
                $totalKlop++;
            } else {
                $totalSelisih++;
            }
            if ($formatted['status_konfirmasi'] === 'confirmed') {
                $totalConfirmed++;
            } else {
                $totalPending++;
            }
        }

        // Daftar resmi penerima (KHUSUS role super_admin & cs aktif) untuk dropdown CS Menerima (Shift Siang)
        $penerimaUsers = [];
        try {
            $uStmt = $pdo->query("
                SELECT TRIM(nama_lengkap) AS nama_lengkap, role
                FROM users
                WHERE role IN ('super_admin', 'cs')
                  AND is_active = 1
                  AND nama_lengkap IS NOT NULL
                  AND TRIM(nama_lengkap) <> ''
                ORDER BY CASE WHEN role = 'cs' THEN 0 ELSE 1 END, nama_lengkap ASC
            ");
            $seenPenerima = [];
            foreach ($uStmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
                $nm = trim((string)($u['nama_lengkap'] ?? ''));
                $rl = (string)($u['role'] ?? '');
                if ($nm === '') {
                    continue;
                }
                $key = mb_strtolower($nm);
                if (isset($seenPenerima[$key])) {
                    continue;
                }
                $seenPenerima[$key] = true;
                $penerimaUsers[] = [
                    'nama_lengkap' => $nm,
                    'role'         => $rl,
                    'role_label'   => $rl === 'super_admin' ? 'Admin' : 'CS',
                ];
            }
        } catch (Throwable $ignored) {
        }

        // Kumpulkan saran nama CS dari tabel users (role cs & super_admin) + riwayat serah terima sebelumnya
        $csNamesMap = [];
        $nameQueries = [
            "SELECT DISTINCT TRIM(nama_lengkap) FROM users WHERE role IN ('cs', 'super_admin') AND is_active = 1 AND nama_lengkap IS NOT NULL AND TRIM(nama_lengkap) <> ''",
            "SELECT DISTINCT TRIM(cs_penyerah) FROM shift_cash_handovers WHERE cs_penyerah <> ''",
        ];
        foreach ($nameQueries as $sql) {
            try {
                foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $nm) {
                    $clean = trim((string)$nm);
                    if ($clean !== '') {
                        $key = mb_strtolower($clean);
                        if (!isset($csNamesMap[$key])) {
                            $csNamesMap[$key] = $clean;
                        }
                    }
                }
            } catch (Throwable $ignored) {
            }
        }
        $csUsers = array_values($csNamesMap);
        sort($csUsers, SORT_NATURAL | SORT_FLAG_CASE);

        shJson([
            'success' => true,
            'items'   => $items,
            'summary' => [
                'total_records'   => count($items),
                'total_fisik'     => $totalFisik,
                'total_klop'      => $totalKlop,
                'total_selisih'   => $totalSelisih,
                'total_pending'   => $totalPending,
                'total_confirmed' => $totalConfirmed,
            ],
            'filters' => [
                'date_from' => $dateFrom,
                'date_to'   => $dateTo,
                'status'    => $status,
                'search'    => $search,
            ],
            'cs_users'       => $csUsers,
            'penerima_users' => $penerimaUsers,
        ]);
    }

    if ($action === 'save') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            shJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }

        $body = shReadBody();
        $id = isset($body['id']) ? (int)$body['id'] : 0;
        $tanggal = trim((string)($body['tanggal'] ?? date('Y-m-d')));
        $waktu = trim((string)($body['waktu_serah_terima'] ?? date('H:i')));
        $shiftAsal = trim((string)($body['shift_asal'] ?? 'Shift Pagi'));
        $shiftTujuan = trim((string)($body['shift_tujuan'] ?? 'Shift Siang'));
        $csPenyerah = trim((string)($body['cs_penyerah'] ?? ''));
        $csPenerima = trim((string)($body['cs_penerima'] ?? ''));
        $totalFisik = isset($body['total_fisik']) ? max(0.0, (float)$body['total_fisik']) : 0.0;
        $saldoSistem = max(0.0, (float)($body['saldo_sistem'] ?? 0));
        $modalKasir = max(0.0, (float)($body['modal_kasir'] ?? 0));
        $catatan = trim((string)($body['catatan'] ?? ''));
        $langsungKonfirmasi = !empty($body['langsung_konfirmasi']);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            shJson(['success' => false, 'message' => 'Format tanggal tidak valid.'], 422);
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $waktu)) {
            $waktu = date('H:i:00');
        } elseif (strlen($waktu) === 5) {
            $waktu .= ':00';
        }
        if ($shiftAsal === '') {
            $shiftAsal = 'Shift Pagi';
        }
        if ($shiftTujuan === '') {
            $shiftTujuan = 'Shift Siang';
        }
        if ($csPenyerah === '') {
            shJson(['success' => false, 'message' => 'Nama CS yang menyerahkan (Shift Pagi) wajib diisi.'], 422);
        }
        if ($csPenerima === '') {
            shJson(['success' => false, 'message' => 'Nama CS yang menerima (Shift Siang) wajib diisi.'], 422);
        }

        if ($totalFisik <= 0 && $saldoSistem <= 0) {
            shJson(['success' => false, 'message' => 'Masukkan Total Uang Tunai yang diserahterimakan atau tarik Saldo Sistem dari ERP.'], 422);
        }

        $selisih = $totalFisik - $saldoSistem;
        $pecahanJson = '{}';
        $actorName = (string)($currentUser['nama_lengkap'] ?? $currentUser['username'] ?? 'CS');

        if ($id > 0) {
            $check = $pdo->prepare("SELECT * FROM shift_cash_handovers WHERE id = :id LIMIT 1");
            $check->execute([':id' => $id]);
            $existing = $check->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                shJson(['success' => false, 'message' => 'Data serah terima tidak ditemukan.'], 404);
            }

            $statusKonfirmasi = (string)$existing['status_konfirmasi'];
            $confirmedAt = $existing['confirmed_at'];
            $confirmedBy = $existing['confirmed_by'];
            if ($langsungKonfirmasi && $statusKonfirmasi !== 'confirmed') {
                $statusKonfirmasi = 'confirmed';
                $confirmedAt = date('Y-m-d H:i:s');
                $confirmedBy = $csPenerima;
            }

            $upd = $pdo->prepare("
                UPDATE shift_cash_handovers
                SET tanggal = :tanggal,
                    waktu_serah_terima = :waktu,
                    shift_asal = :shift_asal,
                    shift_tujuan = :shift_tujuan,
                    cs_penyerah = :cs_penyerah,
                    cs_penerima = :cs_penerima,
                    pecahan_json = :pecahan_json,
                    total_fisik = :total_fisik,
                    saldo_sistem = :saldo_sistem,
                    modal_kasir = :modal_kasir,
                    selisih = :selisih,
                    status_konfirmasi = :status_konfirmasi,
                    confirmed_at = :confirmed_at,
                    confirmed_by = :confirmed_by,
                    catatan = :catatan
                WHERE id = :id
            ");
            $upd->execute([
                ':tanggal'           => $tanggal,
                ':waktu'             => $waktu,
                ':shift_asal'        => $shiftAsal,
                ':shift_tujuan'      => $shiftTujuan,
                ':cs_penyerah'       => $csPenyerah,
                ':cs_penerima'       => $csPenerima,
                ':pecahan_json'      => $pecahanJson,
                ':total_fisik'       => $totalFisik,
                ':saldo_sistem'      => $saldoSistem,
                ':modal_kasir'       => $modalKasir,
                ':selisih'           => $selisih,
                ':status_konfirmasi' => $statusKonfirmasi,
                ':confirmed_at'      => $confirmedAt,
                ':confirmed_by'      => $confirmedBy,
                ':catatan'           => $catatan,
                ':id'                => $id,
            ]);

            $savedId = $id;
            $message = 'Berita acara serah terima berhasil diperbarui.';
        } else {
            $noBa = shGenerateNoBeritaAcara($pdo, $tanggal);
            $statusKonfirmasi = $langsungKonfirmasi ? 'confirmed' : 'pending';
            $confirmedAt = $langsungKonfirmasi ? date('Y-m-d H:i:s') : null;
            $confirmedBy = $langsungKonfirmasi ? $csPenerima : null;

            $ins = $pdo->prepare("
                INSERT INTO shift_cash_handovers
                    (no_berita_acara, tanggal, waktu_serah_terima, shift_asal, shift_tujuan,
                     cs_penyerah, cs_penerima, pecahan_json, total_fisik, saldo_sistem,
                     modal_kasir, selisih, status_konfirmasi, confirmed_at, confirmed_by,
                     catatan, created_by)
                VALUES
                    (:no_ba, :tanggal, :waktu, :shift_asal, :shift_tujuan,
                     :cs_penyerah, :cs_penerima, :pecahan_json, :total_fisik, :saldo_sistem,
                     :modal_kasir, :selisih, :status_konfirmasi, :confirmed_at, :confirmed_by,
                     :catatan, :created_by)
            ");
            $ins->execute([
                ':no_ba'             => $noBa,
                ':tanggal'           => $tanggal,
                ':waktu'             => $waktu,
                ':shift_asal'        => $shiftAsal,
                ':shift_tujuan'      => $shiftTujuan,
                ':cs_penyerah'       => $csPenyerah,
                ':cs_penerima'       => $csPenerima,
                ':pecahan_json'      => $pecahanJson,
                ':total_fisik'       => $totalFisik,
                ':saldo_sistem'      => $saldoSistem,
                ':modal_kasir'       => $modalKasir,
                ':selisih'           => $selisih,
                ':status_konfirmasi' => $statusKonfirmasi,
                ':confirmed_at'      => $confirmedAt,
                ':confirmed_by'      => $confirmedBy,
                ':catatan'           => $catatan,
                ':created_by'        => $actorName,
            ]);

            $savedId = (int)$pdo->lastInsertId();
            $message = 'Berita acara serah terima ' . $noBa . ' berhasil disimpan.';
        }

        $fetch = $pdo->prepare("SELECT * FROM shift_cash_handovers WHERE id = :id LIMIT 1");
        $fetch->execute([':id' => $savedId]);
        $savedRow = $fetch->fetch(PDO::FETCH_ASSOC);

        shJson([
            'success' => true,
            'message' => $message,
            'data'    => $savedRow ? shFormatRow($savedRow) : null,
        ]);
    }

    if ($action === 'confirm') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            shJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $body = shReadBody();
        $id = isset($body['id']) ? (int)$body['id'] : 0;
        if ($id <= 0) {
            shJson(['success' => false, 'message' => 'ID berita acara tidak valid.'], 422);
        }

        $check = $pdo->prepare("SELECT * FROM shift_cash_handovers WHERE id = :id LIMIT 1");
        $check->execute([':id' => $id]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            shJson(['success' => false, 'message' => 'Data serah terima tidak ditemukan.'], 404);
        }

        $confirmedBy = trim((string)($body['confirmed_by'] ?? ($existing['cs_penerima'] ?: ($currentUser['nama_lengkap'] ?? 'CS Shift Siang'))));
        $upd = $pdo->prepare("
            UPDATE shift_cash_handovers
            SET status_konfirmasi = 'confirmed',
                confirmed_at = :confirmed_at,
                confirmed_by = :confirmed_by
            WHERE id = :id
        ");
        $upd->execute([
            ':confirmed_at' => date('Y-m-d H:i:s'),
            ':confirmed_by' => $confirmedBy,
            ':id'           => $id,
        ]);

        $fetch = $pdo->prepare("SELECT * FROM shift_cash_handovers WHERE id = :id LIMIT 1");
        $fetch->execute([':id' => $id]);
        $updated = $fetch->fetch(PDO::FETCH_ASSOC);

        shJson([
            'success' => true,
            'message' => 'Setoran shift telah dikonfirmasi diterima oleh ' . $confirmedBy . '.',
            'data'    => $updated ? shFormatRow($updated) : null,
        ]);
    }

    if ($action === 'delete') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            shJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $body = shReadBody();
        $id = isset($body['id']) ? (int)$body['id'] : 0;
        if ($id <= 0) {
            shJson(['success' => false, 'message' => 'ID berita acara tidak valid.'], 422);
        }

        $del = $pdo->prepare("DELETE FROM shift_cash_handovers WHERE id = :id");
        $del->execute([':id' => $id]);
        if ($del->rowCount() === 0) {
            shJson(['success' => false, 'message' => 'Data serah terima tidak ditemukan.'], 404);
        }

        shJson([
            'success' => true,
            'message' => 'Berita acara serah terima berhasil dihapus.',
        ]);
    }

    shJson(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
} catch (Throwable $e) {
    shJson([
        'success' => false,
        'message' => 'Kesalahan server: ' . $e->getMessage(),
    ], 500);
}
