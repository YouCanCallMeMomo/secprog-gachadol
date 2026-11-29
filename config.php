<?php
$host = 'localhost';
$dbname = 'secprog_webgacha';
$user = 'root'; // Sesuaikan dengan user MariaDB kamu
$pass = ''; // Sesuaikan dengan password MariaDB kamu

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Koneksi gagal bro: " . $e->getMessage());
}
?>