<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

// ==============================
// KIỂM TRA QUYỀN CHỦ HOMESTAY
// ==============================
if (!isset($_SESSION['user_id'])) {
    header('Location: ../dang-nhap.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'owner') {
    header('Location: ../index.php');
    exit;
}

$ownerId = (int) $_SESSION['user_id'];

// ==============================
// LẤY DANH SÁCH CUỘC HỘI THOẠI
// ==============================
$stmt = $conn->prepare("
    SELECT
        conv.homestay_id,
        conv.customer_id,
        h.name AS homestay_name,
        u.full_name AS customer_name,
        m.message AS last_message,
        m.created_at AS last_time,

        (
            SELECT COUNT(*)
            FROM messages unread
            WHERE unread.homestay_id = conv.homestay_id
              AND unread.sender_id = conv.customer_id
              AND unread.receiver_id = ?
              AND unread.is_read = 0
        ) AS unread_count

    FROM (
        SELECT
            homestay_id,
            CASE
                WHEN sender_id = ? THEN receiver_id
                ELSE sender_id
            END AS customer_id,
            MAX(id) AS last_message_id

        FROM messages

        WHERE sender_id = ?
           OR receiver_id = ?

        GROUP BY
            homestay_id,
            customer_id
    ) conv

    INNER JOIN homestays h
        ON h.id = conv.homestay_id
       AND h.owner_id = ?

    INNER JOIN users u
        ON u.id = conv.customer_id

    INNER JOIN messages m
        ON m.id = conv.last_message_id

    ORDER BY m.id DESC
");

$stmt->execute([
    $ownerId,
    $ownerId,
    $ownerId,
    $ownerId,
    $ownerId
]);

$conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Tổng tin nhắn chưa đọc
$totalUnread = 0;

foreach ($conversations as $conversation) {
    $totalUnread += (int) $conversation['unread_count'];
}

// ==============================
// GIAO DIỆN
// ==============================
$rootPrefix = '../';

require_once __DIR__ . '/../inc/header.php';
?>

<div class="container py-5">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">

        <div>
            <h2 class="fw-bold mb-1">
                <i class="bi bi-chat-dots text-primary"></i>
                Tin nhắn
            </h2>

            <p class="text-muted mb-0">
                Trao đổi với khách hàng quan tâm Homestay của bạn
            </p>
        </div>

        <?php if ($totalUnread > 0): ?>
            <span class="badge bg-danger fs-6">
                <?= $totalUnread ?> tin chưa đọc
            </span>
        <?php endif; ?>

    </div>

    <div class="card border-0 shadow-sm rounded-4">

        <div class="card-body p-0">

            <?php if (empty($conversations)): ?>

                <div class="text-center py-5">

                    <i class="bi bi-chat-square-text text-muted"
                       style="font-size: 60px;"></i>

                    <h5 class="mt-3">
                        Chưa có tin nhắn
                    </h5>

                    <p class="text-muted">
                        Khi khách hàng nhắn tin, cuộc hội thoại sẽ xuất hiện ở đây.
                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($conversations as $conversation): ?>

                    <a
                        href="chat-chu.php?homestay_id=<?= (int)$conversation['homestay_id'] ?>&customer_id=<?= (int)$conversation['customer_id'] ?>"
                        class="text-decoration-none text-dark"
                    >

                        <div class="d-flex align-items-center gap-3 p-3 border-bottom">

                            <!-- AVATAR -->
                            <div
                                class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center flex-shrink-0"
                                style="width:55px;height:55px;"
                            >
                                <i class="bi bi-person-fill fs-4"></i>
                            </div>

                            <!-- THÔNG TIN -->
                            <div class="flex-grow-1 overflow-hidden">

                                <div class="d-flex justify-content-between gap-2">

                                    <h6 class="fw-bold mb-1 text-truncate">
                                        <?= htmlspecialchars($conversation['customer_name']) ?>
                                    </h6>

                                    <small class="text-muted flex-shrink-0">
                                        <?= date('d/m H:i', strtotime($conversation['last_time'])) ?>
                                    </small>

                                </div>

                                <div class="small text-primary mb-1 text-truncate">
                                    <?= htmlspecialchars($conversation['homestay_name']) ?>
                                </div>

                                <div class="text-muted small text-truncate">
                                    <?= htmlspecialchars($conversation['last_message']) ?>
                                </div>

                            </div>

                            <!-- TIN CHƯA ĐỌC -->
                            <?php if ((int)$conversation['unread_count'] > 0): ?>

                                <span class="badge bg-danger rounded-pill">
                                    <?= (int)$conversation['unread_count'] ?>
                                </span>

                            <?php endif; ?>

                        </div>

                    </a>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>