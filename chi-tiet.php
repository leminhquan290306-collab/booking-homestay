<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPrefix = '';
require_once __DIR__ . '/inc/config.php';

$roomId = (int) ($_GET['room_id'] ?? 0);

if ($roomId <= 0) {
    die('Phòng không hợp lệ.');
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$laKhachHang = $userId > 0 && ($_SESSION['role'] ?? '') === 'customer';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Lấy thông tin phòng và homestay
$stmt = $conn->prepare("
    SELECT
        r.*,
        h.id AS homestay_id,
        h.name AS homestay_name,
        h.description AS homestay_description,
                h.address,
        h.province,
        h.district,
        h.latitude,
        h.longitude,
        h.owner_id,
        u.full_name AS owner_name
    FROM rooms r
    INNER JOIN homestays h ON r.homestay_id = h.id
    INNER JOIN users u ON h.owner_id = u.id
    WHERE r.id = :room_id
      AND h.status = 'approved'
      AND r.status = 'available'
    LIMIT 1
");

$stmt->execute(['room_id' => $roomId]);
$room = $stmt->fetch();

if (!$room) {
    die('Không tìm thấy phòng hoặc phòng hiện không khả dụng.');
}

$homestayId = (int) $room['homestay_id'];

// Xử lý thêm hoặc bỏ yêu thích
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['favorite_action'])) {

    if (!$laKhachHang) {
        header('Location: dang-nhap.php');
        exit;
    }

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        die('Phiên làm việc không hợp lệ. Vui lòng tải lại trang.');
    }

    $action = $_POST['favorite_action'];

    if ($action === 'add') {
        $stmt = $conn->prepare("
            INSERT IGNORE INTO favorites (user_id, homestay_id)
            VALUES (?, ?)
        ");
        $stmt->execute([$userId, $homestayId]);

        header("Location: chi-tiet.php?room_id=$roomId&favorite=added");
        exit;
    }

    if ($action === 'remove') {
        $stmt = $conn->prepare("
            DELETE FROM favorites
            WHERE user_id = ? AND homestay_id = ?
        ");
        $stmt->execute([$userId, $homestayId]);

        header("Location: chi-tiet.php?room_id=$roomId&favorite=removed");
        exit;
    }
}

// Kiểm tra homestay đã được yêu thích chưa
$daYeuThich = false;

if ($laKhachHang) {
    $stmt = $conn->prepare("
        SELECT homestay_id
        FROM favorites
        WHERE user_id = ? AND homestay_id = ?
    ");
    $stmt->execute([$userId, $homestayId]);

    $daYeuThich = (bool) $stmt->fetch();
}

// Lấy danh sách ảnh phòng
$stmt = $conn->prepare("
    SELECT
        id,
        image_url,
        (image_data IS NOT NULL) AS has_image_data
    FROM room_images
    WHERE room_id = :room_id
    ORDER BY id ASC
");

$stmt->execute(['room_id' => $roomId]);
$images = $stmt->fetchAll();

// Lấy tiện nghi
$stmt = $conn->prepare("
    SELECT a.name
    FROM room_amenities ra
    INNER JOIN amenities a ON ra.amenity_id = a.id
    WHERE ra.room_id = :room_id
");

$stmt->execute(['room_id' => $roomId]);
$amenities = $stmt->fetchAll();
// Lấy điểm đánh giá trung bình của homestay
$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_reviews,
        AVG(rating) AS average_rating
    FROM reviews
    WHERE homestay_id = ?
");

$stmt->execute([$homestayId]);
$ratingInfo = $stmt->fetch();


// Lấy danh sách đánh giá và phản hồi của chủ homestay
$stmt = $conn->prepare("
    SELECT
        rv.id,
        rv.rating,
        rv.comment,
        rv.owner_reply,
        rv.replied_at,
        u.full_name
    FROM reviews rv
    JOIN users u ON rv.user_id = u.id
    WHERE rv.homestay_id = ?
    ORDER BY rv.id DESC
");

$stmt->execute([$homestayId]);
$reviews = $stmt->fetchAll();

require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <a href="tim-kiem.php" class="btn btn-outline-secondary mb-4">
        <i class="bi bi-arrow-left"></i> Quay lại tìm kiếm
    </a>

    <?php if (($_GET['favorite'] ?? '') === 'added'): ?>
        <div class="alert alert-success">
            <i class="bi bi-heart-fill"></i>
            Đã thêm homestay vào danh sách yêu thích!
            <a href="yeu-thich.php" class="alert-link">Xem danh sách</a>
        </div>
    <?php elseif (($_GET['favorite'] ?? '') === 'removed'): ?>
        <div class="alert alert-info">
            Đã bỏ homestay khỏi danh sách yêu thích.
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- THÔNG TIN VÀ HÌNH ẢNH -->
        <div class="col-lg-8">

            <h2 class="fw-bold mb-2">
                <?= htmlspecialchars($room['homestay_name']) ?>
            </h2>

            <p class="text-muted">
                <i class="bi bi-geo-alt"></i>
                <?= htmlspecialchars($room['address']) ?>,
                <?= htmlspecialchars($room['district'] ?? '') ?>,
                <?= htmlspecialchars($room['province'] ?? '') ?>
            </p>
            <?php if (!empty($room['latitude']) && !empty($room['longitude'])): ?>

    <?php
        $mapLat = (float) $room['latitude'];
        $mapLon = (float) $room['longitude'];

        $bbox = implode(',', [
            $mapLon - 0.005,
            $mapLat - 0.005,
            $mapLon + 0.005,
            $mapLat + 0.005
        ]);

        $mapUrl = "https://www.openstreetmap.org/export/embed.html?bbox={$bbox}&layer=mapnik&marker={$mapLat},{$mapLon}";
        $mapLink = "https://www.openstreetmap.org/?mlat={$mapLat}&mlon={$mapLon}#map=16/{$mapLat}/{$mapLon}";
    ?>

    <div class="mb-4">
        <h5 class="fw-bold mb-3">
            <i class="bi bi-map"></i> Vị trí Homestay
        </h5>

        <iframe
            src="https://maps.google.com/maps?q=<?= $mapLat ?>,<?= $mapLon ?>&z=15&output=embed"
            width="100%"
            height="350"
            style="border: 0; border-radius: 15px;"
            loading="lazy"
            title="Bản đồ vị trí Homestay">
        </iframe>

        <div class="mt-2">
            <a href="<?= htmlspecialchars($mapLink) ?>"
               target="_blank"
               rel="noopener noreferrer"
               class="btn btn-outline-primary btn-sm">
                <i class="bi bi-box-arrow-up-right"></i>
                Xem bản đồ lớn
            </a>
        </div>
    </div>

<?php endif; ?>

            <div class="row g-3 mb-4">

                <?php if ($images): ?>

                    <?php foreach ($images as $image): ?>
    <div class="col-md-6">

        <?php if (!empty($image['has_image_data'])): ?>

            <img
                src="room-image.php?id=<?= (int) $image['id'] ?>"
                alt="Ảnh phòng"
                class="img-fluid rounded-4 w-100"
                style="height:260px; object-fit:cover;"
            >

        <?php elseif (!empty($image['image_url'])): ?>

            <img
                src="<?= htmlspecialchars($image['image_url']) ?>"
                alt="Ảnh phòng"
                class="img-fluid rounded-4 w-100"
                style="height:260px; object-fit:cover;"
            >

        <?php endif; ?>

    </div>
<?php endforeach; ?>

                <?php else: ?>

                    <div class="col-12">
                        <div class="bg-light rounded-4 p-5 text-center">
                            <i class="bi bi-house display-1 text-secondary"></i>
                            <p class="text-muted mb-0 mt-2">
                                Phòng chưa có hình ảnh.
                            </p>
                        </div>
                    </div>

                <?php endif; ?>

            </div>

            <h3 class="fw-bold mb-3">
                <?= htmlspecialchars($room['name']) ?>
            </h3>

            <p class="text-muted">
                <?= nl2br(htmlspecialchars($room['description'] ?? 'Chưa có mô tả.')) ?>
            </p>

            <hr>

            <h5 class="fw-bold mb-3">Thông tin phòng</h5>

            <div class="row g-3 mb-4">

                <div class="col-md-4">
                    <div class="border rounded-3 p-3">
                        <i class="bi bi-people fs-4 text-primary"></i>
                        <p class="mb-1 text-muted">Sức chứa</p>
                        <strong><?= (int)$room['capacity'] ?> người</strong>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="border rounded-3 p-3">
                        <i class="bi bi-rulers fs-4 text-primary"></i>
                        <p class="mb-1 text-muted">Diện tích</p>
                        <strong><?= htmlspecialchars((string)$room['area']) ?> m²</strong>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="border rounded-3 p-3">
                        <i class="bi bi-door-open fs-4 text-primary"></i>
                        <p class="mb-1 text-muted">Số lượng</p>
                        <strong><?= (int)$room['quantity'] ?> phòng</strong>
                    </div>
                </div>

            </div>

            <hr>

            <h5 class="fw-bold mb-3">Tiện nghi</h5>

            <?php if ($amenities): ?>

                <div class="row g-3">

                    <?php foreach ($amenities as $amenity): ?>
                        <div class="col-md-4">
                            <i class="bi bi-check-circle-fill text-success me-2"></i>
                            <?= htmlspecialchars($amenity['name']) ?>
                        </div>
                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <p class="text-muted">Chưa cập nhật tiện nghi.</p>

            <?php endif; ?>

            <hr>
            <hr>

<!-- ĐÁNH GIÁ CỦA KHÁCH HÀNG -->
<h5 class="fw-bold mb-3">
    <i class="bi bi-star-fill text-warning"></i>
    Đánh giá từ khách hàng
</h5>

<div class="bg-light rounded-4 p-4 mb-4">

    <?php if ((int)$ratingInfo['total_reviews'] > 0): ?>

        <div class="d-flex align-items-center gap-3">

            <h1 class="fw-bold text-primary mb-0">
                <?= number_format((float)$ratingInfo['average_rating'], 1) ?>
            </h1>

            <div>
                <div class="text-warning fs-5">
                    <?php
                    $diem = (int) round((float)$ratingInfo['average_rating']);
                    for ($i = 1; $i <= 5; $i++):
                    ?>
                        <i class="bi <?= $i <= $diem ? 'bi-star-fill' : 'bi-star' ?>"></i>
                    <?php endfor; ?>
                </div>

                <small class="text-muted">
                    <?= (int)$ratingInfo['total_reviews'] ?> lượt đánh giá
                </small>
            </div>

        </div>

    <?php else: ?>

        <p class="text-muted mb-0">
            Homestay chưa có đánh giá nào.
        </p>

    <?php endif; ?>

</div>

<?php if (!empty($reviews)): ?>

    <?php foreach ($reviews as $review): ?>

        <div class="border-bottom py-3">

            <!-- ĐÁNH GIÁ CỦA KHÁCH -->
            <div class="d-flex justify-content-between flex-wrap">

                <strong>
                    <i class="bi bi-person-circle me-2"></i>
                    <?= htmlspecialchars($review['full_name']) ?>
                </strong>

                <div class="text-warning">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <i class="bi <?= $i <= (int)$review['rating']
                            ? 'bi-star-fill'
                            : 'bi-star' ?>"></i>
                    <?php endfor; ?>
                </div>

            </div>

            <p class="text-muted mt-2 mb-0">
                <?= nl2br(htmlspecialchars(
                    $review['comment'] ?: 'Khách không để lại nhận xét.'
                )) ?>
            </p>

            <!-- PHẢN HỒI CỦA CHỦ HOMESTAY -->
            <?php if (!empty($review['owner_reply'])): ?>

                <div class="bg-light border-start border-4 border-success rounded p-3 mt-3">

                    <strong class="text-success">
                        <i class="bi bi-reply-fill"></i>
                        Chủ homestay phản hồi
                    </strong>

                    <p class="mb-1 mt-2">
                        <?= nl2br(htmlspecialchars($review['owner_reply'])) ?>
                    </p>

                    <?php if (!empty($review['replied_at'])): ?>
                        <small class="text-muted">
                            <i class="bi bi-clock"></i>
                            <?= date(
                                'd/m/Y H:i',
                                strtotime($review['replied_at'])
                            ) ?>
                        </small>
                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

<?php endif; ?>


                        <div class="card border-0 bg-light rounded-4 p-4 mt-4">

                <h5 class="fw-bold mb-3">
                    <i class="bi bi-person-circle text-primary me-2"></i>
                    Thông tin chủ homestay
                </h5>

                <p class="mb-3 fw-semibold">
                    <?= htmlspecialchars($room['owner_name']) ?>
                </p>

                <a href="homestay-cua-chu.php?owner_id=<?= (int)$room['owner_id'] ?>"
                   class="btn btn-outline-primary w-100">
                    <i class="bi bi-house-door me-2"></i>
                    Xem tất cả homestay của chủ này
                </a>

            </div>

        </div>

        <!-- KHUNG ĐẶT PHÒNG -->
        <div class="col-lg-4">

            <div class="card border-0 shadow-sm rounded-4 sticky-top"
                 style="top:100px;">

                <div class="card-body p-4">

                    <p class="text-muted mb-1">Giá phòng mỗi đêm</p>

                    <h3 class="text-primary fw-bold">
                        <?= number_format((float)$room['price'], 0, ',', '.') ?>đ
                    </h3>

                    <p class="text-muted">
                        Sức chứa tối đa <?= (int)$room['capacity'] ?> khách
                    </p>

                    <hr>

                    <a href="dat-phong.php?room_id=<?= $roomId ?>"
                       class="btn btn-primary w-100 py-3 fw-bold">
                        <i class="bi bi-calendar-check me-2"></i>
                        Đặt phòng ngay
                    </a>

                    <!-- NÚT YÊU THÍCH -->
                    <form method="POST" class="mt-3">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                        <?php if ($laKhachHang && $daYeuThich): ?>

                            <input type="hidden" name="favorite_action" value="remove">

                            <button type="submit"
                                    class="btn btn-outline-danger w-100 py-2">
                                <i class="bi bi-heart-fill me-2"></i>
                                Bỏ khỏi yêu thích
                            </button>

                        <?php else: ?>

                            <input type="hidden" name="favorite_action" value="add">

                            <button type="submit"
                                    class="btn btn-outline-danger w-100 py-2">
                                <i class="bi bi-heart me-2"></i>
                                Thêm vào yêu thích
                            </button>

                        <?php endif; ?>

                    </form>

                    <p class="small text-muted text-center mt-3 mb-0">
                        Gửi yêu cầu đặt phòng với chủ homestay.
                    </p>

                </div>

            </div>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/inc/footer.php'; ?>