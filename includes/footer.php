<?php
// C:\xampp\htdocs\sh-ornate-website\includes\footer.php

// Ensure $siteSettings is available even if a page includes footer standalone
if (!isset($siteSettings) || !is_array($siteSettings)) {
    $siteSettings = [];
    if (isset($pdo)) {
        try {
            $siteSettings = $pdo->query("SELECT `setting_key`, `setting_value` FROM `site_settings`")->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (Throwable $e) {}
    }
}

if (!function_exists('validHexColor')) {
    function validHexColor(?string $val, string $fallback): string {
        $v = trim((string)$val);
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $v) ? strtoupper($v) : $fallback;
    }
}

// Brand & Contact Settings
$storeName       = trim((string)($siteSettings['store_name'] ?? '')) ?: 'SH ORNATE';
$storeTagline    = trim((string)($siteSettings['store_tagline'] ?? '')) ?: 'BEYOND ADORNMENT';
$storeAboutShort = trim((string)($siteSettings['footer_about'] ?? '')) ?: 'Curated artificial jewellery for the moments that matter.';
$supportPhone    = trim((string)($siteSettings['support_phone'] ?? '')) ?: '+91 98765 43210';
$supportEmail    = trim((string)($siteSettings['support_email'] ?? '')) ?: 'support@shornate.in';
$whatsappRaw     = trim((string)($siteSettings['whatsapp_number'] ?? '')) ?: '919876543210';
$whatsappClean   = preg_replace('/\D+/', '', $whatsappRaw) ?: '919876543210';
$businessHours   = trim((string)($siteSettings['business_hours'] ?? '')) ?: 'Mon – Sat, 10 AM – 7 PM';
$storeAddress    = trim((string)($siteSettings['store_address'] ?? ''));

// Social Media URLs
$socialInstagram = trim((string)($siteSettings['social_instagram'] ?? '')) ?: 'https://instagram.com';
$socialFacebook  = trim((string)($siteSettings['social_facebook'] ?? ''));
$socialYoutube   = trim((string)($siteSettings['social_youtube'] ?? ''));
$socialPinterest = trim((string)($siteSettings['social_pinterest'] ?? ''));

// Dynamic Colors & Typography
$footerBgColor   = validHexColor($siteSettings['footer_bg_color'] ?? null,   '#063C37');
$footerTextColor = validHexColor($siteSettings['footer_text_color'] ?? null, '#F5EFE6');
$colorGold       = validHexColor($siteSettings['color_gold'] ?? null,        '#C59638');
$fontHeading     = trim((string)($siteSettings['font_heading'] ?? '')) ?: 'Cormorant Garamond';
$fontBody        = trim((string)($siteSettings['font_body'] ?? '')) ?: 'Plus Jakarta Sans';
$fontScale       = (int)($siteSettings['font_scale'] ?? 100);
if ($fontScale < 80 || $fontScale > 130) {
    $fontScale = 100;
}
?>
</main>

<!-- FOOTER (DYNAMIC SETTINGS: COLORS, FONTS, CONTACT, SOCIAL & PAGES) -->
<footer id="siteFooter"
        class="site-footer mt-12 border-t border-[#c59638]/40"
        style="background-color: <?= htmlspecialchars($footerBgColor) ?>; color: <?= htmlspecialchars($footerTextColor) ?>; font-family: '<?= htmlspecialchars($fontBody, ENT_QUOTES) ?>', sans-serif;">

    <div class="max-w-[1440px] mx-auto px-5 sm:px-6 py-10 sm:py-12 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8">

        <!-- Column 1: Brand Identity & Address -->
        <div>
            <div class="display tracking-[.2em] text-xl sm:text-2xl font-bold"
                 style="font-family: '<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', serif; color: <?= htmlspecialchars($footerTextColor) ?>;">
                <?= htmlspecialchars(strtoupper($storeName)) ?>
            </div>
            <p class="text-[11px] tracking-[.28em] uppercase mt-1 font-semibold" style="color: <?= htmlspecialchars($colorGold) ?>;">
                <?= htmlspecialchars($storeTagline) ?>
            </p>
            <p class="text-xs sm:text-sm opacity-80 mt-4 leading-relaxed">
                <?= htmlspecialchars($storeAboutShort) ?>
            </p>
            <?php if ($storeAddress !== ''): ?>
                <p class="text-xs opacity-75 mt-3 flex items-start gap-2 leading-relaxed">
                    <i class="bi bi-geo-alt-fill mt-0.5 shrink-0" style="color: <?= htmlspecialchars($colorGold) ?>;"></i>
                    <span><?= htmlspecialchars($storeAddress) ?></span>
                </p>
            <?php endif; ?>
        </div>

        <!-- Column 2: Explore & Pages -->
        <div>
            <h3 class="display text-lg sm:text-xl font-semibold mb-3.5"
                style="font-family: '<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', serif;">
                Quick Links
            </h3>
            <div class="space-y-2 text-xs sm:text-sm opacity-85">
                <p><a href="index.php" class="hover:opacity-100 transition inline-flex items-center gap-1.5"><i class="bi bi-chevron-right text-[10px]" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> Home</a></p>
                <p><a href="rent.php" class="hover:opacity-100 transition inline-flex items-center gap-1.5"><i class="bi bi-chevron-right text-[10px]" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> Rent Jewellery</a></p>
                <p><a href="rent.php?mode=sale" class="hover:opacity-100 transition inline-flex items-center gap-1.5"><i class="bi bi-chevron-right text-[10px]" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> Buy Jewellery</a></p>
                <p><a href="offers.php" class="hover:opacity-100 transition inline-flex items-center gap-1.5"><i class="bi bi-chevron-right text-[10px]" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> Exclusive Offers</a></p>
                <p><a href="about.php" class="hover:opacity-100 transition inline-flex items-center gap-1.5"><i class="bi bi-chevron-right text-[10px]" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> Our Story</a></p>
            </div>
        </div>

        <!-- Column 3: Customer Care & Policies -->
        <div>
            <h3 class="display text-lg sm:text-xl font-semibold mb-3.5"
                style="font-family: '<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', serif;">
                Customer Care
            </h3>
            <div class="space-y-2 text-xs sm:text-sm opacity-85">
                <p><a href="contact.php" class="hover:opacity-100 transition inline-flex items-center gap-1.5"><i class="bi bi-chevron-right text-[10px]" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> Support &amp; Policies</a></p>
                <p><a href="wishlist.php" class="hover:opacity-100 transition inline-flex items-center gap-1.5"><i class="bi bi-chevron-right text-[10px]" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> My Wishlist</a></p>
                <p><a href="cart.php" class="hover:opacity-100 transition inline-flex items-center gap-1.5"><i class="bi bi-chevron-right text-[10px]" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> Shopping Bag</a></p>
                <p class="flex items-center gap-2 pt-1"><i class="bi bi-clock" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> <span><?= htmlspecialchars($businessHours) ?></span></p>
                <p class="flex items-center gap-2"><i class="bi bi-telephone" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> <a href="tel:<?= htmlspecialchars(preg_replace('/\s+/', '', $supportPhone)) ?>" class="hover:underline"><?= htmlspecialchars($supportPhone) ?></a></p>
                <p class="flex items-center gap-2"><i class="bi bi-envelope" style="color: <?= htmlspecialchars($colorGold) ?>;"></i> <a href="mailto:<?= htmlspecialchars($supportEmail) ?>" class="hover:underline"><?= htmlspecialchars($supportEmail) ?></a></p>
            </div>
        </div>

        <!-- Column 4: Stay Connected & WhatsApp -->
        <div>
            <h3 class="display text-lg sm:text-xl font-semibold mb-3.5"
                style="font-family: '<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', serif;">
                Stay Connected
            </h3>
            <p class="text-xs sm:text-sm opacity-80 mb-3.5 leading-relaxed">
                Follow us for bridal styling inspiration, festive edits, and new arrivals.
            </p>

            <div class="flex flex-wrap items-center gap-2.5 mb-4">
                <?php if ($socialInstagram !== ''): ?>
                    <a href="<?= htmlspecialchars($socialInstagram) ?>" target="_blank" rel="noopener noreferrer"
                       aria-label="Instagram"
                       class="w-9 h-9 rounded-full border border-[#c59638]/70 bg-white/5 hover:bg-white/15 grid place-items-center transition">
                        <i class="bi bi-instagram text-sm" style="color: <?= htmlspecialchars($colorGold) ?>;"></i>
                    </a>
                <?php endif; ?>

                <?php if ($socialFacebook !== ''): ?>
                    <a href="<?= htmlspecialchars($socialFacebook) ?>" target="_blank" rel="noopener noreferrer"
                       aria-label="Facebook"
                       class="w-9 h-9 rounded-full border border-[#c59638]/70 bg-white/5 hover:bg-white/15 grid place-items-center transition">
                        <i class="bi bi-facebook text-sm" style="color: <?= htmlspecialchars($colorGold) ?>;"></i>
                    </a>
                <?php endif; ?>

                <?php if ($socialYoutube !== ''): ?>
                    <a href="<?= htmlspecialchars($socialYoutube) ?>" target="_blank" rel="noopener noreferrer"
                       aria-label="YouTube"
                       class="w-9 h-9 rounded-full border border-[#c59638]/70 bg-white/5 hover:bg-white/15 grid place-items-center transition">
                        <i class="bi bi-youtube text-sm" style="color: <?= htmlspecialchars($colorGold) ?>;"></i>
                    </a>
                <?php endif; ?>

                <?php if ($socialPinterest !== ''): ?>
                    <a href="<?= htmlspecialchars($socialPinterest) ?>" target="_blank" rel="noopener noreferrer"
                       aria-label="Pinterest"
                       class="w-9 h-9 rounded-full border border-[#c59638]/70 bg-white/5 hover:bg-white/15 grid place-items-center transition">
                        <i class="bi bi-pinterest text-sm" style="color: <?= htmlspecialchars($colorGold) ?>;"></i>
                    </a>
                <?php endif; ?>

                <a href="https://wa.me/<?= htmlspecialchars($whatsappClean) ?>" target="_blank" rel="noopener noreferrer"
                   aria-label="WhatsApp"
                   class="w-9 h-9 rounded-full border border-[#c59638]/70 bg-white/5 hover:bg-white/15 grid place-items-center transition">
                    <i class="bi bi-whatsapp text-sm" style="color: <?= htmlspecialchars($colorGold) ?>;"></i>
                </a>
            </div>

            <button type="button" onclick="openAppointment()"
                    class="sh-action-btn btn-gold px-4 py-2 rounded-full text-xs font-bold inline-flex items-center gap-1.5 shadow-sm">
                <i class="bi bi-calendar2-check"></i>
                <span>Book Styling Appointment</span>
            </button>
        </div>
    </div>

    <div class="border-t border-white/10 text-center text-[11px] sm:text-xs opacity-65 py-4 px-4">
        © <?= date('Y') ?> <?= htmlspecialchars(strtoupper($storeName)) ?>. All rights reserved.
    </div>
</footer>

<!-- APPOINTMENT & ENQUIRY MODAL (Connected to Backend) -->
<div id="appointmentModal" class="hidden fixed inset-0 z-[10000] modal-backdrop items-center justify-center p-4"
    onclick="if(event.target===this) closeAppointment()">
    <div class="bg-[#fffaf0] rounded-2xl max-w-md w-full p-6 relative border border-[#c59638] shadow-2xl max-h-[90vh] overflow-y-auto text-[#1b211f]"
         style="font-family: '<?= htmlspecialchars($fontBody, ENT_QUOTES) ?>', sans-serif;">
        <button onclick="closeAppointment()" class="absolute right-4 top-3 text-2xl text-stone-700 hover:text-[#a87925] transition" aria-label="Close">&times;</button>
        <h2 class="display text-2xl mb-1 text-[#063c37]" style="font-family: '<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', serif;">Book an Appointment</h2>
        <p class="text-xs sm:text-sm text-stone-500 mb-5">Our styling team will get back to you.</p>
        <form id="appointmentForm" class="space-y-3 text-xs sm:text-sm">
            <input type="hidden" name="product_interest" id="modalProductInterest" value="" />
            <input name="customer_name" required placeholder="Your name *" class="w-full p-3 border border-[#dfd0ae] rounded-xl bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/40" />
            <input name="phone" required type="tel" placeholder="Phone / WhatsApp number *" class="w-full p-3 border border-[#dfd0ae] rounded-xl bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/40" />
            <input name="email" type="email" placeholder="Email address" class="w-full p-3 border border-[#dfd0ae] rounded-xl bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/40" />
            <input name="event_date" type="date" class="w-full p-3 border border-[#dfd0ae] rounded-xl bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/40" />
            <textarea name="notes" placeholder="What are you looking for?" class="w-full p-3 border border-[#dfd0ae] rounded-xl bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/40" rows="3"></textarea>
            <button type="submit" class="sh-action-btn btn-green w-full rounded-xl py-3 font-semibold flex items-center justify-center gap-2">
                <i class="bi bi-send"></i> <span>Submit Request</span>
            </button>
        </form>
    </div>
</div>

<!-- TOAST -->
<div id="toast" class="fixed bottom-5 left-1/2 -translate-x-1/2 z-[10001] bg-[#063c37] text-white px-5 py-3 rounded-full shadow-lg text-xs sm:text-sm opacity-0 pointer-events-none transition flex items-center gap-2 border border-[#c59638]/50">
    <i class="bi bi-info-circle text-[#f0d48b]"></i> <span>Message</span>
</div>

<!-- ========================================================= -->
<!-- CENTERED AUTH MODAL: LOGIN / REGISTER / FORGOT PASSWORD   -->
<!-- ========================================================= -->
<div id="authModal"
    class="hidden fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-xs p-4 overflow-y-auto">
    <div class="relative w-full max-w-md bg-[#fffdf9] border border-[#dfc896] rounded-2xl shadow-2xl overflow-hidden my-auto text-[#1b211f]"
         style="font-family: '<?= htmlspecialchars($fontBody, ENT_QUOTES) ?>', sans-serif;">

        <!-- Luxury Top Header -->
        <div class="bg-gradient-to-r from-[#063c37] via-[#084d47] to-[#063c37] px-6 py-5 text-center relative border-b border-[#c59638]/50">
            <button type="button" onclick="closeAuthModal()"
                aria-label="Close Login Popup"
                class="absolute top-3.5 right-3.5 w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-[#f0d48b] grid place-items-center transition">
                <i class="bi bi-x-lg text-sm"></i>
            </button>
            <div class="w-11 h-11 rounded-full border border-[#c59638] text-[#f0d48b] grid place-items-center display text-lg mx-auto mb-1.5"
                 style="font-family: '<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', serif;">
                SH
            </div>
            <h3 id="authModalTitle" class="display text-2xl text-white" style="font-family: '<?= htmlspecialchars($fontHeading, ENT_QUOTES) ?>', serif;">Welcome Back</h3>
            <p id="authModalSubtitle" class="text-xs text-[#e8c879]/90 mt-0.5">Sign in to your <?= htmlspecialchars($storeName) ?> account</p>
        </div>

        <!-- Mode Switcher Tabs (Login / Register) -->
        <div id="authTabsBar" class="grid grid-cols-2 bg-[#f7efe0] border-b border-[#ead8b4] text-xs font-bold uppercase tracking-wider">
            <button type="button" id="tabBtnLogin" onclick="switchAuthTab('login')"
                class="py-3 text-[#063c37] border-b-2 border-[#063c37] bg-white transition">
                Login
            </button>
            <button type="button" id="tabBtnRegister" onclick="switchAuthTab('register')"
                class="py-3 text-stone-500 hover:text-[#063c37] border-b-2 border-transparent transition">
                Create Account
            </button>
        </div>

        <!-- Feedback Alert Box -->
        <div id="authAlertBox" class="hidden mx-6 mt-4 px-3.5 py-2.5 rounded-xl text-xs font-semibold"></div>

        <!-- 1. LOGIN FORM -->
        <form id="loginForm" onsubmit="submitAuthForm(event, 'login')" class="p-6 space-y-4 text-xs sm:text-sm">
            <div>
                <label class="block font-semibold text-stone-700 mb-1">Email or Mobile Number *</label>
                <div class="relative">
                    <i class="bi bi-person absolute left-3.5 top-1/2 -translate-y-1/2 text-stone-400"></i>
                    <input type="text" name="identifier" required placeholder="you@example.com or 9876543210"
                        class="w-full pl-10 pr-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
                </div>
            </div>

            <div>
                <div class="flex justify-between items-center mb-1">
                    <label class="font-semibold text-stone-700">Password *</label>
                    <button type="button" onclick="switchAuthTab('forgot')"
                        class="text-xs font-semibold text-[#8b2432] hover:underline">
                        Forgot Password?
                    </button>
                </div>
                <div class="relative">
                    <i class="bi bi-lock absolute left-3.5 top-1/2 -translate-y-1/2 text-stone-400"></i>
                    <input type="password" name="password" id="loginPwdInput" required placeholder="Enter your password"
                        class="w-full pl-10 pr-10 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
                    <button type="button" onclick="togglePwdVisibility('loginPwdInput', this)"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-stone-400 hover:text-stone-700">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <button type="submit" id="loginSubmitBtn"
                class="sh-action-btn btn-green w-full py-3 rounded-xl font-bold text-sm flex items-center justify-center gap-2 shadow-sm">
                <i class="bi bi-box-arrow-in-right"></i> <span>Sign In</span>
            </button>

            <p class="text-center text-xs text-stone-500 pt-1">
                New to <?= htmlspecialchars($storeName) ?>?
                <button type="button" onclick="switchAuthTab('register')" class="font-bold text-[#07564c] hover:underline">
                    Register now
                </button>
            </p>
        </form>

        <!-- 2. REGISTER FORM -->
        <form id="registerForm" onsubmit="submitAuthForm(event, 'register')" class="hidden p-6 space-y-3.5 text-xs sm:text-sm">
            <div>
                <label class="block font-semibold text-stone-700 mb-1">Full Name *</label>
                <input type="text" name="full_name" required placeholder="e.g., Ananya Sharma"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-stone-700 mb-1">Email Address *</label>
                    <input type="email" name="email" required placeholder="you@example.com"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
                </div>
                <div>
                    <label class="block font-semibold text-stone-700 mb-1">Mobile Number *</label>
                    <input type="tel" name="phone" required placeholder="10-digit number"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-stone-700 mb-1">Create Password *</label>
                    <input type="password" name="password" required minlength="6" placeholder="Min 6 characters"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
                </div>
                <div>
                    <label class="block font-semibold text-stone-700 mb-1">Confirm Password *</label>
                    <input type="password" name="confirm_password" required minlength="6" placeholder="Re-enter password"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
                </div>
            </div>

            <button type="submit" id="registerSubmitBtn"
                class="sh-action-btn btn-gold w-full py-3 rounded-xl font-bold text-sm flex items-center justify-center gap-2 shadow-sm">
                <i class="bi bi-person-plus"></i> <span>Create Account</span>
            </button>

            <p class="text-center text-xs text-stone-500 pt-1">
                Already have an account?
                <button type="button" onclick="switchAuthTab('login')" class="font-bold text-[#07564c] hover:underline">
                    Login here
                </button>
            </p>
        </form>

        <!-- 3. FORGOT PASSWORD FORM -->
        <form id="forgotForm" onsubmit="submitAuthForm(event, 'forgot_password')" class="hidden p-6 space-y-3.5 text-xs sm:text-sm">
            <p class="text-xs text-stone-600 bg-[#fff5e3] border border-[#ead8b4] rounded-xl p-3">
                Verify your registered <strong>Email Address</strong> and <strong>Mobile Number</strong> to set a new password immediately.
            </p>

            <div>
                <label class="block font-semibold text-stone-700 mb-1">Registered Email *</label>
                <input type="email" name="email" required placeholder="you@example.com"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
            </div>

            <div>
                <label class="block font-semibold text-stone-700 mb-1">Registered Mobile Number *</label>
                <input type="tel" name="phone" required placeholder="10-digit mobile number"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-stone-700 mb-1">New Password *</label>
                    <input type="password" name="new_password" required minlength="6" placeholder="Min 6 characters"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
                </div>
                <div>
                    <label class="block font-semibold text-stone-700 mb-1">Confirm Password *</label>
                    <input type="password" name="confirm_password" required minlength="6" placeholder="Re-enter password"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-[#dfd0ae] bg-white text-[#1b211f] focus:outline-none focus:ring-2 focus:ring-[#c59638]/50">
                </div>
            </div>

            <button type="submit" id="forgotSubmitBtn"
                class="sh-action-btn btn-green w-full py-3 rounded-xl font-bold text-sm flex items-center justify-center gap-2 shadow-sm">
                <i class="bi bi-shield-lock"></i> <span>Reset Password</span>
            </button>

            <p class="text-center text-xs text-stone-500 pt-1">
                Remembered your password?
                <button type="button" onclick="switchAuthTab('login')" class="font-bold text-[#07564c] hover:underline">
                    Back to Login
                </button>
            </p>
        </form>

    </div>
</div>

<script>
    const authModal = document.getElementById('authModal');

    function openAuthModal(tab = 'login') {
        if (!authModal) return;
        switchAuthTab(tab);
        authModal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeAuthModal() {
        if (!authModal) return;
        authModal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
        hideAuthAlert();
    }

    function switchAuthTab(tab) {
        const loginForm = document.getElementById('loginForm');
        const registerForm = document.getElementById('registerForm');
        const forgotForm = document.getElementById('forgotForm');
        const tabsBar = document.getElementById('authTabsBar');
        const tabLogin = document.getElementById('tabBtnLogin');
        const tabRegister = document.getElementById('tabBtnRegister');
        const title = document.getElementById('authModalTitle');
        const subtitle = document.getElementById('authModalSubtitle');

        hideAuthAlert();
        loginForm.classList.add('hidden');
        registerForm.classList.add('hidden');
        forgotForm.classList.add('hidden');

        if (tab === 'register') {
            tabsBar.classList.remove('hidden');
            registerForm.classList.remove('hidden');
            tabRegister.className = 'py-3 text-[#063c37] border-b-2 border-[#063c37] bg-white transition';
            tabLogin.className = 'py-3 text-stone-500 hover:text-[#063c37] border-b-2 border-transparent transition';
            title.textContent = 'Join <?= addslashes($storeName) ?>';
            subtitle.textContent = 'Create your account to rent & shop curated jewellery';
        } else if (tab === 'forgot') {
            tabsBar.classList.add('hidden');
            forgotForm.classList.remove('hidden');
            title.textContent = 'Reset Password';
            subtitle.textContent = 'Recover access to your <?= addslashes($storeName) ?> account';
        } else {
            tabsBar.classList.remove('hidden');
            loginForm.classList.remove('hidden');
            tabLogin.className = 'py-3 text-[#063c37] border-b-2 border-[#063c37] bg-white transition';
            tabRegister.className = 'py-3 text-stone-500 hover:text-[#063c37] border-b-2 border-transparent transition';
            title.textContent = 'Welcome Back';
            subtitle.textContent = 'Sign in to your <?= addslashes($storeName) ?> account';
        }
    }

    function showAuthAlert(msg, isSuccess = false) {
        const box = document.getElementById('authAlertBox');
        box.textContent = msg;
        box.className = 'mx-6 mt-4 px-3.5 py-2.5 rounded-xl text-xs font-semibold ' +
            (isSuccess ?
                'bg-emerald-50 text-emerald-900 border border-emerald-200' :
                'bg-rose-50 text-rose-800 border border-rose-200');
    }

    function hideAuthAlert() {
        const box = document.getElementById('authAlertBox');
        if (box) box.classList.add('hidden');
    }

    function togglePwdVisibility(inputId, btn) {
        const inp = document.getElementById(inputId);
        if (!inp) return;
        if (inp.type === 'password') {
            inp.type = 'text';
            btn.innerHTML = '<i class="bi bi-eye-slash"></i>';
        } else {
            inp.type = 'password';
            btn.innerHTML = '<i class="bi bi-eye"></i>';
        }
    }

    async function submitAuthForm(e, action) {
        e.preventDefault();
        hideAuthAlert();

        const form = e.target;
        const fd = new FormData(form);
        fd.append('action', action);

        const btn = form.querySelector('button[type="submit"]');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span>Please wait...</span>';

        try {
            const res = await fetch('auth_action.php', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();

            if (data.ok) {
                showAuthAlert(data.message, true);
                if (action === 'forgot_password') {
                    setTimeout(() => {
                        form.reset();
                        switchAuthTab('login');
                        showAuthAlert('Password updated! Please sign in with your new password.', true);
                    }, 1000);
                } else {
                    setTimeout(() => window.location.reload(), 800);
                }
            } else {
                showAuthAlert(data.message || 'Something went wrong.', false);
            }
        } catch (err) {
            showAuthAlert('Network error. Please check your connection and try again.', false);
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }

    if (authModal) {
        authModal.addEventListener('click', e => {
            if (e.target === authModal) closeAuthModal();
        });
    }

    function openNavPopup() {
        const popup = document.getElementById('navPopup');
        if (popup) {
            popup.classList.add('open');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeNavPopup() {
        const popup = document.getElementById('navPopup');
        if (popup) {
            popup.classList.remove('open');
            document.body.style.overflow = '';
        }
    }

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            closeAuthModal();
            closeNavPopup();
            closeAppointment();
        }
    });

    function openAppointment(productTitle = '') {
        const inp = document.getElementById('modalProductInterest');
        if (inp) inp.value = productTitle;
        const modal = document.getElementById('appointmentModal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
    }

    function closeAppointment() {
        const modal = document.getElementById('appointmentModal');
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }

    function showToast(msg) {
        const t = document.getElementById('toast');
        if (!t) return;
        t.querySelector('span').textContent = msg;
        t.classList.remove('opacity-0');
        clearTimeout(t._timeout);
        t._timeout = setTimeout(() => t.classList.add('opacity-0'), 3000);
    }

    async function toggleWishlist(productId, btn = null) {
        try {
            const formData = new FormData();
            formData.append('action', 'toggle');
            formData.append('product_id', productId);
            const res = await fetch('wishlist.php?ajax=1', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            showToast(data.message);
            const wc = document.getElementById('wishCount');
            if (wc) wc.textContent = data.count;
            if (btn) {
                const icon = btn.querySelector('i');
                if (icon) icon.className = data.added ? 'bi bi-heart-fill text-rose-500' : 'bi bi-heart text-stone-800';
            }
        } catch (err) {
            showToast('Unable to update wishlist.');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const form = document.getElementById('appointmentForm');
        if (form) {
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(form);
                fd.append('ajax_enquiry', '1');
                try {
                    const res = await fetch('contact.php', {
                        method: 'POST',
                        body: fd
                    });
                    const data = await res.json();
                    closeAppointment();
                    form.reset();
                    showToast(data.message || 'Thank you! Your appointment request has been received.');
                } catch (err) {
                    closeAppointment();
                    showToast('Thank you! Your appointment request has been received.');
                }
            });
        }
    });

    <?php if (basename($_SERVER['PHP_SELF']) === 'index.php'): ?>
        window.addEventListener('scroll', () => {
            const banner = document.getElementById('brandBanner');
            if (!banner) return;
            if (window.scrollY > 60) banner.classList.add('collapsed');
            else if (window.scrollY <= 20) banner.classList.remove('collapsed');
        }, {
            passive: true
        });
    <?php endif; ?>
</script>
</body>

</html>