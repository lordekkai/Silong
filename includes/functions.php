<?php
/**
 * SILONG - includes/functions.php
 * Small reusable helpers: output escaping, money, validation, flash messages,
 * settings and pagination.
 */

// Fallbacks so SILONG also runs on PHP builds without the mbstring extension (XAMPP has it).
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $s): int { return preg_match_all('/./us', $s) ?: 0; }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $s, int $start, ?int $length = null): string
    {
        preg_match_all('/./us', $s, $m);
        return implode('', array_slice($m[0], $start, $length));
    }
}

/** Escape text for HTML output (XSS protection). Use on EVERY printed value. */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Philippine Peso format: ₱2,500.00 */
function peso($amount): string
{
    return '₱' . number_format((float)$amount, 2);
}

function baseUrl(string $path = ''): string
{
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . baseUrl($path));
    exit;
}

function requestPath(): string
{
    return substr(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', 0, 150);
}

/** The visitor's IP. REMOTE_ADDR only: headers like X-Forwarded-For can be faked. */
function clientIp(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

function isHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

// ---------------------------------------------------------------- flash messages
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function takeFlashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

// ---------------------------------------------------------------- settings
function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (getDB()->query('SELECT setting_key, setting_value FROM system_settings') as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            logSystemError('Could not read settings: ' . $e->getMessage());
        }
    }
    return $cache[$key] ?? $default;
}

/** Demo notices (banner, labels) are shown only when the admin turns them on in Settings. */
function demoMode(): bool
{
    return setting('demo_mode', '0') === '1';
}

// ---------------------------------------------------------------- input helpers
/** Trimmed string from POST (never trust it: validate afterwards). */
function postStr(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function getStr(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/** Positive integer id from a request value, or 0 when invalid. */
function toId($value): int
{
    return (is_string($value) || is_int($value)) && preg_match('/^[1-9][0-9]{0,9}$/', (string)$value) ? (int)$value : 0;
}

function isValidPhone(string $v): bool   { return (bool)preg_match('/^09[0-9]{9}$/', $v); }
function isValidEmail(string $v): bool   { return strlen($v) <= 100 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false; }
function isValidName(string $v): bool    { return (bool)preg_match("/^[\\p{L}][\\p{L} .'-]{0,49}$/u", $v); }
function isValidMoney(string $v): bool   { return (bool)preg_match('/^[0-9]{1,8}(\.[0-9]{1,2})?$/', $v); }

function isValidDate(string $v): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return $d !== false && $d->format('Y-m-d') === $v;
}

// ---------------------------------------------------------------- display helpers
function formatDate(?string $date): string
{
    return $date ? date('M j, Y', strtotime($date)) : '—';
}

function formatDateTime(?string $date): string
{
    return $date ? date('M j, Y g:i A', strtotime($date)) : '—';
}

function monthName(int $m): string
{
    return date('F', mktime(0, 0, 0, max(1, min(12, $m)), 1));
}

function statusBadge(string $status): string
{
    $map = [
        'paid' => 'success', 'active' => 'success', 'available' => 'success', 'valid' => 'success',
        'resolved' => 'success', 'completed' => 'success', 'low' => 'info',
        'partial' => 'warning', 'occupied' => 'warning', 'reviewed' => 'warning', 'medium' => 'warning',
        'unpaid' => 'neutral', 'inactive' => 'neutral', 'sample' => 'neutral',
        'overdue' => 'danger', 'full' => 'danger', 'maintenance' => 'danger', 'voided' => 'danger',
        'moved_out' => 'neutral', 'open' => 'danger', 'high' => 'danger', 'critical' => 'critical', 'failed' => 'danger',
    ];
    $cls = $map[$status] ?? 'neutral';
    return '<span class="badge badge-' . $cls . '">' . e(ucwords(str_replace('_', ' ', $status))) . '</span>';
}

// ---------------------------------------------------------------- pagination
function paginate(int $total, int $perPage = 15): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min(max(1, toId($_GET['page'] ?? 1) ?: 1), $pages);
    return [$page, $pages, ($page - 1) * $perPage];
}

/** Current URL query string with some values replaced (keeps filters). */
function qs(array $override = []): string
{
    return http_build_query(array_filter(array_merge($_GET, $override), fn($v) => $v !== '' && $v !== null));
}

function pagerHtml(int $page, int $pages): string
{
    if ($pages <= 1) {
        return '';
    }
    $html = '<nav class="pager">';
    if ($page > 1) {
        $html .= '<a href="?' . e(qs(['page' => $page - 1])) . '">&laquo; Prev</a>';
    }
    $html .= '<span>Page ' . $page . ' of ' . $pages . '</span>';
    if ($page < $pages) {
        $html .= '<a href="?' . e(qs(['page' => $page + 1])) . '">Next &raquo;</a>';
    }
    return $html . '</nav>';
}

/** Stop spreadsheet formula injection in CSV exports. */
function csvCell($v): string
{
    $v = (string)$v;
    return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
}

/** Password policy (Security Feature 02). Returns a list of problems (empty = OK). */
function passwordPolicyErrors(string $pw): array
{
    $errors = [];
    if (strlen($pw) < 8)                    { $errors[] = 'at least 8 characters'; }
    if (!preg_match('/[A-Z]/', $pw))        { $errors[] = 'one uppercase letter'; }
    if (!preg_match('/[a-z]/', $pw))        { $errors[] = 'one lowercase letter'; }
    if (!preg_match('/[0-9]/', $pw))        { $errors[] = 'one number'; }
    if (!preg_match('/[^A-Za-z0-9]/', $pw)) { $errors[] = 'one special character'; }
    if (strlen($pw) > 72)                   { $errors[] = 'no more than 72 characters'; }
    return $errors;
}
