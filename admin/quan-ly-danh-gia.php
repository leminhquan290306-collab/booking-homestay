<?php
session_start();
require_once __DIR__ . '/../inc/config.php';

// Kiểm tra quyền Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: dang-nhap.php');
    exit;
}

// Lọc số sao
$rating = $_GET['rating'] ?? 'all';

if ($rating !== 'all' && !in_array($rating, ['1', '2', '3', '4', '5'], true)) {
    $rating = 'all';
}

// Tìm kiếm đánh giá
$keyword = trim($_GET['keyword'] ?? '');

$sql = "
    SELECT
        rv.id,
        rv.rating,
        rv.comment,
        u.full_name AS ten_khach,
        h.name AS ten_homestay
    FROM reviews rv
    JOIN users u ON rv.user_id = u.id
    JOIN homestays h ON rv.homestay_id = h.id
    WHERE 1=1
";

$params = [];

if ($rating !== 'all') {
    $sql .= " AND rv.rating = :rating";
    $params['rating'] = (int)$rating;
}

if ($keyword !== '') {
    $sql .= " AND (
        u.full_name LIKE :keyword
        OR h.name LIKE :keyword
        OR rv.comment LIKE :keyword
    )";

    $params['keyword'] = "%$keyword%";
}

$sql .= " ORDER BY rv.id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$danhGia = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý đánh giá - Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold">Quản lý đánh giá</h2>
            <p class="text-secondary mb-0">
                Theo dõi đánh giá của khách hàng trên toàn hệ thống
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
                    <label class="form-label">Tìm kiếm</label>

                    <input
                        type="text"
                        name="keyword"
                        class="form-control"
                        placeholder="Tên khách, Homestay hoặc nội dung..."
                        value="<?= htmlspecialchars($keyword) ?>">
                </div>

                <div class="col-md-4">
                    <label class="form-label">Lọc theo số sao</label>

                    <select name="rating" class="form-select">
                        <option value="all">Tất cả đánh giá</option>

                        <?php for ($i = 5; $i >= 1; $i--): ?>
                            <option value="<?= $i ?>"
                                <?= $rating === (string)$i ? 'selected' : '' ?>>
                                <?= $i ?> sao
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="col-md-3 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary">
                        Tìm kiếm
                    </button>

                    <a href="quan-ly-danh-gia.php"
                       class="btn btn-outline-secondary">
                        Làm mới
                    </a>
                </div>

            </form>

        </div>
    </div>

    <!-- Danh sách đánh giá -->
    <div class="card shadow-sm border-0">
        <div class="card-body">

            <div class="d-flex justify-content-between mb-3">
                <h5 class="fw-bold">Danh sách đánh giá</h5>

                <span class="badge bg-primary">
                    <?= count($danhGia) ?> đánh giá
                </span>
            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Khách hàng</th>
                            <th>Homestay</th>
                            <th>Số sao</th>
                            <th>Nội dung đánh giá</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($danhGia): ?>

                        <?php foreach ($danhGia as $dg): ?>

                            <tr>
                                <td><?= (int)$dg['id'] ?></td>

                                <td>
                                    <?= htmlspecialchars($dg['ten_khach']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($dg['ten_homestay']) ?>
                                </td>

                                <td class="text-nowrap">
                                    <span class="text-warning">
                                        <?= str_repeat('★', max(0, min(5, (int)$dg['rating']))) ?>
                                    </span>
                                    <span class="text-secondary">
                                        <?= (int)$dg['rating'] ?>/5
                                    </span>
                                </td>

                                <td>
                                    <?= nl2br(htmlspecialchars($dg['comment'] ?? 'Không có nội dung')) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="text-center text-secondary py-4">
                                Chưa có đánh giá nào.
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