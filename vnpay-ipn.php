<?php

require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/vnpay-config.php';

header('Content-Type: application/json');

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

if (!hash_equals($checkHash, $vnp_SecureHash)) {
    echo json_encode([
        'RspCode' => '97',
        'Message' => 'Invalid signature'
    ]);
    exit;
}

$txnRef = $vnp_Params['vnp_TxnRef'] ?? '';
$responseCode = $vnp_Params['vnp_ResponseCode'] ?? '';
$transactionStatus = $vnp_Params['vnp_TransactionStatus'] ?? '';
$amount = (int)($vnp_Params['vnp_Amount'] ?? 0);
$transactionNo = $vnp_Params['vnp_TransactionNo'] ?? '';

try {
    $conn->beginTransaction();

    $stmt = $conn->prepare("
        SELECT *
        FROM payments
        WHERE transaction_code = ?
        FOR UPDATE
    ");

    $stmt->execute([$txnRef]);
    $payment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        $conn->rollBack();

        echo json_encode([
            'RspCode' => '01',
            'Message' => 'Payment not found'
        ]);
        exit;
    }

    if ((int)round((float)$payment['amount'] * 100) !== $amount) {
        $conn->rollBack();

        echo json_encode([
            'RspCode' => '04',
            'Message' => 'Invalid amount'
        ]);
        exit;
    }

    if ($payment['status'] === 'success') {
        $conn->commit();

        echo json_encode([
            'RspCode' => '00',
            'Message' => 'Confirm Success'
        ]);
        exit;
    }

    if ($responseCode === '00' && $transactionStatus === '00') {
        $stmt = $conn->prepare("
            UPDATE payments
            SET status = 'success',
                response_code = ?,
                transaction_no = ?,
                paid_at = NOW()
            WHERE id = ?
        ");

        $stmt->execute([
            $responseCode,
            $transactionNo,
            $payment['id']
        ]);
    } else {
        $stmt = $conn->prepare("
            UPDATE payments
            SET status = 'failed',
                response_code = ?,
                transaction_no = ?
            WHERE id = ?
        ");

        $stmt->execute([
            $responseCode,
            $transactionNo,
            $payment['id']
        ]);
    }

    $conn->commit();

    echo json_encode([
        'RspCode' => '00',
        'Message' => 'Confirm Success'
    ]);

} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    echo json_encode([
        'RspCode' => '99',
        'Message' => 'Unknown error'
    ]);
}
