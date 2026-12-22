<?php
session_start();
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../media_helper.php';
require_once __DIR__ . '/../midtrans_config.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$id_user = $_SESSION['id_user'];
$username = $_SESSION['username'];

if (empty($_SESSION['keranjang'])) {
    header("location:keranjang.php");
    exit();
}

// ==========================================
// VALIDASI STOK + HITUNG VOUCHER
// ==========================================
$items_keranjang = [];
$total_belanja = 0;
$ada_masalah_stok = false;

foreach ($_SESSION['keranjang'] as $id_produk => $qty) {
    $id_produk = (int)$id_produk;
    $qty = (int)$qty;
    $query = mysqli_query($koneksi, "SELECT * FROM product WHERE id_product = '$id_produk'");
    $p = mysqli_fetch_assoc($query);

    if (!$p) continue;

    $stok_tersedia = max(0, (int)$p['stock']);
    if ($stok_tersedia <= 0 || $qty > $stok_tersedia) {
        $ada_masalah_stok = true;
    }

    $subtotal = $p['price'] * $qty;
    $total_belanja += $subtotal;
    $items_keranjang[] = [
        'id_produk' => $id_produk,
        'qty' => $qty,
        'produk' => $p,
        'subtotal' => $subtotal,
    ];
}

if ($ada_masalah_stok) {
    header("location:keranjang.php?pesan=stok_habis");
    exit();
}

// Hitung Diskon Voucher dari Session
$diskon = 0;
$voucher_aktif = $_SESSION['voucher'] ?? null;
if ($voucher_aktif && $total_belanja >= $voucher_aktif['minimal_belanja']) {
    if ($voucher_aktif['tipe_diskon'] === 'PERSEN') {
        $diskon = $total_belanja * ($voucher_aktif['nilai_diskon'] / 100);
        if ($voucher_aktif['maksimal_diskon'] > 0 && $diskon > $voucher_aktif['maksimal_diskon']) {
            $diskon = $voucher_aktif['maksimal_diskon'];
        }
    } else {
        $diskon = $voucher_aktif['nilai_diskon'];
    }
}
if ($diskon > $total_belanja) $diskon = $total_belanja;
$total_bayar = $total_belanja - $diskon;

$pesan_sukses = false;
$snap_token = "";
$id_order_baru = 0;

// ==========================================
// PROSES CHECKOUT & SIMPAN KE DATABASE
// ==========================================
if (isset($_POST['proses_checkout'])) {
    mysqli_begin_transaction($koneksi);

    try {
        $checkout_items = [];
        $id_agent = 0;

        // Recalculate subtotal di server & lock row produk
        $total_belanja_db = 0;
        foreach ($_SESSION['keranjang'] as $id_produk => $qty) {
            $id_produk = (int)$id_produk;
            $qty = (int)$qty;

            $q_prod = mysqli_query($koneksi, "SELECT id_agent, price, name_product, stock FROM product WHERE id_product = '$id_produk' FOR UPDATE");
            $d_prod = mysqli_fetch_assoc($q_prod);

            if (!$d_prod || $qty <= 0 || (int)$d_prod['stock'] < $qty) {
                throw new Exception('Stok produk tidak mencukupi.');
            }

            if ($id_agent === 0) {
                $id_agent = (int)$d_prod['id_agent'];
            }

            $subtotal = $d_prod['price'] * $qty;
            $total_belanja_db += $subtotal;

            $checkout_items[] = [
                'id_produk' => $id_produk,
                'qty' => $qty,
                'price' => $d_prod['price'],
                'name_product' => $d_prod['name_product'],
                'subtotal' => $subtotal,
            ];
        }

        if (empty($checkout_items)) {
            throw new Exception('Keranjang kosong.');
        }

        // Hitung ulang diskon berdasarkan total dari DB
        $diskon_db = 0;
        $id_voucher_db = 'NULL';
        if ($voucher_aktif && $total_belanja_db >= $voucher_aktif['minimal_belanja']) {
            if ($voucher_aktif['tipe_diskon'] === 'PERSEN') {
                $diskon_db = $total_belanja_db * ($voucher_aktif['nilai_diskon'] / 100);
                if ($voucher_aktif['maksimal_diskon'] > 0 && $diskon_db > $voucher_aktif['maksimal_diskon']) {
                    $diskon_db = $voucher_aktif['maksimal_diskon'];
                }
            } else {
                $diskon_db = $voucher_aktif['nilai_diskon'];
            }
            if ($diskon_db > $total_belanja_db) $diskon_db = $total_belanja_db;
            $id_voucher_db = (int)$voucher_aktif['id_voucher'];
        }

        $total_akhir_db = $total_belanja_db - $diskon_db;
        $tgl_order = date('Y-m-d H:i:s');

        // Simpan ke tabel orders (termasuk id_voucher & total_diskon)
        $query_order = "INSERT INTO orders (order_date, total_price, id_user, id_agent, id_voucher, total_diskon) 
                        VALUES ('$tgl_order', '$total_akhir_db', '$id_user', '$id_agent', $id_voucher_db, '$diskon_db')";
        if (!mysqli_query($koneksi, $query_order)) {
            error_log('Gagal membuat pesanan: ' . mysqli_error($koneksi));
            throw new Exception('Gagal membuat pesanan.');
        }

        $id_order_baru = mysqli_insert_id($koneksi);
        $total_bayar = $total_akhir_db;
        $diskon = $diskon_db;

        // Insert order_detail + kurangi stok
        $item_details = [];
        foreach ($checkout_items as $item) {
            $id_produk = $item['id_produk'];
            $qty = $item['qty'];
            $subtotal = $item['subtotal'];

            // Porsi diskon proporsional per item (opsional)
            $diskon_item = 0;
            if ($diskon_db > 0 && $total_belanja_db > 0) {
                $diskon_item = round(($subtotal / $total_belanja_db) * $diskon_db, 2);
            }

            $query_stok = "UPDATE product SET stock = stock - '$qty' WHERE id_product = '$id_produk' AND stock >= '$qty'";
            mysqli_query($koneksi, $query_stok);
            if (mysqli_affected_rows($koneksi) !== 1) {
                throw new Exception('Stok produk berubah saat checkout.');
            }

            $query_detail = "INSERT INTO order_detail (id_order, id_product, quantity_item, subtotal, status, id_voucher, diskon_item) 
                             VALUES ('$id_order_baru', '$id_produk', '$qty', '$subtotal', 'MENUNGGU PEMBAYARAN', $id_voucher_db, '$diskon_item')";
            if (!mysqli_query($koneksi, $query_detail)) {
                throw new Exception('Gagal menyimpan detail pesanan.');
            }

            $item_details[] = [
                'id' => $id_produk,
                'price' => (int)$item['price'],
                'quantity' => (int)$qty,
                'name' => substr($item['name_product'], 0, 50)
            ];
        }

        mysqli_commit($koneksi);
    } catch (Exception $e) {
        mysqli_rollback($koneksi);
        header("location:keranjang.php?pesan=stok_habis");
        exit();
    }

    // Midtrans
    $transaction_details = [
        'order_id' => 'ORD-' . $id_order_baru . '-' . time(),
        'gross_amount' => (int)$total_bayar
    ];

    $customer_details = [
        'first_name' => $username,
        'email' => 'user@example.com'
    ];

    $params = [
        'transaction_details' => $transaction_details,
        'item_details' => $item_details,
        'customer_details' => $customer_details,
    ];

    try {
        $snap_token = \Midtrans\Snap::getSnapToken($params);
        
        $q_first_detail = mysqli_query($koneksi, "SELECT id_order_detail FROM order_detail WHERE id_order = '$id_order_baru' ORDER BY id_order_detail ASC LIMIT 1");
        $d_first_detail = mysqli_fetch_assoc($q_first_detail);
        $id_detail_pertama = $d_first_detail['id_order_detail'];

        mysqli_query($koneksi, "UPDATE order_detail SET snap_token = '$snap_token' WHERE id_order_detail = '$id_detail_pertama'");
        
        $pesan_sukses = true;
    } catch (Exception $e) {
        echo "<script>alert('Gagal terhubung ke Midtrans: " . addslashes($e->getMessage()) . "');</script>";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
    
    <script type="text/javascript" src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="<?= htmlspecialchars(MIDTRANS_CLIENT_KEY); ?>"></script>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <?php if (!$pesan_sukses): ?>
            <div class="mb-6">
                <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-2">Konfirmasi Pesanan</h1>
                <p class="text-sm text-gray-500">Periksa kembali pesanan Anda sebelum melakukan pembayaran.</p>
            </div>

            <div class="bg-white rounded-2xl shadow-sm border-2 border-gray-200 overflow-hidden mb-6">
                <div class="p-6">
                    <h3 class="font-bold text-primary mb-4 border-b pb-2">Rincian Belanja</h3>
                    <div class="space-y-3">
                        <?php foreach ($items_keranjang as $item):
                            $p = $item['produk'];
                            $qty = $item['qty'];
                            $subtotal = $item['subtotal'];
                        ?>
                        <div class="flex justify-between items-center text-sm gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-12 h-12 bg-gray-100 rounded-lg flex items-center justify-center flex-shrink-0 overflow-hidden border border-gray-200">
                                    <?php if (media_has_image($p['img'])): ?>
                                        <img src="<?= htmlspecialchars(media_url($p['img'], '../poto/', 'w_200,c_limit,q_auto')); ?>" loading="lazy" decoding="async" class="w-full h-full object-cover" alt="<?= htmlspecialchars($p['name_product']); ?>">
                                    <?php else: ?>
                                        <i class="fa-solid fa-droplet text-secondary"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-primary truncate"><?= htmlspecialchars($p['name_product']); ?></p>
                                    <p class="text-gray-500"><?= $qty; ?> x Rp <?= number_format($p['price'], 0, ',', '.'); ?></p>
                                </div>
                            </div>
                            <p class="font-bold text-primary flex-shrink-0">Rp <?= number_format($subtotal, 0, ',', '.'); ?></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Ringkasan Voucher & Total -->
                <div class="bg-gray-50 p-6 border-t-2 border-gray-200 space-y-2">
                    <div class="flex justify-between text-sm text-gray-600">
                        <span>Subtotal Produk</span>
                        <span class="font-semibold">Rp <?= number_format($total_belanja, 0, ',', '.'); ?></span>
                    </div>

                    <?php if ($voucher_aktif && $diskon > 0): ?>
                        <div class="flex justify-between text-sm text-green-600">
                            <span>
                                Diskon Voucher (<?= htmlspecialchars($voucher_aktif['kode_voucher']); ?>)
                            </span>
                            <span class="font-bold">- Rp <?= number_format($diskon, 0, ',', '.'); ?></span>
                        </div>
                    <?php endif; ?>

                    <div class="pt-2 border-t border-gray-200 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                        <div>
                            <p class="text-sm text-gray-500 font-medium">Total Pembayaran</p>
                            <p class="text-2xl font-extrabold text-primary">Rp <?= number_format($total_bayar, 0, ',', '.'); ?></p>
                        </div>
                        <form action="" method="POST">
                            <button type="submit" name="proses_checkout" class="bg-primary text-white px-8 py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                                Lanjut ke Pembayaran <i class="fa-solid fa-arrow-right ml-1"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <div class="bg-white rounded-2xl shadow-soft border-2 border-gray-200 overflow-hidden max-w-lg mx-auto text-center mt-10">
                <div class="bg-blue-50 p-6 border-b-2 border-blue-100">
                    <div class="w-16 h-16 bg-white text-primary rounded-full flex items-center justify-center mx-auto mb-3 shadow-sm border border-blue-200">
                        <i class="fa-solid fa-file-invoice-dollar text-3xl"></i>
                    </div>
                    <h2 class="text-xl font-bold text-primary">Pesanan Berhasil Dibuat!</h2>
                    <p class="text-sm text-gray-600 mt-1">Nomor Pesanan: <strong>#ORD-<?= $id_order_baru; ?></strong></p>
                </div>

                <div class="p-8">
                    <p class="text-sm text-gray-500 mb-1">Total Tagihan</p>
                    <p class="text-3xl font-extrabold text-primary mb-8">Rp <?= number_format($total_bayar, 0, ',', '.'); ?></p>

                    <div class="border-t border-dashed border-gray-300 pt-6 flex flex-col gap-3">
                        <button id="pay-button" class="w-full bg-primary text-white py-4 rounded-xl font-bold hover:bg-secondary transition shadow-lg flex items-center justify-center gap-2 text-lg">
                            <i class="fa-solid fa-credit-card"></i> Pilih Metode Pembayaran
                        </button>
                        
                        <a href="detail_pesanan.php?id=<?= $id_order_baru; ?>" class="w-full bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">
                            Lihat Detail Pesanan
                        </a>
                    </div>
                </div>
            </div>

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
                            Terima kasih! Pesanan <strong>#ORD-<?= $id_order_baru; ?></strong> berhasil dibayar dan diteruskan ke agen.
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
                            Maaf, pembayaran Anda tidak berhasil diproses. Silakan coba lagi.
                        </p>
                        <button onclick="tutupGagalBayar()" class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>

            <script type="text/javascript">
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

                function tutupSuksesBayar() {
                    const m = document.getElementById('suksesBayarModal');
                    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
                    window.location.href = 'detail_pesanan.php?id=<?= $id_order_baru; ?>';
                }

                function tutupGagalBayar() {
                    const m = document.getElementById('gagalBayarModal');
                    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
                    window.location.href = 'keranjang.php';
                }

                document.getElementById('pay-button').onclick = function(){
                    const token = "<?= $snap_token ?>";
                    
                    if (!token || token === "") {
                        alert("Token pembayaran tidak valid. Silakan refresh halaman.");
                        return;
                    }

                    snap.pay(token, {
                        onSuccess: function(result){
                            updateStatusPesanan(<?= $id_order_baru; ?>, 'MENUNGGU KONFIRMASI AGENT', function() {
                                const m = document.getElementById('suksesBayarModal');
                                if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
                            });
                        },

                        onPending: function(result){
                            alert("Pesanan dibuat. Silakan selesaikan pembayaran Anda.");
                            window.location.href = 'detail_pesanan.php?id=<?= $id_order_baru; ?>';
                        },

                        onError: function(result){
                            updateStatusPesanan(<?= $id_order_baru; ?>, 'GAGAL', function() {
                                const m = document.getElementById('gagalBayarModal');
                                if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
                            });
                        },

                        onClose: function(){
                            alert('Anda menutup popup pembayaran sebelum menyelesaikannya.');
                        }
                    });
                };
            </script>
        <?php endif; ?>

    </main>

    <?php include '../layout/footer.php'; ?>
</body>
</html>
