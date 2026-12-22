<?php
session_start();
include __DIR__ . '/../koneksi.php';

header('Content-Type: application/json');

if (!isset($_SESSION['keranjang'])) {
    echo json_encode(['status' => 'error', 'message' => 'Keranjang kosong']);
    exit;
}

$response = ['status' => 'success'];

if (isset($_POST['hapus'])) {
    $id_hapus = (int)$_POST['hapus'];
    unset($_SESSION['keranjang'][$id_hapus]);
    $response['message'] = 'Barang dihapus';
}

if (isset($_POST['update_qty'])) {
    $id_produk = (int)$_POST['id_produk'];
    $jumlah_baru = (int)$_POST['jumlah'];

    if ($jumlah_baru <= 0) {
        unset($_SESSION['keranjang'][$id_produk]);
        $response['message'] = 'Barang dihapus';
    } else {
        $q_stok = mysqli_query($koneksi, "SELECT stock FROM product WHERE id_product = '$id_produk'");
        $produk = mysqli_fetch_assoc($q_stok);
        $stok = $produk ? (int)$produk['stock'] : 0;

        if ($stok <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Stok produk habis.', 'stock' => 0]);
            exit;
        }

        if ($jumlah_baru > $stok) {
            echo json_encode(['status' => 'error', 'message' => 'Jumlah melebihi stok yang tersedia.', 'stock' => $stok]);
            exit;
        }

        $_SESSION['keranjang'][$id_produk] = $jumlah_baru;
        $response['message'] = 'Jumlah diupdate';
    }
}

echo json_encode($response);
?>