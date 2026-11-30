<?php
// C:\xampp\htdocs\sh-ornate-website\logout.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

unset(
    $_SESSION['customer_id'],
    $_SESSION['customer_name'],
    $_SESSION['customer_email'],
    $_SESSION['customer_phone']
);

$redirect = $_SERVER['HTTP_REFERER'] ?? 'index.php';
header('Location: ' . $redirect);
exit;