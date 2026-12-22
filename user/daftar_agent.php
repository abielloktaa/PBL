<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['id_user'])) {
    header("location:../login.php?pesan=belum_login");
    exit();
}

$id_user = (int) $_SESSION['id_user'];

// Sinkronisasi role terbaru dari database agar akses agent langsung aktif setelah disetujui admin
$q_user = mysqli_query($koneksi, "SELECT username, email, no_hp, address, depot, id_role FROM users WHERE id_user = '$id_user' LIMIT 1");
$user = mysqli_fetch_assoc($q_user);

if (!$user) {
    header("location:logout.php");
    exit();
}

if ((string) $user['id_role'] === '2') {
    $_SESSION['id_role'] = 2;
    header("location:../agent/dashboard.php?pesan=upgrade_agent_berhasil");
    exit();
}

if ((string) $user['id_role'] !== '1') {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$username = $user['username'];
$form_error = '';
$form_values = [
    'nama_depot'   => trim((string) ($user['depot'] ?? '')),
    'no_hp'        => trim((string) ($user['no_hp'] ?? '')),
    'alamat_depot' => trim((string) ($user['address'] ?? '')),
    'alasan'       => '',
];

// Ambil pengajuan terbaru untuk cek apakah sedang PENDING
$q_latest = mysqli_query($koneksi, "SELECT * FROM agent_requests WHERE id_user = '$id_user' ORDER BY id_request DESC LIMIT 1");
$latest_request = $q_latest ? mysqli_fetch_assoc($q_latest) : null;

// Proses kirim pengajuan agent baru (atau pengajuan ulang setelah REJECTED)
if (isset($_POST['ajukan_agent'])) {
    $form_values['nama_depot']   = trim((string) ($_POST['nama_depot'] ?? ''));
    $form_values['no_hp']        = trim((string) ($_POST['no_hp'] ?? ''));
    $form_values['alamat_depot'] = trim((string) ($_POST['alamat_depot'] ?? ''));
    $form_values['alasan']       = trim((string) ($_POST['alasan'] ?? ''));

    $q_pending = mysqli_query($koneksi, "SELECT id_request FROM agent_requests WHERE id_user = '$id_user' AND status = 'PENDING' LIMIT 1");
    $has_pending = $q_pending && mysqli_num_rows($q_pending) > 0;

    if ($has_pending) {
        $form_error = 'Pengajuan Anda sebelumnya masih menunggu verifikasi admin.';
    } elseif ($form_values['nama_depot'] === '' || mb_strlen($form_values['nama_depot'], 'UTF-8') < 3) {
        $form_error = 'Nama depot wajib diisi minimal 3 karakter.';
    } elseif (mb_strlen($form_values['nama_depot'], 'UTF-8') > 100) {
        $form_error = 'Nama depot maksimal 100 karakter.';
    } elseif ($form_values['no_hp'] === '' || mb_strlen($form_values['no_hp'], 'UTF-8') < 8 || mb_strlen($form_values['no_hp'], 'UTF-8') > 30) {
        $form_error = 'Nomor HP depot wajib diisi (8 sampai 30 karakter).';
    } elseif ($form_values['alamat_depot'] === '' || mb_strlen($form_values['alamat_depot'], 'UTF-8') < 10) {
        $form_error = 'Alamat lengkap depot wajib diisi minimal 10 karakter.';
    } elseif ($form_values['alasan'] === '' || mb_strlen($form_values['alasan'], 'UTF-8') < 10) {
        $form_error = 'Alasan atau keterangan singkat wajib diisi minimal 10 karakter.';
    } else {
        $nama_esc   = mysqli_real_escape_string($koneksi, $form_values['nama_depot']);
        $hp_esc     = mysqli_real_escape_string($koneksi, $form_values['no_hp']);
        $alamat_esc = mysqli_real_escape_string($koneksi, $form_values['alamat_depot']);
        $alasan_esc = mysqli_real_escape_string($koneksi, $form_values['alasan']);

        $q_insert = "INSERT INTO agent_requests (id_user, nama_depot, no_hp, alamat_depot, alasan, status)
                     VALUES ('$id_user', '$nama_esc', '$hp_esc', '$alamat_esc', '$alasan_esc', 'PENDING')";

        if (mysqli_query($koneksi, $q_insert)) {
            $_SESSION['agent_req_flash'] = 'Pengajuan menjadi agent berhasil dikirim. Admin akan meninjau data depot Anda.';
            header("location:daftar_agent.php");
            exit();
        } else {
            error_log("Gagal menyimpan agent_request user #$id_user: " . mysqli_error($koneksi));
            $form_error = 'Gagal mengirim pengajuan. Silakan coba lagi.';
        }
    }
}

$flash_msg = $_SESSION['agent_req_flash'] ?? '';
unset($_SESSION['agent_req_flash']);

// Refresh pengajuan terbaru & riwayat
$q_history = mysqli_query($koneksi, "SELECT * FROM agent_requests WHERE id_user = '$id_user' ORDER BY id_request DESC");
$riwayat = [];
if ($q_history) {
    while ($row = mysqli_fetch_assoc($q_history)) {
        $riwayat[] = $row;
    }
}
$latest_request = $riwayat[0] ?? null;
$is_pending = ($latest_request && $latest_request['status'] === 'PENDING');
$is_rejected = ($latest_request && $latest_request['status'] === 'REJECTED');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ingin Menjadi Agent - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <div class="mb-5">
            <a href="dashboard.php" class="inline-flex items-center gap-2 text-sm font-semibold text-gray-600 hover:text-primary transition py-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary rounded-lg">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                Kembali ke Dashboard
            </a>
        </div>

        <header class="mb-6">
            <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-2">Ingin Menjadi Agent?</h1>
            <p class="text-sm md:text-base text-gray-700 leading-relaxed max-w-2xl">
                Ajukan upgrade akun Anda menjadi Agent Depot untuk mulai menambahkan produk dan menerima pesanan dari pelanggan di GalonKu. Selama menunggu persetujuan admin, Anda tetap bisa berbelanja seperti biasa.
            </p>
        </header>

        <?php if ($flash_msg !== ''): ?>
            <div role="status" class="mb-6 flex items-start gap-3 bg-green-50 border border-green-300 text-green-900 rounded-xl px-4 py-3.5 text-sm">
                <i class="fa-solid fa-circle-check text-green-700 mt-0.5 flex-shrink-0" aria-hidden="true"></i>
                <p class="font-medium"><?= htmlspecialchars($flash_msg); ?></p>
            </div>
        <?php endif; ?>

        <?php if ($form_error !== ''): ?>
            <div role="alert" class="mb-6 flex items-start gap-3 bg-red-50 border border-red-300 text-red-900 rounded-xl px-4 py-3.5 text-sm">
                <i class="fa-solid fa-circle-exclamation text-red-700 mt-0.5 flex-shrink-0" aria-hidden="true"></i>
                <p class="font-medium"><?= htmlspecialchars($form_error); ?></p>
            </div>
        <?php endif; ?>

        <?php if ($is_pending): ?>
            <section class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-7 mb-8">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-5 mb-5 border-b border-gray-200">
                    <div>
                        <h2 class="text-lg font-bold text-primary">Status Pengajuan Anda</h2>
                        <p class="text-sm text-gray-600 mt-0.5">Diajukan pada <?= date('d M Y, H:i', strtotime($latest_request['created_at'])); ?> WIB</p>
                    </div>
                    <span class="inline-flex items-center gap-2 self-start sm:self-auto px-3.5 py-1.5 rounded-full bg-amber-50 border border-amber-300 text-amber-800 text-xs font-bold">
                        <i class="fa-solid fa-clock" aria-hidden="true"></i>
                        Menunggu Verifikasi Admin
                    </span>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-gray-600 font-medium mb-1">Nama Depot</dt>
                        <dd class="text-primary font-semibold"><?= htmlspecialchars($latest_request['nama_depot']); ?></dd>
                    </div>
                    <div>
                        <dt class="text-gray-600 font-medium mb-1">Nomor HP Depot</dt>
                        <dd class="text-primary font-semibold"><?= htmlspecialchars($latest_request['no_hp']); ?></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-gray-600 font-medium mb-1">Alamat Lengkap Depot</dt>
                        <dd class="text-gray-800"><?= nl2br(htmlspecialchars($latest_request['alamat_depot'])); ?></dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-gray-600 font-medium mb-1">Alasan / Keterangan</dt>
                        <dd class="text-gray-800"><?= nl2br(htmlspecialchars((string) ($latest_request['alasan'] ?? '-'))); ?></dd>
                    </div>
                </dl>

                <div class="mt-6 pt-5 border-t border-gray-200 text-sm text-gray-700">
                    Begitu pengajuan disetujui admin, akun Anda otomatis berpindah ke dashboard Agent saat Anda memuat ulang halaman ini atau Dashboard.
                </div>
            </section>
        <?php else: ?>
            <?php if ($is_rejected): ?>
                <section class="mb-6 bg-red-50 border border-red-300 rounded-2xl p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <span class="inline-flex items-center gap-2 text-red-900 font-bold text-sm">
                            <i class="fa-solid fa-circle-xmark text-red-700" aria-hidden="true"></i>
                            Pengajuan Sebelumnya Ditolak
                        </span>
                        <?php if (!empty($latest_request['reviewed_at'])): ?>
                            <span class="text-xs text-red-800"><?= date('d M Y, H:i', strtotime($latest_request['reviewed_at'])); ?> WIB</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($latest_request['catatan_admin'])): ?>
                        <p class="text-sm text-red-900 mt-2">
                            <strong>Catatan admin:</strong> <?= nl2br(htmlspecialchars($latest_request['catatan_admin'])); ?>
                        </p>
                    <?php else: ?>
                        <p class="text-sm text-red-900 mt-2">
                            Admin belum menyertakan catatan tambahan. Periksa kembali kelengkapan data depot Anda lalu ajukan ulang di bawah ini.
                        </p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-7 mb-8">
                <h2 class="text-lg font-bold text-primary mb-1">
                    <?= $is_rejected ? 'Formulir Pengajuan Ulang' : 'Formulir Pendaftaran Agent'; ?>
                </h2>
                <p class="text-sm text-gray-600 mb-6">Lengkapi informasi depot yang akan Anda kelola. Semua kolom wajib diisi.</p>

                <form method="POST" action="" class="space-y-5" novalidate>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div>
                            <label for="nama_depot" class="block text-sm font-semibold text-primary mb-1.5">Nama Depot</label>
                            <input
                                type="text"
                                id="nama_depot"
                                name="nama_depot"
                                maxlength="100"
                                required
                                value="<?= htmlspecialchars($form_values['nama_depot']); ?>"
                                placeholder="Contoh: Depot Tirta Jaya"
                                class="w-full min-h-[44px] px-4 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-secondary focus:border-secondary transition"
                            >
                        </div>

                        <div>
                            <label for="no_hp" class="block text-sm font-semibold text-primary mb-1.5">Nomor HP / WhatsApp Depot</label>
                            <input
                                type="tel"
                                id="no_hp"
                                name="no_hp"
                                maxlength="30"
                                required
                                value="<?= htmlspecialchars($form_values['no_hp']); ?>"
                                placeholder="Contoh: 081234567890"
                                class="w-full min-h-[44px] px-4 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-secondary focus:border-secondary transition"
                            >
                        </div>
                    </div>

                    <div>
                        <label for="alamat_depot" class="block text-sm font-semibold text-primary mb-1.5">Alamat Lengkap Depot</label>
                        <textarea
                            id="alamat_depot"
                            name="alamat_depot"
                            rows="3"
                            required
                            placeholder="Jalan, nomor, RT/RW, kelurahan, dan kecamatan lokasi depot"
                            class="w-full px-4 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-secondary focus:border-secondary transition"
                        ><?= htmlspecialchars($form_values['alamat_depot']); ?></textarea>
                    </div>

                    <div>
                        <label for="alasan" class="block text-sm font-semibold text-primary mb-1.5">Alasan / Keterangan Singkat</label>
                        <textarea
                            id="alasan"
                            name="alasan"
                            rows="3"
                            required
                            placeholder="Ceritakan singkat produk yang akan dijual (galon air, gas LPG, dsb.) atau area pengantaran"
                            class="w-full px-4 py-2.5 rounded-xl border border-gray-300 bg-white text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-secondary focus:border-secondary transition"
                        ><?= htmlspecialchars($form_values['alasan']); ?></textarea>
                    </div>

                    <div class="pt-2 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <p class="text-xs text-gray-600">Akun terdaftar sebagai: <strong class="text-primary"><?= htmlspecialchars($username); ?></strong></p>
                        <button
                            type="submit"
                            name="ajukan_agent"
                            class="w-full sm:w-auto min-h-[44px] inline-flex items-center justify-center gap-2 bg-primary text-white px-6 py-3 rounded-xl font-bold text-sm hover:bg-secondary transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
                        >
                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                            <?= $is_rejected ? 'Kirim Pengajuan Ulang' : 'Kirim Pengajuan Agent'; ?>
                        </button>
                    </div>
                </form>
            </section>
        <?php endif; ?>

        <?php if (!empty($riwayat)): ?>
            <section class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6">
                <h2 class="text-base font-bold text-primary mb-4">Riwayat Pengajuan</h2>
                <div class="space-y-3">
                    <?php foreach ($riwayat as $req):
                        $st = $req['status'];
                        if ($st === 'APPROVED') {
                            $badge = 'bg-green-50 border-green-300 text-green-800';
                            $icon  = 'fa-circle-check';
                            $label = 'Disetujui';
                        } elseif ($st === 'REJECTED') {
                            $badge = 'bg-red-50 border-red-300 text-red-800';
                            $icon  = 'fa-circle-xmark';
                            $label = 'Ditolak';
                        } else {
                            $badge = 'bg-amber-50 border-amber-300 text-amber-800';
                            $icon  = 'fa-clock';
                            $label = 'Menunggu';
                        }
                    ?>
                        <article class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 p-4 rounded-xl border border-gray-200 bg-gray-50/70">
                            <div class="min-w-0">
                                <p class="font-bold text-sm text-primary"><?= htmlspecialchars($req['nama_depot']); ?></p>
                                <p class="text-xs text-gray-600 mt-0.5">
                                    <?= date('d M Y, H:i', strtotime($req['created_at'])); ?> WIB &middot; <?= htmlspecialchars($req['no_hp']); ?>
                                </p>
                                <?php if (!empty($req['catatan_admin'])): ?>
                                    <p class="text-xs text-gray-700 mt-2">
                                        <strong>Catatan admin:</strong> <?= htmlspecialchars($req['catatan_admin']); ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <span class="inline-flex items-center gap-1.5 self-start px-3 py-1 rounded-full border text-xs font-bold flex-shrink-0 <?= $badge; ?>">
                                <i class="fa-solid <?= $icon; ?>" aria-hidden="true"></i>
                                <?= $label; ?>
                            </span>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

    </main>

    <?php include '../layout/footer.php'; ?>
</body>
</html>
