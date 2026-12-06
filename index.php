<?php
require 'koneksi.php';

$query = $koneksi->query("SELECT * FROM barang ORDER BY id_barang DESC");
$barang = $query->fetchAll();
$totalJenis = count($barang);
$totalStok = array_sum(array_map(fn($b) => (int)$b['stok'], $barang));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Minimarket POS | Daftar Barang</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
    <header class="topbar">
        <div class="brand">
            <div class="brand-icon">🛒</div>
            <div>
                <h1>MINIMARKET POS</h1>
                <p>Sistem Kasir &amp; Pengelolaan Barang</p>
            </div>
        </div>
        <span class="badge">● Sistem Aktif</span>
    </header>

    <section class="card">
        <div class="card-heading">
            <div>
                <h2>Daftar Barang</h2>
                <p class="subtitle">Kelola produk dan pantau stok minimarket kamu.</p>
            </div>
        </div>

        <div class="stats">
            <div class="stat"><div class="stat-label">Jenis Barang</div><div class="stat-value"><?= $totalJenis ?></div></div>
            <div class="stat"><div class="stat-label">Total Stok</div><div class="stat-value"><?= $totalStok ?></div></div>
            <div class="stat"><div class="stat-label">Status</div><div class="stat-value" style="font-size:19px;color:var(--green)">Siap Berjualan</div></div>
        </div>

        <div class="actions">
            <a class="btn btn-primary" href="tambah_barang.php">＋ Tambah Barang</a>
            <a class="btn btn-dark" href="transaksi.php">▣ Transaksi Kasir</a>
        </div>

        <div class="table-wrap">
            <table>
                <thead><tr><th>Kode</th><th>Nama Barang</th><th>Harga</th><th>Stok</th></tr></thead>
                <tbody>
                <?php if (!$barang): ?>
                    <tr><td colspan="4" style="text-align:center;color:#6b7280;padding:28px">Belum ada barang. Klik “Tambah Barang” untuk memulai.</td></tr>
                <?php else: foreach ($barang as $b): ?>
                    <tr>
                        <td><?= htmlspecialchars($b['kode_barang']) ?></td>
                        <td><div class="product-name"><?= htmlspecialchars($b['nama_barang']) ?></div></td>
                        <td class="price">Rp <?= number_format((int)$b['harga'], 0, ',', '.') ?></td>
                        <td><span class="stock <?= (int)$b['stok'] <= 5 ? 'stock-low' : '' ?>"><?= (int)$b['stok'] ?> unit</span></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <p class="footer">MINIMARKET POS · Kelola barang lebih mudah, transaksi lebih cepat.</p>
</div>
</body>
</html>
