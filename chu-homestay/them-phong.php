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
$homestayId = (int) ($_GET['homestay_id'] ?? $_POST['homestay_id'] ?? 0);

// Kiểm tra homestay thuộc chủ đang đăng nhập
$stmt = $conn->prepare("
    SELECT id, name
    FROM homestays
    WHERE id = :id AND owner_id = :owner_id
");
$stmt->execute([
    'id' => $homestayId,
    'owner_id' => $ownerId
]);

$homestay = $stmt->fetch();

if (!$homestay) {
    die('Homestay không tồn tại hoặc bạn không có quyền thêm phòng.');
}

$errors = [];

$name = '';
$description = '';
$price = '';
$capacity = 2;
$area = '';
$quantity = 1;
$allowFullOnline = 1;
$allowDepositOnline = 0;
$depositAmount = '0';
$allowPayAtProperty = 1;
// Danh sách tiện nghi
$stmtAmenities = $conn->query("SELECT id, name FROM amenities ORDER BY id");
$amenities = $stmtAmenities->fetchAll();

$selectedAmenities = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = $_POST['price'] ?? '';
    $capacity = (int) ($_POST['capacity'] ?? 0);
    $area = $_POST['area'] ?? '';
    $quantity = (int) ($_POST['quantity'] ?? 0);
    $allowFullOnline = isset($_POST['allow_full_online']) ? 1 : 0;
$allowDepositOnline = isset($_POST['allow_deposit_online']) ? 1 : 0;
$depositAmount = trim($_POST['deposit_amount'] ?? '0');
$allowPayAtProperty = isset($_POST['allow_pay_at_property']) ? 1 : 0;
    // Nhận tiện nghi được chọn
$selectedAmenities = array_map(
    'intval',
    $_POST['amenities'] ?? []
);

$selectedAmenities = array_values(
    array_unique(
        array_filter($selectedAmenities, fn($id) => $id > 0)
    )
);

    if ($name === '') {
        $errors[] = 'Vui lòng nhập tên phòng.';
    }

    if (!is_numeric($price) || (float) $price <= 0) {
        $errors[] = 'Giá phòng phải lớn hơn 0.';
    }

    if ($capacity < 1) {
        $errors[] = 'Sức chứa phải ít nhất 1 người.';
    }

    if (!is_numeric($area) || (float) $area <= 0) {
        $errors[] = 'Diện tích phải lớn hơn 0.';
    }

    if ($quantity < 1) {
        $errors[] = 'Số lượng phòng phải ít nhất là 1.';
    }
    if (!$allowFullOnline && !$allowDepositOnline && !$allowPayAtProperty) {
    $errors[] = 'Vui lòng chọn ít nhất một phương thức thanh toán.';
}

if ($allowDepositOnline) {
    if (!is_numeric($depositAmount) || (float)$depositAmount <= 0) {
        $errors[] = 'Số tiền đặt cọc phải lớn hơn 0.';
    } elseif ((float)$depositAmount > (float)$price) {
        $errors[] = 'Số tiền đặt cọc không được lớn hơn giá phòng mỗi đêm.';
    }
} else {
    $depositAmount = '0';
}

    // Chuẩn bị danh sách ảnh
    $images = [];

    if (isset($_FILES['images'])) {
        $fileCount = count($_FILES['images']['name']);

        if ($fileCount > 5) {
            $errors[] = 'Chỉ được tải tối đa 5 ảnh cho mỗi phòng.';
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        for ($i = 0; $i < min($fileCount, 5); $i++) {
            $error = $_FILES['images']['error'][$i];

            // Bỏ qua ô ảnh không được chọn
            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($error !== UPLOAD_ERR_OK) {
                $errors[] = 'Có ảnh tải lên bị lỗi.';
                continue;
            }

            $tmpName = $_FILES['images']['tmp_name'][$i];
            $fileSize = $_FILES['images']['size'][$i];

            if ($fileSize > 5 * 1024 * 1024) {
                $errors[] = 'Mỗi ảnh không được vượt quá 5MB.';
                continue;
            }

            $mime = $finfo->file($tmpName);

            $allowed = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($allowed[$mime])) {
                $errors[] = 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.';
                continue;
            }

            $images[] = [
                'tmp_name' => $tmpName,
                'extension' => $allowed[$mime]
            ];
        }
    }

    if (!$errors) {
        $uploadDir = __DIR__ . '/../uploads/rooms/';

        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                $errors[] = 'Không thể tạo thư mục lưu ảnh.';
            }
        }

        if (!$errors && !is_writable($uploadDir)) {
            $errors[] = 'Thư mục lưu ảnh không có quyền ghi.';
        }
    }

    if (!$errors) {
        $savedFiles = [];

        try {
            $conn->beginTransaction();

            // Thêm thông tin phòng
  $stmt = $conn->prepare("
    INSERT INTO rooms
    (
        homestay_id, name, description, price,
        capacity, area, quantity, status,
        allow_full_online, allow_deposit_online,
        deposit_amount, allow_pay_at_property
    )
    VALUES
    (
        :homestay_id, :name, :description, :price,
        :capacity, :area, :quantity, 'available',
        :allow_full_online, :allow_deposit_online,
        :deposit_amount, :allow_pay_at_property
    )
");

$stmt->execute([
    'homestay_id' => $homestayId,
    'name' => $name,
    'description' => $description,
    'price' => $price,
    'capacity' => $capacity,
    'area' => $area,
    'quantity' => $quantity,
    'allow_full_online' => $allowFullOnline,
    'allow_deposit_online' => $allowDepositOnline,
    'deposit_amount' => $depositAmount,
    'allow_pay_at_property' => $allowPayAtProperty
]);

            $roomId = (int) $conn->lastInsertId();
            // Lưu tiện nghi của phòng
if (!empty($selectedAmenities)) {
    $stmtAmenity = $conn->prepare("
        INSERT INTO room_amenities (room_id, amenity_id)
        VALUES (:room_id, :amenity_id)
    ");

    foreach ($selectedAmenities as $amenityId) {
        $stmtAmenity->execute([
            'room_id' => $roomId,
            'amenity_id' => $amenityId
        ]);
    }
}

            // Thêm từng ảnh vào thư mục và database
            $stmtImage = $conn->prepare("
                INSERT INTO room_images (room_id, image_url)
                VALUES (:room_id, :image_url)
            ");

            foreach ($images as $image) {
                $fileName = 'room_' . $roomId . '_' . bin2hex(random_bytes(8))
                    . '.' . $image['extension'];

                $destination = $uploadDir . $fileName;
                $imageUrl = 'uploads/rooms/' . $fileName;

                if (!move_uploaded_file($image['tmp_name'], $destination)) {
                    throw new RuntimeException('Không thể lưu ảnh lên máy chủ.');
                }

                $savedFiles[] = $destination;

                $stmtImage->execute([
                    'room_id' => $roomId,
                    'image_url' => $imageUrl
                ]);
            }

            $conn->commit();

            header('Location: quan-ly-phong.php?homestay_id=' . $homestayId);
            exit;

        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            // Xóa các ảnh đã tải lên nếu lưu thất bại
            foreach ($savedFiles as $file) {
                if (file_exists($file)) {
                    unlink($file);
                }
            }

            $errors[] = 'Không thể thêm phòng: ' . $e->getMessage();
        }
    }
}

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <h2 class="fw-bold mb-2">Thêm phòng mới</h2>

            <p class="text-muted mb-4">
                Homestay:
                <strong><?= htmlspecialchars($homestay['name']) ?></strong>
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

                        <input type="hidden" name="homestay_id"
                               value="<?= $homestayId ?>">

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Tên phòng *</label>
                            <input type="text" name="name"
                                   class="form-control"
                                   value="<?= htmlspecialchars($name) ?>"
                                   placeholder="Ví dụ: Phòng Deluxe"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Mô tả phòng</label>
                            <textarea name="description"
                                      class="form-control"
                                      rows="4"
                                      placeholder="Mô tả tiện nghi và đặc điểm phòng..."><?= htmlspecialchars($description) ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Giá mỗi đêm (VNĐ) *</label>
                            <input type="number" name="price"
                                   class="form-control"
                                   min="1000" step="1000"
                                   value="<?= htmlspecialchars((string) $price) ?>"
                                   placeholder="Ví dụ: 500000"
                                   required>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-semibold">Sức chứa *</label>
                                <input type="number" name="capacity"
                                       class="form-control"
                                       min="1"
                                       value="<?= htmlspecialchars((string) $capacity) ?>"
                                       required>
                                <small class="text-muted">Số người</small>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-semibold">Diện tích *</label>
                                <input type="number" name="area"
                                       class="form-control"
                                       min="1" step="0.1"
                                       value="<?= htmlspecialchars((string) $area) ?>"
                                       placeholder="25"
                                       required>
                                <small class="text-muted">m²</small>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-semibold">Số lượng *</label>
                                <input type="number" name="quantity"
                                       class="form-control"
                                       min="1"
                                       value="<?= htmlspecialchars((string) $quantity) ?>"
                                       required>
                                <small class="text-muted">Số phòng cùng loại</small>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold">
                                Ảnh phòng (tối đa 5 ảnh)
                            </label>

<!-- PHƯƠNG THỨC THANH TOÁN -->
<div class="mb-4">
    <label class="form-label fw-semibold">
        Phương thức thanh toán
    </label>

    <div class="border rounded-3 p-3">

        <div class="form-check mb-3">
            <input
                type="checkbox"
                name="allow_full_online"
                id="allow_full_online"
                class="form-check-input"
                checked
            >
            <label class="form-check-label" for="allow_full_online">
                Thanh toán toàn bộ online
            </label>
        </div>

        <div class="form-check mb-3">
            <input
                type="checkbox"
                name="allow_deposit_online"
                id="allow_deposit_online"
                class="form-check-input"
            >
            <label class="form-check-label" for="allow_deposit_online">
                Đặt cọc online, thanh toán phần còn lại tại homestay
            </label>
        </div>

        <div class="ms-4 mb-3" id="deposit_amount_group" style="display: none;">
            <label for="deposit_amount" class="form-label">
                Số tiền đặt cọc (VNĐ)
            </label>
            <input
                type="number"
                name="deposit_amount"
                id="deposit_amount"
                class="form-control"
                min="1000"
                step="1000"
                value="<?= htmlspecialchars((string)$depositAmount) ?>"
                placeholder="Ví dụ: 200000"
            >
        </div>

        <div class="form-check">
            <input
                type="checkbox"
                name="allow_pay_at_property"
                id="allow_pay_at_property"
                class="form-check-input"
                checked
            >
            <label class="form-check-label" for="allow_pay_at_property">
                Thanh toán toàn bộ tại homestay
            </label>
        </div>

    </div>

    <small class="text-muted">
        Chọn ít nhất một phương thức thanh toán cho phòng.
    </small>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const depositCheckbox = document.getElementById('allow_deposit_online');
    const depositGroup = document.getElementById('deposit_amount_group');
    const depositInput = document.getElementById('deposit_amount');

    function updateDepositField() {
        depositGroup.style.display = depositCheckbox.checked ? 'block' : 'none';
        depositInput.required = depositCheckbox.checked;
    }

    depositCheckbox.addEventListener('change', updateDepositField);
    updateDepositField();
});
</script>

                            <!-- TIỆN NGHI PHÒNG -->

<div class="mb-4">
    <label class="form-label fw-semibold">
        Tiện nghi phòng
    </label>

    <div class="row g-2 border rounded-3 p-3">

        <?php foreach ($amenities as $amenity): ?>

            <div class="col-md-6 col-lg-4">
                <label class="form-check border rounded-3 p-3 d-flex align-items-center gap-2">

                    <input
                        type="checkbox"
                        name="amenities[]"
                        value="<?= (int) $amenity['id'] ?>"
                        class="form-check-input m-0"
                        <?= in_array((int) $amenity['id'], $selectedAmenities, true) ? 'checked' : '' ?>
                    >

                    <span>
                        <?= htmlspecialchars($amenity['name']) ?>
                    </span>

                </label>
            </div>

        <?php endforeach; ?>

    </div>

    <small class="text-muted">
        Chọn những tiện nghi có sẵn trong phòng.
    </small>
</div>

                            <input type="file"
                                   name="images[]"
                                   class="form-control"
                                   accept="image/jpeg,image/png,image/webp"
                                   multiple>

                            <small class="text-muted">
                                Chọn nhiều ảnh cùng lúc. Mỗi ảnh tối đa 5MB.
                                Hỗ trợ JPG, PNG, WEBP.
                            </small>
                        </div>

                        <div class="d-flex gap-2 mt-3">
                            <a href="quan-ly-phong.php?homestay_id=<?= $homestayId ?>"
                               class="btn btn-outline-secondary">
                                Quay lại
                            </a>

                            <button type="submit" class="btn btn-primary">
                                Lưu phòng
                            </button>
                        </div>

                    </form>

                </div>
            </div>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
