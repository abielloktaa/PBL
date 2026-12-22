<?php
session_start();
include __DIR__ . '/../koneksi.php';

// Proteksi Halaman Admin (Role 3)
if (!isset($_SESSION['username']) || !isset($_SESSION['id_role']) || (string) $_SESSION['id_role'] !== "3") {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$admin_id = (int) $_SESSION['id_user'];
$flash_type = $_SESSION['admin_req_flash_type'] ?? '';
$flash_msg  = $_SESSION['admin_req_flash_msg'] ?? '';
unset($_SESSION['admin_req_flash_type'], $_SESSION['admin_req_flash_msg']);

// Proses Setujui / Tolak Pengajuan
if (isset($_POST['aksi_request']) && isset($_POST['id_request'])) {
    $id_request = (int) $_POST['id_request'];
    $aksi = $_POST['aksi_request'];
    $catatan = trim((string) ($_POST['catatan_admin'] ?? ''));

    if ($id_request <= 0 || !in_array($aksi, ['approve', 'reject'], true)) {
        $_SESSION['admin_req_flash_type'] = 'error';
        $_SESSION['admin_req_flash_msg']  = 'Permintaan tidak valid.';
        header("location:pengajuan_agent.php");
        exit();
    }

    $q_req = mysqli_query($koneksi, "SELECT * FROM agent_requests WHERE id_request = '$id_request' AND status = 'PENDING' LIMIT 1");
    $req = $q_req ? mysqli_fetch_assoc($q_req) : null;

    if (!$req) {
        $_SESSION['admin_req_flash_type'] = 'error';
        $_SESSION['admin_req_flash_msg']  = 'Pengajuan tidak ditemukan atau sudah diproses sebelumnya.';
        header("location:pengajuan_agent.php");
        exit();
    }

    $catatan_esc = mysqli_real_escape_string($koneksi, $catatan);
    $catatan_sql = ($catatan === '') ? 'NULL' : "'$catatan_esc'";

    if ($aksi === 'approve') {
        $target_user_id = (int) $req['id_user'];
        $depot_esc  = mysqli_real_escape_string($koneksi, $req['nama_depot']);
        $hp_esc     = mysqli_real_escape_string($koneksi, $req['no_hp']);
        $alamat_esc = mysqli_real_escape_string($koneksi, $req['alamat_depot']);

        mysqli_begin_transaction($koneksi);
        try {
            $ok_req = mysqli_query($koneksi, "
                UPDATE agent_requests 
                SET status = 'APPROVED', catatan_admin = $catatan_sql, reviewed_at = NOW(), reviewed_by = '$admin_id'
                WHERE id_request = '$id_request' AND status = 'PENDING'
            ");
            if (!$ok_req || mysqli_affected_rows($koneksi) !== 1) {
                throw new Exception('Gagal memperbarui status pengajuan.');
            }

            $ok_user = mysqli_query($koneksi, "
                UPDATE users 
                SET id_role = 2, depot = '$depot_esc', no_hp = '$hp_esc', address = '$alamat_esc'
                WHERE id_user = '$target_user_id'
            ");
            if (!$ok_user) {
                throw new Exception('Gagal memperbarui role pengguna.');
            }

            mysqli_commit($koneksi);
            $_SESSION['admin_req_flash_type'] = 'success';
            $_SESSION['admin_req_flash_msg']  = 'Pengajuan disetujui. Akun pengguna kini memiliki akses Agent Depot.';
        } catch (Exception $e) {
            mysqli_rollback($koneksi);
            error_log("Gagal approve agent_request #$id_request: " . mysqli_error($koneksi));
            $_SESSION['admin_req_flash_type'] = 'error';
            $_SESSION['admin_req_flash_msg']  = 'Gagal menyetujui pengajuan. Silakan coba lagi.';
        }
    } else {
        $ok_reject = mysqli_query($koneksi, "
            UPDATE agent_requests 
            SET status = 'REJECTED', catatan_admin = $catatan_sql, reviewed_at = NOW(), reviewed_by = '$admin_id'
            WHERE id_request = '$id_request' AND status = 'PENDING'
        ");
        if ($ok_reject && mysqli_affected_rows($koneksi) === 1) {
            $_SESSION['admin_req_flash_type'] = 'success';
            $_SESSION['admin_req_flash_msg']  = 'Pengajuan berhasil ditolak.';
        } else {
            error_log("Gagal reject agent_request #$id_request: " . mysqli_error($koneksi));
            $_SESSION['admin_req_flash_type'] = 'error';
            $_SESSION['admin_req_flash_msg']  = 'Gagal menolak pengajuan. Silakan coba lagi.';
        }
    }

    header("location:pengajuan_agent.php");
    exit();
}

// Hitung total per status untuk tab filter
$counts = ['ALL' => 0, 'PENDING' => 0, 'APPROVED' => 0, 'REJECTED' => 0];
$q_count = mysqli_query($koneksi, "SELECT status, COUNT(*) AS jml FROM agent_requests GROUP BY status");
if ($q_count) {
    while ($rc = mysqli_fetch_assoc($q_count)) {
        $st_key = (string) $rc['status'];
        if (isset($counts[$st_key])) {
            $counts[$st_key] = (int) $rc['jml'];
            $counts['ALL'] += (int) $rc['jml'];
        }
    }
}

$filter = strtoupper(trim((string) ($_GET['status'] ?? 'PENDING')));
if (!in_array($filter, ['ALL', 'PENDING', 'APPROVED', 'REJECTED'], true)) {
    $filter = 'PENDING';
}

$where_sql = ($filter === 'ALL') ? '' : "WHERE r.status = '$filter'";
$q_list = mysqli_query($koneksi, "
    SELECT r.*, u.username, u.email
    FROM agent_requests r
    JOIN users u ON r.id_user = u.id_user
    $where_sql
    ORDER BY (r.status = 'PENDING') DESC, r.id_request DESC
");
$requests = [];
if ($q_list) {
    while ($row = mysqli_fetch_assoc($q_list)) {
        $requests[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengajuan Agent - Admin GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="flex-grow w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">

        <header class="mb-6 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-1">Pengajuan Agent</h1>
                <p class="text-sm text-gray-700">Tinjau permintaan upgrade akun konsumen menjadi Agent Depot.</p>
            </div>
            <a href="dashboard.php" class="self-start sm:self-auto min-h-[44px] inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:text-primary hover:border-primary transition">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                Kembali ke Dashboard
            </a>
        </header>

        <?php if ($flash_msg !== ''): ?>
            <div role="status" class="mb-6 flex items-start gap-3 rounded-xl border px-4 py-3.5 text-sm <?= $flash_type === 'success' ? 'bg-green-50 border-green-300 text-green-900' : 'bg-red-50 border-red-300 text-red-900'; ?>">
                <i class="fa-solid <?= $flash_type === 'success' ? 'fa-circle-check text-green-700' : 'fa-circle-exclamation text-red-700'; ?> mt-0.5 flex-shrink-0" aria-hidden="true"></i>
                <p class="font-medium"><?= htmlspecialchars($flash_msg); ?></p>
            </div>
        <?php endif; ?>

        <!-- Tab Filter Status -->
        <nav aria-label="Filter status pengajuan" class="flex flex-wrap gap-2 mb-6">
            <?php
            $tabs = [
                'PENDING'  => 'Menunggu',
                'APPROVED' => 'Disetujui',
                'REJECTED' => 'Ditolak',
                'ALL'      => 'Semua',
            ];
            foreach ($tabs as $key => $label):
                $active = ($filter === $key);
            ?>
                <a href="pengajuan_agent.php?status=<?= $key; ?>"
                   class="min-h-[44px] inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold border transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary <?= $active ? 'bg-primary text-white border-primary' : 'bg-white text-gray-700 border-gray-300 hover:border-primary hover:text-primary'; ?>">
                    <span><?= $label; ?></span>
                    <span class="px-2 py-0.5 rounded-full text-xs font-bold <?= $active ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'; ?>">
                        <?= $counts[$key]; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if (empty($requests)): ?>
            <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center">
                <i class="fa-solid fa-inbox text-4xl text-gray-400 mb-3" aria-hidden="true"></i>
                <p class="font-bold text-primary text-base">Tidak ada pengajuan pada kategori ini</p>
                <p class="text-sm text-gray-600 mt-1">Pilih tab status lain untuk melihat riwayat pengajuan.</p>
            </div>
        <?php else: ?>
            <!-- Tampilan Mobile / Tablet (Kartu) -->
            <div class="lg:hidden space-y-4">
                <?php foreach ($requests as $r):
                    $st = $r['status'];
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
                    <article class="bg-white rounded-2xl border border-gray-200 p-5 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="font-bold text-primary text-base"><?= htmlspecialchars($r['nama_depot']); ?></h2>
                                <p class="text-sm text-gray-700 mt-0.5 capitalize"><?= htmlspecialchars($r['username']); ?> &middot; <?= htmlspecialchars($r['email'] ?? '-'); ?></p>
                            </div>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border text-xs font-bold flex-shrink-0 <?= $badge; ?>">
                                <i class="fa-solid <?= $icon; ?>" aria-hidden="true"></i>
                                <?= $label; ?>
                            </span>
                        </div>

                        <dl class="space-y-2 text-sm text-gray-700 border-t border-gray-100 pt-3">
                            <div>
                                <dt class="text-xs font-semibold text-gray-600">No. HP Depot</dt>
                                <dd class="text-gray-900 font-medium"><?= htmlspecialchars($r['no_hp']); ?></dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-gray-600">Alamat Depot</dt>
                                <dd class="text-gray-800"><?= nl2br(htmlspecialchars($r['alamat_depot'])); ?></dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-gray-600">Alasan</dt>
                                <dd class="text-gray-800"><?= nl2br(htmlspecialchars((string) ($r['alasan'] ?? '-'))); ?></dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-gray-600">Tanggal Pengajuan</dt>
                                <dd class="text-gray-700"><?= date('d M Y, H:i', strtotime($r['created_at'])); ?> WIB</dd>
                            </div>
                            <?php if (!empty($r['catatan_admin'])): ?>
                                <div>
                                    <dt class="text-xs font-semibold text-gray-600">Catatan Admin</dt>
                                    <dd class="text-gray-800"><?= nl2br(htmlspecialchars($r['catatan_admin'])); ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>

                        <?php if ($st === 'PENDING'): ?>
                            <div class="flex gap-2.5 pt-2">
                                <button
                                    type="button"
                                    onclick='openApproveModal(<?= (int) $r["id_request"]; ?>, <?= json_encode($r["username"]); ?>, <?= json_encode($r["nama_depot"]); ?>)'
                                    class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 bg-primary text-white px-4 py-2.5 rounded-xl font-bold text-sm hover:bg-secondary transition"
                                >
                                    <i class="fa-solid fa-check" aria-hidden="true"></i> Setujui
                                </button>
                                <button
                                    type="button"
                                    onclick='openRejectModal(<?= (int) $r["id_request"]; ?>, <?= json_encode($r["username"]); ?>, <?= json_encode($r["nama_depot"]); ?>)'
                                    class="flex-1 min-h-[44px] inline-flex items-center justify-center gap-1.5 bg-white text-red-700 border border-red-300 px-4 py-2.5 rounded-xl font-bold text-sm hover:bg-red-50 transition"
                                >
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i> Tolak
                                </button>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>

            <!-- Tampilan Desktop (Tabel) -->
            <div class="hidden lg:block bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-200 text-gray-700">
                                <th class="py-3.5 px-4 font-bold">Pemohon</th>
                                <th class="py-3.5 px-4 font-bold">Info Depot</th>
                                <th class="py-3.5 px-4 font-bold">Alasan</th>
                                <th class="py-3.5 px-4 font-bold">Status</th>
                                <th class="py-3.5 px-4 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($requests as $r):
                                $st = $r['status'];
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
                                <tr class="align-top hover:bg-gray-50/70 transition">
                                    <td class="py-4 px-4">
                                        <p class="font-bold text-primary capitalize"><?= htmlspecialchars($r['username']); ?></p>
                                        <p class="text-xs text-gray-600 mt-0.5"><?= htmlspecialchars($r['email'] ?? '-'); ?></p>
                                        <p class="text-xs text-gray-600 mt-1"><?= date('d M Y, H:i', strtotime($r['created_at'])); ?> WIB</p>
                                    </td>
                                    <td class="py-4 px-4 max-w-xs">
                                        <p class="font-bold text-gray-900"><?= htmlspecialchars($r['nama_depot']); ?></p>
                                        <p class="text-xs text-gray-700 mt-0.5"><?= htmlspecialchars($r['no_hp']); ?></p>
                                        <p class="text-xs text-gray-700 mt-1 leading-relaxed"><?= nl2br(htmlspecialchars($r['alamat_depot'])); ?></p>
                                    </td>
                                    <td class="py-4 px-4 max-w-xs text-gray-800 leading-relaxed">
                                        <p><?= nl2br(htmlspecialchars((string) ($r['alasan'] ?? '-'))); ?></p>
                                        <?php if (!empty($r['catatan_admin'])): ?>
                                            <p class="text-xs text-gray-700 mt-2 pt-2 border-t border-gray-200">
                                                <strong>Catatan admin:</strong> <?= htmlspecialchars($r['catatan_admin']); ?>
                                            </p>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-4 px-4 whitespace-nowrap">
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full border text-xs font-bold <?= $badge; ?>">
                                            <i class="fa-solid <?= $icon; ?>" aria-hidden="true"></i>
                                            <?= $label; ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4 text-right whitespace-nowrap">
                                        <?php if ($st === 'PENDING'): ?>
                                            <div class="inline-flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onclick='openApproveModal(<?= (int) $r["id_request"]; ?>, <?= json_encode($r["username"]); ?>, <?= json_encode($r["nama_depot"]); ?>)'
                                                    class="min-h-[40px] inline-flex items-center gap-1.5 bg-primary text-white px-3.5 py-2 rounded-lg font-bold text-xs hover:bg-secondary transition"
                                                >
                                                    <i class="fa-solid fa-check" aria-hidden="true"></i> Setujui
                                                </button>
                                                <button
                                                    type="button"
                                                    onclick='openRejectModal(<?= (int) $r["id_request"]; ?>, <?= json_encode($r["username"]); ?>, <?= json_encode($r["nama_depot"]); ?>)'
                                                    class="min-h-[40px] inline-flex items-center gap-1.5 bg-white text-red-700 border border-red-300 px-3.5 py-2 rounded-lg font-bold text-xs hover:bg-red-50 transition"
                                                >
                                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i> Tolak
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-xs text-gray-600">
                                                <?= !empty($r['reviewed_at']) ? date('d M Y', strtotime($r['reviewed_at'])) : 'Selesai'; ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    </main>

    <!-- Modal Konfirmasi Setujui -->
    <div id="approveModal" role="dialog" aria-modal="true" aria-labelledby="approveTitle"
         class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 p-4">
        <div class="bg-white rounded-2xl p-6 max-w-md w-full border border-gray-200 shadow-2xl">
            <h2 id="approveTitle" class="text-xl font-extrabold text-primary mb-2">Setujui Pengajuan Agent?</h2>
            <p class="text-sm text-gray-700 mb-5 leading-relaxed">
                Akun <strong id="approveUsername" class="text-primary"></strong> akan dinaikkan menjadi <strong>Agent Depot</strong> dengan nama depot <strong id="approveDepot" class="text-primary"></strong>. Data No. HP dan alamat pada profil akan disinkronkan dari pengajuan ini.
            </p>
            <form method="POST" action="" class="flex flex-col sm:flex-row gap-2.5 justify-end">
                <input type="hidden" name="id_request" id="approveId">
                <input type="hidden" name="aksi_request" value="approve">
                <button type="button" onclick="closeModals()" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-gray-100 text-gray-800 font-semibold text-sm hover:bg-gray-200 transition">
                    Batal
                </button>
                <button type="submit" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-primary text-white font-bold text-sm hover:bg-secondary transition">
                    Ya, Setujui
                </button>
            </form>
        </div>
    </div>

    <!-- Modal Tolak dengan Alasan Opsional -->
    <div id="rejectModal" role="dialog" aria-modal="true" aria-labelledby="rejectTitle"
         class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 p-4">
        <div class="bg-white rounded-2xl p-6 max-w-md w-full border border-gray-200 shadow-2xl">
            <h2 id="rejectTitle" class="text-xl font-extrabold text-primary mb-2">Tolak Pengajuan Agent?</h2>
            <p class="text-sm text-gray-700 mb-4 leading-relaxed">
                Pengajuan depot <strong id="rejectDepot" class="text-primary"></strong> dari <strong id="rejectUsername" class="text-primary"></strong> akan ditolak. Pengguna tetap dapat mengajukan ulang.
            </p>
            <form method="POST" action="" class="space-y-4">
                <input type="hidden" name="id_request" id="rejectId">
                <input type="hidden" name="aksi_request" value="reject">
                <div>
                    <label for="catatan_admin" class="block text-sm font-semibold text-primary mb-1.5">
                        Alasan Penolakan <span class="font-normal text-gray-600">(Opsional)</span>
                    </label>
                    <textarea id="catatan_admin" name="catatan_admin" rows="3"
                              placeholder="Contoh: Alamat depot kurang lengkap, mohon cantumkan nama jalan dan patokan."
                              class="w-full px-3.5 py-2.5 rounded-xl border border-gray-300 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-secondary focus:border-secondary transition"></textarea>
                </div>
                <div class="flex flex-col sm:flex-row gap-2.5 justify-end">
                    <button type="button" onclick="closeModals()" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-gray-100 text-gray-800 font-semibold text-sm hover:bg-gray-200 transition">
                        Batal
                    </button>
                    <button type="submit" class="min-h-[44px] px-5 py-2.5 rounded-xl bg-red-600 text-white font-bold text-sm hover:bg-red-700 transition">
                        Tolak Pengajuan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openApproveModal(id, username, depot) {
            document.getElementById('approveId').value = id;
            document.getElementById('approveUsername').textContent = username;
            document.getElementById('approveDepot').textContent = depot;
            const modal = document.getElementById('approveModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function openRejectModal(id, username, depot) {
            document.getElementById('rejectId').value = id;
            document.getElementById('rejectUsername').textContent = username;
            document.getElementById('rejectDepot').textContent = depot;
            document.getElementById('catatan_admin').value = '';
            const modal = document.getElementById('rejectModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            document.getElementById('catatan_admin').focus();
        }

        function closeModals() {
            ['approveModal', 'rejectModal'].forEach(id => {
                const modal = document.getElementById(id);
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeModals();
        });
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>
