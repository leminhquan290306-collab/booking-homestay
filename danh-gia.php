<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/inc/config.php';

// Chỉ khách hàng mới được đánh giá
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: dang-nhap.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$thongBao = '';
$loi = '';

// Xử lý gửi đánh giá
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $loi = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $bookingId = (int) ($_POST['booking_id'] ?? 0);
        $rating = (int) ($_POST['rating'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');

        if ($bookingId <= 0) {
            $loi = 'Đơn đặt phòng không hợp lệ.';
        } elseif ($rating < 1 || $rating > 5) {
            $loi = 'Vui lòng chọn số sao từ 1 đến 5.';
        } elseif (mb_strlen($comment) > 1000) {
            $loi = 'Nội dung đánh giá không được vượt quá 1000 ký tự.';
        } else {

            // Kiểm tra đơn thuộc khách hàng, đã hoàn thành và chưa đánh giá
            $check = $conn->prepare("
                SELECT b.id, h.id AS homestay_id
                FROM bookings b
                JOIN rooms r ON b.room_id = r.id
                JOIN homestays h ON r.homestay_id = h.id
                LEFT JOIN reviews rv ON rv.booking_id = b.id
                WHERE b.id = ?
                  AND b.user_id = ?
                  AND b.status = 'completed'
                  AND rv.id IS NULL
                LIMIT 1
            ");

            $check->execute([$bookingId, $userId]);
            $booking = $check->fetch();

            if (!$booking) {
                $loi = 'Đơn không hợp lệ, chưa hoàn thành hoặc đã được đánh giá.';
            } else {

                try {
                    $insert = $conn->prepare("
                        INSERT INTO reviews
                            (user_id, homestay_id, booking_id, rating, comment)
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    $insert->execute([
                        $userId,
                        $booking['homestay_id'],
                        $bookingId,
                        $rating,
                        $comment
                    ]);

                    header('Location: danh-gia.php?success=1');
                    exit;

                } catch (PDOException $e) {
                    $loi = 'Không thể gửi đánh giá. Có thể đơn này đã được đánh giá.';
                }
            }
        }
    }
}

// Lấy các đơn đã hoàn thành và trạng thái đánh giá
$stmt = $conn->prepare("
    SELECT
        b.id AS booking_id,
        b.check_in,
        b.check_out,
        b.total_price,
        r.name AS room_name,
        h.name AS homestay_name,
        h.id AS homestay_id,
        rv.id AS review_id,
        rv.rating,
        rv.comment
    FROM bookings b
    JOIN rooms r ON b.room_id = r.id
    JOIN homestays h ON r.homestay_id = h.id
    LEFT JOIN reviews rv ON rv.booking_id = b.id
    WHERE b.user_id = ?
      AND b.status = 'completed'
    ORDER BY b.id DESC
");

$stmt->execute([$userId]);
$danhSach = $stmt->fetchAll();

$rootPrefix = '';
require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <div class="mb-4">
        <h2 class="fw-bold">
            <i class="bi bi-star-fill text-warning"></i>
            Đánh giá homestay
        </h2>

        <p class="text-muted">
            Chia sẻ trải nghiệm sau khi hoàn thành chuyến lưu trú.
        </p>
    </div>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle-fill me-2"></i>
            Cảm ơn ông đã gửi đánh giá!
        </div>
    <?php endif; ?>

    <?php if ($loi): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($loi) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($danhSach)): ?>

        <div class="bg-light rounded-4 text-center p-5">
            <i class="bi bi-chat-square-heart display-1 text-secondary"></i>

            <h4 class="mt-3">Chưa có đơn hoàn thành</h4>

            <p class="text-muted">
                Sau khi chuyến lưu trú hoàn thành, ông có thể đánh giá homestay tại đây.
            </p>

            <a href="tai-khoan.php" class="btn btn-primary">
                Xem tài khoản
            </a>
        </div>

    <?php else: ?>

        <div class="row g-4">

            <?php foreach ($danhSach as $item): ?>

                <div class="col-12">

                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4">

                            <div class="d-flex justify-content-between flex-wrap gap-2">

                                <div>
                                    <h5 class="fw-bold mb-1">
                                        <?= htmlspecialchars($item['homestay_name']) ?>
                                    </h5>

                                    <p class="text-muted mb-1">
                                        Phòng:
                                        <?= htmlspecialchars($item['room_name']) ?>
                                    </p>

                                    <p class="small text-muted mb-0">
                                        Đơn đặt phòng #<?= (int)$item['booking_id'] ?>
                                    </p>
                                </div>

                                <div class="text-md-end">
                                    <span class="badge bg-success">
                                        Đã hoàn thành
                                    </span>

                                    <p class="small text-muted mt-2 mb-0">
                                        <?= date('d/m/Y', strtotime($item['check_in'])) ?>
                                        -
                                        <?= date('d/m/Y', strtotime($item['check_out'])) ?>
                                    </p>
                                </div>

                            </div>

                            <hr>

                            <?php if ($item['review_id']): ?>

                                <div class="bg-light rounded-3 p-3">

                                    <h6 class="fw-bold">
                                        Đánh giá của ông
                                    </h6>

                                    <div class="text-warning fs-5 mb-2">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="bi <?= $i <= $item['rating']
                                                ? 'bi-star-fill'
                                                : 'bi-star' ?>"></i>
                                        <?php endfor; ?>
                                    </div>

                                    <p class="mb-0">
                                        <?= nl2br(htmlspecialchars($item['comment'] ?? 'Không có nhận xét.')) ?>
                                    </p>

                                </div>

                            <?php else: ?>

                                <h6 class="fw-bold mb-3">
                                    Chia sẻ cảm nhận của ông
                                </h6>

                                <form method="POST">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                    <input type="hidden"
                                           name="booking_id"
                                           value="<?= (int)$item['booking_id'] ?>">

                                    <label class="form-label fw-semibold">
                                        Chọn số sao
                                    </label>

                                    <select name="rating"
                                            class="form-select mb-3"
                                            required>

                                        <option value="">-- Chọn đánh giá --</option>
                                        <option value="5">5 sao - Rất hài lòng</option>
                                        <option value="4">4 sao - Hài lòng</option>
                                        <option value="3">3 sao - Bình thường</option>
                                        <option value="2">2 sao - Chưa hài lòng</option>
                                        <option value="1">1 sao - Rất không hài lòng</option>

                                    </select>

                                    <label class="form-label fw-semibold">
                                        Nhận xét
                                    </label>

                                    <textarea name="comment"
                                              class="form-control mb-3"
                                              rows="3"
                                              maxlength="1000"
                                              placeholder="Chia sẻ trải nghiệm của ông về homestay..."></textarea>

                                    <button type="submit"
                                            class="btn btn-primary">
                                        <i class="bi bi-send me-2"></i>
                                        Gửi đánh giá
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

<?php require_once __DIR__ . '/inc/footer.php'; ?>