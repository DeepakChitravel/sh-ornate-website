<?php
// C:\xampp\htdocs\sh-ornate-website\includes\header.php
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =========================================================================
// VERIFIED PURCHASE & REVIEW VALIDATION HELPERS (GLOBAL FOR ALL PAGES)
// =========================================================================
if (!function_exists('shEnsureReviewsTable')) {
    function shEnsureReviewsTable(PDO $pdo): void {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `product_reviews` (
                    `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                    `product_id` INT(11) UNSIGNED NOT NULL,
                    `customer_id` INT(11) UNSIGNED NOT NULL,
                    `order_id` INT(11) UNSIGNED DEFAULT NULL,
                    `order_type` ENUM('sale', 'rental') NOT NULL DEFAULT 'sale',
                    `customer_name` VARCHAR(150) NOT NULL,
                    `rating` TINYINT(1) UNSIGNED NOT NULL DEFAULT 5,
                    `review_title` VARCHAR(200) DEFAULT NULL,
                    `review_text` TEXT DEFAULT NULL,
                    `verified_purchase` TINYINT(1) NOT NULL DEFAULT 1,
                    `status` ENUM('approved', 'pending', 'rejected') NOT NULL DEFAULT 'approved',
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_customer_product_order` (`customer_id`, `product_id`, `order_id`),
                    KEY `idx_product_status` (`product_id`, `status`),
                    KEY `idx_customer_id` (`customer_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (Throwable $e) {}
    }
}

if (!function_exists('shGetCustomerPurchasedItems')) {
    /**
     * Fetches ONLY orders & rentals where Admin has confirmed the order AND marked payment as 'paid'.
     */
    function shGetCustomerPurchasedItems(PDO $pdo, int $customerId): array {
        if ($customerId <= 0) return [];
        shEnsureReviewsTable($pdo);

        $purchased = [];

        // Allowed confirmed/completed statuses & paid payment status
        $validStatuses = "('confirmed', 'completed', 'delivered', 'shipped', 'dispatched', 'active', 'picked_up', 'returned')";
        $validPayments = "('paid', 'completed', 'captured', 'success')";

        // 1. Sales Orders (`sales_orders` + `sales_order_items`) — ONLY Paid & Confirmed
        try {
            $sqlSales = "
                SELECT
                    o.id AS order_id,
                    COALESCE(NULLIF(o.order_number, ''), CONCAT('ORD-', o.id)) AS order_ref,
                    'sale' AS order_type,
                    o.order_status AS order_status,
                    o.payment_status AS payment_status,
                    o.created_at AS ordered_at,
                    NULL AS start_date,
                    NULL AS end_date,
                    0.00 AS security_deposit,
                    i.product_id,
                    COALESCE(i.quantity, 1) AS quantity,
                    COALESCE(i.unit_price, i.total_price, 0.00) AS item_price,
                    COALESCE(NULLIF(p.title, ''), CONCAT('Product #', i.product_id)) AS product_title,
                    COALESCE(
                        NULLIF(p.image_url, ''),
                        (SELECT pi.image_path FROM `product_images` pi
                         WHERE pi.product_id = i.product_id
                         ORDER BY pi.is_primary DESC, pi.id ASC LIMIT 1),
                        ''
                    ) AS product_image,
                    r.id AS review_id,
                    r.rating AS review_rating,
                    r.review_title AS review_title,
                    r.review_text AS review_text
                FROM `sales_orders` o
                INNER JOIN `sales_order_items` i ON i.sales_order_id = o.id
                LEFT JOIN `products` p ON p.id = i.product_id
                LEFT JOIN `product_reviews` r
                    ON r.product_id = i.product_id
                   AND r.customer_id = o.customer_id
                   AND r.order_type = 'sale'
                   AND r.order_id = o.id
                WHERE o.customer_id = :cid
                  AND LOWER(TRIM(COALESCE(o.payment_status, ''))) IN {$validPayments}
                  AND LOWER(TRIM(COALESCE(o.order_status, ''))) IN {$validStatuses}
                ORDER BY o.id DESC
            ";
            $stmtSales = $pdo->prepare($sqlSales);
            $stmtSales->execute([':cid' => $customerId]);
            foreach ($stmtSales->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $purchased[] = $row;
            }
        } catch (Throwable $e) {
            error_log('shGetCustomerPurchasedItems sales error: ' . $e->getMessage());
        }

        // 2. Rental Bookings (`rental_bookings`) — ONLY Paid & Confirmed
        try {
            $sqlRentals = "
                SELECT
                    rb.id AS order_id,
                    COALESCE(NULLIF(rb.booking_number, ''), CONCAT('SHR-', rb.id)) AS order_ref,
                    'rental' AS order_type,
                    rb.booking_status AS order_status,
                    rb.payment_status AS payment_status,
                    rb.created_at AS ordered_at,
                    rb.start_date,
                    rb.end_date,
                    rb.security_deposit,
                    rb.product_id,
                    1 AS quantity,
                    rb.rental_charge AS item_price,
                    COALESCE(NULLIF(p.title, ''), CONCAT('Product #', rb.product_id)) AS product_title,
                    COALESCE(
                        NULLIF(p.image_url, ''),
                        (SELECT pi.image_path FROM `product_images` pi
                         WHERE pi.product_id = rb.product_id
                         ORDER BY pi.is_primary DESC, pi.id ASC LIMIT 1),
                        ''
                    ) AS product_image,
                    r.id AS review_id,
                    r.rating AS review_rating,
                    r.review_title AS review_title,
                    r.review_text AS review_text
                FROM `rental_bookings` rb
                LEFT JOIN `products` p ON p.id = rb.product_id
                LEFT JOIN `product_reviews` r
                    ON r.product_id = rb.product_id
                   AND r.customer_id = rb.customer_id
                   AND r.order_type = 'rental'
                   AND r.order_id = rb.id
                WHERE rb.customer_id = :cid
                  AND rb.product_id IS NOT NULL
                  AND LOWER(TRIM(COALESCE(rb.payment_status, ''))) IN {$validPayments}
                  AND LOWER(TRIM(COALESCE(rb.booking_status, ''))) IN {$validStatuses}
                ORDER BY rb.id DESC
            ";
            $stmtRentals = $pdo->prepare($sqlRentals);
            $stmtRentals->execute([':cid' => $customerId]);
            foreach ($stmtRentals->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $purchased[] = $row;
            }
        } catch (Throwable $e) {
            error_log('shGetCustomerPurchasedItems rentals error: ' . $e->getMessage());
        }

        return $purchased;
    }
}
if (!function_exists('shValidateCustomerProductPurchase')) {
    /**
     * Validates whether a customer actually purchased/rented a specific product_id.
     * Returns ['eligible' => bool, 'order_id' => int|null, 'order_type' => string, 'already_reviewed' => bool, 'review' => array|null]
     */
    function shValidateCustomerProductPurchase(PDO $pdo, int $customerId, int $productId): array {
        $result = [
            'eligible'         => false,
            'order_id'         => null,
            'order_type'       => 'sale',
            'already_reviewed' => false,
            'review'           => null,
        ];
        if ($customerId <= 0 || $productId <= 0) {
            return $result;
        }

        $items = shGetCustomerPurchasedItems($pdo, $customerId);
        foreach ($items as $it) {
            if ((int)$it['product_id'] === $productId) {
                $result['eligible']   = true;
                $result['order_id']   = (int)$it['order_id'];
                $result['order_type'] = (string)$it['order_type'];
                if (!empty($it['review_id'])) {
                    $result['already_reviewed'] = true;
                    $result['review'] = [
                        'id'     => (int)$it['review_id'],
                        'rating' => (int)$it['review_rating'],
                        'text'   => (string)$it['review_text'],
                    ];
                } else {
                    // Prefer an unreviewed order instance if customer bought multiple times
                    $result['already_reviewed'] = false;
                    $result['review']           = null;
                    break;
                }
            }
        }
        return $result;
    }
}

// =========================================================================
// BUILT-IN LIVE SEARCH SUGGESTIONS ENDPOINT (WITH PRODUCT IMAGES)
// =========================================================================
if (isset($_GET['ajax_search_suggest'])) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');

    $term = trim((string)($_GET['ajax_search_suggest'] ?? ''));
    if (mb_strlen($term) < 1) {
        echo json_encode([]);
        exit;
    }

    $results = [];
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM `products`")->fetchAll(PDO::FETCH_COLUMN);

        // Detect title column
        $titleCol = 'p.id';
        foreach (['title', 'name', 'product_name'] as $cand) {
            if (in_array($cand, $cols, true)) {
                $titleCol = 'p.' . $cand;
                break;
            }
        }

        // Detect active status column safely (supports 1 or 'active')
        $activeSql = '1=1';
        if (in_array('is_active', $cols, true)) {
            $activeSql = "p.is_active = 1";
        } elseif (in_array('status', $cols, true)) {
            $activeSql = "(p.status = 1 OR LOWER(CAST(p.status AS CHAR)) = 'active')";
        }

        // Check if categories table exists and has name column
        $hasCategories = false;
        try {
            $catCols = $pdo->query("SHOW COLUMNS FROM `categories`")->fetchAll(PDO::FETCH_COLUMN);
            $hasCategories = in_array('name', $catCols, true);
        } catch (Throwable $e) {
            $hasCategories = false;
        }

        $likeVal = '%' . $term . '%';

        if ($hasCategories && in_array('category_id', $cols, true)) {
            $stmt = $pdo->prepare("
                SELECT p.*, c.name AS category_name
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE {$activeSql} AND ({$titleCol} LIKE :q1 OR c.name LIKE :q2)
                ORDER BY p.id DESC
                LIMIT 6
            ");
            $stmt->execute([
                ':q1' => $likeVal,
                ':q2' => $likeVal,
            ]);
        } else {
            $stmt = $pdo->prepare("
                SELECT p.*
                FROM products p
                WHERE {$activeSql} AND {$titleCol} LIKE :q1
                ORDER BY p.id DESC
                LIMIT 6
            ");
            $stmt->execute([
                ':q1' => $likeVal,
            ]);
        }

        $siteBase  = defined('SITE_URL')  ? rtrim(SITE_URL, '/')  : '/sh-ornate-website';
        $adminBase = defined('ADMIN_URL') ? rtrim(ADMIN_URL, '/') : '/sh-ornate-admin';

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rawImg = trim((string)($row['image_url'] ?? $row['primary_image'] ?? $row['image'] ?? $row['thumbnail'] ?? ''));
            $imgUrl = '';
            if ($rawImg !== '') {
                if (preg_match('#^https?://#i', $rawImg)) {
                    $imgUrl = $rawImg;
                } else {
                    $clean = ltrim(str_replace('\\', '/', $rawImg), '/');
                    if (file_exists(__DIR__ . '/../' . $clean)) {
                        $imgUrl = $siteBase . '/' . $clean;
                    } elseif (file_exists(__DIR__ . '/../../sh-ornate-admin/' . $clean)) {
                        $imgUrl = $adminBase . '/' . $clean;
                    } else {
                        $imgUrl = $adminBase . '/' . $clean;
                    }
                }
            }

            $rent = (float)($row['rental_rate_per_day'] ?? $row['rental_price'] ?? $row['rent_price'] ?? 0);
            $sale = (float)($row['sale_price'] ?? $row['selling_price'] ?? $row['price'] ?? 0);
            $mode = strtolower((string)($row['listing_type'] ?? $row['type'] ?? ''));

            if ($mode === 'sale' || ($rent <= 0 && $sale > 0)) {
                $priceLabel = '₹' . number_format($sale) . ' • Buy';
            } else {
                $days = max(1, (int)($row['rental_duration_days'] ?? 3));
                $priceLabel = '₹' . number_format($rent) . ' / ' . $days . ' Days';
            }

            $results[] = [
                'id'       => (int)$row['id'],
                'title'    => (string)($row['title'] ?? $row['name'] ?? $row['product_name'] ?? 'Jewellery Piece'),
                'category' => (string)($row['category_name'] ?? 'Jewellery'),
                'price'    => $priceLabel,
                'image'    => $imgUrl,
                'url'      => 'product.php?id=' . (int)$row['id'],
            ];
        }
    } catch (Throwable $e) {
        // Return empty array cleanly on any DB edge case
    }

    echo json_encode($results, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$currentPage  = basename($_SERVER['PHP_SELF']);
$pageTitle    = $pageTitle ?? 'SH ORNATE — Beyond Adornment';
$wishlistIds  = $_SESSION['wishlist'] ?? [];
$cartItems    = $_SESSION['cart'] ?? [];
$cartTotalQty = 0;
if (is_array($cartItems)) {
    foreach ($cartItems as $ci) {
        $cartTotalQty += is_array($ci) ? max(1, (int)($ci['qty'] ?? $ci['quantity'] ?? 1)) : 1;
    }
}

// Fetch Dynamic Site Settings globally for Header, Footer, Buttons, Cards & Typography
$siteSettings = [];
try {
    $siteSettings = $pdo->query("SELECT `setting_key`, `setting_value` FROM `site_settings`")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {}

if (!function_exists('validHexColor')) {
    function validHexColor(?string $val, string $fallback): string {
        $v = trim((string)$val);
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $v) ? strtoupper($v) : $fallback;
    }
}

if (!function_exists('resolveStoreAssetUrl')) {
    function resolveStoreAssetUrl(?string $path): ?string {
        $path = trim((string)$path);
        if ($path === '') return null;
        if (preg_match('#^https?://#i', $path)) return $path;
        $clean = ltrim(str_replace('\\', '/', $path), '/');
        $siteBase  = defined('SITE_URL')  ? rtrim(SITE_URL, '/')  : '/sh-ornate-website';
        $adminBase = defined('ADMIN_URL') ? rtrim(ADMIN_URL, '/') : '/sh-ornate-admin';
        if (file_exists(__DIR__ . '/../' . $clean)) {
            return $siteBase . '/' . $clean;
        }
        if (file_exists(__DIR__ . '/../../sh-ornate-admin/' . $clean)) {
            return $adminBase . '/' . $clean;
        }
        return null;
    }
}

$headerBgColor    = validHexColor($siteSettings['header_bg_color'] ?? null,    '#063C37');
$headerTextColor  = validHexColor($siteSettings['header_text_color'] ?? null,  '#FFFDF9');
$footerBgColor    = validHexColor($siteSettings['footer_bg_color'] ?? null,    '#063C37');
$footerTextColor  = validHexColor($siteSettings['footer_text_color'] ?? null,  '#F5EFE6');
$productBgColor   = validHexColor($siteSettings['product_bg_color'] ?? null,   '#FFFFFF');
$productTextColor = validHexColor($siteSettings['product_text_color'] ?? null, '#1E293B');
$siteBgColor      = validHexColor($siteSettings['site_bg_color'] ?? null,      '#FFFDF9');
$siteTextColor    = validHexColor($siteSettings['site_text_color'] ?? null,    '#1E293B');
$buttonBgColor    = validHexColor($siteSettings['button_bg_color'] ?? null,    '#07564C');
$buttonTextColor  = validHexColor($siteSettings['button_text_color'] ?? null,  '#FFFFFF');

$colorPrimary     = validHexColor($siteSettings['color_primary'] ?? null,      $headerBgColor);
$colorSecondary   = validHexColor($siteSettings['color_secondary'] ?? null,    $buttonBgColor);
$colorGold        = validHexColor($siteSettings['color_gold'] ?? null,         '#C59638');

// Dynamic Typography & Base Scale
$fontHeading = trim((string)($siteSettings['font_heading'] ?? '')) ?: 'Cormorant Garamond';
$fontBody    = trim((string)($siteSettings['font_body'] ?? '')) ?: 'Plus Jakarta Sans';
$fontScale   = (int)($siteSettings['font_scale'] ?? 100);
if ($fontScale < 80 || $fontScale > 130) {
    $fontScale = 100;
}

$customHeadingFontUrl = resolveStoreAssetUrl($siteSettings['custom_heading_font_file'] ?? '');
$customBodyFontUrl    = resolveStoreAssetUrl($siteSettings['custom_body_font_file'] ?? '');

$googleFontFamilies = [];
if ($customHeadingFontUrl === null) {
    $googleFontFamilies[] = 'family=' . rawurlencode($fontHeading) . ':ital,wght@0,400;0,500;0,600;0,700;1,400';
}
if ($customBodyFontUrl === null && strcasecmp($fontBody, $fontHeading) !== 0) {
    $googleFontFamilies[] = 'family=' . rawurlencode($fontBody) . ':wght@400;500;600;700';
}

$supportPhone   = trim((string)($siteSettings['support_phone'] ?? $siteSettings['contact_number'] ?? '')) ?: '+91 98765 43210';
$supportEmail   = trim((string)($siteSettings['business_email'] ?? $siteSettings['support_email'] ?? '')) ?: 'support@shornate.in';
$whatsappNumber = preg_replace('/\D+/', '', (string)($siteSettings['whatsapp_number'] ?? '')) ?: '919876543210';
$deliveryCity   = trim((string)($siteSettings['business_city'] ?? $siteSettings['delivery_city'] ?? '')) ?: 'Bengaluru';
$deliveryRadius = (int)($siteSettings['delivery_radius_km'] ?? 10) ?: 10;

$loggedCustomerId   = (int)($_SESSION['customer_id'] ?? 0);
$loggedCustomerName = trim((string)($_SESSION['customer_name'] ?? ''));
$firstName          = $loggedCustomerName !== '' ? explode(' ', $loggedCustomerName)[0] : 'Account';
$nameInitial        = strtoupper(mb_substr($firstName, 0, 1));
$purchasedItemsList = $loggedCustomerId > 0 ? shGetCustomerPurchasedItems($pdo, $loggedCustomerId) : [];
$pendingReviewCount = 0;
foreach ($purchasedItemsList as $pi) {
    if (empty($pi['review_id'])) {
        $pendingReviewCount++;
    }
}

$baseSiteUrl = defined('SITE_URL') ? rtrim((string)SITE_URL, '/') : '';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0" />
    <meta name="theme-color" content="<?= htmlspecialchars($headerBgColor) ?>" />
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <?php if (!empty($googleFontFamilies)): ?>
        <link href="https://fonts.googleapis.com/css2?<?= implode('&', $googleFontFamilies) ?>&display=swap" rel="stylesheet" />
    <?php endif; ?>

    <!-- Global Organization & WebSite SearchAction JSON-LD Schema -->
    <script type="application/ld+json">
    <?= json_encode([
        '@context' => 'https://schema.org',
        '@graph'   => [
            [
                '@type'     => 'JewelryStore',
                'name'      => 'SH ORNATE',
                'slogan'    => 'Beyond Adornment',
                'url'       => $baseSiteUrl !== '' ? $baseSiteUrl . '/index.php' : 'index.php',
                'telephone' => $supportPhone,
                'email'     => $supportEmail,
                'areaServed'=> [
                    '@type' => 'City',
                    'name'  => $deliveryCity,
                ],
            ],
            [
                '@type'           => 'WebSite',
                'name'            => 'SH ORNATE',
                'url'             => $baseSiteUrl !== '' ? $baseSiteUrl . '/index.php' : 'index.php',
                'potentialAction' => [
                    '@type'       => 'SearchAction',
                    'target'      => ($baseSiteUrl !== '' ? $baseSiteUrl . '/' : '') . 'rent.php?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
    </script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        emeralddeep: '#063c37',
                        emerald: '#07564c',
                        gold: '#c59638',
                        cream: '#fff8e9',
                        ink: '#1b211f'
                    },
                    fontFamily: {
                        sans: [<?= json_encode($fontBody) ?>, 'sans-serif'],
                        display: [<?= json_encode($fontHeading) ?>, 'serif']
                    },
                },
            },
        };
    </script>
    <style>
        <?php if ($customHeadingFontUrl !== null): ?>
        @font-face {
            font-family: '<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>';
            src: url('<?= htmlspecialchars($customHeadingFontUrl, ENT_QUOTES) ?>');
            font-display: swap;
        }
        <?php endif; ?>

        <?php if ($customBodyFontUrl !== null && strcasecmp($fontBody, $fontHeading) !== 0): ?>
        @font-face {
            font-family: '<?= htmlspecialchars($fontBody, ENT_QUOTES) ?>';
            src: url('<?= htmlspecialchars($customBodyFontUrl, ENT_QUOTES) ?>');
            font-display: swap;
        }
        <?php endif; ?>

        :root {
            --sh-header-bg:   <?= htmlspecialchars($headerBgColor) ?>;
            --sh-header-text: <?= htmlspecialchars($headerTextColor) ?>;
            --sh-footer-bg:   <?= htmlspecialchars($footerBgColor) ?>;
            --sh-footer-text: <?= htmlspecialchars($footerTextColor) ?>;
            --sh-product-bg:  <?= htmlspecialchars($productBgColor) ?>;
            --sh-product-text:<?= htmlspecialchars($productTextColor) ?>;
            --sh-site-bg:     <?= htmlspecialchars($siteBgColor) ?>;
            --sh-site-text:   <?= htmlspecialchars($siteTextColor) ?>;
            --sh-button-bg:   <?= htmlspecialchars($buttonBgColor) ?>;
            --sh-button-text: <?= htmlspecialchars($buttonTextColor) ?>;
            --green:          <?= htmlspecialchars($headerBgColor) ?>;
            --green2:         <?= htmlspecialchars($buttonBgColor) ?>;
            --gold:           <?= htmlspecialchars($colorGold) ?>;
            --cream:          #fff8e9;
            --line:           #e9d9b7;
            --sh-font-heading:'<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', Georgia, serif;
            --sh-font-body:   '<?= htmlspecialchars($fontBody, ENT_QUOTES) ?>', -apple-system, BlinkMacSystemFont, sans-serif;
            --sh-font-scale:  <?= (int)$fontScale ?>%;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html {
            font-size: var(--sh-font-scale) !important;
            scroll-behavior: smooth;
            background-color: var(--sh-site-bg);
            color: var(--sh-site-text);
        }

        body {
            font-family: var(--sh-font-body) !important;
            background-color: var(--sh-site-bg);
            color: var(--sh-site-text);
            overflow-x: hidden;
        }

        .display, h1, h2, h3 {
            font-family: var(--sh-font-heading) !important;
        }

        /* HEADER DYNAMIC COLORS (ISOLATED FROM DROPDOWN PANELS) */
        #siteHeader,
        .site-header {
            background-color: var(--sh-header-bg) !important;
            color: var(--sh-header-text) !important;
        }

        #siteHeader .header-nav-item {
            color: var(--sh-header-text) !important;
        }

        /* Explicit high-contrast colors inside white Customer Dropdown & Search Suggestions */
        #customerDropdown {
            background-color: #ffffff !important;
            color: #1b211f !important;
        }
        #customerDropdown .dd-name {
            color: #1b211f !important;
        }
        #customerDropdown .dd-email {
            color: #64748b !important;
        }
        #customerDropdown .dd-link {
            color: #334155 !important;
        }
        #customerDropdown .dd-link:hover {
            background-color: #fffaf0 !important;
            color: #063c37 !important;
        }
        #customerDropdown .dd-logout {
            color: #e11d48 !important;
        }
        #customerDropdown .dd-logout:hover {
            background-color: #fff1f2 !important;
        }

        .search-suggest-panel {
            background-color: #ffffff !important;
            color: #1b211f !important;
        }
        .search-suggest-panel .ss-title {
            color: #1b211f !important;
        }
        .search-suggest-panel .ss-meta {
            color: #64748b !important;
        }
        .search-suggest-panel .ss-price {
            color: #8b2432 !important;
        }

        /* FOOTER DYNAMIC COLORS */
        footer,
        #siteFooter,
        .site-footer {
            background-color: var(--sh-footer-bg) !important;
            color: var(--sh-footer-text) !important;
        }

        footer a:not(.btn-gold):not(.btn-green):not(.sh-action-btn),
        footer p,
        footer span,
        footer li,
        footer h3,
        footer h4,
        footer i {
            color: var(--sh-footer-text);
        }

        /* PRODUCT CARD — NO FULL CARD ZOOM, ONLY IMAGE ZOOMS */
        .product-card,
        .sh-product-card {
            background-color: var(--sh-product-bg);
            color: var(--sh-product-text);
            border-radius: 1.1rem;
            border: 1px solid #eadfc9;
            transition: box-shadow .3s ease, border-color .3s ease;
            transform: none !important;
        }

        .product-card:hover,
        .sh-product-card:hover {
            transform: none !important;
            box-shadow: 0 18px 34px -16px rgba(6, 60, 55, .22), 0 8px 16px -10px rgba(197, 150, 56, .16);
            border-color: #c59638;
        }

        .product-img {
            background: #f3e7d1;
            overflow: hidden;
            position: relative;
        }

        .product-img img {
            transition: transform .55s cubic-bezier(.22, 1, .36, 1);
            will-change: transform;
        }

        .product-img:hover img {
            transform: scale(1.1);
        }

        /* DYNAMIC BUTTON COLORS */
        .btn-gold,
        .btn-green,
        .sh-action-btn {
            background: var(--sh-button-bg) !important;
            background-color: var(--sh-button-bg) !important;
            color: var(--sh-button-text) !important;
            border-color: var(--sh-button-bg) !important;
            transition: filter .25s ease, box-shadow .25s ease;
        }

        .btn-gold span,
        .btn-gold i,
        .btn-green span,
        .btn-green i,
        .sh-action-btn span,
        .sh-action-btn i {
            color: var(--sh-button-text) !important;
        }

        .btn-gold:hover,
        .btn-green:hover,
        .sh-action-btn:hover {
            filter: brightness(1.08);
            box-shadow: 0 10px 20px -8px rgba(0, 0, 0, .28);
        }

        .gold-line {
            height: 1px;
            background: linear-gradient(90deg, transparent, #c59638, transparent);
        }

        .nav-link {
            position: relative;
            transition: color .2s;
        }

        .nav-link:after {
            content: "";
            position: absolute;
            left: 0;
            bottom: -7px;
            width: 0;
            height: 2px;
            background: #e3bd66;
            transition: width .3s cubic-bezier(.2, .7, .2, 1);
            border-radius: 2px;
        }

        .nav-link:hover:after,
        .nav-link.active:after {
            width: 100%;
        }

        .nav-link:hover,
        .nav-link.active {
            color: #f0d48b !important;
        }

        .filter-panel {
            background: #fff7e8;
            border: 1px solid #ead8b3;
        }

        .thumb.active {
            outline: 2px solid #c59638;
            outline-offset: 2px;
        }

        .modal-backdrop {
            background: rgba(0, 0, 0, .55);
            backdrop-filter: blur(4px);
        }

        input[type=range] {
            accent-color: #b98522;
        }

        /* Popup Navigation */
        .nav-popup {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            background: rgba(2, 22, 20, 0.72);
            backdrop-filter: blur(6px);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .nav-popup.open {
            display: flex;
            opacity: 1;
        }

        .nav-popup-inner {
            position: relative;
            width: 100%;
            max-width: 340px;
            max-height: 88dvh;
            background: linear-gradient(145deg, #043a35 0%, #063c37 50%, #032a26 100%);
            border: 1.5px solid #c59638;
            border-radius: 1.25rem;
            box-shadow: 0 25px 60px -12px rgba(0, 0, 0, 0.65), 0 0 0 1px rgba(197, 150, 56, 0.2);
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            align-items: center;
            padding: 2.5rem 1.25rem 2rem;
            animation: popIn 0.35s cubic-bezier(0.2, 0.7, 0.2, 1);
        }

        @media (min-width: 768px) {
            .nav-popup-inner {
                max-width: 480px;
                padding: 3rem 2rem 2.5rem;
            }
        }

        @media (min-width: 1024px) {
            .nav-popup-inner {
                max-width: 560px;
                padding: 3.25rem 2.5rem 2.75rem;
            }
        }

        @keyframes popIn {
            from {
                opacity: 0;
                transform: scale(0.92) translateY(10px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        .nav-close {
            position: absolute;
            top: 0.95rem;
            right: 0.95rem;
            z-index: 10;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: 1.5px solid #c59638;
            background: rgba(197, 150, 56, 0.14);
            color: #e8c879;
            display: grid;
            place-items: center;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.25s ease;
        }

        .nav-close:hover {
            background: #c59638;
            color: #043a35;
            transform: rotate(90deg) scale(1.08);
        }

        .popup-link {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 0.9rem;
            width: 100%;
            color: #fff3d6;
            font-family: var(--sh-font-heading);
            font-size: 1.18rem;
            padding: 0.55rem 1.25rem;
            border-radius: 0.65rem;
            transition: all 0.25s cubic-bezier(0.2, 0.7, 0.2, 1);
            letter-spacing: 0.04em;
            text-align: left;
        }

        @media (min-width: 768px) {
            .popup-link {
                font-size: 1.4rem;
                padding: 0.6rem 1.5rem;
            }
        }

        .popup-link:hover {
            color: #f0d48b;
            background: rgba(197, 150, 56, 0.14);
            transform: translateX(3px);
        }

        .popup-link i {
            color: #c59638;
            font-size: 0.95em;
            width: 1.35rem;
            text-align: center;
            flex-shrink: 0;
        }

        .brand-banner {
            background: linear-gradient(180deg, #fff8eb 0%, #faebd0 100%);
            position: relative;
            overflow: hidden;
            max-height: 295px;
            opacity: 1;
            transition: max-height 0.4s cubic-bezier(0.25, 0.8, 0.25, 1), opacity 0.3s ease;
        }

        .brand-banner.collapsed {
            max-height: 0 !important;
            opacity: 0;
            border-bottom-width: 0;
        }

        .brand-banner-crop {
            width: 100%;
            height: 110px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        @media (min-width: 640px) {
            .brand-banner-crop {
                height: 145px;
            }
        }

        @media (min-width: 1024px) {
            .brand-banner-crop {
                height: 290px;
            }
        }

        .brand-banner-crop img {
            width: 100%;
            height: 162%;
            object-fit: cover;
            object-position: center;
            display: block;
        }
    </style>
</head>

<body>

    <!-- UTILITY BAR -->
    <div class="hidden md:block bg-[#032f2b] text-[#fff3d6] text-[11px] lg:text-xs border-b border-[#c59638]/30">
        <div class="max-w-[1440px] mx-auto px-4 lg:px-6 h-9 flex items-center justify-between gap-2">
            <span class="flex items-center gap-1.5 whitespace-nowrap shrink-0">
                <i class="bi bi-geo-alt-fill text-[#d6b66b]"></i> <?= htmlspecialchars($deliveryCity) ?>
                <span class="text-[#d6b66b] hidden lg:inline ml-1">(Service within <?= $deliveryRadius ?> km)</span>
                <span class="text-[#d6b66b] lg:hidden ml-0.5">(<?= $deliveryRadius ?> km)</span>
            </span>
            <div class="flex items-center gap-3.5 lg:gap-7 whitespace-nowrap">
                <?php if ($loggedCustomerId > 0): ?>
                    <a href="my-orders.php" class="flex items-center gap-1.5 hover:text-[#f0d48b] transition">
                        <i class="bi bi-box-seam"></i> My Orders &amp; Reviews
                        <?php if ($pendingReviewCount > 0): ?>
                            <span class="px-1.5 py-0.5 rounded-full bg-[#c59638] text-[#042c28] text-[10px] font-extrabold leading-none"><?= $pendingReviewCount ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
                <button onclick="openAppointment()" class="flex items-center gap-1.5 hover:text-[#f0d48b] transition">
                    <i class="bi bi-calendar2-check"></i> Book Appointment
                </button>
                <a href="https://wa.me/<?= htmlspecialchars($whatsappNumber) ?>" target="_blank" class="flex items-center gap-1.5 hover:text-[#f0d48b] transition">
                    <i class="bi bi-whatsapp"></i> WhatsApp Us
                </a>
                <a href="wishlist.php" class="flex items-center gap-1.5 hover:text-[#f0d48b] transition">
                    <i class="bi bi-heart"></i> Wishlist <span id="wishCount" class="font-bold"><?= count($wishlistIds) ?></span>
                </a>
                <a href="cart.php" class="flex items-center gap-1.5 hover:text-[#f0d48b] transition relative">
                    <i class="bi bi-bag"></i> Cart <span id="cartCount" class="font-bold"><?= $cartTotalQty ?></span>
                </a>
            </div>
        </div>
    </div>

    <!-- COLLAPSIBLE LUXURY BRAND BANNER (Shown expanded on Home, compact on inner pages) -->
    <div id="brandBanner" class="brand-banner <?= $currentPage !== 'index.php' ? 'collapsed' : '' ?> w-full border-b border-[#c59638]/70">
        <a href="index.php" class="brand-banner-crop" aria-label="SH ORNATE Home">
            <img src="uploads/banner-logo.png" alt="SH ORNATE — Luxury Lifestyle" />
        </a>
    </div>

    <!-- STICKY HEADER -->
    <header id="siteHeader" class="site-header sticky top-0 z-40 border-b border-[#c59638]/70 shadow-lg shadow-black/15">
        <div class="max-w-[1440px] mx-auto px-2.5 sm:px-6 h-14 grid grid-cols-[1fr_auto_1fr] lg:flex items-center justify-between gap-1.5 sm:gap-4">

            <!-- Left Column: Hamburger + Desktop Nav -->
            <div class="flex items-center justify-start gap-5 min-w-0">
                <button class="header-nav-item inline-flex items-center justify-center w-8 h-8 sm:w-9 sm:h-9 text-xl rounded-lg hover:bg-white/10 transition shrink-0"
                    aria-label="Open menu" onclick="openNavPopup()">
                    <i class="bi bi-list"></i>
                </button>

                <nav class="hidden lg:flex items-center gap-6 text-sm font-medium">
                    <a class="header-nav-item nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php">Home</a>
                    <a class="header-nav-item nav-link <?= ($currentPage === 'rent.php' && ($_GET['mode'] ?? '') === 'sale') ? 'active' : '' ?>" href="rent.php?mode=sale">Sale</a>
                    <a class="header-nav-item nav-link <?= ($currentPage === 'rent.php' && ($_GET['mode'] ?? '') !== 'sale') ? 'active' : '' ?>" href="rent.php">Rent</a>
                    <a class="header-nav-item nav-link" href="index.php#collections">Collections</a>
                    <a class="header-nav-item nav-link <?= $currentPage === 'offers.php' ? 'active' : '' ?>" href="offers.php">Offers</a>
                    <a class="header-nav-item nav-link <?= $currentPage === 'about.php' ? 'active' : '' ?>" href="about.php">About Us</a>
                    <a class="header-nav-item nav-link <?= $currentPage === 'contact.php' ? 'active' : '' ?>" href="contact.php">Support</a>
                </nav>
            </div>

            <!-- Center Column: Mobile & Tablet Centered Brand Logo -->
            <a href="index.php" class="lg:hidden flex items-center justify-center gap-1.5 px-1 text-center select-none">
                <span class="w-6 h-6 sm:w-7 sm:h-7 rounded-full border border-[#d9b75e] bg-[#042d29]/80 grid place-items-center text-[#f0d48b] display text-[11px] sm:text-xs font-bold shrink-0">
                    SH
                </span>
                <span class="display tracking-[0.12em] sm:tracking-[0.16em] text-[13px] sm:text-base font-bold text-[#f7e6b7] whitespace-nowrap">
                    SH ORNATE
                </span>
            </a>

            <!-- DESKTOP LIVE SEARCH INPUT WITH IMAGE SUGGESTIONS (lg+) -->
            <div class="hidden lg:block relative flex-1 max-w-xs xl:max-w-sm ml-auto mr-2" id="desktopSearchWrap">
                <form action="rent.php" method="GET" autocomplete="off">
                    <div class="relative">
                        <input type="search" id="desktopSearchInput" name="q" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"
                            oninput="handleLiveSearchSuggest(this.value, 'desktopSearchSuggestBox')"
                            onfocus="if(this.value.trim().length > 0) handleLiveSearchSuggest(this.value, 'desktopSearchSuggestBox')"
                            placeholder="Search jewellery..."
                            class="w-full bg-[#fffaf0] text-[#1b211f] placeholder-stone-500 text-xs sm:text-sm rounded-full pl-4 pr-9 py-1.5 border border-[#c59638] focus:outline-none focus:ring-2 focus:ring-[#e9ca7c]" />
                        <button type="submit" aria-label="Search" class="bi bi-search absolute right-3 top-1/2 -translate-y-1/2 text-[#043a35] text-xs"></button>
                    </div>
                </form>

                <!-- Desktop Live Search Suggestions Dropdown -->
                <div id="desktopSearchSuggestBox"
                     class="search-suggest-panel hidden absolute left-0 right-0 mt-2 rounded-2xl shadow-2xl border border-[#e6d5b3] overflow-hidden z-50">
                </div>
            </div>

            <!-- Right Column: Mobile Search Trigger + User Pill + Wishlist + Cart Bag -->
            <div class="flex items-center justify-end gap-1 sm:gap-2.5 shrink-0">

                <!-- Mobile Search Toggle Button -->
                <button type="button" onclick="toggleMobileSearchBar()" aria-label="Search Jewellery"
                    class="lg:hidden header-nav-item w-8 h-8 rounded-full hover:bg-white/10 grid place-items-center text-[15px] transition shrink-0">
                    <i class="bi bi-search"></i>
                </button>

                <?php if ($loggedCustomerId > 0): ?>
                    <!-- Compact Logged-In User Pill & Readable Dropdown -->
                    <div class="relative" id="customerMenuWrap">
                        <button type="button"
                            onclick="toggleCustomerDropdown(event)"
                            class="relative inline-flex items-center gap-1 pl-1 pr-2 sm:pr-2.5 py-0.5 sm:py-1 rounded-full bg-[#042c28] hover:bg-[#03221f] text-[#f7e6b7] border border-[#c59638]/80 text-xs font-semibold shadow-xs transition">
                            <span class="w-6 h-6 rounded-full bg-[#c59638] text-[#042c28] font-bold text-[11px] grid place-items-center shrink-0">
                                <?= htmlspecialchars($nameInitial) ?>
                            </span>
                            <span class="hidden sm:inline max-w-[85px] truncate text-[#fff3d6]">
                                <?= htmlspecialchars($firstName) ?>
                            </span>
                            <i class="bi bi-chevron-down text-[9px] text-[#e8c879]"></i>
                        </button>

                        <div id="customerDropdown"
                            class="hidden absolute right-0 mt-2 w-60 rounded-2xl shadow-2xl border border-[#eadfc9] py-2 z-50 text-xs">
                            <div class="px-4 py-2.5 border-b border-[#f0e6d2] bg-[#fffaf0]/60">
                                <p class="dd-name font-bold text-[13px] truncate"><?= htmlspecialchars($loggedCustomerName) ?></p>
                                <?php if (!empty($_SESSION['customer_email'])): ?>
                                    <p class="dd-email text-[11px] truncate mt-0.5"><?= htmlspecialchars($_SESSION['customer_email']) ?></p>
                                <?php endif; ?>
                            </div>
                            <a href="my-orders.php" class="dd-link flex items-center justify-between gap-2 px-4 py-2.5 font-semibold transition">
                                <span class="flex items-center gap-2.5">
                                    <i class="bi bi-box-seam text-[#07564c]"></i>
                                    <span>My Orders &amp; Reviews</span>
                                </span>
                                <?php if ($pendingReviewCount > 0): ?>
                                    <span class="px-1.5 py-0.5 rounded-full bg-[#c59638] text-[#042c28] text-[10px] font-extrabold leading-none">
                                        <?= $pendingReviewCount ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                            <a href="wishlist.php" class="dd-link flex items-center gap-2.5 px-4 py-2.5 font-medium transition">
                                <i class="bi bi-heart text-[#a87925]"></i>
                                <span>My Wishlist (<?= count($wishlistIds) ?>)</span>
                            </a>
                            <a href="cart.php" class="dd-link flex items-center gap-2.5 px-4 py-2.5 font-medium transition">
                                <i class="bi bi-bag text-[#07564c]"></i>
                                <span>My Cart (<?= $cartTotalQty ?>)</span>
                            </a>
                            <a href="rent.php" class="dd-link flex items-center gap-2.5 px-4 py-2.5 font-medium transition">
                                <i class="bi bi-gem text-[#a87925]"></i>
                                <span>Browse Jewellery</span>
                            </a>
                            <div class="border-t border-[#f0e6d2] mt-1 pt-1">
                                <a href="logout.php" class="dd-logout flex items-center gap-2.5 px-4 py-2.5 font-semibold transition">
                                    <i class="bi bi-box-arrow-right"></i>
                                    <span>Logout</span>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Neat Header Login Button -->
                    <button type="button" onclick="openAuthModal('login')"
                        class="inline-flex items-center gap-1 px-2.5 sm:px-3.5 py-1.5 rounded-full bg-[#042c28] hover:bg-[#03221f] text-[#f7e6b7] border border-[#c59638]/80 text-xs font-semibold shadow-xs transition">
                        <i class="bi bi-person-circle text-sm text-[#e8c879]"></i>
                        <span class="hidden sm:inline text-[#fff3d6]">Login</span>
                    </button>
                <?php endif; ?>

                <!-- Wishlist Icon (Desktop & Tablet) -->
                <a href="wishlist.php" aria-label="Wishlist" class="header-nav-item hidden sm:inline-flex items-center justify-center w-9 h-9 rounded-full hover:bg-white/10 transition text-lg relative">
                    <i class="bi bi-heart"></i>
                </a>

                <!-- Cart Bag Icon (Directs to cart.php with Centered Gold Badge) -->
                <a href="cart.php" aria-label="Shopping Cart" class="header-nav-item relative inline-flex items-center justify-center w-8 h-8 sm:w-9 sm:h-9 rounded-full hover:bg-white/10 transition text-base sm:text-lg shrink-0">
                    <i class="bi bi-bag"></i>
                    <span id="cartDot"
                          class="absolute -top-0.5 -right-0.5 min-w-[17px] h-[17px] px-1 rounded-full bg-[#e3b857] text-[#042c28] border border-[#063c37] text-[10px] font-extrabold leading-none flex items-center justify-center shadow-xs">
                        <?= $cartTotalQty ?>
                    </span>
                </a>
            </div>
        </div>

        <!-- EXPANDABLE MOBILE SEARCH BAR WITH LIVE IMAGE SUGGESTIONS -->
        <div id="mobileSearchDrawer" class="hidden lg:hidden px-3 pb-3 pt-1.5 bg-[#042f2b] border-t border-[#c59638]/40">
            <div class="relative max-w-xl mx-auto" id="mobileSearchWrap">
                <form action="rent.php" method="GET" autocomplete="off" class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <i class="bi bi-search absolute left-3.5 top-1/2 -translate-y-1/2 text-[#043a35] text-xs"></i>
                        <input type="search" id="mobileSearchInput" name="q" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"
                            oninput="handleLiveSearchSuggest(this.value, 'mobileSearchSuggestBox')"
                            placeholder="Search bridal sets, haram, bangles..."
                            class="w-full bg-[#fffaf0] text-[#1b211f] placeholder-stone-500 text-xs sm:text-sm rounded-full pl-9 pr-4 py-2 border border-[#c59638] focus:outline-none focus:ring-2 focus:ring-[#e9ca7c]" />
                    </div>
                    <button type="button" onclick="toggleMobileSearchBar(false)" aria-label="Close Search"
                        class="w-8 h-8 rounded-full bg-white/10 text-[#f7e6b7] grid place-items-center text-xs shrink-0 hover:bg-white/20">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </form>

                <!-- Mobile Live Search Suggestions Dropdown -->
                <div id="mobileSearchSuggestBox"
                     class="search-suggest-panel hidden mt-2 rounded-2xl shadow-2xl border border-[#e6d5b3] overflow-hidden z-50">
                </div>
            </div>
        </div>
    </header>

    <!-- RESPONSIVE CENTERED NAV POPUP -->
    <div id="navPopup" class="nav-popup" role="dialog" aria-modal="true" aria-label="Navigation menu"
        onclick="if(event.target===this) closeNavPopup()">
        <div class="nav-popup-inner">
            <button class="nav-close" onclick="closeNavPopup()" aria-label="Close">
                <i class="bi bi-x-lg"></i>
            </button>

            <div class="text-center mb-4 md:mb-6 relative z-10">
                <div class="w-12 h-12 md:w-14 md:h-14 mx-auto rounded-full border border-[#d9b75e] grid place-items-center text-[#e9ca7c] display text-xl md:text-2xl mb-2">
                    SH
                </div>
                <div class="display tracking-[.22em] text-lg md:text-xl text-[#fff3d6]">SH ORNATE</div>
                <div class="text-[8px] md:text-[9px] tracking-[.35em] text-[#d9bd78] mt-1">BEYOND ADORNMENT</div>
                <div class="gold-line max-w-[110px] mx-auto mt-3"></div>
            </div>

            <nav class="flex flex-col gap-1 w-full max-w-[240px] sm:max-w-[270px] mx-auto relative z-10">
                <a class="popup-link" href="index.php"><i class="bi bi-house"></i><span>Home</span></a>
                <a class="popup-link" href="rent.php"><i class="bi bi-gem"></i><span>Rent Jewellery</span></a>
                <a class="popup-link" href="rent.php?mode=sale"><i class="bi bi-bag-check"></i><span>Buy Jewellery</span></a>
                <a class="popup-link" href="index.php#collections" onclick="closeNavPopup()"><i class="bi bi-grid-3x3-gap"></i><span>Collections</span></a>
                <?php if ($loggedCustomerId > 0): ?>
                    <a class="popup-link" href="my-orders.php"><i class="bi bi-box-seam"></i><span>My Orders &amp; Reviews</span></a>
                <?php endif; ?>
                <a class="popup-link" href="wishlist.php"><i class="bi bi-heart"></i><span>Wishlist</span></a>
                <a class="popup-link" href="cart.php"><i class="bi bi-bag"></i><span>Shopping Cart</span></a>
                <a class="popup-link" href="offers.php"><i class="bi bi-tag"></i><span>Offers</span></a>
                <a class="popup-link" href="about.php"><i class="bi bi-info-circle"></i><span>About Us</span></a>
                <a class="popup-link" href="contact.php"><i class="bi bi-headset"></i><span>Support</span></a>
            </nav>

            <div class="relative z-10 mt-5 md:mt-7 text-center text-[11px] md:text-xs text-[#fff3d6]/65">
                <div class="gold-line max-w-[100px] mx-auto mb-3"></div>
                <p class="flex items-center justify-center gap-2"><i class="bi bi-telephone text-[#c59638]"></i> <?= htmlspecialchars($supportPhone) ?></p>
                <p class="flex items-center justify-center gap-2 mt-1"><i class="bi bi-envelope text-[#c59638]"></i> <?= htmlspecialchars($supportEmail) ?></p>
            </div>
        </div>
    </div>

    <script>
        // Toggle User Account Dropdown
        function toggleCustomerDropdown(e) {
            if (e) e.stopPropagation();
            const dd = document.getElementById('customerDropdown');
            if (dd) dd.classList.toggle('hidden');
        }

        // Toggle Expandable Mobile Search Bar
        function toggleMobileSearchBar(forceState) {
            const drawer = document.getElementById('mobileSearchDrawer');
            const input  = document.getElementById('mobileSearchInput');
            if (!drawer) return;

            const shouldOpen = typeof forceState === 'boolean'
                ? forceState
                : drawer.classList.contains('hidden');

            if (shouldOpen) {
                drawer.classList.remove('hidden');
                if (input) setTimeout(() => input.focus(), 60);
            } else {
                drawer.classList.add('hidden');
                const box = document.getElementById('mobileSearchSuggestBox');
                if (box) box.classList.add('hidden');
            }
        }

        // Live Search Autocomplete Suggestions with Product Images
        let liveSearchTimer = null;
        function handleLiveSearchSuggest(query, targetBoxId) {
            const box = document.getElementById(targetBoxId);
            if (!box) return;

            const trimmed = (query || '').trim();
            clearTimeout(liveSearchTimer);

            if (trimmed.length < 1) {
                box.classList.add('hidden');
                box.innerHTML = '';
                return;
            }

            liveSearchTimer = setTimeout(() => {
                const url = window.location.pathname + '?ajax_search_suggest=' + encodeURIComponent(trimmed);
                fetch(url, { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(items => {
                        if (!Array.isArray(items) || items.length === 0) {
                            box.innerHTML = `
                                <div class="px-4 py-3 text-xs ss-meta text-center">
                                    No matching jewellery found for "<strong>${escapeHtmlHeader(trimmed)}</strong>"
                                </div>`;
                            box.classList.remove('hidden');
                            return;
                        }

                        const rowsHtml = items.map(item => {
                            const thumbHtml = item.image
                                ? `<img src="${escapeHtmlHeader(item.image)}" alt="${escapeHtmlHeader(item.title)}" onerror="this.style.display='none'" class="w-11 h-11 rounded-lg object-cover bg-[#f5ecdc] shrink-0 border border-[#eadfc9]" />`
                                : `<div class="w-11 h-11 rounded-lg bg-[#063c37] text-[#f0d48b] display text-xs font-bold grid place-items-center shrink-0">SH</div>`;

                            return `
                                <a href="${escapeHtmlHeader(item.url)}"
                                   class="flex items-center gap-3 px-3.5 py-2.5 hover:bg-[#fffaf0] border-b border-[#f3ead8] last:border-b-0 transition">
                                    ${thumbHtml}
                                    <div class="min-w-0 flex-1">
                                        <p class="ss-title text-xs sm:text-[13px] font-bold truncate">${escapeHtmlHeader(item.title)}</p>
                                        <p class="ss-meta text-[11px] truncate">${escapeHtmlHeader(item.category)}</p>
                                    </div>
                                    <span class="ss-price text-xs font-bold whitespace-nowrap">${escapeHtmlHeader(item.price)}</span>
                                </a>
                            `;
                        }).join('');

                        box.innerHTML = `
                            ${rowsHtml}
                            <a href="rent.php?q=${encodeURIComponent(trimmed)}"
                               class="block text-center py-2 text-[11px] font-bold bg-[#fff8eb] text-[#063c37] hover:bg-[#f7ebd2] transition">
                                View all results for "${escapeHtmlHeader(trimmed)}" →
                            </a>
                        `;
                        box.classList.remove('hidden');
                    })
                    .catch(err => console.error('Live search error:', err));
            }, 220);
        }

        function escapeHtmlHeader(str) {
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        // Close dropdowns when clicking outside
        document.addEventListener('click', function (e) {
            const custWrap = document.getElementById('customerMenuWrap');
            const custDd   = document.getElementById('customerDropdown');
            if (custWrap && custDd && !custWrap.contains(e.target)) {
                custDd.classList.add('hidden');
            }

            const deskWrap = document.getElementById('desktopSearchWrap');
            const deskBox  = document.getElementById('desktopSearchSuggestBox');
            if (deskWrap && deskBox && !deskWrap.contains(e.target)) {
                deskBox.classList.add('hidden');
            }

            const mobWrap = document.getElementById('mobileSearchWrap');
            const mobBox  = document.getElementById('mobileSearchSuggestBox');
            if (mobWrap && mobBox && !mobWrap.contains(e.target)) {
                mobBox.classList.add('hidden');
            }
        });
    </script>

    <main>