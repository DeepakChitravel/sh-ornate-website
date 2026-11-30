<?php
// C:\xampp\htdocs\sh-ornate-website\offers.php
$pageTitle = 'Offers & Promotions — SH ORNATE';
require_once __DIR__ . '/includes/header.php';

// Detect product title column safely
$prodTitleCol = 'title';
try {
    $pCols = $pdo->query("SHOW COLUMNS FROM `products`")->fetchAll(PDO::FETCH_COLUMN);
    $prodTitleCol = in_array('title', $pCols, true) ? 'title' : 'name';
} catch (Throwable $e) {
}

// Fetch active promotions with optional linked product details
$promos = [];
try {
    $promoCols     = $pdo->query("SHOW COLUMNS FROM `promotions`")->fetchAll(PDO::FETCH_COLUMN);
    $hasProductCol = in_array('product_id', $promoCols, true);
    $hasValidFrom  = in_array('valid_from', $promoCols, true);
    $hasValidUntil = in_array('valid_until', $promoCols, true);

    $dateCond = "";
    if ($hasValidFrom) {
        $dateCond .= " AND (pr.valid_from IS NULL OR pr.valid_from <= CURDATE())";
    }
    if ($hasValidUntil) {
        $dateCond .= " AND (pr.valid_until IS NULL OR pr.valid_until >= CURDATE())";
    }

    if ($hasProductCol) {
        $sql = "
            SELECT pr.*, p.`$prodTitleCol` AS product_name, p.sku AS product_sku, p.id AS linked_product_id
            FROM promotions pr
            LEFT JOIN products p ON pr.product_id = p.id
            WHERE pr.is_active = 1 $dateCond
            ORDER BY pr.id DESC
        ";
    } else {
        $sql = "
            SELECT pr.*
            FROM promotions pr
            WHERE pr.is_active = 1 $dateCond
            ORDER BY pr.id DESC
        ";
    }

    $promos = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $promos = [];
}

// Reusable Baroque Gold Corner SVG
function renderOrnateCornerSvg(string $posClass): string {
    return '
    <svg class="ornate-corner ' . $posClass . '" viewBox="0 0 90 90" fill="none" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <linearGradient id="cornerGoldGrad_' . $posClass . '" x1="0" y1="0" x2="90" y2="90" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#FFF2C2"/>
                <stop offset="45%" stop-color="#DFB356"/>
                <stop offset="100%" stop-color="#9A6B19"/>
            </linearGradient>
        </defs>
        <!-- Outer & Inner Frame Lines -->
        <path d="M6 78V18C6 11.3726 11.3726 6 18 6H78" stroke="url(#cornerGoldGrad_' . $posClass . ')" stroke-width="1.8" stroke-linecap="round"/>
        <path d="M11 64V20C11 15.0294 15.0294 11 20 11H64" stroke="#F6DE98" stroke-width="1" stroke-opacity="0.75" stroke-linecap="round"/>
        <!-- Corner Acanthus Scrollwork -->
        <path d="M11 38C18 38 23 33 23 26C23 21 19 18 15 19C12 20 11 23 13 25C15 27 18 26 18 23" stroke="url(#cornerGoldGrad_' . $posClass . ')" stroke-width="1.5" stroke-linecap="round"/>
        <path d="M38 11C38 18 33 23 26 23C21 23 18 19 19 15C20 12 23 11 25 13C27 15 26 18 23 18" stroke="url(#cornerGoldGrad_' . $posClass . ')" stroke-width="1.5" stroke-linecap="round"/>
        <!-- Diagonal Leaf Tip & Pearls -->
        <path d="M14 14C20 14 27 18 30 25C23 24 16 20 14 14Z" fill="url(#cornerGoldGrad_' . $posClass . ')" fill-opacity="0.85"/>
        <path d="M6 48C12 47 16 43 17 37" stroke="#DFB356" stroke-width="1.2" stroke-linecap="round"/>
        <path d="M48 6C47 12 43 16 37 17" stroke="#DFB356" stroke-width="1.2" stroke-linecap="round"/>
        <circle cx="13" cy="13" r="2.2" fill="#FFF3C4"/>
        <circle cx="31" cy="26" r="1.4" fill="#F3D687"/>
        <circle cx="26" cy="31" r="1.4" fill="#F3D687"/>
    </svg>';
}
?>

<style>
    .offers-hero-banner {
        background:
            radial-gradient(circle at 13% 42%, rgba(26, 128, 112, 0.55) 0%, rgba(5, 58, 52, 0) 38%),
            radial-gradient(circle at 22% 55%, rgba(243, 214, 138, 0.16) 0%, rgba(4, 48, 44, 0) 45%),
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

    /* Ornate Golden Filigree Corners */
    .ornate-corner {
        position: absolute;
        width: 56px;
        height: 56px;
        pointer-events: none;
        z-index: 15;
    }
    @media (min-width: 768px) {
        .ornate-corner {
            width: 72px;
            height: 72px;
        }
    }
    .ornate-corner.tl { top: 2px; left: 2px; }
    .ornate-corner.tr { top: 2px; right: 2px; transform: scaleX(-1); }
    .ornate-corner.bl { bottom: 2px; left: 2px; transform: scaleY(-1); }
    .ornate-corner.br { bottom: 2px; right: 2px; transform: scale(-1, -1); }

    .view-offers-pill {
        background: linear-gradient(180deg, #fce6a6 0%, #f1cc6b 52%, #dfa93d 100%);
        color: #161e1b;
        border: 1.5px solid #fff4cf;
        box-shadow: 0 8px 18px -6px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(255, 255, 255, 0.75);
        transition: all 0.25s cubic-bezier(0.2, 0.7, 0.2, 1);
    }
    .view-offers-pill:hover {
        transform: translateY(-1.5px) scale(1.03);
        filter: brightness(1.05);
        box-shadow: 0 12px 24px -6px rgba(235, 190, 82, 0.5);
    }
</style>

<section class="max-w-6xl mx-auto px-3 sm:px-6 py-6 sm:py-10">

    <!-- RESPONSIVE HERO BANNER -->
    <div class="offers-hero-banner rounded-2xl mb-8 sm:mb-10">

        <!-- =============================================================== -->
        <!-- 1. MOBILE BANNER (< md): MATCHES MOBILE REFERENCE IMAGE         -->
        <!-- =============================================================== -->
        <div class="md:hidden px-3.5 py-4 relative">
            <!-- All 4 Baroque Corner Flourishes -->
            <?= renderOrnateCornerSvg('tl') ?>
            <?= renderOrnateCornerSvg('tr') ?>
            <?= renderOrnateCornerSvg('bl') ?>
            <?= renderOrnateCornerSvg('br') ?>

            <!-- Subtle Silk Gold Swirl Behind Boxes -->
            <svg class="absolute inset-0 w-full h-full pointer-events-none opacity-45" viewBox="0 0 400 170" preserveAspectRatio="none">
                <path d="M-10 35 C 45 55, 75 110, 130 165" stroke="#D9AF52" stroke-width="1.2" fill="none" stroke-opacity="0.35"/>
                <path d="M-15 65 C 40 85, 65 130, 105 175" stroke="#F6E09E" stroke-width="0.9" fill="none" stroke-opacity="0.25"/>
            </svg>

            <!-- Top Centered Heading -->
            <h1 class="display text-center text-[1.28rem] leading-tight font-semibold tracking-wide text-[#f7e6b7] drop-shadow-xs relative z-10 mb-2.5">
                Offers &amp; Promotions
            </h1>

            <!-- Horizontal 3-Column Row: Twin Gift Boxes | Copy | Pill Button -->
            <div class="relative z-10 flex items-center justify-between gap-2.5">
                <!-- Left: Twin 3D Shaded Golden Gift Boxes -->
                <div class="shrink-0 w-[94px] -ml-0.5">
                    <svg class="w-full h-auto drop-shadow-[0_10px_14px_rgba(0,0,0,0.55)]" viewBox="0 0 230 165" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <!-- Cream-Gold Box Faces -->
                            <linearGradient id="mFrontShade" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stop-color="#FCE8B2"/>
                                <stop offset="55%" stop-color="#E5BC66"/>
                                <stop offset="100%" stop-color="#BA862B"/>
                            </linearGradient>
                            <linearGradient id="mRightShade" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stop-color="#D7A74C"/>
                                <stop offset="100%" stop-color="#8A5B12"/>
                            </linearGradient>
                            <linearGradient id="mTopShade" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stop-color="#FFF7DC"/>
                                <stop offset="65%" stop-color="#F1D082"/>
                                <stop offset="100%" stop-color="#CFA043"/>
                            </linearGradient>
                            <!-- Metallic Satin Ribbon -->
                            <linearGradient id="mSatinRib" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stop-color="#FFF6CF"/>
                                <stop offset="35%" stop-color="#E7B84B"/>
                                <stop offset="75%" stop-color="#B98222"/>
                                <stop offset="100%" stop-color="#F2CE74"/>
                            </linearGradient>
                            <linearGradient id="mSatinDark" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#C68E28"/>
                                <stop offset="100%" stop-color="#7E510D"/>
                            </linearGradient>
                        </defs>

                        <!-- Ground Contact Shadow -->
                        <ellipse cx="114" cy="150" rx="94" ry="10" fill="rgba(0,0,0,0.45)"/>

                        <!-- ==================== LARGE GIFT BOX ==================== -->
                        <!-- Left/Front Face -->
                        <polygon points="18,68 88,84 88,146 18,128" fill="url(#mFrontShade)"/>
                        <!-- Right Face -->
                        <polygon points="88,84 146,66 146,128 88,146" fill="url(#mRightShade)"/>
                        <!-- Subtle Under-Lid Shadow -->
                        <polygon points="18,68 88,84 146,66 146,72 88,90 18,74" fill="rgba(68, 41, 4, 0.28)"/>

                        <!-- Lid Left/Front Lip -->
                        <polygon points="14,52 88,68 88,83 14,67" fill="url(#mFrontShade)"/>
                        <!-- Lid Right Lip -->
                        <polygon points="88,68 150,50 150,65 88,83" fill="url(#mRightShade)"/>
                        <!-- Lid Top -->
                        <polygon points="14,52 76,35 150,50 88,68" fill="url(#mTopShade)"/>

                        <!-- Vertical Ribbons -->
                        <polygon points="46,59 58,61.6 58,138.3 46,135.2" fill="url(#mSatinRib)"/>
                        <polygon points="112,61 124,57.5 124,134.8 112,138.5" fill="url(#mSatinDark)"/>

                        <!-- Lid Cross Ribbons -->
                        <polygon points="46,59 108,41.5 120,44 58,61.6" fill="url(#mSatinRib)"/>
                        <polygon points="40,44.8 52,41.6 124,57.5 112,61" fill="url(#mSatinRib)"/>

                        <!-- Large 3D Satin Bow -->
                        <!-- Back Loops -->
                        <path d="M81 48 C54 18, 30 34, 65 50 Z" fill="url(#mSatinDark)"/>
                        <path d="M83 48 C110 16, 134 32, 99 50 Z" fill="url(#mSatinDark)"/>
                        <!-- Front Highlight Loops -->
                        <path d="M80 48 C58 24, 38 38, 69 50 Z" fill="url(#mSatinRib)"/>
                        <path d="M84 48 C106 22, 126 36, 95 50 Z" fill="url(#mSatinRib)"/>
                        <!-- Hanging Ribbon Tails -->
                        <path d="M76 50 L60 72 L70 70 L80 52 Z" fill="url(#mSatinRib)"/>
                        <path d="M87 50 L104 71 L94 70 L83 52 Z" fill="url(#mSatinDark)"/>
                        <!-- Center Knot -->
                        <rect x="76" y="43" width="12" height="9" rx="4" fill="url(#mSatinRib)" stroke="#9D6B18" stroke-width="0.6"/>

                        <!-- ==================== SMALL FRONT GIFT BOX ==================== -->
                        <!-- Left/Front Face -->
                        <polygon points="122,106 166,117 166,155 122,143" fill="url(#mFrontShade)"/>
                        <!-- Right Face -->
                        <polygon points="166,117 204,104 204,142 166,155" fill="url(#mRightShade)"/>
                        <!-- Under-Lid Shadow -->
                        <polygon points="122,106 166,117 204,104 204,109 166,122 122,111" fill="rgba(68, 41, 4, 0.28)"/>

                        <!-- Lid Left/Front -->
                        <polygon points="119,95 166,106 166,117 119,106" fill="url(#mFrontShade)"/>
                        <!-- Lid Right -->
                        <polygon points="166,106 207,92 207,103 166,117" fill="url(#mRightShade)"/>
                        <!-- Lid Top -->
                        <polygon points="119,95 160,83 207,92 166,106" fill="url(#mTopShade)"/>

                        <!-- Small Vertical Ribbons -->
                        <polygon points="139,100 147,101.8 147,149.8 139,147.6" fill="url(#mSatinRib)"/>
                        <polygon points="182,100.5 190,97.8 190,146.8 182,149.5" fill="url(#mSatinDark)"/>
                        <!-- Small Cross Ribbons -->
                        <polygon points="139,100 180,87 188,88.5 147,101.8" fill="url(#mSatinRib)"/>
                        <polygon points="136,89.5 144,87.3 190,97.8 182,100.5" fill="url(#mSatinRib)"/>

                        <!-- Small 3D Bow -->
                        <path d="M161 92 C143 72, 129 83, 152 94 Z" fill="url(#mSatinRib)"/>
                        <path d="M164 92 C182 71, 196 82, 173 94 Z" fill="url(#mSatinRib)"/>
                        <path d="M158 94 L149 109 L155 108 L161 95 Z" fill="url(#mSatinRib)"/>
                        <path d="M166 94 L176 108 L170 107 L163 95 Z" fill="url(#mSatinDark)"/>
                        <rect x="158" y="88" width="9" height="7" rx="3" fill="url(#mSatinRib)"/>
                    </svg>
                </div>

                <!-- Center: Complimentary Gifts Copy -->
                <div class="flex-1 min-w-0 text-left">
                    <h2 class="text-[13px] font-bold text-[#f8e7bc] leading-tight">
                        Complimentary Gifts
                    </h2>
                    <p class="text-[10.5px] text-[#f5ebd2]/95 leading-[1.34] mt-0.5">
                        Choose your Gift Category on your order value. The exact gift will be selected by <span class="font-semibold text-[#f8e7bc]">SH ORNATE</span>.
                    </p>
                </div>

                <!-- Right: Compact Golden Pill Button -->
                <div class="shrink-0">
                    <a href="#active-offers-grid"
                       class="view-offers-pill inline-flex items-center gap-1 px-3 py-2 rounded-full text-[11px] font-bold whitespace-nowrap">
                        <span>View Offers</span>
                        <i class="bi bi-chevron-right text-[9px]"></i>
                    </a>
                </div>
            </div>
        </div>

        <!-- =============================================================== -->
        <!-- 2. DESKTOP BANNER (md+): MATCHES DESKTOP REFERENCE IMAGE        -->
        <!-- =============================================================== -->
        <div class="hidden md:flex items-center justify-between gap-6 px-10 lg:px-14 py-4 relative">
            <!-- Bottom-Left & Top-Right Baroque Corners (Exact Desktop Placement) -->
            <?= renderOrnateCornerSvg('bl') ?>
            <?= renderOrnateCornerSvg('tr') ?>

            <!-- Subtle Silk Gold Swirl Behind Left Gift Box -->
            <svg class="absolute left-0 top-0 h-full w-80 pointer-events-none opacity-55" viewBox="0 0 320 130" fill="none">
                <path d="M-10 38 C 65 52, 115 92, 195 128" stroke="#D9AF52" stroke-width="1.3" stroke-opacity="0.35"/>
                <path d="M-15 62 C 55 76, 95 108, 155 132" stroke="#F7E2A3" stroke-width="1" stroke-opacity="0.28"/>
            </svg>

            <!-- Left: Single 3D Shaded Luxury Golden Gift Box -->
            <div class="shrink-0 relative z-10 -my-2">
                <svg class="w-32 lg:w-36 h-auto drop-shadow-[0_14px_20px_rgba(0,0,0,0.55)]" viewBox="0 0 190 165" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <linearGradient id="dFrontShade" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#FCE9B5"/>
                            <stop offset="55%" stop-color="#E6BE68"/>
                            <stop offset="100%" stop-color="#BA862B"/>
                        </linearGradient>
                        <linearGradient id="dRightShade" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#D6A64B"/>
                            <stop offset="100%" stop-color="#875810"/>
                        </linearGradient>
                        <linearGradient id="dTopShade" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#FFF8DF"/>
                            <stop offset="65%" stop-color="#F2D285"/>
                            <stop offset="100%" stop-color="#CFA043"/>
                        </linearGradient>
                        <linearGradient id="dSatinRib" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#FFF7D4"/>
                            <stop offset="38%" stop-color="#E8B94C"/>
                            <stop offset="76%" stop-color="#B88121"/>
                            <stop offset="100%" stop-color="#F4D179"/>
                        </linearGradient>
                        <linearGradient id="dSatinDark" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#C89029"/>
                            <stop offset="100%" stop-color="#7B4E0C"/>
                        </linearGradient>
                    </defs>

                    <!-- Soft Ground Shadow -->
                    <ellipse cx="95" cy="150" rx="74" ry="9" fill="rgba(0,0,0,0.45)"/>

                    <!-- Left/Front Face -->
                    <polygon points="22,68 95,84 95,146 22,128" fill="url(#dFrontShade)"/>
                    <!-- Right Face -->
                    <polygon points="95,84 168,68 168,128 95,146" fill="url(#dRightShade)"/>
                    <!-- Under-Lid Cast Shadow -->
                    <polygon points="22,68 95,84 168,68 168,74 95,90 22,74" fill="rgba(68, 41, 4, 0.3)"/>

                    <!-- Lid Left/Front Lip -->
                    <polygon points="17,52 95,68 95,83 17,67" fill="url(#dFrontShade)"/>
                    <!-- Lid Right Lip -->
                    <polygon points="95,68 173,52 173,67 95,83" fill="url(#dRightShade)"/>
                    <!-- Lid Top -->
                    <polygon points="17,52 95,35 173,52 95,68" fill="url(#dTopShade)"/>

                    <!-- Vertical Ribbons -->
                    <polygon points="52,59 65,61.8 65,138.6 52,135.4" fill="url(#dSatinRib)"/>
                    <polygon points="125,61.8 138,59 138,135.4 125,138.6" fill="url(#dSatinDark)"/>

                    <!-- Lid Cross Ribbons -->
                    <polygon points="52,59 128,42.3 141,45.1 65,61.8" fill="url(#dSatinRib)"/>
                    <polygon points="49,45.1 62,42.3 138,59 125,61.8" fill="url(#dSatinRib)"/>

                    <!-- 3D Luxury Satin Bow -->
                    <!-- Back Loops -->
                    <path d="M93 48 C64 17, 38 34, 76 50 Z" fill="url(#dSatinDark)"/>
                    <path d="M97 48 C126 17, 152 34, 114 50 Z" fill="url(#dSatinDark)"/>
                    <!-- Front Highlight Loops -->
                    <path d="M92 48 C68 23, 46 38, 80 50 Z" fill="url(#dSatinRib)"/>
                    <path d="M98 48 C122 23, 144 38, 110 50 Z" fill="url(#dSatinRib)"/>
                    <!-- Hanging Ribbon Tails -->
                    <path d="M88 50 L71 73 L82 71 L93 52 Z" fill="url(#dSatinRib)"/>
                    <path d="M102 50 L119 73 L108 71 L97 52 Z" fill="url(#dSatinDark)"/>
                    <!-- Center Satin Knot -->
                    <rect x="88" y="43" width="14" height="9.5" rx="4.5" fill="url(#dSatinRib)" stroke="#9D6B18" stroke-width="0.6"/>
                </svg>
            </div>

            <!-- Center: Italic Serif Headline + Subtitle -->
            <div class="text-center flex-1 relative z-10 px-2">
                <h1 class="display italic text-2xl lg:text-[2.15rem] font-medium tracking-wide text-[#f7e6b7] leading-snug drop-shadow-xs">
                    Exclusive Offers &amp; Complimentary Gifts
                </h1>
                <p class="text-sm lg:text-[1.02rem] text-[#f5ebd2]/95 mt-1 tracking-wide">
                    Choose your Gift Category on Eligible Orders.
                </p>
            </div>

            <!-- Right: Golden Pill Button -->
            <div class="shrink-0 relative z-10">
                <a href="#active-offers-grid"
                   class="view-offers-pill inline-flex items-center gap-2 px-6 lg:px-7 py-3 rounded-full text-sm lg:text-[15px] font-bold whitespace-nowrap">
                    <span>View Offers</span>
                    <i class="bi bi-chevron-right text-xs"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- ACTIVE OFFERS & PROMOTIONS LISTING -->
    <div id="active-offers-grid" class="scroll-mt-20">
        <?php if (!empty($promos)): ?>
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2 mb-6">
                <div>
                    <span class="text-xs uppercase tracking-[0.2em] text-[#9b742d] font-bold">Exclusive Privileges</span>
                    <h2 class="display text-2xl sm:text-3xl text-[#1b211f] mt-0.5">Active Offers &amp; Celebration Deals</h2>
                </div>
                <p class="text-xs sm:text-sm text-stone-500">Tap any offer code to copy and apply at checkout</p>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
                <?php foreach ($promos as $pr):
                    $code       = trim((string)($pr['code'] ?? 'SPECIAL OFFER'));
                    $title      = trim((string)($pr['title'] ?? 'Celebration Offer'));
                    $desc       = trim((string)($pr['description'] ?? ''));
                    $discType   = strtolower((string)($pr['discount_type'] ?? ''));
                    $discVal    = (float)($pr['discount_value'] ?? 0);
                    $minOrder   = (float)($pr['min_order_amount'] ?? $pr['min_amount'] ?? 0);
                    $minQty     = (int)($pr['min_quantity'] ?? $pr['buy_qty'] ?? 0);
                    $prodName   = trim((string)($pr['product_name'] ?? ''));
                    $linkedPid  = (int)($pr['linked_product_id'] ?? 0);
                    $validUntil = !empty($pr['valid_until']) ? date('d M Y', strtotime($pr['valid_until'])) : '';

                    $badgeText = 'Special Offer';
                    if ($discType === 'percentage' && $discVal > 0) {
                        $badgeText = rtrim(rtrim(number_format($discVal, 2), '0'), '.') . '% OFF';
                    } elseif (($discType === 'fixed' || $discType === 'flat') && $discVal > 0) {
                        $badgeText = '₹' . number_format($discVal) . ' OFF';
                    } elseif ($discType === 'gift') {
                        $badgeText = 'Free Complimentary Gift';
                    }
                    if ($minQty > 1) {
                        $badgeText = "Buy $minQty+ • " . $badgeText;
                    }
                ?>
                    <div class="bg-white rounded-2xl border border-[#ead8b5] p-6 shadow-xs hover:border-[#c59638] transition flex flex-col justify-between space-y-4">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-3 py-1 rounded-full bg-[#063c37] text-[#f1d58e] text-[11px] font-bold uppercase tracking-wider">
                                    <?= htmlspecialchars($badgeText) ?>
                                </span>
                                <?php if ($validUntil !== ''): ?>
                                    <span class="text-[11px] text-stone-400">Till <?= htmlspecialchars($validUntil) ?></span>
                                <?php endif; ?>
                            </div>

                            <h3 class="display text-xl text-[#1b211f] leading-snug"><?= htmlspecialchars($title) ?></h3>

                            <?php if ($desc !== ''): ?>
                                <p class="text-xs sm:text-sm text-stone-600 leading-relaxed"><?= htmlspecialchars($desc) ?></p>
                            <?php endif; ?>

                            <div class="pt-1 space-y-1 text-xs text-stone-600">
                                <?php if ($prodName !== ''): ?>
                                    <div class="flex items-center gap-1.5 text-[#07564c] font-semibold">
                                        <i class="bi bi-gem"></i>
                                        <span>Valid on: <?= htmlspecialchars($prodName) ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if ($minOrder > 0): ?>
                                    <div class="flex items-center gap-1.5">
                                        <i class="bi bi-bag-check text-[#9b742d]"></i>
                                        <span>Min. order value: <b>₹<?= number_format($minOrder) ?></b></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="pt-3 border-t border-[#f0e5cf] flex items-center justify-between gap-2">
                            <button type="button"
                                    onclick="copyPromoCode('<?= htmlspecialchars(addslashes($code)) ?>', this)"
                                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[#fff6e5] hover:bg-[#faeccf] border border-dashed border-[#c59638] text-xs font-mono font-bold text-[#7a5214] transition">
                                <span><?= htmlspecialchars($code) ?></span>
                                <i class="bi bi-copy"></i>
                            </button>

                            <a href="<?= $linkedPid > 0 ? 'product.php?id=' . $linkedPid : 'rent.php' ?>"
                               class="text-xs font-bold text-[#063c37] hover:text-[#a87925] inline-flex items-center gap-1 transition">
                                <span><?= $linkedPid > 0 ? 'View Piece' : 'Shop Now' ?></span>
                                <i class="bi bi-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="ornament rounded-2xl border border-[#ead8b5] p-8 sm:p-10 text-center max-w-3xl mx-auto">
                <p class="uppercase tracking-widest text-xs text-[#9b742d] font-bold">Celebration Edit</p>
                <h2 class="display text-2xl sm:text-3xl mt-2 text-[#1b211f]">Make every moment memorable.</h2>
                <p class="text-sm text-stone-600 leading-6 mt-3">
                    Complimentary gift tiers are automatically unlocked at checkout based on your total order value. Explore our curated bridal and festive jewellery collections.
                </p>
                <a href="rent.php" class="btn-green rounded-full px-6 py-3 mt-5 text-sm font-semibold inline-flex items-center gap-2">
                    Browse Collection <i class="bi bi-chevron-right"></i>
                </a>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
function copyPromoCode(code, btnEl) {
    if (!code) return;
    navigator.clipboard?.writeText(code);
    const origHtml = btnEl.innerHTML;
    btnEl.innerHTML = `<i class="bi bi-check2 text-emerald-700"></i> <span>Copied!</span>`;
    setTimeout(() => {
        btnEl.innerHTML = origHtml;
    }, 1800);
    if (typeof showToast === 'function') {
        showToast('Promo code copied: ' + code);
    }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>