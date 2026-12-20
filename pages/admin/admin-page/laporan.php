<?php

include_once __DIR__ . '/../../../assets/config/koneksi.php';
include_once __DIR__ . '/../../../assets/component/fungsi.php';

// ==========================================
// LOGIN ADMIN
// ==========================================

$admin_login = cek_login($koneksi);

// ==========================================
// PENGATURAN HALAMAN
// ==========================================

$judul_halaman = 'Laporan';
$menu_aktif = 'laporan';

$css_tambahan = array(
    'dashboard.css',
    'laporan.css'
);

$js_tambahan = array('laporan.js');

// ==========================================
// 1. DAFTAR BULAN
// ==========================================

$daftar_bulan = array(
    1 => 'Januari',
    2 => 'Februari',
    3 => 'Maret',
    4 => 'April',
    5 => 'Mei',
    6 => 'Juni',
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
);

// ==========================================
// 2. FILTER BULAN, TAHUN, PENCARIAN
// ==========================================

$bulan = isset($_GET['bulan']) ? (int)$_GET['bulan'] : 0;
$tahun = isset($_GET['tahun']) ? (int)$_GET['tahun'] : 0;

if ($bulan < 0 || $bulan > 12) {
    $bulan = 0;
}

if ($tahun < 0 || $tahun > 2100) {
    $tahun = 0;
}

$cari = trim($_GET['cari'] ?? '');

// ==========================================
// 3. KONDISI FILTER DATABASE
// ==========================================

$where = "1=1";

// Filter bulan
if ($bulan > 0) {
    $where .= " AND MONTH(a.tanggal_antre) = $bulan";
}

// Filter tahun
if ($tahun > 0) {
    $where .= " AND YEAR(a.tanggal_antre) = $tahun";
}

// Filter pencarian
if ($cari !== '') {

    $cari_sql = mysqli_real_escape_string($koneksi, $cari);

    $where .= " AND (
        a.nomor_antrian LIKE '%$cari_sql%'
        OR a.nama LIKE '%$cari_sql%'
        OR l.nama_layanan LIKE '%$cari_sql%'
    )";
}

// ==========================================
// 4. UNDUH CSV
// ==========================================

if (isset($_GET['unduh']) && $_GET['unduh'] === 'csv') {

    $data_csv = ambil_semua(
        $koneksi,
        "SELECT
            a.id_antrean AS id,
            a.nomor_antrian AS Nomor_Antrian,
            a.nama AS nama,
            l.nama_layanan AS Jenis_Layanan,
            a.tanggal_antre AS tanggal
         FROM antrean a
         JOIN layanan l ON l.id_layanan = a.id_layanan
         WHERE $where
         ORDER BY a.tanggal_antre DESC, a.id_antrean DESC"
    );

    $nama_file = 'laporan-pendaftaran.csv';

    header('Content-Type: text/csv; charset=utf-8');

    header(
        'Content-Disposition: attachment; filename="' .
        $nama_file . '"'
    );

    $output = fopen('php://output', 'w');

    // UTF-8 BOM untuk Excel
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, array(
        'No',
        'Nomor Antrean',
        'Nama Pendaftar',
        'Jenis Layanan',
        'Tanggal Daftar'
    ));

    $no = 1;

    foreach ($data_csv as $r) {

        fputcsv($output, array(
            $no++,
            $r['Nomor_Antrian'] ?? '-',
            $r['nama'] ?? '-',
            $r['Jenis_Layanan'] ?? '-',
            !empty($r['tanggal'])
                ? tgl($r['tanggal'])
                : '-'
        ));
    }

    fclose($output);
    exit;
}

// ==========================================
// 5. HITUNG TOTAL DATA
// ==========================================

$query_total = mysqli_query(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM antrean a
     JOIN layanan l ON l.id_layanan = a.id_layanan
     WHERE $where"
);

if (!$query_total) {
    die('Gagal menghitung data: ' . mysqli_error($koneksi));
}

$hasil_total = mysqli_fetch_assoc($query_total);

$total_data = (int)($hasil_total['total'] ?? 0);

// ==========================================
// 6. PAGINATION
// ==========================================

$batas = 10;

$halaman = isset($_GET['hal'])
    ? max(1, (int)$_GET['hal'])
    : 1;

$total_halaman = max(1, (int)ceil($total_data / $batas));

if ($halaman > $total_halaman) {
    $halaman = $total_halaman;
}

$mulai = ($halaman - 1) * $batas;

// ==========================================
// 7. AMBIL DATA PENDAFTARAN
// ==========================================

$data_antrean = ambil_semua(
    $koneksi,
    "SELECT
        a.id_antrean AS id,
        a.nomor_antrian AS Nomor_Antrian,
        a.nama AS nama,
        l.nama_layanan AS Jenis_Layanan,
        a.tanggal_antre AS tanggal
     FROM antrean a
     JOIN layanan l ON l.id_layanan = a.id_layanan
     WHERE $where
     ORDER BY a.tanggal_antre DESC, a.id_antrean DESC
     LIMIT $mulai, $batas"
);

// ==========================================
// 8. FUNGSI LINK PAGINATION
// ==========================================

function link_halaman_laporan($hal) {

    $parameter = array(
        'page' => 'laporan',
        'bulan' => $_GET['bulan'] ?? 0,
        'tahun' => $_GET['tahun'] ?? 0,
        'cari' => $_GET['cari'] ?? '',
        'hal' => $hal
    );

    return 'index.php?' . http_build_query($parameter);
}

// ==========================================
// 9. TAMPILKAN HEADER
// ==========================================

include __DIR__ . '/../../../assets/component/header.php';

?>

<!-- ======================================
     JUDUL LAPORAN
====================================== -->

<div class="laporan-heading">

    <h1>Laporan</h1>

    <p>
        Rekap seluruh data pendaftaran pengguna jasa.
    </p>

</div>

<!-- ======================================
     FILTER LAPORAN
====================================== -->

<section class="laporan-filter">

    <form method="GET" action="index.php" class="form-laporan">

        <input type="hidden" name="page" value="laporan">

        <!-- FILTER BULAN -->

        <select
            name="bulan"
            onchange="this.form.submit()"
        >

            <option value="0" <?= $bulan == 0 ? 'selected' : '' ?>>
                Semua Bulan
            </option>

            <?php foreach ($daftar_bulan as $nomor => $nama) { ?>

                <option
                    value="<?= $nomor ?>"
                    <?= $bulan == $nomor ? 'selected' : '' ?>
                >
                    <?= e($nama) ?>
                </option>

            <?php } ?>

        </select>

        <!-- FILTER TAHUN -->

        <select
            name="tahun"
            onchange="this.form.submit()"
        >

            <option value="0" <?= $tahun == 0 ? 'selected' : '' ?>>
                Semua Tahun
            </option>

            <?php for ($y = 2024; $y <= 2030; $y++) { ?>

                <option
                    value="<?= $y ?>"
                    <?= $tahun == $y ? 'selected' : '' ?>
                >
                    <?= $y ?>
                </option>

            <?php } ?>

        </select>

        <!-- PENCARIAN -->

        <input
            type="text"
            name="cari"
            placeholder="Cari nama atau nomor antrean"
            value="<?= e($cari) ?>"
        >

        <!-- TOMBOL CARI -->

        <button
            type="submit"
            class="btn-laporan"
        >
            Cari
        </button>

        <!-- TOMBOL RESET -->

        <a
            href="index.php?page=laporan"
            class="btn-reset"
        >
            Reset
        </a>

        <!-- TOMBOL CSV -->

        <a
            href="index.php?<?= e(http_build_query(array(
                'page' => 'laporan',
                'bulan' => $bulan,
                'tahun' => $tahun,
                'cari' => $cari,
                'unduh' => 'csv'
            ))) ?>"
            class="btn-csv"
        >
            Unduh CSV
        </a>

    </form>

</section>

<!-- ======================================
     TABEL LAPORAN
====================================== -->

<section class="laporan-table-card">

    <div class="laporan-table-wrapper">

        <table class="tabel-laporan">

            <thead>

                <tr>
                    <th>No</th>
                    <th>Nomor Antrean</th>
                    <th>Nama Pendaftar</th>
                    <th>Jenis Layanan</th>
                    <th>Tanggal Daftar</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!empty($data_antrean)) { ?>

                    <?php $no = $mulai + 1; ?>

                    <?php foreach ($data_antrean as $r) { ?>

                        <tr>

                            <td>
                                <?= $no++ ?>
                            </td>

                            <td>
                                <?= !empty($r['Nomor_Antrian'])
                                    ? e($r['Nomor_Antrian'])
                                    : '-' ?>
                            </td>

                            <td>
                                <?= e($r['nama'] ?? '-') ?>
                            </td>

                            <td>
                                <?= e($r['Jenis_Layanan'] ?? '-') ?>
                            </td>

                            <td>
                                <?= !empty($r['tanggal'])
                                    ? e(tgl($r['tanggal']))
                                    : '-' ?>
                            </td>

                        </tr>

                    <?php } ?>

                <?php } else { ?>

                    <tr>

                        <td colspan="5" class="laporan-kosong">
                            Tidak ada data pendaftaran.
                        </td>

                    </tr>

                <?php } ?>

            </tbody>

        </table>

    </div>

    <!-- ==================================
         FOOTER TABEL
    ================================== -->

    <div class="laporan-footer">

        <div class="laporan-total">

            Menampilkan
            <?= $total_data > 0 ? $mulai + 1 : 0 ?>
            -
            <?= min($mulai + $batas, $total_data) ?>
            dari
            <?= $total_data ?>
            data

        </div>

        <!-- ==================================
             PAGINATION
        ================================== -->

        <?php if ($total_halaman > 1) { ?>

            <div class="laporan-pagination">

                <!-- SEBELUMNYA -->

                <?php if ($halaman > 1) { ?>

                    <a
                        href="<?= e(link_halaman_laporan($halaman - 1)) ?>"
                        class="page-link"
                    >
                        &#10094;
                    </a>

                <?php } else { ?>

                    <span class="page-link disabled">
                        &#10094;
                    </span>

                <?php } ?>

                <!-- NOMOR HALAMAN (maksimal 5, bergeser mengikuti halaman aktif) -->

                <?php
                $awal_hal  = max(1, $halaman - 2);
                $akhir_hal = min($total_halaman, $awal_hal + 4);
                $awal_hal  = max(1, $akhir_hal - 4);
                ?>

                <?php for ($i = $awal_hal; $i <= $akhir_hal; $i++) { ?>

                    <a
                        href="<?= e(link_halaman_laporan($i)) ?>"
                        class="page-link <?= $halaman == $i ? 'active' : '' ?>"
                    >
                        <?= $i ?>
                    </a>

                <?php } ?>

                <!-- SELANJUTNYA -->

                <?php if ($halaman < $total_halaman) { ?>

                    <a
                        href="<?= e(link_halaman_laporan($halaman + 1)) ?>"
                        class="page-link"
                    >
                        &#10095;
                    </a>

                <?php } else { ?>

                    <span class="page-link disabled">
                        &#10095;
                    </span>

                <?php } ?>

            </div>

        <?php } ?>

    </div>

</section>

<?php include __DIR__ . '/../../../assets/component/footer.php'; ?>