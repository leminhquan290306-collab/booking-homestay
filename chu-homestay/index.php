<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../inc/config.php';

// KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];

// ĐẾM HOMESTAY
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM homestays
    WHERE owner_id = ?
");
$stmt->execute([$ownerId]);
$tongHomestay = $stmt->fetchColumn();

// ĐẾM PHÒNG
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM rooms r
    INNER JOIN homestays h ON r.homestay_id = h.id
    WHERE h.owner_id = ?
");
$stmt->execute([$ownerId]);
$tongPhong = $stmt->fetchColumn();

// ĐẾM ĐƠN ĐẶT PHÒNG
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM bookings b
    INNER JOIN rooms r ON b.room_id = r.id
    INNER JOIN homestays h ON r.homestay_id = h.id
    WHERE h.owner_id = ?
");
$stmt->execute([$ownerId]);
$tongDon = $stmt->fetchColumn();

// THỐNG KÊ ĐÁNH GIÁ
$stmt = $conn->prepare("
    SELECT
        COUNT(rv.id) AS tong_danh_gia,
        AVG(rv.rating) AS diem_trung_binh
    FROM reviews rv
    INNER JOIN homestays h ON rv.homestay_id = h.id
    WHERE h.owner_id = ?
");
$stmt->execute([$ownerId]);
$thongKeDanhGia = $stmt->fetch();

$tongDanhGia = (int)($thongKeDanhGia['tong_danh_gia'] ?? 0);
$diemTrungBinh = $thongKeDanhGia['diem_trung_binh'] !== null
    ? number_format((float)$thongKeDanhGia['diem_trung_binh'], 1)
    : '0.0';

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">

    <div class="mb-4">
        <h2 class="fw-bold">Trang quản lý chủ homestay</h2>

        <p class="text-muted">
            Xin chào <?= htmlspecialchars($_SESSION['full_name'] ?? 'Chủ homestay') ?>!
            Chào mừng ông đến với khu vực quản lý.
        </p>
    </div>

    <!-- THỐNG KÊ -->
    <div class="row g-4 mb-5">

        <div class="col-md-3">
            <div class="card shadow-sm border-0 p-4 h-100">
                <i class="bi bi-house-door fs-1 text-primary"></i>
                <h3 class="fw-bold mt-3"><?= (int)$tongHomestay ?></h3>
                <p class="text-muted mb-0">Homestay của tôi</p>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-0 p-4 h-100">
                <i class="bi bi-door-open fs-1 text-success"></i>
                <h3 class="fw-bold mt-3"><?= (int)$tongPhong ?></h3>
                <p class="text-muted mb-0">Tổng số phòng</p>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-0 p-4 h-100">
                <i class="bi bi-calendar-check fs-1 text-warning"></i>
                <h3 class="fw-bold mt-3"><?= (int)$tongDon ?></h3>
                <p class="text-muted mb-0">Đơn đặt phòng</p>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card shadow-sm border-0 p-4 h-100">
                <i class="bi bi-star-fill fs-1 text-warning"></i>
                <h3 class="fw-bold mt-3"><?= $diemTrungBinh ?> / 5</h3>
                <p class="text-muted mb-0">
                    <?= $tongDanhGia ?> lượt đánh giá
                </p>
            </div>
        </div>

    </div>

    <!-- CHỨC NĂNG QUẢN LÝ -->
    <h4 class="fw-bold mb-3">Quản lý homestay</h4>

    <div class="row g-4">

        <div class="col-md-6">
            <div class="card border-0 shadow-sm p-4 h-100">
                <i class="bi bi-house fs-1 text-primary"></i>

                <h5 class="fw-bold mt-3">Homestay của tôi</h5>

                <p class="text-muted">
                    Xem, thêm, chỉnh sửa và quản lý homestay.
                </p>

                <a href="homestay-cua-toi.php"
                   class="btn btn-primary mt-auto">
                    Quản lý homestay
                </a>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card border-0 shadow-sm p-4 h-100">
                <i class="bi bi-door-open fs-1 text-success"></i>

                <h5 class="fw-bold mt-3">Quản lý phòng</h5>

                <p class="text-muted">
                    Thêm nhiều phòng, cập nhật giá và số lượng phòng.
                </p>

                <a href="quan-ly-phong.php"
                   class="btn btn-success mt-auto">
                    Quản lý phòng
                </a>
            </div>
        </div>
<div class="col-md-6">
    <div class="card border-0 shadow-sm p-4 h-100">
        <i class="bi bi-calendar2-check fs-1 text-info"></i>

        <h5 class="fw-bold mt-3">Kiểm tra phòng trống</h5>

        <p class="text-muted">
            Kiểm tra số lượng phòng còn trống theo ngày nhận phòng
            và ngày trả phòng của khách.
        </p>

        <a href="kiem-tra-phong.php"
           class="btn btn-info text-white mt-auto">
            Kiểm tra ngay
        </a>
    </div>
</div>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm p-4 h-100">
                <i class="bi bi-calendar-check fs-1 text-warning"></i>

                <h5 class="fw-bold mt-3">Đơn đặt phòng</h5>

                <p class="text-muted">
                    Xem và xử lý các yêu cầu đặt phòng của khách.
                </p>

                <a href="don-dat-phong.php"
                   class="btn btn-warning mt-auto">
                    Xem đơn đặt phòng
                </a>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card border-0 shadow-sm p-4 h-100">
                <i class="bi bi-star-half fs-1 text-warning"></i>

                <h5 class="fw-bold mt-3">Quản lý đánh giá</h5>

                <p class="text-muted">
                    Xem điểm sao, số lượt đánh giá và nhận xét của khách hàng.
                </p>

                <a href="danh-gia.php"
                   class="btn btn-outline-warning mt-auto">
                    Xem đánh giá
                </a>
            </div>
               </div>

        <!-- THẺ TIN NHẮN -->
        <div class="col-md-6">
            <div class="card border-0 shadow-sm p-4 h-100">

                <i class="bi bi-chat-dots fs-1 text-primary"></i>

                <h5 class="fw-bold mt-3">Tin nhắn</h5>

                <p class="text-muted">
                    Trao đổi trực tiếp với khách hàng quan tâm Homestay của bạn.
                </p>

                <a href="tin-nhan.php"
                   class="btn btn-primary mt-auto">
                    <i class="bi bi-chat-dots"></i>
                    Xem tin nhắn
                </a>

            </div>
        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>