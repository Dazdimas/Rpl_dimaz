# 💰 Pencatat Keuangan

Aplikasi web untuk mencatat pemasukan dan pengeluaran harian, memantau saldo, dan menjaga anggaran bulanan tetap terkendali, dalam satu halaman yang sederhana.

## 🌐 Live Demo (Deployment Vercel)

| | Link |
|---|---|
| **Frontend** | **https://keuangan-rpl.vercel.app** |
| Backend API | https://keuangan-rpl-api.vercel.app |

> ✅ Aplikasi sudah online di Vercel dan dapat langsung dicoba dalam **mode demo**: daftar akun, lalu masuk. Akun dan data demo bersifat sementara dan bisa terhapus, jadi gunakan data contoh dan jangan memakai password yang dipakai di tempat lain.

![Tampilan aplikasi Pencatat Keuangan](docs/arsip/bukti/pertemuan-09/P09_Screenshot_Tampilan_Awal_Web.png)

---

## ✨ Fitur Utama

- **Akun pribadi**: daftar, login, dan logout. Transaksi dan anggaran setiap pengguna terpisah.
- **Ringkasan keuangan otomatis**: saldo awal, total pemasukan, total pengeluaran, dan saldo akhir dihitung langsung dari transaksi.
- **Kelola transaksi**: tambah, edit, dan hapus transaksi pemasukan/pengeluaran lengkap dengan tanggal, kategori, keterangan, dan nominal.
- **Pencarian & filter riwayat**: cari keterangan, saring berdasarkan jenis, kategori, dan rentang tanggal.
- **Export CSV**: unduh riwayat transaksi sesuai filter yang aktif.
- **Grafik pengeluaran per kategori**: grafik doughnut yang langsung ter-update setiap ada transaksi.
- **Batas anggaran bulanan**: progress bar dengan peringatan saat pengeluaran mendekati atau melewati batas.
- **Mulai dari nol**: pengguna baru membuka aplikasi dalam kondisi kosong dan mengisi datanya sendiri.
- **Aman secara dasar**: password di-hash, API wajib token, validasi input di server, CORS berbasis daftar izin, dan Content Security Policy.

```text
Saldo akhir = Saldo awal + Total pemasukan − Total pengeluaran
```

## 📍 Status Fitur

| Fitur | Status |
|---|---|
| Daftar akun, login, dan logout | ✅ Tersedia |
| Tambah, edit, hapus, filter, dan export CSV transaksi | ✅ Tersedia |
| Ringkasan saldo dan grafik pengeluaran per kategori | ✅ Tersedia |
| Batas anggaran bulanan | ✅ Tersedia |
| Saldo awal | ✅ Tersedia (Default Rp 0, dihitung otomatis dari transaksi) |
| Deployment online | ✅ Tersedia (Vercel) |
| Penyimpanan permanen di versi online | ⬜ Belum (akun & data demo di `/tmp` bisa terhapus) |

## 🛠️ Teknologi

| Bagian | Teknologi |
|---|---|
| Frontend | HTML5, CSS3, JavaScript (vanilla), [Chart.js](https://www.chartjs.org/) |
| Backend | PHP 8 (REST API berbasis JSON, tanpa framework) |
| Penyimpanan | File JSON dengan penulisan atomik |
| Deployment | [Vercel](https://vercel.com) (frontend statis + runtime `vercel-php` untuk API) |

## 📁 Struktur Proyek

```text
├── backend/      REST API PHP (api.php, config.php) + entrypoint Vercel di api/
├── frontend/     Antarmuka web (index.html, assets/)
├── tests/        Test unit, integrasi, dan pemindaian keamanan
├── scripts/      Build paket dan smoke test
├── storage/      Data runtime lokal (tidak di-commit)
└── docs/         Dokumentasi: laporan/, presentasi/, arsip/ (indeks di docs/README.md)
```

## 💻 Instalasi & Menjalankan Secara Lokal

**Prasyarat:** Git dan PHP 8.0+ dengan ekstensi `mbstring`. Composer, Node.js, dan MySQL tidak diperlukan.

```bash
git clone -b utama https://github.com/Dazdimas/Rpl_dimaz.git
cd Rpl_dimaz

# Terminal 1: backend
php -S localhost:8000 -t backend

# Terminal 2: frontend
php -S localhost:8080 -t frontend
```

Buka **http://localhost:8080**. Di Windows, cukup klik dua kali `jalankan_aplikasi.bat` untuk menjalankan keduanya sekaligus.

> Frontend memanggil API di `http://localhost:8000/api.php`, jadi backend harus memakai port 8000.
>
> Jika `storage/data.json` dari versi tanpa login masih ada, isinya otomatis menjadi milik akun **pertama** yang didaftarkan.

### Pengujian

| Keperluan | Perintah |
|---|---|
| Build lengkap (lint, test, pemindaian keamanan) | `php scripts/build.php` |
| Test unit & integrasi | `php tests/run_tests.php` |
| Pemindaian keamanan | `php tests/security_scan.php` |

### Konfigurasi (opsional)

Pengaturan dibaca dari environment variable. Contohnya ada di [`.env.example`](.env.example).

| Variabel | Bawaan | Fungsi |
|---|---|---|
| `KEUANGAN_ALLOWED_ORIGINS` | `http://localhost:8080,http://127.0.0.1:8080` | Origin frontend yang boleh memanggil API |
| `KEUANGAN_DATA_FILE` | `storage/data.json` | Lokasi file data |
| `API_URL` (build frontend di Vercel) | — | Alamat API yang dipakai frontend |

## 👤 Pembuat

**Dimas Muzakki** · GitHub [@Dazdimas](https://github.com/Dazdimas)

---

## 🚀 Status Project

**✅ Selesai & Online (Deployed on Vercel) — Developed by Dimas Muzakki**
