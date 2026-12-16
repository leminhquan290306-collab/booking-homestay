<?php
$rootPrefix = '';
require_once __DIR__ . '/inc/config.php';

$location = trim($_GET['location'] ?? '');
$checkIn = $_GET['check_in'] ?? '';
$checkOut = $_GET['check_out'] ?? '';
$guests = max(1, (int)($_GET['guests'] ?? 2));
// Lọc theo đánh giá sao
$minRating = (float)($_GET['min_rating'] ?? 0);

if (!in_array($minRating, [0.0, 3.0, 4.0, 4.5], true)) {
    $minRating = 0.0;
}
// Sắp xếp kết quả tìm kiếm
$sort = $_GET['sort'] ?? 'newest';

$validSorts = [
    'newest',
    'rating_asc',
    'rating_desc',
    'price_asc',
    'price_desc'
];

if (!in_array($sort, $validSorts, true)) {
    $sort = 'newest';
}
// Nhận tiện nghi khách muốn lọc
$stmtAmenities = $conn->query("SELECT id, name FROM amenities ORDER BY id");
$amenities = $stmtAmenities->fetchAll(PDO::FETCH_ASSOC);

$selectedAmenities = array_map(
    'intval',
    $_GET['amenities'] ?? []
);

$validAmenityIds = array_column($amenities, 'id');

$selectedAmenities = array_values(
    array_intersect($selectedAmenities, $validAmenityIds)
);

// Nhận khoảng giá
$minPrice = max(100000, min(100000000, (int)($_GET['min_price'] ?? 100000)));
$maxPrice = max(100000, min(100000000, (int)($_GET['max_price'] ?? 100000000)));

if ($minPrice > $maxPrice) {
    [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
}

$loi = '';
$homestays = [];

$coNgay = ($checkIn !== '' || $checkOut !== '');

if ($coNgay) {
    $ngayNhan = DateTime::createFromFormat('Y-m-d', $checkIn);
    $ngayTra = DateTime::createFromFormat('Y-m-d', $checkOut);

    if (
        !$ngayNhan || !$ngayTra ||
        $ngayNhan->format('Y-m-d') !== $checkIn ||
        $ngayTra->format('Y-m-d') !== $checkOut ||
        $checkOut <= $checkIn
    ) {
        $loi = 'Ngày nhận phòng và ngày trả phòng không hợp lệ.';
    }
}

if ($loi === '') {

        $sql = "
        SELECT
            h.id AS homestay_id,
            h.name AS homestay_name,
            h.image_url AS homestay_image,
(h.image_data IS NOT NULL) AS has_homestay_image_data,
            h.address,
            h.province,
            h.district,
            h.latitude,
            h.longitude,
            r.id AS room_id,
            r.name AS room_name,
            r.price,
            r.capacity,
            r.quantity,
            (
                SELECT AVG(rv.rating)
                FROM reviews rv
                WHERE rv.homestay_id = h.id
            ) AS average_rating,
            (
                SELECT COUNT(*)
                FROM reviews rv
                WHERE rv.homestay_id = h.id
            ) AS total_reviews
        FROM homestays h
        INNER JOIN rooms r ON r.homestay_id = h.id
        WHERE h.status = 'approved'
          AND r.status = 'available'
          AND r.capacity >= :guests
          AND r.price BETWEEN :min_price AND :max_price

AND (
    :min_rating_zero = 0
    OR (
        SELECT AVG(rv.rating)
        FROM reviews rv
        WHERE rv.homestay_id = h.id
    ) >= :min_rating_value
)
";

    $params = [
    ':guests' => $guests,
    ':min_price' => $minPrice,
    ':max_price' => $maxPrice,
    ':min_rating_zero' => $minRating,
':min_rating_value' => $minRating
];

    // Lọc theo tiện nghi khách chọn
    foreach ($selectedAmenities as $index => $amenityId) {
        $sql .= "
            AND EXISTS (
                SELECT 1
                FROM room_amenities ra
                WHERE ra.room_id = r.id
                  AND ra.amenity_id = :amenity_$index
            )
        ";

        $params[":amenity_$index"] = $amenityId;
    }

    // Lọc địa điểm
    if ($location !== '') {
        $sql .= "
            AND (
                h.name LIKE :location1
                OR h.province LIKE :location2
                OR h.district LIKE :location3
                OR h.address LIKE :location4
            )
        ";

        $keyword = '%' . $location . '%';

        $params[':location1'] = $keyword;
        $params[':location2'] = $keyword;
        $params[':location3'] = $keyword;
        $params[':location4'] = $keyword;
    }

    // Kiểm tra phòng còn trống theo ngày
    if ($coNgay) {
        $sql .= "
            AND r.quantity > (
                SELECT COUNT(*)
                FROM bookings b
                WHERE b.room_id = r.id
                  AND b.status IN ('pending', 'confirmed')
                  AND b.check_in < :check_out
                  AND b.check_out > :check_in
            )
        ";

        $params[':check_out'] = $checkOut;
        $params[':check_in'] = $checkIn;
    }

    // Mỗi Homestay chỉ lấy phòng phù hợp có giá thấp nhất
    $sql .= "
        AND NOT EXISTS (
            SELECT 1
            FROM rooms r2
            WHERE r2.homestay_id = h.id
              AND r2.status = 'available'
              AND r2.capacity >= :guests2
              AND r2.price BETWEEN :min_price2 AND :max_price2
              AND (
                  r2.price < r.price
                  OR (r2.price = r.price AND r2.id < r.id)
              )
    ";

    $params[':guests2'] = $guests;
    $params[':min_price2'] = $minPrice;
    $params[':max_price2'] = $maxPrice;
    // Phòng r2 cũng phải đáp ứng đủ tiện nghi khách chọn
foreach ($selectedAmenities as $index => $amenityId) {
    $sql .= "
        AND EXISTS (
            SELECT 1
            FROM room_amenities ra2
            WHERE ra2.room_id = r2.id
              AND ra2.amenity_id = :amenity2_$index
        )
    ";

    $params[":amenity2_$index"] = $amenityId;
}

    // Phòng giá thấp hơn cũng phải còn trống trong ngày đã chọn
    if ($coNgay) {
        $sql .= "
            AND r2.quantity > (
                SELECT COUNT(*)
                FROM bookings b2
                WHERE b2.room_id = r2.id
                  AND b2.status IN ('pending', 'confirmed')
                  AND b2.check_in < :check_out2
                  AND b2.check_out > :check_in2
            )
        ";

        $params[':check_out2'] = $checkOut;
        $params[':check_in2'] = $checkIn;
    }

    $orderBy = match ($sort) {
    'rating_asc' => 'average_rating IS NULL ASC, average_rating ASC',
    'rating_desc' => 'average_rating IS NULL ASC, average_rating DESC',
    'price_asc' => 'r.price ASC',
    'price_desc' => 'r.price DESC',
    default => 'h.id DESC, r.price ASC, r.id ASC'
};

$sql .= "
    )
    ORDER BY $orderBy, h.id DESC, r.id ASC
";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $homestays = $stmt->fetchAll();
}

require_once __DIR__ . '/inc/header.php';
?>

<div class="container py-5">

    <div class="mb-4">
        <h2 class="section-title">Tìm kiếm homestay</h2>
        <p class="text-muted">
            Tìm nơi lưu trú phù hợp cho chuyến đi của bạn.
        </p>
    </div>

    <!-- FORM TÌM KIẾM -->
    <div class="search-box mb-5">

        <form method="GET" action="tim-kiem.php">

            <div class="row g-3">

                <div class="col-lg-4 col-md-6">
                    <label class="form-label">Địa điểm</label>

                    <input
                        type="text"
                        name="location"
                        class="form-control"
                        placeholder="Nhập địa điểm..."
                        value="<?= htmlspecialchars($location) ?>"
                    >
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Ngày nhận phòng</label>

                    <input
                        type="date"
                        name="check_in"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= htmlspecialchars($checkIn) ?>"
                    >
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Ngày trả phòng</label>

                    <input
                        type="date"
                        name="check_out"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= htmlspecialchars($checkOut) ?>"
                    >
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Số khách</label>

                    <select name="guests" class="form-select">
                        <?php for ($i = 1; $i <= 8; $i++): ?>
                            <option value="<?= $i ?>"
                                <?= $guests === $i ? 'selected' : '' ?>>
                                <?= $i ?> khách<?= $i === 8 ? '+' : '' ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                               </div>

                <!-- LỌC ĐÁNH GIÁ -->
                <div class="col-lg-4 col-md-6">
                    <label class="form-label fw-bold">
                        <i class="bi bi-star-fill text-warning me-1"></i>
                        Đánh giá tối thiểu
                    </label>

                    <select name="min_rating" class="form-select">
                        <option value="0"
                            <?= $minRating == 0 ? 'selected' : '' ?>>
                            Tất cả đánh giá
                        </option>

                        <option value="3"
                            <?= $minRating == 3 ? 'selected' : '' ?>>
                            Từ 3 sao trở lên
                        </option>

                        <option value="4"
                            <?= $minRating == 4 ? 'selected' : '' ?>>
                            Từ 4 sao trở lên
                        </option>

                        <option value="4.5"
                            <?= $minRating == 4.5 ? 'selected' : '' ?>>
                            Từ 4.5 sao trở lên
                        </option>
                    </select>
                                </div>

                <!-- SẮP XẾP KẾT QUẢ -->
                <div class="col-lg-4 col-md-6">
                    <label class="form-label fw-bold">
                        <i class="bi bi-sort-down me-1"></i>
                        Sắp xếp kết quả
                    </label>

                    <select name="sort" class="form-select">
                        <option value="newest"
                            <?= $sort === 'newest' ? 'selected' : '' ?>>
                            Mới nhất
                        </option>

                        <option value="rating_desc"
                            <?= $sort === 'rating_desc' ? 'selected' : '' ?>>
                            Đánh giá cao đến thấp
                        </option>

                        <option value="rating_asc"
                            <?= $sort === 'rating_asc' ? 'selected' : '' ?>>
                            Đánh giá thấp đến cao
                        </option>

                        <option value="price_asc"
                            <?= $sort === 'price_asc' ? 'selected' : '' ?>>
                            Giá thấp đến cao
                        </option>

                        <option value="price_desc"
                            <?= $sort === 'price_desc' ? 'selected' : '' ?>>
                            Giá cao đến thấp
                        </option>
                    </select>
                </div>

                <!-- KHOẢNG GIÁ -->
                <div class="col-12">
                    <label class="form-label fw-bold">
                        <i class="bi bi-currency-dollar me-1"></i>
                        Khoảng giá mỗi đêm
                    </label>

                    <div class="border rounded-3 p-3">

                        <div class="d-flex justify-content-between">
                            <strong id="minPriceText">
                                <?= number_format($minPrice, 0, ',', '.') ?>đ
                            </strong>

                            <strong id="maxPriceText">
                                <?= number_format($maxPrice, 0, ',', '.') ?>đ
                            </strong>
                        </div>

                        <div class="price-range-slider mt-3">
                            <div class="price-range-track"></div>

                            <div class="price-range-fill"
                                 id="priceRangeFill"></div>

                            <input
                                type="range"
                                id="minPrice"
                                name="min_price"
                                min="100000"
                                max="100000000"
                                step="100000"
                                value="<?= $minPrice ?>"
                            >

                            <input
                                type="range"
                                id="maxPrice"
                                name="max_price"
                                min="100000"
                                max="100000000"
                                step="100000"
                                value="<?= $maxPrice ?>"
                            >
                        </div>

                        <div class="d-flex justify-content-between mt-2">
                            <small>100.000đ</small>
                            <small>100.000.000đ</small>
                        </div>

                        <div id="priceSummary" class="small text-muted mt-2">
                            <?= number_format($minPrice, 0, ',', '.') ?>đ
                            -
                            <?= number_format($maxPrice, 0, ',', '.') ?>đ
                        </div>

                        <div class="text-end mt-2">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary"
                                id="resetPriceRange"
                            >
                                Đặt lại giá
                            </button>
                        </div>

                    </div>
                </div>
                                <!-- LỌC TIỆN NGHI -->
                <div class="col-12">
                    <label class="form-label fw-bold">
                        <i class="bi bi-check2-circle me-1"></i>
                        Tiện nghi mong muốn
                    </label>

                    <div class="border rounded-3 p-3">
                        <div class="row g-2">

                            <?php foreach ($amenities as $amenity): ?>
                                <?php
                                $amenityId = (int) $amenity['id'];
                                $isSelected = in_array(
                                    $amenityId,
                                    $selectedAmenities,
                                    true
                                );
                                ?>

                                <div class="col-6 col-md-4 col-lg-3">
                                    <label class="form-check border rounded-3 p-2 ps-4 h-100">
                                        <input
                                            class="form-check-input"
                                            type="checkbox"
                                            name="amenities[]"
                                            value="<?= $amenityId ?>"
                                            <?= $isSelected ? 'checked' : '' ?>
                                        >

                                        <span class="form-check-label">
                                            <?= htmlspecialchars($amenity['name']) ?>
                                        </span>
                                    </label>
                                </div>

                            <?php endforeach; ?>

                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search me-2"></i>
                        Tìm kiếm
                    </button>
                </div>

            </div>
        </form>
    </div>

    <!-- KẾT QUẢ -->
    <?php if ($loi !== ''): ?>

        <div class="alert alert-danger">
            <?= htmlspecialchars($loi) ?>
        </div>

    <?php else: ?>

        <h4 class="fw-bold mb-4">
    Tìm thấy <?= count($homestays) ?> Homestay phù hợp
</h4>

<!-- BẢN ĐỒ HOMESTAY -->
<?php
$mapHomestays = [];

foreach ($homestays as $item) {
    if (
        $item['latitude'] !== null &&
        $item['longitude'] !== null &&
        $item['latitude'] !== '' &&
        $item['longitude'] !== ''
    ) {
        $mapHomestays[] = [
            'name' => $item['homestay_name'],
            'address' => $item['address'],
            'lat' => (float) $item['latitude'],
            'lon' => (float) $item['longitude'],
            'room_id' => (int) $item['room_id']
        ];
    }
}
?>

<?php if (!empty($mapHomestays)): ?>

    <div class="mb-4">
        <h5 class="fw-bold mb-3">
            <i class="bi bi-map"></i>
            Bản đồ các Homestay
        </h5>

        <div id="search-homestay-map"
             style="width: 100%; height: 400px; border-radius: 15px;">
        </div>
    </div>

<?php endif; ?>

        <?php if (count($homestays) > 0): ?>

            <div class="row g-4">

                <?php foreach ($homestays as $item): ?>

                    <div class="col-lg-4 col-md-6">

                        <div class="card homestay-card">

                           <?php if (!empty($item['has_homestay_image_data'])): ?>
    <img
        src="homestay-image.php?id=<?= (int) $item['homestay_id'] ?>"
        alt="<?= htmlspecialchars($item['homestay_name']) ?>"
    >
<?php else: ?>
    <?php
    $image = !empty($item['homestay_image'])
        ? $item['homestay_image']
        : 'https://images.unsplash.com/photo-1449158743715-0a90ebb6d2d8?w=700';
    ?>
    <img
        src="<?= htmlspecialchars($image) ?>"
        alt="<?= htmlspecialchars($item['homestay_name']) ?>"
    >
<?php endif; ?>

                            <div class="card-body">

                                <h5>
                                    <?= htmlspecialchars($item['homestay_name']) ?>
                                </h5>

                                <p class="homestay-location">
                                    <i class="bi bi-geo-alt"></i>
                                    <?= htmlspecialchars($item['address']) ?>
                                </p>

                                <!-- THÔNG TIN PHÒNG RIÊNG -->
                                <p class="text-muted mb-2">
    <?= htmlspecialchars($item['room_name']) ?>
</p>

<div class="mb-2">
    <?php if ((int)$item['total_reviews'] > 0): ?>

        <span class="text-warning">
            <i class="bi bi-star-fill"></i>
        </span>

        <strong>
            <?= number_format((float)$item['average_rating'], 1) ?>
        </strong>

        <small class="text-muted">
            (<?= (int)$item['total_reviews'] ?> đánh giá)
        </small>

    <?php else: ?>

        <small class="text-muted">Chưa có đánh giá</small>

    <?php endif; ?>
</div>

                                <p class="text-muted">
                                    <i class="bi bi-people"></i>
                                    Tối đa <?= (int)$item['capacity'] ?> khách
                                </p>

                                <div class="d-flex justify-content-between align-items-center">

                                    <span class="homestay-price">
                                        <?= number_format($item['price'], 0, ',', '.') ?>đ
                                        <small class="text-muted fs-6">/đêm</small>
                                    </span>

                                </div>

                                <a
    href="chi-tiet-homestay.php?homestay_id=<?= (int)$item['homestay_id'] ?>"
    class="btn btn-primary w-100 mt-3"
>
    Xem chi tiết
</a>

                            </div>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="text-center py-5 bg-white rounded-4">

                <i class="bi bi-house-x display-3 text-secondary"></i>

                <h4 class="mt-3">
                    Chưa tìm thấy homestay phù hợp
                </h4>

                <p class="text-muted">
                    Thử thay đổi địa điểm, khoảng giá hoặc thời gian lưu trú nhé.
                </p>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>

<?php if (!empty($mapHomestays)): ?>
<script>
window.addEventListener('load', function () {
    const homestays = <?= json_encode(
        $mapHomestays,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const mapElement = document.getElementById('search-homestay-map');

    if (!mapElement || typeof L === 'undefined' || homestays.length === 0) {
        return;
    }

    const map = L.map('search-homestay-map');

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19
    }).addTo(map);

    const markers = [];

    homestays.forEach(function (item) {
        const marker = L.marker([item.lat, item.lon]).addTo(map);

        const popup = document.createElement('div');

        const title = document.createElement('strong');
        title.textContent = item.name;

        const address = document.createElement('p');
        address.textContent = item.address;
        address.className = 'mb-2';

        const link = document.createElement('a');
        link.href = 'chi-tiet.php?room_id=' + encodeURIComponent(item.room_id);
        link.textContent = 'Xem chi tiết phòng';

        popup.appendChild(title);
        popup.appendChild(address);
        popup.appendChild(link);

        marker.bindPopup(popup);
        markers.push(marker);
    });

    const group = L.featureGroup(markers);

    map.fitBounds(group.getBounds(), {
        padding: [30, 30],
        maxZoom: 15
    });
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/inc/footer.php'; ?>