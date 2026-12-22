<?php
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../midtrans_config.php';

// Ambil data notifikasi dari Midtrans (format JSON)
$json_result = file_get_contents('php://input');
$result = json_decode($json_result, true);

if (!$result || empty($result['order_id']) || empty($result['transaction_status'])) {
    http_response_code(400);
    exit("Notifikasi tidak valid");
}

$order_id_midtrans = (string) $result['order_id']; // Formatnya: ORD-XX-TIMESTAMP
$status_code       = (string) ($result['status_code'] ?? '');
$gross_amount      = (string) ($result['gross_amount'] ?? '');
$signature_key     = (string) ($result['signature_key'] ?? '');

$expected_signature = hash('sha512', $order_id_midtrans . $status_code . $gross_amount . \Midtrans\Config::$serverKey);
if ($signature_key === '' || !hash_equals($expected_signature, $signature_key)) {
    http_response_code(403);
    exit("Signature tidak valid");
}

$transaction_status = (string) $result['transaction_status']; // capture, settlement, pending, deny, expire, cancel
$fraud_status = (string) ($result['fraud_status'] ?? '');

// Ekstrak ID Order Asli (Ambil angka 'XX' dari 'ORD-XX-TIMESTAMP')
$id_order_parts = explode('-', $order_id_midtrans);
$id_order_asli = isset($id_order_parts[1]) ? (int) $id_order_parts[1] : 0;
if ($id_order_asli <= 0) {
    http_response_code(400);
    exit("ID order tidak valid");
}

// Tentukan status baru berdasarkan notifikasi Midtrans
$status_baru = 'MENUNGGU PEMBAYARAN'; // Default

if ($transaction_status == 'capture') {
    if ($fraud_status == 'challenge') {
        // Pembayaran ditantang (biasanya untuk kartu kredit)
        $status_baru = 'MENUNGGU PEMBAYARAN';
    } else if ($fraud_status == 'accept') {
        $status_baru = 'MENUNGGU KONFIRMASI AGENT';
    }
} else if ($transaction_status == 'settlement') {
    // Pembayaran berhasil (QRIS, Transfer Bank, dll)
    $status_baru = 'MENUNGGU KONFIRMASI AGENT';
} else if ($transaction_status == 'pending') {
    $status_baru = 'MENUNGGU PEMBAYARAN';
} else if ($transaction_status == 'deny' || $transaction_status == 'expire' || $transaction_status == 'cancel') {
    $status_baru = 'GAGAL';
}

// Update status di tabel order_detail
$query_update = "UPDATE order_detail SET status = '$status_baru' WHERE id_order = '$id_order_asli'";

if (mysqli_query($koneksi, $query_update)) {
    // Berikan respon 200 OK ke Midtrans agar mereka tahu notifikasi diterima
    http_response_code(200);
    echo "Status pesanan #$id_order_asli berhasil diperbarui menjadi $status_baru";
} else {
    error_log("Midtrans webhook gagal update order #$id_order_asli: " . mysqli_error($koneksi));
    http_response_code(500);
    echo "Gagal mengupdate database";
}
?>