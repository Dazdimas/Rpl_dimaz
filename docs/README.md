# Dokumentasi Pencatat Keuangan

Indeks seluruh laporan dan bukti, **Pertemuan 8 sampai 13**. Nama file berawalan `Pxx_` sesuai nomor pertemuan.

| | |
|---|---|
| **Aplikasi live** | https://keuangan-rpl.vercel.app (API: https://keuangan-rpl-api.vercel.app) |
| **Rilis terbaru** | `V1.2`, lihat [CHANGELOG](../CHANGELOG.md) |
| **Panduan proyek** | [README utama](../README.md) |

## Struktur folder

```text
docs/
├── README.md       Indeks ini
├── laporan/        Laporan Markdown per pertemuan
├── presentasi/     Slide presentasi (HTML) dan preview tampilan
└── arsip/
    └── bukti/      Screenshot, log, dan video demo, dipisah per pertemuan
        ├── pertemuan-08/
        ├── pertemuan-09/
        ├── pertemuan-11/
        └── pertemuan-13/
```

## Ringkasan per pertemuan

| Pertemuan | Topik | Laporan | Bukti utama |
|---|---|---|---|
| **P08** | Keamanan, log & verifikasi | [Laporan Keamanan](laporan/P08_Laporan_Keamanan.md), [Log dan Error](laporan/P08_Log_dan_Error.md), [Verifikasi Sistem](laporan/P08_Verifikasi_Sistem.md) | [Scan sebelum](arsip/bukti/pertemuan-08/P08_Scan_Keamanan_Sebelum.txt) / [sesudah](arsip/bukti/pertemuan-08/P08_Scan_Keamanan_Sesudah.txt) |
| **P09** | Deploy ke Vercel & demo | – | [Catatan deploy](arsip/bukti/pertemuan-09/P09_Catatan_Deploy/), [video demo](arsip/bukti/pertemuan-09/P09_Video_Demo_Aplikasi.mp4) |
| **P10** | Audit bug pasca-deploy | [Laporan Bug dan Error](laporan/P10_Laporan_Bug_dan_Error.md) | – |
| **P11** | Unit test & CI/CD (V1.1) | – | [CI/CD gagal](arsip/bukti/pertemuan-11/P11_01_Screenshot_CICD_GitHub_Failed.png), [CI/CD lulus](arsip/bukti/pertemuan-11/P11_04_Screenshot_CICD_GitHub_Passed.png) |
| **P12** | Arsitektur kode | [Arsitektur Kode](laporan/P12_Arsitektur_Kode.md) | – |
| **P13** | Project review, bug fix & fitur kecil (V1.2) | [Laporan Project Review](laporan/P13_Laporan_Project_Review.md) | [Web live V1.2](arsip/bukti/pertemuan-13/P13_01_Screenshot_Web_Live_V1_2_CSV_Filter.png) |

## 1. Laporan (`laporan/`)

| File | Isi |
|---|---|
| [P08_Laporan_Keamanan.md](laporan/P08_Laporan_Keamanan.md) | Hasil uji keamanan sebelum dan sesudah perbaikan (SEC-01 s.d. SEC-19) |
| [P08_Log_dan_Error.md](laporan/P08_Log_dan_Error.md) | Aturan log aman dan analisis penyebab error |
| [P08_Verifikasi_Sistem.md](laporan/P08_Verifikasi_Sistem.md) | Verifikasi fitur: build, test, smoke test, E2E, checklist |
| [P10_Laporan_Bug_dan_Error.md](laporan/P10_Laporan_Bug_dan_Error.md) | Temuan audit bug dan error pasca-deploy |
| [P12_Arsitektur_Kode.md](laporan/P12_Arsitektur_Kode.md) | Struktur folder, alur data, dan pipeline CI/CD |
| [P13_Laporan_Project_Review.md](laporan/P13_Laporan_Project_Review.md) | Finding bug, fixing bug, fitur Export CSV & filter, hasil test V1.2 |

## 2. Bukti (`arsip/bukti/`)

### Pertemuan 8: Keamanan & verifikasi

| File | Isi |
|---|---|
| [P08_Log_Build_dan_Test.txt](arsip/bukti/pertemuan-08/P08_Log_Build_dan_Test.txt) | Output build dan test |
| [P08_Contoh_Log_Aplikasi.jsonl](arsip/bukti/pertemuan-08/P08_Contoh_Log_Aplikasi.jsonl) | Contoh log aplikasi (satu event JSON per baris) |
| [P08_Hasil_Smoke_dan_E2E_Test.txt](arsip/bukti/pertemuan-08/P08_Hasil_Smoke_dan_E2E_Test.txt) | Hasil smoke test dan E2E di browser |
| [P08_Scan_Keamanan_Sebelum.txt](arsip/bukti/pertemuan-08/P08_Scan_Keamanan_Sebelum.txt) | Pindai keamanan sebelum perbaikan |
| [P08_Scan_Keamanan_Sesudah.txt](arsip/bukti/pertemuan-08/P08_Scan_Keamanan_Sesudah.txt) | Pindai keamanan sesudah perbaikan |
| [P08_Log_Reproduksi_Versi_Lama.txt](arsip/bukti/pertemuan-08/P08_Log_Reproduksi_Versi_Lama.txt) | Reproduksi masalah pada versi lama |
| [P08_Screenshot_Tampilan_Demo_E2E.png](arsip/bukti/pertemuan-08/P08_Screenshot_Tampilan_Demo_E2E.png) | Tampilan saat uji E2E (payload XSS tampil sebagai teks) |

### Pertemuan 9: Deploy & demo

| File | Isi |
|---|---|
| [P09_Catatan_Deploy/](arsip/bukti/pertemuan-09/P09_Catatan_Deploy/) | Screenshot [backend](arsip/bukti/pertemuan-09/P09_Catatan_Deploy/backend_vercel.png) & [frontend](arsip/bukti/pertemuan-09/P09_Catatan_Deploy/frontend_vercel.png) di Vercel, [test sebelum deploy](arsip/bukti/pertemuan-09/P09_Catatan_Deploy/test_sebelum_deploy.txt), [log build Vercel](arsip/bukti/pertemuan-09/P09_Catatan_Deploy/vercel_build.log) |
| [P09_Screenshot_Tampilan_Awal_Web.png](arsip/bukti/pertemuan-09/P09_Screenshot_Tampilan_Awal_Web.png) | Tampilan awal aplikasi web |
| [P09_Video_Demo_Aplikasi.mp4](arsip/bukti/pertemuan-09/P09_Video_Demo_Aplikasi.mp4) | Video demo aplikasi |

### Pertemuan 11: Unit test & CI/CD

| File | Isi |
|---|---|
| [P11_01_Screenshot_CICD_GitHub_Failed.png](arsip/bukti/pertemuan-11/P11_01_Screenshot_CICD_GitHub_Failed.png) | GitHub Actions merah, build & deploy terblokir |
| [P11_02_Screenshot_Terminal_200UT_Failed.png](arsip/bukti/pertemuan-11/P11_02_Screenshot_Terminal_200UT_Failed.png) | Terminal: 190/200 UT lulus, 10 gagal |
| [P11_03_Log_Terminal_200UT_Failed.txt](arsip/bukti/pertemuan-11/P11_03_Log_Terminal_200UT_Failed.txt) | Log lengkap 200 UT yang gagal |
| [P11_04_Screenshot_CICD_GitHub_Passed.png](arsip/bukti/pertemuan-11/P11_04_Screenshot_CICD_GitHub_Passed.png) | GitHub Actions hijau setelah perbaikan |
| [P11_05_Log_Terminal_200UT_Passed.txt](arsip/bukti/pertemuan-11/P11_05_Log_Terminal_200UT_Passed.txt) | Log 200/200 UT lulus |
| [P11_06_Screenshot_Web_Live_V1_1.png](arsip/bukti/pertemuan-11/P11_06_Screenshot_Web_Live_V1_1.png) | Aplikasi live setelah deploy V1.1 |

### Pertemuan 13: Project review & rilis V1.2

| File | Isi |
|---|---|
| [P13_01_Screenshot_Web_Live_V1_2_CSV_Filter.png](arsip/bukti/pertemuan-13/P13_01_Screenshot_Web_Live_V1_2_CSV_Filter.png) | Aplikasi live V1.2: tombol Export CSV, pencarian, filter jenis |

## 3. Presentasi (`presentasi/`)

| File | Isi |
|---|---|
| [Slide_Presentasi_Keuangan.html](presentasi/Slide_Presentasi_Keuangan.html) | Slide presentasi (buka di browser) |
| [Preview_Tampilan_Demo.png](presentasi/Preview_Tampilan_Demo.png) | Gambar tampilan aplikasi yang dipakai di slide |
