
<?php

require 'koneksi.php';
require_login();

$active = 'dashboard';

// Menghitung jumlah karyawan aktif
$queryKaryawan = $conn->query("
    SELECT COUNT(*) AS total
    FROM karyawan
    WHERE status = 'Aktif'
");

$totalK = (int) $queryKaryawan->fetch_assoc()['total'];

// Mengambil periode bulan dan tahun sekarang
$periodMonth = (int) date('n');
$periodYear = (int) date('Y');

// Mengambil ringkasan penggajian bulan ini
$queryPayroll = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(gaji_bersih), 0) AS total_gaji,
        SUM(status_pembayaran = 'Dibayar') AS sudah_dibayar
    FROM penggajian
    WHERE periode_bulan = ? AND periode_tahun = ?
");

$queryPayroll->bind_param('ii', $periodMonth, $periodYear);
$queryPayroll->execute();

$pay = $queryPayroll->get_result()->fetch_assoc();

// Menghitung jumlah penggajian yang belum dibayar
$unpaid = (int) $pay['total'] - (int) $pay['sudah_dibayar'];

// Mengambil tujuh transaksi penggajian terakhir
$recent = $conn->query("
    SELECT p.*, k.nama
    FROM penggajian p
    JOIN karyawan k ON k.id = p.karyawan_id
    ORDER BY p.id DESC
    LIMIT 7
");

// Mengambil jumlah karyawan berdasarkan jabatan
$jobs = $conn->query("
    SELECT
        j.nama_jabatan,
        COUNT(k.id) AS jumlah
    FROM jabatan j
    LEFT JOIN karyawan k
        ON k.jabatan_id = j.id
        AND k.status = 'Aktif'
    WHERE j.aktif = 1
    GROUP BY j.id
    ORDER BY jumlah DESC
    LIMIT 5
");

// Menyiapkan data pengeluaran gaji selama enam bulan
$monthLabels = [];
$monthTotals = [];

for ($i = 5; $i >= 0; $i--) {

    $date = new DateTime('first day of this month');
    $date->modify("-$i months");

    $month = (int) $date->format('n');
    $year = (int) $date->format('Y');

    $monthLabels[] = $date->format('M');

    $query = $conn->prepare("
        SELECT COALESCE(SUM(gaji_bersih), 0) AS total
        FROM penggajian
        WHERE periode_bulan = ? AND periode_tahun = ?
    ");

    $query->bind_param('ii', $month, $year);
    $query->execute();

    $result = $query->get_result()->fetch_assoc();

    $monthTotals[] = (float) $result['total'];
}

// Menampilkan header halaman
page_header('Dashboard', 'dashboard');

?>

<!-- Judul halaman -->
<div class="page-heading">

    <div>
        <h2>Ringkasan Penggajian</h2>
        <p>Pantau data karyawan dan proses penggajian perusahaan.</p>
    </div>

    <a href="penggajian.php" class="btn primary">
        <i data-lucide="plus"></i>
        Proses Penggajian
    </a>

</div>

<!-- Ringkasan data -->
<div class="cards">

    <div class="stat-card">
        <div class="stat-top">
            Karyawan Aktif

            <span class="stat-icon">
                <i data-lucide="users"></i>
            </span>
        </div>

        <div class="stat-value">
            <?= $totalK ?>
        </div>

        <div class="stat-note">
            Total karyawan berstatus aktif
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            Payroll Bulan Ini

            <span class="stat-icon">
                <i data-lucide="wallet"></i>
            </span>
        </div>

        <div class="stat-value">
            <?= rupiah($pay['total_gaji']) ?>
        </div>

        <div class="stat-note">
            <?= e(date('F Y')) ?>
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            Sudah Dibayar

            <span class="stat-icon">
                <i data-lucide="badge-check"></i>
            </span>
        </div>

        <div class="stat-value">
            <?= (int) $pay['sudah_dibayar'] ?>
        </div>

        <div class="stat-note">
            Transaksi periode ini
        </div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            Belum Dibayar

            <span class="stat-icon">
                <i data-lucide="clock"></i>
            </span>
        </div>

        <div class="stat-value">
            <?= $unpaid ?>
        </div>

        <div class="stat-note">
            Menunggu pembayaran
        </div>
    </div>

</div>

<!-- Grafik dan komposisi jabatan -->
<div class="grid-2">

    <!-- Pengeluaran gaji -->
    <section class="panel">

        <div class="panel-head">
            <div>
                <h3>Pengeluaran Gaji 6 Bulan</h3>
                <p>Total gaji bersih berdasarkan periode penggajian.</p>
            </div>
        </div>

        <div class="panel-body">

            <?php $maxTotal = max($monthTotals) ?: 1; ?>

            <div style="
                display: flex;
                align-items: end;
                gap: 14px;
                height: 190px;
                padding: 10px 4px 0;
                border-bottom: 1px solid var(--line);
            ">

                <?php foreach ($monthTotals as $i => $value): ?>

                    <div style="
                        flex: 1;
                        text-align: center;
                        height: 100%;
                        display: flex;
                        flex-direction: column;
                        justify-content: end;
                        gap: 8px;
                    ">

                        <div class="hint">
                            <?= number_format($value / 1000000, 1, ',', '.') ?> jt
                        </div>

                        <div
                            class="bar-track"
                            style="
                                height: <?= $value > 0 ? max(5, ($value / $maxTotal) * 125) : 3 ?>px;
                                margin: 0;
                            "
                        >
                            <div
                                class="bar-fill"
                                style="height: 100%; width: 100%;"
                            ></div>
                        </div>

                        <small class="hint">
                            <?= e($monthLabels[$i]) ?>
                        </small>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <!-- Komposisi jabatan -->
    <section class="panel">

        <div class="panel-head">
            <div>
                <h3>Komposisi Jabatan</h3>
                <p>Jumlah karyawan aktif per jabatan.</p>
            </div>
        </div>

        <div class="panel-body">

            <div class="metric-list">

                <?php
                $sumJobs = 0;

                foreach ($jobs as $job) {
                    $sumJobs += (int) $job['jumlah'];
                }

                $jobs->data_seek(0);
                ?>

                <?php while ($job = $jobs->fetch_assoc()): ?>

                    <?php
                    $percentage = $sumJobs > 0
                        ? round($job['jumlah'] / $sumJobs * 100)
                        : 0;
                    ?>

                    <div>

                        <div class="metric">
                            <span>
                                <?= e($job['nama_jabatan']) ?>
                            </span>

                            <b>
                                <?= (int) $job['jumlah'] ?> orang
                            </b>
                        </div>

                        <div class="bar-track">
                            <div
                                class="bar-fill"
                                style="width: <?= $percentage ?>%;"
                            ></div>
                        </div>

                    </div>

                <?php endwhile; ?>

                <?php if ($sumJobs == 0): ?>

                    <p class="muted">
                        Belum ada data jabatan.
                    </p>

                <?php endif; ?>

            </div>

        </div>

    </section>

</div>

<!-- Riwayat penggajian -->
<section class="panel">

    <div class="panel-head">

        <div>
            <h3>Transaksi Penggajian Terbaru</h3>
            <p>Riwayat penggajian terakhir yang tercatat.</p>
        </div>

        <a href="laporan.php" class="btn outline small">
            Lihat Laporan
        </a>

    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Karyawan</th>
                    <th>Periode</th>
                    <th>Tanggal Bayar</th>
                    <th>Gaji Bersih</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>

            <tbody>

                <?php if ($recent->num_rows > 0): ?>

                    <?php while ($row = $recent->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <strong>
                                    <?= e($row['nama']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e(sprintf(
                                    '%02d/%d',
                                    $row['periode_bulan'],
                                    $row['periode_tahun']
                                )) ?>
                            </td>

                            <td>
                                <?= e($row['tanggal']) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= rupiah($row['gaji_bersih']) ?>
                                </strong>
                            </td>

                            <td>
                                <span class="status <?= $row['status_pembayaran'] === 'Dibayar' ? 'paid' : 'unpaid' ?>">
                                    <?= e($row['status_pembayaran']) ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    href="slip_gaji.php?id=<?= (int) $row['id'] ?>"
                                    class="btn small outline"
                                >
                                    Slip
                                </a>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            Belum ada transaksi penggajian.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php page_footer(); ?>
