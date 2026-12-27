<?php
// Pengaturan dashboard East Indonesia Tours.
//
// Simpan salinan file ini dengan nama  eit-config.php  SATU TINGKAT DI ATAS public_html:
//   Benar : domains/eastindonesiatours.com/eit-config.php
//   Salah : domains/eastindonesiatours.com/public_html/eit-config.php
//
// Ganti hanya teks di antara tanda kutip. Jangan kirim isi file ini lewat chat: isinya password.
return [
    'db_host' => 'localhost',
    'db_name' => 'NAMA-DATABASE',      // lengkap dengan awalan, contoh u123456789_eit
    'db_user' => 'USER-DATABASE',      // lengkap dengan awalan
    'db_pass' => 'PASSWORD-DATABASE',

    // Kode untuk membuat akun pertama dan untuk mengganti password yang lupa.
    // Buat sendiri, minimal 16 huruf dan angka acak.
    'setup_key' => 'GANTI-KODE-INI',
];
