<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../index.php?pesan=akses_ditolak");
    exit();
}

$id_user = $_SESSION['id_user'];
$token   = trim($_GET['token'] ?? '');

if ($token === '') {
    header("location:pesanan.php");
    exit();
}

$token_esc = mysqli_real_escape_string($koneksi, $token);

// Auto-close tiket > 72 jam tanpa aktivitas
mysqli_query($koneksi, "
    UPDATE tickets 
    SET status = 'CLOSED' 
    WHERE status != 'CLOSED' 
      AND COALESCE(updated_at, created_at) < DATE_SUB(NOW(), INTERVAL 72 HOUR)
");

// Ambil data tiket berdasarkan token & validasi pemilik
$q_tiket = mysqli_query($koneksi, "
    SELECT t.*, o.order_date, u.username AS agent_name, u.depot 
    FROM tickets t
    LEFT JOIN orders o ON t.id_order = o.id_order
    LEFT JOIN users u ON t.id_agent = u.id_user
    WHERE t.ticket_token = '$token_esc' AND t.id_user = '$id_user'
    LIMIT 1
");
$tiket = mysqli_fetch_assoc($q_tiket);

if (!$tiket) {
    echo "<script>alert('Tiket tidak ditemukan atau Anda tidak memiliki akses!'); window.location='pesanan.php';</script>";
    exit();
}

$id_tiket = (int)$tiket['id_ticket'];
$notif = '';

// ==========================================
// PROSES TUTUP TIKET MANUAL
// ==========================================
if (isset($_POST['tutup_tiket'])) {
    mysqli_query($koneksi, "
        UPDATE tickets SET status = 'CLOSED' 
        WHERE id_ticket = '$id_tiket' AND id_user = '$id_user'
    ");
    header("location:ticket_chat.php?token=$token_esc");
    exit();
}

// ==========================================
// PROSES KIRIM PESAN
// ==========================================
if (isset($_POST['kirim_pesan'])) {
    $pesan = trim($_POST['pesan'] ?? '');

    if ($pesan === '') {
        $notif = '<div class="bg-red-50 text-red-700 border border-red-200 px-4 py-2.5 rounded-xl text-sm font-semibold mb-4">Pesan tidak boleh kosong.</div>';
    } elseif ($tiket['status'] === 'CLOSED') {
        $notif = '<div class="bg-gray-100 text-gray-600 border border-gray-300 px-4 py-2.5 rounded-xl text-sm font-semibold mb-4">Tiket sudah ditutup, tidak dapat mengirim pesan.</div>';
    } else {
        $pesan_esc = mysqli_real_escape_string($koneksi, $pesan);

        mysqli_query($koneksi, "
            INSERT INTO ticket_messages (id_ticket, sender_role, sender_id, message, created_at)
            VALUES ('$id_tiket', 'USER', '$id_user', '$pesan_esc', NOW())
        ");

        $status_baru = ($tiket['status'] === 'OPEN') ? 'IN_PROGRESS' : $tiket['status'];

        mysqli_query($koneksi, "
            UPDATE tickets 
            SET status = '$status_baru', message = '$pesan_esc', updated_at = NOW() 
            WHERE id_ticket = '$id_tiket'
        ");

        header("location:ticket_chat.php?token=$token_esc");
        exit();
    }
}

// ==========================================
// AMBIL PESAN DALAM TIKET
// ==========================================
$q_pesan = mysqli_query($koneksi, "
    SELECT * FROM ticket_messages 
    WHERE id_ticket = '$id_tiket' 
    ORDER BY created_at ASC, id_message ASC
");
$pesan_list = [];
while ($row = mysqli_fetch_assoc($q_pesan)) {
    $pesan_list[] = $row;
}

if (empty($pesan_list)) {
    $pesan_list[] = [
        'id_message'  => 0,
        'sender_role' => 'USER',
        'sender_id'   => $tiket['id_user'],
        'message'     => $tiket['message'],
        'created_at'  => $tiket['created_at']
    ];
}

function formatWaktu($dt) {
    return empty($dt) ? '-' : date('d M Y, H:i', strtotime($dt));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat Tiket #<?= $tiket['id_ticket']; ?> - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-4 flex items-center justify-between">
            <a href="pesanan.php" class="text-gray-500 hover:text-primary transition font-medium flex items-center gap-1 text-sm">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Pesanan
            </a>
            <span class="text-xs font-semibold px-3 py-1 rounded-full 
                <?= $tiket['status'] === 'OPEN' ? 'bg-yellow-50 text-yellow-700 border border-yellow-200' : '' ?>
                <?= $tiket['status'] === 'IN_PROGRESS' ? 'bg-blue-50 text-blue-700 border border-blue-200' : '' ?>
                <?= $tiket['status'] === 'CLOSED' ? 'bg-gray-100 text-gray-600 border border-gray-300' : '' ?>
            ">
                Status: <?= $tiket['status']; ?>
            </span>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border-2 border-gray-200 overflow-hidden">

            <div class="bg-gray-50 p-4 md:p-5 border-b-2 border-gray-200">
                <div class="flex flex-wrap justify-between gap-3">
                    <div>
                        <h1 class="text-lg font-extrabold text-primary">
                            Tiket #<?= $tiket['id_ticket']; ?> — <?= htmlspecialchars($tiket['subject']); ?>
                        </h1>
                        <p class="text-xs text-gray-500 mt-1">
                            Pesanan: <span class="font-bold text-primary">#ORD-<?= $tiket['id_order']; ?></span>
                            <?php if (!empty($tiket['agent_name'])): ?>
                                • Agent: <span class="font-semibold text-gray-700"><?= htmlspecialchars($tiket['agent_name']); ?></span>
                                (<?= htmlspecialchars($tiket['depot'] ?? 'Depot'); ?>)
                            <?php else: ?>
                                • Agent: <span class="font-semibold text-gray-700">Belum ditentukan</span>
                            <?php endif; ?>
                        </p>
                    </div>
                    <div class="text-right text-xs text-gray-500">
                        Dibuat:<br>
                        <span class="font-semibold text-gray-700"><?= formatWaktu($tiket['created_at']); ?></span>
                    </div>
                </div>
            </div>

            <div class="p-4 md:p-6 space-y-4 bg-gray-50 max-h-[420px] overflow-y-auto" id="chatBox">
                <?php foreach ($pesan_list as $p): 
                    $isUser = $p['sender_role'] === 'USER';
                ?>
                    <div class="flex <?= $isUser ? 'justify-end' : 'justify-start'; ?>">
                        <div class="max-w-[80%]">
                            <div class="px-4 py-2.5 rounded-2xl text-sm leading-relaxed shadow-sm
                                <?= $isUser ? 'bg-primary text-white rounded-br-sm' : 'bg-white text-gray-700 border border-gray-200 rounded-bl-sm'; ?>">
                                <?= nl2br(htmlspecialchars($p['message'])); ?>
                            </div>
                            <div class="text-[10px] text-gray-400 mt-1 <?= $isUser ? 'text-right' : 'text-left'; ?>">
                                <?= $isUser ? 'Anda' : 'Agent'; ?> • <?= formatWaktu($p['created_at']); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="p-4 md:p-5 border-t-2 border-gray-200 bg-white">
                <?= $notif; ?>

                <?php if ($tiket['status'] === 'CLOSED'): ?>
                    <div class="bg-gray-100 text-gray-600 border border-gray-300 px-4 py-3 rounded-xl text-sm font-semibold text-center">
                        <i class="fa-solid fa-lock mr-1"></i> Tiket ini sudah ditutup. Silakan buat tiket baru dari halaman pesanan jika perlu bantuan lagi.
                    </div>
                <?php else: ?>
                    <form method="POST" class="space-y-3">
                        <textarea name="pesan" required rows="3"
                                  placeholder="Tulis balasan Anda..."
                                  class="w-full px-4 py-2.5 rounded-xl border-2 border-gray-200 focus:border-secondary focus:outline-none text-sm resize-none"></textarea>

                        <div class="flex flex-col sm:flex-row gap-2 justify-between">
                            <button type="submit" name="kirim_pesan"
                                    class="flex-1 bg-primary text-white px-6 py-2.5 rounded-xl text-sm font-bold hover:bg-secondary transition shadow-md flex items-center justify-center gap-2">
                                <i class="fa-solid fa-paper-plane"></i> Kirim Pesan
                            </button>
                            <button type="submit" name="tutup_tiket"
                                    onclick="return confirm('Yakin ingin menutup tiket ini? Anda tidak dapat mengirim pesan lagi setelah ditutup.')"
                                    class="flex-1 sm:flex-none border-2 border-red-300 bg-red-50 text-red-600 px-6 py-2.5 rounded-xl text-sm font-bold hover:bg-red-100 transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-lock"></i> Tutup Tiket
                            </button>
                        </div>
                    </form>

                    <p class="text-[11px] text-gray-400 mt-3 text-center">
                        <i class="fa-solid fa-circle-info mr-1"></i>
                        Tiket akan otomatis ditutup jika tidak ada aktivitas selama 3 hari (72 jam).
                    </p>
                <?php endif; ?>
            </div>

        </div>

    </main>

    <script>
        const chatBox = document.getElementById('chatBox');
        if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>