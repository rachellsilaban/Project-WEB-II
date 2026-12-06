
<?php

// Mengamankan output agar tidak terjadi XSS
function e($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Mengubah angka menjadi format rupiah
function rupiah($value)
{
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

// Mengarahkan pengguna ke halaman lain
function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

// Membuat token CSRF untuk form
function csrf_field()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    echo '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token']) . '">';
}

// Memeriksa token CSRF saat form dikirim
function verify_csrf()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';

        if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(419);
            exit('Sesi formulir tidak valid. Silakan muat ulang halaman.');
        }
    }
}

// Menyimpan dan mengambil pesan notifikasi
function flash($message = null, $type = 'success')
{
    if ($message !== null) {
        $_SESSION['flash'] = [
            'message' => $message,
            'type' => $type
        ];

        return null;
    }

    $data = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return $data;
}

// Memastikan pengguna sudah login
function require_login()
{
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
}

// Mengambil nilai pengaturan dari database
function setting(mysqli $conn, string $key, float $default = 0)
{
    $query = $conn->prepare(
        "SELECT nilai FROM pengaturan_payroll WHERE nama = ? LIMIT 1"
    );

    $query->bind_param('s', $key);
    $query->execute();

    $result = $query->get_result()->fetch_assoc();

    return $result ? (float) $result['nilai'] : $default;
}

// Memeriksa format tanggal
function valid_date(string $date)
{
    $tanggal = DateTime::createFromFormat('!Y-m-d', $date);

    return $tanggal && $tanggal->format('Y-m-d') === $date;
}

// Menghitung jumlah hari kerja dalam satu bulan
// Hari kerja: Senin sampai Sabtu
// Hari libur: Minggu
function workdays_in_month(int $year, int $month, ?string $from = null)
{
    $start = new DateTime(sprintf('%04d-%02d-01', $year, $month));
    $end = clone $start;

    $end->modify('last day of this month');

    if ($from && $from > $start->format('Y-m-d')) {
        $start = new DateTime($from);
    }

    $total = 0;

    while ($start <= $end) {
        // Senin sampai Sabtu
        if ((int) $start->format('N') <= 6) {
            $total++;
        }

        $start->modify('+1 day');
    }

    return $total;
}

// Menghitung keterlambatan karyawan dalam menit
function late_minutes(?string $time)
{
    if (!$time) {
        return 0;
    }

    $jamMasuk = strtotime($time);
    $jamBatas = strtotime('08:00:00');

    return max(0, (int) floor(($jamMasuk - $jamBatas) / 60));
}

// Mengambil nilai uang dari input form
function money_input(string $key)
{
    return max(0, (float) ($_POST[$key] ?? 0));
}

// Menampilkan bagian atas halaman
function page_header(string $title, string $active)
{
    $flash = flash();

    $nav = [
        ['index.php', 'grid-2x2', 'Dashboard', 'dashboard'],
        ['karyawan.php', 'users', 'Data Karyawan', 'karyawan'],
        ['jabatan.php', 'briefcase-business', 'Data Jabatan', 'jabatan'],
        ['absensi.php', 'calendar-check', 'Absensi', 'absensi'],
        ['lembur.php', 'clock-3', 'Data Lembur', 'lembur'],
        ['penggajian.php', 'wallet', 'Penggajian', 'penggajian'],
        ['laporan.php', 'chart-no-axes-combined', 'Laporan', 'laporan'],
        ['pengaturan.php', 'settings', 'Pengaturan', 'pengaturan']
    ];
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($title) ?> - Payroll</title>

    <link rel="stylesheet" href="style.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>

<body>

    <div class="app-shell">

        <aside class="sidebar">

            <a href="index.php" class="brand">
                <span class="brand-mark">
                    <i data-lucide="wallet"></i>
                </span>

                <span>
                    <b>PAYROLL</b>
                    <small>Management System</small>
                </span>
            </a>

            <div class="nav-label">MENU UTAMA</div>

            <nav>
                <?php foreach ($nav as $item): ?>
                    <a
                        href="<?= e($item[0]) ?>"
                        class="nav-link <?= $active === $item[3] ? 'active' : '' ?>"
                    >
                        <i data-lucide="<?= e($item[1]) ?>"></i>
                        <span><?= e($item[2]) ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-bottom">

                <div class="user-mini">
                    <span class="avatar">
                        <?= e(strtoupper(substr($_SESSION['nama'] ?? 'A', 0, 1))) ?>
                    </span>

                    <span>
                        <b><?= e($_SESSION['nama'] ?? 'Administrator') ?></b>
                        <small>Administrator</small>
                    </span>
                </div>

                <a href="logout.php" class="nav-link logout">
                    <i data-lucide="log-out"></i>
                    <span>Keluar</span>
                </a>

            </div>

        </aside>

        <main class="main">

            <header class="topbar">

                <div>
                    <span class="eyebrow">SISTEM INFORMASI PENGGAJIAN</span>
                    <h1><?= e($title) ?></h1>
                </div>

                <div class="topbar-right">

                    <span class="today">
                        <i data-lucide="calendar-days"></i>
                        <?= e(date('d M Y')) ?>
                    </span>

                    <span class="avatar top-avatar">
                        <?= e(strtoupper(substr($_SESSION['nama'] ?? 'A', 0, 1))) ?>
                    </span>

                </div>

            </header>

            <div class="content">

                <?php if ($flash): ?>
                    <div class="alert <?= e($flash['type']) ?>">
                        <?= e($flash['message']) ?>
                    </div>
                <?php endif; ?>

<?php
}

// Menampilkan bagian bawah halaman
function page_footer()
{
?>

            </div>

            <footer class="footer">
                &copy; <?= date('Y') ?> Payroll Management System
                <span>•</span>
                Sistem Penggajian Karyawan
            </footer>

        </main>

    </div>

    <script src="app.js"></script>

    <script>
        if (window.lucide) {
            lucide.createIcons();
        }
    </script>

</body>
</html>

<?php
}
