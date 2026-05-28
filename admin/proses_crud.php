<?php
include '../config/koneksi.php';

// --- LOGIKA UTAMA DISATUKAN (TAMBAH / UPDATE PRODUK) ---
if (isset($_POST['simpan'])) {
    $id = mysqli_real_escape_string($conn, $_POST['id']);
    $nama = mysqli_real_escape_string($conn, $_POST['nama']);
    $kategori = mysqli_real_escape_string($conn, $_POST['kategori']);
    $harga = mysqli_real_escape_string($conn, $_POST['harga']);
    $jumlah = mysqli_real_escape_string($conn, $_POST['jumlah']);
    $gambar = mysqli_real_escape_string($conn, $_POST['gambar']);

    if (empty($id)) {
        // Jika ID kosong, buat record produk Baru dengan jumlah dan satuan pcs
        $query_insert = "INSERT INTO products (nama, kategori, harga, jumlah, satuan, gambar) VALUES ('$nama', '$kategori', '$harga', '$jumlah', 'pcs', '$gambar')";
        mysqli_query($conn, $query_insert);
    } else {
        // Jika ID terdeteksi, lakukan Update data lama termasuk jumlah stoknya
        $query_update = "UPDATE products SET nama='$nama', kategori='$kategori', harga='$harga', jumlah='$jumlah', gambar='$gambar' WHERE id='$id'";
        mysqli_query($conn, $query_update);
    }
    header("Location: admin_dashboard.php");
    exit();
}

// --- LOGIKA AKSI HAPUS DATA PRODUK ---
if (isset($_GET['hapus'])) {
    $id = mysqli_real_escape_string($conn, $_GET['hapus']);
    mysqli_query($conn, "DELETE FROM products WHERE id='$id'");
    header("Location: admin_dashboard.php");
    exit();
}

// --- LOGIKA UPDATE STATUS PESANAN (BARU) ---
if (isset($_POST['action_update_status'])) {
    $order_id = mysqli_real_escape_string($conn, $_POST['order_id']);
    $status_baru = mysqli_real_escape_string($conn, $_POST['status_baru']);
    
    // Jalankan query update status ke tabel orders
    mysqli_query($conn, "UPDATE orders SET status='$status_baru' WHERE id='$order_id'");
    
    // Redirect kembali ke admin dashboard dan otomatis mengunci kembali tab pesanan
    header("Location: admin_dashboard.php?tab=pesanan");
    exit();
}
?>