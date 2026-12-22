<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../index.php?pesan=akses_ditolak");
    exit();
}

$id_user = $_SESSION['id_user'];
$id_order = $_GET['id'] ?? 0;

$query_order = "SELECT o.*, u.username AS agent_name, u.address AS agent_address, u.depot 
                FROM orders o JOIN users u ON o.id_agent = u.id_user 
                WHERE o.id_order = '$id_order' AND o.id_user = '$id_user'";
$result_order = mysqli_query($koneksi, $query_order);
$order = mysqli_fetch_assoc($result_order);

if (!$order) { die("Invoice tidak ditemukan."); }

$query_user = mysqli_query($koneksi, "SELECT * FROM users WHERE id_user = '$id_user'");
$user = mysqli_fetch_assoc($query_user);

$status_pesanan = "MENUNGGU PEMBAYARAN";
$badge_status = "bg-yellow-100 text-yellow-700 border-yellow-200";
$metode_bayar = "Midtrans (QRIS / VA / E-Wallet)";

$q_cek_status = mysqli_query($koneksi, "SELECT status, snap_token FROM order_detail WHERE id_order = '$id_order' LIMIT 1");
if (mysqli_num_rows($q_cek_status) > 0) {
    $d_status = mysqli_fetch_assoc($q_cek_status);
    $status_pesanan = $d_status['status'];

    if ($status_pesanan == 'MENUNGGU PEMBAYARAN') {
        $badge_status = "bg-yellow-100 text-yellow-700 border-yellow-200";
        $metode_bayar = "Midtrans (Belum Dibayar)";
    } elseif ($status_pesanan == 'MENUNGGU KONFIRMASI AGENT') {
        $badge_status = "bg-blue-100 text-blue-700 border-blue-200";
        $metode_bayar = "Midtrans (Lunas)";
    } elseif ($status_pesanan == 'DIPROSES') {
        $badge_status = "bg-indigo-100 text-indigo-700 border-indigo-200";
        $metode_bayar = "Midtrans (Lunas)";
    } elseif ($status_pesanan == 'PENGANTARAN') {
        $badge_status = "bg-orange-100 text-orange-700 border-orange-200";
        $metode_bayar = "Midtrans (Lunas)";
    } elseif ($status_pesanan == 'SELESAI') {
        $badge_status = "bg-green-100 text-green-700 border-green-200";
        $metode_bayar = "Midtrans (Lunas)";
    } elseif ($status_pesanan == 'GAGAL') {
        $badge_status = "bg-red-100 text-red-700 border-red-200";
        $metode_bayar = "Midtrans (Gagal)";
    }
}

// Ambil data voucher jika ada
$voucher_kode = '';
if (!empty($order['id_voucher'])) {
    $id_v = (int)$order['id_voucher'];
    $q_v = mysqli_query($koneksi, "SELECT kode_voucher FROM vouchers WHERE id_voucher = '$id_v' LIMIT 1");
    $d_v = mysqli_fetch_assoc($q_v);
    $voucher_kode = $d_v['kode_voucher'] ?? '';
}

// Status berhasil untuk watermark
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
            <a href="detail_pesanan.php?id=<?= $order['id_order']; ?>" class="text-sm font-semibold text-gray-600 hover:text-primary">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
            <button onclick="window.print()" class="bg-primary text-white px-4 py-2 rounded-lg font-semibold shadow hover:bg-secondary">
                <i class="fa-solid fa-print"></i> Cetak Invoice
            </button>
        </div>

        <div class="bg-white rounded-xl shadow-lg overflow-hidden relative">
            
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
                        <h1 class="text-2xl font-bold tracking-widest uppercase">Invoice</h1>
                        <p class="text-sm text-white/70 mt-1">Detail Pembelian</p>
                    </div>
                    <div class="text-right">
                        <h2 class="text-xl font-bold">INV-<?= date('Ymd', strtotime($order['order_date'])); ?>-<?= $order['id_order']; ?></h2>
                        <p class="text-sm text-white/70 mt-1">Diterbitkan: <?= date('d M Y', strtotime($order['order_date'])); ?></p>
                    </div>
                </div>

                <div class="p-6 md:p-8">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                        <div class="bg-gray-50 p-4 rounded-xl border border-gray-100">
                            <h3 class="text-sm font-bold text-gray-500 mb-3"><i class="fa-solid fa-user text-blue-500 mr-2"></i>Informasi Pembeli</h3>
                            <table class="w-full text-sm">
                                <tr><td class="text-gray-500 py-1">Nama</td><td class="font-semibold text-right"><?= htmlspecialchars($user['username']); ?></td></tr>
                                <tr><td class="text-gray-500 py-1">Email</td><td class="font-semibold text-right"><?= htmlspecialchars($user['email']); ?></td></tr>
                                <tr><td class="text-gray-500 py-1">Nomor HP</td><td class="font-semibold text-right"><?= htmlspecialchars($user['no_hp']); ?></td></tr>
                                <tr><td class="text-gray-500 py-1">Tanggal</td><td class="font-semibold text-right"><?= date('d M Y', strtotime($order['order_date'])); ?></td></tr>
                            </table>
                        </div>

                        <div class="bg-gray-50 p-4 rounded-xl border border-gray-100">
                            <h3 class="text-sm font-bold text-gray-500 mb-3"><i class="fa-solid fa-wallet text-blue-500 mr-2"></i>Informasi Pembayaran</h3>
                            <table class="w-full text-sm">
                                <tr><td class="text-gray-500 py-1">Metode</td><td class="font-semibold text-right"><?= $metode_bayar; ?></td></tr>
                                <tr>
                                    <td class="text-gray-500 py-1">Status</td>
                                    <td class="text-right">
                                        <span class="font-bold text-[11px] px-2.5 py-1 rounded-md border <?= $badge_status; ?>">
                                            <?= $status_pesanan; ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr><td class="text-gray-500 py-1">ID Transaksi</td><td class="font-semibold text-right">TRX-<?= $order['id_order']; ?>-<?= date('Ymd', strtotime($order['order_date'])); ?></td></tr>
                            </table>
                        </div>
                    </div>

                    <div class="mb-8">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="font-bold text-gray-700 flex items-center gap-2">
                                <i class="fa-solid fa-box text-blue-500"></i> Produk yang dibeli
                            </h3>
                            <span class="bg-blue-100 text-blue-800 text-xs font-bold px-3 py-1 rounded-full"><?= mysqli_num_rows(mysqli_query($koneksi, "SELECT * FROM order_detail WHERE id_order = '$id_order'")); ?> Produk</span>
                        </div>
                        
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b-2 border-gray-100 text-xs text-gray-400 uppercase">
                                    <th class="py-3 font-semibold">Produk</th>
                                    <th class="py-3 font-semibold text-center">Status</th>
                                    <th class="py-3 font-semibold text-center">Kuantitas</th>
                                    <th class="py-3 font-semibold text-right">Harga</th>
                                    <th class="py-3 font-semibold text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $q_detail = mysqli_query($koneksi, "SELECT od.*, p.name_product, p.price, p.img FROM order_detail od JOIN product p ON od.id_product = p.id_product WHERE od.id_order = '$id_order'");
                                while($item = mysqli_fetch_assoc($q_detail)): 
                                    $badge_item = "bg-gray-100 text-gray-600 border-gray-200";
                                    if ($item['status'] == 'SELESAI') $badge_item = "bg-green-100 text-green-700 border-green-200";
                                    elseif ($item['status'] == 'DIPROSES') $badge_item = "bg-blue-100 text-blue-700 border-blue-200";
                                    elseif ($item['status'] == 'PENGANTARAN') $badge_item = "bg-orange-100 text-orange-700 border-orange-200";
                                    elseif ($item['status'] == 'MENUNGGU PEMBAYARAN') $badge_item = "bg-yellow-100 text-yellow-700 border-yellow-200";
                                    elseif ($item['status'] == 'MENUNGGU KONFIRMASI AGENT') $badge_item = "bg-purple-100 text-purple-700 border-purple-200";
                                    elseif ($item['status'] == 'GAGAL') $badge_item = "bg-red-100 text-red-700 border-red-200";
                                ?>
                                <tr class="border-b border-gray-50 hover:bg-gray-50">
                                    <td class="py-4 flex items-center gap-3">
                                        <div class="w-10 h-10 bg-blue-100 rounded flex items-center justify-center text-blue-500">
                                            <i class="fa-solid fa-droplet"></i>
                                        </div>
                                        <div>
                                            <p class="font-semibold text-gray-800"><?= htmlspecialchars($item['name_product']); ?></p>
                                            <p class="text-xs text-gray-500">Depot: <?= htmlspecialchars($order['agent_name']); ?></p>
                                        </div>
                                    </td>
                                    <td class="py-4 text-center">
                                        <span class="text-[10px] font-bold px-2 py-1 rounded border <?= $badge_item; ?>">
                                            <?= $item['status']; ?>
                                        </span>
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
                                <span>Ongkir</span>
                                <span>Rp 0</span>
                            </div>
                            <div class="flex justify-between py-3 border-t border-gray-200 mt-2">
                                <span class="font-bold text-gray-800 text-lg">Total</span>
                                <span class="font-extrabold text-[#0A3D7A] text-xl">Rp <?= number_format($order['total_price'], 0, ',', '.'); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-10 bg-blue-50 p-4 rounded-xl flex items-start gap-3 text-sm text-blue-800">
                        <i class="fa-solid fa-circle-info mt-0.5 text-blue-500"></i>
                        <p>Terima kasih telah berbelanja di GalonKu! Pesanan galon atau gas Anda telah berhasil dibuat. Invoice ini merupakan rincian pembelian Anda sebagai bukti transaksi resmi.</p>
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