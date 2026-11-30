<?php
// C:\xampp\htdocs\sh-ornate-website\cart.php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/activity_tracker.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure persistent `cart_items` table exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `cart_items` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `customer_id` INT(11) NOT NULL,
            `product_id` INT(11) NOT NULL,
            `mode` ENUM('rental','sale') NOT NULL DEFAULT 'rental',
            `unit_id` INT(11) NOT NULL DEFAULT 0,
            `unit_label` VARCHAR(180) DEFAULT NULL,
            `start_date` DATE DEFAULT NULL,
            `end_date` DATE DEFAULT NULL,
            `quantity` INT(11) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cart_customer` (`customer_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Throwable $e) {
}

// =========================================================================
// 1. DETECT LOGGED-IN CUSTOMER
// =========================================================================
$loggedInCustomerId = (int)(
    $_SESSION['customer_id']
    ?? $_SESSION['user_id']
    ?? ($_SESSION['customer']['id'] ?? 0)
    ?? ($_SESSION['user']['id'] ?? 0)
);
$isCustomerLoggedIn = $loggedInCustomerId > 0;

$customerProfile = [
    'id'      => $loggedInCustomerId,
    'name'    => trim((string)($_SESSION['customer_name'] ?? $_SESSION['user_name'] ?? ($_SESSION['customer']['name'] ?? ''))),
    'phone'   => trim((string)($_SESSION['customer_phone'] ?? $_SESSION['user_phone'] ?? ($_SESSION['customer']['phone'] ?? ''))),
    'email'   => trim((string)($_SESSION['customer_email'] ?? $_SESSION['user_email'] ?? ($_SESSION['customer']['email'] ?? ''))),
    'address' => trim((string)($_SESSION['customer_address'] ?? ($_SESSION['customer']['address'] ?? ''))),
];

if ($isCustomerLoggedIn) {
    foreach (['customers', 'users'] as $userTable) {
        try {
            if ($pdo->query("SHOW TABLES LIKE '$userTable'")->fetchColumn()) {
                $uStmt = $pdo->prepare("SELECT * FROM `$userTable` WHERE id = ? LIMIT 1");
                $uStmt->execute([$loggedInCustomerId]);
                $uRow = $uStmt->fetch();
                if ($uRow) {
                    $customerProfile['name']    = trim((string)($uRow['full_name'] ?? $uRow['name'] ?? $customerProfile['name']));
                    $customerProfile['phone']   = trim((string)($uRow['phone'] ?? $uRow['mobile'] ?? $uRow['whatsapp'] ?? $customerProfile['phone']));
                    $customerProfile['email']   = trim((string)($uRow['email'] ?? $customerProfile['email']));
                    $customerProfile['address'] = trim((string)($uRow['address'] ?? $uRow['delivery_address'] ?? $uRow['city'] ?? $customerProfile['address']));
                    break;
                }
            }
        } catch (Throwable $e) {
        }
    }

    // Merge guest session cart items into MySQL `cart_items` on login
    if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
        foreach ($_SESSION['cart'] as $sItem) {
            $pid  = (int)($sItem['product_id'] ?? 0);
            $mode = ($sItem['mode'] ?? 'rental') === 'sale' ? 'sale' : 'rental';
            $uid  = (int)($sItem['unit_id'] ?? 0);
            $ulbl = (string)($sItem['unit_label'] ?? 'Standard Jewellery Set');
            $sd   = !empty($sItem['start_date']) ? $sItem['start_date'] : null;
            $ed   = !empty($sItem['end_date']) ? $sItem['end_date'] : null;
            $qty  = max(1, (int)($sItem['quantity'] ?? 1));
            if ($pid <= 0) continue;

            try {
                $chk = $pdo->prepare("
                    SELECT id FROM cart_items
                    WHERE customer_id = ? AND product_id = ? AND mode = ? AND unit_id = ?
                      AND COALESCE(start_date,'') = COALESCE(?,'') AND COALESCE(end_date,'') = COALESCE(?,'')
                    LIMIT 1
                ");
                $chk->execute([$loggedInCustomerId, $pid, $mode, $uid, $sd, $ed]);
                $exId = (int)$chk->fetchColumn();
                if ($exId > 0) {
                    $pdo->prepare("UPDATE cart_items SET quantity = quantity + ? WHERE id = ?")->execute([$qty, $exId]);
                } else {
                    $pdo->prepare("
                        INSERT INTO cart_items (customer_id, product_id, mode, unit_id, unit_label, start_date, end_date, quantity)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ")->execute([$loggedInCustomerId, $pid, $mode, $uid, $ulbl, $sd, $ed, $qty]);
                }
            } catch (Throwable $e) {
            }
        }
        unset($_SESSION['cart']);
    }
}

// =========================================================================
// 2. LOAD ENABLED PAYMENT OPTIONS FROM ADMIN PANEL
// =========================================================================
$paymentConfig = [
    'upi_enabled'         => false,
    'upi_id'              => '',
    'upi_name'            => 'SH ORNATE',
    'upi_qr_image'        => '',
    'razorpay_enabled'    => false,
    'razorpay_key_id'     => '',
    'razorpay_key_secret' => '',
    'cod_enabled'         => false,
];

try {
    if ($pdo->query("SHOW TABLES LIKE 'payment_settings'")->fetchColumn()) {
        $psRows = $pdo->query("SELECT * FROM `payment_settings`")->fetchAll();
        if (count($psRows) === 1 && (isset($psRows[0]['upi_enabled']) || isset($psRows[0]['razorpay_enabled']) || isset($psRows[0]['cod_enabled']))) {
            $r = $psRows[0];
            $paymentConfig['upi_enabled']         = !empty($r['upi_enabled']) || !empty($r['enable_upi']);
            $paymentConfig['upi_id']              = trim((string)($r['upi_id'] ?? $r['merchant_upi'] ?? ''));
            $paymentConfig['upi_name']            = trim((string)($r['upi_name'] ?? $r['payee_name'] ?? 'SH ORNATE'));
            $paymentConfig['upi_qr_image']        = trim((string)($r['upi_qr_image'] ?? $r['qr_code'] ?? ''));
            $paymentConfig['razorpay_enabled']    = !empty($r['razorpay_enabled']) || !empty($r['enable_razorpay']) || !empty($r['online_enabled']);
            $paymentConfig['razorpay_key_id']     = trim((string)($r['razorpay_key_id'] ?? $r['key_id'] ?? ''));
            $paymentConfig['razorpay_key_secret'] = trim((string)($r['razorpay_key_secret'] ?? $r['key_secret'] ?? ''));
            $paymentConfig['cod_enabled']         = !empty($r['cod_enabled']) || !empty($r['enable_cod']);
        } else {
            foreach ($psRows as $r) {
                $key     = strtolower(trim((string)($r['method_key'] ?? $r['code'] ?? $r['gateway'] ?? $r['name'] ?? '')));
                $enabled = (int)($r['is_enabled'] ?? $r['is_active'] ?? $r['status'] ?? 0) === 1;
                if (str_contains($key, 'upi')) {
                    $paymentConfig['upi_enabled']  = $enabled;
                    $paymentConfig['upi_id']       = trim((string)($r['upi_id'] ?? $r['config_value'] ?? $paymentConfig['upi_id']));
                    $paymentConfig['upi_name']     = trim((string)($r['payee_name'] ?? $r['account_name'] ?? $paymentConfig['upi_name']));
                    $paymentConfig['upi_qr_image'] = trim((string)($r['qr_image'] ?? $r['image'] ?? $paymentConfig['upi_qr_image']));
                } elseif (str_contains($key, 'razorpay') || str_contains($key, 'online') || str_contains($key, 'card')) {
                    $paymentConfig['razorpay_enabled']    = $enabled;
                    $paymentConfig['razorpay_key_id']     = trim((string)($r['razorpay_key_id'] ?? $r['key_id'] ?? $r['api_key'] ?? $paymentConfig['razorpay_key_id']));
                    $paymentConfig['razorpay_key_secret'] = trim((string)($r['razorpay_key_secret'] ?? $r['key_secret'] ?? $r['api_secret'] ?? $paymentConfig['razorpay_key_secret']));
                } elseif (str_contains($key, 'cod') || str_contains($key, 'cash')) {
                    $paymentConfig['cod_enabled'] = $enabled;
                }
            }
        }
    }

    foreach (['settings', 'site_settings', 'admin_settings'] as $sTable) {
        if ($pdo->query("SHOW TABLES LIKE '$sTable'")->fetchColumn()) {
            $sCols = $pdo->query("SHOW COLUMNS FROM `$sTable`")->fetchAll(PDO::FETCH_COLUMN);
            $kCol  = in_array('setting_key', $sCols, true) ? 'setting_key' : (in_array('key_name', $sCols, true) ? 'key_name' : (in_array('name', $sCols, true) ? 'name' : null));
            $vCol  = in_array('setting_value', $sCols, true) ? 'setting_value' : (in_array('value', $sCols, true) ? 'value' : null);
            if ($kCol && $vCol) {
                $kv = $pdo->query("SELECT `$kCol`, `$vCol` FROM `$sTable`")->fetchAll(PDO::FETCH_KEY_PAIR);
                if (isset($kv['upi_enabled']))          $paymentConfig['upi_enabled']         = ((string)$kv['upi_enabled'] === '1');
                if (isset($kv['enable_upi']))           $paymentConfig['upi_enabled']         = ((string)$kv['enable_upi'] === '1');
                if (!empty($kv['upi_id']))              $paymentConfig['upi_id']              = trim((string)$kv['upi_id']);
                if (!empty($kv['upi_name']))            $paymentConfig['upi_name']            = trim((string)$kv['upi_name']);
                if (!empty($kv['upi_qr_image']))        $paymentConfig['upi_qr_image']        = trim((string)$kv['upi_qr_image']);
                if (isset($kv['razorpay_enabled']))     $paymentConfig['razorpay_enabled']    = ((string)$kv['razorpay_enabled'] === '1');
                if (isset($kv['enable_razorpay']))      $paymentConfig['razorpay_enabled']    = ((string)$kv['enable_razorpay'] === '1');
                if (!empty($kv['razorpay_key_id']))     $paymentConfig['razorpay_key_id']     = trim((string)$kv['razorpay_key_id']);
                if (!empty($kv['razorpay_key']))        $paymentConfig['razorpay_key_id']     = trim((string)$kv['razorpay_key']);
                if (!empty($kv['razorpay_key_secret'])) $paymentConfig['razorpay_key_secret'] = trim((string)$kv['razorpay_key_secret']);
                if (!empty($kv['razorpay_secret']))     $paymentConfig['razorpay_key_secret'] = trim((string)$kv['razorpay_secret']);
                if (isset($kv['cod_enabled']))          $paymentConfig['cod_enabled']         = ((string)$kv['cod_enabled'] === '1');
                if (isset($kv['enable_cod']))           $paymentConfig['cod_enabled']         = ((string)$kv['enable_cod'] === '1');
            }
        }
    }
} catch (Throwable $e) {
}

$enabledPaymentMethods = [];
if ($paymentConfig['upi_enabled']) {
    $enabledPaymentMethods[] = ['code' => 'UPI', 'label' => 'UPI / QR Pay', 'sub' => 'GPay, PhonePe, Paytm', 'icon' => 'bi-qr-code-scan'];
}
if ($paymentConfig['razorpay_enabled']) {
    $enabledPaymentMethods[] = ['code' => 'RAZORPAY', 'label' => 'Razorpay / Card', 'sub' => 'UPI, Cards, NetBanking', 'icon' => 'bi-shield-lock-fill'];
}
if ($paymentConfig['cod_enabled']) {
    $enabledPaymentMethods[] = ['code' => 'COD', 'label' => 'Cash on Delivery', 'sub' => 'Pay at Doorstep / Store', 'icon' => 'bi-cash-stack'];
}

function resolveCartImg(?string $path): string
{
    $path = trim((string)$path);
    if ($path === '') return 'https://images.unsplash.com/photo-1611591437281-460bfbe1220a?auto=format&fit=crop&w=600&q=80';
    if (preg_match('#^https?://#i', $path)) return $path;
    $clean = ltrim(str_replace('\\', '/', $path), '/');
    if (file_exists(__DIR__ . '/' . $clean)) return $clean;
    if (file_exists(dirname(__DIR__) . '/sh-ornate-admin/' . $clean)) return '../sh-ornate-admin/' . $clean;
    return $clean;
}

// =========================================================================
// 3. HANDLE CART ITEM UPDATE / REMOVE ACTIONS (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart_action'])) {
    $act = $_POST['cart_action'];
    $key = (string)($_POST['item_key'] ?? '');

    if ($isCustomerLoggedIn) {
        $rowId = (int)$key;
        $existingRow = null;
        if ($rowId > 0) {
            $st = $pdo->prepare("SELECT * FROM cart_items WHERE id = ? AND customer_id = ? LIMIT 1");
            $st->execute([$rowId, $loggedInCustomerId]);
            $existingRow = $st->fetch(PDO::FETCH_ASSOC);
        }

        if ($act === 'remove' && $existingRow) {
            $pdo->prepare("DELETE FROM cart_items WHERE id = ? AND customer_id = ?")->execute([$rowId, $loggedInCustomerId]);
            logCustomerActivity($pdo, [
                'action_type' => 'remove_from_cart',
                'product_id'  => (int)$existingRow['product_id'],
                'mode'        => $existingRow['mode'],
                'quantity'    => (int)$existingRow['quantity'],
                'details'     => "Removed from cart (Qty: {$existingRow['quantity']}, Set: {$existingRow['unit_label']})",
            ]);
        } elseif ($act === 'qty' && $existingRow) {
            $delta  = (int)($_POST['delta'] ?? 0);
            $oldQty = (int)$existingRow['quantity'];
            $newQty = $oldQty + $delta;
            if ($newQty <= 0) {
                $pdo->prepare("DELETE FROM cart_items WHERE id = ? AND customer_id = ?")->execute([$rowId, $loggedInCustomerId]);
                logCustomerActivity($pdo, [
                    'action_type' => 'remove_from_cart',
                    'product_id'  => (int)$existingRow['product_id'],
                    'mode'        => $existingRow['mode'],
                    'quantity'    => $oldQty,
                    'details'     => "Reduced qty to 0 & removed from cart",
                ]);
            } else {
                $pdo->prepare("UPDATE cart_items SET quantity = ? WHERE id = ? AND customer_id = ?")->execute([$newQty, $rowId, $loggedInCustomerId]);
                logCustomerActivity($pdo, [
                    'action_type' => 'update_cart_qty',
                    'product_id'  => (int)$existingRow['product_id'],
                    'mode'        => $existingRow['mode'],
                    'quantity'    => $newQty,
                    'details'     => "Updated cart quantity from $oldQty to $newQty",
                ]);
            }
        } elseif ($act === 'dates' && $existingRow) {
            $sd = trim((string)($_POST['start_date'] ?? ''));
            $ed = trim((string)($_POST['end_date'] ?? ''));
            if ($sd !== '' && $ed !== '' && $ed >= $sd) {
                $pdo->prepare("UPDATE cart_items SET start_date = ?, end_date = ? WHERE id = ? AND customer_id = ?")
                    ->execute([$sd, $ed, $rowId, $loggedInCustomerId]);
                logCustomerActivity($pdo, [
                    'action_type' => 'update_cart_dates',
                    'product_id'  => (int)$existingRow['product_id'],
                    'mode'        => 'rental',
                    'quantity'    => (int)$existingRow['quantity'],
                    'details'     => "Updated rental dates in cart to $sd – $ed",
                ]);
            }
        } elseif ($act === 'clear') {
            $pdo->prepare("DELETE FROM cart_items WHERE customer_id = ?")->execute([$loggedInCustomerId]);
            logCustomerActivity($pdo, [
                'action_type' => 'clear_cart',
                'details'     => 'Cleared entire shopping bag',
            ]);
        }
    } else {
        $guestItem = $_SESSION['cart'][$key] ?? null;
        if ($act === 'remove' && $guestItem) {
            unset($_SESSION['cart'][$key]);
            logCustomerActivity($pdo, [
                'action_type' => 'remove_from_cart',
                'product_id'  => (int)($guestItem['product_id'] ?? 0),
                'mode'        => $guestItem['mode'] ?? 'rental',
                'quantity'    => (int)($guestItem['quantity'] ?? 1),
                'details'     => "Guest removed item from cart",
            ]);
        } elseif ($act === 'qty' && $guestItem) {
            $delta  = (int)($_POST['delta'] ?? 0);
            $oldQty = (int)($guestItem['quantity'] ?? 1);
            $newQty = $oldQty + $delta;
            if ($newQty <= 0) {
                unset($_SESSION['cart'][$key]);
                logCustomerActivity($pdo, [
                    'action_type' => 'remove_from_cart',
                    'product_id'  => (int)($guestItem['product_id'] ?? 0),
                    'mode'        => $guestItem['mode'] ?? 'rental',
                    'quantity'    => $oldQty,
                    'details'     => "Guest reduced qty to 0 & removed item",
                ]);
            } else {
                $_SESSION['cart'][$key]['quantity'] = $newQty;
                logCustomerActivity($pdo, [
                    'action_type' => 'update_cart_qty',
                    'product_id'  => (int)($guestItem['product_id'] ?? 0),
                    'mode'        => $guestItem['mode'] ?? 'rental',
                    'quantity'    => $newQty,
                    'details'     => "Guest updated cart qty from $oldQty to $newQty",
                ]);
            }
        } elseif ($act === 'dates' && $guestItem) {
            $sd = trim((string)($_POST['start_date'] ?? ''));
            $ed = trim((string)($_POST['end_date'] ?? ''));
            if ($sd !== '' && $ed !== '' && $ed >= $sd) {
                $_SESSION['cart'][$key]['start_date'] = $sd;
                $_SESSION['cart'][$key]['end_date']   = $ed;
            }
        } elseif ($act === 'clear') {
            unset($_SESSION['cart']);
            logCustomerActivity($pdo, ['action_type' => 'clear_cart', 'details' => 'Guest cleared shopping bag']);
        }
    }
    header('Location: cart.php');
    exit;
}

// =========================================================================
// 4. LOAD CART ITEMS & COMPUTE TOTALS
// =========================================================================
$rawCartRows = [];
if ($isCustomerLoggedIn) {
    $stmt = $pdo->prepare("SELECT * FROM cart_items WHERE customer_id = ? ORDER BY id DESC");
    $stmt->execute([$loggedInCustomerId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['item_key'] = (string)$r['id'];
        $rawCartRows[] = $r;
    }
} else {
    foreach (($_SESSION['cart'] ?? []) as $k => $r) {
        $r['item_key'] = (string)$k;
        $rawCartRows[] = $r;
    }
}

$cartDisplayItems = [];
$rentalSubtotal   = 0.0;
$depositTotal     = 0.0;
$saleSubtotal     = 0.0;

$prodFetch = $pdo->prepare("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.id = ? LIMIT 1");
foreach ($rawCartRows as $cRow) {
    $pid = (int)($cRow['product_id'] ?? 0);
    $prodFetch->execute([$pid]);
    $prod = $prodFetch->fetch(PDO::FETCH_ASSOC);
    if (!$prod) continue;

    $mode      = ($cRow['mode'] ?? 'rental') === 'sale' ? 'sale' : 'rental';
    $qty       = max(1, (int)($cRow['quantity'] ?? 1));
    $unitId    = (int)($cRow['unit_id'] ?? 0);
    $unitLabel = trim((string)($cRow['unit_label'] ?? 'Standard Jewellery Set'));
    $imgUrl    = resolveCartImg($prod['image_url'] ?? $prod['primary_image'] ?? $prod['image'] ?? '');
    $title     = $prod['title'] ?? ($prod['name'] ?? 'Jewellery Set');
    $sku       = $prod['sku'] ?? ('SH-' . $prod['id']);

    if ($mode === 'rental') {
        $baseRent = (float)($prod['rental_rate_per_day'] ?? $prod['rental_price'] ?? 0);
        $pkgDays  = max(1, (int)($prod['rental_duration_days'] ?? 3));
        $depAmt   = (float)($prod['security_deposit'] ?? 0);
        $sDate    = !empty($cRow['start_date']) ? $cRow['start_date'] : date('Y-m-d', strtotime('+1 day'));
        $eDate    = (!empty($cRow['end_date']) && $cRow['end_date'] >= $sDate)
            ? $cRow['end_date']
            : date('Y-m-d', strtotime($sDate . ' +' . ($pkgDays - 1) . ' days'));

        $days     = max(1, (int)round((strtotime($eDate) - strtotime($sDate)) / 86400) + 1);
        $pkgs     = max(1, (int)ceil($days / $pkgDays));
        $lineRent = $baseRent * $pkgs * $qty;
        $lineDep  = $depAmt * $qty;

        $rentalSubtotal += $lineRent;
        $depositTotal   += $lineDep;

        $cartDisplayItems[] = [
            'item_key'    => $cRow['item_key'],
            'product_id'  => $pid,
            'mode'        => 'rental',
            'title'       => $title,
            'sku'         => $sku,
            'category'    => $prod['category_name'] ?? 'Rental Jewellery',
            'image'       => $imgUrl,
            'unit_id'     => $unitId,
            'unit_label'  => $unitLabel,
            'start_date'  => $sDate,
            'end_date'    => $eDate,
            'days'        => $days,
            'quantity'    => $qty,
            'line_rent'   => $lineRent,
            'line_dep'    => $lineDep,
            'line_total'  => $lineRent + $lineDep,
            'buffer_days' => max(0, (int)($prod['buffer_days'] ?? 2)),
        ];
    } else {
        $unitSale  = (float)($prod['sale_price'] ?? $prod['selling_price'] ?? $prod['price'] ?? 0);
        $lineSale  = $unitSale * $qty;
        $saleSubtotal += $lineSale;

        $cartDisplayItems[] = [
            'item_key'   => $cRow['item_key'],
            'product_id' => $pid,
            'mode'       => 'sale',
            'title'      => $title,
            'sku'        => $sku,
            'category'   => $prod['category_name'] ?? 'Fine Jewellery',
            'image'      => $imgUrl,
            'unit_id'    => $unitId,
            'unit_label' => $unitLabel,
            'start_date' => null,
            'end_date'   => null,
            'days'       => 0,
            'quantity'   => $qty,
            'line_rent'  => 0,
            'line_dep'   => 0,
            'line_total' => $lineSale,
            'buffer_days' => 0,
        ];
    }
}

$grandTotal = $rentalSubtotal + $depositTotal + $saleSubtotal;

// =========================================================================
// 5. AJAX CART CHECKOUT (CREATES RENTAL BOOKINGS + SALES ORDERS + PAYMENTS)
// =========================================================================
if (isset($_GET['ajax_cart_checkout'])) {
    header('Content-Type: application/json');

    if (!$isCustomerLoggedIn) {
        echo json_encode(['ok' => false, 'require_login' => true, 'message' => 'Please login to complete your checkout.']);
        exit;
    }
    if (empty($cartDisplayItems)) {
        $actLogId = (int)($_POST['activity_log_id'] ?? 0);
        if ($actLogId > 0) {
            $pdo->prepare("UPDATE customer_activity_logs SET checkout_status = 'completed', details = CONCAT(COALESCE(details,''), ' | Refs: ', ?) WHERE id = ?")
                ->execute([implode(', ', $createdRefs), $actLogId]);
        }
        logCustomerActivity($pdo, [
            'action_type'     => 'order_placed',
            'amount'          => $grandTotal,
            'checkout_status' => 'completed',
            'details'         => 'Cart order placed (' . implode(', ', $createdRefs) . ") via $paymentMethod",
        ]);
        echo json_encode(['ok' => false, 'message' => 'Your cart is empty.']);
        exit;
    }

    $customerName  = trim((string)($_POST['customer_name'] ?? $customerProfile['name']));
    $customerPhone = trim((string)($_POST['customer_phone'] ?? $customerProfile['phone']));
    $customerEmail = trim((string)($_POST['customer_email'] ?? $customerProfile['email']));
    $deliveryAddr  = trim((string)($_POST['delivery_address'] ?? $customerProfile['address']));
    $paymentMethod = strtoupper(trim((string)($_POST['payment_method'] ?? '')));
    $txnRef        = trim((string)($_POST['payment_txn_ref'] ?? ''));

    $allowedCodes = array_column($enabledPaymentMethods, 'code');
    if (empty($allowedCodes) || !in_array($paymentMethod, $allowedCodes, true)) {
        echo json_encode(['ok' => false, 'message' => 'Please select a valid enabled payment method.']);
        exit;
    }
    if ($paymentMethod === 'RAZORPAY' && $txnRef === '') {
        echo json_encode(['ok' => false, 'message' => 'Razorpay payment was not completed.']);
        exit;
    }
    if ($customerName === '' || $customerPhone === '') {
        echo json_encode(['ok' => false, 'message' => 'Please enter your Full Name and Mobile Number.']);
        exit;
    }

    $payStatus = ($paymentMethod === 'RAZORPAY' && $txnRef !== '') ? 'Paid' : ($paymentMethod === 'UPI' && $txnRef !== '' ? 'Verification Pending' : 'Pending');

    try {
        // Resolve customer ID
        $validCustomerId = $loggedInCustomerId;
        $chkCust = $pdo->prepare("SELECT id FROM customers WHERE id = ? LIMIT 1");
        $chkCust->execute([$validCustomerId]);
        if (!$chkCust->fetchColumn()) {
            $byPhone = $pdo->prepare("SELECT id FROM customers WHERE phone = ? LIMIT 1");
            $byPhone->execute([$customerPhone]);
            $foundId = (int)$byPhone->fetchColumn();
            if ($foundId > 0) {
                $validCustomerId = $foundId;
            } else {
                $custCols = $pdo->query("SHOW COLUMNS FROM `customers`")->fetchAll(PDO::FETCH_COLUMN);
                $cData = ['full_name' => $customerName, 'name' => $customerName, 'phone' => $customerPhone, 'email' => $customerEmail, 'address' => $deliveryAddr];
                $cInsCols = [];
                $cInsVals = [];
                foreach ($cData as $col => $val) {
                    if (in_array($col, $custCols, true)) {
                        $cInsCols[] = "`$col`";
                        $cInsVals[] = $val;
                    }
                }
                $pdo->prepare("INSERT INTO customers (" . implode(', ', $cInsCols) . ") VALUES (" . implode(', ', array_fill(0, count($cInsCols), '?')) . ")")->execute($cInsVals);
                $validCustomerId = (int)$pdo->lastInsertId();
            }
        }

        $createdRefs = [];
        $saleItemsToInsert = [];

        // 1) Process all RENTAL items into `rental_bookings`
        foreach ($cartDisplayItems as $item) {
            if ($item['mode'] === 'sale') {
                $saleItemsToInsert[] = $item;
                continue;
            }

            $rentalCols = $pdo->query("SHOW COLUMNS FROM `rental_bookings`")->fetchAll(PDO::FETCH_COLUMN);
            $rPayStatus = ($payStatus === 'Paid') ? 'paid' : 'pending';
            $rOrderStat = ($rPayStatus === 'paid') ? 'confirmed' : 'pending_payment';

            // Pick a physical unit
            $puId = $item['unit_id'] > 0 ? $item['unit_id'] : null;
            if ($puId === null && $pdo->query("SHOW TABLES LIKE 'physical_units'")->fetchColumn()) {
                $uPick = $pdo->prepare("SELECT id FROM physical_units WHERE product_id = ? ORDER BY id ASC LIMIT 1");
                $uPick->execute([$item['product_id']]);
                $puId = (int)$uPick->fetchColumn() ?: null;
            }

            for ($qIdx = 0; $qIdx < $item['quantity']; $qIdx++) {
                $ref = 'SHR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
                $createdRefs[] = $ref;
                $blockedUntil = date('Y-m-d', strtotime($item['end_date'] . ' +' . $item['buffer_days'] . ' days'));
                $perUnitRent  = $item['line_rent'] / $item['quantity'];
                $perUnitDep   = $item['line_dep'] / $item['quantity'];

                $notes = "Cart Checkout | Set: {$item['unit_label']} | Payment: $paymentMethod"
                    . ($txnRef !== '' ? " | Txn: $txnRef" : '')
                    . ($deliveryAddr !== '' ? " | Address: $deliveryAddr" : '');

                $data = [
                    'booking_number'   => $ref,
                    'customer_id'      => $validCustomerId,
                    'product_id'       => $item['product_id'],
                    'physical_unit_id' => $puId,
                    'booking_source'   => 'website',
                    'start_date'       => $item['start_date'],
                    'end_date'         => $item['end_date'],
                    'blocked_until'    => $blockedUntil,
                    'rental_charge'    => number_format($perUnitRent, 2, '.', ''),
                    'security_deposit' => number_format($perUnitDep, 2, '.', ''),
                    'late_fee_charged' => '0.00',
                    'damage_deduction' => '0.00',
                    'deposit_refunded' => '0.00',
                    'booking_status'   => $rOrderStat,
                    'payment_status'   => $rPayStatus,
                    'inspection_notes' => $notes,
                ];

                $iCols = [];
                $iVals = [];
                foreach ($data as $c => $v) {
                    if (in_array($c, $rentalCols, true)) {
                        $iCols[] = "`$c`";
                        $iVals[] = $v;
                    }
                }
                $pdo->prepare("INSERT INTO `rental_bookings` (" . implode(', ', $iCols) . ") VALUES (" . implode(', ', array_fill(0, count($iCols), '?')) . ")")->execute($iVals);
            }
        }

        // 2) Process all SALE items into one `sales_orders` + `sales_order_items`
        if (!empty($saleItemsToInsert)) {
            $saleRef = 'SHS-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $createdRefs[] = $saleRef;
            $soPayStatus   = ($paymentMethod === 'RAZORPAY' && $txnRef !== '') ? 'paid' : 'pending';
            $soOrderStatus = ($soPayStatus === 'paid') ? 'confirmed' : 'pending_payment';

            $soStmt = $pdo->prepare("
                INSERT INTO sales_orders (
                    order_number, customer_id, booking_source, subtotal, discount_amount, total_amount,
                    payment_method, transaction_id, razorpay_payment_id, order_status, payment_status,
                    shipping_address, delivery_address
                ) VALUES (?, ?, 'website', ?, 0.00, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $soStmt->execute([
                $saleRef,
                $validCustomerId,
                $saleSubtotal,
                $saleSubtotal,
                $paymentMethod,
                $txnRef !== '' ? $txnRef : null,
                ($paymentMethod === 'RAZORPAY' && $txnRef !== '') ? $txnRef : null,
                $soOrderStatus,
                $soPayStatus,
                $deliveryAddr !== '' ? $deliveryAddr : null,
                $deliveryAddr !== '' ? $deliveryAddr : null,
            ]);
            $soId = (int)$pdo->lastInsertId();

            if ($soId > 0 && $pdo->query("SHOW TABLES LIKE 'sales_order_items'")->fetchColumn()) {
                $soiCols = $pdo->query("SHOW COLUMNS FROM `sales_order_items`")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($saleItemsToInsert as $sItem) {
                    $unitP = $sItem['line_total'] / $sItem['quantity'];
                    $rowMap = [
                        'sales_order_id' => $soId,
                        'product_id'     => $sItem['product_id'],
                        'quantity'       => $sItem['quantity'],
                        'unit_price'     => $unitP,
                        'price'          => $unitP,
                        'total_price'    => $sItem['line_total'],
                    ];
                    $cols = [];
                    $vals = [];
                    foreach ($rowMap as $c => $v) {
                        if (in_array($c, $soiCols, true)) {
                            $cols[] = "`$c`";
                            $vals[] = $v;
                        }
                    }
                    if (!empty($cols)) {
                        $pdo->prepare("INSERT INTO `sales_order_items` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")")->execute($vals);
                    }
                }
            }
        }

        // Clear customer's persistent cart after successful order
        $pdo->prepare("DELETE FROM cart_items WHERE customer_id = ?")->execute([$loggedInCustomerId]);
        unset($_SESSION['cart']);

        echo json_encode([
            'ok'           => true,
            'booking_refs' => implode(', ', $createdRefs),
            'total_amount' => $grandTotal,
            'message'      => 'Your cart order has been placed!'
        ]);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'message' => 'Checkout Error: ' . $e->getMessage()]);
    }
    exit;
}

$adminUploadedQrUrl = null;
if ($paymentConfig['upi_qr_image'] !== '') {
    $adminUploadedQrUrl = resolveCartImg($paymentConfig['upi_qr_image']);
}

$pageTitle = 'Shopping Bag & Checkout — SH ORNATE';
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($paymentConfig['razorpay_enabled']): ?>
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<?php endif; ?>

<section class="max-w-[1320px] mx-auto px-3.5 sm:px-6 py-6 sm:py-10">
    <!-- Header -->
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <nav class="text-xs text-stone-500 flex items-center gap-1.5 mb-1">
                <a href="index.php" class="hover:text-[#a87925]">Home</a>
                <i class="bi bi-chevron-right text-[10px]"></i>
                <span class="text-stone-700 font-semibold">Shopping Bag</span>
            </nav>
            <h1 class="display text-2xl sm:text-4xl font-bold text-[#1b211f]">
                Your Jewellery Bag <span class="text-base sm:text-lg font-normal text-stone-500">(<?= count($cartDisplayItems) ?> <?= count($cartDisplayItems) === 1 ? 'Item' : 'Items' ?>)</span>
            </h1>
        </div>

        <div class="flex items-center gap-3">
            <a href="rent.php" class="text-xs sm:text-sm font-semibold text-[#063c37] hover:underline flex items-center gap-1.5">
                <i class="bi bi-arrow-left"></i> Continue Browsing
            </a>
            <?php if (!empty($cartDisplayItems)): ?>
                <form method="POST" onsubmit="return confirm('Clear all items from your bag?');">
                    <input type="hidden" name="cart_action" value="clear">
                    <button type="submit" class="text-xs font-semibold text-rose-700 hover:underline">Clear Bag</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($cartDisplayItems)): ?>
        <!-- EMPTY CART STATE -->
        <div class="rounded-3xl bg-[#fffaf0] border border-[#e6d5b2] p-10 sm:p-16 text-center max-w-xl mx-auto shadow-xs">
            <div class="w-16 h-16 rounded-full bg-[#063c37] text-[#f0d48b] grid place-items-center mx-auto text-2xl mb-4">
                <i class="bi bi-bag-heart"></i>
            </div>
            <h2 class="display text-2xl font-bold text-[#1b211f]">Your Jewellery Bag is Empty</h2>
            <p class="text-xs sm:text-sm text-stone-600 mt-2">
                Explore our handcrafted Kundan, Temple, Polki, and Bridal collections available for rent or purchase.
            </p>
            <div class="flex flex-wrap justify-center gap-3 mt-6">
                <a href="rent.php" class="btn-gold px-6 py-3 rounded-full text-xs sm:text-sm font-bold">Explore Rental Catalogue</a>
                <a href="rent.php?mode=sale" class="btn-green px-6 py-3 rounded-full text-xs sm:text-sm font-bold">Buy Fine Jewellery</a>
            </div>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-[1.2fr_0.8fr] gap-6 sm:gap-8 items-start">

            <!-- LEFT: CART ITEMS LIST -->
            <div class="space-y-4">
                <?php foreach ($cartDisplayItems as $item): ?>
                    <div class="rounded-2xl bg-[#fffaf0] border border-[#e6d5b2] p-4 sm:p-5 flex flex-col sm:flex-row gap-4 shadow-2xs">
                        <a href="product.php?id=<?= $item['product_id'] ?>" class="shrink-0">
                            <img src="<?= htmlspecialchars($item['image']) ?>" alt="<?= htmlspecialchars($item['title']) ?>"
                                class="w-full sm:w-28 h-44 sm:h-28 rounded-xl object-cover border border-[#dec898]">
                        </a>

                        <div class="flex-1 min-w-0 flex flex-col justify-between">
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider <?= $item['mode'] === 'rental' ? 'bg-[#063c37] text-[#f0d48b]' : 'bg-[#f4d889] text-[#1b211f]' ?>">
                                            <?= $item['mode'] === 'rental' ? 'Rental' : 'Purchase' ?>
                                        </span>
                                        <span class="text-[11px] font-mono text-stone-500 ml-1.5">SKU: <?= htmlspecialchars($item['sku']) ?></span>
                                        <h3 class="display text-lg font-bold text-[#1b211f] mt-1">
                                            <a href="product.php?id=<?= $item['product_id'] ?>" class="hover:text-[#a87925]"><?= htmlspecialchars($item['title']) ?></a>
                                        </h3>
                                        <p class="text-xs text-[#07564c] font-medium mt-0.5"><?= htmlspecialchars($item['unit_label']) ?></p>
                                    </div>

                                    <!-- Remove Button -->
                                    <form method="POST">
                                        <input type="hidden" name="cart_action" value="remove">
                                        <input type="hidden" name="item_key" value="<?= htmlspecialchars($item['item_key']) ?>">
                                        <button type="submit" title="Remove item" class="w-8 h-8 rounded-full hover:bg-rose-50 text-stone-400 hover:text-rose-600 grid place-items-center transition">
                                            <i class="bi bi-trash3"></i>
                                        </button>
                                    </form>
                                </div>

                                <!-- Rental Date Editor -->
                                <?php if ($item['mode'] === 'rental'): ?>
                                    <form method="POST" class="mt-3 p-2.5 rounded-xl bg-white border border-[#e6d5b2] flex flex-wrap items-center gap-2 text-xs">
                                        <input type="hidden" name="cart_action" value="dates">
                                        <input type="hidden" name="item_key" value="<?= htmlspecialchars($item['item_key']) ?>">
                                        <span class="font-semibold text-stone-600"><i class="bi bi-calendar3 text-[#a87925]"></i> Dates:</span>
                                        <input type="date" name="start_date" value="<?= htmlspecialchars($item['start_date']) ?>" min="<?= date('Y-m-d') ?>"
                                            onchange="this.form.submit()" class="border border-[#dec898] rounded-lg px-2 py-1 text-xs">
                                        <span>to</span>
                                        <input type="date" name="end_date" value="<?= htmlspecialchars($item['end_date']) ?>" min="<?= htmlspecialchars($item['start_date']) ?>"
                                            onchange="this.form.submit()" class="border border-[#dec898] rounded-lg px-2 py-1 text-xs">
                                        <span class="text-[11px] font-semibold text-[#063c37] ml-auto">(<?= $item['days'] ?> Days)</span>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <!-- Quantity + Line Price -->
                            <div class="flex flex-wrap items-center justify-between gap-3 mt-4 pt-3 border-t border-[#ead8b4]">
                                <div class="inline-flex items-center rounded-full border border-[#dec898] bg-white overflow-hidden">
                                    <form method="POST" class="inline">
                                        <input type="hidden" name="cart_action" value="qty">
                                        <input type="hidden" name="item_key" value="<?= htmlspecialchars($item['item_key']) ?>">
                                        <input type="hidden" name="delta" value="-1">
                                        <button type="submit" class="w-8 h-8 grid place-items-center text-stone-700 hover:bg-[#f4ead9] font-bold">−</button>
                                    </form>
                                    <span class="px-3 text-xs font-bold text-[#1b211f]"><?= $item['quantity'] ?></span>
                                    <form method="POST" class="inline">
                                        <input type="hidden" name="cart_action" value="qty">
                                        <input type="hidden" name="item_key" value="<?= htmlspecialchars($item['item_key']) ?>">
                                        <input type="hidden" name="delta" value="1">
                                        <button type="submit" class="w-8 h-8 grid place-items-center text-stone-700 hover:bg-[#f4ead9] font-bold">+</button>
                                    </form>
                                </div>

                                <div class="text-right">
                                    <?php if ($item['mode'] === 'rental'): ?>
                                        <div class="text-[11px] text-stone-500">
                                            Rent: ₹<?= number_format($item['line_rent']) ?> + Deposit: ₹<?= number_format($item['line_dep']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="text-base sm:text-lg font-bold text-[#8c2431]">
                                        ₹<?= number_format($item['line_total']) ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- RIGHT: ORDER SUMMARY & CHECKOUT TRIGGER -->
            <div class="rounded-2xl bg-[#fffaf0] border border-[#e6d5b2] p-5 sm:p-6 lg:sticky lg:top-20 space-y-4 shadow-xs">
                <h2 class="display text-xl font-bold text-[#1b211f] border-b border-[#e6d5b2] pb-3">Bag Summary</h2>

                <div class="space-y-2.5 text-xs sm:text-sm">
                    <?php if ($rentalSubtotal > 0): ?>
                        <div class="flex justify-between text-stone-600">
                            <span>Rental Charges</span>
                            <b class="text-stone-800">₹<?= number_format($rentalSubtotal) ?></b>
                        </div>
                        <div class="flex justify-between text-stone-600">
                            <span>Refundable Security Deposit</span>
                            <b class="text-stone-800">₹<?= number_format($depositTotal) ?></b>
                        </div>
                    <?php endif; ?>
                    <?php if ($saleSubtotal > 0): ?>
                        <div class="flex justify-between text-stone-600">
                            <span>Jewellery Purchase Subtotal</span>
                            <b class="text-stone-800">₹<?= number_format($saleSubtotal) ?></b>
                        </div>
                    <?php endif; ?>
                    <div class="flex justify-between text-stone-600">
                        <span>Delivery (Bengaluru Studio / Express)</span>
                        <b class="text-emerald-700">FREE</b>
                    </div>

                    <div class="flex justify-between items-center pt-3 border-t border-dashed border-[#dec898] text-base sm:text-lg">
                        <span class="font-bold text-[#1b211f]">Grand Total</span>
                        <strong class="text-xl sm:text-2xl text-[#8c2431]">₹<?= number_format($grandTotal) ?></strong>
                    </div>
                </div>

                <button type="button" onclick="openCartCheckoutModal()"
                    class="btn-gold w-full rounded-full py-3.5 text-sm font-bold flex items-center justify-center gap-2 shadow-md">
                    <i class="bi bi-lock-fill"></i>
                    <span>Proceed to Checkout (₹<?= number_format($grandTotal) ?>)</span>
                </button>

                <div class="pt-2 text-[11px] text-stone-500 space-y-1">
                    <p class="flex items-center gap-1.5"><i class="bi bi-shield-check text-[#063c37]"></i> Hospital-grade sanitized jewellery guaranteed</p>
                    <p class="flex items-center gap-1.5"><i class="bi bi-arrow-repeat text-[#063c37]"></i> 100% security deposit refund within 24 hrs of return</p>
                </div>
            </div>
        </div>
    <?php endif; ?>
</section>

<!-- ===================================================================== -->
<!-- CART CHECKOUT & ADMIN-ENABLED PAYMENT MODAL                           -->
<!-- ===================================================================== -->
<div id="cartCheckoutModal" class="hidden fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/65 backdrop-blur-xs p-0 sm:p-4">
    <div class="bg-white w-full max-w-2xl rounded-t-3xl sm:rounded-2xl shadow-2xl border border-[#ead8b4] overflow-hidden max-h-[92vh] flex flex-col">
        <div class="px-5 sm:px-6 py-4 bg-[#063c37] text-white flex items-center justify-between shrink-0">
            <div>
                <span class="text-[10px] uppercase tracking-[0.25em] text-[#e8c879] block">SH ORNATE Secure Checkout</span>
                <h3 class="display text-lg sm:text-xl text-white">Complete Your Bag Order</h3>
            </div>
            <button type="button" onclick="closeCartCheckoutModal()"
                class="w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 text-white grid place-items-center transition">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div id="cartCheckoutBody" class="p-4 sm:p-6 overflow-y-auto space-y-5 text-xs sm:text-sm">
            <!-- Customer Details -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                <h4 class="text-xs font-bold uppercase tracking-wider text-[#063c37] flex items-center gap-1.5">
                    <i class="bi bi-person-check-fill text-emerald-700"></i> Customer &amp; Delivery Details
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-stone-600 mb-1">Full Name *</label>
                        <input type="text" id="cartCustName" value="<?= htmlspecialchars($customerProfile['name']) ?>"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-medium">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-stone-600 mb-1">Mobile / WhatsApp *</label>
                        <input type="tel" id="cartCustPhone" value="<?= htmlspecialchars($customerProfile['phone']) ?>"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-medium">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-stone-600 mb-1">Email Address</label>
                        <input type="email" id="cartCustEmail" value="<?= htmlspecialchars($customerProfile['email']) ?>"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-stone-600 mb-1">Delivery Address *</label>
                        <input type="text" id="cartCustAddress" value="<?= htmlspecialchars($customerProfile['address']) ?>" placeholder="Enter delivery address"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white">
                    </div>
                </div>
            </div>

            <!-- Admin-Enabled Payment Options Only -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-[#063c37] flex items-center gap-1.5">
                        <i class="bi bi-credit-card-2-front-fill"></i> Select Payment Option
                    </h4>
                    <span class="text-sm font-bold text-[#8c2431]">Payable: ₹<?= number_format($grandTotal) ?></span>
                </div>

                <?php if (empty($enabledPaymentMethods)): ?>
                    <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                        No online payment methods are active in Admin Settings. Please contact us on WhatsApp.
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 sm:grid-cols-<?= min(3, count($enabledPaymentMethods)) ?> gap-2.5">
                        <?php foreach ($enabledPaymentMethods as $mIdx => $method):
                            $isFirst = ($mIdx === 0);
                        ?>
                            <label class="cart-pay-card cursor-pointer rounded-xl p-3 flex sm:flex-col items-center sm:items-start gap-2.5 transition <?= $isFirst ? 'border-2 border-[#063c37] bg-[#f4fbf9]' : 'border border-[#eadfc9] bg-white' ?>">
                                <input type="radio" name="cartPaymentMethod" value="<?= htmlspecialchars($method['code']) ?>"
                                    <?= $isFirst ? 'checked' : '' ?>
                                    onchange="switchCartPaymentMethod(this)" class="accent-[#063c37]">
                                <div>
                                    <div class="font-bold text-xs sm:text-sm text-[#063c37] flex items-center gap-1.5">
                                        <i class="bi <?= htmlspecialchars($method['icon']) ?>"></i>
                                        <span><?= htmlspecialchars($method['label']) ?></span>
                                    </div>
                                    <span class="text-[10px] sm:text-[11px] text-stone-500 block mt-0.5"><?= htmlspecialchars($method['sub']) ?></span>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($paymentConfig['upi_enabled']):
                        $upiPayload = 'upi://pay?pa=' . rawurlencode($paymentConfig['upi_id'])
                            . '&pn=' . rawurlencode($paymentConfig['upi_name'])
                            . '&am=' . number_format($grandTotal, 2, '.', '')
                            . '&cu=INR&tn=' . rawurlencode('SH-ORNATE-BAG');
                        $qrSrc = $paymentConfig['upi_id'] !== ''
                            ? 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=6&data=' . rawurlencode($upiPayload)
                            : ($adminUploadedQrUrl ?? '');
                    ?>
                        <div id="cartUpiPanel" class="<?= ($enabledPaymentMethods[0]['code'] === 'UPI') ? '' : 'hidden' ?> p-4 rounded-2xl bg-[#f4fbf9] border-2 border-[#063c37]/25 flex flex-col sm:flex-row items-center gap-4">
                            <?php if ($qrSrc !== ''): ?>
                                <img src="<?= htmlspecialchars($qrSrc) ?>" alt="UPI QR" class="w-36 h-36 rounded-xl bg-white p-2 border border-[#dcc8a0] shrink-0">
                            <?php endif; ?>
                            <div class="flex-1 space-y-2 w-full">
                                <p class="text-xs text-stone-700">Scan QR with any UPI app to pay <strong class="text-base text-[#8c2431]">₹<?= number_format($grandTotal) ?></strong></p>
                                <?php if ($paymentConfig['upi_id'] !== ''): ?>
                                    <div class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 font-mono text-xs font-bold"><?= htmlspecialchars($paymentConfig['upi_id']) ?></div>
                                <?php endif; ?>
                                <input type="text" id="cartUpiTxnRef" placeholder="Enter 12-digit UPI UTR Ref No. (Optional)"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-mono">
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <p id="cartCheckoutErr" class="hidden text-xs font-semibold text-red-700 bg-red-50 border border-red-200 p-2.5 rounded-xl"></p>

            <div class="pt-3 border-t border-[#eadfc9] flex items-center justify-between gap-3">
                <button type="button" onclick="closeCartCheckoutModal()" class="px-5 py-2.5 rounded-xl border border-stone-300 text-stone-600 font-semibold">Cancel</button>
                <?php if (!empty($enabledPaymentMethods)): ?>
                    <button type="button" id="cartPlaceOrderBtn" onclick="submitCartOrder()"
                        class="flex-1 btn-gold rounded-xl py-3 px-6 font-bold flex items-center justify-center gap-2 shadow-md">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Confirm &amp; Place Order</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Success Receipt -->
        <div id="cartSuccessBody" class="hidden p-8 text-center space-y-4">
            <div class="w-16 h-16 rounded-full bg-emerald-100 text-emerald-700 grid place-items-center mx-auto text-3xl">
                <i class="bi bi-check-lg"></i>
            </div>
            <h4 class="display text-2xl font-bold text-[#1b211f]">Bag Order Confirmed!</h4>
            <p class="text-xs sm:text-sm text-stone-600">
                Reference ID(s): <strong id="cartReceiptRefs" class="font-mono text-[#063c37] bg-[#f4ead9] px-2.5 py-1 rounded"></strong>
            </p>
            <div class="pt-2 flex justify-center gap-3">
                <a href="rent.php" class="btn-green px-6 py-2.5 rounded-full text-xs sm:text-sm font-bold">Continue Shopping</a>
            </div>
        </div>
    </div>
</div>

<script>
    const isCartUserLoggedIn = <?= json_encode($isCustomerLoggedIn) ?>;
    const cartGrandTotal = Number(<?= json_encode($grandTotal) ?>) || 0;
    const cartRazorpayKey = <?= json_encode($paymentConfig['razorpay_key_id']) ?>;

    function openCartCheckoutModal() {
        if (!isCartUserLoggedIn) {
            if (typeof openAuthModal === 'function') openAuthModal('login');
            else document.getElementById('authModal')?.classList.remove('hidden');
            return;
        }
        document.getElementById('cartCheckoutModal')?.classList.remove('hidden');
        const fd = new FormData();
        fd.append('action_type', 'checkout_started');
        fd.append('amount', String(cartGrandTotal));
        fd.append('checkout_status', 'not_paid_yet');
        fd.append('details', `Went to Bag Checkout (Total: ₹${cartGrandTotal.toLocaleString('en-IN')})`);
        fetch('includes/activity_tracker.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => { if (d.log_id) cartCheckoutLogId = d.log_id; })
            .catch(() => {});
        document.body.style.overflow = 'hidden';
    }

 function closeCartCheckoutModal() {
        const done = !document.getElementById('cartSuccessBody')?.classList.contains('hidden');
        if (cartCheckoutLogId > 0 && !done) {
            const fd = new FormData();
            fd.append('action_type', 'checkout_abandoned');
            fd.append('activity_log_id', String(cartCheckoutLogId));
            navigator.sendBeacon('includes/activity_tracker.php', fd);
            cartCheckoutLogId = 0;
        }
        document.getElementById('cartCheckoutModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    function switchCartPaymentMethod(radioEl) {
        document.querySelectorAll('.cart-pay-card').forEach(c => {
            c.classList.remove('border-2', 'border-[#063c37]', 'bg-[#f4fbf9]');
            c.classList.add('border', 'border-[#eadfc9]', 'bg-white');
        });
        const card = radioEl.closest('.cart-pay-card');
        card?.classList.remove('border', 'border-[#eadfc9]', 'bg-white');
        card?.classList.add('border-2', 'border-[#063c37]', 'bg-[#f4fbf9]');

        const upiPanel = document.getElementById('cartUpiPanel');
        if (upiPanel) upiPanel.classList.toggle('hidden', radioEl.value !== 'UPI');
    }

    async function submitCartOrder() {
        const name = document.getElementById('cartCustName').value.trim();
        const phone = document.getElementById('cartCustPhone').value.trim();
        const email = document.getElementById('cartCustEmail').value.trim();
        const address = document.getElementById('cartCustAddress').value.trim();
        const payEl = document.querySelector('input[name="cartPaymentMethod"]:checked');
        const payMode = payEl ? payEl.value : '';
        const errBox = document.getElementById('cartCheckoutErr');
        errBox.classList.add('hidden');

        if (!name || !phone || !payMode) {
            errBox.textContent = 'Please fill in your name, mobile number, and select a payment method.';
            errBox.classList.remove('hidden');
            return;
        }

        if (payMode === 'RAZORPAY') {
            if (typeof Razorpay === 'undefined' || !cartRazorpayKey) {
                errBox.textContent = 'Razorpay is not configured in Admin Settings.';
                errBox.classList.remove('hidden');
                return;
            }
            const orderFd = new FormData();
            orderFd.append('total_amount', String(cartGrandTotal));
            const oRes = await fetch('product.php?ajax_razorpay_order=1', {
                method: 'POST',
                body: orderFd
            });
            const oData = await oRes.json();
            if (!oData.ok) {
                errBox.textContent = oData.message || 'Unable to start Razorpay.';
                errBox.classList.remove('hidden');
                return;
            }
            const rzp = new Razorpay({
                key: oData.key_id,
                amount: oData.amount_paise,
                currency: 'INR',
                name: 'SH ORNATE',
                description: 'Jewellery Bag Checkout',
                order_id: oData.order_id || undefined,
                prefill: {
                    name,
                    email,
                    contact: phone
                },
                theme: {
                    color: '#063c37'
                },
                handler: function(resp) {
                    finalizeCartCheckout(name, phone, email, address, 'RAZORPAY', resp.razorpay_payment_id || '');
                }
            });
            rzp.open();
            return;
        }

        const upiRef = document.getElementById('cartUpiTxnRef')?.value.trim() || '';
        await finalizeCartCheckout(name, phone, email, address, payMode, upiRef);
    }

    async function finalizeCartCheckout(name, phone, email, address, payMode, txnRef) {
        const errBox = document.getElementById('cartCheckoutErr');
        const btn = document.getElementById('cartPlaceOrderBtn');
        if (btn) btn.disabled = true;

        const fd = new FormData();
        fd.append('customer_name', name);
        fd.append('customer_phone', phone);
        fd.append('customer_email', email);
        fd.append('delivery_address', address);
        fd.append('payment_method', payMode);
        fd.append('payment_txn_ref', txnRef);

        try {
            const res = await fetch('cart.php?ajax_cart_checkout=1', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (!data.ok) {
                errBox.textContent = data.message || 'Unable to complete order.';
                errBox.classList.remove('hidden');
            } else {
                document.getElementById('cartReceiptRefs').textContent = data.booking_refs;
                document.getElementById('cartCheckoutBody').classList.add('hidden');
                document.getElementById('cartSuccessBody').classList.remove('hidden');
            }
        } catch (e) {
            errBox.textContent = 'Network error. Please try again.';
            errBox.classList.remove('hidden');
        } finally {
            if (btn) btn.disabled = false;
        }
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>