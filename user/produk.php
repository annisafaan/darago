<?php
include '../config/koneksi.php';
$data = mysqli_query($conn, "SELECT * FROM products");
?>
<table border="1">
    <tr><th>Nama</th><th>Harga</th></tr>
    <?php while($row = mysqli_fetch_assoc($data)) { ?>
    <tr>
        <td><?php echo $row['nama']; ?></td>
        <td>Rp <?php echo number_format($row['harga']); ?></td>
    </tr>
    <?php } ?>
</table>