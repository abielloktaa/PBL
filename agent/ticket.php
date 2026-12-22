<?php
session_start();
include __DIR__ . '/../koneksi.php';

// ==========================================
// PROTEKSI ROLE TANPA REDIRECT LOOP
// ==========================================
$is_agent = (
    isset($_SESSION['username']) &&
    isset($_SESSION['id_role']) &&
    (string)$_SESSION['id_role'] === "2"
);

if (!$is_agent) {
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Akses Ditolak - Agent GalonKu</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    </head>
    <body class="font-sans antialiased bg-gray-100 flex items-center justify-center min-h-screen p-4">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center shadow-2xl relative overflow-hidden">
            <div class="w-20 h-20 mx-auto bg-red-50 rounded-full flex items-center justify-center mb-4 border-4 border-white shadow-sm">
                <i class="fa-solid fa-lock text-4xl text-red-500"></i>
            </div>
            <h2 class="text-xl font-extrabold text-[#0A3D7A] mb-2">Akses Ditolak</h2>
            <p class="text-sm text-gray-500 mb-6">
                Halaman <strong>Daftar Tiket Agent</strong> hanya dapat diakses setelah login menggunakan akun <strong>Agent</strong> (Role 2).
            </p>
            <div class="flex flex-col gap-2">
                <a href="../login.php" class="w-full bg-[#0A3D7A] text-white py-3 rounded-xl font-bold hover:bg-[#3770BF] transition shadow-md">
                    Ke Halaman Login
                </a>
                <a href="../index.php" class="w-full bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">
                    Kembali ke Beranda
                </a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit();
}

$id_agent = $_SESSION['id_user'];

// Auto-close tiket > 72 jam tanpa aktivitas
mysqli_query($koneksi, "
    UPDATE tickets 
    SET status = 'CLOSED' 
    WHERE status != 'CLOSED' 
      AND COALESCE(updated_at, created_at) < DATE_SUB(NOW(), INTERVAL 72 HOUR)
");

// ==========================================
// PROSES BUKA KEMBALI TIKET (via token)
// ==========================================
if (isset($_POST['buka_kembali'])) {
    $token_buka = mysqli_real_escape_string($koneksi, $_POST['token'] ?? '');

    if ($token_buka !== '') {
        mysqli_query($koneksi, "
            UPDATE tickets 
            SET status = 'IN_PROGRESS', updated_at = NOW() 
            WHERE ticket_token = '$token_buka' 
              AND (id_agent = '$id_agent' OR id_agent IS NULL)
        ");

        $_SESSION['alert_type'] = 'success';
        $_SESSION['alert_msg']  = 'Tiket berhasil dibuka kembali!';
        header("location:balasticket.php?token=" . urlencode($token_buka));
        exit();
    }
}

// Ambil flash alert dari session
$alert_type = $_SESSION['alert_type'] ?? '';
$alert_msg  = $_SESSION['alert_msg']  ?? '';
unset($_SESSION['alert_type'], $_SESSION['alert_msg']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tiket Masuk - Agent GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-6">
            <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-1">Daftar Tiket Pembeli</h1>
            <p class="text-sm text-gray-500">Balas pertanyaan atau keluhan pembeli terkait pesanan Anda.</p>
        </div>

        <div class="space-y-4">
            <?php
            $q_tiket = mysqli_query($koneksi, "
                SELECT t.*, u.username AS nama_user, o.order_date
                FROM tickets t
                LEFT JOIN users u ON t.id_user = u.id_user
                LEFT JOIN orders o ON t.id_order = o.id_order
                WHERE t.id_agent = '$id_agent' OR t.id_agent IS NULL
                ORDER BY t.created_at DESC
            ");

            if (mysqli_num_rows($q_tiket) == 0) {
                echo '<div class="bg-white p-8 rounded-2xl shadow-sm text-center border-2 border-gray-200">
                        <i class="fa-solid fa-ticket text-5xl text-gray-300 mb-3"></i>
                        <p class="text-gray-500 text-sm font-medium">Belum ada tiket masuk saat ini.</p>
                      </div>';
            }

            while ($t = mysqli_fetch_assoc($q_tiket)) {
                // Pastikan tiket punya token; jika kosong, buatkan otomatis
                $token_tiket = trim($t['ticket_token'] ?? '');
                if ($token_tiket === '') {
                    $token_tiket = bin2hex(random_bytes(16));
                    $id_tkt_ini = (int)$t['id_ticket'];
                    mysqli_query($koneksi, "
                        UPDATE tickets 
                        SET ticket_token = '$token_tiket' 
                        WHERE id_ticket = '$id_tkt_ini'
                    ");
                }

                $badge = "bg-yellow-50 text-yellow-700 border-yellow-200";
                if ($t['status'] === 'IN_PROGRESS') $badge = "bg-blue-50 text-blue-700 border border-blue-200";
                if ($t['status'] === 'CLOSED') $badge = "bg-gray-100 text-gray-600 border border-gray-300";
            ?>
                <div class="bg-white rounded-2xl p-5 shadow-sm border-2 border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <span class="font-extrabold text-primary text-base">#TKT-<?= $t['id_ticket']; ?></span>
                            <span class="text-xs font-bold px-2.5 py-0.5 rounded-full border <?= $badge; ?>">
                                <?= $t['status']; ?>
                            </span>
                        </div>
                        <h3 class="font-bold text-gray-800 text-sm"><?= htmlspecialchars($t['subject']); ?></h3>
                        <p class="text-xs text-gray-500 mt-1">
                            Dari: <span class="font-semibold text-gray-700"><?= htmlspecialchars($t['nama_user'] ?? 'User'); ?></span>
                            • Pesanan: <span class="font-semibold text-primary">#ORD-<?= $t['id_order']; ?></span>
                            • <?= date('d M Y, H:i', strtotime($t['created_at'])); ?>
                        </p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <a href="balasticket.php?token=<?= urlencode($token_tiket); ?>"
                           class="inline-flex items-center justify-center gap-2 bg-primary text-white px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-secondary transition shadow-sm">
                            <i class="fa-solid <?= $t['status'] === 'CLOSED' ? 'fa-eye' : 'fa-comments'; ?>"></i>
                            <?= $t['status'] === 'CLOSED' ? 'Lihat Tiket' : 'Buka & Balas'; ?>
                        </a>

                        <?php if ($t['status'] === 'CLOSED'): ?>
                        <form method="POST" action="ticket.php">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($token_tiket); ?>">
                            <button type="submit" name="buka_kembali"
                                    class="w-full inline-flex items-center justify-center gap-2 border-2 border-green-500 bg-green-50 text-green-700 px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-green-100 transition shadow-sm">
                                <i class="fa-solid fa-lock-open"></i> Buka Kembali
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php } ?>
        </div>

    </main>

    <?php if ($alert_msg !== ''): ?>
    <div id="alertModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <?php if ($alert_type === 'success'): ?>
                        <i class="fa-solid fa-circle-check text-4xl text-green-500 animate-bounce"></i>
                    <?php else: ?>
                        <i class="fa-solid fa-circle-exclamation text-4xl text-red-500 animate-bounce"></i>
                    <?php endif; ?>
                </div>

                <h2 class="text-2xl font-extrabold text-primary mb-2">
                    <?= $alert_type === 'success' ? 'Berhasil!' : 'Gagal!'; ?>
                </h2>
                <p class="text-sm text-gray-500 mb-6">
                    <?= htmlspecialchars($alert_msg); ?>
                </p>

                <button onclick="document.getElementById('alertModal').style.display='none'"
                        class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                    Tutup
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php include '../layout/footer.php'; ?>
</body>
</html>