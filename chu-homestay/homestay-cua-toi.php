<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

// Chỉ chủ homestay mới được truy cập
if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}
// CSRF token cho chức năng bật/tắt homestay
if (empty($_SESSION['csrf_toggle_homestay'])) {
    $_SESSION['csrf_toggle_homestay'] = bin2hex(random_bytes(32));
}
// Tạo CSRF token bảo vệ chức năng xóa homestay
if (empty($_SESSION['csrf_xoa_homestay'])) {
    $_SESSION['csrf_xoa_homestay'] = bin2hex(random_bytes(32));
}

$ownerId = (int) $_SESSION['user_id'];

// Lấy danh sách homestay của chủ đang đăng nhập
$sql = "
    SELECT 
        h.*,
        COUNT(r.id) AS total_rooms
    FROM homestays h
    LEFT JOIN rooms r ON h.id = r.homestay_id
    WHERE h.owner_id = :owner_id
    GROUP BY h.id
    ORDER BY h.id DESC
";

$stmt = $conn->prepare($sql);
$stmt->execute(['owner_id' => $ownerId]);
$homestays = $stmt->fetchAll();

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold">Homestay của tôi</h2>
            <p class="text-muted">Quản lý những homestay bạn đã đăng.</p>
        </div>

                <div class="d-flex gap-2 flex-wrap">

            <a href="../homestay-cua-chu.php?owner_id=<?= $ownerId ?>"
               class="btn btn-outline-success">
                <i class="bi bi-eye me-1"></i>
                Xem trang công khai
            </a>

            <a href="them-homestay.php" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1"></i>
                Thêm homestay
            </a>

        </div>
        </div>
    <?php if (isset($_GET['deactivated'])): ?>

    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle me-2"></i>
        Homestay đã tạm ngừng hoạt động.
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>

<?php elseif (isset($_GET['activated'])): ?>

    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle me-2"></i>
        Homestay đã hoạt động trở lại!
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>

<?php elseif (isset($_GET['deleted'])): ?>

    <div class="alert alert-success alert-dismissible fade show">
        Xóa homestay thành công!
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>

<?php elseif (($_GET['error'] ?? '') === 'has_bookings'): ?>

    <div class="alert alert-warning">
        Không thể xóa homestay vì đã có lịch sử đặt phòng.
    </div>

<?php elseif (($_GET['error'] ?? '') === 'not_found'): ?>

    <div class="alert alert-danger">
        Homestay không tồn tại hoặc bạn không có quyền thao tác.
    </div>

<?php elseif (($_GET['error'] ?? '') === 'csrf'): ?>

    <div class="alert alert-danger">
        Yêu cầu không hợp lệ. Vui lòng tải lại trang.
    </div>

<?php elseif (($_GET['error'] ?? '') === 'delete_failed'): ?>

    <div class="alert alert-danger">
        Có lỗi xảy ra khi xóa homestay.
    </div>

<?php elseif (($_GET['error'] ?? '') === 'toggle_failed'): ?>

    <div class="alert alert-danger">
        Có lỗi xảy ra khi thay đổi trạng thái homestay.
    </div>

<?php elseif (($_GET['error'] ?? '') === 'invalid_status'): ?>

    <div class="alert alert-warning">
        Homestay chưa được duyệt nên không thể bật/tắt hoạt động.
    </div>

<?php elseif (($_GET['error'] ?? '') === 'invalid'): ?>

    <div class="alert alert-danger">
        Yêu cầu không hợp lệ.
    </div>

<?php endif; ?>

    <?php if (count($homestays) > 0): ?>

        <div class="row g-4">
            <?php foreach ($homestays as $home): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-body">

                            <h5 class="fw-bold">
                                <?= htmlspecialchars($home['name']) ?>
                            </h5>

                            <p class="text-muted mb-2">
                                <?= htmlspecialchars($home['address']) ?>
                            </p>

                            <p>
                                <strong>Số phòng:</strong>
                                <?= (int) $home['total_rooms'] ?>
                            </p>

                            <p>
                                <strong>Trạng thái:</strong>

                                <?php if ($home['status'] === 'approved'): ?>

    <span class="badge bg-success">Đang hoạt động</span>

<?php elseif ($home['status'] === 'inactive'): ?>

    <span class="badge bg-secondary">Ngừng hoạt động</span>

<?php elseif ($home['status'] === 'rejected'): ?>

    <span class="badge bg-danger">Bị từ chối</span>

<?php else: ?>

    <span class="badge bg-warning text-dark">Chờ duyệt</span>

<?php endif; ?>
                            </p>

                            <div class="d-flex gap-2 flex-wrap mt-2">

    <a href="quan-ly-phong.php?homestay_id=<?= (int) $home['id'] ?>"
       class="btn btn-outline-primary btn-sm">
        <i class="bi bi-door-open me-1"></i>
        Quản lý phòng
    </a>

    <a href="sua-homestay.php?id=<?= (int) $home['id'] ?>"
       class="btn btn-warning btn-sm">
        <i class="bi bi-pencil me-1"></i>
        Sửa homestay
    </a>
    <?php if ($home['status'] === 'approved' || $home['status'] === 'inactive'): ?>

    <form method="POST" action="toggle-homestay.php">

        <input type="hidden"
               name="homestay_id"
               value="<?= (int) $home['id'] ?>">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_toggle_homestay'], ENT_QUOTES, 'UTF-8') ?>">

        <?php if ($home['status'] === 'approved'): ?>

            <button type="submit"
                    class="btn btn-outline-secondary btn-sm"
                    onclick="return confirm('Bạn muốn tạm ngừng kinh doanh homestay này?');">
                <i class="bi bi-pause-circle me-1"></i>
                Ngừng hoạt động
            </button>

        <?php else: ?>

            <button type="submit"
                    class="btn btn-outline-success btn-sm"
                    onclick="return confirm('Bạn muốn mở hoạt động lại homestay này?');">
                <i class="bi bi-play-circle me-1"></i>
                Mở hoạt động
            </button>

        <?php endif; ?>

    </form>

<?php endif; ?>

        <form method="POST"
          action="xoa-homestay.php"
          onsubmit="return confirm('Bạn có chắc chắn muốn xóa homestay này không? Hành động này không thể hoàn tác!');">

        <input type="hidden"
               name="homestay_id"
               value="<?= (int) $home['id'] ?>">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_xoa_homestay'], ENT_QUOTES, 'UTF-8') ?>">

        <button type="submit" class="btn btn-danger btn-sm">
            <i class="bi bi-trash me-1"></i>
            Xóa
        </button>

    </form>

</div>

                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

    <?php else: ?>

        <div class="text-center py-5 bg-light rounded">
            <h5>Bạn chưa đăng homestay nào</h5>
            <p class="text-muted">Hãy thêm homestay đầu tiên của bạn nhé!</p>

            <a href="them-homestay.php" class="btn btn-primary">
                Thêm homestay ngay
            </a>
        </div>

    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
