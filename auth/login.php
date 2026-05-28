<?php
include '../config/koneksi.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];

    // Cek admin khusus (sesuai permintaanmu)
    if ($email == 'admin@darago.com') {
        $_SESSION['role'] = 'admin';
        header("Location: ../admin/dashboard.php");
    } else {
        // Cek user biasa di database
        $query = mysqli_query($conn, "SELECT * FROM users WHERE email='$email'");
        if (mysqli_num_rows($query) > 0) {
            $_SESSION['role'] = 'user';
            header("Location: ../user/home.php");
        } else {
            echo "Email tidak terdaftar!";
        }
    }
}
?>