<?php
/**
 * REST API Kelola User Sales (Khusus Super Admin)
 * Endpoint:
 *   GET  ?action=list   -> Daftar seluruh user + opsi nama sales
 *   POST ?action=create -> Tambah user sales baru
 *   POST ?action=update -> Edit data / reset password user sales
 *   POST ?action=delete -> Hapus user sales
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');

$currentUser = requireSuperAdminApi();
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

function userJsonResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readUserJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return $_POST;
}

try {
    $pdo = getDbConnection();

    switch ($action) {
        case 'list': {
            $rows = $pdo->query("
                SELECT id, username, nama_lengkap, role, nama_sales, is_active, last_login_at, created_at
                FROM users
                ORDER BY FIELD(role, 'super_admin', 'sales', 'cs'), nama_lengkap ASC
            ")->fetchAll();

            $salesList = $pdo->query("SELECT DISTINCT nama_sales FROM penjualan ORDER BY nama_sales ASC")->fetchAll(PDO::FETCH_COLUMN);

            userJsonResponse([
                'success' => true,
                'data'    => array_map(fn($r) => [
                    'id'            => (int)$r['id'],
                    'username'      => $r['username'],
                    'nama_lengkap'  => $r['nama_lengkap'],
                    'role'          => $r['role'],
                    'nama_sales'    => $r['nama_sales'],
                    'is_active'     => (int)$r['is_active'] === 1,
                    'last_login_at' => $r['last_login_at'],
                    'created_at'    => $r['created_at'],
                ], $rows),
                'sales'   => $salesList,
            ]);
            break;
        }

        case 'create': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                userJsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = readUserJsonBody();
            $username = strtolower(trim((string)($input['username'] ?? '')));
            $password = (string)($input['password'] ?? '');
            $namaLengkap = trim((string)($input['nama_lengkap'] ?? ''));
            $role = strtolower(trim((string)($input['role'] ?? 'sales')));
            if (!in_array($role, ['sales', 'cs'], true)) {
                userJsonResponse(['success' => false, 'message' => 'Role tidak valid. Pilih User Sales atau User CS.'], 422);
            }
            $namaSales = $role === 'cs' ? null : (trim((string)($input['nama_sales'] ?? '')) ?: null);
            $isActive = isset($input['is_active']) ? ((int)(bool)$input['is_active']) : 1;

            if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
                userJsonResponse(['success' => false, 'message' => 'Username harus 3–60 karakter (huruf kecil, angka, titik, garis bawah, atau tanda hubung tanpa spasi).'], 422);
            }
            if ($namaLengkap === '') {
                userJsonResponse(['success' => false, 'message' => 'Nama lengkap wajib diisi.'], 422);
            }
            if (strlen($password) < 6) {
                userJsonResponse(['success' => false, 'message' => 'Password minimal 6 karakter.'], 422);
            }

            $dup = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
            $dup->execute([':username' => $username]);
            if ($dup->fetchColumn() !== false) {
                userJsonResponse(['success' => false, 'message' => "Username '{$username}' sudah digunakan."], 409);
            }

            $stmt = $pdo->prepare("
                INSERT INTO users (username, password_hash, nama_lengkap, role, nama_sales, is_active)
                VALUES (:username, :password_hash, :nama_lengkap, :role, :nama_sales, :is_active)
            ");
            $stmt->execute([
                ':username'      => $username,
                ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ':nama_lengkap'  => $namaLengkap,
                ':role'          => $role,
                ':nama_sales'    => $namaSales,
                ':is_active'     => $isActive,
            ]);

            $roleLabel = $role === 'cs' ? 'User CS' : 'User Sales';
            userJsonResponse([
                'success' => true,
                'message' => "{$roleLabel} '{$username}' berhasil ditambahkan.",
                'id'      => (int)$pdo->lastInsertId(),
            ], 201);
            break;
        }

        case 'update': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                userJsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = readUserJsonBody();
            $id = (int)($input['id'] ?? 0);
            $username = strtolower(trim((string)($input['username'] ?? '')));
            $password = (string)($input['password'] ?? '');
            $namaLengkap = trim((string)($input['nama_lengkap'] ?? ''));
            $isActive = isset($input['is_active']) ? ((int)(bool)$input['is_active']) : 1;

            if ($id <= 0) {
                userJsonResponse(['success' => false, 'message' => 'ID user tidak valid.'], 422);
            }

            $targetStmt = $pdo->prepare('SELECT id, username, role FROM users WHERE id = :id LIMIT 1');
            $targetStmt->execute([':id' => $id]);
            $target = $targetStmt->fetch();
            if (!$target) {
                userJsonResponse(['success' => false, 'message' => 'User tidak ditemukan.'], 404);
            }
            if ($target['role'] === 'super_admin') {
                userJsonResponse(['success' => false, 'message' => 'Akun Super Admin tidak dapat diubah melalui menu Kelola Akun.'], 403);
            }

            $role = strtolower(trim((string)($input['role'] ?? $target['role'])));
            if (!in_array($role, ['sales', 'cs'], true)) {
                userJsonResponse(['success' => false, 'message' => 'Role tidak valid. Pilih User Sales atau User CS.'], 422);
            }
            $namaSales = $role === 'cs' ? null : (trim((string)($input['nama_sales'] ?? '')) ?: null);

            if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
                userJsonResponse(['success' => false, 'message' => 'Username harus 3–60 karakter tanpa spasi.'], 422);
            }
            if ($namaLengkap === '') {
                userJsonResponse(['success' => false, 'message' => 'Nama lengkap wajib diisi.'], 422);
            }
            if ($password !== '' && strlen($password) < 6) {
                userJsonResponse(['success' => false, 'message' => 'Password baru minimal 6 karakter (atau kosongkan jika tidak diubah).'], 422);
            }

            $dup = $pdo->prepare('SELECT id FROM users WHERE username = :username AND id <> :id LIMIT 1');
            $dup->execute([':username' => $username, ':id' => $id]);
            if ($dup->fetchColumn() !== false) {
                userJsonResponse(['success' => false, 'message' => "Username '{$username}' sudah digunakan oleh user lain."], 409);
            }

            if ($password !== '') {
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET username = :username,
                        password_hash = :password_hash,
                        nama_lengkap = :nama_lengkap,
                        role = :role,
                        nama_sales = :nama_sales,
                        is_active = :is_active
                    WHERE id = :id AND role IN ('sales', 'cs')
                ");
                $stmt->execute([
                    ':id'            => $id,
                    ':username'      => $username,
                    ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':nama_lengkap'  => $namaLengkap,
                    ':role'          => $role,
                    ':nama_sales'    => $namaSales,
                    ':is_active'     => $isActive,
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET username = :username,
                        nama_lengkap = :nama_lengkap,
                        role = :role,
                        nama_sales = :nama_sales,
                        is_active = :is_active
                    WHERE id = :id AND role IN ('sales', 'cs')
                ");
                $stmt->execute([
                    ':id'           => $id,
                    ':username'     => $username,
                    ':nama_lengkap' => $namaLengkap,
                    ':role'         => $role,
                    ':nama_sales'   => $namaSales,
                    ':is_active'    => $isActive,
                ]);
            }

            $roleLabel = $role === 'cs' ? 'User CS' : 'User Sales';
            userJsonResponse([
                'success' => true,
                'message' => "Data {$roleLabel} '{$username}' berhasil diperbarui.",
            ]);
            break;
        }

        case 'delete': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                userJsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }
            $input = readUserJsonBody();
            $id = (int)($input['id'] ?? 0);
            if ($id <= 0) {
                userJsonResponse(['success' => false, 'message' => 'ID user tidak valid.'], 422);
            }
            if ($id === (int)$currentUser['id']) {
                userJsonResponse(['success' => false, 'message' => 'Tidak dapat menghapus akun yang sedang digunakan.'], 403);
            }

            $targetStmt = $pdo->prepare('SELECT id, username, role FROM users WHERE id = :id LIMIT 1');
            $targetStmt->execute([':id' => $id]);
            $target = $targetStmt->fetch();
            if (!$target) {
                userJsonResponse(['success' => false, 'message' => 'User tidak ditemukan.'], 404);
            }
            if ($target['role'] === 'super_admin') {
                userJsonResponse(['success' => false, 'message' => 'Akun Super Admin tidak dapat dihapus.'], 403);
            }

            $del = $pdo->prepare("DELETE FROM users WHERE id = :id AND role IN ('sales', 'cs')");
            $del->execute([':id' => $id]);

            $roleLabel = $target['role'] === 'cs' ? 'User CS' : 'User Sales';
            userJsonResponse([
                'success' => true,
                'message' => "{$roleLabel} '{$target['username']}' berhasil dihapus.",
            ]);
            break;
        }

        default:
            userJsonResponse(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
    }
} catch (PDOException $e) {
    userJsonResponse([
        'success'    => false,
        'error_type' => 'database',
        'message'    => 'Kesalahan database: ' . $e->getMessage(),
    ], 500);
} catch (Throwable $e) {
    userJsonResponse([
        'success' => false,
        'message' => $e->getMessage(),
    ], 500);
}
