<?php
$rootPrefix = '';
require_once __DIR__ . '/inc/config.php';

$homestayId = (int) ($_GET['homestay_id'] ?? 0);

if ($homestayId <= 0) {
    die('Homestay không hợp lệ.');
}

// Lấy thông tin Homestay
$stmt = $conn->prepare("
    SELECT
        h.*,
        u.full_name AS owner_name,
        (SELECT COUNT(*) FROM reviews rv WHERE rv.homestay_id = h.id) AS total_reviews,
        (SELECT AVG(rv.rating) FROM reviews rv WHERE rv.homestay_id = h.id) AS average_rating
    FROM homestays h
    INNER JOIN users u ON h.owner_id = u.id
    WHERE h.id = ?
      AND h.status = 'approved'
    LIMIT 1
");

$stmt->execute([$homestayId]);
$homestay = $stmt->fetch();

if (!$homestay) {
    die('Không tìm thấy Homestay.');
}

// Lấy tất cả phòng đang mở bán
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
    ORDER BY r.price ASC
");

$stmt->execute([$homestayId]);
$rooms = $stmt->fetchAll();

require_once __DIR__ . '/inc/header.php';

$homestayImage = !empty($homestay['image_data'])
    ? 'homestay-image.php?id=' . (int) $homestay['id']
    : (!empty($homestay['image_url'])
        ? $homestay['image_url']
        : 'https://images.unsplash.com/photo-1449158743715-0a90ebb6d2d8?w=1000');
?>

<div class="container py-5">

    <a href="tim-kiem.php" class="btn btn-outline-secondary mb-4">
        <i class="bi bi-arrow-left"></i> Quay lại tìm kiếm
    </a>

    <div class="row g-4">

        <div class="col-lg-8">

            <!-- ẢNH HOMESTAY -->
            <img
                src="<?= htmlspecialchars($homestayImage) ?>"
                alt="<?= htmlspecialchars($homestay['name']) ?>"
                class="img-fluid w-100 rounded-4 mb-4"
                style="max-height:450px;object-fit:cover;"
            >

            <!-- TÊN VÀ ĐỊA CHỈ -->
            <h2 class="fw-bold">
                <?= htmlspecialchars($homestay['name']) ?>
            </h2>

            <p class="text-muted">
                <i class="bi bi-geo-alt"></i>
                <?= htmlspecialchars($homestay['address'] ?? '') ?>,
                <?= htmlspecialchars($homestay['district'] ?? '') ?>,
                <?= htmlspecialchars($homestay['province'] ?? '') ?>
            </p>

            <!-- ĐÁNH GIÁ -->
            <div class="mb-3">

                <?php if ((int)$homestay['total_reviews'] > 0): ?>

                    <span class="text-warning">
                        <i class="bi bi-star-fill"></i>
                    </span>

                    <strong>
                        <?= number_format((float)$homestay['average_rating'], 1) ?>
                    </strong>

                    <small class="text-muted">
                        (<?= (int)$homestay['total_reviews'] ?> đánh giá)
                    </small>

                <?php else: ?>

                    <span class="text-muted">Chưa có đánh giá</span>

                <?php endif; ?>

            </div>

            <hr>

            <!-- MÔ TẢ -->
            <h4 class="fw-bold mb-3">Giới thiệu Homestay</h4>

            <p>
                <?= nl2br(htmlspecialchars($homestay['description'] ?? 'Chưa có mô tả.')) ?>
            </p>

            <!-- BẢN ĐỒ -->
            <?php if (!empty($homestay['latitude']) && !empty($homestay['longitude'])): ?>

                <h4 class="fw-bold mt-4 mb-3">
                    <i class="bi bi-map"></i> Vị trí Homestay
                </h4>

                <iframe
                    src="https://maps.google.com/maps?q=<?= (float)$homestay['latitude'] ?>,<?= (float)$homestay['longitude'] ?>&z=15&output=embed"
                    width="100%"
                    height="350"
                    style="border:0;border-radius:15px;"
                    loading="lazy"
                    title="Bản đồ Homestay">
                </iframe>

            <?php endif; ?>

            <hr class="my-4">

            <!-- DANH SÁCH PHÒNG -->
            <h3 class="fw-bold mb-4">
                Các phòng tại Homestay
                <span class="badge bg-primary">
                    <?= count($rooms) ?>
                </span>
            </h3>

            <?php if (!empty($rooms)): ?>

                <?php foreach ($rooms as $room): ?>

                   <?php
if (!empty($room['has_room_image_data'])) {
    $roomImage = 'room-image.php?id=' . (int) $room['room_image_id'];
} elseif (!empty($room['room_image'])) {
    $roomImage = $room['room_image'];
} else {
    $roomImage = $homestayImage;
}
?>

<div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">

    <div class="row g-0">

        <!-- ẢNH PHÒNG -->
        <div class="col-md-5">

            <img
                src="<?= htmlspecialchars($roomImage) ?>"
                alt="<?= htmlspecialchars($room['name']) ?>"
                class="w-100 h-100"
                style="min-height:230px;object-fit:cover;"
            >
                            </div>

                            <!-- THÔNG TIN PHÒNG -->
                            <div class="col-md-7">

                                <div class="card-body p-4">

                                    <h5 class="fw-bold">
                                        <?= htmlspecialchars($room['name']) ?>
                                    </h5>

                                    <p class="text-muted">
                                        <?= nl2br(htmlspecialchars($room['description'] ?? '')) ?>
                                    </p>

                                    <div class="d-flex flex-wrap gap-3 mb-3">

                                        <span>
                                            <i class="bi bi-people"></i>
                                            <?= (int)$room['capacity'] ?> khách
                                        </span>

                                        <span>
                                            <i class="bi bi-door-open"></i>
                                            <?= (int)$room['quantity'] ?> phòng
                                        </span>

                                        <?php if (!empty($room['area'])): ?>
                                            <span>
                                                <i class="bi bi-rulers"></i>
                                                <?= htmlspecialchars((string)$room['area']) ?> m²
                                            </span>
                                        <?php endif; ?>

                                    </div>

                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                                        <strong class="fs-5 text-danger">
                                            <?= number_format((float)$room['price'], 0, ',', '.') ?>đ
                                            <small class="text-muted fs-6">/đêm</small>
                                        </strong>

                                        <a
                                            href="chi-tiet.php?room_id=<?= (int)$room['id'] ?>"
                                            class="btn btn-primary"
                                        >
                                            Chọn phòng
                                        </a>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="alert alert-info">
                    Homestay hiện chưa có phòng nào đang mở bán.
                </div>

            <?php endif; ?>

        </div>

        <!-- CHỦ HOMESTAY -->
        <div class="col-lg-4">

            <div class="card border-0 shadow-sm rounded-4">

                <div class="card-body p-4">

                    <h5 class="fw-bold mb-3">
                        <i class="bi bi-person-circle text-primary"></i>
                        Chủ Homestay
                    </h5>

                    <a
    href="chat.php?homestay_id=<?= (int)$homestay['id'] ?>"
    class="btn btn-primary w-100 mb-2"
>
    <i class="bi bi-chat-dots"></i>
    Nhắn tin với chủ Homestay
</a>

                    <a
                        href="homestay-cua-chu.php?owner_id=<?= (int)$homestay['owner_id'] ?>"
                        class="btn btn-outline-primary w-100"
                    >
                        Xem các Homestay của chủ này
                    </a>

                </div>

            </div>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/inc/footer.php'; ?>