<?php
session_start();
include __DIR__ . '/../koneksi.php';

$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';
$no_hp    = $_POST['no_hp'] ?? '';
$email    = $_POST['email'] ?? '';
$address  = $_POST['address'] ?? '';
$depot    = $_POST['depot'] ?? '';

if (mb_strlen($password, 'UTF-8') < 6) {
    header("location:../registerdepot.php?pesan=gagal");
    exit;
}

$password_hash = password_hash($password, PASSWORD_DEFAULT);

$cek_user = mysqli_query($koneksi, "SELECT * FROM users WHERE username = '$username' OR email = '$email'");
if (mysqli_num_rows($cek_user) > 0) {
    header("location:../registerdepot.php?pesan=gagal");
    exit;
}

$query = "INSERT INTO users (username, password, no_hp, email, address, depot, id_role) 
          VALUES ('$username', '$password_hash', '$no_hp', '$email', '$address', '$depot', 2)";
$data = mysqli_query($koneksi, $query);

if ($data) {
    header("location:../registerdepot.php?pesan=berhasil");
    exit;
} else {
    error_log("Gagal registrasi depot: " . mysqli_error($koneksi));
    header("location:../registerdepot.php?pesan=gagal");
    exit;
}
?>
