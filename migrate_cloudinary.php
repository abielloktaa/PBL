<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script migrasi hanya boleh dijalankan lewat CLI.\n");
}

require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/cloudinary_config.php';

$poto_dir = __DIR__ . '/poto';

function column_exists(mysqli $koneksi, string $table, string $column): bool
{
    $sql = "SHOW COLUMNS FROM `$table` LIKE '" . mysqli_real_escape_string($koneksi, $column) . "'";
    $res = mysqli_query($koneksi, $sql);
    return $res && mysqli_num_rows($res) > 0;
}

function ensure_schema(mysqli $koneksi): void
{
    echo "==> Memeriksa & menyesuaikan struktur database...\n";

    $statements = [
        "ALTER TABLE `product` MODIFY COLUMN `img` VARCHAR(500) NULL",
        "ALTER TABLE `users` MODIFY COLUMN `foto` VARCHAR(500) NULL",
    ];
    foreach ($statements as $sql) {
        if (!mysqli_query($koneksi, $sql)) {
            fwrite(STDERR, "Gagal ALTER: $sql -> " . mysqli_error($koneksi) . "\n");
            exit(1);
        }
    }

    if (!column_exists($koneksi, 'product', 'img_public_id')) {
        if (!mysqli_query($koneksi, "ALTER TABLE `product` ADD COLUMN `img_public_id` VARCHAR(255) NULL AFTER `img`")) {
            fwrite(STDERR, "Gagal tambah kolom product.img_public_id: " . mysqli_error($koneksi) . "\n");
            exit(1);
        }
        echo "  + Kolom product.img_public_id ditambahkan.\n";
    } else {
        echo "  = Kolom product.img_public_id sudah ada.\n";
    }

    if (!column_exists($koneksi, 'users', 'foto_public_id')) {
        if (!mysqli_query($koneksi, "ALTER TABLE `users` ADD COLUMN `foto_public_id` VARCHAR(255) NULL AFTER `foto`")) {
            fwrite(STDERR, "Gagal tambah kolom users.foto_public_id: " . mysqli_error($koneksi) . "\n");
            exit(1);
        }
        echo "  + Kolom users.foto_public_id ditambahkan.\n";
    } else {
        echo "  = Kolom users.foto_public_id sudah ada.\n";
    }
}

function is_remote_url(?string $val): bool
{
    if ($val === null) {
        return false;
    }
    return preg_match('#^https?://#i', trim($val)) === 1;
}

ensure_schema($koneksi);

$errors = 0;

// 1. Migrasi hero galon.png
echo "\n==> Upload aset hero galon.png...\n";
$hero_path = $poto_dir . '/galon.png';
if (is_file($hero_path)) {
    $res = cloudinary_upload_webp($hero_path, 'pbl/assets', 'galon', true);
    if ($res['ok']) {
        echo "  OK hero galon -> {$res['url']} (public_id: {$res['public_id']})\n";
    } else {
        echo "  FAIL hero galon -> {$res['error']}\n";
        $errors++;
    }
} else {
    echo "  SKIP poto/galon.png tidak ditemukan.\n";
}

// 2. Migrasi gambar produk yang masih direferensikan di DB
echo "\n==> Migrasi gambar produk (product.img)...\n";
$q_prod = mysqli_query($koneksi, "SELECT id_product, name_product, img, img_public_id FROM product ORDER BY id_product ASC");
if (!$q_prod) {
    fwrite(STDERR, "Gagal query product: " . mysqli_error($koneksi) . "\n");
    exit(1);
}

$prod_cache = [];
while ($row = mysqli_fetch_assoc($q_prod)) {
    $id = (int) $row['id_product'];
    $img = trim((string) ($row['img'] ?? ''));

    if ($img === '' || stripos($img, 'dummy') !== false) {
        echo "  SKIP product #$id (kosong/dummy)\n";
        continue;
    }
    if (is_remote_url($img)) {
        echo "  SKIP product #$id (sudah URL: $img)\n";
        continue;
    }

    $local_file = $poto_dir . '/' . basename($img);
    if (!is_file($local_file)) {
        echo "  MISS product #$id file lokal tidak ditemukan: $img\n";
        continue;
    }

    if (isset($prod_cache[$local_file])) {
        $res = $prod_cache[$local_file];
    } else {
        $base_public_id = pathinfo($local_file, PATHINFO_FILENAME);
        $res = cloudinary_upload_webp($local_file, 'pbl/products', $base_public_id, true);
        if ($res['ok']) {
            $prod_cache[$local_file] = $res;
        }
    }

    if ($res['ok']) {
        $url_esc = mysqli_real_escape_string($koneksi, $res['url']);
        $pid_esc = mysqli_real_escape_string($koneksi, $res['public_id']);
        $upd = mysqli_query($koneksi, "UPDATE product SET img = '$url_esc', img_public_id = '$pid_esc' WHERE id_product = $id");
        if ($upd) {
            echo "  OK product #$id ($img) -> {$res['url']}\n";
        } else {
            echo "  FAIL UPDATE DB product #$id: " . mysqli_error($koneksi) . "\n";
            $errors++;
        }
    } else {
        echo "  FAIL product #$id ($img) -> {$res['error']}\n";
        $errors++;
    }
}

// 3. Migrasi foto profil user/agent yang masih direferensikan di DB
echo "\n==> Migrasi foto profil (users.foto)...\n";
$q_user = mysqli_query($koneksi, "SELECT id_user, username, foto, foto_public_id FROM users ORDER BY id_user ASC");
if (!$q_user) {
    fwrite(STDERR, "Gagal query users: " . mysqli_error($koneksi) . "\n");
    exit(1);
}

$user_cache = [];
while ($row = mysqli_fetch_assoc($q_user)) {
    $id = (int) $row['id_user'];
    $foto = trim((string) ($row['foto'] ?? ''));

    if ($foto === '' || stripos($foto, 'dummy') !== false) {
        continue;
    }
    if (is_remote_url($foto)) {
        echo "  SKIP user #$id (sudah URL: $foto)\n";
        continue;
    }

    $local_file = $poto_dir . '/' . basename($foto);
    if (!is_file($local_file)) {
        echo "  MISS user #$id file lokal tidak ditemukan: $foto\n";
        continue;
    }

    if (isset($user_cache[$local_file])) {
        $res = $user_cache[$local_file];
    } else {
        $base_public_id = pathinfo($local_file, PATHINFO_FILENAME);
        $res = cloudinary_upload_webp($local_file, 'pbl/users', $base_public_id, true);
        if ($res['ok']) {
            $user_cache[$local_file] = $res;
        }
    }

    if ($res['ok']) {
        $url_esc = mysqli_real_escape_string($koneksi, $res['url']);
        $pid_esc = mysqli_real_escape_string($koneksi, $res['public_id']);
        $upd = mysqli_query($koneksi, "UPDATE users SET foto = '$url_esc', foto_public_id = '$pid_esc' WHERE id_user = $id");
        if ($upd) {
            echo "  OK user #$id ($foto) -> {$res['url']}\n";
        } else {
            echo "  FAIL UPDATE DB user #$id: " . mysqli_error($koneksi) . "\n";
            $errors++;
        }
    } else {
        echo "  FAIL user #$id ($foto) -> {$res['error']}\n";
        $errors++;
    }
}

echo "\n==> Selesai dengan $errors error.\n";
exit($errors > 0 ? 1 : 0);
