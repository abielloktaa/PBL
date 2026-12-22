<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['id_user'])) {
    echo json_encode(['status' => 'error']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_order = mysqli_real_escape_string($koneksi, $_POST['id_order']);
    $status_baru = mysqli_real_escape_string($koneksi, $_POST['status']);

    // Update status di tabel order_detail
    $query = "UPDATE order_detail SET status = '$status_baru' WHERE id_order = '$id_order'";
    
    if (mysqli_query($koneksi, $query)) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error']);
    }
}
?>