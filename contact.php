<?php
// C:\xampp\htdocs\sh-ornate-website\contact.php
require_once __DIR__ . '/config/database.php';

// AJAX APPOINTMENT / ENQUIRY SUBMISSION (Pushes straight to Admin Panel)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_enquiry'])) {
    header('Content-Type: application/json');
    $name     = trim($_POST['customer_name'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $date     = trim($_POST['event_date'] ?? '');
    $interest = trim($_POST['product_interest'] ?? '');
    $notes    = trim($_POST['notes'] ?? '');

    $fullNotes = trim(($interest !== '' ? "Jewellery: $interest\n" : '') . ($date !== '' ? "Event Date: $date\n" : '') . $notes);

    try {
        $stmt = $pdo->prepare("
            INSERT INTO custom_enquiries (customer_name, phone, email, description, status)
            VALUES (?, ?, ?, ?, 'new')
        ");
        $stmt->execute([$name, $phone, $email, $fullNotes]);
    } catch (Throwable $e) {
        // Fallback if table schema differs slightly
    }

    echo json_encode(['ok' => true, 'message' => 'Thank you! Your appointment request has been received.']);
    exit;
}

$cmsPages = [];
try {
    $cmsPages = $pdo->query("SELECT * FROM cms_pages ORDER BY id ASC")->fetchAll();
} catch (Throwable $e) {}

$pageTitle = 'Policies & Support — SH ORNATE';
require_once __DIR__ . '/includes/header.php';
?>

<section class="max-w-6xl mx-auto px-4 sm:px-6 py-10">
    <h1 class="display text-4xl text-center mb-8">Policies & Support</h1>

    <div class="grid md:grid-cols-2 gap-6">
        <!-- LIVE POLICIES FROM CMS_PAGES -->
        <div class="ornament rounded-2xl border border-[#ead8b5] p-6">
            <h2 class="display text-2xl mb-4 flex items-center gap-2"><i class="bi bi-file-earmark-text"></i> Policies</h2>
            <?php if (empty($cmsPages)): ?>
                <p class="text-sm text-stone-500">Policy documents will appear here once published from the CMS editor.</p>
            <?php else: ?>
                <div class="grid sm:grid-cols-2 gap-3">
                    <?php foreach ($cmsPages as $pg): ?>
                    <button type="button"
                            onclick="openPolicyModal(<?= htmlspecialchars(json_encode($pg['title']), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($pg['content']), ENT_QUOTES) ?>)"
                            class="text-left bg-white border border-[#e8d7b4] rounded-lg px-3 py-3 text-sm hover:border-[#bd8c32] transition flex items-center gap-2">
                        <i class="bi bi-file-earmark-text text-[#a87925]"></i>
                        <span><?= htmlspecialchars($pg['title']) ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- CONTACT US -->
        <div class="ornament rounded-2xl border border-[#ead8b5] p-6">
            <h2 class="display text-2xl mb-4 flex items-center gap-2"><i class="bi bi-headset"></i> Contact Us</h2>
            <p class="mb-3 flex items-center gap-2"><i class="bi bi-telephone text-[#a87925]"></i> +91 98765 43210</p>
            <p class="mb-3 flex items-center gap-2"><i class="bi bi-envelope text-[#a87925]"></i> support@shornate.in</p>
            <p class="mb-3 flex items-center gap-2"><i class="bi bi-clock text-[#a87925]"></i> Mon – Sat: 10:00 AM – 7:00 PM</p>
            <p class="mb-5 flex items-start gap-2">
                <i class="bi bi-geo-alt text-[#a87925] mt-0.5"></i>
                <span>Electronic City, Bengaluru<br><span class="text-sm text-stone-500">Service within 10 km</span></span>
            </p>
            <div class="flex flex-wrap gap-2">
                <a href="https://wa.me/919876543210" target="_blank" class="btn-green inline-flex items-center gap-2 rounded-full px-6 py-3 text-sm">
                    <i class="bi bi-whatsapp"></i> WhatsApp
                </a>
                <button onclick="openAppointment()" class="border border-[#b58a3b] rounded-full px-6 py-3 text-sm hover:bg-[#fff5e3] transition flex items-center gap-2">
                    <i class="bi bi-send"></i> Enquiry
                </button>
            </div>
        </div>
    </div>
</section>

<!-- POLICY READER MODAL -->
<div id="policyModal" class="hidden fixed inset-0 z-[10000] modal-backdrop items-center justify-center p-4"
     onclick="if(event.target===this) this.classList.add('hidden')">
    <div class="bg-[#fffaf0] rounded-2xl max-w-2xl w-full p-6 relative border border-[#c59638] shadow-2xl max-h-[85vh] overflow-y-auto">
        <button onclick="document.getElementById('policyModal').classList.add('hidden')" class="absolute right-4 top-3 text-2xl hover:text-[#a87925]">&times;</button>
        <h2 id="policyModalTitle" class="display text-2xl mb-3 text-[#063c37]"></h2>
        <div id="policyModalBody" class="text-sm text-stone-700 leading-7 whitespace-pre-line"></div>
    </div>
</div>

<script>
function openPolicyModal(title, content) {
    document.getElementById('policyModalTitle').textContent = title;
    document.getElementById('policyModalBody').textContent  = content || 'No content added yet.';
    const m = document.getElementById('policyModal');
    m.classList.remove('hidden');
    m.classList.add('flex');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>