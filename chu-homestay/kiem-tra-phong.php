<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../inc/config.php';

// KIỂM TRA ĐĂNG NHẬP
if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];

$homestayId = (int) ($_GET['homestay_id'] ?? 0);
$checkIn = trim($_GET['check_in'] ?? '');
$checkOut = trim($_GET['check_out'] ?? '');

$homestays = [];
$rooms = [];
$ketQua = [];
$loi = '';
$daKiemTra = false;

// LẤY DANH SÁCH HOMESTAY CỦA CHỦ
$stmt = $conn->prepare("
    SELECT id, name
    FROM homestays
    WHERE owner_id = ?
    ORDER BY name
");
$stmt->execute([$ownerId]);
$homestays = $stmt->fetchAll();

// KIỂM TRA NGÀY
if ($checkIn !== '' || $checkOut !== '') {
    $ngayNhan = DateTime::createFromFormat('!Y-m-d', $checkIn);
    $ngayTra = DateTime::createFromFormat('!Y-m-d', $checkOut);

    if (
        !$ngayNhan ||
        !$ngayTra ||
        $ngayNhan->format('Y-m-d') !== $checkIn ||
        $ngayTra->format('Y-m-d') !== $checkOut
    ) {
        $loi = 'Ngày nhận phòng hoặc ngày trả phòng không hợp lệ.';
    } elseif ($ngayTra <= $ngayNhan) {
        $loi = 'Ngày trả phòng phải sau ngày nhận phòng.';
    } elseif (
        $homestayId > 0 &&
        !in_array($homestayId, array_column($homestays, 'id'))
    ) {
        $loi = 'Homestay không hợp lệ.';
    } else {
        $daKiemTra = true;

        // LẤY CÁC PHÒNG THUỘC CHỦ HOMESTAY
        $sql = "
            SELECT
                r.id,
                r.name AS room_name,
                r.quantity,
                r.price,
                h.id AS homestay_id,
                h.name AS homestay_name
            FROM rooms r
            INNER JOIN homestays h ON r.homestay_id = h.id
            WHERE h.owner_id = ?
        ";

        $params = [$ownerId];

        if ($homestayId > 0) {
            $sql .= " AND h.id = ?";
            $params[] = $homestayId;
        }

        $sql .= " ORDER BY h.name, r.name";

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $rooms = $stmt->fetchAll();

        // LẤY ĐƠN ĐẶT PHÒNG ĐANG GIỮ PHÒNG
        if (!empty($rooms)) {
            $sqlBookings = "
                SELECT
                    b.room_id,
                    b.check_in,
                    b.check_out
                FROM bookings b
                INNER JOIN rooms r ON b.room_id = r.id
                INNER JOIN homestays h ON r.homestay_id = h.id
                WHERE h.owner_id = ?
                  AND b.status IN ('pending', 'confirmed')
                  AND b.check_in < ?
                  AND b.check_out > ?
            ";

            $bookingParams = [
                $ownerId,
                $checkOut,
                $checkIn
            ];

            if ($homestayId > 0) {
                $sqlBookings .= " AND h.id = ?";
                $bookingParams[] = $homestayId;
            }

            $stmt = $conn->prepare($sqlBookings);
            $stmt->execute($bookingParams);
            $bookings = $stmt->fetchAll();

            // TẠO CÁC MỐC THAY ĐỔI SỐ PHÒNG ĐANG ĐƯỢC ĐẶT
            $events = [];

            foreach ($bookings as $booking) {
                $roomId = (int) $booking['room_id'];

                $batDau = max($checkIn, $booking['check_in']);
                $ketThuc = min($checkOut, $booking['check_out']);

                $events[$roomId][] = [
                    'date' => $batDau,
                    'change' => 1
                ];

                $events[$roomId][] = [
                    'date' => $ketThuc,
                    'change' => -1
                ];
            }

            // TÍNH SỐ PHÒNG ĐƯỢC ĐẶT NHIỀU NHẤT CÙNG LÚC
            foreach ($rooms as $room) {
                $roomId = (int) $room['id'];
                $soLuong = (int) $room['quantity'];

                $roomEvents = $events[$roomId] ?? [];

                usort($roomEvents, function ($a, $b) {
                    $compare = strcmp($a['date'], $b['date']);

                    if ($compare !== 0) {
                        return $compare;
                    }

                    // Ngày trả phòng được xử lý trước ngày nhận phòng
                    return $a['change'] <=> $b['change'];
                });

                $dangDat = 0;
                $datNhieuNhat = 0;

                foreach ($roomEvents as $event) {
                    $dangDat += $event['change'];
                    $datNhieuNhat = max($datNhieuNhat, $dangDat);
                }

                $conTrong = max(0, $soLuong - $datNhieuNhat);

                $ketQua[] = [
                    'room_name' => $room['room_name'],
                    'homestay_name' => $room['homestay_name'],
                    'quantity' => $soLuong,
                    'booked' => $datNhieuNhat,
                    'available' => $conTrong
                ];
            }
        }
    }
}

$rootPrefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">

    <div class="mb-4">
        <h2 class="fw-bold">
            <i class="bi bi-calendar2-check text-primary"></i>
            Kiểm tra phòng trống
        </h2>

        <p class="text-muted">
            Kiểm tra số lượng phòng còn trống theo khoảng ngày khách muốn đặt.
        </p>
    </div>

    <!-- FORM KIỂM TRA -->
    <div class="card border-0 shadow-sm p-4 mb-4">

        <form method="GET">

            <div class="row g-3">

                <div class="col-md-4">
                    <label class="form-label fw-semibold">
                        Chọn homestay
                    </label>

                    <select name="homestay_id" class="form-select">
                        <option value="0">Tất cả homestay</option>

                        <?php foreach ($homestays as $home): ?>
                            <option
                                value="<?= (int)$home['id'] ?>"
                                <?= $homestayId === (int)$home['id'] ? 'selected' : '' ?>
                            >
                                <?= htmlspecialchars($home['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">
                        Ngày nhận phòng
                    </label>

                    <input
                        type="date"
                        name="check_in"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= htmlspecialchars($checkIn) ?>"
                        required
                    >
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-semibold">
                        Ngày trả phòng
                    </label>

                    <input
                        type="date"
                        name="check_out"
                        class="form-control"
                        min="<?= date('Y-m-d') ?>"
                        value="<?= htmlspecialchars($checkOut) ?>"
                        required
                    >
                </div>

                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search"></i>
                        Kiểm tra
                    </button>
                </div>

            </div>

        </form>
    </div>

    <?php if ($loi !== ''): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($loi) ?>
        </div>
    <?php endif; ?>

    <?php if ($daKiemTra): ?>

        <h5 class="fw-bold mb-3">
            Kết quả kiểm tra
        </h5>

        <div class="alert alert-info">
            Khoảng thời gian:
            <strong>
                <?= date('d/m/Y', strtotime($checkIn)) ?>
                -
                <?= date('d/m/Y', strtotime($checkOut)) ?>
            </strong>
        </div>

        <?php if (empty($ketQua)): ?>

            <div class="alert alert-warning">
                Không tìm thấy phòng nào thuộc homestay của ông.
            </div>

        <?php else: ?>

            <div class="table-responsive">
                <table class="table table-bordered table-hover bg-white align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>Homestay</th>
                            <th>Loại phòng</th>
                            <th class="text-center">Tổng phòng</th>
                            <th class="text-center">Đặt nhiều nhất cùng lúc</th>
                            <th class="text-center">Còn trống</th>
                            <th class="text-center">Tình trạng</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($ketQua as $item): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars($item['homestay_name']) ?>
                                </td>

                                <td class="fw-semibold">
                                    <?= htmlspecialchars($item['room_name']) ?>
                                </td>

                                <td class="text-center">
                                    <?= $item['quantity'] ?>
                                </td>

                                <td class="text-center">
                                    <?= $item['booked'] ?>
                                </td>

                                <td class="text-center fw-bold">
                                    <?= $item['available'] ?>
                                </td>

                                <td class="text-center">
                                    <?php if ($item['available'] > 0): ?>
                                        <span class="badge bg-success">
                                            Còn phòng
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">
                                            Hết phòng
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>

                </table>
            </div>

        <?php endif; ?>

    <?php endif; ?>

    <a href="index.php" class="btn btn-outline-secondary mt-3">
        <i class="bi bi-arrow-left"></i>
        Quay lại trang quản lý
    </a>

</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>