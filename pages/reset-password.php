<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../assets/config/koneksi.php';
require_once __DIR__ . '/../assets/component/fungsi.php';

if (!function_exists('ambil_post')) {
    function ambil_post($key)
    {
        return isset($_POST[$key]) ? (string) $_POST[$key] : '';
    }
}

$error   = '';
$success = '';

// BASE URL proyek (mis. /sistem-pelayanan/), karena halaman dibuka lewat index.php?page=...
$rootFisik = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$docRoot   = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']));
$base      = rtrim(substr($rootFisik, strlen($docRoot)), '/') . '/';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim(ambil_post('username'));
    $password = ambil_post('password');

    if ($username === '' || $password === '') {

        $error = 'Username dan password baru wajib diisi.';

    } elseif (strlen($password) < 8) {

        $error = 'Password baru minimal 8 karakter.';

    } else {

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ditemukan = false;

        // Cari di tabel admin, lalu di tabel user (operator)
        foreach (['admin', 'user'] as $tabel) {
            $stmt = $koneksi->prepare("SELECT id FROM {$tabel} WHERE username = ? LIMIT 1");
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $akun = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($akun) {
                $update = $koneksi->prepare("UPDATE {$tabel} SET password = ? WHERE id = ?");
                $update->bind_param('si', $hash, $akun['id']);
                $update->execute();
                $update->close();

                $ditemukan = true;
                break;
            }
        }

        if (!$ditemukan) {
            $error = 'Username tidak ditemukan.';
        } else {
            $success = 'Password berhasil diperbarui. Silakan login kembali.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Ulang Password - KSOP Kelas III Tanjung Wangi</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $base ?>assets/css/dashboard.css">
</head>
<body>
<div class="login-page">

    <main class="login-wrapper login-wrapper-wide">

        <header class="login-brand">
            <img src="<?= $base ?>assets/gambar/logo-perhubungan.png" alt="Logo Kementerian Perhubungan" class="brand-logo">
            <span class="brand-divider"></span>
            <div class="brand-text">
                <h1>KSOP KELAS III<br>TANJUNG WANGI</h1>
                <p>Direktorat Jenderal Perhubungan Laut</p>
            </div>
        </header>

        <section class="login-card reset-card">
            <div class="login-icon icon-reset">
                <svg viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M18 28v-6a12 12 0 0 1 24 0v6" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round"/>
                    <rect x="8" y="26" width="38" height="32" rx="6" fill="currentColor"/>
                    <circle cx="27" cy="39" r="4" fill="#fff"/>
                    <path d="M25 41h4l1 9h-6z" fill="#fff"/>
                    <circle cx="48" cy="46" r="13" fill="#fbb724"/>
                    <path d="M54 44a7 7 0 1 0 1 5" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round"/>
                    <path d="M55 40v5h-5" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>

            <h2>Atur Ulang Password</h2>
            <p class="login-desc">
                Masukkan username dan password baru Anda.<br>
                Password akan langsung diperbarui dan dapat digunakan untuk login kembali.
            </p>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= $base ?>index.php?page=reset-password" autocomplete="off">

                <div class="input-group">
                    <span class="input-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 12a5 5 0 1 0 0-10 5 5 0 0 0 0 10zm0 2c-4.4 0-8 2.2-8 5v3h16v-3c0-2.8-3.6-5-8-5z"/></svg>
                    </span>
                    <input type="text" name="username" placeholder="Username"
                           value="<?= $success ? '' : htmlspecialchars($_POST['username'] ?? '') ?>" required>
                </div>

                <div class="input-group">
                    <span class="input-icon">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17 9h-1V7a4 4 0 0 0-8 0v2H7a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2zM10 7a2 2 0 0 1 4 0v2h-4V7zm2 11a2 2 0 1 1 0-4 2 2 0 0 1 0 4z"/></svg>
                    </span>
                    <input type="password" name="password" id="password" placeholder="Password Baru" minlength="8" required>
                    <button type="button" class="toggle-password" data-target="password" aria-label="Tampilkan password">
                        <svg class="eye-off" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 6.5c3.8 0 7 2.6 8.5 5.5-.6 1.2-1.5 2.3-2.6 3.2l1.4 1.4A12 12 0 0 0 23 12c-1.7-4-6-7.5-11-7.5-1.5 0-2.9.3-4.2.8l1.7 1.7c.8-.3 1.6-.5 2.5-.5zM2.1 3.5 3.5 2.1l18.4 18.4-1.4 1.4-3-3c-1.3.5-2.8.8-4.5.8-5 0-9.3-3.5-11-7.5a12 12 0 0 1 4-4.9L2.1 3.5zm5.8 5.8A5 5 0 0 0 12 17c.7 0 1.3-.1 1.9-.4l-1.6-1.6a2.5 2.5 0 0 1-3-3L7.9 9.3z"/></svg>
                        <svg class="eye-on" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 4.5C7 4.5 2.7 8 1 12c1.7 4 6 7.5 11 7.5s9.3-3.5 11-7.5c-1.7-4-6-7.5-11-7.5zm0 12.5a5 5 0 1 1 0-10 5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z"/></svg>
                    </button>
                </div>

                <button type="submit" class="btn-login btn-save">
                    <span class="btn-arrow">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" d="M20 12a8 8 0 1 1-2.3-5.7M20 4v5h-5"/></svg>
                    </span>
                    <span>Simpan Password</span>
                </button>
            </form>

            <div class="divider-text"><span>atau</span></div>

            <a href="<?= $base ?>index.php?page=login" class="back-login">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" d="M19 12H5M11 6l-6 6 6 6"/></svg>
                Kembali ke Login
            </a>
        </section>
    </main>
</div>

<script src="<?= $base ?>assets/js/login.js"></script>
</body>
</html>