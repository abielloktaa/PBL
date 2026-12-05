<?php
session_start();
include __DIR__ . '/../koneksi.php';

$username = trim($_POST['username']);
$password = $_POST['password'];
$no_hp    = trim($_POST['no_hp']);
$email    = trim($_POST['email']);
$address  = trim($_POST['address']);
$depot    = trim($_POST['depot']);

$password_hash = password_hash($password, PASSWORD_DEFAULT);

// Cek duplikasi dengan Prepared Statement
$stmt_cek = $koneksi->prepare("SELECT id_user FROM users WHERE username = ? OR email = ?");
$stmt_cek->bind_param("ss", $username, $email);
$stmt_cek->execute();
if ($stmt_cek->get_result()->num_rows > 0) {
    $stmt_cek->close();
    header("location:../register.php?pesan=gagal");
    exit;
}
$stmt_cek->close();

// Insert dengan Prepared Statement
$stmt_insert = $koneksi->prepare("INSERT INTO users (username, password, no_hp, email, address, depot, id_role) VALUES (?, ?, ?, ?, ?, ?, 1)");
$stmt_insert->bind_param("ssssss", $username, $password_hash, $no_hp, $email, $address, $depot);

if ($stmt_insert->execute()) {
    $stmt_insert->close();
    header("location:../register.php?pesan=berhasil");
    exit;
} else {
    $stmt_insert->close();
    header("location:../register.php?pesan=gagal");
    exit;
}
?>