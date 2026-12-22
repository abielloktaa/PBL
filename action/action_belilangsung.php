<?php
session_start();
// Karena action_beli_langsung.php ada di dalam folder action, gunakan ../koneksi.php
include __DIR__ . '/../koneksi.php'; 

header('Content-Type: application/json');
// ... (sisa kode ke bawahnya tetap sama seperti jawaban saya sebelumnya)
if (!isset($_SESSION['username'])) {
    echo json_encode(['status' => 'error', 'message' => 'Silakan login terlebih dahulu.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_produk']) && isset($_POST['qty'])) {
    $id_produk = (int)$_POST['id_produk'];
    $qty       = (int)$_POST['qty'];

    if ($id_produk <= 0 || $qty <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Jumlah produk tidak valid.']);
        exit;
    }

    $query = mysqli_query($koneksi, "SELECT stock FROM product WHERE id_product = '$id_produk'");
    $produk = mysqli_fetch_assoc($query);

    if (!$produk) {
        echo json_encode(['status' => 'error', 'message' => 'Produk tidak ditemukan.']);
        exit;
    }

    $stok = (int)$produk['stock'];
    $qty_lama = isset($_SESSION['keranjang'][$id_produk]) ? (int)$_SESSION['keranjang'][$id_produk] : 0;

    if ($stok <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Stok produk habis.']);
        exit;
    }

    if ($qty_lama + $qty > $stok) {
        echo json_encode(['status' => 'error', 'message' => 'Stok tidak mencukupi.']);
        exit;
    }

    if (!isset($_SESSION['keranjang'])) {
        $_SESSION['keranjang'] = [];
    }

    $_SESSION['keranjang'][$id_produk] = $qty_lama + $qty;

    echo json_encode(['status' => 'success', 'message' => 'Berhasil ditambahkan.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Permintaan tidak valid.']);
}
?>
