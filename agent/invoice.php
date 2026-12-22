<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "2") {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$id_agent = $_SESSION['id_user'];
$id_order = $_GET['id'] ?? 0;

$query_order = "SELECT o.*, u.username AS pembeli, u.no_hp, u.address 
                FROM orders o 
                JOIN users u ON o.id_user = u.id_user 
                WHERE o.id_order = '$id_order' AND o.id_agent = '$id_agent'";
$result_order = mysqli_query($koneksi, $query_order);
$order = mysqli_fetch_assoc($result_order);

if (!$order) { die("Invoice tidak ditemukan atau Anda tidak memiliki akses."); }

$q_agent = mysqli_query($koneksi, "SELECT * FROM users WHERE id_user = '$id_agent'");
$agent = mysqli_fetch_assoc($q_agent);

$q_cek_status = mysqli_query($koneksi, "SELECT status, snap_token FROM order_detail WHERE id_order = '$id_order' LIMIT 1");
$d_status = mysqli_fetch_assoc($q_cek_status);
$status_pesanan = $d_status['status'] ?? 'MENUNGGU PEMBAYARAN';
$snap_token     = $d_status['snap_token'] ?? '';

// Ambil data voucher jika dipakai di order ini
$voucher_kode = '';
if (!empty($order['id_voucher'])) {
    $id_v = (int)$order['id_voucher'];
    $q_v = mysqli_query($koneksi, "SELECT kode_voucher FROM vouchers WHERE id_voucher = '$id_v' LIMIT 1");
    $d_v = mysqli_fetch_assoc($q_v);
    $voucher_kode = $d_v['kode_voucher'] ?? '';
}

// Warna badge status
$badge_status = "bg-yellow-100 text-yellow-700 border-yellow-200";
if ($status_pesanan == 'MENUNGGU KONFIRMASI AGENT') $badge_status = "bg-blue-100 text-blue-700 border-blue-200";
elseif ($status_pesanan == 'DIPROSES') $badge_status = "bg-indigo-100 text-indigo-700 border-indigo-200";
elseif ($status_pesanan == 'PENGANTARAN') $badge_status = "bg-orange-100 text-orange-700 border-orange-200";
elseif ($status_pesanan == 'SELESAI') $badge_status = "bg-green-100 text-green-700 border-green-200";
elseif ($status_pesanan == 'GAGAL') $badge_status = "bg-red-100 text-red-700 border-red-200";

// Status pembayaran berhasil
$pembayaran_berhasil = in_array($status_pesanan, ['MENUNGGU KONFIRMASI AGENT', 'DIPROSES', 'PENGANTARAN', 'SELESAI']);
$total_diskon = (float)($order['total_diskon'] ?? 0);
$subtotal_produk = $order['total_price'] + $total_diskon;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Invoice #ORD-<?= $order['id_order']; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #f3f4f6; }
        @media print {
            body { background-color: white; }
            .no-print { display: none !important; }
            .shadow-lg { box-shadow: none !important; border: 1px solid #e5e7eb; }
            /* Pastikan watermark tetap tercetak */
            .watermark-lunas {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body class="font-sans text-gray-800 antialiased py-10">

    <div class="max-w-3xl mx-auto px-4">
        
        <div class="no-print flex justify-between items-center mb-6">
            <a href="pesanan.php" class="text-sm font-semibold text-gray-600 hover:text-primary transition">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Pesanan
            </a>
            <button onclick="window.print()" class="bg-primary text-white px-4 py-2 rounded-lg font-semibold shadow hover:bg-secondary transition">
                <i class="fa-solid fa-print"></i> Cetak Invoice
            </button>
        </div>

        <div class="bg-white rounded-xl shadow-lg overflow-hidden border border-gray-200 relative">
            
            <!-- ================= WATERMARK STAMP LUNAS BULAT (BACKGROUND) ================= -->
            <?php if ($pembayaran_berhasil): ?>
            <div class="watermark-lunas absolute inset-0 flex items-center justify-center pointer-events-none z-0 overflow-hidden">
                <div class="w-72 h-72 md:w-96 md:h-96 rounded-full border-[10px] border-green-500 flex items-center justify-center rotate-[-18deg] opacity-[0.08]">
                    <div class="w-64 h-64 md:w-80 md:h-80 rounded-full border-4 border-dashed border-green-500 flex flex-col items-center justify-center">
                        <i class="fa-solid fa-check text-green-600 text-5xl md:text-6xl mb-2"></i>
                        <span class="font-extrabold text-green-600 text-4xl md:text-5xl tracking-widest leading-none">LUNAS</span>
                        <span class="text-sm md:text-lg font-bold text-green-600 tracking-[0.3em] mt-2">PAID</span>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- KONTEN UTAMA (di atas watermark) -->
            <div class="relative z-10">

                <div class="bg-[#0A3D7A] p-6 md:p-8 text-white flex justify-between items-center">
                    <div>
                        <h1 class="text-2xl font-bold tracking-widest uppercase">INVOICE</h1>
                        <p class="text-sm text-white/70 mt-1"><?= htmlspecialchars($agent['depot'] ?? 'GalonKu Depot'); ?></p>
                    </div>
                    <div class="text-right">
                        <h2 class="text-xl font-bold">INV-<?= date('Ymd', strtotime($order['order_date'])); ?>-<?= $order['id_order']; ?></h2>
                        <p class="text-sm text-white/70 mt-1">Tanggal: <?= date('d M Y', strtotime($order['order_date'])); ?></p>
                    </div>
                </div>

                <div class="p-6 md:p-8">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                        <div class="bg-gray-50 p-4 rounded-xl border border-gray-100">
                            <h3 class="text-sm font-bold text-gray-500 mb-3"><i class="fa-solid fa-user text-blue-500 mr-2"></i>Informasi Pembeli</h3>
                            <table class="w-full text-sm">
                                <tr><td class="text-gray-500 py-1">Nama</td><td class="font-semibold text-right"><?= htmlspecialchars($order['pembeli']); ?></td></tr>
                                <tr><td class="text-gray-500 py-1">Nomor HP</td><td class="font-semibold text-right"><?= htmlspecialchars($order['no_hp']); ?></td></tr>
                                <tr><td class="text-gray-500 py-1">Alamat</td><td class="font-semibold text-right leading-tight"><?= htmlspecialchars($order['address']); ?></td></tr>
                            </table>
                        </div>

                        <div class="bg-gray-50 p-4 rounded-xl border border-gray-100">
                            <h3 class="text-sm font-bold text-gray-500 mb-3"><i class="fa-solid fa-store text-blue-500 mr-2"></i>Informasi Depot</h3>
                            <table class="w-full text-sm">
                                <tr><td class="text-gray-500 py-1">Nama Depot</td><td class="font-semibold text-right"><?= htmlspecialchars($agent['depot'] ?? 'Pusat'); ?></td></tr>
                                <tr><td class="text-gray-500 py-1">Agent</td><td class="font-semibold text-right"><?= htmlspecialchars($agent['username']); ?></td></tr>
                                <tr>
                                    <td class="text-gray-500 py-1">Status</td>
                                    <td class="text-right">
                                        <span class="font-bold text-[10px] px-2.5 py-1 rounded-md border <?= $badge_status; ?>">
                                            <?= $status_pesanan; ?>
                                        </span>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <div class="mb-8">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="font-bold text-gray-700 flex items-center gap-2">
                                <i class="fa-solid fa-box text-blue-500"></i> Rincian Pesanan
                            </h3>
                        </div>
                        
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b-2 border-gray-100 text-xs text-gray-400 uppercase">
                                    <th class="py-3 font-semibold">Produk</th>
                                    <th class="py-3 font-semibold text-center">Kuantitas</th>
                                    <th class="py-3 font-semibold text-right">Harga</th>
                                    <th class="py-3 font-semibold text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $q_detail = mysqli_query($koneksi, "SELECT od.*, p.name_product, p.price FROM order_detail od JOIN product p ON od.id_product = p.id_product WHERE od.id_order = '$id_order'");
                                while($item = mysqli_fetch_assoc($q_detail)): 
                                ?>
                                <tr class="border-b border-gray-50 hover:bg-gray-50">
                                    <td class="py-4 flex items-center gap-3">
                                        <div class="w-10 h-10 bg-blue-100 rounded flex items-center justify-center text-blue-500">
                                            <i class="fa-solid fa-droplet"></i>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-gray-800"><?= htmlspecialchars($item['name_product']); ?></p>
                                            <p class="text-xs text-gray-500">Status: <?= $item['status']; ?></p>
                                        </div>
                                    </td>
                                    <td class="py-4 text-center text-sm"><?= $item['quantity_item']; ?> item</td>
                                    <td class="py-4 text-right text-sm">Rp <?= number_format($item['price'], 0, ',', '.'); ?></td>
                                    <td class="py-4 text-right font-semibold text-sm">Rp <?= number_format($item['subtotal'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="border-t-2 border-dashed border-gray-200 pt-6">
                        <div class="w-full md:w-1/2 ml-auto">
                            <div class="flex justify-between py-2 text-sm text-gray-600">
                                <span>Subtotal Produk</span>
                                <span>Rp <?= number_format($subtotal_produk, 0, ',', '.'); ?></span>
                            </div>

                            <?php if ($total_diskon > 0): ?>
                            <div class="flex justify-between py-2 text-sm text-green-600">
                                <span>
                                    Diskon Voucher
                                    <?php if ($voucher_kode !== ''): ?>
                                        (<?= htmlspecialchars($voucher_kode); ?>)
                                    <?php endif; ?>
                                </span>
                                <span>- Rp <?= number_format($total_diskon, 0, ',', '.'); ?></span>
                            </div>
                            <?php endif; ?>

                            <div class="flex justify-between py-2 text-sm text-gray-600">
                                <span>Ongkos Kirim</span>
                                <span>Rp 0</span>
                            </div>
                            <div class="flex justify-between py-3 border-t border-gray-200 mt-2">
                                <span class="font-bold text-gray-800 text-lg">Total Pembayaran</span>
                                <span class="font-extrabold text-[#0A3D7A] text-xl">Rp <?= number_format($order['total_price'], 0, ',', '.'); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- ================= BUKTI PEMBAYARAN GATEWAY ================= -->
                    <div class="mt-8 bg-gray-50 border-2 <?= $pembayaran_berhasil ? 'border-green-200' : 'border-yellow-200'; ?> rounded-2xl p-5">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="font-bold text-gray-800 flex items-center gap-2">
                                <i class="fa-solid <?= $pembayaran_berhasil ? 'fa-circle-check text-green-500' : 'fa-hourglass-half text-yellow-500'; ?>"></i>
                                Bukti Pembayaran
                            </h3>

                            <?php if ($pembayaran_berhasil): ?>
                                <span class="bg-green-100 text-green-700 border border-green-200 text-xs font-bold px-3 py-1 rounded-full">
                                    PEMBAYARAN BERHASIL
                                </span>
                            <?php else: ?>
                                <span class="bg-yellow-100 text-yellow-700 border border-yellow-200 text-xs font-bold px-3 py-1 rounded-full">
                                    BELUM DIBAYAR
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="text-sm text-gray-600 space-y-1.5">
                            <p><span class="text-gray-500 inline-block w-40">Order ID Midtrans</span>: <span class="font-semibold text-gray-800">ORD-<?= $order['id_order']; ?>-<?= strtotime($order['order_date']); ?></span></p>
                            <p><span class="text-gray-500 inline-block w-40">Metode Pembayaran</span>: <span class="font-semibold text-gray-800">Payment Gateway (Midtrans)</span></p>
                            <p><span class="text-gray-500 inline-block w-40">Waktu Transaksi</span>: <span class="font-semibold text-gray-800"><?= date('d M Y, H:i', strtotime($order['order_date'])); ?> WIB</span></p>
                            <p><span class="text-gray-500 inline-block w-40">Status Transaksi</span>: 
                                <span class="font-bold <?= $pembayaran_berhasil ? 'text-green-600' : 'text-yellow-600'; ?>">
                                    <?= $pembayaran_berhasil ? 'Settlement / Berhasil' : 'Pending / Menunggu Pembayaran'; ?>
                                </span>
                            </p>
                            <?php if (!empty($snap_token)): ?>
                            <p><span class="text-gray-500 inline-block w-40">Token Transaksi</span>: <span class="font-mono text-xs text-gray-700 break-all"><?= htmlspecialchars($snap_token); ?></span></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mt-6 bg-blue-50 p-4 rounded-xl flex items-start gap-3 text-sm text-blue-800">
                        <i class="fa-solid fa-circle-info mt-0.5 text-blue-500"></i>
                        <p>Invoice ini merupakan bukti pesanan yang sah dari GalonKu. Harap simpan invoice ini sebagai bukti transaksi Anda.</p>
                    </div>
                </div>
            </div>

        </div>

        <div class="text-center text-xs text-gray-400 mt-8 no-print">
            © <?= date('Y'); ?> GalonKu. All rights reserved.
        </div>

    </div>

</body>
</html>