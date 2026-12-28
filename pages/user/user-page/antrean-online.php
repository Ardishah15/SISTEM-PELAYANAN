<?php

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../../../assets/config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('e')) {
    function e($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }
}

/* Alamat dasar project (untuk CSS, gambar, JS) supaya benar dari folder mana pun */
$akarProject = str_replace('\\', '/', (string) realpath(__DIR__ . '/../../..'));
$akarWeb     = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$base = '/';

if ($akarWeb !== '' && stripos($akarProject, $akarWeb) === 0) {
    $base = rtrim(substr($akarProject, strlen($akarWeb)), '/') . '/';
}

/* Alamat halaman ini sendiri (parameter page ikut dibawa bila lewat index.php) */
$urlSendiri = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
$paramDasar = $_GET;
unset($paramDasar['tiket'], $paramDasar['baru']);
$urlForm = $urlSendiri . ($paramDasar ? '?' . http_build_query($paramDasar) : '');

/* Halaman beranda */
$halamanBeranda = $base . 'pages/user/user-page/beranda.php';

/* =========================================================
   KONFIGURASI
   ========================================================= */

const JAM_TUTUP = 14;

$NAMA_HARI = [
    'Minggu', 'Senin', 'Selasa', 'Rabu',
    'Kamis', 'Jumat', 'Sabtu'
];

$NAMA_BULAN = [
    '', 'Januari', 'Februari', 'Maret',
    'April', 'Mei', 'Juni', 'Juli',
    'Agustus', 'September', 'Oktober',
    'November', 'Desember'
];

/* Daftar layanan diambil dari tabel layanan */
$layanan = [];

$qLayanan = mysqli_query(
    $koneksi,
    "SELECT id_layanan, nama_layanan
     FROM layanan
     ORDER BY urutan_tampil, id_layanan"
);

while ($barisLayanan = mysqli_fetch_assoc($qLayanan)) {
    $layanan[(int) $barisLayanan['id_layanan']] = $barisLayanan['nama_layanan'];
}

/* Ikon berdasarkan ID layanan
   1 = Pembuatan Buku Pelaut Baru, 2 = Permohonan Sijil On/Off,
   3 = Pembuatan Masa Layar, 4 = Perpanjangan Buku Pelaut */
$IKON = [
    1 => '<path d="M6 3h12v18H6z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
    2 => '<path d="M12 3v18M3 12h18"/><path d="M7 7l10 10M17 7L7 17"/>',
    3 => '<path d="M3 12h18M12 3v18"/><circle cx="12" cy="12" r="8"/>',
    4 => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 12h8M12 8v8"/>'
];

/* =========================================================
   FUNGSI
   ========================================================= */

function tgl_indo($tgl)
{
    global $NAMA_HARI, $NAMA_BULAN;

    $t = strtotime($tgl);

    if ($t === false) {
        return '-';
    }

    return $NAMA_HARI[date('w', $t)] . ', ' .
        date('j', $t) . ' ' .
        $NAMA_BULAN[date('n', $t)] . ' ' .
        date('Y', $t);
}

function hari_layanan()
{
    $t = new DateTime('now');

    if (
        (int) $t->format('N') <= 5 &&
        (int) $t->format('G') < JAM_TUTUP
    ) {
        return $t->format('Y-m-d');
    }

    do {
        $t->modify('+1 day');
    } while ((int) $t->format('N') > 5);

    return $t->format('Y-m-d');
}


/* =========================================================
   PERSIAPAN FORM
   ========================================================= */

if (empty($_SESSION['csrf_antrean'])) {
    $_SESSION['csrf_antrean'] = bin2hex(random_bytes(16));
}

$hariLayanan = hari_layanan();

$errors = [];

$old = [
    'nama' => '',
    'tanggal_lahir' => '',
    'alamat' => '',
    'id_layanan' => ''
];

/* =========================================================
   PROSES FORM
   ========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $old['nama'] = trim(
        preg_replace('/\s+/', ' ', $_POST['nama'] ?? '')
    );

    $old['tanggal_lahir'] = trim(
        $_POST['tanggal_lahir'] ?? ''
    );

    $old['alamat'] = trim(
        $_POST['alamat'] ?? ''
    );

    $old['id_layanan'] = (int) (
        $_POST['id_layanan'] ?? 0
    );

    /* Validasi CSRF */
    if (
        !hash_equals(
            $_SESSION['csrf_antrean'],
            $_POST['csrf'] ?? ''
        )
    ) {
        $errors['umum'] = 'Sesi halaman sudah habis. Silakan kirim ulang form.';
    }

    /* Validasi nama */
    if (
        !preg_match(
            "/^[\p{L} . '\\-]{3,100}$/u",
            $old['nama']
        )
    ) {
        $errors['nama'] = 'Isi nama lengkap (minimal 3 huruf, tanpa angka).';
    }

    /* Validasi tanggal lahir */
    $tl = DateTime::createFromFormat(
        'Y-m-d',
        $old['tanggal_lahir']
    );

    if (
        !$tl ||
        $tl->format('Y-m-d') !== $old['tanggal_lahir'] ||
        $tl > new DateTime('today') ||
        (int) $tl->format('Y') < 1900
    ) {
        $errors['tanggal_lahir'] = 'Tanggal lahir tidak valid.';
    }

    /* Validasi alamat */
    if (
        mb_strlen($old['alamat']) < 5 ||
        mb_strlen($old['alamat']) > 255
    ) {
        $errors['alamat'] = 'Isi alamat lengkap (5 sampai 255 karakter).';
    }

    /* Validasi layanan */
    if (!isset($layanan[$old['id_layanan']])) {
        $errors['id_layanan'] = 'Pilih salah satu keperluan.';
    }

    /* =====================================================
       SIMPAN DATA JIKA VALIDASI BERHASIL
       ===================================================== */

    if (!$errors) {

        try {

            mysqli_begin_transaction($koneksi);

            /* Tanggal datang = hari layanan (sama dengan tanggal di tiket).
               Nomor antrean dihitung PER TANGGAL ini: ganti hari = mulai 0001 lagi. */
            $tanggalDaftar = $hariLayanan;

            /* Mengambil urutan antrean berikutnya untuk tanggal tersebut */
            $q = mysqli_prepare(
                $koneksi,
                "SELECT COALESCE(MAX(urutan), 0) + 1 AS berikut
                FROM antrean
                WHERE tanggal_antre = ?
                FOR UPDATE"
            );

            mysqli_stmt_bind_param($q, 's', $tanggalDaftar);
            mysqli_stmt_execute($q);

            $hasil = mysqli_stmt_get_result($q);
            $dataNomor = mysqli_fetch_assoc($hasil);

            $urutan = (int) ($dataNomor['berikut'] ?? 1);

            $nomor = str_pad(
                (string) $urutan,
                4,
                '0',
                STR_PAD_LEFT
            );

            /* Kode unik 16 karakter untuk tiap antrean */
            $kode = strtoupper(bin2hex(random_bytes(8)));

            /* =================================================
               SIMPAN KE TABEL ANTREAN
               (satu baris = satu antrean = satu pendaftaran)
               ================================================= */

            $q = mysqli_prepare(
                $koneksi,
                "INSERT INTO antrean
                (
                    kode,
                    nomor_antrian,
                    urutan,
                    tanggal_antre,
                    nama,
                    tanggal_lahir,
                    alamat,
                    id_layanan,
                    status,
                    status_verifikasi
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'menunggu', 'menunggu')"
            );

            mysqli_stmt_bind_param(
                $q,
                'ssissssi',
                $kode,
                $nomor,
                $urutan,
                $tanggalDaftar,
                $old['nama'],
                $old['tanggal_lahir'],
                $old['alamat'],
                $old['id_layanan']
            );

            mysqli_stmt_execute($q);

            $idAntrean = mysqli_insert_id($koneksi);

            /* Simpan seluruh perubahan */
            mysqli_commit($koneksi);

            $_SESSION['csrf_antrean'] = bin2hex(
                random_bytes(16)
            );

            header(
                'Location: ' . $urlSendiri . '?' .
                http_build_query(array_merge(
                    $paramDasar,
                    ['tiket' => $idAntrean, 'baru' => 1]
                ))
            );

            exit;

        } catch (Throwable $error) {

            mysqli_rollback($koneksi);

            error_log(
                'Error antrean online: ' . $error->getMessage()
            );

            $errors['umum'] = 'Antrean belum berhasil disimpan. Silakan coba kembali.';
        }
    }
}

/* =========================================================
   AMBIL DATA TIKET
   ========================================================= */

$tiket = null;
$tiketTidakAda = false;

if (isset($_GET['tiket'])) {

    $id = (int) $_GET['tiket'];

    $q = mysqli_prepare(
        $koneksi,
        "SELECT
            a.*,
            l.nama_layanan AS nama_layanan
        FROM antrean a
        JOIN layanan l ON l.id_layanan = a.id_layanan
        WHERE a.id_antrean = ?
        LIMIT 1"
    );

    mysqli_stmt_bind_param($q, 'i', $id);
    mysqli_stmt_execute($q);

    $tiket = mysqli_fetch_assoc(
        mysqli_stmt_get_result($q)
    );

    if ($tiket) {

        $q = mysqli_prepare(
            $koneksi,
        "SELECT COUNT(*) AS jumlah
            FROM antrean
            WHERE tanggal_antre = ?
            AND status = 'menunggu'
            AND urutan < ?"
        );

        mysqli_stmt_bind_param(
            $q,
            'si',
            $tiket['tanggal_antre'],
            $tiket['urutan']
        );

        mysqli_stmt_execute($q);

        $hasil = mysqli_fetch_assoc(
            mysqli_stmt_get_result($q)
        );

        $tiket['sebelum'] = (int) (
            $hasil['jumlah'] ?? 0
        );

        $tiket['status'] = strtolower(
            $tiket['status']
        );

    } else {

        $tiketTidakAda = true;
    }
}

/* =========================================================
   INFORMASI ANTREAN
   ========================================================= */

$q = mysqli_prepare(
    $koneksi,
    "SELECT
        SUM(status = 'menunggu') AS menunggu,
        MAX(
            CASE
                WHEN status = 'dipanggil' THEN nomor_antrian
            END
        ) AS dipanggil
    FROM antrean
    WHERE tanggal_antre = ?"
);

mysqli_stmt_bind_param(
    $q,
    's',
    $hariLayanan
);

mysqli_stmt_execute($q);

$info = mysqli_fetch_assoc(
    mysqli_stmt_get_result($q)
);

$infoMenunggu = (int) ($info['menunggu'] ?? 0);

$infoDipanggil = $info['dipanggil'] ?: '-';

$bukanHariIni = $hariLayanan !== date('Y-m-d');

?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        <?= $tiket
            ? 'Tiket ' . e($tiket['nomor_antrian'])
            : 'Ambil Antrean'
        ?> - maritimhub
    </title>

    <link
        rel="icon"
        href="<?= $base ?>assets/gambar/logo-perhubungan.png"
    >

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="<?= $base ?>assets/css/beranda.css"
    >
</head>

<body class="halaman-antrean">

<!-- LATAR -->
<div class="latar" aria-hidden="true">

    <svg class="kemudi" viewBox="0 0 200 200">
        <g fill="none" stroke="currentColor" stroke-width="6">
            <circle cx="100" cy="100" r="62"/>
            <circle cx="100" cy="100" r="18"/>
            <path d="M100 10v172M10 100h172M36 36l128 128M164 36L36 164"/>
        </g>

        <g fill="currentColor">
            <circle cx="100" cy="8" r="9"/>
            <circle cx="100" cy="192" r="9"/>
            <circle cx="8" cy="100" r="9"/>
            <circle cx="192" cy="100" r="9"/>
            <circle cx="35" cy="35" r="9"/>
            <circle cx="165" cy="165" r="9"/>
            <circle cx="165" cy="35" r="9"/>
            <circle cx="35" cy="165" r="9"/>
        </g>
    </svg>

    <svg class="kompas" viewBox="0 0 100 100">
        <g fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="50" cy="50" r="46"/>
            <circle cx="50" cy="50" r="38"/>
        </g>

        <path
            d="M50 8l7 42-7 42-7-42z"
            fill="currentColor"
        />

        <path
            d="M8 50l42-6 42 6-42 6z"
            fill="currentColor"
            opacity=".6"
        />
    </svg>

    <div class="ombak">
        <i></i>
        <i></i>
        <i></i>
    </div>

</div>

<!-- HEADER -->
<header class="atas">

    <a href="<?= e($halamanBeranda) ?>" class="brand">

        <img
            src="<?= $base ?>assets/gambar/logo-perhubungan.png"
            alt="Logo Perhubungan"
        >

        <span>
            <b>maritim</b><em>hub</em>
        </span>

    </a>

    <a href="<?= e($halamanBeranda) ?>" class="kembali">

        <svg viewBox="0 0 24 24">
            <path d="M15 18l-6-6 6-6"/>
        </svg>

        Beranda

    </a>

</header>

<main class="wadah">

<?php if ($tiket): ?>

    <!-- =================================================
         TIKET ANTREAN
         ================================================= -->

    <section
        class="tiket-area"
        data-baru="<?= isset($_GET['baru']) ? '1' : '0' ?>"
    >

        <?php if (isset($_GET['baru'])): ?>

            <div class="sukses">

                <svg viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="10"/>
                    <path d="M8 12l3 3 5-5"/>
                </svg>

                Nomor antrian berhasil diambil. Simpan atau cetak tiket ini.

            </div>

        <?php endif; ?>

        <div class="printer">
            <span></span>
        </div>

        <article class="tiket" id="tiket">

            <div class="tiket-utama">

                <div class="tiket-kepala">

                    <img
                        src="<?= $base ?>assets/gambar/Pelaut.png"
                        alt=""
                    >

                    <div>
                        <small>TIKET ANTRIAN</small>
                        <b>KSOP Kelas III Tanjung Wangi</b>
                    </div>

                </div>

                <dl class="tiket-data">

                    <div>
                        <dt>Nama</dt>
                        <dd><?= e($tiket['nama']) ?></dd>
                    </div>

                    <div>
                        <dt>Keperluan</dt>
                        <dd><?= e($tiket['nama_layanan']) ?></dd>
                    </div>

                    <div>
                        <dt>Tanggal datang</dt>
                        <dd><?= tgl_indo($tiket['tanggal_antre']) ?></dd>
                    </div>

                    <div>
                        <dt>Jam layanan</dt>
                        <dd>08.00 - 14.00 WIB</dd>
                    </div>

                </dl>

                <div class="tiket-status status-<?= e($tiket['status']) ?>">

                    <?php if ($tiket['status'] === 'menunggu'): ?>

                        <?= $tiket['sebelum'] > 0
                            ? '<b>' . $tiket['sebelum'] . '</b> antrean sebelum kamu'
                            : 'Kamu antrean berikutnya'
                        ?>

                    <?php elseif ($tiket['status'] === 'dipanggil'): ?>

                        Nomor kamu sedang dipanggil, silakan ke loket

                    <?php elseif ($tiket['status'] === 'tidak_hadir'): ?>

                        Nomor kamu terlewat karena tidak hadir saat dipanggil

                    <?php else: ?>

                        Layanan selesai. Terima kasih

                    <?php endif; ?>

                </div>

            </div>

            <div class="tiket-sobek" aria-hidden="true"></div>

            <div class="tiket-potongan">

                <small>NOMOR ANTRIAN</small>

                <div
                    class="nomor"
                    data-nomor="<?= e($tiket['nomor_antrian']) ?>"
                >
                    <?= e($tiket['nomor_antrian']) ?>
                </div>

                <svg class="jangkar" viewBox="0 0 24 24">
                    <circle cx="12" cy="5" r="2"/>
                    <path d="M12 7v14"/>
                    <path d="M5 12H2a10 10 0 0 0 20 0h-3"/>
                </svg>

                <small class="kecil">
                    <?= date('d/m/Y', strtotime($tiket['tanggal_antre'])) ?>
                </small>

            </div>

        </article>

        <div class="aksi">

            <button
                type="button"
                class="btn btn-emas"
                id="btnSimpan"
            >

                <svg viewBox="0 0 24 24">
                    <path d="M12 3v12"/>
                    <path d="M7 10l5 5 5-5"/>
                    <path d="M5 21h14"/>
                </svg>

                Simpan gambar

            </button>

            <button
                type="button"
                class="btn btn-garis"
                onclick="window.print()"
            >

                <svg viewBox="0 0 24 24">
                    <path d="M6 9V3h12v6"/>
                    <rect x="4" y="9" width="16" height="8" rx="2"/>
                    <path d="M8 14h8v7H8z"/>
                </svg>

                Cetak

            </button>

            <a
                href="<?= e($urlForm) ?>"
                class="btn btn-teks"
            >
                Ambil antrian lain
            </a>

        </div>

        <p class="catatan">
            Tunjukkan tiket ini ke petugas saat datang.
            Halaman ini bisa dibuka lagi kapan saja lewat link yang sama,
            jadi simpan atau tandai halaman ini.
        </p>

    </section>

<?php else: ?>

    <!-- =================================================
         FORM AMBIL ANTREAN
         ================================================= -->

    <section class="form-area">

        <div class="judul">

            <span class="label">ANTRIAN ONLINE</span>

            <h1>Ambil nomor antrian</h1>

            <p>
                Isi data di bawah. Nomor antrian langsung keluar
                setelah form dikirim.
            </p>

        </div>

        <div class="info-antrean">

            <div>
                <small>Antrian untuk</small>
                <b><?= tgl_indo($hariLayanan) ?></b>
            </div>

            <?php if (!$bukanHariIni): ?>

                <div>
                    <small>Sedang dilayani</small>

                    <b>
                        <span class="titik"></span>
                        <?= e($infoDipanggil) ?>
                    </b>
                </div>

            <?php endif; ?>

            <div>
                <small>Menunggu</small>
                <b><?= $infoMenunggu ?> orang</b>
            </div>

        </div>

        <?php if ($bukanHariIni): ?>

            <p class="info-tutup">
                Layanan hari ini sudah tutup (jam layanan 08.00 - 14.00 WIB,
                Senin sampai Jumat), jadi nomor antrian kamu berlaku
                untuk hari kerja berikutnya.
            </p>

        <?php endif; ?>

        <?php if ($tiketTidakAda): ?>

            <p class="info-galat">
                Tiket tidak ditemukan. Periksa kembali link tiket kamu.
            </p>

        <?php endif; ?>

        <form
            method="post"
            action="<?= e($urlForm) ?>"
            class="kartu-form"
            id="formAntrean"
            novalidate
        >

            <input
                type="hidden"
                name="csrf"
                value="<?= e($_SESSION['csrf_antrean']) ?>"
            >

            <?php if (isset($errors['umum'])): ?>

                <p class="info-galat">
                    <?= e($errors['umum']) ?>
                </p>

            <?php endif; ?>

            <!-- NAMA DAN TANGGAL LAHIR -->

            <div class="baris-2">

                <div class="field <?= isset($errors['nama']) ? 'galat' : '' ?>">

                    <label for="nama">Nama lengkap</label>

                    <div class="input-ikon">

                        <svg viewBox="0 0 24 24">
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>
                        </svg>

                        <input
                            type="text"
                            id="nama"
                            name="nama"
                            maxlength="100"
                            placeholder="Sesuai KTP"
                            value="<?= e($old['nama']) ?>"
                            autocomplete="name"
                        >

                    </div>

                    <span class="pesan">
                        <?= e($errors['nama'] ?? '') ?>
                    </span>

                </div>

                <div class="field <?= isset($errors['tanggal_lahir']) ? 'galat' : '' ?>">

                    <label for="tanggal_lahir">Tanggal lahir</label>

                    <div class="input-ikon">

                        <svg viewBox="0 0 24 24">
                            <rect x="3" y="5" width="18" height="16" rx="2"/>
                            <path d="M16 3v4M8 3v4M3 11h18"/>
                        </svg>

                        <input
                            type="date"
                            id="tanggal_lahir"
                            name="tanggal_lahir"
                            max="<?= date('Y-m-d') ?>"
                            min="1900-01-01"
                            value="<?= e($old['tanggal_lahir']) ?>"
                            autocomplete="bday"
                        >

                    </div>

                    <span class="pesan">
                        <?= e($errors['tanggal_lahir'] ?? '') ?>
                    </span>

                </div>

            </div>

            <!-- ALAMAT -->

            <div class="field <?= isset($errors['alamat']) ? 'galat' : '' ?>">

                <label for="alamat">Alamat</label>

                <div class="input-ikon atas-kiri">

                    <svg viewBox="0 0 24 24">
                        <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/>
                        <circle cx="12" cy="10" r="3"/>
                    </svg>

                    <textarea
                        id="alamat"
                        name="alamat"
                        rows="2"
                        maxlength="255"
                        placeholder="Jalan, desa/kelurahan, kecamatan, kota"
                    ><?= e($old['alamat']) ?></textarea>

                </div>

                <span class="pesan">
                    <?= e($errors['alamat'] ?? '') ?>
                </span>

            </div>

            <!-- Keperluan -->

            <fieldset class="field <?= isset($errors['id_layanan']) ? 'galat' : '' ?>">

                <legend>Keperluan</legend>

                <div class="keperluan">

                    <?php foreach ($layanan as $id => $nama): ?>

                        <label class="opsi">

                            <input
                                type="radio"
                                name="id_layanan"
                                value="<?= (int) $id ?>"
                                <?= (int) $old['id_layanan'] === $id ? 'checked' : '' ?>
                            >

                            <span class="opsi-isi">

                                <span class="opsi-ikon">

                                    <svg viewBox="0 0 24 24">
                                        <?= $IKON[$id] ?? '<circle cx="12" cy="12" r="8"/>' ?>
                                    </svg>

                                </span>

                                <span class="opsi-nama">
                                    <?= e($nama) ?>
                                </span>

                                <span class="opsi-cek">

                                    <svg viewBox="0 0 24 24">
                                        <path d="M5 12l5 5L20 7"/>
                                    </svg>

                                </span>

                            </span>

                        </label>

                    <?php endforeach; ?>

                </div>

                <span class="pesan">
                    <?= e($errors['id_layanan'] ?? '') ?>
                </span>

            </fieldset>

            <!-- TOMBOL KIRIM -->

            <button
                type="submit"
                class="btn btn-emas btn-penuh"
                id="btnKirim"
            >

                <svg viewBox="0 0 24 24">
                    <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2z"/>
                    <path d="M13 5v2M13 11v2M13 17v2"/>
                </svg>

                <span>Ambil nomor antrian</span>

            </button>

            <p class="privasi">
                Data hanya dipakai untuk keperluan layanan
                di KSOP Kelas III Tanjung Wangi.
            </p>

        </form>

    </section>

<?php endif; ?>

</main>

<?php if ($tiket): ?>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

<?php endif; ?>

<script src="<?= $base ?>assets/js/user.js"></script>

<?php if ($tiket): ?>
<script>
/* Simpan tiket sebagai gambar PNG */
(function () {
    var btn = document.getElementById('btnSimpan');
    if (!btn) return;

    btn.addEventListener('click', function () {
        var tiket = document.getElementById('tiket');
        var nomorEl = document.querySelector('.nomor');
        var nomor = (nomorEl && nomorEl.dataset.nomor) || 'antrean';

        if (typeof html2canvas === 'undefined') {
            alert('Fitur simpan gambar belum siap (cek koneksi internet). Silakan pakai tombol Cetak lalu pilih "Simpan sebagai PDF".');
            return;
        }

        var teksAsli = btn.innerHTML;
        btn.disabled = true;
        btn.textContent = 'Menyimpan...';

        var animAsli = tiket.style.animation;
        var clipAsli = tiket.style.clipPath;
        tiket.style.animation = 'none';
        tiket.style.clipPath = 'none';

        var siap = (document.fonts && document.fonts.ready) ? document.fonts.ready : Promise.resolve();

        siap.then(function () {
            return html2canvas(tiket, {
                scale: 2,
                backgroundColor: '#0b2a55',
                useCORS: true,
                logging: false
            });
        }).then(function (canvas) {
            var nama = 'tiket-' + nomor + '.png';

            canvas.toBlob(function (blob) {
                if (!blob) { alert('Gambar gagal dibuat. Coba lagi.'); return; }

                var url = URL.createObjectURL(blob);
                var a = document.createElement('a');
                a.href = url;
                a.download = nama;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
            }, 'image/png');
        }).catch(function (err) {
            console.error(err);
            alert('Gambar gagal disimpan. Silakan pakai tombol Cetak lalu pilih "Simpan sebagai PDF".');
        }).then(function () {
            tiket.style.animation = animAsli;
            tiket.style.clipPath = clipAsli;
            btn.disabled = false;
            btn.innerHTML = teksAsli;
        });
    });
})();
</script>
<?php endif; ?>

</body>
</html>