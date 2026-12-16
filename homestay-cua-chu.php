<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPrefix = '';
require_once __DIR__ . '/inc/config.php';

$ownerId = (int)($_GET['owner_id'] ?? 0);

if ($ownerId <= 0) {
    die('Chủ homestay không hợp lệ.');
}

// Lấy thông tin chủ homestay
$stmt = $conn->prepare("
    SELECT id, full_name, avatar
    FROM users
    WHERE id = ?
      AND role = 'owner'
    LIMIT 1
");
$stmt->execute([$ownerId]);
$owner = $stmt->fetch();

if (!$owner) {
    die('Không tìm thấy chủ homestay.');
}

// Lấy tất cả homestay đã được duyệt của chủ
$stmt = $conn->prepare("
    SELECT
        h.id,
        h.name,
        h.description,
        h.address,
        h.province,
        h.district,
        h.image_url,
        COUNT(DISTINCT r.id) AS total_rooms,
        MIN(r.price) AS min_price,
        COUNT(DISTINCT rv.id) AS total_reviews,
        AVG(rv.rating) AS average_rating
    FROM homestays h
    LEFT JOIN rooms r
        ON r.homestay_id = h.id
       AND r.status = 'available'
    LEFT JOIN reviews rv
        ON rv.homestay_id = h.id
    WHERE h.owner_id = ?
      AND h.status = 'approved'
    GROUP BY h.id
    ORDER BY h.id DESC
");

$stmt->execute([$ownerId]);
$homestays = $stmt->fetchAll();

require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <a href="javascript:history.back()"
       class="btn btn-outline-secondary mb-4">
        <i class="bi bi-arrow-left"></i> Quay lại
    </a>

    <!-- THÔNG TIN CHỦ -->
    <div class="bg-light rounded-4 p-4 mb-5">

        <div class="d-flex align-items-center gap-3">

            <?php if (!empty($owner['avatar'])): ?>
                <img
                    src="<?= htmlspecialchars($owner['avatar']) ?>"
                    alt="Ảnh đại diện"
                    class="rounded-circle"
                    style="width:80px;height:80px;object-fit:cover;"
                >
            <?php else: ?>
                <div class="rounded-circle bg-primary text-white
                            d-flex align-items-center justify-content-center"
                     style="width:80px;height:80px;">
                    <i class="bi bi-person-fill fs-1"></i>
                </div>
            <?php endif; ?>

            <div>
                <h3 class="fw-bold mb-1">
                    <?= htmlspecialchars($owner['full_name']) ?>
                </h3>

                <p class="text-muted mb-0">
                    <i class="bi bi-house-door"></i>
                    <?= count($homestays) ?> homestay đang hoạt động
                </p>
            </div>

        </div>

    </div>

    <h3 class="fw-bold mb-2">
        Tất cả homestay
    </h3>

    <p class="text-muted mb-4">
        Khám phá những homestay do chủ này quản lý.
    </p>

    <?php if ($homestays): ?>

        <div class="row g-4">

            <?php foreach ($homestays as $home): ?>

                <div class="col-md-6 col-lg-4">

                    <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">

                        <?php if (!empty($home['image_url'])): ?>

                            <img
                                src="<?= htmlspecialchars($home['image_url']) ?>"
                                class="card-img-top"
                                alt="<?= htmlspecialchars($home['name']) ?>"
                                style="height:230px;object-fit:cover;"
                            >

                        <?php else: ?>

                            <div class="bg-light d-flex align-items-center
                                        justify-content-center"
                                 style="height:230px;">
                                <i class="bi bi-house display-1 text-secondary"></i>
                            </div>

                        <?php endif; ?>

                        <div class="card-body p-4">

                            <h5 class="fw-bold mb-2">
                                <?= htmlspecialchars($home['name']) ?>
                            </h5>

                            <p class="text-muted small mb-2">
                                <i class="bi bi-geo-alt text-danger"></i>
                                <?= htmlspecialchars($home['address']) ?>,
                                <?= htmlspecialchars($home['province']) ?>
                            </p>

                            <div class="mb-3">

                                <?php if ((int)$home['total_reviews'] > 0): ?>

                                    <span class="text-warning">
                                        <i class="bi bi-star-fill"></i>
                                        <?= number_format((float)$home['average_rating'], 1) ?>
                                    </span>

                                    <small class="text-muted">
                                        (<?= (int)$home['total_reviews'] ?> đánh giá)
                                    </small>

                                <?php else: ?>

                                    <small class="text-muted">
                                        Chưa có đánh giá
                                    </small>

                                <?php endif; ?>

                            </div>

                            <p class="small text-muted">
                                <i class="bi bi-door-open"></i>
                                <?= (int)$home['total_rooms'] ?> loại phòng khả dụng
                            </p>

                            <?php if ($home['min_price'] !== null): ?>
                                <h5 class="text-primary fw-bold">
                                    Từ <?= number_format((float)$home['min_price'], 0, ',', '.') ?>đ
                                    <small class="text-muted fw-normal fs-6">
                                        / đêm
                                    </small>
                                </h5>
                            <?php else: ?>
                                <p class="text-muted small">
                                    Hiện chưa có phòng khả dụng.
                                </p>
                            <?php endif; ?>

                            <a href="homestay.php?id=<?= (int)$home['id'] ?>"
                               class="btn btn-primary w-100 mt-2">
                                Xem homestay
                                <i class="bi bi-arrow-right ms-1"></i>
                            </a>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="text-center py-5">
            <i class="bi bi-house-x display-1 text-secondary"></i>
            <h5 class="fw-bold mt-3">
                Chủ homestay chưa có homestay nào được duyệt.
            </h5>
        </div>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/inc/footer.php'; ?>
