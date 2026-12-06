
<?php

require 'koneksi.php';
require_login();

$active = 'lembur';

// =====================================
// PROSES TAMBAH DATA LEMBUR
// =====================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $kid = (int) ($_POST['karyawan_id'] ?? 0);
    $tgl = $_POST['tanggal'] ?? '';
    $mulai = $_POST['jam_mulai'] ?? '';
    $selesai = $_POST['jam_selesai'] ?? '';
    $status = $_POST['status'] ?? 'Menunggu';
    $ket = trim($_POST['keterangan'] ?? '');

    if (
        !$kid ||
        !valid_date($tgl) ||
        !preg_match('/^\d{2}:\d{2}$/', $mulai) ||
        !preg_match('/^\d{2}:\d{2}$/', $selesai) ||
        !in_array($status, ['Menunggu', 'Disetujui', 'Ditolak'], true)
    ) {
        flash('Periksa kembali data lembur.', 'error');
        redirect('lembur.php');
    }

    $lockCheck = $conn->prepare("SELECT id FROM payroll_lock WHERE periode_bulan=MONTH(?) AND periode_tahun=YEAR(?)");
    $lockCheck->bind_param('ss', $tgl, $tgl);
    $lockCheck->execute();
    if ($lockCheck->get_result()->num_rows) {
        flash('Periode lembur sudah dikunci karena penggajian telah difinalisasi.', 'error');
        redirect('lembur.php');
    }

    // Menghitung durasi lembur
    $start = strtotime($mulai);
    $end = strtotime($selesai);

    if ($end <= $start) {
        $end += 86400;
    }

    $hours = round(($end - $start) / 3600, 2);

    if ($hours <= 0 || $hours > 16) {
        flash(
            'Durasi lembur harus lebih dari 0 dan tidak lebih dari 16 jam.',
            'error'
        );
        redirect('lembur.php');
    }

    // Menyimpan data
    $sql = "
        INSERT INTO lembur (
            karyawan_id,
            tanggal,
            jam_mulai,
            jam_selesai,
            durasi_jam,
            status,
            keterangan
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ";

    $st = $conn->prepare($sql);

    $st->bind_param(
        'isssdss',
        $kid,
        $tgl,
        $mulai,
        $selesai,
        $hours,
        $status,
        $ket
    );

    $st->execute();

    flash('Data lembur berhasil ditambahkan.');
    redirect('lembur.php');
}

// =====================================
// PROSES PERUBAHAN STATUS LEMBUR
// =====================================

if (isset($_GET['status'], $_GET['id'])) {

    $id = (int) $_GET['id'];
    $status = $_GET['status'];

    if (in_array($status, ['Disetujui', 'Ditolak', 'Menunggu'], true)) {
        $lockedCheck = $conn->prepare("SELECT 1 FROM lembur l JOIN payroll_lock pl ON pl.periode_bulan=MONTH(l.tanggal) AND pl.periode_tahun=YEAR(l.tanggal) WHERE l.id=?");
        $lockedCheck->bind_param('i', $id);
        $lockedCheck->execute();
        if ($lockedCheck->get_result()->num_rows) {
            flash('Periode lembur sudah dikunci dan tidak dapat diubah.', 'error');
            redirect('lembur.php');
        }

        $st = $conn->prepare(
            'UPDATE lembur SET status = ? WHERE id = ?'
        );

        $st->bind_param('si', $status, $id);
        $st->execute();

        flash('Status lembur diperbarui.');
    }

    redirect('lembur.php');
}

// =====================================
// FILTER BULAN DAN TAHUN
// =====================================

$month = max(1, min(12, (int) ($_GET['bulan'] ?? date('n'))));

$year = max(
    2020,
    min(2100, (int) ($_GET['tahun'] ?? date('Y')))
);

// =====================================
// MENGAMBIL DAFTAR KARYAWAN AKTIF
// =====================================

$staff = $conn->query("
    SELECT id, nama
    FROM karyawan
    WHERE status IN ('Aktif','Resign')
    ORDER BY nama
");

// =====================================
// MENGAMBIL RIWAYAT LEMBUR
// BERDASARKAN BULAN DAN TAHUN
// =====================================

$st = $conn->prepare("
    SELECT
        l.*,
        k.nama
    FROM lembur l
    JOIN karyawan k ON k.id = l.karyawan_id
    WHERE MONTH(l.tanggal) = ?
      AND YEAR(l.tanggal) = ?
    ORDER BY l.tanggal DESC, l.id DESC
");

$st->bind_param('ii', $month, $year);
$st->execute();

$rows = $st->get_result();

// =====================================
// TAMPILAN HALAMAN
// =====================================

page_header('Data Lembur', 'lembur');

?>

<div class="page-heading">
    <div>
        <h2>Data Lembur</h2>
        <p>
            Catat lembur karyawan. Hanya lembur berstatus Disetujui
            yang dihitung ke bonus lembur.
        </p>
    </div>
</div>

<!-- FORM TAMBAH LEMBUR -->

<section class="panel">

    <div class="panel-head">
        <div>
            <h3>Tambah Pengajuan / Catatan Lembur</h3>
            <p>
                Masukkan jam mulai dan selesai.
                Durasi dihitung otomatis.
            </p>
        </div>
    </div>

    <form method="post" class="form-grid">

        <?php csrf_field(); ?>

        <div class="field">
            <label>Karyawan</label>

            <select name="karyawan_id" required>
                <option value="">Pilih karyawan</option>

                <?php while ($s = $staff->fetch_assoc()): ?>

                    <option value="<?= $s['id'] ?>">
                        <?= e($s['kode_karyawan'] . ' - ' . $s['nama']) ?>
                    </option>

                <?php endwhile; ?>

            </select>
        </div>

        <div class="field">
            <label>Tanggal lembur</label>

            <input
                type="date"
                name="tanggal"
                value="<?= date('Y-m-d') ?>"
                required
            >
        </div>

        <div class="field">
            <label>Jam mulai</label>

            <input
                type="time"
                name="jam_mulai"
                required
            >
        </div>

        <div class="field">
            <label>Jam selesai</label>

            <input
                type="time"
                name="jam_selesai"
                required
            >
        </div>

        <div class="field">
            <label>Status</label>

            <select name="status">
                <option>Menunggu</option>
                <option>Disetujui</option>
                <option>Ditolak</option>
            </select>
        </div>

        <div class="field">
            <label>Keterangan</label>

            <input
                name="keterangan"
                placeholder="Alasan / pekerjaan lembur"
            >
        </div>

        <div class="form-actions">
            <button class="btn primary">
                Simpan Data Lembur
            </button>
        </div>

    </form>

</section>

<!-- RIWAYAT LEMBUR -->

<section class="panel">

    <div class="panel-head">

        <div>
            <h3>Riwayat Lembur</h3>
            <p>
                Catatan lembur berdasarkan periode yang dipilih.
            </p>
        </div>

        <!-- FILTER BULAN DAN TAHUN -->

        <form class="month-form" method="GET">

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

    <!-- PENCARIAN NAMA -->

    <div class="field" style="max-width:350px; margin-bottom:20px;">

        <label for="cariLembur">
            Cari Nama Karyawan
        </label>

        <input
            type="search"
            id="cariLembur"
            placeholder="Ketik nama karyawan..."
            autocomplete="off"
        >

    </div>

    <!-- TABEL RIWAYAT -->

    <div class="table-wrap">

        <table id="tabelLembur">

            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Karyawan</th>
                    <th>Jam</th>
                    <th>Durasi</th>
                    <th>Status</th>
                    <th>Keterangan</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($rows->num_rows): ?>

                    <?php while ($r = $rows->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <?= e(date(
                                    'd/m/Y',
                                    strtotime($r['tanggal'])
                                )) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= e($r['nama']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e(substr($r['jam_mulai'], 0, 5)) ?>
                                –
                                <?= e(substr($r['jam_selesai'], 0, 5)) ?>
                            </td>

                            <td>
                                <?= number_format(
                                    (float) $r['durasi_jam'],
                                    2,
                                    ',',
                                    '.'
                                ) ?>
                                jam
                            </td>

                            <td>

                                <span class="status <?= $r['status'] === 'Disetujui'
                                    ? 'paid'
                                    : ($r['status'] === 'Ditolak'
                                        ? 'unpaid'
                                        : 'neutral') ?>">

                                    <?= e($r['status']) ?>

                                </span>

                            </td>

                            <td>
                                <?= e($r['keterangan'] ?? '-') ?>
                            </td>

                            <td class="actions">

                                <?php if ($r['status'] !== 'Disetujui'): ?>

                                    <a
                                        class="btn small outline"
                                        href="?id=<?= $r['id'] ?>&status=Disetujui&bulan=<?= $month ?>&tahun=<?= $year ?>"
                                    >
                                        Setujui
                                    </a>

                                <?php endif; ?>

                                <?php if ($r['status'] !== 'Ditolak'): ?>

                                    <a
                                        class="btn small danger"
                                        data-confirm="Tolak data lembur ini?"
                                        href="?id=<?= $r['id'] ?>&status=Ditolak&bulan=<?= $month ?>&tahun=<?= $year ?>"
                                    >
                                        Tolak
                                    </a>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="empty">
                            Belum ada data lembur pada periode ini.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <p
        id="hasilCariLembur"
        class="empty"
        style="display:none;"
    >
        Nama karyawan tidak ditemukan.
    </p>

</section>

<!-- JAVASCRIPT PENCARIAN NAMA -->

<script>

document.getElementById('cariLembur').addEventListener('input', function () {

    const keyword = this.value.toLowerCase().trim();

    const rows = document.querySelectorAll(
        '#tabelLembur tbody tr'
    );

    let ditemukan = 0;

    rows.forEach(row => {

        const nama = row.cells[1]?.innerText.toLowerCase() || '';

        const cocok = nama.includes(keyword);

        row.style.display = cocok ? '' : 'none';

        if (cocok) {
            ditemukan++;
        }

    });

    document.getElementById('hasilCariLembur').style.display =
        ditemukan === 0 ? 'block' : 'none';

});

</script>

<?php page_footer(); ?>
