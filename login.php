
<?php

require 'koneksi.php';

// Jika sudah login, langsung masuk ke dashboard
if (!empty($_SESSION['user_id'])) {
    redirect('index.php');
}

$error = '';

// Proses login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // Mencari akun berdasarkan username
    $sql = "
        SELECT id, nama, username, password
        FROM users
        WHERE username = ?
          AND aktif = 1
        LIMIT 1
    ";

    $st = $conn->prepare($sql);
    $st->bind_param('s', $username);
    $st->execute();

    $user = $st->get_result()->fetch_assoc();

    // Memeriksa password
    if ($user && password_verify($password, $user['password'])) {

        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['username'] = $user['username'];

        redirect('index.php');

    } else {
        $error = 'Username atau password tidak sesuai.';
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Login · Payroll</title>

    <link rel="stylesheet" href="style.css">

    <style>
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: linear-gradient(135deg, #13243c, #244b78);
        }

        .login-card {
            width: min(420px, calc(100% - 32px));
            background: #fff;
            border-radius: 18px;
            padding: 34px;
            box-shadow: 0 25px 70px #08172a66;
        }

        .login-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 28px;
        }

        .login-brand .brand-mark {
            width: 48px;
            height: 48px;
        }

        .login-card h1 {
            font: 800 23px Manrope;
            margin: 0 0 6px;
        }

        .login-card p {
            color: #8190a3;
            margin: 0 0 24px;
            font-size: 12px;
        }

        .login-card .field {
            margin: 15px 0;
        }

        .login-card .btn {
            width: 100%;
            padding: 13px;
        }

        .login-error {
            background: #fff0f0;
            color: #a33d3d;
            padding: 11px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 15px;
        }

        .login-foot {
            text-align: center;
            color: #9aa5b3;
            font-size: 10px;
            margin-top: 20px;
        }
    </style>
</head>

<body>

    <div class="login-card">

        <!-- Identitas aplikasi -->
        <div class="login-brand">
            <span class="brand-mark">◈</span>

            <div>
                <b style="font: 800 16px Manrope; letter-spacing: 1px">
                    PAYROLL
                </b>

                <div style="font-size: 11px; color: #8795a8">
                    Management System
                </div>
            </div>
        </div>

        <h1>Selamat datang</h1>

        <p>
            Masuk untuk mengelola data dan penggajian karyawan.
        </p>

        <!-- Pesan kesalahan login -->
        <?php if ($error): ?>
            <div class="login-error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <!-- Form login -->
        <form method="post">

            <?php csrf_field(); ?>

            <div class="field">
                <label>Username</label>

                <input
                    name="username"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>

            <div class="field">
                <label>Password</label>

                <input
                    type="password"
                    name="password"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button class="btn primary">
                Masuk ke Aplikasi
            </button>

        </form>

        <div class="login-foot">
            Sistem Informasi Penggajian Karyawan
        </div>

    </div>

</body>
</html>
