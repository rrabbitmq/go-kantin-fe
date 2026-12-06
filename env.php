<?php
$rootPath = is_file(dirname(__DIR__) . '/env.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);

require_once $rootPath . '/env.php';
load_dotenv($rootPath);

/**
 * Membaca file .env dan memasukkan variabel
 * ke environment PHP agar bisa diakses dengan getenv().
 */
function load_dotenv(string $directory): void
{
    $envPath = rtrim($directory, DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . '.env';

    if (!is_file($envPath)) {
        throw new RuntimeException(
            "File .env tidak ditemukan: {$envPath}"
        );
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES);

    if ($lines === false) {
        throw new RuntimeException(
            "Gagal membaca file .env"
        );
    }

    foreach ($lines as $line) {
        $line = trim($line);

        // Lewati baris kosong dan komentar
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        // Mendukung format export KEY=value
        if (str_starts_with($line, 'export ')) {
            $line = substr($line, 7);
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);

        $name = trim($name);
        $value = trim($value);

        // Validasi nama variabel
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            continue;
        }

        // Hilangkan tanda kutip pembungkus
        if (
            strlen($value) >= 2 &&
            (
                ($value[0] === '"' && substr($value, -1) === '"') ||
                ($value[0] === "'" && substr($value, -1) === "'")
            )
        ) {
            $quote = $value[0];
            $value = substr($value, 1, -1);

            if ($quote === '"') {
                $value = stripcslashes($value);
            }
        } else {
            // Hilangkan komentar di akhir baris
            $value = preg_replace('/\s+#.*$/', '', $value) ?? $value;
            $value = trim($value);
        }

        // Pertahankan environment variable dari server
        if (getenv($name) !== false) {
            continue;
        }

        putenv("{$name}={$value}");

        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}
