<?php
// C:\xampp\htdocs\sh-ornate-website\config\database.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host    = '127.0.0.1';
$db      = 'sh_ornate_db'; // Match your admin database name
$user    = 'root';
$pass    = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die("Database connection failed: " . htmlspecialchars($e->getMessage()));
}

// Base URLs for local htdocs setup
define('SITE_URL', '/sh-ornate-website');
define('ADMIN_URL', '/sh-ornate-admin');

/**
 * Resolves a product or CMS image path cleanly across website and admin folders.
 */
function resolveImageUrl(?string $path, string $fallback = 'https://images.unsplash.com/photo-1611652022419-a9419f74343d?auto=format&fit=crop&w=900&q=85'): string {
    $path = trim((string)$path);
    if ($path === '') {
        return $fallback;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $clean = ltrim(str_replace('\\', '/', $path), '/');
    if (file_exists(__DIR__ . '/../' . $clean)) {
        return SITE_URL . '/' . $clean;
    }
    return ADMIN_URL . '/' . $clean;
}

/**
 * Fetch global system settings (Razorpay, UPI, COD)
 */
function getSystemSettings(PDO $pdo): array {
    try {
        return $pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable $e) {
        return [];
    }
}