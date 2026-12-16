<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPrefix = '';

require_once __DIR__ . '/inc/config.php';

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
// TẠO CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$thongBaoMatKhau = '';
$loaiThongBao = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['change_password'])) {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        die('Yêu cầu không hợp lệ.');
    }

    $matKhauCu = $_POST['old_password'] ?? '';
    $matKhauMoi = $_POST['new_password'] ?? '';
    $xacNhanMatKhau = $_POST['confirm_password'] ?? '';

    // Lấy mật khẩu hiện tại
    $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $matKhauDatabase = $stmt->fetchColumn();

    if (!password_verify($matKhauCu, $matKhauDatabase)) {

        $thongBaoMatKhau = 'Mật khẩu hiện tại không chính xác.';
        $loaiThongBao = 'danger';

    } elseif (strlen($matKhauMoi) < 8) {

        $thongBaoMatKhau = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
        $loaiThongBao = 'danger';

    } elseif ($matKhauMoi !== $xacNhanMatKhau) {

        $thongBaoMatKhau = 'Mật khẩu xác nhận không khớp.';
        $loaiThongBao = 'danger';

    } elseif (password_verify($matKhauMoi, $matKhauDatabase)) {

        $thongBaoMatKhau = 'Mật khẩu mới phải khác mật khẩu cũ.';
        $loaiThongBao = 'danger';

    } else {

        $matKhauHash = password_hash($matKhauMoi, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("
            UPDATE users
            SET password = ?
            WHERE id = ?
        ");

        $stmt->execute([$matKhauHash, $userId]);

        $thongBaoMatKhau = 'Đổi mật khẩu thành công!';
        $loaiThongBao = 'success';
    }
}
// XỬ LÝ ĐỔI TIỀN TỆ
$thongBaoTienTe = '';
$loaiThongBaoTienTe = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['change_currency'])) {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        die('Yêu cầu không hợp lệ.');
    }

    $currency = $_POST['currency'] ?? 'VND';

    if (!in_array($currency, ['VND', 'USD', 'EUR'], true)) {
        $thongBaoTienTe = 'Đơn vị tiền tệ không hợp lệ.';
        $loaiThongBaoTienTe = 'danger';
    } else {
        $stmt = $conn->prepare("
            UPDATE users
            SET currency = ?
            WHERE id = ?
        ");

        $stmt->execute([$currency, $userId]);

        $thongBaoTienTe = 'Đã cập nhật đơn vị tiền tệ!';
        $loaiThongBaoTienTe = 'success';
    }
}

// LẤY TIỀN TỆ HIỆN TẠI
$stmt = $conn->prepare("
    SELECT currency
    FROM users
    WHERE id = ?
");
$stmt->execute([$userId]);
$tienTeHienTai = $stmt->fetchColumn() ?: 'VND';
// XỬ LÝ ĐỔI NGÔN NGỮ
$thongBaoNgonNgu = '';
$loaiThongBaoNgonNgu = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['change_language'])) {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        die('Yêu cầu không hợp lệ.');
    }

    $language = $_POST['language'] ?? 'vi';

    if (!in_array($language, ['vi', 'en'], true)) {
        $thongBaoNgonNgu = 'Ngôn ngữ không hợp lệ.';
        $loaiThongBaoNgonNgu = 'danger';
    } else {
        $stmt = $conn->prepare("
            UPDATE users
            SET language = ?
            WHERE id = ?
        ");

        $stmt->execute([$language, $userId]);

        $thongBaoNgonNgu = 'Đã lưu ngôn ngữ!';
        $loaiThongBaoNgonNgu = 'success';
    }
}

// LẤY NGÔN NGỮ HIỆN TẠI
$stmt = $conn->prepare("
    SELECT language
    FROM users
    WHERE id = ?
");
$stmt->execute([$userId]);
$ngonNguHienTai = $stmt->fetchColumn() ?: 'vi';
// Lấy thông tin tài khoản
$stmt = $conn->prepare("
    SELECT full_name, email, phone, avatar, role
    FROM users
    WHERE id = ?
");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    die('Không tìm thấy tài khoản.');
}

require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <div class="mb-4">
        <h2 class="fw-bold">
            <i class="bi bi-gear-fill text-primary"></i>
            Cài đặt
        </h2>
        <p class="text-muted">
            Quản lý tài khoản và tùy chỉnh trải nghiệm Booking Homestay.
        </p>
    </div>

    <!-- THÔNG TIN TÀI KHOẢN -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-4">

            <div class="d-flex align-items-center gap-3">

                <?php if (!empty($user['avatar'])): ?>
                    <img
                        src="<?= htmlspecialchars($user['avatar']) ?>"
                        class="rounded-circle"
                        style="width:65px;height:65px;object-fit:cover;"
                    >
                <?php else: ?>
                    <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center"
                         style="width:65px;height:65px;font-size:28px;">
                        <i class="bi bi-person-fill"></i>
                    </div>
                <?php endif; ?>

                <div>
                    <h5 class="fw-bold mb-1">
                        <?= htmlspecialchars($user['full_name']) ?>
                    </h5>
                    <p class="text-muted mb-0">
                        <?= htmlspecialchars($user['email']) ?>
                    </p>
                </div>

            </div>

        </div>
    </div>
<!-- ĐỔI MẬT KHẨU -->
<div class="card border-0 shadow-sm rounded-4 mb-4 collapse" id="bao-mat">

    <div class="card-body p-4">

        <h5 class="fw-bold mb-3">
            <i class="bi bi-shield-lock text-success me-2"></i>
            Đổi mật khẩu
        </h5>

        <?php if (!empty($thongBaoMatKhau)): ?>
            <div class="alert alert-<?= $loaiThongBao ?>">
                <?= htmlspecialchars($thongBaoMatKhau) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="cai-dat.php">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <div class="mb-3">
                <label class="form-label">Mật khẩu hiện tại</label>
                <input type="password" name="old_password"
                       class="form-control" required>
            </div>

            <div class="mb-3">
                <label class="form-label">Mật khẩu mới</label>
                <input type="password" name="new_password"
                       class="form-control" minlength="8" required>
                <small class="text-muted">
                    Mật khẩu phải có ít nhất 8 ký tự.
                </small>
            </div>

            <div class="mb-3">
                <label class="form-label">Xác nhận mật khẩu mới</label>
                <input type="password" name="confirm_password"
                       class="form-control" minlength="8" required>
            </div>

            <button type="submit" name="change_password"
                    value="1" class="btn btn-success">
                <i class="bi bi-check-circle me-1"></i>
                Cập nhật mật khẩu
            </button>

        </form>

    </div>
</div>
<!-- CÀI ĐẶT TIỀN TỆ -->
<div class="card border-0 shadow-sm rounded-4 mb-4 collapse" id="tien-te">
    <div class="card-body p-4">

        <h5 class="fw-bold mb-3">
            <i class="bi bi-currency-exchange text-warning me-2"></i>
            Đơn vị tiền tệ
        </h5>

        <?php if (!empty($thongBaoTienTe)): ?>
            <div class="alert alert-<?= $loaiThongBaoTienTe ?>">
                <?= htmlspecialchars($thongBaoTienTe) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="cai-dat.php">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <label class="form-label">Chọn đơn vị tiền tệ</label>

            <select name="currency" class="form-select mb-3">
                <option value="VND" <?= $tienTeHienTai === 'VND' ? 'selected' : '' ?>>
                    VND - Việt Nam Đồng
                </option>

                <option value="USD" <?= $tienTeHienTai === 'USD' ? 'selected' : '' ?>>
                    USD - Đô la Mỹ
                </option>

                <option value="EUR" <?= $tienTeHienTai === 'EUR' ? 'selected' : '' ?>>
                    EUR - Euro
                </option>
            </select>

            <button type="submit" name="change_currency"
                    value="1" class="btn btn-warning">
                <i class="bi bi-check-circle me-1"></i>
                Lưu thay đổi
            </button>

        </form>
    </div>
</div>
<!-- CÀI ĐẶT NGÔN NGỮ -->
<div class="card border-0 shadow-sm rounded-4 mb-4 collapse"
     id="ngon-ngu">

    <div class="card-body p-4">

        <h5 class="fw-bold mb-3">
            <i class="bi bi-globe text-info me-2"></i>
            Ngôn ngữ
        </h5>

        <?php if (!empty($thongBaoNgonNgu)): ?>
            <div class="alert alert-<?= $loaiThongBaoNgonNgu ?>">
                <?= htmlspecialchars($thongBaoNgonNgu) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="cai-dat.php">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <label class="form-label">Chọn ngôn ngữ</label>

            <select name="language" class="form-select mb-3">

                <option value="vi"
                    <?= $ngonNguHienTai === 'vi' ? 'selected' : '' ?>>
                    🇻🇳 Tiếng Việt
                </option>

                <option value="en"
                    <?= $ngonNguHienTai === 'en' ? 'selected' : '' ?>>
                    🇬🇧 English
                </option>

            </select>

            <button type="submit" name="change_language"
                    value="1" class="btn btn-info text-white">
                <i class="bi bi-check-circle me-1"></i>
                Lưu thay đổi
            </button>

        </form>

    </div>
</div>
    <!-- CÁC NHÓM CÀI ĐẶT -->
    <div class="row g-4">

        <div class="col-md-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4">
                    <i class="bi bi-person-gear fs-2 text-primary"></i>
                    <h5 class="fw-bold mt-3">Thông tin tài khoản</h5>
                    <p class="text-muted">
                        Quản lý tên, email, số điện thoại và ảnh đại diện.
                    </p>
                    <a href="tai-khoan.php"
                       class="btn btn-outline-primary">
                        Quản lý tài khoản
                        <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4">
                    <i class="bi bi-shield-lock fs-2 text-success"></i>
                    <h5 class="fw-bold mt-3">Bảo mật</h5>
                    <p class="text-muted">
                        Thay đổi mật khẩu và bảo vệ tài khoản của bạn.
                    </p>
                    <a href="#bao-mat"
   data-bs-toggle="collapse"
   role="button"
   aria-controls="bao-mat"
   class="btn btn-outline-success">
    Cài đặt bảo mật
    <i class="bi bi-arrow-right"></i>
</a>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4">
                    <i class="bi bi-globe fs-2 text-info"></i>
                    <h5 class="fw-bold mt-3">Ngôn ngữ</h5>
                    <p class="text-muted">
                        Tùy chỉnh ngôn ngữ hiển thị trên website.
                    </p>
                    <a href="#ngon-ngu"
   data-bs-toggle="collapse"
   role="button"
   aria-controls="ngon-ngu"
   class="btn btn-outline-info">
    Cài đặt ngôn ngữ
    <i class="bi bi-arrow-right"></i>
</a>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4">
                    <i class="bi bi-currency-exchange fs-2 text-warning"></i>
                    <h5 class="fw-bold mt-3">Đơn vị tiền tệ</h5>
                    <p class="text-muted">
                        Lựa chọn đơn vị tiền tệ khi xem giá phòng.
                    </p>
                   <a href="#tien-te"
   data-bs-toggle="collapse"
   role="button"
   aria-controls="tien-te"
   class="btn btn-outline-warning">
    Cài đặt tiền tệ
    <i class="bi bi-arrow-right"></i>
</a>
                </div>
            </div>
        </div>

    </div>

    

</div>

<?php require_once __DIR__ . '/inc/footer.php'; ?>
