<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

if ($_SESSION['role'] !== 'owner') {
    header('Location: ../index.php');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$success = '';

// Xử lý xóa phòng
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_room'])) {

    $roomId = (int) ($_POST['room_id'] ?? 0);
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $errors[] = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } else {
        // Kiểm tra phòng có thuộc homestay của chủ này không
        $stmt = $conn->prepare("
            SELECT r.id, r.homestay_id
            FROM rooms r
            JOIN homestays h ON r.homestay_id = h.id
            WHERE r.id = :room_id
              AND h.owner_id = :owner_id
        ");

        $stmt->execute([
            'room_id' => $roomId,
            'owner_id' => $ownerId
        ]);

        $roomToDelete = $stmt->fetch();

        if (!$roomToDelete) {
            $errors[] = 'Phòng không tồn tại hoặc bạn không có quyền xóa.';
        } else {
            // Không xóa phòng đã từng có đơn đặt
            $stmt = $conn->prepare("
                SELECT COUNT(*)
                FROM bookings
                WHERE room_id = :room_id
            ");
            $stmt->execute(['room_id' => $roomId]);

            $bookingCount = (int) $stmt->fetchColumn();

            if ($bookingCount > 0) {
                $errors[] = 'Không thể xóa phòng vì phòng đã có lịch sử đặt phòng. Bạn nên giữ lại để bảo toàn dữ liệu.';
            } else {
                try {
                    // Lấy danh sách ảnh trước khi xóa
                    $stmt = $conn->prepare("
    SELECT image_url
    FROM room_images
    WHERE room_id = :room_id
      AND image_url IS NOT NULL
");
                    $stmt->execute(['room_id' => $roomId]);
                    $images = $stmt->fetchAll();

                    $conn->beginTransaction();

                    // Xóa dữ liệu ảnh trong database
                    $stmt = $conn->prepare("
                        DELETE FROM room_images
                        WHERE room_id = :room_id
                    ");
                    $stmt->execute(['room_id' => $roomId]);

                    // Xóa phòng
                    $stmt = $conn->prepare("
                        DELETE FROM rooms
                        WHERE id = :room_id
                    ");
                    $stmt->execute(['room_id' => $roomId]);

                    $conn->commit();

                    // Xóa file ảnh trên máy chủ
                    $uploadDir = realpath(__DIR__ . '/../uploads/rooms');

                    if ($uploadDir !== false) {
                        foreach ($images as $image) {
                            $fileName = basename($image['image_url']);
                            $filePath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

                            if (is_file($filePath)) {
                                unlink($filePath);
                            }
                        }
                    }

                    $success = 'Đã xóa phòng thành công!';

                } catch (Throwable $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }

                    $errors[] = 'Không thể xóa phòng: ' . $e->getMessage();
                }
            }
        }
    }
}

// Lấy danh sách homestay của chủ
$stmt = $conn->prepare("
    SELECT id, name
    FROM homestays
    WHERE owner_id = :owner_id
    ORDER BY id DESC
");
$stmt->execute(['owner_id' => $ownerId]);
$homestays = $stmt->fetchAll();

// Xác định homestay đang xem
$homestayId = (int) ($_GET['homestay_id'] ?? $_POST['homestay_id'] ?? 0);

if ($homestayId > 0) {
    $stmt = $conn->prepare("
        SELECT *
        FROM homestays
        WHERE id = :id AND owner_id = :owner_id
    ");

    $stmt->execute([
        'id' => $homestayId,
        'owner_id' => $ownerId
    ]);

    $selectedHomestay = $stmt->fetch();

    if (!$selectedHomestay) {
        die('Homestay không tồn tại hoặc bạn không có quyền truy cập.');
    }
} else {
    $selectedHomestay = $homestays[0] ?? null;
    $homestayId = $selectedHomestay ? (int) $selectedHomestay['id'] : 0;
}

// Lấy danh sách phòng
$rooms = [];

if ($homestayId > 0) {
    $stmt = $conn->prepare("
        SELECT *
        FROM rooms
        WHERE homestay_id = :homestay_id
        ORDER BY id DESC
    ");

    $stmt->execute(['homestay_id' => $homestayId]);
$rooms = $stmt->fetchAll();

// Lấy ảnh đầu tiên của từng phòng
$stmtRoomImage = $conn->prepare("
    SELECT id, image_url, (image_data IS NOT NULL) AS has_image_data
    FROM room_images
    WHERE room_id = ?
    ORDER BY id ASC
    LIMIT 1
");

foreach ($rooms as &$room) {
    $stmtRoomImage->execute([(int) $room['id']]);
    $room['cover_image'] = $stmtRoomImage->fetch(PDO::FETCH_ASSOC) ?: null;
}
unset($room);
}

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <h2 class="fw-bold">Quản lý phòng</h2>
            <p class="text-muted mb-0">
                Quản lý các phòng trong homestay của bạn.
            </p>
        </div>

        <?php if ($selectedHomestay): ?>
            <a href="them-phong.php?homestay_id=<?= $homestayId ?>"
               class="btn btn-primary">
                + Thêm phòng mới
            </a>
        <?php endif; ?>
    </div>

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

    <?php if (count($homestays) === 0): ?>

        <div class="alert alert-info">
            Bạn chưa có homestay nào.
            <a href="them-homestay.php">Thêm homestay tại đây</a>.
        </div>

    <?php else: ?>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <label class="form-label fw-semibold">Chọn homestay</label>

                <select class="form-select"
                        onchange="window.location.href='quan-ly-phong.php?homestay_id=' + this.value">

                    <?php foreach ($homestays as $home): ?>
                        <option
                            value="<?= (int) $home['id'] ?>"
                            <?= (int) $home['id'] === $homestayId ? 'selected' : '' ?>>
                            <?= htmlspecialchars($home['name']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>
        </div>

        <h5 class="fw-bold mb-3">
            Danh sách phòng:
            <?= htmlspecialchars($selectedHomestay['name']) ?>
        </h5>

        <?php if (count($rooms) > 0): ?>

            <div class="row g-4">

                <?php foreach ($rooms as $room): ?>

                    <div class="col-md-6 col-lg-4">
                        <div class="card h-100 shadow-sm border-0">
                            <div class="card-body">

    <?php if (!empty($room['cover_image']['has_image_data'])): ?>
        <img
            src="../room-image.php?id=<?= (int) $room['cover_image']['id'] ?>"
            alt="Ảnh phòng"
            class="img-fluid rounded mb-3"
            style="width: 100%; height: 190px; object-fit: cover;"
        >
    <?php elseif (!empty($room['cover_image']['image_url'])): ?>
        <img
            src="../<?= htmlspecialchars($room['cover_image']['image_url']) ?>"
            alt="Ảnh phòng"
            class="img-fluid rounded mb-3"
            style="width: 100%; height: 190px; object-fit: cover;"
        >
    <?php else: ?>
        <div class="bg-light rounded mb-3 d-flex align-items-center justify-content-center"
             style="height: 190px;">
            <span class="text-muted">Chưa có ảnh phòng</span>
        </div>
    <?php endif; ?>

                                <h5 class="fw-bold">
                                    <?= htmlspecialchars($room['name']) ?>
                                </h5>

                                <p class="text-muted">
                                    <?= htmlspecialchars($room['description'] ?? '') ?>
                                </p>

                                <p class="mb-2">
                                    <strong>Giá:</strong>
                                    <?= number_format((float) $room['price'], 0, ',', '.') ?>đ / đêm
                                </p>

                                <p class="mb-2">
                                    <strong>Sức chứa:</strong>
                                    <?= (int) $room['capacity'] ?> người
                                </p>

                                <p class="mb-2">
                                    <strong>Diện tích:</strong>
                                    <?= htmlspecialchars((string) $room['area']) ?> m²
                                </p>

                                <p>
                                    <strong>Số lượng:</strong>
                                    <?= (int) $room['quantity'] ?> phòng
                                </p>

                                <div class="d-flex gap-2 flex-wrap">

                                    <a href="sua-phong.php?id=<?= (int) $room['id'] ?>"
                                       class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-pencil"></i>
                                        Sửa phòng
                                    </a>
                                    <a href="quan-ly-voucher.php?room_id=<?= (int) $room['id'] ?>"
   class="btn btn-outline-success btn-sm">
    <i class="bi bi-ticket-perforated"></i>
    Quản lý voucher
</a>

                                    <form method="POST"
                                          onsubmit="return confirm('Ông có chắc chắn muốn xóa phòng này không? Thao tác này không thể hoàn tác!');">

                                        <input type="hidden"
                                               name="room_id"
                                               value="<?= (int) $room['id'] ?>">

                                        <input type="hidden"
                                               name="homestay_id"
                                               value="<?= $homestayId ?>">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                        <button type="submit"
                                                name="delete_room"
                                                value="1"
                                                class="btn btn-outline-danger btn-sm">
                                            <i class="bi bi-trash"></i>
                                            Xóa phòng
                                        </button>

                                    </form>

                                </div>

                            </div>
                        </div>
                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="text-center bg-light rounded p-5">
                <h5>Homestay này chưa có phòng nào</h5>
                <p class="text-muted">Hãy thêm phòng đầu tiên của bạn.</p>

                <a href="them-phong.php?homestay_id=<?= $homestayId ?>"
                   class="btn btn-primary">
                    Thêm phòng ngay
                </a>
            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
