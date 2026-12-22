<?php
session_start();
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../media_helper.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../login.php?pesan=belum_login");
    exit();
}

$username = $_SESSION['username'];

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("location:katalog.php");
    exit();
}

$id_produk = (int)$_GET['id'];

$query = "SELECT product.*, users.username AS agent_name, users.depot 
          FROM product 
          LEFT JOIN users ON product.id_agent = users.id_user 
          WHERE product.id_product = '$id_produk'";
$result = mysqli_query($koneksi, $query);
$produk = mysqli_fetch_assoc($result);

if (!$produk) {
    echo "<script>alert('Produk dengan ID $id_produk tidak ditemukan di database!'); window.location='katalog.php';</script>";
    exit();
}

$stok_produk = max(0, (int)$produk['stock']);
$stok_habis = $stok_produk <= 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($produk['name_product']); ?> - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-5 text-sm">
            <a href="katalog.php" class="text-gray-500 hover:text-primary transition font-medium flex items-center gap-1">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Katalog
            </a>
        </div>

        <div class="bg-white rounded-3xl shadow-sm border-2 border-gray-200 overflow-hidden hover:shadow-md transition-shadow">
            <div class="flex flex-col md:flex-row">
                
                <div class="md:w-2/5 bg-gray-50 p-8 flex items-center justify-center min-h-[300px] border-b-2 md:border-b-0 md:border-r-2 border-gray-200">
                    <?php if (media_has_image($produk['img'])) { ?>
                        <img src="<?= htmlspecialchars(media_url($produk['img'], '../poto/', 'w_800,c_limit,q_auto')); ?>" decoding="async" class="w-full h-full max-h-[300px] object-contain drop-shadow-lg" alt="<?= htmlspecialchars($produk['name_product']); ?>">
                    <?php } else { ?>
                        <i class="fa-solid fa-droplet text-8xl md:text-9xl text-secondary opacity-30"></i>
                    <?php } ?>
                </div>

                <div class="md:w-3/5 p-6 md:p-8 flex flex-col justify-center">
                    
                    <span class="bg-blue-50 text-secondary border border-blue-100 text-xs font-bold px-3 py-1 rounded-full w-max mb-3">
                        Kategori Galon/Gas
                    </span>

                    <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-3 leading-tight">
                        <?= htmlspecialchars($produk['name_product']); ?>
                    </h1>

                    <div class="flex flex-wrap items-center gap-2 text-sm mb-5 bg-gray-50 p-3 rounded-xl border border-gray-100">
                        <i class="fa-solid fa-store text-secondary"></i> 
                        
                        <?php if (!empty($produk['agent_name'])) { ?>
                            <a href="portofolio_depot.php?id=<?= $produk['id_agent']; ?>" class="hover:text-primary hover:underline transition font-bold text-gray-700">
                                <?= htmlspecialchars($produk['agent_name']); ?> 
                                <span class="font-normal text-gray-500">(<?= htmlspecialchars($produk['depot'] ?? 'Pusat'); ?>)</span>
                            </a>
                        <?php } else { ?>
                            <span class="font-bold text-gray-700">GalonKu Pusat</span>
                        <?php } ?>
                    </div>

                    <div class="border-t-2 border-dashed border-gray-200 py-4 mb-4">
                        <p class="text-3xl md:text-4xl font-extrabold text-primary">
                            Rp <?= number_format($produk['price'], 0, ',', '.'); ?>
                        </p>
                    </div>

                    <div class="mb-6">
                        <h3 class="font-bold text-primary text-sm mb-2">Deskripsi</h3>
                        <p class="text-sm text-gray-600 leading-relaxed">
                            Ini adalah produk <?= htmlspecialchars($produk['name_product']); ?>. Kualitas terjamin, higienis, dan langsung dikirim ke rumah Anda oleh depot terdekat.
                        </p>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-4 mb-6">
                        <div class="flex items-center gap-2 text-sm font-medium text-gray-600">
                            <i class="fa-solid fa-boxes-stacked text-secondary"></i>
                            Stok:
                            <?php if ($stok_habis): ?>
                                <span class="bg-red-100 text-red-700 text-xs font-bold px-2.5 py-0.5 rounded-md">Stok Habis</span>
                            <?php else: ?>
                                <span class="font-bold text-primary text-base"><?= $stok_produk; ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="flex items-center gap-3">
                            <span class="text-sm font-bold text-primary">Jumlah:</span>
                            <div class="flex items-center bg-gray-100 rounded-xl border border-gray-200">
                                <button type="button" onclick="changeQty(-1)" <?= $stok_habis ? 'disabled' : ''; ?> class="w-10 h-10 flex items-center justify-center text-primary rounded-l-xl transition <?= $stok_habis ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-200'; ?>">
                                    <i class="fa-solid fa-minus text-xs"></i>
                                </button>
                                <input id="qty" type="number" value="<?= $stok_habis ? 0 : 1; ?>" min="<?= $stok_habis ? 0 : 1; ?>" max="<?= $stok_produk; ?>" readonly
                                    class="w-12 h-10 text-center bg-transparent font-bold text-primary outline-none">
                                <button type="button" onclick="changeQty(1)" <?= $stok_habis ? 'disabled' : ''; ?> class="w-10 h-10 flex items-center justify-center text-primary rounded-r-xl transition <?= $stok_habis ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-200'; ?>">
                                    <i class="fa-solid fa-plus text-xs"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <?php if (isset($_GET['pesan']) && $_GET['pesan'] === 'stok_habis'): ?>
                        <p class="mb-4 text-sm font-semibold text-red-700 bg-red-50 border border-red-200 rounded-xl px-4 py-2.5">Stok produk habis, tidak dapat dimasukkan ke keranjang.</p>
                    <?php elseif (isset($_GET['pesan']) && $_GET['pesan'] === 'stok_kurang'): ?>
                        <p class="mb-4 text-sm font-semibold text-red-700 bg-red-50 border border-red-200 rounded-xl px-4 py-2.5">Jumlah melebihi stok yang tersedia.</p>
                    <?php endif; ?>

                    <div class="flex flex-col sm:flex-row gap-3 pt-4 border-t-2 border-gray-100">
                        <form action="../action/actionkeranjang.php" method="POST" class="w-full">
                            <input type="hidden" name="id_produk" value="<?= $produk['id_product']; ?>">
                            <input type="hidden" name="qty" id="qty_hidden" value="<?= $stok_habis ? 0 : 1; ?>">
                            
                            <?php if ($stok_habis): ?>
                                <button type="button" disabled
                                    class="w-full bg-gray-300 text-gray-600 py-3.5 rounded-xl font-bold cursor-not-allowed flex items-center justify-center gap-2">
                                    <i class="fa-solid fa-ban"></i>
                                    Stok Habis
                                </button>
                            <?php else: ?>
                                <button type="submit" name="tambah_keranjang" 
                                    class="w-full bg-primary text-white py-3.5 rounded-xl font-bold hover:bg-secondary transition shadow-md flex items-center justify-center gap-2">
                                    <i class="fa-solid fa-cart-plus"></i>
                                    Tambah ke Keranjang
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>

                </div>
            </div>
        </div>

    </main>

    <script>
        const stokProduk = <?= $stok_produk; ?>;

        function changeQty(delta) {
            if (stokProduk <= 0) return;

            const input = document.getElementById('qty');
            let val = parseInt(input.value) + delta;
            
            if (val < 1) val = 1;
            if (val > stokProduk) {
                val = stokProduk;
                alert('Jumlah melebihi stok tersedia!');
            }
            input.value = val;
            
            document.getElementById('qty_hidden').value = val;
        }
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>