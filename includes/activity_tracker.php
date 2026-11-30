<?php
// C:\xampp\htdocs\sh-ornate-website\includes\activity_tracker.php
if (!function_exists('ensureActivityLogsTable')) {
    function ensureActivityLogsTable(PDO $pdo): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `customer_activity_logs` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `customer_id` INT(11) DEFAULT NULL,
                    `customer_name` VARCHAR(150) DEFAULT NULL,
                    `customer_phone` VARCHAR(40) DEFAULT NULL,
                    `session_id` VARCHAR(120) NOT NULL,
                    `action_type` VARCHAR(50) NOT NULL,
                    `product_id` INT(11) DEFAULT NULL,
                    `product_title` VARCHAR(220) DEFAULT NULL,
                    `mode` VARCHAR(20) DEFAULT NULL,
                    `quantity` INT(11) DEFAULT NULL,
                    `amount` DECIMAL(10,2) DEFAULT NULL,
                    `details` TEXT DEFAULT NULL,
                    `checkout_status` VARCHAR(40) DEFAULT NULL,
                    `page_url` VARCHAR(255) DEFAULT NULL,
                    `ip_address` VARCHAR(45) DEFAULT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_act_cust` (`customer_id`),
                    KEY `idx_act_prod` (`product_id`),
                    KEY `idx_act_type` (`action_type`),
                    KEY `idx_act_sess` (`session_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Throwable $e) {}
    }
}

if (!function_exists('logCustomerActivity')) {
    function logCustomerActivity(PDO $pdo, array $data): int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        ensureActivityLogsTable($pdo);

        $custId = (int)(
            $data['customer_id']
            ?? $_SESSION['customer_id']
            ?? $_SESSION['user_id']
            ?? ($_SESSION['customer']['id'] ?? 0)
            ?? ($_SESSION['user']['id'] ?? 0)
        );
        $custName  = trim((string)($data['customer_name'] ?? $_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? ($_SESSION['customer']['name'] ?? '')));
        $custPhone = trim((string)($data['customer_phone'] ?? $_SESSION['customer_phone'] ?? $_SESSION['user_phone'] ?? ($_SESSION['customer']['phone'] ?? '')));

        if ($custId > 0 && ($custName === '' || $custPhone === '')) {
            try {
                $st = $pdo->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
                $st->execute([$custId]);
                if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    if ($custName === '')  $custName  = trim((string)($row['full_name'] ?? $row['name'] ?? ''));
                    if ($custPhone === '') $custPhone = trim((string)($row['phone'] ?? $row['mobile'] ?? ''));
                }
            } catch (Throwable $e) {}
        }

        $productId    = isset($data['product_id']) && (int)$data['product_id'] > 0 ? (int)$data['product_id'] : null;
        $productTitle = trim((string)($data['product_title'] ?? ''));
        if ($productId !== null && $productTitle === '') {
            try {
                $pst = $pdo->prepare("SELECT COALESCE(title, name) FROM products WHERE id = ? LIMIT 1");
                $pst->execute([$productId]);
                $productTitle = trim((string)$pst->fetchColumn());
            } catch (Throwable $e) {}
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO `customer_activity_logs` (
                    customer_id, customer_name, customer_phone, session_id,
                    action_type, product_id, product_title, mode, quantity,
                    amount, details, checkout_status, page_url, ip_address
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $custId > 0 ? $custId : null,
                $custName !== '' ? $custName : 'Guest Visitor',
                $custPhone !== '' ? $custPhone : null,
                session_id(),
                (string)($data['action_type'] ?? 'page_view'),
                $productId,
                $productTitle !== '' ? $productTitle : null,
                $data['mode'] ?? null,
                isset($data['quantity']) ? (int)$data['quantity'] : null,
                isset($data['amount']) ? (float)$data['amount'] : null,
                $data['details'] ?? null,
                $data['checkout_status'] ?? null,
                $data['page_url'] ?? ($_SERVER['REQUEST_URI'] ?? ''),
                $_SERVER['REMOTE_ADDR'] ?? ''
            ]);
            return (int)$pdo->lastInsertId();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

// Handle direct AJAX beacon calls from JS (e.g. checkout_started / checkout_abandoned)
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'activity_tracker.php' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../config/database.php';
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    header('Content-Type: application/json');

    $action = trim((string)($_POST['action_type'] ?? ''));
    $logId  = (int)($_POST['activity_log_id'] ?? 0);

    if ($action === 'checkout_completed' && $logId > 0) {
        ensureActivityLogsTable($pdo);
        $pdo->prepare("UPDATE customer_activity_logs SET checkout_status = 'paid_or_placed', details = CONCAT(COALESCE(details,''), ' -> Completed Order') WHERE id = ?")
            ->execute([$logId]);
        echo json_encode(['ok' => true, 'log_id' => $logId]);
        exit;
    }

    if ($action === 'checkout_abandoned' && $logId > 0) {
        ensureActivityLogsTable($pdo);
        $pdo->prepare("UPDATE customer_activity_logs SET checkout_status = 'abandoned_unpaid' WHERE id = ? AND (checkout_status IS NULL OR checkout_status = 'not_paid_yet')")
            ->execute([$logId]);
        echo json_encode(['ok' => true, 'log_id' => $logId]);
        exit;
    }

    $insertedId = logCustomerActivity($pdo, [
        'action_type'     => $action !== '' ? $action : 'custom_event',
        'product_id'      => (int)($_POST['product_id'] ?? 0),
        'product_title'   => trim((string)($_POST['product_title'] ?? '')),
        'mode'            => trim((string)($_POST['mode'] ?? '')),
        'quantity'        => isset($_POST['quantity']) && $_POST['quantity'] !== '' ? (int)$_POST['quantity'] : null,
        'amount'          => isset($_POST['amount']) && $_POST['amount'] !== '' ? (float)$_POST['amount'] : null,
        'details'         => trim((string)($_POST['details'] ?? '')),
        'checkout_status' => trim((string)($_POST['checkout_status'] ?? '')),
        'page_url'        => trim((string)($_POST['page_url'] ?? '')),
    ]);

    echo json_encode(['ok' => true, 'log_id' => $insertedId]);
    exit;
}