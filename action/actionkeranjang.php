<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (isset($_POST['tambah_keranjang'])) {
    $id_produk = $_POST['id_produk'];
    $qty       = (int)$_POST['qty'];

    if (!isset($_SESSION['keranjang'])) {
        $_SESSION['keranjang'] = array();
    }

    if (isset($_SESSION['keranjang'][$id_produk])) {
        $_SESSION['keranjang'][$id_produk] += $qty;
    } else {
        $_SESSION['keranjang'][$id_produk] = $qty;
    }

    header("Location:../user/keranjang.php");
    exit;
}

if (isset($_GET['tambah_lagi'])) {
    $id_produk = (int)$_GET['tambah_lagi'];

    $cek = mysqli_query($koneksi, "SELECT stock FROM product WHERE id_product = '$id_produk'");
    if (mysqli_num_rows($cek) === 0) {
        header("Location:../user/riwayat.php?pesan=produk_tidak_ada");
        exit;
    }
    $d = mysqli_fetch_assoc($cek);
    if ($d['stock'] <= 0) {
        header("Location:../user/riwayat.php?pesan=stok_habis");
        exit;
    }

    if (!isset($_SESSION['keranjang'])) {
        $_SESSION['keranjang'] = array();
    }

    if (isset($_SESSION['keranjang'][$id_produk])) {
        $_SESSION['keranjang'][$id_produk] += 1;
    } else {
        $_SESSION['keranjang'][$id_produk] = 1;
    }

    header("Location:../user/keranjang.php?pesan=beli_lagi_berhasil");
    exit;
}
