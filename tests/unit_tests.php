<?php
// 270 Unit Test (UT) untuk fungsi murni di backend/config.php: validasi input,
// perhitungan saldo, sanitasi log, serta (P13) normalisasi keterangan, pencarian/filter,
// export CSV, serta (V1.3) akun, login, dan sesi. Tanpa server, tanpa dependensi.
//   php tests/unit_tests.php
// Keluar dengan kode 1 jika ada test yang gagal (dipakai CI/CD untuk memblokir deploy).

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'keuangan_ut_' . bin2hex(random_bytes(4));
putenv("KEUANGAN_DATA_FILE=$tmp" . DIRECTORY_SEPARATOR . 'data.json');
putenv("KEUANGAN_LOG_FILE=$tmp" . DIRECTORY_SEPARATOR . 'app.log');
putenv('KEUANGAN_ALLOWED_ORIGINS');

require dirname(__DIR__) . '/backend/config.php';

const TARGET_UT = 270;

$hasil = ['lulus' => 0, 'gagal' => 0, 'daftarGagal' => []];
$grup = '';

function grup(string $nama): void
{
    global $grup;
    $grup = $nama;
    echo "\n== $nama ==\n";
}

function ut(string $nama, callable $fn): void
{
    global $hasil, $grup;
    $nomor = $hasil['lulus'] + $hasil['gagal'] + 1;

    try {
        $fn();
        $hasil['lulus']++;
        printf("[PASS] UT-%03d %s\n", $nomor, $nama);
    } catch (Throwable $e) {
        $hasil['gagal']++;
        $hasil['daftarGagal'][] = sprintf('UT-%03d [%s] %s', $nomor, $grup, $nama);
        printf("[FAIL] UT-%03d %s\n         %s\n", $nomor, $nama, $e->getMessage());
    }
}

function sama(mixed $harap, mixed $nyata): void
{
    if ($harap !== $nyata) {
        throw new RuntimeException('harap ' . var_export($harap, true) . ', nyata ' . var_export($nyata, true));
    }
}

function ditolak(callable $fn): void
{
    try {
        $fn();
    } catch (ValidasiGagal) {
        return;
    }
    throw new RuntimeException('seharusnya ditolak (ValidasiGagal), tetapi diterima');
}

function trx(array $ubah = [], array $hapus = []): array
{
    $data = $ubah + [
        'tanggal' => '2026-10-01',
        'jenis' => 'pengeluaran',
        'kategori' => 'Makanan',
        'keterangan' => 'Makan siang',
        'nominal' => 25000,
    ];
    foreach ($hapus as $kunci) {
        unset($data[$kunci]);
    }

    return $data;
}

function item(string $jenis, mixed $nominal): array
{
    return ['id' => 1, 'tanggal' => '2026-10-01', 'jenis' => $jenis, 'kategori' => 'Lain-lain', 'keterangan' => 'x', 'nominal' => $nominal];
}

$maks = NOMINAL_MAKS;

// ---------------------------------------------------------------- 30 UT
grup('validasiBilangan');
$kasusBilangan = [
    ['batas bawah diterima', 1, 1, 10, 1],
    ['batas atas diterima', 10, 1, 10, 10],
    ['di bawah batas ditolak', 0, 1, 10, null],
    ['di atas batas ditolak', 11, 1, 10, null],
    ['string angka diterima', '5', 1, 10, 5],
    ['angka berawalan nol ditolak', '05', 1, 10, null],
    ['angka diikuti huruf ditolak', '12abc', 1, 10, null],
    ['notasi eksponen ditolak', '1e3', 1, 10000, null],
    ['float ditolak', 1.5, 1, 10, null],
    ['string desimal ditolak', '1.5', 1, 10, null],
    ['boolean true ditolak', true, 0, 10, null],
    ['boolean false ditolak', false, 0, 10, null],
    ['null ditolak', null, 0, 10, null],
    ['array ditolak', [], 0, 10, null],
    ['string kosong ditolak', '', 0, 10, null],
    ['negatif dalam rentang diterima', '-5', -10, 10, -5],
    ['negatif di luar rentang ditolak', -11, -10, 10, null],
    ['nol pada rentang nol diterima', 0, 0, 0, 0],
    ['string nol diterima', '0', 0, 5, 0],
    ['PHP_INT_MAX ditolak', PHP_INT_MAX, 1, $maks, null],
    ['NOMINAL_MAKS diterima', $maks, 1, $maks, $maks],
    ['NOMINAL_MAKS + 1 ditolak', $maks + 1, 1, $maks, null],
    ['string NOMINAL_MAKS diterima', '999999999999', 1, $maks, $maks],
    ['string 13 digit ditolak', '1000000000000', 1, $maks, null],
    ['teks huruf ditolak', 'abc', 1, 10, null],
    ['heksadesimal ditolak', '0x1A', 1, 100, null],
    ['nominal umum diterima', 25000, 1, $maks, 25000],
    ['string nominal umum diterima', '25000', 1, $maks, 25000],
    ['float bulat 5.0 ditolak', 5.0, 1, 10, null],
    ['nilai tengah rentang diterima', 100, 50, 150, 100],
];
foreach ($kasusBilangan as [$nama, $nilai, $min, $maksRentang, $harap]) {
    ut($nama, fn() => sama($harap, validasiBilangan($nilai, $min, $maksRentang)));
}

// ---------------------------------------------------------------- 20 UT
grup('validasiTransaksi: input valid diterima');
$kasusValid = [
    'transaksi pengeluaran standar' => trx(),
    'transaksi pemasukan' => trx(['jenis' => 'pemasukan', 'kategori' => 'Gaji']),
];
foreach (KATEGORI as $kategori) {
    $kasusValid["kategori $kategori"] = trx(['kategori' => $kategori]);
}
$kasusValid += [
    'tanggal kabisat 2024-02-29' => trx(['tanggal' => '2024-02-29']),
    'tanggal akhir tahun 2026-12-31' => trx(['tanggal' => '2026-12-31']),
    'tanggal awal tahun 2026-01-01' => trx(['tanggal' => '2026-01-01']),
    'nominal minimum 1' => trx(['nominal' => 1]),
    'nominal maksimum' => trx(['nominal' => $maks]),
    'nominal berupa string angka' => trx(['nominal' => '50000']),
    'keterangan tepat 255 karakter' => trx(['keterangan' => str_repeat('a', 255)]),
    'keterangan 255 karakter multibyte' => trx(['keterangan' => str_repeat('é', 255)]),
    'keterangan kosong' => trx(['keterangan' => '']),
    'keterangan tidak dikirim' => trx([], ['keterangan']),
    'keterangan berisi emoji' => trx(['keterangan' => 'Kopi ☕ pagi']),
    'keterangan berisi HTML disimpan sebagai teks' => trx(['keterangan' => '<img src=x onerror=alert(1)>']),
];
foreach ($kasusValid as $nama => $input) {
    ut($nama, function () use ($input) {
        $hasilValidasi = validasiTransaksi($input);
        sama($input['jenis'], $hasilValidasi['jenis']);
        sama($input['kategori'], $hasilValidasi['kategori']);
    });
}

// ---------------------------------------------------------------- 50 UT
grup('validasiTransaksi: input tidak valid ditolak');
$kasusDitolak = [
    'tanggal tidak dikirim' => trx([], ['tanggal']),
    'tanggal null' => trx(['tanggal' => null]),
    'tanggal kosong' => trx(['tanggal' => '']),
    'bulan 13' => trx(['tanggal' => '2026-13-01']),
    'bulan 00' => trx(['tanggal' => '2026-00-10']),
    'tanggal 30 Februari' => trx(['tanggal' => '2026-02-30']),
    '29 Februari bukan tahun kabisat' => trx(['tanggal' => '2025-02-29']),
    'tanggal 31 April' => trx(['tanggal' => '2026-04-31']),
    'tahun dua digit' => trx(['tanggal' => '26-10-01']),
    'pemisah garis miring' => trx(['tanggal' => '2026/10/01']),
    'format DD-MM-YYYY' => trx(['tanggal' => '01-10-2026']),
    'hari satu digit' => trx(['tanggal' => '2026-10-1']),
    'tanggal dengan spasi di akhir' => trx(['tanggal' => '2026-10-01 ']),
    'tanggal dengan baris baru' => trx(['tanggal' => "2026-10-01\n"]),
    'tanggal berupa angka' => trx(['tanggal' => 20261001]),
    'tanggal berupa array' => trx(['tanggal' => ['2026-10-01']]),
    'tanggal berupa huruf' => trx(['tanggal' => 'abcd-ef-gh']),
    'jenis tidak dikirim' => trx([], ['jenis']),
    'jenis huruf kapital' => trx(['jenis' => 'Pemasukan']),
    'jenis bahasa Inggris' => trx(['jenis' => 'income']),
    'jenis kosong' => trx(['jenis' => '']),
    'jenis berupa angka' => trx(['jenis' => 1]),
    'jenis null' => trx(['jenis' => null]),
    'jenis dengan spasi' => trx(['jenis' => 'pengeluaran ']),
    'kategori tidak dikirim' => trx([], ['kategori']),
    'kategori huruf kecil' => trx(['kategori' => 'makanan']),
    'kategori tidak terdaftar' => trx(['kategori' => 'Belanja']),
    'kategori kosong' => trx(['kategori' => '']),
    'kategori dengan spasi' => trx(['kategori' => 'Gaji ']),
    'kategori berupa angka' => trx(['kategori' => 0]),
    'kategori berupa array' => trx(['kategori' => ['Makanan']]),
    'keterangan 256 karakter' => trx(['keterangan' => str_repeat('a', 256)]),
    'keterangan 256 karakter multibyte' => trx(['keterangan' => str_repeat('é', 256)]),
    'keterangan berupa array' => trx(['keterangan' => ['a']]),
    'keterangan berupa angka' => trx(['keterangan' => 123]),
    'keterangan UTF-8 rusak' => trx(['keterangan' => "abc\xff"]),
    'keterangan boolean' => trx(['keterangan' => true]),
    'nominal tidak dikirim' => trx([], ['nominal']),
    'nominal nol' => trx(['nominal' => 0]),
    'nominal negatif' => trx(['nominal' => -1]),
    'nominal melebihi batas' => trx(['nominal' => $maks + 1]),
    'nominal desimal' => trx(['nominal' => 1.5]),
    'nominal string desimal' => trx(['nominal' => '1.5']),
    'nominal huruf' => trx(['nominal' => 'abc']),
    'nominal string kosong' => trx(['nominal' => '']),
    'nominal null' => trx(['nominal' => null]),
    'nominal boolean' => trx(['nominal' => true]),
    'nominal angka diikuti huruf' => trx(['nominal' => '12abc']),
    'nominal notasi eksponen' => trx(['nominal' => '1e3']),
    'nominal PHP_INT_MAX' => trx(['nominal' => PHP_INT_MAX]),
];
foreach ($kasusDitolak as $nama => $input) {
    ut($nama, fn() => ditolak(fn() => validasiTransaksi($input)));
}

// ---------------------------------------------------------------- 10 UT
grup('validasiTransaksi: normalisasi hasil');
ut('keterangan di-trim', fn() => sama('Makan', validasiTransaksi(trx(['keterangan' => '  Makan  ']))['keterangan']));
ut('keterangan kosong menjadi "Transaksi baru"', fn() => sama('Transaksi baru', validasiTransaksi(trx(['keterangan' => '']))['keterangan']));
ut('keterangan spasi saja menjadi "Transaksi baru"', fn() => sama('Transaksi baru', validasiTransaksi(trx(['keterangan' => '   ']))['keterangan']));
ut('keterangan tidak dikirim menjadi "Transaksi baru"', fn() => sama('Transaksi baru', validasiTransaksi(trx([], ['keterangan']))['keterangan']));
ut('nominal string diubah menjadi integer', fn() => sama(25000, validasiTransaksi(trx(['nominal' => '25000']))['nominal']));
ut('hasil hanya berisi lima field', fn() => sama(['tanggal', 'jenis', 'kategori', 'keterangan', 'nominal'], array_keys(validasiTransaksi(trx()))));
ut('field id dari klien dibuang', fn() => sama(false, array_key_exists('id', validasiTransaksi(trx(['id' => 99])))));
ut('field asing dari klien dibuang', fn() => sama(false, array_key_exists('admin', validasiTransaksi(trx(['admin' => true])))));
ut('tanggal disimpan apa adanya', fn() => sama('2026-10-01', validasiTransaksi(trx())['tanggal']));
ut('tab dan baris baru di keterangan di-trim', fn() => sama('Kopi', validasiTransaksi(trx(['keterangan' => "\tKopi\n"]))['keterangan']));

// ---------------------------------------------------------------- 20 UT
grup('validasiBudget');
$kasusBudget = [
    ['budget nol diterima', 0, 0],
    ['budget 1 diterima', 1, 1],
    ['budget umum diterima', 500000, 500000],
    ['budget maksimum diterima', $maks, $maks],
    ['budget string angka diterima', '750000', 750000],
    ['budget string nol diterima', '0', 0],
];
foreach ($kasusBudget as [$nama, $nilai, $harap]) {
    ut($nama, fn() => sama($harap, validasiBudget(['budget_bulanan' => $nilai])));
}
$budgetDitolak = [
    'budget negatif' => -1,
    'budget melebihi batas' => $maks + 1,
    'budget desimal' => 1.5,
    'budget huruf' => 'abc',
    'budget string kosong' => '',
    'budget null' => null,
    'budget boolean' => true,
    'budget notasi eksponen' => '1e5',
    'budget angka diikuti huruf' => '12abc',
    'budget array' => [],
    'budget string negatif' => '-100',
    'budget PHP_INT_MAX' => PHP_INT_MAX,
    'budget string "1.0"' => '1.0',
];
foreach ($budgetDitolak as $nama => $nilai) {
    ut("$nama ditolak", fn() => ditolak(fn() => validasiBudget(['budget_bulanan' => $nilai])));
}
ut('budget tidak dikirim ditolak', fn() => ditolak(fn() => validasiBudget([])));

// ---------------------------------------------------------------- 20 UT
grup('hitungTotal');
$campur = [item('pemasukan', 100), item('pemasukan', 200), item('pengeluaran', 50)];
$limaItem = [item('pemasukan', 1000), item('pengeluaran', 300), item('pemasukan', 2000), item('pengeluaran', 400), item('pengeluaran', 500)];
ut('data kosong: total pemasukan 0', fn() => sama(0, hitungTotal('pemasukan', [])));
ut('data kosong: total pengeluaran 0', fn() => sama(0, hitungTotal('pengeluaran', [])));
ut('satu pemasukan dijumlahkan', fn() => sama(100, hitungTotal('pemasukan', [item('pemasukan', 100)])));
ut('pemasukan tidak masuk total pengeluaran', fn() => sama(0, hitungTotal('pengeluaran', [item('pemasukan', 100)])));
ut('data campuran: total pemasukan', fn() => sama(300, hitungTotal('pemasukan', $campur)));
ut('data campuran: total pengeluaran', fn() => sama(50, hitungTotal('pengeluaran', $campur)));
ut('jenis tidak dikenal diabaikan', fn() => sama(0, hitungTotal('pemasukan', [item('lainnya', 999)])));
ut('nominal string dihitung sebagai angka', fn() => sama(1500, hitungTotal('pemasukan', [item('pemasukan', '1500')])));
ut('100 transaksi dijumlahkan', fn() => sama(100000, hitungTotal('pemasukan', array_fill(0, 100, item('pemasukan', 1000)))));
ut('dua nominal maksimum dijumlahkan', fn() => sama(2 * $maks, hitungTotal('pemasukan', [item('pemasukan', $maks), item('pemasukan', $maks)])));
ut('tiga pengeluaran dijumlahkan', fn() => sama(60, hitungTotal('pengeluaran', [item('pengeluaran', 10), item('pengeluaran', 20), item('pengeluaran', 30)])));
ut('jenis peka huruf besar-kecil', fn() => sama(0, hitungTotal('pemasukan', [item('Pemasukan', 100)])));
ut('hasil bertipe integer', fn() => sama(true, is_int(hitungTotal('pemasukan', $campur))));
ut('urutan data tidak memengaruhi total', fn() => sama(hitungTotal('pemasukan', $campur), hitungTotal('pemasukan', array_reverse($campur))));
ut('lima item: total pengeluaran', fn() => sama(1200, hitungTotal('pengeluaran', $limaItem)));
ut('lima item: total pemasukan', fn() => sama(3000, hitungTotal('pemasukan', $limaItem)));
ut('nominal 1 dihitung', fn() => sama(1, hitungTotal('pengeluaran', [item('pengeluaran', 1)])));
ut('satu pengeluaran maksimum', fn() => sama($maks, hitungTotal('pengeluaran', [item('pengeluaran', $maks)])));
ut('field tambahan tidak memengaruhi total', fn() => sama(700, hitungTotal('pengeluaran', [item('pengeluaran', 300) + ['catatan' => 9], item('pengeluaran', 400)])));
ut('jenis kosong tidak cocok dengan apa pun', fn() => sama(0, hitungTotal('', $campur)));

// ---------------------------------------------------------------- 15 UT
grup('hitungSaldo');
$acak = [item('pemasukan', 750000), item('pengeluaran', 125000), item('pengeluaran', 33500), item('pemasukan', 42000), item('pengeluaran', 8000)];
ut('data kosong: saldo 0', fn() => sama(0, hitungSaldo([])));
ut('hanya pemasukan', fn() => sama(5000000, hitungSaldo([item('pemasukan', 5000000)])));
ut('hanya pengeluaran menghasilkan saldo negatif', fn() => sama(-17000, hitungSaldo([item('pengeluaran', 17000)])));
ut('skenario demo: gaji dikurangi makan dan transport', fn() => sama(4930000, hitungSaldo([item('pemasukan', 5000000), item('pengeluaran', 50000), item('pengeluaran', 20000)])));
ut('pemasukan sama dengan pengeluaran: saldo 0', fn() => sama(0, hitungSaldo([item('pemasukan', 80000), item('pengeluaran', 80000)])));
ut('banyak transaksi campuran', fn() => sama(625500, hitungSaldo($acak)));
ut('maksimum dikurangi maksimum', fn() => sama(0, hitungSaldo([item('pemasukan', $maks), item('pengeluaran', $maks)])));
ut('pemasukan maksimum', fn() => sama($maks, hitungSaldo([item('pemasukan', $maks)])));
ut('pengeluaran maksimum', fn() => sama(-$maks, hitungSaldo([item('pengeluaran', $maks)])));
ut('saldo = pemasukan - pengeluaran', fn() => sama(hitungTotal('pemasukan', $acak) - hitungTotal('pengeluaran', $acak), hitungSaldo($acak)));
ut('menambah pemasukan menaikkan saldo', fn() => sama(hitungSaldo($acak) + 1000, hitungSaldo([...$acak, item('pemasukan', 1000)])));
ut('menambah pengeluaran menurunkan saldo', fn() => sama(hitungSaldo($acak) - 1000, hitungSaldo([...$acak, item('pengeluaran', 1000)])));
ut('jenis tidak dikenal tidak mengubah saldo', fn() => sama(hitungSaldo($acak), hitungSaldo([...$acak, item('transfer', 5000)])));
ut('hasil bertipe integer', fn() => sama(true, is_int(hitungSaldo($acak))));
ut('urutan data tidak memengaruhi saldo', fn() => sama(hitungSaldo($acak), hitungSaldo(array_reverse($acak))));

// ---------------------------------------------------------------- 10 UT
grup('buatRingkasan');
$ringkasDemo = buatRingkasan([item('pemasukan', 5000000), item('pengeluaran', 70000)]);
$ringkasMinus = buatRingkasan([item('pemasukan', 10000), item('pengeluaran', 27000)]);
ut('berisi empat kunci ringkasan', fn() => sama(['saldo_awal', 'total_pemasukan', 'total_pengeluaran', 'saldo_akhir'], array_keys($ringkasDemo)));
ut('data kosong: semua nilai 0', fn() => sama(['saldo_awal' => 0, 'total_pemasukan' => 0, 'total_pengeluaran' => 0, 'saldo_akhir' => 0], buatRingkasan([])));
ut('saldo awal bawaan Rp 0', fn() => sama(0, $ringkasDemo['saldo_awal']));
ut('total pemasukan benar', fn() => sama(5000000, $ringkasDemo['total_pemasukan']));
ut('total pengeluaran benar', fn() => sama(70000, $ringkasDemo['total_pengeluaran']));
ut('saldo akhir = awal + pemasukan - pengeluaran', fn() => sama($ringkasDemo['saldo_awal'] + $ringkasDemo['total_pemasukan'] - $ringkasDemo['total_pengeluaran'], $ringkasDemo['saldo_akhir']));
ut('saldo akhir bisa negatif', fn() => sama(-17000, $ringkasMinus['saldo_akhir']));
ut('semua nilai bertipe integer', fn() => sama([true, true, true, true], array_values(array_map('is_int', $ringkasDemo))));
ut('saldo akhir sama dengan hitungSaldo', fn() => sama(hitungSaldo($acak), buatRingkasan($acak)['saldo_akhir']));
ut('ringkasan data awal pengguna baru bernilai 0', fn() => sama(0, buatRingkasan(dataAwal()['transactions'])['saldo_akhir']));

// ---------------------------------------------------------------- 10 UT
grup('sanitasiLog');
ut('password disensor', fn() => sama(['password' => '[REDACTED]'], sanitasiLog(['password' => 'rahasia'])));
ut('token disensor', fn() => sama(['token' => '[REDACTED]'], sanitasiLog(['token' => 'abc'])));
ut('api_key disensor', fn() => sama(['api_key' => '[REDACTED]'], sanitasiLog(['api_key' => 'abc'])));
ut('header Authorization disensor', fn() => sama(['Authorization' => '[REDACTED]'], sanitasiLog(['Authorization' => 'Bearer x'])));
ut('nominal disamarkan', fn() => sama(['nominal' => '[MASKED]'], sanitasiLog(['nominal' => 150000])));
ut('keterangan disamarkan', fn() => sama(['keterangan' => '[MASKED]'], sanitasiLog(['keterangan' => 'gaji'])));
ut('budget_bulanan disamarkan', fn() => sama(['budget_bulanan' => '[MASKED]'], sanitasiLog(['budget_bulanan' => 1])));
ut('id transaksi tetap dicatat', fn() => sama(['id' => 4], sanitasiLog(['id' => 4])));
ut('array bersarang ikut disanitasi', fn() => sama(['data' => ['saldo' => '[MASKED]']], sanitasiLog(['data' => ['saldo' => 5]])));
ut('email di dalam nilai disamarkan', fn() => sama(['pesan' => 'dari [EMAIL]'], sanitasiLog(['pesan' => 'dari budi@contoh.com'])));

// ---------------------------------------------------------------- 10 UT
grup('sanitasiTeksLog');
ut('alamat email disamarkan', fn() => sama('kontak [EMAIL]', sanitasiTeksLog('kontak a@b.com')));
ut('password=... disensor', fn() => sama('password=[REDACTED]', sanitasiTeksLog('password=abc123')));
ut('token: ... disensor', fn() => sama('token=[REDACTED]', sanitasiTeksLog('token: xyz')));
ut('path Windows disamarkan', fn() => sama('gagal di <path>', sanitasiTeksLog('gagal di C:\\Users\\budi\\a.php')));
ut('path Linux disamarkan', fn() => sama('<path> error', sanitasiTeksLog('/home/budi/app.php error')));
ut('path folder aplikasi diganti <app>', fn() => sama('<app>/backend/api.php', sanitasiTeksLog(str_replace('\\', '/', dirname(__DIR__)) . '/backend/api.php')));
ut('teks panjang dipotong 200 karakter', fn() => sama(200, strlen(sanitasiTeksLog(str_repeat('a', 500)))));
ut('teks multibyte dipotong 200 karakter', fn() => sama(200, mb_strlen(sanitasiTeksLog(str_repeat('é', 300)), 'UTF-8')));
ut('teks biasa tidak diubah', fn() => sama('transaksi.ditambah', sanitasiTeksLog('transaksi.ditambah')));
ut('UTF-8 rusak dibersihkan', fn() => sama(true, mb_check_encoding(sanitasiTeksLog("abc\xff"), 'UTF-8')));

// ---------------------------------------------------------------- 5 UT
grup('Konfigurasi & data awal');
ut('data awal kosong (budget 0, tanpa transaksi)', fn() => sama(['budget_bulanan' => 0, 'transactions' => []], dataAwal()));
ut('enam kategori bawaan', fn() => sama(6, count(KATEGORI)));
ut('saldo awal bawaan 0', fn() => sama(0, hitungSaldoAwal()));
ut('origin bawaan hanya localhost:8080', fn() => sama(['http://localhost:8080', 'http://127.0.0.1:8080'], originDiizinkan()));
ut('daftar origin dari env di-trim dan entri kosong dibuang', function () {
    putenv('KEUANGAN_ALLOWED_ORIGINS= https://a.com , ,https://b.com ');
    try {
        sama(['https://a.com', 'https://b.com'], originDiizinkan());
    } finally {
        putenv('KEUANGAN_ALLOWED_ORIGINS');
    }
});

// ---------------------------------------------------------------- 8 UT (P13: BUG-03)
grup('normalisasiKeterangan (karakter kontrol)');
ut('baris baru diganti spasi', fn() => sama('Makan siang', normalisasiKeterangan("Makan\nsiang")));
ut('CRLF dan tab digabung menjadi satu spasi', fn() => sama('a b', normalisasiKeterangan("a\r\n\tb")));
ut('byte NUL dan BEL dibuang', fn() => sama('a b', normalisasiKeterangan("a\x00\x07b")));
ut('pemisah baris Unicode U+2028 dibuang', fn() => sama('a b', normalisasiKeterangan("a\u{2028}b")));
ut('spasi di tepi di-trim', fn() => sama('Gaji', normalisasiKeterangan("  Gaji \n")));
ut('emoji dan huruf beraksen tetap utuh', fn() => sama('Kopi ☕ café', normalisasiKeterangan('Kopi ☕ café')));
ut('validasiTransaksi menyimpan keterangan tanpa baris baru', fn() => sama('baris1 baris2', validasiTransaksi(trx(['keterangan' => "baris1\nbaris2"]))['keterangan']));
ut('keterangan hanya karakter kontrol -> nilai bawaan', fn() => sama('Transaksi baru', validasiTransaksi(trx(['keterangan' => "\n\t\x00"]))['keterangan']));

// ---------------------------------------------------------------- 12 UT (P13: fitur pencarian & filter)
grup('filterTransaksi & validasiFilter');
$riwayat = [
    ['id' => 1, 'tanggal' => '2026-10-01', 'jenis' => 'pemasukan', 'kategori' => 'Gaji', 'keterangan' => 'Gaji Oktober', 'nominal' => 5000000],
    ['id' => 2, 'tanggal' => '2026-10-03', 'jenis' => 'pengeluaran', 'kategori' => 'Makanan', 'keterangan' => 'Makan siang', 'nominal' => 25000],
    ['id' => 3, 'tanggal' => '2026-10-03', 'jenis' => 'pengeluaran', 'kategori' => 'Transportasi', 'keterangan' => 'Ojek ke kampus', 'nominal' => 15000],
    ['id' => 4, 'tanggal' => '2026-11-01', 'jenis' => 'pemasukan', 'kategori' => 'Lain-lain', 'keterangan' => 'Bonus gaji', 'nominal' => 750000],
];
$ids = fn(array $data) => array_column($data, 'id');
ut('tanpa filter: semua transaksi, terbaru dulu', fn() => sama([4, 3, 2, 1], $ids(filterTransaksi($riwayat, []))));
ut('cari tidak membedakan huruf besar/kecil', fn() => sama([4, 1], $ids(filterTransaksi($riwayat, ['cari' => 'GAJI']))));
ut('cari potongan kata', fn() => sama([3], $ids(filterTransaksi($riwayat, ['cari' => 'kamp']))));
ut('filter jenis pengeluaran', fn() => sama([3, 2], $ids(filterTransaksi($riwayat, ['jenis' => 'pengeluaran']))));
ut('filter jenis pemasukan', fn() => sama([4, 1], $ids(filterTransaksi($riwayat, ['jenis' => 'pemasukan']))));
ut('cari + jenis digabung', fn() => sama([], $ids(filterTransaksi($riwayat, ['cari' => 'gaji', 'jenis' => 'pengeluaran']))));
ut('rentang tanggal inklusif', fn() => sama([3, 2], $ids(filterTransaksi($riwayat, ['dari' => '2026-10-03', 'sampai' => '2026-10-03']))));
ut('rentang tanggal terbalik -> kosong', fn() => sama([], filterTransaksi($riwayat, ['dari' => '2026-11-01', 'sampai' => '2026-10-01'])));
ut('semua transaksi dihapus -> hasil filter kosong', fn() => sama([], filterTransaksi([], ['cari' => 'gaji', 'jenis' => 'pemasukan'])));
ut('validasiFilter: jenis tidak dikenal ditolak', fn() => ditolak(fn() => validasiFilter(['jenis' => 'hadiah'])));
ut('validasiFilter: tanggal mustahil & parameter array ditolak', function () {
    ditolak(fn() => validasiFilter(['dari' => '2026-02-30']));
    ditolak(fn() => validasiFilter(['cari' => ['x']]));
});
ut('validasiFilter: kata kunci > 100 karakter ditolak, nilai di-trim', function () {
    ditolak(fn() => validasiFilter(['cari' => str_repeat('a', 101)]));
    sama('gaji', validasiFilter(['cari' => '  gaji '])['cari']);
});

// ---------------------------------------------------------------- 10 UT (P13: fitur export CSV)
grup('selCsv & buatCsv');
ut('teks biasa tidak diberi kutip', fn() => sama('Makan siang', selCsv('Makan siang')));
ut('koma diapit kutip', fn() => sama('"Nasi, teh"', selCsv('Nasi, teh')));
ut('kutip digandakan', fn() => sama('"Toko ""Maju"""', selCsv('Toko "Maju"')));
ut('rumus =... dinetralkan (formula injection)', fn() => sama("'=1+1", selCsv('=1+1')));
ut('awalan + - @ ikut dinetralkan', fn() => sama(["'+62", "'-5", "'@SUM(A1)"], [selCsv('+62'), selCsv('-5'), selCsv('@SUM(A1)')]));
ut('nominal integer tetap angka', fn() => sama('25000', selCsv(25000)));
ut('CSV diawali BOM UTF-8 dan header', fn() => sama("\xEF\xBB\xBFTanggal,Jenis,Kategori,Keterangan,Nominal\r\n", buatCsv([])));
ut('satu baris CSV per transaksi', fn() => sama(5, substr_count(buatCsv($riwayat), "\r\n")));
ut('isi baris CSV sesuai transaksi', fn() => sama('2026-10-03,pengeluaran,Makanan,Makan siang,25000', explode("\r\n", buatCsv($riwayat))[2]));
ut('keterangan berbahaya tetap satu sel di CSV', fn() => sama(
    '2026-10-01,pengeluaran,Makanan,"\'=HYPERLINK(""http://x"",""klik"")",25000',
    explode("\r\n", buatCsv([['tanggal' => '2026-10-01', 'jenis' => 'pengeluaran', 'kategori' => 'Makanan', 'keterangan' => '=HYPERLINK("http://x","klik")', 'nominal' => 25000]]))[1]
));

// ---------------------------------------------------------------- 20 UT (V1.3: akun)
grup('validasiRegistrasi & validasiLogin');
$daftar = fn(mixed $username, mixed $password = 'rahasia123') => validasiRegistrasi(['username' => $username, 'password' => $password]);
ut('username & password valid diterima', fn() => sama(['username' => 'budi', 'password' => 'rahasia123'], $daftar('budi')));
ut('username di-trim', fn() => sama('budi', $daftar('  budi ')['username']));
ut('password tidak di-trim', fn() => sama(' rahasia ', $daftar('budi', ' rahasia ')['password']));
ut('username 3 dan 30 karakter diterima', fn() => sama([3, 30], [strlen($daftar('abc')['username']), strlen($daftar(str_repeat('a', 30))['username'])]));
ut('password tepat 8 karakter diterima', fn() => sama('12345678', $daftar('budi', '12345678')['password']));
ut('password tepat 72 byte diterima', fn() => sama(72, strlen($daftar('budi', str_repeat('a', 72))['password'])));
$akunDitolak = [
    'username 2 karakter' => ['ab', 'rahasia123'],
    'username 31 karakter' => [str_repeat('a', 31), 'rahasia123'],
    'username berisi spasi' => ['budi santoso', 'rahasia123'],
    'username berisi HTML' => ['<b>budi</b>', 'rahasia123'],
    'username berisi path' => ['../budi', 'rahasia123'],
    'username array' => [['budi'], 'rahasia123'],
    'password 7 karakter' => ['budi', '1234567'],
    'password 73 byte' => ['budi', str_repeat('a', 73)],
    'password berisi byte NUL' => ['budi', "rahasia\x00123"],
    'password array' => ['budi', ['rahasia123']],
];
foreach ($akunDitolak as $nama => [$username, $password]) {
    ut("$nama ditolak", fn() => ditolak(fn() => $daftar($username, $password)));
}
ut('registrasi tanpa field ditolak', fn() => ditolak(fn() => validasiRegistrasi([])));
ut('login: username di-trim', fn() => sama('budi', validasiLogin(['username' => ' budi ', 'password' => 'x'])['username']));
ut('login tanpa password ditolak', fn() => ditolak(fn() => validasiLogin(['username' => 'budi', 'password' => ''])));
ut('login dengan tipe salah ditolak', fn() => ditolak(fn() => validasiLogin(['username' => 'budi', 'password' => 123])));

// ---------------------------------------------------------------- 20 UT (V1.3: login & sesi)
grup('Akun, sesi & token');
$budi = buatAkun('Budi', 'rahasia123');
$ani = buatAkun('ani', 'rahasia456');
$akunUji = ['users' => [$budi, $ani], 'sessions' => []];
[$akunSesi, $tokenBudi] = buatSesi($akunUji, $budi['id'], 1000);
ut('password disimpan sebagai hash', fn() => sama([false, true], [str_contains(json_encode($budi), 'rahasia123'), password_verify('rahasia123', $budi['password_hash'])]));
ut('ID akun acak 16 heksadesimal dan berbeda', fn() => sama([1, true], [preg_match('/^[a-f0-9]{16}\z/', $budi['id']), $budi['id'] !== $ani['id']]));
ut('cariAkun tidak membedakan huruf besar/kecil', fn() => sama($budi['id'], cariAkun($akunUji, 'BUDI')['id']));
ut('cariAkun: tidak ada -> null', fn() => sama(null, cariAkun($akunUji, 'cici')));
ut('login benar mengembalikan akun', fn() => sama($budi['id'], periksaLogin($akunUji, 'budi', 'rahasia123')['id']));
ut('login password salah -> null', fn() => sama(null, periksaLogin($akunUji, 'budi', 'Rahasia123')));
ut('login dengan password akun lain -> null', fn() => sama(null, periksaLogin($akunUji, 'budi', 'rahasia456')));
ut('login username tidak terdaftar -> null', fn() => sama(null, periksaLogin($akunUji, 'cici', 'rahasia123')));
ut('token asli tidak disimpan', fn() => sama(false, str_contains(json_encode($akunSesi), $tokenBudi)));
ut('token mengenali pemiliknya', fn() => sama($budi['id'], userDariToken($akunSesi, $tokenBudi, 1001)['id']));
ut('token null atau palsu -> null', fn() => sama([null, null], [userDariToken($akunSesi, null, 1001), userDariToken($akunSesi, str_repeat('a', 64), 1001)]));
ut('token berlaku sampai detik terakhir', fn() => sama($budi['id'], userDariToken($akunSesi, $tokenBudi, 1000 + SESI_DETIK - 1)['id']));
ut('token kedaluwarsa -> null', fn() => sama(null, userDariToken($akunSesi, $tokenBudi, 1000 + SESI_DETIK)));
ut('token milik akun yang sudah dihapus -> null', fn() => sama(null, userDariToken(['users' => [$ani]] + $akunSesi, $tokenBudi, 1001)));
ut('logout menghapus sesi', fn() => sama(null, userDariToken(hapusSesi($akunSesi, $tokenBudi), $tokenBudi, 1001)));
ut('logout satu sesi tidak memengaruhi sesi lain', function () use ($akunSesi, $tokenBudi, $ani) {
    [$akun, $tokenAni] = buatSesi($akunSesi, $ani['id'], 1000);
    sama($ani['id'], userDariToken(hapusSesi($akun, $tokenBudi), $tokenAni, 1001)['id']);
});
ut('sesi kedaluwarsa dibersihkan saat login baru', fn() => sama(1, count(buatSesi($akunSesi, $ani['id'], 1000 + SESI_DETIK)[0]['sessions'])));
ut('header Bearer dibaca', fn() => sama($tokenBudi, tokenBearer("Bearer $tokenBudi")));
ut('header selain Bearer 64 heksadesimal ditolak', fn() => sama([null, null, null], [tokenBearer(''), tokenBearer("Basic $tokenBudi"), tokenBearer('Bearer abc')]));
ut('file data berbeda per user dan ID berbentuk path ditolak', function () use ($budi, $ani) {
    sama(true, fileDataUser($budi['id']) !== fileDataUser($ani['id']));
    try {
        fileDataUser('../../etc/passwd');
    } catch (RuntimeException) {
        return;
    }
    throw new LogicException('ID berbentuk path diterima');
});

// ---------------------------------------------------------------- Ringkasan
$total = $hasil['lulus'] + $hasil['gagal'];
echo "\n" . str_repeat('=', 60) . "\n";
printf("TOTAL: %d UT | PASSED: %d | FAILED: %d\n", $total, $hasil['lulus'], $hasil['gagal']);
echo str_repeat('=', 60) . "\n";

if ($hasil['gagal'] > 0) {
    echo "Daftar UT yang gagal:\n";
    foreach ($hasil['daftarGagal'] as $baris) {
        echo "  - $baris\n";
    }
}
if ($total !== TARGET_UT) {
    printf("PERINGATAN: jumlah UT %d, seharusnya %d\n", $total, TARGET_UT);
    exit(1);
}
if ($hasil['gagal'] > 0) {
    echo "STATUS: FAILED\n";
    exit(1);
}
echo "STATUS: ALL PASSED\n";
