<?php
session_start();

require_once __DIR__ . '/inc/config.php';

$imageId = (int) ($_GET['id'] ?? 0);

if ($imageId <= 0) {
    http_response_code(404);
    exit;
}

$stmt = $conn->prepare("
    SELECT image_data, image_mime
    FROM homestays
    WHERE id = ?
      AND image_data IS NOT NULL
    LIMIT 1
");

$stmt->execute([$imageId]);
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
header('Cache-Control: public, max-age=3600');

echo $image['image_data'];
exit;
