# Laporan Pertemuan 13: Finding Bug, Fixing Bug, dan Small Features

| | |
|---|---|
| **Repositori** | `Dazdimas/Rpl_dimaz`, review dari branch `V1.1`, rilis di branch `V1.2` |
| **Aplikasi live** | https://keuangan-rpl.vercel.app |
| **Bukti tampilan** | [`docs/arsip/bukti/pertemuan-13/P13_01_Screenshot_Web_Live_V1_2_CSV_Filter.png`](../arsip/bukti/pertemuan-13/P13_01_Screenshot_Web_Live_V1_2_CSV_Filter.png) |

## 1. Finding Bug

| Kode | Area | Temuan | Cara reproduksi di V1.1 |
|---|---|---|---|
| BUG-01 | Frontend, form | Form tetap di mode "Edit Transaksi" (judul, tombol "Perbarui", tombol "Batal Edit") walaupun transaksi yang diedit sudah tidak ada. | Klik Edit pada transaksi, hapus transaksi itu di tab lain (atau data demo Vercel direset), lalu muat ulang data. Form masih mengedit ID yang sudah hilang. |
| BUG-02 | Frontend, filter & grafik | (a) Rentang tanggal terbalik (Dari > Sampai) menghasilkan tabel kosong dengan pesan umum, tanpa penjelasan. (b) Grafik menulis "Belum ada pengeluaran / Rp 0" padahal pengeluaran ada, hanya tersaring filter. | (a) Isi Dari = 2026-12-04, Sampai = 2026-12-01. (b) Pilih filter kategori "Gaji" saat sudah ada pengeluaran. |
| BUG-03 | Backend, validasi & export | Keterangan berisi karakter kontrol (baris baru, tab, NUL, BEL) diterima apa adanya oleh API. Di tabel tampil terpotong dan di file CSV memecah baris. | `validasiTransaksi(['keterangan' => "=HYPERLINK(...)\nbaris2\x00\x07", ...])` mengembalikan teks dengan `\n`, `\x00`, `\x07` utuh. |
| BUG-04 | Frontend, responsif HP | Kotak "Batas Anggaran" & "Pengeluaran per Kategori" memakai kolom minimal 320px sehingga lebih lebar dari kontainer di layar < 368px. Form anggaran 2 kolom sempit (label pecah 3 baris), tanggal di tabel pecah "2026-" / "12-03". | Buka aplikasi pada lebar 360px (Android umum): kedua kotak menjorok keluar dari tepi kanan kartu lain. |

## 2. Fixing Bug

| Kode | Perbaikan | File |
|---|---|---|
| BUG-01 | `applyResult()` memanggil `resetForm()` bila `state.editId` tidak ada lagi di data terbaru. Tombol **Esc** di form juga membatalkan edit. | `frontend/assets/app.js` |
| BUG-02 | Pesan khusus untuk rentang tanggal terbalik (info filter + baris tabel), input tanggal dibatasi `min`/`max`, grafik menampilkan "Tidak ada pengeluaran pada filter yang dipilih" bila data tersaring. | `frontend/assets/app.js` |
| BUG-03 | `normalisasiKeterangan()` mengganti karakter kontrol C0/C1, U+2028/U+2029 dengan satu spasi lalu trim. Export CSV memakai `selCsv()` (kutip RFC 4180 + netralisasi rumus `= + - @`). | `backend/config.php` |
| BUG-04 | `.two-col` memakai `minmax(min(320px, 100%), 1fr)`, media query ≤ 600px (padding, form anggaran 1 kolom), tabel `min-width` + gulir horizontal, kolom tanggal/jenis/nominal `nowrap`. | `frontend/assets/style.css` |

## 3. Small Features

1. **Export Riwayat Transaksi ke CSV**: tombol "Export CSV" di judul Riwayat Transaksi. Mengunduh transaksi yang sedang tampil (filter ikut diterapkan) dari endpoint `GET api.php?action=export&cari=&jenis=&kategori=&dari=&sampai=`. File berformat UTF-8 + BOM (huruf non-ASCII terbaca di Excel), nominal tetap angka agar bisa dijumlah.
2. **Pencarian & Filter Cepat**: kolom "Cari keterangan" (langsung saat mengetik, tanpa membedakan huruf besar/kecil) dan filter **Jenis** (Semua / Pemasukan / Pengeluaran), digabung dengan filter tanggal & kategori yang sudah ada. Info "Menampilkan X dari Y transaksi" muncul saat filter aktif. "Reset Filter" mengosongkan semuanya.

## 4. Pengujian

| Suite | Hasil |
|---|---|
| `php tests/unit_tests.php` | **230/230 PASSED** (200 lama + 30 baru: normalisasi keterangan 8, filter 12, CSV 10) |
| `php tests/run_tests.php` | **75/75 PASSED** (69 lama + 6 baru: export CSV, filter export, karakter kontrol) |
| `php tests/security_scan.php` | 18 PASS, 0 FAIL, 1 OPEN (SEC-19 autentikasi, sama seperti V1.1) |
| `php scripts/build.php` | BUILD BERHASIL |

Perilaku frontend (BUG-01, BUG-02, filter, info filter) juga diuji di Chrome headless terhadap backend lokal.
