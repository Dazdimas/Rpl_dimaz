# Catatan Perubahan (Changelog)

Format mengikuti [Keep a Changelog](https://keepachangelog.com/id/1.1.0/). Berlaku untuk codebase PHP di branch `utama` (sebelumnya `main` dan `php-keuangan`).

## [1.3.0] - 2026-12-17 - Daftar Akun & Login

### Ditambahkan

- **Daftar akun, login, dan logout.** Akun disimpan di `users.json` dengan `password_hash()`; sesi memakai token acak yang berlaku 7 hari, dan server hanya menyimpan hash token-nya.
- Endpoint `POST ?action=register`, `POST ?action=login`, `POST ?action=logout`, dan `GET ?action=me`.
- Tampilan Masuk/Daftar, nama pengguna, dan tombol Logout di header.
- 40 unit test (total **270 UT**) dan 21 test integrasi (total **96**) untuk akun, sesi, akses tanpa token, dan isolasi data.
- `.vscode/settings.json` untuk menyembunyikan file konfigurasi dari Explorer.

### Diubah (perlu diperhatikan)

- **Semua endpoint data dan export CSV wajib header `Authorization: Bearer <token>`**; tanpa token dijawab HTTP 401 (menutup SEC-19).
- Transaksi dan anggaran disimpan per akun di `data-<id>.json`. `data.json` lama diserahkan ke akun pertama yang didaftarkan.
- Halaman status backend tidak lagi menampilkan total keuangan.

### Belum ditangani

- Di Vercel, akun dan data berada di `/tmp` sehingga bisa terhapus sewaktu-waktu.
- Belum ada batas percobaan login dan fitur lupa password.

## [1.2.0] - 2026-12-04 - Perbaikan Bug & Fitur Kecil (Pertemuan 13)

Rincian temuan dan bukti: [Laporan Pertemuan 13](docs/laporan/P13_Laporan_Project_Review.md).

### Ditambahkan

- **Export CSV Riwayat Transaksi**: tombol "Export CSV" mengunduh transaksi yang sedang tampil (mengikuti filter) sebagai `riwayat-transaksi-YYYY-MM-DD.csv`. File dibuat backend lewat `GET api.php?action=export` (UTF-8 + BOM agar terbaca Excel, sel dikutip sesuai RFC 4180, rumus `= + - @` dinetralkan).
- **Pencarian & filter cepat**: kolom "Cari keterangan" (tanpa membedakan huruf besar/kecil) dan filter jenis (Semua / Pemasukan / Pengeluaran), plus info "Menampilkan X dari Y transaksi".
- 30 unit test baru (total **230 UT**) dan 6 test integrasi export/normalisasi (total 75).

### Diperbaiki

- **BUG-01** Form tetap dalam mode "Edit Transaksi" setelah transaksi yang diedit hilang saat data dimuat ulang (dihapus di tab lain/data demo direset). Kini form otomatis kembali ke "Tambah Transaksi"; tombol Esc juga membatalkan edit.
- **BUG-02** Filter/grafik pada data kosong: rentang tanggal terbalik (Dari > Sampai) menghasilkan tabel kosong tanpa penjelasan, dan grafik menulis "Belum ada pengeluaran" walau pengeluaran ada tetapi tersaring filter. Kini ada pesan yang tepat dan input tanggal dibatasi `min`/`max`.
- **BUG-03** Karakter kontrol (baris baru, tab, NUL, U+2028) di keterangan diterima apa adanya lewat API dan akan merusak baris CSV. Kini dinormalisasi menjadi satu spasi.
- **BUG-04** Tampilan HP: kolom 320px pada kotak anggaran & grafik lebih lebar dari kontainer di layar < 368px, form anggaran sempit (label pecah 3 baris), dan tanggal di tabel pecah ("2026-" / "12-03"). Grid kini `min(320px, 100%)`, tabel digulir horizontal, padding disesuaikan.

## [Unreleased]

### Diperbaiki

- ID transaksi yang dihapus tidak lagi dipakai ulang oleh transaksi baru, sehingga tab yang masih menampilkan data lama tidak bisa mengedit/menghapus transaksi yang salah.
- Nominal seperti `025000` atau `1e3` yang lolos validasi browser kini dikirim sebagai angka (sebelumnya ditolak server).
- Keterangan yang hanya berisi spasi dan batas anggaran tidak valid ditolak di frontend dengan pesan yang jelas.
- Saat backend tidak bisa dihubungi, tabel dan grafik menampilkan status, bukan area kosong.
- File data tanpa `budget_bulanan` tidak lagi menyebabkan error 500.

### Diubah

- **Aplikasi dimulai dalam kondisi kosong**: data contoh (3 transaksi, batas anggaran Rp 3.000.000) dan saldo awal Rp 5.000.000 dihapus. Pengguna baru melihat saldo awal, pemasukan, pengeluaran, dan saldo akhir Rp 0 serta riwayat transaksi kosong. Seed transaksi di `database.sql` juga dihapus; tabel dan kategori tetap dipertahankan.
- **Grafik "Pengeluaran per Kategori" tidak lagi kosong putih**: saat belum ada pengeluaran, grafik doughnut menampilkan lingkaran abu-abu dengan tulisan "Belum ada pengeluaran / Rp 0" di tengahnya, dan langsung berganti ke proporsi kategori begitu ada transaksi pengeluaran.
- **Tampilan diperbarui**: subjudul di bawah judul, latar halaman abu-abu lembut (`#f1f5f9`), kartu ringkasan dengan ikon SVG dan badge warna, footer hak cipta, serta badge "By Dimas Muzakki" di pojok kanan bawah yang tidak menghalangi klik.
- **Repositori dirapikan**: `utama` menjadi satu-satunya branch, branch lama disimpan sebagai tag `arsip/*`. Video demo dipindah ke `docs/bukti/`, README ditulis ulang, `.gitignore` diperluas, dan `.env.example` serta `jalankan_aplikasi.bat` yang kosong kini berisi konfigurasi dan peluncur lokal yang benar.
- Tabel kosong menampilkan ajakan menambah transaksi pertama, dan angka ringkasan tidak pernah tampil sebagai `NaN`.

## [1.1.0] - 2026-11-05 - Pengerasan Keamanan (Pertemuan 8)

### Keamanan

Kode `SEC-xx` merujuk ke [Laporan Keamanan](docs/laporan/P08_Laporan_Keamanan.md).

- **CORS `*` diganti daftar izin origin**, dan permintaan dari origin lain ditolak server dengan HTTP 403 (SEC-01 s.d. SEC-04).
- **Endpoint tulis hanya menerima `application/json`**, sehingga form/`text/plain` lintas situs tidak bisa memicu CSRF (SEC-03).
- **File data dipindah dari `backend/data.json` ke `storage/data.json`**, di luar web root, agar tidak bisa diunduh lewat URL (SEC-05).
- **Validasi input diperketat**: tanggal harus nyata, nominal dibatasi 1 s.d. 999.999.999.999, `keterangan` maksimal 255 karakter dan UTF-8 valid, body maksimal 16 KB (SEC-07, SEC-08, SEC-11, SEC-12).
- **Penulisan data dibuat atomik dan gagal dengan aman**: byte UTF-8 rusak tidak lagi mengosongkan file data, dan file rusak tidak lagi ditimpa data contoh (SEC-09, SEC-15).
- **Pesan error tidak lagi memuat path atau stack trace**. Klien menerima pesan umum dan kode referensi (SEC-10).
- **Header keamanan ditambahkan** (`nosniff`, CSP, `X-Frame-Options`, `Referrer-Policy`, `Cache-Control`) dan `X-Powered-By` dihapus (SEC-13, SEC-14).
- **Frontend**: Chart.js dari CDN dikunci dengan SRI, CSP ditambahkan, dan seluruh field tabel di-escape (SEC-17).
- **Penguncian file per request** mencegah update hilang saat ada permintaan bersamaan.

### Ditambahkan

- Log aman JSON Lines di `storage/logs/app.log`, dengan sensor rahasia dan data keuangan (SEC-18).
- `tests/run_tests.php`: 60 unit & integration test tanpa dependensi.
- `tests/security_scan.php`: pemindai keamanan dengan 19 pemeriksaan yang bisa diulang.
- `scripts/build.php` dan `scripts/smoke_test.php`: build paket demo dan pemeriksaan demo yang berjalan.
- Variabel lingkungan `KEUANGAN_DATA_FILE`, `KEUANGAN_LOG_FILE`, `KEUANGAN_ALLOWED_ORIGINS`.
- Dokumen `docs/laporan/P08_Laporan_Keamanan.md`, `docs/laporan/P08_Log_dan_Error.md`, `docs/laporan/P08_Verifikasi_Sistem.md`, dan folder `docs/bukti/`.

### Diubah (perlu diperhatikan)

- **API lebih ketat**: `tanggal`, `jenis`, atau `kategori` yang tidak valid kini ditolak HTTP 400. Sebelumnya diganti diam-diam dengan nilai bawaan.
- **API**: `POST`/`PUT` tanpa `Content-Type: application/json` kini ditolak HTTP 415.
- **Data lama berpindah otomatis**: `backend/data.json` dipindah ke `storage/data.json` saat aplikasi pertama kali berjalan.
- **README** diperbarui dengan panduan fresh clone, dan status fitur disesuaikan dengan kode yang sebenarnya.

### Diperbaiki

- Error 404 `favicon.ico` di konsol browser.

### Belum Ditangani

- **Autentikasi & otorisasi belum ada (SEC-19).** Aplikasi hanya aman dijalankan di `localhost`. Lihat [risiko terbuka](docs/laporan/P08_Laporan_Keamanan.md#4-risiko-yang-masih-terbuka).

## [1.0.0] - 2026-10-29

- Fitur kategori, edit/hapus transaksi, filter, grafik pengeluaran, dan batas anggaran bulanan.
