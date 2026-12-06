<?php
require 'koneksi.php';
$pesan = "";
$statusPesan = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode = trim($_POST['kode'] ?? '');
    $nama = trim($_POST['nama'] ?? '');
    $harga = filter_var($_POST['harga'] ?? '', FILTER_VALIDATE_INT);
    $stok = filter_var($_POST['stok'] ?? '', FILTER_VALIDATE_INT);

    if ($kode === '' || $nama === '' || $harga === false || $harga < 0 || $stok === false || $stok < 0) {
        $pesan = "Data barang tidak valid. Periksa kembali semua kolom.";
        $statusPesan = "error";
    } else {
        try {
            $sql = "INSERT INTO barang (kode_barang, nama_barang, harga, stok) VALUES (?, ?, ?, ?)";
            $stmt = $koneksi->prepare($sql);
            $stmt->execute([$kode, $nama, $harga, $stok]);
            $pesan = "Barang berhasil disimpan!";
            $statusPesan = "success";
        } catch (PDOException $e) {
            $pesan = "Gagal menyimpan. Kode barang mungkin sudah digunakan.";
            $statusPesan = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tambah Barang | Minimarket POS</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
    <header class="topbar">
        <div class="brand"><div class="brand-icon">🛒</div><div><h1>MINIMARKET POS</h1><p>Sistem Kasir &amp; Pengelolaan Barang</p></div></div>
        <span class="badge">● Sistem Aktif</span>
    </header>
    <section class="card">
        <div class="card-heading">
            <div><h2>Tambah Barang Baru</h2><p class="subtitle">Masukkan informasi produk ke dalam inventaris minimarket.</p></div>
        </div>
        <p class="notice <?= htmlspecialchars($statusPesan) ?>"><?= htmlspecialchars($pesan) ?></p>
        <form method="POST">
            <div class="form-grid">
                <div class="field">
                    <label for="kode">Kode Barang</label>
                    <input id="kode" type="text" name="kode" placeholder="Contoh: BRG001" required value="<?= htmlspecialchars($_POST['kode'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="nama">Nama Barang</label>
                    <input id="nama" type="text" name="nama" placeholder="Contoh: Roti Tawar" required value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="harga">Harga (Rp)</label>
                    <input id="harga" type="number" name="harga" min="0" placeholder="Contoh: 16000" required value="<?= htmlspecialchars($_POST['harga'] ?? '') ?>">
                </div>
                <div class="field">
                    <label for="stok">Stok Barang</label>
                    <input id="stok" type="number" name="stok" min="0" placeholder="Contoh: 25" required value="<?= htmlspecialchars($_POST['stok'] ?? '') ?>">
                </div>
            </div>
            <div class="actions" style="margin-top:8px">
                <button type="submit">✓ Simpan Barang</button>
                <a class="btn btn-light" href="index.php">← Kembali ke Daftar</a>
            </div>
        </form>
    </section>
    <p class="footer">Pastikan kode barang unik dan harga sudah benar sebelum menyimpan.</p>
</div>
</body>
</html>
