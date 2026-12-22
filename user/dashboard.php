<?php
session_start();
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../media_helper.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../login.php?pesan=belum_login");
    exit();
}

$username = $_SESSION['username'];
$id_user  = (int) $_SESSION['id_user'];

// Sinkronisasi role terbaru dari DB jika pengajuan agent baru disetujui admin
$q_role_now = mysqli_query($koneksi, "SELECT id_role FROM users WHERE id_user = '$id_user' LIMIT 1");
if ($q_role_now && ($d_role_now = mysqli_fetch_assoc($q_role_now))) {
    if ((string) $d_role_now['id_role'] === '2') {
        $_SESSION['id_role'] = 2;
        header("location:../agent/dashboard.php?pesan=upgrade_agent_berhasil");
        exit();
    }
}

// Ambil status pengajuan agent terbaru (jika ada)
$q_agent_req = mysqli_query($koneksi, "SELECT status FROM agent_requests WHERE id_user = '$id_user' ORDER BY id_request DESC LIMIT 1");
$agent_req_status = '';
if ($q_agent_req && ($d_agent_req = mysqli_fetch_assoc($q_agent_req))) {
    $agent_req_status = (string) $d_agent_req['status'];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>

<body class="font-sans antialiased bg-surface">

    <?php include '../layout/navbar.php'; ?>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-6">
            <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-1">Dashboard</h1>
            <p class="text-sm text-gray-500">Halo <span class="font-semibold capitalize"><?= htmlspecialchars($username); ?></span>, temukan kebutuhan air dan gasmu di sini.</p>
        </div>
   
        <div class="bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF] rounded-3xl p-6 md:p-8 mb-8 relative overflow-hidden flex flex-col md:flex-row items-center justify-between border-2 border-blue-200 shadow-sm">
            <div class="z-10 md:w-1/2">
                <h1 class="text-3xl md:text-5xl font-extrabold text-primary leading-tight mb-4">
                    Belanja Air & Gas<br>Lebih Mudah
                </h1>
                <a href="katalog.php" class="inline-block bg-primary text-white px-6 py-3 rounded-full font-semibold shadow-md hover:bg-secondary hover:-translate-y-0.5 transition-all text-sm md:text-base">
                    Belanja Sekarang <i class="fa-solid fa-arrow-right ml-2"></i>
                </a>
            </div>

            <div class="z-10 md:w-1/2 flex justify-center mt-6 md:mt-0 relative">
                <img src="<?= htmlspecialchars(media_url(MEDIA_HERO_GALON_URL, '../poto/', 'w_800,c_limit,q_auto')); ?>" fetchpriority="high" decoding="async" class="w-56 md:w-96 object-contain drop-shadow-2xl" alt="Galon">
            </div>
            <div class="absolute top-0 right-0 w-64 h-64 bg-white/40 rounded-full blur-3xl -mr-20 -mt-20"></div>
            <div class="absolute bottom-0 left-0 w-40 h-40 bg-support/30 rounded-full blur-2xl -ml-10 -mb-10"></div>
        </div>
        
        <div class="flex flex-col lg:flex-row gap-6 mb-8">
            <div class="lg:w-full">
                
                <!-- HEADER CAROUSEL & TOMBOL PANAH -->
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-xl font-bold text-primary">Produk Unggulan</h2>
                    <div class="flex space-x-2">
                        <button onclick="scrollKatalog(-1)" class="w-8 h-8 rounded-full border-2 border-gray-300 bg-white flex items-center justify-center hover:bg-gray-50 transition-colors text-gray-500 shadow-sm">
                            <i class="fa-solid fa-chevron-left text-xs"></i>
                        </button>
                        <button onclick="scrollKatalog(1)" class="w-8 h-8 rounded-full border-2 border-gray-300 bg-white flex items-center justify-center hover:bg-gray-50 transition-colors text-gray-500 shadow-sm">
                            <i class="fa-solid fa-chevron-right text-xs"></i>
                        </button>
                    </div>
                </div>

                <!-- CONTAINER CAROUSEL (Bisa Digeser) -->
                <div id="carouselContainer" class="flex gap-4 overflow-x-auto scroll-smooth scrollbar-hide px-1 pb-4">
                    <?php
                    $query = "SELECT product.*, users.username AS agent_name 
                              FROM product 
                              JOIN users ON product.id_agent = users.id_user"; 
                    
                    $data = mysqli_query($koneksi, $query);
                    while ($row = mysqli_fetch_array($data)) {
                        $stok_habis = (int)$row['stock'] <= 0;
                    ?>
                    <!-- CARD PRODUK -->
                    <a href="detail_produk.php?id=<?= $row['id_product']; ?>" class="min-w-[220px] md:min-w-[250px] w-[220px] md:w-[250px] flex-shrink-0 flex flex-col bg-white p-3 rounded-2xl shadow-sm hover:shadow-md hover:border-primary/50 transition-all group border-2 border-gray-200 relative <?= $stok_habis ? 'opacity-85' : ''; ?>">
                        
                        <div class="relative h-32 bg-gray-50 rounded-xl mb-3 flex items-center justify-center overflow-hidden border border-gray-100">
                            <?php if ($stok_habis): ?>
                                <span class="absolute top-2 left-2 z-10 bg-red-600 text-white text-[10px] font-bold px-2 py-0.5 rounded-md">Stok Habis</span>
                            <?php endif; ?>
                            <?php if (media_has_image($row['img'])) { ?>
                                <img src="<?= htmlspecialchars(media_url($row['img'], '../poto/', 'w_400,c_limit,q_auto')); ?>" loading="lazy" decoding="async" class="w-full h-full object-cover group-hover:scale-110 transition-transform" alt="<?= htmlspecialchars($row['name_product']); ?>">
                            <?php } else { ?>
                                <i class="fa-solid fa-droplet text-secondary text-4xl opacity-50 group-hover:scale-110 transition-transform"></i>
                            <?php } ?>
                        </div>
                        
                        <h3 class="font-bold text-sm text-primary mb-1 truncate" title="<?= $row['name_product']; ?>">
                            <?= htmlspecialchars($row['name_product']); ?>
                        </h3>
                        
                        <p class="text-[11px] text-gray-500 mb-2 truncate">
                            <i class="fa-solid fa-store mr-1 text-secondary"></i> <?= htmlspecialchars($row['agent_name'] ?? 'GalonKu'); ?>
                        </p>
                        
                        <div class="flex items-center justify-between mt-auto pt-2 border-t border-gray-100">
                            <div>
                                <?php if ($stok_habis): ?>
                                    <p class="text-[10px] font-bold text-red-600">Stok Habis</p>
                                <?php else: ?>
                                    <p class="text-[10px] text-gray-700">Stok: <?= $row['stock']; ?></p>
                                <?php endif; ?>
                                <span class="font-extrabold text-primary text-sm">Rp <?= number_format($row['price'], 0, ',', '.'); ?></span>
                            </div>
                            <span class="w-8 h-8 rounded-full flex items-center justify-center text-xs shadow-sm <?= $stok_habis ? 'bg-gray-300 text-gray-500' : 'bg-secondary text-white group-hover:bg-primary transition-colors'; ?>">
                                <i class="fa-solid <?= $stok_habis ? 'fa-ban' : 'fa-plus'; ?>"></i>
                            </span>
                        </div>
                    </a>
                    <?php } ?>
                </div> 
                
            </div> 
        </div> 

        <!-- ================= CTA INGIN MENJADI AGENT ================= -->
        <section class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 md:p-7 mb-4 flex flex-col md:flex-row md:items-center justify-between gap-5">
            <div class="flex items-start gap-4 min-w-0">
                <div class="w-12 h-12 rounded-xl bg-blue-50 border border-blue-200 text-secondary flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-store text-xl" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <h2 class="text-lg font-bold text-primary">Ingin Menjadi Agent?</h2>
                        <?php if ($agent_req_status === 'PENDING'): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-amber-50 border border-amber-300 text-amber-800 text-xs font-bold">
                                <i class="fa-solid fa-clock" aria-hidden="true"></i> Menunggu Verifikasi
                            </span>
                        <?php elseif ($agent_req_status === 'REJECTED'): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-red-50 border border-red-300 text-red-800 text-xs font-bold">
                                <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i> Pengajuan Ditolak
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-sm text-gray-700 leading-relaxed">
                        <?php if ($agent_req_status === 'PENDING'): ?>
                            Pengajuan depot Anda sedang ditinjau oleh admin. Anda tetap dapat berbelanja seperti biasa selama proses verifikasi.
                        <?php elseif ($agent_req_status === 'REJECTED'): ?>
                            Pengajuan sebelumnya belum disetujui. Buka halaman pendaftaran untuk melihat catatan admin dan mengajukan ulang.
                        <?php else: ?>
                            Kelola produk air galon atau gas LPG dan terima pesanan langsung dari pelanggan melalui akun depot Anda.
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <a href="daftar_agent.php" class="w-full md:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 bg-primary text-white px-5 py-3 rounded-xl font-bold text-sm hover:bg-secondary transition flex-shrink-0 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                <?php if ($agent_req_status === 'PENDING'): ?>
                    Lihat Status <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                <?php elseif ($agent_req_status === 'REJECTED'): ?>
                    Ajukan Ulang <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                <?php else: ?>
                    Daftar Jadi Agent <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                <?php endif; ?>
            </a>
        </section>
    </main>

    <!-- ================= POPUP LOGIN BERHASIL ================= -->
    <?php if (isset($_GET['pesan']) && $_GET['pesan'] == 'login_berhasil'): ?>
    <div id="loginModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>
            
            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-hand-peace text-4xl text-secondary animate-bounce"></i>
                </div>
                
                <h2 class="text-2xl font-extrabold text-primary mb-2">Halo, <?= htmlspecialchars($username); ?>!</h2>
                <p class="text-sm text-gray-500 mb-6">Selamat datang kembali di GalonKu. Semoga harimu menyenangkan!</p>
                
                <button onclick="document.getElementById('loginModal').style.display='none'" class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                    Mulai Belanja
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ================= JAVASCRIPT UNTUK CAROUSEL ================= -->
    <script>
        function scrollKatalog(direction) {
            const container = document.getElementById('carouselContainer');
            // Jarak geser (lebar card 250px + gap 16px = sekitar 266px)
            const scrollAmount = 266; 
            
            if (direction === 1) {
                container.scrollLeft += scrollAmount;
            } else {
                container.scrollLeft -= scrollAmount;
            }
        }
    </script>

    <?php include __DIR__ . '/_reminder_popup.php'; ?>
    <?php include '../layout/footer.php'; ?>
</body>
</html>