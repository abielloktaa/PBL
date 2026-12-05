<?php
session_start();

$role = (int) ($_SESSION['id_role'] ?? 0);
$map  = [1 => 'user/dashboard.php', 2 => 'agent/dashboard.php', 3 => 'admin/dashboard.php'];

$target = $map[$role] ?? 'login.php';
header('Location: ' . $target);
exit;