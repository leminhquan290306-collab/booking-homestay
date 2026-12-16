<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

// Kiểm tra đăng nhập
if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

// Chỉ chủ homestay được truy cập
if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];
$homestayId = (int) ($_GET['id'] ?? $_POST['homestay_id'] ?? 0);

// Lấy homestay và kiểm tra quyền sở hữu
$stmt = $conn->prepare("
    SELECT *
    FROM homestays
    WHERE id = ? AND owner_id = ?
");
$stmt->execute([$homestayId, $ownerId]);
$homestay = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$homestay) {
    die('Homestay không tồn tại hoặc bạn không có quyền chỉnh sửa.');
}

// Tạo CSRF token
if (empty($_SESSION['csrf_sua_homestay'])) {
    $_SESSION['csrf_sua_homestay'] = bin2hex(random_bytes(32));
}

$errors = [];

$name = $homestay['name'];
$description = $homestay['description'] ?? '';
$address = $homestay['address'];
$province = $homestay['province'] ?? '';
$district = $homestay['district'] ?? '';
$latitude = $homestay['latitude'] ?? '';
$longitude = $homestay['longitude'] ?? '';
$imageUrl = $homestay['image_url'] ?? '';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Kiểm tra CSRF
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_sua_homestay'],
            $_POST['csrf_token']
        )
    ) {
        die('Yêu cầu không hợp lệ. Vui lòng tải lại trang.');
    }

    // Lấy dữ liệu form
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $district = trim($_POST['district'] ?? '');
    $latitude = trim($_POST['latitude'] ?? '');
$longitude = trim($_POST['longitude'] ?? '');


    // Kiểm tra dữ liệu
    if ($name === '') {
        $errors[] = 'Vui lòng nhập tên homestay.';
    }

    if ($address === '') {
        $errors[] = 'Vui lòng nhập địa chỉ.';
    }

    if ($province === '') {
        $errors[] = 'Vui lòng nhập tỉnh/thành phố.';
    }

    // Kiểm tra tọa độ bản đồ
if (($latitude === '') !== ($longitude === '')) {
    $errors[] = 'Vui lòng nhập cả vĩ độ và kinh độ.';
} elseif ($latitude !== '' && $longitude !== '') {
    if (
        !is_numeric($latitude) ||
        !is_numeric($longitude) ||
        (float)$latitude < -90 ||
        (float)$latitude > 90 ||
        (float)$longitude < -180 ||
        (float)$longitude > 180
    ) {
        $errors[] = 'Tọa độ không hợp lệ.';
    }
}

    // Kiểm tra ảnh mới
    $hasNewImage = false;
    $tmpFile = '';
    $extension = '';

    if (
        isset($_FILES['image']) &&
        $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Có lỗi khi tải ảnh lên.';
        } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Ảnh không được lớn hơn 5MB.';
        } else {
            $tmpFile = $_FILES['image']['tmp_name'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($tmpFile);

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowedTypes[$mimeType])) {
                $errors[] = 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.';
            } else {
                $extension = $allowedTypes[$mimeType];
                $hasNewImage = true;
            }
        }
    }

    // Cập nhật database và ảnh
    if (!$errors) {

        $uploadDir = __DIR__ . '/../uploads/homestays/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $newImagePath = null;

        try {
            $conn->beginTransaction();

            // Nếu có ảnh mới thì lưu ảnh
            if ($hasNewImage) {

                $fileName = bin2hex(random_bytes(16))
                    . '.' . $extension;

                $newImagePath = $uploadDir . $fileName;

                if (!move_uploaded_file($tmpFile, $newImagePath)) {
                    throw new Exception('Không thể lưu ảnh mới.');
                }

                $imageUrl = 'uploads/homestays/' . $fileName;
            }

            // Cập nhật homestay
            $stmtUpdate = $conn->prepare("
    UPDATE homestays
    SET name = ?,
        description = ?,
        address = ?,
        province = ?,
        district = ?,
        latitude = ?,
                longitude = ?,
        image_url = ?,
        status = 'pending'
    WHERE id = ? AND owner_id = ?
");

 $stmtUpdate->execute([
    $name,
    $description,
    $address,
    $province,
    $district,
    $latitude !== '' ? (float)$latitude : null,
    $longitude !== '' ? (float)$longitude : null,

    $imageUrl,
    $homestayId,
    $ownerId
]);

            $conn->commit();

            // Xóa ảnh cũ sau khi cập nhật thành công
            if ($hasNewImage && !empty($homestay['image_url'])) {

                $oldImageUrl = $homestay['image_url'];

                // Chỉ xóa ảnh thuộc thư mục homestays
                if (strpos($oldImageUrl, 'uploads/homestays/') === 0) {

                    $oldImagePath = __DIR__ . '/../' . $oldImageUrl;

                    if (is_file($oldImagePath)) {
                        unlink($oldImagePath);
                    }
                }
            }

            // Chuyển về danh sách homestay
            header('Location: homestay-cua-toi.php?updated=1');
            exit;

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            // Xóa ảnh mới nếu cập nhật thất bại
            if ($newImagePath && is_file($newImagePath)) {
                unlink($newImagePath);
            }

            $errors[] = 'Không thể cập nhật homestay: '
                . $e->getMessage();
        }
    }
}

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <h2 class="fw-bold mb-2">Sửa homestay</h2>

            <p class="text-muted mb-4">
                Cập nhật thông tin homestay của bạn.
            </p>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <?php foreach ($errors as $error): ?>
                        <div><?= htmlspecialchars($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">

                    <form method="POST" enctype="multipart/form-data">

                        <input type="hidden"
                               name="homestay_id"
                               value="<?= (int) $homestayId ?>">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= htmlspecialchars($_SESSION['csrf_sua_homestay']) ?>">

                        <!-- Tên homestay -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Tên homestay *
                            </label>

                            <input type="text"
                                   name="name"
                                   class="form-control"
                                   value="<?= htmlspecialchars($name) ?>"
                                   required>
                        </div>

                        <!-- Ảnh hiện tại -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Ảnh đại diện hiện tại
                            </label>

                            <?php if (!empty($homestay['image_url'])): ?>
                                <div class="mb-2">
                                    <img src="../<?= htmlspecialchars($homestay['image_url']) ?>"
                                         alt="Ảnh homestay"
                                         class="rounded"
                                         style="width: 250px; height: 180px; object-fit: cover;">
                                </div>
                            <?php else: ?>
                                <p class="text-muted">
                                    Homestay chưa có ảnh đại diện.
                                </p>
                            <?php endif; ?>
                        </div>

                        <!-- Ảnh mới -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Thay ảnh đại diện
                            </label>

                            <input type="file"
                                   name="image"
                                   class="form-control"
                                   accept="image/jpeg,image/png,image/webp">

                            <small class="text-muted">
                                JPG, PNG hoặc WEBP. Tối đa 5MB.
                                Không chọn ảnh thì giữ ảnh cũ.
                            </small>
                        </div>

                        <!-- Địa chỉ -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Địa chỉ cụ thể *
                            </label>

                            <input type="text"
                                   name="address"
                                   class="form-control"
                                   value="<?= htmlspecialchars($address) ?>"
                                   required>
                        </div>

                        <!-- Tỉnh -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Tỉnh / Thành phố *
                            </label>

                            <input type="text"
                                   name="province"
                                   class="form-control"
                                   value="<?= htmlspecialchars($province) ?>"
                                   required>
                        </div>

                        <!-- Quận huyện -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Quận / Huyện
                            </label>

                            <input type="text"
                                   name="district"
                                   class="form-control"
                                   value="<?= htmlspecialchars($district) ?>">
                        </div>
                                                <!-- Tọa độ bản đồ -->
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">
                                    Vĩ độ (Latitude)
                                </label>

                                <input type="number"
                                       step="any"
                                       id="latitude"
                                       name="latitude"
                                       class="form-control"
                                       value="<?= htmlspecialchars((string)$latitude) ?>"
                                       placeholder="Ví dụ: 21.3089">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">
                                    Kinh độ (Longitude)
                                </label>

                                <input type="number"
                                       step="any"
                                       id="longitude"
                                       name="longitude"
                                       class="form-control"
                                       value="<?= htmlspecialchars((string)$longitude) ?>"
                                       placeholder="Ví dụ: 105.6049">
                            </div>
                        </div>

                        <div class="alert alert-info small">
                            Nhập tọa độ để khách hàng có thể xem vị trí
                            homestay trên bản đồ. Có thể để trống nếu
                            chưa xác định được vị trí.
                        </div>
                                                <!-- Bản đồ chọn vị trí homestay -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Chọn vị trí homestay trên bản đồ
                            </label>

                            <div id="homestay-location-map"
                                 style="height: 350px; width: 100%; border-radius: 10px; z-index: 1;">
                            </div>

                            <small class="text-muted">
                                Click lên bản đồ hoặc kéo ghim đỏ để thay đổi vị trí.
                                Tọa độ sẽ tự động cập nhật.
                            </small>
                        </div>






                        <!-- Mô tả -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold">
                                Mô tả homestay
                            </label>

                            <textarea name="description"
                                      class="form-control"
                                      rows="5"><?= htmlspecialchars($description) ?></textarea>
                        </div>

                        <div class="d-flex gap-2 flex-wrap">

                            <button type="submit"
                                    class="btn btn-primary">
                                <i class="bi bi-save me-1"></i>
                                Lưu thay đổi
                            </button>

                            <a href="homestay-cua-toi.php"
                               class="btn btn-outline-secondary">
                                Quay lại
                            </a>

                        </div>

                    </form>

                </div>
            </div>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>