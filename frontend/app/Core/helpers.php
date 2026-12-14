<?php

function gk_h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Origin API untuk fetch browser, tanpa suffix /api. */
function gk_api_browser_base(): string
{
    static $base = null;
    if ($base === null) {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
        $url = rtrim((string) ($config['api_base_url'] ?? 'https://api.go-kantin.id/api'), '/');
        $base = preg_replace('#/api$#', '', $url) ?: $url;
    }

    return $base;
}

/**
 * Pop-up staf muncul saat login pertama sesi, atau saat siklus 3 jam mengizinkan.
 *
 * @param array<string, mixed>|null $popup
 */
function gk_should_show_staff_popup(?array $popup, bool $periodicShow, string $sessionKey): bool
{
    if ($popup === null) {
        return false;
    }

    $show = $periodicShow || empty($_SESSION[$sessionKey]);
    if ($show) {
        $_SESSION[$sessionKey] = true;
    }

    return $show;
}

function gk_format_rupiah($amount, bool $withSpace = false): string
{
    $n = (int) round((float) $amount);
    $formatted = number_format($n, 0, ',', '.');
    return $withSpace ? 'Rp ' . $formatted : 'Rp' . $formatted;
}

function gk_avatar_letter(string $name): string
{
    $name = trim($name);
    return $name !== '' ? strtoupper(mb_substr($name, 0, 1)) : '?';
}

function gk_queue_label(int $count, int $threshold = 30): string
{
    if ($count > $threshold) {
        return 'Ramai';
    }
    if ($count >= 15) {
        return 'Lancar';
    }
    return 'Sepi';
}

/** Label kepadatan dari persen kapasitas slot (0–100). */
function gk_queue_density_label(int $persen): string
{
    if ($persen >= 100) {
        return 'Penuh';
    }
    if ($persen >= 81) {
        return 'Ramai';
    }
    if ($persen >= 41) {
        return 'Sedang';
    }
    return 'Sepi';
}

function gk_queue_density_message(string $label): string
{
    return match ($label) {
        'Penuh' => 'Kapasitas pesanan sudah penuh',
        'Ramai' => 'Kapasitas pesanan hampir penuh',
        default => 'Kapasitas pesanan masih tersedia',
    };
}

/** Modifier CSS untuk badge/kartu kepadatan. */
function gk_queue_density_tone(string $label): string
{
    return match ($label) {
        'Penuh' => 'penuh',
        'Ramai' => 'ramai',
        'Sedang' => 'sedang',
        default => 'sepi',
    };
}

function gk_normalize_order_status(string $status): string
{
    $map = [
        'menunggu_pembayaran' => 'menunggu_pembayaran',
        'dibayar' => 'received',
        'diproses' => 'processing',
        'siap_diambil' => 'ready',
        'selesai' => 'done',
        'dibatalkan' => 'cancelled',
        'received' => 'received',
        'processing' => 'processing',
        'ready' => 'ready',
        'done' => 'done',
        'cancelled' => 'cancelled',
    ];

    return $map[$status] ?? $status;
}

/** Index stepper: Diterima=0, Dibuat=1, Siap Ambil=2, Selesai=3. Batal = -1. */
function gk_order_step_index(string $status): int
{
    return match (gk_normalize_order_status($status)) {
        'menunggu_pembayaran', 'received' => 0,
        'processing' => 1,
        'ready' => 2,
        'done' => 3,
        default => -1,
    };
}

function gk_order_status_label(string $status): string
{
    $normalized = gk_normalize_order_status($status);
    $map = [
        'menunggu_pembayaran' => 'Menunggu Pembayaran',
        'received' => 'Diterima',
        'dibayar' => 'Diterima',
        'processing' => 'Sedang Diproses',
        'diproses' => 'Sedang Diproses',
        'ready' => 'Siap Ambil',
        'siap_diambil' => 'Siap Ambil',
        'done' => 'Selesai',
        'selesai' => 'Selesai',
        'cancelled' => 'Dibatalkan',
        'dibatalkan' => 'Dibatalkan',
    ];

    return $map[$normalized] ?? ($map[$status] ?? $status);
}

function gk_order_badge_class(string $status): string
{
    $normalized = gk_normalize_order_status($status);
    $map = [
        'menunggu_pembayaran' => 'gk-badge-warn',
        'received' => 'gk-badge-warn',
        'processing' => 'gk-badge-warn',
        'ready' => 'gk-badge-ready',
        'done' => 'gk-badge-done',
        'cancelled' => 'gk-badge-cancel',
    ];

    return $map[$normalized] ?? 'gk-badge-warn';
}

function gk_filter_class_for_category(string $slug): string
{
    $map = [
        'makanan' => 'main-dishes',
        'minuman' => 'drinks',
        'snack' => 'desserts',
    ];

    return $map[strtolower($slug)] ?? 'main-dishes';
}

function gk_format_date(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }

    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    return date('j', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function gk_format_order_datetime(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }

    return gk_format_date($datetime) . ' • ' . date('H:i', $ts);
}

function gk_ingredient_spans(string $ingredients): string
{
    $parts = array_filter(array_map('trim', explode(',', $ingredients)));
    if (!$parts) {
        return gk_h($ingredients);
    }

    $html = [];
    foreach ($parts as $part) {
        $html[] = '<span>' . gk_h($part) . '</span>';
    }

    return implode(', ', $html);
}

function gk_flash(?string $key = null, $default = null)
{
    if (!isset($_SESSION['_flash'])) {
        return $key === null ? [] : $default;
    }

    if ($key === null) {
        $all = $_SESSION['_flash'];
        unset($_SESSION['_flash']);
        return $all;
    }

    if (!array_key_exists($key, $_SESSION['_flash'])) {
        return $default;
    }

    $value = $_SESSION['_flash'][$key];
    unset($_SESSION['_flash'][$key]);
    return $value;
}

function gk_flash_set(string $key, $value): void
{
    $_SESSION['_flash'][$key] = $value;
}

function gk_csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf'];
}

function gk_csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . gk_h(gk_csrf_token()) . '">';
}

function gk_csrf_valid(): bool
{
    $token = (string) ($_POST['_csrf'] ?? '');

    return $token !== '' && hash_equals(gk_csrf_token(), $token);
}

if (!function_exists('gk_jam_operasional')) {
    /**
     * Mengambil jam operasional aktif dari tabel profil_penjual di database.
     *
     * @return array{jam_buka: string, jam_tutup: string, status_buka: bool, label: string}
     */
    function gk_jam_operasional(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $default = [
            'jam_buka'    => '08:00',
            'jam_tutup'   => '15:00',
            'status_buka' => true,
            'label'       => '08.00 - 15.00 WIB',
        ];

        try {
            if (class_exists(\App\Core\Database::class) && \App\Core\Database::available()) {
                $pdo  = \App\Core\Database::connection();
                $stmt = $pdo->query(
                    "SELECT pp.jam_buka, pp.jam_tutup, pp.status_buka
                     FROM profil_penjual pp
                     LEFT JOIN user_roles ur ON ur.id_user = pp.id_user
                     LEFT JOIN roles r ON r.id_role = ur.id_role
                     ORDER BY (r.nama_role = 'admin_penjual') DESC, pp.id_profil_penjual ASC
                     LIMIT 1"
                );
                $row = $stmt ? $stmt->fetch(\PDO::FETCH_ASSOC) : false;

                if (is_array($row) && !empty($row['jam_buka']) && !empty($row['jam_tutup'])) {
                    $bukaRaw  = substr((string) $row['jam_buka'], 0, 5);
                    $tutupRaw = substr((string) $row['jam_tutup'], 0, 5);

                    $bukaFmt  = str_replace(':', '.', $bukaRaw);
                    $tutupFmt = str_replace(':', '.', $tutupRaw);

                    $statusBuka = isset($row['status_buka'])
                        ? filter_var($row['status_buka'], FILTER_VALIDATE_BOOLEAN)
                        : true;

                    $cached = [
                        'jam_buka'    => $bukaRaw,
                        'jam_tutup'   => $tutupRaw,
                        'status_buka' => $statusBuka,
                        'label'       => $bukaFmt . ' - ' . $tutupFmt . ' WIB',
                    ];
                    return $cached;
                }
            }
        } catch (\Throwable $e) {
            error_log('gk_jam_operasional: ' . $e->getMessage());
        }

        $cached = $default;
        return $cached;
    }
}