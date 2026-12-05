<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['id_user'])) {
    header("location: ../login.php");
    exit;
}

$id_user  = $_SESSION['id_user'];

$nama     = trim($_POST['nama']);
$no_hp    = trim($_POST['no_hp']);
$alamat   = trim($_POST['alamat']);
$password = trim($_POST['password']);
$depot    = isset($_POST['depot']) ? trim($_POST['depot']) : null;

$stmt_user = $koneksi->prepare("SELECT foto FROM users WHERE id_user = ?");
$stmt_user->bind_param("i", $id_user);
$stmt_user->execute();
$result_user = $stmt_user->get_result();
$user = $result_user->fetch_assoc();
$stmt_user->close();

if (!$user) {
    die("User tidak ditemukan.");
}

if (!empty($password)) {
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    if ($depot !== null) {
        $query = "UPDATE users SET username = ?, no_hp = ?, address = ?, depot = ?, password = ? WHERE id_user = ?";
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param("sssssi", $nama, $no_hp, $alamat, $depot, $password_hash, $id_user);
    } else {
        $query = "UPDATE users SET username = ?, no_hp = ?, address = ?, password = ? WHERE id_user = ?";
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param("ssssi", $nama, $no_hp, $alamat, $password_hash, $id_user);
    }
} else {
    if ($depot !== null) {
        $query = "UPDATE users SET username = ?, no_hp = ?, address = ?, depot = ? WHERE id_user = ?";
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param("ssssi", $nama, $no_hp, $alamat, $depot, $id_user);
    } else {
        $query = "UPDATE users SET username = ?, no_hp = ?, address = ? WHERE id_user = ?";
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param("sssi", $nama, $no_hp, $alamat, $id_user);
    }
}

if (!$stmt->execute()) {
    die("Gagal mengupdate data: " . $koneksi->error);
}
$stmt->close();

$_SESSION['username'] = $nama;

if (isset($_FILES['foto']) && $_FILES['foto']['error'] == 0) {
    $nama_file = $_FILES['foto']['name'];
    $ukuran    = $_FILES['foto']['size'];
    $tmp_file  = $_FILES['foto']['tmp_name'];
    $ekstensi  = strtolower(pathinfo($nama_file, PATHINFO_EXTENSION));

    $format_diizinkan = ['jpg', 'jpeg', 'png'];

    if (in_array($ekstensi, $format_diizinkan) && $ukuran <= 2000000) {
        $nama_file_baru = 'user_' . $id_user . '_' . time() . '.' . $ekstensi;

        $folder_tujuan = __DIR__ . '/../poto/';

        if (!is_dir($folder_tujuan)) {
            mkdir($folder_tujuan, 0777, true);
        }

        if (move_uploaded_file($tmp_file, $folder_tujuan . $nama_file_baru)) {
            if (!empty($user['foto']) && !str_contains((string)$user['foto'], 'dummy') && file_exists($folder_tujuan . $user['foto'])) {
                unlink($folder_tujuan . $user['foto']);
            }

            $stmt_foto = $koneksi->prepare("UPDATE users SET foto = ? WHERE id_user = ?");
            $stmt_foto->bind_param("si", $nama_file_baru, $id_user);
            $stmt_foto->execute();
            $stmt_foto->close();
        } else {
            die("Gagal memindahkan file. Cek izin akses folder.");
        }
    } else {
        die("Format file salah (hanya jpg, jpeg, png) atau ukuran lebih dari 2MB.");
    }
}

$role = $_SESSION['id_role'] ?? 1;
if ($role == 2) {
    header("location: ../agent/profile.php?pesan=update_berhasil");
} else {
    header("location: ../user/profile.php?pesan=update_berhasil");
}
exit;
