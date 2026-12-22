<?php
session_start();
include __DIR__ . '/../koneksi.php'; 

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../login.php?pesan=belum_login");
    exit();
}

$id_user = $_SESSION['id_user'];

// ==========================================
// PROSES VOUCHER
// ==========================================
$voucher_msg = '';
$voucher_err = '';

if (isset($_POST['pakai_voucher'])) {
    $kode_input = strtoupper(trim($_POST['kode_voucher'] ?? ''));

    if ($kode_input === '') {
        $voucher_err = 'Kode voucher tidak boleh kosong.';
    } else {
        $kode_esc = mysqli_real_escape_string($koneksi, $kode_input);
        $today = date('Y-m-d');

        $q_v = mysqli_query($koneksi, "
            SELECT * FROM vouchers 
            WHERE kode_voucher = '$kode_esc' 
              AND status_aktif = 1
              AND (berlaku_sampai IS NULL OR berlaku_sampai >= '$today')
            LIMIT 1
        ");
        $v = mysqli_fetch_assoc($q_v);

        if (!$v) {
            $voucher_err = 'Kode voucher tidak valid atau sudah kedaluwarsa.';
            unset($_SESSION['voucher']);
        } else {
            $subtotal_cek = 0;
            if (!empty($_SESSION['keranjang'])) {
                foreach ($_SESSION['keranjang'] as $idp => $qty) {
                    $idp = (int)$idp;
                    $qty = (int)$qty;
                    $qp = mysqli_query($koneksi, "SELECT price FROM product WHERE id_product = '$idp'");
                    $dp = mysqli_fetch_assoc($qp);
                    if ($dp) $subtotal_cek += ($dp['price'] * $qty);
                }
            }

            if ($subtotal_cek < (float)$v['minimal_belanja']) {
                $voucher_err = 'Minimal belanja untuk voucher ini adalah Rp ' . number_format($v['minimal_belanja'], 0, ',', '.');
                unset($_SESSION['voucher']);
            } else {
                $_SESSION['voucher'] = [
                    'id_voucher'      => $v['id_voucher'],
                    'kode_voucher'    => $v['kode_voucher'],
                    'tipe_diskon'     => $v['tipe_diskon'],
                    'nilai_diskon'    => (float)$v['nilai_diskon'],
                    'minimal_belanja' => (float)$v['minimal_belanja'],
                    'maksimal_diskon' => isset($v['maksimal_diskon']) ? (float)$v['maksimal_diskon'] : 0,
                ];
                $voucher_msg = 'Voucher berhasil diterapkan!';
            }
        }
    }
}

if (isset($_POST['lepas_voucher'])) {
    unset($_SESSION['voucher']);
    $voucher_msg = 'Voucher dilepas.';
}

$q_vlist = mysqli_query($koneksi, "
    SELECT * FROM vouchers 
    WHERE status_aktif = 1 
      AND (berlaku_sampai IS NULL OR berlaku_sampai >= CURDATE())
    ORDER BY minimal_belanja ASC
");
$daftar_voucher = [];
if ($q_vlist) {
    while ($rv = mysqli_fetch_assoc($q_vlist)) $daftar_voucher[] = $rv;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Keranjang Belanja - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">
        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
            <h1 class="text-xl sm:text-2xl font-extrabold text-primary">Keranjang Belanja Anda</h1>
            <a href="katalog.php" class="text-sm font-semibold text-secondary hover:underline self-start sm:self-auto">
                <i class="fa-solid fa-plus mr-1"></i> Tambah Barang
            </a>
        </div>

        <?php if (empty($_SESSION['keranjang'])) : ?>
            <div id="tampilan-kosong" class="bg-white p-6 sm:p-8 rounded-2xl shadow-soft text-center border border-gray-400">
                <i class="fa-solid fa-cart-shopping text-5xl sm:text-6xl text-gray-300 mb-4"></i>
                <p class="text-gray-500 mb-4 text-sm sm:text-base">Keranjang masih kosong.</p>
                <a href="katalog.php" class="bg-primary text-white px-6 py-2.5 rounded-xl hover:bg-secondary transition text-sm sm:text-base inline-block">
                    Belanja Sekarang
                </a>
            </div>
        <?php else : ?>
            <?php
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
                $stok_habis = $stok_tersedia <= 0;
                $melebihi_stok = !$stok_habis && ($qty > $stok_tersedia);

                if ($stok_habis || $melebihi_stok) {
                    $ada_masalah_stok = true;
                }

                $subtotal = $p['price'] * $qty;
                $total_belanja += $subtotal;
                $items_keranjang[] = [
                    'id_produk' => $id_produk,
                    'qty' => $qty,
                    'produk' => $p,
                    'stok_tersedia' => $stok_tersedia,
                    'stok_habis' => $stok_habis,
                    'melebihi_stok' => $melebihi_stok,
                    'subtotal' => $subtotal,
                ];
            }

            $diskon = 0;
            $voucher_aktif = $_SESSION['voucher'] ?? null;
            if ($voucher_aktif) {
                if ($total_belanja >= $voucher_aktif['minimal_belanja']) {
                    if ($voucher_aktif['tipe_diskon'] === 'PERSEN') {
                        $diskon = $total_belanja * ($voucher_aktif['nilai_diskon'] / 100);
                        if ($voucher_aktif['maksimal_diskon'] > 0 && $diskon > $voucher_aktif['maksimal_diskon']) {
                            $diskon = $voucher_aktif['maksimal_diskon'];
                        }
                    } else {
                        $diskon = $voucher_aktif['nilai_diskon'];
                    }
                }
            }
            if ($diskon > $total_belanja) $diskon = $total_belanja;
            $total_bayar = $total_belanja - $diskon;
            ?>

            <?php if ($ada_masalah_stok || (isset($_GET['pesan']) && $_GET['pesan'] === 'stok_habis')) : ?>
                <div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-xs sm:text-sm font-semibold">
                    Ada produk dengan stok habis atau melebihi stok tersedia. Hapus atau sesuaikan jumlah sebelum checkout.
                </div>
            <?php endif; ?>

            <?php if ($voucher_err !== ''): ?>
                <div class="mb-4 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-xs sm:text-sm font-semibold">
                    <i class="fa-solid fa-circle-exclamation mr-1"></i> <?= htmlspecialchars($voucher_err); ?>
                </div>
            <?php endif; ?>

            <?php if ($voucher_msg !== ''): ?>
                <div class="mb-4 bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-xs sm:text-sm font-semibold">
                    <i class="fa-solid fa-circle-check mr-1"></i> <?= htmlspecialchars($voucher_msg); ?>
                </div>
            <?php endif; ?>
            
            <div id="tampilan-keranjang" class="bg-white rounded-2xl shadow-soft border border-gray-400 overflow-hidden">
                <div class="p-4 sm:p-6">
                    <!-- TAMPILAN DESKTOP: TABEL -->
                    <div class="hidden md:block">
                        <table class="w-full text-left">
                            <thead>
                                <tr class="border-b text-sm text-gray-500">
                                    <th class="pb-3">Produk</th>
                                    <th class="pb-3 text-center w-32">Jumlah</th>
                                    <th class="pb-3 text-right">Subtotal</th>
                                    <th class="pb-3 text-center w-12">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items_keranjang as $item) :
                                    $id_produk = $item['id_produk'];
                                    $qty = $item['qty'];
                                    $p = $item['produk'];
                                    $stok_tersedia = $item['stok_tersedia'];
                                    $stok_habis = $item['stok_habis'];
                                    $melebihi_stok = $item['melebihi_stok'];
                                    $subtotal = $item['subtotal'];
                                ?>
                                <tr class="border-b <?= $stok_habis ? 'bg-red-50/40' : ''; ?>" id="row-<?= $id_produk; ?>">
                                    <td class="py-4">
                                        <p class="font-semibold text-primary"><?= htmlspecialchars($p['name_product']); ?></p>
                                        <p class="text-xs text-gray-400">Rp <?= number_format($p['price'], 0, ',', '.'); ?> / item</p>
                                        <?php if ($stok_habis): ?>
                                            <p class="text-xs font-bold text-red-600 mt-1">Stok habis</p>
                                        <?php elseif ($melebihi_stok): ?>
                                            <p class="text-xs font-bold text-red-600 mt-1">Stok tersisa <?= $stok_tersedia; ?></p>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <td class="py-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <button type="button" onclick="updateQty(<?= $id_produk; ?>, -1, <?= $stok_tersedia; ?>)" class="w-7 h-7 rounded bg-gray-100 text-primary hover:bg-gray-200 transition">
                                                <i class="fa-solid fa-minus text-xs"></i>
                                            </button>
                                            
                                            <input type="number" id="qty-<?= $id_produk; ?>" value="<?= $qty; ?>" min="0" max="<?= $stok_tersedia; ?>" <?= $stok_habis ? 'readonly' : ''; ?>
                                                onchange="updateQty(<?= $id_produk; ?>, 0, <?= $stok_tersedia; ?>)" 
                                                class="w-12 text-center py-1 border border-gray-300 rounded-lg text-sm font-bold text-primary focus:ring-2 focus:ring-secondary outline-none">
                                            
                                            <button type="button" onclick="updateQty(<?= $id_produk; ?>, 1, <?= $stok_tersedia; ?>)" <?= $stok_habis ? 'disabled' : ''; ?> class="w-7 h-7 rounded bg-gray-100 text-primary transition <?= $stok_habis ? 'opacity-50 cursor-not-allowed' : 'hover:bg-gray-200'; ?>">
                                                <i class="fa-solid fa-plus text-xs"></i>
                                            </button>
                                        </div>
                                    </td>

                                    <td class="py-4 text-right font-bold text-primary" id="subtotal-<?= $id_produk; ?>" data-price="<?= $p['price']; ?>">
                                        Rp <?= number_format($subtotal, 0, ',', '.'); ?>
                                    </td>

                                    <td class="py-4 text-center">
                                        <button type="button" onclick="hapusBarang(<?= $id_produk; ?>)" class="text-red-500 hover:text-red-700 transition" title="Hapus Barang">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- TAMPILAN MOBILE: CARD -->
                    <div class="md:hidden space-y-4">
                        <?php foreach ($items_keranjang as $item) :
                            $id_produk = $item['id_produk'];
                            $qty = $item['qty'];
                            $p = $item['produk'];
                            $stok_tersedia = $item['stok_tersedia'];
                            $stok_habis = $item['stok_habis'];
                            $melebihi_stok = $item['melebihi_stok'];
                            $subtotal = $item['subtotal'];
                        ?>
                        <div class="border border-gray-200 rounded-xl p-4 <?= $stok_habis ? 'bg-red-50/40' : 'bg-gray-50/50'; ?>" id="row-mobile-<?= $id_produk; ?>">
                            <div class="flex justify-between items-start gap-2 mb-2">
                                <div>
                                    <p class="font-bold text-primary text-sm"><?= htmlspecialchars($p['name_product']); ?></p>
                                    <p class="text-xs text-gray-400">Rp <?= number_format($p['price'], 0, ',', '.'); ?> / item</p>
                                    <?php if ($stok_habis): ?>
                                        <p class="text-xs font-bold text-red-600 mt-1">Stok habis</p>
                                    <?php elseif ($melebihi_stok): ?>
                                        <p class="text-xs font-bold text-red-600 mt-1">Stok tersisa <?= $stok_tersedia; ?></p>
                                    <?php endif; ?>
                                </div>
                                <button type="button" onclick="hapusBarang(<?= $id_produk; ?>)" class="text-red-500 hover:text-red-700 p-1">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </div>

                            <div class="flex items-center justify-between mt-3 pt-3 border-t border-gray-200">
                                <div class="flex items-center gap-2">
                                    <button type="button" onclick="updateQty(<?= $id_produk; ?>, -1, <?= $stok_tersedia; ?>)" class="w-8 h-8 rounded bg-white border border-gray-300 text-primary active:bg-gray-100">
                                        <i class="fa-solid fa-minus text-xs"></i>
                                    </button>
                                    <input type="number" id="qty-<?= $id_produk; ?>" value="<?= $qty; ?>" min="0" max="<?= $stok_tersedia; ?>" <?= $stok_habis ? 'readonly' : ''; ?>
                                        onchange="updateQty(<?= $id_produk; ?>, 0, <?= $stok_tersedia; ?>)" 
                                        class="w-12 text-center py-1 border border-gray-300 rounded-lg text-sm font-bold text-primary outline-none bg-white">
                                    <button type="button" onclick="updateQty(<?= $id_produk; ?>, 1, <?= $stok_tersedia; ?>)" <?= $stok_habis ? 'disabled' : ''; ?> class="w-8 h-8 rounded bg-white border border-gray-300 text-primary <?= $stok_habis ? 'opacity-50 cursor-not-allowed' : 'active:bg-gray-100'; ?>">
                                        <i class="fa-solid fa-plus text-xs"></i>
                                    </button>
                                </div>
                                <p class="font-extrabold text-primary text-sm" id="subtotal-<?= $id_produk; ?>" data-price="<?= $p['price']; ?>">
                                    Rp <?= number_format($subtotal, 0, ',', '.'); ?>
                                </p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- BAGIAN VOUCHER -->
                <div class="px-4 sm:px-6 pb-6">
                    <div class="bg-blue-50/60 border-2 border-dashed border-blue-200 rounded-2xl p-4">
                        <div class="flex items-center gap-2 mb-3">
                            <i class="fa-solid fa-ticket text-secondary"></i>
                            <h3 class="font-bold text-primary text-sm">Voucher Diskon</h3>
                        </div>

                        <?php if ($voucher_aktif): ?>
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white p-3 rounded-xl border border-blue-200">
                                <div>
                                    <p class="font-extrabold text-primary text-sm tracking-wide"><?= htmlspecialchars($voucher_aktif['kode_voucher']); ?></p>
                                    <p class="text-xs text-gray-500">
                                        Diskon:
                                        <?= $voucher_aktif['tipe_diskon'] === 'PERSEN' ? $voucher_aktif['nilai_diskon'] . '%' : 'Rp ' . number_format($voucher_aktif['nilai_diskon'], 0, ',', '.'); ?>
                                        <?php if ($voucher_aktif['maksimal_diskon'] > 0): ?>
                                            (Maks Rp <?= number_format($voucher_aktif['maksimal_diskon'], 0, ',', '.'); ?>)
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <form method="POST">
                                    <button type="submit" name="lepas_voucher" class="w-full sm:w-auto text-red-500 hover:text-red-700 text-xs font-bold border border-red-200 bg-red-50 px-3 py-1.5 rounded-lg transition">
                                        <i class="fa-solid fa-xmark mr-1"></i> Lepas
                                    </button>
                                </form>
                            </div>
                        <?php else: ?>
                            <form method="POST" class="flex flex-col sm:flex-row gap-2">
                                <input type="text" name="kode_voucher" placeholder="Masukkan kode voucher (contoh: HEMAT10)"
                                       class="flex-1 px-4 py-2.5 rounded-xl border-2 border-gray-200 focus:border-secondary focus:outline-none text-sm uppercase font-semibold">
                                <button type="submit" name="pakai_voucher"
                                        class="bg-primary text-white px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-secondary transition shadow-sm whitespace-nowrap">
                                    Pakai Voucher
                                </button>
                            </form>

                            <?php if (!empty($daftar_voucher)): ?>
                                <div class="mt-3 pt-3 border-t border-blue-200/60">
                                    <p class="text-[11px] text-gray-500 mb-2">Voucher tersedia:</p>
                                    <div class="flex flex-wrap gap-2">
                                        <?php foreach ($daftar_voucher as $v): ?>
                                            <button type="button"
                                                    onclick="isiKodeVoucher('<?= htmlspecialchars($v['kode_voucher']); ?>')"
                                                    class="text-[11px] font-bold px-2.5 py-1 rounded-lg border border-blue-300 bg-white text-primary hover:bg-blue-100 transition">
                                                <?= htmlspecialchars($v['kode_voucher']); ?> —
                                                <?= $v['tipe_diskon'] === 'PERSEN' ? $v['nilai_diskon'] . '%' : 'Rp ' . number_format($v['nilai_diskon'], 0, ',', '.'); ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- RINGKASAN & TOTAL -->
                <div class="bg-gray-50 p-4 sm:p-6 flex flex-col md:flex-row justify-between items-center border-t border-gray-200 gap-4">
                    <div class="w-full md:w-auto text-center md:text-left space-y-1">
                        <div class="flex justify-between md:justify-start md:gap-6 text-sm text-gray-500">
                            <span>Subtotal Produk</span>
                            <span class="font-bold text-gray-700" id="subtotal-produk-tampil">Rp <?= number_format($total_belanja, 0, ',', '.'); ?></span>
                        </div>

                        <?php if ($diskon > 0): ?>
                            <div class="flex justify-between md:justify-start md:gap-6 text-sm text-green-600">
                                <span>Diskon Voucher</span>
                                <span class="font-bold" id="diskon-tampil">- Rp <?= number_format($diskon, 0, ',', '.'); ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="pt-1 border-t border-gray-200">
                            <p class="text-xs text-gray-500">Total Pembayaran</p>
                            <p class="text-xl sm:text-2xl font-extrabold text-primary" id="total-belanja-tampil">
                                Rp <?= number_format($total_bayar, 0, ',', '.'); ?>
                            </p>
                        </div>
                    </div>
                    
                    <div class="flex flex-col sm:flex-row gap-3 w-full md:w-auto">
                        <?php if ($ada_masalah_stok): ?>
                            <button type="button" disabled class="bg-gray-300 text-gray-600 px-8 py-3 rounded-xl font-bold cursor-not-allowed w-full sm:w-auto text-sm sm:text-base">
                                Checkout Semua
                            </button>
                        <?php else: ?>
                            <button type="button" onclick="checkout()" class="bg-primary text-white px-8 py-3 rounded-xl font-bold hover:bg-secondary transition w-full sm:w-auto text-sm sm:text-base">
                                Checkout Semua
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- MODAL HAPUS -->
    <div id="deleteModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-6 sm:p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="w-20 h-20 mx-auto bg-red-50 rounded-full flex items-center justify-center mb-4 border-4 border-white shadow-sm">
                <i class="fa-solid fa-trash-can text-4xl text-red-500"></i>
            </div>
            
            <h2 class="text-xl font-extrabold text-primary mb-2">Hapus Barang?</h2>
            <p class="text-xs sm:text-sm text-gray-500 mb-6">Apakah Anda yakin ingin menghapus produk ini dari keranjang belanja Anda?</p>
            
            <div class="flex gap-3">
                <button onclick="closeDeleteModal()" class="flex-1 bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition text-sm">Batal</button>
                <button onclick="confirmDelete()" class="flex-1 bg-red-500 text-white py-3 rounded-xl font-bold hover:bg-red-600 transition shadow-md text-sm">Ya, Hapus</button>
            </div>
        </div>
    </div>

    <script>
        let productToDelete = null;

        function isiKodeVoucher(kode) {
            const input = document.querySelector('input[name="kode_voucher"]');
            if (input) {
                input.value = kode;
                input.focus();
            }
        }

        function updateQty(idProduk, change, maxStock) {
            // Ambil semua input qty dengan id sama (desktop & mobile)
            const inputs = document.querySelectorAll('#qty-' + idProduk);
            if (!inputs.length) return;

            const input = inputs[0];
            let currentVal = parseInt(input.value);
            let newVal = currentVal;

            if (change !== 0) {
                newVal = currentVal + change;
            }

            if (maxStock <= 0 && newVal > 0) {
                alert('Stok produk habis.');
                newVal = 0;
            } else if (newVal > maxStock) {
                alert('Jumlah melebihi stok yang tersedia!');
                newVal = maxStock;
            } else if (newVal < 0) {
                newVal = 0;
            }

            inputs.forEach(i => i.value = newVal);

            const formData = new FormData();
            formData.append('update_qty', '1');
            formData.append('id_produk', idProduk);
            formData.append('jumlah', newVal);

            fetch('updatekeranjang.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'error') {
                    alert(data.message);
                    window.location.reload();
                    return;
                }
                if (newVal === 0) {
                    window.location.reload();
                    return;
                }
                const price = parseInt(document.getElementById('subtotal-' + idProduk).getAttribute('data-price'));
                const subtotalBaru = price * newVal;
                document.querySelectorAll('#subtotal-' + idProduk).forEach(el => {
                    el.innerText = 'Rp ' + subtotalBaru.toLocaleString('id-ID');
                });
                hitungTotal();
                if (newVal <= maxStock && document.querySelector('button[disabled]')) {
                    window.location.reload();
                }
            });
        }

        function hapusBarang(idProduk) {
            productToDelete = idProduk;
            const modal = document.getElementById('deleteModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeDeleteModal() {
            const modal = document.getElementById('deleteModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            productToDelete = null;
        }

        function confirmDelete() {
            if (!productToDelete) return;

            const formData = new FormData();
            formData.append('hapus', productToDelete);

            fetch('updatekeranjang.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                window.location.reload();
            });
        }

        function hitungTotal() {
            let total = 0;
            const subtotals = document.querySelectorAll('[id^="subtotal-"]');
            
            subtotals.forEach(el => {
                const id = el.id.replace('subtotal-', '');
                const price = parseInt(el.getAttribute('data-price'));
                const qtyEl = document.getElementById('qty-' + id);
                if (qtyEl) {
                    const qty = parseInt(qtyEl.value);
                    total += (price * qty);
                }
            });

            const subtotalEl = document.getElementById('subtotal-produk-tampil');
            if (subtotalEl) subtotalEl.innerText = 'Rp ' + total.toLocaleString('id-ID');

            <?php if ($voucher_aktif): ?>
            setTimeout(() => window.location.reload(), 300);
            <?php else: ?>
            const totalEl = document.getElementById('total-belanja-tampil');
            if (totalEl) totalEl.innerText = 'Rp ' + total.toLocaleString('id-ID');
            <?php endif; ?>
        }

        function checkout() {
            window.location.href = 'checkout.php';
        }
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>