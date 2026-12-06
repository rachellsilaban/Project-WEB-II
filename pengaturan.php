
<?php

require 'koneksi.php';
require_login();

$active = 'pengaturan';

/*
|--------------------------------------------------------------------------
| DAFTAR PENGATURAN PAYROLL
|--------------------------------------------------------------------------
*/

$groups = [

    'Tunjangan dan Penghasilan' => [
        'tunjangan_makan_bulanan' => [
            'label' => 'Tunjangan makan',
            'unit' => 'Rp / bulan',
            'step' => '1000',
            'description' => 'Tunjangan makan tetap setiap bulan.'
        ],
        'tunjangan_transport_bulanan' => [
            'label' => 'Tunjangan transportasi',
            'unit' => 'Rp / bulan',
            'step' => '1000',
            'description' => 'Tunjangan transportasi tetap setiap bulan.'
        ],
        'tunjangan_keluarga_bulanan' => [
            'label' => 'Tunjangan keluarga',
            'unit' => 'Rp / bulan',
            'step' => '1000',
            'description' => 'Diberikan kepada karyawan yang memenuhi syarat.'
        ],
        'tunjangan_anak_per_anak' => [
            'label' => 'Tunjangan anak',
            'unit' => 'Rp / anak',
            'step' => '1000',
            'description' => 'Nominal dikalikan jumlah anak yang ditanggung.'
        ],
        'bonus_kehadiran_bulanan' => [
            'label' => 'Bonus kehadiran',
            'unit' => 'Rp / bulan',
            'step' => '1000',
            'description' => 'Diberikan jika karyawan memenuhi syarat kehadiran penuh.'
        ],
        'tarif_lembur_per_jam' => [
            'label' => 'Tarif lembur',
            'unit' => 'Rp / jam',
            'step' => '1000',
            'description' => 'Dihitung dari lembur yang sudah disetujui.'
        ]
    ],

    'Potongan dan Pajak' => [
        'potongan_terlambat_per_menit' => [
            'label' => 'Potongan keterlambatan',
            'unit' => 'Rp / menit',
            'step' => '100',
            'description' => 'Total menit terlambat dikalikan tarif per menit.'
        ],
        'bpjs_kesehatan_persen' => [
            'label' => 'BPJS Kesehatan',
            'unit' => '%',
            'step' => '0.01',
            'description' => 'Persentase iuran karyawan sesuai dasar perhitungan yang berlaku.'
        ],
        'bpjs_tk_persen' => [
            'label' => 'BPJS Ketenagakerjaan',
            'unit' => '%',
            'step' => '0.01',
            'description' => 'Persentase iuran karyawan sesuai program dan dasar perhitungan.'
        ]
    ]

];

/*
|--------------------------------------------------------------------------
| SIMPAN PENGATURAN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    if (isset($_POST['simpan_pengaturan'])) {

        $conn->begin_transaction();

        try {

            foreach ($groups as $group) {

                foreach ($group as $key => $config) {

                    $raw = trim($_POST[$key] ?? '');

                    if ($raw === '' || !is_numeric($raw)) {
                        throw new Exception(
                            'Nilai ' . $config['label'] . ' tidak valid.'
                        );
                    }

                    $value = (float) $raw;

                    if ($value < 0) {
                        throw new Exception(
                            $config['label'] . ' tidak boleh negatif.'
                        );
                    }

                    if (
                        strpos($key, '_persen') !== false &&
                        $value > 100
                    ) {
                        throw new Exception(
                            'Persentase tidak boleh lebih dari 100%.'
                        );
                    }

                    // Update jika sudah tersedia
                    $check = $conn->prepare(
                        'SELECT nama FROM pengaturan_payroll WHERE nama = ?'
                    );

                    $check->bind_param('s', $key);
                    $check->execute();

                    $result = $check->get_result();

                    if ($result->num_rows > 0) {

                        $st = $conn->prepare(
                            'UPDATE pengaturan_payroll
                             SET nilai = ?
                             WHERE nama = ?'
                        );

                        $st->bind_param('ds', $value, $key);

                    } else {

                        $st = $conn->prepare(
                            'INSERT INTO pengaturan_payroll (nama, nilai)
                             VALUES (?, ?)'
                        );

                        $st->bind_param('sd', $key, $value);
                    }

                    $st->execute();

                    // Catatan riwayat perubahan
                    $audit = $conn->prepare(
                        'INSERT INTO payroll_audit
                         (user_id, aksi, detail)
                         VALUES (?, ?, ?)'
                    );

                    $action = 'Ubah pengaturan payroll';
                    $detail = $key . ' = ' . $value;

                    $audit->bind_param(
                        'iss',
                        $_SESSION['user_id'],
                        $action,
                        $detail
                    );

                    $audit->execute();
                }
            }

            $conn->commit();

            flash('Pengaturan payroll berhasil disimpan.');
            redirect('pengaturan.php');

        } catch (Throwable $e) {

            $conn->rollback();

            flash(
                'Gagal menyimpan pengaturan: ' . $e->getMessage(),
                'error'
            );

            redirect('pengaturan.php');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SIMPAN AKUN ADMINISTRATOR
    |--------------------------------------------------------------------------
    */

    if (isset($_POST['simpan_akun'])) {

        $nama = trim($_POST['nama'] ?? '');
        $pass = $_POST['password'] ?? '';
        $confirm = $_POST['konfirmasi'] ?? '';

        if ($nama === '') {
            flash('Nama administrator wajib diisi.', 'error');
            redirect('pengaturan.php');
        }

        if ($pass !== '') {

            if (strlen($pass) < 8 || $pass !== $confirm) {
                flash(
                    'Password minimal 8 karakter dan konfirmasi harus sama.',
                    'error'
                );

                redirect('pengaturan.php');
            }

            $hash = password_hash($pass, PASSWORD_DEFAULT);

            $st = $conn->prepare(
                'UPDATE users SET nama = ?, password = ? WHERE id = ?'
            );

            $st->bind_param(
                'ssi',
                $nama,
                $hash,
                $_SESSION['user_id']
            );

        } else {

            $st = $conn->prepare(
                'UPDATE users SET nama = ? WHERE id = ?'
            );

            $st->bind_param(
                'si',
                $nama,
                $_SESSION['user_id']
            );
        }

        $st->execute();

        $_SESSION['nama'] = $nama;

        flash('Profil administrator berhasil diperbarui.');
        redirect('pengaturan.php');
    }
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA JABATAN
|--------------------------------------------------------------------------
*/

$jabatanList = $conn->query(
    'SELECT id, nama_jabatan, tunjangan_jabatan
     FROM jabatan
     ORDER BY id ASC'
);

page_header('Pengaturan', 'pengaturan');

?>

<div class="page-heading">
    <div>
        <h2>Pengaturan Payroll</h2>
        <p>
            Kelola seluruh tunjangan, bonus, potongan, pajak,
            dan tunjangan berdasarkan jabatan.
        </p>
    </div>
</div>

<!-- PENGATURAN KOMPONEN PAYROLL -->

<form method="post">

    <?php csrf_field(); ?>

    <input type="hidden" name="simpan_pengaturan" value="1">

    <?php foreach ($groups as $groupName => $settings): ?>

        <section class="panel">

            <div class="panel-head">
                <div>
                    <h3><?= e($groupName) ?></h3>
                    <p>Ubah nilai sesuai kebijakan perusahaan.</p>
                </div>
            </div>

            <div class="form-grid">

                <?php foreach ($settings as $key => $config): ?>

                    <div class="field">

                        <label>
                            <?= e($config['label']) ?>
                        </label>

                        <input
                            type="number"
                            name="<?= e($key) ?>"
                            min="0"
                            step="<?= e($config['step']) ?>"
                            value="<?= e(setting($conn, $key, 0)) ?>"
                            required
                        >

                        <small class="hint">
                            <?= e($config['unit']) ?>.
                            <?= e($config['description']) ?>
                        </small>

                    </div>

                <?php endforeach; ?>

            </div>

        </section>

    <?php endforeach; ?>

    <div class="form-actions">
        <button type="submit" class="btn primary">
            Simpan Semua Pengaturan
        </button>
    </div>

</form>

<!-- PENJELASAN PERHITUNGAN -->

<section class="panel">

    <div class="panel-head">
        <div>
            <h3>Penjelasan Perhitungan Gaji</h3>
            <p>Referensi cara sistem menghitung gaji karyawan.</p>
        </div>
    </div>

    <div class="panel-body">

        <div class="metric-list">

            <div class="metric">
                <span>Tunjangan anak</span>
                <b>Nominal per anak × jumlah anak</b>
            </div>

            <div class="metric">
                <span>Bonus lembur</span>
                <b>Jam lembur disetujui × tarif lembur</b>
            </div>

            <div class="metric">
                <span>Bonus kehadiran</span>
                <b>Plafon bonus jika memenuhi syarat kehadiran penuh</b>
            </div>

            <div class="metric">
                <span>Potongan terlambat</span>
                <b>Total menit terlambat × tarif per menit</b>
            </div>

            <div class="metric">
                <span>Potongan tidak hadir</span>
                <b>Gaji pokok ÷ hari kerja × hari tidak hadir</b>
            </div>

            <div class="metric">
                <span>BPJS Kesehatan</span>
                <b>Dasar iuran × persentase karyawan</b>
            </div>

            <div class="metric">
                <span>BPJS Ketenagakerjaan</span>
                <b>Dasar iuran × persentase karyawan</b>
            </div>

            <div class="metric">
                <span>PPh 21</span>
                <b>Perhitungan pajak otomatis sesuai ketentuan yang berlaku</b>
            </div>

            <div class="metric">
                <span>Hari kerja</span>
                <b>Senin–Jumat</b>
            </div>

        </div>

    </div>

</section>

<!-- AKUN ADMINISTRATOR -->

<section class="panel">

    <div class="panel-head">
        <div>
            <h3>Akun Administrator</h3>
            <p>Ubah nama dan password administrator.</p>
        </div>
    </div>

    <form method="post" class="form-grid">

        <?php csrf_field(); ?>

        <input type="hidden" name="simpan_akun" value="1">

        <div class="field">
            <label>Nama administrator</label>

            <input
                name="nama"
                value="<?= e($_SESSION['nama'] ?? 'Administrator') ?>"
                required
            >
        </div>

        <div class="field">
            <label>Username</label>

            <input
                value="<?= e($_SESSION['username'] ?? 'admin') ?>"
                readonly
            >
        </div>

        <div class="field">
            <label>Password baru</label>

            <input
                type="password"
                name="password"
                minlength="8"
                placeholder="Kosongkan jika tidak diubah"
            >
        </div>

        <div class="field">
            <label>Konfirmasi password</label>

            <input
                type="password"
                name="konfirmasi"
                minlength="8"
                placeholder="Ulangi password baru"
            >
        </div>

        <div class="form-actions">
            <button class="btn primary" type="submit">
                Simpan Akun
            </button>
        </div>

    </form>

</section>

<div class="callout">
    <b>Catatan:</b>
    Pengaturan ini menyimpan nilai untuk digunakan oleh proses
    penggajian berikutnya. Hari kerja tetap Senin sampai Jumat.
    Perubahan tarif tidak otomatis mengubah slip gaji yang sudah
    tersimpan.
</div>

<?php page_footer(); ?>
