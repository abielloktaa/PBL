<?php
session_start();
include __DIR__ . '/../koneksi.php';

header('Content-Type: application/json');

if (!isset($_SESSION['id_user'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_user = $_SESSION['id_user'];
    $id_order = (int) ($_POST['id_order'] ?? 0);
    $status_baru = trim((string) ($_POST['status'] ?? ''));

    $status_diizinkan = [
        'MENUNGGU PEMBAYARAN',
        'MENUNGGU KONFIRMASI AGENT',
        'GAGAL',
    ];

    if ($id_order <= 0 || !in_array($status_baru, $status_diizinkan, true)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Permintaan tidak valid']);
        exit;
    }

    $cek_owner = mysqli_query($koneksi, "SELECT id_order FROM orders WHERE id_order = '$id_order' AND id_user = '$id_user' LIMIT 1");
    if (!$cek_owner || mysqli_num_rows($cek_owner) === 0) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Akses ditolak']);
        exit;
    }

    $status_esc = mysqli_real_escape_string($koneksi, $status_baru);
    $query = "UPDATE order_detail SET status = '$status_esc' WHERE id_order = '$id_order'";

    if (mysqli_query($koneksi, $query)) {
        echo json_encode(['status' => 'success']);
    } else {
        error_log("Gagal update status midtrans order #$id_order: " . mysqli_error($koneksi));
        http_response_code(500);
        echo json_encode(['status' => 'error']);
    }
}
?>