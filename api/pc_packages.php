<?php
/**
 * REST API Paket PC Rakitan (Manual Builder oleh Super Admin) — KLA Computer Kediri
 *
 * Endpoint:
 *   GET  ?action=options -> Ambil daftar komponen per kategori dari `price_list` (Super Admin)
 *   GET  ?action=list    -> Ambil daftar paket PC siap jual (Admin, CS, Sales)
 *   POST ?action=save    -> Simpan / update paket PC rakitan (Super Admin)
 *   POST ?action=delete  -> Hapus paket PC rakitan (Super Admin)
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/erp_pricelist_sync.php';

function pcpJson(array $payload, int $status = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function pcpReadBody(): array
{
    $raw = (string)file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function pcpEnsureTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `pc_rakitan_packages` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `kode_cabang` VARCHAR(20) NOT NULL DEFAULT 'C14',
          `nama_paket` VARCHAR(180) NOT NULL,
          `components_json` LONGTEXT NOT NULL,
          `harga_total` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
          `harga_coret` DECIMAL(15,2) DEFAULT NULL,
          `created_by` VARCHAR(100) DEFAULT NULL,
          `updated_by` VARCHAR(100) DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_pcp_cabang` (`kode_cabang`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function pcpMatchCategoryList(string $kategori, array $targets): bool
{
    $k = strtoupper(trim($kategori));
    if ($k === '') {
        return false;
    }
    foreach ($targets as $t) {
        $tu = strtoupper($t);
        if ($k === $tu || str_contains($k, $tu)) {
            return true;
        }
    }
    return false;
}

function pcpParseMoney($raw): float
{
    if (is_int($raw) || is_float($raw)) {
        return max(0.0, round((float)$raw, 2));
    }
    $clean = preg_replace('/[^0-9]/', '', (string)$raw);
    return ($clean !== '' && $clean !== null) ? max(0.0, (float)$clean) : 0.0;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = trim((string)($_GET['action'] ?? 'list'));

if ($action === 'list' && $method === 'GET') {
    $currentUser = requireAuthApi();
} else {
    $currentUser = requireSuperAdminApi();
}

$isSuperAdmin = ($currentUser['role'] ?? '') === 'super_admin';
$canViewHd = in_array(($currentUser['role'] ?? ''), ['super_admin', 'cs'], true);

try {
    $pdo = getDbConnection();
    ensurePriceListTables($pdo);
    pcpEnsureTable($pdo);
    $cfg = getErpConfig();
    $cabang = $cfg['kode_cabang'] ?: 'C14';

    if ($method === 'GET' && $action === 'options') {
        $stmt = $pdo->prepare("
            SELECT id, kategori, brand, nama_barang, spesifikasi, stok, harga_hd, harga_h1, harga_h2
            FROM price_list
            WHERE kode_cabang = :cabang
            ORDER BY nama_barang ASC
        ");
        $stmt->execute([':cabang' => $cabang]);
        $allRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $slotsDef = [
            'processor'   => ['PROCESSOR'],
            'motherboard' => ['MOTHERBOARD'],
            'ram'         => ['RAM LONGDIMM'],
            'ssd'         => ['SSD INTERNAL'],
            'gpu'         => ['GRAPHIC CARD'],
            'fan'         => ['FAN PROCESSOR'],
            'psu'         => ['POWER SUPPLY'],
            'casing'      => ['CASING PC'],
            'monitor'     => ['MONITOR OFFICE', 'MONITOR GAMING'],
            'other'       => ['RECEIVER', 'MOUSE OFFICE', 'MOUSE GAMING', 'KEYBOARD GAMING', 'MOUSE & KEYBOARD OFFICE', 'KEYBOARD OFFICE'],
        ];

        $groups = [];
        foreach (array_keys($slotsDef) as $slotKey) {
            $groups[$slotKey] = [];
        }

        foreach ($allRows as $r) {
            $kat = (string)($r['kategori'] ?? '');
            $item = [
                'id'          => (int)$r['id'],
                'kategori'    => $kat,
                'brand'       => (string)($r['brand'] ?? ''),
                'nama_barang' => (string)($r['nama_barang'] ?? ''),
                'spesifikasi' => (string)($r['spesifikasi'] ?? ''),
                'stok'        => (int)($r['stok'] ?? 0),
                'harga_hd'    => (float)($r['harga_hd'] ?? 0),
                'harga_h1'    => (float)($r['harga_h1'] ?? 0),
                'harga_h2'    => (float)($r['harga_h2'] ?? 0),
            ];
            foreach ($slotsDef as $slotKey => $targets) {
                if (pcpMatchCategoryList($kat, $targets)) {
                    $groups[$slotKey][] = $item;
                }
            }
        }

        pcpJson([
            'success' => true,
            'cabang'  => $cabang,
            'groups'  => $groups,
        ]);
    }

    if ($method === 'GET' && $action === 'list') {
        $stmt = $pdo->prepare("
            SELECT id, kode_cabang, nama_paket, components_json, harga_total, harga_coret,
                   created_by, updated_by, created_at, updated_at
            FROM pc_rakitan_packages
            WHERE kode_cabang = :cabang
            ORDER BY harga_total ASC, id DESC
        ");
        $stmt->execute([':cabang' => $cabang]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Siapkan peta stok & harga live dari price_list agar info stok/harga tetap akurat
        $plMap = [];
        $plStmt = $pdo->prepare("SELECT id, stok, harga_hd, harga_h1, harga_h2 FROM price_list WHERE kode_cabang = :cabang");
        $plStmt->execute([':cabang' => $cabang]);
        foreach ($plStmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $plMap[(int)$p['id']] = [
                'stok'     => (int)$p['stok'],
                'harga_hd' => (float)$p['harga_hd'],
                'harga_h1' => (float)$p['harga_h1'],
                'harga_h2' => (float)$p['harga_h2'],
            ];
        }

        $packages = [];
        foreach ($rows as $r) {
            $comps = json_decode((string)$r['components_json'], true);
            if (!is_array($comps)) {
                $comps = [];
            }
            $cleanComps = [];
            foreach ($comps as $c) {
                if (!is_array($c)) continue;
                $pid = (int)($c['product_id'] ?? 0);
                $live = $plMap[$pid] ?? null;
                $tier = strtoupper(trim((string)($c['tier'] ?? 'H2')));
                if (!in_array($tier, ['HD', 'H1', 'H2'], true)) {
                    $tier = 'H2';
                }
                $qty = max(1, (int)($c['qty'] ?? 1));
                $cleanComps[] = [
                    'slot'        => (string)($c['slot'] ?? 'other'),
                    'label'       => (string)($c['label'] ?? 'Part'),
                    'product_id'  => $pid,
                    'nama_barang' => (string)($c['nama_barang'] ?? ''),
                    'kategori'    => (string)($c['kategori'] ?? ''),
                    'brand'       => (string)($c['brand'] ?? ''),
                    'qty'         => $qty,
                    'tier'        => $canViewHd ? $tier : ($tier === 'HD' ? 'KHUSUS' : $tier),
                    'raw_tier'    => $isSuperAdmin ? $tier : null,
                    'harga'       => (float)($c['harga'] ?? 0),
                    'stok_live'   => $live !== null ? $live['stok'] : null,
                ];
            }

            $packages[] = [
                'id'          => (int)$r['id'],
                'nama_paket'  => (string)$r['nama_paket'],
                'components'  => $cleanComps,
                'harga_total' => (float)$r['harga_total'],
                'harga_coret' => $r['harga_coret'] !== null ? (float)$r['harga_coret'] : null,
                'created_by'  => (string)($r['created_by'] ?? ''),
                'updated_by'  => (string)($r['updated_by'] ?? ''),
                'updated_at'  => (string)($r['updated_at'] ?? ''),
            ];
        }

        pcpJson([
            'success'        => true,
            'is_super_admin' => $isSuperAdmin,
            'can_view_hd'    => $canViewHd,
            'packages'       => $packages,
        ]);
    }

    if ($method === 'POST' && $action === 'save') {
        $input = pcpReadBody();
        $id = (int)($input['id'] ?? 0);
        $namaPaket = trim((string)($input['nama_paket'] ?? ''));
        $rawComps = $input['components'] ?? [];
        $hargaCoretRaw = pcpParseMoney($input['harga_coret'] ?? 0);
        $hargaCoret = $hargaCoretRaw > 0 ? $hargaCoretRaw : null;

        if ($namaPaket === '') {
            pcpJson(['success' => false, 'message' => 'Nama Paket wajib diisi.'], 422);
        }
        if (!is_array($rawComps) || count($rawComps) === 0) {
            pcpJson(['success' => false, 'message' => 'Pilih minimal 1 komponen PC.'], 422);
        }

        $cleanComps = [];
        $hargaTotal = 0.0;
        foreach ($rawComps as $c) {
            if (!is_array($c)) continue;
            $nm = trim((string)($c['nama_barang'] ?? ''));
            if ($nm === '') continue;
            $tier = strtoupper(trim((string)($c['tier'] ?? 'H2')));
            if (!in_array($tier, ['HD', 'H1', 'H2'], true)) {
                $tier = 'H2';
            }
            $slot = trim((string)($c['slot'] ?? 'other'));
            $qty = ($slot === 'ram') ? max(1, min(2, (int)($c['qty'] ?? 1))) : max(1, (int)($c['qty'] ?? 1));
            $harga = max(0.0, round((float)($c['harga'] ?? 0), 2));
            $hargaTotal += $harga;
            $cleanComps[] = [
                'slot'        => $slot,
                'label'       => trim((string)($c['label'] ?? 'Part')),
                'product_id'  => (int)($c['product_id'] ?? 0),
                'nama_barang' => $nm,
                'kategori'    => trim((string)($c['kategori'] ?? '')),
                'brand'       => trim((string)($c['brand'] ?? '')),
                'qty'         => $qty,
                'tier'        => $tier,
                'harga'       => $harga,
            ];
        }

        if (empty($cleanComps)) {
            pcpJson(['success' => false, 'message' => 'Pilih minimal 1 komponen PC yang valid.'], 422);
        }

        $jsonComps = json_encode($cleanComps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $actor = (string)($currentUser['username'] ?? 'admin');

        if ($id > 0) {
            $stmt = $pdo->prepare("
                UPDATE pc_rakitan_packages
                SET nama_paket = :nama,
                    components_json = :comps,
                    harga_total = :total,
                    harga_coret = :coret,
                    updated_by = :actor
                WHERE id = :id AND kode_cabang = :cabang
            ");
            $stmt->execute([
                ':nama'   => mb_substr($namaPaket, 0, 180),
                ':comps'  => $jsonComps,
                ':total'  => $hargaTotal,
                ':coret'  => $hargaCoret,
                ':actor'  => $actor,
                ':id'     => $id,
                ':cabang' => $cabang,
            ]);
            pcpJson(['success' => true, 'message' => "Paket '{$namaPaket}' berhasil diperbarui."]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO pc_rakitan_packages
                    (kode_cabang, nama_paket, components_json, harga_total, harga_coret, created_by, updated_by)
                VALUES
                    (:cabang, :nama, :comps, :total, :coret, :actor1, :actor2)
            ");
            $stmt->execute([
                ':cabang' => $cabang,
                ':nama'   => mb_substr($namaPaket, 0, 180),
                ':comps'  => $jsonComps,
                ':total'  => $hargaTotal,
                ':coret'  => $hargaCoret,
                ':actor1' => $actor,
                ':actor2' => $actor,
            ]);
            pcpJson(['success' => true, 'message' => "Paket '{$namaPaket}' berhasil disimpan ke List Paket PC Siap Jual."]);
        }
    }

    if ($method === 'POST' && $action === 'delete') {
        $input = pcpReadBody();
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            pcpJson(['success' => false, 'message' => 'ID paket tidak valid.'], 422);
        }
        $stmt = $pdo->prepare("DELETE FROM pc_rakitan_packages WHERE id = :id AND kode_cabang = :cabang");
        $stmt->execute([':id' => $id, ':cabang' => $cabang]);
        pcpJson(['success' => true, 'message' => 'Paket PC Rakitan berhasil dihapus.']);
    }

    pcpJson(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
} catch (Throwable $e) {
    pcpJson(['success' => false, 'message' => 'Gagal memproses Paket PC Rakitan: ' . $e->getMessage()], 500);
}
