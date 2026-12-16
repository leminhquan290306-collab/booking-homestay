<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

// KIỂM TRA QUYỀN CHỦ HOMESTAY
if (!isset($_SESSION['user_id'])) {
    header('Location: dang-nhap.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];

// TẠO CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$thongBao = '';
$loi = '';

// XỬ LÝ GỬI, SỬA, XÓA PHẢN HỒI
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $reviewId = (int) ($_POST['review_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if (!hash_equals($csrfToken, $token)) {
        $loi = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';

    } elseif ($reviewId <= 0) {
        $loi = 'Đánh giá không hợp lệ.';

    } else {

        // KIỂM TRA ĐÁNH GIÁ CÓ THUỘC HOMESTAY CỦA CHỦ NÀY KHÔNG
        $stmt = $conn->prepare("
            SELECT rv.id, rv.owner_reply
            FROM reviews rv
            INNER JOIN homestays h ON rv.homestay_id = h.id
            WHERE rv.id = ? AND h.owner_id = ?
        ");
        $stmt->execute([$reviewId, $ownerId]);
        $review = $stmt->fetch();

        if (!$review) {
            $loi = 'Ông không có quyền thao tác đánh giá này.';

        } elseif ($action === 'reply') {

            $reply = trim($_POST['owner_reply'] ?? '');

            if ($reply === '') {
                $loi = 'Vui lòng nhập nội dung phản hồi.';

            } elseif (mb_strlen($reply) > 2000) {
                $loi = 'Phản hồi không được vượt quá 2000 ký tự.';

            } else {

                $stmt = $conn->prepare("
                    UPDATE reviews
                    SET owner_reply = ?, replied_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$reply, $reviewId]);

                header('Location: danh-gia.php?success=1');
                exit;
            }

        } elseif ($action === 'delete') {

            if (empty($review['owner_reply'])) {
                $loi = 'Đánh giá này chưa có phản hồi để xóa.';

            } else {

                // CHỈ XÓA PHẢN HỒI, KHÔNG XÓA ĐÁNH GIÁ
                $stmt = $conn->prepare("
                    UPDATE reviews
                    SET owner_reply = NULL,
                        replied_at = NULL
                    WHERE id = ?
                ");
                $stmt->execute([$reviewId]);

                header('Location: danh-gia.php?deleted=1');
                exit;
            }

        } else {
            $loi = 'Thao tác không hợp lệ.';
        }
    }
}

// THÔNG BÁO
if (isset($_GET['success'])) {
    $thongBao = 'Phản hồi đánh giá thành công!';
}

if (isset($_GET['deleted'])) {
    $thongBao = 'Đã xóa phản hồi thành công!';
}

// THỐNG KÊ ĐÁNH GIÁ
$stmt = $conn->prepare("
    SELECT
        COUNT(rv.id) AS tong_danh_gia,
        AVG(rv.rating) AS diem_trung_binh,
        SUM(
            CASE
                WHEN rv.owner_reply IS NOT NULL
                     AND rv.owner_reply != ''
                THEN 1 ELSE 0
            END
        ) AS da_phan_hoi
    FROM reviews rv
    INNER JOIN homestays h ON rv.homestay_id = h.id
    WHERE h.owner_id = ?
");
$stmt->execute([$ownerId]);
$stats = $stmt->fetch();

$tongDanhGia = (int) ($stats['tong_danh_gia'] ?? 0);

$diemTrungBinh = $stats['diem_trung_binh'] !== null
    ? number_format((float) $stats['diem_trung_binh'], 1)
    : '0.0';

$daPhanHoi = (int) ($stats['da_phan_hoi'] ?? 0);

// LẤY DANH SÁCH ĐÁNH GIÁ
$stmt = $conn->prepare("
    SELECT
        rv.id,
        rv.rating,
        rv.comment,
        rv.owner_reply,
        rv.replied_at,
        u.full_name,
        h.name AS homestay_name
    FROM reviews rv
    INNER JOIN homestays h ON rv.homestay_id = h.id
    INNER JOIN users u ON rv.user_id = u.id
    WHERE h.owner_id = ?
    ORDER BY rv.id DESC
");
$stmt->execute([$ownerId]);
$danhSach = $stmt->fetchAll();

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">

    <div class="mb-4">
        <h2 class="fw-bold">
            <i class="bi bi-star-fill text-warning"></i>
            Quản lý đánh giá
        </h2>

        <p class="text-muted">
            Xem nhận xét và phản hồi đánh giá từ khách hàng.
        </p>
    </div>

    <?php if ($thongBao): ?>
        <div class="alert alert-success">
            <?= htmlspecialchars($thongBao) ?>
        </div>
    <?php endif; ?>

    <?php if ($loi): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($loi) ?>
        </div>
    <?php endif; ?>

    <!-- THỐNG KÊ -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="card border-0 shadow-sm p-4 h-100">
                <i class="bi bi-chat-left-text fs-2 text-primary"></i>
                <h3 class="fw-bold mt-2"><?= $tongDanhGia ?></h3>
                <p class="text-muted mb-0">Tổng lượt đánh giá</p>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card border-0 shadow-sm p-4 h-100">
                <i class="bi bi-star-fill fs-2 text-warning"></i>
                <h3 class="fw-bold mt-2"><?= $diemTrungBinh ?>/5</h3>
                <p class="text-muted mb-0">Điểm trung bình</p>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card border-0 shadow-sm p-4 h-100">
                <i class="bi bi-reply-all fs-2 text-success"></i>
                <h3 class="fw-bold mt-2"><?= $daPhanHoi ?></h3>
                <p class="text-muted mb-0">Đánh giá đã phản hồi</p>
            </div>
        </div>

    </div>

    <!-- DANH SÁCH ĐÁNH GIÁ -->
    <h4 class="fw-bold mb-3">Đánh giá từ khách hàng</h4>

    <?php if (empty($danhSach)): ?>

        <div class="alert alert-info">
            Homestay của ông chưa có đánh giá nào.
        </div>

    <?php else: ?>

        <?php foreach ($danhSach as $dg): ?>

            <div class="card border-0 shadow-sm p-4 mb-3">

                <div class="d-flex justify-content-between flex-wrap gap-2">

                    <div>
                        <h5 class="fw-bold mb-1">
                            <?= htmlspecialchars($dg['full_name']) ?>
                        </h5>

                        <p class="text-muted mb-2">
                            <?= htmlspecialchars($dg['homestay_name']) ?>
                        </p>
                    </div>

                    <div class="text-warning">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="bi <?= $i <= (int) $dg['rating']
                                ? 'bi-star-fill'
                                : 'bi-star' ?>"></i>
                        <?php endfor; ?>

                        <span class="text-dark ms-1">
                            <?= (int) $dg['rating'] ?>/5
                        </span>
                    </div>

                </div>

                <!-- NHẬN XÉT KHÁCH HÀNG -->
                <div class="bg-light rounded p-3 mb-3">
                    <strong>Nhận xét của khách:</strong>

                    <p class="mb-0 mt-2">
                        <?= nl2br(htmlspecialchars(
                            $dg['comment'] ?? 'Không có nhận xét.'
                        )) ?>
                    </p>
                </div>

                <!-- PHẢN HỒI CỦA CHỦ HOMESTAY -->
                <?php if (!empty($dg['owner_reply'])): ?>

                    <div class="border-start border-4 border-success ps-3 mb-3">

                        <strong class="text-success">
                            <i class="bi bi-reply-fill"></i>
                            Phản hồi của chủ homestay:
                        </strong>

                        <p class="mb-1 mt-2">
                            <?= nl2br(htmlspecialchars($dg['owner_reply'])) ?>
                        </p>

                        <?php if (!empty($dg['replied_at'])): ?>
                            <small class="text-muted">
                                <?= date(
                                    'd/m/Y H:i',
                                    strtotime($dg['replied_at'])
                                ) ?>
                            </small>
                        <?php endif; ?>

                    </div>

                <?php endif; ?>

                <!-- FORM GỬI HOẶC SỬA PHẢN HỒI -->
                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($csrfToken) ?>">

                    <input type="hidden"
                           name="review_id"
                           value="<?= (int) $dg['id'] ?>">

                    <input type="hidden"
                           name="action"
                           value="reply">

                    <label class="form-label fw-bold">
                        <?= !empty($dg['owner_reply'])
                            ? 'Chỉnh sửa phản hồi'
                            : 'Phản hồi khách hàng' ?>
                    </label>

                    <textarea
                        name="owner_reply"
                        class="form-control mb-3"
                        rows="3"
                        maxlength="2000"
                        placeholder="Nhập phản hồi của ông..."
                        required><?= htmlspecialchars($dg['owner_reply'] ?? '') ?></textarea>

                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-send"></i>

                        <?= !empty($dg['owner_reply'])
                            ? 'Cập nhật phản hồi'
                            : 'Gửi phản hồi' ?>
                    </button>

                </form>

                <!-- FORM XÓA PHẢN HỒI -->
                <?php if (!empty($dg['owner_reply'])): ?>

                    <form method="POST"
                          class="mt-2"
                          onsubmit="return confirm('Ông có chắc chắn muốn xóa phản hồi này không?');">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= htmlspecialchars($csrfToken) ?>">

                        <input type="hidden"
                               name="review_id"
                               value="<?= (int) $dg['id'] ?>">

                        <input type="hidden"
                               name="action"
                               value="delete">

                        <button type="submit"
                                class="btn btn-outline-danger">
                            <i class="bi bi-trash"></i>
                            Xóa phản hồi
                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

    <a href="index.php" class="btn btn-outline-secondary mt-3">
        <i class="bi bi-arrow-left"></i>
        Quay lại trang quản lý
    </a>

</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
