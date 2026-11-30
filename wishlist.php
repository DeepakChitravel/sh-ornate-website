<?php
// C:\xampp\htdocs\sh-ornate-website\wishlist.php
require_once __DIR__ . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['wishlist']) || !is_array($_SESSION['wishlist'])) {
    $_SESSION['wishlist'] = [];
}

// AJAX Toggle Handler
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    $pid   = (int)($_POST['product_id'] ?? 0);
    $added = false;

    if ($pid > 0) {
        $_SESSION['wishlist'] = array_values(array_map('intval', $_SESSION['wishlist']));
        $idx = array_search($pid, $_SESSION['wishlist'], true);
        if ($idx !== false) {
            array_splice($_SESSION['wishlist'], $idx, 1);
            $msg = 'Removed from your wishlist';
        } else {
            $_SESSION['wishlist'][] = $pid;
            $added = true;
            $msg   = 'Added to your wishlist';
        }
    } else {
        $msg = 'Invalid item';
    }

    echo json_encode([
        'added'   => $added,
        'count'   => count($_SESSION['wishlist']),
        'message' => $msg
    ]);
    exit;
}

$pageTitle = 'My Wishlist — SH ORNATE';
require_once __DIR__ . '/includes/header.php';

// Helper: Resolve image path safely from website or admin folder
function getWishlistProductImage(?string $path): ?string {
    $path = trim((string)$path);
    if ($path === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $clean = ltrim(str_replace('\\', '/', $path), '/');
    if (file_exists(__DIR__ . '/' . $clean)) {
        return (defined('SITE_URL') ? SITE_URL . '/' : '') . $clean;
    }
    if (file_exists(__DIR__ . '/../sh-ornate-admin/' . $clean)) {
        return (defined('ADMIN_URL') ? ADMIN_URL . '/' : '../sh-ornate-admin/') . $clean;
    }
    if (function_exists('resolveImageUrl')) {
        $resolved = resolveImageUrl($path);
        return $resolved !== '' ? $resolved : null;
    }
    return null;
}

// Helper: Format rental package duration
function formatWishlistDuration(int $days): string {
    if ($days <= 1) return '/ Day';
    if ($days === 7) return '/ 1 Week';
    if ($days === 14) return '/ 2 Weeks';
    return '/ ' . $days . ' Days';
}

// Detect active column & fetch wishlisted products in saved order
$items = [];
$wishlistIds = array_values(array_unique(array_filter(array_map('intval', $_SESSION['wishlist']))));

if (!empty($wishlistIds)) {
    try {
        $productCols = $pdo->query("SHOW COLUMNS FROM `products`")->fetchAll(PDO::FETCH_COLUMN);
        $activeCond  = in_array('is_active', $productCols, true)
            ? "p.is_active = 1"
            : (in_array('status', $productCols, true) ? "p.status = 1" : "1=1");

        $hasProductUnits = (bool)$pdo->query("SHOW TABLES LIKE 'product_units'")->fetchColumn();
        $unitSubquery    = $hasProductUnits
            ? "(SELECT COUNT(*) FROM product_units pu WHERE pu.product_id = p.id) AS physical_units_count"
            : "0 AS physical_units_count";

        $placeholders = implode(',', array_fill(0, count($wishlistIds), '?'));
        $sql = "
            SELECT p.*, c.name AS category_name, c.section AS category_section, $unitSubquery
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE $activeCond AND p.id IN ($placeholders)
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($wishlistIds);
        $fetched = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Preserve order in which items were wishlisted (newest first)
        $byId = [];
        foreach ($fetched as $row) {
            $byId[(int)$row['id']] = $row;
        }
        foreach (array_reverse($wishlistIds) as $id) {
            if (isset($byId[$id])) {
                $items[] = $byId[$id];
            }
        }
    } catch (Throwable $e) {
        $items = [];
    }
}
?>

<section class="max-w-[1440px] mx-auto px-3.5 sm:px-6 lg:px-8 py-7 sm:py-12 min-h-[65vh]">

    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3 pb-5 sm:pb-6 mb-6 sm:mb-8 border-b border-[#ead8b5]">
        <div>
            <span class="inline-flex items-center gap-1.5 text-[10px] sm:text-xs uppercase tracking-[0.22em] text-[#9b742d] font-bold">
                <i class="bi bi-sparkles"></i> Saved Jewellery Edit
            </span>
            <h1 class="display text-2xl sm:text-4xl text-[#1b211f] mt-1 flex items-center gap-2.5">
                <i class="bi bi-heart-fill text-rose-500 text-xl sm:text-3xl"></i>
                <span>My Wishlist</span>
                <span id="wishlistPageCount"
                      class="ml-1 px-2.5 py-0.5 rounded-full bg-[#fff5e1] border border-[#dfc185] text-xs sm:text-sm font-sans font-bold text-[#7c5618]">
                    <?= count($items) ?> <?= count($items) === 1 ? 'Item' : 'Items' ?>
                </span>
            </h1>
        </div>

        <div class="flex items-center gap-3">
            <a href="rent.php"
               class="inline-flex items-center gap-1.5 text-xs sm:text-sm font-semibold text-[#063c37] hover:text-[#a87925] transition">
                <span>Continue Exploring</span>
                <i class="bi bi-arrow-right"></i>
            </a>
        </div>
    </div>

    <!-- Empty State -->
    <div id="wishlistEmptyState"
         class="<?= empty($items) ? '' : 'hidden' ?> ornament rounded-2xl border border-[#ead8b5] px-5 py-12 sm:py-16 text-center max-w-2xl mx-auto shadow-2xs">
        <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-full bg-[#fff5e4] border border-[#dfc185] text-[#a87925] grid place-items-center mx-auto text-2xl sm:text-3xl mb-4">
            <i class="bi bi-heart"></i>
        </div>
        <h2 class="display text-xl sm:text-3xl text-[#1b211f]">Your wishlist is currently empty</h2>
        <p class="text-xs sm:text-sm text-stone-600 max-w-md mx-auto mt-2 leading-relaxed">
            Tap the heart icon on any bridal rental set or handcrafted jewellery piece to save it here for quick comparison and booking.
        </p>
        <div class="flex flex-wrap items-center justify-center gap-3 mt-6">
            <a href="rent.php?mode=rent"
               class="btn-green rounded-full px-5 sm:px-6 py-2.5 sm:py-3 text-xs sm:text-sm font-semibold inline-flex items-center gap-2">
                <i class="bi bi-calendar2-week"></i> Explore Rentals
            </a>
            <a href="rent.php?mode=sale"
               class="btn-gold rounded-full px-5 sm:px-6 py-2.5 sm:py-3 text-xs sm:text-sm font-bold inline-flex items-center gap-2">
                <i class="bi bi-bag-check"></i> Shop Jewellery
            </a>
        </div>
    </div>

    <!-- Responsive Product Grid: 2 cols mobile, 3 cols tablet, 4 cols desktop -->
    <?php if (!empty($items)): ?>
        <div id="wishlistGrid" class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-3 sm:gap-5 lg:gap-6">
            <?php foreach ($items as $p):
                $pid      = (int)$p['id'];
                $rawImg   = $p['image_url'] ?? $p['primary_image'] ?? $p['image'] ?? '';
                $imgUrl   = getWishlistProductImage($rawImg);
                $title    = $p['title'] ?? ($p['name'] ?? 'Jewellery Piece');
                $sku      = $p['sku'] ?? $p['sku_code'] ?? ('SH-' . $pid);
                $catName  = $p['category_name'] ?? 'Jewellery';
                $mode     = strtolower((string)($p['listing_type'] ?? $p['product_type'] ?? ''));
                $catSec   = strtolower((string)($p['category_section'] ?? ''));
                $rent     = (float)($p['rental_rate_per_day'] ?? $p['rental_price'] ?? $p['rent_price'] ?? 0);
                $durDays  = max(1, (int)($p['rental_duration_days'] ?? 1));
                $deposit  = (float)($p['security_deposit'] ?? $p['deposit'] ?? 0);
                $sale     = (float)($p['sale_price'] ?? $p['selling_price'] ?? $p['price'] ?? 0);
                $stock    = (int)($p['stock_qty'] ?? $p['quantity'] ?? 0);
                $unitCnt  = max((int)($p['physical_units_count'] ?? 0), $stock);

                $isSale   = ($mode === 'sale' || $catSec === 'sale' || ($rent <= 0 && $sale > 0));
            ?>
                <article id="wishlist-card-<?= $pid ?>"
                         class="product-card bg-white border border-[#eadfc9] rounded-2xl overflow-hidden flex flex-col justify-between shadow-2xs hover:shadow-md transition-all duration-300">
                    <div>
                        <div class="product-img relative aspect-[4/3.6] cursor-pointer bg-[#f7efe0] m-2 sm:m-2.5 rounded-xl overflow-hidden"
                             onclick="window.location='product.php?id=<?= $pid ?>'">
                            <?php if ($imgUrl !== null): ?>
                                <img src="<?= htmlspecialchars($imgUrl) ?>"
                                     alt="<?= htmlspecialchars($title) ?>"
                                     onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');"
                                     class="w-full h-full object-cover hover:scale-105 transition duration-500"
                                     loading="lazy" />
                                <div class="hidden w-full h-full flex flex-col items-center justify-center bg-gradient-to-br from-[#063c37] to-[#032a26] text-[#f0d48b] p-3 text-center">
                                    <div class="w-11 h-11 sm:w-14 sm:h-14 rounded-full border border-[#c59638]/70 grid place-items-center display text-base sm:text-xl mb-1.5">SH</div>
                                    <span class="display tracking-[0.2em] text-[10px] sm:text-xs uppercase">SH ORNATE</span>
                                    <span class="text-[8px] sm:text-[9px] tracking-[0.22em] text-[#d9bd78]/75 uppercase mt-0.5">Beyond Adornment</span>
                                </div>
                            <?php else: ?>
                                <div class="w-full h-full flex flex-col items-center justify-center bg-gradient-to-br from-[#063c37] to-[#032a26] text-[#f0d48b] p-3 text-center">
                                    <div class="w-11 h-11 sm:w-14 sm:h-14 rounded-full border border-[#c59638]/70 grid place-items-center display text-base sm:text-xl mb-1.5">SH</div>
                                    <span class="display tracking-[0.2em] text-[10px] sm:text-xs uppercase">SH ORNATE</span>
                                    <span class="text-[8px] sm:text-[9px] tracking-[0.22em] text-[#d9bd78]/75 uppercase mt-0.5">Beyond Adornment</span>
                                </div>
                            <?php endif; ?>

                            <!-- Top-Left Rental / Selling Tag -->
                            <div class="absolute top-2 left-2 z-10">
                                <?php if (!$isSale): ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#063c37]/95 text-[#f0d48b] border border-[#c59638]/70 text-[9px] sm:text-[10px] font-bold uppercase tracking-wider shadow-sm">
                                        <i class="bi bi-calendar2-week"></i> Rental
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#f4d889] text-[#1d271f] border border-[#c59638]/50 text-[9px] sm:text-[10px] font-bold uppercase tracking-wider shadow-sm">
                                        <i class="bi bi-bag-check-fill"></i> Selling
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Remove from Wishlist Heart Button -->
                            <button type="button"
                                    title="Remove from Wishlist"
                                    aria-label="Remove from Wishlist"
                                    onclick="event.stopPropagation(); removeWishlistCard(<?= $pid ?>, this)"
                                    class="absolute top-2 right-2 z-10 w-8 h-8 sm:w-9 sm:h-9 bg-white/95 rounded-full text-sm sm:text-base grid place-items-center shadow-sm text-rose-500 hover:bg-rose-50 hover:scale-105 transition">
                                <i class="bi bi-heart-fill"></i>
                            </button>

                            <!-- Bottom Availability Badge -->
                            <div class="absolute bottom-2 left-2 right-2 flex items-center justify-between gap-1 pointer-events-none">
                                <?php if (!$isSale && $unitCnt > 0): ?>
                                    <span class="px-2 py-0.5 rounded-md bg-[#063c37]/90 backdrop-blur-xs text-[#f0d48b] border border-[#c59638]/50 text-[9px] sm:text-[10px] font-semibold">
                                        <?= $unitCnt ?> <?= $unitCnt === 1 ? 'Set' : 'Sets' ?> Ready
                                    </span>
                                <?php elseif ($isSale): ?>
                                    <span class="px-2 py-0.5 rounded-md bg-black/65 backdrop-blur-xs text-white text-[9px] sm:text-[10px] font-medium">
                                        <?= $stock > 0 ? $stock . ' In Stock' : 'Made to Order' ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="px-3 sm:px-4 pt-1 pb-1.5">
                            <a href="product.php?id=<?= $pid ?>"
                               class="display text-sm sm:text-base lg:text-[17px] font-bold text-[#1e1b18] hover:text-[#a87925] transition block line-clamp-1">
                                <?= htmlspecialchars($title) ?>
                            </a>
                            <p class="text-[10px] sm:text-[11px] mt-0.5 text-stone-500 line-clamp-1">
                                <?= htmlspecialchars($catName) ?> • <?= htmlspecialchars($sku) ?>
                            </p>

                            <?php if (!$isSale): ?>
                                <p class="font-bold text-[#8b2432] mt-1.5 text-sm sm:text-base leading-tight">
                                    ₹<?= number_format($rent) ?>
                                    <span class="text-[10px] sm:text-xs text-stone-500 font-normal"><?= htmlspecialchars(formatWishlistDuration($durDays)) ?></span>
                                </p>
                                <?php if ($deposit > 0): ?>
                                    <p class="text-[10px] sm:text-[11px] text-stone-500 mt-0.5 line-clamp-1">
                                        Deposit: ₹<?= number_format($deposit) ?>
                                    </p>
                                <?php endif; ?>
                            <?php else: ?>
                                <p class="font-bold text-[#8b2432] mt-1.5 text-sm sm:text-base leading-tight">
                                    ₹<?= number_format($sale) ?>
                                    <span class="text-[10px] sm:text-xs text-stone-500 font-normal">Buy Price</span>
                                </p>
                                <p class="text-[10px] sm:text-[11px] text-stone-500 mt-0.5">Outright Purchase</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="p-3 sm:p-4 pt-1.5">
                        <a href="product.php?id=<?= $pid ?>"
                           class="<?= $isSale ? 'btn-gold font-bold' : 'btn-green font-semibold' ?> w-full rounded-lg py-2 sm:py-2.5 text-[11px] sm:text-sm flex items-center justify-center gap-1.5">
                            <i class="bi <?= $isSale ? 'bi-bag-check' : 'bi-calendar2-check' ?>"></i>
                            <span><?= $isSale ? 'Buy Now' : 'View Sets & Rent' ?></span>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<script>
async function removeWishlistCard(productId, btnEl) {
    if (!productId) return;
    if (btnEl) btnEl.disabled = true;

    try {
        let data = null;
        if (typeof toggleWishlist === 'function') {
            data = await toggleWishlist(productId, btnEl);
        } else {
            const formData = new FormData();
            formData.append('product_id', productId);
            const res = await fetch('wishlist.php?ajax=1', {
                method: 'POST',
                body: formData
            });
            data = await res.json();
        }

        const card = document.getElementById('wishlist-card-' + productId);
        if (card) {
            card.style.opacity = '0';
            card.style.transform = 'scale(0.95)';
            setTimeout(() => {
                card.remove();
                const grid = document.getElementById('wishlistGrid');
                const remaining = grid ? grid.querySelectorAll('article').length : 0;

                const badge = document.getElementById('wishlistPageCount');
                if (badge) {
                    badge.textContent = remaining + (remaining === 1 ? ' Item' : ' Items');
                }

                // Update any header wishlist count badges if present
                document.querySelectorAll('[data-wishlist-count], #wishlistCount, .wishlist-count').forEach(el => {
                    el.textContent = remaining;
                });

                if (remaining === 0) {
                    if (grid) grid.classList.add('hidden');
                    const emptyState = document.getElementById('wishlistEmptyState');
                    if (emptyState) emptyState.classList.remove('hidden');
                }
            }, 220);
        }
    } catch (err) {
        location.reload();
    }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>