<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

// Chỉ chủ homestay được quản lý voucher
if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = '';

$roomId = (int) ($_GET['room_id'] ?? $_POST['room_id'] ?? 0);

if ($roomId <= 0) {
    die('Phòng không hợp lệ.');
}

// Kiểm tra phòng có thuộc chủ homestay đang đăng nhập không
$stmt = $conn->prepare("
    SELECT
        r.id,
        r.name AS room_name,
        r.homestay_id,
        h.name AS homestay_name
    FROM rooms r
    JOIN homestays h ON h.id = r.homestay_id
    WHERE r.id = :room_id
      AND h.owner_id = :owner_id
    LIMIT 1
");

$stmt->execute([
    'room_id' => $roomId,
    'owner_id' => $ownerId
]);

$room = $stmt->fetch();

if (!$room) {
    die('Phòng không tồn tại hoặc bạn không có quyền quản lý.');
}

// XỬ LÝ THÊM VOUCHER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_coupon'])) {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errors[] = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $code = strtoupper(trim($_POST['code'] ?? ''));
        $discountType = $_POST['discount_type'] ?? '';
        $discountValue = (float) ($_POST['discount_value'] ?? 0);
        $minOrderAmount = (float) ($_POST['min_order_amount'] ?? 0);
        $maxDiscountInput = trim($_POST['max_discount'] ?? '');
        $usageLimitInput = trim($_POST['usage_limit'] ?? '');
        $perUserLimit = (int) ($_POST['per_user_limit'] ?? 1);
        $startAtInput = trim($_POST['start_at'] ?? '');
        $endAtInput = trim($_POST['end_at'] ?? '');

        $maxDiscount = $maxDiscountInput === ''
            ? null
            : (float) $maxDiscountInput;

        $usageLimit = $usageLimitInput === ''
            ? null
            : (int) $usageLimitInput;

        // Kiểm tra mã voucher
        if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $code)) {
            $errors[] = 'Mã voucher phải có 3-50 ký tự, chỉ gồm chữ, số, dấu gạch ngang hoặc gạch dưới.';
        }

        // Kiểm tra loại giảm giá
        if (!in_array($discountType, ['percent', 'fixed'], true)) {
            $errors[] = 'Loại giảm giá không hợp lệ.';
        }

        if ($discountValue <= 0) {
            $errors[] = 'Giá trị giảm giá phải lớn hơn 0.';
        }

        if ($discountType === 'percent' && $discountValue > 100) {
            $errors[] = 'Giảm giá phần trăm không được vượt quá 100%.';
        }

        if ($minOrderAmount < 0) {
            $errors[] = 'Giá trị đơn tối thiểu không hợp lệ.';
        }

        if ($maxDiscount !== null && $maxDiscount <= 0) {
            $errors[] = 'Mức giảm tối đa phải lớn hơn 0.';
        }

        if ($usageLimit !== null && $usageLimit <= 0) {
            $errors[] = 'Số lượt sử dụng phải lớn hơn 0.';
        }

        if ($perUserLimit <= 0) {
            $errors[] = 'Giới hạn mỗi người phải lớn hơn 0.';
        }

        $startAt = str_replace('T', ' ', $startAtInput);
        $endAt = str_replace('T', ' ', $endAtInput);

        $startDate = DateTime::createFromFormat('Y-m-d H:i', $startAt);
        $endDate = DateTime::createFromFormat('Y-m-d H:i', $endAt);

        if (!$startDate || !$endDate) {
            $errors[] = 'Vui lòng nhập ngày bắt đầu và ngày kết thúc hợp lệ.';
        } elseif ($startDate >= $endDate) {
            $errors[] = 'Ngày kết thúc phải sau ngày bắt đầu.';
        }

        // Không cho tạo voucher trùng mã trong cùng phòng
        if (!$errors) {
            $stmt = $conn->prepare("
                SELECT COUNT(*)
                FROM coupons
                WHERE room_id = :room_id
                  AND code = :code
            ");

            $stmt->execute([
                'room_id' => $roomId,
                'code' => $code
            ]);

            if ((int) $stmt->fetchColumn() > 0) {
                $errors[] = 'Mã voucher này đã tồn tại trong phòng.';
            }
        }

        // Lưu voucher
        if (!$errors) {
            try {
                $stmt = $conn->prepare("
                    INSERT INTO coupons (
                        room_id,
                        code,
                        discount_type,
                        discount_value,
                        min_order_amount,
                        max_discount,
                        usage_limit,
                        used_count,
                        per_user_limit,
                        start_at,
                        end_at,
                        is_active
                    ) VALUES (
                        :room_id,
                        :code,
                        :discount_type,
                        :discount_value,
                        :min_order_amount,
                        :max_discount,
                        :usage_limit,
                        0,
                        :per_user_limit,
                        :start_at,
                        :end_at,
                        1
                    )
                ");

                $stmt->execute([
                    'room_id' => $roomId,
                    'code' => $code,
                    'discount_type' => $discountType,
                    'discount_value' => $discountValue,
                    'min_order_amount' => $minOrderAmount,
                    'max_discount' => $maxDiscount,
                    'usage_limit' => $usageLimit,
                    'per_user_limit' => $perUserLimit,
                    'start_at' => $startDate->format('Y-m-d H:i:s'),
                    'end_at' => $endDate->format('Y-m-d H:i:s')
                ]);

                $success = 'Thêm voucher thành công!';

            } catch (PDOException $e) {
                $errors[] = 'Không thể thêm voucher. Vui lòng kiểm tra lại dữ liệu.';
            }
        }
    }
}


// XỬ LÝ NGỪNG VOUCHER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['stop_coupon'])) {

    $token = $_POST['csrf_token'] ?? '';
    $couponId = (int) ($_POST['coupon_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errors[] = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($couponId <= 0) {
        $errors[] = 'Voucher không hợp lệ.';
    } else {
        $stmt = $conn->prepare("
            UPDATE coupons
            SET is_active = 0
            WHERE id = :coupon_id
              AND room_id = :room_id
        ");

        $stmt->execute([
            'coupon_id' => $couponId,
            'room_id' => $roomId
        ]);

        if ($stmt->rowCount() > 0) {
            $success = 'Đã ngừng voucher thành công.';
        } else {
            $errors[] = 'Không tìm thấy voucher hoặc voucher đã ngừng.';
        }
    }
}

// XỬ LÝ TIẾP TỤC VOUCHER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resume_coupon'])) {

    $token = $_POST['csrf_token'] ?? '';
    $couponId = (int) ($_POST['coupon_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errors[] = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($couponId <= 0) {
        $errors[] = 'Voucher không hợp lệ.';
    } else {
        $stmt = $conn->prepare("
            UPDATE coupons
            SET is_active = 1
            WHERE id = :coupon_id
              AND room_id = :room_id
              AND is_active = 0
              AND end_at >= NOW()
              AND (usage_limit IS NULL OR used_count < usage_limit)
        ");

        $stmt->execute([
            'coupon_id' => $couponId,
            'room_id' => $roomId
        ]);

        if ($stmt->rowCount() > 0) {
            $success = 'Đã tiếp tục voucher thành công!';
        } else {
            $errors[] = 'Không thể tiếp tục: voucher đã hết hạn, hết lượt hoặc không tồn tại.';
        }
    }
}

// XỬ LÝ XÓA VOUCHER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_coupon'])) {

    $token = $_POST['csrf_token'] ?? '';
    $couponId = (int) ($_POST['coupon_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errors[] = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } elseif ($couponId <= 0) {
        $errors[] = 'Voucher không hợp lệ.';
    } else {
        try {
            $stmt = $conn->prepare("
                SELECT id
                FROM coupons
                WHERE id = :coupon_id
                  AND room_id = :room_id
                LIMIT 1
            ");

            $stmt->execute([
                'coupon_id' => $couponId,
                'room_id' => $roomId
            ]);

            if (!$stmt->fetch()) {
                $errors[] = 'Voucher không tồn tại hoặc bạn không có quyền xóa.';
            } else {
                $stmt = $conn->prepare("
                    SELECT COUNT(*)
                    FROM coupon_usages
                    WHERE coupon_id = :coupon_id
                ");

                $stmt->execute(['coupon_id' => $couponId]);
                $usageCount = (int) $stmt->fetchColumn();

                if ($usageCount > 0) {
                    $errors[] = 'Voucher đã có lịch sử sử dụng, không thể xóa. Bạn hãy ngừng voucher.';
                } else {
                    $stmt = $conn->prepare("
                        DELETE FROM coupons
                        WHERE id = :coupon_id
                          AND room_id = :room_id
                    ");

                    $stmt->execute([
                        'coupon_id' => $couponId,
                        'room_id' => $roomId
                    ]);

                    $success = 'Đã xóa voucher thành công.';
                }
            }
        } catch (PDOException $e) {
            $errors[] = 'Không thể xóa voucher. Vui lòng thử lại.';
        }
    }
}


// LẤY DANH SÁCH VOUCHER CỦA PHÒNG
$stmt = $conn->prepare("
    SELECT *
    FROM coupons
    WHERE room_id = :room_id
    ORDER BY id DESC
");

$stmt->execute(['room_id' => $roomId]);
$coupons = $stmt->fetchAll();

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">

    <!-- TIÊU ĐỀ -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h2 class="fw-bold mb-1">Quản lý voucher</h2>
            <p class="text-muted mb-0">
                Homestay: <?= htmlspecialchars($room['homestay_name']) ?>
                |
                Phòng: <?= htmlspecialchars($room['room_name']) ?>
            </p>
        </div>

        <a href="quan-ly-phong.php?homestay_id=<?= (int) $room['homestay_id'] ?>"
           class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i>
            Quay lại quản lý phòng
        </a>
    </div>

    <!-- THÔNG BÁO -->
    <?php if ($success): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <?php foreach ($errors as $error): ?>
                <div><?= htmlspecialchars($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- FORM THÊM VOUCHER -->
    <div class="card border-0 shadow-sm mb-5">
        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0">
                <i class="bi bi-ticket-perforated text-success"></i>
                Tạo voucher mới
            </h5>
        </div>

        <div class="card-body">

            <form method="POST">

                <input type="hidden"
                       name="room_id"
                       value="<?= $roomId ?>">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">
                            Mã voucher
                        </label>
                        <input type="text"
                               name="code"
                               class="form-control"
                               placeholder="VD: SUMMER20"
                               maxlength="50"
                               required>
                        <small class="text-muted">
                            Chữ in hoa, số, dấu - hoặc _
                        </small>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">
                            Loại giảm giá
                        </label>
                        <select name="discount_type"
                                id="discount_type"
                                class="form-select"
                                required>
                            <option value="percent">Phần trăm (%)</option>
                            <option value="fixed">Số tiền (VNĐ)</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold">
                            Giá trị giảm
                        </label>
                        <input type="number"
                               name="discount_value"
                               class="form-control"
                               min="0.01"
                               step="0.01"
                               required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">
                            Đơn tối thiểu (VNĐ)
                        </label>
                        <input type="number"
                               name="min_order_amount"
                               class="form-control"
                               min="0"
                               step="1000"
                               value="0">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">
                            Giảm tối đa (VNĐ)
                        </label>
                        <input type="number"
                               name="max_discount"
                               class="form-control"
                               min="0"
                               step="1000"
                               placeholder="Để trống nếu không giới hạn">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">
                            Tổng lượt sử dụng
                        </label>
                        <input type="number"
                               name="usage_limit"
                               class="form-control"
                               min="1"
                               placeholder="Để trống nếu không giới hạn">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">
                            Lượt dùng mỗi khách
                        </label>
                        <input type="number"
                               name="per_user_limit"
                               class="form-control"
                               min="1"
                               value="1"
                               required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">
                            Ngày bắt đầu
                        </label>
                        <input type="datetime-local"
                               name="start_at"
                               class="form-control"
                               required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold">
                            Ngày hết hạn
                        </label>
                        <input type="datetime-local"
                               name="end_at"
                               class="form-control"
                               required>
                    </div>

                </div>

                <div class="mt-4">
                    <button type="submit"
                            name="add_coupon"
                            value="1"
                            class="btn btn-success px-4">
                        <i class="bi bi-plus-circle"></i>
                        Tạo voucher
                    </button>
                </div>

            </form>

        </div>
    </div>

    <!-- DANH SÁCH VOUCHER -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0">
                Danh sách voucher của phòng
            </h5>
        </div>

        <div class="card-body">

            <?php if (count($coupons) > 0): ?>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">

                        <thead class="table-light">
                            <tr>
                                <th>Mã voucher</th>
                                <th>Giảm giá</th>
                                <th>Lượt dùng</th>
                                <th>Thời hạn</th>
                                <th>Trạng thái</th>
<th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($coupons as $coupon): ?>

                                <?php
                                $now = time();
                                $start = strtotime($coupon['start_at']);
                                $end = strtotime($coupon['end_at']);

if ($now > $end) {
    $status = 'Hết hạn';
    $badge = 'danger';
} elseif (!(int) $coupon['is_active']) {
    $status = 'Đã ngừng';
    $badge = 'secondary';
} elseif ($now < $start) {
    $status = 'Chưa bắt đầu';
    $badge = 'info';
} elseif (
                                    $coupon['usage_limit'] !== null &&
                                    (int) $coupon['used_count'] >= (int) $coupon['usage_limit']
                                ) {
                                    $status = 'Hết lượt';
                                    $badge = 'warning';
                                } else {
                                    $status = 'Đang hoạt động';
                                    $badge = 'success';
                                }
                                ?>

                                <tr>
                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($coupon['code']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?php if ($coupon['discount_type'] === 'percent'): ?>
                                            <?= rtrim(rtrim(number_format((float) $coupon['discount_value'], 2, '.', ''), '0'), '.') ?>%
                                        <?php else: ?>
                                            <?= number_format((float) $coupon['discount_value'], 0, ',', '.') ?>đ
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?= (int) $coupon['used_count'] ?>
                                        /
                                        <?= $coupon['usage_limit'] === null
                                            ? 'Không giới hạn'
                                            : (int) $coupon['usage_limit'] ?>
                                    </td>

                                    <td>
                                        <small>
                                            Từ:
                                            <?= date('d/m/Y H:i', $start) ?>
                                            <br>
                                            Đến:
                                            <?= date('d/m/Y H:i', $end) ?>
                                        </small>
                                    </td>

                                    
<td>
    <span class="badge bg-<?= $badge ?>">
        <?= $status ?>
    </span>
</td>

<td>
    <div class="d-flex gap-2 flex-wrap">

       
<?php if ((int) $coupon['is_active'] === 1): ?>

    <form method="POST"
          onsubmit="return confirm('Ông có chắc muốn ngừng voucher này không?');">

        <input type="hidden" name="room_id" value="<?= $roomId ?>">
        <input type="hidden" name="coupon_id" value="<?= (int) $coupon['id'] ?>">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <button type="submit" name="stop_coupon" value="1"
                class="btn btn-outline-warning btn-sm">
            <i class="bi bi-pause-circle"></i> Ngừng
        </button>
    </form>

<?php else: ?>

<?php if (
    strtotime($coupon['start_at']) <= time()
    && strtotime($coupon['end_at']) >= time()
    && (
        $coupon['usage_limit'] === null
        || (int) $coupon['used_count'] < (int) $coupon['usage_limit']
    )
): ?>

        <form method="POST"
              onsubmit="return confirm('Ông có chắc muốn tiếp tục voucher này không?');">

            <input type="hidden" name="room_id" value="<?= $roomId ?>">
            <input type="hidden" name="coupon_id" value="<?= (int) $coupon['id'] ?>">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <button type="submit" name="resume_coupon" value="1"
                    class="btn btn-outline-success btn-sm">
                <i class="bi bi-play-circle"></i> Tiếp tục
            </button>
        </form>

    <?php endif; ?>

<?php endif; ?>


        <?php if ((int) $coupon['used_count'] === 0): ?>
            <!-- NÚT XÓA VOUCHER -->
            <form method="POST"
                  onsubmit="return confirm('Ông có chắc muốn xóa voucher này không?');">

                <input type="hidden" name="room_id" value="<?= $roomId ?>">
                <input type="hidden" name="coupon_id" value="<?= (int) $coupon['id'] ?>">
                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                <button type="submit"
                        name="delete_coupon"
                        value="1"
                        class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-trash"></i>
                    Xóa
                </button>
            </form>
        <?php endif; ?>

    </div>
</td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>
                </div>

            <?php else: ?>

                <div class="text-center text-muted py-4">
                    <i class="bi bi-ticket-perforated fs-1"></i>
                    <p class="mb-0 mt-2">
                        Phòng này chưa có voucher nào.
                    </p>
                </div>

            <?php endif; ?>

        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
