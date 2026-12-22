<?php
session_start();
include __DIR__ . '/../koneksi.php';

if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "1") {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$id_user = $_SESSION['id_user'];
$pesan_sukses = isset($_GET['pesan']) && $_GET['pesan'] === 'sukses';
$pesan_error  = '';

if (isset($_POST['tambah_reminder']) || isset($_POST['terapkan_rekomendasi'])) {
    $is_rekomendasi = isset($_POST['terapkan_rekomendasi']);
    $raw_date = trim($is_rekomendasi ? ($_POST['rec_date'] ?? '') : ($_POST['date'] ?? ''));
    $raw_time = trim($is_rekomendasi ? ($_POST['rec_time'] ?? '') : ($_POST['time'] ?? ''));

    $parsed_dt = DateTime::createFromFormat('Y-m-d H:i', $raw_date . ' ' . substr($raw_time, 0, 5));
    $menit_sekarang = new DateTime(date('Y-m-d H:i'));

    if (!$parsed_dt || $parsed_dt->format('Y-m-d') !== $raw_date) {
        $pesan_error = 'Format tanggal atau waktu pengingat tidak valid.';
    } elseif ($parsed_dt < $menit_sekarang) {
        $pesan_error = 'Jadwal pengingat tidak boleh di waktu yang sudah lewat.';
    } else {
        $date_save = mysqli_real_escape_string($koneksi, $parsed_dt->format('Y-m-d'));
        $time_save = mysqli_real_escape_string($koneksi, $parsed_dt->format('H:i:00'));

        $cek_duplikat = mysqli_query(
            $koneksi,
            "SELECT id_reminder FROM reminder WHERE id_user = '$id_user' AND date = '$date_save' AND time = '$time_save' LIMIT 1"
        );

        if ($cek_duplikat && mysqli_num_rows($cek_duplikat) > 0) {
            $pesan_error = 'Jadwal pengingat pada tanggal dan jam tersebut sudah ada.';
        } else {
            $query = "INSERT INTO reminder (id_user, date, time) VALUES ('$id_user', '$date_save', '$time_save')";
            if (mysqli_query($koneksi, $query)) {
                header("location:reminder.php?pesan=sukses");
                exit();
            }
            $pesan_error = $is_rekomendasi ? 'Gagal menerapkan rekomendasi.' : 'Gagal menyimpan pengingat.';
        }
    }
}

// ==========================================
// PROSES HAPUS REMINDER
// ==========================================
if (isset($_GET['hapus'])) {
    $id_reminder = mysqli_real_escape_string($koneksi, $_GET['hapus']);
    mysqli_query($koneksi, "DELETE FROM reminder WHERE id_reminder = '$id_reminder' AND id_user = '$id_user'");
    header("location:reminder.php");
    exit();
}

// ==========================================
// ANALISIS POLA PEMESANAN OTOMATIS
// ==========================================
$rekomendasi  = null;
$info_pola    = '';
$jumlah_order = 0;
$tabel_dipakai = '';

// Daftar tabel yang biasanya menyimpan transaksi/pesanan
$kandidat_tabel = ['transaksi', 'pesanan', 'orders', 'order', 'pembelian', 'penjualan', 'keranjang', 'cart', 'detail_pesanan', 'checkout'];

$tabel_transaksi = null;
$kolom_user_ada  = null;
$kolom_tgl_ada   = null;


foreach ($kandidat_tabel as $t) {
    $cek = mysqli_query($koneksi, "SHOW TABLES LIKE '$t'");
    if ($cek && mysqli_num_rows($cek) > 0) {
        $cols = mysqli_query($koneksi, "SHOW COLUMNS FROM `$t`");
        if ($cols) {
            $fields = [];
            while ($c = mysqli_fetch_assoc($cols)) {
                $fields[$c['Field']] = strtoupper($c['Type']);
            }

            $u_col = null;
            foreach (['id_user', 'user_id', 'id_pelanggan', 'id_costumer', 'id_customer'] as $u) {
                if (isset($fields[$u])) { $u_col = $u; break; }
            }

            $t_col = null;
            foreach (['tanggal_transaksi', 'tanggal', 'tgl_transaksi', 'tgl_order', 'tgl', 'created_at', 'date', 'waktu', 'tanggal_order', 'tgl_pesan', 'tanggal_pesan'] as $k) {
                if (isset($fields[$k])) { $t_col = $k; break; }
            }

            if (!$t_col) {
                foreach ($fields as $fn => $ft) {
                    if (strpos($ft, 'DATE') !== false || strpos($ft, 'TIME') !== false) {
                        $t_col = $fn; break;
                    }
                }
            }

            if ($u_col && $t_col) {
                $tabel_transaksi = $t;
                $kolom_user_ada  = $u_col;
                $kolom_tgl_ada   = $t_col;
                break;
            }
        }
    }
}

// 2. Jika masih tidak ketemu, cari di SEMUA tabel (kecuali tabel sistem & `reminder`/`users`/`product`)
if (!$tabel_transaksi) {
    $exclude = ['reminder', 'users', 'user', 'product', 'produk', 'kategori', 'role'];
    $all_tables = mysqli_query($koneksi, "SHOW TABLES");
    while ($row = mysqli_fetch_row($all_tables)) {
        $t = $row[0];
        if (in_array(strtolower($t), $exclude)) continue;

        $cols = mysqli_query($koneksi, "SHOW COLUMNS FROM `$t`");
        if ($cols) {
            $fields = [];
            while ($c = mysqli_fetch_assoc($cols)) {
                $fields[$c['Field']] = strtoupper($c['Type']);
            }

            $u_col = null;
            foreach (['id_user', 'user_id'] as $u) {
                if (isset($fields[$u])) { $u_col = $u; break; }
            }

            $t_col = null;
            foreach ($fields as $fn => $ft) {
                if (strpos($ft, 'DATE') !== false || strpos($ft, 'TIME') !== false) {
                    $t_col = $fn; break;
                }
            }

            if ($u_col && $t_col) {
                $tabel_transaksi = $t;
                $kolom_user_ada  = $u_col;
                $kolom_tgl_ada   = $t_col;
                break;
            }
        }
    }
}

// 3. Hitung pola
if ($tabel_transaksi) {
    $tabel_dipakai = $tabel_transaksi;
    $q_riwayat = mysqli_query($koneksi, "
        SELECT `$kolom_tgl_ada` AS tgl
        FROM `$tabel_transaksi`
        WHERE `$kolom_user_ada` = '$id_user'
        ORDER BY `$kolom_tgl_ada` ASC
    ");

    $tanggal_list = [];
    while ($r = mysqli_fetch_assoc($q_riwayat)) {
        if (!empty($r['tgl'])) {
            $tanggal_list[] = date('Y-m-d', strtotime($r['tgl']));
        }
    }

    $jumlah_order = count($tanggal_list);

    if ($jumlah_order >= 2) {
        $interval = [];
        for ($i = 1; $i < $jumlah_order; $i++) {
            $d1 = strtotime($tanggal_list[$i - 1]);
            $d2 = strtotime($tanggal_list[$i]);
            $selisih = (int) round(($d2 - $d1) / 86400);
            if ($selisih > 0) $interval[] = $selisih;
        }

        if (count($interval) > 0) {
            $rata_interval = (int) round(array_sum($interval) / count($interval));
            if ($rata_interval < 2) $rata_interval = 2;
            if ($rata_interval > 60) $rata_interval = 60;

            $order_terakhir = end($tanggal_list);
            $tanggal_rekomendasi = date('Y-m-d', strtotime($order_terakhir . " +$rata_interval days"));

            if ($tanggal_rekomendasi < date('Y-m-d')) {
                $tanggal_rekomendasi = date('Y-m-d', strtotime("+$rata_interval days"));
            }

            $rekomendasi = [
                'tanggal'        => $tanggal_rekomendasi,
                'jam'            => '09:00',
                'interval'       => $rata_interval,
                'order_terakhir' => $order_terakhir,
                'jumlah_order'   => $jumlah_order,
            ];
        } else {
            $info_pola = "Riwayat transaksi ditemukan, tetapi interval tanggal tidak dapat dihitung."; 
        }
    } elseif ($jumlah_order == 1) {
        $info_pola = "Anda baru memiliki 1 transaksi. Lakukan minimal 2 transaksi agar sistem bisa menganalisis pola.";
    } else {
        $info_pola = "Belum ada riwayat transaksi di tabel `$tabel_transaksi`. Pola pemesanan belum dapat dianalisis.";
    }
} else {
    $info_pola = "Sistem belum menemukan tabel transaksi yang cocok. Pastikan tabel transaksi memiliki kolom `id_user` dan kolom tanggal (DATE/DATETIME/TIMESTAMP).";
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengingat - GalonKu</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface flex flex-col min-h-screen">

    <?php include '../layout/navbar.php'; ?>

    <main class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8 w-full flex-1">

        <!-- HEADER -->
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-2xl md:text-3xl font-extrabold text-primary mb-1">Jadwal Pengingat</h1>
                <p class="text-sm text-gray-500">Atur jadwal agar Anda tidak lupa membeli galon atau gas.</p>
            </div>
            <button onclick="document.getElementById('modalTambah').classList.replace('hidden', 'flex')"
                    class="bg-primary text-white px-5 py-2.5 rounded-xl text-sm font-bold hover:bg-secondary transition shadow-md">
                <i class="fa-solid fa-plus mr-2"></i> Buat Pengingat
            </button>
        </div>

        <?php if (!empty($pesan_error)): ?>
            <div class="mb-6 bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm font-semibold">
                <?= htmlspecialchars($pesan_error); ?>
            </div>
        <?php endif; ?>

        <!-- ================= KARTU REKOMENDASI ================= -->
        <div class="bg-white rounded-2xl shadow-sm border-2 border-gray-200 p-5 mb-6">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 rounded-xl bg-blue-50 text-secondary flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-wand-magic-sparkles text-xl"></i>
                </div>
                <div class="flex-1">
                    <h2 class="text-base font-extrabold text-primary mb-1">Rekomendasi Berdasarkan Pola Pesanan</h2>
                    <p class="text-xs text-gray-500 mb-3"><?= htmlspecialchars($info_pola); ?></p>

                    <?php if ($tabel_dipakai): ?>
                        <p class="text-[10px] text-gray-400 mb-2">
                        </p>
                    <?php endif; ?>

                    <?php if ($rekomendasi): ?>
                        <div class="bg-blue-50/60 border border-blue-100 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center gap-3">
                            <div class="flex-1">
                                <p class="text-[11px] text-gray-500 mb-0.5">Saran jadwal pengingat berikutnya:</p>
                                <p class="text-sm font-bold text-primary">
                                    <i class="fa-solid fa-calendar-days text-secondary mr-1.5"></i>
                                    <?= date('d F Y', strtotime($rekomendasi['tanggal'])); ?>
                                    <span class="text-gray-400 mx-1">•</span>
                                    <i class="fa-solid fa-clock text-secondary mr-1.5"></i>
                                    <?= $rekomendasi['jam']; ?> WIB
                                </p>
                                <p class="text-[11px] text-gray-400 mt-1">
                                    Interval rata-rata: <?= $rekomendasi['interval']; ?> hari
                                    (order terakhir: <?= date('d M Y', strtotime($rekomendasi['order_terakhir'])); ?>)
                                </p>
                            </div>
                            <form method="POST" class="shrink-0">
                                <input type="hidden" name="rec_date" value="<?= $rekomendasi['tanggal']; ?>">
                                <input type="hidden" name="rec_time" value="<?= $rekomendasi['jam']; ?>">
                                <button type="submit" name="terapkan_rekomendasi"
                                        class="bg-secondary text-white px-4 py-2.5 rounded-xl text-xs font-bold hover:bg-primary transition shadow-sm whitespace-nowrap">
                                    <i class="fa-solid fa-check mr-1.5"></i> Terapkan
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ================= TABEL REMINDER ================= -->
        <div class="bg-white rounded-2xl shadow-sm border-2 border-gray-200 overflow-hidden">
            <table class="w-full text-left">
                <thead class="bg-gray-50 border-b-2 border-gray-200 text-sm text-gray-500">
                    <tr>
                        <th class="p-4 font-bold">Tanggal</th>
                        <th class="p-4 font-bold">Waktu</th>
                        <th class="p-4 font-bold text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $query = mysqli_query($koneksi, "SELECT * FROM reminder WHERE id_user = '$id_user' ORDER BY date ASC, time ASC");
                    if (mysqli_num_rows($query) == 0) {
                        echo "<tr><td colspan='3' class='p-10 text-center text-gray-500'>
                                <i class='fa-solid fa-calendar-xmark text-4xl text-gray-300 mb-3'></i>
                                <p class='font-medium'>Belum ada pengingat yang dibuat.</p>
                              </td></tr>";
                    }
                    while ($row = mysqli_fetch_assoc($query)) {
                        $is_lewat = ($row['date'] . ' ' . $row['time'] < date('Y-m-d H:i:s')) ? 'text-gray-400 line-through' : 'text-primary';
                    ?>
                    <tr class="border-b border-gray-100 hover:bg-gray-50 transition" id="row-<?= $row['id_reminder']; ?>">
                        <td class="p-4 font-semibold <?= $is_lewat; ?>">
                            <i class="fa-solid fa-calendar-days text-secondary mr-2"></i>
                            <?= date('d F Y', strtotime($row['date'])); ?>
                        </td>
                        <td class="p-4 font-semibold <?= $is_lewat; ?>">
                            <i class="fa-solid fa-clock text-secondary mr-2"></i>
                            <?= substr($row['time'], 0, 5); ?> WIB
                        </td>
                        <td class="p-4 text-center">
                            <button type="button" onclick="openHapusModal(<?= $row['id_reminder']; ?>)"
                                    class="text-red-500 hover:text-red-700 bg-red-50 hover:bg-red-100 p-2 rounded-lg transition shadow-sm" title="Hapus">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

    </main>

    <!-- ================= MODAL TAMBAH ================= -->
    <div id="modalTambah" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm z-[100] items-center justify-center p-4">
        <div class="bg-white rounded-[2rem] w-full max-w-md p-8 shadow-2xl relative overflow-hidden">
            <div class="absolute top-0 right-0 w-32 h-32 bg-blue-50 rounded-bl-full -mr-10 -mt-10"></div>

            <div class="relative z-10">
                <div class="flex items-center gap-4 mb-6">
                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center text-secondary">
                        <i class="fa-solid fa-calendar-plus text-xl"></i>
                    </div>
                    <div>
                        <h2 class="text-xl font-extrabold text-primary">Buat Pengingat</h2>
                        <p class="text-xs text-gray-500">Atur jadwal antar galon Anda.</p>
                    </div>
                </div>

                <form action="" method="POST">
                    <div class="mb-4">
                        <label class="block text-sm font-bold text-gray-700 mb-1.5">Tanggal</label>
                        <div class="relative">
                            <i class="fa-solid fa-calendar absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="date" name="date" required min="<?= date('Y-m-d'); ?>"
                                   class="w-full pl-11 border-2 border-gray-200 rounded-xl px-4 py-3 text-sm focus:border-primary outline-none transition">
                        </div>
                    </div>
                    <div class="mb-6">
                        <label class="block text-sm font-bold text-gray-700 mb-1.5">Waktu</label>
                        <div class="relative">
                            <i class="fa-solid fa-clock absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="time" name="time" required
                                   class="w-full pl-11 border-2 border-gray-200 rounded-xl px-4 py-3 text-sm focus:border-primary outline-none transition">
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <button type="button" onclick="document.getElementById('modalTambah').classList.replace('flex', 'hidden')"
                                class="flex-1 px-4 py-3 text-sm font-bold text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200 transition">Batal</button>
                        <button type="submit" name="tambah_reminder"
                                class="flex-1 px-4 py-3 text-sm font-bold text-white bg-primary rounded-xl hover:bg-secondary transition shadow-md">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ================= POPUP HAPUS ================= -->
    <div id="hapusModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="w-20 h-20 mx-auto bg-red-50 rounded-full flex items-center justify-center mb-4 border-4 border-white shadow-sm">
                <i class="fa-solid fa-trash-can text-4xl text-red-500"></i>
            </div>

            <h2 class="text-xl font-extrabold text-primary mb-2">Hapus Pengingat?</h2>
            <p class="text-sm text-gray-500 mb-6">Apakah Anda yakin ingin menghapus jadwal pengingat ini?</p>

            <div class="flex gap-3">
                <button onclick="closeHapusModal()" class="flex-1 bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">Batal</button>
                <button onclick="confirmHapus()" class="flex-1 bg-red-500 text-white py-3 rounded-xl font-bold hover:bg-red-600 transition shadow-md">Ya, Hapus</button>
            </div>
        </div>
    </div>

    <!-- ================= POPUP BERHASIL ================= -->
    <?php if ($pesan_sukses): ?>
    <div id="suksesModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="w-20 h-20 mx-auto bg-green-50 rounded-full flex items-center justify-center mb-4 border-4 border-white shadow-sm">
                <i class="fa-solid fa-check text-4xl text-green-500"></i>
            </div>

            <h2 class="text-xl font-extrabold text-primary mb-2">Berhasil!</h2>
            <p class="text-sm text-gray-500 mb-6">Jadwal pengingat baru berhasil ditambahkan.</p>

            <button onclick="document.getElementById('suksesModal').style.display='none'"
                    class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                Tutup
            </button>
        </div>
    </div>
    <?php endif; ?>

    <!-- ================= JAVASCRIPT ================= -->
    <script>
        let reminderToDelete = null;

        function openHapusModal(idReminder) {
            reminderToDelete = idReminder;
            const modal = document.getElementById('hapusModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeHapusModal() {
            const modal = document.getElementById('hapusModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            reminderToDelete = null;
        }

        function confirmHapus() {
            if (reminderToDelete) {
                window.location.href = 'reminder.php?hapus=' + reminderToDelete;
            }
        }
    </script>

    <?php include __DIR__ . '/_reminder_popup.php'; ?>
    <?php include '../layout/footer.php'; ?>
</body>
</html>