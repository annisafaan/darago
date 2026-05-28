<?php
// ==========================================
// 1. KONEKSI & AUTENTIKASI DATABASE (Paling Atas)
// ==========================================
session_start();

// Fitur deteksi logout internal
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}

$host = "localhost";
$user = "root";      
$pass = "";          
$db   = "darago_db"; 

$conn = mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

$login_error = "";
$register_msg = "";
$checkout_success = false;
$initial_view = "login"; // Default halaman awal

// --- LOGIKA LOGIN USER & ADMIN ---
if (isset($_POST['action_login'])) {
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];

    // Cek Role Admin Khusus
    if ($email === 'admin@darago.com') {
        $_SESSION['role'] = 'admin';
        header("Location: admin/admin_dashboard.php");
        exit();
    }

    // Cek User Biasa di Tabel 'users'
    $query_user = mysqli_query($conn, "SELECT * FROM users WHERE email='$email'");
    if (mysqli_num_rows($query_user) > 0) {
        $user_data = mysqli_fetch_assoc($query_user);
        
        // Verifikasi password bcrypt sesuai database
        if (password_verify($password, $user_data['password'])) {
            $_SESSION['role'] = 'user';
            $_SESSION['email'] = $user_data['email'];
            $_SESSION['nama'] = $user_data['nama'];
            $initial_view = "customer"; // Pindah ke beranda belanja
        } else {
            $login_error = "Kata sandi yang Anda masukkan salah!";
        }
    } else {
        $login_error = "Email tidak terdaftar! Silakan Buat Akun terlebih dahulu.";
    }
}

// --- LOGIKA REGISTER/BUAT AKUN BARU ---
if (isset($_POST['action_register'])) {
    $nama = mysqli_real_escape_string($conn, $_POST['nama']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password_raw = $_POST['password'];
    $dd = mysqli_real_escape_string($conn, $_POST['dd']);
    $mm = mysqli_real_escape_string($conn, $_POST['mm']);
    $yyyy = mysqli_real_escape_string($conn, $_POST['yyyy']);
    $tanggal_lahir = "$yyyy-$mm-$dd";

    // Cek Duplikasi Email
    $cek_email = mysqli_query($conn, "SELECT * FROM users WHERE email='$email'");
    if (mysqli_num_rows($cek_email) > 0) {
        $login_error = "Pendaftaran gagal! Email sudah digunakan.";
    } else {
        $password_hashed = password_hash($password_raw, PASSWORD_DEFAULT);
        $query_reg = "INSERT INTO users (nama, email, password, role, tanggal_lahir) VALUES ('$nama', '$email', '$password_hashed', 'user', '$tanggal_lahir')";
        
        if (mysqli_query($conn, $query_reg)) {
            $register_msg = "Akun berhasil dibuat! Silakan masuk menggunakan email & password baru.";
        } else {
            $login_error = "Terjadi kesalahan sistem saat mendaftar.";
        }
    }
}

// --- LOGIKA PROSES SIMPAN CHECKOUT KE DATABASE ---
if (isset($_POST['action_checkout']) && isset($_SESSION['email'])) {
    $nama_penerima = mysqli_real_escape_string($conn, $_POST['checkout_nama']);
    $no_hp = mysqli_real_escape_string($conn, $_POST['checkout_no_hp']);
    $alamat = mysqli_real_escape_string($conn, $_POST['checkout_alamat']);
    $items_json = $_POST['checkout_items_json'];
    
    $decoded_items = json_decode($items_json, true);
    
    if (!empty($decoded_items)) {
        $subtotal_items = 0;
        foreach ($decoded_items as $item) {
            $subtotal_items += ($item['price'] * $item['qty']);
        }
        $total_pembayaran = $subtotal_items + 15000; // Ditambah biaya ongkir DaraGO Kilat Rp15.000
        $user_email = $_SESSION['email'];
        $tanggal_sekarang = date('Y-m-d H:i:s');
        
        // 1. Simpan ke tabel 'orders'
        $query_order = "INSERT INTO orders (nama, alamat, no_hp, pembayaran, total, tanggal, user_email, status) 
                        VALUES ('$nama_penerima', '$alamat', '$no_hp', 'DaraGO Kilat', '$total_pembayaran', '$tanggal_sekarang', '$user_email', 'Diproses')";
        
        if (mysqli_query($conn, $query_order)) {
            $order_id = mysqli_insert_id($conn);
            
            // 2. Simpan setiap item ke tabel 'order_items'
            foreach ($decoded_items as $item) {
                $nama_produk = mysqli_real_escape_string($conn, $item['name']);
                $harga = (int)$item['price'];
                $qty = (int)$item['qty'];
                $subtotal = $harga * $qty;
                
                mysqli_query($conn, "INSERT INTO order_items (order_id, nama_produk, harga, qty, subtotal) 
                                     VALUES ('$order_id', '$nama_produk', '$harga', '$qty', '$subtotal')");
            }
            $checkout_success = true;
            $initial_view = "customer"; 
        }
    }
}

// --- AMBIL RIWAYAT PESANAN & ALAMAT SEBELUMNYA SECARA DINAMIS ---
$user_orders = [];
$last_address = null;

if (isset($_SESSION['email'])) {
    $current_user_email = $_SESSION['email'];
    
    // Tarik data riwayat belanja untuk "Pesanan Saya"
    $query_history = mysqli_query($conn, "SELECT * FROM orders WHERE user_email='$current_user_email' ORDER BY id DESC");
    while ($order_row = mysqli_fetch_assoc($query_history)) {
        $current_order_id = $order_row['id'];
        
        $query_items_history = mysqli_query($conn, "SELECT * FROM order_items WHERE order_id='$current_order_id'");
        $items_list = [];
        while ($item_row = mysqli_fetch_assoc($query_items_history)) {
            $items_list[] = $item_row;
        }
        $order_row['items_details'] = $items_list;
        $user_orders[] = $order_row;
    }
    
    // Ambil data alamat terakhir digunakan untuk "Daftar Alamat"
    $query_address_last = mysqli_query($conn, "SELECT nama, no_hp, alamat FROM orders WHERE user_email='$current_user_email' ORDER BY id DESC LIMIT 1");
    if (mysqli_num_rows($query_address_last) > 0) {
        $last_address = mysqli_fetch_assoc($query_address_last);
    }
}

// === MENGAMBIL DATA PRODUK DARI DATABASE ===
$products_array = [];
$query_prod = "SELECT * FROM products";
$result_prod = mysqli_query($conn, $query_prod);

if ($result_prod && mysqli_num_rows($result_prod) > 0) {
    while($row = mysqli_fetch_assoc($result_prod)) {
        $products_array[] = [
            'id' => (int)$row['id'],
            'cat' => $row['kategori'],
            'name' => $row['nama'],
            'price' => (int)$row['harga'],
            'jumlah' => (int)$row['jumlah'], 
            'img' => 'assets/' . $row['gambar']
        ];
    }
}
$products_json = json_encode($products_array);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DaraGO - Belanja Mi Burung Dara</title>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        body { width: 100vw; height: 100vh; overflow: hidden; background-color: #FEF9E7; }

        /* === SISTEM HALAMAN === */
        .view { position: absolute; top: 0; left: 0; width: 100vw; height: 100vh; display: none; z-index: 1; overflow-x: hidden; overflow-y: auto; }
        .view.active { display: flex; z-index: 10; }

        #customer-wrapper .view { padding-top: 80px; }

        /* === 1. HALAMAN LOGIN === */
        #login-view.active { display: flex; }
        .left-panel { background-color: #FEF9E7; width: 66.67%; height: 100%; display: flex; flex-direction: column; justify-content: center; align-items: center; position: relative; }
        .logo-top-left { position: absolute; top: 40px; left: 40px; height: 60px; }
        .center-content { text-align: center; }
        .center-content h1 { font-family: 'Merriweather', serif; color: #3E2723; font-size: 32px; margin: 25px 0; }
        .center-content h1 span { color: #B71C1C; }
        
        .right-panel { background-color: #FDB913; width: 33.33%; height: 100%; display: flex; flex-direction: column; justify-content: center; align-items: center; position: relative; }
        .pattern-bg { position: absolute; bottom: 0; left: 0; width: 100%; height: 200px; background-image: url('assets/bg-pattern.png'); background-size: cover; opacity: 0.3; z-index: 1; }
        .login-form { width: 75%; max-width: 350px; z-index: 2; display: flex; flex-direction: column; gap: 15px; }
        .input-group { background: white; border-radius: 8px; display: flex; align-items: center; padding: 0 15px; height: 50px; }
        .input-group input { border: none; outline: none; width: 100%; margin-left: 10px; font-size: 14px; }
        .btn-masuk { background-color: #B71C1C; color: white; border: none; border-radius: 8px; height: 45px; font-weight: 600; cursor: pointer; font-size: 15px; width: 100%; }
        .btn-buat-akun { background-color: rgba(255, 255, 255, 0.9); color: #3E2723; border: none; border-radius: 8px; height: 45px; font-weight: 600; cursor: pointer; font-size: 15px; width: 100%; }

        /* === NOTIFIKASI ERROR / SUKSES === */
        .alert-box { background: #FFCDD2; color: #B71C1C; padding: 12px; border-radius: 8px; font-size: 13px; font-weight: 500; text-align: center; border: 1px solid #EF9A9A; }
        .success-box { background: #C8E6C9; color: #2E7D32; padding: 12px; border-radius: 8px; font-size: 13px; font-weight: 500; text-align: center; border: 1px solid #A5D6A7; }

        /* === 2. POP-UP REGISTER === */
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background-color: rgba(0, 0, 0, 0.6); display: none; justify-content: center; align-items: center; z-index: 999; }
        .modal-overlay.active { display: flex; }
        .modal-content { background: white; border-radius: 15px; padding: 40px; width: 450px; position: relative; }
        .modal-content h2 { font-family: 'Merriweather', serif; text-align: center; color: #3E2723; margin-bottom: 20px; }
        .close-btn { position: absolute; top: 15px; right: 20px; font-size: 20px; cursor: pointer; font-weight: bold; }
        .register-form { display: flex; flex-direction: column; gap: 15px; width: 100%; }
        .register-form input { border: 2px solid #B71C1C; border-radius: 8px; padding: 12px; outline: none; width: 100%; font-size: 14px; }
        .dob-group { display: flex; gap: 10px; width: 100%; }
        .dob-group input { flex: 1 1 0; min-width: 0; text-align: center; padding: 12px 5px; }
        .btn-daftar { background-color: #FDB913; color: #3E2723; border: none; border-radius: 8px; height: 50px; font-weight: 600; cursor: pointer; margin-top: 10px; font-size: 15px; }

        /* === 3. HALAMAN LOADING TRANSITION === */
        #loading-view { background-color: #FEF9E7; width: 100vw; height: 100vh; }
        #loading-view.active { display: flex !important; justify-content: center; align-items: center; z-index: 9999; }
        .pulsing-logo { height: 120px; width: auto; max-width: 140px; object-fit: contain; animation: pulse 0.8s infinite alternate ease-in-out; }
        @keyframes pulse { 0% { transform: scale(0.95); opacity: 0.9; } 100% { transform: scale(1.1); opacity: 1; } }

        /* === HEADER GLOBAL CUSTOMER === */
        .app-header { background: #FEF9E7; display: flex; align-items: center; justify-content: space-between; padding: 15px 40px; position: absolute; top: 0; left: 0; width: 100vw; z-index: 100; border-bottom: 1px solid #E4DCC4;}
        .header-logo { display: flex; align-items: center; gap: 8px; cursor: pointer;}
        
        .search-bar { display: flex; flex: 1; max-width: 450px; margin: 0 auto; border: 1px solid #ccc; border-radius: 25px; overflow: hidden; background: white; height: 38px;}
        .search-bar input { flex: 1; border: none; padding: 0 20px; outline: none; background: transparent; font-size: 13px;}
        .search-bar button { background: transparent; color: #666; border: none; padding: 0 15px; cursor: pointer; font-size: 16px; }
        
        .header-actions { display: flex; align-items: center; gap: 20px; }
        .profile-icon { font-size: 20px; cursor: pointer; color: #3E2723;}
        .cart-icon-btn { position: relative; font-size: 22px; cursor: pointer; background: none; border: none; color: #3E2723;}
        .cart-badge { position: absolute; top: -5px; right: -10px; background: #B71C1C; color: white; font-size: 10px; font-weight: bold; padding: 2px 6px; border-radius: 10px; }

        /* === 4. HALAMAN BERANDA === */
        #beranda-view { display: none; flex-direction: column; background-color: #FEF9E7; }
        #beranda-view.active { display: flex; }
        .hero-section { position: relative; width: 100%; height: 380px; overflow: hidden; flex-shrink: 0; background-color: #3E2723; display: flex; align-items: center;} 
        .hero-bg-img { position: absolute; right: 0; top: 0; height: 100%; width: 65%; object-fit: cover; }
        .hero-gradient { position: absolute; left: 0; top: 0; width: 100%; height: 100%; background: linear-gradient(to right, #3E2723 35%, transparent 100%); z-index: 1;}
        .hero-content { position: relative; z-index: 2; padding: 0 60px; color: white; max-width: 50%; }
        .hero-content h1 { font-family: 'Merriweather', serif; font-size: 42px; line-height: 1.2; margin-bottom: 10px;}
        .hero-content p { font-size: 16px; margin-bottom: 25px; color: #E4E1D9;}
        .btn-hero { background: #FDB913; color: #3E2723; font-weight: 700; border: none; padding: 12px 30px; border-radius: 25px; font-size: 15px; cursor: pointer; transition: 0.2s;}
        
        .section-title { text-align: center; font-family: 'Merriweather', serif; color: #3E2723; font-size: 24px; margin: 40px 0 20px; }
        .category-grid { display: flex; justify-content: center; flex-wrap: wrap; gap: 20px; margin-bottom: 40px; padding: 0 40px;}
        .category-card { background: white; border-radius: 16px; padding: 15px; width: 160px; text-align: center; box-shadow: 0 4px 15px rgba(0,0,0,0.03); cursor: pointer; transition: 0.2s; border: 1px solid #EFEFEF;}
        .category-card:hover { transform: translateY(-5px); border-color: #FDB913;}
        .category-card img { height: 80px; width: 100%; object-fit: contain; margin-bottom: 10px;}
        .category-card span { display: block; font-weight: 600; color: #3E2723; font-size: 13px;}

        .filter-wrapper { display: flex; justify-content: space-between; align-items: center; padding: 0 40px; margin-bottom: 20px; }
        .sort-dropdown { padding: 8px 15px; border: 1px solid #ddd; border-radius: 8px; font-size: 13px; color: #333; outline: none; cursor: pointer; background-color: white; }

        .product-grid { display: grid; grid-template-columns: repeat(5, 1fr); gap: 20px; padding: 0 40px 40px; flex-shrink: 0;}
        .product-card { background: white; border-radius: 16px; padding: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); display: flex; flex-direction: column; border: 1px solid #EFEFEF; }
        .product-card img { width: 100%; height: 130px; object-fit: contain; margin-bottom: 15px; border-radius: 8px;}
        .product-card h3 { font-size: 14px; color: #3E2723; margin-bottom: 5px; line-height: 1.3; font-weight: 600; flex-grow: 1; }
        .product-card .price { color: #B71C1C; font-weight: 700; font-size: 15px; margin-bottom: 5px; }
        
        .qty-controls { display: flex; border: 1px solid #EFEFEF; border-radius: 6px; overflow: hidden; margin-bottom: 15px; height: 32px; }
        .qty-btn { background: #f9f9f9; border: none; width: 30px; cursor: pointer; font-weight: bold; color: #555; }
        .qty-input { flex: 1; border: none; border-left: 1px solid #EFEFEF; border-right: 1px solid #EFEFEF; text-align: center; font-weight: 600; outline: none; width: 100%; color: #333; font-size: 13px; }
        
        .card-actions { display: flex; gap: 8px; flex-direction: column;}
        .btn-cart-outline { width: 100%; border: 1px solid #3E2723; color: #3E2723; background: white; border-radius: 20px; padding: 8px 0; font-size: 13px; font-weight: 600; cursor: pointer; }
        .btn-pesan-solid { width: 100%; background: #B71C1C; color: white; border: none; border-radius: 20px; padding: 8px 0; font-size: 13px; font-weight: 600; cursor: pointer; text-align: center; }

        .trust-section { display: flex; justify-content: center; gap: 80px; padding: 40px; border-top: 1px solid #EFEFEF; margin-bottom: 20px;}
        .trust-item { text-align: center; color: #3E2723; }
        .trust-icon { background: #7C1919; color: white; width: 60px; height: 60px; border-radius: 50%; display: flex; justify-content: center; align-items: center; font-size: 24px; margin: 0 auto 15px;}
        .trust-item span { font-weight: 600; font-size: 14px;}

        /* === 5. HALAMAN KERANJANG === */
        #cart-view { display: none; flex-direction: column; background-color: #FEF9E7; }
        #cart-view.active { display: flex; }
        .cart-layout { display: flex; gap: 30px; padding: 40px; align-items: flex-start;}
        .cart-main { flex: 2; }
        .cart-title { font-family: 'Merriweather', serif; color: #3E2723; font-size: 28px; margin-bottom: 20px; }
        .cart-box { background: white; border-radius: 15px; padding: 20px; box-shadow: 0 5px 15px rgba(0,0,0,0.02); border: 1px solid #EFEFEF;}
        .cart-table { width: 100%; border-collapse: collapse; }
        .cart-table th { text-align: left; padding-bottom: 15px; border-bottom: 2px solid #f0f0f0; color: #333; font-weight: 600; font-size: 14px;}
        .cart-table td { padding: 15px 0; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
        
        /* REVISI HALAMAN KERANJANG: Menambahkan rincian hitungan biaya transparan */
        .cart-sidebar { flex: 1; background: white; border-radius: 15px; padding: 25px; box-shadow: 0 5px 15px rgba(0,0,0,0.02); border: 1px solid #EFEFEF; }
        .summary-row { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 14px; color: #555;}
        .summary-total { display: flex; justify-content: space-between; padding-top: 15px; border-top: 2px dashed #eee; font-weight: 700; font-size: 18px; color: #3E2723;}

        .btn-lanjut-checkout { width: 100%; background: #B71C1C; color: white; border: none; border-radius: 50px; padding: 15px; font-weight: 600; font-size: 16px; margin-top: 25px; cursor: pointer; }

        /* === 6. HALAMAN CHECKOUT === */
        #checkout-view { display: none; flex-direction: column; background-color: #FEF9E7; }
        #checkout-view.active { display: flex; }
        .checkout-header-actions { padding: 20px 40px 0; }
        .btn-back { background: white; border: 1px solid #ddd; padding: 8px 15px; border-radius: 20px; cursor: pointer; font-weight: 600; color: #555; }
        .checkout-layout { display: flex; gap: 30px; padding: 20px 40px 40px; align-items: flex-start;}
        .checkout-form-box { flex: 1.5; background: white; border-radius: 15px; padding: 30px; box-shadow: 0 5px 15px rgba(0,0,0,0.02); border: 1px solid #EFEFEF;}
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 5px; color: #333;}
        .form-group input, .form-group textarea { width: 100%; border: 1px solid #ddd; border-radius: 8px; padding: 12px; outline: none; font-size: 14px; }
        .delivery-options { display: flex; flex-direction: column; gap: 10px; margin-top: 10px;}
        .delivery-card { border: 1px solid #ddd; border-radius: 8px; padding: 15px; display: flex; align-items: center; gap: 15px; }
        .delivery-card.active { border-color: #FDB913; background-color: #FFF9E6; }
        .checkout-summary-box { flex: 1; background: white; border-radius: 15px; padding: 30px; box-shadow: 0 5px 15px rgba(0,0,0,0.02); border: 1px solid #EFEFEF;}
        .checkout-summary-title { font-size: 16px; font-weight: 700; margin-bottom: 15px; border-bottom: 1px solid #eee; padding-bottom: 10px;}
        .checkout-item { display: flex; justify-content: space-between; margin-bottom: 10px; font-size: 13px;}
        .btn-bayar { width: 100%; background: #B71C1C; color: white; border: none; border-radius: 50px; padding: 15px; font-weight: 700; font-size: 16px; cursor: pointer; text-align: center; }

        /* === 7. SIDE DRAWER PROFIL === */
        .drawer-overlay { position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0, 0, 0, 0.5); z-index: 1000; opacity: 0; visibility: hidden; transition: 0.3s ease; }
        .drawer-overlay.active { opacity: 1; visibility: visible; }
        .profile-drawer { position: fixed; top: 0; right: -33.33%; width: 33.33%; height: 100vh; background-color: #FEF9E7; z-index: 1001; transition: 0.3s ease-out; box-shadow: -5px 0 15px rgba(0,0,0,0.1); display: flex; flex-direction: column; padding: 30px 25px; }
        .profile-drawer.active { right: 0; }
        .drawer-header { display: flex; align-items: center; gap: 20px; margin-bottom: 30px; border-bottom: 1px solid #E4DCC4; padding-bottom: 20px;}
        .drawer-avatar { width: 70px; height: 70px; background-color: #B71C1C; border-radius: 50%; display: flex; justify-content: center; align-items: center; font-size: 30px; color: white; }
        .drawer-user-info h3 { color: #3E2723; font-size: 18px; margin-bottom: 5px; font-weight: 700; }
        .drawer-close { position: absolute; top: 20px; right: 20px; font-size: 24px; cursor: pointer; color: #3E2723; background: none; border: none;}
        .drawer-menu { display: flex; flex-direction: column; gap: 15px; flex-grow: 1; overflow-y: auto; padding-right: 5px; }
        .drawer-menu-item { display: flex; flex-direction: column; align-items: flex-start; gap: 5px; padding: 15px; background: white; border-radius: 12px; border: 1px solid #EFEFEF; color: #3E2723; }
        .btn-logout-client { background: transparent; color: #B71C1C; border: 2px solid #B71C1C; border-radius: 50px; padding: 12px; font-weight: 600; font-size: 14px; cursor: pointer; text-align: center; margin-top: 15px;}
    </style>
</head>
<body>

    <div id="login-view" class="view <?php echo ($initial_view === 'login') ? 'active' : ''; ?>">
        <div class="left-panel">
            <img src="assets/logo-burung-dara.png" alt="Logo Burung Dara" class="logo-top-left">
            <div class="center-content">
                <img src="assets/logo-darago.png" alt="Tas DaraGO" height="240">
                <h1>Belanja Mi Burung Dara<br><span>Jadi Mudah</span></h1>
                <img src="assets/keunggulan.png" alt="Keunggulan" height="90" style="margin-top: 10px;">
            </div>
        </div>
        <div class="right-panel">
            <div class="pattern-bg"></div>
            <img src="assets/teks-darago.png" alt="DaraGO" height="50" style="margin-bottom: 30px; z-index: 2;">
            
            <form id="form-login-real" method="POST" action="" class="login-form">
                <input type="hidden" name="action_login" value="1">
                
                <?php if(!empty($login_error)) { echo "<div class='alert-box'>$login_error</div>"; } ?>
                <?php if(!empty($register_msg)) { echo "<div class='success-box'>$register_msg</div>"; } ?>

                <div class="input-group"><span>✉</span><input type="email" name="email" id="login-email" placeholder="Email" required></div>
                <div class="input-group"><span>🔑</span><input type="password" name="password" placeholder="Masukkan kata sandi" required></div>
                <button type="submit" class="btn-masuk">Masuk</button>
                <div style="text-align: center; color: #5D4037; font-size: 14px;">atau</div>
                <button type="button" class="btn-buat-akun" id="btn-munculkan-register">Buat Akun</button>
            </form>
        </div>
    </div>

    <div class="modal-overlay" id="register-modal">
        <div class="modal-content">
            <span class="close-btn" id="btn-tutup-register">X</span>
            <h2>Buat Akun</h2>
            <form id="form-register-real" method="POST" action="" class="register-form">
                <input type="hidden" name="action_register" value="1">
                <input type="text" name="nama" placeholder="Nama Lengkap" required>
                <input type="email" name="email" placeholder="Alamat Email Valid" required>
                <input type="password" name="password" placeholder="Buat Kata Sandi Baru" required>
                <label style="font-size: 12px; margin-bottom: -10px; font-weight: bold; color: #3E2723;">Tanggal Lahir</label>
                <div class="dob-group">
                    <input type="text" name="dd" placeholder="DD" maxlength="2" required>
                    <input type="text" name="mm" placeholder="MM" maxlength="2" required>
                    <input type="text" name="yyyy" placeholder="YYYY" maxlength="4" required>
                </div>
                <button type="submit" class="btn-daftar">Daftar Akun Baru</button>
            </form>
        </div>
    </div>

    <div id="loading-view" class="view">
        <img src="assets/logo-darago.png" alt="Loading..." class="pulsing-logo">
    </div>

    <div id="customer-wrapper" style="display: <?php echo ($initial_view === 'customer') ? 'flex' : 'none'; ?>; flex-direction: column; width: 100%; height: 100%;">
        <header class="app-header" id="global-header">
            <div class="header-logo" onclick="goToBeranda()">
                <img src="assets/logo-darago.png" alt="Logo" class="tas" style="height: 30px;">
            </div>
            
            <div class="search-bar">
                <button type="button" id="search-btn">🔍</button>
                <input type="text" id="search-input" placeholder="Cari mi kesukaanmu...">
            </div>
            
            <div class="header-actions">
                <div class="profile-icon">👤</div>
                <button class="cart-icon-btn" onclick="goToCart()">🛒<span class="cart-badge" id="cart-badge-count">0</span></button>
            </div>
        </header>

        <div id="beranda-view" class="view <?php echo ($initial_view === 'customer') ? 'active' : ''; ?>">
            <div class="hero-section">
                <img src="assets/inul-header.png" alt="Hero Background" class="hero-bg-img">
                <div class="hero-gradient"></div>
                <div class="hero-content">
                    <h1>Dapur Dara<br>Di Rumah Anda</h1>
                    <p>Pesan mi favorit langsung sampai!</p>
                    <button class="btn-hero" onclick="document.getElementById('product-container').scrollIntoView({behavior: 'smooth'})">Belanja Sekarang</button>
                </div>
            </div>
            
            <h2 class="section-title">Kategori Utama</h2>
            <div class="category-grid">
                <div class="category-card" onclick="filterBeranda('Semua')"><img src="assets/semuaproduk.png"><span>Semua Produk</span></div>
                <div class="category-card" onclick="filterBeranda('Mi Kering')"><img src="assets/mi kering.png"><span>Mi Kering</span></div>
                <div class="category-card" onclick="filterBeranda('Mi Instan')"><img src="assets/mi instan.png"><span>Mi Instan</span></div>
                <div class="category-card" onclick="filterBeranda('Bihun')"><img src="assets/bihun.png"><span>Bihun & Soun</span></div>
                <div class="category-card" onclick="filterBeranda('Bumbu')"><img src="assets/bumbu.png"><span>Bumbu</span></div>
                <div class="category-card" onclick="filterBeranda('Snack')"><img src="assets/snack.png"><span>Snack</span></div>
            </div>

            <div class="filter-wrapper">
                <h2 class="section-title" id="katalog-title" style="margin: 0;">Semua Produk</h2>
                <select class="sort-dropdown" id="sort-select">
                    <option value="default">Urutkan: Relevansi</option>
                    <option value="termurah">Harga: Termurah</option>
                    <option value="tertinggi">Harga: Tertinggi</option>
                </select>
            </div>

            <div class="product-grid" id="product-container"></div>
            <div id="beranda-footer-container"></div>
        </div>

        <div id="cart-view" class="view">
            <div class="cart-layout">
                <div class="cart-main">
                    <h1 class="cart-title">Keranjang Belanja</h1>
                    <div class="cart-box">
                        <table class="cart-table">
                            <thead><tr><th style="width: 40px;"><input type="checkbox" id="check-all" onchange="toggleAllCartItems(this.checked)"></th><th>Produk</th><th>Harga</th><th>Jumlah</th><th>Total</th><th></th></tr></thead>
                            <tbody id="cart-table-body"></tbody>
                        </table>
                    </div>
                </div>
                
                <div class="cart-sidebar">
                    <div class="summary-row"><span>Subtotal Produk</span><span id="cart-subtotal">Rp 0</span></div>
                    <div class="summary-row" id="cart-ongkir-row"><span>Ongkos Kirim</span><span id="cart-ongkir-text">Rp 15.000</span></div>
                    <div class="summary-total" id="cart-total-wrapper"><span>Total Belanja</span><span id="cart-total">Rp 0</span></div>
                    <button class="btn-lanjut-checkout" onclick="proceedToCheckoutFromCart()">Lanjut ke Checkout ></button>
                </div>
            </div>
        </div>

        <div id="checkout-view" class="view">
            <div class="checkout-header-actions"><button class="btn-back" onclick="goToCart()">❮ Back to cart</button></div>
            
            <form id="form-checkout-real" method="POST" action="" class="checkout-layout">
                <input type="hidden" name="action_checkout" value="1">
                <input type="hidden" name="checkout_items_json" id="checkout_items_json">
                
                <div class="checkout-form-box">
                    <h2>Selesaikan Pesanan</h2>
                    
                    <?php if ($last_address): ?>
                        <div style="background: #FFF9E6; padding: 12px; border-radius: 8px; margin-bottom: 20px; border: 1px dashed #FDB913; font-size: 13px;">
                            <p style="font-weight: 600; color: #3E2723; margin-bottom: 5px;">📍 Pakai alamat penerimaan sebelumnya?</p>
                            <p style="color: #666; margin-bottom: 8px; font-style: italic;">
                                <?php echo $last_address['nama']; ?> (<?php echo $last_address['no_hp']; ?>) - <?php echo $last_address['alamat']; ?>
                            </p>
                            <button type="button" onclick="isiAlamatOtomatis('<?php echo htmlspecialchars($last_address['nama'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($last_address['no_hp'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($last_address['alamat'], ENT_QUOTES); ?>')" style="background: #3E2723; color: white; border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; cursor: pointer; font-weight: 500;">Gunakan Alamat Ini</button>
                        </div>
                    <?php endif; ?>

                    <div class="form-group"><label>Nama Lengkap</label><input type="text" name="checkout_nama" id="input_nama" placeholder="Nama Penerima" required></div>
                    <div class="form-group"><label>Nomor HP</label><input type="text" name="checkout_no_hp" id="input_no_hp" placeholder="Nomor HP" required></div>
                    <div class="form-group"><label>Alamat Lengkap</label><textarea name="checkout_alamat" id="input_alamat" rows="3" placeholder="Alamat pengiriman lengkap..." required></textarea></div>
                    <div class="delivery-options">
                        <label class="delivery-card active"><input type="radio" name="delivery" checked><div class="delivery-info"><span class="delivery-name">🚚 DaraGO Kilat (1-2 hari)</span><span class="delivery-price">Rp 15.000</span></div></label>
                    </div>
                </div>
                
                <div class="checkout-summary-box">
                    <div class="checkout-summary-title">Ringkasan Pesanan</div>
                    <div class="checkout-item-list" id="checkout-item-list" style="margin-bottom: 15px;"></div>
                    
                    <div style="display:flex; justify-content:space-between; margin-bottom:10px; font-size:14px; color:#555;"><span>Subtotal Produk</span><span id="checkout-subtotal">Rp 0</span></div>
                    <div style="display:flex; justify-content:space-between; margin-bottom:15px; font-size:14px; color:#555;"><span>Ongkos Kirim</span><span>Rp 15.000</span></div>
                    
                    <div style="display:flex; justify-content:space-between; margin-bottom:20px; font-weight:700; font-size:16px; border-top: 2px dashed #eee; padding-top:15px;"><span>Total Pembayaran</span><span id="checkout-grandtotal">Rp 0</span></div>
                    <button type="submit" class="btn-bayar">Bayar Sekarang</button>
                </div>
            </form>
        </div>
    </div>

    <div class="drawer-overlay" id="drawer-overlay"></div>
    <div class="profile-drawer" id="profile-drawer">
        <button class="drawer-close" id="btn-tutup-drawer">✖</button>
        <div class="drawer-header">
            <div class="drawer-avatar">👩_💻</div>
            <div class="drawer-user-info">
                <h3><?php echo isset($_SESSION['nama']) ? $_SESSION['nama'] : 'Nama Pengguna'; ?></h3>
                <p><?php echo isset($_SESSION['email']) ? $_SESSION['email'] : 'email@example.com'; ?></p>
            </div>
        </div>
        
        <div class="drawer-menu">
            <div class="drawer-menu-item">
                <div style="font-weight: 700; font-size: 14px; margin-bottom: 8px; color: #3E2723;">📦 Pesanan Saya</div>
                <div style="width: 100%; display: flex; flex-direction: column; gap: 8px; max-height: 200px; overflow-y: auto;">
                    <?php if (empty($user_orders)): ?>
                        <p style="font-size: 12px; color: #888; font-style: italic;">Belum ada riwayat pesanan.</p>
                    <?php else: ?>
                        <?php foreach ($user_orders as $ord): ?>
                            <div style="background: #FAF6ED; padding: 8px; border-radius: 8px; border: 1px solid #E4DCC4; font-size: 11px;">
                                <div style="display:flex; justify-content:space-between; font-weight:600; margin-bottom: 2px;">
                                    <span>#DRG-<?php echo $ord['id']; ?></span>
                                    <span style="color: #2E7D32; background: #E8F5E9; padding: 1px 6px; border-radius: 10px; font-size: 10px;"><?php echo $ord['status']; ?></span>
                                </div>
                                <div style="color: #666; margin-bottom: 4px;"><?php echo date('d M Y', strtotime($ord['tanggal'])); ?></div>
                                <div style="border-top: 1px dashed #DDD; padding-top: 4px; color: #444;">
                                    <?php foreach ($ord['items_details'] as $it): ?>
                                        <div>• <?php echo $it['nama_produk']; ?> (<?php echo $it['qty']; ?>x)</div>
                                    <?php endforeach; ?>
                                </div>
                                <div style="text-align: right; font-weight: 700; margin-top: 4px; color: #B71C1C;">Total: Rp <?php echo number_format($ord['total'], 0, ',', '.'); ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="drawer-menu-item">
                <div style="font-weight: 700; font-size: 14px; margin-bottom: 4px; color: #3E2723;">📍 Daftar Alamat</div>
                <?php if ($last_address): ?>
                    <p style="font-size: 12px; font-weight: 600; color: #3E2723;"><?php echo $last_address['nama']; ?> (<?php echo $last_address['no_hp']; ?>)</p>
                    <p style="font-size: 11px; color: #666;"><?php echo $last_address['alamat']; ?></p>
                <?php else: ?>
                    <p style="font-size: 12px; color: #888; font-style: italic;">Belum ada alamat tersimpan.</p>
                <?php endif; ?>
            </div>
        </div>
        
        <a href="?action=logout" class="btn-logout-client" style="text-decoration:none;">Keluar</a>
    </div>

    <script>
        const products = <?php echo $products_json; ?>;
        const current_user_email = '<?php echo isset($_SESSION['email']) ? $_SESSION['email'] : ""; ?>';
        let cartItems = [];
        let itemsToCheckout = [];
        let currentCategory = 'Semua';
        let searchQuery = '';
        let currentSort = 'default';

        <?php if ($checkout_success): ?>
            window.addEventListener('load', () => {
                alert('Pesanan Berhasil Disimpan ke Database!');
            });
        <?php endif; ?>

        function formatRupiah(angka) {
            return 'Rp ' + angka.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }

        function isiAlamatOtomatis(nama, no_hp, alamat) {
            document.getElementById('input_nama').value = nama;
            document.getElementById('input_no_hp').value = no_hp;
            document.getElementById('input_alamat').value = alamat;
        }

        function saveCartToStorage() {
            if (current_user_email) {
                localStorage.setItem('cart_' + current_user_email, JSON.stringify(cartItems));
            }
        }

        function loadCartFromStorage() {
            if (current_user_email) {
                const savedCart = localStorage.getItem('cart_' + current_user_email);
                if (savedCart) {
                    cartItems = JSON.parse(savedCart);
                } else {
                    cartItems = [];
                }
            }
            updateCartBadge();
        }

        function updateCartBadge() {
            const badge = document.getElementById('cart-badge-count');
            if (badge) {
                badge.textContent = cartItems.length;
            }
        }

        // Intersepsi Form Login dengan Efek Animasi Loader
        document.getElementById('form-login-real').addEventListener('submit', function(e) {
            e.preventDefault();
            const formObj = this;
            document.getElementById('login-view').classList.remove('active');
            document.getElementById('loading-view').classList.add('active');      
            setTimeout(() => { formObj.submit(); }, 1200);
        });

        // Intersepsi Form Registrasi
        document.getElementById('form-register-real').addEventListener('submit', function(e) {
            e.preventDefault();
            const formObj = this;
            document.getElementById('register-modal').classList.remove('active');
            document.getElementById('loading-view').classList.add('active');      
            setTimeout(() => { formObj.submit(); }, 1200);
        });

        // Intersepsi Form Submit Checkout
        document.getElementById('form-checkout-real').addEventListener('submit', function(e) {
            document.getElementById('checkout_items_json').value = JSON.stringify(itemsToCheckout);
            cartItems = cartItems.filter(item => !item.selected);
            saveCartToStorage();
        });

        // Trigger Registrasi Modal popup
        document.getElementById('btn-munculkan-register').onclick = () => document.getElementById('register-modal').classList.add('active');
        document.getElementById('btn-tutup-register').onclick = () => document.getElementById('register-modal').classList.remove('active');

        // Sidebar Drawer Profil
        const profileDrawer = document.getElementById('profile-drawer');
        const drawerOverlay = document.getElementById('drawer-overlay');
        document.querySelector('.profile-icon').onclick = () => { profileDrawer.classList.add('active'); drawerOverlay.classList.add('active'); };
        document.getElementById('btn-tutup-drawer').onclick = drawerOverlay.onclick = () => { profileDrawer.classList.remove('active'); drawerOverlay.classList.remove('active'); };

        // Navigation Page Manager
        function goToBeranda() { document.querySelectorAll('.view').forEach(v => v.classList.remove('active')); document.getElementById('beranda-view').classList.add('active'); }
        function goToCart() { document.querySelectorAll('.view').forEach(v => v.classList.remove('active')); document.getElementById('cart-view').classList.add('active'); renderCartPage(); }
        function goToCheckout() { document.querySelectorAll('.view').forEach(v => v.classList.remove('active')); document.getElementById('checkout-view').classList.add('active'); renderCheckoutPage(); }

        // Render Katalog Dinamis
        function filterBeranda(kategori) {
            currentCategory = kategori;
            document.getElementById('katalog-title').textContent = kategori === 'Semua' ? 'Semua Produk' : 'Kategori: ' + kategori;
            updateDisplay();
        }

        function updateDisplay() {
            const container = document.getElementById('product-container');
            if(!container) return;
            container.innerHTML = '';
            let filtered = [...products];
            
            if(currentCategory !== 'Semua') filtered = filtered.filter(p => p.cat === currentCategory);
            if (searchQuery) filtered = filtered.filter(p => p.name.toLowerCase().includes(searchQuery));

            if (currentSort === 'termurah') {
                filtered.sort((a, b) => a.price - b.price);
            } else if (currentSort === 'tertinggi') {
                filtered.sort((a, b) => b.price - a.price);
            }

            filtered.forEach(p => {
                const card = document.createElement('div');
                card.className = 'product-card';
                card.innerHTML = `
                    <img src="${p.img}">
                    <h3>${p.name}</h3>
                    <div class="price">${formatRupiah(p.price)}</div>
                    <div style="font-size: 12px; color: #666; margin-bottom: 12px; font-weight: 500;">Isi: ${p.jumlah} Pcs</div>
                    <div class="qty-controls">
                        <button class="qty-btn" onclick="updateCardQty(this, -1)">-</button>
                        <input type="text" value="1" class="qty-input product-qty-input" readonly>
                        <button class="qty-btn" onclick="updateCardQty(this, 1)">+</button>
                    </div>
                    <div class="card-actions">
                        <button class="btn-cart-outline" onclick="triggerAddToCart(${p.id}, this)">+ Keranjang</button>
                        <button class="btn-pesan-solid" onclick="triggerPesanSekarang(${p.id}, this)">Pesan Sekarang</button>
                    </div>
                `;
                container.appendChild(card);
            });
        }

        function updateCardQty(btn, change) {
            const input = btn.parentElement.querySelector('.qty-input');
            let val = parseInt(input.value);
            if(val + change >= 1) input.value = val + change;
        }

        function triggerAddToCart(productId, btnElement) {
            const qty = parseInt(btnElement.parentElement.parentElement.querySelector('.product-qty-input').value);
            const product = products.find(p => p.id === productId);
            const existingItem = cartItems.find(item => item.id === productId);
            if (existingItem) existingItem.qty += qty;
            else cartItems.push({ ...product, qty: qty, selected: true });
            
            updateCartBadge();
            saveCartToStorage(); 
            alert(`${qty} ${product.name} dimasukkan ke keranjang belanja.`);
        }

        function triggerPesanSekarang(productId, btnElement) {
            const qty = parseInt(btnElement.parentElement.parentElement.querySelector('.product-qty-input').value);
            const product = products.find(p => p.id === productId);
            itemsToCheckout = [{ ...product, qty: qty }];
            goToCheckout();
        }

        function toggleAllCartItems(checked) {
            cartItems.forEach(item => item.selected = checked);
            renderCartPage();
            saveCartToStorage();
        }

        // REVISI PENOTALAN TRANSPARAN SISI KERANJANG BELANJA
        function renderCartPage() {
            const tbody = document.getElementById('cart-table-body');
            tbody.innerHTML = cartItems.length ? '' : '<tr><td colspan="6" style="text-align:center; padding:30px;">Keranjang kosong</td></tr>';
            let subtotal = 0;
            
            cartItems.forEach((item, index) => {
                if(item.selected) subtotal += (item.price * item.qty);
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td style="text-align:center"><input type="checkbox" ${item.selected?'checked':''} onchange="cartItems[${index}].selected=this.checked; renderCartPage(); saveCartToStorage();"></td>
                    <td>${item.name}</td>
                    <td>${formatRupiah(item.price)}</td>
                    <td>${item.qty}x</td>
                    <td>${formatRupiah(item.price * item.qty)}</td>
                    <td><button type="button" style="background:none; border:none; cursor:pointer; color: #B71C1C; font-size: 16px; font-weight: bold;" onclick="cartItems.splice(${index},1); renderCartPage(); updateCartBadge(); saveCartToStorage();">🗑</button></td>
                `;
                tbody.appendChild(tr);
            });
            
            const checkAllNode = document.getElementById('check-all');
            if (checkAllNode) {
                checkAllNode.checked = cartItems.length > 0 && cartItems.every(item => item.selected);
            }
            
            // Set hitungan dinamis transparan pada Keranjang
            document.getElementById('cart-subtotal').textContent = formatRupiah(subtotal);
            if (subtotal > 0) {
                document.getElementById('cart-ongkir-text').textContent = "Rp 15.000";
                document.getElementById('cart-total').textContent = formatRupiah(subtotal + 15000);
            } else {
                document.getElementById('cart-ongkir-text').textContent = "Rp 0";
                document.getElementById('cart-total').textContent = formatRupiah(0);
            }
        }

        function proceedToCheckoutFromCart() { itemsToCheckout = cartItems.filter(i => i.selected); if(itemsToCheckout.length) goToCheckout(); else alert('Pilih produk dulu!'); }
        
        // REVISI PENOTALAN TRANSPARAN SISI CHECKOUT SUMMARY
        function renderCheckoutPage() {
            const list = document.getElementById('checkout-item-list');
            list.innerHTML = ''; let sub = 0;
            itemsToCheckout.forEach(i => { 
                sub += (i.price * i.qty); 
                list.innerHTML += `
                    <div class="checkout-item" style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; gap: 15px;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <img src="${i.img}" style="width: 45px; height: 45px; object-fit: contain; background: #FEF9E7; border-radius: 8px; padding: 3px; border: 1px solid #E4DCC4;">
                            <span class="checkout-item-name" style="font-weight: 500; font-size: 13px;">${i.name} <strong style="color: #B71C1C;">(x${i.qty})</strong></span>
                        </div>
                        <span style="font-weight: 600; color: #333; font-size: 13px;">${formatRupiah(i.price * i.qty)}</span>
                    </div>`; 
            });
            
            // Set hitungan dinamis transparan pada Checkout Form
            document.getElementById('checkout-subtotal').textContent = formatRupiah(sub);
            document.getElementById('checkout-grandtotal').textContent = formatRupiah(sub + 15000);
        }

        // KELOLA FOOTER COKLAT MI BURUNG DARA
        function renderFooter(id) { 
            const footerContainer = document.getElementById(id);
            if(footerContainer) {
                footerContainer.innerHTML = `
                    <div class="footer-dark" style="background-color: #3E2723; color: white; padding: 30px; text-align: center; margin-top: 40px; border-radius: 16px 16px 0 0;">
                        <h4 style="margin-bottom: 10px; font-family: 'Merriweather', serif; color: #FDB913; font-size: 16px;">Hubungi Mi Burung Dara</h4>
                        <p style="font-size: 13px; color: #E4E1D9; margin-bottom: 5px;">📍 PT. Suprama - Sidoarjo, Jawa Timur</p>
                        <p style="font-size: 13px; color: #E4E1D9; margin-bottom: 5px;">📞 Layanan Konsumen: 0800-1-SUPRAMA (7877262)</p>
                        <p style="font-size: 12px; color: #999; margin-top: 15px;">© 2026 DaraGO - Belanja Mi Burung Dara Jadi Mudah</p>
                    </div>
                `; 
            }
        }

        // KELOLA SINKRONISASI UTAMA DOM
        document.addEventListener("DOMContentLoaded", () => {
            loadCartFromStorage(); 
            if(products.length > 0) updateDisplay();
            renderFooter('beranda-footer-container');

            // BINDING EVENT LISTENER UNTUK SORTING
            const sortSelect = document.getElementById('sort-select');
            if(sortSelect) {
                sortSelect.addEventListener('change', function() {
                    currentSort = this.value;
                    updateDisplay();
                });
            }

            // BINDING EVENT LISTENER SEARCH
            const searchInput = document.getElementById('search-input');
            const searchBtn = document.getElementById('search-btn');
            
            if(searchBtn && searchInput) {
                searchBtn.addEventListener('click', () => {
                    searchQuery = searchInput.value.toLowerCase();
                    updateDisplay();
                    const prodContainer = document.getElementById('product-container');
                    if(prodContainer) prodContainer.scrollIntoView({behavior: 'smooth', block: 'start'});
                });
                
                searchInput.addEventListener('keyup', (e) => {
                    if (e.key === 'Enter') {
                        searchQuery = searchInput.value.toLowerCase();
                        updateDisplay();
                        const prodContainer = document.getElementById('product-container');
                        if(prodContainer) prodContainer.scrollIntoView({behavior: 'smooth', block: 'start'});
                    }
                });
            }
        });
    </script>
</body>
</html>