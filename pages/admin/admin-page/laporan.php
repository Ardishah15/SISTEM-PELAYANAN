<?php

include_once __DIR__ . '/../../../assets/config/koneksi.php';
include_once __DIR__ . '/../../../assets/component/fungsi.php';

// ==========================================
// 1. LOGIN ADMIN
// ==========================================

$admin_login = cek_login($koneksi);

// ==========================================
// 2. PENGATURAN HALAMAN
// ==========================================

$judul_halaman = 'Laporan';
$menu_aktif = 'laporan';

$css_tambahan = array(
    'dashboard.css',
    'laporan.css'
);

$js_tambahan = array('laporan.js');

// ==========================================
// 3. DAFTAR BULAN
// ==========================================

$daftar_bulan = array(
    7 => 'Juli',
    8 => 'Agustus',
    9 => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember'
);


// ==========================================
// 4. FILTER
// ==========================================

$bulan = isset($_GET['bulan']) ? (int) $_GET['bulan'] : 0;
$tahun = 2026;

if ($bulan != 0 && !isset($daftar_bulan[$bulan])) {
    $bulan = 0;
};

$cari = trim($_GET['cari'] ?? '');

$cari_sql = mysqli_real_escape_string($koneksi, $cari);

// ==========================================
// 5. KONDISI DATABASE
// ==========================================

$where = "1=1";

// Hanya menampilkan hari Senin sampai Jumat
$where .= " AND DAYOFWEEK(a.tanggal_antre) NOT IN (1, 7)";

// Filter tahun
$where .= " AND YEAR(a.tanggal_antre) = 2026";

// Filter bulan
if ($bulan > 0) {
    $where .= " AND MONTH(a.tanggal_antre) = $bulan";
};

// Filter pencarian
if ($cari !== '') 
    $where .= " AND (
        a.nomor_antrian LIKE '%$cari_sql%'
        OR a.nama LIKE '%$cari_sql%'
        OR l.nama_layanan LIKE '%$cari_sql%'
    )";


// ==========================================
// 6. EKSPOR EXCEL
// ==========================================

if (isset($_GET['unduh']) && $_GET['unduh'] === 'xls') {

    $query_excel = mysqli_query(
        $koneksi,
        "SELECT
            a.nomor_antrian AS Nomor_Antrian,
            a.nama AS nama,
            l.nama_layanan AS Jenis_Layanan,
            a.tanggal_antre AS tanggal
         FROM antrean a
         INNER JOIN layanan l
            ON l.id_layanan = a.id_layanan
         WHERE $where
         ORDER BY a.tanggal_antre DESC, a.id_antrean DESC"
    );

    if (!$query_excel) {
        die('Gagal mengambil data: ' . mysqli_error($koneksi));
    }

    function bersihkan_excel(string $nilai): string {
        $nilai = (string) $nilai;

        $nilai = preg_replace(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F]/',
            '',
            $nilai
        );

        return htmlspecialchars(
            $nilai,
            ENT_XML1 | ENT_QUOTES,
            'UTF-8'
        );
    };

    // Bersihkan output sebelum mengirim file
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $nama_file = 'laporan-ksop-' . date('Ymd-His') . '.xls';

    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nama_file . '"');
    header('Cache-Control: no-store');

    echo '<?xml version="1.0" encoding="UTF-8"?>';
    echo '<?mso-application progid="Excel.Sheet"?>';

    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" ';
    echo 'xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';

    // STYLE EXCEL
    echo '<Styles>';

    echo '<Style ss:ID="Judul">';
    echo '<Font ss:Bold="1" ss:Size="14"/>';
    echo '<Alignment ss:Horizontal="Center"/>';
    echo '</Style>';

    echo '<Style ss:ID="Header">';
    echo '<Font ss:Bold="1" ss:Color="#FFFFFF"/>';
    echo '<Interior ss:Color="#2563EB" ss:Pattern="Solid"/>';
    echo '<Alignment ss:Horizontal="Center" ss:Vertical="Center"/>';
    echo '</Style>';

    echo '<Style ss:ID="Tengah">';
    echo '<Alignment ss:Horizontal="Center"/>';
    echo '</Style>';

    echo '</Styles>';

    // ISI WORKSHEET
    echo '<Worksheet ss:Name="Laporan KSOP">';
    echo '<Table>';

    echo '<Column ss:Width="45"/>';
    echo '<Column ss:Width="120"/>';
    echo '<Column ss:Width="180"/>';
    echo '<Column ss:Width="180"/>';
    echo '<Column ss:Width="120"/>';

    // JUDUL
    echo '<Row ss:Height="30">';
    echo '<Cell ss:MergeAcross="4" ss:StyleID="Judul">';
    echo '<Data ss:Type="String">LAPORAN PENDAFTARAN KSOP KELAS III TANJUNG WANGI</Data>';
    echo '</Cell>';
    echo '</Row>';

    // HEADER TABEL
    echo '<Row ss:Height="25">';

    $judul_kolom = array(
        'No',
        'Nomor Antrean',
        'Nama Pendaftar',
        'Jenis Layanan',
        'Tanggal Daftar'
    );

    foreach ($judul_kolom as $judul) {
        echo '<Cell ss:StyleID="Header">';
        echo '<Data ss:Type="String">' . bersihkan_excel($judul) . '</Data>';
        echo '</Cell>';
    }

    echo '</Row>';

    // DATA EXCEL
    $no_excel = 1;

    while ($r = mysqli_fetch_assoc($query_excel)) {

        $nomor = bersihkan_excel($r['Nomor_Antrian'] ?? '-');
        $nama = bersihkan_excel($r['nama'] ?? '-');
        $layanan = bersihkan_excel($r['Jenis_Layanan'] ?? '-');

        $tanggal = !empty($r['tanggal'])
            ? date('d-m-Y', strtotime($r['tanggal']))
            : '-';

        echo '<Row>';

        echo '<Cell ss:StyleID="Tengah">';
        echo '<Data ss:Type="Number">' . $no_excel++ . '</Data>';
        echo '</Cell>';

        echo '<Cell>';
        echo '<Data ss:Type="String">' . $nomor . '</Data>';
        echo '</Cell>';

        echo '<Cell>';
        echo '<Data ss:Type="String">' . $nama . '</Data>';
        echo '</Cell>';

        echo '<Cell>';
        echo '<Data ss:Type="String">' . $layanan . '</Data>';
        echo '</Cell>';

        echo '<Cell ss:StyleID="Tengah">';
        echo '<Data ss:Type="String">' . bersihkan_excel($tanggal) . '</Data>';
        echo '</Cell>';

        echo '</Row>';
    }

    echo '</Table>';
    echo '</Worksheet>';
    echo '</Workbook>';

    exit;
}

// ==========================================
// 7. HITUNG TOTAL DATA
// ==========================================

$query_total = mysqli_query(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM antrean a
     INNER JOIN layanan l
        ON l.id_layanan = a.id_layanan
     WHERE $where"
);

if (!$query_total) {
    die('Gagal menghitung data: ' . mysqli_error($koneksi));
}

$hasil_total = mysqli_fetch_assoc($query_total);
$total_data = (int) ($hasil_total['total'] ?? 0);

// ==========================================
// 8. PAGINATION
// ==========================================

$batas = 10;

$halaman = isset($_GET['hal'])
    ? max(1, (int) $_GET['hal'])
    : 1;

$total_halaman = max(1, (int) ceil($total_data / $batas));

if ($halaman > $total_halaman) {
    $halaman = $total_halaman;
}

$mulai = ($halaman - 1) * $batas;

// ==========================================
// 9. AMBIL DATA ANTREAN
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
     INNER JOIN layanan l
        ON l.id_layanan = a.id_layanan
     WHERE $where
     ORDER BY a.tanggal_antre DESC, a.id_antrean DESC
     LIMIT $mulai, $batas"
);

// ==========================================
// 10. LINK PAGINATION
// ==========================================

function link_halaman_laporan(int $hal): string {

    $parameter = array(
        'page' => 'laporan',
        'bulan' => $_GET['bulan'] ?? 0,
        'tahun' => 2026,
        'cari' => $_GET['cari'] ?? '',
        'hal' => $hal
    );

    return 'index.php?' . http_build_query($parameter);
}

// ==========================================
// 11. HEADER
// ==========================================

include __DIR__ . '/../../../assets/component/header.php';

?>

<!-- JUDUL LAPORAN -->

<div class="laporan-heading">

    <h1>Laporan</h1>

    <p>
        Rekap seluruh data pendaftaran pengguna jasa.
    </p>

</div>

<!-- FILTER LAPORAN -->

<section class="laporan-filter">

    <form method="GET" action="index.php" class="form-laporan">

        <input type="hidden" name="page" value="laporan">

        <!-- FILTER BULAN -->

        <select name="bulan" onchange="this.form.submit()">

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

        <select name="tahun">
            <option value="2026" selected>2026</option>
        </select>

        <!-- PENCARIAN -->

        <input
            type="text"
            name="cari"
            placeholder="Cari nama atau nomor antrean"
            value="<?= e($cari) ?>"
        >

        <!-- TOMBOL CARI -->

        <button type="submit" class="btn-laporan">
            Cari
        </button>

        <!-- RESET -->

        <a href="index.php?page=laporan" class="btn-reset">
            Reset
        </a>

        <!-- EXCEL -->

        <a
            href="index.php?<?= e(http_build_query(array(
                'page' => 'laporan',
                'bulan' => $bulan,
                'tahun' => 2026,
                'cari' => $cari,
                'unduh' => 'xls'
            ))) ?>"
            class="btn-xls"
        >
            <i class="fas fa-file-excel"></i>
            Unduh Excel
        </a>

    </form>

</section>

<!-- TABEL LAPORAN -->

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

                            <td><?= $no++ ?></td>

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

    <!-- FOOTER TABEL -->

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

        <!-- PAGINATION -->

        <?php if ($total_halaman > 1) { ?>

            <div class="laporan-pagination">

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

                <?php

                $awal_hal = max(1, $halaman - 2);
                $akhir_hal = min($total_halaman, $awal_hal + 4);
                $awal_hal = max(1, $akhir_hal - 4);

                ?>

                <?php for ($i = $awal_hal; $i <= $akhir_hal; $i++) { ?>

                    <a
                        href="<?= e(link_halaman_laporan($i)) ?>"
                        class="page-link <?= $halaman == $i ? 'active' : '' ?>"
                    >
                        <?= $i ?>
                    </a>

                <?php } ?>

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

<?php

include __DIR__ . '/../../../assets/component/footer.php';

?>
