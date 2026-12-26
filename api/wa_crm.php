<?php
/**
 * REST API Mini-CRM WhatsApp — KLA Computer Kediri
 * Melayani dua klien secara terpadu:
 *   1. Dashboard CRM WhatsApp pada panel Super Admin (`index.php#wa-crm`) — autentikasi sesi Super Admin.
 *   2. Chrome Extension Side Panel (`web.whatsapp.com`) — autentikasi header `X-WA-CRM-Key`.
 *
 * Endpoint:
 *   GET  ?action=ping                      -> Cek konektivitas Extension + daftar CS
 *   GET  ?action=meta                      -> API Key (khusus Super Admin) & daftar CS
 *   GET  ?action=lookup&no_wa=...&nama=... -> Cari lead berdasarkan nomor WA / nama (Extension)
 *   GET  ?action=list                      -> Daftar leads + KPI ringkasan + filter
 *   POST ?action=save                      -> Simpan / update lead (upsert by id / wa_key)
 *   POST ?action=delete                    -> Hapus lead (khusus Super Admin)
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

// CORS aman untuk Chrome Extension Side Panel
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if (str_starts_with($origin, 'chrome-extension://') || str_starts_with($origin, 'https://web.whatsapp.com')) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-WA-CRM-Key');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

const WA_CRM_CATEGORIES = ['Laptop', 'Aksesoris', 'PC Rakitan', 'Lainnya / Servis'];
const WA_CRM_STATUSES = ['Chat Masuk', 'Pending', 'Follow-Up', 'Deal', 'Loss'];
const WA_CRM_LOSS_REASONS = ['Stok Kosong', 'Harga/Budget', 'Cari Merek Lain', 'No Respon'];

function waCrmJson(array $payload, int $status = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    http_response_code($status);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        http_response_code(500);
        $json = json_encode(['success' => false, 'message' => 'Gagal mengonversi respons JSON.']);
    }
    echo $json;
    exit;
}

function waCrmGetApiKey(): string
{
    $envKey = getenv('WA_CRM_API_KEY');
    if (is_string($envKey) && strlen(trim($envKey)) >= 16) {
        return trim($envKey);
    }

    $keyFile = __DIR__ . '/../config/.wa_crm_api_key';
    if (is_readable($keyFile)) {
        $stored = trim((string)@file_get_contents($keyFile));
        if (strlen($stored) >= 16) {
            return $stored;
        }
    }

    $generated = 'KLA-WACRM-' . strtoupper(bin2hex(random_bytes(16)));
    @file_put_contents($keyFile, $generated);
    @chmod($keyFile, 0600);
    return $generated;
}

function waCrmAuthenticate(): array
{
    $providedKey = trim((string)($_SERVER['HTTP_X_WA_CRM_KEY'] ?? ($_GET['api_key'] ?? '')));
    if ($providedKey !== '') {
        $expectedKey = waCrmGetApiKey();
        if (hash_equals($expectedKey, $providedKey)) {
            return [
                'mode'  => 'extension',
                'role'  => 'cs',
                'actor' => 'Chrome Extension',
            ];
        }
        waCrmJson(['success' => false, 'message' => 'API Key Extension tidak valid. Periksa kunci di Dashboard Admin -> CRM WhatsApp.'], 401);
    }

    $user = requireAuthApi();
    $role = (string)($user['role'] ?? '');
    if (!in_array($role, ['super_admin', 'cs'], true)) {
        waCrmJson(['success' => false, 'message' => 'Akses ditolak. CRM WhatsApp hanya tersedia untuk Admin dan CS.'], 403);
    }

    return [
        'mode'  => $role === 'super_admin' ? 'admin' : 'cs',
        'role'  => $role,
        'actor' => (string)($user['nama_lengkap'] ?? $user['username'] ?? 'User'),
        'user'  => $user,
    ];
}

function waCrmReadBody(): array
{
    $raw = (string)file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function ensureWaCrmTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `wa_crm_leads` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `wa_key` VARCHAR(120) NOT NULL,
          `nama_pelanggan` VARCHAR(150) NOT NULL,
          `no_wa` VARCHAR(40) DEFAULT NULL,
          `kategori` ENUM('Laptop', 'Aksesoris', 'PC Rakitan', 'Lainnya / Servis') NOT NULL DEFAULT 'Lainnya / Servis',
          `status` ENUM('Chat Masuk', 'Pending', 'Follow-Up', 'Deal', 'Loss') NOT NULL DEFAULT 'Chat Masuk',
          `prioritas_followup` TINYINT(1) NOT NULL DEFAULT 0,
          `jadwal_followup` DATETIME DEFAULT NULL,
          `nama_cs` VARCHAR(120) DEFAULT NULL,
          `catatan` TEXT DEFAULT NULL,
          `item_terjual` VARCHAR(255) DEFAULT NULL,
          `nominal_deal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `alasan_batal` VARCHAR(120) DEFAULT NULL,
          `auto_kategori` VARCHAR(60) DEFAULT NULL,
          `last_messages_json` TEXT DEFAULT NULL,
          `created_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uniq_wa_key` (`wa_key`),
          KEY `idx_wacrm_status` (`status`),
          KEY `idx_wacrm_kategori` (`kategori`),
          KEY `idx_wacrm_cs` (`nama_cs`),
          KEY `idx_wacrm_prio` (`prioritas_followup`, `jadwal_followup`),
          KEY `idx_wacrm_updated` (`updated_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function waCrmNormalizePhone(string $raw): string
{
    $digits = preg_replace('/[^\d]/', '', $raw);
    if ($digits === null || $digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    }
    return substr($digits, 0, 20);
}

function waCrmBuildKey(string $noWa, string $nama): string
{
    $normPhone = waCrmNormalizePhone($noWa);
    if (strlen($normPhone) >= 8) {
        return 'wa:' . $normPhone;
    }
    $cleanName = mb_strtolower(trim(preg_replace('/\s+/', ' ', $nama) ?? ''));
    if ($cleanName === '') {
        $cleanName = 'anon-' . bin2hex(random_bytes(4));
    }
    return 'nm:' . mb_substr($cleanName, 0, 100);
}

function waCrmFormatRow(array $row): array
{
    $msgs = json_decode((string)($row['last_messages_json'] ?? '[]'), true);
    if (!is_array($msgs)) {
        $msgs = [];
    }
    $jadwalRaw = $row['jadwal_followup'] !== null ? (string)$row['jadwal_followup'] : '';
    $jadwalInput = $jadwalRaw !== '' ? str_replace(' ', 'T', substr($jadwalRaw, 0, 16)) : '';

    return [
        'id'                 => (int)$row['id'],
        'wa_key'             => (string)$row['wa_key'],
        'nama_pelanggan'     => (string)$row['nama_pelanggan'],
        'no_wa'              => (string)($row['no_wa'] ?? ''),
        'kategori'           => (string)$row['kategori'],
        'status'             => (string)$row['status'],
        'prioritas_followup' => (int)$row['prioritas_followup'] === 1,
        'jadwal_followup'    => $jadwalRaw !== '' ? $jadwalRaw : null,
        'jadwal_input'       => $jadwalInput,
        'nama_cs'            => (string)($row['nama_cs'] ?? ''),
        'catatan'            => (string)($row['catatan'] ?? ''),
        'item_terjual'       => (string)($row['item_terjual'] ?? ''),
        'nominal_deal'       => (float)$row['nominal_deal'],
        'alasan_batal'       => (string)($row['alasan_batal'] ?? ''),
        'auto_kategori'      => (string)($row['auto_kategori'] ?? ''),
        'last_messages'      => $msgs,
        'created_by'         => (string)($row['created_by'] ?? ''),
        'created_at'         => (string)($row['created_at'] ?? ''),
        'updated_at'         => (string)($row['updated_at'] ?? ''),
    ];
}

function waCrmCollectCsList(PDO $pdo): array
{
    $map = [];
    $queries = [
        "SELECT DISTINCT TRIM(nama_lengkap) FROM users WHERE role IN ('cs', 'super_admin') AND is_active = 1 AND nama_lengkap IS NOT NULL AND TRIM(nama_lengkap) <> ''",
        "SELECT DISTINCT TRIM(nama_cs) FROM wa_crm_leads WHERE nama_cs IS NOT NULL AND TRIM(nama_cs) <> ''",
    ];
    foreach ($queries as $sql) {
        try {
            foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $nm) {
                $clean = trim((string)$nm);
                if ($clean !== '') {
                    $key = mb_strtolower($clean);
                    if (!isset($map[$key])) {
                        $map[$key] = $clean;
                    }
                }
            }
        } catch (Throwable $ignored) {
        }
    }
    $list = array_values($map);
    sort($list, SORT_NATURAL | SORT_FLAG_CASE);
    return $list;
}

$auth = waCrmAuthenticate();
$action = trim((string)($_GET['action'] ?? 'list'));

try {
    $pdo = getDbConnection();
    ensureWaCrmTable($pdo);

    if ($action === 'ping') {
        waCrmJson([
            'success' => true,
            'message' => 'Terhubung ke KLA Computer Kediri Mini-CRM.',
            'cs_list' => waCrmCollectCsList($pdo),
        ]);
    }

    if ($action === 'meta') {
        $payload = [
            'success' => true,
            'cs_list' => waCrmCollectCsList($pdo),
        ];
        if (in_array($auth['mode'], ['admin', 'cs'], true)) {
            $payload['api_key'] = waCrmGetApiKey();
        }
        waCrmJson($payload);
    }

    if ($action === 'lookup') {
        $noWa = trim((string)($_GET['no_wa'] ?? ''));
        $nama = trim((string)($_GET['nama'] ?? ''));

        $found = null;
        $normPhone = waCrmNormalizePhone($noWa);
        if (strlen($normPhone) >= 8) {
            $stmt = $pdo->prepare("SELECT * FROM wa_crm_leads WHERE wa_key = :wk OR no_wa = :nw LIMIT 1");
            $stmt->execute([':wk' => 'wa:' . $normPhone, ':nw' => $normPhone]);
            $found = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$found && $nama !== '') {
            $nameKey = waCrmBuildKey('', $nama);
            $stmt = $pdo->prepare("SELECT * FROM wa_crm_leads WHERE wa_key = :wk OR LOWER(nama_pelanggan) = LOWER(:nm) ORDER BY updated_at DESC LIMIT 1");
            $stmt->execute([':wk' => $nameKey, ':nm' => $nama]);
            $found = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        waCrmJson([
            'success' => true,
            'found'   => $found !== null,
            'data'    => $found ? waCrmFormatRow($found) : null,
            'cs_list' => waCrmCollectCsList($pdo),
        ]);
    }

    if ($action === 'list') {
        $status = trim((string)($_GET['status'] ?? 'ALL'));
        $kategori = trim((string)($_GET['kategori'] ?? 'ALL'));
        $namaCs = trim((string)($_GET['nama_cs'] ?? 'ALL'));
        $prioritas = trim((string)($_GET['prioritas'] ?? 'ALL'));
        $dateFrom = trim((string)($_GET['date_from'] ?? ''));
        $dateTo = trim((string)($_GET['date_to'] ?? ''));
        $search = trim((string)($_GET['search'] ?? ''));

        $where = [];
        $params = [];
        if ($status !== '' && $status !== 'ALL' && in_array($status, WA_CRM_STATUSES, true)) {
            $where[] = 'status = :status';
            $params[':status'] = $status;
        }
        if ($kategori !== '' && $kategori !== 'ALL' && in_array($kategori, WA_CRM_CATEGORIES, true)) {
            $where[] = 'kategori = :kategori';
            $params[':kategori'] = $kategori;
        }
        if ($namaCs !== '' && $namaCs !== 'ALL') {
            $where[] = 'nama_cs = :nama_cs';
            $params[':nama_cs'] = $namaCs;
        }
        if ($prioritas === '1') {
            $where[] = 'prioritas_followup = 1';
        }
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'DATE(updated_at) >= :date_from';
            $params[':date_from'] = $dateFrom;
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'DATE(updated_at) <= :date_to';
            $params[':date_to'] = $dateTo;
        }
        if ($search !== '') {
            $where[] = '(nama_pelanggan LIKE :q1 OR no_wa LIKE :q2 OR catatan LIKE :q3 OR item_terjual LIKE :q4 OR nama_cs LIKE :q5)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        $whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $pdo->prepare("
            SELECT *
            FROM wa_crm_leads
            {$whereSql}
            ORDER BY prioritas_followup DESC, updated_at DESC, id DESC
            LIMIT 500
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        $nowTs = time();
        $summary = [
            'total'            => 0,
            'chat_masuk'       => 0,
            'pending'          => 0,
            'follow_up'        => 0,
            'deal'             => 0,
            'loss'             => 0,
            'prioritas_count'  => 0,
            'overdue_followup' => 0,
            'total_nominal'    => 0.0,
            'conversion_rate'  => 0.0,
        ];

        foreach ($rows as $r) {
            $fmt = waCrmFormatRow($r);
            $items[] = $fmt;
            $summary['total']++;
            if ($fmt['status'] === 'Chat Masuk') $summary['chat_masuk']++;
            elseif ($fmt['status'] === 'Pending') $summary['pending']++;
            elseif ($fmt['status'] === 'Follow-Up') $summary['follow_up']++;
            elseif ($fmt['status'] === 'Deal') {
                $summary['deal']++;
                $summary['total_nominal'] += $fmt['nominal_deal'];
            } elseif ($fmt['status'] === 'Loss') {
                $summary['loss']++;
            }

            if ($fmt['prioritas_followup'] && !in_array($fmt['status'], ['Deal', 'Loss'], true)) {
                $summary['prioritas_count']++;
            }
            if ($fmt['jadwal_followup'] && !in_array($fmt['status'], ['Deal', 'Loss'], true)) {
                $ts = strtotime($fmt['jadwal_followup']);
                if ($ts !== false && $ts <= $nowTs) {
                    $summary['overdue_followup']++;
                }
            }
        }

        if ($summary['total'] > 0) {
            $summary['conversion_rate'] = round(($summary['deal'] / $summary['total']) * 100, 1);
        }

        waCrmJson([
            'success' => true,
            'items'   => $items,
            'summary' => $summary,
            'cs_list' => waCrmCollectCsList($pdo),
        ]);
    }

    if ($action === 'save') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            waCrmJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }

        $body = waCrmReadBody();
        $id = isset($body['id']) ? (int)$body['id'] : 0;
        $nama = trim((string)($body['nama_pelanggan'] ?? ''));
        $noWaRaw = trim((string)($body['no_wa'] ?? ''));
        $noWa = waCrmNormalizePhone($noWaRaw);
        $kategori = trim((string)($body['kategori'] ?? 'Lainnya / Servis'));
        $status = trim((string)($body['status'] ?? 'Chat Masuk'));
        $prioritas = !empty($body['prioritas_followup']) ? 1 : 0;
        $jadwalRaw = trim((string)($body['jadwal_followup'] ?? ''));
        $namaCs = trim((string)($body['nama_cs'] ?? ''));
        $catatan = trim((string)($body['catatan'] ?? ''));
        $itemTerjual = trim((string)($body['item_terjual'] ?? ''));
        $nominalDeal = max(0.0, (float)($body['nominal_deal'] ?? 0));
        $alasanBatal = trim((string)($body['alasan_batal'] ?? ''));
        $autoKategori = trim((string)($body['auto_kategori'] ?? ''));
        $lastMessages = $body['last_messages'] ?? null;

        if ($nama === '') {
            waCrmJson(['success' => false, 'message' => 'Nama pelanggan wajib diisi.'], 422);
        }
        if (!in_array($kategori, WA_CRM_CATEGORIES, true)) {
            $kategori = 'Lainnya / Servis';
        }
        if ($status === 'Batal') {
            $status = 'Loss';
        }
        if (!in_array($status, WA_CRM_STATUSES, true)) {
            $status = 'Chat Masuk';
        }

        $jadwalSql = null;
        if ($jadwalRaw !== '') {
            $norm = str_replace('T', ' ', $jadwalRaw);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $norm)) {
                $jadwalSql = strlen($norm) === 16 ? ($norm . ':00') : $norm;
            }
        }

        if ($status !== 'Deal') {
            $itemTerjual = '';
            $nominalDeal = 0.0;
        }
        if ($status !== 'Loss') {
            $alasanBatal = '';
        }

        $waKey = waCrmBuildKey($noWa, $nama);

        // Jika id belum dikirim (mis. dari Extension), cek apakah wa_key sudah ada untuk update otomatis
        if ($id <= 0) {
            $chk = $pdo->prepare("SELECT id FROM wa_crm_leads WHERE wa_key = :wk LIMIT 1");
            $chk->execute([':wk' => $waKey]);
            $existingId = (int)$chk->fetchColumn();
            if ($existingId > 0) {
                $id = $existingId;
            }
        }

        $msgsJson = null;
        if (is_array($lastMessages)) {
            $trimmedMsgs = array_slice($lastMessages, -10);
            $msgsJson = (string)json_encode($trimmedMsgs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        if ($id > 0) {
            $sql = "
                UPDATE wa_crm_leads
                SET nama_pelanggan = :nama,
                    no_wa = :no_wa,
                    kategori = :kategori,
                    status = :status,
                    prioritas_followup = :prio,
                    jadwal_followup = :jadwal,
                    nama_cs = :cs,
                    catatan = :catatan,
                    item_terjual = :item,
                    nominal_deal = :nominal,
                    alasan_batal = :alasan,
                    auto_kategori = COALESCE(NULLIF(:auto_kat, ''), auto_kategori)"
                . ($msgsJson !== null ? ", last_messages_json = :msgs" : "") . "
                WHERE id = :id
            ";
            $params = [
                ':nama'     => mb_substr($nama, 0, 150),
                ':no_wa'    => $noWa !== '' ? $noWa : null,
                ':kategori' => $kategori,
                ':status'   => $status,
                ':prio'     => $prioritas,
                ':jadwal'   => $jadwalSql,
                ':cs'       => $namaCs !== '' ? mb_substr($namaCs, 0, 120) : null,
                ':catatan'  => $catatan,
                ':item'     => $itemTerjual !== '' ? mb_substr($itemTerjual, 0, 255) : null,
                ':nominal'  => $nominalDeal,
                ':alasan'   => $alasanBatal !== '' ? mb_substr($alasanBatal, 0, 120) : null,
                ':auto_kat' => $autoKategori !== '' ? mb_substr($autoKategori, 0, 60) : '',
                ':id'       => $id,
            ];
            if ($msgsJson !== null) {
                $params[':msgs'] = $msgsJson;
            }
            $pdo->prepare($sql)->execute($params);
            $savedId = $id;
            $message = 'Data CRM pelanggan berhasil diperbarui.';
        } else {
            $ins = $pdo->prepare("
                INSERT INTO wa_crm_leads
                    (wa_key, nama_pelanggan, no_wa, kategori, status, prioritas_followup,
                     jadwal_followup, nama_cs, catatan, item_terjual, nominal_deal,
                     alasan_batal, auto_kategori, last_messages_json, created_by)
                VALUES
                    (:wa_key, :nama, :no_wa, :kategori, :status, :prio,
                     :jadwal, :cs, :catatan, :item, :nominal,
                     :alasan, :auto_kat, :msgs, :created_by)
            ");
            $ins->execute([
                ':wa_key'     => $waKey,
                ':nama'       => mb_substr($nama, 0, 150),
                ':no_wa'      => $noWa !== '' ? $noWa : null,
                ':kategori'   => $kategori,
                ':status'     => $status,
                ':prio'       => $prioritas,
                ':jadwal'     => $jadwalSql,
                ':cs'         => $namaCs !== '' ? mb_substr($namaCs, 0, 120) : null,
                ':catatan'    => $catatan,
                ':item'       => $itemTerjual !== '' ? mb_substr($itemTerjual, 0, 255) : null,
                ':nominal'    => $nominalDeal,
                ':alasan'     => $alasanBatal !== '' ? mb_substr($alasanBatal, 0, 120) : null,
                ':auto_kat'   => $autoKategori !== '' ? mb_substr($autoKategori, 0, 60) : null,
                ':msgs'       => $msgsJson,
                ':created_by' => $auth['actor'],
            ]);
            $savedId = (int)$pdo->lastInsertId();
            $message = 'Data CRM pelanggan berhasil disimpan.';
        }

        $fetch = $pdo->prepare("SELECT * FROM wa_crm_leads WHERE id = :id LIMIT 1");
        $fetch->execute([':id' => $savedId]);
        $row = $fetch->fetch(PDO::FETCH_ASSOC);

        waCrmJson([
            'success' => true,
            'message' => $message,
            'data'    => $row ? waCrmFormatRow($row) : null,
        ]);
    }

    if ($action === 'delete') {
        if ($auth['mode'] !== 'admin') {
            waCrmJson(['success' => false, 'message' => 'Hanya Super Admin yang dapat menghapus data CRM.'], 403);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            waCrmJson(['success' => false, 'message' => 'Metode harus POST.'], 405);
        }
        $body = waCrmReadBody();
        $id = isset($body['id']) ? (int)$body['id'] : 0;
        if ($id <= 0) {
            waCrmJson(['success' => false, 'message' => 'ID tidak valid.'], 422);
        }
        $del = $pdo->prepare("DELETE FROM wa_crm_leads WHERE id = :id");
        $del->execute([':id' => $id]);
        waCrmJson(['success' => true, 'message' => 'Data CRM berhasil dihapus.']);
    }

    waCrmJson(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
} catch (Throwable $e) {
    waCrmJson([
        'success' => false,
        'message' => 'Kesalahan server CRM: ' . $e->getMessage(),
    ], 500);
}
