<?php
declare(strict_types=1);

$envFile = __DIR__ . '/.env';
if (!file_exists($envFile)) {
    die('.env file not found');
}

$env = parse_ini_file($envFile);
if ($env === false) {
    die('Failed to parse .env file');
}

$koneksi = mysqli_connect(
    $env['DB_HOST'],
    $env['DB_USERNAME'],
    $env['DB_PASSWORD'],
    $env['DB_DATABASE'],
    (int) $env['DB_PORT']
);

if (!$koneksi) {
    die('Database connection failed: ' . mysqli_connect_error());
}

mysqli_set_charset($koneksi, 'utf8mb4');
date_default_timezone_set('Asia/Jakarta');
mysqli_query($koneksi, "SET time_zone = '+07:00'");
