<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPrefix = $rootPrefix ?? '';

require_once __DIR__ . '/config.php';

$daDangNhap = isset($_SESSION['user_id']);
$laChuHomestay = $daDangNhap && ($_SESSION['role'] ?? '') === 'owner';
$laKhachHang = $daDangNhap && ($_SESSION['role'] ?? '') === 'customer';
// ĐẾM THÔNG BÁO CHƯA ĐỌC CỦA KHÁCH HÀNG
$soThongBaoChuaDoc = 0;

if ($daDangNhap && in_array($_SESSION['role'] ?? '', ['customer', 'owner'], true)) {
    try {
        $stmtThongBao = $conn->prepare("
            SELECT COUNT(*)
            FROM notifications
            WHERE user_id = ? AND is_read = 0
        ");

        $stmtThongBao->execute([$_SESSION['user_id']]);
        $soThongBaoChuaDoc = (int) $stmtThongBao->fetchColumn();

    } catch (PDOException $e) {
        $soThongBaoChuaDoc = 0;
    }
}
// ĐẾM TIN NHẮN CHƯA ĐỌC
$soTinNhanChuaDoc = 0;

if ($daDangNhap && in_array($_SESSION['role'] ?? '', ['customer', 'owner'], true)) {
    try {
        $stmtTinNhan = $conn->prepare("
            SELECT COUNT(*)
            FROM messages
            WHERE receiver_id = ? AND is_read = 0
        ");
        $stmtTinNhan->execute([$_SESSION['user_id']]);
        $soTinNhanChuaDoc = (int) $stmtTinNhan->fetchColumn();
    } catch (PDOException $e) {
        $soTinNhanChuaDoc = 0;
    }
}

$avatar = '';
$tenNguoiDung = $_SESSION['full_name'] ?? 'Bạn';

// Tự lấy ảnh đại diện từ database
if ($daDangNhap) {
    try {
        $stmtAvatar = $conn->prepare(
            "SELECT avatar, full_name FROM users WHERE id = ?"
        );
        $stmtAvatar->execute([$_SESSION['user_id']]);
        $userHeader = $stmtAvatar->fetch();

        if ($userHeader) {
            $avatar = $userHeader['avatar'] ?? '';
            $tenNguoiDung = $userHeader['full_name'] ?? 'Bạn';

            $_SESSION['avatar'] = $avatar;
            $_SESSION['full_name'] = $tenNguoiDung;
        }
    } catch (PDOException $e) {
        // Không làm gián đoạn trang nếu truy vấn ảnh bị lỗi
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Booking Homestay</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= $rootPrefix ?>css/style.css">
    <link
    rel="stylesheet"
    href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
/>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        .navbar-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #0d6efd;
        }

        .account-link {
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            color: #212529;
            font-weight: 600;
        }

        .account-link:hover {
            color: #0d6efd;
        }

        .avatar-default {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #e9f2ff;
            color: #0d6efd;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }
    </style>
</head>

<body>

<nav class="navbar navbar-expand-lg bg-white shadow-sm sticky-top">
    <div class="container">

        <a class="navbar-brand fw-bold fs-4" href="<?= $rootPrefix ?>index.php">
            <i class="bi bi-house-heart-fill text-primary"></i>
            Booking Homestay
        </a>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse"
                data-bs-target="#navbarBooking">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarBooking">

            <ul class="navbar-nav mx-auto">
                <li class="nav-item">
                    <a class="nav-link" href="<?= $rootPrefix ?>index.php">Trang chủ</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="<?= $rootPrefix ?>tim-kiem.php">Tìm homestay</a>
                </li>

                <?php if ($laKhachHang): ?>
                    <li class="nav-item">
                        
                    </li>
                <?php endif; ?>

                <?php if ($laChuHomestay): ?>
                    <li class="nav-item">
                        <a class="nav-link fw-semibold text-primary"
                           href="<?= $rootPrefix ?>chu-homestay/index.php">
                            <i class="bi bi-house-gear"></i>
                            Quản lý Homestay
                        </a>
                    </li>
                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link text-primary fw-semibold"
                       href="<?= $rootPrefix ?>chu-homestay/dang-ky.php">
                        <i class="bi bi-house-add"></i>
                        Đăng ký cho thuê
                    </a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-3 flex-wrap">

                <?php if ($daDangNhap): ?>
                  
                    <?php if ($laKhachHang || $laChuHomestay): ?>
    <a href="<?= $rootPrefix ?>thong-bao.php"
       class="notification-link"
       title="Thông báo">
        <i class="bi bi-bell-fill"></i>

        <?php if ($soThongBaoChuaDoc > 0): ?>
            <span class="notification-badge">
                <?= $soThongBaoChuaDoc > 99 ? '99+' : $soThongBaoChuaDoc ?>
            </span>
        <?php endif; ?>
    </a>
<?php endif; ?>

                    <!-- MESSENGER -->
                    <?php if ($laKhachHang || $laChuHomestay): ?>
                        <a href="<?= $laChuHomestay
                            ? $rootPrefix . 'chu-homestay/tin-nhan.php'
                            : $rootPrefix . 'tin-nhan.php' ?>"
                           class="notification-link"
                           title="Tin nhắn">
                            <i class="bi bi-chat-dots-fill"></i>

                            <?php if ($soTinNhanChuaDoc > 0): ?>
                                <span class="notification-badge">
                                    <?= $soTinNhanChuaDoc > 99 ? '99+' : $soTinNhanChuaDoc ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>

                   <?php if ($laKhachHang || $laChuHomestay): ?>

    <a href="<?= $rootPrefix ?>cai-dat.php"
       class="account-link">

        <?php if (!empty($avatar)): ?>
            <img
                src="<?= htmlspecialchars($rootPrefix . ltrim($avatar, '/'), ENT_QUOTES, 'UTF-8') ?>"
                alt="Ảnh đại diện"
                class="navbar-avatar"
            >
        <?php else: ?>
            <span class="avatar-default">
                <i class="bi bi-person-fill"></i>
            </span>
        <?php endif; ?>

        <span><?= htmlspecialchars($tenNguoiDung) ?></span>
    </a>

<?php endif; ?>

                    <a href="<?= $rootPrefix ?>dang-xuat.php"
                       class="btn btn-outline-danger">
                        Đăng xuất
                    </a>

                <?php else: ?>

                    <a href="<?= $rootPrefix ?>dang-nhap.php"
                       class="btn btn-outline-primary">
                        Đăng nhập
                    </a>

                    <a href="<?= $rootPrefix ?>dang-ky.php"
                       class="btn btn-primary">
                        Đăng ký
                    </a>

                <?php endif; ?>

            </div>

        </div>
    </div>
</nav>