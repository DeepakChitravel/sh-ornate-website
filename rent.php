<?php
// C:\xampp\htdocs\sh-ornate-website\rent.php
$mode      = ($_GET['mode'] ?? '') === 'sale' ? 'sale' : 'rent';
$pageTitle = ($mode === 'sale' ? 'Buy Fine Artificial Jewellery' : 'Rent Jewellery') . ' — SH ORNATE';
require_once __DIR__ . '/includes/header.php';

// 1. Inspect `products` columns safely
$productCols = [];
try {
    $productCols = $pdo->query("SHOW COLUMNS FROM `products`")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

$rentPriceCol = in_array('rental_rate_per_day', $productCols, true) ? 'rental_rate_per_day'
    : (in_array('rental_price', $productCols, true) ? 'rental_price' : null);

$salePriceCol = in_array('sale_price', $productCols, true) ? 'sale_price'
    : (in_array('price', $productCols, true) ? 'price' : null);

$depositCol   = in_array('security_deposit', $productCols, true) ? 'security_deposit' : null;
$durationCol  = in_array('rental_duration_days', $productCols, true) ? 'rental_duration_days' : null;
$imageCol     = in_array('image_url', $productCols, true) ? 'image_url'
    : (in_array('image', $productCols, true) ? 'image' : null);

$hasJTypeCol  = in_array('jewellery_type_id', $productCols, true);
$hasOccCol    = in_array('occasion_id', $productCols, true);
$hasStyleCol  = in_array('style', $productCols, true);
$hasColourCol = in_array('colour', $productCols, true);
$hasRatingCol = in_array('rating', $productCols, true);
$hasReviewsCol= in_array('reviews_count', $productCols, true);

$activeCond   = in_array('is_active', $productCols, true)
    ? "p.is_active = 1"
    : (in_array('status', $productCols, true) ? "p.status = 1" : "1=1");

$modeCond = ($mode === 'sale')
    ? "(p.listing_type = 'sale' OR c.section = 'sale')"
    : "(p.listing_type = 'rental' OR c.section = 'rental')";

// 2. Dynamic Min/Max Price Bounds for current mode
$activePriceCol = ($mode === 'sale' ? $salePriceCol : $rentPriceCol);
$priceBounds    = ['min_p' => 300, 'max_p' => 15000];
if ($activePriceCol) {
    try {
        $bStmt = $pdo->query("
            SELECT COALESCE(MIN(NULLIF(p.`$activePriceCol`, 0)), 300) AS min_p,
                   COALESCE(MAX(p.`$activePriceCol`), 15000) AS max_p
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE $activeCond AND $modeCond
        ");
        $rowB = $bStmt->fetch(PDO::FETCH_ASSOC);
        if ($rowB) {
            $priceBounds['min_p'] = max(0, (int)floor((float)$rowB['min_p'] / 100) * 100);
            $priceBounds['max_p'] = max($priceBounds['min_p'] + 500, (int)ceil((float)$rowB['max_p'] / 100) * 100);
        }
    } catch (Throwable $e) {}
}

$sliderFloor = $priceBounds['min_p'];
$sliderCeil  = $priceBounds['max_p'];

// 3. Read Filter Inputs from GET
$q          = trim((string)($_GET['q'] ?? ''));
$startDate  = trim((string)($_GET['start_date'] ?? ''));
$endDate    = trim((string)($_GET['end_date'] ?? ''));
$minPrice   = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? max($sliderFloor, (int)$_GET['min_price']) : $sliderFloor;
$maxPrice   = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? min($sliderCeil, (int)$_GET['max_price']) : $sliderCeil;
if ($minPrice > $maxPrice) {
    [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
}

$selJTypes  = array_values(array_filter(array_map('intval', (array)($_GET['jtype'] ?? []))));
$selOccs    = array_values(array_filter(array_map('intval', (array)($_GET['occ'] ?? []))));
$selStyles  = array_values(array_filter(array_map('trim', (array)($_GET['style'] ?? [])), 'strlen'));
$selColours = array_values(array_filter(array_map('trim', (array)($_GET['colour'] ?? [])), 'strlen'));
$selCats    = array_values(array_filter(array_map('intval', (array)($_GET['cat'] ?? []))));
$sort       = (string)($_GET['sort'] ?? 'relevant');

// 4. Fetch Filter Options + Counts from `categories`
$catSection = ($mode === 'sale') ? 'sale' : 'rental';

$collections = $pdo->prepare("
    SELECT c.id, c.name,
           (SELECT COUNT(*) FROM products p
            WHERE $activeCond AND p.category_id = c.id
              AND (p.listing_type = ? OR c.section = ?)) AS item_count
    FROM categories c
    WHERE c.type = 'category' AND c.section = ? AND c.status = 1
    ORDER BY c.sort_order ASC, c.name ASC
");
$collections->execute([$catSection, $catSection, $catSection]);
$collections = $collections->fetchAll(PDO::FETCH_ASSOC);

$jTypeCountExpr = $hasJTypeCol
    ? "(SELECT COUNT(*) FROM products p LEFT JOIN categories c2 ON p.category_id = c2.id
        WHERE $activeCond AND $modeCond AND p.jewellery_type_id = c.id)"
    : "0";
$jewelleryTypes = $pdo->query("
    SELECT c.id, c.name, $jTypeCountExpr AS item_count
    FROM categories c
    WHERE c.type = 'jewellery_type' AND c.status = 1
    ORDER BY c.sort_order ASC, c.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$occCountExpr = $hasOccCol
    ? "(SELECT COUNT(*) FROM products p LEFT JOIN categories c2 ON p.category_id = c2.id
        WHERE $activeCond AND $modeCond AND p.occasion_id = c.id)"
    : "0";
$occasions = $pdo->query("
    SELECT c.id, c.name, $occCountExpr AS item_count
    FROM categories c
    WHERE c.type = 'occasion' AND c.status = 1
    ORDER BY c.sort_order ASC, c.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$styleCountExpr = $hasStyleCol
    ? "(SELECT COUNT(*) FROM products p LEFT JOIN categories c2 ON p.category_id = c2.id
        WHERE $activeCond AND $modeCond AND p.style = c.name)"
    : "0";
$styles = $pdo->query("
    SELECT c.id, c.name, $styleCountExpr AS item_count
    FROM categories c
    WHERE c.type = 'style' AND c.status = 1
    ORDER BY c.sort_order ASC, c.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$colours = $pdo->query("
    SELECT c.id, c.name, COALESCE(NULLIF(TRIM(c.color_code), ''), '#D4AF37') AS color_code
    FROM categories c
    WHERE c.type = 'colour' AND c.status = 1
    ORDER BY c.sort_order ASC, c.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// 5. Build Product Query
$where  = [$activeCond, $modeCond];
$params = [];

if ($activePriceCol) {
    $where[]  = "(p.`$activePriceCol` >= ? AND p.`$activePriceCol` <= ?)";
    $params[] = $minPrice;
    $params[] = $maxPrice;
}

if ($q !== '') {
    $like = "%$q%";
    $searchParts = ["c.name LIKE ?"];
    $params[] = $like;
    foreach (['title', 'name', 'sku', 'description', 'style', 'colour'] as $sf) {
        if (in_array($sf, $productCols, true)) {
            $searchParts[] = "p.`$sf` LIKE ?";
            $params[] = $like;
        }
    }
    $where[] = "(" . implode(' OR ', $searchParts) . ")";
}

if (!empty($selJTypes) && $hasJTypeCol) {
    $ph = implode(',', array_fill(0, count($selJTypes), '?'));
    $where[] = "p.jewellery_type_id IN ($ph)";
    $params  = array_merge($params, $selJTypes);
}

if (!empty($selOccs) && $hasOccCol) {
    $ph = implode(',', array_fill(0, count($selOccs), '?'));
    $where[] = "p.occasion_id IN ($ph)";
    $params  = array_merge($params, $selOccs);
}

if (!empty($selStyles) && $hasStyleCol) {
    $ph = implode(',', array_fill(0, count($selStyles), '?'));
    $where[] = "p.style IN ($ph)";
    $params  = array_merge($params, $selStyles);
}

if (!empty($selColours) && $hasColourCol) {
    $ph = implode(',', array_fill(0, count($selColours), '?'));
    $where[] = "p.colour IN ($ph)";
    $params  = array_merge($params, $selColours);
}

if (!empty($selCats)) {
    $ph = implode(',', array_fill(0, count($selCats), '?'));
    $where[] = "p.category_id IN ($ph)";
    $params  = array_merge($params, $selCats);
}

// Availability Date Filter (Rent mode)
// Availability Date Filter (Rent mode)
$validDateRange = ($mode === 'rent' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate));
if ($validDateRange) {
    $reqStart = $startDate;
    $reqEnd   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) && $endDate >= $reqStart ? $endDate : $reqStart;

    $rbCols = [];
    try {
        $rbCols = $pdo->query("SHOW COLUMNS FROM `rental_bookings`")->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {}

    if (!empty($rbCols) && in_array('start_date', $rbCols, true) && in_array('end_date', $rbCols, true)) {
        // Detect the exact status column name if one exists
        $rbStatusCol = null;
        foreach (['booking_status', 'rental_status', 'status', 'order_status'] as $candidate) {
            if (in_array($candidate, $rbCols, true)) {
                $rbStatusCol = $candidate;
                break;
            }
        }
        $rbStatusFilter = $rbStatusCol
            ? "AND LOWER(COALESCE(rb.`$rbStatusCol`, '')) NOT IN ('cancelled', 'canceled', 'rejected', 'completed', 'returned')"
            : "";

        // Match via product_id directly OR via physical_units.product_id if physical_unit_id is used
        if (in_array('product_id', $rbCols, true)) {
            $where[] = "
                p.stock_qty > (
                    SELECT COUNT(*) FROM rental_bookings rb
                    WHERE rb.product_id = p.id
                      $rbStatusFilter
                      AND DATE_SUB(rb.start_date, INTERVAL COALESCE(p.buffer_days, 0) DAY) <= ?
                      AND DATE_ADD(rb.end_date, INTERVAL COALESCE(p.buffer_days, 0) DAY) >= ?
                )
            ";
        } elseif (in_array('physical_unit_id', $rbCols, true)) {
            $where[] = "
                p.stock_qty > (
                    SELECT COUNT(*) FROM rental_bookings rb
                    INNER JOIN physical_units pu ON rb.physical_unit_id = pu.id
                    WHERE pu.product_id = p.id
                      $rbStatusFilter
                      AND DATE_SUB(rb.start_date, INTERVAL COALESCE(p.buffer_days, 0) DAY) <= ?
                      AND DATE_ADD(rb.end_date, INTERVAL COALESCE(p.buffer_days, 0) DAY) >= ?
                )
            ";
        } else {
            $where[] = "p.stock_qty > 0";
        }

        if (in_array('product_id', $rbCols, true) || in_array('physical_unit_id', $rbCols, true)) {
            $params[] = $reqEnd;
            $params[] = $reqStart;
        }
    } else {
        $where[] = "p.stock_qty > 0";
    }
}

$orderBy = match ($sort) {
    'low'        => $activePriceCol ? "p.`$activePriceCol` ASC, p.id DESC" : "p.id DESC",
    'high'       => $activePriceCol ? "p.`$activePriceCol` DESC, p.id DESC" : "p.id DESC",
    'newest'     => "p.id DESC",
    'bestselling'=> "p.stock_qty ASC, p.id DESC",
    'popular'    => $hasReviewsCol ? "p.reviews_count DESC, p.id DESC" : "p.id DESC",
    'rating'     => $hasRatingCol ? "p.rating DESC, p.id DESC" : "p.id DESC",
    'available'  => "p.stock_qty DESC, p.id DESC",
    default      => "p.id DESC",
};

$sql = "
    SELECT p.*,
           c.name  AS category_name,
           jt.name AS jewellery_type_name,
           oc.name AS occasion_name
    FROM products p
    LEFT JOIN categories c  ON p.category_id = c.id
    LEFT JOIN categories jt ON " . ($hasJTypeCol ? "p.jewellery_type_id = jt.id" : "1=0") . "
    LEFT JOIN categories oc ON " . ($hasOccCol ? "p.occasion_id = oc.id" : "1=0") . "
    WHERE " . implode(' AND ', $where) . "
    ORDER BY $orderBy
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Helper: Resolve image path cleanly across admin/website folders
if (!function_exists('resolveCatalogueImage')) {
    function resolveCatalogueImage(?string $raw): string {
        $val = trim((string)$raw);
        if ($val === '') {
            return 'https://images.unsplash.com/photo-1611591437281-460bfbe1220a?auto=format&fit=crop&w=900&q=85';
        }
        if (preg_match('#^https?://#i', $val)) {
            return $val;
        }
        $clean = ltrim(str_replace('\\', '/', $val), '/');
        if (is_file(__DIR__ . '/' . $clean)) {
            return $clean;
        }
        if (is_file(dirname(__DIR__) . '/sh-ornate-admin/' . $clean)) {
            return '../sh-ornate-admin/' . $clean;
        }
        return $clean;
    }
}

// Count active filters for mobile drawer badge
$activeFilterCount = count($selJTypes) + count($selOccs) + count($selStyles) + count($selColours) + count($selCats)
    + ($validDateRange ? 1 : 0)
    + (($minPrice > $sliderFloor || $maxPrice < $sliderCeil) ? 1 : 0);

$sortLabels = [
    'relevant'    => 'Most Relevant',
    'low'         => 'Price: Low to High',
    'high'        => 'Price: High to Low',
    'newest'      => 'Newest Arrivals',
    'bestselling' => 'Best Selling',
    'popular'     => 'Most Popular',
    'rating'      => 'Customer Rating',
    'available'   => 'Availability by Date',
];
?>

<style>
    /* Luxury Dual Range Slider */
    .sh-range-wrap {
        position: relative;
        height: 28px;
        display: flex;
        align-items: center;
    }
    .sh-range-track {
        position: absolute;
        left: 0;
        right: 0;
        height: 5px;
        border-radius: 999px;
        background: #e6d5b2;
    }
    .sh-range-fill {
        position: absolute;
        height: 5px;
        border-radius: 999px;
        background: linear-gradient(90deg, #b88424, #d9ab4e);
    }
    .sh-range-input {
        position: absolute;
        width: 100%;
        pointer-events: none;
        -webkit-appearance: none;
        appearance: none;
        background: transparent;
        margin: 0;
    }
    .sh-range-input::-webkit-slider-thumb {
        pointer-events: auto;
        -webkit-appearance: none;
        appearance: none;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: radial-gradient(circle at 35% 35%, #f5d88c, #b5801e);
        border: 2px solid #fffaf0;
        box-shadow: 0 2px 6px rgba(0, 0, 0, .28);
        cursor: pointer;
    }
    .sh-range-input::-moz-range-thumb {
        pointer-events: auto;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: radial-gradient(circle at 35% 35%, #f5d88c, #b5801e);
        border: 2px solid #fffaf0;
        box-shadow: 0 2px 6px rgba(0, 0, 0, .28);
        cursor: pointer;
    }

    /* Custom Scrollbars inside Filter Accordions */
    .filter-scroll::-webkit-scrollbar {
        width: 4px;
    }
    .filter-scroll::-webkit-scrollbar-thumb {
        background: #d7c092;
        border-radius: 999px;
    }

    /* Multi-Colour Swatch */
    .swatch-multi {
        background: conic-gradient(from 0deg, #e11d48, #f59e0b, #10b981, #2563eb, #9333ea, #e11d48);
    }

    /* Mobile Off-Canvas Drawer */
    @media (max-width: 1023px) {
        #filterDrawer {
            position: fixed;
            inset: 0;
            z-index: 60;
            display: none;
            background: rgba(2, 24, 21, 0.58);
            backdrop-filter: blur(4px);
        }
        #filterDrawer.open {
            display: flex;
        }
        #filterDrawerPanel {
            width: 100%;
            max-width: 340px;
            height: 100%;
            overflow-y: auto;
            background: #fff8eb;
            box-shadow: 12px 0 36px rgba(0, 0, 0, 0.25);
            animation: slideFilterIn 0.26s ease-out;
        }
        @keyframes slideFilterIn {
            from { transform: translateX(-100%); }
            to   { transform: translateX(0); }
        }
    }
</style>

<section class="max-w-[1440px] mx-auto px-3.5 sm:px-6 py-6 sm:py-8">

    <!-- PAGE HEADER & BREADCRUMB -->
    <div class="text-center mb-6 sm:mb-8">
        <h1 class="display text-3xl sm:text-4xl lg:text-[42px] font-semibold tracking-tight">
            <?= $mode === 'sale' ? 'Buy Fine Artificial Jewellery' : 'Rent Jewellery' ?>
        </h1>
        <nav aria-label="Breadcrumb" class="text-xs text-stone-500 mt-2 flex items-center justify-center gap-1.5">
            <a href="index.php" class="hover:text-[#a87925] transition">Home</a>
            <i class="bi bi-chevron-right text-[10px]"></i>
            <span class="text-stone-700 font-medium"><?= $mode === 'sale' ? 'Shop Sale' : 'Rent Jewellery' ?></span>
        </nav>

        <!-- Rent / Sale Quick Mode Switcher -->
        <div class="inline-flex items-center gap-1 p-1 mt-4 rounded-full bg-[#f6ebd4] border border-[#e3cfa5]">
            <a href="rent.php"
               class="px-4 py-1.5 rounded-full text-xs font-semibold transition <?= $mode === 'rent' ? 'btn-green shadow-xs' : 'text-stone-700 hover:text-black' ?>">
                Rent Jewellery
            </a>
            <a href="rent.php?mode=sale"
               class="px-4 py-1.5 rounded-full text-xs font-semibold transition <?= $mode === 'sale' ? 'btn-green shadow-xs' : 'text-stone-700 hover:text-black' ?>">
                Buy Jewellery
            </a>
        </div>
    </div>

    <!-- MAIN LAYOUT: LEFT FILTER SIDEBAR + RIGHT PRODUCT GRID -->
    <div class="grid lg:grid-cols-[275px_1fr] gap-6 items-start">

        <!-- FILTER SIDEBAR (Desktop Sticky + Mobile Slide-Over Drawer) -->
        <aside id="filterDrawer" onclick="if(event.target===this) closeFilterDrawer()">
            <div id="filterDrawerPanel" class="lg:rounded-2xl lg:border lg:border-[#e6d5b2] bg-[#fff8eb] p-4 sm:p-5 lg:sticky lg:top-20 shadow-xs">
                <form method="GET" action="rent.php" id="catalogueFilterForm" class="space-y-4">
                    <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>" />
                    <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>" />
                    <?php if ($q !== ''): ?>
                        <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>" />
                    <?php endif; ?>

                    <!-- Filter Header -->
                    <div class="flex items-center justify-between border-b border-[#e6d5b2] pb-3">
                        <div class="flex items-center gap-2 font-bold text-base text-[#1b211f]">
                            <span>Filters</span>
                            <?php if ($activeFilterCount > 0): ?>
                                <span class="px-2 py-0.5 rounded-full bg-[#063c37] text-[#f0d48b] text-[10px] font-bold">
                                    <?= $activeFilterCount ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center gap-3">
                            <a href="rent.php?mode=<?= htmlspecialchars($mode) ?>"
                               class="text-xs font-medium text-[#7c5a1e] underline hover:text-[#063c37] transition">
                                Clear All
                            </a>
                            <button type="button" onclick="closeFilterDrawer()"
                                    class="lg:hidden w-7 h-7 rounded-full border border-[#d9c398] grid place-items-center text-stone-600">
                                <i class="bi bi-x-lg text-xs"></i>
                            </button>
                        </div>
                    </div>

                    <!-- 1. AVAILABILITY DATE (Rent Mode) -->
                    <?php if ($mode === 'rent'): ?>
                    <div class="border-b border-[#e6d5b2] pb-4">
                        <button type="button" onclick="toggleFilterSection('secDate', this)"
                                class="w-full flex items-center justify-between text-left font-bold text-[13px] text-[#1b211f]">
                            <span>Availability Date</span>
                            <i class="bi bi-chevron-up text-xs text-stone-500 transition-transform"></i>
                        </button>
                        <div id="secDate" class="mt-2.5 space-y-2">
                            <div class="relative">
                                <div onclick="document.getElementById('datePickerBox').classList.toggle('hidden')"
                                     class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-white border border-[#dec99e] text-xs text-stone-700 cursor-pointer hover:border-[#c59638] transition">
                                    <span class="flex items-center gap-2 truncate">
                                        <i class="bi bi-calendar3 text-[#a87925]"></i>
                                        <span id="dateSummaryLabel">
                                            <?php if ($validDateRange): ?>
                                                <?= date('d M', strtotime($startDate)) ?><?= ($endDate && $endDate !== $startDate) ? ' – ' . date('d M', strtotime($endDate)) : '' ?>
                                            <?php else: ?>
                                                Select Dates
                                            <?php endif; ?>
                                        </span>
                                    </span>
                                    <i class="bi bi-chevron-down text-[10px] text-stone-400"></i>
                                </div>

                                <div id="datePickerBox" class="<?= $validDateRange ? '' : 'hidden' ?> mt-2 p-2.5 rounded-xl bg-white border border-[#e6d5b2] space-y-2 shadow-xs">
                                    <div>
                                        <label class="block text-[10px] font-semibold text-stone-500 mb-0.5">Event / Start Date</label>
                                        <input type="date" name="start_date" id="startDateInput"
                                               min="<?= date('Y-m-d') ?>"
                                               value="<?= htmlspecialchars($startDate) ?>"
                                               onchange="syncEndDateMin()"
                                               class="w-full border border-[#dfd0ae] rounded-lg px-2.5 py-1.5 text-xs focus:outline-none focus:border-[#c59638]" />
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-semibold text-stone-500 mb-0.5">Return / End Date</label>
                                        <input type="date" name="end_date" id="endDateInput"
                                               min="<?= htmlspecialchars($startDate ?: date('Y-m-d')) ?>"
                                               value="<?= htmlspecialchars($endDate) ?>"
                                               class="w-full border border-[#dfd0ae] rounded-lg px-2.5 py-1.5 text-xs focus:outline-none focus:border-[#c59638]" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- 2. PRICE RANGE (DUAL SLIDER) -->
                    <div class="border-b border-[#e6d5b2] pb-4">
                        <button type="button" onclick="toggleFilterSection('secPrice', this)"
                                class="w-full flex items-center justify-between text-left font-bold text-[13px] text-[#1b211f]">
                            <span>Price Range (<?= $mode === 'sale' ? 'Buy' : 'Rent' ?>)</span>
                            <i class="bi bi-chevron-up text-xs text-stone-500 transition-transform"></i>
                        </button>
                        <div id="secPrice" class="mt-3">
                            <div class="sh-range-wrap">
                                <div class="sh-range-track"></div>
                                <div id="shRangeFill" class="sh-range-fill"></div>
                                <input type="range" id="minPriceSlider" name="min_price"
                                       min="<?= $sliderFloor ?>" max="<?= $sliderCeil ?>" step="100"
                                       value="<?= $minPrice ?>"
                                       oninput="updateDualPriceSlider()"
                                       class="sh-range-input" />
                                <input type="range" id="maxPriceSlider" name="max_price"
                                       min="<?= $sliderFloor ?>" max="<?= $sliderCeil ?>" step="100"
                                       value="<?= $maxPrice ?>"
                                       oninput="updateDualPriceSlider()"
                                       class="sh-range-input" />
                            </div>
                            <div class="flex items-center justify-between text-xs font-semibold text-[#1b211f] mt-1.5">
                                <span id="priceRangeLabel">₹<?= number_format($minPrice) ?> – ₹<?= number_format($maxPrice) ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- 3. JEWELLERY TYPE -->
                    <?php if (!empty($jewelleryTypes)): ?>
                    <div class="border-b border-[#e6d5b2] pb-4">
                        <button type="button" onclick="toggleFilterSection('secJType', this)"
                                class="w-full flex items-center justify-between text-left font-bold text-[13px] text-[#1b211f]">
                            <span>Jewellery Type</span>
                            <i class="bi bi-chevron-up text-xs text-stone-500 transition-transform"></i>
                        </button>
                        <div id="secJType" class="mt-2.5 space-y-2 max-h-44 overflow-y-auto pr-1 filter-scroll text-[13px]">
                            <?php foreach ($jewelleryTypes as $jt):
                                $checked = in_array((int)$jt['id'], $selJTypes, true);
                            ?>
                            <label class="flex items-center justify-between gap-2 cursor-pointer group">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <input type="checkbox" name="jtype[]" value="<?= (int)$jt['id'] ?>"
                                           <?= $checked ? 'checked' : '' ?>
                                           class="w-4 h-4 rounded border-[#cbb382] accent-[#063c37] cursor-pointer" />
                                    <span class="truncate text-stone-700 group-hover:text-[#063c37] <?= $checked ? 'font-semibold text-[#063c37]' : '' ?>">
                                        <?= htmlspecialchars($jt['name']) ?>
                                    </span>
                                </span>
                                <span class="text-xs text-stone-400 shrink-0">(<?= (int)$jt['item_count'] ?>)</span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- 4. OCCASION -->
                    <?php if (!empty($occasions)): ?>
                    <div class="border-b border-[#e6d5b2] pb-4">
                        <button type="button" onclick="toggleFilterSection('secOcc', this)"
                                class="w-full flex items-center justify-between text-left font-bold text-[13px] text-[#1b211f]">
                            <span>Occasion</span>
                            <i class="bi bi-chevron-up text-xs text-stone-500 transition-transform"></i>
                        </button>
                        <div id="secOcc" class="mt-2.5 space-y-2 max-h-44 overflow-y-auto pr-1 filter-scroll text-[13px]">
                            <?php foreach ($occasions as $occ):
                                $checked = in_array((int)$occ['id'], $selOccs, true);
                            ?>
                            <label class="flex items-center justify-between gap-2 cursor-pointer group">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <input type="checkbox" name="occ[]" value="<?= (int)$occ['id'] ?>"
                                           <?= $checked ? 'checked' : '' ?>
                                           class="w-4 h-4 rounded border-[#cbb382] accent-[#063c37] cursor-pointer" />
                                    <span class="truncate text-stone-700 group-hover:text-[#063c37] <?= $checked ? 'font-semibold text-[#063c37]' : '' ?>">
                                        <?= htmlspecialchars($occ['name']) ?>
                                    </span>
                                </span>
                                <span class="text-xs text-stone-400 shrink-0">(<?= (int)$occ['item_count'] ?>)</span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- 5. STYLE -->
                    <?php if (!empty($styles)): ?>
                    <div class="border-b border-[#e6d5b2] pb-4">
                        <button type="button" onclick="toggleFilterSection('secStyle', this)"
                                class="w-full flex items-center justify-between text-left font-bold text-[13px] text-[#1b211f]">
                            <span>Style</span>
                            <i class="bi bi-chevron-up text-xs text-stone-500 transition-transform"></i>
                        </button>
                        <div id="secStyle" class="mt-2.5 space-y-2 max-h-44 overflow-y-auto pr-1 filter-scroll text-[13px]">
                            <?php foreach ($styles as $st):
                                $checked = in_array($st['name'], $selStyles, true);
                            ?>
                            <label class="flex items-center justify-between gap-2 cursor-pointer group">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <input type="checkbox" name="style[]" value="<?= htmlspecialchars($st['name']) ?>"
                                           <?= $checked ? 'checked' : '' ?>
                                           class="w-4 h-4 rounded border-[#cbb382] accent-[#063c37] cursor-pointer" />
                                    <span class="truncate text-stone-700 group-hover:text-[#063c37] <?= $checked ? 'font-semibold text-[#063c37]' : '' ?>">
                                        <?= htmlspecialchars($st['name']) ?>
                                    </span>
                                </span>
                                <span class="text-xs text-stone-400 shrink-0">(<?= (int)$st['item_count'] ?>)</span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- 6. COLOUR SWATCHES -->
                    <?php if (!empty($colours)): ?>
                    <div class="border-b border-[#e6d5b2] pb-4">
                        <button type="button" onclick="toggleFilterSection('secColour', this)"
                                class="w-full flex items-center justify-between text-left font-bold text-[13px] text-[#1b211f]">
                            <span>Colour</span>
                            <i class="bi bi-chevron-up text-xs text-stone-500 transition-transform"></i>
                        </button>
                        <div id="secColour" class="mt-3 flex flex-wrap gap-2.5">
                            <?php foreach ($colours as $col):
                                $cName   = $col['name'];
                                $cHex    = strtoupper(trim($col['color_code']));
                                $isMulti = ($cHex === 'MULTI');
                                $checked = in_array($cName, $selColours, true);
                            ?>
                            <label class="cursor-pointer group relative" title="<?= htmlspecialchars($cName) ?>">
                                <input type="checkbox" name="colour[]" value="<?= htmlspecialchars($cName) ?>"
                                       <?= $checked ? 'checked' : '' ?>
                                       onchange="this.nextElementSibling.classList.toggle('ring-2', this.checked); this.nextElementSibling.classList.toggle('ring-[#063c37]', this.checked); this.nextElementSibling.classList.toggle('ring-offset-2', this.checked);"
                                       class="sr-only" />
                                <span class="w-7 h-7 rounded-full block border border-stone-300 shadow-xs transition-transform group-hover:scale-110 <?= $isMulti ? 'swatch-multi' : '' ?> <?= $checked ? 'ring-2 ring-[#063c37] ring-offset-2 scale-105' : '' ?>"
                                      style="<?= $isMulti ? '' : 'background-color: ' . htmlspecialchars($cHex) . ';' ?>">
                                </span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- 7. COLLECTION -->
                    <?php if (!empty($collections)): ?>
                    <div class="pb-1">
                        <button type="button" onclick="toggleFilterSection('secColl', this)"
                                class="w-full flex items-center justify-between text-left font-bold text-[13px] text-[#1b211f]">
                            <span>Collection</span>
                            <i class="bi bi-chevron-up text-xs text-stone-500 transition-transform"></i>
                        </button>
                        <div id="secColl" class="mt-2.5 space-y-2 max-h-44 overflow-y-auto pr-1 filter-scroll text-[13px]">
                            <?php foreach ($collections as $colItem):
                                $checked = in_array((int)$colItem['id'], $selCats, true);
                            ?>
                            <label class="flex items-center justify-between gap-2 cursor-pointer group">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <input type="checkbox" name="cat[]" value="<?= (int)$colItem['id'] ?>"
                                           <?= $checked ? 'checked' : '' ?>
                                           class="w-4 h-4 rounded border-[#cbb382] accent-[#063c37] cursor-pointer" />
                                    <span class="truncate text-stone-700 group-hover:text-[#063c37] <?= $checked ? 'font-semibold text-[#063c37]' : '' ?>">
                                        <?= htmlspecialchars($colItem['name']) ?>
                                    </span>
                                </span>
                                <span class="text-xs text-stone-400 shrink-0">(<?= (int)$colItem['item_count'] ?>)</span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- APPLY FILTERS CTA -->
                    <div class="pt-2 sticky bottom-0 bg-[#fff8eb] pb-1">
                        <button type="submit" class="btn-green w-full rounded-xl py-2.5 text-xs sm:text-sm font-semibold shadow-sm">
                            Apply Filters
                        </button>
                    </div>
                </form>
            </div>
        </aside>

        <!-- RIGHT: TOP TOOLBAR + PRODUCT GRID -->
        <div class="min-w-0">

            <!-- TOP TOOLBAR: Mobile Filter Trigger + Product Count + Sort Dropdown -->
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <div class="flex items-center gap-3">
                    <!-- Mobile/Tablet Filter Drawer Button -->
                    <button type="button" onclick="openFilterDrawer()"
                            class="lg:hidden inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[#fff8eb] border border-[#dfc99b] text-xs font-bold text-[#1b211f] shadow-2xs">
                        <i class="bi bi-sliders2 text-[#063c37]"></i>
                        <span>Filters</span>
                        <?php if ($activeFilterCount > 0): ?>
                            <span class="px-1.5 py-0.5 rounded-full bg-[#063c37] text-[#f0d48b] text-[10px]">
                                <?= $activeFilterCount ?>
                            </span>
                        <?php endif; ?>
                    </button>

                    <p class="text-sm sm:text-base text-[#1b211f]">
                        <b class="font-bold"><?= count($items) ?></b> <span class="text-stone-600">Products Found</span>
                    </p>
                </div>

                <!-- Custom Luxury Sort Dropdown -->
                <div class="relative ml-auto" id="sortDropdownWrap">
                    <button type="button"
                            onclick="document.getElementById('sortDropdownMenu').classList.toggle('hidden')"
                            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[#fff8eb] border border-[#dec898] text-xs sm:text-sm text-[#1b211f] hover:border-[#c59638] transition shadow-2xs">
                        <span class="text-stone-500">Sort By:</span>
                        <strong class="font-semibold"><?= htmlspecialchars($sortLabels[$sort] ?? 'Most Relevant') ?></strong>
                        <i class="bi bi-chevron-down text-xs text-stone-500 ml-1"></i>
                    </button>

                    <div id="sortDropdownMenu"
                         class="hidden absolute right-0 mt-1.5 w-56 rounded-2xl bg-[#fffaf0] border border-[#dec898] shadow-xl py-1.5 z-30 text-xs sm:text-[13px]">
                        <?php foreach ($sortLabels as $sKey => $sLabel):
                            $qParams = $_GET;
                            $qParams['mode'] = $mode;
                            $qParams['sort'] = $sKey;
                            $sortUrl = 'rent.php?' . http_build_query($qParams);
                            $isCur   = ($sort === $sKey);
                        ?>
                        <a href="<?= htmlspecialchars($sortUrl) ?>"
                           class="flex items-center gap-2.5 px-3.5 py-2 hover:bg-[#f5e7c8] transition <?= $isCur ? 'font-bold text-[#063c37] bg-[#f5e7c8]/60' : 'text-stone-700' ?>">
                            <i class="bi <?= $isCur ? 'bi-check2 text-[#063c37]' : 'bi-chevron-down text-[10px] text-stone-400' ?> w-3.5"></i>
                            <span><?= htmlspecialchars($sLabel) ?></span>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- ACTIVE FILTER CHIPS -->
            <?php if ($activeFilterCount > 0 || $q !== ''): ?>
            <div class="flex flex-wrap items-center gap-2 mb-4 text-xs">
                <?php if ($q !== ''): ?>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white border border-[#e3cfa5] text-stone-700">
                        Search: <b><?= htmlspecialchars($q) ?></b>
                    </span>
                <?php endif; ?>
                <?php if ($validDateRange): ?>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white border border-[#e3cfa5] text-stone-700">
                        <i class="bi bi-calendar2-check text-[#063c37]"></i>
                        <?= date('d M Y', strtotime($startDate)) ?><?= ($endDate && $endDate !== $startDate) ? ' → ' . date('d M Y', strtotime($endDate)) : '' ?>
                    </span>
                <?php endif; ?>
                <?php foreach ($selStyles as $stChip): ?>
                    <span class="px-3 py-1 rounded-full bg-white border border-[#e3cfa5] text-stone-700"><?= htmlspecialchars($stChip) ?></span>
                <?php endforeach; ?>
                <?php foreach ($selColours as $colChip): ?>
                    <span class="px-3 py-1 rounded-full bg-white border border-[#e3cfa5] text-stone-700"><?= htmlspecialchars($colChip) ?></span>
                <?php endforeach; ?>
                <a href="rent.php?mode=<?= htmlspecialchars($mode) ?>" class="text-[#8b2432] font-semibold underline ml-1">Reset All</a>
            </div>
            <?php endif; ?>

            <!-- PRODUCT GRID -->
            <?php if (empty($items)): ?>
                <div class="text-center py-16 px-4 bg-white rounded-2xl border border-[#eadfc9] text-stone-500">
                    <i class="bi bi-gem text-3xl text-[#c59638] block mb-2"></i>
                    <p class="font-semibold text-stone-700">No jewellery matches these filters.</p>
                    <p class="text-xs mt-1">Try adjusting your price range, dates, or clearing selected filters.</p>
                    <a href="rent.php?mode=<?= htmlspecialchars($mode) ?>"
                       class="btn-green inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-semibold mt-4">
                        Reset All Filters
                    </a>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-3.5 sm:gap-5 lg:gap-6">
                    <?php foreach ($items as $p):
                        $rawImg   = $imageCol ? ($p[$imageCol] ?? '') : ($p['primary_image'] ?? ($p['image'] ?? ''));
                        $imgUrl   = resolveCatalogueImage($rawImg);
                        $price    = $activePriceCol ? (float)($p[$activePriceCol] ?? 0) : 0;
                        $deposit  = $depositCol ? (float)($p[$depositCol] ?? 0) : 0;
                        $durDays  = $durationCol ? max(1, (int)($p[$durationCol] ?? 3)) : 3;
                        $title    = $p['title'] ?? ($p['name'] ?? 'Jewellery Piece');
                        $rating   = $hasRatingCol && (float)($p['rating'] ?? 0) > 0 ? number_format((float)$p['rating'], 1) : '4.8';
                        $revCount = $hasReviewsCol && (int)($p['reviews_count'] ?? 0) > 0 ? (int)$p['reviews_count'] : (40 + ((int)$p['id'] * 7) % 90);
                        $isWished = in_array((int)$p['id'], $wishlistIds, true);
                    ?>
                    <article class="product-card overflow-hidden flex flex-col">
                        <!-- Image Container (Only Image Zooms on Hover) -->
                        <div class="product-img relative aspect-[4/4.2] cursor-pointer"
                             onclick="window.location='product.php?id=<?= (int)$p['id'] ?>'">
                            <img src="<?= htmlspecialchars($imgUrl) ?>"
                                 alt="<?= htmlspecialchars($title) ?>"
                                 class="w-full h-full object-cover"
                                 loading="lazy" />

                            <!-- Wishlist Heart Button -->
                            <button type="button"
                                    onclick="event.stopPropagation(); toggleWishlist(<?= (int)$p['id'] ?>, this)"
                                    aria-label="Add to wishlist"
                                    class="absolute top-2.5 right-2.5 sm:top-3 sm:right-3 w-8 h-8 sm:w-9 sm:h-9 bg-white/95 rounded-full text-base sm:text-lg grid place-items-center shadow-sm hover:bg-[#fdf0f3] transition">
                                <i class="<?= $isWished ? 'bi bi-heart-fill text-rose-500' : 'bi bi-heart text-stone-700' ?>"></i>
                            </button>
                        </div>

                        <!-- Card Content -->
                        <div class="p-3 sm:p-4 flex-1 flex flex-col justify-between">
                            <div>
                                <a href="product.php?id=<?= (int)$p['id'] ?>"
                                   class="display text-sm sm:text-lg font-bold leading-snug hover:text-[#a87925] transition line-clamp-1">
                                    <?= htmlspecialchars($title) ?>
                                </a>

                                <!-- Rating Row -->
                                <div class="flex items-center gap-1 mt-1 text-[11px] sm:text-xs">
                                    <i class="bi bi-star-fill text-[#eab308]"></i>
                                    <span class="font-bold"><?= $rating ?></span>
                                    <span class="opacity-65">(<?= $revCount ?>)</span>
                                </div>

                                <!-- Price Row -->
                                <p class="font-bold text-[#991b1b] mt-2 text-sm sm:text-base">
                                    ₹<?= number_format($price) ?>
                                    <span class="text-[11px] sm:text-xs font-normal opacity-75">
                                        <?= $mode === 'sale' ? 'Buy Price' : '/ ' . ($durDays === 1 ? '1 Day' : $durDays . ' Days') ?>
                                    </span>
                                </p>

                                <?php if ($mode !== 'sale' && $deposit > 0): ?>
                                    <p class="text-[10px] sm:text-[11px] opacity-70 mt-0.5">
                                        (Refundable Deposit ₹<?= number_format($deposit) ?>)
                                    </p>
                                <?php endif; ?>
                            </div>

                            <!-- Action Button -->
                            <a href="product.php?id=<?= (int)$p['id'] ?>"
                               class="sh-action-btn btn-green w-full rounded-xl py-2 sm:py-2.5 mt-3 text-xs sm:text-sm font-semibold flex items-center justify-center gap-1.5">
                                <span><?= $mode === 'sale' ? 'Buy Now' : 'Rent Now' ?></span>
                            </a>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<script>
// Dual Price Range Slider Logic
function updateDualPriceSlider() {
    const minEl = document.getElementById('minPriceSlider');
    const maxEl = document.getElementById('maxPriceSlider');
    const fill  = document.getElementById('shRangeFill');
    const label = document.getElementById('priceRangeLabel');
    if (!minEl || !maxEl || !fill || !label) return;

    const floor = parseInt(minEl.min, 10);
    const ceil  = parseInt(minEl.max, 10);
    let minVal  = parseInt(minEl.value, 10);
    let maxVal  = parseInt(maxEl.value, 10);

    if (minVal > maxVal - 100) {
        if (document.activeElement === minEl) {
            minVal = maxVal - 100;
            minEl.value = minVal;
        } else {
            maxVal = minVal + 100;
            maxEl.value = maxVal;
        }
    }

    const span     = Math.max(1, ceil - floor);
    const leftPct  = ((minVal - floor) / span) * 100;
    const rightPct = ((maxVal - floor) / span) * 100;

    fill.style.left  = leftPct + '%';
    fill.style.width = Math.max(0, rightPct - leftPct) + '%';
    label.textContent = '₹' + minVal.toLocaleString('en-IN') + ' – ₹' + maxVal.toLocaleString('en-IN');
}

// Collapsible Sidebar Sections
function toggleFilterSection(secId, btn) {
    const sec  = document.getElementById(secId);
    const icon = btn.querySelector('i');
    if (!sec) return;
    sec.classList.toggle('hidden');
    if (icon) {
        icon.classList.toggle('bi-chevron-up');
        icon.classList.toggle('bi-chevron-down');
    }
}

// Sync Return Date >= Start Date
function syncEndDateMin() {
    const s = document.getElementById('startDateInput');
    const e = document.getElementById('endDateInput');
    if (!s || !e) return;
    if (s.value) {
        e.min = s.value;
        if (e.value && e.value < s.value) {
            e.value = s.value;
        }
    }
}

// Mobile Slide-Over Filter Drawer
function openFilterDrawer() {
    const drawer = document.getElementById('filterDrawer');
    if (drawer) {
        drawer.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
}

function closeFilterDrawer() {
    const drawer = document.getElementById('filterDrawer');
    if (drawer) {
        drawer.classList.remove('open');
        document.body.style.overflow = '';
    }
}

// Close sort dropdown on outside click
document.addEventListener('click', (e) => {
    if (!e.target.closest('#sortDropdownWrap')) {
        document.getElementById('sortDropdownMenu')?.classList.add('hidden');
    }
});

document.addEventListener('DOMContentLoaded', () => {
    updateDualPriceSlider();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>