<?php
// C:\xampp\htdocs\sh-ornate-website\index.php
$pageTitle = 'SH ORNATE — Beyond Adornment';
require_once __DIR__ . '/includes/header.php';

// 0. FETCH DYNAMIC SITE SETTINGS (3 BANNERS, 10 GRANULAR COLORS, TYPOGRAPHY & BRAND TAGLINE)
$siteSettings = [];
try {
    $siteSettings = $pdo->query("SELECT `setting_key`, `setting_value` FROM `site_settings`")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {}

function validHexColor(?string $val, string $fallback): string {
    $v = trim((string)$val);
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $v) ? strtoupper($v) : $fallback;
}

$storeTagline     = trim((string)($siteSettings['store_tagline'] ?? '')) ?: 'The art of timeless elegance';

// 10 Granular Storefront Colors from Admin Settings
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

// Legacy Accent Colors
$colorPrimary     = validHexColor($siteSettings['color_primary'] ?? null,      $headerBgColor);
$colorSecondary   = validHexColor($siteSettings['color_secondary'] ?? null,    $buttonBgColor);
$colorGold        = validHexColor($siteSettings['color_gold'] ?? null,         '#C59638');

// Helper: Resolve image/font path from website or admin uploads folder
function getValidImage(?string $path): ?string {
    $path = trim((string)$path);
    if ($path === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $clean = ltrim(str_replace('\\', '/', $path), '/');
    if (file_exists(__DIR__ . '/' . $clean)) {
        return SITE_URL . '/' . $clean;
    }
    if (file_exists(__DIR__ . '/../sh-ornate-admin/' . $clean)) {
        return ADMIN_URL . '/' . $clean;
    }
    return null;
}

// Dynamic Font & Scale Settings from Admin Panel
$fontHeading = trim((string)($siteSettings['font_heading'] ?? '')) ?: 'Cormorant Garamond';
$fontBody    = trim((string)($siteSettings['font_body'] ?? '')) ?: 'Plus Jakarta Sans';
$fontScale   = (int)($siteSettings['font_scale'] ?? 100);
if ($fontScale < 80 || $fontScale > 130) {
    $fontScale = 100;
}

$customHeadingFontUrl = getValidImage($siteSettings['custom_heading_font_file'] ?? '');
$customBodyFontUrl    = getValidImage($siteSettings['custom_body_font_file'] ?? '');

$googleFontFamilies = [];
if ($customHeadingFontUrl === null) {
    $googleFontFamilies[] = 'family=' . rawurlencode($fontHeading) . ':ital,wght@0,400;0,500;0,600;0,700;1,400';
}
if ($customBodyFontUrl === null && strcasecmp($fontBody, $fontHeading) !== 0) {
    $googleFontFamilies[] = 'family=' . rawurlencode($fontBody) . ':wght@400;500;600;700';
}

// Ensure `views` column exists safely
$productCols = [];
try {
    $productCols = $pdo->query("SHOW COLUMNS FROM `products`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('views', $productCols, true)) {
        $pdo->exec("ALTER TABLE `products` ADD COLUMN `views` INT(11) NOT NULL DEFAULT 0");
        $productCols[] = 'views';
    }
} catch (Throwable $e) {}

// Preload REAL approved review aggregates per product (only show reviews when present)
$productReviewStatsMap = [];
foreach (['product_reviews', 'reviews', 'customer_reviews'] as $revTbl) {
    try {
        if ($pdo->query("SHOW TABLES LIKE '$revTbl'")->fetchColumn()) {
            $revCols = $pdo->query("SHOW COLUMNS FROM `$revTbl`")->fetchAll(PDO::FETCH_COLUMN);
            $pidCol  = in_array('product_id', $revCols, true) ? 'product_id' : null;
            $ratCol  = in_array('rating', $revCols, true) ? 'rating' : (in_array('stars', $revCols, true) ? 'stars' : null);
            if ($pidCol && $ratCol) {
                $whereCond = "`$ratCol` > 0";
                if (in_array('status', $revCols, true)) {
                    $whereCond .= " AND (`status` IN ('approved','active','published','1',1))";
                } elseif (in_array('is_approved', $revCols, true)) {
                    $whereCond .= " AND `is_approved` = 1";
                }
                $rows = $pdo->query("
                    SELECT `$pidCol` AS pid, ROUND(AVG(`$ratCol`), 1) AS avg_rating, COUNT(*) AS cnt
                    FROM `$revTbl`
                    WHERE $whereCond
                    GROUP BY `$pidCol`
                ")->fetchAll(PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $productReviewStatsMap[(int)$r['pid']] = [
                        'rating' => (float)$r['avg_rating'],
                        'count'  => (int)$r['cnt'],
                    ];
                }
                if (!empty($productReviewStatsMap)) {
                    break;
                }
            }
        }
    } catch (Throwable $e) {}
}

// Parse & Filter Active Hero Banners from `site_settings`
$fallbackBanners = [
    [
        'title'    => 'Where Every Occasion Becomes an Expression of Elegance.',
        'subtitle' => 'Curated artificial jewellery for weddings, festivals and every special moment.',
        'cta_text' => 'Explore Rentals',
        'cta_link' => '#rental-showcase',
        'image'    => '',
        'active'   => 1
    ]
];

$heroBanners = [];
if (!empty($siteSettings['home_banners'])) {
    $decoded = json_decode((string)$siteSettings['home_banners'], true);
    if (is_array($decoded)) {
        foreach ($decoded as $slide) {
            if (!empty($slide['active'])) {
                $slide['resolved_image'] = getValidImage($slide['image'] ?? '');
                $heroBanners[] = $slide;
            }
        }
    }
}
if (empty($heroBanners)) {
    $fallbackBanners[0]['resolved_image'] = null;
    $heroBanners = $fallbackBanners;
}

// Helper: Format rental package duration
function formatStoreDurationLabel(int $days): string {
    if ($days <= 1) return '/ Day';
    if ($days === 7) return '/ 1 Week';
    if ($days === 14) return '/ 2 Weeks';
    return '/ ' . $days . ' Days';
}

// Helper: Normalize product fields across admin & storefront schemas (real reviews only)
function extractProductDisplayData(array $p): array {
    global $productReviewStatsMap;

    $rawImg   = $p['image_url'] ?? $p['primary_image'] ?? $p['image'] ?? '';
    $rent     = (float)($p['rental_rate_per_day'] ?? $p['rental_price'] ?? $p['rent_price'] ?? 0);
    $durDays  = max(1, (int)($p['rental_duration_days'] ?? 3));
    $deposit  = (float)($p['security_deposit'] ?? $p['deposit'] ?? 0);
    $sale     = (float)($p['sale_price'] ?? $p['selling_price'] ?? $p['price'] ?? 0);
    $stock    = (int)($p['stock_qty'] ?? $p['quantity'] ?? 0);
    $unitCnt  = max((int)($p['physical_units_count'] ?? 0), $stock);
    $mode     = strtolower((string)($p['listing_type'] ?? $p['product_type'] ?? ''));
    $catSec   = strtolower((string)($p['category_section'] ?? ''));
    $pid      = (int)($p['id'] ?? 0);

    $ratingFloat = 0.0;
    $reviewCount = 0;

    if ($pid > 0 && isset($productReviewStatsMap[$pid]) && $productReviewStatsMap[$pid]['count'] > 0) {
        $ratingFloat = (float)$productReviewStatsMap[$pid]['rating'];
        $reviewCount = (int)$productReviewStatsMap[$pid]['count'];
    } else {
        $dbRating = (float)($p['rating'] ?? $p['avg_rating'] ?? 0);
        $dbCount  = (int)($p['review_count'] ?? $p['reviews_count'] ?? 0);
        if ($dbRating > 0 && $dbCount > 0) {
            $ratingFloat = $dbRating;
            $reviewCount = $dbCount;
        }
    }

    $hasReviews = ($reviewCount > 0 && $ratingFloat > 0);

    return [
        'imgUrl'      => getValidImage($rawImg),
        'rent'        => $rent,
        'durDays'     => $durDays,
        'durLabel'    => formatStoreDurationLabel($durDays),
        'deposit'     => $deposit,
        'sale'        => $sale,
        'stock'       => $stock,
        'unitCnt'     => $unitCnt,
        'forRent'     => ($mode === 'rental' || $catSec === 'rental' || $rent > 0),
        'forSale'     => ($mode === 'sale' || $catSec === 'sale' || $sale > 0),
        'title'       => $p['title'] ?? ($p['name'] ?? 'Jewellery Piece'),
        'description' => trim(strip_tags((string)($p['description'] ?? $p['short_description'] ?? ''))),
        'hasReviews'  => $hasReviews,
        'rating'      => $hasReviews ? number_format($ratingFloat, 1) : null,
        'reviewCount' => $reviewCount,
    ];
}

// Helper: Format Category Name onto 2 stacked lines
function formatCategoryTwoLines(string $name): array {
    $clean = trim($name);
    if ($clean === '') {
        return ['Jewellery', 'Collection'];
    }
    $words = preg_split('/\s+/', $clean);
    if (count($words) === 1) {
        return [$words[0], 'Collection'];
    }
    $lastWord = array_pop($words);
    return [implode(' ', $words), $lastWord];
}

// Reusable Centered Gold Ornament Heading
function renderGoldSectionHeading(string $title, string $viewAllUrl = '', string $viewAllText = 'View All', string $subtitle = ''): void {
    ?>
    <div class="relative flex flex-col sm:flex-row items-center justify-center mb-5 sm:mb-7 px-2">
        <div class="text-center">
            <div class="flex items-center justify-center gap-2.5 sm:gap-4">
                <div class="flex items-center">
                    <span class="block h-[1.5px] w-10 sm:w-28 md:w-40 bg-gradient-to-r from-transparent via-[#cfa248] to-[#b8862d]"></span>
                    <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-[#c69335] -ml-0.5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 1L14.6 9.4L23 12L14.6 14.6L12 23L9.4 14.6L1 12L9.4 9.4L12 1Z"/>
                    </svg>
                </div>

                <h2 class="display text-xl sm:text-3xl lg:text-[2rem] font-semibold tracking-wide whitespace-nowrap" style="color: var(--sh-site-text);">
                    <?= htmlspecialchars($title) ?>
                </h2>

                <div class="flex items-center">
                    <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-[#c69335] -mr-0.5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 1L14.6 9.4L23 12L14.6 14.6L12 23L9.4 14.6L1 12L9.4 9.4L12 1Z"/>
                    </svg>
                    <span class="block h-[1.5px] w-10 sm:w-28 md:w-40 bg-gradient-to-l from-transparent via-[#cfa248] to-[#b8862d]"></span>
                </div>
            </div>

            <?php if ($subtitle !== ''): ?>
                <p class="text-xs sm:text-sm opacity-75 mt-1" style="color: var(--sh-site-text);"><?= htmlspecialchars($subtitle) ?></p>
            <?php endif; ?>
        </div>

        <?php if ($viewAllUrl !== ''): ?>
            <a href="<?= htmlspecialchars($viewAllUrl) ?>"
               class="mt-2 sm:mt-0 sm:absolute sm:right-2 inline-flex items-center gap-1 text-xs sm:text-sm font-bold text-[#7c2330] hover:text-[#a87925] transition">
                <span><?= htmlspecialchars($viewAllText) ?></span>
                <i class="bi bi-chevron-right text-[11px]"></i>
            </a>
        <?php endif; ?>
    </div>
    <?php
}

// Reusable Baroque Gold Corner SVG for Offers Banner
function renderHomeOrnateCornerSvg(string $posClass): string {
    $safeClass = htmlspecialchars($posClass, ENT_QUOTES, 'UTF-8');

    return '
    <svg class="home-ornate-corner ' . $safeClass . '" viewBox="0 0 90 90" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <defs>
            <linearGradient id="homeCornerGoldGrad_' . $safeClass . '" x1="0" y1="0" x2="90" y2="90" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#FFF2C2"/>
                <stop offset="45%" stop-color="#DFB356"/>
                <stop offset="100%" stop-color="#9A6B19"/>
            </linearGradient>
        </defs>
        <path d="M6 78V18C6 11.3726 11.3726 6 18 6H78" stroke="url(#homeCornerGoldGrad_' . $safeClass . ')" stroke-width="1.8" stroke-linecap="round"/>
        <path d="M11 64V20C11 15.0294 15.0294 11 20 11H64" stroke="#F6DE98" stroke-width="1" stroke-opacity="0.75" stroke-linecap="round"/>
        <path d="M11 38C18 38 23 33 23 26C23 21 19 18 15 19C12 20 11 23 13 25C15 27 18 26 18 23" stroke="url(#homeCornerGoldGrad_' . $safeClass . ')" stroke-width="1.5" stroke-linecap="round"/>
        <path d="M38 11C38 18 33 23 26 23C21 23 18 19 19 15C20 12 23 11 25 13C27 15 26 18 23 18" stroke="url(#homeCornerGoldGrad_' . $safeClass . ')" stroke-width="1.5" stroke-linecap="round"/>
        <path d="M14 14C20 14 27 18 30 25C23 24 16 20 14 14Z" fill="url(#homeCornerGoldGrad_' . $safeClass . ')" fill-opacity="0.85"/>
        <path d="M6 48C12 47 16 43 17 37" stroke="#DFB356" stroke-width="1.2" stroke-linecap="round"/>
        <path d="M48 6C47 12 43 16 37 17" stroke="#DFB356" stroke-width="1.2" stroke-linecap="round"/>
        <circle cx="13" cy="13" r="2.2" fill="#FFF3C4"/>
        <circle cx="31" cy="26" r="1.4" fill="#F3D687"/>
        <circle cx="26" cy="31" r="1.4" fill="#F3D687"/>
    </svg>';
}

// Check if `product_units` table exists
$hasProductUnits = false;
try {
    $hasProductUnits = (bool)$pdo->query("SHOW TABLES LIKE 'product_units'")->fetchColumn();
} catch (Throwable $e) {}

$unitCountSubquery = $hasProductUnits
    ? "(SELECT COUNT(*) FROM product_units pu WHERE pu.product_id = p.id) AS physical_units_count"
    : "0 AS physical_units_count";

$activeCond = in_array('is_active', $productCols, true)
    ? "p.is_active = 1"
    : (in_array('status', $productCols, true) ? "p.status = 1" : "1=1");

// 1. FETCH ACTIVE RENTAL CATEGORIES
$rentalCategories = [];
try {
    $rentalCategories = $pdo->query("
        SELECT id, name, image, section
        FROM categories
        WHERE type = 'category' AND section = 'rental' AND status = 1
        ORDER BY id ASC
    ")->fetchAll();
} catch (Throwable $e) {}

// 2. FETCH RENTAL NEW ARRIVALS
$rentalNewArrivals = $pdo->query("
    SELECT p.*, c.name AS category_name, c.section AS category_section, $unitCountSubquery
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE $activeCond AND (p.listing_type = 'rental' OR c.section = 'rental')
    ORDER BY p.id DESC
    LIMIT 10
")->fetchAll();

// 3. FETCH HIGH-VIEW / MOST POPULAR RENTAL PRODUCTS
$rentalHighDemand = $pdo->query("
    SELECT p.*, c.name AS category_name, c.section AS category_section, $unitCountSubquery
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE $activeCond AND (p.listing_type = 'rental' OR c.section = 'rental')
    ORDER BY p.views DESC, p.id DESC
    LIMIT 10
")->fetchAll();

// 4. FETCH ACTIVE SELLING CATEGORIES
$sellingCategories = [];
try {
    $sellingCategories = $pdo->query("
        SELECT id, name, image, section
        FROM categories
        WHERE type = 'category' AND section = 'sale' AND status = 1
        ORDER BY id ASC
    ")->fetchAll();
} catch (Throwable $e) {}

// 5. FETCH SELLING NEW ARRIVALS
$sellingNewArrivals = $pdo->query("
    SELECT p.*, c.name AS category_name, c.section AS category_section, 0 AS physical_units_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE $activeCond AND (p.listing_type = 'sale' OR c.section = 'sale')
    ORDER BY p.id DESC
    LIMIT 10
")->fetchAll();

// 6. FETCH LATEST SELLING COLLECTIONS
$sellingLatestCollections = $pdo->query("
    SELECT p.*, c.name AS category_name, c.section AS category_section, 0 AS physical_units_count
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    WHERE $activeCond AND (p.listing_type = 'sale' OR c.section = 'sale')
    ORDER BY p.views DESC, p.id ASC
    LIMIT 10
")->fetchAll();

// 7. FETCH FAQs FROM DB IF AVAILABLE, OTHERWISE USE CURATED SH ORNATE FAQs
$homeFaqs = [];
foreach (['faqs', 'site_faqs', 'store_faqs'] as $faqTbl) {
    try {
        if ($pdo->query("SHOW TABLES LIKE '$faqTbl'")->fetchColumn()) {
            $faqCols = $pdo->query("SHOW COLUMNS FROM `$faqTbl`")->fetchAll(PDO::FETCH_COLUMN);
            $qCol    = in_array('question', $faqCols, true) ? 'question' : (in_array('title', $faqCols, true) ? 'title' : null);
            $aCol    = in_array('answer', $faqCols, true) ? 'answer' : (in_array('content', $faqCols, true) ? 'content' : null);
            if ($qCol && $aCol) {
                $faqWhere = in_array('status', $faqCols, true)
                    ? "WHERE `status` = 1"
                    : (in_array('is_active', $faqCols, true) ? "WHERE `is_active` = 1" : "");
                $faqOrder = in_array('sort_order', $faqCols, true)
                    ? "ORDER BY `sort_order` ASC, `id` ASC"
                    : "ORDER BY `id` ASC";
                $rows = $pdo->query("SELECT `$qCol` AS q, `$aCol` AS a FROM `$faqTbl` $faqWhere $faqOrder LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    if (trim((string)$row['q']) !== '' && trim((string)$row['a']) !== '') {
                        $homeFaqs[] = [
                            'question' => trim((string)$row['q']),
                            'answer'   => trim((string)$row['a']),
                        ];
                    }
                }
                if (!empty($homeFaqs)) {
                    break;
                }
            }
        }
    } catch (Throwable $e) {}
}

if (empty($homeFaqs) && !empty($siteSettings['home_faqs'])) {
    $decodedFaqs = json_decode((string)$siteSettings['home_faqs'], true);
    if (is_array($decodedFaqs)) {
        foreach ($decodedFaqs as $item) {
            $q = trim((string)($item['question'] ?? $item['q'] ?? ''));
            $a = trim((string)($item['answer'] ?? $item['a'] ?? ''));
            if ($q !== '' && $a !== '') {
                $homeFaqs[] = ['question' => $q, 'answer' => $a];
            }
        }
    }
}

if (empty($homeFaqs)) {
    $homeFaqs = [
        [
            'question' => 'How does jewellery rental work at SH ORNATE?',
            'answer'   => 'Browse our Rental Collections, select your preferred piece, pick your event start date and rental duration, and complete your booking online. Your jewellery is delivered sanitized and event-ready before your occasion, and scheduled for pickup once your rental period ends.'
        ],
        [
            'question' => 'Is the security deposit fully refundable?',
            'answer'   => 'Yes. The refundable security deposit is returned in full to your original payment method once the rented jewellery set is received back and passes our standard quality inspection with all original pieces intact.'
        ],
        [
            'question' => 'How is rented jewellery sanitized and maintained?',
            'answer'   => 'Every piece undergoes multi-stage UV and skin-safe jewellery sanitization, polish inspection, and protective velvet box packaging after each return so you receive a spotless, radiant set every time.'
        ],
        [
            'question' => 'Can I buy jewellery outright instead of renting?',
            'answer'   => 'Yes! Explore our Selling Categories and New Arrivals — Selling sections to purchase handcrafted bridal, festive, and everyday artificial jewellery directly for your personal collection.'
        ],
        [
            'question' => 'How far in advance should I book bridal or festive sets?',
            'answer'   => 'We recommend reserving bridal chokers, rani haars, and multi-piece sets 2 to 4 weeks prior to your wedding or event date to guarantee availability for your preferred dates.'
        ],
        [
            'question' => 'How do Complimentary Gifts work on orders?',
            'answer'   => 'Qualifying rental and purchase orders unlock complimentary jewellery gift tiers based on your cart value. You can choose your preferred gift category on the Offers page, and SH ORNATE curates the exact surprise piece for you.'
        ],
    ];
}

// Resolve FAQ Showcase Image (from site_settings, hero banner, or featured category)
$faqShowcaseImg = getValidImage($siteSettings['faq_banner_image'] ?? ($siteSettings['faq_image'] ?? ''));
if ($faqShowcaseImg === null && !empty($heroBanners[0]['resolved_image'])) {
    $faqShowcaseImg = $heroBanners[0]['resolved_image'];
}
if ($faqShowcaseImg === null) {
    foreach (array_merge($rentalCategories, $sellingCategories) as $catItem) {
        $candidateImg = getValidImage($catItem['image'] ?? '');
        if ($candidateImg !== null) {
            $faqShowcaseImg = $candidateImg;
            break;
        }
    }
}

/**
 * Reusable Category Card Renderer
 */
function renderCategoryShowcaseCard(array $cat, string $mode): void {
    $catImg   = getValidImage($cat['image'] ?? '');
    $catLink  = 'rent.php?mode=' . $mode . '&cat[]=' . (int)$cat['id'];
    [$line1, $line2] = formatCategoryTwoLines((string)($cat['name'] ?? ''));
    ?>
    <a href="<?= htmlspecialchars($catLink) ?>"
       class="cat-showcase-card group relative shrink-0 snap-start w-[calc(50%-6px)] sm:w-[calc(33.333%-14px)] lg:w-[calc(20%-16px)] aspect-[4/3.35] rounded-2xl overflow-hidden bg-[#1a130c] transition-all duration-300 hover:shadow-xl hover:-translate-y-1">
        <?php if ($catImg !== null): ?>
            <img class="w-full h-full object-cover group-hover:scale-110 transition duration-700"
                 src="<?= htmlspecialchars($catImg) ?>"
                 alt="<?= htmlspecialchars($cat['name']) ?>"
                 onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');"
                 loading="lazy" />
            <div class="hidden w-full h-full flex flex-col items-center justify-center bg-gradient-to-br from-[#063c37] to-[#032a26] text-[#f0d48b] p-4 text-center">
                <div class="w-11 h-11 rounded-full border border-[#c59638]/70 grid place-items-center display text-base mb-1.5">SH</div>
                <span class="display tracking-[0.2em] text-xs uppercase">SH ORNATE</span>
            </div>
        <?php else: ?>
            <div class="w-full h-full flex flex-col items-center justify-center bg-gradient-to-br from-[#063c37] to-[#032a26] text-[#f0d48b] p-4 text-center">
                <div class="w-11 h-11 rounded-full border border-[#c59638]/70 grid place-items-center display text-base mb-1.5">SH</div>
                <span class="display tracking-[0.2em] text-xs uppercase">SH ORNATE</span>
            </div>
        <?php endif; ?>

        <span class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-black/15"></span>

        <?php if ($mode === 'rent'): ?>
            <span class="absolute top-2.5 left-2.5 sm:top-3 sm:left-3 inline-flex items-center gap-1 px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-full bg-[#063c37]/95 text-[#f0d48b] border border-[#c59638]/70 text-[0.65rem] font-bold uppercase tracking-wider shadow-sm z-10">
                <i class="bi bi-calendar2-week"></i> Rental
            </span>
        <?php else: ?>
            <span class="absolute top-2.5 left-2.5 sm:top-3 sm:left-3 inline-flex items-center gap-1 px-2 py-0.5 sm:px-2.5 sm:py-1 rounded-full bg-[#f4d889] text-[#1d271f] border border-[#c59638]/50 text-[0.65rem] font-bold uppercase tracking-wider shadow-sm z-10">
                <i class="bi bi-bag-check-fill"></i> Selling
            </span>
        <?php endif; ?>

        <div class="absolute bottom-3 left-3 right-3 sm:bottom-4 sm:left-4 sm:right-4 flex items-end justify-between gap-2 z-10">
            <div class="min-w-0">
                <span class="display block text-[#fdf6e7] text-base sm:text-lg lg:text-xl font-medium leading-tight tracking-wide drop-shadow-[0_2px_4px_rgba(0,0,0,0.85)] line-clamp-1">
                    <?= htmlspecialchars($line1) ?>
                </span>
                <span class="display block text-[#f5e7c6] text-sm sm:text-base lg:text-lg font-normal leading-tight tracking-wide drop-shadow-[0_2px_4px_rgba(0,0,0,0.85)] line-clamp-1">
                    <?= htmlspecialchars($line2) ?>
                </span>
            </div>

            <span class="cat-circle-arrow shrink-0 w-7 h-7 sm:w-8 sm:h-8 rounded-full border border-[#d6ae5c]/85 bg-black/45 backdrop-blur-xs text-[#f3d48a] grid place-items-center transition-all duration-300 group-hover:bg-[#d6ae5c] group-hover:text-[#161b18] group-hover:scale-105">
                <i class="bi bi-chevron-right text-xs sm:text-sm font-bold"></i>
            </span>
        </div>
    </a>
    <?php
}

/**
 * Clean Luxury Product Card Renderer
 * Matches reference screenshot: clean sans-serif 1-line title on mobile & desktop, crisp spacing, real reviews only
 */
function renderJewelleryCard(array $p, string $contextMode, array $wishlistIds, bool $isCarouselItem = false): void {
    $d        = extractProductDisplayData($p);
    $isWished = in_array((int)$p['id'], $wishlistIds, true);
    $wrapCls  = $isCarouselItem
        ? 'shrink-0 snap-start w-[calc(50%-6px)] sm:w-[calc(33.333%-14px)] lg:w-[calc(25%-18px)]'
        : '';
    ?>
    <article class="product-card sh-product-card <?= $wrapCls ?> border border-[#eadfc9] rounded-2xl overflow-hidden flex flex-col justify-between shadow-2xs hover:shadow-md transition-shadow duration-300">
        <div class="min-w-0">
            <!-- Square Rounded Image Box with Top-Right Heart Icon -->
            <div class="product-img group/img relative aspect-square cursor-pointer bg-[#f5ecdc] m-2 sm:m-3 rounded-xl overflow-hidden" onclick="window.location='product.php?id=<?= (int)$p['id'] ?>'">
                <?php if ($d['imgUrl'] !== null): ?>
                    <img src="<?= htmlspecialchars($d['imgUrl']) ?>"
                         alt="<?= htmlspecialchars($d['title']) ?>"
                         onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');"
                         class="w-full h-full object-cover transition-transform duration-500 ease-out group-hover/img:scale-110" loading="lazy" />
                    <div class="hidden w-full h-full flex flex-col items-center justify-center bg-gradient-to-br from-[#063c37] to-[#032a26] text-[#f0d48b] p-3 text-center">
                        <div class="w-11 h-11 sm:w-14 sm:h-14 rounded-full border border-[#c59638]/70 grid place-items-center display text-base sm:text-xl mb-1.5">SH</div>
                        <span class="display tracking-[0.2em] text-xs uppercase">SH ORNATE</span>
                    </div>
                <?php else: ?>
                    <div class="w-full h-full flex flex-col items-center justify-center bg-gradient-to-br from-[#063c37] to-[#032a26] text-[#f0d48b] p-3 text-center">
                        <div class="w-11 h-11 sm:w-14 sm:h-14 rounded-full border border-[#c59638]/70 grid place-items-center display text-base sm:text-xl mb-1.5">SH</div>
                        <span class="display tracking-[0.2em] text-xs uppercase">SH ORNATE</span>
                    </div>
                <?php endif; ?>

                <!-- Wishlist Heart Button -->
                <button type="button" onclick="event.stopPropagation(); toggleWishlist(<?= (int)$p['id'] ?>, this)"
                        aria-label="Add to Wishlist"
                        class="absolute top-2 right-2 sm:top-2.5 sm:right-2.5 z-10 w-7 h-7 sm:w-9 sm:h-9 bg-white/95 rounded-full text-xs sm:text-base grid place-items-center shadow-sm hover:bg-[#fdf0f3] transition">
                    <i class="<?= $isWished ? 'bi bi-heart-fill text-rose-500' : 'bi bi-heart text-stone-800' ?>"></i>
                </button>
            </div>

            <!-- Product Title (Clean Sans-Serif Body Font, Strictly 1 Line), Optional Star Rating & Pricing -->
            <div class="px-2.5 sm:px-4 pt-0.5 pb-2 min-w-0">
                <a href="product.php?id=<?= (int)$p['id'] ?>"
                   title="<?= htmlspecialchars($d['title']) ?>"
                   class="sh-product-title sh-card-body font-bold leading-snug hover:text-[#a87925] transition">
                    <?= htmlspecialchars($d['title']) ?>
                </a>

                <?php if ($d['hasReviews']): ?>
                    <!-- Star Rating Row (Rendered ONLY when product has actual reviews) -->
                    <div class="sh-card-body flex items-center gap-1 mt-1 text-[11px] sm:text-sm">
                        <i class="bi bi-star-fill text-[#f5b301]"></i>
                        <span class="font-bold sh-product-title-inline"><?= htmlspecialchars((string)$d['rating']) ?></span>
                        <span class="sh-product-meta opacity-75">(<?= (int)$d['reviewCount'] ?>)</span>
                    </div>
                <?php endif; ?>

                <?php if ($contextMode === 'rental'): ?>
                    <p class="sh-card-body font-bold text-[#8b2432] mt-1 text-[13px] sm:text-lg leading-tight">
                        ₹<?= number_format($d['rent']) ?>
                        <span class="sh-product-title-inline text-[11px] sm:text-sm font-semibold"><?= htmlspecialchars($d['durLabel']) ?></span>
                    </p>
                    <?php if ($d['deposit'] > 0): ?>
                        <p class="sh-card-body sh-product-meta sh-single-line-clamp text-[10.5px] sm:text-xs opacity-75 mt-0.5">
                            (Refundable Deposit ₹<?= number_format($d['deposit']) ?>)
                        </p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="sh-card-body font-bold text-[#8b2432] mt-1 text-[13px] sm:text-lg leading-tight">
                        ₹<?= number_format($d['sale']) ?>
                        <span class="sh-product-meta text-[11px] sm:text-sm opacity-80 font-medium">Buy Price</span>
                    </p>
                    <p class="sh-card-body sh-product-meta sh-single-line-clamp text-[10.5px] sm:text-xs opacity-75 mt-0.5">
                        <?= $d['stock'] > 0 ? 'Ready to Dispatch' : 'Made to Order' ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Full-Width Pill Button -->
        <div class="px-2.5 sm:px-4 pb-2.5 sm:pb-4 pt-1">
            <a href="product.php?id=<?= (int)$p['id'] ?>"
               class="sh-action-btn sh-card-body <?= $contextMode === 'sale' ? 'btn-gold font-bold' : 'btn-green font-semibold' ?> w-full rounded-full py-2 sm:py-2.5 text-xs sm:text-sm flex items-center justify-center gap-1.5 transition hover:opacity-95 shadow-2xs">
                <span><?= $contextMode === 'sale' ? 'Buy Now' : 'Rent Now' ?></span>
            </a>
        </div>
    </article>
    <?php
}
?>

<?php if (!empty($googleFontFamilies)): ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?<?= implode('&', $googleFontFamilies) ?>&display=swap">
<?php endif; ?>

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
    --sh-primary:     <?= htmlspecialchars($colorPrimary) ?>;
    --sh-secondary:   <?= htmlspecialchars($colorSecondary) ?>;
    --sh-gold:        <?= htmlspecialchars($colorGold) ?>;
    --sh-font-heading:'<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', Georgia, serif;
    --sh-font-body:   '<?= htmlspecialchars($fontBody, ENT_QUOTES) ?>', -apple-system, BlinkMacSystemFont, sans-serif;
    --sh-font-scale:  <?= (int)$fontScale ?>%;
}

/* 0. DYNAMIC ADMIN TYPOGRAPHY & BASE SCALE */
html {
    font-size: var(--sh-font-scale) !important;
    background-color: var(--sh-site-bg) !important;
    color: var(--sh-site-text) !important;
}

body,
.sh-card-body {
    font-family: var(--sh-font-body) !important;
}

body {
    background-color: var(--sh-site-bg) !important;
    color: var(--sh-site-text) !important;
}

.display,
h1,
h2,
h3,
.sh-card-heading {
    font-family: var(--sh-font-heading) !important;
}

/* 1. OVERALL SITE BACKGROUND & TEXT COLORS */
#selling-showcase,
#home-faq-section {
    background: var(--sh-site-bg) !important;
    color: var(--sh-site-text) !important;
}

/* 2. PRODUCT CARD BACKGROUND & TEXT COLORS + REFERENCE-MATCHED 1-LINE TITLE */
.sh-product-card,
.product-card {
    background-color: var(--sh-product-bg) !important;
    color: var(--sh-product-text) !important;
    transform: none !important;
}
.sh-product-card:hover,
.product-card:hover {
    transform: none !important;
}
.sh-product-card .product-img img,
.product-card .product-img img {
    transition: transform 0.5s cubic-bezier(0.22, 1, 0.36, 1) !important;
}
.sh-product-card .product-img:hover img,
.product-card .product-img:hover img {
    transform: scale(1.1) !important;
}
.sh-product-card .sh-product-title {
    color: var(--sh-product-text) !important;
    font-family: var(--sh-font-body) !important;
    font-size: 13.5px !important;
    line-height: 1.35 !important;
    display: block !important;
    width: 100% !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
}
@media (min-width: 640px) {
    .sh-product-card .sh-product-title {
        font-size: 16.5px !important;
    }
}
.sh-product-card .sh-product-title-inline,
.sh-product-card .sh-product-meta {
    color: var(--sh-product-text) !important;
}
.sh-single-line-clamp {
    display: block !important;
    width: 100% !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
}

/* 3. ACTION BUTTON COLORS (ADMIN CUSTOMIZABLE) */
.sh-action-btn,
.btn-green,
.btn-gold {
    background: var(--sh-button-bg) !important;
    background-color: var(--sh-button-bg) !important;
    color: var(--sh-button-text) !important;
    border-color: var(--sh-button-bg) !important;
}
.sh-action-btn span,
.sh-action-btn i,
.btn-green span,
.btn-green i,
.btn-gold span,
.btn-gold i {
    color: var(--sh-button-text) !important;
}

.no-scrollbar::-webkit-scrollbar { display: none; }
.no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }

/* Category Card Gold Border & Shadow */
.cat-showcase-card {
    border: 1.5px solid #dec592;
    box-shadow: 0 8px 20px -10px rgba(34, 22, 8, 0.35);
}
.cat-showcase-card:hover {
    border-color: var(--sh-gold);
}

/* Carousel Edge Golden Circular Arrows */
.carousel-edge-btn {
    background: linear-gradient(180deg, #f9e3a8 0%, #e7be64 100%);
    color: #241d11;
    border: 1.5px solid #fff5d6;
    box-shadow: 0 4px 12px rgba(45, 30, 8, 0.22);
    transition: transform 0.2s ease, filter 0.2s ease;
}
.carousel-edge-btn:hover {
    transform: translateY(-50%) scale(1.08);
    filter: brightness(1.05);
}

/* Exact Offers Hero Banner Styling */
.home-offers-hero-banner {
    background:
        radial-gradient(circle at 14% 48%, rgba(28, 134, 118, 0.55) 0%, rgba(5, 58, 52, 0) 40%),
        radial-gradient(circle at 24% 55%, rgba(243, 214, 138, 0.16) 0%, rgba(4, 48, 44, 0) 46%),
        radial-gradient(circle at 88% 50%, rgba(16, 98, 86, 0.35) 0%, rgba(2, 34, 31, 0) 50%),
        linear-gradient(135deg, #074c44 0%, #043631 48%, #022421 100%);
    border: 1.5px solid #cfa041;
    box-shadow:
        0 18px 40px -16px rgba(2, 34, 31, 0.7),
        inset 0 0 0 2px rgba(5, 48, 43, 0.9),
        inset 0 0 0 3px rgba(244, 217, 146, 0.28);
    position: relative;
    overflow: hidden;
}

.home-ornate-corner {
    position: absolute;
    width: 56px;
    height: 56px;
    pointer-events: none;
    z-index: 15;
}
@media (min-width: 768px) {
    .home-ornate-corner {
        width: 76px;
        height: 76px;
    }
}
.home-ornate-corner.tl { top: 2px; left: 2px; }
.home-ornate-corner.tr { top: 2px; right: 2px; transform: scaleX(-1); }
.home-ornate-corner.bl { bottom: 2px; left: 2px; transform: scaleY(-1); }
.home-ornate-corner.br { bottom: 2px; right: 2px; transform: scale(-1, -1); }

.home-view-offers-pill {
    background: linear-gradient(180deg, #fce6a6 0%, #f1cc6b 52%, #dfa93d 100%);
    color: #161e1b;
    border: 1.5px solid #fff4cf;
    box-shadow: 0 8px 18px -6px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(255, 255, 255, 0.75);
    transition: all 0.25s cubic-bezier(0.2, 0.7, 0.2, 1);
}
.home-view-offers-pill:hover {
    transform: translateY(-1.5px) scale(1.03);
    filter: brightness(1.05);
    box-shadow: 0 12px 24px -6px rgba(235, 190, 82, 0.5);
}

/* Smooth Animated FAQ Accordion (2-Col Desktop, 1-Col Mobile) */
.sh-faq-card {
    background-color: var(--sh-product-bg);
    color: var(--sh-product-text);
    border: 1px solid #e6d4b3;
    transition: border-color 0.3s ease, box-shadow 0.3s ease, transform 0.25s ease;
}
.sh-faq-card:hover {
    border-color: #d6ae5c;
}
.sh-faq-card.is-open {
    border-color: var(--sh-gold);
    box-shadow: 0 12px 28px -14px rgba(34, 22, 8, 0.24);
}
.sh-faq-panel {
    display: grid;
    grid-template-rows: 0fr;
    opacity: 0;
    transition: grid-template-rows 0.36s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.28s ease;
}
.sh-faq-card.is-open .sh-faq-panel {
    grid-template-rows: 1fr;
    opacity: 1;
}
.sh-faq-panel-inner {
    overflow: hidden;
}
.sh-faq-icon {
    transition: transform 0.34s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.25s ease, color 0.25s ease, border-color 0.25s ease;
}
.sh-faq-card.is-open .sh-faq-icon {
    transform: rotate(180deg);
    background-color: var(--sh-button-bg);
    color: var(--sh-button-text);
    border-color: var(--sh-button-bg);
}
</style>


<!-- ========== RESPONSIVE HERO BANNER SLIDER ========== -->
<section id="heroBannerSlider"
    class="relative overflow-hidden bg-[#042d29] text-white select-none">

    <div id="heroSlidesWrapper"
         class="relative min-h-[430px] sm:min-h-[500px] lg:min-h-[580px]">

        <?php foreach ($heroBanners as $sIdx => $slide):
            $isFirst = ($sIdx === 0);
            $bgImg = $slide['resolved_image'] ?? null;
            $sTitle = trim((string)($slide['title'] ?? '')) ?: 'Where Every Occasion Becomes an Expression of Elegance.';
            $sSubtitle = trim((string)($slide['subtitle'] ?? '')) ?: 'Curated artificial jewellery for weddings, festivals and every special moment.';
            $sCtaText = trim((string)($slide['cta_text'] ?? '')) ?: 'Explore Rentals';
            $sCtaLink = trim((string)($slide['cta_link'] ?? '')) ?: '#rental-showcase';
        ?>

        <div class="hero-slide <?= $isFirst ? 'opacity-100 z-10 pointer-events-auto' : 'opacity-0 z-0 pointer-events-none' ?> absolute inset-0 min-h-[430px] sm:min-h-[500px] lg:min-h-[580px] flex items-center transition-opacity duration-700 ease-in-out"
             data-slide-index="<?= $sIdx ?>">

            <!-- Banner Base Background -->
            <div class="absolute inset-0 bg-gradient-to-br from-[#063c37] via-[#04342f] to-[#021f1c]"></div>

            <!-- Decorative Model / Jewellery Image -->
            <?php if ($bgImg !== null): ?>
                <div class="hero-banner-media absolute inset-0 md:inset-y-0 md:left-auto md:right-0 w-full md:w-[58%] lg:w-[56%] z-[1] pointer-events-none flex items-end justify-end">
                    <img src="<?= htmlspecialchars($bgImg) ?>"
                         alt="<?= htmlspecialchars($sTitle) ?>"
                         class="hero-banner-image w-full h-full object-contain object-right-bottom"
                         loading="<?= $isFirst ? 'eager' : 'lazy' ?>" />
                </div>
            <?php endif; ?>

            <!-- Readability Gradient Overlay Over Image -->
            <div class="hero-banner-overlay absolute inset-0 z-[2] pointer-events-none"></div>

            <!-- Banner Content -->
            <div class="max-w-[1440px] w-full mx-auto px-5 sm:px-12 lg:px-16 py-10 sm:py-16 lg:py-20 relative z-10">
                <div class="hero-banner-content max-w-xl">
                    <p class="uppercase tracking-[.25em] sm:tracking-[.35em] text-[#e8c879] text-xs mb-3.5 sm:mb-5 flex items-center gap-2 drop-shadow-xs">
                        <i class="bi bi-stars"></i>
                        <?= htmlspecialchars($storeTagline) ?>
                    </p>

                    <h1 class="display text-3xl sm:text-5xl lg:text-6xl leading-[1.14] drop-shadow-sm text-white">
                        <?= htmlspecialchars($sTitle) ?>
                    </h1>

                    <p class="mt-3.5 sm:mt-5 text-sm sm:text-lg text-[#fff4df] max-w-md leading-relaxed drop-shadow-xs">
                        <?= htmlspecialchars($sSubtitle) ?>
                    </p>

                    <div class="flex flex-wrap gap-3 mt-6 sm:mt-8">
                        <a href="<?= htmlspecialchars($sCtaLink) ?>"
                           class="sh-action-btn btn-gold px-5 sm:px-7 py-2.5 sm:py-3 rounded-full font-semibold flex items-center gap-2 text-xs sm:text-base shadow-md">
                            <span><?= htmlspecialchars($sCtaText) ?></span>
                            <i class="bi bi-arrow-right"></i>
                        </a>

                        <a href="#selling-showcase"
                           class="border border-[#e4c16d] bg-[#063c37]/80 backdrop-blur-xs text-white px-5 sm:px-7 py-2.5 sm:py-3 rounded-full font-semibold hover:bg-white/15 transition flex items-center gap-2 text-xs sm:text-base">
                            <span>Shop Selling</span>
                            <i class="bi bi-chevron-down"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <?php endforeach; ?>
    </div>

    <?php if (count($heroBanners) > 1): ?>
        <button type="button" onclick="stepHeroSlide(-1)"
                aria-label="Previous Banner"
                class="hidden sm:grid place-items-center w-10 h-10 lg:w-11 lg:h-11 rounded-full bg-black/35 hover:bg-[#063c37]/90 text-[#f3d48a] border border-[#e4c16d]/60 backdrop-blur-xs absolute left-3 lg:left-5 top-1/2 -translate-y-1/2 z-20 transition">
            <i class="bi bi-chevron-left text-base"></i>
        </button>

        <button type="button" onclick="stepHeroSlide(1)"
                aria-label="Next Banner"
                class="hidden sm:grid place-items-center w-10 h-10 lg:w-11 lg:h-11 rounded-full bg-black/35 hover:bg-[#063c37]/90 text-[#f3d48a] border border-[#e4c16d]/60 backdrop-blur-xs absolute right-3 lg:right-5 top-1/2 -translate-y-1/2 z-20 transition">
            <i class="bi bi-chevron-right text-base"></i>
        </button>

        <div class="absolute bottom-3.5 sm:bottom-6 left-1/2 -translate-x-1/2 z-20 flex items-center gap-2 bg-black/30 backdrop-blur-xs px-3 py-1.5 rounded-full border border-white/15">
            <?php foreach ($heroBanners as $dIdx => $_): ?>
                <button type="button"
                        onclick="goToHeroSlide(<?= $dIdx ?>)"
                        aria-label="Slide <?= $dIdx + 1 ?>"
                        class="hero-dot h-2 rounded-full transition-all duration-300 <?= $dIdx === 0 ? 'w-7 bg-[#f3d48a]' : 'w-2 bg-white/55 hover:bg-white' ?>"
                        data-dot-index="<?= $dIdx ?>"></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<style>
.hero-banner-image {
    display: block;
    object-fit: contain;
    object-position: right bottom;
    max-width: 100%;
    max-height: 100%;
}

@media (min-width: 768px) {
    .hero-banner-content {
        max-width: 48%;
    }
    .hero-banner-image {
        width: 100%;
        height: 100%;
    }
    .hero-banner-overlay {
        background: linear-gradient(
            90deg,
            rgba(3, 38, 34, 0.96) 0%,
            rgba(4, 52, 47, 0.72) 48%,
            transparent 100%
        );
    }
}

@media (max-width: 767px) {
    #heroSlidesWrapper,
    .hero-slide {
        min-height: 430px;
    }
    .hero-banner-content {
        max-width: 100%;
        padding-bottom: 0.75rem;
    }
    .hero-banner-media {
        opacity: 0.58;
    }
    .hero-banner-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center 20%;
    }
    .hero-banner-overlay {
        background: linear-gradient(
            180deg,
            rgba(3, 38, 34, 0.88) 0%,
            rgba(3, 38, 34, 0.72) 55%,
            rgba(3, 38, 34, 0.82) 100%
        );
    }
}
</style>

<!-- ========== HIGHLIGHTS BAR ========== -->
<section class="border-b border-[#ead6ad]" style="background-color: var(--sh-site-bg);">
    <div class="max-w-[1440px] mx-auto px-3 sm:px-6 py-5 sm:py-7 grid grid-cols-2 md:grid-cols-5 gap-y-5 text-center">
        <!-- 1. Curated Collections -->
        <div class="group cursor-default px-2 md:border-r md:border-[#e6cfa3] flex flex-col items-center justify-center">
            <div class="w-9 h-9 sm:w-10 sm:h-10 mx-auto text-[#a87925] transition-transform duration-300 group-hover:scale-110">
                <svg viewBox="0 0 36 36" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="w-full h-full">
                    <path d="M18 7C14.5 11.5 14.5 17.5 18 22C21.5 17.5 21.5 11.5 18 7Z"/>
                    <path d="M18 22C13 21 9 17.5 8 12.5C12.5 12.5 16 15.5 18 22Z"/>
                    <path d="M18 22C23 21 27 17.5 28 12.5C23.5 12.5 20 15.5 18 22Z"/>
                    <path d="M18 22C12 23 7 21.5 5 18.5C9 17.5 13.5 19 18 22Z"/>
                    <path d="M18 22C24 23 29 21.5 31 18.5C27 17.5 22.5 19 18 22Z"/>
                    <path d="M11 26.5C15.5 28 20.5 28 25 26.5"/>
                </svg>
            </div>
            <p class="display font-semibold text-xs sm:text-[15px] leading-snug mt-1.5 text-center" style="color: var(--sh-site-text);">Curated<br>Collections</p>
        </div>

        <!-- 2. Rent & Wear with Ease -->
        <div class="group cursor-default px-2 md:border-r md:border-[#e6cfa3] flex flex-col items-center justify-center">
            <div class="w-9 h-9 sm:w-10 sm:h-10 mx-auto text-[#a87925] transition-transform duration-300 group-hover:scale-110">
                <svg viewBox="0 0 36 36" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="w-full h-full">
                    <rect x="7" y="9" width="22" height="20" rx="3"/>
                    <path d="M7 15H29"/>
                    <path d="M13 6V11"/>
                    <path d="M23 6V11"/>
                </svg>
            </div>
            <p class="display font-semibold text-xs sm:text-[15px] leading-snug mt-1.5 text-center" style="color: var(--sh-site-text);">Rent &amp; Wear<br>with Ease</p>
        </div>

        <!-- 3. Secure Payments -->
        <div class="group cursor-default px-2 md:border-r md:border-[#e6cfa3] flex flex-col items-center justify-center">
            <div class="w-9 h-9 sm:w-10 sm:h-10 mx-auto text-[#a87925] transition-transform duration-300 group-hover:scale-110">
                <svg viewBox="0 0 36 36" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="w-full h-full">
                    <path d="M18 6L28 10V17.5C28 24 23.8 28.8 18 31C12.2 28.8 8 24 8 17.5V10L18 6Z"/>
                    <path d="M14 18.5L16.8 21.3L22.5 15.5"/>
                </svg>
            </div>
            <p class="display font-semibold text-xs sm:text-[15px] leading-snug mt-1.5 text-center" style="color: var(--sh-site-text);">Secure<br>Payments</p>
        </div>

        <!-- 4. Personalised Styling Support -->
        <div class="group cursor-default px-2 md:border-r md:border-[#e6cfa3] flex flex-col items-center justify-center">
            <div class="w-9 h-9 sm:w-10 sm:h-10 mx-auto text-[#a87925] transition-transform duration-300 group-hover:scale-110">
                <svg viewBox="0 0 36 36" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="w-full h-full">
                    <path d="M15.5 11.5C15.5 9.8 16.7 8.5 18.2 8.5C19.7 8.5 21 9.7 21 11.2C21 12.6 19.8 13.4 18.5 14.2L18 15.5"/>
                    <path d="M18 15.5L6.5 24.5C5.6 25.2 6.1 26.5 7.2 26.5H28.8C29.9 26.5 30.4 25.2 29.5 24.5L18 15.5Z"/>
                </svg>
            </div>
            <p class="display font-semibold text-xs sm:text-[15px] leading-snug mt-1.5 text-center" style="color: var(--sh-site-text);">Personalised<br>Styling Support</p>
        </div>

        <!-- 5. Dedicated Customer Care -->
        <div class="col-span-2 md:col-span-1 group cursor-default px-2 flex flex-col items-center justify-center text-center mx-auto w-full">
            <div class="w-9 h-9 sm:w-10 sm:h-10 mx-auto text-[#a87925] transition-transform duration-300 group-hover:scale-110">
                <svg viewBox="0 0 36 36" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="w-full h-full">
                    <path d="M9 19V17C9 12 13 8 18 8C23 8 27 12 27 17V19"/>
                    <rect x="6.5" y="17.5" width="4.5" height="7" rx="2"/>
                    <rect x="25" y="17.5" width="4.5" height="7" rx="2"/>
                    <path d="M27.5 24.5C27.5 27 25 28.5 21 28.5H18"/>
                </svg>
            </div>
            <p class="display font-semibold text-xs sm:text-[15px] leading-snug mt-1.5 text-center" style="color: var(--sh-site-text);">Dedicated<br>Customer Care</p>
        </div>
    </div>
</section>

<!-- ===================================================================== -->
<!-- SECTION A: RENTAL SHOWCASE                                            -->
<!-- ===================================================================== -->
<div id="rental-showcase" class="pt-9 sm:pt-12 pb-6">

    <!-- A1. RENTAL CATEGORIES -->
    <section id="collections" class="max-w-[1440px] mx-auto px-3.5 sm:px-6 mb-12 sm:mb-14">
        <?php renderGoldSectionHeading('Rental Categories', 'rent.php?mode=rent', 'View All'); ?>

        <?php if (empty($rentalCategories)): ?>
            <div class="text-center py-10 rounded-2xl border border-[#eadfc9] opacity-75 text-sm" style="background-color: var(--sh-product-bg); color: var(--sh-product-text);">
                Active rental categories added in your Admin Panel will appear here.
            </div>
        <?php else: ?>
            <div class="relative sh-carousel-wrapper" data-track-id="rentalCatTrack">
                <button type="button" onclick="scrollCarouselTrack('rentalCatTrack', -1)"
                        aria-label="Previous Rental Categories"
                        class="carousel-edge-btn carousel-prev hidden place-items-center w-9 h-9 rounded-full absolute -left-3 top-1/2 -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-left text-sm font-bold"></i>
                </button>

                <div id="rentalCatTrack"
                     class="flex flex-nowrap gap-3 sm:gap-5 overflow-x-auto scroll-smooth snap-x snap-mandatory no-scrollbar py-1">
                    <?php foreach ($rentalCategories as $cat): ?>
                        <?php renderCategoryShowcaseCard($cat, 'rent'); ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" onclick="scrollCarouselTrack('rentalCatTrack', 1)"
                        aria-label="Next Rental Categories"
                        class="carousel-edge-btn carousel-next hidden place-items-center w-9 h-9 rounded-full absolute -right-3 top-1/2 -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-right text-sm font-bold"></i>
                </button>
            </div>
        <?php endif; ?>
    </section>

    <!-- A2. RENTAL NEW ARRIVALS -->
    <section class="max-w-[1440px] mx-auto px-3.5 sm:px-6 mb-12 sm:mb-14">
        <?php renderGoldSectionHeading('New Arrivals — Rental', 'rent.php?mode=rent', 'View All'); ?>

        <?php if (empty($rentalNewArrivals)): ?>
            <div class="text-center py-12 rounded-2xl border border-[#eadfc9] opacity-75 text-sm" style="background-color: var(--sh-product-bg); color: var(--sh-product-text);">
                No rental jewellery published yet.
            </div>
        <?php else: ?>
            <div class="relative sh-carousel-wrapper" data-track-id="rentalNewTrack">
                <button type="button" onclick="scrollCarouselTrack('rentalNewTrack', -1)"
                        aria-label="Previous Rental New Arrivals"
                        class="carousel-edge-btn carousel-prev hidden place-items-center w-8 h-8 sm:w-9 sm:h-9 rounded-full absolute -left-1.5 sm:-left-3 top-[38%] -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-left text-xs sm:text-sm font-bold"></i>
                </button>

                <div id="rentalNewTrack"
                     class="flex flex-nowrap gap-3 sm:gap-5 lg:gap-6 overflow-x-auto scroll-smooth snap-x snap-mandatory no-scrollbar py-1">
                    <?php foreach ($rentalNewArrivals as $p): ?>
                        <?php renderJewelleryCard($p, 'rental', $wishlistIds, true); ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" onclick="scrollCarouselTrack('rentalNewTrack', 1)"
                        aria-label="Next Rental New Arrivals"
                        class="carousel-edge-btn carousel-next hidden place-items-center w-8 h-8 sm:w-9 sm:h-9 rounded-full absolute -right-1.5 sm:-right-3 top-[38%] -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-right text-xs sm:text-sm font-bold"></i>
                </button>
            </div>
        <?php endif; ?>
    </section>

    <!-- A3. MOST VIEWED RENTAL PRODUCTS -->
    <section class="max-w-[1440px] mx-auto px-3.5 sm:px-6 mb-10 sm:mb-12">
        <?php renderGoldSectionHeading(
            'Most Viewed Rentals',
            'rent.php?mode=rent',
            'Explore More',
            'Trending bridal & festive sets loved by our customers'
        ); ?>

        <?php if (empty($rentalHighDemand)): ?>
            <div class="text-center py-12 rounded-2xl border border-[#eadfc9] opacity-75 text-sm" style="background-color: var(--sh-product-bg); color: var(--sh-product-text);">
                Popular rental selections will appear here as customers browse.
            </div>
        <?php else: ?>
            <div class="relative sh-carousel-wrapper" data-track-id="rentalViewedTrack">
                <button type="button" onclick="scrollCarouselTrack('rentalViewedTrack', -1)"
                        aria-label="Previous Most Viewed Rentals"
                        class="carousel-edge-btn carousel-prev hidden place-items-center w-8 h-8 sm:w-9 sm:h-9 rounded-full absolute -left-1.5 sm:-left-3 top-[38%] -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-left text-xs sm:text-sm font-bold"></i>
                </button>

                <div id="rentalViewedTrack"
                     class="flex flex-nowrap gap-3 sm:gap-5 lg:gap-6 overflow-x-auto scroll-smooth snap-x snap-mandatory no-scrollbar py-1">
                    <?php foreach ($rentalHighDemand as $p): ?>
                        <?php renderJewelleryCard($p, 'rental', $wishlistIds, true); ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" onclick="scrollCarouselTrack('rentalViewedTrack', 1)"
                        aria-label="Next Most Viewed Rentals"
                        class="carousel-edge-btn carousel-next hidden place-items-center w-8 h-8 sm:w-9 sm:h-9 rounded-full absolute -right-1.5 sm:-right-3 top-[38%] -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-right text-xs sm:text-sm font-bold"></i>
                </button>
            </div>
        <?php endif; ?>
    </section>

</div>

<!-- ========== EXCLUSIVE OFFERS DIVIDER BANNER ========== -->
<section class="max-w-[1440px] mx-auto px-3.5 sm:px-6 py-4">
    <div class="home-offers-hero-banner rounded-2xl px-4 sm:px-10 lg:px-14 py-4 sm:py-5 relative">
        <?= renderHomeOrnateCornerSvg('tl') ?>
        <?= renderHomeOrnateCornerSvg('tr') ?>
        <?= renderHomeOrnateCornerSvg('bl') ?>
        <?= renderHomeOrnateCornerSvg('br') ?>

        <!-- Subtle Gold Flowing Light Arcs -->
        <svg class="absolute inset-0 w-full h-full pointer-events-none opacity-50" viewBox="0 0 800 180" preserveAspectRatio="none" aria-hidden="true">
            <path d="M-20 42 C 90 65, 160 125, 270 185" stroke="#D9AF52" stroke-width="1.4" fill="none" stroke-opacity="0.35"/>
            <path d="M-30 78 C 80 100, 140 150, 220 195" stroke="#F6E09E" stroke-width="1" fill="none" stroke-opacity="0.28"/>
        </svg>

        <!-- Centered Top Heading -->
        <h3 class="display text-center text-xl sm:text-3xl lg:text-[2.15rem] leading-tight font-semibold tracking-wide text-[#f7e6b7] drop-shadow-xs relative z-10 mb-3 sm:mb-2">
            Offers &amp; Promotions
        </h3>

        <!-- 3-Column Content Row: Dual Golden Gift Boxes | Complimentary Gifts Copy | View Offers Pill Button -->
        <div class="relative z-10 flex flex-col sm:flex-row items-center justify-between gap-3 sm:gap-6 max-w-5xl mx-auto">

            <!-- Left: Dual Golden Satin-Ribbon Gift Boxes -->
            <div class="shrink-0 w-[112px] sm:w-[148px] lg:w-[168px]">
                <svg class="w-full h-auto drop-shadow-[0_12px_18px_rgba(0,0,0,0.58)]" viewBox="0 0 230 165" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Complimentary Golden Gift Boxes">
                    <defs>
                        <linearGradient id="hmFrontShade" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#FCE8B2"/>
                            <stop offset="55%" stop-color="#E5BC66"/>
                            <stop offset="100%" stop-color="#BA862B"/>
                        </linearGradient>
                        <linearGradient id="hmRightShade" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#D7A74C"/>
                            <stop offset="100%" stop-color="#8A5B12"/>
                        </linearGradient>
                        <linearGradient id="hmTopShade" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#FFF7DC"/>
                            <stop offset="65%" stop-color="#F1D082"/>
                            <stop offset="100%" stop-color="#CFA043"/>
                        </linearGradient>
                        <linearGradient id="hmSatinRib" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#FFF6CF"/>
                            <stop offset="35%" stop-color="#E7B84B"/>
                            <stop offset="75%" stop-color="#B98222"/>
                            <stop offset="100%" stop-color="#F2CE74"/>
                        </linearGradient>
                        <linearGradient id="hmSatinDark" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#C68E28"/>
                            <stop offset="100%" stop-color="#7E510D"/>
                        </linearGradient>
                    </defs>
                    <ellipse cx="114" cy="150" rx="94" ry="10" fill="rgba(0,0,0,0.45)"/>
                    <polygon points="18,68 88,84 88,146 18,128" fill="url(#hmFrontShade)"/>
                    <polygon points="88,84 146,66 146,128 88,146" fill="url(#hmRightShade)"/>
                    <polygon points="18,68 88,84 146,66 146,72 88,90 18,74" fill="rgba(68, 41, 4, 0.28)"/>
                    <polygon points="14,52 88,68 88,83 14,67" fill="url(#hmFrontShade)"/>
                    <polygon points="88,68 150,50 150,65 88,83" fill="url(#hmRightShade)"/>
                    <polygon points="14,52 76,35 150,50 88,68" fill="url(#hmTopShade)"/>
                    <polygon points="46,59 58,61.6 58,138.3 46,135.2" fill="url(#hmSatinRib)"/>
                    <polygon points="112,61 124,57.5 124,134.8 112,138.5" fill="url(#hmSatinDark)"/>
                    <polygon points="46,59 108,41.5 120,44 58,61.6" fill="url(#hmSatinRib)"/>
                    <polygon points="40,44.8 52,41.6 124,57.5 112,61" fill="url(#hmSatinRib)"/>
                    <path d="M81 48 C54 18, 30 34, 65 50 Z" fill="url(#hmSatinDark)"/>
                    <path d="M83 48 C110 16, 134 32, 99 50 Z" fill="url(#hmSatinDark)"/>
                    <path d="M80 48 C58 24, 38 38, 69 50 Z" fill="url(#hmSatinRib)"/>
                    <path d="M84 48 C106 22, 126 36, 95 50 Z" fill="url(#hmSatinRib)"/>
                    <path d="M76 50 L60 72 L70 70 L80 52 Z" fill="url(#hmSatinRib)"/>
                    <path d="M87 50 L104 71 L94 70 L83 52 Z" fill="url(#hmSatinDark)"/>
                    <rect x="76" y="43" width="12" height="9" rx="4" fill="url(#hmSatinRib)" stroke="#9D6B18" stroke-width="0.6"/>
                    <polygon points="122,106 166,117 166,155 122,143" fill="url(#hmFrontShade)"/>
                    <polygon points="166,117 204,104 204,142 166,155" fill="url(#hmRightShade)"/>
                    <polygon points="122,106 166,117 204,104 204,109 166,122 122,111" fill="rgba(68, 41, 4, 0.28)"/>
                    <polygon points="119,95 166,106 166,117 119,106" fill="url(#hmFrontShade)"/>
                    <polygon points="166,106 207,92 207,103 166,117" fill="url(#hmRightShade)"/>
                    <polygon points="119,95 160,83 207,92 166,106" fill="url(#hmTopShade)"/>
                    <polygon points="139,100 147,101.8 147,149.8 139,147.6" fill="url(#hmSatinRib)"/>
                    <polygon points="182,100.5 190,97.8 190,146.8 182,149.5" fill="url(#hmSatinDark)"/>
                    <polygon points="139,100 180,87 188,88.5 147,101.8" fill="url(#hmSatinRib)"/>
                    <polygon points="136,89.5 144,87.3 190,97.8 182,100.5" fill="url(#hmSatinRib)"/>
                    <path d="M161 92 C143 72, 129 83, 152 94 Z" fill="url(#hmSatinRib)"/>
                    <path d="M164 92 C182 71, 196 82, 173 94 Z" fill="url(#hmSatinRib)"/>
                    <path d="M158 94 L149 109 L155 108 L161 95 Z" fill="url(#hmSatinRib)"/>
                    <path d="M166 94 L176 108 L170 107 L163 95 Z" fill="url(#hmSatinDark)"/>
                    <rect x="158" y="88" width="9" height="7" rx="3" fill="url(#hmSatinRib)"/>
                </svg>
            </div>

            <!-- Middle: Complimentary Gifts Text -->
            <div class="flex-1 min-w-0 text-center sm:text-left">
                <h4 class="text-base sm:text-xl lg:text-[1.35rem] font-bold text-[#f8e7bc] leading-snug">
                    Complimentary Gifts
                </h4>
                <p class="text-xs sm:text-sm lg:text-[15px] text-[#f5ebd2]/95 leading-relaxed mt-1 max-w-md mx-auto sm:mx-0">
                    Choose your Gift Category on your order value. The exact gift will be selected by <span class="font-semibold text-[#f8e7bc]">SH ORNATE</span>.
                </p>
            </div>

            <!-- Right: Golden Pill Button -->
            <div class="shrink-0">
                <a href="offers.php"
                   class="home-view-offers-pill inline-flex items-center gap-1.5 px-5 sm:px-7 py-2.5 sm:py-3 rounded-full text-xs sm:text-sm lg:text-[15px] font-bold whitespace-nowrap">
                    <span>View Offers</span>
                    <i class="bi bi-chevron-right text-xs"></i>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- ===================================================================== -->
<!-- SECTION B: SELLING SHOWCASE                                           -->
<!-- ===================================================================== -->
<div id="selling-showcase" class="pt-10 sm:pt-12 pb-12 sm:pb-14 border-t border-[#ead8b3]/70 mt-8 sm:mt-10">

    <!-- B1. SELLING CATEGORIES -->
    <section class="max-w-[1440px] mx-auto px-3.5 sm:px-6 mb-12 sm:mb-14">
        <?php renderGoldSectionHeading('Selling Categories', 'rent.php?mode=sale', 'Shop All'); ?>

        <?php if (empty($sellingCategories)): ?>
            <div class="text-center py-10 rounded-2xl border border-[#eadfc9] opacity-75 text-sm" style="background-color: var(--sh-product-bg); color: var(--sh-product-text);">
                Active selling categories added in your Admin Panel will appear here.
            </div>
        <?php else: ?>
            <div class="relative sh-carousel-wrapper" data-track-id="sellingCatTrack">
                <button type="button" onclick="scrollCarouselTrack('sellingCatTrack', -1)"
                        aria-label="Previous Selling Categories"
                        class="carousel-edge-btn carousel-prev hidden place-items-center w-9 h-9 rounded-full absolute -left-3 top-1/2 -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-left text-sm font-bold"></i>
                </button>

                <div id="sellingCatTrack"
                     class="flex flex-nowrap gap-3 sm:gap-5 overflow-x-auto scroll-smooth snap-x snap-mandatory no-scrollbar py-1">
                    <?php foreach ($sellingCategories as $cat): ?>
                        <?php renderCategoryShowcaseCard($cat, 'sale'); ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" onclick="scrollCarouselTrack('sellingCatTrack', 1)"
                        aria-label="Next Selling Categories"
                        class="carousel-edge-btn carousel-next hidden place-items-center w-9 h-9 rounded-full absolute -right-3 top-1/2 -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-right text-sm font-bold"></i>
                </button>
            </div>
        <?php endif; ?>
    </section>

    <!-- B2. SELLING NEW ARRIVALS -->
    <section class="max-w-[1440px] mx-auto px-3.5 sm:px-6 mb-12 sm:mb-14">
        <?php renderGoldSectionHeading('New Arrivals — Selling', 'rent.php?mode=sale', 'View All'); ?>

        <?php if (empty($sellingNewArrivals)): ?>
            <div class="text-center py-12 rounded-2xl border border-[#eadfc9] opacity-75 text-sm" style="background-color: var(--sh-product-bg); color: var(--sh-product-text);">
                No selling jewellery published yet.
            </div>
        <?php else: ?>
            <div class="relative sh-carousel-wrapper" data-track-id="sellingNewTrack">
                <button type="button" onclick="scrollCarouselTrack('sellingNewTrack', -1)"
                        aria-label="Previous Selling New Arrivals"
                        class="carousel-edge-btn carousel-prev hidden place-items-center w-8 h-8 sm:w-9 sm:h-9 rounded-full absolute -left-1.5 sm:-left-3 top-[38%] -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-left text-xs sm:text-sm font-bold"></i>
                </button>

                <div id="sellingNewTrack"
                     class="flex flex-nowrap gap-3 sm:gap-5 lg:gap-6 overflow-x-auto scroll-smooth snap-x snap-mandatory no-scrollbar py-1">
                    <?php foreach ($sellingNewArrivals as $p): ?>
                        <?php renderJewelleryCard($p, 'sale', $wishlistIds, true); ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" onclick="scrollCarouselTrack('sellingNewTrack', 1)"
                        aria-label="Next Selling New Arrivals"
                        class="carousel-edge-btn carousel-next hidden place-items-center w-8 h-8 sm:w-9 sm:h-9 rounded-full absolute -right-1.5 sm:-right-3 top-[38%] -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-right text-xs sm:text-sm font-bold"></i>
                </button>
            </div>
        <?php endif; ?>
    </section>

    <!-- B3. LATEST SELLING COLLECTIONS -->
    <section class="max-w-[1440px] mx-auto px-3.5 sm:px-6">
        <?php renderGoldSectionHeading(
            'Latest Collections — Selling',
            'rent.php?mode=sale',
            'Shop Collection',
            'Handcrafted designs available for outright purchase'
        ); ?>

        <?php if (empty($sellingLatestCollections)): ?>
            <div class="text-center py-12 rounded-2xl border border-[#eadfc9] opacity-75 text-sm" style="background-color: var(--sh-product-bg); color: var(--sh-product-text);">
                Curated selling collections will appear here soon.
            </div>
        <?php else: ?>
            <div class="relative sh-carousel-wrapper" data-track-id="sellingLatestTrack">
                <button type="button" onclick="scrollCarouselTrack('sellingLatestTrack', -1)"
                        aria-label="Previous Latest Selling Collections"
                        class="carousel-edge-btn carousel-prev hidden place-items-center w-8 h-8 sm:w-9 sm:h-9 rounded-full absolute -left-1.5 sm:-left-3 top-[38%] -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-left text-xs sm:text-sm font-bold"></i>
                </button>

                <div id="sellingLatestTrack"
                     class="flex flex-nowrap gap-3 sm:gap-5 lg:gap-6 overflow-x-auto scroll-smooth snap-x snap-mandatory no-scrollbar py-1">
                    <?php foreach ($sellingLatestCollections as $p): ?>
                        <?php renderJewelleryCard($p, 'sale', $wishlistIds, true); ?>
                    <?php endforeach; ?>
                </div>

                <button type="button" onclick="scrollCarouselTrack('sellingLatestTrack', 1)"
                        aria-label="Next Latest Selling Collections"
                        class="carousel-edge-btn carousel-next hidden place-items-center w-8 h-8 sm:w-9 sm:h-9 rounded-full absolute -right-1.5 sm:-right-3 top-[38%] -translate-y-1/2 z-20">
                    <i class="bi bi-chevron-right text-xs sm:text-sm font-bold"></i>
                </button>
            </div>
        <?php endif; ?>
    </section>

</div>

<!-- ===================================================================== -->
<!-- SECTION C: FREQUENTLY ASKED QUESTIONS (2-COLUMN DESKTOP + HERO IMAGE) -->
<!-- ===================================================================== -->
<?php if (!empty($homeFaqs)): ?>
<section id="home-faq-section" class="pt-10 sm:pt-12 pb-14 sm:pb-16 border-t border-[#ead8b3]/70">
    <div class="max-w-[1440px] mx-auto px-3.5 sm:px-6">
        <?php renderGoldSectionHeading(
            'Frequently Asked Questions',
            '',
            '',
            'Everything you need to know about renting & buying jewellery at SH ORNATE'
        ); ?>

        <!-- Luxury FAQ Visual Showcase Banner with Image -->
        <div class="rounded-2xl border border-[#cfa041]/80 bg-gradient-to-r from-[#063c37] via-[#04312c] to-[#02201d] text-[#fffdf9] overflow-hidden shadow-md mb-6 sm:mb-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 items-center">
                <!-- Left / Top Jewellery Visual -->
                <div class="lg:col-span-4 relative h-44 sm:h-52 lg:h-full min-h-[190px] bg-[#032622] overflow-hidden">
                    <?php if ($faqShowcaseImg !== null): ?>
                        <img src="<?= htmlspecialchars($faqShowcaseImg) ?>"
                             alt="SH ORNATE Bridal & Festive Jewellery Concierge"
                             class="w-full h-full object-cover object-center opacity-90"
                             loading="lazy" />
                        <div class="absolute inset-0 bg-gradient-to-t lg:bg-gradient-to-r from-transparent via-[#04312c]/35 to-[#04312c]"></div>
                    <?php else: ?>
                        <div class="w-full h-full flex flex-col items-center justify-center p-6 text-center bg-gradient-to-br from-[#074d46] to-[#02201d]">
                            <div class="w-16 h-16 rounded-full border-2 border-[#d6ae5c] grid place-items-center display text-2xl text-[#f3d48a] mb-2 shadow-inner">
                                SH
                            </div>
                            <span class="display tracking-[0.25em] text-xs uppercase text-[#f3d48a]">SH ORNATE CONCIERGE</span>
                        </div>
                    <?php endif; ?>

                    <span class="absolute top-3 left-3 inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#063c37]/95 text-[#f3d48a] border border-[#c59638]/70 text-[11px] font-bold uppercase tracking-wider shadow-sm">
                        <i class="bi bi-gem"></i> Styling &amp; Care Guide
                    </span>
                </div>

                <!-- Right Concierge Info & Quick Highlights -->
                <div class="lg:col-span-8 p-5 sm:p-7 lg:px-9 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                    <div class="max-w-2xl">
                        <p class="uppercase tracking-[0.22em] text-[#e8c879] text-[11px] font-semibold mb-1">
                            Bridal &amp; Festive Assistance
                        </p>
                        <h3 class="display text-xl sm:text-2xl lg:text-[1.7rem] font-semibold text-[#fdf6e7] leading-snug">
                            Have Questions About Rentals, Deposits or Custom Sizing?
                        </h3>
                        <p class="text-xs sm:text-sm text-[#f5ebd2]/90 mt-1.5 leading-relaxed">
                            Explore quick answers below on multi-stage sanitization, refundable security deposits, doorstep delivery, and outright jewellery purchases.
                        </p>
                    </div>

                    <div class="shrink-0 flex flex-wrap sm:flex-col gap-2">
                        <a href="rent.php?mode=rent"
                           class="home-view-offers-pill inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-full text-xs sm:text-sm font-bold whitespace-nowrap">
                            <span>Browse Rentals</span>
                            <i class="bi bi-arrow-right text-xs"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2 FAQs Per Row on Desktop (grid-cols-1 md:grid-cols-2), Smooth Expand/Collapse -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5 sm:gap-4 items-start" id="shFaqAccordionGrid">
            <?php foreach ($homeFaqs as $fIdx => $faq):
                $isInitiallyOpen = ($fIdx < 2);
            ?>
                <div class="sh-faq-card rounded-2xl overflow-hidden <?= $isInitiallyOpen ? 'is-open' : '' ?>"
                     data-faq-item>
                    <button type="button"
                            onclick="toggleSmoothFaq(this)"
                            aria-expanded="<?= $isInitiallyOpen ? 'true' : 'false' ?>"
                            class="w-full flex items-center justify-between gap-3.5 px-4 sm:px-5 py-4 text-left cursor-pointer select-none">
                        <span class="sh-card-heading font-semibold text-base sm:text-[1.08rem] lg:text-[1.15rem] leading-snug">
                            <?= htmlspecialchars($faq['question']) ?>
                        </span>
                        <span class="sh-faq-icon shrink-0 w-7 h-7 sm:w-8 sm:h-8 rounded-full border border-[#d6ae5c]/80 text-[#a87925] grid place-items-center">
                            <i class="bi bi-chevron-down text-xs sm:text-sm font-bold"></i>
                        </span>
                    </button>

                    <div class="sh-faq-panel">
                        <div class="sh-faq-panel-inner">
                            <div class="px-4 sm:px-5 pb-4 sm:pb-5 pt-2.5 text-xs sm:text-sm lg:text-[15px] leading-relaxed opacity-85 border-t border-[#efe3cb]/60">
                                <?= nl2br(htmlspecialchars($faq['answer'])) ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php
// =========================================================================
// JSON-LD STRUCTURED DATA: FAQPage SCHEMA & ItemList / Product SCHEMA
// =========================================================================
$baseSiteUrl = defined('SITE_URL') ? rtrim((string)SITE_URL, '/') : '';

// 1. FAQPage Schema
$faqSchemaEntities = [];
foreach ($homeFaqs as $faq) {
    $faqSchemaEntities[] = [
        '@type' => 'Question',
        'name'  => $faq['question'],
        'acceptedAnswer' => [
            '@type' => 'Answer',
            'text'  => $faq['answer'],
        ],
    ];
}

// 2. Product ItemList Schema (Deduplicated across Rental & Selling showcases)
$schemaProductsMap = [];
foreach ($rentalNewArrivals as $p) {
    $schemaProductsMap[(int)$p['id']] = ['row' => $p, 'mode' => 'rental'];
}
foreach ($rentalHighDemand as $p) {
    if (!isset($schemaProductsMap[(int)$p['id']])) {
        $schemaProductsMap[(int)$p['id']] = ['row' => $p, 'mode' => 'rental'];
    }
}
foreach ($sellingNewArrivals as $p) {
    if (!isset($schemaProductsMap[(int)$p['id']])) {
        $schemaProductsMap[(int)$p['id']] = ['row' => $p, 'mode' => 'sale'];
    }
}
foreach ($sellingLatestCollections as $p) {
    if (!isset($schemaProductsMap[(int)$p['id']])) {
        $schemaProductsMap[(int)$p['id']] = ['row' => $p, 'mode' => 'sale'];
    }
}

$productListItems = [];
$pos = 1;
foreach ($schemaProductsMap as $pid => $entry) {
    $pRow  = $entry['row'];
    $pMode = $entry['mode'];
    $d     = extractProductDisplayData($pRow);

    $prodUrl = ($baseSiteUrl !== '' ? $baseSiteUrl . '/' : '') . 'product.php?id=' . $pid;
    $price   = ($pMode === 'sale' && $d['sale'] > 0) ? $d['sale'] : ($d['rent'] > 0 ? $d['rent'] : $d['sale']);

    $productNode = [
        '@type'       => 'Product',
        'name'        => $d['title'],
        'url'         => $prodUrl,
        'description' => $d['description'] !== '' ? $d['description'] : ($d['title'] . ' by SH ORNATE'),
        'brand'       => [
            '@type' => 'Brand',
            'name'  => 'SH ORNATE',
        ],
        'offers'      => [
            '@type'         => 'Offer',
            'url'           => $prodUrl,
            'priceCurrency' => 'INR',
            'price'         => number_format((float)$price, 2, '.', ''),
            'availability'  => ($pMode === 'sale' && $d['stock'] <= 0)
                ? 'https://schema.org/PreOrder'
                : 'https://schema.org/InStock',
            'itemCondition' => 'https://schema.org/NewCondition',
        ],
    ];

    if (!empty($pRow['category_name'])) {
        $productNode['category'] = (string)$pRow['category_name'];
    }
    if ($d['imgUrl'] !== null) {
        $productNode['image'] = [$d['imgUrl']];
    }
    if ($d['hasReviews']) {
        $productNode['aggregateRating'] = [
            '@type'       => 'AggregateRating',
            'ratingValue' => (string)$d['rating'],
            'reviewCount' => (int)$d['reviewCount'],
            'bestRating'  => '5',
            'worstRating' => '1',
        ];
    }

    $productListItems[] = [
        '@type'    => 'ListItem',
        'position' => $pos++,
        'item'     => $productNode,
    ];
}
?>

<?php if (!empty($faqSchemaEntities)): ?>
<script type="application/ld+json">
<?= json_encode([
    '@context'   => 'https://schema.org',
    '@type'      => 'FAQPage',
    'mainEntity' => $faqSchemaEntities,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
<?php endif; ?>

<?php if (!empty($productListItems)): ?>
<script type="application/ld+json">
<?= json_encode([
    '@context'        => 'https://schema.org',
    '@type'           => 'ItemList',
    'name'            => 'SH ORNATE Featured Rental & Selling Jewellery Collections',
    'numberOfItems'   => count($productListItems),
    'itemListElement' => $productListItems,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
<?php endif; ?>

<script>
// ================= HERO 3-BANNER CAROUSEL CONTROLLER =================
let currentHeroIndex = 0;
let heroAutoTimer    = null;

function goToHeroSlide(index) {
    const slides = document.querySelectorAll('#heroSlidesWrapper .hero-slide');
    const dots   = document.querySelectorAll('#heroBannerSlider .hero-dot');
    if (slides.length <= 1) return;

    currentHeroIndex = (index + slides.length) % slides.length;

    slides.forEach((slide, i) => {
        if (i === currentHeroIndex) {
            slide.classList.remove('opacity-0', 'z-0', 'pointer-events-none');
            slide.classList.add('opacity-100', 'z-10', 'pointer-events-auto');
        } else {
            slide.classList.remove('opacity-100', 'z-10', 'pointer-events-auto');
            slide.classList.add('opacity-0', 'z-0', 'pointer-events-none');
        }
    });

    dots.forEach((dot, i) => {
        if (i === currentHeroIndex) {
            dot.classList.remove('w-2', 'bg-white/55');
            dot.classList.add('w-7', 'bg-[#f3d48a]');
        } else {
            dot.classList.remove('w-7', 'bg-[#f3d48a]');
            dot.classList.add('w-2', 'bg-white/55');
        }
    });

    restartHeroAutoplay();
}

function stepHeroSlide(dir) {
    goToHeroSlide(currentHeroIndex + dir);
}

function restartHeroAutoplay() {
    const slides = document.querySelectorAll('#heroSlidesWrapper .hero-slide');
    if (slides.length <= 1) return;
    clearInterval(heroAutoTimer);
    heroAutoTimer = setInterval(() => {
        goToHeroSlide(currentHeroIndex + 1);
    }, 5500);
}

// Touch swipe support on mobile/tablet for Hero Slider
(function initHeroTouchSwipe() {
    const slider = document.getElementById('heroBannerSlider');
    if (!slider) return;
    let startX = 0;

    slider.addEventListener('touchstart', (e) => {
        startX = e.changedTouches[0].clientX;
    }, { passive: true });

    slider.addEventListener('touchend', (e) => {
        const diff = e.changedTouches[0].clientX - startX;
        if (Math.abs(diff) > 45) {
            stepHeroSlide(diff < 0 ? 1 : -1);
        }
    }, { passive: true });

    restartHeroAutoplay();
})();

// ================= RESPONSIVE CAROUSEL VISIBILITY & SCROLL =================
function updateCarouselControlsVisibility() {
    document.querySelectorAll('.sh-carousel-wrapper').forEach(wrapper => {
        const trackId = wrapper.getAttribute('data-track-id');
        const track   = document.getElementById(trackId);
        const prevBtn = wrapper.querySelector('.carousel-prev');
        const nextBtn = wrapper.querySelector('.carousel-next');
        if (!track || !prevBtn || !nextBtn) return;

        const hasOverflow = (track.scrollWidth - track.clientWidth) > 8;

        if (hasOverflow) {
            prevBtn.classList.remove('hidden');
            prevBtn.classList.add('grid');
            nextBtn.classList.remove('hidden');
            nextBtn.classList.add('grid');
        } else {
            prevBtn.classList.add('hidden');
            prevBtn.classList.remove('grid');
            nextBtn.classList.add('hidden');
            nextBtn.classList.remove('grid');
        }
    });
}

function scrollCarouselTrack(trackId, direction) {
    const track = document.getElementById(trackId);
    if (!track) return;

    const firstCard = track.firstElementChild;
    if (!firstCard) return;

    const gap = parseFloat(getComputedStyle(track).columnGap || getComputedStyle(track).gap) || 16;
    const step = firstCard.getBoundingClientRect().width + gap;

    track.scrollBy({
        left: direction * step,
        behavior: 'smooth'
    });
}

// ================= SMOOTH FAQ ACCORDION CONTROLLER =================
function toggleSmoothFaq(btn) {
    const card = btn.closest('[data-faq-item]');
    if (!card) return;
    const willOpen = !card.classList.contains('is-open');

    card.classList.toggle('is-open', willOpen);
    btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
}

window.addEventListener('DOMContentLoaded', updateCarouselControlsVisibility);
window.addEventListener('load', updateCarouselControlsVisibility);
window.addEventListener('resize', updateCarouselControlsVisibility);
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>