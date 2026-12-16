<?php
session_start();

require_once __DIR__ . '/inc/config.php';

// Chỉ khách hàng mới được sử dụng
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

// Xử lý thêm hoặc xóa yêu thích
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $loi = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $homestayId = (int) ($_POST['homestay_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if ($homestayId <= 0) {
            $loi = 'Homestay không hợp lệ.';
        } elseif ($action === 'add') {
            $check = $conn->prepare(
                "SELECT id FROM homestays WHERE id = ? AND status = 'approved'"
            );
            $check->execute([$homestayId]);

            if ($check->fetch()) {
                $stmt = $conn->prepare(
                    "INSERT IGNORE INTO favorites (user_id, homestay_id)
                     VALUES (?, ?)"
                );
                $stmt->execute([$userId, $homestayId]);
                $thongBao = 'Đã thêm homestay vào danh sách yêu thích.';
            } else {
                $loi = 'Homestay không tồn tại hoặc chưa được duyệt.';
            }
        } elseif ($action === 'remove') {
            $stmt = $conn->prepare(
                "DELETE FROM favorites
                 WHERE user_id = ? AND homestay_id = ?"
            );
            $stmt->execute([$userId, $homestayId]);
            $thongBao = 'Đã xóa homestay khỏi danh sách yêu thích.';
        }
    }
}

// Lấy danh sách homestay yêu thích
$stmt = $conn->prepare("
    SELECT
        h.id,
        h.name,
        h.address,
        h.province,
        h.district,
        h.image_url,
(h.image_data IS NOT NULL) AS has_image_data,
(
    SELECT MIN(r.price)
            FROM rooms r
            WHERE r.homestay_id = h.id
              AND r.status = 'available'
        ) AS min_price,
        (
            SELECT r.id
            FROM rooms r
            WHERE r.homestay_id = h.id
              AND r.status = 'available'
            ORDER BY r.price ASC
            LIMIT 1
        ) AS room_id,
        (
    SELECT ri.id
    FROM rooms r
    JOIN room_images ri ON ri.room_id = r.id
    WHERE r.homestay_id = h.id
      AND r.status = 'available'
    ORDER BY r.id ASC, ri.id ASC
    LIMIT 1
) AS room_image_id,
(
    SELECT ri.image_url
    FROM rooms r
    JOIN room_images ri ON ri.room_id = r.id
    WHERE r.homestay_id = h.id
      AND r.status = 'available'
    ORDER BY r.id ASC, ri.id ASC
    LIMIT 1
) AS room_image,
(
    SELECT ri.image_data IS NOT NULL
    FROM rooms r
    JOIN room_images ri ON ri.room_id = r.id
    WHERE r.homestay_id = h.id
      AND r.status = 'available'
    ORDER BY r.id ASC, ri.id ASC
    LIMIT 1
) AS has_room_image_data
    FROM favorites f
    JOIN homestays h ON h.id = f.homestay_id
    WHERE f.user_id = ?
      AND h.status = 'approved'
    ORDER BY h.id DESC
");

$stmt->execute([$userId]);
$danhSach = $stmt->fetchAll();

$rootPrefix = '';
require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <div class="mb-4">
        <h2 class="fw-bold">
            <i class="bi bi-heart-fill text-danger"></i>
            Homestay yêu thích
        </h2>
        <p class="text-muted">
            Những homestay ông đã lưu để xem lại sau.
        </p>
    </div>

    <?php if ($thongBao): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($thongBao) ?>
        </div>
    <?php endif; ?>

    <?php if ($loi): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($loi) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($danhSach)): ?>

        <div class="text-center bg-light rounded-4 p-5">
            <i class="bi bi-heart display-1 text-secondary"></i>
            <h4 class="mt-3">Chưa có homestay yêu thích</h4>
            <p class="text-muted">
                Hãy tìm kiếm và lưu những homestay ông thích nhé!
            </p>
            <a href="tim-kiem.php" class="btn btn-primary">
                <i class="bi bi-search"></i>
                Tìm homestay
            </a>
        </div>

    <?php else: ?>

        <div class="row g-4">

            <?php foreach ($danhSach as $item): ?>

                <?php
if (!empty($item['has_image_data'])) {
    $anhHienThi = 'homestay-image.php?id=' . (int) $item['id'];
} elseif (!empty($item['image_url'])) {
    $anhHienThi = $item['image_url'];
} elseif (!empty($item['has_room_image_data'])) {
    $anhHienThi = 'room-image.php?id=' . (int) $item['room_image_id'];
} elseif (!empty($item['room_image'])) {
    $anhHienThi = $item['room_image'];
} else {
    $anhHienThi = 'https://placehold.co/600x400?text=Homestay';
}
?>

                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 border-0 shadow-sm">

                        <img
                            src="<?= htmlspecialchars($anhHienThi) ?>"
                            class="card-img-top"
                            alt="<?= htmlspecialchars($item['name']) ?>"
                            style="height:220px; object-fit:cover;"
                        >

                        <div class="card-body">

                            <h5 class="fw-bold">
                                <?= htmlspecialchars($item['name']) ?>
                            </h5>

                            <p class="text-muted mb-2">
                                <i class="bi bi-geo-alt"></i>
                                <?= htmlspecialchars($item['address']) ?>,
                                <?= htmlspecialchars($item['district']) ?>,
                                <?= htmlspecialchars($item['province']) ?>
                            </p>

                            <?php if ($item['min_price'] !== null): ?>
                                <p class="text-primary fw-bold">
                                    Từ
                                    <?= number_format($item['min_price'], 0, ',', '.') ?>
                                    đ / đêm
                                </p>
                            <?php else: ?>
                                <p class="text-muted">
                                    Hiện chưa có phòng khả dụng.
                                </p>
                            <?php endif; ?>

                            <div class="d-flex gap-2">

                                <?php if (!empty($item['room_id'])): ?>
                                    <a
                                        href="chi-tiet.php?room_id=<?= (int) $item['room_id'] ?>"
                                        class="btn btn-primary flex-grow-1"
                                    >
                                        Xem chi tiết
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-secondary flex-grow-1" disabled>
                                        Chưa có phòng
                                    </button>
                                <?php endif; ?>

                                <form method="POST"
                                      onsubmit="return confirm('Ông muốn xóa homestay này khỏi yêu thích?');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                    <input type="hidden" name="homestay_id"
                                           value="<?= (int) $item['id'] ?>">

                                    <input type="hidden" name="action" value="remove">

                                    <button type="submit"
                                            class="btn btn-outline-danger"
                                            title="Xóa yêu thích">
                                        <i class="bi bi-heartbreak"></i>
                                    </button>
                                </form>

                            </div>
                        </div>
                    </div>
                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/inc/footer.php'; ?>