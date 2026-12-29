<?php
include_once __DIR__ . '/../../../assets/config/koneksi.php';
include_once __DIR__ . '/../../../assets/component/fungsi.php';

$admin_login = cek_login($koneksi);

// id admin yang sedang login (kolom id_admin di db_ksop_baru)
$id_saya = (int)(isset($admin_login['id_admin']) ? $admin_login['id_admin'] : (isset($admin_login['id']) ? $admin_login['id'] : 0));

$daftar_peran  = array('Super Admin', 'Operator');
$daftar_status = array('Aktif', 'Nonaktif');

// cek apakah yang login adalah Super Admin
$saya_super = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM admin WHERE id_admin = $id_saya AND role = 'super_admin' AND aktif = 1") > 0;


// BAGIAN 1: proses POST (tambah, ubah, hapus)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // selain Super Admin ditolak
    if (!$saya_super) {
        set_pesan('Hanya Super Admin yang boleh mengubah data admin.', 'err');
        pindah('index.php?page=admin');
        exit;
    }

    $aksi = ambil_post('aksi');
    $id   = (int)ambil_post('id');

    if ($aksi == 'simpan') {
        $nama     = ambil_post('nama');
        $username = ambil_post('username');
        $password = ambil_post('password');
        $peran    = ambil_post('peran');
        $status   = ambil_post('status');

        // cek apakah username sudah dipakai admin lain
        $username_cek = bersih($koneksi, $username);
        $sudah_ada = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM admin WHERE username = '$username_cek' AND id_admin <> $id");

        if ($nama == '' || $username == '') {
            set_pesan('Nama dan username wajib diisi.', 'err');
        } elseif ($sudah_ada > 0) {
            set_pesan('Username sudah dipakai admin lain.', 'err');
        } elseif ($id == 0 && $password == '') {
            set_pesan('Kata sandi wajib diisi untuk admin baru.', 'err');
        } elseif ($password != '' && strlen($password) < 6) {
            set_pesan('Kata sandi minimal 6 karakter.', 'err');
        } elseif (!in_array($peran, $daftar_peran) || !in_array($status, $daftar_status)) {
            set_pesan('Peran atau status tidak valid.', 'err');
        } elseif ($id == $id_saya && $status == 'Nonaktif') {
            set_pesan('Akun yang sedang dipakai tidak bisa dinonaktifkan.', 'err');
        } elseif ($id == $id_saya && $peran != 'Super Admin') {
            set_pesan('Peran akun sendiri tidak bisa diturunkan.', 'err');
        } else {
            $role_db  = ($peran == 'Super Admin') ? 'super_admin' : 'petugas';
            $aktif_db = ($status == 'Aktif') ? 1 : 0;

            if ($id > 0) {
                // UBAH. Password hanya diganti kalau diisi.
                if ($password != '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = mysqli_prepare($koneksi, "UPDATE admin SET nama=?, username=?, role=?, aktif=?, password_hash=? WHERE id_admin=?");
                    mysqli_stmt_bind_param($stmt, "sssisi", $nama, $username, $role_db, $aktif_db, $hash, $id);
                } else {
                    $stmt = mysqli_prepare($koneksi, "UPDATE admin SET nama=?, username=?, role=?, aktif=? WHERE id_admin=?");
                    mysqli_stmt_bind_param($stmt, "sssii", $nama, $username, $role_db, $aktif_db, $id);
                }
                $pesan_sukses = 'Admin berhasil diperbarui.';
            } else {
                // TAMBAH ADMIN BARU
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($koneksi, "INSERT INTO admin (nama, username, password_hash, role, aktif) VALUES (?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, "ssssi", $nama, $username, $hash, $role_db, $aktif_db);
                $pesan_sukses = 'Admin berhasil ditambahkan.';
            }

            if (mysqli_stmt_execute($stmt)) {
                set_pesan($pesan_sukses);
            } else {
                set_pesan('Gagal menyimpan admin: ' . mysqli_stmt_error($stmt), 'err');
            }
            mysqli_stmt_close($stmt);
        }
    }

    // HAPUS
    if ($aksi == 'hapus' && $id > 0) {
        $data = ambil_satu($koneksi, "SELECT nama FROM admin WHERE id_admin=$id");
        $jumlah_admin = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM admin");

        if (!$data) {
            set_pesan('Data admin tidak ditemukan.', 'err');
        } elseif ($id == $id_saya) {
            set_pesan('Akun yang sedang dipakai tidak bisa dihapus.', 'err');
        } elseif ($jumlah_admin <= 1) {
            set_pesan('Minimal harus ada satu admin.', 'err');
        } else {
            mysqli_query($koneksi, "DELETE FROM admin WHERE id_admin=$id");
            set_pesan('Admin berhasil dihapus.');
        }
    }

    pindah('index.php?page=admin');
    exit;
}

// BAGIAN 2: ambil data untuk ditampilkan
$q = isset($_GET['q']) ? bersih($koneksi, $_GET['q']) : '';

$kondisi = "1=1";
if ($q != '') {
    $kondisi .= " AND (nama LIKE '%$q%' OR username LIKE '%$q%' OR (CASE role WHEN 'super_admin' THEN 'Super Admin' ELSE 'Operator' END) LIKE '%$q%')";
}

$total   = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM admin WHERE $kondisi");
$halaman = halaman_sekarang($total);
$mulai   = ($halaman - 1) * PER_HALAMAN;
$data    = ambil_semua($koneksi, "SELECT id_admin AS id, nama, username, '' AS email,
        CASE role WHEN 'super_admin' THEN 'Super Admin' ELSE 'Operator' END AS peran,
        CASE aktif WHEN 1 THEN 'Aktif' ELSE 'Nonaktif' END AS status
    FROM admin WHERE $kondisi ORDER BY id_admin ASC LIMIT $mulai, " . PER_HALAMAN);
// catatan: kolom password sengaja tidak diambil


// ========== BAGIAN 3: tampilan (HTML) ==========
$judul_halaman = 'Kelola Admin';
$menu_aktif    = 'admin';
$css_tambahan  = array('admin.css');
$js_tambahan   = array('admin.js');
include __DIR__ . '/../../../assets/component/header.php';
?>

<div class="phead">
    <div>
        <h1>Kelola Admin</h1>
        <p><?= $saya_super ? 'Tambah, ubah, atau hapus akun yang bisa masuk ke dashboard' : 'Daftar akun yang bisa masuk ke dashboard' ?></p>
    </div>
    <?php if ($saya_super) { ?>
    <div>
        <button type="button" class="btn" onclick="tambahAdmin()"><?= ikon('plus') ?>Tambah Admin</button>
    </div>
    <?php } ?>
</div>

<section class="card tcard">
    <?= kotak_pencarian(array()) ?>

    <div class="tw">
        <table>
            <thead>
                <tr>
                    <th>No</th><th>Nama</th><th>Username</th><th>Peran</th>
                    <?php if ($saya_super) { ?><th>Aksi</th><?php } ?>
                </tr>
            </thead>
            <tbody>
            <?php if (count($data) == 0) { ?>
                <tr><td colspan="<?= $saya_super ? 5 : 4 ?>"><div class="empty"><?= ($q != '') ? 'Tidak ada data yang cocok dengan pencarian.' : 'Belum ada admin.' ?></div></td></tr>
            <?php } ?>

            <?php $no = $mulai + 1; foreach ($data as $r) { ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td><b><?= e($r['nama']) ?></b><?= ($r['id'] == $id_saya) ? '<small>Akun Anda</small>' : '' ?></td>
                    <td><?= e($r['username']) ?></td>
                    <td><?= e($r['peran']) ?></td>
                    <?php if ($saya_super) { ?>
                    <td>
                        <div class="acts">
                            <?= tombol_lihat($r, 'lihatAdmin') ?>
                            <?= tombol_ubah($r, 'ubahAdmin', ($r['id'] == $id_saya) ? 'data-akun-sendiri="1"' : '') ?>
                            <?= tombol_hapus('index.php?page=admin', $r['id'], $r['nama']) ?>
                        </div>
                    </td>
                    <?php } ?>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>

    <?= buat_paging($total, $halaman, count($data)) ?>
</section>

<?php include __DIR__ . '/../../../assets/component/footer.php'; ?>
<?php
include_once __DIR__ . '/../../../assets/config/koneksi.php';
include_once __DIR__ . '/../../../assets/component/fungsi.php';

$admin_login = cek_login($koneksi);

// id admin yang sedang login (kolom id_admin di db_ksop_baru)
$id_saya = (int)(isset($admin_login['id_admin']) ? $admin_login['id_admin'] : (isset($admin_login['id']) ? $admin_login['id'] : 0));

$daftar_peran  = array('Super Admin', 'Operator');
$daftar_status = array('Aktif', 'Nonaktif');

// cek apakah yang login adalah Super Admin
$saya_super = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM admin WHERE id_admin = $id_saya AND role = 'super_admin' AND aktif = 1") > 0;


// BAGIAN 1: proses POST (tambah, ubah, hapus)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // selain Super Admin ditolak
    if (!$saya_super) {
        set_pesan('Hanya Super Admin yang boleh mengubah data admin.', 'err');
        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    }

    $aksi = ambil_post('aksi');
    $id   = (int)ambil_post('id');

    if ($aksi == 'simpan') {
        $nama     = ambil_post('nama');
        $username = ambil_post('username');
        $password = ambil_post('password');
        $peran    = ambil_post('peran');
        $status   = ambil_post('status');

        // cek apakah username sudah dipakai admin lain
        $username_cek = bersih($koneksi, $username);
        $sudah_ada = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM admin WHERE username = '$username_cek' AND id_admin <> $id");

        if ($nama == '' || $username == '') {
            set_pesan('Nama dan username wajib diisi.', 'err');
        } elseif ($sudah_ada > 0) {
            set_pesan('Username sudah dipakai admin lain.', 'err');
        } elseif ($id == 0 && $password == '') {
            set_pesan('Kata sandi wajib diisi untuk admin baru.', 'err');
        } elseif ($password != '' && strlen($password) < 6) {
            set_pesan('Kata sandi minimal 6 karakter.', 'err');
        } elseif (!in_array($peran, $daftar_peran) || !in_array($status, $daftar_status)) {
            set_pesan('Peran atau status tidak valid.', 'err');
        } elseif ($id == $id_saya && $status == 'Nonaktif') {
            set_pesan('Akun yang sedang dipakai tidak bisa dinonaktifkan.', 'err');
        } elseif ($id == $id_saya && $peran != 'Super Admin') {
            set_pesan('Peran akun sendiri tidak bisa diturunkan.', 'err');
        } else {
            $role_db  = ($peran == 'Super Admin') ? 'super_admin' : 'petugas';
            $aktif_db = ($status == 'Aktif') ? 1 : 0;

            if ($id > 0) {
                // UBAH. Password hanya diganti kalau diisi.
                if ($password != '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = mysqli_prepare($koneksi, "UPDATE admin SET nama=?, username=?, role=?, aktif=?, password_hash=? WHERE id_admin=?");
                    mysqli_stmt_bind_param($stmt, "sssisi", $nama, $username, $role_db, $aktif_db, $hash, $id);
                } else {
                    $stmt = mysqli_prepare($koneksi, "UPDATE admin SET nama=?, username=?, role=?, aktif=? WHERE id_admin=?");
                    mysqli_stmt_bind_param($stmt, "sssii", $nama, $username, $role_db, $aktif_db, $id);
                }
                $pesan_sukses = 'Admin berhasil diperbarui.';
            } else {
                // TAMBAH ADMIN BARU
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($koneksi, "INSERT INTO admin (nama, username, password_hash, role, aktif) VALUES (?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, "ssssi", $nama, $username, $hash, $role_db, $aktif_db);
                $pesan_sukses = 'Admin berhasil ditambahkan.';
            }

            if (mysqli_stmt_execute($stmt)) {
                set_pesan($pesan_sukses);
            } else {
                set_pesan('Gagal menyimpan admin: ' . mysqli_stmt_error($stmt), 'err');
            }
            mysqli_stmt_close($stmt);
        }
    }

    // HAPUS
    if ($aksi == 'hapus' && $id > 0) {
        $data = ambil_satu($koneksi, "SELECT nama FROM admin WHERE id_admin=$id");
        $jumlah_admin = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM admin");

        if (!$data) {
            set_pesan('Data admin tidak ditemukan.', 'err');
        } elseif ($id == $id_saya) {
            set_pesan('Akun yang sedang dipakai tidak bisa dihapus.', 'err');
        } elseif ($jumlah_admin <= 1) {
            set_pesan('Minimal harus ada satu admin.', 'err');
        } else {
            mysqli_query($koneksi, "DELETE FROM admin WHERE id_admin=$id");
            set_pesan('Admin berhasil dihapus.');
        }
    }

    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// BAGIAN 2: ambil data untuk ditampilkan
$q = isset($_GET['q']) ? bersih($koneksi, $_GET['q']) : '';

$kondisi = "1=1";
if ($q != '') {
    $kondisi .= " AND (nama LIKE '%$q%' OR username LIKE '%$q%' OR (CASE role WHEN 'super_admin' THEN 'Super Admin' ELSE 'Operator' END) LIKE '%$q%')";
}

$total   = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM admin WHERE $kondisi");
$halaman = halaman_sekarang($total);
$mulai   = ($halaman - 1) * PER_HALAMAN;
$data    = ambil_semua($koneksi, "SELECT id_admin AS id, nama, username, '' AS email,
        CASE role WHEN 'super_admin' THEN 'Super Admin' ELSE 'Operator' END AS peran,
        CASE aktif WHEN 1 THEN 'Aktif' ELSE 'Nonaktif' END AS status
    FROM admin WHERE $kondisi ORDER BY id_admin ASC LIMIT $mulai, " . PER_HALAMAN);
// catatan: kolom password sengaja tidak diambil


// ========== BAGIAN 3: tampilan (HTML) ==========
$judul_halaman = 'Kelola Admin';
$menu_aktif    = 'admin';
$css_tambahan  = array('admin.css');
$js_tambahan   = array('admin.js');
include __DIR__ . '/../../../assets/component/header.php';
?>

<div class="phead">
    <div>
        <h1>Kelola Admin</h1>
        <p><?= $saya_super ? 'Tambah, ubah, atau hapus akun yang bisa masuk ke dashboard' : 'Daftar akun yang bisa masuk ke dashboard' ?></p>
    </div>
    <?php if ($saya_super) { ?>
    <div>
        <button type="button" class="btn" onclick="tambahAdmin()"><?= ikon('plus') ?>Tambah Admin</button>
    </div>
    <?php } ?>
</div>

<section class="card tcard">
    <?= kotak_pencarian(array()) ?>

    <div class="tw">
        <table>
            <thead>
                <tr>
                    <th>No</th><th>Nama</th><th>Username</th><th>Peran</th>
                    <?php if ($saya_super) { ?><th>Aksi</th><?php } ?>
                </tr>
            </thead>
            <tbody>
            <?php if (count($data) == 0) { ?>
                <tr><td colspan="<?= $saya_super ? 5 : 4 ?>"><div class="empty"><?= ($q != '') ? 'Tidak ada data yang cocok dengan pencarian.' : 'Belum ada admin.' ?></div></td></tr>
            <?php } ?>

            <?php $no = $mulai + 1; foreach ($data as $r) { ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td><b><?= e($r['nama']) ?></b><?= ($r['id'] == $id_saya) ? '<small>Akun Anda</small>' : '' ?></td>
                    <td><?= e($r['username']) ?></td>
                    <td><?= e($r['peran']) ?></td>
                    <?php if ($saya_super) { ?>
                    <td>
                        <div class="acts">
                            <?= tombol_lihat($r, 'lihatAdmin') ?>
                            <?= tombol_ubah($r, 'ubahAdmin', ($r['id'] == $id_saya) ? 'data-akun-sendiri="1"' : '') ?>
                            <?= tombol_hapus('index.php?page=admin', $r['id'], $r['nama']) ?>
                        </div>
                    </td>
                    <?php } ?>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>

    <?= buat_paging($total, $halaman, count($data)) ?>
</section>

<script>
// kirim form simpan ke alamat halaman ini, supaya tidak "Not Found"
document.addEventListener('submit', function (ev) {
    var aksi = ev.target.querySelector('[name="aksi"]');
    if (aksi && aksi.value === 'simpan') {
        ev.target.setAttribute('action', window.location.href);
        ev.target.setAttribute('method', 'post');
    }
}, true);
</script>

<?php include __DIR__ . '/../../../assets/component/footer.php'; ?>
<?php
// Popup "Profil Saya" + tampilan ikon mata. Di-include dari footer.php
$id_profil = 0;
if (isset($admin_login['id_admin'])) {
    $id_profil = (int)$admin_login['id_admin'];
} elseif (isset($admin_login['id'])) {
    $id_profil = (int)$admin_login['id'];
}
$profil = ambil_satu($koneksi, "SELECT nama, username, role, aktif FROM admin WHERE id_admin = $id_profil");
?>
<style>
    /* ikon mata berada di dalam kolom kata sandi */
    .kotak-sandi { position: relative; display: block; width: 100%; }
    .kotak-sandi input { width: 100%; box-sizing: border-box; padding-right: 52px !important; }
    .kotak-sandi button {
        position: absolute; right: 8px; top: 50%; transform: translateY(-50%);
        display: flex; align-items: center; justify-content: center;
        width: 36px; height: 36px; margin: 0; padding: 0;
        border: 0; border-radius: 8px; background: transparent; color: #6b7194; cursor: pointer;
    }
    .kotak-sandi button:hover { background: #e8eefc; color: #15155a; }
    .kotak-sandi button svg { width: 20px; height: 20px; }

    /* titik-titik = mata merem, teks terlihat = mata melek */
    .kotak-sandi button > * { display: none !important; }
    .kotak-sandi button::before {
        content: ""; width: 20px; height: 20px; background: currentColor;
        -webkit-mask: var(--ikon) center / contain no-repeat;
        mask: var(--ikon) center / contain no-repeat;
    }
    .kotak-sandi input[type="password"] + button { --ikon: url("data:image/svg+xml,%3Csvg%20xmlns%3D%27http%3A//www.w3.org/2000/svg%27%20viewBox%3D%270%200%2024%2024%27%20fill%3D%27none%27%20stroke%3D%27black%27%20stroke-width%3D%272%27%20stroke-linecap%3D%27round%27%20stroke-linejoin%3D%27round%27%3E%3Cpath%20d%3D%27M2%209c2.5%203.5%206%205.5%2010%205.5s7.5-2%2010-5.5%27/%3E%3Cpath%20d%3D%27M5%2012.5%203.5%2015M9.5%2014.3%209%2017M14.5%2014.3l.5%202.7M19%2012.5l1.5%202.5%27/%3E%3C/svg%3E"); }
    .kotak-sandi input[type="text"] + button { --ikon: url("data:image/svg+xml,%3Csvg%20xmlns%3D%27http%3A//www.w3.org/2000/svg%27%20viewBox%3D%270%200%2024%2024%27%20fill%3D%27none%27%20stroke%3D%27black%27%20stroke-width%3D%272%27%20stroke-linecap%3D%27round%27%20stroke-linejoin%3D%27round%27%3E%3Cpath%20d%3D%27M2%2012s3.5-7%2010-7%2010%207%2010%207-3.5%207-10%207-10-7-10-7z%27/%3E%3Ccircle%20cx%3D%2712%27%20cy%3D%2712%27%20r%3D%273%27/%3E%3C/svg%3E"); }

    /* popup profil */
    #popupProfil { width: min(380px, 90vw); border: 0; border-radius: 20px; padding: 28px; text-align: center; color: #15155a; background: #fff; }
    #popupProfil::backdrop { background: rgba(21, 21, 90, .55); }
    #popupProfil .avatar { width: 72px; height: 72px; margin: 0 auto 12px; border-radius: 50%; background: #15155a; color: #fff; font-size: 30px; font-weight: 700; line-height: 72px; }
    #popupProfil h3 { margin: 0 0 16px; }
    #popupProfil dl { margin: 0 0 20px; text-align: left; }
    #popupProfil dl div { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-bottom: 1px solid #e5e8f2; }
    #popupProfil dt { color: #6b7194; }
    #popupProfil dd { margin: 0; font-weight: 600; }
    #popupProfil button { width: 100%; padding: 12px; border: 0; border-radius: 12px; background: #15155a; color: #fff; font: inherit; cursor: pointer; }
</style>

<?php if ($profil) { ?>
<dialog id="popupProfil">
    <div class="avatar"><?= e(strtoupper(substr($profil['nama'], 0, 1))) ?></div>
    <h3><?= e($profil['nama']) ?></h3>
    <dl>
        <div><dt>Username</dt><dd><?= e($profil['username']) ?></dd></div>
        <div><dt>Peran</dt><dd><?= ($profil['role'] == 'super_admin') ? 'Super Admin' : 'Operator' ?></dd></div>
        <div><dt>Status</dt><dd><?= ($profil['aktif'] == 1) ? 'Aktif' : 'Nonaktif' ?></dd></div>
    </dl>
    <form method="dialog"><button>Tutup</button></form>
</dialog>
<?php } ?>

<script>
(function () {
    // klik "Profil Saya" membuka popup
    document.addEventListener('click', function (ev) {
        var menu = ev.target.closest('a, button, li');
        var popup = document.getElementById('popupProfil');
        if (popup && menu && menu.textContent.trim() === 'Profil Saya') {
            ev.preventDefault();
            ev.stopPropagation();
            if (!popup.open) popup.showModal();
        }
    }, true);

    // hilangkan "Kelola Admin" hanya di dropdown profil
    function cariMenu(wadah, teks) {
        return Array.prototype.filter.call(wadah.querySelectorAll('a, button'), function (el) {
            return el.textContent.trim() === teks;
        });
    }
    cariMenu(document, 'Profil Saya').forEach(function (profilSaya) {
        var dropdown = profilSaya.parentElement;
        while (dropdown && dropdown !== document.body && !cariMenu(dropdown, 'Keluar').length) {
            dropdown = dropdown.parentElement;
        }
        if (!dropdown || dropdown === document.body) return;
        cariMenu(dropdown, 'Kelola Admin').forEach(function (el) {
            (el.closest('li') || el).style.display = 'none';
        });
    });

    // satukan tombol mata dengan kolom kata sandinya
    function rapikanMata() {
        document.querySelectorAll('input[type="password"]').forEach(function (input) {
            var tombol = input.nextElementSibling;
            if (!tombol || tombol.tagName !== 'BUTTON' || input.parentElement.classList.contains('kotak-sandi')) return;
            var kotak = document.createElement('span');
            kotak.className = 'kotak-sandi';
            input.parentNode.insertBefore(kotak, input);
            kotak.appendChild(input);
            kotak.appendChild(tombol);
        });
    }
    rapikanMata();
    new MutationObserver(rapikanMata).observe(document.body, { childList: true, subtree: true });
})();
</script>
<?php
// Popup "Profil Saya" + tampilan ikon mata. Di-include dari footer.php
$id_profil = 0;
if (isset($admin_login['id_admin'])) {
    $id_profil = (int)$admin_login['id_admin'];
} elseif (isset($admin_login['id'])) {
    $id_profil = (int)$admin_login['id'];
}
$profil = ambil_satu($koneksi, "SELECT nama, username, role, aktif FROM admin WHERE id_admin = $id_profil");
?>
<style>
    /* ikon mata berada di dalam kolom kata sandi */
    .kotak-sandi { position: relative; display: block; width: 100%; }
    .kotak-sandi input { width: 100%; box-sizing: border-box; padding-right: 52px !important; }
    .kotak-sandi button {
        position: absolute; right: 8px; top: 50%; transform: translateY(-50%);
        display: flex; align-items: center; justify-content: center;
        width: 36px; height: 36px; margin: 0; padding: 0;
        border: 0; border-radius: 8px; background: transparent; color: #6b7194; cursor: pointer;
    }
    .kotak-sandi button:hover { background: #e8eefc; color: #15155a; }
    .kotak-sandi button svg { width: 20px; height: 20px; }

    /* titik-titik = mata merem, teks terlihat = mata melek */
    .kotak-sandi button > * { display: none !important; }
    .kotak-sandi button::before {
        content: ""; width: 20px; height: 20px; background: currentColor;
        -webkit-mask: var(--ikon) center / contain no-repeat;
        mask: var(--ikon) center / contain no-repeat;
    }
    .kotak-sandi input[type="password"] + button { --ikon: url("data:image/svg+xml,%3Csvg%20xmlns%3D%27http%3A//www.w3.org/2000/svg%27%20viewBox%3D%270%200%2024%2024%27%20fill%3D%27none%27%20stroke%3D%27black%27%20stroke-width%3D%272%27%20stroke-linecap%3D%27round%27%20stroke-linejoin%3D%27round%27%3E%3Cpath%20d%3D%27M2%209c2.5%203.5%206%205.5%2010%205.5s7.5-2%2010-5.5%27/%3E%3Cpath%20d%3D%27M5%2012.5%203.5%2015M9.5%2014.3%209%2017M14.5%2014.3l.5%202.7M19%2012.5l1.5%202.5%27/%3E%3C/svg%3E"); }
    .kotak-sandi input[type="text"] + button { --ikon: url("data:image/svg+xml,%3Csvg%20xmlns%3D%27http%3A//www.w3.org/2000/svg%27%20viewBox%3D%270%200%2024%2024%27%20fill%3D%27none%27%20stroke%3D%27black%27%20stroke-width%3D%272%27%20stroke-linecap%3D%27round%27%20stroke-linejoin%3D%27round%27%3E%3Cpath%20d%3D%27M2%2012s3.5-7%2010-7%2010%207%2010%207-3.5%207-10%207-10-7-10-7z%27/%3E%3Ccircle%20cx%3D%2712%27%20cy%3D%2712%27%20r%3D%273%27/%3E%3C/svg%3E"); }

    .pesan-sandi { margin-top: 6px; font-size: 13px; }

    /* popup profil */
    #popupProfil { width: min(380px, 90vw); border: 0; border-radius: 20px; padding: 28px; text-align: center; color: #15155a; background: #fff; }
    #popupProfil::backdrop { background: rgba(21, 21, 90, .55); }
    #popupProfil .avatar { width: 72px; height: 72px; margin: 0 auto 12px; border-radius: 50%; background: #15155a; color: #fff; font-size: 30px; font-weight: 700; line-height: 72px; }
    #popupProfil h3 { margin: 0 0 16px; }
    #popupProfil dl { margin: 0 0 20px; text-align: left; }
    #popupProfil dl div { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-bottom: 1px solid #e5e8f2; }
    #popupProfil dt { color: #6b7194; }
    #popupProfil dd { margin: 0; font-weight: 600; }
    #popupProfil button { width: 100%; padding: 12px; border: 0; border-radius: 12px; background: #15155a; color: #fff; font: inherit; cursor: pointer; }
</style>

<?php if ($profil) { ?>
<dialog id="popupProfil">
    <div class="avatar"><?= e(strtoupper(substr($profil['nama'], 0, 1))) ?></div>
    <h3><?= e($profil['nama']) ?></h3>
    <dl>
        <div><dt>Username</dt><dd><?= e($profil['username']) ?></dd></div>
        <div><dt>Peran</dt><dd><?= ($profil['role'] == 'super_admin') ? 'Super Admin' : 'Operator' ?></dd></div>
        <div><dt>Status</dt><dd><?= ($profil['aktif'] == 1) ? 'Aktif' : 'Nonaktif' ?></dd></div>
    </dl>
    <form method="dialog"><button>Tutup</button></form>
</dialog>
<?php } ?>

<script>
(function () {
    // klik "Profil Saya" membuka popup
    document.addEventListener('click', function (ev) {
        var menu = ev.target.closest('a, button, li');
        var popup = document.getElementById('popupProfil');
        if (popup && menu && menu.textContent.trim() === 'Profil Saya') {
            ev.preventDefault();
            ev.stopPropagation();
            if (!popup.open) popup.showModal();
        }
    }, true);

    // hilangkan "Kelola Admin" hanya di dropdown profil
    function cariMenu(wadah, teks) {
        return Array.prototype.filter.call(wadah.querySelectorAll('a, button'), function (el) {
            return el.textContent.trim() === teks;
        });
    }
    cariMenu(document, 'Profil Saya').forEach(function (profilSaya) {
        var dropdown = profilSaya.parentElement;
        while (dropdown && dropdown !== document.body && !cariMenu(dropdown, 'Keluar').length) {
            dropdown = dropdown.parentElement;
        }
        if (!dropdown || dropdown === document.body) return;
        cariMenu(dropdown, 'Kelola Admin').forEach(function (el) {
            (el.closest('li') || el).style.display = 'none';
        });
    });

    // peringatan kalau konfirmasi kata sandi tidak sama
    function cekSandi(form) {
        var kolom = form.querySelectorAll('.kotak-sandi input');
        if (kolom.length < 2) return true;
        var pesan = form.querySelector('.pesan-sandi');
        if (!pesan) {
            pesan = document.createElement('small');
            pesan.className = 'pesan-sandi';
            kolom[1].parentElement.insertAdjacentElement('afterend', pesan);
        }
        var sama = kolom[0].value === kolom[1].value;
        var tampil = kolom[1].value !== '' || pesan.dataset.wajib === '1';
        pesan.textContent = sama ? 'Kata sandi sudah sama' : 'Kata sandi tidak sama';
        pesan.style.color = sama ? '#1a8a4a' : '#c93a3a';
        pesan.style.display = (tampil && (kolom[0].value || kolom[1].value)) ? 'block' : 'none';
        return sama;
    }
    document.addEventListener('input', function (ev) {
        var form = ev.target.closest('form');
        if (form && ev.target.closest('.kotak-sandi')) cekSandi(form);
    });
    // tombol Simpan ditahan kalau belum sama
    window.addEventListener('submit', function (ev) {
        var pesan;
        if (!cekSandi(ev.target)) {
            ev.preventDefault();
            ev.stopImmediatePropagation();
            pesan = ev.target.querySelector('.pesan-sandi');
            pesan.dataset.wajib = '1';
            cekSandi(ev.target);
        }
    }, true);
    // bersihkan pesan saat form dibuka ulang
    document.addEventListener('click', function () {
        setTimeout(function () {
            document.querySelectorAll('.pesan-sandi').forEach(function (p) {
                var form = p.closest('form');
                var kosong = Array.prototype.every.call(form.querySelectorAll('.kotak-sandi input'), function (i) { return !i.value; });
                if (kosong) { p.style.display = 'none'; delete p.dataset.wajib; }
            });
        }, 0);
    });

    // satukan tombol mata dengan kolom kata sandinya
    function rapikanMata() {
        document.querySelectorAll('input[type="password"]').forEach(function (input) {
            var tombol = input.nextElementSibling;
            if (!tombol || tombol.tagName !== 'BUTTON' || input.parentElement.classList.contains('kotak-sandi')) return;
            var kotak = document.createElement('span');
            kotak.className = 'kotak-sandi';
            input.parentNode.insertBefore(kotak, input);
            kotak.appendChild(input);
            kotak.appendChild(tombol);
        });
    }
    rapikanMata();
    new MutationObserver(rapikanMata).observe(document.body, { childList: true, subtree: true });
})();
</script>