
<?php

require 'koneksi.php';
require_login();

$active = 'laporan';

// Mengambil periode laporan dari URL
$month = max(1, min(12, (int) ($_GET['bulan'] ?? date('n'))));
$year = max(2020, min(2100, (int) ($_GET['tahun'] ?? date('Y'))));

// Mengambil rincian data penggajian
$sql = "
    SELECT
        p.*,
        k.nama,
        j.nama_jabatan
    FROM penggajian p
    JOIN karyawan k ON k.id = p.karyawan_id
    LEFT JOIN jabatan j ON j.id = k.jabatan_id
    WHERE p.periode_bulan = ?
      AND p.periode_tahun = ?
    ORDER BY k.nama
";

$st = $conn->prepare($sql);
$st->bind_param('ii', $month, $year);
$st->execute();

$rows = $st->get_result();

// Menghitung ringkasan penggajian
$sql = "
    SELECT
        COUNT(*) AS jumlah,
        COALESCE(SUM(total_pendapatan), 0) AS pendapatan,
        COALESCE(SUM(total_potongan), 0) AS potongan,
        COALESCE(SUM(gaji_bersih), 0) AS bersih,
        SUM(status_pembayaran = 'Dibayar') AS dibayar
    FROM penggajian
    WHERE periode_bulan = ?
      AND periode_tahun = ?
";

$st = $conn->prepare($sql);
$st->bind_param('ii', $month, $year);
$st->execute();

$sum = $st->get_result()->fetch_assoc();

page_header('Laporan Penggajian', 'laporan');

?>

<div class="page-heading">
    <div>
        <h2>Laporan Penggajian</h2>
        <p>Rekap total penghasilan, potongan, dan gaji bersih per periode.</p>
    </div>

    <button class="btn primary no-print" onclick="window.print()">
        <i data-lucide="printer"></i>
        Cetak Laporan
    </button>
</div>

<!-- Filter periode laporan -->
<section class="panel no-print">
    <div class="panel-head">
        <div>
            <h3>Filter Periode</h3>
            <p>Pilih bulan dan tahun laporan.</p>
        </div>

        <form class="month-form">
            <div class="field">
                <label>Bulan</label>

                <select name="bulan">
                    <?php for ($i = 1; $i <= 12; $i++): ?>
                        <option
                            value="<?= $i ?>"
                            <?= $month === $i ? 'selected' : '' ?>
                        >
                            <?= e(date('F', mktime(0, 0, 0, $i, 1))) ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="field">
                <label>Tahun</label>

                <input
                    type="number"
                    name="tahun"
                    value="<?= $year ?>"
                    min="2020"
                    max="2100"
                >
            </div>

            <button class="btn secondary">
                Tampilkan
            </button>
        </form>
    </div>
</section>

<!-- Ringkasan penggajian -->
<div class="cards">

    <div class="stat-card">
        <div class="stat-top">
            Total Transaksi
            <span class="stat-icon">
                <i data-lucide="file-text"></i>
            </span>
        </div>

        <div class="stat-value">
            <?= $sum['jumlah'] ?>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            Total Penghasilan
            <span class="stat-icon">
                <i data-lucide="trending-up"></i>
            </span>
        </div>

        <div class="stat-value" style="font-size: 19px">
            <?= rupiah($sum['pendapatan']) ?>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            Total Potongan
            <span class="stat-icon">
                <i data-lucide="trending-down"></i>
            </span>
        </div>

        <div class="stat-value" style="font-size: 19px">
            <?= rupiah($sum['potongan']) ?>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            Total Gaji Bersih
            <span class="stat-icon">
                <i data-lucide="wallet"></i>
            </span>
        </div>

        <div class="stat-value" style="font-size: 19px">
            <?= rupiah($sum['bersih']) ?>
        </div>
    </div>

</div>

<!-- Rincian data penggajian -->
<section class="panel">
    <div class="panel-head">
        <div>
            <h3>
                Rincian Penggajian ·
                <?= e(date('F Y', mktime(0, 0, 0, $month, 1, $year))) ?>
            </h3>

            <p>
                Jumlah dibayar:
                <?= (int) $sum['dibayar'] ?>
                dari
                <?= (int) $sum['jumlah'] ?>
                transaksi.
            </p>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Karyawan</th>
                    <th>Jabatan</th>
                    <th>Penghasilan</th>
                    <th>Potongan</th>
                    <th>Gaji Bersih</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>

            <tbody>
                <?php if ($rows->num_rows): ?>

                    <?php while ($r = $rows->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <strong><?= e($r['nama']) ?></strong>
                            </td>

                            <td>
                                <?= e($r['nama_jabatan'] ?? '-') ?>
                            </td>

                            <td>
                                <?= rupiah($r['total_pendapatan']) ?>
                            </td>

                            <td>
                                <?= rupiah($r['total_potongan']) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= rupiah($r['gaji_bersih']) ?>
                                </strong>
                            </td>

                            <td>
                                <span class="status <?= $r['status_pembayaran'] === 'Dibayar' ? 'paid' : 'unpaid' ?>">
                                    <?= e($r['status_pembayaran']) ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    class="btn small outline"
                                    href="slip_gaji.php?id=<?= $r['id'] ?>"
                                >
                                    Slip
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="empty">
                            Belum ada data penggajian pada periode ini.
                        </td>
                    </tr>

                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php page_footer(); ?>
