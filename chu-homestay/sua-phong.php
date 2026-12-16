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
$roomId = (int) ($_GET['id'] ?? $_POST['room_id'] ?? 0);

// Lấy phòng và kiểm tra quyền sở hữu
$stmt = $conn->prepare("
    SELECT r.*, h.name AS homestay_name
    FROM rooms r
    INNER JOIN homestays h ON r.homestay_id = h.id
    WHERE r.id = :room_id AND h.owner_id = :owner_id
");

$stmt->execute([
    'room_id' => $roomId,
    'owner_id' => $ownerId
]);

$room = $stmt->fetch();

if (!$room) {
    die('Phòng không tồn tại hoặc bạn không có quyền chỉnh sửa.');
}
// Lấy danh sách ảnh hiện tại của phòng
$stmtImages = $conn->prepare("
    SELECT id, image_url
    FROM room_images
    WHERE room_id = ?
    ORDER BY id ASC
");

$stmtImages->execute([$roomId]);
$roomImages = $stmtImages->fetchAll(PDO::FETCH_ASSOC);
// Lấy danh sách tiện nghi
$stmtAmenities = $conn->query("SELECT id, name FROM amenities ORDER BY id");
$amenities = $stmtAmenities->fetchAll(PDO::FETCH_ASSOC);

// Lấy tiện nghi hiện có của phòng
$stmtRoomAmenities = $conn->prepare("
    SELECT amenity_id
    FROM room_amenities
    WHERE room_id = ?
");

$stmtRoomAmenities->execute([$roomId]);

$selectedAmenities = array_map(
    'intval',
    $stmtRoomAmenities->fetchAll(PDO::FETCH_COLUMN)
);
$errors = [];

$name = $room['name'];
$description = $room['description'];
$price = $room['price'];
$capacity = $room['capacity'];
$area = $room['area'];
$quantity = $room['quantity'];
$allowFullOnline = (int)$room['allow_full_online'];
$allowDepositOnline = (int)$room['allow_deposit_online'];
$depositAmount = $room['deposit_amount'];
$allowPayAtProperty = (int)$room['allow_pay_at_property'];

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
        $errors[] = 'Số lượng phòng phải lớn hơn 0.';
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
    // Kiểm tra ảnh mới
$newImages = [];

if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {

    $imageCount = count($_FILES['images']['name']);

    if ($imageCount > 5) {
        $errors[] = 'Chỉ được chọn tối đa 5 ảnh.';
    } else {
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        for ($i = 0; $i < $imageCount; $i++) {

            if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) {
                $errors[] = 'Có ảnh tải lên bị lỗi.';
                break;
            }

            if ($_FILES['images']['size'][$i] > 5 * 1024 * 1024) {
                $errors[] = 'Mỗi ảnh không được vượt quá 5MB.';
                break;
            }

            $mime = $finfo->file($_FILES['images']['tmp_name'][$i]);

            if (!isset($allowedTypes[$mime])) {
                $errors[] = 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.';
                break;
            }

            $newImages[] = [
                'tmp_name' => $_FILES['images']['tmp_name'][$i],
                'extension' => $allowedTypes[$mime]
            ];
        }
    }
}

    if (!$errors) {

    $conn->beginTransaction();
    $savedFiles = [];

    try {
        // Cập nhật thông tin phòng
$stmt = $conn->prepare("
    UPDATE rooms
    SET name = :name,
        description = :description,
        price = :price,
        capacity = :capacity,
        area = :area,
        quantity = :quantity,
        allow_full_online = :allow_full_online,
        allow_deposit_online = :allow_deposit_online,
        deposit_amount = :deposit_amount,
        allow_pay_at_property = :allow_pay_at_property
    WHERE id = :room_id
");

$stmt->execute([
    'name' => $name,
    'description' => $description,
    'price' => $price,
    'capacity' => $capacity,
    'area' => $area,
    'quantity' => $quantity,
    'allow_full_online' => $allowFullOnline,
    'allow_deposit_online' => $allowDepositOnline,
    'deposit_amount' => $depositAmount,
    'allow_pay_at_property' => $allowPayAtProperty,
    'room_id' => $roomId
]);
                // Cập nhật tiện nghi phòng
        $stmtDeleteAmenities = $conn->prepare("
            DELETE FROM room_amenities
            WHERE room_id = ?
        ");

        $stmtDeleteAmenities->execute([$roomId]);

        if (!empty($selectedAmenities)) {
            $stmtInsertAmenity = $conn->prepare("
                INSERT INTO room_amenities (room_id, amenity_id)
                VALUES (?, ?)
            ");

            foreach ($selectedAmenities as $amenityId) {
                $stmtInsertAmenity->execute([
                    $roomId,
                    $amenityId
                ]);
            }
        }

        // Chỉ thay ảnh nếu chủ phòng có chọn ảnh mới
        if (!empty($newImages)) {

            $uploadDir = __DIR__ . '/../uploads/rooms/';

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            // Lưu ảnh mới vào thư mục
            foreach ($newImages as $image) {

                $fileName = 'room_' . $roomId . '_'
                    . bin2hex(random_bytes(8))
                    . '.' . $image['extension'];

                $filePath = $uploadDir . $fileName;

                if (!move_uploaded_file($image['tmp_name'], $filePath)) {
                    throw new Exception('Không thể lưu ảnh mới.');
                }

                $savedFiles[] = $filePath;
            }

            // Xóa danh sách ảnh cũ trong database
            $stmtDelete = $conn->prepare("
                DELETE FROM room_images
                WHERE room_id = ?
            ");
            $stmtDelete->execute([$roomId]);

            // Thêm ảnh mới vào database
            $stmtInsert = $conn->prepare("
                INSERT INTO room_images (room_id, image_url)
                VALUES (?, ?)
            ");

            foreach ($savedFiles as $filePath) {
                $imageUrl = 'uploads/rooms/' . basename($filePath);

                $stmtInsert->execute([
                    $roomId,
                    $imageUrl
                ]);
            }
        }

        // Hoàn tất cập nhật
        $conn->commit();

        // Sau khi database thành công mới xóa file ảnh cũ
        if (!empty($newImages)) {
            foreach ($roomImages as $oldImage) {

                $oldPath = __DIR__ . '/../' . $oldImage['image_url'];

                if (is_file($oldPath)) {
                    unlink($oldPath);
                }
            }

        }

        header('Location: quan-ly-phong.php?homestay_id='
            . $room['homestay_id']);
        exit;

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        // Xóa các file ảnh mới nếu lưu thất bại
        foreach ($savedFiles as $filePath) {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }

        $errors[] = 'Lỗi khi cập nhật phòng hoặc ảnh: '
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

            <h2 class="fw-bold mb-2">Chỉnh sửa phòng</h2>

            <p class="text-muted mb-4">
                Homestay:
                <strong><?= htmlspecialchars($room['homestay_name']) ?></strong>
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

                        <input type="hidden" name="room_id"
                               value="<?= $roomId ?>">

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Tên phòng *</label>
                            <input type="text" name="name"
                                   class="form-control"
                                   value="<?= htmlspecialchars($name) ?>"
                                   required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Mô tả phòng</label>
                            <textarea name="description"
                                      class="form-control"
                                      rows="4"><?= htmlspecialchars($description ?? '') ?></textarea>
                        </div>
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
        Tick các tiện nghi đang có trong phòng.
    </small>
</div>
                        <!-- Ảnh phòng hiện tại -->
<div class="mb-4">
    <label class="form-label fw-semibold">Ảnh phòng hiện tại</label>

    <?php if (!empty($roomImages)): ?>
        <div class="d-flex flex-wrap gap-3">
            <?php foreach ($roomImages as $image): ?>
                <div class="border rounded p-2">
                    <img src="../<?= htmlspecialchars($image['image_url']) ?>"
                         alt="Ảnh phòng"
                         style="width: 150px; height: 120px; object-fit: cover;"
                         class="rounded">
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="text-muted">Phòng chưa có ảnh.</p>
    <?php endif; ?>
</div>
<!-- Chọn ảnh mới -->
<div class="mb-4">
    <label class="form-label fw-semibold">Thay ảnh phòng</label>

    <input type="file"
           name="images[]"
           class="form-control"
           accept="image/jpeg,image/png,image/webp"
           multiple>

    <small class="text-muted">
        Chọn ảnh mới nếu muốn thay ảnh hiện tại.
        Hỗ trợ JPG, PNG, WEBP. Tối đa 5 ảnh, mỗi ảnh 5MB.
        Nếu không chọn ảnh, ảnh cũ sẽ được giữ nguyên.
    </small>
</div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Giá mỗi đêm (VNĐ) *</label>
                            <input type="number" name="price"
                                   class="form-control"
                                   min="1000" step="1000"
                                   value="<?= htmlspecialchars((string) $price) ?>"
                                   required>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-semibold">Sức chứa *</label>
                                <input type="number" name="capacity"
                                       class="form-control"
                                       min="1"
                                       value="<?= (int) $capacity ?>"
                                       required>
                                <small class="text-muted">Số người</small>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-semibold">Diện tích *</label>
                                <input type="number" name="area"
                                       class="form-control"
                                       min="1" step="0.1"
                                       value="<?= htmlspecialchars((string) $area) ?>"
                                       required>
                                <small class="text-muted">m²</small>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label fw-semibold">Số lượng *</label>
                                <input type="number" name="quantity"
                                       class="form-control"
                                       min="1"
                                       value="<?= (int) $quantity ?>"
                                       required>
                                <small class="text-muted">Số phòng cùng loại</small>
                            </div>
                        </div>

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
                value="1"
                <?= $allowFullOnline ? 'checked' : '' ?>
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
                value="1"
                <?= $allowDepositOnline ? 'checked' : '' ?>
            >
            <label class="form-check-label" for="allow_deposit_online">
                Đặt cọc online, thanh toán phần còn lại tại homestay
            </label>
        </div>

        <div class="ms-4 mb-3"
             id="deposit_amount_group"
             style="<?= $allowDepositOnline ? '' : 'display: none;' ?>">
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
                value="1"
                <?= $allowPayAtProperty ? 'checked' : '' ?>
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


                        <div class="d-flex gap-2 mt-3">
                            <a href="quan-ly-phong.php?homestay_id=<?= (int) $room['homestay_id'] ?>"
                               class="btn btn-outline-secondary">
                                Quay lại
                            </a>

                            <button type="submit" class="btn btn-primary">
                                Lưu thay đổi
                            </button>
                        </div>

                    </form>

                </div>
            </div>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
