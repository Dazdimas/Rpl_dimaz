# Arsitektur Kode: Pencatat Keuangan

| | |
|---|---|
| **Repositori** | `Dazdimas/Rpl_dimaz`, branch `V1.1` |
| **Tanggal** | 3 Desember 2026 (Pertemuan 12) |
| **Penyusun** | Dimas Muzakki |

Dokumen ini menjelaskan susunan folder proyek, pola arsitektur yang dipakai, dan alasan memilih susunan tersebut.

---

## 1. Struktur Folder

```text
Rpl_dimaz/
├── frontend/                    LAPISAN PRESENTASI (UI statis, berjalan di browser)
│   ├── index.html               Kerangka halaman: kartu ringkasan, form, grafik, tabel, CSP
│   ├── assets/
│   │   ├── app.js               Logika UI: memanggil API, render kartu/tabel/grafik/anggaran, validasi form
│   │   ├── style.css            Tampilan: kartu, ikon, tabel responsif, watermark
│   │   └── config.js            Alamat API (localhost saat lokal, ditimpa saat build Vercel)
│   ├── vercel-build.mjs         Build Vercel: salin ke dist/, suntikkan API_URL ke config.js dan CSP
│   └── vercel.json              Konfigurasi hosting statis dan header keamanan
│
├── backend/                     LAPISAN LOGIKA BISNIS & REST API (PHP)
│   ├── api.php                  Controller REST: CORS, routing metode HTTP, baca body, kirim JSON
│   ├── config.php               Aturan bisnis & akses data: validasi, hitung saldo, baca/tulis JSON, log aman
│   ├── index.php                Halaman status layanan backend
│   ├── api/
│   │   ├── api.php              Entrypoint Vercel (hanya require ../api.php)
│   │   └── index.php            Entrypoint Vercel (hanya require ../index.php)
│   ├── database.sql             Skema SQL cadangan (tabel transaksi & kategori) untuk migrasi ke database
│   ├── vercel.json              Runtime vercel-php dan routing /api.php → /api/api.php
│   └── .vercelignore            Mencegah database.sql dan .env ikut ter-deploy
│
├── tests/                       LAPISAN PENGUJIAN OTOMATIS
│   ├── unit_tests.php           200 Unit Test fungsi murni config.php, tanpa server (±0,1 detik)
│   ├── run_tests.php            Test integrasi API: menjalankan server PHP sementara (69 test)
│   ├── security_scan.php        Pemindai keamanan: CORS, CSRF, XSS, batas input, error (19 pemeriksaan)
│   └── lib.php                  Helper bersama: server sementara, request HTTP, folder data sementara
│
├── .github/workflows/
│   └── ci-cd.yml                LAPISAN OTOMASI CI/CD: 200 UT → Build → Deploy Vercel
│
├── scripts/
│   ├── build.php                Build lokal: lint → 200 UT → test integrasi → pindai keamanan → rakit dist/
│   └── smoke_test.php           Cek cepat (hanya baca) bahwa demo yang berjalan merespons dengan benar
│
├── storage/                     Data runtime lokal (data.json, logs/), tidak di-commit
│   └── .htaccess                Menolak akses langsung lewat web
│
├── docs/                        DOKUMENTASI
│   ├── README.md                Indeks seluruh laporan dan bukti (P08 s.d. P13)
│   ├── laporan/                 Laporan per pertemuan (P08_..., P10_..., P12_..., P13_...)
│   │   ├── P08_Laporan_Keamanan.md        Hasil uji keamanan sebelum dan sesudah perbaikan
│   │   ├── P08_Log_dan_Error.md           Aturan log aman dan analisis penyebab error
│   │   ├── P08_Verifikasi_Sistem.md       Catatan verifikasi fitur
│   │   ├── P10_Laporan_Bug_dan_Error.md   Temuan audit pasca-deploy
│   │   ├── P12_Arsitektur_Kode.md         Dokumen ini
│   │   └── P13_Laporan_Project_Review.md  Finding bug, fixing bug, fitur kecil V1.2
│   ├── presentasi/              Slide presentasi HTML + preview tampilan
│   └── bukti/                   Screenshot, log test, log deploy, video demo (berawalan Pxx_)
│
├── README.md                    Gambaran proyek, live demo, cara menjalankan
├── CHANGELOG.md                 Riwayat perubahan per versi
├── .env.example                 Contoh environment variable (KEUANGAN_*, API_URL)
├── .gitignore                   Mengecualikan .env, data runtime, log, dist/
└── jalankan_aplikasi.bat        Menjalankan backend (port 8000) dan frontend (port 8080) di Windows
```

### Fungsi tiap folder

| Folder | Lapisan | Tanggung jawab | Tidak boleh berisi |
|---|---|---|---|
| `frontend/` | Presentasi | Menampilkan data dan menerima input pengguna | Perhitungan saldo yang dipercaya server, akses file data |
| `backend/` | Logika bisnis & API | Validasi, perhitungan, penyimpanan, keamanan HTTP | HTML halaman aplikasi, kode tampilan |
| `tests/` | Pengujian | Membuktikan aturan bisnis dan API bekerja | Kode yang ikut ter-deploy |
| `.github/workflows/` | Otomasi CI/CD | Menjalankan test dan deploy setiap push | Logika aplikasi |
| `scripts/` | Alat bantu | Build lokal dan smoke test | Logika aplikasi |
| `docs/` | Dokumentasi | Laporan, bukti, dan penjelasan proyek | Kode yang dijalankan |

---

## 2. Pola Arsitektur

Proyek memakai **Client-Server Decoupled Architecture** dengan **Layered Separation of Concerns**: frontend dan backend adalah dua aplikasi terpisah yang hanya berkomunikasi lewat REST API berformat JSON, dan setiap folder memegang satu tanggung jawab.

```text
 ┌──────────────────────────── Browser pengguna ────────────────────────────┐
 │  LAPISAN PRESENTASI  frontend/                                           │
 │  index.html + style.css + app.js + Chart.js                              │
 │  render kartu · tabel · grafik · anggaran · validasi form awal           │
 └───────────────────────────────┬──────────────────────────────────────────┘
                                 │  HTTPS, fetch() JSON
                                 │  GET · POST · PUT · DELETE /api.php
 ┌───────────────────────────────▼──────────────────────────────────────────┐
 │  LAPISAN API (controller)  backend/api.php                               │
 │  cek CORS origin · cek Content-Type & ukuran body · routing metode       │
 ├──────────────────────────────────────────────────────────────────────────┤
 │  LAPISAN LOGIKA BISNIS & DATA  backend/config.php                        │
 │  validasiTransaksi · validasiBudget · hitungTotal · hitungSaldo          │
 │  buatRingkasan · bacaData/simpanData (atomik + flock) · catatLog aman    │
 └───────────────────────────────┬──────────────────────────────────────────┘
                                 │
                      storage/data.json (lokal) · /tmp (Vercel)

 LAPISAN PENGUJIAN  tests/          unit_tests.php → config.php (langsung, tanpa server)
                                    run_tests.php & security_scan.php → API (lewat HTTP)
 LAPISAN OTOMASI   .github/workflows/ci-cd.yml   push → 200 UT → Build → Deploy Vercel
```

### 2.1 Lapisan presentasi (`frontend/`)

- Berupa file statis (HTML, CSS, JavaScript vanilla) tanpa proses kompilasi, sehingga bisa dilayani oleh server statis apa pun.
- `app.js` tidak menyimpan data sendiri. Setiap aksi (tambah, ubah, hapus, simpan budget) mengirim request ke API, lalu merender ulang tampilan dari data yang dikembalikan server (`applyResult`).
- Satu-satunya hal yang menghubungkan frontend ke backend adalah alamat API di `config.js`. Saat build di Vercel, `vercel-build.mjs` mengganti alamat itu dengan nilai `API_URL`, sehingga kode `app.js` tidak perlu diubah antara lokal dan production.

### 2.2 Lapisan API dan logika bisnis (`backend/`)

Backend dibagi menjadi dua file dengan peran berbeda:

| File | Peran | Contoh isi |
|---|---|---|
| `api.php` | Controller: urusan HTTP | Cek origin CORS, tolak body bukan JSON (415) atau lebih dari 16 KB (413), pilih aksi sesuai metode, kirim respons JSON |
| `config.php` | Aturan bisnis dan akses data | `validasiTransaksi()`, `hitungSaldo()`, `buatRingkasan()`, `bacaData()`, `simpanData()`, `sanitasiLog()` |

Fungsi aturan bisnis di `config.php` adalah **fungsi murni**: menerima array dan mengembalikan nilai, tanpa membaca `$_SERVER`, tanpa mengirim header, dan tanpa menyentuh file. Karena itu fungsi-fungsi ini bisa dipanggil langsung oleh test.

Folder `backend/api/` hanya berisi dua file pembungkus satu baris. Runtime `vercel-php` hanya menjalankan file di folder `api/`, jadi pembungkus ini membuat kode yang sama berjalan di Vercel tanpa memindahkan logika dari `backend/api.php`.

### 2.3 Lapisan pengujian (`tests/`)

Pengujian dibagi menurut apa yang diuji:

| File | Jenis | Yang diuji | Butuh server? | Waktu |
|---|---|---|---|---|
| `unit_tests.php` | Unit test | 200 kasus fungsi murni di `config.php` | Tidak | ±0,1 detik |
| `run_tests.php` | Integrasi | Endpoint API lewat HTTP sungguhan (69 test) | Ya (dijalankan otomatis) | ±2 detik |
| `security_scan.php` | Keamanan | CORS, CSRF, XSS, batas input, kebocoran error (19 pemeriksaan) | Ya (dijalankan otomatis) | beberapa detik |

Semua test menulis data ke folder sementara, sehingga data di `storage/` tidak tersentuh.

### 2.4 Lapisan otomasi CI/CD (`.github/workflows/ci-cd.yml`)

Setiap push ke `v1.0_dev` atau `V1.1` menjalankan tiga job berurutan:

```text
push ──► [200 Unit Tests] ──lulus──► [Build] ──lulus──► [Deploy ke Vercel]
                │                       │
              gagal                   gagal
                ▼                       ▼
        run merah, job berikutnya tidak dijalankan (deploy terblokir)
```

- **200 Unit Tests:** lint file PHP backend, lalu `php tests/unit_tests.php`.
- **Build:** `php scripts/build.php` (lint, 200 UT, test integrasi, pindai keamanan, rakit paket).
- **Deploy ke Vercel:** men-deploy backend lalu frontend dengan Vercel CLI. Job ini butuh secret `VERCEL_TOKEN`; jika secret belum diatur, job memberi peringatan dan melewati deploy.

Bukti alur ini ada di `docs/bukti/P11_01_Screenshot_CICD_GitHub_Failed.png` (run merah, deploy terblokir) dan `docs/bukti/P11_04_Screenshot_CICD_GitHub_Passed.png` (run hijau).

### 2.5 Alur satu request: menambah transaksi

1. Pengguna mengisi form dan menekan **Simpan Transaksi**. `app.js` memeriksa nominal dan keterangan.
2. `app.js` mengirim `POST /api.php` berisi JSON transaksi.
3. `api.php` memeriksa origin, `Content-Type`, dan ukuran body.
4. `api.php` memanggil `validasiTransaksi()` di `config.php`. Input tidak valid dijawab `400` dengan pesan.
5. Transaksi diberi ID baru, lalu `simpanData()` menulis file secara atomik dengan kunci file.
6. `api.php` mengirim semua transaksi beserta `buatRingkasan()` (saldo awal, pemasukan, pengeluaran, saldo akhir).
7. `app.js` merender ulang kartu ringkasan, tabel, grafik, dan anggaran dari respons itu.

---

## 3. Alasan Pemilihan Arsitektur

### 3.1 Kemudahan pemeliharaan (maintainability)

- Setiap jenis perubahan punya tempat yang jelas. Mengubah warna kartu hanya menyentuh `style.css`; mengubah batas nominal hanya menyentuh konstanta `NOMINAL_MAKS` di `config.php`; mengubah urutan job CI hanya menyentuh `ci-cd.yml`.
- Aturan bisnis ditulis sekali di server. Frontend juga memvalidasi form agar pengguna cepat mendapat pesan, tetapi keputusan akhir selalu di `config.php`, sehingga tidak ada dua versi aturan yang bisa saling bertentangan.
- Saldo dihitung di server dari daftar transaksi, bukan disimpan sebagai angka terpisah, sehingga tidak ada saldo yang bisa tidak sinkron dengan transaksinya.

### 3.2 Pengujian unit terisolasi tanpa server

- Karena aturan bisnis berada di fungsi murni `config.php` dan terpisah dari urusan HTTP di `api.php`, `unit_tests.php` cukup me-`require` file itu dan memanggil fungsinya langsung.
- Tanpa server, port, atau file data sungguhan, 200 UT selesai dalam sekitar 0,1 detik, sedangkan test integrasi yang menyalakan server butuh sekitar 2 detik untuk 69 test.
- Hasilnya cepat dan stabil, sehingga cocok sebagai gerbang pertama CI/CD: kesalahan logika (misalnya rumus saldo yang salah pada simulasi Pertemuan 11) langsung tertangkap sebelum build dan deploy dijalankan.
- Test integrasi dan pemindai keamanan tetap ada untuk hal yang tidak bisa diuji sebagai fungsi murni, seperti header CORS, kode status HTTP, dan batas ukuran body.

### 3.3 Kolaborasi tanpa konflik antar lapisan

- Pengembang tampilan bekerja di `frontend/`, pengembang API di `backend/`, penulis test di `tests/`, dan pengelola pipeline di `.github/`. Perubahan di satu folder jarang menyentuh file di folder lain, sehingga merge conflict jarang terjadi.
- Kontrak antar lapisan hanya format JSON API: `GET`, `POST`, `PUT ?id=`, `DELETE ?id=`, dan `POST ?action=budget` pada `/api.php`. Selama kontrak itu tetap, frontend dan backend bisa diubah dan direview secara terpisah.
- Branch `v1.0` (stabil), `v1.0_dev` (pengembangan), dan `V1.1` (rilis) memisahkan pekerjaan yang sedang berjalan dari kode yang sudah dirilis, dan CI menjaga agar perubahan yang merusak test tidak sampai ke deploy.

### 3.4 Deployment terpisah di Vercel

- Frontend dan backend adalah dua project Vercel yang berbeda (`keuangan-rpl` dengan root `frontend/`, `keuangan-rpl-api` dengan root `backend/`). Masing-masing bisa di-deploy, di-rollback, dan dikonfigurasi sendiri.
- Frontend dilayani sebagai file statis, sedangkan hanya backend yang membutuhkan runtime PHP serverless.
- Alamat API dan origin yang diizinkan diatur lewat environment variable (`API_URL`, `KEUANGAN_ALLOWED_ORIGINS`), bukan ditulis di kode. Kode yang sama berjalan di localhost dan di Vercel.
- Jika nanti backend diganti (misalnya dipindah ke server lain atau memakai database), frontend cukup diarahkan ke `API_URL` baru.

---

## 4. Batasan Arsitektur Saat Ini

- `config.php` masih menggabungkan aturan bisnis dan akses data (baca/tulis file JSON) dalam satu file. Jika penyimpanan diganti ke database, fungsi `bacaData()` dan `simpanData()` sebaiknya dipindah ke file repository tersendiri.
- Di Vercel, file data berada di `/tmp` milik instance serverless sehingga bersifat sementara. Arsitektur terpisah ini memudahkan penggantian ke database permanen tanpa mengubah frontend.
- Aplikasi belum memiliki lapisan autentikasi. Pada arsitektur ini, lapisan tersebut akan ditambahkan di `api.php` sebelum routing.
