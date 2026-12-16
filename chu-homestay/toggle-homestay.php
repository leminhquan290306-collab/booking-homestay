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

// Chỉ chủ homestay được thao tác
if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

// Kiểm tra CSRF
$csrfToken = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['csrf_toggle_homestay']) ||
    !hash_equals($_SESSION['csrf_toggle_homestay'], $csrfToken)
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

    // Kiểm tra homestay thuộc chủ đang đăng nhập
    $stmt = $conn->prepare("
        SELECT id, status
        FROM homestays
        WHERE id = ? AND owner_id = ?
    ");

    $stmt->execute([$homestayId, $ownerId]);

    $homestay = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$homestay) {
        header('Location: homestay-cua-toi.php?error=not_found');
        exit;
    }

    // Chỉ cho phép bật/tắt homestay đã được duyệt
    if (
        $homestay['status'] !== 'approved' &&
        $homestay['status'] !== 'inactive'
    ) {
        header('Location: homestay-cua-toi.php?error=invalid_status');
        exit;
    }

    // Chuyển đổi trạng thái
    if ($homestay['status'] === 'approved') {
        $newStatus = 'inactive';
    } else {
        $newStatus = 'approved';
    }

    // Cập nhật database
    $stmt = $conn->prepare("
        UPDATE homestays
        SET status = ?
        WHERE id = ? AND owner_id = ?
    ");

    $stmt->execute([
        $newStatus,
        $homestayId,
        $ownerId
    ]);

    // Chuyển về trang quản lý
    if ($newStatus === 'inactive') {
        header('Location: homestay-cua-toi.php?deactivated=1');
    } else {
        header('Location: homestay-cua-toi.php?activated=1');
    }

    exit;

} catch (Throwable $e) {

    error_log('Toggle homestay error: ' . $e->getMessage());

    header('Location: homestay-cua-toi.php?error=toggle_failed');
    exit;
}