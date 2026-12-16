<?php
session_start();

require_once __DIR__ . '/inc/config.php';

// KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: index.php');
    exit;
}

// LẤY ROOM ID AN TOÀN
$roomIdInput = $_POST['room_id'] ?? $_GET['room_id'] ?? 0;
$roomId = is_scalar($roomIdInput) ? (int)$roomIdInput : 0;

if ($roomId <= 0) {
    die('Phòng không hợp lệ.');
}

// TẠO CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// LẤY THÔNG TIN PHÒNG
$stmt = $conn->prepare("
    SELECT
        r.*,
         h.owner_id AS owner_id,
        h.name AS homestay_name,
        h.address,
        h.province,
        h.district

    FROM rooms r
    INNER JOIN homestays h ON r.homestay_id = h.id
    WHERE r.id = ?
      AND h.status = 'approved'
      AND r.status = 'available'
    LIMIT 1
");

$stmt->execute([$roomId]);
$room = $stmt->fetch();

if (!$room) {
    die('Phòng không tồn tại hoặc hiện không khả dụng.');
}

$errors = [];
$success = '';

// NHẬN THÔNG BÁO SAU KHI CHUYỂN HƯỚNG
if (isset($_SESSION['booking_flash'])) {
    $success = $_SESSION['booking_flash'];
    unset($_SESSION['booking_flash']);
}

// LẤY DỮ LIỆU FORM
$checkInInput = $_POST['check_in'] ?? '';
$checkOutInput = $_POST['check_out'] ?? '';
$guestsInput = $_POST['guests'] ?? 1;

$checkIn = is_string($checkInInput) ? $checkInInput : '';
$checkOut = is_string($checkOutInput) ? $checkOutInput : '';

$guests = is_scalar($guestsInput)
    ? (int)$guestsInput
    : 1;
// PHƯƠNG THỨC THANH TOÁN
$defaultPaymentOption = (int)$room['allow_full_online'] === 1
    ? 'full'
    : ((int)$room['allow_deposit_online'] === 1
        ? 'deposit'
        : 'property');

$paymentOptionInput = $_POST['payment_option']
    ?? $defaultPaymentOption;

$paymentOption = is_string($paymentOptionInput)
    ? $paymentOptionInput
    : $defaultPaymentOption;

$allowedPaymentOptions = [];

if ((int)$room['allow_full_online'] === 1) {
    $allowedPaymentOptions[] = 'full';
}

if ((int)$room['allow_deposit_online'] === 1) {
    $allowedPaymentOptions[] = 'deposit';
}

if ((int)$room['allow_pay_at_property'] === 1) {
    $allowedPaymentOptions[] = 'property';
}

if (!in_array($paymentOption, $allowedPaymentOptions, true)) {
    $paymentOption = $defaultPaymentOption;
}

$paymentMethod = $paymentOption === 'property'
    ? 'property'
    : 'online';

$onlinePaymentType = $paymentOption === 'deposit'
    ? 'deposit'
    : 'full';
    // =============================
// XỬ LÝ MÃ GIẢM GIÁ
// =============================

$couponCodeInput = $_POST['coupon_code'] ?? '';
$couponCode = is_string($couponCodeInput)
    ? strtoupper(trim($couponCodeInput))
    : '';

$couponDiscount = 0;
$couponInfo = null;

// Hàm kiểm tra và tính tiền giảm
function validateCoupon(
    PDO $conn,
    string $code,
    int $userId,
    float $total,
    int $roomId,
    bool $lock = false
): array {

    if ($code === '') {
        throw new DomainException(
            'Vui lòng nhập mã giảm giá.'
        );
    }

    // Lấy mã giảm giá
    $sql = "
    SELECT *,
        (NOW() >= start_at AND NOW() <= end_at)
        AS is_valid_time
    FROM coupons
    WHERE code = ?
        AND room_id = ?
    LIMIT 1
     ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);
    $stmt->execute([$code, $roomId]);

    $coupon = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$coupon) {
        throw new DomainException(
            'Mã giảm giá không tồn tại.'
        );
    }

    // Kiểm tra trạng thái
    if ((int)$coupon['is_active'] !== 1) {
        throw new DomainException(
            'Mã giảm giá hiện không hoạt động.'
        );
    }

    // Kiểm tra thời hạn theo giờ MySQL
if (!(int)$coupon['is_valid_time']) {
    throw new DomainException(
        'Mã giảm giá đã hết hạn hoặc chưa bắt đầu.'
    );
}

    // Kiểm tra giới hạn toàn hệ thống
    if (
        $coupon['usage_limit'] !== null &&
        (int)$coupon['used_count'] >=
        (int)$coupon['usage_limit']
    ) {
        throw new DomainException(
            'Mã giảm giá đã hết lượt sử dụng.'
        );
    }

    // Kiểm tra giá trị đơn tối thiểu
    if ($total < (float)$coupon['min_order_amount']) {
        throw new DomainException(
            'Đơn hàng chưa đạt giá trị tối thiểu để áp dụng mã.'
        );
    }

    // Kiểm tra giới hạn mỗi tài khoản
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM coupon_usages
        WHERE coupon_id = ?
          AND user_id = ?
    ");

    $stmt->execute([
        (int)$coupon['id'],
        $userId
    ]);

    $userUsedCount = (int)$stmt->fetchColumn();

    if (
        $userUsedCount >=
        (int)$coupon['per_user_limit']
    ) {
        throw new DomainException(
            'Bạn đã sử dụng mã giảm giá này đủ số lần cho phép.'
        );
    }

    // Tính tiền giảm
    if ($coupon['discount_type'] === 'percent') {

        $discount = $total *
            ((float)$coupon['discount_value'] / 100);

        // Giới hạn mức giảm tối đa
        if ($coupon['max_discount'] !== null) {
            $discount = min(
                $discount,
                (float)$coupon['max_discount']
            );
        }

    } else {

        // Giảm số tiền cố định
        $discount = (float)$coupon['discount_value'];
    }

    // Không giảm vượt tổng tiền
    $discount = min($discount, $total);

    $discount = max(0, round($discount));

    return [
        'coupon' => $coupon,
        'discount' => $discount
    ];
}

// XỬ LÝ ĐẶT PHÒNG
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'booking';

    // KIỂM TRA CSRF
    $tokenInput = $_POST['csrf_token'] ?? '';
    $token = is_string($tokenInput) ? $tokenInput : '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errors[] = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    }

    // KIỂM TRA NGÀY
    $ngayNhan = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $checkIn
    );

    $ngayTra = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $checkOut
    );

    $homNay = new DateTimeImmutable('today');

    $loiNgay = false;

    if (!$ngayNhan || !$ngayTra) {
        $loiNgay = true;
    } else {
        $loiNhan = DateTimeImmutable::getLastErrors();

        // Kiểm tra định dạng ngày chính xác
        if (
            $ngayNhan->format('Y-m-d') !== $checkIn ||
            $ngayTra->format('Y-m-d') !== $checkOut ||
            ($loiNhan !== false &&
                ($loiNhan['warning_count'] > 0 ||
                 $loiNhan['error_count'] > 0))
        ) {
            $loiNgay = true;
        }
    }

    if (
        !$loiNgay &&
        ($ngayNhan < $homNay || $ngayTra <= $ngayNhan)
    ) {
        $loiNgay = true;
    }

    if ($loiNgay) {
        $errors[] = 'Ngày nhận hoặc ngày trả phòng không hợp lệ.';
    }

    // KIỂM TRA SỐ KHÁCH
    if (
        $guests < 1 ||
        $guests > (int)$room['capacity']
    ) {
        $errors[] = 'Số khách vượt quá sức chứa của phòng.';
    }

    // =============================
// ÁP DỤNG MÃ GIẢM GIÁ
// =============================

if (
    empty($errors) &&
    $action === 'apply_coupon'
) {

    try {

        $soDemPreview = (int)$ngayNhan->diff($ngayTra)->days;

        $tongTienPreview =
            $soDemPreview * (float)$room['price'];

        if ($tongTienPreview <= 0) {
            throw new DomainException(
                'Giá phòng không hợp lệ.'
            );
        }

       $resultCoupon = validateCoupon(
    $conn,
    $couponCode,
    (int)$_SESSION['user_id'],
    $tongTienPreview,
    $roomId
);

        $couponInfo = $resultCoupon['coupon'];
        $couponDiscount = $resultCoupon['discount'];

        $success = 'Áp dụng mã giảm giá thành công! Bạn được giảm '
            . number_format($couponDiscount, 0, ',', '.')
            . 'đ.';

    } catch (DomainException $e) {

        $errors[] = $e->getMessage();

        $couponCode = '';
        $couponDiscount = 0;
        $couponInfo = null;

    } catch (Throwable $e) {

        $errors[] = 'Không thể kiểm tra mã giảm giá. Vui lòng thử lại.';
    }
}

// =============================
// TIẾN HÀNH ĐẶT PHÒNG
// =============================

if (
    empty($errors) &&
    $action !== 'apply_coupon'
) {

        try {
            $conn->beginTransaction();

            /*
             * KHÓA PHÒNG VÀ KIỂM TRA LẠI TRẠNG THÁI
             * Khóa dòng phòng để tránh nhiều khách
             * cùng chiếm số lượng phòng cuối cùng.
             */
            $stmt = $conn->prepare("
SELECT
    r.quantity,
    r.price,
    r.capacity,
    r.allow_full_online,
r.allow_deposit_online,
r.deposit_amount,
r.allow_pay_at_property
                FROM rooms r
                INNER JOIN homestays h
                    ON r.homestay_id = h.id
                WHERE r.id = ?
                  AND r.status = 'available'
                  AND h.status = 'approved'
                FOR UPDATE
            ");

            $stmt->execute([$roomId]);
            $lockedRoom = $stmt->fetch();

            if (!$lockedRoom) {
                throw new DomainException(
                    'Phòng hiện không còn khả dụng.'
                );
            }

            $quantity = (int)$lockedRoom['quantity'];

            if ($quantity < 1) {
                throw new DomainException(
                    'Phòng hiện không còn số lượng trống.'
                );
            }

            if ($guests > (int)$lockedRoom['capacity']) {
                throw new DomainException(
                    'Số khách vượt quá sức chứa của phòng.'
                );
            }

            /*
             * ĐẾM CÁC ĐƠN BỊ TRÙNG THỜI GIAN
             *
             * pending: đang chờ xác nhận
             * confirmed: đã xác nhận
             *
             * Hai khoảng ngày bị trùng khi:
             * ngày nhận hiện tại < ngày trả đơn cũ
             * VÀ ngày trả hiện tại > ngày nhận đơn cũ.
             */
            $stmt = $conn->prepare("
                SELECT COUNT(*)
                FROM bookings
                WHERE room_id = ?
                  AND status IN ('pending', 'confirmed')
                  AND check_in < ?
                  AND check_out > ?
            ");

            $stmt->execute([
                $roomId,
                $checkOut,
                $checkIn
            ]);

            $soPhongDaDat = (int)$stmt->fetchColumn();

            if ($soPhongDaDat >= $quantity) {
                throw new DomainException(
                    'Rất tiếc, phòng đã hết chỗ trong thời gian này.'
                );
            }

            // =============================
// TÍNH TIỀN THEO SỐ ĐÊM
// =============================

$soDem = (int)$ngayNhan->diff($ngayTra)->days;

$donGia = (float)$lockedRoom['price'];

// Tổng tiền gốc
$originalTotal = $soDem * $donGia;

if ($originalTotal <= 0) {
    throw new DomainException(
        'Giá phòng không hợp lệ. Vui lòng liên hệ chủ homestay.'
    );
}

// Mặc định không giảm giá
$tongTien = $originalTotal;
$couponDiscount = 0;
$couponId = null;

// Nếu khách nhập mã giảm giá
if ($couponCode !== '') {

    // Kiểm tra lại mã ngay trong transaction
   $resultCoupon = validateCoupon(
    $conn,
    $couponCode,
    (int)$_SESSION['user_id'],
    $originalTotal,
    $roomId,
    true
);

    $couponInfo = $resultCoupon['coupon'];
    $couponDiscount = $resultCoupon['discount'];
    $couponId = (int)$couponInfo['id'];

    // Tổng tiền sau giảm
    $tongTien = $originalTotal - $couponDiscount;
}

// =============================
// TÍNH TIỀN VÀ PHƯƠNG THỨC THANH TOÁN
// =============================

$depositTypeSnapshot = 'none';
$depositValueSnapshot = 0;

$amountDueOnline = 0;
$amountDueAtProperty = 0;

// Kiểm tra phương thức thanh toán theo cấu hình phòng
if ($paymentMethod === 'property') {

    if ((int)$lockedRoom['allow_pay_at_property'] !== 1) {
        throw new DomainException(
            'Phòng này không cho phép thanh toán tại homestay.'
        );
    }

    $depositTypeSnapshot = 'none';
    $depositValueSnapshot = 0;

    $amountDueOnline = 0;
    $amountDueAtProperty = $tongTien;

} elseif ($onlinePaymentType === 'full') {

    if ((int)$lockedRoom['allow_full_online'] !== 1) {
        throw new DomainException(
            'Phòng này không cho phép thanh toán toàn bộ online.'
        );
    }

    $depositTypeSnapshot = 'full';
    $depositValueSnapshot = $tongTien;

    $amountDueOnline = $tongTien;
    $amountDueAtProperty = 0;

} elseif ($onlinePaymentType === 'deposit') {

    if ((int)$lockedRoom['allow_deposit_online'] !== 1) {
        throw new DomainException(
            'Phòng này không cho phép đặt cọc online.'
        );
    }

    $depositAmount = (float)$lockedRoom['deposit_amount'];

    if ($depositAmount <= 0) {
        throw new DomainException(
            'Số tiền đặt cọc của phòng không hợp lệ.'
        );
    }

    $depositTypeSnapshot = 'fixed';
    $depositValueSnapshot = $depositAmount;

    $amountDueOnline = min($depositAmount, $tongTien);
    $amountDueAtProperty = $tongTien - $amountDueOnline;

} else {

    throw new DomainException(
        'Phương thức thanh toán không hợp lệ.'
    );
}


// =============================
// TẠO ĐƠN ĐẶT PHÒNG
// =============================

$stmt = $conn->prepare("
    INSERT INTO bookings (
        user_id,
        room_id,
        check_in,
        check_out,
        guests,
        total_price,
        original_price,
        discount_amount,
        coupon_code,
        payment_method,
        deposit_type_snapshot,
        deposit_value_snapshot,
        amount_due_online,
        amount_due_at_property,
        status
    )
    VALUES (
        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending'
    )
");

$stmt->execute([
    (int)$_SESSION['user_id'],
    $roomId,
    $checkIn,
    $checkOut,
    $guests,
    $tongTien,
    $originalTotal,
    $couponDiscount,
    $couponCode !== '' ? $couponCode : null,
    $paymentMethod,
    $depositTypeSnapshot,
    $depositValueSnapshot,
    $amountDueOnline,
    $amountDueAtProperty
]);

// LẤY ID ĐƠN VỪA TẠO
$bookingId = (int)$conn->lastInsertId();
// =============================
// THÔNG BÁO CHO CHỦ HOMESTAY
// =============================

$ownerId = (int)$room['owner_id'];
$customerId = (int)$_SESSION['user_id'];
$homestayId = (int)$room['homestay_id'];

if ($paymentMethod === 'online') {

    $paymentTypeText = $onlinePaymentType === 'deposit'
        ? 'Thanh toán tiền cọc'
        : 'Thanh toán toàn bộ';

    $notificationTitle = 'Có đơn đặt phòng thanh toán online mới';

    $notificationMessage = $paymentTypeText
        . ' - Số tiền cần chuyển: '
        . number_format($amountDueOnline, 0, ',', '.') . 'đ'
        . '. Vui lòng vào chat với khách để gửi mã QR.';

} else {

    $notificationTitle = 'Có đơn đặt phòng mới';

    $notificationMessage =
        'Khách đặt phòng và chọn thanh toán tại homestay. '
        . 'Vui lòng kiểm tra đơn đặt phòng.';
}

$stmtNotification = $conn->prepare("
    INSERT INTO notifications (
        user_id,
        booking_id,
        homestay_id,
        sender_id,
        title,
        message
    )
    VALUES (?, ?, ?, ?, ?, ?)
");

$stmtNotification->execute([
    $ownerId,
    $bookingId,
    $paymentMethod === 'online' ? $homestayId : null,
    $paymentMethod === 'online' ? $customerId : null,
    $notificationTitle,
    $notificationMessage
]);
// =============================
// GHI LỊCH SỬ SỬ DỤNG COUPON
// =============================

if ($couponId !== null) {

    $stmt = $conn->prepare("
        INSERT INTO coupon_usages (
            coupon_id,
            user_id,
            booking_id,
            discount_amount
        )
        VALUES (?, ?, ?, ?)
    ");

    $stmt->execute([
        $couponId,
        (int)$_SESSION['user_id'],
        $bookingId,
        $couponDiscount
    ]);

    // Tăng số lượt đã sử dụng
    $stmt = $conn->prepare("
        UPDATE coupons
        SET used_count = used_count + 1
        WHERE id = ?
    ");

    $stmt->execute([$couponId]);
}

            // HOÀN TẤT GIAO DỊCH
            $conn->commit();

// THÔNG BÁO VÀ CHUYỂN HƯỚNG
$_SESSION['booking_flash'] =
    'Đặt phòng thành công! Đơn của bạn đang chờ chủ homestay xác nhận.';

if ($amountDueOnline > 0) {
    header('Location: lich-su-dat-phong.php');
} else {
    header('Location: lich-su-dat-phong.php');
}

exit;

        } catch (DomainException $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $errors[] = $e->getMessage();

        } catch (PDOException $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            // Không hiển thị lỗi SQL cho khách hàng
            $errors[] = 'Không thể tạo đơn đặt phòng. Vui lòng thử lại.';

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $errors[] = 'Đã xảy ra lỗi. Vui lòng thử lại sau.';
        }
    }
}

$rootPrefix = '';
require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <a href="chi-tiet.php?room_id=<?= $roomId ?>"
       class="btn btn-outline-secondary mb-4">
        <i class="bi bi-arrow-left"></i>
        Quay lại chi tiết phòng
    </a>

    <h2 class="fw-bold mb-2">Đặt phòng homestay</h2>

    <p class="text-muted mb-4">
        Điền thông tin để gửi yêu cầu đặt phòng.
    </p>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle-fill me-2"></i>

            <?= htmlspecialchars($success) ?>

            <a href="tai-khoan.php" class="alert-link">
                Xem tài khoản của tôi
            </a>
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <?php foreach ($errors as $error): ?>
                <div><?= htmlspecialchars($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <div class="col-lg-5">

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">

                    <h4 class="fw-bold">
                        <?= htmlspecialchars($room['homestay_name']) ?>
                    </h4>

                    <h5 class="mt-3">
                        <?= htmlspecialchars($room['name']) ?>
                    </h5>

                    <p class="text-muted">
                        <i class="bi bi-geo-alt"></i>
                        <?= htmlspecialchars($room['address']) ?>
                    </p>

                    <hr>

                    <p>
                        <strong>Giá mỗi đêm:</strong>

                        <span class="text-primary fw-bold">
                            <?= number_format(
                                (float)$room['price'],
                                0,
                                ',',
                                '.'
                            ) ?>đ
                        </span>
                    </p>

                    <p>
                        <strong>Sức chứa:</strong>
                        <?= (int)$room['capacity'] ?> khách
                    </p>

                    <p class="mb-0">
                        <strong>Diện tích:</strong>
                        <?= htmlspecialchars((string)$room['area']) ?> m²
                    </p>

                </div>
            </div>

        </div>

        <div class="col-lg-7">

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">

                    <form method="POST">

                        <input type="hidden"
                               name="room_id"
                               value="<?= $roomId ?>">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= htmlspecialchars(
                                   $_SESSION['csrf_token']
                               ) ?>">

                        <div class="mb-3">

                            <label class="form-label fw-semibold">
                                Ngày nhận phòng
                            </label>

                            <input type="date"
                                   name="check_in"
                                   class="form-control"
                                   min="<?= date('Y-m-d') ?>"
                                   value="<?= htmlspecialchars($checkIn) ?>"
                                   required>

                        </div>

                        <div class="mb-3">

                            <label class="form-label fw-semibold">
                                Ngày trả phòng
                            </label>

                            <input type="date"
                                   name="check_out"
                                   class="form-control"
                                   min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                                   value="<?= htmlspecialchars($checkOut) ?>"
                                   required>

                        </div>

                        <div class="mb-4">

                            <label class="form-label fw-semibold">
                                Số lượng khách
                            </label>

                            <select name="guests" class="form-select">

                                <?php for (
                                    $i = 1;
                                    $i <= (int)$room['capacity'];
                                    $i++
                                ): ?>

                                    <option value="<?= $i ?>"
                                        <?= $guests === $i ? 'selected' : '' ?>>

                                        <?= $i ?> khách

                                    </option>

                                <?php endfor; ?>

                            </select>

                        </div>
                        <!-- MÃ GIẢM GIÁ -->
<div class="mb-4">

    <label class="form-label fw-semibold">
        Mã giảm giá
    </label>

    <div class="input-group">

        <input type="text"
               name="coupon_code"
               class="form-control"
               placeholder="Nhập mã giảm giá"
               value="<?= htmlspecialchars($couponCode) ?>"
               style="text-transform: uppercase;">

        <button type="submit"
                name="action"
                value="apply_coupon"
                class="btn btn-outline-primary">

            <i class="bi bi-ticket-perforated me-1"></i>
            Áp dụng

        </button>

    </div>

    <small class="text-muted">
        Nhập mã giảm giá nếu bạn có.
    </small>

</div>

<!-- HIỂN THỊ KẾT QUẢ GIẢM GIÁ -->
<?php if ($couponInfo !== null): ?>

    <?php
    $previewNights = (int)$ngayNhan->diff($ngayTra)->days;

    $previewOriginal =
        $previewNights * (float)$room['price'];

    $previewFinal =
        $previewOriginal - $couponDiscount;
    ?>

    <div class="card border-success mb-3">

        <div class="card-body">

            <h6 class="text-success fw-bold">
                <i class="bi bi-check-circle me-1"></i>
                Mã giảm giá đã áp dụng
            </h6>

            <p class="mb-1">
                Mã:
                <strong><?= htmlspecialchars($couponCode) ?></strong>
            </p>

            <p class="mb-1">
                Giá gốc:
                <?= number_format($previewOriginal, 0, ',', '.') ?>đ
            </p>

            <p class="mb-1 text-success">
                Tiền giảm:
                -<?= number_format($couponDiscount, 0, ',', '.') ?>đ
            </p>

            <hr>

            <h5 class="fw-bold text-primary mb-0">
                Tổng thanh toán:
                <?= number_format($previewFinal, 0, ',', '.') ?>đ
            </h5>

        </div>

    </div>

<?php endif; ?>
<!-- BẢNG TỔNG TIỀN -->
<div class="card border-primary mb-3"
     id="priceSummary"
     data-price="<?= (float)$room['price'] ?>"
     data-discount="<?= (float)$couponDiscount ?>">

    <div class="card-body">

        <h5 class="fw-bold mb-3">
            <i class="bi bi-receipt me-2"></i>
            Chi tiết thanh toán
        </h5>

        <div class="d-flex justify-content-between mb-2">
            <span>Giá mỗi đêm:</span>
            <strong>
                <?= number_format((float)$room['price'], 0, ',', '.') ?>đ
            </strong>
        </div>

        <div class="d-flex justify-content-between mb-2">
            <span>Số đêm:</span>
            <strong id="totalNights">0 đêm</strong>
        </div>

        <div class="d-flex justify-content-between mb-2">
            <span>Tổng tiền phòng:</span>
            <strong id="originalTotal">0đ</strong>
        </div>

        <div class="d-flex justify-content-between mb-2 text-success">
            <span>Giảm giá:</span>
            <strong id="discountTotal">
                -<?= number_format($couponDiscount, 0, ',', '.') ?>đ
            </strong>
        </div>

        <hr>

        <div class="d-flex justify-content-between align-items-center">

            <span class="fw-bold fs-5">
                Tổng thanh toán:
            </span>

            <strong class="text-primary fs-4"
                    id="finalTotal">
                0đ
            </strong>

        </div>

    </div>
</div>
<!-- PHƯƠNG THỨC THANH TOÁN -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">

        <h5 class="fw-bold mb-3">
            Phương thức thanh toán
        </h5>

        <?php if ((int)$room['allow_full_online'] === 1): ?>
            <div class="form-check mb-3">
                <input
                    class="form-check-input"
                    type="radio"
                    name="payment_option"
                    id="paymentFull"
                    value="full"
                    <?= $paymentOption === 'full' ? 'checked' : '' ?>
                >

                <label class="form-check-label" for="paymentFull">
                    <strong>Thanh toán toàn bộ online</strong>
                    <div class="small text-muted">
                        Thanh toán toàn bộ tiền phòng trực tuyến.
                    </div>
                </label>
            </div>
        <?php endif; ?>

        <?php if ((int)$room['allow_deposit_online'] === 1): ?>
            <div class="form-check mb-3">
                <input
                    class="form-check-input"
                    type="radio"
                    name="payment_option"
                    id="paymentDeposit"
                    value="deposit"
                    <?= $paymentOption === 'deposit' ? 'checked' : '' ?>
                >

                <label class="form-check-label" for="paymentDeposit">
                    <strong>Đặt cọc online</strong>
                    <div class="small text-muted">
                        Đặt cọc
                        <?= number_format((float)$room['deposit_amount'], 0, ',', '.') ?>đ
                        online, thanh toán phần còn lại tại homestay.
                    </div>
                </label>
            </div>
        <?php endif; ?>

        <?php if ((int)$room['allow_pay_at_property'] === 1): ?>
            <div class="form-check">
                <input
                    class="form-check-input"
                    type="radio"
                    name="payment_option"
                    id="paymentProperty"
                    value="property"
                    <?= $paymentOption === 'property' ? 'checked' : '' ?>
                >

                <label class="form-check-label" for="paymentProperty">
                    <strong>Thanh toán toàn bộ tại homestay</strong>
                    <div class="small text-muted">
                        Thanh toán khi đến homestay, không cần cọc online.
                    </div>
                </label>
            </div>
        <?php endif; ?>

    </div>
</div>
                        <div class="alert alert-info">

                            <i class="bi bi-info-circle me-2"></i>

                            Tổng tiền được tính theo số đêm lưu trú.
                            Đơn đặt phòng sẽ ở trạng thái chờ xác nhận.

                        </div>

                        <button type="submit"
        name="action"
        value="booking"
        class="btn btn-primary w-100 py-3 fw-bold">

    <i class="bi bi-calendar-check me-2"></i>

    Xác nhận đặt phòng

</button>

                    </form>

                </div>
            </div>

        </div>

    </div>

</div>
<script>
document.addEventListener('DOMContentLoaded', function () {

    const checkIn = document.querySelector('[name="check_in"]');
    const checkOut = document.querySelector('[name="check_out"]');
    const summary = document.getElementById('priceSummary');

    if (!checkIn || !checkOut || !summary) return;

    const price = Number(summary.dataset.price);
    const discount = Number(summary.dataset.discount);

    const nightsElement = document.getElementById('totalNights');
    const originalElement = document.getElementById('originalTotal');
    const discountElement = document.getElementById('discountTotal');
    const finalElement = document.getElementById('finalTotal');

    function formatMoney(number) {
        return new Intl.NumberFormat('vi-VN').format(number) + 'đ';
    }

    function calculateTotal() {

        if (!checkIn.value || !checkOut.value) {
            nightsElement.textContent = '0 đêm';
            originalElement.textContent = '0đ';
            discountElement.textContent = '0đ';
            finalElement.textContent = '0đ';
            return;
        }

        const start = new Date(checkIn.value + 'T00:00:00');
        const end = new Date(checkOut.value + 'T00:00:00');

        const nights = Math.round(
            (end - start) / (1000 * 60 * 60 * 24)
        );

        if (nights <= 0) {
            nightsElement.textContent = 'Ngày không hợp lệ';
            originalElement.textContent = '0đ';
            discountElement.textContent = '0đ';
            finalElement.textContent = '0đ';
            return;
        }

        const original = nights * price;
        const actualDiscount = Math.min(discount, original);
        const finalTotal = original - actualDiscount;

        nightsElement.textContent = nights + ' đêm';
        originalElement.textContent = formatMoney(original);
        discountElement.textContent =
            '-' + formatMoney(actualDiscount);
        finalElement.textContent = formatMoney(finalTotal);
    }

    checkIn.addEventListener('change', calculateTotal);
    checkOut.addEventListener('change', calculateTotal);

    calculateTotal();

});
</script>
<?php require_once __DIR__ . '/inc/footer.php'; ?>
