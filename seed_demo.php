<?php

include __DIR__ . './koneksi.php';

$accounts = [
    ['demo_user', 'user123', 1, 'user@demo.test', '0811111111', 'Jl. Demo No. 1', null],
    ['demo_agent', 'agent123', 2, 'agent@demo.test', '0822222222', 'Jl. Demo No. 2', 'Depot Demo'],
    ['demo_admin', 'admin123', 3, 'admin@demo.test', '0833333333', 'Jl. Demo No. 3', null],
];

foreach ($accounts as $account) {
    [$username, $password, $role, $email, $hp, $alamat, $depot] = $account;

    $cek = $koneksi->prepare("SELECT id_user FROM users WHERE username = ?");
    $cek->bind_param("s", $username);
    $cek->execute();

    if ($cek->get_result()->num_rows > 0) {
        echo "$username sudah terdaftar.<br>";
        $cek->close();
        continue;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $sql = $koneksi->prepare(
        "INSERT INTO users (username, password, no_hp, email, address, depot, id_role)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    $sql->bind_param(
        "ssssssi",
        $username,
        $hash,
        $hp,
        $email,
        $alamat,
        $depot,
        $role
    );

    if ($sql->execute()) {
        echo "$username dibuat.<br>";
    } else {
        echo "$username gak bisa dibuat: " . $sql->error . "<br>";
    }

    $cek->close();
    $sql->close();
}
