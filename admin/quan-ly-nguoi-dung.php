<?php
session_start();
require_once __DIR__ . '/../inc/config.php';

// Kiểm tra quyền Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: dang-nhap.php');
    exit;
}

// Lọc theo vai trò
$role = $_GET['role'] ?? 'all';
$tuKhoa = trim($_GET['keyword'] ?? '');

$cacVaiTro = ['all', 'customer', 'owner', 'admin'];

if (!in_array($role, $cacVaiTro, true)) {
    $role = 'all';
}

// Truy vấn tài khoản
$sql = "SELECT id, full_name, email, phone, role, created_at
        FROM users
        WHERE 1=1";

$params = [];

if ($role !== 'all') {
    $sql .= " AND role = :role";
    $params['role'] = $role;
}

if ($tuKhoa !== '') {
    $sql .= " AND (full_name LIKE :keyword OR email LIKE :keyword)";
    $params['keyword'] = "%$tuKhoa%";
}

$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$nguoiDung = $stmt->fetchAll();

function tenVaiTro($role) {
    switch ($role) {
        case 'admin':
            return 'Quản trị viên';
        case 'owner':
            return 'Chủ Homestay';
        default:
            return 'Khách hàng';
    }
}

function mauVaiTro($role) {
    switch ($role) {
        case 'admin':
            return 'dark';
        case 'owner':
            return 'success';
        default:
            return 'primary';
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý tài khoản - Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold">Quản lý tài khoản</h2>
            <p class="text-secondary mb-0">
                Danh sách tất cả tài khoản trên hệ thống
            </p>
        </div>

        <a href="index.php" class="btn btn-secondary">
            Quay lại Admin
        </a>
    </div>

    <!-- Bộ lọc -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">

            <form method="GET" class="row g-3">

                <div class="col-md-5">
                    <label class="form-label">Tìm kiếm tài khoản</label>
                    <input
                        type="text"
                        name="keyword"
                        class="form-control"
                        placeholder="Nhập tên hoặc email..."
                        value="<?= htmlspecialchars($tuKhoa) ?>">
                </div>

                <div class="col-md-4">
                    <label class="form-label">Loại tài khoản</label>
                    <select name="role" class="form-select">
                        <option value="all" <?= $role === 'all' ? 'selected' : '' ?>>
                            Tất cả tài khoản
                        </option>

                        <option value="customer" <?= $role === 'customer' ? 'selected' : '' ?>>
                            Khách hàng
                        </option>

                        <option value="owner" <?= $role === 'owner' ? 'selected' : '' ?>>
                            Chủ Homestay
                        </option>

                        <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>
                            Admin
                        </option>
                    </select>
                </div>

                <div class="col-md-3 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary">
                        Tìm kiếm
                    </button>

                    <a href="quan-ly-nguoi-dung.php" class="btn btn-outline-secondary">
                        Làm mới
                    </a>
                </div>

            </form>

        </div>
    </div>

    <!-- Danh sách tài khoản -->
    <div class="card shadow-sm border-0">

        <div class="card-body">

            <div class="d-flex justify-content-between mb-3">
                <h5 class="fw-bold">Danh sách người dùng</h5>

                <span class="badge bg-primary">
                    <?= count($nguoiDung) ?> tài khoản
                </span>
            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Họ và tên</th>
                            <th>Email</th>
                            <th>Số điện thoại</th>
                            <th>Vai trò</th>
                            <th>Ngày đăng ký</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($nguoiDung): ?>

                            <?php foreach ($nguoiDung as $nd): ?>

                                <tr>
                                    <td><?= (int)$nd['id'] ?></td>

                                    <td>
                                        <?= htmlspecialchars($nd['full_name']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($nd['email']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($nd['phone'] ?? 'Chưa cập nhật') ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-<?= mauVaiTro($nd['role']) ?>">
                                            <?= tenVaiTro($nd['role']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= !empty($nd['created_at'])
                                            ? date('d/m/Y H:i', strtotime($nd['created_at']))
                                            : 'Chưa có dữ liệu' ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">
                                    Không tìm thấy tài khoản nào.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>
    </div>

</div>

</body>
</html>