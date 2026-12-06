
<?php
require 'koneksi.php';
require_login();

$active = 'absensi';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $kid = (int)($_POST['karyawan_id'] ?? 0);
    $tgl = $_POST['tanggal'] ?? '';
    $masuk = ($_POST['jam_masuk'] ?? '') ?: null;
    $pulang = ($_POST['jam_pulang'] ?? '') ?: null;
    $status = $_POST['status'] ?? '';
    $ket = trim($_POST['keterangan'] ?? '');

    if (
        !$kid ||
        !valid_date($tgl) ||
        !in_array($status, ['Hadir','Izin','Sakit','Tidak Hadir','Cuti'], true) ||
        (int)(new DateTime($tgl))->format('N') > 6
    ) {
        flash('Tanggal harus hari kerja Senin–Sabtu dan data absensi harus valid.', 'error');
        redirect('absensi.php');
    }

    $lockCheck = $conn->prepare("
        SELECT id
        FROM payroll_lock
        WHERE periode_bulan = MONTH(?)
        AND periode_tahun = YEAR(?)
    ");
    $lockCheck->bind_param('ss', $tgl, $tgl);
    $lockCheck->execute();

    if ($lockCheck->get_result()->num_rows) {
        flash('Periode absensi sudah dikunci karena penggajian telah difinalisasi.', 'error');
        redirect('absensi.php');
    }

    if ($status === 'Hadir' && !$masuk) {
        flash('Jam masuk wajib diisi untuk status Hadir.', 'error');
        redirect('absensi.php');
    }

    $st = $conn->prepare("
        INSERT INTO absensi
        (karyawan_id, tanggal, jam_masuk, jam_pulang, status, keterangan)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            jam_masuk = VALUES(jam_masuk),
            jam_pulang = VALUES(jam_pulang),
            status = VALUES(status),
            keterangan = VALUES(keterangan)
    ");

    $st->bind_param('isssss', $kid, $tgl, $masuk, $pulang, $status, $ket);
    $st->execute();

    flash('Absensi berhasil disimpan.');
    redirect('absensi.php');
}

$month = max(1, min(12, (int)($_GET['bulan'] ?? date('n'))));
$year = max(2020, min(2100, (int)($_GET['tahun'] ?? date('Y'))));

$staff = $conn->query("
    SELECT id, kode_karyawan, nama
    FROM karyawan
    WHERE status IN ('Aktif','Resign')
    ORDER BY nama
");

$st = $conn->prepare("
    SELECT a.*, k.nama
    FROM absensi a
    JOIN karyawan k ON k.id = a.karyawan_id
    WHERE MONTH(a.tanggal) = ?
    AND YEAR(a.tanggal) = ?
    ORDER BY a.tanggal DESC, k.nama
");

$st->bind_param('ii', $month, $year);
$st->execute();
$rows = $st->get_result();

page_header('Data Absensi', 'absensi');
?>

<div class="page-heading">
    <div>
        <h2>Absensi Karyawan</h2>
        <p>
            Jadwal kerja Senin–Sabtu, pukul 08.00–17.00.
            Minggu merupakan hari libur.
            Keterlambatan dihitung setelah pukul 08.00.
        </p>
    </div>
</div>

<section class="panel">
    <div class="panel-head">
        <div>
            <h3>Input / Perbarui Absensi</h3>
            <p>Satu karyawan hanya memiliki satu catatan untuk setiap tanggal kerja.</p>
        </div>
    </div>

    <form method="post" class="form-grid">
        <?php csrf_field(); ?>

        <div class="field">
            <label>Karyawan</label>
            <select name="karyawan_id" required>
                <option value="">Pilih karyawan</option>
                <?php while ($s = $staff->fetch_assoc()): ?>
                    <option value="<?= (int)$s['id'] ?>">
                        <?= e($s['kode_karyawan'] . ' - ' . $s['nama']) ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div class="field">
            <label>Tanggal</label>
            <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" required>
        </div>

        <div class="field">
            <label>Jam masuk</label>
            <input type="time" name="jam_masuk">
        </div>

        <div class="field">
            <label>Jam pulang</label>
            <input type="time" name="jam_pulang">
        </div>

        <div class="field">
            <label>Status kehadiran</label>
            <select name="status" required>
                <option value="Hadir">Hadir</option>
                <option value="Izin">Izin</option>
                <option value="Sakit">Sakit</option>
                <option value="Tidak Hadir">Tidak Hadir</option>
                <option value="Cuti">Cuti</option>
            </select>
        </div>

        <div class="field">
            <label>Keterangan</label>
            <input name="keterangan" placeholder="Opsional">
        </div>

        <div class="form-actions">
            <button class="btn primary">Simpan Absensi</button>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-head">
        <div>
            <h3>Rekap Absensi</h3>
            <p>Catatan absensi pada periode yang dipilih.</p>
        </div>

        <form class="month-form">
            <div class="field">
                <label>Bulan</label>
                <select name="bulan">
                    <?php for ($i = 1; $i <= 12; $i++): ?>
                        <option value="<?= $i ?>" <?= $month === $i ? 'selected' : '' ?>>
                            <?= e(date('F', mktime(0, 0, 0, $i, 1))) ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="field">
                <label>Tahun</label>
                <input type="number" name="tahun" value="<?= $year ?>" min="2020" max="2100">
            </div>

            <button class="btn secondary">Tampilkan</button>
        </form>
    </div>

    <div class="field" style="max-width:350px; margin-bottom:20px;">
        <label for="cariAbsensi">Cari Nama Karyawan</label>
        <input
            type="search"
            id="cariAbsensi"
            placeholder="Ketik nama karyawan..."
            autocomplete="off"
        >
    </div>

    <div class="table-wrap">
        <table id="tabelAbsensi">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Karyawan</th>
                    <th>Masuk</th>
                    <th>Pulang</th>
                    <th>Terlambat</th>
                    <th>Status</th>
                    <th>Keterangan</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($rows->num_rows): ?>
                    <?php while ($r = $rows->fetch_assoc()):
                        $late = $r['status'] === 'Hadir'
                            ? late_minutes($r['jam_masuk'])
                            : 0;
                    ?>
                        <tr>
                            <td><?= e(date('d/m/Y', strtotime($r['tanggal']))) ?></td>
                            <td><strong><?= e($r['nama']) ?></strong></td>
                            <td><?= e($r['jam_masuk'] ?? '-') ?></td>
                            <td><?= e($r['jam_pulang'] ?? '-') ?></td>
                            <td>
                                <?= $late
                                    ? '<span class="status unpaid">' . (int)$late . ' menit</span>'
                                    : '-' ?>
                            </td>
                            <td>
                                <span class="status <?= $r['status'] === 'Hadir' ? 'paid' : ($r['status'] === 'Tidak Hadir' ? 'unpaid' : 'neutral') ?>">
                                    <?= e($r['status']) ?>
                                </span>
                            </td>
                            <td><?= e($r['keterangan'] ?? '-') ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty">
                            Belum ada catatan absensi untuk periode ini.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <p id="hasilCariAbsensi" class="empty" style="display:none;">
        Nama karyawan tidak ditemukan.
    </p>
</section>

<div class="callout">
    <b>Ketentuan kehadiran:</b>
    Hari kerja Senin–Sabtu dan Minggu adalah hari libur.
    Tidak ada potongan gaji pokok karena ketidakhadiran.
    Bonus kehadiran diberikan sebesar Rp250.000 hanya jika
    karyawan hadir penuh selama seluruh hari kerja dalam bulan tersebut.
    Keterlambatan dan potongan BPJS tetap mengikuti aturan penggajian.
</div>

<script>
document.getElementById('cariAbsensi').addEventListener('input', function () {
    const keyword = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('#tabelAbsensi tbody tr');
    let ditemukan = 0;

    rows.forEach(row => {
        const nama = row.cells[1]?.innerText.toLowerCase() || '';
        const cocok = nama.includes(keyword);

        row.style.display = cocok ? '' : 'none';

        if (cocok) ditemukan++;
    });

    document.getElementById('hasilCariAbsensi').style.display =
        ditemukan === 0 ? 'block' : 'none';
});
</script>

<?php page_footer(); ?>
