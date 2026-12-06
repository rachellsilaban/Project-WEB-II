<?php
require_once __DIR__ . '/koneksi.php';

if (!isset($koneksi) || !($koneksi instanceof PDO)) {
    die("Koneksi database gagal. Periksa isi file koneksi.php.");
}

$pesan = "";
$statusPesan = "";
$hasil = null;

$barangList = $koneksi->query(
    "SELECT * FROM barang
     WHERE stok > 0
     ORDER BY nama_barang"
)->fetchAll();
$barangById = [];
foreach ($barangList as $item) {
    $barangById[(int)$item['id_barang']] = $item;
}

/*
 * Cart dikirim sebagai pasangan id_barang[] dan jumlah[].
 * Setiap item divalidasi ulang dari database sebelum transaksi disimpan.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    $ids = $_POST['id_barang'] ?? [];
    $jumlahs = $_POST['jumlah'] ?? [];
    $bayar = filter_var($_POST['bayar'] ?? null, FILTER_VALIDATE_INT);

    if (!is_array($ids) || !is_array($jumlahs) || count($ids) === 0 || $bayar === false || $bayar < 0) {
        $pesan = "Input transaksi tidak valid.";
        $statusPesan = "error";
    } else {
        $cart = [];
        foreach ($ids as $index => $rawId) {
            $id = filter_var($rawId, FILTER_VALIDATE_INT);
            $jumlah = filter_var($jumlahs[$index] ?? null, FILTER_VALIDATE_INT);
            if (!$id || !$jumlah || $jumlah < 1) {
                $pesan = "Barang atau jumlah tidak valid.";
                $statusPesan = "error";
                break;
            }
            if (isset($cart[$id])) $cart[$id] += $jumlah;
            else $cart[$id] = $jumlah;
        }

        if ($statusPesan !== "error") {
            try {
                $koneksi->beginTransaction();
                $itemsForReceipt = [];
                $total = 0;

                foreach ($cart as $id => $jumlah) {
                    $stmt = $koneksi->prepare("SELECT * FROM barang WHERE id_barang = ? FOR UPDATE");
                    $stmt->execute([$id]);
                    $barang = $stmt->fetch();

                    if (!$barang) throw new Exception("Salah satu barang tidak ditemukan.");
                    if ($jumlah > (int)$barang['stok']) throw new Exception("Stok {$barang['nama_barang']} tidak mencukupi.");

                    $subtotal = (int)$barang['harga'] * $jumlah;
                    $total += $subtotal;
                    $itemsForReceipt[] = [
                        'id' => (int)$barang['id_barang'],
                        'nama' => $barang['nama_barang'],
                        'harga' => (int)$barang['harga'],
                        'jumlah' => $jumlah,
                        'subtotal' => $subtotal
                    ];
                }

                if ($bayar < $total) throw new Exception("Uang pembayaran kurang.");
                $kembalian = $bayar - $total;

                $stmt = $koneksi->prepare("INSERT INTO penjualan (total,bayar,kembalian) VALUES (?,?,?)");
                $stmt->execute([$total, $bayar, $kembalian]);
                $idPenjualan = $koneksi->lastInsertId();

                $detailStmt = $koneksi->prepare("INSERT INTO detail_penjualan (id_penjualan,id_barang,jumlah,harga,subtotal) VALUES (?,?,?,?,?)");
                $updateStmt = $koneksi->prepare("UPDATE barang SET stok = stok - ? WHERE id_barang = ?");

                foreach ($itemsForReceipt as $item) {
                    $detailStmt->execute([$idPenjualan, $item['id'], $item['jumlah'], $item['harga'], $item['subtotal']]);
                    $updateStmt->execute([$item['jumlah'], $item['id']]);
                }

                $koneksi->commit();
                $hasil = [
                    'id' => $idPenjualan,
                    'items' => $itemsForReceipt,
                    'total' => $total,
                    'bayar' => $bayar,
                    'kembalian' => $kembalian
                ];
                $pesan = "Transaksi berhasil disimpan!";
                $statusPesan = "success";
                $barangList = $koneksi->query("SELECT * FROM barang WHERE stok > 0 ORDER BY nama_barang")->fetchAll();
            } catch (Exception $e) {
                if ($koneksi->inTransaction()) $koneksi->rollBack();
                $pesan = $e instanceof PDOException ? "Terjadi kesalahan database." : $e->getMessage();
                $statusPesan = "error";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Transaksi Kasir | Minimarket POS</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
    <header class="topbar">
        <div class="brand">
            <div class="brand-icon">🛒</div>
            <div><h1>MINIMARKET POS</h1><p>Sistem Kasir &amp; Penjualan</p></div>
        </div>
        <span class="badge">Simulasi</span>
    </header>

    <section class="card transaction-card">
        <h2 class="transaction-title">Transaksi Penjualan</h2>
        <p class="notice <?= htmlspecialchars($statusPesan) ?>"><?= htmlspecialchars($pesan) ?></p>

        <?php if (!$barangList && !$hasil): ?>
            <div class="notice error">Belum ada barang yang tersedia. Tambahkan barang terlebih dahulu.</div>
            <a class="btn btn-primary" href="tambah_barang.php">＋ Tambah Barang</a>
        <?php else: ?>
            <div class="product-picker no-print">
                <div class="field">
                    <label for="pilihBarang">Pilih Barang</label>
                    <select id="pilihBarang">
                        <?php foreach ($barangList as $b): ?>
                            <option value="<?= (int)$b['id_barang'] ?>"
                                data-nama="<?= htmlspecialchars($b['nama_barang'], ENT_QUOTES) ?>"
                                data-harga="<?= (int)$b['harga'] ?>"
                                data-stok="<?= (int)$b['stok'] ?>">
                                <?= htmlspecialchars($b['nama_barang']) ?> - Rp <?= number_format((int)$b['harga'], 0, ',', '.') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="button" id="tambahBarang" class="btn btn-black">＋ Tambah</button>
            </div>

            <form method="POST" id="checkoutForm">
                <div class="cart-table table-wrap">
                    <table>
                        <thead>
                            <tr><th>Barang</th><th>Jumlah</th><th class="text-right">Subtotal</th></tr>
                        </thead>
                        <tbody id="cartBody">
                            <tr id="cartEmpty"><td colspan="3" class="empty-cart">Pilih barang, lalu tekan tombol “Tambah”.</td></tr>
                        </tbody>
                    </table>
                </div>

                <div id="hiddenItems"></div>

                <div class="checkout-area">
                    <div class="grand-total"><span>Total Belanja</span><strong id="totalBelanja">Rp 0</strong></div>
                    <div class="field">
                        <label class="payment-label" for="bayar">Uang Pembayaran (Rp)</label>
                        <input class="payment-input" type="number" name="bayar" id="bayar" min="0" placeholder="Masukkan jumlah uang pembayaran" required>
                    </div>
                    <div class="change-row"><span>Kembalian</span><span class="change-value" id="kembalian">Rp 0</span></div>
                    <button class="btn btn-black full-width" type="submit" name="checkout" value="1">▤ Proses &amp; Simpan Transaksi</button>
                    <p class="mini-note">Pratinjau interaktif untuk menggambarkan fitur kasir. Transaksi akan disimpan ke database saat tombol proses ditekan.</p>
                </div>
            </form>
        <?php endif; ?>

        <?php if ($hasil): ?>
            <div class="receipt" id="struk">
                <div class="receipt-header">
                    <h3>🛒 MINIMARKET POS</h3>
                    <div class="subtitle">Struk Pembayaran</div>
                    <div class="help">No. Transaksi: #<?= (int)$hasil['id'] ?></div>
                    <div class="help"><?= date('d-m-Y H:i') ?></div>
                </div>
                <?php foreach ($hasil['items'] as $item): ?>
                    <div class="receipt-line"><span><?= htmlspecialchars($item['nama']) ?> × <?= (int)$item['jumlah'] ?></span><span>Rp <?= number_format($item['subtotal'], 0, ',', '.') ?></span></div>
                <?php endforeach; ?>
                <div class="receipt-line receipt-total"><span>Total</span><span>Rp <?= number_format($hasil['total'], 0, ',', '.') ?></span></div>
                <div class="receipt-line"><span>Bayar</span><span>Rp <?= number_format($hasil['bayar'], 0, ',', '.') ?></span></div>
                <div class="receipt-line"><span>Kembalian</span><strong style="color:var(--green)">Rp <?= number_format($hasil['kembalian'], 0, ',', '.') ?></strong></div>
                <p class="subtitle" style="text-align:center;margin-top:20px">Terima kasih sudah berbelanja!</p>
            </div>
            <div class="actions no-print" style="justify-content:center;margin-top:18px">
                <button type="button" class="btn btn-black" onclick="window.print()">▤ Cetak Struk</button>
                <a class="btn btn-light" href="transaksi.php">＋ Transaksi Baru</a>
            </div>
        <?php endif; ?>
        <div class="actions no-print" style="margin-top:18px;margin-bottom:0">
            <a class="btn btn-light" href="index.php">← Kembali ke Daftar Barang</a>
        </div>
    </section>
    <p class="footer">MINIMARKET POS · Transaksi praktis, cepat, dan rapi.</p>
</div>

<script>
const select = document.getElementById('pilihBarang');
const addBtn = document.getElementById('tambahBarang');
const cartBody = document.getElementById('cartBody');
const hiddenItems = document.getElementById('hiddenItems');
const totalLabel = document.getElementById('totalBelanja');
const bayarInput = document.getElementById('bayar');
const kembalianLabel = document.getElementById('kembalian');
const form = document.getElementById('checkoutForm');
const cart = new Map();

const money = value => 'Rp ' + Number(value || 0).toLocaleString('id-ID');

function renderCart() {
    if (!cartBody) return;
    cartBody.innerHTML = '';
    hiddenItems.innerHTML = '';
    let total = 0;

    if (cart.size === 0) {
        const tr = document.createElement('tr');
        tr.innerHTML = '<td colspan="3" class="empty-cart">Belum ada barang. Pilih barang di atas lalu tekan “Tambah”.</td>';
        cartBody.appendChild(tr);
    }

    for (const [id, item] of cart.entries()) {
        const subtotal = item.harga * item.jumlah;
        total += subtotal;

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td><div class="cart-product"></div><div class="cart-price"></div></td>
            <td>
                <div class="qty-control">
                    <button type="button" class="qty-btn" aria-label="Kurangi">−</button>
                    <span class="qty-number">${item.jumlah}</span>
                    <button type="button" class="qty-btn" aria-label="Tambah">＋</button>
                </div>
            </td>
            <td class="text-right price">${money(subtotal)}</td>`;
        tr.querySelector('.cart-product').textContent = item.nama;
        tr.querySelector('.cart-price').textContent = money(item.harga);
        const qtyButtons = tr.querySelectorAll('.qty-btn');
        qtyButtons[0].addEventListener('click', () => {
            item.jumlah--;
            if (item.jumlah <= 0) cart.delete(id);
            renderCart();
        });
        qtyButtons[1].addEventListener('click', () => {
            if (item.jumlah < item.stok) item.jumlah++;
            renderCart();
        });
        cartBody.appendChild(tr);

        const idInput = document.createElement('input');
        idInput.type = 'hidden'; idInput.name = 'id_barang[]'; idInput.value = id;
        const qtyInput = document.createElement('input');
        qtyInput.type = 'hidden'; qtyInput.name = 'jumlah[]'; qtyInput.value = item.jumlah;
        hiddenItems.append(idInput, qtyInput);
    }

    totalLabel.textContent = money(total);
    kembalianLabel.textContent = money(Math.max(0, Number(bayarInput.value || 0) - total));
}

if (addBtn && select) {
    addBtn.addEventListener('click', () => {
        const option = select.options[select.selectedIndex];
        if (!option) return;
        const id = Number(option.value);
        const stok = Number(option.dataset.stok || 0);
        if (cart.has(id)) {
            const item = cart.get(id);
            if (item.jumlah < stok) item.jumlah++;
        } else {
            cart.set(id, {
                nama: option.dataset.nama,
                harga: Number(option.dataset.harga || 0),
                stok: stok,
                jumlah: 1
            });
        }
        renderCart();
    });
}
if (bayarInput) bayarInput.addEventListener('input', renderCart);
if (form) {
    form.addEventListener('submit', event => {
        if (cart.size === 0) {
            event.preventDefault();
            alert('Tambahkan minimal satu barang sebelum memproses transaksi.');
            return;
        }
        let total = 0;
        for (const item of cart.values()) total += item.harga * item.jumlah;
        if (Number(bayarInput.value || 0) < total) {
            event.preventDefault();
            alert('Uang pembayaran kurang dari total belanja.');
        }
    });
}
renderCart();
</script>
</body>
</html>
