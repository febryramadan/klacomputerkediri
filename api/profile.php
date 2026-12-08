<?php
/**
 * REST API Profil Pengguna (Edit Nama & Password sendiri)
 * Endpoint:
 *   GET  ?action=me     -> Ambil data profil user yang sedang login
 *   POST ?action=update -> Ubah Nama Lengkap dan/atau Password sendiri
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');

$currentUser = requireAuthApi();
$action = $_GET['action'] ?? $_POST['action'] ?? 'me';

function profileJsonResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readProfileJsonBody(): array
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
        case 'me': {
            $stmt = $pdo->prepare('
                SELECT id, username, nama_lengkap, role, nama_sales, last_login_at
                FROM users
                WHERE id = :id
                LIMIT 1
            ');
            $stmt->execute([':id' => $currentUser['id']]);
            $row = $stmt->fetch();
            if (!$row) {
                profileJsonResponse(['success' => false, 'message' => 'Akun tidak ditemukan.'], 404);
            }

            profileJsonResponse([
                'success' => true,
                'data'    => [
                    'id'            => (int)$row['id'],
                    'username'      => $row['username'],
                    'nama_lengkap'  => $row['nama_lengkap'],
                    'role'          => $row['role'],
                    'nama_sales'    => $row['nama_sales'],
                    'last_login_at' => $row['last_login_at'],
                ],
            ]);
            break;
        }

        case 'update': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                profileJsonResponse(['success' => false, 'message' => 'Metode harus POST.'], 405);
            }

            $input = readProfileJsonBody();
            $namaLengkap = trim((string)($input['nama_lengkap'] ?? ''));
            $currentPassword = (string)($input['current_password'] ?? '');
            $newPassword = (string)($input['new_password'] ?? '');
            $confirmPassword = (string)($input['confirm_password'] ?? '');

            if ($namaLengkap === '') {
                profileJsonResponse(['success' => false, 'message' => 'Nama lengkap tidak boleh kosong.'], 422);
            }
            if (mb_strlen($namaLengkap) > 150) {
                profileJsonResponse(['success' => false, 'message' => 'Nama lengkap maksimal 150 karakter.'], 422);
            }

            $stmt = $pdo->prepare('SELECT id, username, password_hash, nama_lengkap, role, nama_sales FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $currentUser['id']]);
            $userRow = $stmt->fetch();
            if (!$userRow) {
                profileJsonResponse(['success' => false, 'message' => 'Akun tidak ditemukan.'], 404);
            }

            $changePassword = ($newPassword !== '' || $confirmPassword !== '');
            if ($changePassword) {
                if ($currentPassword === '') {
                    profileJsonResponse(['success' => false, 'message' => 'Masukkan password lama untuk mengubah password.'], 422);
                }
                if (!password_verify($currentPassword, (string)$userRow['password_hash'])) {
                    profileJsonResponse(['success' => false, 'message' => 'Password lama tidak sesuai.'], 422);
                }
                if (strlen($newPassword) < 6) {
                    profileJsonResponse(['success' => false, 'message' => 'Password baru minimal 6 karakter.'], 422);
                }
                if ($newPassword !== $confirmPassword) {
                    profileJsonResponse(['success' => false, 'message' => 'Konfirmasi password baru tidak cocok.'], 422);
                }

                $upd = $pdo->prepare('
                    UPDATE users
                    SET nama_lengkap = :nama_lengkap,
                        password_hash = :password_hash
                    WHERE id = :id
                ');
                $upd->execute([
                    ':id'            => $currentUser['id'],
                    ':nama_lengkap'  => $namaLengkap,
                    ':password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                ]);
            } else {
                $upd = $pdo->prepare('
                    UPDATE users
                    SET nama_lengkap = :nama_lengkap
                    WHERE id = :id
                ');
                $upd->execute([
                    ':id'           => $currentUser['id'],
                    ':nama_lengkap' => $namaLengkap,
                ]);
            }

            // Perbarui nama di sesi aktif
            startSecureSession();
            $_SESSION['auth_user']['nama_lengkap'] = $namaLengkap;

            profileJsonResponse([
                'success' => true,
                'message' => $changePassword
                    ? 'Nama dan password profil berhasil diperbarui.'
                    : 'Nama profil berhasil diperbarui.',
                'data'    => [
                    'nama_lengkap' => $namaLengkap,
                ],
            ]);
            break;
        }

        default:
            profileJsonResponse(['success' => false, 'message' => 'Action tidak dikenali.'], 400);
    }
} catch (PDOException $e) {
    profileJsonResponse([
        'success'    => false,
        'error_type' => 'database',
        'message'    => 'Kesalahan database: ' . $e->getMessage(),
    ], 500);
} catch (Throwable $e) {
    profileJsonResponse([
        'success' => false,
        'message' => $e->getMessage(),
    ], 500);
}
