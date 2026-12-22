<?php
session_start();
include __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../cloudinary_config.php';
require_once __DIR__ . '/../media_helper.php';

// Proteksi Halaman Agent
if (!isset($_SESSION['username']) || $_SESSION['id_role'] != "2") {
    header("location:../login.php?pesan=akses_ditolak");
    exit();
}

$id_user = $_SESSION['id_user'];
$allowed_img_ext = ['jpg', 'jpeg', 'png', 'webp'];
$max_img_bytes = 5 * 1024 * 1024; // 5MB

// ==========================================
// 1. PROSES TAMBAH PRODUK (CREATE)
// ==========================================
if (isset($_POST['tambah_produk'])) {
    $nama_produk = mysqli_real_escape_string($koneksi, $_POST['nama_produk']);
    $harga       = $_POST['harga'];
    $stok        = max(0, (int)$_POST['stok']);

    $img_query = "NULL";
    $img_public_id_query = "NULL";

    if (isset($_FILES['img']) && $_FILES['img']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['img']['error'] !== UPLOAD_ERR_OK) {
            echo "<script>alert('Gagal membaca file gambar produk. Silakan coba lagi.'); window.location='produk.php';</script>";
            exit();
        }
        $ekstensi = strtolower(pathinfo($_FILES['img']['name'], PATHINFO_EXTENSION));
        if (!in_array($ekstensi, $allowed_img_ext, true)) {
            echo "<script>alert('Format gambar tidak didukung. Gunakan JPG, JPEG, PNG, atau WEBP.'); window.location='produk.php';</script>";
            exit();
        }
        if ($_FILES['img']['size'] > $max_img_bytes) {
            echo "<script>alert('Ukuran gambar produk maksimal 5MB.'); window.location='produk.php';</script>";
            exit();
        }

        $public_id_base = 'prod_' . $id_user . '_' . time() . '_' . bin2hex(random_bytes(3));
        $upload = cloudinary_upload_webp($_FILES['img']['tmp_name'], 'pbl/products', $public_id_base);
        if (!$upload['ok']) {
            $err_js = json_encode($upload['error'] ?? 'Upload ke Cloudinary gagal.');
            echo "<script>alert($err_js); window.location='produk.php';</script>";
            exit();
        }

        $img_url_esc = mysqli_real_escape_string($koneksi, $upload['url']);
        $img_pid_esc = mysqli_real_escape_string($koneksi, $upload['public_id']);
        $img_query = "'$img_url_esc'";
        $img_public_id_query = "'$img_pid_esc'";
    }

    $query = "INSERT INTO product (id_agent, img, img_public_id, name_product, price, stock) 
              VALUES ('$id_user', $img_query, $img_public_id_query, '$nama_produk', '$harga', '$stok')";

    if (mysqli_query($koneksi, $query)) {
        header("location: produk.php?pesan=tambah_berhasil");
        exit();
    } else {
        if ($img_public_id_query !== "NULL") {
            cloudinary_destroy($upload['public_id']);
        }
        error_log("Gagal menambah produk: " . mysqli_error($koneksi));
        echo "<script>alert('Gagal menambah produk. Silakan coba lagi.');</script>";
    }
}

// ==========================================
// 2. PROSES EDIT PRODUK (UPDATE)
// ==========================================
if (isset($_POST['edit_produk'])) {
    $id_produk   = $_POST['id_produk'];
    $nama_produk = mysqli_real_escape_string($koneksi, $_POST['nama_produk']);
    $harga       = $_POST['harga'];
    $stok        = max(0, (int)$_POST['stok']);

    $q_lama = mysqli_query($koneksi, "SELECT img, img_public_id FROM product WHERE id_product = '$id_produk' AND id_agent = '$id_user'");
    $d_lama = mysqli_fetch_assoc($q_lama);

    $update_img_query = "";
    $new_upload = null;

    if (isset($_FILES['img']) && $_FILES['img']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['img']['error'] !== UPLOAD_ERR_OK) {
            echo "<script>alert('Gagal membaca file gambar produk. Silakan coba lagi.'); window.location='produk.php';</script>";
            exit();
        }
        $ekstensi = strtolower(pathinfo($_FILES['img']['name'], PATHINFO_EXTENSION));
        if (!in_array($ekstensi, $allowed_img_ext, true)) {
            echo "<script>alert('Format gambar tidak didukung. Gunakan JPG, JPEG, PNG, atau WEBP.'); window.location='produk.php';</script>";
            exit();
        }
        if ($_FILES['img']['size'] > $max_img_bytes) {
            echo "<script>alert('Ukuran gambar produk maksimal 5MB.'); window.location='produk.php';</script>";
            exit();
        }

        $public_id_base = 'prod_' . $id_user . '_' . time() . '_' . bin2hex(random_bytes(3));
        $new_upload = cloudinary_upload_webp($_FILES['img']['tmp_name'], 'pbl/products', $public_id_base);
        if (!$new_upload['ok']) {
            $err_js = json_encode($new_upload['error'] ?? 'Upload ke Cloudinary gagal.');
            echo "<script>alert($err_js); window.location='produk.php';</script>";
            exit();
        }

        $img_url_esc = mysqli_real_escape_string($koneksi, $new_upload['url']);
        $img_pid_esc = mysqli_real_escape_string($koneksi, $new_upload['public_id']);
        $update_img_query = ", img = '$img_url_esc', img_public_id = '$img_pid_esc'";
    }

    $query = "UPDATE product SET 
                name_product = '$nama_produk', 
                price = '$harga', 
                stock = '$stok' 
                $update_img_query 
              WHERE id_product = '$id_produk' AND id_agent = '$id_user'";

    if (mysqli_query($koneksi, $query)) {
        if ($new_upload !== null && !empty($d_lama['img_public_id'])) {
            cloudinary_destroy($d_lama['img_public_id']);
        }
        header("location: produk.php?pesan=edit_berhasil");
        exit();
    } else {
        if ($new_upload !== null) {
            cloudinary_destroy($new_upload['public_id']);
        }
        error_log("Gagal mengupdate produk: " . mysqli_error($koneksi));
        echo "<script>alert('Gagal mengupdate produk. Silakan coba lagi.');</script>";
    }
}

// ==========================================
// 3. PROSES HAPUS PRODUK (DELETE)
// ==========================================
if (isset($_GET['hapus'])) {
    $id_hapus = $_GET['hapus'];

    $q_lama = mysqli_query($koneksi, "SELECT img, img_public_id FROM product WHERE id_product = '$id_hapus' AND id_agent = '$id_user'");
    $d_lama = mysqli_fetch_assoc($q_lama);

    $query = "DELETE FROM product WHERE id_product = '$id_hapus' AND id_agent = '$id_user'";
    if (mysqli_query($koneksi, $query)) {
        if (!empty($d_lama['img_public_id'])) {
            cloudinary_destroy($d_lama['img_public_id']);
        }
        header("location: produk.php?pesan=hapus_berhasil");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Produk - Agent</title>
    <?php include '../layout/assets.php'; ?>
</head>
<body class="font-sans antialiased bg-surface">
    <?php include '../layout/navbar.php'; ?>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 md:py-8">
        
        <div class="flex justify-between items-center mb-6">
            <div>
                <h1 class="text-2xl font-extrabold text-primary">Kelola Produk</h1>
                <p class="text-sm text-gray-500">Daftar produk yang Anda jual di GalonKu.</p>
            </div>
            <button onclick="document.getElementById('modalTambah').classList.remove('hidden')" class="bg-primary text-white px-4 py-2 rounded-xl text-sm font-semibold hover:bg-secondary transition">
                <i class="fa-solid fa-plus mr-1"></i> Tambah Produk
            </button>
        </div>

        <!-- Tabel Produk -->
        <div class="bg-white rounded-2xl shadow-soft border border-gray-400 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-gray-50 border-b text-sm text-gray-500">
                        <tr>
                            <th class="p-4">Gambar</th>
                            <th class="p-4">Nama Produk</th>
                            <th class="p-4">Harga</th>
                            <th class="p-4">Stok</th>
                            <th class="p-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT * FROM product WHERE id_agent = '$id_user' ORDER BY id_product DESC";
                        $result = mysqli_query($koneksi, $query);
                        
                        if (mysqli_num_rows($result) == 0) {
                            echo "<tr><td colspan='5' class='p-6 text-center text-gray-500'>Belum ada produk yang dijual.</td></tr>";
                        }

                        while ($row = mysqli_fetch_assoc($result)) {
                        ?>
                        <tr class="border-b hover:bg-gray-50">
                            <td class="p-4">
                                <div class="w-16 h-16 bg-gray-100 rounded-lg overflow-hidden flex items-center justify-center border border-gray-200">
                                    <?php if (media_has_image($row['img'])) { ?>
                                        <img src="<?= htmlspecialchars(media_url($row['img'], '../poto/', 'w_200,c_limit,q_auto')); ?>" loading="lazy" decoding="async" class="w-full h-full object-cover" alt="<?= htmlspecialchars($row['name_product']); ?>">
                                    <?php } else { ?>
                                        <i class="fa-solid fa-droplet text-secondary text-2xl"></i>
                                    <?php } ?>
                                </div>
                            </td>
                            <td class="p-4 font-semibold text-primary"><?= htmlspecialchars($row['name_product']); ?></td>
                            <td class="p-4 text-sm font-medium">Rp <?= number_format($row['price'], 0, ',', '.'); ?></td>
                            <td class="p-4 text-sm font-medium"><?= $row['stock']; ?></td>
                            <td class="p-4 text-center">
                                <!-- Tombol Edit -->
                                <button onclick="editProduk(<?= $row['id_product']; ?>, '<?= htmlspecialchars($row['name_product']); ?>', <?= $row['price']; ?>, <?= $row['stock']; ?>)" class="text-blue-500 hover:text-blue-700 bg-blue-50 hover:bg-blue-100 p-2 rounded-lg mx-1 transition" title="Edit">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                </button>
                                <!-- Tombol Hapus (memicu modal konfirmasi) -->
                                <button onclick="openHapusModal(<?= $row['id_product']; ?>, '<?= htmlspecialchars($row['name_product']); ?>')" class="text-red-500 hover:text-red-700 bg-red-50 hover:bg-red-100 p-2 rounded-lg mx-1 transition" title="Hapus">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>

    <!-- ================= MODAL TAMBAH PRODUK ================= -->
    <div id="modalTambah" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl w-full max-w-md p-6 shadow-lg">
            <h2 class="text-xl font-bold text-primary mb-4">Tambah Produk Baru</h2>
            <form id="formTambah" action="" method="POST" enctype="multipart/form-data">
                <div class="mb-3">
                    <label class="block text-sm font-medium mb-1">Nama Produk</label>
                    <input type="text" name="nama_produk" id="tambah_nama" required class="w-full border rounded-xl px-4 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-sm font-medium mb-1">Harga (Rp)</label>
                        <input type="number" name="harga" id="tambah_harga" required class="w-full border rounded-xl px-4 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Stok</label>
                        <input type="number" name="stok" id="tambah_stok" min="0" required class="w-full border rounded-xl px-4 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
                    </div>
                </div>
                <div class="mb-5">
                    <label class="block text-sm font-medium mb-1">Foto Produk (Opsional)</label>
                    <input type="file" name="img" accept="image/*" class="w-full text-sm border rounded-xl px-4 py-2 file:mr-4 file:py-1 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-primary/10 file:text-primary hover:file:bg-primary/20">
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modalTambah').classList.add('hidden')" class="px-4 py-2 text-sm font-semibold text-gray-600 bg-gray-100 rounded-xl">Batal</button>
                    <!-- Tombol ini memicu modal konfirmasi, bukan langsung submit -->
                    <button type="button" onclick="openKonfirmasiTambah()" class="px-4 py-2 text-sm font-semibold text-white bg-primary rounded-xl">Simpan Produk</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================= MODAL EDIT PRODUK ================= -->
    <div id="modalEdit" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl w-full max-w-md p-6 shadow-lg">
            <h2 class="text-xl font-bold text-primary mb-4">Edit Produk</h2>
            <form action="" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="id_produk" id="edit_id">
                <div class="mb-3">
                    <label class="block text-sm font-medium mb-1">Nama Produk</label>
                    <input type="text" name="nama_produk" id="edit_nama" required class="w-full border rounded-xl px-4 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-sm font-medium mb-1">Harga (Rp)</label>
                        <input type="number" name="harga" id="edit_harga" required class="w-full border rounded-xl px-4 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Stok</label>
                        <input type="number" name="stok" id="edit_stok" min="0" required class="w-full border rounded-xl px-4 py-2 text-sm focus:ring-2 focus:ring-primary outline-none">
                    </div>
                </div>
                <div class="mb-5">
                    <label class="block text-sm font-medium mb-1">Ganti Foto (Opsional)</label>
                    <input type="file" name="img" accept="image/*" class="w-full text-sm border rounded-xl px-4 py-2 file:mr-4 file:py-1 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-primary/10 file:text-primary hover:file:bg-primary/20">
                    <p class="text-xs text-gray-400 mt-1">Biarkan kosong jika tidak ingin mengganti foto.</p>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modalEdit').classList.add('hidden')" class="px-4 py-2 text-sm font-semibold text-gray-600 bg-gray-100 rounded-xl">Batal</button>
                    <button type="submit" name="edit_produk" class="px-4 py-2 text-sm font-semibold text-white bg-primary rounded-xl">Update Produk</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================= MODAL KONFIRMASI TAMBAH PRODUK ================= -->
    <div id="konfirmasiTambahModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-box-open text-4xl text-secondary animate-bounce"></i>
                </div>

                <h2 class="text-2xl font-extrabold text-primary mb-2">Simpan Produk?</h2>
                <p class="text-sm text-gray-500 mb-6">
                    Pastikan data produk yang Anda isi sudah benar sebelum disimpan.
                </p>

                <div class="flex flex-col gap-2.5">
                    <button type="button" onclick="submitTambah()"
                            class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                        Iya, Simpan
                    </button>
                    <button type="button" onclick="closeKonfirmasiTambah()"
                            class="w-full bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">
                        Batal
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= MODAL KONFIRMASI HAPUS PRODUK ================= -->
    <div id="konfirmasiHapusModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
        <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
            <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

            <div class="relative z-10 pt-4">
                <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                    <i class="fa-solid fa-trash-can text-4xl text-red-500 animate-bounce"></i>
                </div>

                <h2 class="text-2xl font-extrabold text-primary mb-2">Hapus Produk?</h2>
                <p class="text-sm text-gray-500 mb-6">
                    Apakah Anda yakin ingin menghapus <span id="hapusNamaProduk" class="font-bold text-primary"></span>? Produk yang dihapus tidak dapat dikembalikan.
                </p>

                <div class="flex flex-col gap-2.5">
                    <a id="hapusLink" href="#"
                       class="w-full bg-red-600 text-white py-3 rounded-xl font-bold hover:bg-red-700 transition shadow-md inline-block">
                        Iya, Hapus Produk
                    </a>
                    <button type="button" onclick="closeHapusModal()"
                            class="w-full bg-gray-100 text-gray-600 py-3 rounded-xl font-bold hover:bg-gray-200 transition">
                        Batal
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= POPUP NOTIFIKASI BERHASIL ================= -->
    <?php if (isset($_GET['pesan'])): ?>
        <?php 
            $pesan = $_GET['pesan']; 
            $judul = "";
            $teks = "";
            $ikon = "";
            $warna_ikon = "";

            if ($pesan == 'tambah_berhasil') {
                $judul = "Berhasil Ditambahkan!";
                $teks = "Produk baru Anda telah berhasil ditambahkan ke katalog GalonKu.";
                $ikon = "fa-box-open";
                $warna_ikon = "text-green-500";
            } elseif ($pesan == 'edit_berhasil') {
                $judul = "Berhasil Diperbarui!";
                $teks = "Data produk Anda telah berhasil diperbarui.";
                $ikon = "fa-pen-to-square";
                $warna_ikon = "text-blue-500";
            } elseif ($pesan == 'hapus_berhasil') {
                $judul = "Berhasil Dihapus!";
                $teks = "Produk telah berhasil dihapus dari katalog Anda.";
                $ikon = "fa-trash-can";
                $warna_ikon = "text-red-500";
            }
        ?>

        <?php if ($judul != ""): ?>
        <div id="notifModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
            <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
                <div class="absolute top-0 left-0 w-full h-24 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>
                
                <div class="relative z-10 pt-4">
                    <div class="w-20 h-20 mx-auto bg-white rounded-full shadow-md flex items-center justify-center mb-4 border-4 border-white">
                        <i class="fa-solid <?= $ikon; ?> text-4xl <?= $warna_ikon; ?> animate-bounce"></i>
                    </div>
                    
                    <h2 class="text-2xl font-extrabold text-primary mb-2"><?= $judul; ?></h2>
                    <p class="text-sm text-gray-500 mb-6"><?= $teks; ?></p>
                    
                    <button onclick="document.getElementById('notifModal').style.display='none'" class="w-full bg-primary text-white py-3 rounded-xl font-bold hover:bg-secondary transition shadow-md">
                        Oke, Mengerti
                    </button>
                </div>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- SCRIPT -->
    <script>
        // MODAL EDIT
        function editProduk(id, nama, harga, stok) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_nama').value = nama;
            document.getElementById('edit_harga').value = harga;
            document.getElementById('edit_stok').value = stok;
            
            document.getElementById('modalEdit').classList.remove('hidden');
        }

        // MODAL KONFIRMASI TAMBAH
        function openKonfirmasiTambah() {
            // Validasi form dulu sebelum buka modal konfirmasi
            const form = document.getElementById('formTambah');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }
            const m = document.getElementById('konfirmasiTambahModal');
            m.classList.remove('hidden');
            m.classList.add('flex');
        }

        function closeKonfirmasiTambah() {
            const m = document.getElementById('konfirmasiTambahModal');
            m.classList.add('hidden');
            m.classList.remove('flex');
        }

        function submitTambah() {
            // Submit form tambah secara programatik
            const form = document.getElementById('formTambah');
            const submitBtn = document.createElement('input');
            submitBtn.type = 'hidden';
            submitBtn.name = 'tambah_produk';
            submitBtn.value = '1';
            form.appendChild(submitBtn);
            form.submit();
        }

        // MODAL KONFIRMASI HAPUS
        function openHapusModal(idProduk, namaProduk) {
            document.getElementById('hapusNamaProduk').textContent = namaProduk;
            document.getElementById('hapusLink').href = 'produk.php?hapus=' + idProduk;
            const m = document.getElementById('konfirmasiHapusModal');
            m.classList.remove('hidden');
            m.classList.add('flex');
        }

        function closeHapusModal() {
            const m = document.getElementById('konfirmasiHapusModal');
            m.classList.add('hidden');
            m.classList.remove('flex');
        }

        // ESC menutup semua modal konfirmasi
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeKonfirmasiTambah();
                closeHapusModal();
            }
        });
    </script>

    <?php include '../layout/footer.php'; ?>
</body>
</html>