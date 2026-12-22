<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['id_role']) || (string) $_SESSION['id_role'] !== '1') {
    header("location:../login.php?pesan=belum_login");
    exit;
}

// Tambah lagi dari riwayat (GET)
if (isset($_GET['tambah_lagi'])) {
    $id_produk = (int) $_GET['tambah_lagi'];

    if ($id_produk <= 0) {
        header("Location:../user/katalog.php");
        exit;
    }

    $q_stok = mysqli_query($koneksi, "SELECT stock FROM product WHERE id_product = '$id_produk'");
    $produk = mysqli_fetch_assoc($q_stok);

    if (!$produk) {
        header("Location:../user/katalog.php");
        exit;
    }

    $stok = (int) $produk['stock'];
    $qty_lama = isset($_SESSION['keranjang'][$id_produk]) ? (int) $_SESSION['keranjang'][$id_produk] : 0;

    if ($stok <= 0) {
        header("Location:../user/detail_produk.php?id=$id_produk&pesan=stok_habis");
        exit;
    }

    if ($qty_lama + 1 > $stok) {
        header("Location:../user/detail_produk.php?id=$id_produk&pesan=stok_kurang");
        exit;
    }

    if (!isset($_SESSION['keranjang'])) {
        $_SESSION['keranjang'] = array();
    }

    $_SESSION['keranjang'][$id_produk] = $qty_lama + 1;

    header("Location:../user/keranjang.php");
    exit;
}

// Tambah ke keranjang (POST)
if (isset($_POST['tambah_keranjang'])) {
    $id_produk = (int)($_POST['id_produk'] ?? 0);
    $qty       = (int)($_POST['qty'] ?? 0);

    if ($id_produk <= 0 || $qty <= 0) {
        header("Location:../user/katalog.php");
        exit;
    }

    $q_stok = mysqli_query($koneksi, "SELECT stock FROM product WHERE id_product = '$id_produk'");
    $produk = mysqli_fetch_assoc($q_stok);

    if (!$produk) {
        header("Location:../user/katalog.php");
        exit;
    }

    $stok = (int)$produk['stock'];
    $qty_lama = isset($_SESSION['keranjang'][$id_produk]) ? (int)$_SESSION['keranjang'][$id_produk] : 0;

    if ($stok <= 0) {
        header("Location:../user/detail_produk.php?id=$id_produk&pesan=stok_habis");
        exit;
    }

    if ($qty_lama + $qty > $stok) {
        header("Location:../user/detail_produk.php?id=$id_produk&pesan=stok_kurang");
        exit;
    }

    if (!isset($_SESSION['keranjang'])) {
        $_SESSION['keranjang'] = array();
    }

    $_SESSION['keranjang'][$id_produk] = $qty_lama + $qty;

    header("Location:../user/keranjang.php");
    exit;
}
?>