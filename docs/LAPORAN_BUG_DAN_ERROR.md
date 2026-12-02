# Laporan Bug dan Error Pasca-Deploy (Pertemuan 10)

| | |
|---|---|
| **Aplikasi** | Pencatat Keuangan (frontend `keuangan-rpl.vercel.app`, API `keuangan-rpl-api.vercel.app`) |
| **Branch / commit dasar** | `utama` / `5627d1f` |
| **Tanggal audit** | 3 Desember 2026 |
| **Metode** | Review kode `frontend/` dan `backend/`, uji API dengan `curl` di server lokal (PHP 8.2.12), uji tampilan di Chrome headless, serta uji CORS di production (hanya baca/preflight) |
| **Penyusun** | Dimas Muzakki |

Setiap temuan di bawah dibuktikan dengan uji nyata, kecuali yang ditandai *(review kode)*.

## Ringkasan

| No | Judul | Jenis | Tingkat | File terdampak |
|---|---|---|---|---|
| 1 | Semua pengunjung demo berbagi data yang sama | security | Tinggi | `backend/config.php`, `backend/api.php`, `frontend/assets/app.js` |
| 2 | Data hilang/tidak konsisten karena penyimpanan `/tmp` Vercel | bug | Tinggi | `backend/config.php`, `backend/api.php`, `frontend/assets/app.js` |
| 3 | Halaman status backend membocorkan total keuangan | security | Sedang | `backend/index.php` |
| 4 | Batas ukuran body 16 KB bisa dilewati dengan `Transfer-Encoding: chunked` | security | Sedang | `backend/api.php` |
| 5 | Tidak ada batas jumlah transaksi | security | Sedang | `backend/config.php`, `backend/api.php` |
| 6 | Tanggal transaksi tidak dibatasi (tahun 0001 dan 9999 diterima) | bug | Rendah | `backend/config.php`, `frontend/index.html` |
| 7 | Request API tanpa batas waktu (timeout) | bug | Sedang | `frontend/assets/app.js` |
| 8 | Keterangan panjang merusak tata letak tabel riwayat | bug | Rendah | `frontend/assets/app.js`, `frontend/assets/style.css` |
| 9 | Saldo akhir negatif tetap berwarna biru | bug | Rendah | `frontend/assets/app.js`, `frontend/assets/style.css` |
| 10 | Perhitungan anggaran salah di browser tanpa dukungan `input type="month"` | bug | Sedang | `frontend/assets/app.js`, `frontend/index.html` |
| 11 | Rentang filter tanggal terbalik tidak diberi tahu | enhancement | Rendah | `frontend/assets/app.js`, `frontend/index.html` |
| 12 | Header CORS tidak perlu pada frontend statis | security | Rendah | `frontend/vercel.json` |

---

## 1. Semua pengunjung demo berbagi data yang sama

- **Jenis:** security (privasi data)
- **Deskripsi:** Backend menyimpan seluruh transaksi di satu file data. Aplikasi belum punya login, sehingga siapa pun yang membuka demo melihat, mengubah, dan menghapus transaksi pengunjung lain.
- **Bukti:** Semua request memakai satu `DATA_FILE` tanpa identitas klien apa pun, sehingga transaksi yang ditambahkan dari satu browser langsung muncul di semua browser lain.
- **File terdampak:** `backend/config.php`, `backend/api.php`, `frontend/assets/app.js`
- **Rencana solusi:** Setiap browser membuat ID ruang data acak 128-bit (disimpan di `localStorage`) dan mengirimnya lewat header `X-Ruang-Id`. Backend memvalidasi format ID (32 karakter heksadesimal) dan menyimpan data di file terpisah per ruang. Header ditambahkan ke daftar `Access-Control-Allow-Headers`.

## 2. Data hilang/tidak konsisten karena penyimpanan `/tmp` Vercel

- **Jenis:** bug
- **Deskripsi:** Di Vercel, file data berada di `/tmp` milik masing-masing instance serverless. Data hilang saat instance mati (cold start), dan jika ada beberapa instance aktif, pengguna bisa melihat data berbeda di setiap request.
- **Bukti:** Respons production berisi `"penyimpanan_sementara": true`, dan `config.php` memakai `sys_get_temp_dir()` saat `VERCEL=1`.
- **File terdampak:** `backend/config.php`, `backend/api.php`, `frontend/assets/app.js`
- **Rencana solusi:** Data diberi nomor `versi` yang naik setiap kali ditulis. Frontend menyimpan salinan terakhir (data + versi) di `localStorage`. Jika server mengembalikan versi yang lebih lama dari salinan, frontend memulihkannya lewat `POST ?action=pulihkan`. Server memvalidasi ulang setiap transaksi dan hanya menerima pemulihan dengan versi yang lebih baru.

## 3. Halaman status backend membocorkan total keuangan

- **Jenis:** security (kebocoran informasi)
- **Deskripsi:** `https://keuangan-rpl-api.vercel.app/` menampilkan saldo awal, total pemasukan, total pengeluaran, dan saldo akhir kepada siapa pun tanpa autentikasi.
- **Bukti:** Setelah 300 transaksi uji, `GET /` lokal menampilkan `Rp 299.999.999.999.702` sebagai total pengeluaran.
- **File terdampak:** `backend/index.php`
- **Rencana solusi:** Halaman status hanya menampilkan status layanan dan daftar endpoint, tanpa angka keuangan.

## 4. Batas ukuran body 16 KB bisa dilewati dengan `Transfer-Encoding: chunked`

- **Jenis:** security
- **Deskripsi:** `bacaInput()` hanya memeriksa header `Content-Length`. Request chunked tidak memiliki header itu, sehingga body berapa pun besarnya tetap dibaca dan di-parse.
- **Bukti:** Body 40 KB dengan `Content-Length` ditolak `413`, tetapi body yang sama dikirim chunked diproses sampai tahap validasi (`400 Tanggal tidak valid`).
- **File terdampak:** `backend/api.php`
- **Rencana solusi:** Baca `php://input` paling banyak `BODY_MAKS_BYTE + 1` byte dan tolak dengan `413` jika melebihi batas, apa pun header-nya.

## 5. Tidak ada batas jumlah transaksi

- **Jenis:** security (penyalahgunaan sumber daya)
- **Deskripsi:** Jumlah transaksi tidak dibatasi. Karena setiap request membaca dan menulis ulang seluruh file, file data yang terus membesar memperlambat semua request dan menghabiskan ruang `/tmp`. Total yang sangat besar juga bisa melewati batas angka aman JavaScript (`Number.MAX_SAFE_INTEGER`).
- **Bukti:** 300 transaksi spam bernominal maksimum diterima semua tanpa penolakan.
- **File terdampak:** `backend/config.php`, `backend/api.php`
- **Rencana solusi:** Batasi 1.000 transaksi per ruang data. Penambahan berikutnya ditolak dengan pesan yang jelas. Batas ini juga menjaga total tetap di bawah `Number.MAX_SAFE_INTEGER`.

## 6. Tanggal transaksi tidak dibatasi

- **Jenis:** bug (validasi input)
- **Deskripsi:** Server menerima tanggal apa pun yang valid secara kalender, termasuk tahun 0001 dan 9999, sehingga salah ketik tahun tersimpan tanpa peringatan.
- **Bukti:** `POST` dengan `tanggal` `0001-01-01` dan `9999-12-31` sama-sama dijawab "Transaksi berhasil ditambahkan."
- **File terdampak:** `backend/config.php`, `frontend/index.html`
- **Rencana solusi:** Batasi tanggal ke rentang 2000-01-01 sampai 2100-12-31 di server, dan pasang atribut `min`/`max` yang sama pada input tanggal.

## 7. Request API tanpa batas waktu (timeout)

- **Jenis:** bug *(review kode)*
- **Deskripsi:** `fetch()` dipanggil tanpa `AbortController`. Jika koneksi menggantung (misalnya jaringan lambat atau cold start yang lama), tombol Simpan tetap nonaktif tanpa batas waktu dan pengguna tidak mendapat pesan apa pun.
- **File terdampak:** `frontend/assets/app.js`
- **Rencana solusi:** Batalkan request setelah 15 detik dan tampilkan pesan "Server terlalu lama merespons".

## 8. Keterangan panjang merusak tata letak tabel riwayat

- **Jenis:** bug (tampilan)
- **Deskripsi:** Keterangan panjang tanpa spasi melebarkan kolom Keterangan, sehingga kolom Nominal dan tombol Edit/Hapus terdorong keluar layar, dan tanggal terpecah menjadi dua baris.
- **Bukti:** Screenshot Chrome dengan keterangan 200 karakter `A` menunjukkan kolom Nominal dan Aksi tidak terlihat.
- **File terdampak:** `frontend/assets/app.js`, `frontend/assets/style.css`
- **Rencana solusi:** Kolom keterangan memakai `overflow-wrap: anywhere` dengan lebar maksimum, dan kolom tanggal/nominal memakai `white-space: nowrap`.

## 9. Saldo akhir negatif tetap berwarna biru

- **Jenis:** bug (tampilan)
- **Deskripsi:** Kartu Saldo Akhir selalu berwarna biru, termasuk saat bernilai negatif (`-Rp 17.000`), sehingga defisit terlihat seperti kondisi normal.
- **Bukti:** Screenshot dengan pengeluaran Rp 17.000 tanpa pemasukan.
- **File terdampak:** `frontend/assets/app.js`, `frontend/assets/style.css`
- **Rencana solusi:** Tambahkan kelas `negatif` pada kartu Saldo Akhir saat nilainya di bawah 0, dengan warna merah.

## 10. Perhitungan anggaran salah di browser tanpa dukungan `input type="month"`

- **Jenis:** bug *(review kode)*
- **Deskripsi:** Firefox dan Safari desktop menampilkan `input type="month"` sebagai kotak teks biasa. Jika pengguna mengetik bulan dengan format lain (misalnya `Desember 2026`), filter `tanggal.startsWith(bulan)` tidak cocok dengan transaksi mana pun, sehingga anggaran terpakai selalu tampil Rp 0.
- **File terdampak:** `frontend/assets/app.js`, `frontend/index.html`
- **Rencana solusi:** Tambahkan `pattern="\d{4}-\d{2}"` dan placeholder `YYYY-MM`. Jika nilai bulan tidak berformat `YYYY-MM`, kembalikan ke bulan berjalan.

## 11. Rentang filter tanggal terbalik tidak diberi tahu

- **Jenis:** enhancement
- **Deskripsi:** Jika "Dari tanggal" lebih besar dari "Sampai tanggal", tabel hanya menampilkan "Tidak ada transaksi yang cocok", seolah-olah memang tidak ada data.
- **File terdampak:** `frontend/assets/app.js`
- **Rencana solusi:** Tampilkan pesan "Rentang tanggal tidak valid" dan batasi `min` input "Sampai tanggal" sesuai "Dari tanggal".

## 12. Header CORS tidak perlu pada frontend statis

- **Jenis:** security (konfigurasi)
- **Deskripsi:** `frontend/vercel.json` mengirim `Access-Control-Allow-Origin: https://keuangan-rpl.vercel.app` untuk semua file frontend. Header ini tidak dibutuhkan (frontend tidak dipanggil lintas origin), dan membuat konfigurasi CORS seolah-olah diatur di dua tempat.
- **File terdampak:** `frontend/vercel.json`
- **Rencana solusi:** Hapus header tersebut. CORS cukup diatur di backend lewat `KEUANGAN_ALLOWED_ORIGINS`.

---

## Area yang diperiksa dan dinyatakan aman

| Area | Hasil |
|---|---|
| XSS pada riwayat transaksi | Aman. Payload `<img src=x onerror=alert(1)>` tampil sebagai teks karena `escapeHtml()` |
| Nominal `0`, negatif, kosong, dan `NaN` | Ditolak di frontend dan server |
| Keterangan berisi spasi saja | Ditolak di frontend (diperbaiki di commit `369dce4`) |
| Batas anggaran negatif/desimal | Ditolak di frontend dan server |
| CORS production | Origin frontend diizinkan, preflight `PUT` dijawab `204`, origin asing ditolak `403` |
| Format mata uang | Konsisten memakai `Intl.NumberFormat('id-ID', IDR)` di frontend |
| Sinkronisasi grafik setelah edit/hapus | Grafik dirender ulang dari data terbaru pada setiap respons API |
