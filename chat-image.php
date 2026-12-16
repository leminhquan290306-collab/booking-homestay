<?php
session_start();

require_once __DIR__ . '/inc/config.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$messageId = (int) ($_GET['id'] ?? 0);

if ($messageId <= 0) {
    http_response_code(404);
    exit;
}

$stmt = $conn->prepare("
    SELECT image_data, image_mime
    FROM messages
    WHERE id = ?
      AND (sender_id = ? OR receiver_id = ?)
      AND revoked_at IS NULL
      AND image_data IS NOT NULL
    LIMIT 1
");

$stmt->execute([$messageId, $userId, $userId]);
$image = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$image) {
    http_response_code(404);
    exit;
}

$allowedTypes = [
    'image/jpeg',
    'image/png',
    'image/webp'
];

if (!in_array($image['image_mime'], $allowedTypes, true)) {
    http_response_code(415);
    exit;
}

header('Content-Type: ' . $image['image_mime']);
header('Content-Length: ' . strlen($image['image_data']));
header('Cache-Control: private, no-store');

echo $image['image_data'];
exit;
