<?php
include_once __DIR__ . '/../../../assets/config/koneksi.php';
include_once __DIR__ . '/../../../assets/component/fungsi.php';

/* =========================================================
   ATURAN OTOMATIS
   1. Nomor antrean kembali ke 0001 setiap ganti hari.
   2. Pendaftaran yang melewati tanggal otomatis Ditolak.
   3. Pendaftaran hanya bisa diproses (Disetujui / Ditolak)
      pada tanggal pendaftarannya sendiri, tidak bisa sebelum
      hari itu dan tidak bisa sesudahnya.
   4. Saat halaman dibuka tanpa filter, hanya data HARI INI
      yang tampil. Data hari lain tampil lewat filter bulan,
      pencarian, filter status, atau tombol "Lihat semua".
   ========================================================= */

function nomor_antrean_harian($koneksi, $tanggal = '')
{
    $hari = ($tanggal != '') ? date('Y-m-d', strtotime($tanggal)) : date('Y-m-d');

    $hasil = mysqli_query($koneksi, "
        SELECT MAX(CAST(Nomor_Antrian AS UNSIGNED)) AS terakhir
        FROM pendaftaran
        WHERE tanggal = '$hari'
        AND Nomor_Antrian IS NOT NULL
        AND Nomor_Antrian != ''
    ");

    $baris = $hasil ? mysqli_fetch_assoc($hasil) : array();

    return str_pad((int)($baris['terakhir'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
}

function pastikan_kolom_keterangan($koneksi)
{
    static $sudah = false;
    if ($sudah) return;
    $sudah = true;

    $kolom_perlu = array(
        'keterangan'    => 'VARCHAR(50) NULL DEFAULT NULL',
        'alamat'        => 'VARCHAR(255) NULL DEFAULT NULL',
        'tanggal_lahir' => 'DATE NULL DEFAULT NULL'
    );

    foreach ($kolom_perlu as $nama_kolom => $definisi) {
        $ada = mysqli_query($koneksi, "SHOW COLUMNS FROM pendaftaran LIKE '$nama_kolom'");

        if ($ada && mysqli_num_rows($ada) == 0) {
            mysqli_query($koneksi, "ALTER TABLE pendaftaran ADD COLUMN $nama_kolom $definisi");
        }
    }
}

function tolak_lewat_waktu($koneksi)
{
    try {
        pastikan_kolom_keterangan($koneksi);

        mysqli_query($koneksi, "
            UPDATE pendaftaran
            SET status = 'Ditolak', keterangan = 'Lewat waktu'
            WHERE status = 'Menunggu Verifikasi'
            AND tanggal < CURDATE()
        ");

        /* Yang lewat waktu tetap punya nomor antrean (urut per tanggalnya) */
        $tanpa_nomor = mysqli_query($koneksi, "
            SELECT id, tanggal
            FROM pendaftaran
            WHERE keterangan = 'Lewat waktu'
            AND (Nomor_Antrian IS NULL OR Nomor_Antrian = '')
            ORDER BY tanggal, id
        ");

        if ($tanpa_nomor) {
            while ($b = mysqli_fetch_assoc($tanpa_nomor)) {
                $no = nomor_antrean_harian($koneksi, $b['tanggal']);
                mysqli_query($koneksi, "
                    UPDATE pendaftaran
                    SET Nomor_Antrian = '$no'
                    WHERE id = " . (int)$b['id']
                );
            }
        }
    } catch (Throwable $e) {
        // Halaman tetap berjalan jika pembaruan otomatis gagal.
    }
}

$admin_login = cek_login($koneksi);
tolak_lewat_waktu($koneksi);

$daftar_status = array('Menunggu Verifikasi', 'Disetujui', 'Ditolak');

$nama_bulan = array(
    1 => 'Januari', 'Februari', 'Maret', 'April',
    'Mei', 'Juni', 'Juli', 'Agustus', 'September',
    'Oktober', 'November', 'Desember'
);

define('PER_HALAMAN_PENDAFTARAN', 10);

function buat_nomor_antrean($koneksi, $tanggal)
{
    return nomor_antrean_harian($koneksi, $tanggal);
}

/* =========================================================
   BAGIAN 1: MEMPROSES FORM (UBAH / HAPUS)
   ========================================================= */

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $aksi = ambil_post('aksi');
    $id = (int)ambil_post('id');
    $kembali = 'index.php?page=pendaftaran';
    $balik = ambil_post('kembali');

    if ($balik != '' && preg_match('/^\?[A-Za-z0-9_=&%+.\-]*$/', $balik)) {
        parse_str(substr($balik, 1), $parameter);
        unset($parameter['page']);

        if (!empty($parameter)) {
            $kembali .= '&' . http_build_query($parameter);
        }
    }

    /* UBAH DATA */
    if ($aksi == 'simpan' && $id > 0) {
        $nama = bersih($koneksi, ambil_post('nama'));
        $status = ambil_post('status');

        $lama = ambil_satu($koneksi, "
            SELECT nama, status, tanggal, Nomor_Antrian,
                   (tanggal = CURDATE()) AS hari_ini,
                   (tanggal > CURDATE()) AS belum_waktunya
            FROM pendaftaran
            WHERE id=$id
        ");

        if (!$lama) {
            set_pesan('Data pendaftaran tidak ditemukan.', 'err');
        } elseif ($nama == '') {
            set_pesan('Nama wajib diisi.', 'err');
        } elseif (!in_array($status, array('Disetujui', 'Ditolak'))) {
            set_pesan('Pilih status Disetujui atau Ditolak.', 'err');
        } elseif ($status != $lama['status'] && empty($lama['hari_ini'])) {
            /* ATURAN 3: status hanya boleh diubah pada tanggal pendaftarannya */
            if (!empty($lama['belum_waktunya'])) {
                set_pesan('Pendaftaran tanggal ' . tgl($lama['tanggal']) . ' baru bisa diproses pada hari itu.', 'err');
            } else {
                set_pesan('Pendaftaran tanggal ' . tgl($lama['tanggal']) . ' sudah lewat dan tidak bisa diproses lagi.', 'err');
            }
        } elseif (trim(ambil_post('nama')) != trim($lama['nama']) && empty($lama['hari_ini'])) {
            /* Nama juga hanya boleh diubah pada tanggal pendaftarannya */
            set_pesan('Data pendaftaran tanggal ' . tgl($lama['tanggal']) . ' hanya bisa diubah pada hari itu.', 'err');
        } else {
            /* Tanggal tidak bisa diubah: selalu pakai tanggal yang tersimpan */
            $tanggal = $lama['tanggal'];

            $set_nomor = '';

            if (
                in_array($status, array('Disetujui', 'Ditolak'))
                && empty($lama['Nomor_Antrian'])
            ) {
                $set_nomor = ", Nomor_Antrian='" . buat_nomor_antrean($koneksi, $tanggal) . "'";
            }

            $set_keterangan = ($status != $lama['status']) ? ", keterangan=NULL" : "";

            mysqli_query($koneksi, "
                UPDATE pendaftaran SET
                    nama='$nama',
                    status='$status'
                    $set_nomor
                    $set_keterangan
                WHERE id=$id
            ");

            if ($status != $lama['status'] && $status == 'Disetujui') {
                catat_aktivitas($koneksi, 'check', 'Pendaftaran ' . $nama . ' disetujui');
            } elseif ($status != $lama['status'] && $status == 'Ditolak') {
                catat_aktivitas($koneksi, 'x', 'Pendaftaran ' . $nama . ' ditolak');
            } else {
                catat_aktivitas($koneksi, 'edit', 'Pendaftaran diperbarui: ' . $nama);
            }

            $_SESSION['baris_ubah'] = $id;
            set_pesan('Data pendaftaran berhasil diperbarui.');
        }
    }

    /* HAPUS DATA */
    if ($aksi == 'hapus' && $id > 0) {
        $data = ambil_satu($koneksi, "SELECT nama FROM pendaftaran WHERE id=$id");

        if ($data) {
            mysqli_query($koneksi, "DELETE FROM pendaftaran WHERE id=$id");
            catat_aktivitas($koneksi, 'trash', 'Pendaftaran dihapus: ' . $data['nama']);
            set_pesan('Pendaftaran berhasil dihapus.');
        }
    }

    pindah($kembali);
}

/* =========================================================
   BAGIAN 2: FILTER DAN PENCARIAN
   ========================================================= */

$q = isset($_GET['q']) ? bersih($koneksi, $_GET['q']) : '';
$status = isset($_GET['status']) ? bersih($koneksi, $_GET['status']) : '';
$bulan = isset($_GET['bulan']) ? $_GET['bulan'] : '';

if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
    $bulan = '';
}

/* Mode "hari ini": aktif otomatis jika tidak ada filter apa pun.
   ?semua=1 -> tampilkan data semua tanggal */
$semua = isset($_GET['semua']);
$mode_hari_ini = (!$semua && $q == '' && $status == '' && $bulan == '');

/* Daftar bulan: Juli - Desember tahun ini */
$tahun_ini = (int)date('Y');
$daftar_bulan = array();

for ($bl = 7; $bl <= 12; $bl++) {
    $daftar_bulan[] = array(
        'ym' => $tahun_ini . '-' . str_pad($bl, 2, '0', STR_PAD_LEFT)
    );
}

$kondisi = "1=1";

if ($q != '') {
    $kondisi .= " AND (
        nama LIKE '%$q%'
        OR Jenis_Layanan LIKE '%$q%'
        OR Nomor_Antrian LIKE '%$q%'
        OR email LIKE '%$q%'
        OR telepon LIKE '%$q%'
        OR status LIKE '%$q%'
    )";
}

if ($status != '') {
    $kondisi .= " AND status = '$status'";
}

if ($bulan != '') {
    $kondisi .= " AND tanggal >= '$bulan-01'
                  AND tanggal < DATE_ADD('$bulan-01', INTERVAL 1 MONTH)";
}

/* Tampilan bawaan: hanya pendaftaran hari ini */
if ($mode_hari_ini) {
    $kondisi .= " AND tanggal = CURDATE()";
}

/* =========================================================
   BAGIAN 3: PAGINATION DAN AMBIL DATA
   ========================================================= */

$total = hitung($koneksi, "
    SELECT COUNT(*) AS jumlah
    FROM pendaftaran
    WHERE $kondisi
");

$halaman = halaman_sekarang($total, PER_HALAMAN_PENDAFTARAN);
$mulai = ($halaman - 1) * PER_HALAMAN_PENDAFTARAN;

$data = ambil_semua($koneksi, "
    SELECT p.*,
        (p.tanggal = CURDATE()) AS boleh_proses,
        (p.tanggal > CURDATE()) AS belum_waktunya,
        EXISTS (
            SELECT 1 FROM antrean a
            WHERE a.nomor = p.Nomor_Antrian
            AND a.tanggal = p.tanggal
            AND a.nama = p.nama
            AND a.status IN ('Dipanggil', 'Selesai')
        ) AS sudah_dipanggil
    FROM pendaftaran p
    WHERE $kondisi
    ORDER BY p.tanggal DESC, p.id DESC
    LIMIT $mulai, " . PER_HALAMAN_PENDAFTARAN
);

$baris_ubah = 0;

if (isset($_SESSION['baris_ubah'])) {
    $baris_ubah = (int)$_SESSION['baris_ubah'];
    unset($_SESSION['baris_ubah']);
}

/* Pengaturan halaman */
$judul_halaman = 'Data Pendaftaran';
$menu_aktif = 'pendaftaran';
$css_tambahan = array('pendaftaran.css');
$js_tambahan = array();

include __DIR__ . '/../../../assets/component/header.php';
?>

<style>
    .pd-lewat {
        display: inline-block;
        margin-left: 6px;
        background: none;
        color: #a3a8bd;
        font-size: 12px;
        font-weight: 400;
        white-space: nowrap;
    }

    .pd-catatan {
        margin: 14px 0 0;
        padding: 10px 14px;
        border-radius: 10px;
        background: #fff8e8;
        color: #8a5d0a;
        font-size: 13px;
        line-height: 1.45;
    }

    .pd-ubah .btn[disabled] {
        opacity: .5;
        cursor: not-allowed;
    }
</style>

<div class="phead">
    <div>
        <h1>Data Pendaftaran</h1>
        <p>Kelola data pendaftaran pengguna jasa</p>
    </div>
</div>

<section class="card tcard">
    <form method="get" class="pf-bar">
        <input type="hidden" name="page" value="pendaftaran">

        <!-- Pencarian -->
        <label class="pf-cari">
            <svg class="pf-ikon" viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="11" cy="11" r="7"/>
                <path d="M20 20l-3.5-3.5"/>
            </svg>
            <input
                type="search"
                name="q"
                placeholder="Cari nama, layanan, nomor antrean..."
                value="<?= e(isset($_GET['q']) ? $_GET['q'] : '') ?>"
                aria-label="Cari data pendaftaran"
            >
        </label>

        <!-- Pilih Bulan -->
        <div class="pf-pilih">
            <svg class="pf-ikon" viewBox="0 0 24 24" aria-hidden="true">
                <rect x="3" y="5" width="18" height="16" rx="3"/>
                <path d="M3 10h18M8 3v4M16 3v4"/>
            </svg>
            <select name="bulan" class="<?= ($bulan != '') ? 'aktif' : '' ?>" onchange="this.form.submit()" aria-label="Filter bulan">
                <option value="">Semua Bulan</option>
                <?php foreach ($daftar_bulan as $b) {
                    list($th, $bl) = explode('-', $b['ym']);
                ?>
                    <option value="<?= e($b['ym']) ?>" <?= ($bulan == $b['ym']) ? 'selected' : '' ?>>
                        <?= $nama_bulan[(int)$bl] . ' ' . $th ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <!-- Pilih Status -->
        <div class="pf-pilih">
            <svg class="pf-ikon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 5h18l-7 8v6l-4 2v-8z"/>
            </svg>
            <select name="status" class="<?= ($status != '') ? 'aktif' : '' ?>" onchange="this.form.submit()" aria-label="Filter status">
                <option value="">Semua Status</option>
                <?php foreach ($daftar_status as $s) { ?>
                    <option value="<?= e($s) ?>" <?= ($status == $s) ? 'selected' : '' ?>>
                        <?= e($s) ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <?php if ($mode_hari_ini) { ?>
            <a class="pf-reset" href="index.php?page=pendaftaran&semua=1">Lihat semua</a>
        <?php } ?>

        <?php if ($q != '' || $status != '' || $bulan != '' || $semua) { ?>
            <a class="pf-reset" href="index.php?page=pendaftaran">Atur ulang</a>
        <?php } ?>
    </form>

    <div class="tw">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Pendaftar</th>
                    <th>Jenis Layanan</th>
                    <th>Nomor Antrean</th>
                    <th>Tanggal Daftar</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($data) == 0) { ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty">
                                <?php if ($mode_hari_ini) { ?>
                                    Tidak ada data hari ini.
                                <?php } elseif ($q != '' || $status != '' || $bulan != '') { ?>
                                    Tidak ada data yang cocok dengan pencarian.
                                <?php } else { ?>
                                    Belum ada data pendaftaran.
                                <?php } ?>
                            </div>
                        </td>
                    </tr>
                <?php } ?>

                <?php
                $no = $mulai + 1;
                foreach ($data as $r) {
                ?>
                    <tr<?= ($r['id'] == $baris_ubah) ? ' class="baris-baru"' : '' ?>>
                        <td><?= $no++ ?></td>
                        <td><b><?= e($r['nama']) ?></b></td>
                        <td><?= e($r['Jenis_Layanan']) ?></td>
                        <td>
                            <?php if (!empty($r['Nomor_Antrian'])) { ?>
                                <b><?= e($r['Nomor_Antrian']) ?></b>
                            <?php } else { ?>
                                <span style="color:#999;">-</span>
                            <?php } ?>
                        </td>
                        <td><?= tgl($r['tanggal']) ?></td>
                        <td>
                            <?php if (trim($r['status'] ?? '') === 'Menunggu Verifikasi') { ?>
                                <?php if (!empty($r['sudah_dipanggil'])) { ?>
                                    <?= pill($r['status']) ?>
                                <?php } else { ?>
                                    -
                                <?php } ?>
                            <?php } else { ?>
                                <?= pill($r['status']) ?>
                                <?php if (($r['keterangan'] ?? '') === 'Lewat waktu') { ?>
                                    <span class="pd-lewat">Lewat waktu</span>
                                <?php } ?>
                            <?php } ?>
                        </td>
                        <td>
                            <div class="acts">
                                <?= tombol_lihat($r, 'lihatPendaftaran') ?>
                                <?= tombol_ubah($r, 'ubahPendaftaran') ?>
                                <?= tombol_hapus('index.php?page=pendaftaran', $r['id'], $r['nama']) ?>
                            </div>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

    <?= buat_paging($total, $halaman, count($data), PER_HALAMAN_PENDAFTARAN) ?>
</section>

<script>
    function pdEl(tag, kelas, teks) {
        var el = document.createElement(tag);
        if (kelas) el.className = kelas;
        if (teks !== undefined) el.textContent = teks;
        return el;
    }

    function pdField(label, input, wajib, penuh) {
        var wrap = pdEl('div', 'fld' + (penuh ? ' full' : ''));
        var lab = pdEl('label', '', label + ' ');
        if (wajib) lab.appendChild(pdEl('i', '', '*'));
        wrap.appendChild(lab);
        wrap.appendChild(input);
        return wrap;
    }

    function pdInput(tipe, nama, nilai) {
        var el = document.createElement('input');
        el.type = tipe;
        if (nama) el.name = nama;
        el.value = nilai || '';
        return el;
    }

    function pdTutup(back) {
        if (back && back.parentNode) {
            back.parentNode.removeChild(back);
        }
    }

    /* POPUP KONFIRMASI */
    function pdKonfirmasi(pesan, saatIya) {
        var back = pdEl('div', 'mback pd-konfirmasi');
        back.setAttribute('role', 'dialog');
        back.setAttribute('aria-modal', 'true');
        back.style.zIndex = 150;

        var box = pdEl('div', 'mbox pd-kecil');
        var head = pdEl('div', 'mhead');
        head.appendChild(pdEl('h3', '', 'Konfirmasi'));

        var body = pdEl('div', 'mbody');
        body.appendChild(pdEl('p', 'confirm', pesan));

        var foot = pdEl('div', 'mfoot');
        var tidak = pdEl('button', 'btn ghost', 'Tidak');
        tidak.type = 'button';

        var iya = pdEl('button', 'btn', 'Iya');
        iya.type = 'button';

        foot.appendChild(tidak);
        foot.appendChild(iya);
        box.appendChild(head);
        box.appendChild(body);
        box.appendChild(foot);
        back.appendChild(box);
        document.body.appendChild(back);

        iya.focus();

        tidak.onclick = function () {
            pdTutup(back);
        };

        iya.onclick = function () {
            iya.disabled = true;
            tidak.disabled = true;
            saatIya();
        };

        back.addEventListener('click', function (ev) {
            if (ev.target === back) pdTutup(back);
        });
    }

    /* POPUP UBAH PENDAFTARAN */
    function ubahPendaftaran(tombol) {
        var d = JSON.parse(tombol.dataset.json);
        var bolehProses = +d.boleh_proses === 1;     /* hanya true jika tanggal daftar = hari ini */
        var belumWaktunya = +d.belum_waktunya === 1;
        var sudahDiproses = (d.status === 'Disetujui' || d.status === 'Ditolak');

        var back = pdEl('div', 'mback pd-ubah');
        back.setAttribute('role', 'dialog');
        back.setAttribute('aria-modal', 'true');

        var box = pdEl('div', 'mbox');
        var head = pdEl('div', 'mhead');
        head.appendChild(pdEl('h3', '', 'Ubah Pendaftaran'));

        var x = pdEl('button', 'pd-x');
        x.type = 'button';
        x.setAttribute('aria-label', 'Tutup');
        x.textContent = '×';
        head.appendChild(x);

        var form = document.createElement('form');
        form.method = 'post';
        form.action = 'index.php?page=pendaftaran';
        form.className = 'pd-form';

        var tersembunyi = [
            ['aksi', 'simpan'],
            ['id', d.id],
            ['kembali', window.location.search]
        ];

        tersembunyi.forEach(function (h) {
            form.appendChild(pdInput('hidden', h[0], h[1]));
        });

        var body = pdEl('div', 'mbody');
        var grid = pdEl('div', 'fgrid');

        var nama = pdInput('text', 'nama', d.nama);
        nama.required = true;
        nama.placeholder = 'Contoh: Andi Pratama';

        /* Di luar tanggal pendaftarannya, nama juga dikunci */
        if (!bolehProses) {
            nama.readOnly = true;
            nama.tabIndex = -1;
        }

        grid.appendChild(pdField('Nama Lengkap', nama, !bolehProses ? false : true));

        var layanan = pdInput('text', '', d.Jenis_Layanan || '-');
        layanan.readOnly = true;
        layanan.tabIndex = -1;
        grid.appendChild(pdField('Jenis Layanan', layanan, false));

        /* TANGGAL DAFTAR: TIDAK BISA DIUBAH (supaya aturan "diproses di hari itu" tidak bisa dilewati) */
        var tanggal = pdInput('date', '', d.tanggal);
        tanggal.disabled = true;
        tanggal.tabIndex = -1;
        grid.appendChild(pdField('Tanggal Daftar', tanggal, false));

        /* TANGGAL LAHIR: TIDAK BISA DIUBAH */
        var lahir = pdInput('date', '', d.tanggal_lahir || '');
        lahir.disabled = true;
        lahir.tabIndex = -1;
        grid.appendChild(pdField('Tanggal Lahir', lahir, false));

        /* ALAMAT: TIDAK BISA DIUBAH */
        var alamat = document.createElement('textarea');
        alamat.rows = 2;
        alamat.value = d.alamat || '';
        alamat.readOnly = true;
        alamat.tabIndex = -1;
        alamat.style.resize = 'none';
        grid.appendChild(pdField('Alamat', alamat, false, true));

        var status = document.createElement('select');
        status.name = 'status';
        status.required = true;

        if (!sudahDiproses) {
            var kosong = document.createElement('option');
            kosong.value = '';
            kosong.textContent = 'Pilih status...';
            kosong.disabled = true;
            kosong.selected = true;
            status.appendChild(kosong);
        }

        ['Disetujui', 'Ditolak'].forEach(function (s) {
            var o = document.createElement('option');
            o.value = s;
            o.textContent = s;
            if (s === d.status) o.selected = true;
            status.appendChild(o);
        });

        /* Di luar tanggal pendaftarannya, status dikunci */
        if (!bolehProses) {
            status.disabled = true;
            status.required = false;
            if (sudahDiproses) {
                /* tetap kirim status lama supaya nama masih bisa diperbarui */
                form.appendChild(pdInput('hidden', 'status', d.status));
            }
        }

        grid.appendChild(pdField('Status', status, true));

        var nomor = pdInput(
            'text',
            '',
            d.Nomor_Antrian ? d.Nomor_Antrian : 'Otomatis setelah diproses'
        );

        nomor.readOnly = true;
        nomor.tabIndex = -1;
        grid.appendChild(pdField('Nomor Antrean', nomor, false));

        body.appendChild(grid);

        if (!bolehProses) {
            body.appendChild(pdEl(
                'p',
                'pd-catatan',
                belumWaktunya
                    ? 'Pendaftaran ini baru bisa diproses pada tanggal ' + tgl(d.tanggal) + '.'
                    : 'Tanggal pendaftaran sudah lewat, data tidak bisa diubah lagi.'
            ));
        }

        form.appendChild(body);

        var foot = pdEl('div', 'mfoot');
        var kembali = pdEl('button', 'btn ghost', 'Kembali');
        kembali.type = 'button';

        var simpan = pdEl('button', 'btn', 'Simpan Perubahan');
        simpan.type = 'submit';

        /* Bukan harinya: nama dan status terkunci, tidak ada yang bisa disimpan */
        if (!bolehProses) {
            simpan.disabled = true;
        }

        foot.appendChild(kembali);
        foot.appendChild(simpan);
        form.appendChild(foot);

        box.appendChild(head);
        box.appendChild(form);
        back.appendChild(box);
        document.body.appendChild(back);

        if (bolehProses) nama.focus();

        x.onclick = kembali.onclick = function () {
            pdTutup(back);
        };

        back.addEventListener('mousedown', function (ev) {
            if (ev.target === back) pdTutup(back);
        });

        back.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && !document.querySelector('.pd-konfirmasi')) {
                pdTutup(back);
            }
        });

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (!form.reportValidity()) return;

            pdKonfirmasi(
                'Apakah anda yakin ingin merubah data tersebut?',
                function () {
                    form.submit();
                }
            );
        });
    }

    /* POPUP LIHAT DETAIL PENDAFTARAN */
    function lihatPendaftaran(tombol) {
        var d = JSON.parse(tombol.dataset.json);

        bukaLihat('Detail Pendaftaran', [
            ['Nama Lengkap', d.nama],
            ['Jenis Layanan', d.Jenis_Layanan],
            ['Nomor Antrean', d.Nomor_Antrian ? d.Nomor_Antrian : '-'],
            ['Tanggal Daftar', tgl(d.tanggal)],
            ['Tanggal Lahir', d.tanggal_lahir ? tgl(d.tanggal_lahir) : '-'],
            ['Alamat', d.alamat ? d.alamat : '-'],
            [
                'Status',
                d.status === 'Menunggu Verifikasi'
                    ? (+d.sudah_dipanggil === 1 ? pill(d.status) : '-')
                    : pill(d.status) +
                      (d.keterangan === 'Lewat waktu'
                          ? ' <span class="pd-lewat">Lewat waktu</span>'
                          : ''),
                d.status !== 'Menunggu Verifikasi' || +d.sudah_dipanggil === 1
            ]
        ]);
    }
</script>

<?php include __DIR__ . '/../../../assets/component/footer.php'; ?>