<?php
// C:\xampp\htdocs\sh-ornate-website\about.php
$pageTitle = 'About Us — SH ORNATE';
require_once __DIR__ . '/includes/header.php';
?>

<div class="ornament py-12 text-center border-b border-[#e8d8b7]">
    <h1 class="display text-4xl">About Us</h1>
    <p class="display mt-2">The Story Behind <span class="text-[#8b5e19]">SH ORNATE</span></p>
</div>

<div class="max-w-5xl mx-auto px-4 sm:px-6 py-10">
    <div class="grid md:grid-cols-2 gap-8 items-center">
        <img class="w-full h-64 object-cover rounded-2xl shadow-lg"
             src="https://images.unsplash.com/photo-1617038220319-276d3cfab638?auto=format&fit=crop&w=1000&q=85" alt="SH ORNATE story" />
        <div>
            <h2 class="display text-2xl mb-3 flex items-center gap-2"><i class="bi bi-book"></i> Our Story</h2>
            <p class="leading-7 text-stone-700">SH ORNATE was born from a simple belief — that every woman deserves to experience the joy of exquisite, on-trend jewellery without compromise. We bring thoughtfully curated designs closer to every celebration.</p>
        </div>
    </div>

    <div class="grid sm:grid-cols-2 gap-5 mt-8">
        <div class="ornament rounded-xl border border-[#ead9b7] p-6">
            <h3 class="display text-xl flex items-center gap-2"><i class="bi bi-eye text-[#a87925]"></i> Our Vision</h3>
            <p class="text-sm mt-2 leading-6">To be a trusted and loved adornment brand, making luxury-style jewellery accessible and meaningful for every woman.</p>
        </div>
        <div class="ornament rounded-xl border border-[#ead9b7] p-6">
            <h3 class="display text-xl flex items-center gap-2"><i class="bi bi-bullseye text-[#a87925]"></i> Our Mission</h3>
            <p class="text-sm mt-2 leading-6">To create and offer high-quality artificial jewellery for every occasion through style, convenience and trust.</p>
        </div>
    </div>

    <div class="text-center py-10">
        <h3 class="display text-2xl">Our Philosophy</h3>
        <p class="mt-2">Luxury to Experience. Freedom to Choose.</p>
        <p class="display text-2xl text-[#7a2535] mt-7 tracking-widest">BEYOND ADORNMENT</p>
        <div class="gold-line max-w-xs mx-auto my-6"></div>
        <h3 class="display text-2xl">Our Brand Promise</h3>
        <p class="mt-2">Curated with Care. Styled with Elegance.</p>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>