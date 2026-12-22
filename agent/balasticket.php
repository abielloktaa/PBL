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
    die("Akses ditolak: Halaman ini hanya dapat diakses oleh Agent (Role 2).");
}

$id_agent = $_SESSION['id_user'];
$token    = trim($_GET['token'] ?? '');

if ($token === '') {
    header("location:ticket.php");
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

// Ambil data tiket berdasarkan token
$q_tiket = mysqli_query($koneksi, "
    SELECT t.*, o.order_date, u.username AS nama_user 
    FROM tickets t
    LEFT JOIN orders o ON t.id_order = o.id_order
    LEFT JOIN users u ON t.id_user = u.id_user
    WHERE t.ticket_token = '$token_esc' AND t.id_agent = '$id_agent'
    LIMIT 1
");
$tiket = mysqli_fetch_assoc($q_tiket);

if (!$tiket) {
    $_SESSION['alert_type'] = 'error';
    $_SESSION['alert_msg']  = 'Tiket tidak ditemukan!';
    header("location:ticket.php");
    exit();
}

$id_tiket    = (int)$tiket['id_ticket'];
$token_valid = $tiket['ticket_token'];

// Ambil flash alert
$alert_type = $_SESSION['alert_type'] ?? '';
$alert_msg  = $_SESSION['alert_msg']  ?? '';
unset($_SESSION['alert_type'], $_SESSION['alert_msg']);

// ==========================================
// PROSES BUKA KEMBALI TIKET
// ==========================================
if (isset($_POST['buka_kembali'])) {
    mysqli_query($koneksi, "
        UPDATE tickets 
        SET status = 'IN_PROGRESS', updated_at = NOW() 
        WHERE id_ticket = '$id_tiket'
    ");
    $_SESSION['alert_type'] = 'success';
    $_SESSION['alert_msg']  = 'Tiket berhasil dibuka kembali!';
    header("location:balasticket.php?token=" . urlencode($token_valid));
    exit();
}

// ==========================================
// PROSES KIRIM BALASAN DARI AGENT
// ==========================================
if (isset($_POST['kirim_pesan'])) {
    $pesan = trim($_POST['pesan'] ?? '');

    if ($pesan === '') {
        $_SESSION['alert_type'] = 'error';
        $_SESSION['alert_msg']  = 'Pesan tidak boleh kosong.';
        header("location:balasticket.php?token=" . urlencode($token_valid));
        exit();
    } elseif ($tiket['status'] === 'CLOSED') {
        $_SESSION['alert_type'] = 'error';
        $_SESSION['alert_msg']  = 'Tiket sudah ditutup, buka kembali terlebih dahulu untuk membalas.';
        header("location:balasticket.php?token=" . urlencode($token_valid));
        exit();
    } else {
        $pesan_esc = mysqli_real_escape_string($koneksi, $pesan);

        mysqli_query($koneksi, "
            INSERT INTO ticket_messages (id_ticket, sender_role, sender_id, message, created_at)
            VALUES ('$id_tiket', 'AGENT', '$id_agent', '$pesan_esc', NOW())
        ");

        mysqli_query($koneksi, "
            UPDATE tickets 
            SET status = 'IN_PROGRESS', 
                id_agent = IFNULL(id_agent, '$id_agent'),
                message = '$pesan_esc',
                updated_at = NOW() 
            WHERE id_ticket = '$id_tiket'
        ");

        $_SESSION['alert_type'] = 'success';
        $_SESSION['alert_msg']  = 'Balasan berhasil dikirim!';

        header("location:balasticket.php?token=" . urlencode($token_valid));
        exit();
    }
}

// ==========================================
// PROSES TUTUP TIKET OLEH AGENT -> KE ticket.php
// ==========================================
if (isset($_POST['konfirmasi_tutup'])) {
    mysqli_query($koneksi, "
        UPDATE tickets SET status = 'CLOSED', updated_at = NOW() 
        WHERE id_ticket = '$id_tiket'
    ");

    $_SESSION['alert_type'] = 'success';
    $_SESSION['alert_msg']  = 'Tiket berhasil ditutup.';

    header("location:ticket.php");
    exit();
}

// ==========================================
// AMBIL SEMUA PESAN
// ==========================================
$pesan_list = [];
$q_pesan = mysqli_query($koneksi, "
    SELECT * FROM ticket_messages 
    WHERE id_ticket = '$id_tiket' 
    ORDER BY created_at ASC, id_message ASC
");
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
    <title>Balas Tiket #<?= $tiket['id_ticket']; ?> - Agent GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-4 flex items-center justify-between">
            <a href="ticket.php" class="text-gray-500 hover:text-primary transition font-medium flex items-center gap-1 text-sm">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar Tiket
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
                <h1 class="text-lg font-extrabold text-primary">
                    Tiket #<?= $tiket['id_ticket']; ?> — <?= htmlspecialchars($tiket['subject']); ?>
                </h1>
                <p class="text-xs text-gray-500 mt-1">
                    Pembeli: <span class="font-bold text-gray-700"><?= htmlspecialchars($tiket['nama_user'] ?? 'User'); ?></span>
                    • Pesanan: <span class="font-bold text-primary">#ORD-<?= $tiket['id_order']; ?></span>
                </p>
            </div>

            <div class="p-4 md:p-6 space-y-4 bg-gray-50 max-h-[420px] overflow-y-auto" id="chatBox">
                <?php foreach ($pesan_list as $p): 
                    $isAgent = $p['sender_role'] === 'AGENT';
                ?>
                    <div class="flex <?= $isAgent ? 'justify-end' : 'justify-start'; ?>">
                        <div class="max-w-[80%]">
                            <div class="px-4 py-2.5 rounded-2xl text-sm leading-relaxed shadow-sm
                                <?= $isAgent ? 'bg-primary text-white rounded-br-sm' : 'bg-white text-gray-700 border border-gray-200 rounded-bl-sm'; ?>">
                                <?= nl2br(htmlspecialchars($p['message'])); ?>
                            </div>
                            <div class="text-[10px] text-gray-400 mt-1 <?= $isAgent ? 'text-right' : 'text-left'; ?>">
                                <?= $isAgent ? 'Anda (Agent)' : 'Pembeli'; ?> • <?= formatWaktu($p['created_at']); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="p-4 md:p-5 border-t-2 border-gray-200 bg-white">
                <?php if ($tiket['status'] === 'CLOSED'): ?>
                    <div class="bg-gray-50 border border-gray-300 rounded-2xl p-5 text-center space-y-4">
                        <div class="w-14 h-14 mx-auto bg-gray-200 text-gray-500 rounded-full flex items-center justify-center">
                            <i class="fa-solid fa-eye text-2xl"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-gray-700 text-base">Tiket Sudah Ditutup</h3>
                            <p class="text-sm text-gray-500 mt-1">
                                Saat ini Anda hanya dapat melihat riwayat percakapan. Buka kembali tiket jika ingin mengirim balasan baru.
                            </p>
                        </div>
                        <form method="POST" action="balasticket.php?token=<?= urlencode($token_valid); ?>" class="pt-2">
                            <button type="submit" name="buka_kembali"
                                    class="inline-flex items-center justify-center gap-2 bg-green-600 text-white px-6 py-3 rounded-xl text-sm font-bold hover:bg-green-700 transition shadow-md">
                                <i class="fa-solid fa-lock-open"></i> Buka Kembali Tiket
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <form method="POST" action="balasticket.php?token=<?= urlencode($token_valid); ?>" class="space-y-3">
                        <textarea name="pesan" required rows="3"
                                  placeholder="Tulis balasan untuk pembeli..."
                                  class="w-full px-4 py-2.5 rounded-xl border-2 border-gray-200 focus:border-secondary focus:outline-none text-sm resize-none"></textarea>

                        <div class="flex flex-col sm:flex-row gap-2 justify-between">
                            <button type="submit" name="kirim_pesan"
                                    class="flex-1 bg-primary text-white px-6 py-2.5 rounded-xl text-sm font-bold hover:bg-secondary transition shadow-md flex items-center justify-center gap-2">
                                <i class="fa-solid fa-paper-plane"></i> Kirim Balasan
                            </button>
                            <button type="button" onclick="openCloseModal()"
                                    class="flex-1 sm:flex-none border-2 border-red-300 bg-red-50 text-red-600 px-6 py-2.5 rounded-xl text-sm font-bold hover:bg-red-100 transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-lock"></i> Tutup Tiket
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>

    </main>

    <!-- MODAL KONFIRMASI TUTUP TIKET -->
    <?php if ($tiket['status'] !== 'CLOSED'): ?>
    <div id="closeTicketModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-lock text-4xl text-red-500 animate-bounce"></i>
                </div>

                <h2 class="text-2xl font-extrabold text-primary mb-2">Tutup Tiket?</h2>
                <p class="text-sm text-gray-500 mb-6">
                    Apakah Anda yakin ingin menutup tiket ini? Setelah ditutup, Anda hanya bisa melihat percakapan sampai tiket dibuka kembali.
                </p>

                <div class="flex flex-col gap-2.5">
                    <form method="POST" action="balasticket.php?token=<?= urlencode($token_valid); ?>">
                        <button type="submit" name="konfirmasi_tutup"
                                class="w-full bg-red-600 text-white py-3 rounded-xl font-bold hover:bg-red-700 transition shadow-md">
                            Iya, Tutup Tiket
                        </button>
                    </form>
                    <button type="button" onclick="closeCloseModal()"
                            class="w-full bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">
                        Tidak, Kembali
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- POPUP ALERT MODAL -->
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

    <script>
        const chatBox = document.getElementById('chatBox');
        if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;

        function openCloseModal() {
            const m = document.getElementById('closeTicketModal');
            if (m) {
                m.classList.remove('hidden');
                m.classList.add('flex');
            }
        }

        function closeCloseModal() {
            const m = document.getElementById('closeTicketModal');
            if (m) {
                m.classList.add('hidden');
                m.classList.remove('flex');
            }
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeCloseModal();
        });
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>