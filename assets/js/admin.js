
// ==========================================================
// File: assets/js/admin.js
// Kelola Admin: Tambah, Ubah, dan Lihat
// ==========================================================

function isianAdmin(adminBaru) {
    var fields = [
        { nama: 'nama', label: 'Nama Lengkap', wajib: true },
        {
            nama: 'username',
            label: 'Username',
            wajib: true,
            ph: 'Huruf kecil tanpa spasi'
        },
        {
            nama: 'password',
            label: 'Kata Sandi',
            tipe: 'password',
            wajib: adminBaru,
            ph: adminBaru ? 'Minimal 6 karakter' : 'Kosongkan jika tidak diubah',
            mata: true
        }
    ];

    if (adminBaru) {
        fields.push({
            nama: 'konfirmasi_password',
            label: 'Konfirmasi Kata Sandi',
            tipe: 'password',
            wajib: true,
            ph: 'Masukkan ulang kata sandi',
            mata: true
        });
    }

    fields.push({
        nama: 'peran',
        label: 'Peran',
        tipe: 'select',
        pilihan: ['Super Admin', 'Operator'],
        wajib: true
    });

    fields.push({
        nama: 'status',
        label: 'Status Akun',
        tipe: 'select',
        pilihan: ['Aktif', 'Nonaktif'],
        wajib: true
    });

    return fields;
}

// POPUP TAMBAH
function tambahAdmin() {
    bukaForm({
        judul: 'Tambah Admin',
        file: 'admin.php',
        id: 0,
        tombol: 'Simpan',
        fields: isianAdmin(true),
        data: {
            peran: 'Operator',
            status: 'Aktif'
        },
        validasiPassword: true
    });
}

// POPUP UBAH
function ubahAdmin(tombol) {
    var d = JSON.parse(tombol.dataset.json);
    var akunSendiri = tombol.dataset.akunSendiri === '1';

    bukaForm({
        judul: akunSendiri ? 'Profil Saya' : 'Ubah Admin',
        file: 'admin.php',
        id: d.id,
        tombol: 'Simpan Perubahan',
        fields: isianAdmin(false),
        data: d,
        validasiPassword: false
    });
}

// POPUP LIHAT
function lihatAdmin(tombol) {
    var d = JSON.parse(tombol.dataset.json);

    bukaLihat('Detail Admin', [
        ['Nama Lengkap', d.nama],
        ['Username', d.username],
        ['Peran', d.peran],
        ['Status Akun', pill(d.status), true]
    ], function () {
        ubahAdmin(tombol);
    });
}

// Profil Saya
if (window.location.search.indexOf('profil=1') !== -1) {
    var tombolSendiri = document.querySelector(
        '[data-akun-sendiri="1"]'
    );

    if (tombolSendiri) {
        ubahAdmin(tombolSendiri);
    }
}
