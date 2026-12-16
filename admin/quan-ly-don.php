<?php
session_start();
require_once __DIR__ . '/../inc/config.php';

// Kiểm tra quyền Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: dang-nhap.php');
    exit;
}

$thongBao = '';

// Xử lý cập nhật trạng thái đơn
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $status = $_POST['status'] ?? '';

    $trangThaiHopLe = [
        'pending',
        'confirmed',
        'cancelled',
        'completed',
        'rejected'
    ];

    if ($bookingId > 0 && in_array($status, $trangThaiHopLe, true)) {
        $stmt = $conn->prepare("
            UPDATE bookings
            SET status = :status
            WHERE id = :id
        ");

        $stmt->execute([
            'status' => $status,
            'id' => $bookingId
        ]);

        $thongBao = 'Đã cập nhật trạng thái đơn đặt phòng!';
    }
}

// Lọc trạng thái
$filter = $_GET['status'] ?? 'all';

$trangThaiHopLe = [
    'all',
    'pending',
    'confirmed',
    'cancelled',
    'completed',
    'rejected'
];

if (!in_array($filter, $trangThaiHopLe, true)) {
    $filter = 'all';
}

// Lấy danh sách đơn
$sql = "
    SELECT
        b.*,
        u.full_name AS ten_khach,
        u.email AS email_khach,
        r.name AS ten_phong,
        h.name AS ten_homestay,
        owner.full_name AS ten_chu
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN rooms r ON b.room_id = r.id
    JOIN homestays h ON r.homestay_id = h.id
    JOIN users owner ON h.owner_id = owner.id
    WHERE 1=1
";

$params = [];

if ($filter !== 'all') {
    $sql .= " AND b.status = :status";
    $params['status'] = $filter;
}

$sql .= " ORDER BY b.id DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$donDat = $stmt->fetchAll();

// Hiển thị tên trạng thái
function tenTrangThai($status) {
    $labels = [
        'pending' => 'Chờ xử lý',
        'confirmed' => 'Đã xác nhận',
        'cancelled' => 'Đã hủy',
        'completed' => 'Hoàn thành',
        'rejected' => 'Bị từ chối'
    ];

    return $labels[$status] ?? $status;
}

function mauTrangThai($status) {
    $colors = [
        'pending' => 'warning text-dark',
        'confirmed' => 'success',
        'cancelled' => 'secondary',
        'completed' => 'primary',
        'rejected' => 'danger'
    ];

    return $colors[$status] ?? 'secondary';
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản lý đơn đặt phòng - Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container-fluid py-4 px-4">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold">Quản lý đơn đặt phòng</h2>
            <p class="text-secondary mb-0">
                Theo dõi tất cả đơn đặt phòng trên hệ thống
            </p>
        </div>

        <a href="index.php" class="btn btn-secondary">
            Quay lại Admin
        </a>
    </div>

    <?php if ($thongBao): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($thongBao) ?>
        </div>
    <?php endif; ?>

    <!-- Bộ lọc -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">

            <form method="GET" class="row g-3 align-items-end">

                <div class="col-md-5">
                    <label class="form-label">Lọc theo trạng thái</label>

                    <select name="status" class="form-select">
                        <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>
                            Tất cả đơn
                        </option>

                        <option value="pending" <?= $filter === 'pending' ? 'selected' : '' ?>>
                            Chờ xử lý
                        </option>

                        <option value="confirmed" <?= $filter === 'confirmed' ? 'selected' : '' ?>>
                            Đã xác nhận
                        </option>

                        <option value="completed" <?= $filter === 'completed' ? 'selected' : '' ?>>
                            Hoàn thành
                        </option>

                        <option value="cancelled" <?= $filter === 'cancelled' ? 'selected' : '' ?>>
                            Đã hủy
                        </option>

                        <option value="rejected" <?= $filter === 'rejected' ? 'selected' : '' ?>>
                            Bị từ chối
                        </option>
                    </select>
                </div>

                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary">
                        Lọc đơn
                    </button>

                    <a href="quan-ly-don.php" class="btn btn-outline-secondary">
                        Làm mới
                    </a>
                </div>

            </form>

        </div>
    </div>

    <!-- Danh sách đơn -->
    <div class="card shadow-sm border-0">

        <div class="card-body">

            <div class="d-flex justify-content-between mb-3">
                <h5 class="fw-bold">Danh sách đơn đặt phòng</h5>

                <span class="badge bg-primary">
                    <?= count($donDat) ?> đơn
                </span>
            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">
                        <tr>
                            <th>Mã đơn</th>
                            <th>Khách hàng</th>
                            <th>Homestay</th>
                            <th>Phòng</th>
                            <th>Chủ nhà</th>
                            <th>Ngày nhận</th>
                            <th>Ngày trả</th>
                            <th>Số khách</th>
                            <th>Tổng tiền</th>
                            <th>Trạng thái</th>
                            <th>Cập nhật</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($donDat): ?>

                        <?php foreach ($donDat as $don): ?>

                            <tr>
                                <td>#<?= (int)$don['id'] ?></td>

                                <td>
                                    <strong><?= htmlspecialchars($don['ten_khach']) ?></strong>
                                    <br>
                                    <small class="text-secondary">
                                        <?= htmlspecialchars($don['email_khach']) ?>
                                    </small>
                                </td>

                                <td><?= htmlspecialchars($don['ten_homestay']) ?></td>

                                <td><?= htmlspecialchars($don['ten_phong']) ?></td>

                                <td><?= htmlspecialchars($don['ten_chu']) ?></td>

                                <td><?= date('d/m/Y', strtotime($don['check_in'])) ?></td>

                                <td><?= date('d/m/Y', strtotime($don['check_out'])) ?></td>

                                <td><?= (int)$don['guests'] ?></td>

                                <td class="text-nowrap">
                                    <?= number_format($don['total_price'], 0, ',', '.') ?> đ
                                </td>

                                <td>
                                    <span class="badge bg-<?= mauTrangThai($don['status']) ?>">
                                        <?= tenTrangThai($don['status']) ?>
                                    </span>
                                </td>

                                <td style="min-width: 160px;">

                                    <form method="POST">

                                        <input type="hidden"
                                               name="booking_id"
                                               value="<?= (int)$don['id'] ?>">

                                        <select name="status"
                                                class="form-select form-select-sm mb-2">

                                            <option value="pending"
                                                <?= $don['status'] === 'pending' ? 'selected' : '' ?>>
                                                Chờ xử lý
                                            </option>

                                            <option value="confirmed"
                                                <?= $don['status'] === 'confirmed' ? 'selected' : '' ?>>
                                                Đã xác nhận
                                            </option>

                                            <option value="completed"
                                                <?= $don['status'] === 'completed' ? 'selected' : '' ?>>
                                                Hoàn thành
                                            </option>

                                            <option value="cancelled"
                                                <?= $don['status'] === 'cancelled' ? 'selected' : '' ?>>
                                                Đã hủy
                                            </option>

                                            <option value="rejected"
                                                <?= $don['status'] === 'rejected' ? 'selected' : '' ?>>
                                                Bị từ chối
                                            </option>

                                        </select>

                                        <button type="submit"
                                                class="btn btn-sm btn-primary w-100">
                                            Cập nhật
                                        </button>

                                    </form>

                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="11" class="text-center py-4 text-secondary">
                                Chưa có đơn đặt phòng nào.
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