<?php
include_once __DIR__ . '/../../../assets/config/koneksi.php';
include_once __DIR__ . '/../../../assets/component/fungsi.php';

$admin_login = cek_login($koneksi);

$daftar_status = array('Menunggu', 'Dipanggil', 'Selesai', 'Tidak Hadir');

// Label tampilan -> nilai kolom status di tabel antrean
$peta_status = array(
    'Menunggu'    => 'menunggu',
    'Dipanggil'   => 'dipanggil',
    'Selesai'     => 'selesai',
    'Tidak Hadir' => 'tidak_hadir'
);

// Nilai kolom status diubah menjadi label tampilan
$label_status = "CASE a.status WHEN 'menunggu' THEN 'Menunggu' WHEN 'dipanggil' THEN 'Dipanggil' WHEN 'selesai' THEN 'Selesai' ELSE 'Tidak Hadir' END";

// Jumlah antrian per halaman. Kalau sudah 10, antrian ke-11 otomatis pindah ke halaman 2.
define('PER_HALAMAN_ANTRIAN', 10);


date_default_timezone_set('Asia/Jakarta');

// Hari libur nasional (format Y-m-d). Tambahkan tanggal libur lain (mis. Idul Fitri, Nyepi, cuti bersama) di sini.
$hari_libur_nasional = array(
    date('Y') . '-01-01',   // Tahun Baru
    date('Y') . '-05-01',   // Hari Buruh
    date('Y') . '-06-01',   // Hari Lahir Pancasila
    date('Y') . '-08-17',   // Kemerdekaan RI
    date('Y') . '-12-25'    // Natal
);

// Hari libur = Sabtu, Minggu, atau tanggal di daftar libur nasional
function cek_hari_libur($tanggal, $daftar_libur)
{
    $nomor_hari = (int)date('N', strtotime($tanggal));   // 6 = Sabtu, 7 = Minggu
    return $nomor_hari >= 6 || in_array($tanggal, $daftar_libur);
}

// Halaman ini hanya menampilkan antrian HARI INI.
// Kalau hari ini libur, data antrian tidak ditampilkan.
// Antrian hari-hari sebelumnya bisa dilihat di halaman Laporan.
$hari_ini      = date('Y-m-d');
$sedang_libur  = cek_hari_libur($hari_ini, $hari_libur_nasional);
$kondisi_bulan = $sedang_libur ? "1=0" : "a.tanggal_antre = '$hari_ini'";

// Fungsi kecil: antrian yang sedang dipanggil otomatis jadi "Selesai"
// (dipanggil sebelum ada antrian baru yang dipanggil)
function selesaikan_yang_dipanggil($koneksi)
{
    mysqli_query($koneksi, "UPDATE antrean SET status = 'selesai' WHERE status = 'dipanggil'");
}

// Bagian bawah tabel: tulisan "Menampilkan data ..." dan tombol halaman
function paging_antrian($halaman, $jumlah_halaman, $jumlah_di_halaman)
{
    // tampilkan paling banyak 5 nomor halaman
    $awal  = max(1, $halaman - 2);
    $akhir = min($jumlah_halaman, $awal + 4);
    $awal  = max(1, $akhir - 4);

    $html  = '<div class="tfoot"><span class="muted">Menampilkan ' . $jumlah_di_halaman . ' data</span><div class="pager">';

    if ($halaman <= 1) {
        $html .= '<a class="mati" aria-label="Sebelumnya">' . ikon('left') . '</a>';
    } else {
        $html .= '<a href="' . e(link_halaman($halaman - 1)) . '" aria-label="Sebelumnya">' . ikon('left') . '</a>';
    }

    for ($p = $awal; $p <= $akhir; $p++) {
        $kelas = ($p == $halaman) ? 'cur' : '';
        $html .= '<a class="' . $kelas . '" href="' . e(link_halaman($p)) . '">' . $p . '</a>';
    }

    if ($halaman >= $jumlah_halaman) {
        $html .= '<a class="mati" aria-label="Berikutnya">' . ikon('right') . '</a>';
    } else {
        $html .= '<a href="' . e(link_halaman($halaman + 1)) . '" aria-label="Berikutnya">' . ikon('right') . '</a>';
    }

    $html .= '</div></div>';
    return $html;
}


// ========== BAGIAN 1: memproses form ==========
// Halaman ini hanya untuk memanggil dan melihat antrian (tidak ada ubah / hapus).
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $aksi = ambil_post('aksi');

    // ----- PANGGIL BERIKUTNYA (tombol besar di kartu) -----
    if ($aksi == 'berikutnya' && $sedang_libur) {
        set_pesan('Hari ini hari libur, tidak ada pelayanan antrian.', 'err');
    } elseif ($aksi == 'berikutnya') {
        $berikut = ambil_satu($koneksi, "SELECT a.id_antrean AS id, a.nomor_antrian AS nomor, a.nama AS nama FROM antrean a WHERE a.status = 'menunggu' AND $kondisi_bulan ORDER BY a.tanggal_antre ASC, a.urutan ASC LIMIT 1");
        if (!$berikut) {
            set_pesan('Tidak ada antrian yang menunggu.', 'err');
        } else {
            selesaikan_yang_dipanggil($koneksi);
            mysqli_query($koneksi, "UPDATE antrean SET status='dipanggil' WHERE id_antrean=" . (int)$berikut['id']);
            set_pesan('Memanggil ' . $berikut['nomor'] . ' (' . $berikut['nama'] . ').');
        }
    }

    pindah('antrean.php');
}


// ========== BAGIAN 2: mengambil data ==========

// nomor yang sedang dipanggil (untuk kartu di atas)
$sedang_dipanggil = ambil_satu($koneksi, "SELECT a.nomor_antrian AS nomor, a.nama AS nama, l.nama_layanan AS layanan FROM antrean a JOIN layanan l ON l.id_layanan = a.id_layanan WHERE a.status = 'dipanggil' AND $kondisi_bulan ORDER BY a.id_antrean DESC LIMIT 1");

// data untuk tabel (hanya bulan ini, bisa difilter status)
$status = isset($_GET['status']) ? bersih($koneksi, $_GET['status']) : '';

$kondisi = $kondisi_bulan;
if ($status != '') {
    $kondisi .= isset($peta_status[$status]) ? " AND a.status = '" . $peta_status[$status] . "'" : " AND 1=0";
}

$total          = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM antrean a WHERE $kondisi");
$jumlah_halaman = max(1, (int)ceil($total / PER_HALAMAN_ANTRIAN));
$halaman        = isset($_GET['hal']) ? (int)$_GET['hal'] : 1;
$halaman        = min($jumlah_halaman, max(1, $halaman));
$mulai          = ($halaman - 1) * PER_HALAMAN_ANTRIAN;

// Ambil 10 antrian dengan nomor terkecil untuk halaman ini
$data = ambil_semua($koneksi, "
    SELECT a.id_antrean AS id, a.nomor_antrian AS nomor, a.nama AS nama, l.nama_layanan AS layanan,
           a.tanggal_antre AS tanggal, $label_status AS status
    FROM antrean a
    JOIN layanan l ON l.id_layanan = a.id_layanan
    WHERE $kondisi
    ORDER BY a.tanggal_antre ASC, a.urutan ASC
    LIMIT $mulai, " . PER_HALAMAN_ANTRIAN);

// Tampilan dari bawah ke atas: nomor terkecil ada di baris paling bawah (siap dipanggil),
// nomor yang lebih besar ada di atasnya. Nomor urut "No" tetap dihitung dari yang terkecil.
$nomor_awal = $mulai + 1;
foreach ($data as $i => $baris) {
    $data[$i]['no_urut'] = $nomor_awal + $i;
}
$data = array_reverse($data);


// ========== BAGIAN 3: tampilan (HTML) ==========
$judul_halaman = 'Nomor Antrian';
$menu_aktif    = 'antrean';
$css_tambahan  = array('antrean.css');
$js_tambahan   = array();   // popup LIHAT ditulis langsung di bagian bawah halaman ini
include __DIR__ . '/../../../assets/component/header.php';
?>

<div class="phead">
    <div>
        <h1>Nomor Antrian</h1>
        <p>Antrian pelayanan hari ini<?= $sedang_libur ? ' (hari libur, tidak ada pelayanan)' : '' ?>. Data hari-hari sebelumnya ada di halaman Laporan.</p>
    </div>
</div>

<!-- ============ KARTU NOMOR ANTRIAN SAAT INI (di tengah) ============ -->
<section class="card qcard">
    <div class="qnum">
        <span class="qlbl"><?= ikon('ticket') ?>Nomor Antrian Saat Ini</span>
        <strong><?= $sedang_dipanggil ? e($sedang_dipanggil['nomor']) : '—' ?></strong>
        <span class="qsub"><?= $sedang_dipanggil ? e($sedang_dipanggil['nama']) . ' · ' . e($sedang_dipanggil['layanan']) : 'Belum ada yang dipanggil' ?></span>
    </div>
    <div class="qbtns">
        <form method="post">
            <input type="hidden" name="aksi" value="berikutnya">
            <button class="btn" type="submit"><?= ikon('mega') ?>Panggil Berikutnya</button>
        </form>
    </div>
</section>

<section class="card tcard">
    <form class="toolbar" method="get">
        <select class="sel" name="status" onchange="this.form.submit()" aria-label="Filter status">
            <option value="">Semua Status</option>
            <?php foreach ($daftar_status as $s) { ?>
                <option<?= ($status == $s) ? ' selected' : '' ?>><?= e($s) ?></option>
            <?php } ?>
        </select>
    </form>

    <div class="tw">
        <table>
            <thead>
                <tr>
                    <th>No</th><th>Nomor</th><th>Nama Pemohon</th><th>Jenis Layanan</th><th>Tanggal</th><th>Status</th><th>Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (count($data) == 0) { ?>
                <tr><td colspan="7"><div class="empty"><?= $sedang_libur ? 'Hari ini hari libur, tidak ada antrian.' : (($status != '') ? 'Tidak ada data yang cocok dengan filter.' : 'Belum ada antrian hari ini.') ?></div></td></tr>
            <?php } ?>

            <?php foreach ($data as $r) { ?>
                <tr>
                    <td><?= (int)$r['no_urut'] ?></td>
                    <td><b><?= e($r['nomor']) ?></b></td>
                    <td><?= e($r['nama']) ?></td>
                    <td><?= e($r['layanan']) ?></td>
                    <td><?= tgl($r['tanggal']) ?></td>
                    <td><?= pill($r['status']) ?></td>
                    <td>
                        <div class="acts">
                            <?= tombol_lihat($r, 'lihatDetailAntrian') ?>
                        </div>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>

    <?= paging_antrian($halaman, $jumlah_halaman, count($data)) ?>
</section>

<script>
// Popup LIHAT (ikon mata): hanya ada tombol "Tutup".
// Tidak ada tombol "Ubah" karena halaman ini hanya untuk memanggil antrian.
function lihatDetailAntrian(tombol) {
    var d = JSON.parse(tombol.dataset.json);

    bukaLihat('Detail Antrian', [
        ['Nomor Antrian', d.nomor],
        ['Nama Pemohon',  d.nama],
        ['Jenis Layanan', d.layanan],
        ['Tanggal',       tgl(d.tanggal)],
        ['Status',        pill(d.status), true]
    ]);
}
</script>

<?php include __DIR__ . '/../../../assets/component/footer.php'; ?>