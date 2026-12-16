<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

// Tạo CSRF token
if (empty($_SESSION['csrf_them_homestay'])) {
    $_SESSION['csrf_them_homestay'] = bin2hex(random_bytes(32));
}

$errors = [];

$name = '';
$description = '';
$address = '';
$province = '';
$district = '';
$latitude = '';
$longitude = '';
$depositType = 'none';
$depositAmount = '0';
$allowPayAtProperty = 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Kiểm tra CSRF token
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_them_homestay'],
            $_POST['csrf_token']
        )
    ) {
        die('Yêu cầu không hợp lệ. Vui lòng tải lại trang và thử lại.');
    }
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $district = trim($_POST['district'] ?? '');
    $latitude = trim($_POST['latitude'] ?? '');
$longitude = trim($_POST['longitude'] ?? '');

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

    // Kiểm tra ảnh tải lên
    $imageUrl = null;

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
                $errors[] = 'Chỉ được tải ảnh JPG, PNG hoặc WEBP.';
            }
        }
    }

    if (!$errors) {
        $uploadDir = __DIR__ . '/../uploads/homestays/';

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        try {
            $conn->beginTransaction();

            if (
                isset($_FILES['image']) &&
                $_FILES['image']['error'] === UPLOAD_ERR_OK
            ) {
                $extension = $allowedTypes[$mimeType];
                $fileName = bin2hex(random_bytes(16)) . '.' . $extension;

                if (!move_uploaded_file($tmpFile, $uploadDir . $fileName)) {
                    throw new Exception('Không thể lưu ảnh lên máy chủ.');
                }

                $imageUrl = 'uploads/homestays/' . $fileName;
            }

            $stmt = $conn->prepare("
INSERT INTO homestays
    (
        owner_id, name, description, address,
        province, district, latitude, longitude,
        status, image_url
    )
    VALUES
    (
        :owner_id, :name, :description, :address,
        :province, :district, :latitude, :longitude,
        'pending', :image_url
    )
");

           
$stmt->execute([
    'owner_id' => (int) $_SESSION['user_id'],
    'name' => $name,
    'description' => $description,
    'address' => $address,
    'province' => $province,
    'district' => $district,
    'latitude' => $latitude !== '' ? (float)$latitude : null,
    'longitude' => $longitude !== '' ? (float)$longitude : null,

    'image_url' => $imageUrl
]);


            $conn->commit();

            header('Location: homestay-cua-toi.php');
            exit;

        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            if ($imageUrl && file_exists(__DIR__ . '/../' . $imageUrl)) {
                unlink(__DIR__ . '/../' . $imageUrl);
            }

            $errors[] = 'Không thể thêm homestay: ' . $e->getMessage();
        }
    }
}

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <h2 class="fw-bold mb-2">Thêm homestay mới</h2>
            <p class="text-muted mb-4">
                Nhập thông tin và tải ảnh đại diện homestay.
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
                            name="csrf_token"
                           value="<?= htmlspecialchars($_SESSION['csrf_them_homestay']) ?>">

                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Tên homestay *
                            </label>
                            <input type="text" name="name"
                                   class="form-control"
                                   value="<?= htmlspecialchars($name) ?>"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                Ảnh đại diện homestay
                            </label>
                            <input type="file"
                                   name="image"
                                   class="form-control"
                                   accept="image/jpeg,image/png,image/webp">

                            <small class="text-muted">
                                JPG, PNG hoặc WEBP. Tối đa 5MB.
                            </small>
                        </div>

<div class="mb-3">
    <label class="form-label fw-semibold">
        Địa chỉ cụ thể *
    </label>
    <input type="text" name="address"
           class="form-control"
           value="<?= htmlspecialchars($address) ?>"
           required>
</div>

<div class="mb-3">
    <label class="form-label fw-semibold">
        <i class="bi bi-geo-alt-fill text-danger"></i>
        Chọn vị trí homestay trên bản đồ
    </label>

    <p class="text-muted small">
        Bấm vào bản đồ để đặt ghim. Ông có thể kéo ghim
        để điều chỉnh vị trí chính xác.
    </p>

    <div id="homestay-location-map"
         style="height: 350px; width: 100%; border-radius: 10px; z-index: 1;">
    </div>

    <div class="alert alert-info small mt-2 mb-0">
        <i class="bi bi-info-circle"></i>
        Vị trí ghim sẽ tự động cập nhật vào vĩ độ và kinh độ bên dưới.
    </div>
</div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">
                                    Tỉnh / Thành phố *
                                </label>
                                <input type="text" name="province"
                                       class="form-control"
                                       value="<?= htmlspecialchars($province) ?>"
                                       required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">
                                    Quận / Huyện
                                </label>
                                <input type="text" name="district"
                                       class="form-control"
                                       value="<?= htmlspecialchars($district) ?>">
                            </div>
                        </div>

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
                                       value="<?= htmlspecialchars($latitude) ?>"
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
                                       value="<?= htmlspecialchars($longitude) ?>"
                                       placeholder="Ví dụ: 105.6049">
                            </div>
                        </div>



                        <div class="mb-4">
                            <label class="form-label fw-semibold">
                                Mô tả homestay
                            </label>
                            <textarea name="description"
                                      class="form-control"
                                      rows="5"><?= htmlspecialchars($description) ?></textarea>
                        </div>

                        <div class="d-flex gap-2">
                            <a href="homestay-cua-toi.php"
                               class="btn btn-outline-secondary">
                                Quay lại
                            </a>

                            <button type="submit" class="btn btn-primary">
                                Đăng homestay
                            </button>
                        </div>

                        <p class="text-muted small mt-3 mb-0">
                            Homestay mới sẽ chờ quản trị viên duyệt.
                        </p>

                    </form>

                </div>
            </div>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
