<?php
session_start();
require_once __DIR__ . '/../inc/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: dang-nhap.php');
    exit;
}

$keyword = trim($_GET['keyword'] ?? '');

$sql = "
    SELECT
        r.*,
        h.name AS ten_homestay,
        h.address,
        h.status AS trang_thai_homestay,
        u.full_name AS ten_chu
    FROM rooms r
    JOIN homestays h ON r.homestay_id = h.id
    JOIN users u ON h.owner_id = u.id
    WHERE 1=1
";

$params = [];

if ($keyword !== '') {
    $sql .= "
        AND (
            r.name LIKE :keyword
            OR h.name LIKE :keyword
            OR u.full_name LIKE :keyword
        )
    ";

    $params['keyword'] = "%$keyword%";
}

$sql .= " ORDER BY r.id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$rooms = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý phòng - Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold">Quản lý phòng</h2>
            <p class="text-secondary mb-0">
                Danh sách tất cả phòng của các chủ Homestay
            </p>
        </div>

        <a href="index.php" class="btn btn-secondary">
            Quay lại Admin
        </a>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">

            <form method="GET" class="row g-3">

                <div class="col-md-9">
                    <input
                        type="text"
                        name="keyword"
                        class="form-control"
                        placeholder="Tìm tên phòng, Homestay hoặc chủ nhà..."
                        value="<?= htmlspecialchars($keyword) ?>">
                </div>

                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        Tìm kiếm
                    </button>

                    <a href="quan-ly-phong.php"
                       class="btn btn-outline-secondary">
                        Làm mới
                    </a>
                </div>

            </form>

        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body">

            <div class="d-flex justify-content-between mb-3">
                <h5 class="fw-bold">Danh sách phòng</h5>

                <span class="badge bg-primary">
                    <?= count($rooms) ?> phòng
                </span>
            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Tên phòng</th>
                            <th>Homestay</th>
                            <th>Chủ nhà</th>
                            <th>Địa chỉ</th>
                            <th>Giá/đêm</th>
                            <th>Sức chứa</th>
                            <th>Số lượng</th>
                            <th>Trạng thái phòng</th>
                            <th>Trạng thái Homestay</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($rooms): ?>

                        <?php foreach ($rooms as $room): ?>

                            <tr>
                                <td><?= (int)$room['id'] ?></td>

                                <td>
                                    <?= htmlspecialchars($room['name']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($room['ten_homestay']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($room['ten_chu']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($room['address']) ?>
                                </td>

                                <td>
                                    <?= number_format($room['price'], 0, ',', '.') ?> đ
                                </td>

                                <td>
                                    <?= (int)$room['capacity'] ?> người
                                </td>

                                <td>
                                    <?= (int)$room['quantity'] ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($room['status']) ?>
                                </td>

                                <td>
                                    <?php if ($room['trang_thai_homestay'] === 'approved'): ?>
                                        <span class="badge bg-success">Đã duyệt</span>
                                    <?php elseif ($room['trang_thai_homestay'] === 'rejected'): ?>
                                        <span class="badge bg-danger">Từ chối</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Chờ duyệt</span>
                                    <?php endif; ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="10" class="text-center py-4">
                                Chưa có phòng nào trên hệ thống.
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