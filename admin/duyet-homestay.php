<?php
session_start();
require_once __DIR__ . '/../inc/config.php';

// Kiểm tra quyền Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: dang-nhap.php');
    exit;
}

$thongBao = '';

// Xử lý duyệt hoặc từ chối
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $homestayId = (int)($_POST['homestay_id'] ?? 0);
    $hanhDong = $_POST['hanh_dong'] ?? '';

    if ($homestayId > 0 && in_array($hanhDong, ['approved', 'rejected'], true)) {
        $stmt = $conn->prepare("
            UPDATE homestays
            SET status = :status
            WHERE id = :id AND status = 'pending'
        ");

        $stmt->execute([
            'status' => $hanhDong,
            'id' => $homestayId
        ]);

        if ($stmt->rowCount() > 0) {
            $thongBao = $hanhDong === 'approved'
                ? 'Đã duyệt Homestay thành công!'
                : 'Đã từ chối Homestay!';
        } else {
            $thongBao = 'Homestay không tồn tại hoặc đã được xử lý trước đó.';
        }
    }
}

// Lấy danh sách Homestay
$stmt = $conn->query("
    SELECT h.*, u.full_name AS ten_chu, u.email, u.phone
    FROM homestays h
    JOIN users u ON h.owner_id = u.id
    ORDER BY
        CASE WHEN h.status = 'pending' THEN 0 ELSE 1 END,
        h.id DESC
");

$homestays = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Duyệt Homestay - Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold">Duyệt Homestay</h2>
            <p class="text-secondary mb-0">
                Quản lý các Homestay do chủ nhà đăng ký
            </p>
        </div>

        <a href="index.php" class="btn btn-secondary">
            Quay lại Admin
        </a>
    </div>

    <?php if ($thongBao): ?>
        <div class="alert alert-info">
            <?= htmlspecialchars($thongBao) ?>
        </div>
    <?php endif; ?>

    <?php if (!$homestays): ?>

        <div class="alert alert-warning">
            Chưa có Homestay nào được đăng ký.
        </div>

    <?php else: ?>

        <div class="row g-4">

            <?php foreach ($homestays as $h): ?>

                <div class="col-md-6 col-lg-4">

                    <div class="card shadow-sm h-100">

                        <?php if (!empty($h['image_url'])): ?>
                            <img
                                src="../<?= htmlspecialchars($h['image_url']) ?>"
                                class="card-img-top"
                                style="height: 220px; object-fit: cover;"
                                alt="Ảnh Homestay">
                        <?php else: ?>
                            <div class="bg-secondary-subtle d-flex justify-content-center align-items-center"
                                 style="height: 180px;">
                                Chưa có ảnh
                            </div>
                        <?php endif; ?>

                        <div class="card-body">

                            <h5 class="fw-bold">
                                <?= htmlspecialchars($h['name']) ?>
                            </h5>

                            <p class="text-secondary">
                                <?= nl2br(htmlspecialchars($h['description'])) ?>
                            </p>

                            <p>
                                <strong>Địa chỉ:</strong>
                                <?= htmlspecialchars($h['address']) ?>
                            </p>

                            <p>
                                <strong>Tỉnh/Thành:</strong>
                                <?= htmlspecialchars($h['province']) ?>
                            </p>

                            <p>
                                <strong>Chủ Homestay:</strong>
                                <?= htmlspecialchars($h['ten_chu']) ?>
                            </p>

                            <p>
                                <strong>Email:</strong>
                                <?= htmlspecialchars($h['email']) ?>
                            </p>

                            <p>
                                <strong>Số điện thoại:</strong>
                                <?= htmlspecialchars($h['phone'] ?? 'Chưa cập nhật') ?>
                            </p>

                            <p>
                                <strong>Trạng thái:</strong>

                                <?php if ($h['status'] === 'approved'): ?>
                                    <span class="badge bg-success">Đã duyệt</span>
                                <?php elseif ($h['status'] === 'rejected'): ?>
                                    <span class="badge bg-danger">Đã từ chối</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Chờ duyệt</span>
                                <?php endif; ?>
                            </p>

                            <?php if ($h['status'] === 'pending'): ?>

                                <form method="POST" class="d-flex gap-2">

                                    <input type="hidden" name="homestay_id"
                                           value="<?= (int)$h['id'] ?>">

                                    <button type="submit"
                                            name="hanh_dong"
                                            value="approved"
                                            class="btn btn-success flex-fill">
                                        Duyệt
                                    </button>

                                    <button type="submit"
                                            name="hanh_dong"
                                            value="rejected"
                                            class="btn btn-danger flex-fill"
                                            onclick="return confirm('Ông có chắc muốn từ chối Homestay này?')">
                                        Từ chối
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>
                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>