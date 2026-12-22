<?php
// ==========================================
// FOOTER GALONKU - FULL FILE
// ==========================================
$tahun = date('Y');
?>

<footer class="bg-white border-t-2 border-gray-200 mt-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

        <!-- Baris Utama -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-8">

            <!-- Brand / Deskripsi -->
            <div class="md:col-span-2">
                <a href="../index.php" class="flex items-center gap-2 mb-3">
                    <span class="w-10 h-10 rounded-xl bg-primary text-white flex items-center justify-center shadow-sm">
                        <i class="fa-solid fa-droplet text-lg"></i>
                    </span>
                    <span class="text-xl font-extrabold text-primary">GalonKu</span>
                </a>
                <p class="text-sm text-gray-500 leading-relaxed max-w-md">
                    Platform pemesanan air galon, gas LPG, dan air mineral dari depot terdekat.
                    Praktis, cepat, dan terpercaya untuk kebutuhan harian keluarga Anda.
                </p>

                <!-- Sosial Media -->
                <div class="flex items-center gap-3 mt-4">
                    <a href="https://wa.me/6281234567890" target="_blank" rel="noopener" aria-label="WhatsApp"
                       class="w-9 h-9 rounded-full bg-gray-100 text-gray-500 hover:bg-primary hover:text-white flex items-center justify-center transition">
                        <i class="fa-brands fa-whatsapp"></i>
                    </a>
                    <a href="https://instagram.com/galonku" target="_blank" rel="noopener" aria-label="Instagram"
                       class="w-9 h-9 rounded-full bg-gray-100 text-gray-500 hover:bg-primary hover:text-white flex items-center justify-center transition">
                        <i class="fa-brands fa-instagram"></i>
                    </a>
                    <a href="https://facebook.com/galonku" target="_blank" rel="noopener" aria-label="Facebook"
                       class="w-9 h-9 rounded-full bg-gray-100 text-gray-500 hover:bg-primary hover:text-white flex items-center justify-center transition">
                        <i class="fa-brands fa-facebook-f"></i>
                    </a>
                    <a href="mailto:support@galonku.id" aria-label="Email"
                       class="w-9 h-9 rounded-full bg-gray-100 text-gray-500 hover:bg-primary hover:text-white flex items-center justify-center transition">
                        <i class="fa-solid fa-envelope"></i>
                    </a>
                </div>
            </div>

            <!-- Navigasi -->
            <div>
                <h4 class="text-sm font-bold text-primary mb-3">Navigasi</h4>
                <ul class="space-y-2 text-sm text-gray-500">
                    <li>
                        <a href="../index.php" class="hover:text-primary transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-house text-[10px] text-secondary"></i> Beranda
                        </a>
                    </li>
                    <li>
                        <a href="katalog.php" class="hover:text-primary transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-store text-[10px] text-secondary"></i> Katalog Produk
                        </a>
                    </li>
                    <li>
                        <a href="riwayat.php" class="hover:text-primary transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-clock-rotate-left text-[10px] text-secondary"></i> Riwayat Pesanan
                        </a>
                    </li>
                    <li>
                        <a href="profil.php" class="hover:text-primary transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-user text-[10px] text-secondary"></i> Profil Saya
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Kontak -->
            <div>
                <h4 class="text-sm font-bold text-primary mb-3">Hubungi Kami</h4>
                <ul class="space-y-3 text-sm text-gray-500">
                    <li class="flex items-start gap-2">
                        <i class="fa-solid fa-location-dot text-secondary mt-0.5"></i>
                        <span>Jl. Merdeka No. 123,<br>Indonesia</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fa-solid fa-phone text-secondary mt-0.5"></i>
                        <span>+62 812-3456-7890</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fa-solid fa-envelope text-secondary mt-0.5"></i>
                        <span>support@galonku.id</span>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Garis Pemisah -->
        <div class="border-t border-gray-200 mt-8 pt-5 flex flex-col sm:flex-row items-center justify-between gap-3">
            <p class="text-xs text-gray-400 text-center sm:text-left">
                &copy; <?= $tahun; ?> <span class="font-semibold text-gray-500">GalonKu</span>. Semua hak dilindungi.
            </p>
            <div class="flex items-center gap-4 text-xs text-gray-400">
                <a href="#" class="hover:text-primary transition">Kebijakan Privasi</a>
                <span class="text-gray-300">•</span>
                <a href="#" class="hover:text-primary transition">Syarat &amp; Ketentuan</a>
            </div>
        </div>

    </div>
</footer>