<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah Produk</title>
    <style>
        body { font-family: 'Poppins', sans-serif; padding: 40px; background: #f1f5f9; }
        form { background: white; padding: 30px; border-radius: 8px; width: 400px; }
        input { width: 100%; padding: 10px; margin-bottom: 15px; }
    </style>
</head>
<body>
    <h2>Tambah Produk Baru</h2>
    <form action="proses_crud.php" method="POST">
        <input type="text" name="nama" placeholder="Nama Produk" required>
        <input type="text" name="kategori" placeholder="Kategori" required>
        <input type="number" name="harga" placeholder="Harga" required>
        <input type="text" name="gambar" placeholder="Nama File Gambar (misal: dara.png)" required>
        <button type="submit" name="tambah">Simpan Produk</button>
        <a href="admin_dashboard.php">Kembali</a>
    </form>
</body>
</html>