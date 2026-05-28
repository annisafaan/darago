<?php
include '../config/koneksi.php';
session_start();
// Halaman ini biasanya menarik data dari keranjang (session)
?>
<h2>Ringkasan Pesanan</h2>
<form action="proses_checkout.php" method="POST">
    <input type="text" name="nama" placeholder="Nama Penerima" required>
    <textarea name="alamat" placeholder="Alamat Lengkap"></textarea>
    <button type="submit">Bayar Sekarang</button>
</form>