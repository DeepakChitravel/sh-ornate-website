<?php
// C:\xampp\htdocs\sh-ornate-website\my-orders.php
$pageTitle = 'My Orders & Verified Reviews — SH ORNATE';
require_once __DIR__ . '/includes/header.php';

$customerId   = (int)($_SESSION['customer_id'] ?? 0);
$customerName = trim((string)($_SESSION['customer_name'] ?? 'Valued Customer'));

if ($customerId <= 0) {
    echo "<script>window.location.href = 'index.php?auth=login';</script>";
    exit;
}

shEnsureReviewsTable($pdo);

$flashSuccess = '';
$flashError   = '';

// =========================================================================
// HANDLE VERIFIED PURCHASE / RENTAL REVIEW SUBMISSION (POST)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_verified_review'])) {
    $productId   = (int)($_POST['product_id'] ?? 0);
    $orderId     = (int)($_POST['order_id'] ?? 0);
    $orderTypeIn = ($_POST['order_type'] ?? '') === 'rental' ? 'rental' : 'sale';
    $rating      = (int)($_POST['rating'] ?? 5);
    $reviewTitle = trim((string)($_POST['review_title'] ?? ''));
    $reviewText  = trim((string)($_POST['review_text'] ?? ''));

    if ($rating < 1 || $rating > 5) {
        $rating = 5;
    }

    if ($productId <= 0) {
        $flashError = 'Invalid product selected for review.';
    } elseif ($reviewText === '') {
        $flashError = 'Please write a short comment about your jewellery experience.';
    } else {
        $allCustomerItems = shGetCustomerPurchasedItems($pdo, $customerId);
        $matchedOrderItem = null;
        foreach ($allCustomerItems as $ci) {
            if (
                (int)$ci['product_id'] === $productId &&
                ($orderId <= 0 || ((int)$ci['order_id'] === $orderId && (string)$ci['order_type'] === $orderTypeIn))
            ) {
                $matchedOrderItem = $ci;
                break;
            }
        }

        if ($matchedOrderItem === null) {
            $flashError = 'Verification failed: You can only review products you have purchased or rented from SH ORNATE.';
        } else {
            $verifiedOrderId   = (int)$matchedOrderItem['order_id'];
            $verifiedOrderType = ($matchedOrderItem['order_type'] === 'rental') ? 'rental' : 'sale';

            try {
                $chkStmt = $pdo->prepare("
                    SELECT id FROM `product_reviews`
                    WHERE customer_id = :cid
                      AND product_id = :pid
                      AND order_type = :otype
                      AND order_id = :oid
                    LIMIT 1
                ");
                $chkStmt->execute([
                    ':cid'   => $customerId,
                    ':pid'   => $productId,
                    ':otype' => $verifiedOrderType,
                    ':oid'   => $verifiedOrderId,
                ]);
                $existingRevId = (int)$chkStmt->fetchColumn();

                if ($existingRevId > 0) {
                    $upd = $pdo->prepare("
                        UPDATE `product_reviews`
                        SET rating = :rating,
                            review_title = :rtitle,
                            review_text = :rtext,
                            customer_name = :cname,
                            status = 'approved'
                        WHERE id = :id AND customer_id = :cid
                    ");
                    $upd->execute([
                        ':rating' => $rating,
                        ':rtitle' => $reviewTitle !== '' ? mb_substr($reviewTitle, 0, 200) : null,
                        ':rtext'  => $reviewText,
                        ':cname'  => $customerName !== '' ? $customerName : 'Verified Customer',
                        ':id'     => $existingRevId,
                        ':cid'    => $customerId,
                    ]);
                    $flashSuccess = 'Your verified review has been updated. Thank you for sharing your feedback!';
                } else {
                    $ins = $pdo->prepare("
                        INSERT INTO `product_reviews`
                            (product_id, customer_id, order_id, order_type, customer_name, rating, review_title, review_text, verified_purchase, status)
                        VALUES
                            (:pid, :cid, :oid, :otype, :cname, :rating, :rtitle, :rtext, 1, 'approved')
                    ");
                    $ins->execute([
                        ':pid'    => $productId,
                        ':cid'    => $customerId,
                        ':oid'    => $verifiedOrderId,
                        ':otype'  => $verifiedOrderType,
                        ':cname'  => $customerName !== '' ? $customerName : 'Verified Customer',
                        ':rating' => $rating,
                        ':rtitle' => $reviewTitle !== '' ? mb_substr($reviewTitle, 0, 200) : null,
                        ':rtext'  => $reviewText,
                    ]);
                    $flashSuccess = 'Thank you! Your Verified ' . ($verifiedOrderType === 'rental' ? 'Rental' : 'Purchase') . ' review is now live.';
                }
            } catch (Throwable $e) {
                $flashError = 'Unable to save review right now. Please try again.';
            }
        }
    }
}

$ordersList = shGetCustomerPurchasedItems($pdo, $customerId);

$totalOrders   = count($ordersList);
$purchaseCount = 0;
$rentalCount   = 0;
$reviewedCount = 0;
$pendingCount  = 0;

foreach ($ordersList as $item) {
    if (($item['order_type'] ?? 'sale') === 'rental') {
        $rentalCount++;
    } else {
        $purchaseCount++;
    }
    if (!empty($item['review_id'])) {
        $reviewedCount++;
    } else {
        $pendingCount++;
    }
}

function resolveOrderItemImage(?string $raw): ?string {
    $raw = trim((string)$raw);
    if ($raw === '') return null;
    if (preg_match('#^https?://#i', $raw)) return $raw;
    $clean     = ltrim(str_replace('\\', '/', $raw), '/');
    $siteBase  = defined('SITE_URL')  ? rtrim(SITE_URL, '/')  : '/sh-ornate-website';
    $adminBase = defined('ADMIN_URL') ? rtrim(ADMIN_URL, '/') : '/sh-ornate-admin';
    if (file_exists(__DIR__ . '/' . $clean)) {
        return $siteBase . '/' . $clean;
    }
    if (file_exists(__DIR__ . '/../sh-ornate-admin/' . $clean)) {
        return $adminBase . '/' . $clean;
    }
    return $adminBase . '/' . $clean;
}
?>

<section class="max-w-[1280px] mx-auto px-3.5 sm:px-6 py-7 sm:py-10">

    <!-- Page Header Banner -->
    <div class="rounded-2xl border border-[#cfa041]/70 bg-gradient-to-r from-[#063c37] via-[#04322d] to-[#02211e] text-[#fffdf9] p-5 sm:p-7 mb-6 shadow-md">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <p class="uppercase tracking-[0.25em] text-[#e8c879] text-[11px] font-semibold flex items-center gap-1.5">
                    <i class="bi bi-patch-check-fill"></i> Verified Customer Account
                </p>
                <h1 class="display text-2xl sm:text-4xl font-semibold text-[#fdf6e7] mt-1">
                    My Orders &amp; Product Reviews
                </h1>
                <p class="text-xs sm:text-sm text-[#f5ebd2]/85 mt-1">
                    Track your purchased &amp; rented jewellery and leave verified reviews on items you have experienced.
                </p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                <a href="rent.php" class="px-4 py-2 rounded-full bg-[#e5be65] text-[#042c28] text-xs sm:text-sm font-bold hover:brightness-105 transition inline-flex items-center gap-1.5">
                    <i class="bi bi-gem"></i> Explore Jewellery
                </a>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 sm:gap-4 mt-5 pt-5 border-t border-[#c59638]/30">
            <div class="rounded-xl bg-white/5 border border-white/10 px-3.5 py-2.5">
                <p class="text-[11px] text-[#e8c879] uppercase tracking-wider">Total Items</p>
                <p class="text-lg sm:text-2xl font-bold text-white mt-0.5"><?= $totalOrders ?></p>
            </div>
            <div class="rounded-xl bg-white/5 border border-white/10 px-3.5 py-2.5">
                <p class="text-[11px] text-[#e8c879] uppercase tracking-wider">Purchases / Rentals</p>
                <p class="text-lg sm:text-2xl font-bold text-white mt-0.5"><?= $purchaseCount ?> <span class="text-xs font-normal text-white/70">/ <?= $rentalCount ?></span></p>
            </div>
            <div class="rounded-xl bg-white/5 border border-white/10 px-3.5 py-2.5">
                <p class="text-[11px] text-[#e8c879] uppercase tracking-wider">Pending Review</p>
                <p class="text-lg sm:text-2xl font-bold text-[#f7d888] mt-0.5"><?= $pendingCount ?></p>
            </div>
            <div class="rounded-xl bg-white/5 border border-white/10 px-3.5 py-2.5">
                <p class="text-[11px] text-[#e8c879] uppercase tracking-wider">Reviewed</p>
                <p class="text-lg sm:text-2xl font-bold text-emerald-300 mt-0.5"><?= $reviewedCount ?></p>
            </div>
        </div>
    </div>

    <!-- Flash Alerts -->
    <?php if ($flashSuccess !== ''): ?>
        <div class="mb-5 rounded-xl border border-emerald-300 bg-emerald-50 text-emerald-900 px-4 py-3 text-xs sm:text-sm font-medium flex items-center justify-between gap-3">
            <span class="flex items-center gap-2"><i class="bi bi-check-circle-fill text-emerald-600 text-base"></i> <?= htmlspecialchars($flashSuccess) ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-700 hover:text-emerald-950"><i class="bi bi-x-lg"></i></button>
        </div>
    <?php endif; ?>

    <?php if ($flashError !== ''): ?>
        <div class="mb-5 rounded-xl border border-rose-300 bg-rose-50 text-rose-900 px-4 py-3 text-xs sm:text-sm font-medium flex items-center justify-between gap-3">
            <span class="flex items-center gap-2"><i class="bi bi-exclamation-triangle-fill text-rose-600 text-base"></i> <?= htmlspecialchars($flashError) ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="text-rose-700 hover:text-rose-950"><i class="bi bi-x-lg"></i></button>
        </div>
    <?php endif; ?>

    <!-- Filter Tabs -->
    <div class="flex flex-wrap items-center gap-2 mb-5" id="orderFilterTabs">
        <button type="button" onclick="filterCustomerOrders('all', this)"
                class="order-tab-btn active px-4 py-2 rounded-full text-xs sm:text-sm font-bold bg-[#063c37] text-[#fffdf9] border border-[#063c37] transition">
            All Items (<?= $totalOrders ?>)
        </button>
        <button type="button" onclick="filterCustomerOrders('sale', this)"
                class="order-tab-btn px-4 py-2 rounded-full text-xs sm:text-sm font-semibold bg-white text-stone-700 border border-[#eadfc9] hover:border-[#c59638] transition">
            Purchased (<?= $purchaseCount ?>)
        </button>
        <button type="button" onclick="filterCustomerOrders('rental', this)"
                class="order-tab-btn px-4 py-2 rounded-full text-xs sm:text-sm font-semibold bg-white text-stone-700 border border-[#eadfc9] hover:border-[#c59638] transition">
            Rented (<?= $rentalCount ?>)
        </button>
        <button type="button" onclick="filterCustomerOrders('pending_review', this)"
                class="order-tab-btn px-4 py-2 rounded-full text-xs sm:text-sm font-semibold bg-white text-stone-700 border border-[#eadfc9] hover:border-[#c59638] transition">
            Ready to Review (<?= $pendingCount ?>)
        </button>
    </div>

    <!-- Orders List -->
    <?php if (empty($ordersList)): ?>
        <div class="rounded-2xl border border-[#eadfc9] bg-white p-8 sm:p-12 text-center shadow-2xs">
            <div class="w-16 h-16 mx-auto rounded-full bg-[#fff8eb] border border-[#e6cfa3] text-[#a87925] grid place-items-center text-2xl mb-3">
                <i class="bi bi-bag-heart"></i>
            </div>
            <h2 class="display text-2xl font-semibold text-[#1b211f]">No Orders Found Yet</h2>
            <p class="text-xs sm:text-sm text-stone-600 max-w-md mx-auto mt-1.5">
                Once you rent or purchase jewellery from SH ORNATE, your order details and verified review options will appear right here.
            </p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                <a href="rent.php" class="sh-action-btn px-5 py-2.5 rounded-full text-xs sm:text-sm font-bold inline-flex items-center gap-1.5">
                    <span>Browse Rentals</span> <i class="bi bi-arrow-right"></i>
                </a>
                <a href="rent.php?mode=sale" class="px-5 py-2.5 rounded-full border border-[#c59638] text-[#063c37] text-xs sm:text-sm font-bold hover:bg-[#fff8eb] transition">
                    Shop Buying Collection
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="space-y-4" id="customerOrdersContainer">
            <?php foreach ($ordersList as $item):
                $oId        = (int)$item['order_id'];
                $pId        = (int)$item['product_id'];
                $oRef       = (string)($item['order_ref'] ?? ('#' . $oId));
                $oType      = ($item['order_type'] ?? 'sale') === 'rental' ? 'rental' : 'sale';
                $oStatus    = ucfirst(str_replace('_', ' ', (string)($item['order_status'] ?? 'Confirmed')));
                $payStatus  = ucfirst(str_replace('_', ' ', (string)($item['payment_status'] ?? 'Paid')));
                $oDateRaw   = (string)($item['ordered_at'] ?? '');
                $oDateFmt   = $oDateRaw !== '' ? date('d M Y', strtotime($oDateRaw)) : 'Recent';
                $startDate  = !empty($item['start_date']) ? date('d M Y', strtotime((string)$item['start_date'])) : '';
                $endDate    = !empty($item['end_date']) ? date('d M Y', strtotime((string)$item['end_date'])) : '';
                $deposit    = (float)($item['security_deposit'] ?? 0);
                $qty        = max(1, (int)($item['quantity'] ?? 1));
                $price      = (float)($item['item_price'] ?? 0);
                $title      = (string)($item['product_title'] ?? 'Jewellery Piece');
                $imgUrl     = resolveOrderItemImage($item['product_image'] ?? '');
                $isReviewed = !empty($item['review_id']);
                $revRating  = (int)($item['review_rating'] ?? 5);
                $revTitle   = (string)($item['review_title'] ?? '');
                $revText    = (string)($item['review_text'] ?? '');
            ?>
                <div class="customer-order-card rounded-2xl border border-[#eadfc9] bg-white p-4 sm:p-5 shadow-2xs hover:border-[#c59638] transition"
                     data-order-type="<?= htmlspecialchars($oType) ?>"
                     data-reviewed="<?= $isReviewed ? '1' : '0' ?>">

                    <!-- Top Meta Strip -->
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3.5 border-b border-[#f3ead8] text-xs">
                        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                            <span class="font-bold text-[#063c37]"><?= htmlspecialchars(str_starts_with($oRef, '#') ? $oRef : '#' . $oRef) ?></span>
                            <span class="text-stone-400">•</span>
                            <span class="text-stone-600"><i class="bi bi-calendar3 mr-1"></i>Booked <?= htmlspecialchars($oDateFmt) ?></span>
                            <?php if ($oType === 'rental'): ?>
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-[#063c37] text-[#f0d48b] text-[11px] font-bold">
                                    <i class="bi bi-calendar2-week"></i> Rental
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-[#f7e2a8] text-[#1d271f] text-[11px] font-bold">
                                    <i class="bi bi-bag-check-fill"></i> Purchase
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold text-[11px]">
                                <i class="bi bi-check2-circle"></i> <?= htmlspecialchars($oStatus) ?>
                            </span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-stone-100 text-stone-700 border border-stone-200 font-semibold text-[11px]">
                                Payment: <?= htmlspecialchars($payStatus) ?>
                            </span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-900 border border-amber-200 font-semibold text-[11px]">
                                <i class="bi bi-patch-check-fill text-[#c59638]"></i> Verified Customer
                            </span>
                        </div>
                    </div>

                    <!-- Product Row -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="flex items-center gap-3.5 min-w-0">
                            <a href="product.php?id=<?= $pId ?>" class="w-16 h-16 sm:w-20 sm:h-20 rounded-xl bg-[#f5ecdc] border border-[#eadfc9] overflow-hidden shrink-0 block">
                                <?php if ($imgUrl !== null): ?>
                                    <img src="<?= htmlspecialchars($imgUrl) ?>" alt="<?= htmlspecialchars($title) ?>"
                                         onerror="this.style.display='none'"
                                         class="w-full h-full object-cover" />
                                <?php else: ?>
                                    <div class="w-full h-full grid place-items-center bg-[#063c37] text-[#f0d48b] display text-sm font-bold">SH</div>
                                <?php endif; ?>
                            </a>

                            <div class="min-w-0">
                                <a href="product.php?id=<?= $pId ?>" class="font-bold text-sm sm:text-base text-[#1b211f] hover:text-[#a87925] transition line-clamp-1">
                                    <?= htmlspecialchars($title) ?>
                                </a>
                                <p class="text-xs text-stone-600 mt-0.5">
                                    <?php if ($oType === 'rental'): ?>
                                        Rent: <span class="font-bold text-[#8b2432]">₹<?= number_format($price) ?></span>
                                        <?php if ($deposit > 0): ?>
                                            <span class="mx-1.5 text-stone-300">|</span>
                                            Deposit: <span class="font-semibold text-stone-800">₹<?= number_format($deposit) ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        Qty: <span class="font-semibold text-stone-800"><?= $qty ?></span>
                                        <?php if ($price > 0): ?>
                                            <span class="mx-1.5 text-stone-300">|</span>
                                            Amount: <span class="font-bold text-[#8b2432]">₹<?= number_format($price) ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </p>

                                <?php if ($oType === 'rental' && $startDate !== '' && $endDate !== ''): ?>
                                    <p class="text-[11px] text-[#063c37] font-semibold mt-1">
                                        <i class="bi bi-calendar-range mr-1 text-[#a87925]"></i>
                                        Rental Period: <?= htmlspecialchars($startDate) ?> → <?= htmlspecialchars($endDate) ?>
                                    </p>
                                <?php endif; ?>

                                <?php if ($isReviewed): ?>
                                    <div class="mt-2 inline-flex flex-wrap items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[#fffaf0] border border-[#ead8b3] text-xs">
                                        <span class="text-[#f5b301]">
                                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                                <i class="bi <?= $s <= $revRating ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                            <?php endfor; ?>
                                        </span>
                                        <span class="text-stone-700 font-medium truncate max-w-[240px] sm:max-w-md">
                                            "<?= htmlspecialchars($revText) ?>"
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex flex-wrap sm:flex-col items-stretch sm:items-end gap-2 shrink-0">
                            <button type="button"
                                    onclick='openVerifiedReviewModal(<?= json_encode([
                                        "product_id"   => $pId,
                                        "order_id"     => $oId,
                                        "title"        => $title,
                                        "order_ref"    => $oRef,
                                        "order_type"   => $oType,
                                        "rating"       => $isReviewed ? $revRating : 5,
                                        "review_title" => $isReviewed ? $revTitle : "",
                                        "text"         => $isReviewed ? $revText : "",
                                        "is_edit"      => $isReviewed,
                                    ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                    class="<?= $isReviewed
                                        ? 'px-4 py-2 rounded-full border border-[#c59638] bg-[#fffaf0] text-[#063c37] hover:bg-[#f7ebd2]'
                                        : 'sh-action-btn px-4 py-2 rounded-full' ?> text-xs font-bold inline-flex items-center justify-center gap-1.5 transition">
                                <i class="bi <?= $isReviewed ? 'bi-pencil-square' : 'bi-star-fill' ?>"></i>
                                <span><?= $isReviewed ? 'Edit Verified Review' : 'Write Verified Review' ?></span>
                            </button>

                            <a href="product.php?id=<?= $pId ?>"
                               class="px-4 py-1.5 rounded-full border border-stone-200 text-stone-700 hover:bg-stone-50 text-xs font-semibold text-center transition">
                                View Product
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- VERIFIED PURCHASE / RENTAL REVIEW MODAL -->
<div id="verifiedReviewModal"
     class="fixed inset-0 z-50 hidden items-center justify-center p-4 modal-backdrop"
     onclick="if(event.target===this) closeVerifiedReviewModal()">
    <div class="bg-white w-full max-w-lg rounded-2xl border border-[#cfa041] shadow-2xl overflow-hidden">
        <div class="bg-[#063c37] text-[#fffdf9] px-5 py-4 flex items-center justify-between border-b border-[#c59638]/50">
            <div>
                <p class="text-[11px] uppercase tracking-widest text-[#e8c879] font-semibold flex items-center gap-1">
                    <i class="bi bi-patch-check-fill"></i> Verified Customer Review
                </p>
                <h3 id="vrModalHeading" class="display text-xl font-semibold text-white mt-0.5">Rate Your Jewellery</h3>
            </div>
            <button type="button" onclick="closeVerifiedReviewModal()"
                    class="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white grid place-items-center text-sm">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <form method="POST" action="my-orders.php" class="p-5 space-y-4">
            <input type="hidden" name="submit_verified_review" value="1" />
            <input type="hidden" name="product_id" id="vrProductId" value="" />
            <input type="hidden" name="order_id" id="vrOrderId" value="" />
            <input type="hidden" name="order_type" id="vrOrderType" value="sale" />
            <input type="hidden" name="rating" id="vrRatingInput" value="5" />

            <div class="rounded-xl bg-[#fffaf0] border border-[#ead8b3] px-3.5 py-2.5 text-xs">
                <p class="font-bold text-[#1b211f]" id="vrProductTitle">Product Name</p>
                <p class="text-stone-600 mt-0.5" id="vrOrderMeta">Verified Order</p>
            </div>

            <div>
                <label class="block text-xs font-bold text-stone-700 mb-1.5">Your Star Rating *</label>
                <div class="flex items-center gap-2" id="vrStarSelector">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <button type="button" onclick="setVerifiedStarRating(<?= $i ?>)" data-star="<?= $i ?>"
                                class="vr-star-btn text-2xl text-[#f5b301] transition hover:scale-110">
                            <i class="bi bi-star-fill"></i>
                        </button>
                    <?php endfor; ?>
                    <span id="vrRatingLabel" class="ml-2 text-xs font-semibold text-stone-600">5 / 5 — Excellent</span>
                </div>
            </div>

            <div>
                <label for="vrReviewTitle" class="block text-xs font-bold text-stone-700 mb-1">Review Headline (Optional)</label>
                <input type="text" id="vrReviewTitle" name="review_title" maxlength="160"
                       placeholder="e.g., Gorgeous bridal finish & super comfortable!"
                       class="w-full rounded-xl border border-[#dfd2b8] px-3.5 py-2 text-xs sm:text-sm focus:outline-none focus:border-[#063c37]" />
            </div>

            <div>
                <label for="vrReviewText" class="block text-xs font-bold text-stone-700 mb-1">Your Review *</label>
                <textarea id="vrReviewText" name="review_text" rows="4" required
                          placeholder="Share details about the craftsmanship, polish, packaging, or delivery experience..."
                          class="w-full rounded-xl border border-[#dfd2b8] px-3.5 py-2.5 text-xs sm:text-sm focus:outline-none focus:border-[#063c37]"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-2">
                <button type="button" onclick="closeVerifiedReviewModal()"
                        class="px-4 py-2 rounded-full border border-stone-300 text-stone-700 text-xs sm:text-sm font-semibold hover:bg-stone-50">
                    Cancel
                </button>
                <button type="submit"
                        class="sh-action-btn px-5 py-2 rounded-full text-xs sm:text-sm font-bold inline-flex items-center gap-1.5">
                    <i class="bi bi-check2-circle"></i>
                    <span id="vrSubmitBtnText">Submit Verified Review</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const ratingCaptions = {
    1: '1 / 5 — Poor',
    2: '2 / 5 — Fair',
    3: '3 / 5 — Good',
    4: '4 / 5 — Very Good',
    5: '5 / 5 — Excellent'
};

function setVerifiedStarRating(val) {
    const rating = Math.max(1, Math.min(5, parseInt(val, 10) || 5));
    document.getElementById('vrRatingInput').value = rating;
    document.getElementById('vrRatingLabel').textContent = ratingCaptions[rating] || (rating + ' / 5');

    document.querySelectorAll('#vrStarSelector .vr-star-btn').forEach(btn => {
        const s = parseInt(btn.getAttribute('data-star'), 10);
        const icon = btn.querySelector('i');
        if (s <= rating) {
            icon.className = 'bi bi-star-fill';
            btn.classList.add('text-[#f5b301]');
            btn.classList.remove('text-stone-300');
        } else {
            icon.className = 'bi bi-star';
            btn.classList.remove('text-[#f5b301]');
            btn.classList.add('text-stone-300');
        }
    });
}

function openVerifiedReviewModal(data) {
    const modal = document.getElementById('verifiedReviewModal');
    if (!modal) return;

    document.getElementById('vrProductId').value = data.product_id || '';
    document.getElementById('vrOrderId').value = data.order_id || '';
    document.getElementById('vrOrderType').value = data.order_type || 'sale';
    document.getElementById('vrProductTitle').textContent = data.title || 'Jewellery Piece';
    document.getElementById('vrOrderMeta').textContent =
        'Verified ' + (data.order_type === 'rental' ? 'Rental' : 'Purchase') + ' • ' + (data.order_ref || ('#' + (data.order_id || '')));
    document.getElementById('vrReviewTitle').value = data.review_title || '';
    document.getElementById('vrReviewText').value = data.text || '';
    document.getElementById('vrModalHeading').textContent = data.is_edit ? 'Edit Verified Review' : 'Write Verified Review';
    document.getElementById('vrSubmitBtnText').textContent = data.is_edit ? 'Update Review' : 'Submit Verified Review';

    setVerifiedStarRating(data.rating || 5);

    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeVerifiedReviewModal() {
    const modal = document.getElementById('verifiedReviewModal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

function filterCustomerOrders(filterKey, btn) {
    document.querySelectorAll('#orderFilterTabs .order-tab-btn').forEach(b => {
        b.classList.remove('bg-[#063c37]', 'text-[#fffdf9]', 'border-[#063c37]', 'font-bold');
        b.classList.add('bg-white', 'text-stone-700', 'border-[#eadfc9]', 'font-semibold');
    });
    if (btn) {
        btn.classList.remove('bg-white', 'text-stone-700', 'border-[#eadfc9]', 'font-semibold');
        btn.classList.add('bg-[#063c37]', 'text-[#fffdf9]', 'border-[#063c37]', 'font-bold');
    }

    document.querySelectorAll('#customerOrdersContainer .customer-order-card').forEach(card => {
        const type = card.getAttribute('data-order-type');
        const reviewed = card.getAttribute('data-reviewed') === '1';

        let show = true;
        if (filterKey === 'sale') show = (type === 'sale');
        else if (filterKey === 'rental') show = (type === 'rental');
        else if (filterKey === 'pending_review') show = (!reviewed);

        card.style.display = show ? '' : 'none';
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>