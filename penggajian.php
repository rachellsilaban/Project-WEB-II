
<?php
require 'koneksi.php';
require_login();

$active = 'penggajian';

$month = max(1, min(12, (int) ($_GET['bulan'] ?? date('n'))));
$year = max(2020, min(2100, (int) ($_GET['tahun'] ?? date('Y'))));

// ==========================================
// FUNGSI MENGAMBIL DATA PERHITUNGAN GAJI
// ==========================================

function hitungKomponenGaji($conn, $kid, $m, $y, $karyawan)
{
    $start = sprintf('%04d-%02d-01', $y, $m);
    $end = date('Y-m-t', strtotime($start));
    $employmentStart = max($start, $karyawan['tanggal_masuk'] ?: $start);
    $employmentEnd = !empty($karyawan['tanggal_resign'])
        ? min($end, $karyawan['tanggal_resign'])
        : $end;

    if ($employmentStart > $employmentEnd) {
        throw new RuntimeException('Karyawan belum mulai bekerja atau sudah resign sebelum periode ini.');
    }

    $workdays = workdays_in_month($y, $m, $employmentStart);
    if (!empty($karyawan['tanggal_resign']) && $karyawan['tanggal_resign'] < $end) {
        $workdays = 0;
        $cursor = new DateTime($employmentStart);
        $last = new DateTime($employmentEnd);
        while ($cursor <= $last) {
            if ((int)$cursor->format('N') <= 6) $workdays++;
            $cursor->modify('+1 day');
        }
    }

    $hadir = 0;
    $absent = 0;
    $late = 0;
    $overtime = 0;

    // Ambil absensi sesuai periode
    $st = $conn->prepare("
        SELECT jam_masuk, status
        FROM absensi
        WHERE karyawan_id = ?
          AND tanggal BETWEEN ? AND ?
    ");

    $st->bind_param('iss', $kid, $employmentStart, $employmentEnd);
    $st->execute();

    $result = $st->get_result();

    while ($a = $result->fetch_assoc()) {
        if ($a['status'] === 'Hadir') {
            $hadir++;
            $late += late_minutes($a['jam_masuk']);
        } elseif ($a['status'] === 'Tidak Hadir') {
            $absent++;
        }
    }

    // Semua hari kerja dalam masa kerja harus memiliki catatan absensi.
    $expectedDays = [];
    $cursor = new DateTime($employmentStart);
    $lastDay = new DateTime($employmentEnd);
    while ($cursor <= $lastDay) {
        if ((int)$cursor->format('N') <= 6) {
            $expectedDays[] = $cursor->format('Y-m-d');
        }
        $cursor->modify('+1 day');
    }
    $recordedDays = [];
    $st = $conn->prepare("SELECT tanggal FROM absensi WHERE karyawan_id=? AND tanggal BETWEEN ? AND ?");
    $st->bind_param('iss', $kid, $employmentStart, $employmentEnd);
    $st->execute();
    $resAbs = $st->get_result();
    while ($rowAbs = $resAbs->fetch_assoc()) $recordedDays[] = $rowAbs['tanggal'];
    $missingDays = array_diff($expectedDays, $recordedDays);
    if ($missingDays) {
        throw new RuntimeException('Absensi belum lengkap. Masih ada ' . count($missingDays) . ' hari kerja tanpa catatan.');
    }

    // Ambil lembur yang disetujui sesuai periode
    $st = $conn->prepare("
        SELECT COALESCE(SUM(durasi_jam), 0) AS total_jam
        FROM lembur
        WHERE karyawan_id = ?
          AND tanggal BETWEEN ? AND ?
          AND status = 'Disetujui'
    ");

    $st->bind_param('iss', $kid, $employmentStart, $employmentEnd);
    $st->execute();

    $overtime = (float) $st->get_result()->fetch_assoc()['total_jam'];

    // Gaji dan tunjangan jabatan mengikuti riwayat jabatan sesuai tanggal efektif.
    // Nilai bulanan dibobot berdasarkan jumlah hari kerja pada masing-masing masa jabatan.
    $base = 0;
    $allowJob = 0;
    $monthWorkdays = workdays_in_month($y, $m, null);
    $cursor = new DateTime($employmentStart);
    $lastRoleDay = new DateTime($employmentEnd);
    while ($cursor <= $lastRoleDay) {
        if ((int)$cursor->format('N') <= 6) {
            $day = $cursor->format('Y-m-d');
            $role = $conn->prepare("SELECT gaji_pokok,tunjangan_jabatan FROM riwayat_jabatan WHERE karyawan_id=? AND tanggal_efektif<=? ORDER BY tanggal_efektif DESC LIMIT 1");
            $role->bind_param('is', $kid, $day);
            $role->execute();
            $roleRow = $role->get_result()->fetch_assoc();
            $dayBase = $roleRow ? (float)$roleRow['gaji_pokok'] : (float)$karyawan['gaji_pokok'];
            $dayAllow = $roleRow ? (float)$roleRow['tunjangan_jabatan'] : (float)$karyawan['tunjangan_jabatan'];
            $base += $monthWorkdays > 0 ? $dayBase / $monthWorkdays : 0;
            $allowJob += $monthWorkdays > 0 ? $dayAllow / $monthWorkdays : 0;
        }
        $cursor->modify('+1 day');
    }
    $factor = $monthWorkdays > 0 ? min(1, $workdays / $monthWorkdays) : 0;

    // Pengaturan perusahaan
    $meal = (float) setting($conn, 'tunjangan_makan_bulanan', 0) * $factor;
    $transport = (float) setting($conn, 'tunjangan_transport_bulanan', 0) * $factor;
    $familySetting = (float) setting($conn, 'tunjangan_keluarga_bulanan', 0);
    $childSetting = (float) setting($conn, 'tunjangan_anak_per_anak', 0);

    $attendanceSetting = (float) setting($conn, 'bonus_kehadiran_bulanan', 0);
    $overtimeRate = (float) setting($conn, 'tarif_lembur_per_jam', 0);
    $lateRate = (float) setting($conn, 'potongan_terlambat_per_menit', 0);

    // Tunjangan keluarga
    $family = $karyawan['tunjangan_keluarga_eligible'] === 'Ya'
        ? $familySetting * $factor
        : 0;

    // Tunjangan anak
    $child = (int) $karyawan['jumlah_anak'] * $childSetting * $factor;

    // Bonus kehadiran hanya diberikan jika hadir penuh
        $attendanceBonus = 0;

        if ($workdays > 0 && $hadir === $workdays) {
            $attendanceBonus = $attendanceSetting;
        }

    // Bonus lembur
    $overtimeBonus = $overtime * $overtimeRate;

    // BPJS
    $bpjsKesRate = setting($conn, 'bpjs_kesehatan_persen', 1) / 100;
    $bpjsTkRate = setting($conn, 'bpjs_tk_persen', 2) / 100;
    $bpjsKes = round($base * $bpjsKesRate);
    $bpjsTk = round($base * $bpjsTkRate);

    // Potongan keterlambatan
    $lateDeduction = $late * $lateRate;

    // Potongan ketidakhadiran dihapus
        $absenceDeduction = 0;

    return [
        'hari_kerja' => $workdays,
        'hari_hadir' => $hadir,
        'hari_tidak_hadir' => $absent,
        'menit_terlambat' => $late,
        'jam_lembur' => $overtime,

        'gaji_pokok' => $base,
        'tunjangan_jabatan' => $allowJob,
        'tunjangan_makan' => $meal,
        'tunjangan_transportasi' => $transport,
        'tunjangan_keluarga' => $family,
        'tunjangan_anak' => $child,

        'bonus_kehadiran' => $attendanceBonus,
        'bonus_lembur' => $overtimeBonus,

        'bpjs_kesehatan' => $bpjsKes,
        'bpjs_tk' => $bpjsTk,

        'potongan_terlambat' => $lateDeduction,
        'potongan_tidak_hadir' => $absenceDeduction
    ];
}

// ==========================================
// PROSES MEMBUAT PENGGAJIAN
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kunci_periode'])) {
    verify_csrf();
    $mLock = (int)($_POST['periode_bulan'] ?? 0);
    $yLock = (int)($_POST['periode_tahun'] ?? 0);
    $endLock = DateTime::createFromFormat('!Y-n-j', $yLock . '-' . $mLock . '-1');
    if (!$endLock || $mLock < 1 || $mLock > 12) {
        flash('Periode tidak valid.', 'error');
        redirect('penggajian.php');
    }
    $endLock->modify('last day of this month');
    if ($endLock >= new DateTime(date('Y-m-01'))) {
        flash('Periode belum selesai sehingga belum dapat dikunci.', 'error');
        redirect("penggajian.php?bulan=$mLock&tahun=$yLock");
    }
    $check = $conn->prepare("SELECT COUNT(*) AS total FROM karyawan k JOIN jabatan j ON j.id=k.jabatan_id AND j.aktif=1 WHERE k.tanggal_masuk<=? AND (k.tanggal_resign IS NULL OR k.tanggal_resign>=?) AND k.status IN ('Aktif','Resign') AND NOT EXISTS (SELECT 1 FROM penggajian p WHERE p.karyawan_id=k.id AND p.periode_bulan=? AND p.periode_tahun=?)");
    $firstDay = sprintf('%04d-%02d-01', $yLock, $mLock);
    $lastDate = $endLock->format('Y-m-d');
    $check->bind_param('ssii', $lastDate, $firstDay, $mLock, $yLock);
    $check->execute();
    if ((int)$check->get_result()->fetch_assoc()['total'] > 0) {
        flash('Belum semua karyawan yang memenuhi syarat memiliki transaksi gaji. Periode belum dapat dikunci.', 'error');
        redirect("penggajian.php?bulan=$mLock&tahun=$yLock");
    }
    $lock = $conn->prepare("INSERT IGNORE INTO payroll_lock(periode_bulan,periode_tahun,dikunci_oleh) VALUES(?,?,?)");
    $lock->bind_param('iii', $mLock, $yLock, $_SESSION['user_id']);
    $lock->execute();
    $audit = $conn->prepare("INSERT INTO payroll_audit(user_id,aksi,detail) VALUES(?,?,?)");
    $action = 'Kunci periode payroll';
    $detail = sprintf('Periode %02d/%04d dikunci.', $mLock, $yLock);
    $audit->bind_param('iss', $_SESSION['user_id'], $action, $detail);
    $audit->execute();
    flash('Periode penggajian berhasil dikunci.');
    redirect("penggajian.php?bulan=$mLock&tahun=$yLock");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buat_gaji'])) {
    verify_csrf();

    $kid = (int) ($_POST['karyawan_id'] ?? 0);
    $m = (int) ($_POST['periode_bulan'] ?? 0);
    $y = (int) ($_POST['periode_tahun'] ?? 0);
    $tanggal = $_POST['tanggal'] ?? '';

    $bonusKinerja = money_input('bonus_kinerja');
    $kasbon = money_input('pot_kasbon');
    $potPph21 = money_input('pot_pph21');
    $potLainnya = money_input('pot_lainnya');
    $catatan = trim($_POST['catatan'] ?? '');

    if (
        !$kid ||
        $m < 1 || $m > 12 ||
        $y < 2020 || $y > 2100 ||
        !valid_date($tanggal) ||
        $bonusKinerja < 0 ||
        $kasbon < 0 ||
        $potPph21 < 0 ||
        $potLainnya < 0
    ) {
        flash('Periksa karyawan, periode, tanggal, dan nominal penggajian.', 'error');
        redirect("penggajian.php?bulan=$month&tahun=$year");
    }

    // Penggajian hanya untuk bulan yang sudah selesai.
    $periodEnd = new DateTime(sprintf('%04d-%02d-01', $y, $m));
    $periodEnd->modify('last day of this month');
    $currentMonthStart = new DateTime(date('Y-m-01'));
    if ($periodEnd >= $currentMonthStart) {
        flash('Periode belum selesai. Penggajian hanya dapat dilakukan setelah bulan berakhir.', 'error');
        redirect("penggajian.php?bulan=$m&tahun=$y");
    }

    // Cegah pemrosesan periode yang sudah dikunci.
    $lock = $conn->prepare("SELECT id FROM payroll_lock WHERE periode_bulan=? AND periode_tahun=?");
    $lock->bind_param('ii', $m, $y);
    $lock->execute();
    if ($lock->get_result()->num_rows) {
        flash('Periode penggajian sudah dikunci dan tidak dapat diubah.', 'error');
        redirect("penggajian.php?bulan=$m&tahun=$y");
    }

    // Ambil data karyawan
    $st = $conn->prepare("
        SELECT
            k.id,
            k.nama,
            k.jumlah_anak,
            k.tunjangan_keluarga_eligible,
            k.tanggal_masuk,
            k.tanggal_resign,
            k.kode_karyawan,
            j.nama_jabatan,
            j.gaji_pokok,
            j.tunjangan_jabatan
        FROM karyawan k
        JOIN jabatan j ON j.id = k.jabatan_id
        WHERE k.id = ?
          AND k.status IN ('Aktif','Resign')
          AND k.tanggal_masuk <= LAST_DAY(CONCAT(?, '-', LPAD(?,2,'0'), '-01'))
          AND (k.tanggal_resign IS NULL OR k.tanggal_resign >= CONCAT(?, '-', LPAD(?,2,'0'), '-01'))
          AND j.aktif = 1
    ");

    $st->bind_param('iiiii', $kid, $y, $m, $y, $m);
    $st->execute();

    $k = $st->get_result()->fetch_assoc();

    if (!$k) {
        flash('Karyawan tidak ditemukan atau tidak aktif.', 'error');
        redirect("penggajian.php?bulan=$month&tahun=$year");
    }

    // Hitung seluruh komponen berdasarkan periode
    try {
        $v = hitungKomponenGaji($conn, $kid, $m, $y, $k);
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
        redirect("penggajian.php?bulan=$m&tahun=$y");
    }

    $base = $v['gaji_pokok'];

    $allowances =
        $v['tunjangan_jabatan'] +
        $v['tunjangan_makan'] +
        $v['tunjangan_transportasi'] +
        $v['tunjangan_keluarga'] +
        $v['tunjangan_anak'];

    $bonuses =
        $bonusKinerja +
        $v['bonus_kehadiran'] +
        $v['bonus_lembur'];

    $deductions =
        $v['bpjs_kesehatan'] +
        $v['bpjs_tk'] +
        $v['potongan_terlambat'] +
        $kasbon +
        $potPph21 +
        $potLainnya;

    $income = $base + $allowances + $bonuses;
    $net = $income - $deductions;

    if ($net < 0) {
        flash('Total potongan melebihi total penghasilan.', 'error');
        redirect("penggajian.php?bulan=$m&tahun=$y");
    }

    // Simpan penggajian
    $conn->begin_transaction();

    try {
        $sql = "
            INSERT INTO penggajian (
                karyawan_id,
                tanggal,
                gaji_pokok,
                tunjangan,
                potongan,
                gaji_bersih,
                periode_bulan,
                periode_tahun,
                bonus,
                bonus_kinerja,
                bonus_kehadiran,
                bonus_lembur,
                tunjangan_makan,
                tunjangan_transportasi,
                tunjangan_keluarga,
                tunjangan_anak,
                pot_bpjs_kesehatan,
                pot_bpjs_tk,
                pot_pph21,
                pot_keterlambatan,
                pot_ketidakhadiran,
                pot_kasbon,
                pot_lainnya,
                hari_hadir,
                hari_tidak_hadir,
                menit_terlambat,
                jam_lembur,
                total_pendapatan,
                total_potongan,
                status_pembayaran,
                catatan
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
            )
        ";

        $st = $conn->prepare($sql);

        $st->execute([
            $kid,
            $tanggal,
            $base,
            $allowances,
            $deductions,
            $net,
            $m,
            $y,
            $bonuses,
            $bonusKinerja,
            $v['bonus_kehadiran'],
            $v['bonus_lembur'],
            $v['tunjangan_makan'],
            $v['tunjangan_transportasi'],
            $v['tunjangan_keluarga'],
            $v['tunjangan_anak'],
            $v['bpjs_kesehatan'],
            $v['bpjs_tk'],
            $potPph21,
            $v['potongan_terlambat'],
            $v['potongan_tidak_hadir'],
            $kasbon,
            $potLainnya,
            $v['hari_hadir'],
            $v['hari_tidak_hadir'],
            $v['menit_terlambat'],
            $v['jam_lembur'],
            $income,
            $deductions,
            'Belum Dibayar',
            $catatan
        ]);

        $pid = $conn->insert_id;
        $snap = $conn->prepare("UPDATE penggajian SET kode_karyawan_snapshot=?, nama_jabatan_snapshot=?, tanggal_mulai_dihitung=?, tanggal_akhir_dihitung=? WHERE id=?");
        $snapStart = max($start = sprintf('%04d-%02d-01', $y, $m), $k['tanggal_masuk']);
        $snapEnd = !empty($k['tanggal_resign']) ? min(date('Y-m-t', strtotime($start)), $k['tanggal_resign']) : date('Y-m-t', strtotime($start));
        $snap->bind_param('ssssi', $k['kode_karyawan'], $k['nama_jabatan'], $snapStart, $snapEnd, $pid);
        $snap->execute();

        // Rincian penghasilan dan potongan
        $details = [
            ['Pendapatan', 'Gaji Pokok', $base],
            ['Pendapatan', 'Tunjangan Jabatan', $v['tunjangan_jabatan']],
            ['Pendapatan', 'Tunjangan Makan', $v['tunjangan_makan']],
            ['Pendapatan', 'Tunjangan Transportasi', $v['tunjangan_transportasi']],
            ['Pendapatan', 'Tunjangan Keluarga', $v['tunjangan_keluarga']],
            ['Pendapatan', 'Tunjangan Anak', $v['tunjangan_anak']],
            ['Pendapatan', 'Bonus Kinerja', $bonusKinerja],
            ['Pendapatan', 'Bonus Kehadiran', $v['bonus_kehadiran']],
            ['Pendapatan', 'Bonus Lembur', $v['bonus_lembur']],
            ['Potongan', 'BPJS Kesehatan', $v['bpjs_kesehatan']],
            ['Potongan', 'BPJS Ketenagakerjaan', $v['bpjs_tk']],
            ['Potongan', 'Keterlambatan', $v['potongan_terlambat']],
            ['Potongan', 'Kasbon', $kasbon],
            ['Potongan', 'PPh 21', $potPph21],
            ['Potongan', 'Potongan Lainnya', $potLainnya]
        ];

        $det = $conn->prepare("
            INSERT INTO detail_penggajian (
                penggajian_id,
                jenis,
                keterangan,
                jumlah
            ) VALUES (?, ?, ?, ?)
        ");

        foreach ($details as $d) {
            if ($d[2] <= 0) {
                continue;
            }

            $det->execute([
                $pid,
                $d[0],
                $d[1],
                $d[2]
            ]);
        }

        $conn->commit();

        flash('Penggajian berhasil dihitung dan disimpan.');

    } catch (Throwable $ex) {
        $conn->rollback();

        if ((int) $ex->getCode() === 1062) {
            flash('Penggajian karyawan ini untuk bulan tersebut sudah pernah dibuat.', 'error');
        } else {
            throw $ex;
        }
    }

    redirect("penggajian.php?bulan=$m&tahun=$y");
}

// ==========================================
// PROSES MENANDAI PEMBAYARAN
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tandai_dibayar'])) {
    verify_csrf();

    $id = (int) $_POST['tandai_dibayar'];
    $date = $_POST['tanggal_bayar'] ?? '';
    $method = $_POST['metode_pembayaran'] ?? 'Transfer';

    if (
        !valid_date($date) ||
        !in_array($method, ['Transfer', 'Tunai'], true)
    ) {
        flash('Tanggal atau metode pembayaran tidak valid.', 'error');
        redirect("penggajian.php?bulan=$month&tahun=$year");
    }

    $conn->begin_transaction();

    try {
        $st = $conn->prepare("
            UPDATE penggajian
            SET
                status_pembayaran = 'Dibayar',
                metode_pembayaran = ?,
                tanggal_bayar = ?
            WHERE id = ?
              AND status_pembayaran = 'Belum Dibayar'
        ");

        $st->execute([$method, $date, $id]);

        $updated = $st->affected_rows > 0;

        if ($updated) {
            $st = $conn->prepare("
                INSERT INTO pembayaran (
                    penggajian_id,
                    tanggal_bayar,
                    metode,
                    status
                ) VALUES (?, ?, ?, 'Dibayar')
            ");

            $st->execute([$id, $date, $method]);
        }

        $conn->commit();

        flash(
            $updated
                ? 'Pembayaran berhasil dicatat.'
                : 'Status pembayaran sudah diperbarui sebelumnya.'
        );

    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }

    redirect("penggajian.php?bulan=$month&tahun=$year");
}

// ==========================================
// MENGAMBIL DATA KARYAWAN
// ==========================================

$st = $conn->prepare("
    SELECT
        k.id,
        k.kode_karyawan,
        k.nama,
        k.tanggal_resign,
        k.jumlah_anak,
        k.tunjangan_keluarga_eligible,
        k.tanggal_masuk,
        j.nama_jabatan,
        j.gaji_pokok,
        j.tunjangan_jabatan
    FROM karyawan k
    JOIN jabatan j ON j.id = k.jabatan_id
    WHERE k.status IN ('Aktif','Resign')
      AND j.aktif = 1
      AND k.tanggal_masuk <= LAST_DAY(CONCAT(?, '-', LPAD(?,2,'0'), '-01'))
      AND (k.tanggal_resign IS NULL OR k.tanggal_resign >= CONCAT(?, '-', LPAD(?,2,'0'), '-01'))
      AND NOT EXISTS (
          SELECT 1
          FROM penggajian p
          WHERE p.karyawan_id = k.id
            AND p.periode_bulan = ?
            AND p.periode_tahun = ?
      )
    ORDER BY k.nama
");

$st->bind_param('iiiiii', $year, $month, $year, $month, $month, $year);
$st->execute();

$eligibleRows = $st->get_result()->fetch_all(MYSQLI_ASSOC);

// Hitung preview sesuai bulan dan tahun terpilih
foreach ($eligibleRows as &$employee) {
    try {
        $employee['preview'] = hitungKomponenGaji(
            $conn,
            (int) $employee['id'],
            $month,
            $year,
            $employee
        );
        $employee['preview_error'] = '';
    } catch (RuntimeException $ex) {
        $employee['preview'] = array_fill_keys([
            'gaji_pokok','tunjangan_jabatan','tunjangan_makan','tunjangan_transportasi',
            'tunjangan_keluarga','tunjangan_anak','bonus_kehadiran','bonus_lembur',
            'bpjs_kesehatan','bpjs_tk','potongan_terlambat','potongan_tidak_hadir'
        ], 0);
        $employee['preview_error'] = $ex->getMessage();
    }
}
unset($employee);

// ==========================================
// DAFTAR TRANSAKSI PENGGAJIAN
// ==========================================

$st = $conn->prepare("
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
");

$st->bind_param('ii', $month, $year);
$st->execute();

$rows = $st->get_result();

page_header('Penggajian Karyawan', 'penggajian');
?>

<div class="page-heading">
    <div>
        <h2>Proses Penggajian</h2>
        <p>
            Perhitungan gaji berdasarkan jabatan, tunjangan,
            bonus, absensi, lembur, dan potongan.
        </p>
    </div>

    <span class="pill">Satu payroll / karyawan / bulan</span>
</div>

<?php
$lockCheck = $conn->prepare("SELECT id FROM payroll_lock WHERE periode_bulan=? AND periode_tahun=?");
$lockCheck->bind_param('ii', $month, $year);
$lockCheck->execute();
$isLocked = $lockCheck->get_result()->num_rows > 0;
?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h3>Status Periode</h3>
            <p><?= $isLocked ? 'Periode ini sudah dikunci.' : 'Kunci periode setelah seluruh transaksi gaji dibuat.' ?></p>
        </div>
        <?php if (!$isLocked): ?>
            <form method="post" onsubmit="return confirm('Kunci periode ini? Setelah dikunci, transaksi payroll tidak dapat dibuat.')">
                <?php csrf_field(); ?>
                <input type="hidden" name="kunci_periode" value="1">
                <input type="hidden" name="periode_bulan" value="<?= $month ?>">
                <input type="hidden" name="periode_tahun" value="<?= $year ?>">
                <button class="btn danger">Kunci Periode</button>
            </form>
        <?php else: ?>
            <span class="status paid">Terkunci</span>
        <?php endif; ?>
    </div>
</section>

<section class="panel">

    <div class="panel-head">
        <div>
            <h3>Buat Penggajian Bulanan</h3>
            <p>
                Pilih karyawan untuk menampilkan rincian gaji
                dan potongan secara otomatis.
            </p>
        </div>
    </div>

    <?php if (!$isLocked && count($eligibleRows) > 0 && date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month))) < date('Y-m-01')): ?>

        <form method="post" class="form-grid" id="payrollForm">

            <?php csrf_field(); ?>

            <input type="hidden" name="buat_gaji" value="1">

            <div class="field">
                <label>Periode Bulan</label>

                <select name="periode_bulan" id="periodeBulan" required>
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
                    name="periode_tahun"
                    id="periodeTahun"
                    min="2020"
                    max="2100"
                    value="<?= $year ?>"
                    required
                >
            </div>

            <div class="field full">
                <label>Cari Karyawan (Kode atau Nama)</label>
                <input type="search" id="cariKaryawanPayroll" placeholder="Ketik kode KRY-00001 atau nama...">
            </div>

            <div class="field full">
                <label>Karyawan</label>

                <select name="karyawan_id" id="pilihKaryawan" required>
                    <option value="">Pilih nama karyawan</option>

                    <?php foreach ($eligibleRows as $employee): ?>
                        <?php $v = $employee['preview']; ?>

                        <option
                            value="<?= (int) $employee['id'] ?>"
                            data-kode="<?= e($employee['kode_karyawan'] ?? '') ?>"
                            data-jabatan="<?= e($employee['nama_jabatan']) ?>"
                            data-gaji="<?= $v['gaji_pokok'] ?>"
                            data-tunjangan-jabatan="<?= $v['tunjangan_jabatan'] ?>"
                            data-makan="<?= $v['tunjangan_makan'] ?>"
                            data-transport="<?= $v['tunjangan_transportasi'] ?>"
                            data-keluarga="<?= $v['tunjangan_keluarga'] ?>"
                            data-anak="<?= $v['tunjangan_anak'] ?>"
                            data-bonus-kehadiran="<?= $v['bonus_kehadiran'] ?>"
                            data-bonus-lembur="<?= $v['bonus_lembur'] ?>"
                            data-bpjs-kes="<?= $v['bpjs_kesehatan'] ?>"
                            data-bpjs-tk="<?= $v['bpjs_tk'] ?>"
                            data-terlambat="<?= $v['potongan_terlambat'] ?>"
                        >
                            <?= e($employee['kode_karyawan'] . ' - ' . $employee['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label>Jabatan</label>
                <input type="text" id="namaJabatan" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Tanggal Pembayaran</label>

                <input
                    type="date"
                    name="tanggal"
                    value="<?= e(date('Y-m-d')) ?>"
                    required
                >
            </div>

            <div class="field full">
                <label>Rincian Gaji dan Tunjangan</label>
            </div>

            <div class="field">
                <label>Gaji Pokok (Rp)</label>
                <input type="text" id="gajiPokok" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Tunjangan Jabatan (Rp)</label>
                <input type="text" id="tunjanganJabatan" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Tunjangan Makan (Rp)</label>
                <input type="text" id="tunjanganMakan" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Tunjangan Transportasi (Rp)</label>
                <input type="text" id="tunjanganTransportasi" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Tunjangan Keluarga (Rp)</label>
                <input type="text" id="tunjanganKeluarga" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Tunjangan Anak (Rp)</label>
                <input type="text" id="tunjanganAnak" readonly placeholder="Otomatis">
            </div>

            <div class="field full">
                <label>Bonus dan Potongan Otomatis</label>
            </div>

            <div class="field">
                <label>Bonus Kehadiran (Rp)</label>
                <input type="text" id="bonusKehadiran" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Bonus Lembur (Rp)</label>
                <input type="text" id="bonusLembur" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Potongan BPJS Kesehatan (1%)</label>
                <input type="number" id="bpjsKesehatan" value="0" readonly>
                <small class="hint">Dihitung dari gaji pokok.</small>
            </div>

            <div class="field">
                <label>Potongan BPJS Ketenagakerjaan (2%)</label>
                <input type="number" id="bpjsTk" value="0" readonly>
                <small class="hint">Dihitung dari gaji pokok.</small>
            </div>

            <div class="field">
                <label>Potongan Keterlambatan (Rp)</label>
                <input type="text" id="potonganTerlambat" readonly placeholder="Otomatis">
            </div>

            <div class="field">
                <label>Bonus Kinerja (Rp)</label>
                <input
                    type="number"
                    name="bonus_kinerja"
                    min="0"
                    step="1000"
                    value="0"
                >
                <small class="hint">Diisi admin sesuai hasil penilaian.</small>
            </div>

            <div class="field">
                <label>Potongan Kasbon (Rp)</label>
                <input
                    type="number"
                    name="pot_kasbon"
                    min="0"
                    step="1000"
                    value="0"
                >
            </div>

            <div class="field">
                <label>Potongan PPh 21 (Rp)</label>
                <input type="number" name="pot_pph21" min="0" step="1000" value="0">
                <small class="hint">Masukkan hasil perhitungan sesuai ketentuan pajak.</small>
            </div>

            <div class="field">
                <label>Potongan Lainnya (Rp)</label>
                <input type="number" name="pot_lainnya" min="0" step="1000" value="0">
            </div>

            <div class="field full">
                <label>Catatan</label>
                <input name="catatan" placeholder="Catatan penggajian (opsional)">
            </div>

            <div class="form-actions">
                <button
                    class="btn primary"
                    data-confirm="Hitung dan simpan penggajian untuk karyawan dan periode ini?"
                >
                    Hitung & Simpan Gaji
                </button>
            </div>

        </form>

    <?php else: ?>

        <div class="panel-body">
            <div class="callout">
                Semua karyawan aktif sudah memiliki transaksi
                penggajian untuk periode ini, atau belum ada
                karyawan aktif dengan jabatan aktif.
            </div>
        </div>

    <?php endif; ?>

</section>

<section class="panel">

    <div class="panel-head">
        <div>
            <h3>Daftar Penggajian</h3>
            <p>Transaksi untuk periode terpilih.</p>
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

            <button class="btn secondary">Tampilkan</button>

        </form>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Karyawan</th>
                    <th>Jabatan</th>
                    <th>Tanggal Bayar</th>
                    <th>Gaji Bersih</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($rows->num_rows): ?>

                    <?php while ($r = $rows->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= e($r['nama']) ?></strong></td>

                            <td><?= e($r['nama_jabatan_snapshot'] ?? $r['nama_jabatan'] ?? '-') ?></td>

                            <td>
                                <?= e(date('d/m/Y', strtotime($r['tanggal']))) ?>
                            </td>

                            <td>
                                <strong><?= rupiah($r['gaji_bersih']) ?></strong>
                            </td>

                            <td>
                                <span class="status <?= $r['status_pembayaran'] === 'Dibayar' ? 'paid' : 'unpaid' ?>">
                                    <?= e($r['status_pembayaran']) ?>
                                </span>
                            </td>

                            <td class="actions">
                                <a
                                    class="btn small outline"
                                    href="slip_gaji.php?id=<?= (int) $r['id'] ?>"
                                >
                                    Slip Gaji
                                </a>

                                <?php if ($r['status_pembayaran'] !== 'Dibayar'): ?>

                                    <form
                                        method="post"
                                        style="display:flex;gap:5px;align-items:center"
                                    >
                                        <?php csrf_field(); ?>

                                        <input
                                            type="hidden"
                                            name="tandai_dibayar"
                                            value="<?= (int) $r['id'] ?>"
                                        >

                                        <input
                                            type="date"
                                            name="tanggal_bayar"
                                            value="<?= e($r['tanggal']) ?>"
                                            required
                                            style="width:130px;padding:6px;border:1px solid #dce3ec;border-radius:7px;font-size:11px"
                                        >

                                        <select
                                            name="metode_pembayaran"
                                            style="width:95px;padding:6px;border:1px solid #dce3ec;border-radius:7px;font-size:11px"
                                        >
                                            <option>Transfer</option>
                                            <option>Tunai</option>
                                        </select>

                                        <button class="btn small primary">
                                            Bayar
                                        </button>
                                    </form>

                                <?php else: ?>

                                    <span class="subtext">
                                        Dibayar <?= e($r['tanggal_bayar'] ?? '') ?>
                                    </span>

                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            Belum ada penggajian untuk periode ini.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>
        </table>
    </div>

</section>

<div class="callout">
    <b>Aturan perhitungan:</b>
    Tunjangan makan dan transportasi menggunakan nominal bulanan
    dari menu Pengaturan. Tunjangan keluarga diberikan jika
    karyawan memenuhi syarat, sedangkan tunjangan anak dihitung
    berdasarkan jumlah anak. Bonus kehadiran dihitung berdasarkan
    jumlah hari hadir pada periode yang dipilih. Bonus lembur
    dihitung dari jam lembur yang telah disetujui. BPJS Kesehatan
    dihitung 1% dan BPJS Ketenagakerjaan 2% dari gaji pokok.
    Potongan keterlambatan dihitung berdasarkan total menit terlambat.
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // ======================================
    // PERUBAHAN PERIODE BULAN DAN TAHUN
    // ======================================

    const bulan = document.getElementById('periodeBulan');
    const tahun = document.getElementById('periodeTahun');

    function updatePeriode() {
        if (!bulan || !tahun) return;

        const selectedMonth = bulan.value;
        const selectedYear = Number(tahun.value);

        if (selectedYear < 2020 || selectedYear > 2100) {
            alert('Tahun harus antara 2020 sampai 2100.');
            return;
        }

        window.location.href =
            'penggajian.php?bulan=' +
            selectedMonth +
            '&tahun=' +
            selectedYear;
    }

    if (bulan) {
        bulan.addEventListener('change', updatePeriode);
    }

    if (tahun) {
        tahun.addEventListener('change', updatePeriode);
    }

    // ======================================
    // MENAMPILKAN RINCIAN GAJI KARYAWAN
    // ======================================

    const select = document.getElementById('pilihKaryawan');
    const searchEmployee = document.getElementById('cariKaryawanPayroll');
    if (searchEmployee && select) {
        searchEmployee.addEventListener('input', function () {
            const term = this.value.toLowerCase().trim();
            Array.from(select.options).forEach((option, index) => {
                if (index === 0) return;
                const text = (option.textContent + ' ' + (option.dataset.kode || '')).toLowerCase();
                option.hidden = term !== '' && !text.includes(term);
            });
            if (select.selectedOptions[0]?.hidden) select.value = '';
        });
    }
    if (!select) return;

    const fields = {
        jabatan: document.getElementById('namaJabatan'),
        gaji: document.getElementById('gajiPokok'),
        tunjanganJabatan: document.getElementById('tunjanganJabatan'),
        makan: document.getElementById('tunjanganMakan'),
        transport: document.getElementById('tunjanganTransportasi'),
        keluarga: document.getElementById('tunjanganKeluarga'),
        anak: document.getElementById('tunjanganAnak'),
        bonusKehadiran: document.getElementById('bonusKehadiran'),
        bonusLembur: document.getElementById('bonusLembur'),
        bpjsKes: document.getElementById('bpjsKesehatan'),
        bpjsTk: document.getElementById('bpjsTk'),
        terlambat: document.getElementById('potonganTerlambat')
    };

    function rupiah(value) {
        return new Intl.NumberFormat('id-ID', {
            style: 'currency',
            currency: 'IDR',
            maximumFractionDigits: 0
        }).format(Number(value) || 0);
    }

    function updateFields() {
        const option = select.selectedOptions[0];

        if (!option || !option.value) {
            Object.values(fields).forEach(function (field) {
                if (field) field.value = '';
            });
            return;
        }

        const data = option.dataset;

        fields.jabatan.value = data.jabatan || '';
        fields.gaji.value = rupiah(data.gaji);
        fields.tunjanganJabatan.value = rupiah(data.tunjanganJabatan);
        fields.makan.value = rupiah(data.makan);
        fields.transport.value = rupiah(data.transport);
        fields.keluarga.value = rupiah(data.keluarga);
        fields.anak.value = rupiah(data.anak);
        fields.bonusKehadiran.value = rupiah(data.bonusKehadiran);
        fields.bonusLembur.value = rupiah(data.bonusLembur);
        fields.bpjsKes.value = Math.round(Number(data.bpjsKes) || 0);
        fields.bpjsTk.value = Math.round(Number(data.bpjsTk) || 0);
        fields.terlambat.value = rupiah(data.terlambat);
    }

    select.addEventListener('change', updateFields);
    updateFields();

});
</script>

<?php page_footer(); ?>
