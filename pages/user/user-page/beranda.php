<?php
$tahun = date('Y');

if (isset($_GET['cek'])) {
    date_default_timezone_set('Asia/Jakarta');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    try {
        require_once __DIR__ . '/../../../assets/config/koneksi.php';

        $nama_bulan = array('', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');

        /* Ambil angkanya saja, jadikan 4 digit (1 -> 0001, A001 -> 0001) */
        $angka = preg_replace('/\D/', '', (string)$_GET['cek']);

        if ($angka === '' || strlen($angka) > 6) {
            echo json_encode(array('ada' => false));
            exit;
        }

        $nomor = str_pad((string)(int)$angka, 4, '0', STR_PAD_LEFT);

        /* Nomor mulai 0001 lagi tiap hari, jadi hanya cek antrean hari ini
           (atau hari layanan berikutnya). Nomor dari tanggal yang sudah lewat tidak dihitung. */
        $q = mysqli_prepare($koneksi, "
            SELECT a.nomor_antrian, a.status_verifikasi, a.keterangan, a.tanggal_antre, l.nama_layanan
            FROM antrean a
            JOIN layanan l ON l.id_layanan = a.id_layanan
            WHERE a.nomor_antrian = ?
            AND a.tanggal_antre >= CURDATE()
            ORDER BY a.tanggal_antre ASC, a.id_antrean DESC
            LIMIT 1
        ");
        mysqli_stmt_bind_param($q, 's', $nomor);
        mysqli_stmt_execute($q);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$r) {
            echo json_encode(array('ada' => false));
            exit;
        }

        $status_cek = in_array($r['status_verifikasi'], array('menunggu', 'disetujui', 'ditolak'), true)
            ? $r['status_verifikasi']
            : 'menunggu';

        $t = strtotime($r['tanggal_antre']);

        echo json_encode(array(
            'ada'        => true,
            'nomor'      => $r['nomor_antrian'],
            'layanan'    => $r['nama_layanan'],
            'status'     => $status_cek,
            'keterangan' => isset($r['keterangan']) ? $r['keterangan'] : '',
            'tanggal'    => date('j', $t) . ' ' . $nama_bulan[(int)date('n', $t)] . ' ' . date('Y', $t)
        ), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(array('ada' => false, 'galat' => $e->getMessage()));
    }
    exit;
}

/* =========================================================
   ALAMAT DASAR PROJECT
   File ini ada di pages/user/user-page/, jadi alamat "assets/..."
   harus dihitung dari folder utama project. Dengan begini
   tampilan tetap benar, baik dibuka langsung maupun lewat index.php.
   ========================================================= */
$akar_project = str_replace('\\', '/', (string)realpath(__DIR__ . '/../../..'));
$akar_web     = str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$base = '/';

if ($akar_web !== '' && stripos($akar_project, $akar_web) === 0) {
    $base = rtrim(substr($akar_project, strlen($akar_web)), '/') . '/';
}

/* Alamat untuk cek status: halaman ini sendiri + ?cek=NOMOR (parameter page tetap dibawa) */
$param_cek = $_GET;
unset($param_cek['cek']);
$param_cek['cek'] = '';
$url_cek = strtok($_SERVER['REQUEST_URI'] ?? '', '?') . '?' . http_build_query($param_cek);
?>
<!doctype html>
<html lang="id">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>maritimhub - KSOP Kelas III Tanjung Wangi</title>
    <meta
      name="description"
      content="Ambil nomor antrean online, cek status permohonan, dan lihat persyaratan layanan Kantor Kesyahbandaran dan Otoritas Pelabuhan Kelas III Tanjung Wangi."
    />
    <link rel="icon" href="<?= $base ?>assets/gambar/logo-perhubungan.png" />
    <link rel="stylesheet" href="<?= $base ?>assets/css/beranda.css" />
    <script>
      document.documentElement.classList.add("js");

      /* Layar loading tampil saat pertama dibuka DAN saat halaman di-refresh.
         Kalau halaman dibuka lagi lewat link/navigasi biasa (bukan refresh)
         dan sudah pernah tampil di sesi ini, langsung disembunyikan. */
      try {
        var navigasi = performance.getEntriesByType("navigation")[0];
        var refresh = navigasi ? navigasi.type === "reload"
          : (performance.navigation && performance.navigation.type === 1);

        if (sessionStorage.getItem("maritimhub-loading") === "1" && !refresh) {
          document.documentElement.classList.add("lewati-loading");
        }
      } catch (e) {}
    </script>
    <style>
      .lewati-loading .loading { display: none !important; }
    </style>
  </head>
  <body>
    <!-- LOADING: logo Perhubungan, hilang otomatis saat halaman siap -->
    <div class="loading" id="loading" role="status" aria-label="Memuat halaman">
      <div class="loading-logo">
        <span class="loading-cincin"></span>
        <span class="loading-cincin dua"></span>
        <img src="<?= $base ?>assets/gambar/logo-perhubungan.png" alt="Logo Kementerian Perhubungan" />
      </div>
      <p class="loading-teks">maritim<b>hub</b></p>
      <div class="loading-bar"><i></i></div>
    </div>

    <!-- GARIS PROGRES SCROLL -->
    <div class="progres" id="progres" aria-hidden="true"></div>

    <!-- NAVBAR -->
    <header class="site-header">
      <nav class="navbar">
        <!-- IDENTITAS WEBSITE -->
        <a href="#beranda" class="brand">
          <div class="brand-logos">
            <img src="<?= $base ?>assets/gambar/logo-perhubungan.png" alt="Logo Perhubungan" />
            <img src="<?= $base ?>assets/gambar/logo-hubla.png" alt="Logo Perhubungan Laut" />
          </div>

          <div class="brand-text">
            <h1>
              <span class="maritim">maritim</span><span class="hub">hub</span>
            </h1>
            <p>DIREKTORAT JENDERAL PERHUBUNGAN LAUT</p>
          </div>
        </a>

        <!-- MENU HP -->
        <button
          class="menu-toggle"
          id="menuToggle"
          aria-label="Buka menu"
          aria-expanded="false"
        >
          ☰
        </button>

        <!-- MENU NAVIGASI -->
        <ul class="nav-menu" id="navMenu">
          <li class="nav-indicator" aria-hidden="true"></li>
          <li><a href="#beranda" class="nav-link active">Beranda</a></li>
          <li><a href="#alur" class="nav-link">Alur</a></li>
          <li><a href="#layanan" class="nav-link">Layanan</a></li>
          <li><a href="#informasi" class="nav-link">Informasi</a></li>
          <li><a href="#bantuan" class="nav-link">Bantuan</a></li>
        </ul>
      </nav>
    </header>

    <!-- BERANDA / SLIDESHOW -->
    <section class="hero" id="beranda">
      <div class="slide active">
        <img src="<?= $base ?>assets/gambar/foto-1.jpg" alt="" />
      </div>
      <div class="slide">
        <img src="<?= $base ?>assets/gambar/foto-2.jpg" alt="" />
      </div>
      <div class="slide">
        <img src="<?= $base ?>assets/gambar/foto-3.png" alt="" />
      </div>

      <div class="overlay"></div>

      <div class="hero-content" data-reveal>
        <h4>SELAMAT DATANG</h4>
        <h1>
          Kantor Kesyahbandaran dan Otoritas Pelabuhan <br />Kelas III Tanjung
          Wangi
        </h1>
        <p>
          Ambil nomor antrian secara online dan siapkan persyaratan layanan sebelum datang ke kantor.
        </p>

        <div class="hero-aksi">
          <a href="#alur" class="btn-jelajahi">Jelajahi Website</a>

                    <a href="<?= $base ?>index.php?page=antrean-online" class="btn-antrean">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z" />
              <path d="M13 5v2" /><path d="M13 17v2" /><path d="M13 11v2" />
            </svg>
            Ambil Antrian
          </a>
        </div>
      </div>

      <div class="ombak" aria-hidden="true"><i></i><i></i><i></i></div>

      <div class="dots">
        <button class="dot active" aria-label="Foto 1"></button>
        <button class="dot" aria-label="Foto 2"></button>
        <button class="dot" aria-label="Foto 3"></button>
      </div>
    </section>

    <!-- CEK STATUS PERMOHONAN (terhubung ke database, kodenya ada di atas file ini) -->
    <section class="cek" id="cek-status">
      <div class="cek-kartu reveal" data-reveal data-anim="zoom">
        <div class="cek-atas">
          <div class="cek-info">
            <div class="cek-ikon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="8" /><path d="m21 21-4.3-4.3" />
              </svg>
            </div>
            <div>
              <h3>Cek status permohonan</h3>
              <p>Masukkan nomor permohonan untuk melihat perkembangannya.</p>
            </div>
          </div>

          <form class="cek-form" id="cekForm" novalidate>
            <div class="cek-input">
              <input
                id="cekNomor"
                type="text"
                placeholder="Contoh: 0001"
                autocomplete="off"
                aria-label="Nomor permohonan"
              />
              <button type="submit">Cek status</button>
            </div>
            <div class="cek-pesan" id="cekPesan" role="alert"></div>
          </form>
        </div>

        <div class="cek-hasil" id="cekHasil" aria-live="polite"></div>
      </div>
    </section>

    <!-- ALUR LAYANAN -->
    <section class="alur" id="alur">
      <div class="judul-section reveal" data-reveal>
        <h4>PANDUAN</h4>
        <h2>Alur layanan</h2>
        <p>Empat langkah untuk mendapatkan layanan.</p>
      </div>

      <div class="alur-grid" id="alurGrid" data-reveal>
        <div class="alur-garis"><i></i></div>

        <div class="alur-item" style="--i: 0">
          <div class="alur-ikon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="8" y="2" width="8" height="4" rx="1" />
              <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
              <path d="M12 11h4" /><path d="M12 16h4" /><path d="M8 11h.01" /><path d="M8 16h.01" />
            </svg>
            <span class="alur-no">1</span>
          </div>
          <div class="alur-teks">
            <h3>Pilih layanan</h3>
            <p>Lihat jenis layanan dan siapkan persyaratannya.</p>
          </div>
        </div>

        <div class="alur-item" style="--i: 1">
          <div class="alur-ikon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z" />
              <path d="M13 5v2" /><path d="M13 17v2" /><path d="M13 11v2" />
            </svg>
            <span class="alur-no">2</span>
          </div>
          <div class="alur-teks">
            <h3>Ambil antrian</h3>
            <p>Isi data singkat dan dapatkan nomor antrian.</p>
          </div>
        </div>

        <div class="alur-item" style="--i: 2">
          <div class="alur-ikon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z" />
              <circle cx="12" cy="10" r="3" />
            </svg>
            <span class="alur-no">3</span>
          </div>
          <div class="alur-teks">
            <h3>Datang ke kantor</h3>
            <p>Datang sesuai jadwal dan tunggu nomor dipanggil.</p>
          </div>
        </div>

        <div class="alur-item" style="--i: 3">
          <div class="alur-ikon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="12" cy="12" r="10" /><path d="m9 12 2 2 4-4" />
            </svg>
            <span class="alur-no">4</span>
          </div>
          <div class="alur-teks">
            <h3>Dilayani</h3>
            <p>Petugas memproses permohonanmu di loket.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- JENIS LAYANAN (kartu dibuat dari data di script.js) -->
    <section class="layanan" id="layanan">
      <div class="judul-section reveal" data-reveal>
        <h4>LAYANAN</h4>
        <h2>Jenis layanan</h2>
        <p>Pilih layanan untuk melihat persyaratannya.</p>
      </div>

      <div class="layanan-grid" id="layananGrid"></div>
    </section>

    <!-- INFORMASI: VISI DAN MISI -->
    <section class="informasi" id="informasi">
      <div class="judul-section reveal" data-reveal>
        <h4>INFORMASI</h4>
        <h2>Visi dan Misi</h2>
        <p>Mengenal arah dan tujuan organisasi kami.</p>
      </div>

      <div class="visimisi">
        <!-- VISI -->
        <div class="vm-kartu reveal" data-reveal data-anim="kiri">
          <span class="vm-label">VISI</span>
          <h3>Visi</h3>
          <p>
            Terwujudnya layanan dokumentasi dan informasi hukum di bidang transportasi yang lengkap,
             akurat, mudah, cepat dan terintegrasi. Transportasi Laut yang Maju di Wilayah Kerja KSOP 
             Kelas III Tanjung Wangi menuju Indonesia Emas 2045.
          </p>
        </div>

        <!-- MISI -->
        <div class="vm-kartu reveal" data-reveal data-anim="kanan" style="--d: 0.15s">
          <span class="vm-label">MISI</span>
          <h3>Misi</h3>
          <ol class="misi-list">
            <li>
              Menyediakan layanan di bidang transportasi laut di wilayah kerja KSOP Kelas III 
              Tanjung Wangi yang inklusif dan berkeadilan sesuai standar pelayanan dan keselamatan.
            </li>
            <li>
              Mewujudkan dukungan bidang transportasi laut di wilayah kerja KSOP Kelas III
              Tanjung Wangi terhadap ketahanan dan kemandirian nasional serta pengembangan ekonomi hijau dan ekonomi biru.
            </li>
            <li>
              Melanjutkan pengembangan infrastruktur konektivitas transportasi laut di wilayah 
              kerja KSOP Kelas III Tanjung Wangi yang merata dan terintegrasi secara kesisteman. 
            </li>
            <li>
              Memperkuat kualitas SDM transportasi laut dan penerapan kebijakan transportasi laut di wilayah kerja KSOP Kelas III
              Tanjung Wangi yang sesuai perkembangan teknologi, prinsip kesetaraan dan keberlanjutan.
            </li>
            <li>
              Memperkuat dukungan transportasi laut di wilayah kerja KSOP Kelas III Tanjung Wangi terhadap program hilirisasi,
              industrialisasi, dan sektor ekonomi utama.
            </li>
            <li>
              Mendukung pemerataan pembangunan kawasan perdesaan (3TP) melalui penyediaan transportasi laut di wilayah kerja 
              KSOP Kelas III Tanjung Wangi yang terintegrasi dan terjangkau. 
            </li>
            <li>
              Melanjutkan transformasi tatakelola dalam penyelenggaraan transportasi laut wilayah kerja KSOP Kelas III Tanjung Wangi.
            </li>
            <li>
              Mewujudkan transportasi laut di wilayah kerja KSOP Kelas III Tanjung Wangi yang ramah lingkungan dan berketahanan iklim.
            </li>
          </ol>
        </div>
      </div>
    </section>

    <!-- BANTUAN: HUBUNGI KAMI (kontak dan lokasi) -->
    <section class="bantuan" id="bantuan">
      <div class="judul-section reveal" data-reveal>
        <h4>BANTUAN</h4>
        <h2>Hubungi kami</h2>
        <p>Kontak dan lokasi kantor, siap membantu kebutuhan layananmu.</p>
      </div>

      <div class="bantuan-grid">
        <!-- Ganti teks bertanda (isi ...) dengan data kantor yang sebenarnya -->
        <div class="kontak-daftar">
          <div class="reveal" data-reveal data-anim="kiri">
            <div class="kontak-item">
              <div class="kontak-ikon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z" /><circle cx="12" cy="10" r="3" /></svg>
              </div>
              <div>
                <h3>Alamat</h3>
                <p>Kantor Kesyahbandaran dan Otoritas Pelabuhan Kelas III Tanjung Wangi<br /><span class="isi-nanti">JL Raya Situbondo</span></p>
              </div>
            </div>
          </div>

          <div class="reveal" data-reveal data-anim="kiri" style="--d: 0.12s">
            <div class="kontak-item">
              <div class="kontak-ikon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10" /><path d="M12 6v6l4 2" /></svg>
              </div>
              <div>
                <h3>Jam layanan</h3>
                <p>Senin sampai Jumat, 08.00 sampai 14.00 WIB<br /><span class="isi-nanti"></span></p>
              </div>
            </div>
          </div>

          <div class="reveal" data-reveal data-anim="kiri" style="--d: 0.24s">
            <div class="kontak-item">
              <div class="kontak-ikon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" /></svg>
              </div>
              <div>
                <h3>Telepon dan WhatsApp</h3>
                <p><span class="isi-nanti">  +62 852-3536-1239 (Admin)</span></p>
              </div>
            </div>
          </div>

          <div class="reveal" data-reveal data-anim="kiri" style="--d: 0.36s">
            <div class="kontak-item">
              <div class="kontak-ikon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2" /><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" /></svg>
              </div>
              <div>
                <h3>Gmail</h3>
                <p><span class="isi-nanti">adpeltgwangi@gmail.com</span></p>
              </div>
            </div>
          </div>
        </div>

        <!-- PETA LOKASI
             Untuk peta asli: buka Google Maps, cari kantor, pilih Bagikan, Sematkan peta,
             salin kode iframe, lalu tempel di dalam div.peta menggantikan .peta-isi -->
        <div class="peta reveal" data-reveal data-anim="kanan">
          <div class="peta-isi">
            <div class="peta-titik">
              <svg class="peta-pin" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z" fill="#dc2626" />
                <circle cx="12" cy="10" r="3" fill="#fff" />
              </svg>
            </div>

            <div class="peta-label">
              <strong>KSOP Kelas III Tanjung Wangi</strong>
              <span>Lokasi kantor</span>
            </div>

            <a
              class="peta-tombol"
              href="https://www.google.com/maps/search/?api=1&query=KSOP+Kelas+III+Tanjung+Wangi"
              target="_blank"
              rel="noopener"
            >
              Buka di Google Maps
            </a>
          </div>
        </div>
      </div>
    </section>

    <!-- FOOTER -->
    <footer>
      <p>
        &copy; <span id="tahun"><?= $tahun ?></span> Kantor Kesyahbandaran dan Otoritas
        Pelabuhan Kelas III Tanjung Wangi. All rights reserved.
      </p>
    </footer>

    <!-- POP-UP PERSYARATAN LAYANAN -->
    <dialog id="dlgLayanan" aria-labelledby="dlgJudul">
      <div class="dlg">
        <button class="dlg-tutup" type="button" data-tutup aria-label="Tutup">&times;</button>

        <div class="dlg-kepala">
          <div class="dlg-ikon" id="dlgIkon"></div>
          <div>
            <span class="dlg-label">PERSYARATAN LAYANAN</span>
            <h3 id="dlgJudul"></h3>
          </div>
        </div>

        <p class="dlg-ringkas" id="dlgRingkas"></p>

        <h4 class="dlg-sub">Dokumen yang perlu disiapkan</h4>
        <ul class="dlg-daftar" id="dlgDaftar"></ul>

        <p class="dlg-catatan" id="dlgCatatan"></p>

        <div class="dlg-aksi">
          <a class="btn-antrean" id="dlgAntrean" href="<?= $base ?>index.php?page=antrean-online">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z" />
              <path d="M13 5v2" /><path d="M13 17v2" /><path d="M13 11v2" />
            </svg>
            Ambil antrian
          </a>
          <button type="button" class="btn-sekunder" data-tutup>Tutup</button>
        </div>
      </div>
    </dialog>

    <!-- Script halaman (sama dengan yang dipakai halaman antrean: assets/js/user.js).
         Kalau gagal dimuat, kelas "js" dilepas supaya isi halaman tetap tampil. -->
    <script
      src="<?= $base ?>assets/js/user.js?V=6"
      onerror="document.documentElement.classList.remove('js')"
    ></script>

    <!-- LOADING: pasti tertutup maksimal 1,5 detik, walau script atau gambar lambat -->
    <script>
      (function () {
        var loading = document.getElementById("loading");
        if (!loading) return;

        try { sessionStorage.setItem("maritimhub-loading", "1"); } catch (e) {}

        var sudah = false;
        function tutup() {
          if (sudah) return;
          sudah = true;
          loading.classList.add("selesai");
          setTimeout(function () {
            if (loading.parentNode) loading.parentNode.removeChild(loading);
          }, 700);
        }

        setTimeout(tutup, 1500);
        if (document.readyState === "complete") setTimeout(tutup, 600);
        else window.addEventListener("load", function () { setTimeout(tutup, 600); });
      })();
    </script>

    <!-- CEK STATUS: mencari nomor ke database lewat beranda.php?cek=...
         Memakai form yang sama; handler lama di script.js (data contoh) dilepas. -->
    <script>
      (function () {
        var formLama = document.getElementById("cekForm");
        if (!formLama) return;

        /* Salin form agar handler data contoh dari script.js tidak ikut jalan */
        var form = formLama.cloneNode(true);
        formLama.parentNode.replaceChild(form, formLama);

        var input = document.getElementById("cekNomor");
        var pesan = document.getElementById("cekPesan");
        var hasil = document.getElementById("cekHasil");

        var LABEL = {
          menunggu: "Menunggu verifikasi",
          disetujui: "Disetujui",
          ditolak: "Ditolak",
        };

        function esc(s) {
          return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
            return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
          });
        }

        function tampilkan(html) {
          hasil.innerHTML = "<div>" + html + "</div>";
          requestAnimationFrame(function () { hasil.classList.add("buka"); });
        }

        function tutup() { hasil.classList.remove("buka"); }

        function langkah(status) {
          var ujung =
            status === "disetujui" ? ["selesai", "selesai", "selesai"]
            : status === "ditolak" ? ["selesai", "selesai", "gagal"]
            : ["selesai", "aktif", ""];
          var nama = ["Diajukan", "Diverifikasi", status === "ditolak" ? "Ditolak" : "Disetujui"];
          return '<div class="hasil-langkah">' +
            nama.map(function (n, i) { return '<div class="' + ujung[i] + '">' + n + "</div>"; }).join("") +
            "</div>";
        }

        form.addEventListener("submit", function (e) {
          e.preventDefault();
          pesan.textContent = "";
          var nomor = input.value.trim();

          if (!nomor) {
            pesan.textContent = "Masukkan nomor permohonan.";
            form.classList.remove("goyang");
            void form.offsetWidth;
            form.classList.add("goyang");
            tutup();
            input.focus();
            return;
          }

          tampilkan('<div class="hasil-muat"><i></i>Memeriksa nomor permohonan…</div>');

          fetch(<?= json_encode($url_cek) ?> + encodeURIComponent(nomor), { cache: "no-store" })
            .then(function (r) { return r.json(); })
            .catch(function () { return { galat: "Gagal menghubungi server." }; })
            .then(function (data) {
              if (data && data.galat) {
                tutup();
                pesan.textContent = "Terjadi kesalahan: " + data.galat;
                return;
              }

              if (!data || !data.ada) {
                tutup();
                pesan.textContent = "Nomor antrean tidak ditemukan untuk hari ini. Periksa kembali nomornya.";
                return;
              }

              var label = LABEL[data.status] || data.status;
              var tambahan = data.keterangan ? " (" + esc(data.keterangan) + ")" : "";

              tampilkan(
                '<div class="hasil-isi">' +
                  '<div class="hasil-atas">' +
                    "<div><small>Nomor permohonan</small><strong>" + esc(data.nomor) + "</strong></div>" +
                    '<span class="lencana ' + esc(data.status) + '">' + esc(label) + tambahan + "</span>" +
                  "</div>" +
                  langkah(data.status) +
                  '<p class="hasil-catatan">' + esc(data.layanan) + " · tanggal datang " + esc(data.tanggal) + "</p>" +
                "</div>"
              );
            });
        });

        input.addEventListener("input", function () { pesan.textContent = ""; });
      })();
    </script>
  </body>
</html>