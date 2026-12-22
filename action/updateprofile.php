<?php
session_start();
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../cloudinary_config.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role'])) {
    header("location:../login.php?pesan=belum_login");
    exit;
}

$id_user = $_SESSION['id_user'];
$id_role = (string) $_SESSION['id_role'];
$redirect_profile = ($id_role === '2') ? '../agent/profile.php' : '../user/profile.php';

// 1. Ambil data teks dari form
$nama     = $_POST['nama'];
$no_hp    = $_POST['no_hp'];
$alamat   = $_POST['alamat'];
$password = $_POST['password'];

// 2. Ambil data user lama dari database
$query_user = mysqli_query($koneksi, "SELECT * FROM users WHERE id_user = '$id_user'");
$user       = mysqli_fetch_assoc($query_user);

// 3. Validasi & upload foto ke Cloudinary terlebih dahulu (hentikan simpan jika gagal)
$new_upload = null;
$update_foto_query = "";

if (isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        echo "<script>alert('Gagal membaca file foto profil. Silakan coba lagi.'); history.back();</script>";
        exit;
    }

    $nama_file = $_FILES['foto']['name'];
    $ukuran    = $_FILES['foto']['size'];
    $tmp_file  = $_FILES['foto']['tmp_name'];
    $ekstensi  = strtolower(pathinfo($nama_file, PATHINFO_EXTENSION));

    $format_diizinkan = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($ekstensi, $format_diizinkan, true) || $ukuran > 2000000) {
        echo "<script>alert('Format file salah (gunakan JPG/PNG/WEBP) atau ukuran lebih dari 2MB.'); history.back();</script>";
        exit;
    }

    $public_id_base = 'user_' . $id_user . '_' . time() . '_' . bin2hex(random_bytes(3));
    $new_upload = cloudinary_upload_webp($tmp_file, 'pbl/users', $public_id_base);

    if (!$new_upload['ok']) {
        $err_js = json_encode($new_upload['error'] ?? 'Upload foto ke Cloudinary gagal.');
        echo "<script>alert($err_js); history.back();</script>";
        exit;
    }

    $foto_url_esc = mysqli_real_escape_string($koneksi, $new_upload['url']);
    $foto_pid_esc = mysqli_real_escape_string($koneksi, $new_upload['public_id']);
    $update_foto_query = ", foto = '$foto_url_esc', foto_public_id = '$foto_pid_esc'";
}

// 4. Update data profil & foto (Password Opsional)
if (!empty($password)) {
    if (mb_strlen($password, 'UTF-8') < 6) {
        if ($new_upload !== null) {
            cloudinary_destroy($new_upload['public_id']);
        }
        echo "<script>alert('Password minimal 6 karakter.'); history.back();</script>";
        exit;
    }
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    $query = "UPDATE users SET username = '$nama', no_hp = '$no_hp', address = '$alamat', password = '$password_hash' $update_foto_query WHERE id_user = '$id_user'";
} else {
    $query = "UPDATE users SET username = '$nama', no_hp = '$no_hp', address = '$alamat' $update_foto_query WHERE id_user = '$id_user'";
}

if (mysqli_query($koneksi, $query)) {
    if ($new_upload !== null && !empty($user['foto_public_id'])) {
        cloudinary_destroy($user['foto_public_id']);
    }
} else {
    if ($new_upload !== null) {
        cloudinary_destroy($new_upload['public_id']);
    }
    echo "<script>alert('Gagal memperbarui profil.'); history.back();</script>";
    exit;
}

// =======================================================
// PERBAIKAN: UPDATE SESSION USERNAME AGAR NAVBAR BERUBAH
// =======================================================
$_SESSION['username'] = $nama;

// 5. Kembali ke halaman profil sesuai role
header("location: $redirect_profile?pesan=update_berhasil");
exit;
?>