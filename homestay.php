<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPrefix = '';
require_once __DIR__ . '/inc/config.php';

$homestayId = (int)($_GET['id'] ?? 0);

if ($homestayId <= 0) {
    die('Homestay không hợp lệ.');
}

// Lấy thông tin homestay và chủ sở hữu
$stmt = $conn->prepare("
    SELECT
        h.*,
        u.full_name AS owner_name,
        u.id AS owner_id
    FROM homestays h
    INNER JOIN users u ON h.owner_id = u.id
    WHERE h.id = ?
      AND h.status = 'approved'
    LIMIT 1
");
$stmt->execute([$homestayId]);
$homestay = $stmt->fetch();

if (!$homestay) {
    die('Không tìm thấy homestay.');
}

// Lấy các phòng đang khả dụng
$stmt = $conn->prepare("
    SELECT
        r.*,
        (
            SELECT ri.id
            FROM room_images ri
            WHERE ri.room_id = r.id
            ORDER BY ri.id ASC
            LIMIT 1
        ) AS room_image_id,
        (
            SELECT ri.image_url
            FROM room_images ri
            WHERE ri.room_id = r.id
            ORDER BY ri.id ASC
            LIMIT 1
        ) AS room_image,
        (
            SELECT ri.image_data IS NOT NULL
            FROM room_images ri
            WHERE ri.room_id = r.id
            ORDER BY ri.id ASC
            LIMIT 1
        ) AS has_room_image_data
    FROM rooms r
    WHERE r.homestay_id = ?
      AND r.status = 'available'
    ORDER BY r.id DESC
");
$stmt->execute([$homestayId]);
$rooms = $stmt->fetchAll();

require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <a href="homestay-cua-chu.php?owner_id=<?= (int)$homestay['owner_id'] ?>"
       class="btn btn-outline-secondary mb-4">
        <i class="bi bi-arrow-left"></i>
        Quay lại các homestay của chủ
    </a>

    <!-- THÔNG TIN HOMESTAY -->
    <div class="row g-4 mb-5">

        <div class="col-lg-6">

            <?php if (!empty($homestay['image_data'])): ?>
    <img
        src="homestay-image.php?id=<?= (int) $homestay['id'] ?>"
        alt="<?= htmlspecialchars($homestay['name']) ?>"
        class="img-fluid w-100 rounded-4 shadow-sm"
        style="height:350px;object-fit:cover;"
    >
<?php elseif (!empty($homestay['image_url'])): ?>

                <img
                    src="<?= htmlspecialchars($homestay['image_url']) ?>"
                    alt="<?= htmlspecialchars($homestay['name']) ?>"
                    class="img-fluid w-100 rounded-4 shadow-sm"
                    style="height:350px;object-fit:cover;"
                >

            <?php else: ?>

                <div class="bg-light rounded-4 d-flex align-items-center
                            justify-content-center"
                     style="height:350px;">
                    <i class="bi bi-house display-1 text-secondary"></i>
                </div>

            <?php endif; ?>

        </div>

        <div class="col-lg-6">

            <h2 class="fw-bold">
                <?= htmlspecialchars($homestay['name']) ?>
            </h2>

            <p class="text-muted">
                <i class="bi bi-geo-alt text-danger"></i>
                <?= htmlspecialchars($homestay['address']) ?>,
                <?= htmlspecialchars($homestay['district'] ?? '') ?>,
                <?= htmlspecialchars($homestay['province'] ?? '') ?>
            </p>

            <p>
                <?= nl2br(htmlspecialchars(
                    $homestay['description'] ?? 'Chưa có mô tả.'
                )) ?>
            </p>

            <hr>

            <p class="mb-2">
                <i class="bi bi-person-circle text-primary me-2"></i>
                Chủ homestay:
                <strong><?= htmlspecialchars($homestay['owner_name']) ?></strong>
            </p>

            <a href="homestay-cua-chu.php?owner_id=<?= (int)$homestay['owner_id'] ?>"
               class="btn btn-outline-primary btn-sm mt-2">
                <i class="bi bi-houses me-1"></i>
                Xem các homestay khác của chủ
            </a>

        </div>

    </div>

    <hr class="mb-4">

    <!-- DANH SÁCH PHÒNG -->
    <h3 class="fw-bold mb-2">
        Các phòng tại <?= htmlspecialchars($homestay['name']) ?>
    </h3>

    <p class="text-muted mb-4">
        Lựa chọn loại phòng phù hợp với nhu cầu của bạn.
    </p>

    <?php if ($rooms): ?>

        <div class="row g-4">

            <?php foreach ($rooms as $room): ?>

                <div class="col-md-6 col-lg-4">

                    <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">

<?php if (!empty($room['has_room_image_data'])): ?>

    <img
        src="room-image.php?id=<?= (int) $room['room_image_id'] ?>"
        class="card-img-top"
        alt="<?= htmlspecialchars($room['name']) ?>"
        style="height:220px;object-fit:cover;"
    >

<?php elseif (!empty($room['room_image'])): ?>

    <img
        src="<?= htmlspecialchars($room['room_image']) ?>"
        class="card-img-top"
        alt="<?= htmlspecialchars($room['name']) ?>"
        style="height:220px;object-fit:cover;"
    >

<?php elseif (!empty($homestay['image_data'])): ?>

    <img
        src="homestay-image.php?id=<?= (int) $homestay['id'] ?>"
        class="card-img-top"
        alt="<?= htmlspecialchars($homestay['name']) ?>"
        style="height:220px;object-fit:cover;"
    >

<?php elseif (!empty($homestay['image_url'])): ?>

    <img
        src="<?= htmlspecialchars($homestay['image_url']) ?>"
        class="card-img-top"
        alt="<?= htmlspecialchars($homestay['name']) ?>"
        style="height:220px;object-fit:cover;"
    >

<?php else: ?>

                            <div class="bg-light d-flex align-items-center
                                        justify-content-center"
                                 style="height:220px;">
                                <i class="bi bi-door-closed display-1 text-secondary"></i>
                            </div>

                        <?php endif; ?>

                        <div class="card-body p-4">

                            <h5 class="fw-bold">
                                <?= htmlspecialchars($room['name']) ?>
                            </h5>

                            <p class="text-muted small">
                                <?= nl2br(htmlspecialchars(
                                    $room['description'] ?? 'Chưa có mô tả.'
                                )) ?>
                            </p>

                            <div class="small text-muted mb-3">
                                <span class="me-3">
                                    <i class="bi bi-people"></i>
                                    <?= (int)$room['capacity'] ?> khách
                                </span>

                                <span>
                                    <i class="bi bi-door-open"></i>
                                    <?= (int)$room['quantity'] ?> phòng
                                </span>
                            </div>

                            <h5 class="text-primary fw-bold">
                                <?= number_format((float)$room['price'], 0, ',', '.') ?>đ
                                <small class="text-muted fw-normal fs-6">
                                    / đêm
                                </small>
                            </h5>

                            <a href="chi-tiet.php?room_id=<?= (int)$room['id'] ?>"
                               class="btn btn-primary w-100 mt-2">
                                Xem chi tiết phòng
                                <i class="bi bi-arrow-right ms-1"></i>
                            </a>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="alert alert-info rounded-4">
            Homestay hiện chưa có phòng khả dụng.
        </div>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/inc/footer.php'; ?>
