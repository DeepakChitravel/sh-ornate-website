<?php
// C:\xampp\htdocs\sh-ornate-website\product.php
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
// 1. DETECT LOGGED-IN CUSTOMER & LOAD PROFILE DETAILS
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
}

// =========================================================================
// 2. LOAD ENABLED PAYMENT OPTIONS FROM ADMIN PANEL SETTINGS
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
                if (!empty($kv['razorpay_secret']))     $paymentConfig['razorpay_key_secret'] = trim((string)$kv['razorpay_key_secret']);
                if (isset($kv['cod_enabled']))          $paymentConfig['cod_enabled']         = ((string)$kv['cod_enabled'] === '1');
                if (isset($kv['enable_cod']))           $paymentConfig['cod_enabled']         = ((string)$kv['enable_cod'] === '1');
            }
        }
    }
} catch (Throwable $e) {
}

if ($paymentConfig['razorpay_key_id'] === '' && defined('RAZORPAY_KEY_ID')) {
    $paymentConfig['razorpay_key_id'] = trim((string)RAZORPAY_KEY_ID);
}
if ($paymentConfig['razorpay_key_secret'] === '' && defined('RAZORPAY_KEY_SECRET')) {
    $paymentConfig['razorpay_key_secret'] = trim((string)RAZORPAY_KEY_SECRET);
}

$enabledPaymentMethods = [];
if ($paymentConfig['upi_enabled']) {
    $enabledPaymentMethods[] = [
        'code'  => 'UPI',
        'label' => 'UPI / QR Pay',
        'sub'   => 'GPay, PhonePe, Paytm',
        'icon'  => 'bi-qr-code-scan',
    ];
}
if ($paymentConfig['razorpay_enabled']) {
    $enabledPaymentMethods[] = [
        'code'  => 'RAZORPAY',
        'label' => 'Razorpay / Card',
        'sub'   => 'UPI, Credit/Debit, NetBanking',
        'icon'  => 'bi-shield-lock-fill',
    ];
}
if ($paymentConfig['cod_enabled']) {
    $enabledPaymentMethods[] = [
        'code'  => 'COD',
        'label' => 'Cash on Delivery',
        'sub'   => 'Pay at Doorstep / Store',
        'icon'  => 'bi-cash-stack',
    ];
}

// Inspect `products` columns dynamically
$productCols = [];
try {
    $productCols = $pdo->query("SHOW COLUMNS FROM `products`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('views', $productCols, true)) {
        $pdo->exec("ALTER TABLE `products` ADD COLUMN `views` INT(11) NOT NULL DEFAULT 0");
        $productCols[] = 'views';
    }
} catch (Throwable $e) {
}

$activeCond = in_array('is_active', $productCols, true)
    ? "p.is_active = 1"
    : (in_array('status', $productCols, true) ? "p.status = 1" : "1=1");

function resolveValidProductImg(?string $path): ?string
{
    $path = trim((string)$path);
    if ($path === '') return null;
    if (preg_match('#^https?://#i', $path)) return $path;
    $clean = ltrim(str_replace('\\', '/', $path), '/');
    if (file_exists(__DIR__ . '/' . $clean)) return SITE_URL . '/' . $clean;
    if (file_exists(__DIR__ . '/../sh-ornate-admin/' . $clean)) return ADMIN_URL . '/' . $clean;
    return null;
}

function formatDetailDurationLabel(int $days): string
{
    if ($days <= 1) return '/ Day';
    if ($days === 7) return '/ 1 Week (7 Days)';
    if ($days === 14) return '/ 2 Weeks (14 Days)';
    return '/ ' . $days . ' Days';
}

function detectUnitsTable(PDO $pdo): ?string
{
    foreach (['physical_units', 'product_units'] as $tbl) {
        try {
            if ($pdo->query("SHOW TABLES LIKE '$tbl'")->fetchColumn()) {
                return $tbl;
            }
        } catch (Throwable $e) {
        }
    }
    return null;
}

function detectRentalsTable(PDO $pdo): ?string
{
    foreach (['rental_bookings', 'rental_orders', 'rentals'] as $tbl) {
        try {
            if ($pdo->query("SHOW TABLES LIKE '$tbl'")->fetchColumn()) {
                return $tbl;
            }
        } catch (Throwable $e) {
        }
    }
    return null;
}

/**
 * Compute booked intervals & fully booked dates for a product.
 * ONLY blocks dates when `payment_status` is 'paid' and booking is not cancelled/completed/returned.
 */
function getProductBookedCalendarData(PDO $pdo, int $productId, int $fallbackStock = 1, int $bufferDays = 2): array
{
    $totalUnits = max(0, $fallbackStock);
    $unitsTbl   = detectUnitsTable($pdo);
    if ($unitsTbl !== null) {
        try {
            $uCols    = $pdo->query("SHOW COLUMNS FROM `$unitsTbl`")->fetchAll(PDO::FETCH_COLUMN);
            $condCol  = in_array('condition_status', $uCols, true) ? 'condition_status' : (in_array('status', $uCols, true) ? 'status' : null);
            $whereAct = $condCol ? "AND (`$condCol` IS NULL OR LOWER(`$condCol`) NOT IN ('damaged','retired','lost','inactive'))" : "";
            $uStmt    = $pdo->prepare("SELECT COUNT(*) FROM `$unitsTbl` WHERE product_id = ? $whereAct");
            $uStmt->execute([$productId]);
            $cnt = (int)$uStmt->fetchColumn();
            if ($cnt > 0) {
                $totalUnits = $cnt;
            }
        } catch (Throwable $e) {
        }
    }
    if ($totalUnits <= 0) {
        $totalUnits = 1;
    }

    $intervals  = [];
    $rentalsTbl = detectRentalsTable($pdo);
    if ($rentalsTbl !== null) {
        try {
            $rCols     = $pdo->query("SHOW COLUMNS FROM `$rentalsTbl`")->fetchAll(PDO::FETCH_COLUMN);
            $statusCol = null;
            foreach (['booking_status', 'rental_status', 'status', 'order_status'] as $cand) {
                if (in_array($cand, $rCols, true)) {
                    $statusCol = $cand;
                    break;
                }
            }
            $payCol = null;
            foreach (['payment_status', 'pay_status'] as $cand) {
                if (in_array($cand, $rCols, true)) {
                    $payCol = $cand;
                    break;
                }
            }

            $notClosed = $statusCol
                ? "LOWER(COALESCE(rb.`$statusCol`, '')) NOT IN ('cancelled','canceled','rejected','completed','returned','returned_pending_inspection')"
                : "1=1";

            if ($payCol) {
                $paidOnlyCond = "AND $notClosed AND LOWER(COALESCE(rb.`$payCol`, '')) = 'paid'";
            } elseif ($statusCol) {
                $paidOnlyCond = "AND LOWER(COALESCE(rb.`$statusCol`, '')) IN ('confirmed','dispatched','active')";
            } else {
                $paidOnlyCond = "";
            }

            // Always use current admin buffer_days dynamically so changing buffer_days to 0 in Admin updates immediately
            $endExpr = "DATE_ADD(rb.end_date, INTERVAL ? DAY)";

            if (in_array('product_id', $rCols, true)) {
                $sql = "
                    SELECT rb.start_date, $endExpr AS effective_end
                    FROM `$rentalsTbl` rb
                    WHERE rb.product_id = ?
                      $paidOnlyCond
                      AND $endExpr >= CURDATE()
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$bufferDays, $productId, $bufferDays]);
                $intervals = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } elseif (in_array('physical_unit_id', $rCols, true) && $unitsTbl !== null) {
                $sql = "
                    SELECT rb.start_date, $endExpr AS effective_end
                    FROM `$rentalsTbl` rb
                    INNER JOIN `$unitsTbl` pu ON rb.physical_unit_id = pu.id
                    WHERE pu.product_id = ?
                      $paidOnlyCond
                      AND $endExpr >= CURDATE()
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$bufferDays, $productId, $bufferDays]);
                $intervals = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Throwable $e) {
        }
    }

    $dayCounts = [];
    foreach ($intervals as $iv) {
        $sTs = strtotime($iv['start_date']);
        $eTs = strtotime($iv['effective_end'] ?: $iv['start_date']);
        if (!$sTs || !$eTs) continue;
        for ($cur = $sTs; $cur <= $eTs; $cur += 86400) {
            $dStr = date('Y-m-d', $cur);
            $dayCounts[$dStr] = ($dayCounts[$dStr] ?? 0) + 1;
        }
    }

    $bookedDates = [];
    foreach ($dayCounts as $dStr => $cnt) {
        if ($cnt >= $totalUnits) {
            $bookedDates[] = $dStr;
        }
    }
    sort($bookedDates);

    return [
        'total_units'  => $totalUnits,
        'booked_dates' => $bookedDates,
        'day_counts'   => $dayCounts,
    ];
}

// =========================================================================
// 2A. OFFER & COUPON ENGINE (LOAD APPLICABLE PROMOS + VALIDATE & COMPUTE)
// =========================================================================
function getProductApplicablePromos(PDO $pdo, int $productId): array
{
    $eligible = [];
    try {
        if (!$pdo->query("SHOW TABLES LIKE 'promotions'")->fetchColumn()) {
            return [];
        }
        $pCols     = $pdo->query("SHOW COLUMNS FROM `promotions`")->fetchAll(PDO::FETCH_COLUMN);
        $activeSql = in_array('is_active', $pCols, true) ? "is_active = 1" : "1=1";
        $validSql  = in_array('valid_until', $pCols, true) ? "(valid_until IS NULL OR valid_until >= CURDATE())" : "1=1";

        $rows = $pdo->query("SELECT * FROM `promotions` WHERE $activeSql AND $validSql ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $scope = $row['product_scope'] ?? 'all';
            if ($scope === 'specific') {
                $ids = json_decode((string)($row['target_product_ids'] ?? '[]'), true);
                if (!is_array($ids) || !in_array($productId, array_map('intval', $ids), true)) {
                    continue;
                }
            }
            $eligible[] = [
                'id'               => (int)$row['id'],
                'title'            => (string)($row['title'] ?? 'Special Offer'),
                'applicable_to'    => (string)($row['applicable_to'] ?? 'both'),
                'offer_type'       => (string)($row['offer_type'] ?? 'percentage_discount'),
                'min_qty'          => max(1, (int)($row['min_qty'] ?? 1)),
                'min_order_amount' => (float)($row['min_order_amount'] ?? 0),
                'discount_type'    => (string)($row['discount_type'] ?? 'percentage'),
                'discount_value'   => (float)($row['discount_value'] ?? 0),
                'max_discount_cap' => (float)($row['max_discount_cap'] ?? 0),
                'gift_name'        => (string)($row['gift_name'] ?? ''),
            ];
        }
    } catch (Throwable $e) {
    }
    return $eligible;
}

function evaluatePromoOrCoupon(
    PDO $pdo,
    int $productId,
    string $mode,
    float $subtotal,
    int $qty = 1,
    int $promoId = 0,
    string $couponCode = ''
): array {
    $mode       = ($mode === 'sale') ? 'sale' : 'rental';
    $couponCode = strtoupper(trim($couponCode));

    // 1. Check `promotions` table (by promoId or matching title/code)
    if ($promoId > 0 || $couponCode !== '') {
        try {
            if ($pdo->query("SHOW TABLES LIKE 'promotions'")->fetchColumn()) {
                $pCols     = $pdo->query("SHOW COLUMNS FROM `promotions`")->fetchAll(PDO::FETCH_COLUMN);
                $activeSql = in_array('is_active', $pCols, true) ? "is_active = 1" : "1=1";
                $validSql  = in_array('valid_until', $pCols, true) ? "(valid_until IS NULL OR valid_until >= CURDATE())" : "1=1";

                $promoRow = null;
                if ($promoId > 0) {
                    $st = $pdo->prepare("SELECT * FROM `promotions` WHERE id = ? AND $activeSql AND $validSql LIMIT 1");
                    $st->execute([$promoId]);
                    $promoRow = $st->fetch(PDO::FETCH_ASSOC);
                } elseif ($couponCode !== '') {
                    $st = $pdo->prepare("SELECT * FROM `promotions` WHERE UPPER(TRIM(title)) = ? AND $activeSql AND $validSql LIMIT 1");
                    $st->execute([$couponCode]);
                    $promoRow = $st->fetch(PDO::FETCH_ASSOC);
                }

                if ($promoRow) {
                    $appTo = $promoRow['applicable_to'] ?? 'both';
                    if ($appTo !== 'both' && $appTo !== $mode) {
                        return ['ok' => false, 'message' => "This offer applies only to $appTo orders."];
                    }

                    $scope = $promoRow['product_scope'] ?? 'all';
                    if ($scope === 'specific') {
                        $ids = json_decode((string)($promoRow['target_product_ids'] ?? '[]'), true);
                        if (!is_array($ids) || !in_array($productId, array_map('intval', $ids), true)) {
                            return ['ok' => false, 'message' => 'This offer is not applicable to this jewellery piece.'];
                        }
                    }

                    $minQty = max(1, (int)($promoRow['min_qty'] ?? 1));
                    if ($qty < $minQty) {
                        return ['ok' => false, 'message' => "Requires minimum $minQty jewellery item(s)."];
                    }

                    $minSpend = (float)($promoRow['min_order_amount'] ?? 0);
                    if ($subtotal < $minSpend) {
                        return ['ok' => false, 'message' => 'Minimum order amount of ₹' . number_format($minSpend) . ' required.'];
                    }

                    $offerType = $promoRow['offer_type'] ?? 'percentage_discount';
                    $discType  = $promoRow['discount_type'] ?? 'percentage';
                    $discVal   = (float)($promoRow['discount_value'] ?? 0);
                    $discCap   = (float)($promoRow['max_discount_cap'] ?? 0);
                    $giftName  = trim((string)($promoRow['gift_name'] ?? ''));

                    if ($offerType === 'complimentary_gift') {
                        return [
                            'ok'              => true,
                            'promo_id'        => (int)$promoRow['id'],
                            'offer_type'      => 'complimentary_gift',
                            'applied_label'   => $promoRow['title'],
                            'discount_amount' => 0.0,
                            'gift_name'       => $giftName,
                            'message'         => 'Complimentary Gift unlocked: ' . ($giftName !== '' ? $giftName : $promoRow['title'])
                        ];
                    }

                    $discountAmt = 0.0;
                    if ($discType === 'flat') {
                        $discountAmt = min($subtotal, $discVal);
                    } else {
                        $rawDisc = ($subtotal * $discVal) / 100.0;
                        if ($discCap > 0 && $rawDisc > $discCap) {
                            $rawDisc = $discCap;
                        }
                        $discountAmt = min($subtotal, round($rawDisc, 2));
                    }

                    return [
                        'ok'              => true,
                        'promo_id'        => (int)$promoRow['id'],
                        'offer_type'      => $offerType,
                        'applied_label'   => $promoRow['title'],
                        'discount_amount' => $discountAmt,
                        'gift_name'       => '',
                        'message'         => 'Offer applied! You saved ₹' . number_format($discountAmt, 0)
                    ];
                }
            }
        } catch (Throwable $e) {
        }
    }

    // 2. Check standalone `coupons` / `promo_codes` table if present
    if ($couponCode !== '') {
        foreach (['coupons', 'promo_codes', 'discount_codes'] as $cTable) {
            try {
                if ($pdo->query("SHOW TABLES LIKE '$cTable'")->fetchColumn()) {
                    $cCols   = $pdo->query("SHOW COLUMNS FROM `$cTable`")->fetchAll(PDO::FETCH_COLUMN);
                    $codeCol = in_array('code', $cCols, true) ? 'code' : (in_array('coupon_code', $cCols, true) ? 'coupon_code' : null);
                    if (!$codeCol) continue;

                    $cStmt = $pdo->prepare("SELECT * FROM `$cTable` WHERE UPPER(TRIM(`$codeCol`)) = ? LIMIT 1");
                    $cStmt->execute([$couponCode]);
                    $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);
                    if ($cRow) {
                        if (isset($cRow['is_active']) && (int)$cRow['is_active'] !== 1) {
                            return ['ok' => false, 'message' => 'This coupon code is inactive.'];
                        }
                        $minOrder = (float)($cRow['min_order_amount'] ?? $cRow['min_amount'] ?? 0);
                        if ($subtotal < $minOrder) {
                            return ['ok' => false, 'message' => 'Minimum order ₹' . number_format($minOrder) . ' required for this coupon.'];
                        }
                        $cType = strtolower((string)($cRow['discount_type'] ?? $cRow['type'] ?? 'percentage'));
                        $cVal  = (float)($cRow['discount_value'] ?? $cRow['value'] ?? $cRow['amount'] ?? 0);
                        $cCap  = (float)($cRow['max_discount'] ?? $cRow['max_discount_cap'] ?? 0);

                        if (str_contains($cType, 'flat') || str_contains($cType, 'fixed')) {
                            $discAmt = min($subtotal, $cVal);
                        } else {
                            $raw = ($subtotal * $cVal) / 100.0;
                            if ($cCap > 0 && $raw > $cCap) $raw = $cCap;
                            $discAmt = min($subtotal, round($raw, 2));
                        }

                        return [
                            'ok'              => true,
                            'promo_id'        => 0,
                            'offer_type'      => 'coupon',
                            'applied_label'   => "Coupon: $couponCode",
                            'discount_amount' => $discAmt,
                            'gift_name'       => '',
                            'message'         => "Coupon $couponCode applied! Saved ₹" . number_format($discAmt, 0)
                        ];
                    }
                }
            } catch (Throwable $e) {
            }
        }
    }

    return ['ok' => false, 'message' => 'Invalid or ineligible offer / coupon code.'];
}

if (isset($_GET['ajax_apply_offer'])) {
    header('Content-Type: application/json');
    $productId  = (int)($_POST['product_id'] ?? 0);
    $mode       = trim((string)($_POST['mode'] ?? 'rental'));
    $subtotal   = max(0.0, (float)($_POST['subtotal'] ?? 0));
    $qty        = max(1, (int)($_POST['qty'] ?? 1));
    $promoId    = (int)($_POST['promo_id'] ?? 0);
    $couponCode = trim((string)($_POST['coupon_code'] ?? ''));

    echo json_encode(evaluatePromoOrCoupon($pdo, $productId, $mode, $subtotal, $qty, $promoId, $couponCode));
    exit;
}

// =========================================================================
// 2B. AJAX PINCODE & SHIPPING VALIDATION (RENTAL = ADMIN PINCODES ONLY, SALE = ALL INDIA)
// =========================================================================
function calculateShippingByPincode(PDO $pdo, string $pincode, string $mode = 'rental'): array
{
    $pin = preg_replace('/\D/', '', $pincode);
    if (!preg_match('/^[1-9][0-9]{5}$/', $pin)) {
        return ['ok' => false, 'message' => 'Enter a valid 6-digit pincode.'];
    }

    $mode = ($mode === 'sale') ? 'sale' : 'rental';

    $defaultFee = 150.00;
    try {
        if ($pdo->query("SHOW TABLES LIKE 'site_settings'")->fetchColumn()) {
            $kv = $pdo->query("SELECT `setting_key`, `setting_value` FROM `site_settings` WHERE `setting_key` IN ('delivery_fee')")->fetchAll(PDO::FETCH_KEY_PAIR);
            if (isset($kv['delivery_fee']) && is_numeric($kv['delivery_fee'])) {
                $defaultFee = (float)$kv['delivery_fee'];
            }
        }
    } catch (Throwable $e) {
    }

    $savedRow = null;
    try {
        if ($pdo->query("SHOW TABLES LIKE 'delivery_pincodes'")->fetchColumn()) {
            $st = $pdo->prepare("SELECT * FROM `delivery_pincodes` WHERE `pincode` = ? LIMIT 1");
            $st->execute([$pin]);
            $savedRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    } catch (Throwable $e) {
    }

    if ($mode === 'rental') {
        if (!$savedRow || (int)($savedRow['is_active'] ?? 0) !== 1) {
            return [
                'ok'      => false,
                'message' => 'Not deliverable to this pincode'
            ];
        }
        $charge = (float)$savedRow['shipping_charge'];
        $state  = trim((string)$savedRow['state_name']);
        $area   = trim((string)($savedRow['description'] ?? ''));
        $loc    = $area !== '' ? "{$area}, {$state}" : $state;

        return [
            'ok'              => true,
            'pincode'         => $pin,
            'state'           => $loc,
            'shipping_charge' => $charge,
            'message'         => 'Available'
        ];
    }

    if ($savedRow && (int)($savedRow['is_active'] ?? 0) === 1) {
        $charge = (float)$savedRow['shipping_charge'];
        $state  = trim((string)$savedRow['state_name']);
        $area   = trim((string)($savedRow['description'] ?? ''));
        $loc    = $area !== '' ? "{$area}, {$state}" : $state;
    } else {
        $charge = $defaultFee;
        $loc    = 'All-India';
    }

    return [
        'ok'              => true,
        'pincode'         => $pin,
        'state'           => $loc,
        'shipping_charge' => $charge,
        'message'         => 'Available'
    ];
}

if (isset($_GET['ajax_shipping'])) {
    header('Content-Type: application/json');
    $pin  = trim((string)($_POST['pincode'] ?? $_GET['pincode'] ?? ''));
    $mode = trim((string)($_POST['mode'] ?? $_GET['mode'] ?? 'rental'));
    echo json_encode(calculateShippingByPincode($pdo, $pin, $mode));
    exit;
}

// =========================================================================
// 2C. AJAX ADD TO CART
// =========================================================================
if (isset($_GET['ajax_add_cart'])) {
    header('Content-Type: application/json');
    $productId = (int)($_POST['product_id'] ?? 0);
    $mode      = ($_POST['mode'] ?? 'rental') === 'sale' ? 'sale' : 'rental';
    $unitId    = (int)($_POST['unit_id'] ?? 0);
    $unitLabel = trim((string)($_POST['unit_label'] ?? 'Standard Jewellery Set'));
    $startDate = trim((string)($_POST['start_date'] ?? ''));
    $endDate   = trim((string)($_POST['end_date'] ?? ''));
    $qty       = max(1, (int)($_POST['quantity'] ?? 1));

if ($productId <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid jewellery item.']);
        exit;
    }

    if ($unitId > 0 && $pdo->query("SHOW TABLES LIKE 'physical_units'")->fetchColumn()) {
        $uChk = $pdo->prepare("SELECT * FROM physical_units WHERE id = ? LIMIT 1");
        $uChk->execute([$unitId]);
        $uRow = $uChk->fetch(PDO::FETCH_ASSOC);
        if ($uRow) {
            $uStat = strtolower(trim((string)($uRow['condition_status'] ?? $uRow['status'] ?? '')));
            if (in_array($uStat, ['damaged', 'retired', 'lost', 'maintenance', 'inactive'], true)) {
                echo json_encode([
                    'ok'      => false,
                    'message' => 'Note: This physical set is damaged and cannot be rented or purchased.'
                ]);
                exit;
            }
        }
    }

    $pInfoStmt = $pdo->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
    $pInfoStmt->execute([$productId]);
    $pInfoRow     = $pInfoStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $prodTitle    = trim((string)($pInfoRow['title'] ?? $pInfoRow['name'] ?? 'Jewellery Item'));
    $pkgDays      = max(1, (int)($pInfoRow['rental_duration_days'] ?? 3));
    $unitRent     = (float)($pInfoRow['rental_rate_per_day'] ?? $pInfoRow['rental_price'] ?? $pInfoRow['rent_price'] ?? 0);
    $unitDeposit  = (float)($pInfoRow['security_deposit'] ?? $pInfoRow['deposit'] ?? 0);
    $unitSale     = (float)($pInfoRow['sale_price'] ?? $pInfoRow['selling_price'] ?? $pInfoRow['price'] ?? 0);

    if ($mode === 'rental') {
        if ($startDate === '') $startDate = date('Y-m-d', strtotime('+1 day'));
        if ($endDate === '' || $endDate < $startDate) {
            $endDate = date('Y-m-d', strtotime($startDate . ' +' . ($pkgDays - 1) . ' days'));
        }
        $days      = max(1, (int)round((strtotime($endDate) - strtotime($startDate)) / 86400) + 1);
        $pkgs      = max(1, (int)ceil($days / $pkgDays));
        $lineTotal = (($unitRent * $pkgs) + $unitDeposit) * $qty;
    } else {
        $startDate = null;
        $endDate   = null;
        $lineTotal = $unitSale * $qty;
    }

    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    $cartKey = $productId . '_' . $mode . '_' . $unitId . '_' . ($startDate ?? '') . '_' . ($endDate ?? '');
    if (isset($_SESSION['cart'][$cartKey])) {
        $_SESSION['cart'][$cartKey]['quantity'] += $qty;
    } else {
        $_SESSION['cart'][$cartKey] = [
            'product_id' => $productId,
            'mode'       => $mode,
            'unit_id'    => $unitId,
            'unit_label' => $unitLabel,
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'quantity'   => $qty,
        ];
    }

    $totalCartCount = 0;
    if ($isCustomerLoggedIn) {
        try {
            $chk = $pdo->prepare("
                SELECT id, quantity FROM cart_items
                WHERE customer_id = ? AND product_id = ? AND mode = ? AND unit_id = ?
                  AND COALESCE(start_date,'') = COALESCE(?,'') AND COALESCE(end_date,'') = COALESCE(?,'')
                LIMIT 1
            ");
            $chk->execute([$loggedInCustomerId, $productId, $mode, $unitId, $startDate, $endDate]);
            $existing = $chk->fetch();
            if ($existing) {
                $pdo->prepare("UPDATE cart_items SET quantity = quantity + ? WHERE id = ?")
                    ->execute([$qty, $existing['id']]);
            } else {
                $pdo->prepare("
                    INSERT INTO cart_items (customer_id, product_id, mode, unit_id, unit_label, start_date, end_date, quantity)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([$loggedInCustomerId, $productId, $mode, $unitId, $unitLabel, $startDate, $endDate, $qty]);
            }
            $cStmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE customer_id = ?");
            $cStmt->execute([$loggedInCustomerId]);
            $totalCartCount = (int)$cStmt->fetchColumn();
        } catch (Throwable $e) {
        }
    }

    if ($totalCartCount <= 0) {
        foreach ($_SESSION['cart'] as $cItem) {
            $totalCartCount += (int)($cItem['quantity'] ?? 1);
        }
    }

    $modeText = ($mode === 'rental') ? 'Rental' : 'Selling';
    $detParts = ["Type: $modeText", "Qty: $qty"];
    if ($mode === 'rental' && $unitLabel !== '') $detParts[] = "Set: $unitLabel";
    if ($mode === 'rental' && $startDate)         $detParts[] = "Dates: $startDate to $endDate";

    logCustomerActivity($pdo, [
        'action_type'   => 'add_to_cart',
        'product_id'    => $productId,
        'product_title' => $prodTitle,
        'mode'          => $mode,
        'quantity'      => $qty,
        'amount'        => $lineTotal,
        'details'       => implode(' | ', $detParts),
    ]);

    echo json_encode([
        'ok'         => true,
        'cart_count' => $totalCartCount,
        'message'    => 'Added to your bag!'
    ]);
    exit;
}

// =========================================================================
// 3. AJAX REAL-TIME AVAILABILITY CHECK
// =========================================================================
if (isset($_GET['ajax_check'])) {
    header('Content-Type: application/json');
    $productId = (int)($_POST['product_id'] ?? 0);
    $startDate = $_POST['start_date'] ?? '';
    $endDate   = $_POST['end_date'] ?? '';

    if ($productId <= 0 || $startDate === '' || $endDate === '' || $endDate < $startDate) {
        echo json_encode(['available' => false, 'message' => 'Please select valid start and end dates.']);
        exit;
    }

    $pStmt = $pdo->prepare("SELECT title, name, stock_qty, buffer_days FROM products WHERE id = ?");
    $pStmt->execute([$productId]);
    $pMeta       = $pStmt->fetch();
    $pTitle      = trim((string)($pMeta['title'] ?? $pMeta['name'] ?? ''));
    $bufferDays  = max(0, (int)($pMeta['buffer_days'] ?? 2));
    $fallbackQty = max(0, (int)($pMeta['stock_qty'] ?? 0));

    $calData     = getProductBookedCalendarData($pdo, $productId, $fallbackQty, $bufferDays);
    $totalUnits  = $calData['total_units'];
    $bookedSet   = array_flip($calData['booked_dates']);

    $conflictFound = false;
    $maxOverlap    = 0;
    for ($ts = strtotime($startDate); $ts <= strtotime($endDate); $ts += 86400) {
        $d = date('Y-m-d', $ts);
        $cnt = $calData['day_counts'][$d] ?? 0;
        if ($cnt > $maxOverlap) $maxOverlap = $cnt;
        if (isset($bookedSet[$d])) {
            $conflictFound = true;
        }
    }

    $freeUnits = max(0, $totalUnits - $maxOverlap);
    $availText = (!$conflictFound && $freeUnits > 0) ? "Available ($freeUnits sets free)" : "Already Booked (Unavailable on selected dates)";

    logCustomerActivity($pdo, [
        'action_type'   => 'check_availability',
        'product_id'    => $productId,
        'product_title' => $pTitle,
        'mode'          => 'rental',
        'details'       => "Checked dates $startDate to $endDate -> $availText",
    ]);

    if (!$conflictFound && $freeUnits > 0) {
        $label = $freeUnits === 1 ? '1 physical set ready' : "$freeUnits physical sets ready";
        echo json_encode([
            'available'    => true,
            'booked_dates' => $calData['booked_dates'],
            'message'      => "Available for your dates ($label). Click Book Now to reserve."
        ]);
    } else {
        echo json_encode([
            'available'    => false,
            'booked_dates' => $calData['booked_dates'],
            'toast'        => 'Already booked! The chosen dates are unavailable. Please select other dates.',
            'message'      => 'Already booked on the selected dates (or under sanitization buffer). Pick green available dates on the calendar.'
        ]);
    }
    exit;
}

// =========================================================================
// 4. AJAX CREATE RAZORPAY ORDER
// =========================================================================
if (isset($_GET['ajax_razorpay_order'])) {
    header('Content-Type: application/json');

    if (!$isCustomerLoggedIn) {
        echo json_encode(['ok' => false, 'message' => 'Please login first.']);
        exit;
    }

    $amountInr = (float)($_POST['total_amount'] ?? 0);
    if ($amountInr <= 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid payable amount.']);
        exit;
    }

    if ($paymentConfig['razorpay_key_id'] === '') {
        echo json_encode(['ok' => false, 'message' => 'Razorpay Key ID is missing in Admin Panel payment settings.']);
        exit;
    }

    $amountPaise = (int)round($amountInr * 100);
    $orderId     = '';

    if ($paymentConfig['razorpay_key_secret'] !== '' && function_exists('curl_init')) {
        try {
            $ch = curl_init('https://api.razorpay.com/v1/orders');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_USERPWD        => $paymentConfig['razorpay_key_id'] . ':' . $paymentConfig['razorpay_key_secret'],
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_POSTFIELDS     => json_encode([
                    'amount'          => $amountPaise,
                    'currency'        => 'INR',
                    'receipt'         => 'rcpt_' . time() . '_' . $loggedInCustomerId,
                    'payment_capture' => 1
                ]),
                CURLOPT_TIMEOUT        => 15
            ]);
            $resp = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code >= 200 && $code < 300 && $resp) {
                $decoded = json_decode($resp, true);
                if (!empty($decoded['id'])) {
                    $orderId = $decoded['id'];
                }
            }
        } catch (Throwable $e) {
        }
    }

    echo json_encode([
        'ok'           => true,
        'key_id'       => $paymentConfig['razorpay_key_id'],
        'amount_paise' => $amountPaise,
        'order_id'     => $orderId
    ]);
    exit;
}

// =========================================================================
// 5. AJAX DIRECT BOOKING / ORDER SUBMISSION (WITH OFFER / COUPON TRACKING)
// =========================================================================
if (isset($_GET['ajax_book'])) {
    header('Content-Type: application/json');

    if (!$isCustomerLoggedIn) {
        echo json_encode([
            'ok'            => false,
            'require_login' => true,
            'message'       => 'Please login to complete your booking.'
        ]);
        exit;
    }

    $productId        = (int)($_POST['product_id'] ?? 0);
    $bookingMode      = ($_POST['booking_mode'] ?? 'rental') === 'sale' ? 'sale' : 'rental';
    $unitId           = (int)($_POST['unit_id'] ?? 0);
    $unitLabel        = trim((string)($_POST['unit_label'] ?? ''));
    $customerName     = trim((string)($_POST['customer_name'] ?? $customerProfile['name']));
    $customerPhone    = trim((string)($_POST['customer_phone'] ?? $customerProfile['phone']));
    $customerEmail    = trim((string)($_POST['customer_email'] ?? $customerProfile['email']));
    $deliveryAddr     = trim((string)($_POST['delivery_address'] ?? $customerProfile['address']));
    $deliveryPincode  = preg_replace('/\D/', '', (string)($_POST['delivery_pincode'] ?? ''));
    $appliedPromoId   = (int)($_POST['applied_promo_id'] ?? 0);
    $appliedCode      = trim((string)($_POST['applied_coupon_code'] ?? ''));

    $shipCheck = calculateShippingByPincode($pdo, $deliveryPincode, $bookingMode);
    if (!$shipCheck['ok']) {
        echo json_encode(['ok' => false, 'message' => $shipCheck['message']]);
        exit;
    }
    $shippingCharge     = (float)$shipCheck['shipping_charge'];
    $deliveryState      = $shipCheck['state'];
    $fullAddressWithPin = trim($deliveryAddr . " - " . $deliveryPincode . " (" . $deliveryState . ")");
    $startDate          = trim((string)($_POST['start_date'] ?? ''));
    $endDate            = trim((string)($_POST['end_date'] ?? ''));
    $paymentMethod      = strtoupper(trim((string)($_POST['payment_method'] ?? '')));
    $txnRef             = trim((string)($_POST['payment_txn_ref'] ?? ''));

    $prodTitleForLog = '';
    $prodBufferDays  = 2;
    $prodStockQty    = 1;
    $rentAmount      = 0.0;
    $depositAmount   = 0.0;
    $subtotalAmount  = 0.0;

    if ($productId > 0) {
        $pPriceStmt = $pdo->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
        $pPriceStmt->execute([$productId]);
        $pPriceRow = $pPriceStmt->fetch();
        if ($pPriceRow) {
            $prodTitleForLog = trim((string)($pPriceRow['title'] ?? $pPriceRow['name'] ?? ''));
            $prodBufferDays  = max(0, (int)($pPriceRow['buffer_days'] ?? 2));
            $prodStockQty    = max(1, (int)($pPriceRow['stock_qty'] ?? 1));

            if ($bookingMode === 'rental') {
                $baseRent = (float)($pPriceRow['rental_rate_per_day'] ?? $pPriceRow['rental_price'] ?? $pPriceRow['rent_price'] ?? 0);
                $pkgDays  = max(1, (int)($pPriceRow['rental_duration_days'] ?? 1));
                $depAmt   = (float)($pPriceRow['security_deposit'] ?? $pPriceRow['deposit'] ?? 0);
                $days     = $pkgDays;
                if ($startDate !== '' && $endDate !== '' && $endDate >= $startDate) {
                    $days = max(1, (int)round((strtotime($endDate) - strtotime($startDate)) / 86400) + 1);
                }
                $pkgs           = max(1, (int)ceil($days / $pkgDays));
                $rentAmount     = $baseRent * $pkgs;
                $depositAmount  = $depAmt;
                $subtotalAmount = $rentAmount;
            } else {
                $subtotalAmount = (float)($pPriceRow['sale_price'] ?? $pPriceRow['selling_price'] ?? $pPriceRow['price'] ?? 0);
            }
        }
    }

    // Server-side authoritative evaluation of applied offer / coupon
    $discountAmount   = 0.0;
    $appliedOfferText = '';
    if ($appliedPromoId > 0 || $appliedCode !== '') {
        $offerEval = evaluatePromoOrCoupon($pdo, $productId, $bookingMode, $subtotalAmount, 1, $appliedPromoId, $appliedCode);
        if ($offerEval['ok']) {
            $discountAmount   = (float)$offerEval['discount_amount'];
            $appliedOfferText = (string)$offerEval['applied_label'];
        }
    }

    // Load dynamic GST % from product or site settings
    $gstPercent = 0.0;
    if (isset($pPriceRow['gst_percentage']) && is_numeric($pPriceRow['gst_percentage'])) {
        $gstPercent = (float)$pPriceRow['gst_percentage'];
    } elseif (isset($pPriceRow['gst_rate']) && is_numeric($pPriceRow['gst_rate'])) {
        $gstPercent = (float)$pPriceRow['gst_rate'];
    } else {
        foreach (['site_settings', 'settings', 'admin_settings'] as $sTbl) {
            try {
                if ($pdo->query("SHOW TABLES LIKE '$sTbl'")->fetchColumn()) {
                    $sCols = $pdo->query("SHOW COLUMNS FROM `$sTbl`")->fetchAll(PDO::FETCH_COLUMN);
                    $kCol  = in_array('setting_key', $sCols, true) ? 'setting_key' : (in_array('key_name', $sCols, true) ? 'key_name' : null);
                    $vCol  = in_array('setting_value', $sCols, true) ? 'setting_value' : (in_array('value', $sCols, true) ? 'value' : null);
                    if ($kCol && $vCol) {
                        $kv = $pdo->query("SELECT `$kCol`, `$vCol` FROM `$sTbl`")->fetchAll(PDO::FETCH_KEY_PAIR);
                        $gstKey = $bookingMode === 'rental' ? 'rental_gst_percentage' : 'sale_gst_percentage';
                        if (isset($kv[$gstKey]) && is_numeric($kv[$gstKey])) {
                            $gstPercent = (float)$kv[$gstKey];
                        } elseif (isset($kv['gst_percentage']) && is_numeric($kv['gst_percentage'])) {
                            $gstPercent = (float)$kv['gst_percentage'];
                        } elseif (isset($kv['gst_rate']) && is_numeric($kv['gst_rate'])) {
                            $gstPercent = (float)$kv['gst_rate'];
                        }
                        break;
                    }
                }
            } catch (Throwable $e) {
            }
        }
    }

    $taxableAmount = max(0.0, $subtotalAmount - $discountAmount);
    $gstAmount     = round(($taxableAmount * $gstPercent) / 100, 2);
    $totalAmount   = max(0.0, $taxableAmount + $gstAmount + $depositAmount + $shippingCharge);
    $allowedCodes = array_column($enabledPaymentMethods, 'code');
    if (empty($allowedCodes) || !in_array($paymentMethod, $allowedCodes, true)) {
        echo json_encode(['ok' => false, 'message' => 'Please select a valid enabled payment option.']);
        exit;
    }

    if ($paymentMethod === 'RAZORPAY' && $txnRef === '') {
        echo json_encode(['ok' => false, 'message' => 'Razorpay payment was not completed. Please complete payment to confirm booking.']);
        exit;
    }

if ($productId <= 0 || $customerName === '' || $customerPhone === '') {
        echo json_encode(['ok' => false, 'message' => 'Please verify your name and mobile number.']);
        exit;
    }

    if ($unitId > 0 && $pdo->query("SHOW TABLES LIKE 'physical_units'")->fetchColumn()) {
        $uChk = $pdo->prepare("SELECT * FROM physical_units WHERE id = ? LIMIT 1");
        $uChk->execute([$unitId]);
        $uRow = $uChk->fetch(PDO::FETCH_ASSOC);
        if ($uRow) {
            $uStat = strtolower(trim((string)($uRow['condition_status'] ?? $uRow['status'] ?? '')));
            if (in_array($uStat, ['damaged', 'retired', 'lost', 'maintenance', 'inactive'], true)) {
                echo json_encode([
                    'ok'      => false,
                    'message' => 'Note: This rental set is damaged and unavailable for booking. Please select a Clean & Ready set.'
                ]);
                exit;
            }
        }
    }

    if ($bookingMode === 'rental' && ($startDate === '' || $endDate === '' || $endDate < $startDate)) {
        echo json_encode(['ok' => false, 'message' => 'Please select valid rental start and end dates.']);
        exit;
    }

    if ($bookingMode === 'rental') {
        $calCheck  = getProductBookedCalendarData($pdo, $productId, $prodStockQty, $prodBufferDays);
        $bookedMap = array_flip($calCheck['booked_dates']);
        for ($ts = strtotime($startDate); $ts <= strtotime($endDate); $ts += 86400) {
            $dCheck = date('Y-m-d', $ts);
            if (isset($bookedMap[$dCheck])) {
                echo json_encode([
                    'ok'      => false,
                    'message' => "Already booked! Date $dCheck is unavailable. Please choose green available dates."
                ]);
                exit;
            }
        }
    }

    $bookingRef = ($bookingMode === 'rental' ? 'SHR-' : 'SHS-') . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

    $payStatus = 'Pending';
    if ($paymentMethod === 'RAZORPAY' && $txnRef !== '') {
        $payStatus = 'Paid';
    } elseif ($paymentMethod === 'UPI') {
        $payStatus = ($txnRef !== '') ? 'Verification Pending' : 'Awaiting Payment';
    }

    try {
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
                $cData = [
                    'full_name' => $customerName,
                    'name'      => $customerName,
                    'phone'     => $customerPhone,
                    'email'     => $customerEmail,
                    'address'   => $deliveryAddr,
                ];
                $cInsCols = [];
                $cInsVals = [];
                foreach ($cData as $col => $val) {
                    if (in_array($col, $custCols, true)) {
                        $cInsCols[] = "`$col`";
                        $cInsVals[] = $val;
                    }
                }
                $pdo->prepare("INSERT INTO customers (" . implode(', ', $cInsCols) . ") VALUES (" . implode(', ', array_fill(0, count($cInsCols), '?')) . ")")
                    ->execute($cInsVals);
                $validCustomerId = (int)$pdo->lastInsertId();
            }
        }

        if ($bookingMode === 'rental') {
            $rentalTable  = detectRentalsTable($pdo) ?? 'rental_bookings';
            $rentalMeta   = $pdo->query("SHOW COLUMNS FROM `$rentalTable`")->fetchAll(PDO::FETCH_ASSOC);
            $rentalCols   = array_column($rentalMeta, 'Field');
            $blockedUntil = date('Y-m-d', strtotime($endDate . ' +' . $prodBufferDays . ' days'));

            $resolvedPhysicalUnitId = null;
            if ($pdo->query("SHOW TABLES LIKE 'physical_units'")->fetchColumn()) {
                if ($unitId > 0) {
                    $uChk = $pdo->prepare("SELECT id FROM physical_units WHERE id = ? LIMIT 1");
                    $uChk->execute([$unitId]);
                    if ($uChk->fetchColumn()) {
                        $resolvedPhysicalUnitId = $unitId;
                    }
                }

                if ($resolvedPhysicalUnitId === null) {
                    $puCols   = $pdo->query("SHOW COLUMNS FROM `physical_units`")->fetchAll(PDO::FETCH_COLUMN);
                    $statCol  = in_array('status', $puCols, true) ? 'status' : (in_array('condition_status', $puCols, true) ? 'condition_status' : null);
                    $orderSql = $statCol ? "ORDER BY (LOWER(`$statCol`) IN ('available','ready','good')) DESC, id ASC" : "ORDER BY id ASC";
                    $uStmtAll = $pdo->prepare("SELECT id FROM physical_units WHERE product_id = ? $orderSql");
                    $uStmtAll->execute([$productId]);
                    $candidateUnitIds = $uStmtAll->fetchAll(PDO::FETCH_COLUMN);

                    if (!empty($candidateUnitIds) && in_array('physical_unit_id', $rentalCols, true)) {
                        $rStatCol = in_array('booking_status', $rentalCols, true) ? 'booking_status' : (in_array('status', $rentalCols, true) ? 'status' : null);
                        $rStatSql = $rStatCol ? "AND LOWER(COALESCE(`$rStatCol`,'')) NOT IN ('cancelled','canceled','rejected','completed','returned')" : "";
                        $conflictChk = $pdo->prepare("
                            SELECT COUNT(*) FROM `$rentalTable`
                            WHERE physical_unit_id = ?
                              $rStatSql
                              AND start_date <= ?
                              AND COALESCE(blocked_until, end_date) >= ?
                        ");
                        foreach ($candidateUnitIds as $candId) {
                            $conflictChk->execute([(int)$candId, $blockedUntil, $startDate]);
                            if ((int)$conflictChk->fetchColumn() === 0) {
                                $resolvedPhysicalUnitId = (int)$candId;
                                break;
                            }
                        }
                    }

                    if ($resolvedPhysicalUnitId === null && !empty($candidateUnitIds)) {
                        $resolvedPhysicalUnitId = (int)$candidateUnitIds[0];
                    }
                }

                if ($resolvedPhysicalUnitId === null) {
                    $puMeta     = $pdo->query("SHOW COLUMNS FROM `physical_units`")->fetchAll(PDO::FETCH_ASSOC);
                    $uniqueCode = 'UNIT-' . $productId . '-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $puInsCols  = [];
                    $puInsVals  = [];

                    foreach ($puMeta as $pColInfo) {
                        $cName  = $pColInfo['Field'];
                        $cLower = strtolower($cName);
                        $cType  = strtolower($pColInfo['Type']);

                        if ($cName === 'id' || strpos(strtolower($pColInfo['Extra'] ?? ''), 'auto_increment') !== false) {
                            continue;
                        }

                        if ($cLower === 'product_id') {
                            $puInsCols[] = "`$cName`";
                            $puInsVals[] = $productId;
                        } elseif (strpos($cType, 'enum(') === 0) {
                            preg_match_all("/'([^']+)'/", $pColInfo['Type'], $em);
                            $allowedEnums = $em[1] ?? [];
                            if (!empty($allowedEnums)) {
                                $preferred = in_array('available', $allowedEnums, true) ? 'available'
                                    : (in_array('Good', $allowedEnums, true) ? 'Good' : $allowedEnums[0]);
                                $puInsCols[] = "`$cName`";
                                $puInsVals[] = $preferred;
                            }
                        } elseif (preg_match('/(char|text)/', $cType)) {
                            if (preg_match('/(image|img|photo|note|remark|desc)/', $cLower)) {
                                if (strtoupper($pColInfo['Null']) === 'NO' && $pColInfo['Default'] === null) {
                                    $puInsCols[] = "`$cName`";
                                    $puInsVals[] = 'N/A';
                                }
                            } elseif (preg_match('/(name|label|title)/', $cLower) && strpos($cLower, 'code') === false) {
                                $puInsCols[] = "`$cName`";
                                $puInsVals[] = 'Set 1 (' . $uniqueCode . ')';
                            } else {
                                $puInsCols[] = "`$cName`";
                                $puInsVals[] = $uniqueCode;
                            }
                        }
                    }

                    if (!empty($puInsCols)) {
                        $pdo->prepare("INSERT INTO `physical_units` (" . implode(', ', $puInsCols) . ") VALUES (" . implode(', ', array_fill(0, count($puInsCols), '?')) . ")")
                            ->execute($puInsVals);
                        $resolvedPhysicalUnitId = (int)$pdo->lastInsertId();
                    }
                }
            }

            $rPayStatus = ($payStatus === 'Paid') ? 'paid' : 'pending';
            $rOrderStat = ($rPayStatus === 'paid') ? 'confirmed' : 'pending_payment';

            $rentalNoteParts = [];
            if ($unitLabel !== '')          $rentalNoteParts[] = "Set: $unitLabel";
            $rentalNoteParts[] = "Payment: $paymentMethod";
            if ($txnRef !== '')             $rentalNoteParts[] = "Txn Ref: $txnRef";
            if ($appliedOfferText !== '')   $rentalNoteParts[] = "Offer: $appliedOfferText (-₹" . number_format($discountAmount, 2) . ")";
            if ($fullAddressWithPin !== '') $rentalNoteParts[] = "Address: $fullAddressWithPin | Shipping: ₹" . number_format($shippingCharge, 2);
            $rentalNotesStr = implode(' | ', $rentalNoteParts);

            $netRentCharge = max(0.0, $rentAmount - $discountAmount);
            if ($gstPercent > 0) {
                $rentalNoteParts[] = "GST ({$gstPercent}%): ₹" . number_format($gstAmount, 2);
                $rentalNotesStr = implode(' | ', $rentalNoteParts);
            }
            $data = [
                'booking_number'   => $bookingRef,
                'customer_id'      => $validCustomerId,
                'product_id'       => $productId,
                'physical_unit_id' => $resolvedPhysicalUnitId,
                'booking_source'   => 'website',
                'start_date'       => $startDate,
                'end_date'         => $endDate,
                'blocked_until'    => $blockedUntil,
                'rental_charge'    => number_format((float)$netRentCharge, 2, '.', ''),
                'discount_amount'  => number_format((float)$discountAmount, 2, '.', ''),
                'gst_percentage'   => number_format((float)$gstPercent, 2, '.', ''),
                'gst_amount'       => number_format((float)$gstAmount, 2, '.', ''),
                'promo_id'         => $appliedPromoId > 0 ? $appliedPromoId : null,
                'coupon_code'      => $appliedOfferText !== '' ? $appliedOfferText : null,
                'security_deposit' => number_format((float)$depositAmount, 2, '.', ''),
                'late_fee_charged' => '0.00',
                'damage_deduction' => '0.00',
                'deposit_refunded' => '0.00',
                'booking_status'   => $rOrderStat,
                'payment_status'   => $rPayStatus,
                'inspection_notes' => $rentalNotesStr,
            ];

            $insertCols = [];
            $insertVals = [];
            foreach ($data as $col => $val) {
                if (in_array($col, $rentalCols, true)) {
                    $insertCols[] = "`$col`";
                    $insertVals[] = $val;
                }
            }

            if (!empty($insertCols)) {
                $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
                $pdo->prepare("INSERT INTO `$rentalTable` (" . implode(', ', $insertCols) . ") VALUES ($placeholders)")->execute($insertVals);
            }
        } else {
            $soPayStatus   = ($paymentMethod === 'RAZORPAY' && $txnRef !== '') ? 'paid' : 'pending';
            $soOrderStatus = ($soPayStatus === 'paid') ? 'confirmed' : 'pending_payment';

            $soCols = $pdo->query("SHOW COLUMNS FROM `sales_orders`")->fetchAll(PDO::FETCH_COLUMN);
            $soData = [
                'order_number'        => $bookingRef,
                'customer_id'         => $validCustomerId,
                'booking_source'      => 'website',
                'subtotal'            => $subtotalAmount + $shippingCharge,
                'discount_amount'     => $discountAmount,
                'gst_percentage'      => $gstPercent,
                'gst_amount'          => $gstAmount,
                'tax_amount'          => $gstAmount,
                'total_amount'        => $totalAmount,
                'payment_method'      => $paymentMethod,
                'transaction_id'      => $txnRef !== '' ? $txnRef : null,
                'razorpay_payment_id' => ($paymentMethod === 'RAZORPAY' && $txnRef !== '') ? $txnRef : null,
                'order_status'        => $soOrderStatus,
                'payment_status'      => $soPayStatus,
                'shipping_address'    => $fullAddressWithPin !== '' ? $fullAddressWithPin : null,
                'delivery_address'    => $fullAddressWithPin !== '' ? $fullAddressWithPin : null,
            ];
            $soInsCols = [];
            $soInsVals = [];
            foreach ($soData as $col => $val) {
                if (in_array($col, $soCols, true)) {
                    $soInsCols[] = "`$col`";
                    $soInsVals[] = $val;
                }
            }
            $pdo->prepare("INSERT INTO sales_orders (" . implode(', ', $soInsCols) . ") VALUES (" . implode(', ', array_fill(0, count($soInsCols), '?')) . ")")
                ->execute($soInsVals);
            $newSalesOrderId = (int)$pdo->lastInsertId();

            if ($newSalesOrderId > 0 && $pdo->query("SHOW TABLES LIKE 'sales_order_items'")->fetchColumn()) {
                $itemCols = $pdo->query("SHOW COLUMNS FROM `sales_order_items`")->fetchAll(PDO::FETCH_COLUMN);
                $iData = [
                    'sales_order_id' => $newSalesOrderId,
                    'product_id'     => $productId,
                    'quantity'       => 1,
                    'unit_price'     => $subtotalAmount,
                    'price'          => $subtotalAmount,
                    'total_price'    => max(0, $subtotalAmount - $discountAmount),
                ];
                $iCols = [];
                $iVals = [];
                foreach ($iData as $col => $val) {
                    if (in_array($col, $itemCols, true)) {
                        $iCols[] = "`$col`";
                        $iVals[] = $val;
                    }
                }
                if (!empty($iCols)) {
                    $pdo->prepare("INSERT INTO `sales_order_items` (" . implode(', ', $iCols) . ") VALUES (" . implode(', ', array_fill(0, count($iCols), '?')) . ")")
                        ->execute($iVals);
                }
            }
        }

        if ($pdo->query("SHOW TABLES LIKE 'payments'")->fetchColumn()) {
            $pCols = $pdo->query("SHOW COLUMNS FROM `payments`")->fetchAll(PDO::FETCH_COLUMN);
            $pData = [
                'booking_code'        => $bookingRef,
                'order_number'        => $bookingRef,
                'customer_id'         => $validCustomerId,
                'customer_name'       => $customerName,
                'amount'              => $totalAmount,
                'payment_method'      => $paymentMethod,
                'transaction_id'      => $txnRef,
                'razorpay_payment_id' => ($paymentMethod === 'RAZORPAY') ? $txnRef : null,
                'status'              => $payStatus
            ];
            $pInsCols = [];
            $pInsVals = [];
            foreach ($pData as $col => $val) {
                if (in_array($col, $pCols, true)) {
                    $pInsCols[] = "`$col`";
                    $pInsVals[] = $val;
                }
            }
            if (!empty($pInsCols)) {
                $placeholders = implode(', ', array_fill(0, count($pInsCols), '?'));
                $pdo->prepare("INSERT INTO `payments` (" . implode(', ', $pInsCols) . ") VALUES ($placeholders)")->execute($pInsVals);
            }
        }

        $actLogId = (int)($_POST['activity_log_id'] ?? 0);
        if ($actLogId > 0) {
            $pdo->prepare("UPDATE customer_activity_logs SET checkout_status = 'completed', details = CONCAT(COALESCE(details,''), ' | Order Ref: ', ?) WHERE id = ?")
                ->execute([$bookingRef, $actLogId]);
        }
        $offerLogNote = $appliedOfferText !== '' ? " | Offer: $appliedOfferText (-₹$discountAmount)" : '';
        logCustomerActivity($pdo, [
            'action_type'     => 'order_placed',
            'product_id'      => $productId,
            'product_title'   => $prodTitleForLog,
            'mode'            => $bookingMode,
            'quantity'        => 1,
            'amount'          => $totalAmount,
            'checkout_status' => 'completed',
            'details'         => "Order $bookingRef confirmed via $paymentMethod (Status: $payStatus)$offerLogNote",
        ]);

        $updatedCal = ($bookingMode === 'rental')
            ? getProductBookedCalendarData($pdo, $productId, $prodStockQty, $prodBufferDays)
            : ['booked_dates' => []];

        echo json_encode([
            'ok'              => true,
            'booking_ref'     => $bookingRef,
            'total_amount'    => $totalAmount,
            'discount_amount' => $discountAmount,
            'applied_offer'   => $appliedOfferText,
            'pay_status'      => $payStatus,
            'booked_dates'    => $updatedCal['booked_dates'],
            'message'         => 'Your order has been confirmed!'
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'ok'      => false,
            'message' => 'Order Save Error: ' . $e->getMessage()
        ]);
    }
    exit;
}

// =========================================================================
// 6. FETCH PRODUCT, PHYSICAL UNITS, OFFERS & BOOKED CALENDAR DATES
// =========================================================================
$productId = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT p.*,
           c.name    AS category_name,
           c.section AS category_section,
           o.name    AS occasion_name
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN categories o ON p.occasion_id = o.id
    WHERE p.id = ? AND $activeCond
");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    header('Location: rent.php');
    exit;
}

if (!isset($_SESSION['viewed_products'])) {
    $_SESSION['viewed_products'] = [];
}
if (!in_array($productId, $_SESSION['viewed_products'], true)) {
    try {
        $pdo->prepare("UPDATE products SET views = views + 1 WHERE id = ?")->execute([$productId]);
        $_SESSION['viewed_products'][] = $productId;
    } catch (Throwable $e) {
    }
}

$physicalUnits = [];
$unitsTableName = detectUnitsTable($pdo);
if ($unitsTableName !== null) {
    try {
        $uStmt = $pdo->prepare("SELECT * FROM `$unitsTableName` WHERE product_id = ? ORDER BY id ASC");
        $uStmt->execute([$productId]);
        $physicalUnits = $uStmt->fetchAll();
    } catch (Throwable $e) {
    }
}

$gallery = [];
$primary = resolveValidProductImg($product['image_url'] ?? $product['primary_image'] ?? $product['image'] ?? '');
if ($primary !== null) {
    $gallery[] = $primary;
}

foreach ($physicalUnits as $u) {
    $uResolved = resolveValidProductImg($u['unit_image'] ?? $u['image_url'] ?? $u['image'] ?? '');
    if ($uResolved !== null && !in_array($uResolved, $gallery, true)) {
        $gallery[] = $uResolved;
    }
}

try {
    $imgStmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY id ASC");
    $imgStmt->execute([$productId]);
    foreach ($imgStmt->fetchAll(PDO::FETCH_COLUMN) as $gPath) {
        $resolved = resolveValidProductImg($gPath);
        if ($resolved !== null && !in_array($resolved, $gallery, true)) {
            $gallery[] = $resolved;
        }
    }
} catch (Throwable $e) {
}

$rent       = (float)($product['rental_rate_per_day'] ?? $product['rental_price'] ?? $product['rent_price'] ?? 0);
$durDays    = max(1, (int)($product['rental_duration_days'] ?? 3));
$durLabel   = formatDetailDurationLabel($durDays);
$deposit    = (float)($product['security_deposit'] ?? $product['deposit'] ?? 0);
$sale       = (float)($product['sale_price'] ?? $product['selling_price'] ?? $product['price'] ?? 0);
$stockQty   = (int)($product['stock_qty'] ?? $product['quantity'] ?? 0);
$bufferDays = (int)($product['buffer_days'] ?? 2);
$pMode      = strtolower((string)($product['listing_type'] ?? $product['product_type'] ?? ''));
$catSec     = strtolower((string)($product['category_section'] ?? ''));

$forRent    = ($pMode === 'rental' || $catSec === 'rental' || $rent > 0);
$forSale    = ($pMode === 'sale' || $catSec === 'sale' || $sale > 0);
$title      = $product['title'] ?? ($product['name'] ?? 'Jewellery Piece');
$sku        = $product['sku'] ?? $product['sku_code'] ?? ('SH-' . $product['id']);
$totalSets  = max(count($physicalUnits), $stockQty);

// 1. Dynamic GST Percentage (Product-level override -> Global Site Settings)
$productGstPercent = 0.0;
if (isset($product['gst_percentage']) && is_numeric($product['gst_percentage'])) {
    $productGstPercent = (float)$product['gst_percentage'];
} elseif (isset($product['gst_rate']) && is_numeric($product['gst_rate'])) {
    $productGstPercent = (float)$product['gst_rate'];
} else {
    foreach (['site_settings', 'settings', 'admin_settings'] as $sTbl) {
        try {
            if ($pdo->query("SHOW TABLES LIKE '$sTbl'")->fetchColumn()) {
                $sCols = $pdo->query("SHOW COLUMNS FROM `$sTbl`")->fetchAll(PDO::FETCH_COLUMN);
                $kCol  = in_array('setting_key', $sCols, true) ? 'setting_key' : (in_array('key_name', $sCols, true) ? 'key_name' : null);
                $vCol  = in_array('setting_value', $sCols, true) ? 'setting_value' : (in_array('value', $sCols, true) ? 'value' : null);
                if ($kCol && $vCol) {
                    $kv = $pdo->query("SELECT `$kCol`, `$vCol` FROM `$sTbl`")->fetchAll(PDO::FETCH_KEY_PAIR);
                    if (isset($kv['gst_percentage']) && is_numeric($kv['gst_percentage'])) {
                        $productGstPercent = (float)$kv['gst_percentage'];
                    } elseif (isset($kv['gst_rate']) && is_numeric($kv['gst_rate'])) {
                        $productGstPercent = (float)$kv['gst_rate'];
                    }
                    break;
                }
            }
        } catch (Throwable $e) {
        }
    }
}

// 2. Dynamic Product Reviews (No Hardcoded Rating or Count)
$productReviews = [];
$rating         = null;
$revCount       = 0;

foreach (['product_reviews', 'reviews', 'customer_reviews'] as $revTbl) {
    try {
        if ($pdo->query("SHOW TABLES LIKE '$revTbl'")->fetchColumn()) {
            $rCols     = $pdo->query("SHOW COLUMNS FROM `$revTbl`")->fetchAll(PDO::FETCH_COLUMN);
            $statusSql = in_array('is_approved', $rCols, true)
                ? "AND is_approved = 1"
                : (in_array('status', $rCols, true) ? "AND LOWER(COALESCE(status,'')) IN ('approved','active','1','published')" : "");

            $rStmt = $pdo->prepare("SELECT * FROM `$revTbl` WHERE product_id = ? $statusSql ORDER BY id DESC");
            $rStmt->execute([$productId]);
            $rows = $rStmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($rows)) {
                $sumRating = 0.0;
                foreach ($rows as $rv) {
                    $rVal = (float)($rv['rating'] ?? $rv['stars'] ?? 0);
                    if ($rVal > 0) $sumRating += $rVal;
                    $productReviews[] = [
                        'author'  => trim((string)($rv['customer_name'] ?? $rv['user_name'] ?? $rv['name'] ?? 'Verified Customer')),
                        'rating'  => max(1, min(5, (int)round($rVal ?: 5))),
                        'comment' => trim((string)($rv['review_text'] ?? $rv['comment'] ?? $rv['review'] ?? $rv['message'] ?? '')),
                        'date'    => !empty($rv['created_at']) ? date('d M Y', strtotime((string)$rv['created_at'])) : '',
                    ];
                }
                $revCount = count($rows);
                $rating   = $revCount > 0 ? number_format($sumRating / $revCount, 1) : null;
            }
            break;
        }
    } catch (Throwable $e) {
    }
}

if ($revCount === 0 && !empty($product['reviews_count']) && (int)$product['reviews_count'] > 0) {
    $revCount = (int)$product['reviews_count'];
    $rating   = !empty($product['rating']) && (float)$product['rating'] > 0
        ? number_format((float)$product['rating'], 1)
        : null;
}

// Dynamic Weight & Components from DB (no hardcoded material/finish/components)
// Dynamic Weight & Unit detection from `products` table (detects any weight + unit column)
$weightNum  = '';
$weightUnit = '';

foreach ($product as $colName => $colVal) {
    $lc     = strtolower((string)$colName);
    $valStr = trim((string)($colVal ?? ''));
    if ($valStr === '') continue;

    if (strpos($lc, 'weight') !== false && strpos($lc, 'unit') !== false) {
        $weightUnit = $valStr;
    } elseif (strpos($lc, 'weight') !== false && strpos($lc, 'unit') === false && $weightNum === '') {
        $weightNum = $valStr;
    }
}

if ($weightUnit === '' && !empty($product['unit'])) {
    $weightUnit = trim((string)$product['unit']);
}

$weightDisplay = '';
if ($weightNum !== '' && (float)preg_replace('/[^0-9.]/', '', $weightNum) > 0) {
    if (is_numeric($weightNum)) {
        $formattedNum  = rtrim(rtrim(number_format((float)$weightNum, 2, '.', ''), '0'), '.');
        $unitLabel     = $weightUnit !== '' ? $weightUnit : 'gm';
        $weightDisplay = $formattedNum . ' ' . $unitLabel;
    } else {
        $weightDisplay = $weightNum;
    }
}

$rawComponents = trim(strip_tags((string)($product['components'] ?? $product['inclusions'] ?? $product['box_contents'] ?? $product['set_includes'] ?? '')));
$componentItems = [];
if ($rawComponents !== '') {
    $split = preg_split('/[\r\n,;]+/', $rawComponents);
    foreach ($split as $part) {
        $cleanPart = trim($part);
        if ($cleanPart !== '') {
            $componentItems[] = $cleanPart;
        }
    }
}

$calendarInitData = $forRent
    ? getProductBookedCalendarData($pdo, $productId, $stockQty, $bufferDays)
    : ['booked_dates' => [], 'total_units' => $stockQty];

$applicablePromos   = getProductApplicablePromos($pdo, $productId);
$adminUploadedQrUrl = resolveValidProductImg($paymentConfig['upi_qr_image']);

$pageTitle = $title . ' — SH ORNATE';
require_once __DIR__ . '/includes/header.php';
$isWished = in_array((int)$product['id'], $wishlistIds, true);
?>

<?php if ($paymentConfig['razorpay_enabled']): ?>
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<?php endif; ?>

<style>
    /* Availability Calendar Styling: Green = Available, Red = Booked */
    .sh-cal-day {
        height: 32px;
        border-radius: 8px;
        font-size: 11px;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.15s ease;
        position: relative;
    }

    .sh-cal-past {
        background: #f5f5f4;
        color: #a8a29e;
        cursor: not-allowed;
    }

    .sh-cal-available {
        background: #dcfce7;
        color: #166534;
        border: 1px solid #86efac;
        cursor: pointer;
    }

    .sh-cal-available:hover {
        background: #bbf7d0;
        transform: translateY(-1px);
    }

    .sh-cal-booked {
        background: #fee2e2;
        color: #991b1b;
        border: 1px solid #fca5a5;
        text-decoration: line-through;
        cursor: not-allowed;
    }

    .sh-cal-selected {
        background: #063c37 !important;
        color: #f0d48b !important;
        border: 2px solid #c59638 !important;
        box-shadow: 0 2px 6px rgba(6, 60, 55, 0.25);
    }
</style>

<section class="max-w-[1220px] mx-auto px-3.5 sm:px-6 py-5 sm:py-8">
    <!-- Breadcrumb -->
    <p class="text-[11px] sm:text-xs text-stone-500 mb-4 sm:mb-6 flex items-center gap-1.5 flex-wrap">
        <a href="index.php" class="hover:text-[#a87925] transition">Home</a>
        <i class="bi bi-chevron-right text-[10px]"></i>
        <a href="rent.php?mode=<?= $forSale && !$forRent ? 'sale' : 'rent' ?>" class="hover:text-[#a87925] transition">
            <?= $forSale && !$forRent ? 'Buy Jewellery' : 'Rent' ?>
        </a>
        <?php if (!empty($product['category_name'])): ?>
            <i class="bi bi-chevron-right text-[10px]"></i>
            <a href="rent.php?mode=<?= $forSale && !$forRent ? 'sale' : 'rent' ?>&cat[]=<?= (int)$product['category_id'] ?>" class="hover:text-[#a87925] transition">
                <?= htmlspecialchars($product['category_name']) ?>
            </a>
        <?php endif; ?>
        <i class="bi bi-chevron-right text-[10px]"></i>
        <span class="text-[#a87925] font-semibold line-clamp-1"><?= htmlspecialchars($title) ?></span>
    </p>

    <div class="grid grid-cols-1 lg:grid-cols-[1.08fr_0.92fr] gap-6 sm:gap-8 lg:gap-10 items-start">

        <!-- LEFT COLUMN: GALLERY + TITLE + RATING + RENT/BUY + PRIMARY CTAs -->
        <div>
            <?php if (!empty($gallery)): ?>
                <div class="flex flex-col-reverse sm:grid sm:grid-cols-[74px_1fr] gap-3">
                    <div class="flex sm:flex-col gap-2.5 overflow-x-auto pb-1 sm:pb-0">
                        <?php foreach ($gallery as $idx => $gUrl): ?>
                            <button type="button"
                                onclick="selectDetailGalleryByIndex(<?= $idx ?>)"
                                data-thumb-idx="<?= $idx ?>"
                                class="detail-thumb shrink-0 w-16 h-16 sm:w-full sm:h-[74px] rounded-xl overflow-hidden border-2 transition <?= $idx === 0 ? 'border-[#c59638] shadow-xs' : 'border-[#e6d5b2] opacity-80 hover:opacity-100' ?>">
                                <img src="<?= htmlspecialchars($gUrl) ?>" class="w-full h-full object-cover" alt="Thumbnail <?= $idx + 1 ?>" />
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <div class="bg-[#f4ead9] rounded-2xl overflow-hidden aspect-[4/3.8] border border-[#e6d5b2] relative group shadow-xs">
                        <img id="detailImage"
                            class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                            src="<?= htmlspecialchars($gallery[0]) ?>"
                            alt="<?= htmlspecialchars($title) ?>" />

                        <?php if (count($gallery) > 1): ?>
                            <button type="button" onclick="stepDetailGallery(-1)" aria-label="Previous image"
                                class="absolute left-3 top-1/2 -translate-y-1/2 w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-black/35 hover:bg-black/60 text-white grid place-items-center transition">
                                <i class="bi bi-chevron-left text-sm"></i>
                            </button>
                            <button type="button" onclick="stepDetailGallery(1)" aria-label="Next image"
                                class="absolute right-3 top-1/2 -translate-y-1/2 w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-black/35 hover:bg-black/60 text-white grid place-items-center transition">
                                <i class="bi bi-chevron-right text-sm"></i>
                            </button>
                        <?php endif; ?>

                        <span id="detailSetOverlayBadge" class="hidden absolute bottom-3 left-3 px-3 py-1 rounded-full bg-[#063c37]/95 text-[#f0d48b] border border-[#c59638]/70 text-xs font-semibold shadow-md"></span>
                    </div>
                </div>
            <?php else: ?>
                <div class="rounded-2xl overflow-hidden min-h-[340px] flex flex-col items-center justify-center bg-gradient-to-br from-[#063c37] to-[#032a26] border border-[#c59638]/50 text-[#f0d48b] p-8 text-center">
                    <div class="w-20 h-20 rounded-full border-2 border-[#c59638] grid place-items-center display text-3xl mb-4">SH</div>
                    <div class="display tracking-[0.25em] text-xl">SH ORNATE</div>
                    <div class="text-[11px] tracking-[0.35em] text-[#d9bd78] mt-1">BEYOND ADORNMENT</div>
                </div>
            <?php endif; ?>

            <!-- TITLE, SHARE & WISHLIST HEART ICON -->
            <div class="mt-5 flex items-start justify-between gap-3">
                <div>
                    <h1 class="display text-2xl sm:text-3xl font-bold text-[#1b211f] leading-tight"><?= htmlspecialchars($title) ?></h1>
                    <div class="flex items-center gap-1.5 mt-1.5 text-xs sm:text-sm flex-wrap">
                        <?php if ($revCount > 0 && $rating !== null): ?>
                            <i class="bi bi-star-fill text-[#eab308]"></i>
                            <strong class="text-[#8c2431]"><?= htmlspecialchars($rating) ?></strong>
                            <a href="#customerReviewsSection" class="text-stone-500 hover:text-[#a87925] underline-offset-2 hover:underline">
                                (<?= $revCount ?> <?= $revCount === 1 ? 'Review' : 'Reviews' ?>)
                            </a>
                        <?php else: ?>
                            <i class="bi bi-star text-stone-400"></i>
                            <span class="text-stone-500 text-xs">No reviews yet</span>
                        <?php endif; ?>
                        <?php if ($weightDisplay !== ''): ?>
                            <span class="text-stone-300 mx-1">•</span>
                            <span class="text-xs font-semibold text-stone-600">
                                <i class="bi bi-gem text-[#a87925] mr-0.5"></i>Weight: <?= htmlspecialchars($weightDisplay) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" onclick="shareProductLink()" title="Share"
                        class="w-9 h-9 rounded-full border border-[#e3cfa5] bg-[#fffaf0] hover:bg-[#f4ead9] text-stone-700 grid place-items-center transition">
                        <i class="bi bi-share"></i>
                    </button>
                    <button type="button" onclick="toggleWishlist(<?= (int)$product['id'] ?>, this)" title="Add to Wishlist"
                        class="w-9 h-9 rounded-full border border-[#e3cfa5] bg-[#fffaf0] hover:bg-[#fdf0f3] text-stone-700 grid place-items-center transition">
                        <i class="<?= $isWished ? 'bi bi-heart-fill text-rose-500' : 'bi bi-heart' ?>"></i>
                    </button>
                </div>
            </div>

            <!-- PRICE SUMMARY (RENT &/OR BUY) -->
            <div class="mt-3.5 space-y-1.5">
                <?php if ($forRent): ?>
                    <div class="flex flex-wrap items-baseline gap-2">
                        <span class="text-base sm:text-lg font-bold text-[#1b211f]">Rent:</span>
                        <strong class="text-2xl sm:text-[26px] font-bold text-[#8c2431]">₹<?= number_format($rent) ?></strong>
                        <span class="text-sm font-semibold text-[#8c2431]"><?= htmlspecialchars($durLabel) ?></span>
                    </div>
                    <?php if ($deposit > 0): ?>
                        <p class="text-xs sm:text-sm text-stone-600">
                            Refundable Deposit: <strong class="text-[#1b211f]">₹<?= number_format($deposit) ?></strong>
                        </p>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($forSale): ?>
                    <div class="flex flex-wrap items-baseline gap-2 pt-1">
                        <span class="text-base sm:text-lg font-bold text-[#1b211f]">Buy Price:</span>
                        <strong class="text-2xl sm:text-[26px] font-bold text-[#063c37]">₹<?= number_format($sale) ?></strong>
                        <span class="text-xs text-stone-500">(<?= $stockQty > 0 ? "$stockQty In Stock" : "Made to Order" ?>)</span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- PRIMARY CTA BUTTONS (NO DUPLICATE WISHLIST BUTTON) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-5">
                <?php if ($forRent): ?>
                    <button type="button" onclick="handleBookNowClick('rental')"
                        class="btn-gold rounded-full py-3 px-5 text-sm font-bold flex items-center justify-center gap-2 shadow-sm">
                        <i class="bi bi-calendar2-check"></i>
                        <span>Book Now (Rent)</span>
                    </button>
                <?php endif; ?>

                <?php if ($forSale): ?>
                    <button type="button" onclick="handleBookNowClick('sale')"
                        class="<?= $forRent ? 'btn-green' : 'btn-gold' ?> rounded-full py-3 px-5 text-sm font-bold flex items-center justify-center gap-2 shadow-sm">
                        <i class="bi bi-bag-check-fill"></i>
                        <span>Buy Now</span>
                    </button>
                <?php endif; ?>

                <?php if ($forRent): ?>
                    <button type="button" onclick="addCurrentProductToCart('rental')"
                        class="rounded-full py-3 px-5 text-sm font-bold border-2 border-[#063c37] bg-[#063c37] text-[#f0d48b] hover:bg-[#042d29] transition flex items-center justify-center gap-2 shadow-xs">
                        <i class="bi bi-bag-plus-fill"></i>
                        <span>Add Rent to Cart</span>
                    </button>
                <?php endif; ?>

                <?php if ($forSale): ?>
                    <button type="button" onclick="addCurrentProductToCart('sale')"
                        class="rounded-full py-3 px-5 text-sm font-bold border-2 border-[#063c37] bg-[#063c37] text-[#f0d48b] hover:bg-[#042d29] transition flex items-center justify-center gap-2 shadow-xs">
                        <i class="bi bi-bag-plus-fill"></i>
                        <span>Add Buy to Cart</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT COLUMN: TABS + LIVE AVAILABILITY CALENDAR + PHYSICAL SETS -->
        <div class="space-y-5">
            <div class="rounded-2xl bg-[#fffaf0] border border-[#e6d5b2] p-4 sm:p-5 shadow-2xs">
                <div class="flex items-center gap-1 border-b border-[#e6d5b2] pb-2.5 text-xs sm:text-sm">
                    <button type="button" onclick="switchDetailTab('tabDesc', this)"
                        class="detail-tab-btn px-3.5 py-1.5 rounded-t-lg font-bold text-[#1b211f] border-b-2 border-[#c59638] bg-[#f7ebd2]">
                        Description
                    </button>
                    <?php if (!empty($componentItems)): ?>
                        <button type="button" onclick="switchDetailTab('tabComp', this)"
                            class="detail-tab-btn px-3.5 py-1.5 rounded-t-lg font-medium text-stone-500 hover:text-[#1b211f]">
                            Components
                        </button>
                    <?php endif; ?>
                    <?php if ($forRent): ?>
                        <button type="button" onclick="switchDetailTab('tabTerms', this)"
                            class="detail-tab-btn px-3.5 py-1.5 rounded-t-lg font-medium text-stone-500 hover:text-[#1b211f]">
                            Rental Terms
                        </button>
                    <?php endif; ?>
                </div>

                <div id="tabDesc" class="detail-tab-panel pt-3.5 text-xs sm:text-sm text-stone-700 space-y-4">
                    <?php $descClean = trim(strip_tags((string)($product['description'] ?? ''))); ?>
                    <?php if ($descClean !== ''): ?>
                        <p class="leading-relaxed text-stone-600"><?= nl2br(htmlspecialchars($descClean)) ?></p>
                    <?php endif; ?>

                    <div class="grid grid-cols-[115px_12px_1fr] gap-y-2 text-xs sm:text-[13px] pt-1">
                        <?php if (!empty($product['category_name'])): ?>
                            <span class="font-bold text-[#1b211f]">Collection</span><span>:</span>
                            <span class="text-stone-700"><?= htmlspecialchars($product['category_name']) ?></span>
                        <?php endif; ?>

                        <?php if (!empty($product['style'])): ?>
                            <span class="font-bold text-[#1b211f]">Style</span><span>:</span>
                            <span class="text-stone-700"><?= htmlspecialchars($product['style']) ?></span>
                        <?php endif; ?>

                        <?php if (!empty($product['colour'])): ?>
                            <span class="font-bold text-[#1b211f]">Colour</span><span>:</span>
                            <span class="text-stone-700"><?= htmlspecialchars($product['colour']) ?></span>
                        <?php endif; ?>

                        <?php if (!empty($product['occasion_name'])): ?>
                            <span class="font-bold text-[#1b211f]">Ideal For</span><span>:</span>
                            <span class="text-stone-700"><?= htmlspecialchars($product['occasion_name']) ?></span>
                        <?php endif; ?>

                        <?php if ($weightDisplay !== ''): ?>
                            <span class="font-bold text-[#1b211f]">Weight</span><span>:</span>
                            <span class="text-stone-700 font-semibold"><?= htmlspecialchars($weightDisplay) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($componentItems)): ?>
                    <div id="tabComp" class="detail-tab-panel hidden pt-3.5 text-xs sm:text-sm text-stone-700 space-y-2">
                        <p class="font-semibold text-[#1b211f]">Included in this Jewellery Box:</p>
                        <ul class="list-disc pl-5 space-y-1 text-stone-600">
                            <?php foreach ($componentItems as $cItem): ?>
                                <li><?= htmlspecialchars($cItem) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php if ($forRent): ?>
                    <div id="tabTerms" class="detail-tab-panel hidden pt-3.5 text-xs sm:text-sm text-stone-700 space-y-2">
                        <ul class="list-disc pl-5 space-y-1.5 text-stone-600">
                            <li>Standard rental package covers <b><?= $durDays ?> Days</b> from delivery/pickup date.</li>
                            <li>Every piece undergoes <b><?= $bufferDays ?>-day hospital-grade steam sanitization</b> before dispatch.</li>
                            <li>Security deposit (₹<?= number_format($deposit) ?>) is 100% refunded within 24 hours of return inspection.</li>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($forRent): ?>
                <!-- LIVE AVAILABILITY CHECKER & COLLAPSIBLE CALENDAR -->
                <!-- LIVE AVAILABILITY CHECKER & CUSTOM CALENDAR ONLY -->
                <div class="rounded-2xl bg-[#f7ebd2] border border-[#e3cfa5] p-4 sm:p-5 shadow-2xs space-y-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm sm:text-base font-bold text-[#1b211f] flex items-center gap-1.5">
                            <i class="bi bi-calendar2-check text-[#063c37]"></i> Check Rental Availability
                        </h2>
                        <button type="button" id="toggleAvailCalBtn" onclick="toggleAvailabilityCalendar()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#063c37] hover:bg-[#042d29] text-[#f0d48b] text-xs font-bold shadow-2xs transition">
                            <i class="bi bi-calendar3"></i>
                            <span id="toggleAvailCalBtnLabel">View Calendar</span>
                        </button>
                    </div>

                    <div id="availCalendarDrawer" class="hidden space-y-2.5 pt-1">
                        <div class="flex items-center justify-between px-1 text-[11px] font-semibold">
                            <span id="calSelectionStepHint" class="text-[#063c37] font-bold">1st click: From Date • 2nd click: To Date</span>
                            <div class="flex items-center gap-3">
                                <span class="inline-flex items-center gap-1 text-emerald-800">
                                    <span class="w-3 h-3 rounded-xs bg-[#dcfce7] border border-[#86efac] inline-block"></span> Available
                                </span>
                                <span class="inline-flex items-center gap-1 text-red-800">
                                    <span class="w-3 h-3 rounded-xs bg-[#fee2e2] border border-[#fca5a5] inline-block"></span> Booked
                                </span>
                            </div>
                        </div>

                        <div class="bg-[#fffaf0] border border-[#dec898] rounded-xl p-3">
                            <div class="flex items-center justify-between mb-2.5">
                                <button type="button" onclick="shiftAvailCalMonth(-1)"
                                    class="w-7 h-7 rounded-lg border border-[#dec898] bg-white hover:bg-[#f4ead9] text-stone-700 grid place-items-center text-xs">
                                    <i class="bi bi-chevron-left"></i>
                                </button>
                                <span id="availCalMonthTitle" class="font-bold text-xs sm:text-sm text-[#063c37]"></span>
                                <button type="button" onclick="shiftAvailCalMonth(1)"
                                    class="w-7 h-7 rounded-lg border border-[#dec898] bg-white hover:bg-[#f4ead9] text-stone-700 grid place-items-center text-xs">
                                    <i class="bi bi-chevron-right"></i>
                                </button>
                            </div>

                            <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-bold text-stone-500 mb-1">
                                <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
                            </div>
                            <div id="availCalGrid" class="grid grid-cols-7 gap-1"></div>
                        </div>
                    </div>

                    <!-- Clickable From & To Boxes (Opens Custom Green/Red Calendar Only) -->
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-bold text-stone-600 mb-1">From Date</label>
                            <button type="button" id="startDateTrigger" onclick="openAvailabilityCalendarForField('start')"
                                class="w-full px-3 py-2 rounded-xl border border-[#dec898] bg-[#fffaf0] hover:border-[#063c37] text-left text-xs sm:text-sm font-semibold text-stone-700 flex items-center justify-between transition">
                                <span id="startDateDisplay" class="text-stone-400 font-normal">Select From Date</span>
                                <i class="bi bi-calendar3 text-[#063c37]"></i>
                            </button>
                            <input id="startDate" type="hidden" value="" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-stone-600 mb-1">To Date</label>
                            <button type="button" id="endDateTrigger" onclick="openAvailabilityCalendarForField('end')"
                                class="w-full px-3 py-2 rounded-xl border border-[#dec898] bg-[#fffaf0] hover:border-[#063c37] text-left text-xs sm:text-sm font-semibold text-stone-700 flex items-center justify-between transition">
                                <span id="endDateDisplay" class="text-stone-400 font-normal">Select To Date</span>
                                <i class="bi bi-calendar3 text-[#063c37]"></i>
                            </button>
                            <input id="endDate" type="hidden" value="" />
                        </div>
                    </div>

                    <button type="button" onclick="bookFromAvailabilitySection(<?= (int)$product['id'] ?>)"
                        class="btn-green rounded-full w-full py-3 text-xs sm:text-sm font-bold flex items-center justify-center gap-2 shadow-xs">
                        <i class="bi bi-calendar2-check"></i>
                        <span>Book Now</span>
                    </button>
                    <p id="availResult" class="hidden text-xs font-semibold p-2.5 rounded-xl"></p>
                </div>
            <?php endif; ?>

    <!-- SELECT PHYSICAL SET (WITHOUT SKU) -->
            <?php if (!empty($physicalUnits)):
                $hasAnyDamagedUnit = false;
                $readyUnitsCount   = 0;
                foreach ($physicalUnits as $chkU) {
                    $chkStat = strtolower(trim((string)($chkU['condition_status'] ?? $chkU['status'] ?? 'good')));
                    if (in_array($chkStat, ['damaged', 'retired', 'lost', 'maintenance', 'inactive'], true)) {
                        $hasAnyDamagedUnit = true;
                    } else {
                        $readyUnitsCount++;
                    }
                }
            ?>
                <div class="rounded-2xl bg-[#fffaf0] border border-[#e6d5b2] p-4 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-[#063c37] flex items-center gap-1.5">
                            <i class="bi bi-boxes"></i> Select Physical Set (<?= count($physicalUnits) ?>)
                        </h3>
                        <span class="text-[11px] text-stone-500">Optional</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <?php foreach ($physicalUnits as $uIdx => $unit):
                            $uImg      = resolveValidProductImg($unit['unit_image'] ?? $unit['image_url'] ?? $unit['image'] ?? '') ?? $primary;
                            $uName     = trim((string)($unit['unit_name'] ?? $unit['name'] ?? '')) !== '' ? ($unit['unit_name'] ?? $unit['name']) : ($title . ' - Set ' . ($uIdx + 1));
                            $uCond     = trim((string)($unit['condition_status'] ?? $unit['status'] ?? 'Good'));
                            $uClean    = trim((string)($unit['cleanliness_status'] ?? 'Clean & Ready'));
                            $isDamaged = in_array(strtolower($uCond), ['damaged', 'retired', 'lost', 'maintenance', 'inactive'], true);
                            $isReady   = !$isDamaged;
                        ?>
                            <button type="button"
                                onclick="selectPhysicalSet(this, <?= (int)$unit['id'] ?>, '<?= htmlspecialchars(addslashes($uName)) ?>', '<?= htmlspecialchars($uImg ?? '') ?>', <?= $isDamaged ? 'true' : 'false' ?>, '<?= htmlspecialchars(addslashes($uCond)) ?>')"
                                class="unit-select-card text-left p-2.5 rounded-xl border transition flex items-center gap-2.5 <?= $isDamaged ? 'border-rose-200 bg-rose-50/60 opacity-85 hover:border-rose-400' : 'border-[#eadfc9] bg-white hover:border-[#c59638]' ?>">
                                <?php if ($uImg !== null): ?>
                                    <img src="<?= htmlspecialchars($uImg) ?>" alt="<?= htmlspecialchars($uName) ?>"
                                        class="w-11 h-11 rounded-lg object-cover border <?= $isDamaged ? 'border-rose-200 grayscale-[35%]' : 'border-[#eadfc9]' ?> shrink-0">
                                <?php endif; ?>
                                <div class="min-w-0 flex-1">
                                    <div class="font-semibold text-xs <?= $isDamaged ? 'text-rose-900' : 'text-stone-800' ?> truncate"><?= htmlspecialchars($uName) ?></div>
                                    <div class="text-[10px] font-semibold <?= $isReady ? 'text-emerald-700' : 'text-rose-700' ?> truncate mt-0.5">
                                        ● <?= htmlspecialchars($isReady ? $uClean : $uCond) ?>
                                    </div>
                                </div>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <!-- Dynamic Damaged Set Note Banner -->
                    <div id="damagedSetNoteBox" class="<?= $readyUnitsCount === 0 ? '' : 'hidden' ?> p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-xs flex items-start gap-2">
                        <i class="bi bi-exclamation-triangle-fill text-rose-600 text-sm shrink-0 mt-0.5"></i>
                        <div id="damagedSetNoteText">
                            <?php if ($readyUnitsCount === 0): ?>
                                <strong>Note:</strong> All physical sets for this jewellery are currently <b>Damaged / Under Maintenance</b> and cannot be rented or purchased right now.
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- DYNAMIC CUSTOMER REVIEWS SECTION -->
    <div id="customerReviewsSection" class="mt-8 sm:mt-10 rounded-2xl bg-[#fffaf0] border border-[#e6d5b2] p-4 sm:p-6 shadow-2xs">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-[#e6d5b2]">
            <h2 class="display text-lg sm:text-xl font-bold text-[#1b211f] flex items-center gap-2">
                <i class="bi bi-chat-square-quote-fill text-[#a87925]"></i>
                <span>Customer Reviews</span>
                <?php if ($revCount > 0): ?>
                    <span class="text-xs font-sans font-semibold px-2.5 py-0.5 rounded-full bg-[#f4ead9] text-[#063c37]">
                        <?= htmlspecialchars($rating) ?> ★ (<?= $revCount ?>)
                    </span>
                <?php endif; ?>
            </h2>
        </div>

        <?php if (!empty($productReviews)): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5 mt-4">
                <?php foreach ($productReviews as $rev): ?>
                    <div class="p-3.5 rounded-xl bg-white border border-[#eadfc9] space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-xs sm:text-sm text-[#1b211f]"><?= htmlspecialchars($rev['author']) ?></span>
                            <span class="text-xs text-[#eab308] tracking-tight">
                                <?= str_repeat('★', $rev['rating']) . str_repeat('☆', 5 - $rev['rating']) ?>
                            </span>
                        </div>
                        <?php if ($rev['comment'] !== ''): ?>
                            <p class="text-xs sm:text-[13px] text-stone-600 leading-relaxed"><?= nl2br(htmlspecialchars($rev['comment'])) ?></p>
                        <?php endif; ?>
                        <?php if ($rev['date'] !== ''): ?>
                            <span class="block text-[10px] text-stone-400"><?= htmlspecialchars($rev['date']) ?></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-xs sm:text-sm text-stone-500 pt-4">
                No customer reviews yet for this jewellery piece.
            </p>
        <?php endif; ?>
    </div>
</section>
<!-- ===================================================================== -->
<!-- EXPRESS BUY / BOOK POPUP MODAL (50% AVAILABILITY / 50% LIVE CALENDAR) -->
<div id="bookingCheckoutModal" class="hidden fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/65 backdrop-blur-xs p-0 sm:p-4">
    <div class="bg-white w-full max-w-4xl rounded-t-3xl sm:rounded-2xl shadow-2xl border border-[#ead8b4] overflow-hidden max-h-[92vh] flex flex-col">
        <div class="px-5 sm:px-6 py-4 bg-[#063c37] text-white flex items-center justify-between shrink-0">
            <div>
                <span class="text-[10px] uppercase tracking-[0.25em] text-[#e8c879] block">SH ORNATE Express Checkout</span>
                <h3 id="modalHeaderTitle" class="display text-lg sm:text-xl text-white">Booking Details &amp; Payment</h3>
            </div>
            <button type="button" onclick="closeBookingCheckoutModal()"
                class="w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 text-white grid place-items-center transition">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div id="bookingFormBody" class="p-4 sm:p-6 overflow-y-auto space-y-5 text-xs sm:text-sm">
            <!-- 1. PRODUCT SUMMARY HEADER -->
            <div class="p-3.5 sm:p-4 rounded-2xl bg-[#fffaf0] border border-[#ead8b4] flex items-center gap-3.5">
                <?php if (!empty($gallery[0])): ?>
                    <img id="modalProductThumb" src="<?= htmlspecialchars($gallery[0]) ?>" alt="<?= htmlspecialchars($title) ?>"
                        class="w-16 h-16 sm:w-20 sm:h-20 rounded-xl object-cover border border-[#dcc8a0] shrink-0">
                <?php endif; ?>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span id="modalModeBadge" class="px-2 py-0.5 rounded-full bg-[#063c37] text-[#f0d48b] text-[10px] font-bold uppercase tracking-wider">
                            <?= $forRent ? 'Rental' : 'Purchase' ?>
                        </span>
                        <span class="text-[11px] font-mono text-stone-500">SKU: <?= htmlspecialchars($sku) ?></span>
                    </div>
                    <h4 class="display text-base sm:text-lg font-bold text-[#1b211f] truncate mt-0.5"><?= htmlspecialchars($title) ?></h4>
                    <p id="modalSelectedSetText" class="text-[11px] sm:text-xs font-semibold text-[#07564c] mt-0.5">
                        <?= !empty($physicalUnits) ? 'Set: Auto-assign Best Available Set' : 'Standard Jewellery Set' ?>
                    </p>
                </div>
            </div>

            <!-- 2. RENTAL AVAILABILITY SPLIT: FIRST 50% AVAILABILITY & DATES | SECOND 50% DEFAULT LIVE CALENDAR -->
            <?php if ($forRent): ?>
                <div id="modalRentalDatesSection" class="p-3.5 sm:p-4 rounded-2xl bg-[#f7ebd2]/75 border border-[#e3cfa5]">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-stretch">
                        <!-- LEFT 50%: AVAILABILITY INPUTS & STATUS -->
                        <div class="flex flex-col justify-between bg-[#fffaf0] border border-[#dec898] rounded-xl p-3.5 space-y-3">
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-[#063c37] flex items-center gap-1.5">
                                        <i class="bi bi-calendar2-check-fill text-emerald-700"></i> Rental Availability
                                    </h4>
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                                        <?= $durDays ?>-Day Pkg
                                    </span>
                                </div>
                                <p class="text-[11px] text-stone-500 leading-relaxed mb-3">
                                    Select your pickup &amp; return dates below or tap green available dates on the calendar.
                                </p>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-stone-700 mb-1">Pickup / Start Date *</label>
                                        <input type="date" id="modalStartDate" min="<?= date('Y-m-d') ?>" onchange="onModalDateInputChange()"
                                            class="w-full p-2 rounded-lg border border-[#dcc8a0] bg-white text-xs sm:text-sm font-medium text-stone-800 focus:outline-none focus:border-[#063c37]">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-stone-700 mb-1">Return / End Date *</label>
                                        <input type="date" id="modalEndDate" min="<?= date('Y-m-d') ?>" onchange="onModalDateInputChange()"
                                            class="w-full p-2 rounded-lg border border-[#dcc8a0] bg-white text-xs sm:text-sm font-medium text-stone-800 focus:outline-none focus:border-[#063c37]">
                                    </div>
                                </div>
                            </div>

                            <!-- Live Availability Banner Inside Left 50% -->
                            <div id="modalAvailabilityStatusBox" class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-[11px] font-semibold flex items-center gap-2">
                                <i class="bi bi-check-circle-fill text-emerald-600 text-sm shrink-0"></i>
                                <span id="modalAvailabilityStatusText">Dates available! Ready to reserve.</span>
                            </div>
                        </div>

                        <!-- RIGHT 50%: LIVE CALENDAR SHOWN BY DEFAULT -->
                        <div class="bg-[#fffaf0] border border-[#dec898] rounded-xl p-3.5 flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <button type="button" onclick="shiftModalCalMonth(-1)"
                                        class="w-7 h-7 rounded-lg border border-[#dec898] bg-white hover:bg-[#f4ead9] text-stone-700 grid place-items-center text-xs">
                                        <i class="bi bi-chevron-left"></i>
                                    </button>
                                    <span id="modalCalMonthTitle" class="font-bold text-xs sm:text-sm text-[#063c37]"></span>
                                    <button type="button" onclick="shiftModalCalMonth(1)"
                                        class="w-7 h-7 rounded-lg border border-[#dec898] bg-white hover:bg-[#f4ead9] text-stone-700 grid place-items-center text-xs">
                                        <i class="bi bi-chevron-right"></i>
                                    </button>
                                </div>

                                <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-bold text-stone-500 mb-1">
                                    <span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span>
                                </div>
                                <div id="modalCalGrid" class="grid grid-cols-7 gap-1"></div>
                            </div>

                            <div class="flex items-center justify-between pt-2.5 mt-2 border-t border-[#ead8b4] text-[10px] font-semibold">
                                <span class="text-stone-500">Tap green date to pick range</span>
                                <div class="flex items-center gap-2.5">
                                    <span class="inline-flex items-center gap-1 text-emerald-800">
                                        <span class="w-2.5 h-2.5 rounded-xs bg-[#dcfce7] border border-[#86efac] inline-block"></span> Available
                                    </span>
                                    <span class="inline-flex items-center gap-1 text-red-800">
                                        <span class="w-2.5 h-2.5 rounded-xs bg-[#fee2e2] border border-[#fca5a5] inline-block"></span> Booked
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 3. CUSTOMER & DELIVERY DETAILS (AUTO-CHECKS PINCODE) -->
            <div class="p-3.5 sm:p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                <h4 class="text-xs font-bold uppercase tracking-wider text-[#063c37] flex items-center gap-1.5">
                    <i class="bi bi-person-check-fill text-emerald-700"></i> Customer &amp; Delivery Details
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-stone-600 mb-1">Full Name *</label>
                        <input type="text" id="custNameInput" value="<?= htmlspecialchars($customerProfile['name']) ?>"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-medium text-stone-800">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-stone-600 mb-1">Mobile / WhatsApp *</label>
                        <input type="tel" id="custPhoneInput" value="<?= htmlspecialchars($customerProfile['phone']) ?>"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-medium text-stone-800">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-stone-600 mb-1">Delivery Pincode *</label>
                        <input type="text" id="custPincodeInput" maxlength="6" inputmode="numeric"
                            placeholder="e.g. 560001"
                            oninput="onPincodeInputChange(this.value)"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white font-mono font-bold text-stone-800">
                        <span id="pincodeStatusHint" class="block text-[11px] mt-1 text-stone-500">Enter 6-digit pincode</span>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-semibold text-stone-600 mb-1">Full Delivery Address *</label>
                        <input type="text" id="custAddressInput" value="<?= htmlspecialchars($customerProfile['address']) ?>" placeholder="House/Flat No, Street, Area, City"
                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-stone-800">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-stone-600 mb-1">Email Address</label>
                    <input type="email" id="custEmailInput" value="<?= htmlspecialchars($customerProfile['email']) ?>"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-stone-800">
                </div>
            </div>

            <!-- 4. APPLY OFFER / COUPON SECTION (DEFAULT TRACKED & AUTO-APPLIED) -->
            <div class="p-3.5 sm:p-4 rounded-2xl bg-gradient-to-r from-[#f4fbf9] to-[#fffaf0] border border-[#c59638]/50 space-y-2.5">
                <div class="flex items-center justify-between">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-[#063c37] flex items-center gap-1.5">
                        <i class="bi bi-ticket-perforated-fill text-[#a87925]"></i> Offers &amp; Coupon Code
                    </h4>
                    <span id="appliedOfferBadge" class="hidden px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                        Offer Applied
                    </span>
                </div>

                <!-- Coupon Input + Apply Button -->
                <div class="flex items-center gap-2">
                    <input type="text" id="modalCouponInput" placeholder="Enter coupon or offer code..."
                        class="flex-1 px-3 py-2 rounded-xl border border-[#dec898] bg-white text-xs font-mono uppercase focus:outline-none focus:border-[#063c37]">
                    <button type="button" id="applyCouponBtn" onclick="applyTypedCouponCode()"
                        class="px-4 py-2 rounded-xl bg-[#063c37] hover:bg-[#042d29] text-[#f0d48b] font-bold text-xs transition shrink-0">
                        Apply
                    </button>
                    <button type="button" id="removeOfferBtn" onclick="removeAppliedOffer(true)"
                        class="hidden px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-xs transition shrink-0">
                        Remove
                    </button>
                </div>

                <!-- Eligible Store Offers Quick-Select Pills -->
                <div id="modalAvailableOffersWrap" class="hidden space-y-1.5 pt-1">
                    <span class="block text-[10px] font-semibold text-stone-500">Available Jewellery Offers (Click to apply):</span>
                    <div id="modalAvailableOffersList" class="flex flex-wrap gap-1.5"></div>
                </div>

                <p id="modalOfferFeedback" class="hidden text-[11px] font-semibold"></p>
            </div>

            <!-- 5. AMOUNT BREAKDOWN & PAYMENT OPTIONS -->
            <div class="space-y-3">
                <div class="p-3.5 sm:p-4 rounded-2xl bg-[#fffaf0] border border-[#ead8b4] space-y-1.5 text-xs sm:text-sm">
                    <div id="modalRentalBreakdown" class="<?= $forRent ? '' : 'hidden' ?> space-y-1.5">
                        <div class="flex justify-between text-stone-600">
                            <span>Rental Package (<span id="modalDurationSummary"><?= $durDays ?> Days</span>)</span>
                            <b id="modalRentAmountText" class="text-stone-800">₹<?= number_format($rent) ?></b>
                        </div>
                        <div class="flex justify-between text-stone-600">
                            <span>Refundable Security Deposit</span>
                            <b class="text-stone-800">₹<?= number_format($deposit) ?></b>
                        </div>
                    </div>
                    <div id="modalSaleBreakdown" class="<?= $forRent ? 'hidden' : '' ?> flex justify-between text-stone-600">
                        <span>Jewellery Purchase Price (Qty: 1)</span>
                        <b class="text-stone-800">₹<?= number_format($sale) ?></b>
                    </div>
                    <div id="modalDiscountBreakdownRow" class="hidden flex justify-between text-emerald-700 font-semibold">
                        <span id="modalDiscountLabelText">Offer Discount</span>
                        <b id="modalDiscountAmountText">-₹0</b>
                    </div>
                    <div id="modalGstBreakdownRow" class="<?= $productGstPercent > 0 ? '' : 'hidden' ?> flex justify-between text-stone-600">
                        <span>GST (<span id="modalGstPercentLabel"><?= rtrim(rtrim(number_format($productGstPercent, 2, '.', ''), '0'), '.') ?></span>%)</span>
                        <b id="modalGstAmountText" class="text-stone-800">₹0</b>
                    </div>
                    <div class="flex justify-between text-stone-600">
                        <span>Shipping (<span id="modalShippingStateLabel">Enter Pincode</span>)</span>
                        <b id="modalShippingAmountText" class="text-stone-800">₹0</b>
                    </div>
                    <div class="flex justify-between items-center pt-2 border-t border-dashed border-[#dcc8a0] text-sm sm:text-base">
                        <span class="font-bold text-[#1b211f]">Total Payable Amount</span>
                        <strong id="modalGrandTotalText" class="text-lg sm:text-xl text-[#8c2431]">
                            ₹<?= number_format($forRent ? ($rent + $deposit) : $sale) ?>
                        </strong>
                    </div>
                </div>

                <h4 class="text-xs font-bold uppercase tracking-wider text-[#063c37] flex items-center gap-1.5 pt-1">
                    <i class="bi bi-credit-card-2-front-fill"></i> Select Payment Option
                </h4>

                <?php if (empty($enabledPaymentMethods)): ?>
                    <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                        No online payment methods are currently active. Please contact our support team on WhatsApp.
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 sm:grid-cols-<?= min(3, count($enabledPaymentMethods)) ?> gap-2.5">
                        <?php foreach ($enabledPaymentMethods as $mIdx => $method):
                            $isFirst = ($mIdx === 0);
                        ?>
                            <label class="pay-option-card cursor-pointer rounded-xl p-3 flex sm:flex-col items-center sm:items-start gap-2.5 transition <?= $isFirst ? 'border-2 border-[#063c37] bg-[#f4fbf9]' : 'border border-[#eadfc9] bg-white' ?>">
                                <input type="radio" name="modalPaymentMethod" value="<?= htmlspecialchars($method['code']) ?>"
                                    <?= $isFirst ? 'checked' : '' ?>
                                    onchange="handlePaymentMethodSwitch(this)" class="accent-[#063c37]">
                                <div class="min-w-0">
                                    <div class="font-bold text-xs sm:text-sm text-[#063c37] flex items-center gap-1.5">
                                        <i class="bi <?= htmlspecialchars($method['icon']) ?>"></i>
                                        <span><?= htmlspecialchars($method['label']) ?></span>
                                    </div>
                                    <span class="text-[10px] sm:text-[11px] text-stone-500 block mt-0.5"><?= htmlspecialchars($method['sub']) ?></span>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($paymentConfig['upi_enabled']): ?>
                        <div id="upiQrPanel" class="<?= ($enabledPaymentMethods[0]['code'] === 'UPI') ? '' : 'hidden' ?> p-4 rounded-2xl bg-gradient-to-br from-[#f4fbf9] to-white border-2 border-[#063c37]/25 space-y-3">
                            <div class="flex flex-col sm:flex-row items-center gap-4">
                                <div id="upiQrBoxWrap" class="bg-white p-2.5 rounded-2xl border border-[#dcc8a0] shadow-xs text-center shrink-0">
                                    <img id="upiDynamicQrImg"
                                        src="<?= htmlspecialchars($adminUploadedQrUrl ?? '') ?>"
                                        alt="Scan UPI QR Code"
                                        class="w-40 h-40 object-contain mx-auto rounded-lg">
                                    <span class="block text-[10px] font-bold uppercase tracking-wider text-[#063c37] mt-1.5">Scan with any UPI App</span>
                                </div>

                                <div class="flex-1 text-center sm:text-left space-y-2 w-full">
                                    <p class="text-xs text-stone-600">
                                        Scan using <b>GPay, PhonePe, Paytm, or BHIM</b> to pay
                                        <strong id="upiPayAmountHighlight" class="text-base text-[#8c2431]">
                                            ₹<?= number_format($forRent ? ($rent + $deposit) : $sale) ?>
                                        </strong>
                                    </p>
                                    <?php if ($paymentConfig['upi_id'] !== ''): ?>
                                        <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs">
                                            <span class="font-mono font-bold text-slate-800 truncate"><?= htmlspecialchars($paymentConfig['upi_id']) ?></span>
                                            <button type="button" onclick="copyUpiId()"
                                                class="px-2.5 py-1 rounded-lg bg-[#f4ead9] hover:bg-[#e8d6b5] text-[#7c5618] font-bold text-[11px] shrink-0">
                                                Copy UPI
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-stone-700 mb-1">UPI Transaction / UTR Ref No. (Optional)</label>
                                        <input type="text" id="upiTxnRefInput" placeholder="Enter 12-digit UTR after paying"
                                            class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-xs font-mono">
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div id="nonUpiInstructionBox" class="<?= ($enabledPaymentMethods[0]['code'] === 'UPI') ? 'hidden' : '' ?> p-3 rounded-xl bg-emerald-50/80 border border-emerald-200 text-xs text-emerald-950 flex items-center gap-2.5">
                        <i class="bi bi-shield-lock-fill text-emerald-700 text-base shrink-0"></i>
                        <span id="nonUpiInstructionText">Click below to confirm your order.</span>
                    </div>
                <?php endif; ?>
            </div>

            <p id="modalFormError" class="hidden text-xs font-semibold text-red-700 bg-red-50 border border-red-200 p-2.5 rounded-xl"></p>

            <div class="pt-3 border-t border-[#eadfc9] flex flex-col sm:flex-row items-center justify-between gap-3">
                <button type="button" onclick="closeBookingCheckoutModal()"
                    class="w-full sm:w-auto px-5 py-2.5 rounded-xl border border-stone-300 text-stone-600 font-semibold text-xs sm:text-sm hover:bg-stone-50">
                    Cancel
                </button>
                <?php if (!empty($enabledPaymentMethods)): ?>
                    <button type="button" id="confirmBookingSubmitBtn" onclick="submitModalBooking()"
                        class="w-full sm:flex-1 btn-gold rounded-xl py-3 px-6 font-bold text-xs sm:text-sm flex items-center justify-center gap-2 shadow-md">
                        <i class="bi bi-check-circle-fill"></i>
                        <span id="submitBtnLabel">Confirm Booking &amp; Proceed</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div id="bookingSuccessBody" class="hidden p-6 sm:p-8 text-center space-y-4 overflow-y-auto">
            <div class="w-16 h-16 rounded-full bg-emerald-100 text-emerald-700 grid place-items-center mx-auto text-3xl">
                <i class="bi bi-check-lg"></i>
            </div>
            <div>
                <span class="text-[11px] uppercase tracking-[0.25em] text-[#9a7027] font-bold">Order Confirmed</span>
                <h4 class="display text-2xl text-[#1b211f] mt-1">Thank You, <span id="receiptCustName"></span>!</h4>
                <p class="text-xs sm:text-sm text-stone-600 mt-1">
                    Reference ID: <strong id="receiptBookingRef" class="font-mono text-[#063c37] bg-[#f4ead9] px-2.5 py-0.5 rounded"></strong>
                </p>
            </div>
            <div class="max-w-md mx-auto p-4 rounded-2xl bg-[#fffaf0] border border-[#ead8b4] text-left text-xs sm:text-sm space-y-2">
                <div class="flex justify-between"><span class="text-stone-500">Jewellery:</span><b class="text-stone-800"><?= htmlspecialchars($title) ?></b></div>
                <div class="flex justify-between"><span class="text-stone-500">Selected Set:</span><b id="receiptSetLabel" class="text-stone-800"></b></div>
                <div id="receiptDatesRow" class="hidden flex justify-between"><span class="text-stone-500">Dates:</span><b id="receiptDatesLabel" class="text-stone-800"></b></div>
                <div id="receiptOfferRow" class="hidden flex justify-between"><span class="text-stone-500">Offer Applied:</span><b id="receiptOfferLabel" class="text-emerald-700"></b></div>
                <div class="flex justify-between"><span class="text-stone-500">Payment Option:</span><b id="receiptPayMethod" class="text-[#063c37]"></b></div>
                <div id="receiptTxnRow" class="hidden flex justify-between"><span class="text-stone-500">Payment ID:</span><b id="receiptTxnId" class="font-mono text-xs text-emerald-700"></b></div>
                <div class="flex justify-between border-t border-[#ead8b4] pt-2">
                    <span class="font-bold text-stone-700">Total Amount:</span>
                    <strong id="receiptTotalAmount" class="text-[#8c2431]"></strong>
                </div>
            </div>
            <div class="pt-2 flex flex-wrap justify-center gap-3">
                <a id="receiptWhatsappLink" href="#" target="_blank"
                    class="btn-green px-5 py-2.5 rounded-xl text-xs sm:text-sm font-semibold inline-flex items-center gap-2">
                    <i class="bi bi-whatsapp"></i> Send Details on WhatsApp
                </a>
                <button type="button" onclick="closeBookingCheckoutModal()"
                    class="px-5 py-2.5 rounded-xl border border-stone-300 text-stone-700 text-xs sm:text-sm font-semibold hover:bg-stone-50">
                    Done
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Fallback Toast Banner -->
<div id="shFallbackToast" class="hidden fixed bottom-5 right-5 z-[9999] max-w-sm px-4 py-3 rounded-xl bg-rose-700 text-white text-xs sm:text-sm font-semibold shadow-2xl border border-rose-500 flex items-center gap-2.5">
    <i class="bi bi-exclamation-circle-fill text-base shrink-0"></i>
    <span id="shFallbackToastMsg"></span>
</div>

<script>
    const galleryImages = <?= json_encode(array_values($gallery)) ?>;
    let currentGalleryIdx = 0;
    let isLoggedIn = <?= json_encode($isCustomerLoggedIn) ?>;
    let pendingBookingModeAfterLogin = null;
    let activeCheckoutLogId = 0;

    // Booked dates array (Red = Booked [Paid/Confirmed only], Green = Available)
    let bookedDatesSet = new Set(<?= json_encode($calendarInitData['booked_dates']) ?>);
    let calViewDate = new Date();
    calViewDate.setDate(1);
    let modalCalViewDate = new Date();
    modalCalViewDate.setDate(1);
    const todayIso = new Date().toISOString().split('T')[0];

    const productConfig = {
        id: <?= (int)$product['id'] ?>,
        title: <?= json_encode($title) ?>,
        sku: <?= json_encode($sku) ?>,
        mode: <?= json_encode($forRent ? 'rental' : 'sale') ?>,
        baseRent: Number(<?= json_encode($rent) ?>) || 0,
        packageDays: Math.max(1, Number(<?= json_encode($durDays) ?>) || 1),
        deposit: Number(<?= json_encode($deposit) ?>) || 0,
        salePrice: Number(<?= json_encode($sale) ?>) || 0,
        gstPercent: Number(<?= json_encode($productGstPercent) ?>) || 0,
        upiId: <?= json_encode($paymentConfig['upi_id']) ?>,
        upiName: <?= json_encode($paymentConfig['upi_name']) ?>,
        adminQrUrl: <?= json_encode($adminUploadedQrUrl ?? '') ?>,
        razorpayKeyId: <?= json_encode($paymentConfig['razorpay_key_id']) ?>
    };

    const availablePromos = <?= json_encode($applicablePromos) ?>;
    let appliedOfferState = {
        promoId: 0,
        couponCode: '',
        label: '',
        discountAmount: 0,
        offerType: '',
        giftName: '',
        userRemovedDefault: false
    };

    let selectedUnitId = 0;
    let selectedUnitLabel = <?= json_encode(!empty($physicalUnits) ? 'Auto-assign Best Available Set' : 'Standard Jewellery Set') ?>;
    let currentRentCalc = productConfig.baseRent;
    let currentTotalCalc = productConfig.mode === 'rental' ? (productConfig.baseRent + productConfig.deposit) : productConfig.salePrice;

function notifyUserToast(message) {
        const fbToast = document.getElementById('shFallbackToast');
        const fbMsg = document.getElementById('shFallbackToastMsg');
        if (fbToast && fbMsg) {
            fbMsg.textContent = message;
            fbToast.classList.remove('hidden');
            clearTimeout(window._shToastTimer);
            window._shToastTimer = setTimeout(() => {
                fbToast.classList.add('hidden');
            }, 4000);
            return;
        }
        if (typeof showToast === 'function') {
            showToast(message);
        }
    }

    // =====================================================================
    // PAGE COLLAPSIBLE AVAILABILITY CALENDAR (MULTI-SELECT FROM -> TO)
    // =====================================================================
    let calSelectionStep = 'start'; // 'start' = picking From date, 'end' = picking To date

    function formatDisplayDate(iso) {
        if (!iso) return '';
        const parts = iso.split('-');
        if (parts.length !== 3) return iso;
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return `${parts[2]} ${months[parseInt(parts[1], 10) - 1]} ${parts[0]}`;
    }

    function updatePageDateDisplayBoxes() {
        const sVal = document.getElementById('startDate')?.value || '';
        const eVal = document.getElementById('endDate')?.value || '';
        const sDisp = document.getElementById('startDateDisplay');
        const eDisp = document.getElementById('endDateDisplay');
        const sTrig = document.getElementById('startDateTrigger');
        const eTrig = document.getElementById('endDateTrigger');
        const hint = document.getElementById('calSelectionStepHint');

        if (sDisp) {
            sDisp.textContent = sVal ? formatDisplayDate(sVal) : 'Select From Date';
            sDisp.className = sVal ? 'text-[#063c37] font-bold' : 'text-stone-400 font-normal';
        }
        if (eDisp) {
            eDisp.textContent = eVal ? formatDisplayDate(eVal) : 'Select To Date';
            eDisp.className = eVal ? 'text-[#063c37] font-bold' : 'text-stone-400 font-normal';
        }
        if (sTrig && eTrig) {
            sTrig.classList.toggle('ring-2', calSelectionStep === 'start');
            sTrig.classList.toggle('ring-[#063c37]/30', calSelectionStep === 'start');
            eTrig.classList.toggle('ring-2', calSelectionStep === 'end');
            eTrig.classList.toggle('ring-[#063c37]/30', calSelectionStep === 'end');
        }
        if (hint) {
            hint.textContent = calSelectionStep === 'start' ?
                'Step 1: Tap a green From Date' :
                'Step 2: Tap a green To Date';
        }
    }

    function openAvailabilityCalendarForField(fieldType) {
        calSelectionStep = (fieldType === 'end' && document.getElementById('startDate')?.value) ? 'end' : 'start';
        const drawer = document.getElementById('availCalendarDrawer');
        const label = document.getElementById('toggleAvailCalBtnLabel');
        if (drawer && drawer.classList.contains('hidden')) {
            drawer.classList.remove('hidden');
            if (label) label.textContent = 'Hide Calendar';
        }
        updatePageDateDisplayBoxes();
        renderAvailabilityCalendar();
    }

    function toggleAvailabilityCalendar() {
        const drawer = document.getElementById('availCalendarDrawer');
        const label = document.getElementById('toggleAvailCalBtnLabel');
        if (!drawer) return;

        const isHidden = drawer.classList.contains('hidden');
        if (isHidden) {
            calSelectionStep = 'start';
            updatePageDateDisplayBoxes();
            renderAvailabilityCalendar();
            drawer.classList.remove('hidden');
            if (label) label.textContent = 'Hide Calendar';
        } else {
            drawer.classList.add('hidden');
            if (label) label.textContent = 'View Calendar';
        }
    }

    function renderCalendarInto(gridId, titleId, viewDateObj, selStart, selEnd, clickFnName) {
        const gridEl = document.getElementById(gridId);
        const titleEl = document.getElementById(titleId);
        if (!gridEl || !titleEl) return;

        const year = viewDateObj.getFullYear();
        const month = viewDateObj.getMonth();
        const monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        titleEl.textContent = `${monthNames[month]} ${year}`;

        const firstWeekday = new Date(year, month, 1).getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();

        let html = '';
        for (let i = 0; i < firstWeekday; i++) {
            html += '<div></div>';
        }

        for (let day = 1; day <= daysInMonth; day++) {
            const iso = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
            const isPast = iso < todayIso;
            const isBooked = bookedDatesSet.has(iso);
            const isSel = (selStart && iso >= selStart && iso <= (selEnd || selStart));

            if (isPast) {
                html += `<div class="sh-cal-day sh-cal-past" title="Past date">${day}</div>`;
            } else if (isBooked) {
                html += `<div onclick="notifyUserToast('Already booked on ${iso}! Please select a green date.')" class="sh-cal-day sh-cal-booked" title="Already Booked">${day}</div>`;
            } else {
                html += `<button type="button" onclick="${clickFnName}('${iso}')"
                            class="sh-cal-day sh-cal-available ${isSel ? 'sh-cal-selected' : ''}"
                            title="Available — Click to select">${day}</button>`;
            }
        }
        gridEl.innerHTML = html;
    }

    function renderAvailabilityCalendar() {
        const selStart = document.getElementById('startDate')?.value || '';
        const selEnd = document.getElementById('endDate')?.value || selStart;
        renderCalendarInto('availCalGrid', 'availCalMonthTitle', calViewDate, selStart, selEnd, 'handleCalendarDateClick');
    }

    function shiftAvailCalMonth(delta) {
        calViewDate.setMonth(calViewDate.getMonth() + delta);
        renderAvailabilityCalendar();
    }

    function rangeHasBookedDates(sIso, eIso) {
        if (!sIso || !eIso) return false;
        let cur = new Date(sIso + 'T00:00:00');
        const end = new Date(eIso + 'T00:00:00');
        while (cur <= end) {
            const iso = cur.toISOString().split('T')[0];
            if (bookedDatesSet.has(iso)) return true;
            cur.setDate(cur.getDate() + 1);
        }
        return false;
    }

    function handleCalendarDateClick(iso) {
        if (bookedDatesSet.has(iso)) {
            notifyUserToast('Already booked on this date! Please select green dates.');
            return;
        }
        if (iso < todayIso) return;
        const sInput = document.getElementById('startDate');
        const eInput = document.getElementById('endDate');
        if (!sInput || !eInput) return;

        if (calSelectionStep === 'start' || !sInput.value || iso < sInput.value) {
            // 1st click sets From Date and switches to waiting for To Date
            sInput.value = iso;
            eInput.value = '';
            calSelectionStep = 'end';
        } else {
            // 2nd click sets To Date across all green days in between
            if (rangeHasBookedDates(sInput.value, iso)) {
                notifyUserToast('Already booked! Selected range crosses a red booked date. Pick a new From Date.');
                sInput.value = iso;
                eInput.value = '';
                calSelectionStep = 'end';
            } else {
                eInput.value = iso;
                calSelectionStep = 'start';
            }
        }
        updatePageDateDisplayBoxes();
        renderAvailabilityCalendar();
    }

    // =====================================================================
    // POPUP MODAL LIVE CALENDAR (50% AVAILABILITY / 50% CALENDAR DEFAULT)
    // =====================================================================
    function renderModalAvailabilityCalendar() {
        const selStart = document.getElementById('modalStartDate')?.value || '';
        const selEnd = document.getElementById('modalEndDate')?.value || selStart;
        renderCalendarInto('modalCalGrid', 'modalCalMonthTitle', modalCalViewDate, selStart, selEnd, 'handleModalCalendarDateClick');
    }

    function shiftModalCalMonth(delta) {
        modalCalViewDate.setMonth(modalCalViewDate.getMonth() + delta);
        renderModalAvailabilityCalendar();
    }

    function handleModalCalendarDateClick(iso) {
        if (bookedDatesSet.has(iso)) {
            notifyUserToast('Already booked on this date! Please select green dates.');
            return;
        }
        if (iso < todayIso) return;
        const sInput = document.getElementById('modalStartDate');
        const eInput = document.getElementById('modalEndDate');
        if (!sInput || !eInput) return;

        if (!sInput.value || (sInput.value && eInput.value && sInput.value !== eInput.value) || iso < sInput.value) {
            sInput.value = iso;
            const defEndObj = new Date(iso + 'T00:00:00');
            defEndObj.setDate(defEndObj.getDate() + Math.max(0, productConfig.packageDays - 1));
            const defEndIso = defEndObj.toISOString().split('T')[0];
            eInput.value = !rangeHasBookedDates(iso, defEndIso) ? defEndIso : iso;
        } else {
            if (rangeHasBookedDates(sInput.value, iso)) {
                notifyUserToast('Already booked! Selected range crosses a booked date.');
                sInput.value = iso;
                eInput.value = iso;
            } else {
                eInput.value = iso;
            }
        }
        onModalDateInputChange();
    }

    function onModalDateInputChange() {
        const sInput = document.getElementById('modalStartDate');
        const eInput = document.getElementById('modalEndDate');
        const statusBox = document.getElementById('modalAvailabilityStatusBox');
        const statusTxt = document.getElementById('modalAvailabilityStatusText');

        if (sInput?.value) {
            const parts = sInput.value.split('-');
            if (parts.length === 3) {
                modalCalViewDate = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, 1);
            }
            if (eInput && eInput.value && eInput.value < sInput.value) {
                eInput.value = sInput.value;
            }
        }

        const sVal = sInput?.value || '';
        const eVal = eInput?.value || sVal;

        if (statusBox && statusTxt) {
            if (!sVal || !eVal || eVal < sVal) {
                statusBox.className = 'p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px] font-semibold flex items-center gap-2';
                statusTxt.textContent = 'Select valid Pickup and Return dates.';
            } else if (rangeHasBookedDates(sVal, eVal)) {
                statusBox.className = 'p-2.5 rounded-xl bg-red-50 border border-red-200 text-red-900 text-[11px] font-semibold flex items-center gap-2';
                statusTxt.textContent = 'Already booked on selected dates! Pick green dates.';
            } else {
                const days = Math.max(1, Math.round((new Date(eVal) - new Date(sVal)) / 86400000) + 1);
                statusBox.className = 'p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-[11px] font-semibold flex items-center gap-2';
                statusTxt.textContent = `Available (${days} ${days === 1 ? 'Day' : 'Days'} selected). Ready to reserve!`;
            }
        }

        renderModalAvailabilityCalendar();
        recalculateModalTotals();
    }

    // =====================================================================
    // OFFER & COUPON DEFAULT AUTO-APPLY + TRACKING
    // =====================================================================
    function getBaseSubtotalForCurrentMode() {
        if (productConfig.mode !== 'rental') {
            return Number(productConfig.salePrice) || 0;
        }
        const sVal = document.getElementById('modalStartDate')?.value || '';
        const eVal = document.getElementById('modalEndDate')?.value || '';
        let days = productConfig.packageDays;
        if (sVal && eVal && eVal >= sVal) {
            days = Math.max(1, Math.round((new Date(eVal) - new Date(sVal)) / 86400000) + 1);
        }
        const packages = Math.max(1, Math.ceil(days / Math.max(1, productConfig.packageDays)));
        return (Number(productConfig.baseRent) || 0) * packages;
    }

    function computeOfferSavingsLocally(promo, subtotal) {
        if (!promo) return 0;
        if (promo.applicable_to !== 'both' && promo.applicable_to !== productConfig.mode) return -1;
        if (1 < (Number(promo.min_qty) || 1)) return -1;
        if (subtotal < (Number(promo.min_order_amount) || 0)) return -1;

        if (promo.offer_type === 'complimentary_gift') return 0;
        if (promo.discount_type === 'flat') {
            return Math.min(subtotal, Math.max(0, Number(promo.discount_value) || 0));
        }
        let raw = (subtotal * Math.max(0, Number(promo.discount_value) || 0)) / 100;
        const cap = Number(promo.max_discount_cap) || 0;
        if (cap > 0 && raw > cap) raw = cap;
        return Math.min(subtotal, Math.round(raw * 100) / 100);
    }

    function renderAvailableOffersPills() {
        const wrap = document.getElementById('modalAvailableOffersWrap');
        const list = document.getElementById('modalAvailableOffersList');
        if (!wrap || !list) return;

        const modeFiltered = availablePromos.filter(p => p.applicable_to === 'both' || p.applicable_to === productConfig.mode);
        if (!modeFiltered.length) {
            wrap.classList.add('hidden');
            return;
        }

        wrap.classList.remove('hidden');
        list.innerHTML = modeFiltered.map(p => {
            const isSelected = (appliedOfferState.promoId === Number(p.id));
            const tagText = p.offer_type === 'complimentary_gift' ?
                `Free ${p.gift_name || 'Gift'}` :
                (p.discount_type === 'flat' ? `₹${p.discount_value} Off` : `${p.discount_value}% Off`);
            return `
                <button type="button" onclick="applyStoreOfferById(${Number(p.id)})"
                    class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold transition flex items-center gap-1.5 ${
                        isSelected
                            ? 'bg-[#063c37] text-[#f0d48b] border-[#063c37] shadow-2xs'
                            : 'bg-white hover:bg-[#f4ead9] text-stone-700 border-[#dec898]'
                    }">
                    <i class="bi ${isSelected ? 'bi-check-circle-fill' : 'bi-tag-fill text-[#a87925]'}"></i>
                    <span>${p.title} (${tagText})</span>
                </button>
            `;
        }).join('');
    }

    async function applyStoreOfferById(promoId, isAutoDefault = false) {
        const subtotal = getBaseSubtotalForCurrentMode();
        const fd = new FormData();
        fd.append('product_id', String(productConfig.id));
        fd.append('mode', productConfig.mode);
        fd.append('subtotal', String(subtotal));
        fd.append('qty', '1');
        fd.append('promo_id', String(promoId));

        try {
            const res = await fetch('product.php?ajax_apply_offer=1', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (data.ok) {
                appliedOfferState = {
                    promoId: Number(data.promo_id) || promoId,
                    couponCode: '',
                    label: data.applied_label || 'Offer Applied',
                    discountAmount: Number(data.discount_amount) || 0,
                    offerType: data.offer_type || '',
                    giftName: data.gift_name || '',
                    userRemovedDefault: false
                };
                const inp = document.getElementById('modalCouponInput');
                if (inp) inp.value = appliedOfferState.label;
                updateOfferFeedbackUI(data.message, true);
                renderAvailableOffersPills();
                recalculateModalTotals();
            } else if (!isAutoDefault) {
                updateOfferFeedbackUI(data.message || 'Offer not applicable.', false);
            }
        } catch (e) {}
    }

    async function applyTypedCouponCode() {
        const inp = document.getElementById('modalCouponInput');
        const code = (inp?.value || '').trim();
        if (!code) {
            updateOfferFeedbackUI('Please enter a coupon or offer code.', false);
            return;
        }
        const subtotal = getBaseSubtotalForCurrentMode();
        const fd = new FormData();
        fd.append('product_id', String(productConfig.id));
        fd.append('mode', productConfig.mode);
        fd.append('subtotal', String(subtotal));
        fd.append('qty', '1');
        fd.append('coupon_code', code);

        try {
            const res = await fetch('product.php?ajax_apply_offer=1', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (data.ok) {
                appliedOfferState = {
                    promoId: Number(data.promo_id) || 0,
                    couponCode: code.toUpperCase(),
                    label: data.applied_label || `Coupon: ${code.toUpperCase()}`,
                    discountAmount: Number(data.discount_amount) || 0,
                    offerType: data.offer_type || 'coupon',
                    giftName: data.gift_name || '',
                    userRemovedDefault: false
                };
                updateOfferFeedbackUI(data.message, true);
                renderAvailableOffersPills();
                recalculateModalTotals();
            } else {
                updateOfferFeedbackUI(data.message || 'Invalid coupon code.', false);
            }
        } catch (e) {
            updateOfferFeedbackUI('Unable to verify coupon right now.', false);
        }
    }

    function removeAppliedOffer(manualClick = false) {
        appliedOfferState = {
            promoId: 0,
            couponCode: '',
            label: '',
            discountAmount: 0,
            offerType: '',
            giftName: '',
            userRemovedDefault: manualClick
        };
        const inp = document.getElementById('modalCouponInput');
        if (inp) inp.value = '';
        document.getElementById('appliedOfferBadge')?.classList.add('hidden');
        document.getElementById('removeOfferBtn')?.classList.add('hidden');
        document.getElementById('modalOfferFeedback')?.classList.add('hidden');
        renderAvailableOffersPills();
        recalculateModalTotals();
    }

    function updateOfferFeedbackUI(msg, isSuccess) {
        const fb = document.getElementById('modalOfferFeedback');
        const badge = document.getElementById('appliedOfferBadge');
        const remBtn = document.getElementById('removeOfferBtn');
        if (fb) {
            fb.textContent = msg;
            fb.className = `text-[11px] font-semibold ${isSuccess ? 'text-emerald-700' : 'text-red-600'}`;
            fb.classList.remove('hidden');
        }
        if (isSuccess) {
            badge?.classList.remove('hidden');
            remBtn?.classList.remove('hidden');
        }
    }

    function autoApplyBestDefaultOffer() {
        renderAvailableOffersPills();
        if (appliedOfferState.userRemovedDefault) return;

        const subtotal = getBaseSubtotalForCurrentMode();
        let bestPromo = null;
        let bestSavings = -1;

        for (const p of availablePromos) {
            const sav = computeOfferSavingsLocally(p, subtotal);
            if (sav >= 0 && sav > bestSavings) {
                bestSavings = sav;
                bestPromo = p;
            }
        }

        if (bestPromo) {
            applyStoreOfferById(Number(bestPromo.id), true);
        } else {
            removeAppliedOffer(false);
        }
    }

    // =====================================================================
    // GALLERY, TABS & PHYSICAL SET SELECTION
    // =====================================================================
    function selectDetailGalleryByIndex(idx) {
        if (!galleryImages.length) return;
        currentGalleryIdx = (idx + galleryImages.length) % galleryImages.length;
        const mainImg = document.getElementById('detailImage');
        if (mainImg) mainImg.src = galleryImages[currentGalleryIdx];
        document.querySelectorAll('.detail-thumb').forEach((btn, i) => {
            btn.classList.toggle('border-[#c59638]', i === currentGalleryIdx);
            btn.classList.toggle('shadow-xs', i === currentGalleryIdx);
            btn.classList.toggle('border-[#e6d5b2]', i !== currentGalleryIdx);
            btn.classList.toggle('opacity-80', i !== currentGalleryIdx);
        });
    }

    function stepDetailGallery(delta) {
        selectDetailGalleryByIndex(currentGalleryIdx + delta);
    }

    function switchDetailTab(tabId, btnEl) {
        document.querySelectorAll('.detail-tab-panel').forEach(p => p.classList.add('hidden'));
        document.getElementById(tabId)?.classList.remove('hidden');
        document.querySelectorAll('.detail-tab-btn').forEach(b => {
            b.classList.remove('font-bold', 'text-[#1b211f]', 'border-b-2', 'border-[#c59638]', 'bg-[#f7ebd2]');
            b.classList.add('font-medium', 'text-stone-500');
        });
        btnEl.classList.remove('font-medium', 'text-stone-500');
        btnEl.classList.add('font-bold', 'text-[#1b211f]', 'border-b-2', 'border-[#c59638]', 'bg-[#f7ebd2]');
    }

    function shareProductLink() {
        if (navigator.share) {
            navigator.share({
                title: productConfig.title,
                url: window.location.href
            }).catch(() => {});
        } else {
            navigator.clipboard?.writeText(window.location.href);
            notifyUserToast('Product link copied!');
        }
    }

let isSelectedUnitDamaged = <?= (!empty($physicalUnits) && isset($readyUnitsCount) && $readyUnitsCount === 0) ? 'true' : 'false' ?>;

    function selectPhysicalSet(cardEl, unitId, unitName, unitImgUrl, isDamaged = false, condLabel = 'Damaged') {
        document.querySelectorAll('.unit-select-card').forEach(c => {
            c.classList.remove('border-[#063c37]', 'bg-[#f4fbf9]', 'ring-2', 'ring-[#063c37]/20', 'border-rose-500', 'ring-rose-500/20');
        });

        selectedUnitId = unitId;
        selectedUnitLabel = unitName;
        isSelectedUnitDamaged = Boolean(isDamaged);

        const mainImg = document.getElementById('detailImage');
        const modalThumb = document.getElementById('modalProductThumb');
        const badge = document.getElementById('detailSetOverlayBadge');
        const noteBox = document.getElementById('damagedSetNoteBox');
        const noteTxt = document.getElementById('damagedSetNoteText');

        if (unitImgUrl) {
            if (mainImg) mainImg.src = unitImgUrl;
            if (modalThumb) modalThumb.src = unitImgUrl;
        }

        if (isSelectedUnitDamaged) {
            cardEl.classList.add('border-rose-500', 'ring-2', 'ring-rose-500/20');
            if (badge) {
                badge.textContent = `${unitName} (${condLabel} — Unavailable)`;
                badge.className = 'absolute bottom-3 left-3 px-3 py-1 rounded-full bg-rose-800/95 text-white border border-rose-400 text-xs font-semibold shadow-md';
                badge.classList.remove('hidden');
            }
            if (noteBox && noteTxt) {
                noteTxt.innerHTML = `<strong>Note:</strong> In this rental set, <b>${unitName}</b> is marked as <b>${condLabel}</b> and cannot be rented or purchased. Please select a <b>Clean &amp; Ready</b> set to continue.`;
                noteBox.classList.remove('hidden');
            }
            notifyUserToast(`Note: ${unitName} is ${condLabel} and cannot be booked or purchased.`);
        } else {
            cardEl.classList.add('border-[#063c37]', 'bg-[#f4fbf9]', 'ring-2', 'ring-[#063c37]/20');
            if (badge) {
                badge.textContent = `Selected: ${unitName}`;
                badge.className = 'absolute bottom-3 left-3 px-3 py-1 rounded-full bg-[#063c37]/95 text-[#f0d48b] border border-[#c59638]/70 text-xs font-semibold shadow-md';
                badge.classList.remove('hidden');
            }
            if (noteBox) {
                noteBox.classList.add('hidden');
            }
        }
    }

 async function addCurrentProductToCart(defaultMode) {
        if (isSelectedUnitDamaged) {
            notifyUserToast(`Note: ${selectedUnitLabel} is damaged and cannot be added to cart or purchased. Please select a Clean & Ready set.`);
            document.getElementById('damagedSetNoteBox')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        const sDate = document.getElementById('startDate')?.value || '';
        const eDate = document.getElementById('endDate')?.value || '';
        const fd = new FormData();
        fd.append('product_id', String(productConfig.id));
        fd.append('mode', defaultMode || productConfig.mode);
        fd.append('unit_id', String(selectedUnitId));
        fd.append('unit_label', selectedUnitLabel);
        fd.append('start_date', sDate);
        fd.append('end_date', eDate);
        fd.append('quantity', '1');

        try {
            const res = await fetch('product.php?ajax_add_cart=1', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (data.ok) {
                document.querySelectorAll('.cart-count-badge, #headerCartCount').forEach(el => {
                    el.textContent = data.cart_count;
                    el.classList.remove('hidden');
                });
                notifyUserToast('Added to Cart! Opening your bag...');
                setTimeout(() => {
                    window.location.href = 'cart.php';
                }, 550);
            }
        } catch (err) {
            window.location.href = 'cart.php';
        }
    }

 function handleBookNowClick(modeOverride) {
        if (isSelectedUnitDamaged) {
            notifyUserToast(`Note: ${selectedUnitLabel} is damaged and cannot be booked or purchased. Please select a Clean & Ready set.`);
            document.getElementById('damagedSetNoteBox')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        const targetMode = (modeOverride === 'sale' || modeOverride === 'rental') ? modeOverride : productConfig.mode;
        productConfig.mode = targetMode;

        if (!isLoggedIn) {
            pendingBookingModeAfterLogin = targetMode;
            if (typeof openAuthModal === 'function') {
                openAuthModal('login');
            } else {
                document.getElementById('authModal')?.classList.remove('hidden');
            }
            return;
        }
        openBookingCheckoutModal();
    }

    (function hookAuthFetchForSeamlessBooking() {
        const origFetch = window.fetch;
        window.fetch = async function(resource, init) {
            const response = await origFetch.apply(this, arguments);
            try {
                const url = typeof resource === 'string' ? resource : (resource?.url || '');
                if (url.includes('auth_action.php')) {
                    const data = await response.clone().json();
                    if (data && data.ok) {
                        isLoggedIn = true;
                        if (pendingBookingModeAfterLogin) {
                            const modeToOpen = pendingBookingModeAfterLogin;
                            pendingBookingModeAfterLogin = null;
                            if (data.customer) {
                                if (data.customer.name) document.getElementById('custNameInput').value = data.customer.name;
                                if (data.customer.phone) document.getElementById('custPhoneInput').value = data.customer.phone;
                                if (data.customer.email) document.getElementById('custEmailInput').value = data.customer.email;
                            }
                            setTimeout(() => {
                                document.getElementById('authModal')?.classList.add('hidden');
                                productConfig.mode = modeToOpen;
                                openBookingCheckoutModal();
                            }, 550);
                        }
                    }
                }
            } catch (e) {}
            return response;
        };
    })();

    function updateDynamicUpiQr() {
        const qrWrapEl = document.getElementById('upiQrBoxWrap');
        const qrImgEl = document.getElementById('upiDynamicQrImg');
        const amtTextEl = document.getElementById('upiPayAmountHighlight');
        if (amtTextEl) amtTextEl.textContent = `₹${currentTotalCalc.toLocaleString('en-IN')}`;
        if (!qrImgEl) return;

        if (productConfig.upiId) {
            const upiUri = `upi://pay?pa=${encodeURIComponent(productConfig.upiId)}&pn=${encodeURIComponent(productConfig.upiName)}&am=${currentTotalCalc.toFixed(2)}&cu=INR&tn=${encodeURIComponent(productConfig.sku)}`;
            qrImgEl.src = `https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=6&data=${encodeURIComponent(upiUri)}`;
            qrWrapEl?.classList.remove('hidden');
        } else if (productConfig.adminQrUrl) {
            qrImgEl.src = productConfig.adminQrUrl;
            qrWrapEl?.classList.remove('hidden');
        } else {
            qrWrapEl?.classList.add('hidden');
        }
    }

    function copyUpiId() {
        if (!productConfig.upiId) return;
        navigator.clipboard?.writeText(productConfig.upiId);
        notifyUserToast('UPI ID copied: ' + productConfig.upiId);
    }

    function openBookingCheckoutModal() {
        const modal = document.getElementById('bookingCheckoutModal');
        if (!modal) return;

        document.getElementById('bookingFormBody').classList.remove('hidden');
        document.getElementById('bookingSuccessBody').classList.add('hidden');
        document.getElementById('modalFormError').classList.add('hidden');
        document.getElementById('modalSelectedSetText').textContent = `Set: ${selectedUnitLabel}`;

        const headerTitle = document.getElementById('modalHeaderTitle');
        const modeBadge = document.getElementById('modalModeBadge');
        const datesSec = document.getElementById('modalRentalDatesSection');
        const rentalBreakdown = document.getElementById('modalRentalBreakdown');
        const saleBreakdown = document.getElementById('modalSaleBreakdown');

        if (productConfig.mode === 'rental') {
            headerTitle.textContent = 'Booking Details & Payment';
            modeBadge.textContent = 'Rental';
            datesSec?.classList.remove('hidden');
            rentalBreakdown.classList.remove('hidden');
            saleBreakdown.classList.add('hidden');

            const pageStart = document.getElementById('startDate')?.value || '';
            const pageEnd = document.getElementById('endDate')?.value || '';
            const mStart = document.getElementById('modalStartDate');
            const mEnd = document.getElementById('modalEndDate');

            if (mStart && mEnd) {
                if (pageStart) {
                    mStart.value = pageStart;
                    mEnd.value = (pageEnd && pageEnd >= pageStart) ? pageEnd : pageStart;
                } else {
                    if (!mStart.value) mStart.value = new Date(Date.now() + 86400000).toISOString().split('T')[0];
                    if (!mEnd.value || mEnd.value < mStart.value) {
                        const startObj = new Date(mStart.value + 'T00:00:00');
                        startObj.setDate(startObj.getDate() + Math.max(0, productConfig.packageDays - 1));
                        mEnd.value = startObj.toISOString().split('T')[0];
                    }
                }
            }
            onModalDateInputChange();
        } else {
            headerTitle.textContent = 'Order Details & Payment';
            modeBadge.textContent = 'Purchase';
            datesSec?.classList.add('hidden');
            rentalBreakdown.classList.add('hidden');
            saleBreakdown.classList.remove('hidden');
        }

        // Auto-apply best default offer/coupon & compute totals
        autoApplyBestDefaultOffer();
        recalculateModalTotals();

        const checkedPay = document.querySelector('input[name="modalPaymentMethod"]:checked');
        if (checkedPay) handlePaymentMethodSwitch(checkedPay);

        const existingPin = (document.getElementById('custPincodeInput')?.value || '').replace(/\D/g, '');
        if (existingPin.length === 6) {
            validateShippingPincode();
        } else {
            isPincodeVerified = false;
            currentShippingCalc = 0;
            setCheckoutSubmitAvailability(false);
            document.getElementById('modalShippingStateLabel').textContent = 'Enter Pincode';
            document.getElementById('modalShippingAmountText').textContent = '₹0';
            document.getElementById('pincodeStatusHint').textContent = 'Enter 6-digit pincode';
            document.getElementById('pincodeStatusHint').className = 'block text-[11px] mt-1 text-stone-500';
        }
        modal.classList.remove('hidden');

        const trackFd = new FormData();
        trackFd.append('action_type', 'checkout_started');
        trackFd.append('product_id', String(productConfig.id));
        trackFd.append('product_title', productConfig.title);
        trackFd.append('mode', productConfig.mode);
        trackFd.append('quantity', '1');
        trackFd.append('amount', String(currentTotalCalc));
        trackFd.append('checkout_status', 'not_paid_yet');
        trackFd.append('details', `Opened Express Checkout (${productConfig.mode === 'rental' ? 'Rental' : 'Selling'}) for ${selectedUnitLabel} (Payable: ₹${currentTotalCalc})`);
        fetch('includes/activity_tracker.php', {
                method: 'POST',
                body: trackFd
            })
            .then(r => r.json())
            .then(d => {
                if (d.log_id) activeCheckoutLogId = d.log_id;
            })
            .catch(() => {});
        document.body.style.overflow = 'hidden';
    }

    function closeBookingCheckoutModal() {
        const successVisible = !document.getElementById('bookingSuccessBody')?.classList.contains('hidden');
        if (activeCheckoutLogId > 0 && !successVisible) {
            const abFd = new FormData();
            abFd.append('action_type', 'checkout_abandoned');
            abFd.append('activity_log_id', String(activeCheckoutLogId));
            navigator.sendBeacon('includes/activity_tracker.php', abFd);
            activeCheckoutLogId = 0;
        }
        document.getElementById('bookingCheckoutModal')?.classList.add('hidden');
        document.body.style.overflow = '';
    }

    let currentShippingCalc = 0;
    let isPincodeVerified = false;
    let verifiedPincodeValue = '';

    function setCheckoutSubmitAvailability(enabled) {
        const btn = document.getElementById('confirmBookingSubmitBtn');
        if (!btn) return;
        btn.disabled = !enabled;
        btn.classList.toggle('opacity-50', !enabled);
        btn.classList.toggle('cursor-not-allowed', !enabled);
        btn.classList.toggle('pointer-events-none', !enabled);
    }

    function onPincodeInputChange(val) {
        const clean = val.replace(/\D/g, '').slice(0, 6);
        document.getElementById('custPincodeInput').value = clean;
        isPincodeVerified = false;
        setCheckoutSubmitAvailability(false);

        if (clean.length === 6) {
            validateShippingPincode();
        } else {
            currentShippingCalc = 0;
            document.getElementById('modalShippingStateLabel').textContent = 'Enter Pincode';
            document.getElementById('modalShippingAmountText').textContent = '₹0';
            document.getElementById('pincodeStatusHint').textContent = 'Enter 6-digit pincode';
            document.getElementById('pincodeStatusHint').className = 'block text-[11px] mt-1 text-stone-500';
            recalculateModalTotals();
        }
    }

    async function validateShippingPincode() {
        const pinInput = document.getElementById('custPincodeInput');
        const hintEl = document.getElementById('pincodeStatusHint');
        const pin = (pinInput?.value || '').replace(/\D/g, '');

        if (!/^[1-9][0-9]{5}$/.test(pin)) {
            isPincodeVerified = false;
            currentShippingCalc = 0;
            setCheckoutSubmitAvailability(false);
            hintEl.textContent = 'Invalid 6-digit Indian pincode.';
            hintEl.className = 'block text-[11px] mt-1 font-semibold text-red-600';
            recalculateModalTotals();
            return false;
        }

        hintEl.textContent = 'Checking delivery availability...';
        hintEl.className = 'block text-[11px] mt-1 text-stone-500';

        const fd = new FormData();
        fd.append('pincode', pin);
        fd.append('mode', productConfig.mode);
        const res = await fetch('product.php?ajax_shipping=1', {
            method: 'POST',
            body: fd
        });
        const data = await res.json();

        if (!data.ok) {
            isPincodeVerified = false;
            currentShippingCalc = 0;
            setCheckoutSubmitAvailability(false);
            hintEl.textContent = data.message || 'Not deliverable to this pincode';
            hintEl.className = 'block text-[11px] mt-1 font-semibold text-red-600';
            document.getElementById('modalShippingStateLabel').textContent = 'Not Serviceable';
            document.getElementById('modalShippingAmountText').textContent = 'Unavailable';
            recalculateModalTotals();
            return false;
        }

        isPincodeVerified = true;
        verifiedPincodeValue = data.pincode;
        currentShippingCalc = Number(data.shipping_charge) || 0;
        setCheckoutSubmitAvailability(true);

        hintEl.textContent = data.message || 'Available';
        hintEl.className = 'block text-[11px] mt-1 font-semibold text-emerald-700';
        document.getElementById('modalShippingStateLabel').textContent = `${data.state} - ${data.pincode}`;
        document.getElementById('modalShippingAmountText').textContent =
            currentShippingCalc > 0 ? `₹${currentShippingCalc.toLocaleString('en-IN')}` : 'FREE (₹0)';

        recalculateModalTotals();
        return true;
    }

    function recalculateModalTotals() {
        const subtotal = getBaseSubtotalForCurrentMode();

        // Dynamically recompute discount if a store promo is selected
        if (appliedOfferState.promoId > 0) {
            const pObj = availablePromos.find(p => Number(p.id) === appliedOfferState.promoId);
            const recomputed = computeOfferSavingsLocally(pObj, subtotal);
            if (recomputed >= 0) {
                appliedOfferState.discountAmount = recomputed;
            } else {
                appliedOfferState.discountAmount = 0;
            }
        }

        const discAmt = Math.min(subtotal, Math.max(0, Number(appliedOfferState.discountAmount) || 0));
        const discRow = document.getElementById('modalDiscountBreakdownRow');
        if (discRow) {
            if (appliedOfferState.label && (discAmt > 0 || appliedOfferState.offerType === 'complimentary_gift')) {
                document.getElementById('modalDiscountLabelText').textContent = appliedOfferState.label;
                document.getElementById('modalDiscountAmountText').textContent =
                    appliedOfferState.offerType === 'complimentary_gift' ? 'FREE GIFT' : `-₹${discAmt.toLocaleString('en-IN')}`;
                discRow.classList.remove('hidden');
            } else {
                discRow.classList.add('hidden');
            }
        }

        const taxableAmt = Math.max(0, subtotal - discAmt);
        const gstPct = Math.max(0, Number(productConfig.gstPercent) || 0);
        const gstAmt = Math.round(((taxableAmt * gstPct) / 100) * 100) / 100;

        const gstRow = document.getElementById('modalGstBreakdownRow');
        if (gstRow) {
            if (gstPct > 0) {
                document.getElementById('modalGstPercentLabel').textContent = String(gstPct);
                document.getElementById('modalGstAmountText').textContent = `₹${gstAmt.toLocaleString('en-IN', { minimumFractionDigits: gstAmt % 1 === 0 ? 0 : 2, maximumFractionDigits: 2 })}`;
                gstRow.classList.remove('hidden');
            } else {
                gstRow.classList.add('hidden');
            }
        }

        if (productConfig.mode !== 'rental') {
            currentRentCalc = 0;
            currentTotalCalc = Math.max(0, taxableAmt + gstAmt + currentShippingCalc);
            document.getElementById('modalGrandTotalText').textContent = `₹${currentTotalCalc.toLocaleString('en-IN', { minimumFractionDigits: currentTotalCalc % 1 === 0 ? 0 : 2, maximumFractionDigits: 2 })}`;
            updateDynamicUpiQr();
            const checkedPay = document.querySelector('input[name="modalPaymentMethod"]:checked');
            if (checkedPay && checkedPay.value === 'RAZORPAY') {
                const btnLabel = document.getElementById('submitBtnLabel');
                if (btnLabel) btnLabel.textContent = `Pay ₹${currentTotalCalc.toLocaleString('en-IN')} with Razorpay`;
            }
            return;
        }

        const sVal = document.getElementById('modalStartDate')?.value || '';
        const eVal = document.getElementById('modalEndDate')?.value || '';
        let days = productConfig.packageDays;
        if (sVal && eVal && eVal >= sVal) {
            days = Math.max(1, Math.round((new Date(eVal) - new Date(sVal)) / 86400000) + 1);
        }
        currentRentCalc = subtotal;
        currentTotalCalc = Math.max(0, taxableAmt + gstAmt + (Number(productConfig.deposit) || 0) + currentShippingCalc);

        document.getElementById('modalDurationSummary').textContent = `${days} ${days === 1 ? 'Day' : 'Days'}`;
        document.getElementById('modalRentAmountText').textContent = `₹${currentRentCalc.toLocaleString('en-IN')}`;
        document.getElementById('modalGrandTotalText').textContent = `₹${currentTotalCalc.toLocaleString('en-IN')}`;
        updateDynamicUpiQr();

        const checkedPay = document.querySelector('input[name="modalPaymentMethod"]:checked');
        if (checkedPay && checkedPay.value === 'RAZORPAY') {
            const btnLabel = document.getElementById('submitBtnLabel');
            if (btnLabel) btnLabel.textContent = `Pay ₹${currentTotalCalc.toLocaleString('en-IN')} with Razorpay`;
        }
    }

    function handlePaymentMethodSwitch(radioEl) {
        document.querySelectorAll('.pay-option-card').forEach(card => {
            card.classList.remove('border-2', 'border-[#063c37]', 'bg-[#f4fbf9]');
            card.classList.add('border', 'border-[#eadfc9]', 'bg-white');
        });
        const selectedCard = radioEl.closest('.pay-option-card');
        if (selectedCard) {
            selectedCard.classList.remove('border', 'border-[#eadfc9]', 'bg-white');
            selectedCard.classList.add('border-2', 'border-[#063c37]', 'bg-[#f4fbf9]');
        }

        const upiPanel = document.getElementById('upiQrPanel');
        const nonUpiBox = document.getElementById('nonUpiInstructionBox');
        const nonUpiText = document.getElementById('nonUpiInstructionText');
        const btnLabel = document.getElementById('submitBtnLabel');
        const val = radioEl.value;

        if (val === 'UPI') {
            upiPanel?.classList.remove('hidden');
            nonUpiBox?.classList.add('hidden');
            if (btnLabel) btnLabel.textContent = 'Confirm Order & Proceed';
            updateDynamicUpiQr();
        } else if (val === 'RAZORPAY') {
            upiPanel?.classList.add('hidden');
            nonUpiBox?.classList.remove('hidden');
            if (nonUpiText) nonUpiText.textContent = 'Click below to open Razorpay payment gateway. Your order confirms automatically on payment.';
            if (btnLabel) btnLabel.textContent = `Pay ₹${currentTotalCalc.toLocaleString('en-IN')} with Razorpay`;
        } else {
            upiPanel?.classList.add('hidden');
            nonUpiBox?.classList.remove('hidden');
            if (nonUpiText) nonUpiText.textContent = 'Pay via Cash or UPI at the time of doorstep delivery or studio pickup in Bengaluru.';
            if (btnLabel) btnLabel.textContent = 'Confirm COD Order';
        }
    }

    function setSubmitButtonState(disabled, text) {
        const btn = document.getElementById('confirmBookingSubmitBtn');
        if (!btn) return;
        btn.disabled = disabled;
        btn.innerHTML = `<i class="bi bi-check-circle-fill"></i><span id="submitBtnLabel">${text}</span>`;
    }

    async function submitModalBooking() {
        recalculateModalTotals();
        const name = document.getElementById('custNameInput').value.trim();
        const phone = document.getElementById('custPhoneInput').value.trim();
        const email = document.getElementById('custEmailInput').value.trim();
        const address = document.getElementById('custAddressInput').value.trim();
        const payEl = document.querySelector('input[name="modalPaymentMethod"]:checked');
        const payMode = payEl ? payEl.value : '';
        const errBox = document.getElementById('modalFormError');
        errBox.classList.add('hidden');

        if (!payMode) {
            errBox.textContent = 'Please select a payment option.';
            errBox.classList.remove('hidden');
            return;
        }
        if (!name || !phone) {
            errBox.textContent = 'Please verify your Full Name and Mobile Number.';
            errBox.classList.remove('hidden');
            return;
        }
        const pinOk = isPincodeVerified || await validateShippingPincode();
        if (!pinOk) {
            errBox.textContent = 'Please enter a valid 6-digit delivery pincode to calculate state shipping charges.';
            errBox.classList.remove('hidden');
            return;
        }
        if (!address) {
            errBox.textContent = 'Please enter your complete delivery address.';
            errBox.classList.remove('hidden');
            return;
        }

        let sDate = '',
            eDate = '';
        if (productConfig.mode === 'rental') {
            sDate = document.getElementById('modalStartDate').value;
            eDate = document.getElementById('modalEndDate').value;
            if (!sDate || !eDate || eDate < sDate) {
                errBox.textContent = 'Please select valid Pickup and Return dates.';
                errBox.classList.remove('hidden');
                return;
            }
            if (rangeHasBookedDates(sDate, eDate)) {
                notifyUserToast('Already booked! Selected range includes unavailable dates.');
                errBox.textContent = 'Already booked! Selected range includes booked dates. Pick green available dates on the calendar.';
                errBox.classList.remove('hidden');
                return;
            }
        }

        if (payMode === 'RAZORPAY') {
            await launchRazorpayCheckout({
                name,
                phone,
                email,
                address,
                sDate,
                eDate
            });
            return;
        }

        const upiRef = document.getElementById('upiTxnRefInput')?.value.trim() || '';
        await finalizeBookingInDatabase({
            name,
            phone,
            email,
            address,
            sDate,
            eDate,
            payMode,
            paymentTxnRef: upiRef,
            razorpayOrderId: ''
        });
    }

    async function launchRazorpayCheckout(details) {
        const errBox = document.getElementById('modalFormError');
        recalculateModalTotals();
        if (typeof Razorpay === 'undefined') {
            errBox.textContent = 'Razorpay SDK failed to load. Please check your internet connection.';
            errBox.classList.remove('hidden');
            return;
        }
        setSubmitButtonState(true, 'Opening Razorpay...');
        try {
            const orderFd = new FormData();
            orderFd.append('total_amount', String(currentTotalCalc));
            const orderRes = await fetch('product.php?ajax_razorpay_order=1', {
                method: 'POST',
                body: orderFd
            });
            const orderData = await orderRes.json();

            if (!orderData.ok || !orderData.key_id) {
                errBox.textContent = orderData.message || 'Razorpay is not configured in Admin Panel.';
                errBox.classList.remove('hidden');
                setSubmitButtonState(false, `Pay ₹${currentTotalCalc.toLocaleString('en-IN')} with Razorpay`);
                return;
            }

            const rzpOptions = {
                key: orderData.key_id,
                amount: orderData.amount_paise,
                currency: 'INR',
                name: 'SH ORNATE',
                description: `${productConfig.title} (${productConfig.sku})`,
                prefill: {
                    name: details.name,
                    email: details.email,
                    contact: details.phone
                },
                theme: {
                    color: '#063c37'
                },
                handler: async function(response) {
                    await finalizeBookingInDatabase({
                        ...details,
                        payMode: 'RAZORPAY',
                        paymentTxnRef: response.razorpay_payment_id || '',
                        razorpayOrderId: response.razorpay_order_id || ''
                    });
                },
                modal: {
                    ondismiss: function() {
                        setSubmitButtonState(false, `Pay ₹${currentTotalCalc.toLocaleString('en-IN')} with Razorpay`);
                    }
                }
            };
            if (orderData.order_id) rzpOptions.order_id = orderData.order_id;
            new Razorpay(rzpOptions).open();
        } catch (err) {
            setSubmitButtonState(false, `Pay ₹${currentTotalCalc.toLocaleString('en-IN')} with Razorpay`);
            errBox.textContent = 'Unable to initialize Razorpay. Please try again.';
            errBox.classList.remove('hidden');
        }
    }

    async function finalizeBookingInDatabase({
        name,
        phone,
        email,
        address,
        sDate,
        eDate,
        payMode,
        paymentTxnRef,
        razorpayOrderId
    }) {
        const errBox = document.getElementById('modalFormError');
        recalculateModalTotals();
        setSubmitButtonState(true, 'Confirming Order...');

        const finalRent = Number(currentRentCalc) || 0;
        const finalDeposit = productConfig.mode === 'rental' ? (Number(productConfig.deposit) || 0) : 0;
        const finalTotal = Number(currentTotalCalc) || 0;

        const fd = new FormData();
        fd.append('product_id', String(productConfig.id));
        fd.append('booking_mode', productConfig.mode);
        fd.append('unit_id', String(selectedUnitId));
        fd.append('unit_label', selectedUnitLabel);
        fd.append('customer_name', name);
        fd.append('customer_phone', phone);
        fd.append('customer_email', email);
        fd.append('delivery_address', address);
        fd.append('delivery_pincode', verifiedPincodeValue);
        fd.append('shipping_charge', currentShippingCalc.toFixed(2));
        fd.append('start_date', sDate);
        fd.append('end_date', eDate);
        fd.append('payment_method', payMode);
        fd.append('payment_txn_ref', paymentTxnRef);
        fd.append('razorpay_order_id', razorpayOrderId);
        fd.append('applied_promo_id', String(appliedOfferState.promoId || 0));
        fd.append('applied_coupon_code', appliedOfferState.couponCode || '');
        fd.append('rent_amount', finalRent.toFixed(2));
        fd.append('deposit_amount', finalDeposit.toFixed(2));
        fd.append('total_amount', finalTotal.toFixed(2));
        fd.append('activity_log_id', String(activeCheckoutLogId));

        try {
            const res = await fetch('product.php?ajax_book=1', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (data.require_login) {
                closeBookingCheckoutModal();
                if (typeof openAuthModal === 'function') openAuthModal('login');
                return;
            }
            if (!data.ok) {
                errBox.textContent = data.message || 'Unable to process order.';
                errBox.classList.remove('hidden');
            } else {
                activeCheckoutLogId = 0;

                if (Array.isArray(data.booked_dates)) {
                    bookedDatesSet = new Set(data.booked_dates);
                    renderModalAvailabilityCalendar();
                    if (!document.getElementById('availCalendarDrawer')?.classList.contains('hidden')) {
                        renderAvailabilityCalendar();
                    }
                }

                const confirmedTotal = Number(data.total_amount ?? finalTotal) || finalTotal;
                document.getElementById('receiptCustName').textContent = name;
                document.getElementById('receiptBookingRef').textContent = data.booking_ref;
                document.getElementById('receiptSetLabel').textContent = selectedUnitLabel;
                document.getElementById('receiptPayMethod').textContent = payMode;
                document.getElementById('receiptTotalAmount').textContent = `₹${confirmedTotal.toLocaleString('en-IN')}`;

                const offerRow = document.getElementById('receiptOfferRow');
                if (offerRow && data.applied_offer) {
                    const discVal = Number(data.discount_amount) || 0;
                    document.getElementById('receiptOfferLabel').textContent = discVal > 0 ?
                        `${data.applied_offer} (-₹${discVal.toLocaleString('en-IN')})` :
                        data.applied_offer;
                    offerRow.classList.remove('hidden');
                }
                const txnRow = document.getElementById('receiptTxnRow');
                if (txnRow && paymentTxnRef) {
                    document.getElementById('receiptTxnId').textContent = paymentTxnRef;
                    txnRow.classList.remove('hidden');
                }
                const datesRow = document.getElementById('receiptDatesRow');
                if (datesRow && sDate && eDate) {
                    document.getElementById('receiptDatesLabel').textContent = `${sDate} to ${eDate}`;
                    datesRow.classList.remove('hidden');
                }

                const waText = encodeURIComponent(
                    `Hi SH ORNATE! My ${productConfig.mode} order is confirmed.\n` +
                    `Ref: ${data.booking_ref}\nItem: ${productConfig.title} (${productConfig.sku})\n` +
                    (data.applied_offer ? `Offer: ${data.applied_offer}\n` : '') +
                    `Payment: ${payMode}\nTotal: ₹${confirmedTotal.toLocaleString('en-IN')}`
                );
                document.getElementById('receiptWhatsappLink').href = `https://wa.me/919999999999?text=${waText}`;
                document.getElementById('bookingFormBody').classList.add('hidden');
                document.getElementById('bookingSuccessBody').classList.remove('hidden');
            }
        } catch (e) {
            errBox.textContent = 'Network error while saving order.';
            errBox.classList.remove('hidden');
        } finally {
            setSubmitButtonState(false, 'Confirm Order & Proceed');
        }
    }
    async function bookFromAvailabilitySection(productId) {
        const s = document.getElementById('startDate')?.value || '';
        const e = document.getElementById('endDate')?.value || '';
        const box = document.getElementById('availResult');

        if (!s || !e || e < s) {
            notifyUserToast('Please select valid From and To dates on the calendar first.');
            const drawer = document.getElementById('availCalendarDrawer');
            const label = document.getElementById('toggleAvailCalBtnLabel');
            if (drawer && drawer.classList.contains('hidden')) {
                renderAvailabilityCalendar();
                drawer.classList.remove('hidden');
                if (label) label.textContent = 'Hide Calendar';
            }
            return;
        }

        if (rangeHasBookedDates(s, e)) {
            notifyUserToast('Already booked! The chosen dates are unavailable. Please select green dates.');
            if (box) {
                box.textContent = 'Already booked on the selected dates. Pick green available dates on the calendar.';
                box.className = 'text-xs font-semibold p-2.5 rounded-xl bg-red-50 text-red-900 border border-red-200';
                box.classList.remove('hidden');
            }
            return;
        }

        // Verify live availability against database before opening checkout modal
        const fd = new FormData();
        fd.append('product_id', productId);
        fd.append('start_date', s);
        fd.append('end_date', e);

        try {
            const res = await fetch('product.php?ajax_check=1', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (Array.isArray(data.booked_dates)) {
                bookedDatesSet = new Set(data.booked_dates);
                if (!document.getElementById('availCalendarDrawer')?.classList.contains('hidden')) {
                    renderAvailabilityCalendar();
                }
            }
            if (!data.available) {
                notifyUserToast(data.toast || 'Already booked! The chosen dates are unavailable.');
                if (box) {
                    box.textContent = data.message;
                    box.className = 'text-xs font-semibold p-2.5 rounded-xl bg-red-50 text-red-900 border border-red-200';
                    box.classList.remove('hidden');
                }
                return;
            }
            if (box) box.classList.add('hidden');
        } catch (err) {}

        // Open Express Checkout popup with the exact selected From & To dates pre-selected
        handleBookNowClick('rental');
    }
    async function checkLiveAvailability(productId) {
        const s = document.getElementById('startDate').value;
        const e = document.getElementById('endDate').value;
        const box = document.getElementById('availResult');
        if (!s || !e || e < s) {
            notifyUserToast('Please select valid start and end dates.');
            return;
        }
        const fd = new FormData();
        fd.append('product_id', productId);
        fd.append('start_date', s);
        fd.append('end_date', e);
        const res = await fetch('product.php?ajax_check=1', {
            method: 'POST',
            body: fd
        });
        const data = await res.json();
        if (Array.isArray(data.booked_dates)) {
            bookedDatesSet = new Set(data.booked_dates);
            if (!document.getElementById('availCalendarDrawer')?.classList.contains('hidden')) {
                renderAvailabilityCalendar();
            }
        }
        if (!data.available) {
            notifyUserToast(data.toast || 'Already booked! The chosen dates are unavailable.');
        }
        box.textContent = data.message;
        box.className = 'text-xs font-semibold p-2.5 rounded-xl ' +
            (data.available ? 'bg-emerald-50 text-emerald-900 border border-emerald-200' : 'bg-red-50 text-red-900 border border-red-200');
        box.classList.remove('hidden');
    }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>