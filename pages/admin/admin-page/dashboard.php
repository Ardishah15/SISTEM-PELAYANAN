<?php
include_once __DIR__ . '/../../../assets/config/koneksi.php';
include_once __DIR__ . '/../../../assets/component/fungsi.php';
$admin_login = cek_login($koneksi);

// BAGIAN UNTUK MENGHITUNG JUMLAH DATA
function sapaan_server()
{
    $jam = (int)(new DateTime('now', new DateTimeZone('Asia/Jakarta')))->format('G');
    if ($jam >= 4 && $jam < 11)  return 'Selamat pagi';
    if ($jam >= 11 && $jam < 15) return 'Selamat siang';
    if ($jam >= 15 && $jam < 18) return 'Selamat sore';
    return 'Selamat malam';
}

$nama_bulan = array('Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');

$bulan_ini = date('Y-m');   // dipakai untuk batas grafik

$jumlah_total     = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM antrean");
$jumlah_menunggu  = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM antrean WHERE status_verifikasi = 'menunggu'");
$jumlah_disetujui = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM antrean WHERE status_verifikasi = 'disetujui'");
$jumlah_ditolak   = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM antrean WHERE status_verifikasi = 'ditolak'");

// persen untuk garis di bawah kartu (dibandingkan dengan total pendaftaran)
function persen_kartu($nilai, $total)
{
    if ($total <= 0) {
        return 0;
    }
    return round($nilai / $total * 100);
}

$kartu = array(
    array('Total Pendaftaran',    $jumlah_total,     0,     'users', 'biru',   'pendaftaran.php',                                 persen_kartu($jumlah_total, $jumlah_total)),
    array('Menunggu Verifikasi',  $jumlah_menunggu,  0,  'clock', 'kuning', 'pendaftaran.php?status=Menunggu+Verifikasi',      persen_kartu($jumlah_menunggu, $jumlah_total)),
    array('Disetujui',            $jumlah_disetujui, 0, 'check', 'hijau',  'pendaftaran.php?status=Disetujui',                persen_kartu($jumlah_disetujui, $jumlah_total)),
    array('Ditolak',              $jumlah_ditolak,   0,   'x',     'merah',  'pendaftaran.php?status=Ditolak',                  persen_kartu($jumlah_ditolak, $jumlah_total))
);

// ANTRIAN HARI INI
$sedang_dilayani = ambil_satu($koneksi, "SELECT nomor_antrian AS nomor FROM antrean WHERE status = 'dipanggil' AND tanggal_antre = CURDATE() ORDER BY id_antrean DESC LIMIT 1");
$nomor_berjalan  = $sedang_dilayani ? $sedang_dilayani['nomor'] : '';
$sisa_antrian    = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM antrean WHERE status = 'menunggu' AND tanggal_antre = CURDATE()");
$selesai_hari    = hitung($koneksi, "SELECT COUNT(*) AS jumlah FROM antrean WHERE status = 'selesai' AND tanggal_antre = CURDATE()");

// Grafik batang: Juli sampai bulan berjalan
$tahun_sekarang = (int)date('Y');
$bulan_sekarang = (int)date('n');
$tahun_mulai    = ($bulan_sekarang >= 7) ? $tahun_sekarang : $tahun_sekarang - 1;

$data_bulan = array();  
for ($t = strtotime($tahun_mulai . '-07-01'); date('Y-m', $t) <= $bulan_ini; $t = strtotime('+1 month', $t)) {
    $data_bulan[date('Y-m', $t)] = array(
        'label'     => $nama_bulan[(int)date('n', $t) - 1],
        'disetujui' => 0,
        'ditolak'   => 0
    );
}

$baris_grafik = ambil_semua(
    $koneksi,
    "SELECT DATE_FORMAT(tanggal_antre, '%Y-%m') AS ym, status_verifikasi AS status, COUNT(*) AS jml
     FROM antrean
     WHERE tanggal_antre >= '$tahun_mulai-07-01'
       AND status_verifikasi IN ('disetujui', 'ditolak')
     GROUP BY ym, status_verifikasi"
);
foreach ($baris_grafik as $r) {
    if (!isset($data_bulan[$r['ym']])) {
        continue;
    }
    $kunci = ($r['status'] == 'disetujui') ? 'disetujui' : 'ditolak';
    $data_bulan[$r['ym']][$kunci] = (int)$r['jml'];
}

// skala sumbu Y: 4 garis bagi, angka bulat
$nilai_terbesar = 4;
foreach ($data_bulan as $b) {
    $nilai_terbesar = max($nilai_terbesar, $b['disetujui'], $b['ditolak']);
}
$langkah   = (int)ceil($nilai_terbesar / 4);
$batas_atas = $langkah * 4;

// tulisan periode di bawah judul grafik, contoh: "Juli – November 2026"
$kunci_bulan = array_keys($data_bulan);
$awal        = explode('-', $kunci_bulan[0]);
$akhir       = explode('-', $kunci_bulan[count($kunci_bulan) - 1]);
$periode     = $nama_bulan[(int)$awal[1] - 1] . (($awal[0] != $akhir[0]) ? ' ' . $awal[0] : '')
             . ' – ' . $nama_bulan[(int)$akhir[1] - 1] . ' ' . $akhir[0];


$judul_halaman = 'Dashboard';
$menu_aktif    = 'dashboard';
$css_tambahan  = array();
$js_tambahan   = array(); 

include __DIR__ . '/../../../assets/component/header.php';
?>

<style>
    .db-hero {
        position: relative;
        display: flex;
        align-items: center;
        min-height: 150px;
        overflow: hidden;
        border-radius: 18px;
        background: linear-gradient(120deg, #1b1a6b, #1f1f7c);
        color: #fff;
        box-shadow: var(--shadow);
    }

    .db-hero-t {
        position: relative;
        z-index: 2;
        padding: 26px 30px;
        max-width: 62%;
    }

    .db-sapa {
        margin: 0;
        font-size: clamp(22px, 3vw, 30px);
        font-weight: 800;
        line-height: 1.2;
        color: #fff;
    }

    .db-caret {
        display: inline-block;
        width: 2px;
        height: .95em;
        margin-left: 3px;
        vertical-align: -0.1em;
        background: #fff;
        animation: db-kedip 1s steps(1) infinite;
    }

    .db-waktu {
        margin: 8px 0 14px;
        font-size: 13.5px;
        color: #d6dbff;
    }

    .db-badge {
        display: inline-block;
        padding: 5px 12px;
        border: 1px solid rgba(255, 255, 255, .45);
        border-radius: 8px;
        font-size: 12.5px;
        color: #fff;
    }

    .db-hero-a {
        position: absolute;
        top: 0;
        right: 0;
        bottom: 0;
        width: 56%;
        z-index: 1;
        -webkit-mask-image: linear-gradient(to right, transparent, #000 22%);
        mask-image: linear-gradient(to right, transparent, #000 22%);
    }

    .db-hero-a svg {
        width: 100%;
        height: 100%;
        display: block;
    }

    .db-kapal {
        animation: db-goyang 4s ease-in-out infinite;
        transform-box: fill-box;
        transform-origin: center bottom;
    }

    .db-ombak-1 { animation: db-ombak 7s linear infinite; }
    .db-ombak-2 { animation: db-ombak 5s linear infinite reverse; }

    /* BAGIAN 4 KARTU STATISTIK */
    .db-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
        margin-top: 18px;
    }

    .db-stat {
        --a1: #2b4ad0;           
        --a2: #7b8cff;           
        --g1: #f1f3ff;          
        --g2: #cdd7ff;         
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 2px;
        padding: 16px 18px 18px;
        border-radius: 18px;
        overflow: hidden;
        isolation: isolate;
        text-decoration: none;
        color: var(--a1);
        background: linear-gradient(135deg, var(--g1) 0%, var(--g2) 100%);
        border: 1px solid rgba(255, 255, 255, .7);
        box-shadow: 0 6px 16px -8px var(--a1);
        transition: transform .22s ease, box-shadow .22s ease;
        animation: db-masuk .7s cubic-bezier(.2, .8, .2, 1) backwards;
    }

    .db-stat:nth-child(1) { animation-delay: .05s; }
    .db-stat:nth-child(2) { animation-delay: .15s; }
    .db-stat:nth-child(3) { animation-delay: .25s; }
    .db-stat:nth-child(4) { animation-delay: .35s; }

    /* bagian cahaya lembut yang melayang di pojok kartu */
    .db-stat::before {
        content: "";
        position: absolute;
        z-index: -1;
        top: -46px;
        right: -34px;
        width: 150px;
        height: 150px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(255, 255, 255, .85) 0%, rgba(255, 255, 255, 0) 70%);
        animation: db-melayang 6s ease-in-out infinite alternate;
    }

    /* efek menonjol saat disorot tetap ada; kursor biasa karena kartu tidak pindah halaman */
    .db-stat { cursor: default; }

    .db-stat:hover {
        transform: translateY(-5px);
        box-shadow: 0 16px 30px -10px var(--a1);
    }

    .db-stat-atas {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 14px;
    }

    /* ikon kartu: diam (tanpa animasi) */
    .db-ikon {
        width: 44px;
        height: 44px;
        border-radius: 13px;
        display: grid;
        place-items: center;
        background: #fff;
        box-shadow: 0 6px 14px -6px var(--a1);
    }

    .db-ikon .ic {
        width: 22px;
        height: 22px;
    }

    .db-label {
        font-size: 13.5px;
        font-weight: 700;
    }

    .db-angka {
        font-size: 36px;
        font-weight: 800;
        line-height: 1.1;
        background: linear-gradient(135deg, var(--a1), var(--a2));
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
        color: transparent;
        width: fit-content;
    }

    .db-garis {
        display: block;
        height: 7px;
        margin-top: 12px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .7);
        overflow: hidden;
    }

    .db-garis i {
        position: relative;
        display: block;
        height: 100%;
        width: var(--lebar);
        border-radius: 999px;
        background: linear-gradient(90deg, var(--a1), var(--a2));
        overflow: hidden;
        animation: db-isi 1.1s cubic-bezier(.2, .8, .2, 1) .4s backwards;
    }

    /* bagian kilau yang berjalan di dalam garis */
    /* .db-garis i::after {
        content: "";
        position: absolute;
        top: 0;
        bottom: 0;
        left: -40%;
        width: 40%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .7), transparent);
        animation: db-kilau 2.6s ease-in-out 1.6s infinite;
    } */

    .db-stat.biru   { --a1: #2b4ad0; --a2: #7b8cff; --g1: #f1f3ff; --g2: #cdd7ff; }
    .db-stat.kuning { --a1: #c98a14; --a2: #f5b83d; --g1: #fff8e8; --g2: #ffdf9f; }
    .db-stat.hijau  { --a1: #16875a; --a2: #4cc98a; --g1: #ecf9f1; --g2: #b9ead0; }
    .db-stat.merah  { --a1: #c93a3a; --a2: #ff7a85; --g1: #fff0ef; --g2: #f8c3c9; }

    /* BAGIAN KARTU BAWAH */
    .db-bawah {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
        gap: 16px;
        margin-top: 18px;
    }

    .db-kartu {
        padding: 22px 24px;
        border-radius: 16px;
        background: #fff;
        box-shadow: var(--shadow);
        border: 1px solid var(--line);
    }

    .db-kartu h2 {
        margin: 0;
        font-size: 18px;
        font-weight: 800;
        color: var(--navy);
    }

    .db-kecil {
        margin: 4px 0 0;
        font-size: 13.5px;
        color: var(--muted);
    }

    /* BAGIAN ANTRIAN HARI INI */
    .db-antrian .db-kecil { margin-top: 22px; }

    .db-nomor {
        margin: 4px 0 14px;
        padding-bottom: 14px;
        border-bottom: 1px dashed var(--line);
        font-size: clamp(38px, 4vw, 52px);
        font-weight: 800;
        letter-spacing: .02em;
        color: var(--navy);
    }

    .db-info {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 10px;
        color: var(--muted);
    }

    .db-info b {
        color: var(--ink);
        margin-left: 2px;
    }

    /* BAGIAN GRAFIK BATANG */
    /* >>> UBAH WARNA BATANG DI SINI <<< (batang + keterangan di bawah grafik ikut berubah) */
    .db-grafik {
        --warna-disetujui: #4a63e7;   /* batang Disetujui (biru tua) */
        --warna-ditolak:   #f0142f;   /* batang Ditolak (merah mencolok) */
    }

    .db-chart {
        display: grid;
        grid-template-columns: 30px minmax(0, 1fr);
        grid-template-rows: 280px 32px;
        margin-top: 18px;
        padding-top: 22px;
    }

    .db-y {
        position: relative;
    }

    .db-y span {
        position: absolute;
        right: 8px;
        transform: translateY(50%);
        font-size: 12.5px;
        color: var(--muted);
    }

    .db-plot {
        position: relative;
    }

    .db-garis-bagi {
        position: absolute;
        left: 0;
        right: 0;
        height: 0;
        border-top: 1px solid #e9ebf5;
    }

    .db-grup-wrap {
        position: absolute;
        inset: 0;
        display: flex;
    }

    .db-grup {
        flex: 1;
        min-width: 0;
        height: 100%;
        display: flex;
        justify-content: center;
        padding: 0 10px;   /* jarak antar bulan tetap renggang */
    }

    .db-batang-wrap {
        height: 100%;
        display: flex;
        align-items: flex-end;
        justify-content: center;
        gap: 2px;   /* jarak 2 batang dalam 1 bulan dibuat rapat */
    }

    .db-batang {
        position: relative;
        width: clamp(14px, 2.4vw, 38px);
        border-radius: 6px 6px 0 0;
        transform-origin: bottom;
        transform: scaleY(0);
        animation: db-naik 1s cubic-bezier(.2, .8, .2, 1) forwards;
    }

    .db-batang.kosong {
        animation: none;
        transform: none;
        background: none;
    }

    .db-batang.hijau { background: var(--warna-disetujui); }
    .db-batang.merah { background: var(--warna-ditolak); }

    .db-batang em {
        position: absolute;
        bottom: 100%;
        left: 50%;
        transform: translateX(-50%);
        margin-bottom: 3px;
        font-style: normal;
        font-size: 12.5px;
        font-weight: 600;
        color: #3c3f66;
        opacity: 0;
        animation: db-muncul .4s ease 1s forwards;
    }

    .db-x {
        grid-column: 2;
        display: flex;
        align-items: center;
    }

    .db-x span {
        flex: 1;
        text-align: center;
        font-size: 13px;
        color: var(--muted);
    }

    .db-legend {
        list-style: none;
        margin: 6px 0 0;
        padding: 0;
        display: flex;
        justify-content: center;
        gap: 18px;
        font-size: 13.5px;
        color: var(--muted);
    }

    .db-legend li {
        display: flex;
        align-items: center;
        gap: 7px;
    }

    .db-legend span {
        width: 14px;
        height: 14px;
        border-radius: 4px;
    }

    .db-legend .hijau { background: var(--warna-disetujui); }
    .db-legend .merah { background: var(--warna-ditolak); }

    /* ANIMASI */
    @keyframes db-kedip   { 50% { opacity: 0; } }
    @keyframes db-goyang  { 0%, 100% { transform: translateY(0) rotate(0); } 50% { transform: translateY(-4px) rotate(-1deg); } }
    @keyframes db-ombak   { from { transform: translateX(0); } to { transform: translateX(-100px); } }
    @keyframes db-isi     { from { width: 0; } }
    @keyframes db-naik    { from { transform: scaleY(0); } to { transform: scaleY(1); } }
    @keyframes db-muncul  { to { opacity: 1; } }
    @keyframes db-masuk   { from { opacity: 0; transform: translateY(26px) scale(.96); } }
    @keyframes db-melayang { from { transform: translate(0, 0) scale(1); } to { transform: translate(-24px, 18px) scale(1.18); } }
    @keyframes db-kilau   { 0% { left: -40%; } 60%, 100% { left: 120%; } }

    @media (prefers-reduced-motion: reduce) {
        .db-stat, .db-stat::before, .db-garis i, .db-garis i::after { animation: none; }
    }

    /* ---------- Layar kecil ---------- */
    @media (max-width: 1099px) {
        .db-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .db-bawah { grid-template-columns: 1fr; }
    }

    @media (max-width: 700px) {
        .db-hero-t { max-width: 100%; padding: 22px 20px; }
        .db-hero-a { opacity: .35; width: 80%; }
    }

    @media (max-width: 700px) {
        .db-batang-wrap { gap: 2px; }
        .db-batang { width: 11px; }
        .db-x span { font-size: 10.5px; }
        .db-batang em { font-size: 11px; }
        .db-stat-atas { flex-wrap: wrap; }
    }

    @media (max-width: 480px) {
        .db-stats { grid-template-columns: 1fr; }
    }
</style>


<!-- ISI DASHBOARD -->
<section class="db-hero" data-nama="<?= e($admin_login['nama']) ?>">
    <div class="db-hero-t">
        <h1 class="db-sapa" aria-live="polite"><span id="db-sapa-teks"><?= sapaan_server() ?>, <?= e($admin_login['nama']) ?></span><span class="db-caret" aria-hidden="true"></span></h1>
        <p class="db-waktu" id="db-waktu">Memuat waktu...</p>
        <span class="db-badge">Antrian berjalan: <b><?= $nomor_berjalan != '' ? e($nomor_berjalan) : '-' ?></b></span>
    </div>

    <div class="db-hero-a" aria-hidden="true">
        <svg viewBox="0 0 460 190" preserveAspectRatio="xMaxYMax meet">
            <circle cx="392" cy="46" r="15" fill="#f2c230"/>
            <circle cx="340" cy="54" r="4" fill="#3b4cb8"/>
            <path d="M262 38 q6 -7 12 0 q6 -7 12 0" fill="none" stroke="#c9d2ff" stroke-width="2" stroke-linecap="round"/>

            <g class="db-kapal">
                <path d="M228 128 H346 L330 152 H244 Z" fill="#1fa35c"/>
                <path d="M233 136 H341" stroke="#fff" stroke-width="2.5" stroke-linecap="round"/>
                <rect x="250" y="104" width="72" height="24" rx="3" fill="#fff"/>
                <rect x="258" y="112" width="8" height="7" rx="1" fill="#1b1a6b"/>
                <rect x="272" y="112" width="8" height="7" rx="1" fill="#1b1a6b"/>
                <rect x="286" y="112" width="8" height="7" rx="1" fill="#1b1a6b"/>
                <rect x="300" y="112" width="8" height="7" rx="1" fill="#1b1a6b"/>
                <rect x="266" y="88" width="38" height="16" rx="3" fill="#fff"/>
                <rect x="274" y="94" width="22" height="5" rx="1" fill="#1b1a6b"/>
                <rect x="283" y="70" width="3" height="18" fill="#e8e8f5"/>
                <rect x="286" y="70" width="12" height="7" fill="#d9363e"/>
            </g>

            <g class="db-ombak db-ombak-1">
                <path d="M-40 160 q25 -14 50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 V200 H-40 Z" fill="#2b46c4" opacity=".55"/>
            </g>
            <g class="db-ombak db-ombak-2">
                <path d="M-60 168 q25 -14 50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 t50 0 V200 H-60 Z" fill="#2b46c4"/>
            </g>
        </svg>
    </div>
</section>


<!-- 4 KARTU STATISTIK -->
<section class="db-stats">
    <?php foreach ($kartu as $k) { ?>
        <div class="db-stat <?= $k[4] ?>">
            <span class="db-stat-atas">
                <span class="db-ikon"><?= ikon($k[3]) ?></span>
            </span>
            <span class="db-label"><?= e($k[0]) ?></span>
            <b class="db-angka" data-ke="<?= (int)$k[1] ?>"><?= (int)$k[1] ?></b>
            <span class="db-garis"><i style="--lebar:<?= (int)$k[6] ?>%"></i></span>
        </div>
    <?php } ?>
</section>

<!-- ANTRIAN HARI INI + GRAFIK  -->
<div class="db-bawah">

    <section class="db-kartu db-antrian">
        <h2>Antrian Hari Ini</h2>
        <p class="db-kecil">Sedang dilayani</p>
        <div class="db-nomor"><?= $nomor_berjalan != '' ? e($nomor_berjalan) : '—' ?></div>
        <ul class="db-info">
            <li>Sisa antrian <b><?= (int)$sisa_antrian ?></b></li>
            <li>Selesai hari ini <b><?= (int)$selesai_hari ?></b></li>
        </ul>
    </section>

    <section class="db-kartu db-grafik">
        <h2>Pendaftaran per Bulan</h2>
        <p class="db-kecil"><?= e($periode) ?></p>

        <div class="db-chart" role="img" aria-label="Grafik batang pendaftaran disetujui dan ditolak per bulan">
            <!-- angka sumbu Y -->
            <div class="db-y">
                <?php for ($i = 0; $i <= 4; $i++) { ?>
                    <span style="bottom:<?= $i * 25 ?>%"><?= $i * $langkah ?></span>
                <?php } ?>
            </div>

            <!-- area batang -->
            <div class="db-plot">
                <?php for ($i = 0; $i <= 4; $i++) { ?>
                    <i class="db-garis-bagi" style="bottom:<?= $i * 25 ?>%"></i>
                <?php } ?>

                <div class="db-grup-wrap">
                    <?php $urut = 0; foreach ($data_bulan as $b) { ?>
                        <div class="db-grup">
                            <div class="db-batang-wrap">
                                <?php
                                $pasangan = array(array('hijau', $b['disetujui'], 'Disetujui'), array('merah', $b['ditolak'], 'Ditolak'));
                                foreach ($pasangan as $p) {
                                    if ($p[1] > 0) { ?>
                                        <div class="db-batang <?= $p[0] ?>"
                                             style="height:<?= round($p[1] / $batas_atas * 100, 2) ?>%; animation-delay:<?= round($urut * 0.14, 2) ?>s"
                                             title="<?= e($b['label']) ?> - <?= $p[2] ?>: <?= (int)$p[1] ?>">
                                            <em><?= (int)$p[1] ?></em>
                                        </div>
                                    <?php } else { ?>
                                        <div class="db-batang kosong"></div>
                                    <?php }
                                    $urut++;
                                } ?>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            </div>

            <!-- nama bulan -->
            <div class="db-x">
                <?php foreach ($data_bulan as $b) { ?>
                    <span><?= e($b['label']) ?></span>
                <?php } ?>
            </div>
        </div>

        <ul class="db-legend">
            <li><span class="hijau"></span>Disetujui</li>
            <li><span class="merah"></span>Ditolak</li>
        </ul>
    </section>

</div>


<script>
(function () {
    var hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    var bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    var kurangGerak = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function dua(n) { return (n < 10 ? '0' : '') + n; }

    // ----- sapaan sesuai jam -----
    function sapaan() {
        var j = new Date().getHours();
        if (j >= 4 && j < 11)  return 'Selamat pagi';
        if (j >= 11 && j < 15) return 'Selamat siang';
        if (j >= 15 && j < 18) return 'Selamat sore';
        return 'Selamat malam';
    }

    // ----- jam berjalan -----
    var elWaktu = document.getElementById('db-waktu');
    function perbaruiWaktu() {
        var s = new Date();
        elWaktu.textContent = hari[s.getDay()] + ', ' + s.getDate() + ' ' + bulan[s.getMonth()] + ' ' + s.getFullYear()
            + ' pukul ' + dua(s.getHours()) + '.' + dua(s.getMinutes()) + '.' + dua(s.getSeconds());
    }
    perbaruiWaktu();
    setInterval(perbaruiWaktu, 1000);

    // ----- teks sapaan diketik satu per satu -----
    var hero  = document.querySelector('.db-hero');
    var elTeks = document.getElementById('db-sapa-teks');
    var kalimat = sapaan() + ', ' + hero.getAttribute('data-nama');
    if (kurangGerak) {
        elTeks.textContent = kalimat;
    } else {
        elTeks.textContent = '';
        var i = 0;
        var ketik = setInterval(function () {
            i++;
            elTeks.textContent = kalimat.slice(0, i);
            if (i >= kalimat.length) clearInterval(ketik);
        }, 55);
    }

    // ----- angka kartu naik dari 0 -----
    var angka = document.querySelectorAll('.db-angka');
    Array.prototype.forEach.call(angka, function (el) {
        var tujuan = parseInt(el.getAttribute('data-ke'), 10) || 0;
        if (kurangGerak || tujuan === 0) { el.textContent = tujuan; return; }
        var mulai = null, lama = 900;
        el.textContent = '0';
        function langkah(t) {
            if (mulai === null) mulai = t;
            var p = Math.min(1, (t - mulai) / lama);
            var halus = 1 - Math.pow(1 - p, 3);
            el.textContent = Math.round(tujuan * halus);
            if (p < 1) requestAnimationFrame(langkah);
        }
        requestAnimationFrame(langkah);
    });
})();
</script>

<?php include __DIR__ . '/../../../assets/component/footer.php'; ?>