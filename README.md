# 💰 Pencatat Keuangan

Aplikasi web untuk mencatat pemasukan dan pengeluaran harian, memantau saldo, dan menjaga anggaran bulanan tetap terkendali, dalam satu halaman yang sederhana.

**🌐 Demo live: [keuangan-rpl.vercel.app](https://keuangan-rpl.vercel.app)**

![Tampilan aplikasi Pencatat Keuangan](docs/tampilan_aplikasi.png)

> ℹ️ Demo online belum memiliki login, dan datanya disimpan sementara di server Vercel, sehingga bisa kembali kosong sewaktu-waktu. Jangan masukkan data keuangan asli.

---

## ✨ Fitur Utama

- **Ringkasan keuangan otomatis**: saldo awal, total pemasukan, total pengeluaran, dan saldo akhir dihitung langsung dari transaksi.
- **Kelola transaksi**: tambah, edit, dan hapus transaksi pemasukan/pengeluaran lengkap dengan tanggal, kategori, keterangan, dan nominal.
- **Filter riwayat**: saring transaksi berdasarkan rentang tanggal dan kategori.
- **Grafik pengeluaran per kategori**: grafik doughnut (Chart.js) yang langsung ter-update setiap ada transaksi.
- **Batas anggaran bulanan**: progress bar dengan peringatan saat pengeluaran mendekati atau melewati batas.
- **Mulai dari nol**: pengguna baru membuka aplikasi dalam kondisi kosong (semua Rp 0) dan mengisi datanya sendiri.
- **Keamanan dasar**: validasi input di server, CORS berbasis daftar izin, Content Security Policy, dan log yang menyamarkan data keuangan. Rinciannya ada di [Laporan Keamanan](docs/LAPORAN_KEAMANAN.md).

```text
Saldo akhir = Saldo awal + Total pemasukan − Total pengeluaran
```

## 🛠️ Teknologi

| Bagian | Teknologi |
|---|---|
| Frontend | HTML5, CSS3, JavaScript (vanilla), [Chart.js](https://www.chartjs.org/) |
| Backend | PHP 8 (REST API berbasis JSON, tanpa framework) |
| Penyimpanan | File JSON (`storage/data.json`) dengan penulisan atomik |
| Deployment | [Vercel](https://vercel.com) (frontend statis + runtime `vercel-php` untuk API) |
| Pengujian | Test unit & integrasi PHP, pemindaian keamanan, smoke test |

## 🚀 Deployment

Aplikasi di-deploy ke Vercel dari branch `main` sebagai dua project:

| Project | Folder | URL |
|---|---|---|
| `keuangan-rpl` (frontend) | `frontend/` | https://keuangan-rpl.vercel.app |
| `keuangan-rpl-api` (backend) | `backend/` | https://keuangan-rpl-api.vercel.app/api.php |

Setiap push ke `main` otomatis men-deploy ulang kedua project. Bukti deploy ada di [`docs/bukti/deploy/`](docs/bukti/deploy/).

## 📁 Struktur Proyek

```text
├── backend/              REST API PHP
│   ├── api.php           Endpoint utama (GET/POST/PUT/DELETE)
│   ├── config.php        Konfigurasi, validasi, penyimpanan, dan logging
│   ├── api/              Entrypoint untuk runtime Vercel
│   └── database.sql      Rancangan skema MySQL (belum dipakai)
├── frontend/             Antarmuka web
│   ├── index.html
│   ├── assets/           app.js, style.css, config.js
│   └── vercel-build.mjs  Menyuntikkan URL API saat build di Vercel
├── tests/                Test unit, integrasi, dan pemindaian keamanan
├── scripts/              Build paket demo dan smoke test
├── storage/              Data & log runtime (tidak di-commit)
└── docs/                 Laporan, bukti pengujian, video demo, dan presentasi
```

## 💻 Menjalankan Secara Lokal

**Prasyarat:** Git dan PHP 8.0+ dengan ekstensi `mbstring` (teruji di PHP 8.2.12 dari XAMPP). Composer, Node.js, dan MySQL tidak diperlukan.

```bash
git clone https://github.com/Dazdimas/Rpl_dimaz.git
cd Rpl_dimaz

# Terminal 1: backend
php -S localhost:8000 -t backend

# Terminal 2: frontend
php -S localhost:8080 -t frontend
```

Buka **http://localhost:8080**. Di Windows, cukup klik dua kali `jalankan_aplikasi.bat` untuk menjalankan keduanya sekaligus.

> Frontend memanggil API di `http://localhost:8000/api.php`, jadi backend harus memakai port 8000. Untuk mengosongkan data lokal, hentikan backend lalu hapus `storage/data.json`.

### Build, test, dan pemeriksaan

| Keperluan | Perintah | Hasil yang diharapkan |
|---|---|---|
| Build lengkap (lint, test, scan, rakit `dist/`) | `php scripts/build.php` | `BUILD BERHASIL: 8 file di dist/keuangan-demo` |
| Test unit & integrasi | `php tests/run_tests.php` | `ALL PASSED: 68/68 test lulus` |
| Pemindaian keamanan | `php tests/security_scan.php` | `18 PASS, 0 FAIL, 1 OPEN` |
| Smoke test (server harus berjalan) | `php scripts/smoke_test.php` | `SMOKE TEST PASS` |

`1 OPEN` pada pemindaian keamanan adalah risiko yang sudah diketahui, yaitu fitur login yang belum ada.

### Konfigurasi (opsional)

Pengaturan dibaca dari environment variable. Contohnya ada di [`.env.example`](.env.example).

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `KEUANGAN_ALLOWED_ORIGINS` | `http://localhost:8080,http://127.0.0.1:8080` | Origin frontend yang boleh memanggil API |
| `KEUANGAN_DATA_FILE` | `storage/data.json` | Lokasi file data |
| `KEUANGAN_LOG_FILE` | `storage/logs/app.log` | Lokasi file log |
| `API_URL` (build frontend Vercel) | — | Alamat API yang dipakai frontend |

### Kendala umum

| Gejala | Solusi |
|---|---|
| `php` tidak dikenali | Tambahkan folder PHP (mis. `C:\xampp\php`) ke `PATH`, lalu buka ulang terminal |
| `Failed to listen on localhost:8000` | Port sedang dipakai program lain. Hentikan program tersebut |
| `Gagal mengambil data dari backend` | Pastikan backend berjalan di port 8000 |
| Grafik tidak muncul | Periksa koneksi internet (Chart.js dimuat dari CDN) |
| Error server dengan kode `ref` | Cari kode tersebut di `storage/logs/app.log`. Lihat [panduan error](docs/LOG_DAN_ERROR.md) |

## 🗺️ Rencana Pengembangan

- [ ] Login dan akun per pengguna (data terpisah untuk setiap pengguna)
- [ ] Saldo awal yang bisa diatur pengguna
- [ ] Penyimpanan permanen di database (rancangan ada di `backend/database.sql`)
- [ ] Peran Admin untuk mengelola data

## 📚 Dokumentasi

- [Video demo](docs/bukti/demo_keuangan.mp4)
- [Slide presentasi](docs/presentasi/presentasi.html)
- [Changelog](CHANGELOG.md)
- [Laporan Keamanan](docs/LAPORAN_KEAMANAN.md)
- [Log & Analisis Error](docs/LOG_DAN_ERROR.md)
- [Verifikasi Akhir](docs/VERIFIKASI.md)

## 👤 Pembuat

**Dimas Muzakki** · GitHub [@Dazdimas](https://github.com/Dazdimas)

Proyek mata kuliah Rekayasa Perangkat Lunak (RPL), © 2026.
