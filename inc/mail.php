<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

function guiMaOTP($emailNhan, $maOTP)
{
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;

        $mail->Username = getenv('MAIL_USERNAME') ?: '';
        $mail->Password = getenv('MAIL_PASSWORD') ?: '';
        if (empty($mail->Username) || empty($mail->Password)) {
    error_log('Chưa cấu hình MAIL_USERNAME hoặc MAIL_PASSWORD.');
    return false;
}
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom($mail->Username, 'Booking Homestay');
        $mail->addAddress($emailNhan);

        $mail->isHTML(true);
        $mail->Subject = 'Ma xac nhan Booking Homestay';

        $mail->Body = '
            <div style="font-family:Arial;padding:20px">
                <h2>Booking Homestay</h2>
                <p>Mã xác nhận Gmail của bạn là:</p>
                <h1 style="color:#123b6d;letter-spacing:5px">'
                    . htmlspecialchars($maOTP, ENT_QUOTES, 'UTF-8') .
                '</h1>
                <p>Mã có hiệu lực trong 5 phút.</p>
                <p>Nếu bạn không thực hiện yêu cầu này, hãy bỏ qua email.</p>
            </div>
        ';

        $mail->send();
        return true;

    } catch (Exception $e) {
        error_log('Lỗi gửi OTP: ' . $mail->ErrorInfo);
        return false;
    }
}