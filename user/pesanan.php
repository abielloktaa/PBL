<?php
session_start();
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../media_helper.php';

// Jika menggunakan PHPMailer via Composer (opsional, aktifkan jika sudah install)
// require_once __DIR__ . '/../vendor/autoload.php';
// use PHPMailer\PHPMailer\PHPMailer;
// use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$username = $_SESSION['username'];
$id_user  = $_SESSION['id_user']; 

// ==========================================
// KONFIGURASI PAGINATION
// ==========================================
$limit = 4;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// ==========================================
// FUNGSI KIRIM EMAIL KE AGENT
// ==========================================
function kirimEmailTiketAgent($email_agent, $nama_agent, $nama_user, $id_order, $subjek, $pesan, $token_tiket) {
    if (empty($email_agent) || !filter_var($email_agent, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $app_dir = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/pbl/user/pesanan.php')), '/\\');
    $link_chat = $scheme . '://' . $host . $app_dir . '/agent/balasticket.php?token=' . urlencode($token_tiket);
    $judul_email = "[GalonKu] Tiket Baru #ORD-$id_order - $subjek";

    $isi_email = "
    <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden;'>
        <div style='background-color: #0A3D7A; color: white; padding: 20px; text-align: center;'>
            <h2 style='margin: 0;'>Tiket Baru Masuk</h2>
            <p style='margin: 5px 0 0; font-size: 13px; color: #cbd5e1;'>GalonKu - Sistem Tiket Agent</p>
        </div>
        <div style='padding: 24px; background: #f9fafb; color: #374151; font-size: 14px; line-height: 1.6;'>
            <p>Halo <strong>" . htmlspecialchars($nama_agent) . "</strong>,</p>
            <p>Ada permintaan tiket baru dari pembeli terkait pesanan Anda:</p>
            <table style='width: 100%; border-collapse: collapse; margin: 16px 0; background: #ffffff; border-radius: 8px; overflow: hidden;'>
                <tr><td style='padding: 8px 12px; color: #6b7280; width: 35%;'>Pembeli</td><td style='padding: 8px 12px; font-weight: bold;'>" . htmlspecialchars($nama_user) . "</td></tr>
                <tr><td style='padding: 8px 12px; color: #6b7280;'>No. Pesanan</td><td style='padding: 8px 12px; font-weight: bold;'>#ORD-$id_order</td></tr>
                <tr><td style='padding: 8px 12px; color: #6b7280;'>Subjek</td><td style='padding: 8px 12px; font-weight: bold;'>" . htmlspecialchars($subjek) . "</td></tr>
                <tr><td style='padding: 8px 12px; color: #6b7280; vertical-align: top;'>Pesan</td><td style='padding: 8px 12px;'>" . nl2br(htmlspecialchars($pesan)) . "</td></tr>
            </table>
            <p style='text-align: center; margin-top: 24px;'>
                <a href='$link_chat' style='background-color: #0A3D7A; color: white; text-decoration: none; padding: 12px 24px; border-radius: 8px; font-weight: bold; display: inline-block;'>
                    Buka &amp; Balas Tiket
                </a>
            </p>
            <p style='font-size: 12px; color: #9ca3af; margin-top: 24px; text-align: center;'>
                Email otomatis dari sistem GalonKu. Jangan balas email ini langsung.
            </p>
        </div>
    </div>";

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8\r\n";
    $headers .= "From: GalonKu <no-reply@galonku.id>\r\n";

    // Menggunakan mail() bawaan PHP.
    // Untuk produksi, disarankan pakai PHPMailer + SMTP (Gmail/Mailtrap).
    $sent = mail($email_agent, $judul_email, $isi_email, $headers);
    if (!$sent) {
        error_log("Gagal mengirim email tiket #$id_order ke $email_agent");
    }
    return $sent;
}

// ==========================================
// PROSES BATAL / HAPUS PESANAN GAGAL + RESTOCK
// ==========================================
if (isset($_GET['hapus_gagal'])) {
    $id_hapus = (int)$_GET['hapus_gagal'];

    $q_cek = mysqli_query($koneksi, "
        SELECT o.id_order, od.status 
        FROM orders o
        JOIN order_detail od ON o.id_order = od.id_order
        WHERE o.id_order = '$id_hapus' AND o.id_user = '$id_user'
        LIMIT 1
    ");
    $d_cek = mysqli_fetch_assoc($q_cek);

    $boleh_hapus = false;
    if ($d_cek) {
        $status_cek = $d_cek['status'];
        if ($status_cek === 'GAGAL' || $status_cek === 'MENUNGGU PEMBAYARAN') {
            $boleh_hapus = true;
        }
    }

    if ($boleh_hapus) {
        $q_items = mysqli_query($koneksi, "
            SELECT id_product, quantity_item 
            FROM order_detail 
            WHERE id_order = '$id_hapus'
        ");

        while ($item = mysqli_fetch_assoc($q_items)) {
            $id_prod  = (int)$item['id_product'];
            $qty_item = (int)$item['quantity_item'];

            if ($id_prod > 0 && $qty_item > 0) {
                mysqli_query($koneksi, "
                    UPDATE product 
                    SET stock = stock + $qty_item 
                    WHERE id_product = '$id_prod'
                ");
            }
        }

        mysqli_query($koneksi, "DELETE FROM history WHERE id_order = '$id_hapus'");
        mysqli_query($koneksi, "DELETE FROM order_detail WHERE id_order = '$id_hapus'");
        mysqli_query($koneksi, "DELETE FROM orders WHERE id_order = '$id_hapus' AND id_user = '$id_user'");

        $_SESSION['alert_type'] = 'success';
        $_SESSION['alert_msg']  = 'Pesanan berhasil dibatalkan dan stok produk telah dikembalikan.';
    } else {
        $_SESSION['alert_type'] = 'error';
        $_SESSION['alert_msg']  = 'Pesanan tidak dapat dibatalkan (hanya status GAGAL / MENUNGGU PEMBAYARAN).';
    }

    header("location:pesanan.php");
    exit();
}

// Ambil flash alert
$alert_type = $_SESSION['alert_type'] ?? '';
$alert_msg  = $_SESSION['alert_msg']  ?? '';
unset($_SESSION['alert_type'], $_SESSION['alert_msg']);

// ==========================================
// PROSES REQUEST TICKET (CHAT AGENT) + EMAIL AGENT
// ==========================================
$ticket_message = '';
$ticket_status  = '';

if (isset($_POST['request_ticket'])) {
    $id_order_req = (int) $_POST['id_order'];
    $subjek       = trim($_POST['subjek'] ?? '');
    $pesan        = trim($_POST['pesan'] ?? '');

    $q_ord = mysqli_query($koneksi, "SELECT * FROM orders WHERE id_order = '$id_order_req' AND id_user = '$id_user'");
    $ord   = mysqli_fetch_assoc($q_ord);

    if (!$ord) {
        $ticket_status  = 'error';
        $ticket_message = 'Pesanan tidak ditemukan atau bukan milik Anda.';
    } elseif ($subjek === '' || $pesan === '') {
        $ticket_status  = 'error';
        $ticket_message = 'Subjek dan pesan wajib diisi.';
    } else {
        $q_agent = mysqli_query($koneksi, "
            SELECT p.id_agent 
            FROM order_detail od
            JOIN product p ON od.id_product = p.id_product
            WHERE od.id_order = '$id_order_req'
            LIMIT 1
        ");
        $d_agent = mysqli_fetch_assoc($q_agent);
        $id_agent = $d_agent['id_agent'] ?? null;

        // Ambil email & nama agent dari tabel users
        $email_agent = '';
        $nama_agent  = 'Agent';
        if ($id_agent) {
            $q_uagent = mysqli_query($koneksi, "SELECT username, email FROM users WHERE id_user = '$id_agent' LIMIT 1");
            $d_uagent = mysqli_fetch_assoc($q_uagent);
            if ($d_uagent) {
                $email_agent = trim($d_uagent['email'] ?? '');
                $nama_agent  = $d_uagent['username'] ?? 'Agent';
            }
        }

        // Cek apakah sudah ada tiket aktif untuk order ini
        $q_cek = mysqli_query($koneksi, "
            SELECT id_ticket, ticket_token FROM tickets 
            WHERE id_order = '$id_order_req' 
              AND id_user = '$id_user' 
              AND status != 'CLOSED'
            LIMIT 1
        ");
        $tiket_aktif = mysqli_fetch_assoc($q_cek);

        if ($tiket_aktif) {
            $token_redirect = $tiket_aktif['ticket_token'];

            if (empty($token_redirect)) {
                $token_baru = bin2hex(random_bytes(16));
                $id_tkt_lama = (int)$tiket_aktif['id_ticket'];
                mysqli_query($koneksi, "UPDATE tickets SET ticket_token = '$token_baru' WHERE id_ticket = '$id_tkt_lama'");
                $token_redirect = $token_baru;
            }

            $ticket_status  = 'info';
            $ticket_message = 'Tiket aktif sudah ada untuk pesanan ini.';
            $redirect_token = $token_redirect;
        } else {
            $subjek_esc = mysqli_real_escape_string($koneksi, $subjek);
            $pesan_esc  = mysqli_real_escape_string($koneksi, $pesan);
            $id_agent_sql = $id_agent ? (int)$id_agent : 'NULL';
            $ticket_token = bin2hex(random_bytes(16));

            $insert = mysqli_query($koneksi, "
                INSERT INTO tickets (ticket_token, id_order, id_user, id_agent, subject, message, status, created_at)
                VALUES ('$ticket_token', '$id_order_req', '$id_user', $id_agent_sql, '$subjek_esc', '$pesan_esc', 'OPEN', NOW())
            ");

            if ($insert) {
                $new_ticket_id = mysqli_insert_id($koneksi);

                mysqli_query($koneksi, "
                    INSERT INTO ticket_messages (id_ticket, sender_role, sender_id, message, created_at)
                    VALUES ('$new_ticket_id', 'USER', '$id_user', '$pesan_esc', NOW())
                ");

                // KIRIM EMAIL KE AGENT
                if (!empty($email_agent)) {
                    kirimEmailTiketAgent($email_agent, $nama_agent, $username, $id_order_req, $subjek, $pesan, $ticket_token);
                }

                $ticket_status  = 'success';
                $ticket_message = 'Tiket berhasil dibuat. Anda akan diarahkan ke ruang chat agent.';
                $redirect_token = $ticket_token;
            } else {
                $ticket_status  = 'error';
                $ticket_message = 'Gagal membuat tiket. Silakan coba lagi.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface">

    <?php include '../layout/navbar.php'; ?>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-6">
            <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-2">Pesanan Saya</h1>
            <p class="text-sm text-gray-500">Pantau status pengiriman pesananmu di sini.</p>
        </div>

        <?php if ($ticket_message !== ''): ?>
            <div class="mb-5 px-4 py-3 rounded-xl text-sm font-semibold border
                <?= $ticket_status === 'success' ? 'bg-green-50 text-green-700 border-green-200' : '' ?>
                <?= $ticket_status === 'error'   ? 'bg-red-50 text-red-700 border-red-200' : '' ?>
                <?= $ticket_status === 'info'    ? 'bg-blue-50 text-blue-700 border-blue-200' : '' ?>
            ">
                <?= htmlspecialchars($ticket_message); ?>
                <?php if (!empty($redirect_token)): ?>
                    <a href="ticket_chat.php?token=<?= urlencode($redirect_token); ?>" class="underline font-bold ml-1">Buka Tiket</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded-2xl p-2 mb-6 shadow-sm flex gap-1 overflow-x-auto scrollbar-hide border-2 border-gray-200">
            <button class="px-6 py-2.5 rounded-xl bg-primary text-white text-sm font-bold whitespace-nowrap shadow-sm">Semua Pesanan</button>
        </div>

        <div class="space-y-4">
            <?php
            $query_count = "SELECT COUNT(id_order) AS total FROM orders WHERE id_user = '$id_user'";
            $result_count = mysqli_query($koneksi, $query_count);
            $total_data = mysqli_fetch_assoc($result_count)['total'] ?? 0;
            $total_pages = ceil($total_data / $limit);

            $query_order = "SELECT * FROM orders WHERE id_user = '$id_user' ORDER BY order_date DESC LIMIT $limit OFFSET $offset";
            $result_order = mysqli_query($koneksi, $query_order);

            if (mysqli_num_rows($result_order) == 0) {
                echo '<div class="bg-white p-8 rounded-2xl shadow-sm text-center border-2 border-gray-200">
                        <i class="fa-solid fa-box-open text-5xl text-gray-300 mb-3"></i>
                        <p class="text-gray-500 text-sm font-medium">Belum ada pesanan saat ini.</p>
                      </div>';
            }

            while ($order = mysqli_fetch_array($result_order)) { 
                $id_order = $order['id_order'];
                
                $q_status = mysqli_query($koneksi, "SELECT status FROM order_detail WHERE id_order = '$id_order' ORDER BY FIELD(status, 'SELESAI', 'DIPROSES', 'PENGANTARAN', 'MENUNGGU KONFIRMASI AGENT', 'MENUNGGU PEMBAYARAN', 'GAGAL') DESC LIMIT 1");
                $d_status = mysqli_fetch_assoc($q_status);
                $status_teratas = $d_status['status'] ?? 'MENUNGGU KONFIRMASI AGENT';

                $badgeClass = "bg-gray-100 text-gray-700 border-gray-300";
                $iconClass = "fa-clock";

                if ($status_teratas == 'SELESAI') {
                    $badgeClass = "bg-green-50 text-green-600 border border-green-200";
                    $iconClass = "fa-circle-check";
                } elseif ($status_teratas == 'DIPROSES') {
                    $badgeClass = "bg-blue-50 text-blue-600 border border-blue-200";
                    $iconClass = "fa-spinner fa-spin";
                } elseif ($status_teratas == 'PENGANTARAN') {
                    $badgeClass = "bg-orange-50 text-orange-600 border border-orange-200";
                    $iconClass = "fa-truck-fast";
                } elseif ($status_teratas == 'MENUNGGU KONFIRMASI AGENT') {
                    $badgeClass = "bg-gray-100 text-gray-600 border border-gray-300";
                    $iconClass = "fa-hourglass-half";
                } elseif ($status_teratas == 'GAGAL') {
                    $badgeClass = "bg-red-50 text-red-600 border border-red-200";
                    $iconClass = "fa-circle-xmark";
                } elseif ($status_teratas == 'MENUNGGU PEMBAYARAN') {
                    $badgeClass = "bg-yellow-50 text-yellow-700 border border-yellow-200";
                    $iconClass = "fa-clock";
                }

                $q_cek_ticket = mysqli_query($koneksi, "SELECT id_ticket, status, ticket_token FROM tickets WHERE id_order = '$id_order' AND id_user = '$id_user' AND status != 'CLOSED' LIMIT 1");
                $tiket_order = mysqli_fetch_assoc($q_cek_ticket);

                $bisa_dihapus = ($status_teratas === 'GAGAL' || $status_teratas === 'MENUNGGU PEMBAYARAN');
            ?>

            <div class="bg-white rounded-2xl shadow-sm border-2 border-gray-200 overflow-hidden hover:shadow-md transition-shadow">
                <div class="bg-gray-50 p-4 md:p-5 flex flex-wrap justify-between items-center border-b-2 border-gray-200 gap-3">
                    <div>
                        <p class="text-xs text-gray-500 font-medium mb-1">No. Pesanan</p>
                        <p class="font-bold text-primary text-base">#ORD-<?= $order['id_order']; ?></p>
                    </div>
                    <div class="text-right">
                        <span class="inline-flex items-center gap-1.5 <?= $badgeClass; ?> text-xs font-bold px-3 py-1 rounded-full mb-1">
                            <i class="fa-solid <?= $iconClass; ?>"></i> <?= $status_teratas; ?>
                        </span>
                        <p class="text-xs text-gray-500 font-medium"><?= date('d M Y, H:i', strtotime($order['order_date'])); ?></p>
                    </div>
                </div>

                <div class="p-4 md:p-6">
                    <?php
                    $query_detail = "SELECT od.*, p.name_product, p.img 
                                     FROM order_detail od 
                                     JOIN product p ON od.id_product = p.id_product 
                                     WHERE od.id_order = '$id_order'";
                    $result_detail = mysqli_query($koneksi, $query_detail);
                    
                    while ($detail = mysqli_fetch_array($result_detail)) {
                    ?>
                    <div class="flex items-center gap-4 py-4 border-b border-gray-100 last:border-0">
                        <div class="w-16 h-16 bg-gray-50 rounded-xl flex items-center justify-center flex-shrink-0 overflow-hidden border border-gray-200">
                            <?php if (media_has_image($detail['img'])) { ?>
                                <img src="<?= htmlspecialchars(media_url($detail['img'], '../poto/', 'w_200,c_limit,q_auto')); ?>" loading="lazy" decoding="async" class="w-full h-full object-cover" alt="<?= htmlspecialchars($detail['name_product']); ?>">
                            <?php } else { ?>
                                <i class="fa-solid fa-droplet text-secondary text-2xl"></i>
                            <?php } ?>
                        </div>
                        <div class="flex-1 min-w-0">
                            <h3 class="font-bold text-primary text-base truncate"><?= htmlspecialchars($detail['name_product']); ?></h3>
                            <div class="flex flex-wrap items-center gap-2 mt-1">
                                <p class="text-sm text-gray-500"><?= $detail['quantity_item']; ?> barang x Rp <?= number_format($detail['subtotal'] / max(1, $detail['quantity_item']), 0, ',', '.'); ?></p>
                                
                                <span class="text-[10px] font-semibold text-gray-400 bg-gray-100 px-2 py-0.5 rounded">
                                    Status: <?= $detail['status']; ?>
                                </span>
                            </div>
                        </div>
                        <p class="font-extrabold text-primary text-base text-right">Rp <?= number_format($detail['subtotal'], 0, ',', '.'); ?></p>
                    </div>
                    <?php } ?>
                </div>

                <div class="bg-gray-50 p-4 md:p-5 border-t-2 border-gray-200 flex flex-col sm:flex-row justify-between items-center gap-4">
                    <div class="text-center sm:text-left">
                        <span class="text-sm text-gray-500 font-medium">Total Belanja</span>
                        <p class="text-xl font-extrabold text-primary">Rp <?= number_format($order['total_price'], 0, ',', '.'); ?></p>
                    </div>
                    <div class="flex flex-wrap gap-2 w-full sm:w-auto">
                        <a href="detail_pesanan.php?id=<?= $order['id_order']; ?>" class="flex-1 sm:flex-none text-center bg-primary text-white px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-secondary transition shadow-sm">
                            Detail Pesanan
                        </a>

                        <?php if ($bisa_dihapus): ?>
                            <button type="button"
                                onclick="openHapusPesananModal(<?= (int)$order['id_order']; ?>, '<?= htmlspecialchars($status_teratas); ?>')"
                                class="flex-1 sm:flex-none text-center border-2 border-red-300 bg-red-50 text-red-600 px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-red-100 transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-trash"></i> Batalkan Pesanan
                            </button>
                        <?php endif; ?>

                        <?php if ($tiket_order && !empty($tiket_order['ticket_token'])): ?>
                            <a href="ticket_chat.php?token=<?= urlencode($tiket_order['ticket_token']); ?>" 
                               class="flex-1 sm:flex-none text-center border-2 border-blue-500 bg-blue-50 text-blue-600 px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-blue-100 transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-comments"></i> Lanjut Chat
                            </a>
                        <?php elseif ($tiket_order && empty($tiket_order['ticket_token'])): ?>
                            <?php
                            $token_fallback = bin2hex(random_bytes(16));
                            $id_tkt_fb = (int)$tiket_order['id_ticket'];
                            mysqli_query($koneksi, "UPDATE tickets SET ticket_token = '$token_fallback' WHERE id_ticket = '$id_tkt_fb'");
                            ?>
                            <a href="ticket_chat.php?token=<?= urlencode($token_fallback); ?>" 
                               class="flex-1 sm:flex-none text-center border-2 border-blue-500 bg-blue-50 text-blue-600 px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-blue-100 transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-comments"></i> Lanjut Chat
                            </a>
                        <?php else: ?>
                            <button type="button"
                                onclick="openTicketModal(<?= (int)$order['id_order']; ?>)"
                                class="flex-1 sm:flex-none text-center border-2 border-gray-300 bg-white text-gray-600 px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-gray-100 transition flex items-center justify-center gap-2">
                                <i class="fa-solid fa-headset"></i> Chat Agent
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php } ?>
        </div>

        <?php if ($total_pages > 1): ?>
        <div class="flex justify-center items-center gap-2 mt-8">
            <?php if ($page > 1): ?>
                <a href="?page=<?= $page - 1; ?>" class="w-10 h-10 rounded-xl border-2 border-gray-300 bg-white flex items-center justify-center text-gray-500 hover:bg-gray-50 hover:text-primary transition">
                    <i class="fa-solid fa-chevron-left text-xs"></i>
                </a>
            <?php else: ?>
                <button disabled class="w-10 h-10 rounded-xl border-2 border-gray-200 bg-gray-50 flex items-center justify-center text-gray-300 cursor-not-allowed">
                    <i class="fa-solid fa-chevron-left text-xs"></i>
                </button>
            <?php endif; ?>

            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <?php if ($i == $page): ?>
                    <span class="w-10 h-10 rounded-xl bg-primary text-white flex items-center justify-center text-sm font-bold shadow-md">
                        <?= $i; ?>
                    </span>
                <?php else: ?>
                    <a href="?page=<?= $i; ?>" class="w-10 h-10 rounded-xl border-2 border-gray-300 bg-white flex items-center justify-center text-gray-600 text-sm font-bold hover:bg-gray-50 hover:text-primary transition">
                        <?= $i; ?>
                    </a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $total_pages): ?>
                <a href="?page=<?= $page + 1; ?>" class="w-10 h-10 rounded-xl border-2 border-gray-300 bg-white flex items-center justify-center text-gray-500 hover:bg-gray-50 hover:text-primary transition">
                    <i class="fa-solid fa-chevron-right text-xs"></i>
                </a>
            <?php else: ?>
                <button disabled class="w-10 h-10 rounded-xl border-2 border-gray-200 bg-gray-50 flex items-center justify-center text-gray-300 cursor-not-allowed">
                    <i class="fa-solid fa-chevron-right text-xs"></i>
                </button>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    </main>

    <!-- MODAL REQUEST TICKET -->
    <div id="ticketModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4">
        <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl overflow-hidden">
            <div class="bg-gradient-to-r from-primary to-secondary px-6 py-4 flex items-center justify-between">
                <div class="flex items-center gap-2 text-white">
                    <i class="fa-solid fa-headset text-lg"></i>
                    <h3 class="font-bold text-base">Request Tiket Chat Agent</h3>
                </div>
                <button type="button" onclick="closeTicketModal()" class="text-white/80 hover:text-white transition">
                    <i class="fa-solid fa-xmark text-lg"></i>
                </button>
            </div>

            <form method="POST" class="p-6 space-y-4">
                <input type="hidden" name="id_order" id="ticket_id_order" value="">

                <div>
                    <label class="block text-sm font-bold text-primary mb-1">Subjek</label>
                    <input type="text" name="subjek" required maxlength="100"
                           placeholder="Contoh: Tanya status pengiriman"
                           class="w-full px-4 py-2.5 rounded-xl border-2 border-gray-200 focus:border-secondary focus:outline-none text-sm">
                </div>

                <div>
                    <label class="block text-sm font-bold text-primary mb-1">Pesan</label>
                    <textarea name="pesan" required rows="4" maxlength="1000"
                              placeholder="Tulis pertanyaan Anda untuk agent..."
                              class="w-full px-4 py-2.5 rounded-xl border-2 border-gray-200 focus:border-secondary focus:outline-none text-sm resize-none"></textarea>
                </div>

                <div class="bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-xs text-blue-700">
                    <i class="fa-solid fa-circle-info mr-1"></i>
                    Semua komunikasi dengan agent tercatat di sistem. Tiket akan diteruskan ke agent terkait.
                </div>

                <div class="flex gap-3 pt-2">
                    <button type="button" onclick="closeTicketModal()"
                            class="flex-1 border-2 border-gray-300 bg-white text-gray-600 py-2.5 rounded-xl text-sm font-bold hover:bg-gray-100 transition">
                        Batal
                    </button>
                    <button type="submit" name="request_ticket"
                            class="flex-1 bg-primary text-white py-2.5 rounded-xl text-sm font-bold hover:bg-secondary transition shadow-md flex items-center justify-center gap-2">
                        <i class="fa-solid fa-paper-plane"></i> Kirim Tiket
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL KONFIRMASI BATAL / HAPUS PESANAN -->
    <div id="hapusPesananModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-rotate-left text-4xl text-red-500 animate-bounce"></i>
                </div>

                <h2 class="text-2xl font-extrabold text-primary mb-2">Batalkan Pesanan?</h2>
                <p class="text-sm text-gray-500 mb-6">
                    Pesanan berstatus <span id="hapusStatusText" class="font-bold text-primary"></span> akan dihapus permanen, dan <span class="font-bold text-green-600">stok produk otomatis dikembalikan</span> ke katalog.
                </p>

                <div class="flex flex-col gap-2.5">
                    <a id="hapusPesananLink" href="#"
                       class="w-full bg-red-600 text-white py-3 rounded-xl font-bold hover:bg-red-700 transition shadow-md inline-block">
                        Iya, Batalkan &amp; Kembalikan Stok
                    </a>
                    <button type="button" onclick="closeHapusPesananModal()"
                            class="w-full bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">
                        Batal
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- POPUP ALERT HASIL HAPUS -->
    <?php if ($alert_msg !== ''): ?>
    <div id="alertModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <?php if ($alert_type === 'success'): ?>
                        <i class="fa-solid fa-circle-check text-4xl text-secondary animate-bounce"></i>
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
        function openTicketModal(idOrder) {
            document.getElementById('ticket_id_order').value = idOrder;
            const modal = document.getElementById('ticketModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeTicketModal() {
            const modal = document.getElementById('ticketModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openHapusPesananModal(idOrder, status) {
            document.getElementById('hapusStatusText').textContent = status;
            document.getElementById('hapusPesananLink').href = 'pesanan.php?hapus_gagal=' + idOrder;
            const modal = document.getElementById('hapusPesananModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeHapusPesananModal() {
            const modal = document.getElementById('hapusPesananModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeTicketModal();
                closeHapusPesananModal();
            }
        });
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>