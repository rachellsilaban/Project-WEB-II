<?php
// Zona waktu aplikasi Indonesia Barat
date_default_timezone_set('Asia/Jakarta');

// Konfigurasi database
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'db_penggajian';

// Membuat koneksi database
try {
    $conn = new mysqli(
        $DB_HOST,
        $DB_USER,
        $DB_PASS,
        $DB_NAME
    );

    $conn->set_charset('utf8mb4');

} catch (mysqli_sql_exception $e) {
    http_response_code(500);

    exit(
        'Koneksi database gagal. Pastikan MySQL aktif, ' .
        'database db_penggajian sudah di-upgrade, dan ' .
        'pengaturan koneksi.php benar.'
    );
}

// Memulai session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Memanggil fungsi utama
require_once __DIR__ . '/functions.php';