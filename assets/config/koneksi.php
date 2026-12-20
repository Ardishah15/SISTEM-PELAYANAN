<?php
/* =========================================================
   koneksi.php - koneksi ke database db_ksop
   Sesuaikan jika user/password MySQL kamu berbeda.
   (XAMPP bawaan: user "root", password kosong)
   ========================================================= */

$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'db_ksop_baru';

/* zona waktu WIB (XAMPP bawaan sering memakai Europe/Berlin) */
date_default_timezone_set('Asia/Jakarta');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    mysqli_set_charset($conn, 'utf8mb4');
    mysqli_query($conn, "SET time_zone = '+07:00'");

    /* Semua halaman memakai nama $koneksi, jadi samakan dengan $conn */
    $koneksi = $conn;
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die('<p style="font-family:sans-serif;padding:20px;color:#cf3b3b">
         Gagal terhubung ke database <b>' . htmlspecialchars($DB_NAME) . '</b>.<br>
         Pastikan MySQL di XAMPP sudah <b>Start</b> dan file <b>database_ksop.sql</b> sudah di-import.<br>
         <small>Detail: ' . htmlspecialchars($e->getMessage()) . '</small></p>');
}