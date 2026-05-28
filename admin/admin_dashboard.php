<?php 
include '../config/koneksi.php'; 
session_start();

// REVISI BARU: Kunci proteksi keamanan halaman agar tidak bisa ditembus lewat URL langsung
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

// 1. Hitung Total Produk di Database secara Dinamis
$query_total = mysqli_query($conn, "SELECT * FROM products");
$total_produk = mysqli_num_rows($query_total);

// 2. Hitung Jumlah Kategori Unik dari Database
$query_kategori = mysqli_query($conn, "SELECT DISTINCT kategori FROM products");
$total_kategori = mysqli_num_rows($query_kategori);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DaraGO Admin - Panel Kendali</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        body { display: flex; background: #FAF6ED; min-height: 100vh; overflow-x: hidden; }
        
        /* === SIDEBAR STYLE === */
        .sidebar { width: 260px; background: #3E2723; color: white; padding: 30px 20px; display: flex; flex-direction: column; justify-content: space-between; flex-shrink: 0; box-shadow: 4px 0 10px rgba(0,0,0,0.1); }
        .sidebar-top h2 { color: #FDB913; font-size: 22px; font-weight: 700; margin-bottom: 40px; letter-spacing: 0.5px; }
        
        .menu-item { padding: 14px 18px; cursor: pointer; color: #E4E1D9; font-weight: 600; font-size: 14px; border-radius: 8px; display: flex; align-items: center; gap: 10px; margin-bottom: 10px; transition: 0.2s; }
        .menu-item:hover, .menu-item.active { background: rgba(255, 255, 255, 0.08); color: white; border-left: 4px solid #FDB913; }
        
        /* === MAIN CONTENT === */
        .main-content { flex-grow: 1; display: flex; flex-direction: column; }
        
        /* Top Header Profile bar */
        .top-bar { background: white; height: 70px; display: flex; align-items: center; justify-content: flex-end; padding: 0 40px; gap: 20px; border-bottom: 1px solid #E4DCC4; }
        .profile-info { display: flex; align-items: center; gap: 10px; font-weight: 600; color: #3E2723; font-size: 14px; }
        .profile-avatar { width: 35px; height: 35px; background: #E4DCC4; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; }
        .btn-logout { background: #B71C1C; color: white; border: none; padding: 8px 18px; border-radius: 20px; font-weight: 600; font-size: 13px; cursor: pointer; transition: 0.2s; text-decoration: none; }
        .btn-logout:hover { background: #9A1717; }
        
        /* Main Dashboard Container */
        .content-body { padding: 40px; flex-grow: 1; }
        .page-title { font-size: 26px; color: #3E2723; font-weight: 700; margin-bottom: 30px; }
        
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        
        /* Stats Dashboard Section */
        .stats-container { display: flex; gap: 24px; margin-bottom: 35px; }
        .stat-card { background: white; padding: 25px; border-radius: 14px; flex: 1; display: flex; flex-direction: column; gap: 5px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); border: 1px solid #EFEFEF; position: relative; overflow: hidden; }
        .stat-card::before { content: ''; position: absolute; left: 0; top: 0; height: 100%; width: 5px; background: #3E2723; }
        .stat-card h3 { font-size: 28px; color: #3E2723; font-weight: 700; }
        .stat-card p { font-size: 13px; color: #777; font-weight: 500; }
        
        /* Table Container Grid */
        .table-container { background: white; padding: 30px; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.02); border: 1px solid #EFEFEF; margin-bottom: 20px; }
        .btn-add-trigger { background: #B71C1C; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 14px; cursor: pointer; margin-bottom: 25px; transition: 0.2s; display: inline-flex; align-items: center; }
        .btn-add-trigger:hover { background: #9A1717; transform: translateY(-1px); }
        
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 16px; background: #FAF8F5; color: #555; font-weight: 600; font-size: 14px; border-bottom: 2px solid #EFEFEF; }
        td { padding: 16px; border-bottom: 1px solid #F5F5F5; color: #333; font-size: 14px; vertical-align: middle; }
        tr:hover td { background-color: #FCFAF6; }
        
        .product-img { width: 85px; height: 85px; object-fit: contain; background: #FAF8F5; padding: 6px; border-radius: 10px; border: 1px solid #EFEFEF; box-shadow: 0 2px 6px rgba(0,0,0,0.03); }
        .prod-name { font-weight: 600; color: #3E2723; }
        .cat-badge { background: #F4F0E6; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 500; color: #555; }
        .price-text { font-weight: 700; color: #333; }
        
        /* Actions */
        .action-links { display: flex; gap: 12px; font-weight: 600; font-size: 13px; }
        .link-edit { color: #2196F3; cursor: pointer; text-decoration: none; }
        .link-edit:hover { text-decoration: underline; }
        .link-delete { color: #B71C1C; text-decoration: none; }
        .link-delete:hover { text-decoration: underline; }
        
        /* === MODAL POPUP DESIGN === */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.4); z-index: 1000; justify-content: center; align-items: center; backdrop-filter: blur(2px); }
        .modal-overlay.active { display: flex; }
        .modal-box { background: #FEF9E7; width: 460px; border-radius: 16px; border: 3px solid #3E2723; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.15); animation: zoomIn 0.25s ease-out; }
        @keyframes zoomIn { from { transform: scale(0.95); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        
        .modal-header { background: #3E2723; padding: 18px 24px; display: flex; justify-content: space-between; align-items: center; color: white; }
        .modal-header h3 { font-size: 16px; font-weight: 600; }
        .modal-close-btn { background: none; border: none; color: white; font-size: 20px; cursor: pointer; font-weight: bold; }
        
        .modal-body { padding: 24px; display: flex; flex-direction: column; gap: 16px; }
        .form-input-group { display: flex; flex-direction: column; gap: 6px; }
        .form-input-group label { font-size: 13px; font-weight: 600; color: #3E2723; }
        .form-input-group input, .form-input-group select { width: 100%; padding: 11px 14px; border: 1px solid #CCC; border-radius: 8px; background: white; outline: none; font-size: 13px; font-weight: 500; color: #333; }
        
        .modal-footer { padding: 0 24px 24px; display: flex; gap: 12px; }
        .btn-submit-form { flex: 2; background: #B71C1C; color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 600; font-size: 14px; cursor: pointer; transition: 0.2s; }
        .btn-submit-form:hover { background: #9A1717; }
        .btn-cancel-form { flex: 1; background: white; border: 1px solid #3E2723; color: #3E2723; padding: 12px; border-radius: 8px; font-weight: 600; font-size: 14px; cursor: pointer; }
    </style>
</head>
<body>

    <div class="sidebar">
        <div class="sidebar-top">
            <h2>DaraGO Admin</h2>
            <div class="menu-item active" id="menu-produk" onclick="switchTab('produk')">📦 Kelola Produk</div>
            <div class="menu-item" id="menu-pesanan" onclick="switchTab('pesanan')">📝 Daftar Pesanan</div>
        </div>
    </div>

    <div class="main-content">
        <header class="top-bar">
            <div class="profile-info">
                <div class="profile-avatar">👩🏻‍💻</div>
                <span>Halo, Admin Dara</span>
            </div>
            <a href="../index.php?action=logout" class="btn-logout" onclick="return confirm('Apakah Anda yakin ingin keluar?')">Logout</a>
        </header>

        <main class="content-body">
            
            <div id="tab-produk" class="tab-content active">
                <h1 class="page-title">Manajemen Produk DaraGO</h1>
                
                <section class="stats-container">
                    <div class="stat-card">
                        <h3><?php echo $total_produk; ?> Pcs</h3>
                        <p>Total Produk di Katalog</p>
                    </div>
                    <div class="stat-card">
                        <h3><?php echo $total_kategori; ?> Kategori</h3>
                        <p>Kategori Produk</p>
                    </div>
                </section>

                <section class="table-container">
                    <button class="btn-add-trigger" onclick="openAddModal()">+ Kelola Produk</button>
                    
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 130px;">Image</th>
                                <th>Nama Produk</th>
                                <th>Kategori</th>
                                <th>Harga</th>
                                <th>Stok</th>
                                <th style="width: 150px;">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $query_table = mysqli_query($conn, "SELECT * FROM products ORDER BY id DESC");
                            while ($row = mysqli_fetch_assoc($query_table)) {
                            ?>
                            <tr>
                                <td><img src="../assets/<?php echo $row['gambar']; ?>" class="product-img" alt="Product"></td>
                                <td class="prod-name"><?php echo $row['nama']; ?></td>
                                <td><span class="cat-badge"><?php echo $row['kategori']; ?></span></td>
                                <td class="price-text">Rp <?php echo number_format($row['harga'], 0, ',', '.'); ?></td>
                                <td style="font-weight: 600; color: #555;"><?php echo $row['jumlah']; ?> Pcs</td>
                                <td>
                                    <div class="action-links">
                                        <span class="link-edit" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($row)); ?>)">📝 Edit</span>
                                        <a href="proses_crud.php?hapus=<?php echo $row['id']; ?>" class="link-delete" onclick="return confirm('Apakah Anda yakin ingin menghapus produk ini?')">🗑 Hapus</a>
                                    </div>
                                </td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </section>
            </div>

            <div id="tab-pesanan" class="tab-content">
                <h1 class="page-title">Daftar Pesanan Pelanggan</h1>
                
                <section class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID Order</th>
                                <th>Nama Pembeli</th>
                                <th>No. HP</th>
                                <th>Alamat Pengiriman</th>
                                <th>Detail Produk</th>
                                <th>Total Pembayaran</th>
                                <th>Status Urutan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $query_orders = mysqli_query($conn, "SELECT * FROM orders ORDER BY id DESC");
                            if (mysqli_num_rows($query_orders) == 0) {
                                echo "<tr><td colspan='7' style='text-align:center; color:#888; padding:20px;'>Belum ada pesanan masuk.</td></tr>";
                            } else {
                                while ($ord = mysqli_fetch_assoc($query_orders)) {
                                    $o_id = $ord['id'];
                            ?>
                            <tr>
                                <td style="font-weight: 700; color: #B71C1C;">#DRG-<?php echo $o_id; ?></td>
                                <td style="font-weight: 600;"><?php echo $ord['nama']; ?></td>
                                <td><?php echo $ord['no_hp']; ?></td>
                                <td style="max-width: 250px; word-wrap: break-word; font-size: 13px; color: #555;"><?php echo $ord['alamat']; ?></td>
                                <td>
                                    <ul style="list-style: none; font-size: 13px; color: #333; line-height: 1.6;">
                                        <?php
                                        $query_items = mysqli_query($conn, "SELECT * FROM order_items WHERE order_id='$o_id'");
                                        while ($it = mysqli_fetch_assoc($query_items)) {
                                            echo "<li>• " . $it['nama_produk'] . " <span style='color:#666; font-weight:600;'>(" . $it['qty'] . "x)</span></li>";
                                        }
                                        ?>
                                    </ul>
                                </td>
                                <td class="price-text" style="color: #B71C1C;">Rp <?php echo number_format($ord['total'], 0, ',', '.'); ?></td>
                                
                                <td>
                                    <form action="proses_crud.php" method="POST" style="display: inline;">
                                        <input type="hidden" name="action_update_status" value="1">
                                        <input type="hidden" name="order_id" value="<?php echo $o_id; ?>">
                                        <select name="status_baru" onchange="this.form.submit()" style="padding: 6px 12px; border-radius: 20px; border: 1px solid #CCC; font-size: 12px; font-weight: 600; background: #E8F5E9; color: #2E7D32; cursor: pointer; outline: none;">
                                            <option value="Diproses" <?php echo ($ord['status'] === 'Diproses') ? 'selected' : ''; ?>>Diproses</option>
                                            <option value="Dikirim" <?php echo ($ord['status'] === 'Dikirim') ? 'selected' : ''; ?>>Dikirim</option>
                                            <option value="Selesai" <?php echo ($ord['status'] === 'Selesai') ? 'selected' : ''; ?>>Selesai</option>
                                        </select>
                                    </form>
                                </td>
                            </tr>
                            <?php 
                                }
                            } 
                            ?>
                        </tbody>
                    </table>
                </section>
            </div>

        </main>
    </div>

    <div class="modal-overlay" id="productModal">
        <div class="modal-box">
            <div class="modal-header">
                <h3 id="modalTitle">Tambah Produk Baru</h3>
                <button class="modal-close-btn" onclick="closeModal()">×</button>
            </div>
            <form action="proses_crud.php" method="POST">
                <input type="hidden" name="id" id="formId">
                
                <div class="modal-body">
                    <div class="form-input-group">
                        <label>Nama Produk</label>
                        <input type="text" name="nama" id="formNama" placeholder="Masukkan nama produk" required>
                    </div>
                    <div class="form-input-group">
                        <label>Kategori</label>
                        <select name="kategori" id="formKategori" required>
                            <option value="Mi Kering">Mi Kering</option>
                            <option value="Mi Instan">Mi Instan</option>
                            <option value="Bihun">Bihun</option>
                            <option value="Snack">Snack</option>
                            <option value="Bumbu">Bumbu</option>
                        </select>
                    </div>
                    <div class="form-input-group">
                        <label>Harga (Rp)</label>
                        <input type="number" name="harga" id="formHarga" placeholder="Contoh: 15000" required>
                    </div>
                    <div class="form-input-group">
                        <label>Jumlah / Stok Jual (Pcs)</label>
                        <input type="number" name="jumlah" id="formJumlah" placeholder="Contoh: 20" required>
                    </div>
                    <div class="form-input-group">
                        <label>File Gambar Produk (Folder assets)</label>
                        <input type="text" name="gambar" id="formGambar" placeholder="Contoh: urai.png" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="simpan" class="btn-submit-form">Simpan Perubahan</button>
                    <button type="button" class="btn-cancel-form" onclick="closeModal()">Batal</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const modalTitle = document.getElementById('modalTitle');
        const formId = document.getElementById('formId');
        const formNama = document.getElementById('formNama');
        const formKategori = document.getElementById('formKategori');
        const formHarga = document.getElementById('formHarga');
        const formJumlah = document.getElementById('formJumlah');
        const formGambar = document.getElementById('formGambar');

        function switchTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
            document.querySelectorAll('.menu-item').forEach(el => el.classList.remove('active'));
            
            document.getElementById('tab-' + tabName).classList.add('active');
            document.getElementById('menu-' + tabName).classList.add('active');
        }

        function openAddModal() {
            modalTitle.innerText = "Tambah Produk Baru";
            formId.value = "";
            formNama.value = "";
            formKategori.value = "Mi Kering";
            formHarga.value = "";
            formJumlah.value = "";
            formGambar.value = "";
            document.getElementById('productModal').classList.add('active');
        }

        function openEditModal(data) {
            modalTitle.innerText = "Edit Produk: " + data.nama;
            formId.value = data.id;
            formNama.value = data.nama;
            formKategori.value = data.kategori;
            formHarga.value = data.harga;
            formJumlah.value = data.jumlah;
            formGambar.value = data.gambar;
            document.getElementById('productModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('productModal').classList.remove('active');
        }

        document.addEventListener("DOMContentLoaded", () => {
            const urlParams = new URLSearchParams(window.location.search);
            const currentTab = urlParams.get('tab') || 'produk';
            switchTab(currentTab);
        });
    </script>
</body>
</html>