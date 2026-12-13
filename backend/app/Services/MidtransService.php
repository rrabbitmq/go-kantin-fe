<?php

namespace App\Services;

use App\Core\HttpException;

final class MidtransService {
    private static ?array $parsedEnvCache = null;

    private static function loadFallbackEnv(): array {
        if (self::$parsedEnvCache !== null) {
            return self::$parsedEnvCache;
        }

        $vars = [];
        $candidates = [
            dirname(__DIR__, 3) . '/.env',
            dirname(__DIR__, 2) . '/.env',
        ];

        foreach ($candidates as $file) {
            if (!is_file($file) || !is_readable($file)) {
                continue;
            }
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
                if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                $v = trim($v, " \t\n\r\0\x0B\"'");
                if ($k !== '' && $v !== '') {
                    $vars[$k] = $v;
                }
            }
        }

        self::$parsedEnvCache = $vars;
        return $vars;
    }

    private static function readEnv(string $name): string {
        $raw = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
        if ($raw !== false && $raw !== null && trim((string) $raw) !== '') {
            return trim((string) $raw, " \t\n\r\0\x0B\"'");
        }

        $fallback = self::loadFallbackEnv();
        return $fallback[$name] ?? '';
    }

    private static function serverKey(): string {
        $key = self::readEnv('MIDTRANS_SERVER_KEY');
        if ($key === '') {
            throw new HttpException(500, 'MIDTRANS_SERVER_KEY belum dikonfigurasi di .env.');
        }

        return $key;
    }

    private static function signatureKey(): string {
        $key = self::readEnv('MIDTRANS_SIGNATURE_SECRET_KEY');
        if ($key === '') {
            $key = self::readEnv('MIDTRANS_SIGNATURE_KEY');
        }

        return $key !== '' ? $key : self::serverKey();
    }

    private static function isProduction(): bool {
        $val = strtolower(self::readEnv('MIDTRANS_IS_PRODUCTION') ?: 'false');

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
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 10,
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
     * Cek status transaksi langsung ke API Midtrans (GET /v2/{order_id}/status).
     */
    public static function getTransactionStatus(string $orderId): array {
        $baseUrl = self::isProduction()
            ? 'https://api.midtrans.com/v2/' . rawurlencode($orderId) . '/status'
            : 'https://api.sandbox.midtrans.com/v2/' . rawurlencode($orderId) . '/status';

        $auth = base64_encode(self::serverKey() . ':');

        $ch = curl_init($baseUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'Authorization: Basic ' . $auth,
            ],
            CURLOPT_TIMEOUT        => 15,
        ]);

        $raw      = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new HttpException(502, 'Gagal mengecek status Midtrans: ' . $curlErr);
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || $httpCode >= 500) {
            throw new HttpException(502, 'Respons status Midtrans tidak valid.');
        }

        return $data;
    }

    /**
     * Validasi signature_key dari Webhook Notification Midtrans.
     */
    public static function verifySignature(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey
    ): bool {
        $base = $orderId . $statusCode . $grossAmount;

        $expectedSig = hash('sha512', $base . self::signatureKey());
        if (hash_equals($expectedSig, $signatureKey)) {
            return true;
        }

        $expectedSrv = hash('sha512', $base . self::serverKey());
        return hash_equals($expectedSrv, $signatureKey);
    }

    /**
     * Metadata diagnostik aman (tanpa menampilkan secret key).
     */
    public static function debugSignatureInfo(string $orderId, string $statusCode, string $grossAmount): array {
        $sigKey = self::readEnv('MIDTRANS_SIGNATURE_SECRET_KEY') ?: self::readEnv('MIDTRANS_SIGNATURE_KEY');
        $srvKey = self::readEnv('MIDTRANS_SERVER_KEY');
        $base   = $orderId . $statusCode . $grossAmount;

        return [
            'active_file'     => __FILE__,
            'has_sig_key'     => $sigKey !== '',
            'sig_key_len'     => strlen($sigKey),
            'has_srv_key'     => $srvKey !== '',
            'srv_key_len'     => strlen($srvKey),
            'expected_prefix' => substr(hash('sha512', $base . self::signatureKey()), 0, 10),
        ];
    }
}