<?php
session_start();

require_once __DIR__ . '/../inc/config.php';

// ==============================
// KIỂM TRA ĐĂNG NHẬP CHỦ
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

$homestayId = (int) ($_GET['homestay_id'] ?? 0);
$customerId = (int) ($_GET['customer_id'] ?? 0);

// ==============================
// KIỂM TRA HOMESTAY THUỘC CHỦ
// ==============================
$stmt = $conn->prepare("
    SELECT id, name
    FROM homestays
    WHERE id = ?
      AND owner_id = ?
    LIMIT 1
");

$stmt->execute([$homestayId, $ownerId]);
$homestay = $stmt->fetch();

if (!$homestay) {
    die('Homestay không hợp lệ hoặc không thuộc quyền quản lý của bạn.');
}

// ==============================
// KIỂM TRA KHÁCH HÀNG
// ==============================
$stmt = $conn->prepare("
    SELECT id, full_name
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$customerId]);
$customer = $stmt->fetch();

if (!$customer) {
    die('Khách hàng không tồn tại.');
}

// Kiểm tra khách có đặt phòng tại homestay này không
$stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM bookings b
    INNER JOIN rooms r ON b.room_id = r.id
    WHERE b.user_id = ?
      AND r.homestay_id = ?
");

$stmt->execute([$customerId, $homestayId]);

if ((int)$stmt->fetchColumn() <= 0) {
    die('Khách hàng chưa có đơn đặt phòng tại homestay này.');
}
// ==============================
// CSRF
// ==============================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// ==============================
// JSON
// ==============================
function chatChuJson($data)
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ==============================
// TẢI TIN NHẮN
// ==============================
if (isset($_GET['action']) && $_GET['action'] === 'load') {

    // Đánh dấu tin khách gửi đã đọc
    $stmt = $conn->prepare("
        UPDATE messages
        SET is_read = 1
        WHERE homestay_id = ?
          AND sender_id = ?
          AND receiver_id = ?
          AND is_read = 0
    ");

    $stmt->execute([
        $homestayId,
        $customerId,
        $ownerId
    ]);

    // Lấy 100 tin nhắn gần nhất
    $stmt = $conn->prepare("
        SELECT
            id,
            sender_id,
            receiver_id,
            message,
            image_path,
            revoked_at,
            created_at
        FROM messages
        WHERE homestay_id = ?
          AND (
                (sender_id = ? AND receiver_id = ?)
                OR
                (sender_id = ? AND receiver_id = ?)
          )
        ORDER BY id DESC
        LIMIT 100
    ");

    $stmt->execute([
        $homestayId,
        $ownerId,
        $customerId,
        $customerId,
        $ownerId
    ]);

    $messages = array_reverse(
        $stmt->fetchAll(PDO::FETCH_ASSOC)
    );

    chatChuJson([
        'success' => true,
        'messages' => $messages
    ]);
}

// ==============================
// GỠ ẢNH / THU HỒI TIN NHẮN
// ==============================
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['action'] ?? '', ['remove_image', 'revoke_message'], true)
) {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $token)) {
        chatChuJson([
            'success' => false,
            'message' => 'Phiên làm việc hết hạn. Vui lòng tải lại trang.'
        ]);
    }

    $messageId = (int) ($_POST['message_id'] ?? 0);
    $action = $_POST['action'];

    $stmt = $conn->prepare("
        SELECT id, image_path, revoked_at
        FROM messages
        WHERE id = ?
          AND sender_id = ?
          AND receiver_id = ?
          AND homestay_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $messageId,
        $ownerId,
        $customerId,
        $homestayId
    ]);

    $targetMessage = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$targetMessage || $targetMessage['revoked_at'] !== null) {
        chatChuJson([
            'success' => false,
            'message' => 'Không tìm thấy tin nhắn hoặc tin nhắn đã được thu hồi.'
        ]);
    }

    if ($action === 'remove_image') {
        if (empty($targetMessage['image_path'])) {
            chatChuJson([
                'success' => false,
                'message' => 'Tin nhắn không có ảnh để gỡ.'
            ]);
        }

        $imageName = basename($targetMessage['image_path']);
        $imageFile = __DIR__ . '/../uploads/chat/' . $imageName;

        $stmt = $conn->prepare("
            UPDATE messages
            SET image_path = NULL
            WHERE id = ?
              AND sender_id = ?
              AND revoked_at IS NULL
        ");

        $stmt->execute([$messageId, $ownerId]);

        if (is_file($imageFile)) {
            unlink($imageFile);
        }

        chatChuJson([
            'success' => true,
            'message' => 'Đã gỡ ảnh khỏi tin nhắn.'
        ]);
    }

    // Thu hồi toàn bộ tin nhắn
    $imageName = basename($targetMessage['image_path'] ?? '');
    $imageFile = __DIR__ . '/../uploads/chat/' . $imageName;

    $stmt = $conn->prepare("
        UPDATE messages
        SET message = 'Tin nhắn đã được thu hồi.',
            image_path = NULL,
            revoked_at = NOW()
        WHERE id = ?
          AND sender_id = ?
          AND receiver_id = ?
          AND homestay_id = ?
          AND revoked_at IS NULL
    ");

    $stmt->execute([
        $messageId,
        $ownerId,
        $customerId,
        $homestayId
    ]);

    if ($imageName !== '' && is_file($imageFile)) {
        unlink($imageFile);
    }

    chatChuJson([
        'success' => true,
        'message' => 'Đã thu hồi tin nhắn.'
    ]);
}

// ==============================
// GỬI TIN NHẮN VÀ HÌNH ẢNH
// ==============================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Kiểm tra CSRF
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $token)) {
        chatChuJson([
            'success' => false,
            'message' => 'Phiên làm việc hết hạn. Vui lòng tải lại trang.'
        ]);
    }

    $message = trim($_POST['message'] ?? '');
    $imagePath = null;

    // Kiểm tra nội dung chữ
    if (mb_strlen($message, 'UTF-8') > 2000) {
        chatChuJson([
            'success' => false,
            'message' => 'Tin nhắn không được vượt quá 2000 ký tự.'
        ]);
    }

    // Kiểm tra ảnh đính kèm
    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {

        $file = $_FILES['image'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            chatChuJson([
                'success' => false,
                'message' => 'Có lỗi khi tải ảnh lên. Vui lòng thử lại.'
            ]);
        }

        // Giới hạn 5 MB
        if ($file['size'] > 5 * 1024 * 1024) {
            chatChuJson([
                'success' => false,
                'message' => 'Ảnh không được vượt quá 5 MB.'
            ]);
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            chatChuJson([
                'success' => false,
                'message' => 'File tải lên không hợp lệ.'
            ]);
        }

        // Kiểm tra MIME thực tế
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);

        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        if (!isset($allowedTypes[$mimeType])) {
            chatChuJson([
                'success' => false,
                'message' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.'
            ]);
        }

        // Tạo tên file ngẫu nhiên
        $fileName = bin2hex(random_bytes(16))
            . '.' . $allowedTypes[$mimeType];

        $uploadDir = __DIR__ . '/../uploads/chat/';

// Tạo thư mục nếu chưa tồn tại
if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        error_log('Không thể tạo thư mục upload: ' . $uploadDir);

        chatChuJson([
            'success' => false,
            'message' => 'Máy chủ không thể tạo thư mục lưu ảnh.'
        ]);
    }
}

// Kiểm tra quyền ghi
if (!is_writable($uploadDir)) {
    error_log('Thư mục upload không có quyền ghi: ' . $uploadDir);

    chatChuJson([
        'success' => false,
        'message' => 'Thư mục lưu ảnh không có quyền ghi.'
    ]);
}

$destination = $uploadDir . $fileName;

if (!move_uploaded_file($file['tmp_name'], $destination)) {
    error_log(
        'Không thể di chuyển ảnh: ' .
        'upload_error=' . $file['error'] .
        ', tmp=' . $file['tmp_name'] .
        ', destination=' . $destination
    );

    chatChuJson([
        'success' => false,
        'message' => 'Không thể lưu ảnh lên máy chủ.'
    ]);
}

        $imagePath = 'uploads/chat/' . $fileName;
    }

    // Phải có chữ hoặc ảnh
    if ($message === '' && $imagePath === null) {
        chatChuJson([
            'success' => false,
            'message' => 'Vui lòng nhập tin nhắn hoặc chọn ảnh.'
        ]);
    }

    // Lưu tin nhắn vào database
    try {

        $stmt = $conn->prepare("
            INSERT INTO messages (
                sender_id,
                receiver_id,
                homestay_id,
                message,
                image_path,
                is_read
            )
            VALUES (?, ?, ?, ?, ?, 0)
        ");

        $stmt->execute([
            $ownerId,
            $customerId,
            $homestayId,
            $message,
            $imagePath
        ]);

    } catch (PDOException $e) {

        // Xóa ảnh nếu lưu database thất bại
        if ($imagePath !== null && isset($destination) && is_file($destination)) {
            unlink($destination);
        }

        chatChuJson([
            'success' => false,
            'message' => 'Không thể lưu tin nhắn. Vui lòng thử lại.'
        ]);
    }

    // Tạo thông báo cho khách hàng
    $notificationMessage = $message !== ''
        ? mb_substr($message, 0, 150, 'UTF-8')
        : 'Đã gửi một hình ảnh.';

    $stmtThongBao = $conn->prepare("
        INSERT INTO notifications (
            user_id,
            booking_id,
            homestay_id,
            sender_id,
            title,
            message,
            is_read
        )
        VALUES (?, NULL, ?, ?, ?, ?, 0)
    ");

    $stmtThongBao->execute([
        $customerId,
        $homestayId,
        $ownerId,
        'Chủ Homestay đã gửi tin nhắn',
        $_SESSION['full_name'] . ': ' . $notificationMessage
    ]);

    chatChuJson([
        'success' => true,
        'message' => 'Gửi tin nhắn thành công.'
    ]);
}

// ==============================
// GIAO DIỆN
// ==============================
$rootPrefix = '../';

require_once __DIR__ . '/../inc/header.php';
?>

<style>
.chat-container {
    max-width: 900px;
    margin: auto;
}

.chat-box {
    height: 480px;
    overflow-y: auto;
    background: #f5f7fa;
    padding: 20px;
    border-radius: 12px;
}

.chat-message {
    display: flex;
    margin-bottom: 15px;
}

.chat-message.mine {
    justify-content: flex-end;
}

.chat-bubble {
    max-width: 75%;
    padding: 12px 16px;
    border-radius: 16px;
    overflow-wrap: anywhere;
}

.chat-message.mine .chat-bubble {
    background: #0d6efd;
    color: white;
    border-bottom-right-radius: 4px;
}

.chat-message.theirs .chat-bubble {
    background: white;
    color: #212529;
    border: 1px solid #dee2e6;
    border-bottom-left-radius: 4px;
}

.chat-time {
    font-size: 11px;
    opacity: 0.75;
    margin-top: 5px;
}

.chat-input-area {
    display: flex;
    gap: 10px;
    margin-top: 15px;
}

.chat-input-area textarea {
    resize: none;
}
.chat-image {
    display: block;
    max-width: 260px;
    max-height: 260px;
    width: auto;
    height: auto;
    object-fit: contain;
    border-radius: 10px;
    margin-top: 8px;
    cursor: pointer;
}

.chat-image-preview {
    max-width: 150px;
    max-height: 150px;
    object-fit: contain;
    border-radius: 8px;
    margin-top: 8px;
}
</style>

<div class="container py-5">

    <div class="chat-container">

        <a href="tin-nhan.php"
           class="btn btn-outline-secondary mb-3">
            <i class="bi bi-arrow-left"></i>
            Quay lại danh sách tin nhắn
        </a>

        <!-- THÔNG TIN CUỘC CHAT -->
        <div class="card shadow-sm mb-3">

            <div class="card-body">

                <h5 class="fw-bold mb-1">
                    <?= htmlspecialchars($customer['full_name']) ?>
                </h5>

                <div class="text-muted">
                    Homestay:
                    <?= htmlspecialchars($homestay['name']) ?>
                </div>

                <span class="badge bg-primary mt-2">
                    Đang trò chuyện với khách hàng
                </span>

            </div>

        </div>

        <!-- KHUNG CHAT -->
        <div class="card shadow-sm">

            <div class="card-body">

                <div id="chatBox" class="chat-box">

                    <div class="text-center text-muted">
                        Đang tải tin nhắn...
                    </div>

                </div>

                <!-- FORM -->
               
<form id="chatForm" class="chat-input-area" enctype="multipart/form-data">

    <div class="flex-grow-1">

        <textarea
            id="messageInput"
            name="message"
            class="form-control"
            rows="2"
            placeholder="Nhập tin nhắn trả lời khách..."
            maxlength="2000"
        ></textarea>

        <input
            type="file"
            id="imageInput"
            name="image"
            class="form-control mt-2"
            accept="image/jpeg,image/png,image/webp"
        >

        <div id="imagePreview"></div>

    </div>

    <button
        type="submit"
        class="btn btn-primary px-4"
        id="sendButton"
    >
        <i class="bi bi-send"></i>
        Gửi
    </button>

</form>


                <div id="chatNotice" class="small mt-2"></div>

            </div>

        </div>

    </div>

</div>

<script>
const chatBox = document.getElementById('chatBox');
const chatForm = document.getElementById('chatForm');
const messageInput = document.getElementById('messageInput');
const sendButton = document.getElementById('sendButton');
const chatNotice = document.getElementById('chatNotice');
const imageInput = document.getElementById('imageInput');
const imagePreview = document.getElementById('imagePreview');

const currentUserId = <?= $ownerId ?>;
const csrfToken = <?= json_encode($csrfToken) ?>;

let lastMessageId = 0;
imageInput.addEventListener('change', function () {
    imagePreview.innerHTML = '';

    const file = this.files[0];
    if (!file) return;

    const preview = document.createElement('img');
    preview.src = URL.createObjectURL(file);
    preview.className = 'chat-image-preview';
    preview.alt = 'Ảnh xem trước';

    const removeButton = document.createElement('button');
    removeButton.type = 'button';
    removeButton.className = 'btn btn-sm btn-outline-danger d-block mt-2';
    removeButton.textContent = 'Xóa ảnh';

    removeButton.addEventListener('click', function () {
        imageInput.value = '';
        imagePreview.innerHTML = '';
    });

    imagePreview.appendChild(preview);
    imagePreview.appendChild(removeButton);
});

// ==============================
// HIỂN THỊ TIN NHẮN
// ==============================
function renderMessages(messages) {

    chatBox.innerHTML = '';

    if (messages.length === 0) {

        chatBox.innerHTML = `
            <div class="text-center text-muted py-5">
                Chưa có tin nhắn.
            </div>
        `;

        lastMessageId = 0;
        return;
    }

    messages.forEach(msg => {

        const isMine = Number(msg.sender_id) === currentUserId;

        const wrapper = document.createElement('div');

        wrapper.className =
            'chat-message ' + (isMine ? 'mine' : 'theirs');

        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble';

       const content = document.createElement('div');

const isRevoked = Boolean(msg.revoked_at);

if (isRevoked) {
    content.textContent = 'Tin nhắn đã được thu hồi.';
    content.className = 'text-muted fst-italic';
} else {
    content.textContent = msg.message || '';

    // Hiển thị ảnh nếu có
    if (msg.image_path) {
        const image = document.createElement('img');

        image.src = '../' + msg.image_path;
        image.className = 'chat-image';
        image.alt = 'Ảnh đính kèm';
        image.loading = 'lazy';

        image.addEventListener('click', function () {
            window.open(image.src, '_blank');
        });

        bubble.appendChild(image);
    }

    // Chỉ người gửi mới được thao tác
    if (isMine) {
        const actions = document.createElement('div');
        actions.className = 'mt-2 d-flex gap-2 flex-wrap';

        if (msg.image_path) {
            const removeImageButton = document.createElement('button');
            removeImageButton.type = 'button';
            removeImageButton.className = 'btn btn-sm btn-outline-secondary';
            removeImageButton.textContent = 'Gỡ ảnh';

            removeImageButton.addEventListener('click', async function () {
                if (!confirm('Ông có chắc muốn gỡ ảnh này không?')) return;
                await handleMessageAction('remove_image', msg.id);
            });

            actions.appendChild(removeImageButton);
        }

        const revokeButton = document.createElement('button');
        revokeButton.type = 'button';
        revokeButton.className = 'btn btn-sm btn-outline-danger';
        revokeButton.textContent = 'Thu hồi';

        revokeButton.addEventListener('click', async function () {
            if (!confirm('Ông có chắc muốn thu hồi tin nhắn này không?')) return;
            await handleMessageAction('revoke_message', msg.id);
        });

        actions.appendChild(revokeButton);
        bubble.appendChild(actions);
    }
}

bubble.appendChild(content);

        const time = document.createElement('div');
        time.className = 'chat-time';

        const date = new Date(msg.created_at.replace(' ', 'T'));

        time.textContent = date.toLocaleString('vi-VN', {
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit'
        });

        bubble.appendChild(content);
        bubble.appendChild(time);

        wrapper.appendChild(bubble);
        chatBox.appendChild(wrapper);

        lastMessageId = Math.max(
            lastMessageId,
            Number(msg.id)
        );
    });

    chatBox.scrollTop = chatBox.scrollHeight;
}
// ==============================
// GỠ ẢNH / THU HỒI TIN NHẮN
// ==============================
async function handleMessageAction(action, messageId) {
    const formData = new FormData();

    formData.append('action', action);
    formData.append('message_id', messageId);
    formData.append('csrf_token', csrfToken);

    try {
        const response = await fetch(window.location.href, {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        chatNotice.textContent = data.message;
        chatNotice.className = data.success
            ? 'small mt-2 text-success'
            : 'small mt-2 text-danger';

        if (data.success) {
            await loadMessages();
        }
    } catch (error) {
        chatNotice.textContent = 'Không thể thực hiện thao tác. Vui lòng thử lại.';
        chatNotice.className = 'small mt-2 text-danger';
    }
}
// ==============================
// TẢI TIN NHẮN
// ==============================
async function loadMessages() {

    try {

        const response = await fetch(
            window.location.pathname +
            '?homestay_id=<?= $homestayId ?>&customer_id=<?= $customerId ?>&action=load'
        );

        const data = await response.json();

        if (data.success) {
            renderMessages(data.messages);
        }

    } catch (error) {

        console.error('Lỗi tải tin nhắn:', error);

    }
}

// ==============================
// GỬI TIN
// ==============================
chatForm.addEventListener('submit', async function(e) {

    e.preventDefault();

const message = messageInput.value.trim();
const imageFile = imageInput.files[0];

if (!message && !imageFile) {
    chatNotice.textContent = 'Vui lòng nhập tin nhắn hoặc chọn ảnh.';
    chatNotice.className = 'small mt-2 text-danger';
    return;
}

    sendButton.disabled = true;

    chatNotice.textContent = 'Đang gửi...';
    chatNotice.className = 'small mt-2 text-muted';

const formData = new FormData();

formData.append('message', message);
formData.append('csrf_token', csrfToken);

if (imageFile) {
    formData.append('image', imageFile);
}

    try {

        const response = await fetch(
            window.location.href,
            {
                method: 'POST',
                body: formData
            }
        );

        const data = await response.json();

if (data.success) {

    messageInput.value = '';
    imageInput.value = '';
    imagePreview.innerHTML = '';

    chatNotice.textContent = '';
    await loadMessages();

        } else {

            chatNotice.textContent = data.message;
            chatNotice.className = 'small mt-2 text-danger';

        }

    } catch (error) {

        chatNotice.textContent =
            'Không thể gửi tin nhắn. Vui lòng thử lại.';

        chatNotice.className = 'small mt-2 text-danger';

    } finally {

        sendButton.disabled = false;
        messageInput.focus();

    }
});

// Tải lần đầu
loadMessages();

// Tự động cập nhật mỗi 3 giây
setInterval(loadMessages, 3000);
</script>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>