
<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

// Chỉ cho phép POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: homestay-cua-toi.php');
    exit;
}

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

// Chỉ chủ homestay được xóa
if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

// Kiểm tra CSRF
$csrfToken = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_xoa_homestay']) ||
    !hash_equals($_SESSION['csrf_xoa_homestay'], $csrfToken)
) {
    header('Location: homestay-cua-toi.php?error=csrf');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];
$homestayId = (int) ($_POST['homestay_id'] ?? 0);

if ($homestayId <= 0) {
    header('Location: homestay-cua-toi.php?error=invalid');
    exit;
}

try {
    $conn->beginTransaction();

    // Kiểm tra homestay có thuộc chủ đang đăng nhập không
    $stmt = $conn->prepare("
        SELECT id, image_url
        FROM homestays
        WHERE id = ? AND owner_id = ?
        FOR UPDATE
    ");
    $stmt->execute([$homestayId, $ownerId]);

    $homestay = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$homestay) {
        $conn->rollBack();

        header('Location: homestay-cua-toi.php?error=not_found');
        exit;
    }

    // Kiểm tra lịch sử đặt phòng
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM bookings b
        INNER JOIN rooms r ON b.room_id = r.id
        WHERE r.homestay_id = ?
    ");
    $stmt->execute([$homestayId]);

    $totalBookings = (int) $stmt->fetchColumn();

    if ($totalBookings > 0) {
        $conn->rollBack();

        header('Location: homestay-cua-toi.php?error=has_bookings');
        exit;
    }

    // Lấy danh sách ảnh phòng để xóa file sau khi xóa dữ liệu
    $stmt = $conn->prepare("
        SELECT ri.image_url
        FROM room_images ri
        INNER JOIN rooms r ON ri.room_id = r.id
        WHERE r.homestay_id = ?
    ");
    $stmt->execute([$homestayId]);

    $roomImages = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Lấy ID các phòng thuộc homestay
    $stmt = $conn->prepare("
        SELECT id
        FROM rooms
        WHERE homestay_id = ?
    ");
    $stmt->execute([$homestayId]);

    $roomIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Xóa tiện ích liên kết với phòng
    $stmt = $conn->prepare("
        DELETE ra
        FROM room_amenities ra
        INNER JOIN rooms r ON ra.room_id = r.id
        WHERE r.homestay_id = ?
    ");
    $stmt->execute([$homestayId]);

    // Xóa ảnh phòng trong database
    $stmt = $conn->prepare("
        DELETE ri
        FROM room_images ri
        INNER JOIN rooms r ON ri.room_id = r.id
        WHERE r.homestay_id = ?
    ");
    $stmt->execute([$homestayId]);

    // Xóa đánh giá của homestay
    $stmt = $conn->prepare("
        DELETE FROM reviews
        WHERE homestay_id = ?
    ");
    $stmt->execute([$homestayId]);

    // Xóa homestay khỏi danh sách yêu thích
    $stmt = $conn->prepare("
        DELETE FROM favorites
        WHERE homestay_id = ?
    ");
    $stmt->execute([$homestayId]);

    // Xóa các phòng
    $stmt = $conn->prepare("
        DELETE FROM rooms
        WHERE homestay_id = ?
    ");
    $stmt->execute([$homestayId]);

    // Xóa homestay
    $stmt = $conn->prepare("
        DELETE FROM homestays
        WHERE id = ? AND owner_id = ?
    ");
    $stmt->execute([$homestayId, $ownerId]);

    // Hoàn tất giao dịch database
    $conn->commit();

    // Xóa file ảnh sau khi database xóa thành công
    $imagesToDelete = array_merge(
        [$homestay['image_url']],
        $roomImages
    );

    foreach ($imagesToDelete as $imageUrl) {

        if (empty($imageUrl)) {
            continue;
        }

        // Chỉ xóa ảnh thuộc thư mục upload của dự án
        if (
            strpos($imageUrl, 'uploads/homestays/') !== 0 &&
            strpos($imageUrl, 'uploads/rooms/') !== 0
        ) {
            continue;
        }

        $imagePath = __DIR__ . '/../' . $imageUrl;

        if (is_file($imagePath)) {
            unlink($imagePath);
        }
    }

    header('Location: homestay-cua-toi.php?deleted=1');
    exit;

} catch (Throwable $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log('Xoa homestay error: ' . $e->getMessage());

    header('Location: homestay-cua-toi.php?error=delete_failed');
    exit;
}
