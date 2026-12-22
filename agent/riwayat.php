<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "2") {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$id_user = $_SESSION['id_user'];

if (isset($_GET['hapus_invoice'])) {
    $id_hapus = mysqli_real_escape_string($koneksi, $_GET['hapus_invoice']);
    $cek_owner = mysqli_query($koneksi, "SELECT id_order FROM orders WHERE id_order = '$id_hapus' AND id_agent = '$id_user'");
    
    if (mysqli_num_rows($cek_owner) > 0) {
        mysqli_query($koneksi, "SET FOREIGN_KEY_CHECKS = 0");
        mysqli_query($koneksi, "DELETE FROM order_detail WHERE id_order = '$id_hapus'");
        $hapus = mysqli_query($koneksi, "DELETE FROM orders WHERE id_order = '$id_hapus'");
        mysqli_query($koneksi, "SET FOREIGN_KEY_CHECKS = 1");
        
        if ($hapus) {
            header("location: riwayat.php?pesan=hapus_berhasil");
            exit();
        } else {
            error_log("Gagal menghapus pesanan #$id_hapus: " . mysqli_error($koneksi));
            echo "<script>alert('Gagal menghapus pesanan. Silakan coba lagi.');</script>";
        }
    } else {
        header("location: riwayat.php?pesan=akses_ditolak");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pesanan - Agent</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">
    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">
        
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-1">Riwayat Pesanan Selesai</h1>
                <p class="text-sm text-gray-500">Daftar pesanan yang telah selesai Anda proses.</p>
            </div>
            
            <a href="pesanan.php" class="bg-white border-2 border-gray-300 text-gray-700 px-4 py-2 rounded-xl text-sm font-bold hover:bg-gray-100 transition shadow-sm flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Pesanan Masuk
            </a>
        </div>

        <div class="space-y-4">
            <?php
            $query = "SELECT DISTINCT o.id_order, o.order_date, o.total_price, u.username AS pembeli, u.no_hp, u.address 
                      FROM orders o 
                      JOIN users u ON o.id_user = u.id_user 
                      JOIN order_detail od ON o.id_order = od.id_order
                      WHERE o.id_agent = '$id_user' AND od.status = 'SELESAI'
                      ORDER BY o.order_date DESC";
            
            $result = mysqli_query($koneksi, $query);

            if (mysqli_num_rows($result) == 0) {
                echo '<div class="bg-white p-10 rounded-2xl shadow-sm border-2 border-gray-200 text-center">
                        <i class="fa-solid fa-clock-rotate-left text-5xl text-gray-300 mb-3"></i>
                        <p class="text-gray-500 text-sm font-medium">Belum ada riwayat pesanan yang selesai.</p>
                      </div>';
            }

            while ($row = mysqli_fetch_assoc($result)) {
                $id_order = $row['id_order'];

                // Ambil status teratas pada order_detail untuk pewarnaan badge dinamis
                $q_st = mysqli_query($koneksi, "
                    SELECT status FROM order_detail 
                    WHERE id_order = '$id_order' 
                    ORDER BY FIELD(status, 'SELESAI', 'PENGANTARAN', 'DIPROSES', 'MENUNGGU KONFIRMASI AGENT', 'MENUNGGU PEMBAYARAN', 'GAGAL', 'DIBATALKAN') DESC 
                    LIMIT 1
                ");
                $d_st = mysqli_fetch_assoc($q_st);
                $status_order = $d_st['status'] ?? 'SELESAI';

                // LOGIKA WARNA STATUS:
                // Menunggu -> Kuning
                // Gagal / Dibatalkan -> Merah
                // Berhasil / Selesai -> Hijau
                $badge_class = "bg-green-100 text-green-700 border-green-200"; // default hijau
                if (in_array($status_order, ['MENUNGGU PEMBAYARAN', 'MENUNGGU KONFIRMASI AGENT'])) {
                    $badge_class = "bg-yellow-100 text-yellow-700 border-yellow-200"; // Kuning
                } elseif (in_array($status_order, ['GAGAL', 'DIBATALKAN'])) {
                    $badge_class = "bg-red-100 text-red-700 border-red-200"; // Merah
                } elseif ($status_order === 'DIPROSES') {
                    $badge_class = "bg-blue-100 text-blue-700 border-blue-200"; // Biru
                } elseif ($status_order === 'PENGANTARAN') {
                    $badge_class = "bg-orange-100 text-orange-700 border-orange-200"; // Oranye
                } elseif ($status_order === 'SELESAI') {
                    $badge_class = "bg-green-100 text-green-700 border-green-200"; // Hijau
                }
            ?>
            
            <div class="bg-white rounded-2xl shadow-sm border-2 border-gray-200 overflow-hidden">
                <div class="bg-gray-50 p-4 md:p-5 flex flex-col sm:flex-row justify-between items-start border-b-2 border-gray-200 gap-4">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <p class="font-bold text-primary text-lg">#ORD-<?= $row['id_order']; ?></p>
                            <span class="text-[10px] font-bold px-2.5 py-1 rounded-md border <?= $badge_class; ?>">
                                <?= htmlspecialchars($status_order); ?>
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 font-medium"><?= date('d M Y, H:i', strtotime($row['order_date'])); ?></p>
                    </div>
                    
                    <div class="text-left sm:text-right w-full sm:w-auto flex sm:flex-col justify-between items-center sm:items-end">
                        <p class="text-xs text-gray-500">Total Pendapatan</p>
                        <p class="font-extrabold text-primary text-xl">Rp <?= number_format($row['total_price'], 0, ',', '.'); ?></p>
                    </div>
                </div>

                <div class="p-4 md:p-5 space-y-3">
                    <?php 
                    $q_detail = "SELECT od.*, p.name_product 
                                 FROM order_detail od 
                                 JOIN product p ON od.id_product = p.id_product 
                                 WHERE od.id_order = '$id_order'";
                    $res_detail = mysqli_query($koneksi, $q_detail);
                    
                    while($d = mysqli_fetch_assoc($res_detail)): 
                    ?>
                    <div class="flex justify-between items-center border-b border-gray-100 pb-2 last:border-0 last:pb-0">
                        <div>
                            <p class="font-semibold text-gray-800 text-sm"><?= htmlspecialchars($d['name_product']); ?> <span class="text-gray-500 text-xs font-normal">x<?= $d['quantity_item']; ?></span></p>
                        </div>
                        <p class="font-bold text-primary text-sm">Rp <?= number_format($d['subtotal'], 0, ',', '.'); ?></p>
                    </div>
                    <?php endwhile; ?>
                </div>

                <div class="bg-gray-50 p-4 md:p-5 border-t-2 border-gray-200 flex flex-col lg:flex-row justify-between items-center gap-4">
                    <div class="text-sm w-full lg:w-auto">
                        <p class="font-bold text-gray-800"><i class="fa-solid fa-user text-gray-400 mr-2"></i><?= htmlspecialchars($row['pembeli']); ?></p>
                        <p class="text-gray-600 mt-1"><i class="fa-solid fa-location-dot text-gray-400 mr-2"></i><?= htmlspecialchars($row['address'] ?? 'Alamat tidak tersedia'); ?></p>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-2 w-full lg:w-auto">
                        <button onclick="konfirmasiHapus(<?= $row['id_order']; ?>)" class="w-full sm:w-auto text-center bg-white border-2 border-red-500 text-red-500 px-4 py-2.5 rounded-xl text-sm font-bold hover:bg-red-50 transition shadow-sm flex items-center justify-center gap-1">
                            <i class="fa-solid fa-trash"></i> Hapus
                        </button>

                        <a href="invoice.php?id=<?= $row['id_order']; ?>" class="w-full sm:w-auto text-center bg-primary border-2 border-primary text-white px-4 py-2.5 rounded-xl text-sm font-bold hover:bg-secondary hover:border-secondary transition shadow-sm flex items-center justify-center gap-1">
                            <i class="fa-solid fa-file-invoice"></i> Lihat Invoice
                        </a>
                    </div>
                </div>
            </div>
            
            <?php } ?>
        </div>
    </main>

    <div id="deleteModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="w-20 h-20 mx-auto bg-red-50 rounded-full flex items-center justify-center mb-4 border-4 border-white shadow-sm">
                <i class="fa-solid fa-triangle-exclamation text-4xl text-red-500"></i>
            </div>
            
            <h2 class="text-xl font-extrabold text-primary mb-2">Hapus Riwayat Pesanan?</h2>
            <p class="text-sm text-gray-500 mb-6">Apakah Anda yakin ingin menghapus data pesanan ini secara permanen? Tindakan ini tidak dapat dibatalkan.</p>
            
            <div class="flex gap-3">
                <button onclick="closeDeleteModal()" class="flex-1 bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">Batal</button>
                <a href="#" id="btnHapusYa" class="flex-1 bg-red-500 text-white py-3 rounded-xl font-bold hover:bg-red-600 transition shadow-md flex items-center justify-center">Ya, Hapus</a>
            </div>
        </div>
    </div>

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
        function konfirmasiHapus(idOrder) {
            const modal = document.getElementById('deleteModal');
            const btnYa = document.getElementById('btnHapusYa');
            btnYa.href = 'riwayat.php?hapus_invoice=' + idOrder;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeDeleteModal() {
            const modal = document.getElementById('deleteModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>