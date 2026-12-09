<?php

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../../Libraries/PHPMailer/Exception.php';
require_once __DIR__ . '/../../Libraries/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../../Libraries/PHPMailer/SMTP.php';

final class MailerService {
    public static function send(string $toEmail, string $toName, string $subject, string $htmlBody): bool {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $host = (string) ($_ENV['MAIL_HOST'] ?? getenv('MAIL_HOST') ?: 'smtp.gmail.com');
        $port = (int) ($_ENV['MAIL_PORT'] ?? getenv('MAIL_PORT') ?: 587);
        $user = (string) ($_ENV['MAIL_USERNAME'] ?? getenv('MAIL_USERNAME') ?: '');
        $pass = (string) ($_ENV['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD') ?: '');
        $from = (string) ($_ENV['MAIL_FROM_ADDRESS'] ?? getenv('MAIL_FROM_ADDRESS') ?: $user);
        $name = (string) ($_ENV['MAIL_FROM_NAME'] ?? getenv('MAIL_FROM_NAME') ?: 'Go Kantin');

        if ($user === '' || $pass === '') {
            error_log('[MailerService] Konfigurasi MAIL_USERNAME / MAIL_PASSWORD belum diisi di .env');
            return false;
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = $host;
            $mail->SMTPAuth   = true;
            $mail->Username   = $user;
            $mail->Password   = $pass;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = $port;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom($from, $name);
            $mail->addAddress($toEmail, $toName !== '' ? $toName : $toEmail);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = self::wrapTemplate($subject, $htmlBody);
            $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody));

            return $mail->send();
        } catch (Exception $e) {
            error_log('[MailerService] Gagal kirim email ke ' . $toEmail . ': ' . $mail->ErrorInfo);
            return false;
        }
    }

    private static function wrapTemplate(string $title, string $content): string {
        return <<<HTML
        <div style="font-family: 'Segoe UI', Arial, sans-serif; max-width: 560px; margin: 0 auto; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden;">
            <div style="background-color: #f59e0b; color: #111827; padding: 18px 24px; font-weight: 700; font-size: 18px;">
                Go Kantin &mdash; {$title}
            </div>
            <div style="padding: 24px; color: #1f2937; font-size: 14px; line-height: 1.6;">
                {$content}
                <hr style="border: none; border-top: 1px solid #e5e7eb; margin: 20px 0;">
                <p style="font-size: 12px; color: #6b7280; margin: 0;">
                    Email ini dikirim otomatis oleh sistem Go Kantin. Mohon tidak membalas email ini.
                </p>
            </div>
        </div>
        HTML;
    }
}