<?php
$rootPrefix = '';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/inc/config.php';

$userId = (int) ($_SESSION['user_id'] ?? 0);
$laKhachHang = $userId > 0 && ($_SESSION['role'] ?? '') === 'customer';

// Tạo CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Lấy danh sách homestay khách đã yêu thích
$dsYeuThich = [];

if ($laKhachHang) {
    $stmt = $conn->prepare("
        SELECT homestay_id
        FROM favorites
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);

    $dsYeuThich = array_map(
        'intval',
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );
}
// XỬ LÝ THÊM / BỎ YÊU THÍCH
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['favorite_action'])) {

    if (!$laKhachHang) {
        header('Location: dang-nhap.php');
        exit;
    }

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        die('Yêu cầu không hợp lệ.');
    }

    $homestayId = (int) ($_POST['homestay_id'] ?? 0);
    $action = $_POST['favorite_action'];

    // Chỉ cho phép yêu thích homestay đã được duyệt
    $stmt = $conn->prepare("
        SELECT id
        FROM homestays
        WHERE id = ? AND status = 'approved'
    ");
    $stmt->execute([$homestayId]);

    if ($stmt->fetch()) {

        if ($action === 'add') {
            $stmt = $conn->prepare("
                INSERT IGNORE INTO favorites (user_id, homestay_id)
                VALUES (?, ?)
            ");
            $stmt->execute([$userId, $homestayId]);

        } elseif ($action === 'remove') {
            $stmt = $conn->prepare("
                DELETE FROM favorites
                WHERE user_id = ? AND homestay_id = ?
            ");
            $stmt->execute([$userId, $homestayId]);
        }
    }

    header('Location: index.php');
    exit;
}
// Truy vấn homestay nổi bật
$sqlHomestay = "
    SELECT
        h.id,
        h.name,
        h.address,
        h.province,
        h.district,
        h.description,
h.image_url,
(h.image_data IS NOT NULL) AS has_image_data,
u.full_name AS owner_name,

        (SELECT COUNT(*)
         FROM rooms r
         WHERE r.homestay_id = h.id
           AND r.status = 'available') AS total_rooms,

        (SELECT MIN(r.price)
         FROM rooms r
         WHERE r.homestay_id = h.id
           AND r.status = 'available') AS min_price,

        (SELECT COUNT(*)
         FROM reviews rv
         WHERE rv.homestay_id = h.id) AS total_reviews,

        (SELECT AVG(rv.rating)
         FROM reviews rv
         WHERE rv.homestay_id = h.id) AS average_rating

    FROM homestays h
    INNER JOIN users u ON h.owner_id = u.id
    WHERE h.status = 'approved'
";

$stmt = $conn->prepare($sqlHomestay . "
    ORDER BY average_rating DESC, h.id DESC
    LIMIT 4
");
$stmt->execute();
$homestayNoiBat = $stmt->fetchAll();

// Truy vấn homestay mới nhất
$stmt = $conn->prepare($sqlHomestay . "
    ORDER BY h.id DESC
    LIMIT 8
");
$stmt->execute();
$homestayMoiNhat = $stmt->fetchAll();

require_once __DIR__ . '/inc/header.php';
?>

<!-- BANNER GIỚI THIỆU -->
<section class="hero-section">
    <div class="container">
        <div class="row">
            <div class="col-lg-8">

                <span class="badge bg-warning text-dark mb-3 p-2">
                    Khám phá và trải nghiệm
                </span>

                <h1 class="mb-3">
                    Tìm nơi nghỉ dưỡng
                    <br>hoàn hảo cho bạn
                </h1>

                <p class="mb-4">
                    Khám phá hàng ngàn homestay tuyệt đẹp
                    và đặt phòng dễ dàng chỉ với vài thao tác.
                </p>

                <!-- FORM TÌM KIẾM -->
                <div class="search-box">

                    
<form action="tim-kiem.php" method="GET">
    <div class="row g-3">

        <!-- ĐỊA ĐIỂM -->
        <div class="col-lg-4 col-md-6">
            <label class="form-label">
                <i class="bi bi-geo-alt"></i>
                Bạn muốn đi đâu?
            </label>

            <input
                type="text"
                name="location"
                class="form-control"
                placeholder="Nhập địa điểm..."
            >
        </div>

        <!-- NGÀY NHẬN PHÒNG -->
        <div class="col-lg-3 col-md-6">
            <label class="form-label">
                <i class="bi bi-calendar-check"></i>
                Ngày nhận phòng
            </label>

            <input
                type="date"
                name="check_in"
                class="form-control"
                min="<?= date('Y-m-d') ?>"
            >
        </div>

        <!-- NGÀY TRẢ PHÒNG -->
        <div class="col-lg-3 col-md-6">
            <label class="form-label">
                <i class="bi bi-calendar-x"></i>
                Ngày trả phòng
            </label>

            <input
                type="date"
                name="check_out"
                class="form-control"
                min="<?= date('Y-m-d') ?>"
            >
        </div>

        <!-- NÚT CHỌN GIÁ -->
        <div class="col-12">
            <label class="form-label fw-bold">
                Khoảng giá mỗi đêm
            </label>

            <button type="button"
                    class="btn btn-outline-primary w-100 text-start"
                    data-bs-toggle="modal"
                    data-bs-target="#priceModal">

                <i class="bi bi-sliders me-2"></i>
                <span id="priceSummary">Chọn khoảng giá</span>
            </button>
        </div>

        <!-- CHỌN SỐ KHÁCH -->
        <div class="col-12">
            <select name="guests" class="form-select">
                <option value="1">1 khách</option>
                <option value="2" selected>2 khách</option>
                <option value="3">3 khách</option>
                <option value="4">4 khách</option>
                <option value="5">5 khách</option>
                <option value="6">6 khách</option>
                <option value="7">7 khách</option>
                <option value="8">8+ khách</option>
            </select>
        </div>

        <!-- NÚT TÌM KIẾM -->
        <div class="col-12">
            <button type="submit"
                    class="btn btn-primary w-100">
                <i class="bi bi-search me-2"></i>
                Tìm kiếm homestay
            </button>
        </div>

    </div>

    <!-- MODAL LỌC GIÁ -->
    <div class="modal fade" id="priceModal"
         tabindex="-1" aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        Lọc theo giá
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal">
                    </button>
                </div>

                <div class="modal-body p-4">

                    <div class="border rounded-4 p-3">

                        <h6 class="fw-bold">
                            Phạm vi giá
                            <i class="bi bi-check-circle-fill text-success"></i>
                        </h6>

                        <small class="text-muted">
                            Mỗi phòng, mỗi đêm
                        </small>

                        <div class="d-flex justify-content-between mt-3">
                            <strong id="minPriceText">100.000đ</strong>
                            <strong id="maxPriceText">100.000.000đ</strong>
                        </div>

                        <div class="price-range-slider mt-3">
                            <div class="price-range-track"></div>

                            <div class="price-range-fill"
                                 id="priceRangeFill"></div>

                            <input type="range"
                                   id="minPrice"
                                   name="min_price"
                                   min="100000"
                                   max="100000000"
                                   step="100000"
                                   value="100000">

                            <input type="range"
                                   id="maxPrice"
                                   name="max_price"
                                   min="100000"
                                   max="100000000"
                                   step="100000"
                                   value="100000000">
                        </div>

                        <div class="d-flex justify-content-between mt-2">
                            <small>100.000đ</small>
                            <small>100.000.000đ</small>
                        </div>

                    </div>

                </div>

                <div class="modal-footer justify-content-between">

                    <button type="button"
                            class="btn btn-outline-secondary"
                            id="resetPriceRange">
                        Đặt lại
                    </button>

                    <button type="button"
                            class="btn btn-primary px-4"
                            data-bs-dismiss="modal">
                        Xem kết quả
                    </button>

                </div>

            </div>
        </div>
    </div>

</form>


                </div>
            </div>
        </div>
    </div>
</section>


<!-- ĐIỂM ĐẾN NỔI BẬT -->
<section class="container py-5">

    <div class="mb-4">
        <h2 class="section-title">Điểm đến nổi bật</h2>
        <p class="section-description">
            Khám phá những địa điểm du lịch được yêu thích.
        </p>
    </div>

    <div class="row g-4">

        <div class="col-lg-3 col-md-6">
            <a href="tim-kiem.php?location=Đà Lạt">
                <div class="destination-card">
                    <img
                        src="https://images.unsplash.com/photo-1519681393784-d120267933ba?w=600"
                        alt="Đà Lạt"
                    >
                    <div class="destination-name">Đà Lạt</div>
                </div>
            </a>
        </div>

        <div class="col-lg-3 col-md-6">
            <a href="tim-kiem.php?location=Đà Nẵng">
                <div class="destination-card">
                    <img
                        src="https://images.unsplash.com/photo-1559592413-7cec4d0cae2b?w=600"
                        alt="Đà Nẵng"
                    >
                    <div class="destination-name">Đà Nẵng</div>
                </div>
            </a>
        </div>

        <div class="col-lg-3 col-md-6">
            <a href="tim-kiem.php?location=Phú Quốc">
                <div class="destination-card">
                    <img
                        src="https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=600"
                        alt="Phú Quốc"
                    >
                    <div class="destination-name">Phú Quốc</div>
                </div>
            </a>
        </div>

        <div class="col-lg-3 col-md-6">
            <a href="tim-kiem.php?location=Vũng Tàu">
                <div class="destination-card">
                    <img
                        src="https://images.unsplash.com/photo-1507525428034-b723cf961d3e?w=600"
                        alt="Vũng Tàu"
                    >
                    <div class="destination-name">Vũng Tàu</div>
                </div>
            </a>
        </div>

    </div>
</section>



<!-- HOMESTAY NỔI BẬT -->
<section class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="section-title">Homestay nổi bật</h2>
            <p class="section-description mb-0">
                Những địa điểm lưu trú được khách hàng đánh giá cao.
            </p>
        </div>

        <a href="tim-kiem.php" class="btn btn-outline-primary">
            Xem tất cả
            <i class="bi bi-arrow-right"></i>
        </a>
    </div>

    <?php if ($homestayNoiBat): ?>

        <div class="row g-4">

            <?php foreach ($homestayNoiBat as $home): ?>

                <div class="col-lg-3 col-md-6">

                    <div class="card homestay-card h-100 border-0 shadow-sm overflow-hidden">

                        <div class="position-relative">

    <?php if (!empty($home['has_image_data'])): ?>

    <img
        src="homestay-image.php?id=<?= (int) $home['id'] ?>"
        alt="<?= htmlspecialchars($home['name']) ?>"
        style="height:220px;width:100%;object-fit:cover;"
    >

<?php elseif (!empty($home['image_url'])): ?>

    <img
        src="<?= htmlspecialchars($home['image_url']) ?>"
        alt="<?= htmlspecialchars($home['name']) ?>"
        style="height:220px;width:100%;object-fit:cover;"
    >

<?php else: ?>

        <div class="bg-light d-flex align-items-center justify-content-center"
             style="height:220px;">
            <i class="bi bi-house display-1 text-secondary"></i>
        </div>

    <?php endif; ?>

    <?php $daYeuThich = in_array((int)$home['id'], $dsYeuThich, true); ?>

    <?php if ($laKhachHang): ?>

        <form method="POST" action="index.php"
              class="position-absolute top-0 end-0 m-3">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <input type="hidden" name="homestay_id"
                   value="<?= (int)$home['id'] ?>">

            <input type="hidden" name="favorite_action"
                   value="<?= $daYeuThich ? 'remove' : 'add' ?>">

            <button type="submit"
                    class="btn btn-light rounded-circle shadow"
                    style="width:42px;height:42px;">

                <i class="bi <?= $daYeuThich ? 'bi-heart-fill text-danger' : 'bi-heart text-secondary' ?>"
                   style="font-size:20px;"></i>

            </button>
        </form>

    <?php else: ?>

        <a href="dang-nhap.php"
           class="btn btn-light rounded-circle shadow position-absolute top-0 end-0 m-3"
           style="width:42px;height:42px;display:flex;align-items:center;justify-content:center;">

            <i class="bi bi-heart text-secondary"
               style="font-size:20px;"></i>

        </a>

    <?php endif; ?>

</div>

                        <div class="card-body">

                            <h5 class="fw-bold">
                                <?= htmlspecialchars($home['name']) ?>
                            </h5>

                            <p class="homestay-location">
                                <i class="bi bi-geo-alt"></i>
                                <?= htmlspecialchars($home['district'] ?? '') ?>,
                                <?= htmlspecialchars($home['province'] ?? '') ?>
                            </p>

                            <p class="text-muted small">

                                <?php if ((int)$home['total_reviews'] > 0): ?>

                                    <i class="bi bi-star-fill text-warning"></i>
                                    <?= number_format((float)$home['average_rating'], 1) ?>

                                    · <?= (int)$home['total_reviews'] ?> đánh giá

                                <?php else: ?>

                                    <i class="bi bi-star text-warning"></i>
                                    Chưa có đánh giá

                                <?php endif; ?>

                            </p>

                            <p class="small text-muted">
                                <i class="bi bi-door-open"></i>
                                <?= (int)$home['total_rooms'] ?> loại phòng khả dụng
                            </p>

                            <?php if ($home['min_price'] !== null): ?>

                                <div class="homestay-price">
                                    <?= number_format((float)$home['min_price'], 0, ',', '.') ?>đ
                                    <small class="text-muted fs-6">/đêm</small>
                                </div>

                            <?php else: ?>

                                <p class="text-muted small">
                                    Chưa có phòng khả dụng
                                </p>

                            <?php endif; ?>

                            <a href="homestay.php?id=<?= (int)$home['id'] ?>"
                               class="btn btn-primary w-100 mt-3">
                                Khám phá homestay
                                <i class="bi bi-arrow-right ms-1"></i>
                            </a>

                        </div>
                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="alert alert-info rounded-4">
            Hiện chưa có homestay nào được duyệt.
        </div>

    <?php endif; ?>

</section>


<!-- HOMESTAY MỚI NHẤT -->
<section class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>
            <h2 class="section-title">Khám phá homestay mới</h2>

            <p class="section-description mb-0">
                Những homestay mới được cập nhật trên hệ thống.
            </p>
        </div>

        <a href="tim-kiem.php" class="btn btn-outline-primary">
            Khám phá thêm
            <i class="bi bi-arrow-right"></i>
        </a>

    </div>

    <?php if ($homestayMoiNhat): ?>

        <div class="row g-4">

            <?php foreach ($homestayMoiNhat as $home): ?>

                <div class="col-lg-3 col-md-6">

                    <div class="card homestay-card h-100 border-0 shadow-sm overflow-hidden">

                        <div class="position-relative">

    <?php if (!empty($home['has_image_data'])): ?>

    <img
        src="homestay-image.php?id=<?= (int) $home['id'] ?>"
        alt="<?= htmlspecialchars($home['name']) ?>"
        style="height:220px;width:100%;object-fit:cover;"
    >

<?php elseif (!empty($home['image_url'])): ?>

    <img
        src="<?= htmlspecialchars($home['image_url']) ?>"
        alt="<?= htmlspecialchars($home['name']) ?>"
        style="height:220px;width:100%;object-fit:cover;"
    >

<?php else: ?>

        <div class="bg-light d-flex align-items-center justify-content-center"
             style="height:220px;">
            <i class="bi bi-house display-1 text-secondary"></i>
        </div>

    <?php endif; ?>

    <?php $daYeuThich = in_array((int)$home['id'], $dsYeuThich, true); ?>

    <?php if ($laKhachHang): ?>

        <form method="POST" action="index.php"
              class="position-absolute top-0 end-0 m-3">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <input type="hidden" name="homestay_id"
                   value="<?= (int)$home['id'] ?>">

            <input type="hidden" name="favorite_action"
                   value="<?= $daYeuThich ? 'remove' : 'add' ?>">

            <button type="submit"
                    class="btn btn-light rounded-circle shadow"
                    style="width:42px;height:42px;">

                <i class="bi <?= $daYeuThich ? 'bi-heart-fill text-danger' : 'bi-heart text-secondary' ?>"
                   style="font-size:20px;"></i>

            </button>
        </form>

    <?php else: ?>

        <a href="dang-nhap.php"
           class="btn btn-light rounded-circle shadow position-absolute top-0 end-0 m-3"
           style="width:42px;height:42px;display:flex;align-items:center;justify-content:center;">

            <i class="bi bi-heart text-secondary"
               style="font-size:20px;"></i>

        </a>

    <?php endif; ?>

</div>

                        <div class="card-body">

                            <h5 class="fw-bold">
                                <?= htmlspecialchars($home['name']) ?>
                            </h5>

                            <p class="homestay-location">
                                <i class="bi bi-geo-alt"></i>
                                <?= htmlspecialchars($home['province'] ?? '') ?>
                            </p>

                            <p class="small text-muted">
                                <i class="bi bi-person-circle"></i>
                                <?= htmlspecialchars($home['owner_name']) ?>
                            </p>

                            <?php if ($home['min_price'] !== null): ?>

                                <h5 class="text-primary fw-bold">
                                    <?= number_format((float)$home['min_price'], 0, ',', '.') ?>đ
                                    <small class="text-muted fs-6 fw-normal">/đêm</small>
                                </h5>

                            <?php else: ?>

                                <p class="text-muted small">
                                    Chưa có phòng khả dụng
                                </p>

                            <?php endif; ?>

                            <a href="homestay.php?id=<?= (int)$home['id'] ?>"
                               class="btn btn-outline-primary w-100 mt-3">
                                Xem homestay
                                <i class="bi bi-arrow-right ms-1"></i>
                            </a>


                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="alert alert-info rounded-4">
            Chưa có homestay mới để khám phá.
        </div>

    <?php endif; ?>

</section>



<!-- KHU VỰC CHỦ HOMESTAY -->
<section class="container py-5">

    <div class="p-4 p-md-5 rounded-4 text-white"
         style="background: linear-gradient(120deg, #123b6d, #2878b9);">

        <div class="row align-items-center">

            <div class="col-lg-8">
                <h2 class="fw-bold mb-3">
                    Bạn có homestay muốn cho thuê?
                </h2>

                <p class="mb-0">
                    Đăng ký trở thành đối tác của Booking Homestay
                    để giới thiệu nơi lưu trú của bạn đến nhiều khách hàng hơn.
                </p>
            </div>

            <div class="col-lg-4 text-lg-end mt-4 mt-lg-0">
                <a href="chu-homestay/dang-nhap.php"
                   class="btn btn-warning btn-lg fw-bold">
                    Trở thành chủ homestay
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>

        </div>
    </div>

</section>


<?php
require_once __DIR__ . '/inc/footer.php';
?>
