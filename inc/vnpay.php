<?php

require_once __DIR__ . '/vnpay-config.php';

function taoUrlThanhToanVNPay(
    int $bookingId,
    float $amount,
    string $orderInfo,
    string $txnRef
): string {
    $inputData = [
        'vnp_Version' => VNP_VERSION,
        'vnp_Command' => VNP_COMMAND,
        'vnp_TmnCode' => VNP_TMN_CODE,
        'vnp_Amount' => (int) round($amount * 100),
        'vnp_CurrCode' => VNP_CURRENCY,
        'vnp_TxnRef' => $txnRef,
        'vnp_OrderInfo' => $orderInfo,
        'vnp_OrderType' => VNP_ORDER_TYPE,
        'vnp_Locale' => VNP_LOCALE,
        'vnp_ReturnUrl' => VNP_RETURN_URL,
        'vnp_IpAddr' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        'vnp_CreateDate' => date('YmdHis'),
    ];

    ksort($inputData);

    $hashData = '';
    $query = '';

    foreach ($inputData as $key => $value) {
        $hashData .= ($hashData ? '&' : '') .
            urlencode($key) . '=' . urlencode($value);

        $query .= ($query ? '&' : '') .
            urlencode($key) . '=' . urlencode($value);
    }

    $secureHash = hash_hmac(
        'sha512',
        $hashData,
        VNP_HASH_SECRET
    );

    return VNP_URL . '?' . $query .
        '&vnp_SecureHash=' . $secureHash;
}
