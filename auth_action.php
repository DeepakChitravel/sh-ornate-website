<?php
// C:\xampp\htdocs\sh-ornate-website\auth_action.php
require_once __DIR__ . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Ensure `customers` table exists safely
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `customers` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `full_name` VARCHAR(120) NOT NULL,
            `email` VARCHAR(150) NOT NULL,
            `phone` VARCHAR(20) NOT NULL,
            `password_hash` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_email` (`email`),
            UNIQUE KEY `uniq_phone` (`phone`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Throwable $e) {}

/**
 * Notify all admins in `admin_notifications` + send push/WhatsApp alert to Admin Mobile No.
 */
function pushCustomerAuthNotificationToAdmin(PDO $pdo, string $eventType, string $custName, string $custPhone, string $custEmail = ''): void
{
    $isNew   = ($eventType === 'register');
    $title   = $isNew ? 'New Customer Registered' : 'Customer Logged In';
    $message = "Name: {$custName} | Mobile: {$custPhone}" . ($custEmail !== '' ? " | Email: {$custEmail}" : '');

    // 1. Insert into `admin_notifications` for Header Bell Dropdown
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `admin_notifications` (
                `id` INT(11) NOT NULL AUTO_INCREMENT,
                `admin_id` INT(11) NOT NULL DEFAULT 1,
                `type` VARCHAR(50) DEFAULT 'customer_auth',
                `title` VARCHAR(180) NOT NULL,
                `message` TEXT NOT NULL,
                `customer_name` VARCHAR(120) DEFAULT NULL,
                `customer_phone` VARCHAR(30) DEFAULT NULL,
                `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_admin_unread` (`admin_id`, `is_read`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        // Ensure extra metadata columns exist if table already existed
        $cols = $pdo->query("SHOW COLUMNS FROM `admin_notifications`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('customer_name', $cols, true)) {
            $pdo->exec("ALTER TABLE `admin_notifications` ADD COLUMN `customer_name` VARCHAR(120) DEFAULT NULL");
        }
        if (!in_array('customer_phone', $cols, true)) {
            $pdo->exec("ALTER TABLE `admin_notifications` ADD COLUMN `customer_phone` VARCHAR(30) DEFAULT NULL");
        }
        if (!in_array('type', $cols, true)) {
            $pdo->exec("ALTER TABLE `admin_notifications` ADD COLUMN `type` VARCHAR(50) DEFAULT 'customer_auth'");
        }

        // Fetch all active admin IDs (fallback to ID 1)
        $adminIds = [];
        foreach (['admins', 'admin_users'] as $aTbl) {
            if ($pdo->query("SHOW TABLES LIKE '$aTbl'")->fetchColumn()) {
                $adminIds = $pdo->query("SELECT id FROM `$aTbl`")->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($adminIds)) break;
            }
        }
        if (empty($adminIds)) {
            $adminIds = [1];
        }

        $ins = $pdo->prepare("
            INSERT INTO `admin_notifications` (`admin_id`, `type`, `title`, `message`, `customer_name`, `customer_phone`, `is_read`)
            VALUES (?, ?, ?, ?, ?, ?, 0)
        ");
        foreach ($adminIds as $aid) {
            $ins->execute([(int)$aid, 'customer_' . $eventType, $title, $message, $custName, $custPhone]);
        }
    } catch (Throwable $e) {}

    // 2. Push Alert to Admin Mobile Number (via configured Webhook / WhatsApp / SMS gateway in `site_settings`)
    try {
        if ($pdo->query("SHOW TABLES LIKE 'site_settings'")->fetchColumn()) {
            $kv = $pdo->query("SELECT `setting_key`, `setting_value` FROM `site_settings`")->fetchAll(PDO::FETCH_KEY_PAIR);
            $adminMobile = preg_replace('/\D+/', '', (string)($kv['admin_mobile'] ?? $kv['whatsapp_number'] ?? $kv['store_phone'] ?? ''));
            $webhookUrl  = trim((string)($kv['admin_push_webhook_url'] ?? $kv['whatsapp_api_url'] ?? ''));
            $apiToken    = trim((string)($kv['admin_push_api_token'] ?? $kv['whatsapp_api_token'] ?? ''));

            if ($adminMobile !== '' && $webhookUrl !== '' && function_exists('curl_init')) {
                $pushBody = "🔔 *SH ORNATE - {$title}*\n👤 Name: {$custName}\n📱 Mobile: {$custPhone}\n🕒 Time: " . date('d M Y, h:i A');
                $payload  = json_encode([
                    'to'      => $adminMobile,
                    'phone'   => $adminMobile,
                    'title'   => $title,
                    'message' => $pushBody,
                    'customer_name'  => $custName,
                    'customer_phone' => $custPhone,
                ]);
                $headers = ['Content-Type: application/json'];
                if ($apiToken !== '') {
                    $headers[] = 'Authorization: Bearer ' . $apiToken;
                }

                $ch = curl_init($webhookUrl);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $payload,
                    CURLOPT_HTTPHEADER     => $headers,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 3,
                ]);
                curl_exec($ch);
                curl_close($ch);
            }
        }
    } catch (Throwable $e) {}
}

$action = $_POST['action'] ?? '';

// 1. LOGIN
if ($action === 'login') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        echo json_encode(['ok' => false, 'message' => 'Please enter your email/phone and password.']);
        exit;
    }

    $cleanPhone = preg_replace('/\D+/', '', $identifier);
    $stmt = $pdo->prepare("
        SELECT * FROM customers
        WHERE email = ? OR phone = ? OR phone = ?
        LIMIT 1
    ");
    $stmt->execute([$identifier, $identifier, $cleanPhone]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        echo json_encode(['ok' => false, 'message' => 'Invalid email/phone or password. Please try again.']);
        exit;
    }

    $_SESSION['customer_id']    = (int)$user['id'];
    $_SESSION['customer_name']  = $user['full_name'];
    $_SESSION['customer_email'] = $user['email'];
    $_SESSION['customer_phone'] = $user['phone'];

    // Trigger Admin Notification & Mobile Push
    pushCustomerAuthNotificationToAdmin($pdo, 'login', $user['full_name'], $user['phone'], $user['email']);

    echo json_encode([
        'ok'       => true,
        'message'  => 'Welcome back, ' . $user['full_name'] . '!',
        'customer' => [
            'id'    => (int)$user['id'],
            'name'  => $user['full_name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
        ]
    ]);
    exit;
}

// 2. REGISTER
if ($action === 'register') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = preg_replace('/\D+/', '', $_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if ($fullName === '' || $email === '' || $phone === '' || $password === '') {
        echo json_encode(['ok' => false, 'message' => 'All fields are required to create your account.']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'message' => 'Please enter a valid email address.']);
        exit;
    }
    if (strlen($phone) < 10) {
        echo json_encode(['ok' => false, 'message' => 'Please enter a valid 10-digit mobile number.']);
        exit;
    }
    if (strlen($password) < 6) {
        echo json_encode(['ok' => false, 'message' => 'Password must be at least 6 characters long.']);
        exit;
    }
    if ($password !== $confirm) {
        echo json_encode(['ok' => false, 'message' => 'Passwords do not match.']);
        exit;
    }

    $dupStmt = $pdo->prepare("SELECT id FROM customers WHERE email = ? OR phone = ? LIMIT 1");
    $dupStmt->execute([$email, $phone]);
    if ($dupStmt->fetch()) {
        echo json_encode(['ok' => false, 'message' => 'An account with this email or mobile number already exists. Please login.']);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins  = $pdo->prepare("INSERT INTO customers (full_name, email, phone, password_hash) VALUES (?, ?, ?, ?)");
    $ins->execute([$fullName, $email, $phone, $hash]);

    $newId = (int)$pdo->lastInsertId();
    $_SESSION['customer_id']    = $newId;
    $_SESSION['customer_name']  = $fullName;
    $_SESSION['customer_email'] = $email;
    $_SESSION['customer_phone'] = $phone;

    // Trigger Admin Notification & Mobile Push
    pushCustomerAuthNotificationToAdmin($pdo, 'register', $fullName, $phone, $email);

    echo json_encode([
        'ok'       => true,
        'message'  => 'Account created! Welcome to SH ORNATE, ' . $fullName . '.',
        'customer' => [
            'id'    => $newId,
            'name'  => $fullName,
            'email' => $email,
            'phone' => $phone,
        ]
    ]);
    exit;
}

// 3. FORGOT PASSWORD
if ($action === 'forgot_password') {
    $email       = strtolower(trim($_POST['email'] ?? ''));
    $phone       = preg_replace('/\D+/', '', $_POST['phone'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';
    $confirm     = $_POST['confirm_password'] ?? '';

    if ($email === '' || $phone === '' || $newPassword === '') {
        echo json_encode(['ok' => false, 'message' => 'Please enter your registered email, mobile number, and new password.']);
        exit;
    }
    if (strlen($newPassword) < 6) {
        echo json_encode(['ok' => false, 'message' => 'New password must be at least 6 characters long.']);
        exit;
    }
    if ($newPassword !== $confirm) {
        echo json_encode(['ok' => false, 'message' => 'New passwords do not match.']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT id, full_name FROM customers WHERE email = ? AND phone = ? LIMIT 1");
    $stmt->execute([$email, $phone]);
    $user = $stmt->fetch();

    if (!$user) {
        echo json_encode(['ok' => false, 'message' => 'No account matched that Email and Mobile Number combination.']);
        exit;
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $pdo->prepare("UPDATE customers SET password_hash = ? WHERE id = ?")->execute([$hash, (int)$user['id']]);

    echo json_encode([
        'ok'      => true,
        'message' => 'Password reset successful! You can now log in with your new password.'
    ]);
    exit;
}

echo json_encode(['ok' => false, 'message' => 'Invalid request.']);