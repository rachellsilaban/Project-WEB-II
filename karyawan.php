
<?php

require 'koneksi.php';
require_login();

$active = 'karyawan';

// Memproses data karyawan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    $nama = trim($_POST['nama'] ?? '');
    $jabatan_id = (int) ($_POST['jabatan_id'] ?? 0);
    $jumlah_anak = max(0, (int) ($_POST['jumlah_anak'] ?? 0));

    $keluarga = $_POST['tunjangan_keluarga_eligible'] ?? 'Tidak';
    $telepon = trim($_POST['telepon'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $tanggal_masuk = ($_POST['tanggal_masuk'] ?? '') ?: null;
    $status = $_POST['status'] ?? 'Aktif';
    $tanggal_efektif = ($_POST['tanggal_efektif_jabatan'] ?? '') ?: $tanggal_masuk;
    $tanggal_resign = ($_POST['tanggal_resign'] ?? '') ?: null;

    if ($tanggal_efektif) {
        $lockCheck = $conn->prepare("SELECT id FROM payroll_lock WHERE periode_bulan=MONTH(?) AND periode_tahun=YEAR(?)");
        $lockCheck->bind_param('ss', $tanggal_efektif, $tanggal_efektif);
        $lockCheck->execute();
        if ($lockCheck->get_result()->num_rows) {
            flash('Tanggal efektif berada pada periode yang sudah dikunci.', 'error');
            redirect('karyawan.php');
        }
    }

    // Mengambil data jabatan dari database
    $query = $conn->prepare("
        SELECT
            nama_jabatan,
            gaji_pokok,
            tunjangan_jabatan,
            aktif
        FROM jabatan
        WHERE id = ?
    ");

    $query->bind_param('i', $jabatan_id);
    $query->execute();

    $job = $query->get_result()->fetch_assoc();

    // Validasi data karyawan
    if (
        $nama === '' ||
        !$job ||
        !$job['aktif'] ||
        !in_array($keluarga, ['Ya', 'Tidak'], true) ||
        !in_array($status, ['Aktif', 'Tidak Aktif', 'Resign'], true) ||
        !$tanggal_masuk || !valid_date($tanggal_masuk) ||
        ($tanggal_resign && !valid_date($tanggal_resign)) ||
        ($status === 'Resign' && !$tanggal_resign) ||
        ($tanggal_efektif && (!valid_date($tanggal_efektif) || $tanggal_efektif < $tanggal_masuk))
    ) {

        flash(
            'Periksa kembali data karyawan dan pilih jabatan yang aktif.',
            'error'
        );

        redirect('karyawan.php');
    }

    // Mengambil gaji dan tunjangan berdasarkan jabatan
    $gaji = (float) $job['gaji_pokok'];
    $tunjangan = (float) $job['tunjangan_jabatan'];

    try {

        if ($id > 0) {
            $oldSt = $conn->prepare("SELECT jabatan_id FROM karyawan WHERE id=?");
            $oldSt->bind_param('i', $id);
            $oldSt->execute();
            $old = $oldSt->get_result()->fetch_assoc();

            // Memperbarui data karyawan
            $query = $conn->prepare("
                UPDATE karyawan SET
                    nama = ?,
                    jabatan = ?,
                    jabatan_id = ?,
                    gaji_pokok = ?,
                    tunjangan = ?,
                    jumlah_anak = ?,
                    tunjangan_keluarga_eligible = ?,
                    telepon = ?,
                    email = ?,
                    tanggal_masuk = ?,
                    tanggal_resign = ?,
                    status = ?
                WHERE id = ?
            ");

            $query->bind_param(
                'ssiddissssssi',
                $nama,
                $job['nama_jabatan'],
                $jabatan_id,
                $gaji,
                $tunjangan,
                $jumlah_anak,
                $keluarga,
                $telepon,
                $email,
                $tanggal_masuk,
                $tanggal_resign,
                $status,
                $id
            );

        } else {

            // Menambahkan karyawan baru
            $query = $conn->prepare("
                INSERT INTO karyawan (
                    nama,
                    jabatan,
                    jabatan_id,
                    gaji_pokok,
                    tunjangan,
                    jumlah_anak,
                    tunjangan_keluarga_eligible,
                    telepon,
                    email,
                    tanggal_masuk,
                    tanggal_resign,
                    status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $query->bind_param(
                'ssiddissssss',
                $nama,
                $job['nama_jabatan'],
                $jabatan_id,
                $gaji,
                $tunjangan,
                $jumlah_anak,
                $keluarga,
                $telepon,
                $email,
                $tanggal_masuk,
                $tanggal_resign,
                $status
            );
        }

        $query->execute();

        if ($id > 0) {
            // Catat perubahan jabatan dengan tanggal efektif, bukan mengubah slip lama.
            if (!$old || (int)$old['jabatan_id'] !== $jabatan_id) {
                $hist = $conn->prepare("INSERT INTO riwayat_jabatan (karyawan_id,jabatan_id,tanggal_efektif,gaji_pokok,tunjangan_jabatan) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE jabatan_id=VALUES(jabatan_id),gaji_pokok=VALUES(gaji_pokok),tunjangan_jabatan=VALUES(tunjangan_jabatan)");
                $hist->bind_param('iisdd', $id, $jabatan_id, $tanggal_efektif, $gaji, $tunjangan);
                $hist->execute();
            }
            $audit = $conn->prepare("INSERT INTO payroll_audit(user_id,karyawan_id,aksi,detail) VALUES(?,?,?,?)");
            $action = 'Ubah data karyawan';
            $detail = 'Data karyawan/jabatan diperbarui. Tanggal efektif jabatan: ' . $tanggal_efektif;
            $audit->bind_param('iiss', $_SESSION['user_id'], $id, $action, $detail);
            $audit->execute();
            flash('Data karyawan berhasil diperbarui. Perubahan jabatan dicatat berdasarkan tanggal efektif.');
        } else {
            $newId = $conn->insert_id;
            $code = 'KRY-' . str_pad((string)$newId, 5, '0', STR_PAD_LEFT);
            $upCode = $conn->prepare("UPDATE karyawan SET kode_karyawan=? WHERE id=?");
            $upCode->bind_param('si', $code, $newId);
            $upCode->execute();
            $hist = $conn->prepare("INSERT INTO riwayat_jabatan (karyawan_id,jabatan_id,tanggal_efektif,gaji_pokok,tunjangan_jabatan) VALUES (?,?,?,?,?)");
            $hist->bind_param('iisdd', $newId, $jabatan_id, $tanggal_masuk, $gaji, $tunjangan);
            $hist->execute();
            $audit = $conn->prepare("INSERT INTO payroll_audit(user_id,karyawan_id,aksi,detail) VALUES(?,?,?,?)");
            $action = 'Tambah karyawan';
            $detail = 'Kode karyawan: ' . $code;
            $audit->bind_param('iiss', $_SESSION['user_id'], $newId, $action, $detail);
            $audit->execute();
            flash('Karyawan berhasil ditambahkan dengan kode ' . $code . '.');
        }

    } catch (mysqli_sql_exception $ex) {

        flash(
            'Data gagal disimpan. Periksa kembali data yang dimasukkan.',
            'error'
        );
    }

    redirect('karyawan.php');
}

// Mengubah status karyawan
if (isset($_GET['toggle'])) {

    $id = (int) $_GET['toggle'];

    $query = $conn->prepare("
        UPDATE karyawan
        SET status = IF(
            status = 'Aktif',
            'Tidak Aktif',
            'Aktif'
        )
        WHERE id = ?
    ");

    $query->bind_param('i', $id);
    $query->execute();

    flash('Status karyawan diperbarui.');

    redirect('karyawan.php');
}

// Mengambil data karyawan untuk diedit
$edit = null;

if (isset($_GET['edit'])) {

    $id = (int) $_GET['edit'];

    $query = $conn->prepare("
        SELECT *
        FROM karyawan
        WHERE id = ?
    ");

    $query->bind_param('i', $id);
    $query->execute();

    $edit = $query->get_result()->fetch_assoc();
}

// Mengambil daftar jabatan yang masih aktif
$jobs = $conn->query("
    SELECT
        id,
        nama_jabatan,
        gaji_pokok,
        tunjangan_jabatan
    FROM jabatan
    WHERE aktif = 1
    ORDER BY nama_jabatan
");

$jobOptions = [];

while ($job = $jobs->fetch_assoc()) {
    $jobOptions[] = $job;
}

// Pencarian berdasarkan nama atau jabatan
$q = trim($_GET['q'] ?? '');

$query = $conn->prepare("
    SELECT
        k.*,
        j.nama_jabatan,
        j.gaji_pokok AS gaji_master,
        j.tunjangan_jabatan
    FROM karyawan k
    LEFT JOIN jabatan j ON j.id = k.jabatan_id
    WHERE k.nama LIKE CONCAT('%', ?, '%')
        OR j.nama_jabatan LIKE CONCAT('%', ?, '%')
        OR k.kode_karyawan LIKE CONCAT('%', ?, '%')
    ORDER BY k.id DESC
");

$query->bind_param('sss', $q, $q, $q);
$query->execute();

$rows = $query->get_result();

// Menampilkan halaman
page_header('Data Karyawan', 'karyawan');

?>

<!-- Judul halaman -->
<div class="page-heading">

    <div>
        <h2>Data Karyawan</h2>
        <p>
            Kelola profil karyawan. Gaji pokok dan tunjangan jabatan
            ditarik otomatis dari master jabatan.
        </p>
    </div>

    <span class="pill">
        <?= $rows->num_rows ?> data ditemukan
    </span>

</div>

<!-- Form tambah dan edit karyawan -->
<section class="panel">

    <div class="panel-head">

        <div>
            <h3>
                <?= $edit ? 'Edit Karyawan' : 'Tambah Karyawan' ?>
            </h3>

            <p>
                Isi data pribadi, jabatan, dan informasi keluarga.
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
            <label>Kode Karyawan</label>
            <input value="<?= e($edit['kode_karyawan'] ?? 'Dibuat otomatis saat disimpan') ?>" readonly>
        </div>

        <div class="field">

            <label>Nama Lengkap</label>

            <input
                type="text"
                name="nama"
                required
                placeholder="Nama karyawan"
                value="<?= e($edit['nama'] ?? '') ?>"
            >

        </div>

        <div class="field">

            <label>Jabatan</label>

            <select name="jabatan_id" data-job-select required>

                <option value="">Pilih jabatan</option>

                <?php foreach ($jobOptions as $job): ?>

                    <option
                        value="<?= (int) $job['id'] ?>"
                        data-salary="<?= e($job['gaji_pokok']) ?>"
                        data-allowance="<?= e($job['tunjangan_jabatan']) ?>"
                        <?= (int) ($edit['jabatan_id'] ?? 0) === (int) $job['id'] ? 'selected' : '' ?>
                    >
                        <?= e($job['nama_jabatan']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="field">

            <label>Gaji Pokok Otomatis (Rp)</label>

            <input
                type="text"
                data-job-salary
                readonly
                value="<?= e($edit['gaji_pokok'] ?? '') ?>"
                placeholder="Terisi dari jabatan"
            >

        </div>

        <div class="field">

            <label>Tunjangan Jabatan Otomatis (Rp)</label>

            <input
                type="text"
                data-job-allowance
                readonly
                value="<?= e($edit['tunjangan'] ?? '') ?>"
                placeholder="Terisi dari jabatan"
            >

        </div>

        <div class="field">

            <label>Jumlah Anak</label>

            <input
                type="number"
                name="jumlah_anak"
                min="0"
                max="20"
                value="<?= e($edit['jumlah_anak'] ?? 0) ?>"
            >

            <small class="hint">
                Tunjangan anak dihitung otomatis berdasarkan jumlah anak.
            </small>

        </div>

        <div class="field">

            <label>Memenuhi Syarat Tunjangan Keluarga?</label>

            <select name="tunjangan_keluarga_eligible">

                <option
                    value="Tidak"
                    <?= ($edit['tunjangan_keluarga_eligible'] ?? 'Tidak') === 'Tidak' ? 'selected' : '' ?>
                >
                    Tidak
                </option>

                <option
                    value="Ya"
                    <?= ($edit['tunjangan_keluarga_eligible'] ?? '') === 'Ya' ? 'selected' : '' ?>
                >
                    Ya
                </option>

            </select>

        </div>

        <div class="field">

            <label>Nomor Telepon</label>

            <input
                type="text"
                name="telepon"
                placeholder="08xxxxxxxxxx"
                value="<?= e($edit['telepon'] ?? '') ?>"
            >

        </div>

        <div class="field">

            <label>Email</label>

            <input
                type="email"
                name="email"
                placeholder="nama@email.com"
                value="<?= e($edit['email'] ?? '') ?>"
            >

        </div>

        <div class="field">

            <label>Tanggal Masuk Kerja</label>

            <input
                type="date"
                name="tanggal_masuk"
                value="<?= e($edit['tanggal_masuk'] ?? '') ?>"
            >

        </div>

        <div class="field">
            <label>Tanggal Efektif Jabatan</label>
            <input type="date" name="tanggal_efektif_jabatan" value="<?= e(date('Y-m-d')) ?>">
            <small class="hint">Diisi saat jabatan berubah; gaji periode mengikuti tanggal ini.</small>
        </div>

        <div class="field">
            <label>Tanggal Resign (jika ada)</label>
            <input type="date" name="tanggal_resign" value="<?= e($edit['tanggal_resign'] ?? '') ?>">
        </div>

        <div class="field">

            <label>Status Karyawan</label>

            <select name="status">

                <option
                    value="Aktif"
                    <?= ($edit['status'] ?? 'Aktif') === 'Aktif' ? 'selected' : '' ?>
                >
                    Aktif
                </option>

                <option value="Tidak Aktif" <?= ($edit['status'] ?? '') === 'Tidak Aktif' ? 'selected' : '' ?>>Tidak Aktif</option>
                <option value="Resign" <?= ($edit['status'] ?? '') === 'Resign' ? 'selected' : '' ?>>Resign</option>

            </select>

        </div>

        <div class="form-actions">

            <button type="submit" class="btn primary">
                <?= $edit ? 'Simpan Perubahan' : 'Simpan Karyawan' ?>
            </button>

            <?php if ($edit): ?>

                <a href="karyawan.php" class="btn outline">
                    Batal
                </a>

            <?php endif; ?>

        </div>

    </form>

</section>

<!-- Daftar karyawan -->
<section class="panel">

    <div class="panel-head">

        <div>
            <h3>Daftar Karyawan</h3>
            <p>Data karyawan dan jabatan yang terdaftar.</p>
        </div>

        <form method="get" class="search">

            <input
                type="text"
                name="q"
                value="<?= e($q) ?>"
                placeholder="Cari kode atau nama karyawan"
            >

            <button type="submit" class="btn secondary">
                Cari
            </button>

        </form>

    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>Nama Karyawan</th>
                    <th>Jabatan</th>
                    <th>Gaji Pokok</th>
                    <th>Tunjangan Jabatan</th>
                    <th>Anak</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($rows->num_rows > 0): ?>

                    <?php while ($row = $rows->fetch_assoc()): ?>

                        <tr>

                            <td>

                                <strong>
                                    <?= e($row['nama']) ?>
                                </strong>

                                <span class="subtext">
                                    <?= e($row['kode_karyawan'] ?? '-') ?>
                                </span>
                                <span class="subtext">
                                    <?= e($row['email'] ?? '') ?>
                                </span>

                            </td>

                            <td>
                                <?= e($row['nama_jabatan'] ?? $row['jabatan']) ?>
                            </td>

                            <td>
                                <?= rupiah($row['gaji_master'] ?? $row['gaji_pokok']) ?>
                            </td>

                            <td>
                                <?= rupiah($row['tunjangan_jabatan'] ?? $row['tunjangan']) ?>
                            </td>

                            <td>
                                <?= (int) $row['jumlah_anak'] ?>
                            </td>

                            <td>

                                <span class="status <?= $row['status'] === 'Aktif' ? 'paid' : 'neutral' ?>">
                                    <?= e($row['status']) ?>
                                </span>

                            </td>

                            <td class="actions">

                                <a
                                    href="?edit=<?= (int) $row['id'] ?>"
                                    class="btn small outline"
                                >
                                    Edit
                                </a>

                                <?php if ($row['status'] !== 'Resign'): ?>
                                    <a
                                        href="?toggle=<?= (int) $row['id'] ?>"
                                        class="btn small secondary"
                                        data-confirm="Ubah status karyawan ini?"
                                    >
                                        <?= $row['status'] === 'Aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </a>
                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" class="empty">
                            Belum ada data karyawan.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

<?php page_footer(); ?>
