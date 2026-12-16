<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/inc/config.php';

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

// Cho phép khách hàng và chủ Homestay
$role = $_SESSION['role'] ?? '';

if (!in_array($role, ['customer', 'owner'], true)) {
    header('Location: index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Tạo CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
// Nếu là chủ Homestay thì chuyển sang giao diện tài khoản riêng
if ($role === 'owner') {
    header('Location: tai-khoan-chu.php');
    exit;
}
$thongBao = '';
$loaiThongBao = 'success';

// Xử lý khách hàng hủy đơn
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['huy_don'])) {

    $csrfToken = $_POST['csrf_token'] ?? '';
    $bookingId = (int) ($_POST['booking_id'] ?? 0);

    if (
        !hash_equals($_SESSION['csrf_token'], $csrfToken) ||
        $bookingId <= 0
    ) {
        $thongBao = 'Yêu cầu không hợp lệ. Vui lòng thử lại.';
        $loaiThongBao = 'danger';

    } else {
        try {
            $conn->beginTransaction();

            // Khóa đơn và kiểm tra quyền sở hữu
            $stmt = $conn->prepare("
                SELECT
    b.id,
    b.status,
    h.owner_id,
    h.name AS homestay_name
FROM bookings b
INNER JOIN rooms r ON b.room_id = r.id
INNER JOIN homestays h ON r.homestay_id = h.id
WHERE b.id = :booking_id
  AND b.user_id = :user_id
FOR UPDATE
            ");

            $stmt->execute([
                'booking_id' => $bookingId,
                'user_id' => $userId
            ]);

            $booking = $stmt->fetch();

            if (
                !$booking ||
                !in_array($booking['status'], ['pending', 'confirmed'], true)
            ) {
                throw new Exception(
                    'Không thể hủy đơn này. Đơn có thể đã được xử lý trước đó.'
                );
            }

            // Cập nhật trạng thái hủy
            $stmt = $conn->prepare("
                UPDATE bookings
                SET status = 'cancelled'
                WHERE id = :booking_id
                  AND user_id = :user_id
                  AND status IN ('pending', 'confirmed')
            ");

            $stmt->execute([
                'booking_id' => $bookingId,
                'user_id' => $userId
            ]);

            if ($stmt->rowCount() !== 1) {
    throw new Exception('Không thể hủy đơn đặt phòng.');
}

// TẠO THÔNG BÁO CHO CHỦ HOMESTAY
$stmt = $conn->prepare("
    INSERT INTO notifications
        (user_id, booking_id, title, message)
    VALUES
        (:user_id, :booking_id, :title, :message)
");

$stmt->execute([
    'user_id' => $booking['owner_id'],
    'booking_id' => $bookingId,
    'title' => 'Khách hàng đã hủy đơn đặt phòng',
    'message' => 'Đơn đặt phòng #' . $bookingId .
        ' tại homestay ' . $booking['homestay_name'] .
        ' đã được khách hàng hủy.'
]);

$conn->commit();

            $thongBao = 'Hủy đơn đặt phòng thành công!';
            $loaiThongBao = 'success';

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $thongBao = $e->getMessage();
            $loaiThongBao = 'danger';
        }
    }
}


// Lấy thông tin khách hàng
$stmt = $conn->prepare("
    SELECT id, full_name, email, phone, avatar, created_at
    FROM users
    WHERE id = :id
    LIMIT 1
");

$stmt->execute(['id' => $userId]);
$user = $stmt->fetch();

if (!$user) {
    die('Không tìm thấy tài khoản.');
}

// Lấy lịch sử đặt phòng
$stmt = $conn->prepare("
    SELECT
        b.id,
        b.check_in,
        b.check_out,
        b.guests,
        b.total_price,
        b.status,
        r.name AS room_name,
        h.name AS homestay_name,
        h.address,
        h.province,
        h.district,

        EXISTS (
            SELECT 1
            FROM payments p
            WHERE p.booking_id = b.id
              AND p.user_id = b.user_id
              AND p.status = 'success'
        ) AS da_thanh_toan

    FROM bookings b
    JOIN rooms r ON b.room_id = r.id
    JOIN homestays h ON r.homestay_id = h.id
    WHERE b.user_id = :user_id
    ORDER BY b.id DESC
");

$stmt->execute(['user_id' => $userId]);
$bookings = $stmt->fetchAll();

$stmt->execute(['user_id' => $userId]);
$bookings = $stmt->fetchAll();

// Đếm số homestay yêu thích
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM favorites f
    JOIN homestays h ON f.homestay_id = h.id
    WHERE f.user_id = ?
      AND h.status = 'approved'
");

$stmt->execute([$userId]);
$soYeuThich = (int) $stmt->fetchColumn();

// Đếm số đánh giá đã gửi
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM reviews
    WHERE user_id = ?
");

$stmt->execute([$userId]);
$soDanhGia = (int) $stmt->fetchColumn();

// Hiển thị trạng thái đơn
function trangThaiDon($status) {
    $statuses = [
        'pending' => ['Đang chờ xác nhận', 'warning'],
        'confirmed' => ['Đã xác nhận', 'success'],
        'cancelled' => ['Đã hủy', 'secondary'],
        'completed' => ['Đã hoàn thành', 'primary'],
        'rejected' => ['Bị từ chối', 'danger']
    ];

    $item = $statuses[$status] ?? ['Không xác định', 'secondary'];

    return '<span class="badge bg-' . $item[1] . '">' .
        htmlspecialchars($item[0]) . '</span>';
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Tài khoản của tôi</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        body {
            background: #f5f7fb;
        }

        .profile-card {
            border: 0;
            border-radius: 15px;
        }

        .avatar {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            object-fit: cover;
            background: #e9ecef;
        }

        .menu-account a {
            display: block;
            padding: 12px 15px;
            color: #333;
            text-decoration: none;
            border-radius: 8px;
        }

        .menu-account a:hover {
            background: #eaf2ff;
            color: #0d6efd;
        }

        .booking-card {
            border: 0;
            border-radius: 12px;
        }

        .feature-card {
            border: 1px solid #e9ecef;
            border-radius: 12px;
            transition: 0.2s;
        }

        .feature-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.07);
        }
    </style>
</head>

<body>

<?php
$rootPrefix = '';
require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <h2 class="fw-bold mb-4">Tài khoản của tôi</h2>

    <div class="row g-4">

        <!-- MENU CÁ NHÂN -->
        <div class="col-lg-3">

            <div class="card profile-card shadow-sm">

                <div class="card-body menu-account">

                    <div class="text-center mb-3">

                        <?php if (!empty($user['avatar'])): ?>

                            <img
                                src="<?= htmlspecialchars($user['avatar']) ?>"
                                class="avatar mb-2"
                                alt="Ảnh đại diện"
                            >

                        <?php else: ?>

                            <div class="avatar mx-auto mb-2 d-flex align-items-center justify-content-center">
                                <span class="fs-1">👤</span>
                            </div>

                        <?php endif; ?>

                        <h5 class="fw-bold mb-1">
                            <?= htmlspecialchars($user['full_name']) ?>
                        </h5>

                        <small class="text-muted">Khách hàng</small>

                    </div>

                    <hr>

                    <a href="#thong-tin">
                        <i class="bi bi-person me-2"></i>
                        Thông tin cá nhân
                    </a>

                    <a href="#don-dat-phong">
                        <i class="bi bi-calendar-check me-2"></i>
                        Đơn đặt phòng
                    </a>

                    <a href="yeu-thich.php">
                        <i class="bi bi-heart me-2"></i>
                        Homestay yêu thích
                    </a>

                    <a href="danh-gia.php">
                        <i class="bi bi-star me-2"></i>
                        Đánh giá của tôi
                    </a>

                    <hr>

                    <a href="dang-xuat.php" class="text-danger">
                        <i class="bi bi-box-arrow-right me-2"></i>
                        Đăng xuất
                    </a>

                </div>
            </div>

        </div>

        <!-- NỘI DUNG TÀI KHOẢN -->
        <div class="col-lg-9">

            <?php if ($thongBao !== ''): ?>

                <div class="alert alert-<?= $loaiThongBao ?>">
                    <?= htmlspecialchars($thongBao) ?>
                </div>

            <?php endif; ?>

            <!-- THÔNG TIN CÁ NHÂN -->
            <div class="card profile-card shadow-sm mb-4" id="thong-tin">

                <div class="card-body p-4">

                    <h4 class="fw-bold mb-3">Thông tin cá nhân</h4>

                    <a href="sua-thong-tin.php"
                       class="btn btn-outline-primary btn-sm mb-3">
                        <i class="bi bi-pencil-square me-1"></i>
                        Chỉnh sửa thông tin
                    </a>

                    <div class="row mb-3">
                        <div class="col-md-4 text-muted">Họ và tên</div>
                        <div class="col-md-8 fw-semibold">
                            <?= htmlspecialchars($user['full_name']) ?>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4 text-muted">Email</div>
                        <div class="col-md-8">
                            <?= htmlspecialchars($user['email']) ?>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4 text-muted">Số điện thoại</div>
                        <div class="col-md-8">
                            <?= htmlspecialchars($user['phone'] ?: 'Chưa cập nhật') ?>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 text-muted">Ngày tham gia</div>
                        <div class="col-md-8">
                            <?= !empty($user['created_at'])
                                ? date('d/m/Y', strtotime($user['created_at']))
                                : 'Chưa có thông tin' ?>
                        </div>
                    </div>

                </div>
            </div>

            <!-- ĐƠN ĐẶT PHÒNG -->
            <div class="card profile-card shadow-sm mb-4" id="don-dat-phong">

                <div class="card-body p-4">

                    <h4 class="fw-bold mb-3">Đơn đặt phòng của tôi</h4>

                    <?php if (count($bookings) > 0): ?>

                        <?php foreach ($bookings as $booking): ?>

                            <div class="booking-card border p-3 mb-3">

                                <div class="d-flex justify-content-between flex-wrap gap-2">

                                    <h5 class="fw-bold">
                                        <?= htmlspecialchars($booking['homestay_name']) ?>
                                    </h5>

                                    <?= trangThaiDon($booking['status']) ?>
                                    <?php if ($booking['da_thanh_toan']): ?>

    <span class="badge bg-success">
        ✓ Đã thanh toán
    </span>

<?php elseif ($booking['status'] === 'confirmed'): ?>

    <span class="badge bg-warning text-dark">
        Chưa thanh toán
    </span>

<?php endif; ?>

                                </div>

                                <p class="mb-1">
                                    <strong>Phòng:</strong>
                                    <?= htmlspecialchars($booking['room_name']) ?>
                                </p>

                                <p class="mb-1">
                                    <strong>Địa chỉ:</strong>
                                    <?= htmlspecialchars($booking['address']) ?>,
                                    <?= htmlspecialchars($booking['district']) ?>,
                                    <?= htmlspecialchars($booking['province']) ?>
                                </p>

                                <p class="mb-1">
                                    <strong>Ngày nhận phòng:</strong>
                                    <?= date('d/m/Y', strtotime($booking['check_in'])) ?>
                                </p>

                                <p class="mb-1">
                                    <strong>Ngày trả phòng:</strong>
                                    <?= date('d/m/Y', strtotime($booking['check_out'])) ?>
                                </p>

                                <p class="mb-1">
                                    <strong>Số khách:</strong>
                                    <?= (int)$booking['guests'] ?>
                                </p>

                                <p class="mb-2">
                                    <strong>Tổng tiền:</strong>
                                    <span class="text-danger fw-bold">
                                        <?= number_format($booking['total_price'], 0, ',', '.') ?> VNĐ
                                    </span>
                                </p>

                                <small class="text-muted d-block mb-2">
                                    Mã đơn: #<?= (int)$booking['id'] ?>
                                </small>
                                <?php if (
    $booking['status'] === 'confirmed'
    && !$booking['da_thanh_toan']
): ?>

    <a href="thanh-toan.php?booking_id=<?= (int)$booking['id'] ?>"
       class="btn btn-success mb-2">
        💳 Thanh toán ngay
    </a>

<?php endif; ?>

                                <?php if (in_array($booking['status'], ['pending', 'confirmed'], true)): ?>

                                    <form method="POST"
                                          onsubmit="return confirm('Ông có chắc chắn muốn hủy đơn đặt phòng này không?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                        <input type="hidden"
                                               name="booking_id"
                                               value="<?= (int)$booking['id'] ?>">

                                        <button type="submit"
                                                name="huy_don"
                                                class="btn btn-outline-danger btn-sm">
                                            Hủy đơn đặt phòng
                                        </button>

                                    </form>

                                <?php elseif ($booking['status'] === 'completed'): ?>

                                    <a href="danh-gia.php"
                                       class="btn btn-outline-warning btn-sm">
                                        <i class="bi bi-star me-1"></i>
                                        Đánh giá homestay
                                    </a>

                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="alert alert-info">
                            Bạn chưa có đơn đặt phòng nào.
                        </div>

                        <a href="tim-kiem.php" class="btn btn-primary">
                            Tìm homestay ngay
                        </a>

                    <?php endif; ?>

                </div>
            </div>

            <!-- HOMESTAY YÊU THÍCH -->
            <div class="card profile-card shadow-sm mb-4" id="yeu-thich">

                <div class="card-body p-4">

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                        <div>
                            <h4 class="fw-bold mb-1">
                                <i class="bi bi-heart-fill text-danger me-2"></i>
                                Homestay yêu thích
                            </h4>

                            <p class="text-muted mb-0">
                                Ông đang lưu <?= $soYeuThich ?> homestay yêu thích.
                            </p>
                        </div>

                        <a href="yeu-thich.php" class="btn btn-outline-danger">
                            Xem danh sách
                            <i class="bi bi-arrow-right ms-1"></i>
                        </a>

                    </div>

                </div>
            </div>

            <!-- ĐÁNH GIÁ -->
            <div class="card profile-card shadow-sm" id="danh-gia">

                <div class="card-body p-4">

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                        <div>
                            <h4 class="fw-bold mb-1">
                                <i class="bi bi-star-fill text-warning me-2"></i>
                                Đánh giá của tôi
                            </h4>

                            <p class="text-muted mb-0">
                                Ông đã gửi <?= $soDanhGia ?> đánh giá.
                            </p>
                        </div>

                        <a href="danh-gia.php" class="btn btn-outline-warning">
                            Xem đánh giá
                            <i class="bi bi-arrow-right ms-1"></i>
                        </a>

                    </div>

                </div>
            </div>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/inc/footer.php'; ?>