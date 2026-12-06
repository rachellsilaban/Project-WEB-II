
<?php

require 'koneksi.php';
require_login();

$active = 'jabatan';

// Memproses form tambah dan edit jabatan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    $nama = trim($_POST['nama_jabatan'] ?? '');
    $gaji = money_input('gaji_pokok');
    $tunjangan = money_input('tunjangan_jabatan');
    $aktif = (int) ($_POST['aktif'] ?? 1);
    $tanggal_efektif = ($_POST['tanggal_efektif'] ?? '') ?: date('Y-m-d');

    // Memeriksa data yang dimasukkan
    if (
        $nama === '' ||
        $gaji <= 0 ||
        !in_array($aktif, [0, 1], true) ||
        !valid_date($tanggal_efektif)
    ) {
        flash('Nama jabatan dan gaji pokok wajib diisi.', 'error');
        redirect('jabatan.php');
    }

    $lockCheck = $conn->prepare("SELECT id FROM payroll_lock WHERE periode_bulan=MONTH(?) AND periode_tahun=YEAR(?)");
    $lockCheck->bind_param('ss', $tanggal_efektif, $tanggal_efektif);
    $lockCheck->execute();
    if ($lockCheck->get_result()->num_rows) {
        flash('Tanggal efektif berada pada periode yang sudah dikunci.', 'error');
        redirect('jabatan.php');
    }

    try {

        if ($id > 0) {

            // Memperbarui data jabatan
            $query = $conn->prepare("
                UPDATE jabatan
                SET nama_jabatan = ?,
                    gaji_pokok = ?,
                    tunjangan_jabatan = ?,
                    aktif = ?
                WHERE id = ?
            ");

            $query->bind_param(
                'sddii',
                $nama,
                $gaji,
                $tunjangan,
                $aktif,
                $id
            );

            $query->execute();

            // Menyesuaikan data jabatan pada karyawan
            $query = $conn->prepare("
                UPDATE karyawan
                SET jabatan = ?,
                    gaji_pokok = ?,
                    tunjangan = ?
                WHERE jabatan_id = ?
            ");

            $query->bind_param(
                'sddi',
                $nama,
                $gaji,
                $tunjangan,
                $id
            );

            $query->execute();

            // Simpan perubahan gaji jabatan sebagai histori dengan tanggal efektif.
            $staffQuery = $conn->prepare("SELECT id,tanggal_masuk FROM karyawan WHERE jabatan_id=? AND status IN ('Aktif','Resign')");
            $staffQuery->bind_param('i', $id);
            $staffQuery->execute();
            $staffRows = $staffQuery->get_result();
            $history = $conn->prepare("INSERT INTO riwayat_jabatan(karyawan_id,jabatan_id,tanggal_efektif,gaji_pokok,tunjangan_jabatan) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE gaji_pokok=VALUES(gaji_pokok),tunjangan_jabatan=VALUES(tunjangan_jabatan)");
            while ($staffRow = $staffRows->fetch_assoc()) {
                $effective = max($tanggal_efektif, $staffRow['tanggal_masuk']);
                $history->bind_param('iisdd', $staffRow['id'], $id, $effective, $gaji, $tunjangan);
                $history->execute();
            }
            $audit = $conn->prepare("INSERT INTO payroll_audit(user_id,aksi,detail) VALUES(?,?,?)");
            $action = 'Ubah master jabatan';
            $detail = $nama . '; gaji=' . $gaji . '; tunjangan=' . $tunjangan . '; efektif=' . $tanggal_efektif;
            $audit->bind_param('iss', $_SESSION['user_id'], $action, $detail);
            $audit->execute();

            flash('Data jabatan diperbarui. Perubahan nominal dicatat dengan tanggal efektif.');

        } else {

            // Menambahkan jabatan baru
            $query = $conn->prepare("
                INSERT INTO jabatan (
                    nama_jabatan,
                    gaji_pokok,
                    tunjangan_jabatan,
                    aktif
                ) VALUES (?, ?, ?, ?)
            ");

            $query->bind_param(
                'sddi',
                $nama,
                $gaji,
                $tunjangan,
                $aktif
            );

            $query->execute();

            flash('Jabatan berhasil ditambahkan.');
        }

    } catch (mysqli_sql_exception $ex) {

        flash(
            'Nama jabatan sudah digunakan atau data tidak dapat disimpan.',
            'error'
        );
    }

    redirect('jabatan.php');
}

// Mengubah status aktif dan tidak aktif
if (isset($_GET['toggle'])) {

    $id = (int) $_GET['toggle'];

    $query = $conn->prepare("
        UPDATE jabatan
        SET aktif = IF(aktif = 1, 0, 1)
        WHERE id = ?
    ");

    $query->bind_param('i', $id);
    $query->execute();

    flash('Status jabatan diperbarui.');

    redirect('jabatan.php');
}

// Mengambil data jabatan untuk diedit
$edit = null;

if (isset($_GET['edit'])) {

    $id = (int) $_GET['edit'];

    $query = $conn->prepare("
        SELECT *
        FROM jabatan
        WHERE id = ?
    ");

    $query->bind_param('i', $id);
    $query->execute();

    $edit = $query->get_result()->fetch_assoc();
}

// Mengambil seluruh daftar jabatan
$rows = $conn->query("
    SELECT
        j.*,
        COUNT(k.id) AS jumlah_karyawan
    FROM jabatan j
    LEFT JOIN karyawan k ON k.jabatan_id = j.id
    GROUP BY j.id
    ORDER BY j.aktif DESC, j.nama_jabatan
");

// Menampilkan halaman
page_header('Data Jabatan', 'jabatan');

?>

<!-- Judul halaman -->
<div class="page-heading">

    <div>
        <h2>Master Jabatan</h2>
        <p>
            Gaji pokok dan tunjangan jabatan otomatis mengikuti
            pilihan jabatan karyawan.
        </p>
    </div>

</div>

<!-- Form tambah dan edit jabatan -->
<section class="panel">

    <div class="panel-head">

        <div>
            <h3>
                <?= $edit ? 'Ubah Jabatan' : 'Tambah Jabatan' ?>
            </h3>

            <p>
                Nominal di sini akan menjadi acuan saat data karyawan dipilih.
            </p>
        </div>

    </div>

    <form method="post" class="form-grid">

        <?php csrf_field(); ?>

        <input
            type="hidden"
            name="id"
            value="<?= e($edit['id'] ?? '') ?>"
        >

        <div class="field">

            <label>Nama Jabatan</label>

            <input
                type="text"
                name="nama_jabatan"
                placeholder="Contoh: Supervisor"
                value="<?= e($edit['nama_jabatan'] ?? '') ?>"
                required
            >

        </div>

        <div class="field">

            <label>Gaji Pokok per Bulan (Rp)</label>

            <input
                type="number"
                name="gaji_pokok"
                min="1"
                step="0"
                value="<?= e($edit['gaji_pokok'] ?? '') ?>"
                required
            >

        </div>

        <div class="field">

            <label>Tunjangan Jabatan per Bulan (Rp)</label>

            <input
                type="number"
                name="tunjangan_jabatan"
                min="0"
                step="0"
                value="<?= e($edit['tunjangan_jabatan'] ?? '0') ?>"
            >

        </div>

        <div class="field">
            <label>Tanggal Efektif Perubahan</label>
            <input type="date" name="tanggal_efektif" value="<?= e(date('Y-m-d')) ?>" required>
            <small class="hint">Perubahan gaji/tunjangan jabatan berlaku mulai tanggal ini.</small>
        </div>

        <div class="field">

            <label>Status</label>

            <select name="aktif">

                <option
                    value="1"
                    <?= ($edit['aktif'] ?? 1) == 1 ? 'selected' : '' ?>
                >
                    Aktif
                </option>

                <option
                    value="0"
                    <?= isset($edit['aktif']) && (int) $edit['aktif'] === 0 ? 'selected' : '' ?>
                >
                    Tidak Aktif
                </option>

            </select>

        </div>

        <div class="form-actions">

            <button type="submit" class="btn primary">
                <?= $edit ? 'Simpan Perubahan' : 'Simpan Jabatan' ?>
            </button>

            <?php if ($edit): ?>

                <a href="jabatan.php" class="btn outline">
                    Batal
                </a>

            <?php endif; ?>

        </div>

    </form>

</section>

<!-- Daftar jabatan -->
<section class="panel">

    <div class="panel-head">

        <div>
            <h3>Daftar Jabatan</h3>

            <p>
                <?= $rows->num_rows ?> jabatan terdaftar.
            </p>
        </div>

    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Jabatan</th>
                    <th>Gaji Pokok</th>
                    <th>Tunjangan Jabatan</th>
                    <th>Karyawan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>

                <?php while ($row = $rows->fetch_assoc()): ?>

                    <tr>

                        <td>
                            <strong>
                                <?= e($row['nama_jabatan']) ?>
                            </strong>
                        </td>

                        <td>
                            <?= rupiah($row['gaji_pokok']) ?>
                        </td>

                        <td>
                            <?= rupiah($row['tunjangan_jabatan']) ?>
                        </td>

                        <td>
                            <?= (int) $row['jumlah_karyawan'] ?> orang
                        </td>

                        <td>

                            <span class="status <?= $row['aktif'] ? 'paid' : 'neutral' ?>">
                                <?= $row['aktif'] ? 'Aktif' : 'Tidak Aktif' ?>
                            </span>

                        </td>

                        <td class="actions">

                            <a
                                href="?edit=<?= (int) $row['id'] ?>"
                                class="btn small outline"
                            >
                                Edit
                            </a>

                            <a
                                href="?toggle=<?= (int) $row['id'] ?>"
                                class="btn small secondary"
                                data-confirm="Ubah status jabatan ini?"
                            >
                                <?= $row['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                            </a>

                        </td>

                    </tr>

                <?php endwhile; ?>

            </tbody>

        </table>

    </div>

</section>

<?php page_footer(); ?>
