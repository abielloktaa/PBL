<?php
session_start();
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../media_helper.php';
require_once __DIR__ . '/../midtrans_config.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../login.php?pesan=belum_login");
    exit();
}

$id_user = $_SESSION['id_user'];
$id_order = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id_order <= 0) {
    header("location:pesanan.php");
    exit();
}

// ==========================================
// PROSES BATALKAN PESANAN + RESTOCK
// ==========================================
$alert_type = '';
$alert_msg  = '';

if (isset($_POST['batalkan_pesanan'])) {
    // Pastikan pesanan benar-benar milik user yang sedang login
    $q_status = mysqli_query($koneksi, "
        SELECT od.status 
        FROM orders o
        JOIN order_detail od ON o.id_order = od.id_order
        WHERE o.id_order = '$id_order' AND o.id_user = '$id_user'
        LIMIT 1
    ");
    $d_status = mysqli_fetch_assoc($q_status);
    $status_sekarang = $d_status['status'] ?? '';

    if ($d_status && ($status_sekarang === 'GAGAL' || $status_sekarang === 'MENUNGGU PEMBAYARAN')) {
        // Kembalikan stok produk
        $q_items = mysqli_query($koneksi, "
            SELECT id_product, quantity_item 
            FROM order_detail 
            WHERE id_order = '$id_order'
        ");
        while ($item = mysqli_fetch_assoc($q_items)) {
            $id_prod  = (int)$item['id_product'];
            $qty_item = (int)$item['quantity_item'];

            if ($id_prod > 0 && $qty_item > 0) {
                mysqli_query($koneksi, "
                    UPDATE product 
                    SET stock = stock + $qty_item 
                    WHERE id_product = '$id_prod'
                ");
            }
        }

        mysqli_query($koneksi, "DELETE FROM history WHERE id_order = '$id_order'");
        mysqli_query($koneksi, "DELETE FROM order_detail WHERE id_order = '$id_order'");
        mysqli_query($koneksi, "DELETE FROM orders WHERE id_order = '$id_order' AND id_user = '$id_user'");

        $_SESSION['alert_type'] = 'success';
        $_SESSION['alert_msg']  = 'Pesanan berhasil dibatalkan dan stok produk telah dikembalikan.';
        header("location:pesanan.php");
        exit();
    } else {
        $alert_type = 'error';
        $alert_msg  = 'Pesanan tidak dapat dibatalkan (hanya status GAGAL / MENUNGGU PEMBAYARAN).';
    }
}

// ==========================================
// AMBIL DATA PESANAN
// ==========================================
$query_order = "SELECT o.*, u.username AS agent_name 
                FROM orders o 
                JOIN users u ON o.id_agent = u.id_user 
                WHERE o.id_order = '$id_order' AND o.id_user = '$id_user'";
$result_order = mysqli_query($koneksi, $query_order);
$order = mysqli_fetch_assoc($result_order);

if (!$order) { die("Pesanan tidak ditemukan."); }

// Ambil status dan snap_token dari order_detail
$q_cek_status = mysqli_query($koneksi, "SELECT status, snap_token FROM order_detail WHERE id_order = '$id_order' LIMIT 1");
$d_status = mysqli_fetch_assoc($q_cek_status);
$status_pesanan = $d_status['status'] ?? 'MENUNGGU PEMBAYARAN';
$snap_token = $d_status['snap_token'] ?? '';

// Tentukan apakah bisa dibatalkan
$bisa_dibatalkan = ($status_pesanan === 'GAGAL' || $status_pesanan === 'MENUNGGU PEMBAYARAN');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan #ORD-<?= $order['id_order']; ?> - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
    <script type="text/javascript" src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="<?= htmlspecialchars(MIDTRANS_CLIENT_KEY); ?>"></script>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-5 text-sm">
            <a href="riwayat.php" class="text-gray-500 hover:text-primary transition font-medium flex items-center gap-1">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Riwayat
            </a>
        </div>

        <div class="bg-white rounded-3xl shadow-sm border-2 border-gray-200 overflow-hidden">
            <div class="bg-gray-50 p-6 border-b-2 border-gray-200 flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <h1 class="text-xl font-extrabold text-primary">Pesanan #ORD-<?= $order['id_order']; ?></h1>
                    <p class="text-sm text-gray-500"><?= date('d M Y, H:i', strtotime($order['order_date'])); ?></p>
                </div>
                <div class="text-right">
                    <p class="text-sm text-gray-500 mb-1">Status Pesanan</p>
                    <?php 
                        $badge = "bg-yellow-100 text-yellow-700 border-yellow-200";
                        if ($status_pesanan == 'MENUNGGU KONFIRMASI AGENT') $badge = "bg-blue-100 text-blue-700 border-blue-200";
                        elseif ($status_pesanan == 'DIPROSES') $badge = "bg-indigo-100 text-indigo-700 border-indigo-200";
                        elseif ($status_pesanan == 'PENGANTARAN') $badge = "bg-orange-100 text-orange-700 border-orange-200";
                        elseif ($status_pesanan == 'SELESAI') $badge = "bg-green-100 text-green-700 border-green-200";
                        elseif ($status_pesanan == 'GAGAL') $badge = "bg-red-100 text-red-700 border-red-200";
                    ?>
                    <span class="text-xs font-bold px-3 py-1.5 rounded-md border <?= $badge; ?>">
                        <?= $status_pesanan; ?>
                    </span>
                </div>
            </div>

            <div class="p-6 md:p-8">
                
                <?php if ($status_pesanan == 'MENUNGGU PEMBAYARAN' && !empty($snap_token)): ?>
                <div class="bg-blue-50 border-2 border-blue-200 p-6 rounded-2xl mb-8 flex flex-col md:flex-row items-center justify-between gap-4">
                    <div>
                        <h3 class="font-bold text-primary text-lg"><i class="fa-solid fa-wallet text-blue-500 mr-2"></i> Selesaikan Pembayaran</h3>
                        <p class="text-sm text-gray-600 mt-1">Pesanan Anda belum dibayar. Silakan selesaikan pembayaran via QRIS atau metode lainnya.</p>
                    </div>
                    <button id="pay-button" class="bg-primary text-white px-6 py-3 rounded-xl font-bold hover:bg-secondary transition shadow-lg whitespace-nowrap">
                        <i class="fa-solid fa-qrcode mr-2"></i> Bayar Sekarang
                    </button>
                </div>
                <?php endif; ?>

                <h3 class="font-bold text-gray-800 mb-4 border-b pb-2">Rincian Produk</h3>
                <div class="space-y-4 mb-8">
                    <?php 
                    $q_detail = mysqli_query($koneksi, "SELECT od.*, p.price, p.name_product, p.img FROM order_detail od JOIN product p ON od.id_product = p.id_product WHERE od.id_order = '$id_order'");
                    while($item = mysqli_fetch_assoc($q_detail)): 
                    ?>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 bg-gray-100 rounded-lg flex items-center justify-center overflow-hidden border border-gray-200">
                                <?php if (media_has_image($item['img'])): ?>
                                    <img src="<?= htmlspecialchars(media_url($item['img'], '../poto/', 'w_200,c_limit,q_auto')); ?>" loading="lazy" decoding="async" class="w-full h-full object-cover" alt="<?= htmlspecialchars($item['name_product']); ?>">
                                <?php else: ?>
                                    <i class="fa-solid fa-droplet text-secondary"></i>
                                <?php endif; ?>
                            </div>
                            <div>
                                <p class="font-bold text-gray-800"><?= htmlspecialchars($item['name_product']); ?></p>
                                <p class="text-sm text-gray-500"><?= $item['quantity_item']; ?> x Rp <?= number_format($item['price'], 0, ',', '.'); ?></p>
                            </div>
                        </div>
                        <p class="font-bold text-primary">Rp <?= number_format($item['subtotal'], 0, ',', '.'); ?></p>
                    </div>
                    <?php endwhile; ?>
                </div>

                <div class="border-t-2 border-dashed border-gray-200 pt-4 flex justify-between items-center">
                    <div>
                        <p class="text-sm text-gray-500 mb-1">Toko / Agen</p>
                        <p class="font-bold text-gray-800"><i class="fa-solid fa-store text-secondary mr-1"></i> <?= htmlspecialchars($order['agent_name']); ?></p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm text-gray-500 mb-1">Total Pembayaran</p>
                        <p class="text-2xl font-extrabold text-primary">Rp <?= number_format($order['total_price'], 0, ',', '.'); ?></p>
                    </div>
                </div>

                <!-- TOMBOL BATALKAN PESANAN -->
                <?php if ($bisa_dibatalkan): ?>
                <div class="mt-8 pt-6 border-t-2 border-gray-200">
                    <button type="button" onclick="openBatalModal()"
                            class="w-full bg-red-50 text-red-600 border-2 border-red-200 py-3.5 rounded-xl font-bold hover:bg-red-100 transition shadow-sm flex items-center justify-center gap-2">
                        <i class="fa-solid fa-ban"></i> Batalkan Pesanan
                    </button>
                    <p class="text-xs text-gray-400 text-center mt-2">
                        Stok produk akan otomatis dikembalikan ke katalog setelah pesanan dibatalkan.
                    </p>
                </div>
                <?php endif; ?>

            </div>
        </div>

    </main>

    <!-- MODAL KONFIRMASI BATALKAN PESANAN -->
    <div id="batalModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-triangle-exclamation text-4xl text-red-500 animate-bounce"></i>
                </div>

                <h2 class="text-2xl font-extrabold text-primary mb-2">Batalkan Pesanan?</h2>
                <p class="text-sm text-gray-500 mb-6">
                    Pesanan <span class="font-bold text-primary">#ORD-<?= $order['id_order']; ?></span> akan dihapus permanen dan <span class="font-bold text-green-600">stok produk dikembalikan</span> ke katalog.
                </p>

                <form method="POST" class="flex flex-col gap-2.5">
                    <button type="submit" name="batalkan_pesanan"
                            class="w-full bg-red-600 text-white py-3 rounded-xl font-bold hover:bg-red-700 transition shadow-md">
                        Iya, Batalkan Pesanan
                    </button>
                    <button type="button" onclick="closeBatalModal()"
                            class="w-full bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">
                        Tidak, Kembali
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- POPUP ALERT -->
    <?php if ($alert_msg !== ''): ?>
    <div id="alertModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <?php if ($alert_type === 'success'): ?>
                        <i class="fa-solid fa-circle-check text-4xl text-secondary animate-bounce"></i>
                    <?php else: ?>
                        <i class="fa-solid fa-circle-exclamation text-4xl text-red-500 animate-bounce"></i>
                    <?php endif; ?>
                </div>
                <h2 class="text-2xl font-extrabold text-primary mb-2">
                    <?= $alert_type === 'success' ? 'Berhasil!' : 'Gagal!'; ?>
                </h2>
                <p class="text-sm text-gray-500 mb-6">
                    <?= htmlspecialchars($alert_msg); ?>
                </p>
                <button onclick="document.getElementById('alertModal').style.display='none'"
                        class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                    Oke, Mengerti
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- POPUP MODAL PEMBAYARAN BERHASIL -->
    <div id="suksesBayarModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-circle-check text-4xl text-green-500 animate-bounce"></i>
                </div>

                <h2 class="text-2xl font-extrabold text-primary mb-2">Pembayaran Berhasil!</h2>
                <p class="text-sm text-gray-500 mb-6">
                    Terima kasih! Pembayaran untuk pesanan <span class="font-bold text-primary">#ORD-<?= $order['id_order']; ?></span> telah kami terima dan akan segera diproses oleh agen.
                </p>

                <button onclick="tutupSuksesBayar()" class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                    Oke, Mengerti
                </button>
            </div>
        </div>
    </div>

    <!-- POPUP MODAL PEMBAYARAN GAGAL -->
    <div id="gagalBayarModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-circle-xmark text-4xl text-red-500 animate-bounce"></i>
                </div>

                <h2 class="text-2xl font-extrabold text-primary mb-2">Pembayaran Gagal!</h2>
                <p class="text-sm text-gray-500 mb-6">
                    Maaf, pembayaran Anda tidak berhasil diproses. Silakan coba lagi atau gunakan metode pembayaran lain.
                </p>

                <button onclick="tutupGagalBayar()" class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <script>
        function openBatalModal() {
            const m = document.getElementById('batalModal');
            if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
        }

        function closeBatalModal() {
            const m = document.getElementById('batalModal');
            if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
        }

        function updateStatusPesanan(idOrder, statusBaru, callback) {
            const formData = new FormData();
            formData.append('id_order', idOrder);
            formData.append('status', statusBaru);

            fetch('../action/update_status_midtrans.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if(callback) callback();
            })
            .catch(error => {
                console.error('Error:', error);
                if(callback) callback();
            });
        }

        function bukaSuksesBayar() {
            const m = document.getElementById('suksesBayarModal');
            if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
        }

        function tutupSuksesBayar() {
            const m = document.getElementById('suksesBayarModal');
            if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
            window.location.reload();
        }

        function bukaGagalBayar() {
            const m = document.getElementById('gagalBayarModal');
            if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
        }

        function tutupGagalBayar() {
            const m = document.getElementById('gagalBayarModal');
            if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
            window.location.reload();
        }

        document.getElementById('pay-button')?.addEventListener('click', function(){
            const token = "<?= $snap_token ?>";

            if (!token || token === "") {
                alert("Token pembayaran tidak ditemukan. Silakan buat pesanan baru.");
                return;
            }

            snap.pay(token, {
                onSuccess: function(result){
                    updateStatusPesanan(<?= $id_order; ?>, 'MENUNGGU KONFIRMASI AGENT', function() {
                        bukaSuksesBayar();
                    });
                },
                onPending: function(result){
                    alert("Menunggu pembayaran Anda!");
                    window.location.reload();
                },
                onError: function(result){
                    updateStatusPesanan(<?= $id_order; ?>, 'GAGAL', function() {
                        bukaGagalBayar();
                    });
                }
            });
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeBatalModal();
        });
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>