<?php
session_start();

require_once __DIR__ . '/inc/config.php';

// Bắt buộc đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
// ĐÁNH DẤU TẤT CẢ THÔNG BÁO ĐÃ ĐỌC
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['mark_all_read'])) {

    $stmt = $conn->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE user_id = :user_id
          AND is_read = 0
    ");

    $stmt->execute(['user_id' => $userId]);

    header('Location: thong-bao.php');
    exit;
}
// ĐÁNH DẤU ĐÃ ĐỌC VÀ MỞ CHAT NẾU LÀ THÔNG BÁO TIN NHẮN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {

    $notificationId = (int) $_POST['notification_id'];

    $stmt = $conn->prepare("
        SELECT *
        FROM notifications
        WHERE id = ? AND user_id = ?
    ");

    $stmt->execute([$notificationId, $userId]);
    $notification = $stmt->fetch();

    if ($notification) {
        $stmtUpdate = $conn->prepare("
            UPDATE notifications
            SET is_read = 1
            WHERE id = ? AND user_id = ?
        ");

        $stmtUpdate->execute([$notificationId, $userId]);

        // Nếu là thông báo chat thì mở cuộc trò chuyện
        if (
            !empty($notification['homestay_id'])
            && !empty($notification['sender_id'])
        ) {
            $homestayId = (int) $notification['homestay_id'];
            $senderId = (int) $notification['sender_id'];

            if (($_SESSION['role'] ?? '') === 'owner') {
                header(
                    'Location: chu-homestay/chat-chu.php?homestay_id='
                    . $homestayId
                    . '&customer_id='
                    . $senderId
                );
                exit;
            }

            if (($_SESSION['role'] ?? '') === 'customer') {
                header(
                    'Location: chat.php?homestay_id='
                    . $homestayId
                );
                exit;
            }
        }

        // Nếu là thông báo liên quan đơn đặt phòng
        if (!empty($notification['booking_id'])) {
            $bookingId = (int) $notification['booking_id'];

            if (($_SESSION['role'] ?? '') === 'customer') {
                header(
                    'Location: lich-su-dat-phong.php?booking_id='
                    . $bookingId
                );
                exit;
            }

            if (($_SESSION['role'] ?? '') === 'owner') {
                header(
                    'Location: chu-homestay/don-dat-phong.php?booking_id='
                    . $bookingId
                );
                exit;
            }
        }
    }

    header('Location: thong-bao.php');
    exit;
}

// Lấy danh sách thông báo của khách hàng
$stmt = $conn->prepare("
    SELECT *
    FROM notifications
    WHERE user_id = :user_id
    ORDER BY created_at DESC
");

$stmt->execute(['user_id' => $userId]);
$notifications = $stmt->fetchAll();
$soChuaDoc = count(array_filter(
    $notifications,
    fn($item) => (int) $item['is_read'] === 0
));
$rootPrefix = '';
require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

    <h2 class="fw-bold mb-0">
        <i class="bi bi-bell me-2"></i>Thông báo của tôi
    </h2>

    <?php if ($soChuaDoc > 0): ?>
        <form method="POST">
            <button type="submit" 
                    name="mark_all_read"
                    class="btn btn-outline-primary btn-sm">
                <i class="bi bi-check2-all me-1"></i>
                Đánh dấu tất cả đã đọc
            </button>
        </form>
    <?php endif; ?>

</div>

    <?php if (empty($notifications)): ?>
        <div class="alert alert-info">
            Ông chưa có thông báo nào.
        </div>
    <?php else: ?>

        <?php foreach ($notifications as $notification): ?>

    <?php
    $laThongBaoChat = !empty($notification['homestay_id'])
        && !empty($notification['sender_id']);
    ?>

    <div class="card shadow-sm mb-3
        <?= $notification['is_read'] ? '' : 'border-success' ?>">

        <div class="card-body">
            <div class="d-flex justify-content-between gap-3 flex-wrap">

                <div class="flex-grow-1">
                    <h5 class="fw-bold mb-2">
                        <?= htmlspecialchars($notification['title']) ?>

                        <?php if (!$notification['is_read']): ?>
                            <span class="badge bg-danger">Mới</span>
                        <?php endif; ?>
                    </h5>

                    <p class="mb-2">
                        <?= nl2br(htmlspecialchars($notification['message'])) ?>
                    </p>

                    <small class="text-muted">
                        <?= date(
                            'd/m/Y H:i',
                            strtotime($notification['created_at'])
                        ) ?>
                    </small>
                </div>

                <div>
                    <?php if ($laThongBaoChat): ?>

                        <form method="POST">
                            <input
                                type="hidden"
                                name="notification_id"
                                value="<?= (int) $notification['id'] ?>"
                            >

                            <button
                                type="submit"
                                name="mark_read"
                                class="btn btn-primary btn-sm"
                            >
                                <i class="bi bi-chat-dots me-1"></i>
                                Mở cuộc trò chuyện
                            </button>
                        </form>

                    <?php elseif (!empty($notification['booking_id'])): ?>

                        <form method="POST">
                            <input
                                type="hidden"
                                name="notification_id"
                                value="<?= (int) $notification['id'] ?>"
                            >

                            <button
                                type="submit"
                                name="mark_read"
                                class="btn btn-primary btn-sm"
                            >
                                <i class="bi bi-receipt me-1"></i>
                                Mở đơn đặt phòng
                            </button>
                        </form>

                    <?php elseif (!$notification['is_read']): ?>

                        <form method="POST">
                            <input
                                type="hidden"
                                name="notification_id"
                                value="<?= (int) $notification['id'] ?>"
                            >

                            <button
                                type="submit"
                                name="mark_read"
                                class="btn btn-outline-success btn-sm"
                            >
                                Đã đọc
                            </button>
                        </form>

                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>

<?php endforeach; ?>

    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/inc/footer.php'; ?>
