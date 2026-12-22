<?php
session_start();
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../media_helper.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$username = $_SESSION['username'];
$id_user  = $_SESSION['id_user']; 

// Proses hapus riwayat
if (isset($_GET['hapus_riwayat'])) {
    $id_hapus = mysqli_real_escape_string($koneksi, $_GET['hapus_riwayat']);
    
    $cek_owner = mysqli_query($koneksi, "SELECT id_order FROM orders WHERE id_order = '$id_hapus' AND id_user = '$id_user'");
    
    if (mysqli_num_rows($cek_owner) > 0) {
        mysqli_query($koneksi, "SET FOREIGN_KEY_CHECKS = 0");
        mysqli_query($koneksi, "DELETE FROM order_detail WHERE id_order = '$id_hapus'");
        $hapus = mysqli_query($koneksi, "DELETE FROM orders WHERE id_order = '$id_hapus'");
        mysqli_query($koneksi, "SET FOREIGN_KEY_CHECKS = 1");
        
        if ($hapus) {
            header("location: riwayat.php?pesan=hapus_berhasil");
            exit();
        } else {
            error_log("Gagal menghapus riwayat #$id_hapus: " . mysqli_error($koneksi));
            echo "<script>alert('Gagal menghapus riwayat. Silakan coba lagi.');</script>";
        }
    } else {
        header("location: riwayat.php");
        exit();
    }
}

$search = isset($_GET['search']) ? $_GET['search'] : '';
$bulan  = isset($_GET['bulan']) ? $_GET['bulan'] : '';

$limit = 4;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// ==========================================
// STATISTIK: TOTAL BELANJA
// ==========================================
$query_stat = "SELECT SUM(total_price) AS total_belanja 
               FROM orders WHERE id_user = '$id_user'";
$result_stat = mysqli_query($koneksi, $query_stat);
$stat = mysqli_fetch_assoc($result_stat);
$total_belanja = $stat['total_belanja'] ?? 0;

// ==========================================
// STATISTIK: MENUNGGU PEMBAYARAN
// ==========================================
$query_menunggu = "SELECT COUNT(DISTINCT o.id_order) AS total_menunggu 
                   FROM orders o
                   JOIN order_detail od ON o.id_order = od.id_order
                   WHERE o.id_user = '$id_user' 
                   AND od.status = 'MENUNGGU PEMBAYARAN'";
$result_menunggu = mysqli_query($koneksi, $query_menunggu);
$total_menunggu = mysqli_fetch_assoc($result_menunggu)['total_menunggu'] ?? 0;

// ==========================================
// STATISTIK: GALON TERBELI
// ==========================================
$query_galon = "SELECT SUM(od.quantity_item) AS total_galon 
                FROM order_detail od 
                JOIN orders o ON od.id_order = o.id_order 
                JOIN product p ON od.id_product = p.id_product 
                WHERE o.id_user = '$id_user' AND p.name_product LIKE '%Galon%'";
$result_galon = mysqli_query($koneksi, $query_galon);
$total_galon = mysqli_fetch_assoc($result_galon)['total_galon'] ?? 0;

// ==========================================
// STATISTIK: GAS TERBELI
// ==========================================
$query_gas = "SELECT SUM(od.quantity_item) AS total_gas 
              FROM order_detail od 
              JOIN orders o ON od.id_order = o.id_order 
              JOIN product p ON od.id_product = p.id_product 
              WHERE o.id_user = '$id_user' AND p.name_product LIKE '%Gas%'";
$result_gas = mysqli_query($koneksi, $query_gas);
$total_gas = mysqli_fetch_assoc($result_gas)['total_gas'] ?? 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-6">
            <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-2">Riwayat Transaksi</h1>
            <p class="text-sm text-gray-500">Lihat semua riwayat belanja air dan gasmu di sini.</p>
        </div>

        <!-- ================= STATISTIK (4 KARTU) ================= -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 md:gap-4 mb-8">

            <!-- 1. Total Belanja -->
            <div class="bg-gradient-to-br from-primary to-secondary rounded-2xl p-4 md:p-5 text-white shadow-md relative overflow-hidden flex flex-col justify-between min-h-[110px]">
                <i class="fa-solid fa-wallet absolute -right-2 -bottom-2 text-6xl opacity-10"></i>
                <p class="text-white/80 text-xs font-medium mb-1">Total Belanja</p>
                <p class="font-extrabold text-lg md:text-2xl">Rp <?= number_format($total_belanja, 0, ',', '.'); ?></p>
            </div>

            <!-- 2. Menunggu Pembayaran -->
            <div class="bg-white rounded-2xl p-4 md:p-5 shadow-sm border-2 border-gray-200 relative overflow-hidden flex flex-col justify-between min-h-[110px]">
                <i class="fa-solid fa-hourglass-half absolute -right-2 -bottom-2 text-6xl text-gray-400 opacity-10"></i>
                <p class="text-gray-500 text-xs font-medium mb-1">Menunggu Pembayaran</p>
                <div>
                    <p class="font-extrabold text-primary text-lg md:text-2xl"><?= $total_menunggu; ?></p>
                    <p class="text-[11px] text-gray-400 mt-1">Pesanan belum dibayar</p>
                </div>
            </div>

            <!-- 3. Galon Terbeli -->
            <div class="bg-white rounded-2xl p-4 md:p-5 shadow-sm border-2 border-gray-200 relative overflow-hidden flex flex-col justify-between min-h-[110px]">
                <i class="fa-solid fa-droplet absolute -right-2 -bottom-2 text-6xl text-gray-400 opacity-10"></i>
                <p class="text-gray-500 text-xs font-medium mb-1">Galon Terbeli</p>
                <div>
                    <p class="font-extrabold text-primary text-lg md:text-2xl"><?= $total_galon; ?></p>
                    <p class="text-[11px] text-gray-400 mt-1">Total galon</p>
                </div>
            </div>

            <!-- 4. Gas Terbeli -->
            <div class="bg-white rounded-2xl p-4 md:p-5 shadow-sm border-2 border-gray-200 relative overflow-hidden flex flex-col justify-between min-h-[110px]">
                <i class="fa-solid fa-fire absolute -right-2 -bottom-2 text-6xl text-gray-400 opacity-10"></i>
                <p class="text-gray-500 text-xs font-medium mb-1">Gas Terbeli</p>
                <div>
                    <p class="font-extrabold text-primary text-lg md:text-2xl"><?= $total_gas; ?></p>
                    <p class="text-[11px] text-gray-400 mt-1">Total tabung</p>
                </div>
            </div>

        </div>

        <!-- ================= FORM FILTER ================= -->
        <form action="" method="GET" class="bg-white rounded-2xl p-4 mb-6 shadow-sm border-2 border-gray-200 flex flex-col md:flex-row gap-3">
            <div class="flex-1 relative">
                <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search); ?>" placeholder="Cari nama produk atau ID pesanan..." 
                    class="w-full pl-11 pr-4 py-3 rounded-xl border-2 border-gray-300 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition text-sm">
            </div>
            <input type="month" name="bulan" value="<?= htmlspecialchars($bulan); ?>"
                class="px-4 py-3 rounded-xl border-2 border-gray-300 focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none transition text-sm bg-white text-gray-600">
            
            <button type="submit" class="px-6 py-3 rounded-xl bg-primary text-white text-sm font-bold shadow-md hover:bg-secondary transition">
                <i class="fa-solid fa-filter mr-2"></i>Cari & Filter
            </button>
            
            <?php if(!empty($search) || !empty($bulan)): ?>
                <a href="riwayat.php" class="px-6 py-3 rounded-xl bg-red-100 text-red-600 text-sm font-bold shadow-sm hover:bg-red-200 transition text-center flex items-center justify-center">
                    <i class="fa-solid fa-rotate-left mr-2"></i>Reset
                </a>
            <?php endif; ?>
        </form>

        <!-- ================= DAFTAR RIWAYAT ================= -->
        <div class="space-y-4">

            <?php
            $query_riwayat = "SELECT o.id_order, o.order_date, o.total_price, 
                                     p.name_product, p.img, od.quantity_item, od.id_product, od.status,
                                     u.username AS agent_name
                              FROM orders o
                              JOIN order_detail od ON o.id_order = od.id_order
                              JOIN product p ON od.id_product = p.id_product
                              LEFT JOIN users u ON p.id_agent = u.id_user
                              WHERE o.id_user = '$id_user'";

            if (!empty($search)) {
                $search_esc = mysqli_real_escape_string($koneksi, $search);
                $query_riwayat .= " AND (p.name_product LIKE '%$search_esc%' OR o.id_order LIKE '%$search_esc%')";
            }

            if (!empty($bulan)) {
                $bulan_esc = mysqli_real_escape_string($koneksi, $bulan);
                $query_riwayat .= " AND DATE_FORMAT(o.order_date, '%Y-%m') = '$bulan_esc'";
            }

            $query_count = $query_riwayat;
            $result_count = mysqli_query($koneksi, $query_count);
            $total_data = mysqli_num_rows($result_count);
            $total_pages = ceil($total_data / $limit);

            $query_riwayat .= " ORDER BY o.order_date DESC LIMIT $limit OFFSET $offset";
            
            $result_riwayat = mysqli_query($koneksi, $query_riwayat);

            if (mysqli_num_rows($result_riwayat) == 0) {
                echo '<div class="bg-white p-8 rounded-2xl shadow-sm border-2 border-gray-200 text-center">
                        <i class="fa-solid fa-box-open text-4xl text-gray-300 mb-3"></i>
                        <p class="text-gray-500 text-sm font-medium">Riwayat transaksi tidak ditemukan.</p>
                      </div>';
            }

            while ($row = mysqli_fetch_array($result_riwayat)) {
                $status_db = $row['status'];

                // LOGIKA WARNA STATUS:
                // Menunggu -> Kuning
                // Dibatalkan / Gagal -> Merah
                // Berhasil / Selesai -> Hijau
                $badgeClass = "bg-yellow-100 text-yellow-700 border-yellow-200"; // Default kuning (menunggu)
                
                if (in_array($status_db, ['MENUNGGU PEMBAYARAN', 'MENUNGGU KONFIRMASI AGENT'])) {
                    $badgeClass = "bg-yellow-100 text-yellow-700 border-yellow-200"; // Kuning
                } elseif (in_array($status_db, ['GAGAL', 'DIBATALKAN'])) {
                    $badgeClass = "bg-red-100 text-red-700 border-red-200"; // Merah
                } elseif ($status_db == 'SELESAI') {
                    $badgeClass = "bg-green-100 text-green-700 border-green-200"; // Hijau
                } elseif ($status_db == 'DIPROSES') {
                    $badgeClass = "bg-blue-100 text-blue-700 border-blue-200"; // Biru
                } elseif ($status_db == 'PENGANTARAN') {
                    $badgeClass = "bg-orange-100 text-orange-700 border-orange-200"; // Oranye
                }
            ?>
            
            <div class="bg-white rounded-2xl p-5 md:p-6 shadow-sm border-2 border-gray-200 hover:border-primary/30 hover:shadow-md transition-all">
                <div class="flex flex-col md:flex-row md:items-center gap-4">
                    
                    <div class="w-14 h-14 md:w-16 md:h-16 rounded-xl bg-gray-50 flex items-center justify-center flex-shrink-0 overflow-hidden border border-gray-200">
                        <?php if (media_has_image($row['img'])) { ?>
                            <img src="<?= htmlspecialchars(media_url($row['img'], '../poto/', 'w_200,c_limit,q_auto')); ?>" loading="lazy" decoding="async" class="w-full h-full object-cover" alt="<?= htmlspecialchars($row['name_product']); ?>">
                        <?php } else { ?>
                            <i class="fa-solid fa-droplet text-secondary text-2xl"></i>
                        <?php } ?>
                    </div>
                    
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <h3 class="font-bold text-primary text-base md:text-lg truncate"><?= htmlspecialchars($row['name_product']); ?></h3>
                            <span class="text-[11px] <?= $badgeClass; ?> font-bold px-2.5 py-0.5 rounded-full border"><?= $status_db; ?></span>
                        </div>
                        <p class="text-xs text-gray-500 font-medium">
                            #ORD-<?= $row['id_order']; ?> <span class="mx-1">•</span> <?= date('d M Y', strtotime($row['order_date'])); ?> <span class="mx-1">•</span> 
                            <span class="text-primary"><i class="fa-solid fa-store text-[10px] mr-1"></i><?= htmlspecialchars($row['agent_name'] ?? 'GalonKu'); ?></span>
                        </p>
                    </div>
                    
                    <div class="text-left md:text-right flex-shrink-0 bg-gray-50 md:bg-transparent p-3 md:p-0 rounded-lg md:rounded-none mt-2 md:mt-0">
                        <p class="font-extrabold text-primary text-lg md:text-xl">Rp <?= number_format($row['total_price'], 0, ',', '.'); ?></p>
                        <p class="text-xs text-gray-500 font-medium"><?= $row['quantity_item']; ?> item</p>
                    </div>
                </div>
                
                <div class="flex items-center gap-4 mt-4 pt-4 border-t-2 border-gray-100 flex-wrap">
                    <a href="detail_pesanan.php?id=<?= $row['id_order']; ?>" class="text-xs font-bold text-secondary hover:text-primary transition flex items-center gap-1">
                        <i class="fa-solid fa-circle-info"></i> Detail
                    </a>
                    <span class="text-gray-300">|</span>
                    
                    <button type="button" onclick="openBeliLagi(<?= $row['id_product']; ?>, '<?= htmlspecialchars($row['name_product']); ?>')" class="text-xs font-bold text-secondary hover:text-primary transition flex items-center gap-1">
                        <i class="fa-solid fa-cart-plus"></i> Beli Lagi
                    </button>
                    
                    <span class="text-gray-300">|</span>
                    <a href="invoice.php?id=<?= $row['id_order']; ?>" class="text-xs font-bold text-secondary hover:text-primary transition flex items-center gap-1">
                        <i class="fa-solid fa-file-invoice"></i> Invoice
                    </a>

                    <span class="text-gray-300">|</span>
                    <button type="button" onclick="openHapusRiwayat(<?= $row['id_order']; ?>)" class="text-xs font-bold text-red-500 hover:text-red-700 transition flex items-center gap-1">
                        <i class="fa-solid fa-trash"></i> Hapus
                    </button>
                </div>
            </div>

            <?php } ?>

        </div>

        <!-- ================= PAGINATION ================= -->
        <?php if ($total_pages > 1): ?>
        <div class="flex justify-center items-center gap-2 mt-8">
            <?php if ($page > 1): ?>
                <a href="?page=<?= $page - 1; ?>&search=<?= urlencode($search); ?>&bulan=<?= urlencode($bulan); ?>" class="w-10 h-10 rounded-xl border-2 border-gray-300 bg-white flex items-center justify-center text-gray-500 hover:bg-gray-50 hover:text-primary transition">
                    <i class="fa-solid fa-chevron-left text-xs"></i>
                </a>
            <?php else: ?>
                <button disabled class="w-10 h-10 rounded-xl border-2 border-gray-200 bg-gray-50 flex items-center justify-center text-gray-300 cursor-not-allowed">
                    <i class="fa-solid fa-chevron-left text-xs"></i>
                </button>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <?php if ($i == $page): ?>
                    <span class="w-10 h-10 rounded-xl bg-primary text-white flex items-center justify-center text-sm font-bold shadow-md">
                        <?= $i; ?>
                    </span>
                <?php else: ?>
                    <a href="?page=<?= $i; ?>&search=<?= urlencode($search); ?>&bulan=<?= urlencode($bulan); ?>" class="w-10 h-10 rounded-xl border-2 border-gray-300 bg-white flex items-center justify-center text-gray-600 text-sm font-bold hover:bg-gray-50 hover:text-primary transition">
                        <?= $i; ?>
                    </a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $total_pages): ?>
                <a href="?page=<?= $page + 1; ?>&search=<?= urlencode($search); ?>&bulan=<?= urlencode($bulan); ?>" class="w-10 h-10 rounded-xl border-2 border-gray-300 bg-white flex items-center justify-center text-gray-500 hover:bg-gray-50 hover:text-primary transition">
                    <i class="fa-solid fa-chevron-right text-xs"></i>
                </a>
            <?php else: ?>
                <button disabled class="w-10 h-10 rounded-xl border-2 border-gray-200 bg-gray-50 flex items-center justify-center text-gray-300 cursor-not-allowed">
                    <i class="fa-solid fa-chevron-right text-xs"></i>
                </button>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    </main>

    <!-- ================= MODAL BELI LAGI ================= -->
    <div id="beliLagiModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="w-20 h-20 mx-auto bg-green-50 rounded-full flex items-center justify-center mb-4 border-4 border-white shadow-sm">
                <i class="fa-solid fa-cart-shopping text-4xl text-green-500"></i>
            </div>
            
            <h2 class="text-xl font-extrabold text-primary mb-2">Beli Lagi?</h2>
            <p class="text-sm text-gray-500 mb-6">Tambahkan <span id="namaProdukBeli" class="font-bold text-primary"></span> ke keranjang belanja Anda?</p>
            
            <div class="flex gap-3">
                <button onclick="closeBeliLagi()" class="flex-1 bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">Batal</button>
                <button onclick="confirmBeliLagi()" class="flex-1 bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">Ya, Tambahkan</button>
            </div>
        </div>
    </div>

    <!-- ================= MODAL HAPUS ================= -->
    <div id="hapusRiwayatModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="w-20 h-20 mx-auto bg-red-50 rounded-full flex items-center justify-center mb-4 border-4 border-white shadow-sm">
                <i class="fa-solid fa-triangle-exclamation text-4xl text-red-500"></i>
            </div>
            
            <h2 class="text-xl font-extrabold text-primary mb-2">Hapus Riwayat?</h2>
            <p class="text-sm text-gray-500 mb-6">Apakah Anda yakin ingin menghapus riwayat pesanan ini secara permanen?</p>
            
            <div class="flex gap-3">
                <button onclick="closeHapusRiwayat()" class="flex-1 bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">Batal</button>
                <a href="#" id="btnHapusYa" class="flex-1 bg-red-500 text-white py-3 rounded-xl font-bold hover:bg-red-600 transition shadow-md flex items-center justify-center">Ya, Hapus</a>
            </div>
        </div>
    </div>

    <!-- ================= NOTIF HAPUS BERHASIL ================= -->
    <?php if (isset($_GET['pesan']) && $_GET['pesan'] == 'hapus_berhasil'): ?>
    <div id="notifModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>
            
            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-check text-4xl text-green-500 animate-bounce"></i>
                </div>
                
                <h2 class="text-2xl font-extrabold text-primary mb-2">Berhasil Dihapus!</h2>
                <p class="text-sm text-gray-500 mb-6">Riwayat pesanan telah berhasil dihapus dari sistem.</p>
                
                <button onclick="document.getElementById('notifModal').style.display='none'" class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                    Oke, Mengerti
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script>
        let produkBeliLagi = null;

        function openBeliLagi(idProduk, namaProduk) {
            produkBeliLagi = idProduk;
            document.getElementById('namaProdukBeli').innerText = namaProduk;
            
            const modal = document.getElementById('beliLagiModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeBeliLagi() {
            const modal = document.getElementById('beliLagiModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            produkBeliLagi = null;
        }

        function confirmBeliLagi() {
            if (!produkBeliLagi) return;
            window.location.href = `../action/actionkeranjang.php?tambah_lagi=${produkBeliLagi}`;
        }

        function openHapusRiwayat(idOrder) {
            const modal = document.getElementById('hapusRiwayatModal');
            const btnYa = document.getElementById('btnHapusYa');
            btnYa.href = 'riwayat.php?hapus_riwayat=' + idOrder;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeHapusRiwayat() {
            const modal = document.getElementById('hapusRiwayatModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    </script>

    <?php include '../layout/footer.php'; ?>

</body>
</html>