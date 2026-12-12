<?php

namespace App\Services;

use App\Core\HttpException;

final class MidtransService {
    private static function serverKey(): string {
        $raw = (string) ($_ENV['MIDTRANS_SERVER_KEY'] ?? getenv('MIDTRANS_SERVER_KEY') ?: '');
        $key = trim($raw, " \t\n\r\0\x0B\"'");
        if ($key === '') {
            throw new HttpException(500, 'MIDTRANS_SERVER_KEY belum dikonfigurasi di .env.');
        }

        return $key;
    }

    private static function isProduction(): bool {
        $val = strtolower((string) ($_ENV['MIDTRANS_IS_PRODUCTION'] ?? getenv('MIDTRANS_IS_PRODUCTION') ?: 'false'));

        return in_array($val, ['1', 'true', 'yes'], true);
    }

    /**
     * Meminta Snap Token ke API Midtrans.
     * @return array{token: string, redirect_url: string}
     */
    public static function createSnapToken(array $payload): array {
        if (!empty($payload['enabled_payments']) && is_array($payload['enabled_payments'])) {
            $payload['enabled_payments'] = array_values(array_unique(array_map(
                static fn($ch) => $ch === 'qris' ? 'other_qris' : $ch,
                $payload['enabled_payments']
            )));
        }

        $baseUrl = self::isProduction()
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        $auth = base64_encode(self::serverKey() . ':');

        $ch = curl_init($baseUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Basic ' . $auth,
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT        => 20,
        ]);

        $raw      = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new HttpException(502, 'Gagal terhubung ke Midtrans: ' . $curlErr);
        }

        $data = json_decode($raw, true);
        if ($httpCode < 200 || $httpCode >= 300 || empty($data['token'])) {
            $errMsg = is_array($data['error_messages'] ?? null)
                ? implode(', ', $data['error_messages'])
                : 'Gagal membuat transaksi Midtrans.';
            throw new HttpException(502, 'Midtrans error: ' . $errMsg);
        }

        return [
            'token'        => (string) $data['token'],
            'redirect_url' => (string) ($data['redirect_url'] ?? ''),
        ];
    }

    /**
     * Validasi signature_key dari Webhook Notification Midtrans.
     * Rumus resmi Midtrans: SHA512(order_id + status_code + gross_amount + ServerKey)
     */
    public static function verifySignature(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey
    ): bool {
        $expected = hash('sha512', $orderId . $statusCode . $grossAmount . self::serverKey());

        return hash_equals($expected, $signatureKey);
    }
}