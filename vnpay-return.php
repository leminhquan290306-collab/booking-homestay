<?php
session_start();

require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/vnpay-config.php';

$vnp_Params = $_GET;
$vnp_SecureHash = $vnp_Params['vnp_SecureHash'] ?? '';

unset($vnp_Params['vnp_SecureHash']);
unset($vnp_Params['vnp_SecureHashType']);

ksort($vnp_Params);

$hashData = '';

foreach ($vnp_Params as $key => $value) {
    $hashData .= ($hashData ? '&' : '') .
        urlencode($key) . '=' . urlencode($value);
}

$checkHash = hash_hmac(
    'sha512',
    $hashData,
    VNP_HASH_SECRET
);

$validSignature = hash_equals($checkHash, $vnp_SecureHash);

$success = false;
$message = '';

if (!$validSignature) {
    $message = 'Chữ ký giao dịch không hợp lệ.';
} elseif (($vnp_Params['vnp_ResponseCode'] ?? '') === '00'
    && ($vnp_Params['vnp_TransactionStatus'] ?? '') === '00') {
    $success = true;
    $message = 'Thanh toán thành công!';
} else {
    $message = 'Thanh toán không thành công hoặc đã bị hủy.';
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kết quả thanh toán</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="card shadow-sm mx-auto" style="max-width: 550px;">
        <div class="card-body text-center p-4">
            <h2 class="<?= $success ? 'text-success' : 'text-danger' ?>">
                <?= htmlspecialchars($message) ?>
            </h2>

            <?php if ($validSignature): ?>
                <p class="mt-3">
                    Mã giao dịch:
                    <?= htmlspecialchars($vnp_Params['vnp_TxnRef'] ?? '') ?>
                </p>

                <p>
                    Số tiền:
                    <?= number_format(
                        ((int)($vnp_Params['vnp_Amount'] ?? 0)) / 100,
                        0,
                        ',',
                        '.'
                    ) ?> VNĐ
                </p>
            <?php endif; ?>

            <a href="lich-su-dat-phong.php" class="btn btn-primary mt-3">
                Xem lịch sử đặt phòng
            </a>

            <a href="index.php" class="btn btn-outline-secondary mt-3">
                Về trang chủ
            </a>
        </div>
    </div>
</div>
</body>
</html>
