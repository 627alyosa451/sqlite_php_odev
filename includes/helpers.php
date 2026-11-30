<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function tr_lower(string $text): string
{
    $text = str_replace(['I', 'İ', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], ['ı', 'i', 'ğ', 'ü', 'ş', 'ö', 'ç'], $text);
    if (function_exists('mb_strtolower')) {
        return mb_strtolower($text, 'UTF-8');
    }
    return strtolower($text);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function build_query_url(string $baseFile, array $overrides = []): string
{
    $params = $_GET;
    foreach ($overrides as $key => $val) {
        if ($val === null || $val === '') {
            unset($params[$key]);
        } else {
            $params[$key] = $val;
        }
    }
    $qs = http_build_query($params);
    return $qs !== '' ? $baseFile . '?' . $qs : $baseFile;
}

function get_nav_counts(PDO $pdo): array
{
    return [
        'muzeler'  => (int) $pdo->query('SELECT COUNT(*) FROM muzeler')->fetchColumn(),
        'ulkeler'  => (int) $pdo->query('SELECT COUNT(*) FROM ulkeler')->fetchColumn(),
        'sehirler' => (int) $pdo->query('SELECT COUNT(*) FROM sehirler')->fetchColumn(),
        'turler'   => (int) $pdo->query('SELECT COUNT(*) FROM turler')->fetchColumn(),
    ];
}