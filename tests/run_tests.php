<?php
// Unit test & test integrasi API tanpa dependensi (Composer/PHPUnit tidak diperlukan).
//   php tests/run_tests.php
// Semua data ditulis ke folder sementara; data asli di storage/ tidak disentuh.

require __DIR__ . '/lib.php';

$tmp = folderSementara();
$dataFile = $tmp . DIRECTORY_SEPARATOR . 'data.json';
$logFile = $tmp . DIRECTORY_SEPARATOR . 'app.log';
putenv("KEUANGAN_DATA_FILE=$dataFile");
putenv("KEUANGAN_LOG_FILE=$logFile");

require dirname(__DIR__) . '/backend/config.php';

$lulus = 0;
$gagal = 0;

function uji(string $nama, callable $fn): void
{
    global $lulus, $gagal;

    try {
        $fn();
        $lulus++;
        echo "[PASS] $nama\n";
    } catch (Throwable $e) {
        $gagal++;
        echo "[FAIL] $nama\n       " . $e->getMessage() . "\n";
    }
}

function sama(mixed $harap, mixed $nyata, string $pesan = ''): void
{
    if ($harap !== $nyata) {
        throw new RuntimeException(trim("$pesan harap " . json_encode($harap) . ', nyata ' . json_encode($nyata)));
    }
}

function benar(bool $kondisi, string $pesan): void
{
    if (!$kondisi) {
        throw new RuntimeException($pesan);
    }
}

function harusDitolak(array $input): void
{
    try {
        validasiTransaksi($input);
    } catch (ValidasiGagal) {
        return;
    }

    throw new RuntimeException('Input seharusnya ditolak: ' . json_encode($input));
}

function buangDataUji(string $dataFile): void
{
    @unlink($dataFile);
    @unlink($dataFile . '.lock');
}

echo "== Unit: perhitungan ==\n";
$contoh = [
    ['jenis' => 'pemasukan', 'nominal' => 1000],
    ['jenis' => 'pemasukan', 'nominal' => 500],
    ['jenis' => 'pengeluaran', 'nominal' => 300],
];

uji('hitungTotal menjumlahkan pemasukan', fn() => sama(1500, hitungTotal('pemasukan', $contoh)));
uji('hitungTotal menjumlahkan pengeluaran', fn() => sama(300, hitungTotal('pengeluaran', $contoh)));
uji('hitungTotal data kosong = 0', fn() => sama(0, hitungTotal('pemasukan', [])));
uji('hitungSaldo = saldo awal + masuk - keluar', fn() => sama(1200, hitungSaldo($contoh)));
uji('buatRingkasan memuat keempat angka', fn() => sama(
    ['saldo_awal' => 0, 'total_pemasukan' => 1500, 'total_pengeluaran' => 300, 'saldo_akhir' => 1200],
    buatRingkasan($contoh)
));

echo "\n== Unit: validasi ==\n";
uji('transaksi valid diterima', fn() => sama(transaksiValid(), validasiTransaksi(transaksiValid())));
uji('nominal teks angka dari form diubah ke int', fn() => sama(25000, validasiTransaksi(transaksiValid(['nominal' => '25000']))['nominal']));
uji('keterangan kosong diberi nilai bawaan', fn() => sama('Transaksi baru', validasiTransaksi(transaksiValid(['keterangan' => '  ']))['keterangan']));
uji('tanggal kabisat 2028-02-29 diterima', fn() => sama('2028-02-29', validasiTransaksi(transaksiValid(['tanggal' => '2028-02-29']))['tanggal']));
uji('nominal batas atas diterima', fn() => sama(NOMINAL_MAKS, validasiTransaksi(transaksiValid(['nominal' => NOMINAL_MAKS]))['nominal']));
uji('tanggal mustahil ditolak', fn() => harusDitolak(transaksiValid(['tanggal' => '2026-99-99'])));
uji('2027-02-29 (bukan kabisat) ditolak', fn() => harusDitolak(transaksiValid(['tanggal' => '2027-02-29'])));
uji('tanggal dengan baris baru ditolak', fn() => harusDitolak(transaksiValid(['tanggal' => "2026-10-01\n"])));
uji('tanggal berupa array ditolak', fn() => harusDitolak(transaksiValid(['tanggal' => ['2026-10-01']])));
uji('jenis tidak dikenal ditolak', fn() => harusDitolak(transaksiValid(['jenis' => 'hadiah'])));
uji('kategori tidak dikenal ditolak', fn() => harusDitolak(transaksiValid(['kategori' => '<script>'])));
uji('keterangan array ditolak', fn() => harusDitolak(transaksiValid(['keterangan' => ['x']])));
uji('keterangan UTF-8 rusak ditolak', fn() => harusDitolak(transaksiValid(['keterangan' => "\xFF"])));
uji('keterangan 256 karakter ditolak', fn() => harusDitolak(transaksiValid(['keterangan' => str_repeat('a', 256)])));
uji('keterangan 255 karakter multibyte diterima', fn() => sama(
    str_repeat('é', 255),
    validasiTransaksi(transaksiValid(['keterangan' => str_repeat('é', 255)]))['keterangan']
));
foreach (['12abc', '1e30', [5], true, 1.5, -1, 0, null, NOMINAL_MAKS + 1, PHP_INT_MAX] as $nilai) {
    uji('nominal ' . json_encode($nilai) . ' ditolak', fn() => harusDitolak(transaksiValid(['nominal' => $nilai])));
}
uji('budget 0 diterima', fn() => sama(0, validasiBudget(['budget_bulanan' => 0])));
uji('budget negatif ditolak', function () {
    try {
        validasiBudget(['budget_bulanan' => -1]);
    } catch (ValidasiGagal) {
        return;
    }
    throw new RuntimeException('Budget negatif lolos');
});

echo "\n== Unit: log aman ==\n";
uji('kunci rahasia disensor', fn() => sama(
    ['password' => '[REDACTED]', 'api_key' => '[REDACTED]', 'Authorization' => '[REDACTED]'],
    sanitasiLog(['password' => 'x', 'api_key' => 'y', 'Authorization' => 'Bearer z'])
));
uji('data keuangan disamarkan', fn() => sama(
    ['nominal' => '[MASKED]', 'keterangan' => '[MASKED]'],
    sanitasiLog(['nominal' => 2500000, 'keterangan' => 'Gaji'])
));
uji('konteks bersarang ikut dibersihkan', fn() => sama(
    ['a' => ['token' => '[REDACTED]']],
    sanitasiLog(['a' => ['token' => 'abc']])
));
uji('path, email, dan rahasia di dalam teks dibuang', function () {
    $hasil = sanitasiTeksLog('gagal C:\\Users\\budi\\app\\x.php budi@contoh.id password=abc123');
    benar(!str_contains($hasil, 'budi'), "path/email masih ada: $hasil");
    benar(!str_contains($hasil, 'abc123'), "rahasia masih ada: $hasil");
});
uji('teks log dipotong 200 karakter', fn() => sama(200, mb_strlen(sanitasiTeksLog(str_repeat('a', 500)))));
uji('baris baru tidak bisa memalsukan log', function () use ($logFile) {
    @unlink($logFile);
    catatLog('WARNING', 'uji', ['alasan' => "x\n{\"level\":\"PALSU\"}"]);
    sama(1, substr_count((string) file_get_contents($logFile), "\n"));
    @unlink($logFile);
});

echo "\n== Unit: penyimpanan ==\n";
uji('file data dibuat otomatis dalam kondisi kosong', function () use ($dataFile) {
    buangDataUji($dataFile);
    sama(['budget_bulanan' => 0, 'transactions' => []], bacaData());
    benar(is_file($dataFile), 'file data tidak dibuat');
});
uji('simpan lalu baca menghasilkan data yang sama', function () use ($dataFile) {
    buangDataUji($dataFile);
    $data = ['budget_bulanan' => 1, 'transactions' => [['id' => 1, 'keterangan' => 'Kopi ☕']]];
    simpanData($data);
    sama($data, bacaData());
});
uji('gagal encode tidak mengosongkan file data', function () use ($dataFile) {
    buangDataUji($dataFile);
    $awal = bacaData();
    try {
        simpanData(['transactions' => [['keterangan' => "\xFF"]]]);
        throw new LogicException('seharusnya gagal');
    } catch (JsonException) {
        sama($awal, bacaData());
    }
});
uji('file data rusak dilaporkan dan tidak ditimpa', function () use ($dataFile) {
    file_put_contents($dataFile, '{rusak');
    try {
        bacaData();
        throw new LogicException('seharusnya gagal');
    } catch (RuntimeException) {
        sama('{rusak', file_get_contents($dataFile));
    }
    buangDataUji($dataFile);
});
uji('kunci mencegah update hilang (4 proses x 25 tulis)', function () use ($dataFile) {
    buangDataUji($dataFile);
    simpanData(['budget_bulanan' => 0, 'transactions' => []]);
    $config = dirname(__DIR__) . '/backend/config.php';
    $kode = "require " . var_export($config, true) . "; for (\$i = 0; \$i < 25; \$i++) { \$k = kunciData(); \$d = bacaData(); \$d['budget_bulanan']++; simpanData(\$d); flock(\$k, LOCK_UN); fclose(\$k); }";
    $null = stripos(PHP_OS, 'WIN') === 0 ? 'NUL' : '/dev/null';
    $proses = [];
    for ($i = 0; $i < 4; $i++) {
        $proses[] = proc_open([PHP_BINARY, '-r', $kode], [['file', $null, 'r'], ['file', $null, 'a'], ['file', $null, 'a']], $p, null, getenv());
    }
    foreach ($proses as $p) {
        sama(0, proc_close($p), 'kode keluar proses:');
    }
    sama(100, bacaData()['budget_bulanan']);
    buangDataUji($dataFile);
});

echo "\n== Integrasi: API ==\n";
buangDataUji($dataFile);
[$server, $base] = mulaiServer(dirname(__DIR__) . '/backend', [
    'KEUANGAN_DATA_FILE' => $dataFile,
    'KEUANGAN_LOG_FILE' => $logFile,
]);
$api = "$base/api.php";
$frontend = ['Origin' => 'http://localhost:8080'];
$tanpaToken = ['Authorization' => null];

echo "\n== Integrasi: akun & sesi ==\n";
uji('register -> 201, token, dan tanpa password_hash di respons', function () use ($api) {
    $r = kirimJson('POST', "$api?action=register", ['username' => 'Budi', 'password' => 'rahasia-budi']);
    sama(201, $r['status']);
    sama(1, preg_match('/^[a-f0-9]{64}\z/', $r['json']['token']));
    sama('Budi', $r['json']['user']['username']);
    benar(!str_contains($r['body'], 'hash'), 'hash password ikut terkirim');
});
uji('users.json tidak memuat password maupun token asli', function () use ($api, $tmp) {
    $token = kirimJson('POST', "$api?action=login", ['username' => 'budi', 'password' => 'rahasia-budi'])['json']['token'];
    $isi = (string) file_get_contents("$tmp/users.json");
    benar(!str_contains($isi, 'rahasia-budi') && !str_contains($isi, $token), 'rahasia tersimpan apa adanya');
});
uji('register username sama (beda huruf besar) -> 409', function () use ($api) {
    $r = kirimJson('POST', "$api?action=register", ['username' => 'BUDI', 'password' => 'rahasia-lain']);
    sama(409, $r['status']);
    benar(str_contains($r['json']['message'], 'sudah dipakai'), 'pesan tidak jelas');
});
uji('register password pendek -> 400', fn() => sama(400, kirimJson('POST', "$api?action=register", ['username' => 'ani', 'password' => 'pendek'])['status']));
uji('login password salah & username tidak ada -> 401 dengan pesan sama', function () use ($api) {
    $a = kirimJson('POST', "$api?action=login", ['username' => 'budi', 'password' => 'salah-salah']);
    $b = kirimJson('POST', "$api?action=login", ['username' => 'tidakada', 'password' => 'salah-salah']);
    sama([401, 401], [$a['status'], $b['status']]);
    sama($a['json']['message'], $b['json']['message']);
});
uji('login tanpa password -> 400', fn() => sama(400, kirimJson('POST', "$api?action=login", ['username' => 'budi'])['status']));
uji('login lalu me mengembalikan pemilik token', function () use ($api) {
    $token = kirimJson('POST', "$api?action=login", ['username' => 'budi', 'password' => 'rahasia-budi'])['json']['token'];
    $r = http('GET', "$api?action=me", null, ['Authorization' => "Bearer $token"]);
    sama(200, $r['status']);
    sama('Budi', $r['json']['user']['username']);
});
uji('logout membuat token itu tidak berlaku, sesi lain tetap', function () use ($api) {
    $masuk = fn() => ['Authorization' => 'Bearer ' . kirimJson('POST', "$api?action=login", ['username' => 'budi', 'password' => 'rahasia-budi'])['json']['token']];
    [$a, $b] = [$masuk(), $masuk()];
    sama(200, http('POST', "$api?action=logout", null, $a)['status']);
    sama(401, http('GET', "$api?action=me", null, $a)['status']);
    sama(401, http('GET', $api, null, $a)['status']);
    sama(200, http('GET', "$api?action=me", null, $b)['status']);
});
foreach ([['GET', ''], ['HEAD', ''], ['POST', ''], ['PUT', '?id=1'], ['DELETE', '?id=1'], ['POST', '?action=budget'], ['GET', '?action=export'], ['GET', '?action=me'], ['POST', '?action=logout']] as [$metode, $query]) {
    uji("tanpa token: $metode api.php$query -> 401", fn() => sama(401, kirimJson($metode, $api . $query, transaksiValid())['status']));
}
uji('token palsu dan skema selain Bearer -> 401', function () use ($api) {
    sama(401, http('GET', $api, null, ['Authorization' => 'Bearer ' . str_repeat('a', 64)])['status']);
    sama(401, http('GET', $api, null, ['Authorization' => 'Basic YTpi'])['status']);
});
uji('sesi kedaluwarsa -> 401', function () use ($api, $tmp) {
    $u = daftarAkunUji($api, 'kedaluwarsa');
    $akun = json_decode((string) file_get_contents("$tmp/users.json"), true);
    $akun['sessions'][hash('sha256', $u['token'])]['kedaluwarsa'] = time() - 1;
    file_put_contents("$tmp/users.json", json_encode($akun));
    sama(401, http('GET', $api, null, $u['auth'])['status']);
});
uji('data, anggaran, dan export terisolasi antar user', function () use ($api) {
    $a = daftarAkunUji($api, 'isolasi-a')['auth'];
    $b = daftarAkunUji($api, 'isolasi-b')['auth'];
    $id = kirimJson('POST', $api, transaksiValid(['keterangan' => 'Rahasia A']), $a)['json']['data'][0]['id'];
    kirimJson('POST', "$api?action=budget", ['budget_bulanan' => 777], $a);

    $r = http('GET', $api, null, $b);
    sama([], $r['json']['data']);
    sama(0, $r['json']['budget_bulanan']);
    benar(!str_contains(http('GET', "$api?action=export", null, $b)['body'], 'Rahasia A'), 'export membocorkan data user lain');
    sama(404, kirimJson('PUT', "$api?id=$id", transaksiValid(), $b)['status']);
    sama(404, http('DELETE', "$api?id=$id", null, $b)['status']);

    $r = http('GET', $api, null, $a);
    sama(['Rahasia A', 777], [$r['json']['data'][0]['keterangan'], $r['json']['budget_bulanan']]);
});
uji('data lama tanpa akun diwariskan hanya ke akun pertama', function () use ($tmp) {
    $folder = "$tmp/lama";
    mkdir($folder);
    file_put_contents("$folder/data.json", json_encode(['budget_bulanan' => 5, 'transactions' => [['id' => 1] + transaksiValid()]]));
    [$server2, $base2] = mulaiServer(dirname(__DIR__) . '/backend', ['KEUANGAN_DATA_FILE' => "$folder/data.json", 'KEUANGAN_LOG_FILE' => "$folder/app.log"]);
    $pertama = daftarAkunUji("$base2/api.php", 'pertama');
    $kedua = daftarAkunUji("$base2/api.php", 'kedua');
    $jumlah = [count(http('GET', "$base2/api.php", null, $pertama['auth'])['json']['data']), count(http('GET', "$base2/api.php", null, $kedua['auth'])['json']['data'])];
    proc_terminate($server2);
    proc_close($server2);
    sama([1, 0], $jumlah);
});

echo "\n== Integrasi: API data (sudah login) ==\n";
$penguji = daftarAkunUji($api, 'penguji');
$headerBawaan = $penguji['auth'];
$dataFile = "$tmp/data-{$penguji['id']}.json";

uji('GET mengembalikan data, kategori, dan ringkasan', function () use ($api) {
    $r = http('GET', $api);
    sama(200, $r['status']);
    sama(0, count($r['json']['data']));
    sama(KATEGORI, $r['json']['kategori']);
    sama(0, $r['json']['budget_bulanan']);
    sama(['saldo_awal' => 0, 'total_pemasukan' => 0, 'total_pengeluaran' => 0, 'saldo_akhir' => 0], $r['json']['summary']);
});
uji('POST menambah transaksi dengan id baru', function () use ($api, &$idBaru) {
    $r = kirimJson('POST', $api, transaksiValid());
    sama(200, $r['status']);
    $idBaru = end($r['json']['data'])['id'];
    sama(1, $idBaru);
    sama(25000, $r['json']['summary']['total_pengeluaran']);
});
uji('PUT mengubah transaksi', function () use ($api, &$idBaru) {
    $r = kirimJson('PUT', "$api?id=$idBaru", transaksiValid(['nominal' => 30000]));
    sama(200, $r['status']);
    sama(30000, end($r['json']['data'])['nominal']);
});
uji('DELETE menghapus transaksi', function () use ($api, &$idBaru) {
    $r = http('DELETE', "$api?id=$idBaru");
    sama(200, $r['status']);
    sama(0, count($r['json']['data']));
});
uji('ID transaksi yang dihapus tidak dipakai ulang', function () use ($api) {
    $r = kirimJson('POST', $api, transaksiValid());
    $idHapus = end($r['json']['data'])['id'];
    http('DELETE', "$api?id=$idHapus");
    $r = kirimJson('POST', $api, transaksiValid());
    $idBaru = end($r['json']['data'])['id'];
    benar($idBaru > $idHapus, "ID $idHapus dipakai ulang");
    http('DELETE', "$api?id=$idBaru");
});
uji('PUT id tidak ada -> 404', fn() => sama(404, kirimJson('PUT', "$api?id=999", transaksiValid())['status']));
uji('DELETE id tidak ada -> 404', fn() => sama(404, http('DELETE', "$api?id=999")['status']));
uji('POST budget menyimpan batas anggaran', function () use ($api) {
    $r = kirimJson('POST', "$api?action=budget", ['budget_bulanan' => 4500000]);
    sama(200, $r['status']);
    sama(4500000, $r['json']['budget_bulanan']);
});
uji('POST nominal tidak valid -> 400 dengan pesan', function () use ($api) {
    $r = kirimJson('POST', $api, transaksiValid(['nominal' => -5]));
    sama(400, $r['status']);
    sama(false, $r['json']['success']);
});
uji('POST bukan JSON -> 415', fn() => sama(415, http('POST', $api, 'a=1', ['Content-Type' => 'application/x-www-form-urlencoded'])['status']));
uji('POST JSON rusak -> 400', fn() => sama(400, http('POST', $api, '{rusak', ['Content-Type' => 'application/json'])['status']));
uji('POST body > 16 KB -> 413', fn() => sama(413, kirimJson('POST', $api, transaksiValid(['keterangan' => str_repeat('a', 20000)]))['status']));
uji('metode PATCH -> 405', fn() => sama(405, http('PATCH', $api)['status']));
uji('405 menyertakan header Allow', fn() => benar(str_contains(http('PATCH', $api)['headers']['allow'] ?? '', 'GET'), 'header Allow tidak ada'));
uji('HEAD -> 200', fn() => sama(200, http('HEAD', $api)['status']));
uji('POST action tidak dikenal -> 400 dan tidak menambah transaksi', function () use ($api) {
    $sebelum = count(http('GET', $api)['json']['data']);
    sama(400, kirimJson('POST', "$api?action=xyz", transaksiValid())['status']);
    sama($sebelum, count(http('GET', $api)['json']['data']));
});
uji('DELETE tanpa id -> 400', fn() => sama(400, http('DELETE', $api)['status']));
uji('DELETE id bukan angka -> 400', fn() => sama(400, http('DELETE', "$api?id=abc")['status']));
uji('PUT id "1abc" -> 400', fn() => sama(400, kirimJson('PUT', "$api?id=1abc", transaksiValid())['status']));
uji('GET memuat flag penyimpanan_sementara', fn() => sama(false, http('GET', $api)['json']['penyimpanan_sementara']));
uji('Origin frontend diizinkan oleh CORS', function () use ($api, $frontend) {
    $r = http('GET', $api, null, $frontend);
    sama(200, $r['status']);
    sama('http://localhost:8080', $r['headers']['access-control-allow-origin'] ?? null);
});
uji('preflight Origin frontend -> 204', function () use ($api, $frontend) {
    $r = http('OPTIONS', "$api?id=1", null, $frontend);
    sama(204, $r['status']);
    benar(str_contains($r['headers']['access-control-allow-methods'] ?? '', 'DELETE'), 'DELETE tidak diizinkan');
    benar(str_contains($r['headers']['access-control-allow-headers'] ?? '', 'Authorization'), 'header Authorization tidak diizinkan');
});
uji('Origin asing -> 403', fn() => sama(403, http('GET', $api, null, ['Origin' => 'https://evil.example'])['status']));
uji('P13: POST keterangan berisi baris baru/NUL disimpan sebagai satu baris', function () use ($api) {
    $r = kirimJson('POST', $api, transaksiValid(['keterangan' => "Makan\nsiang\x00"]));
    sama(200, $r['status']);
    sama('Makan siang', end($r['json']['data'])['keterangan']);
    http('DELETE', "$api?id=" . end($r['json']['data'])['id']);
});
uji('P13: export CSV -> text/csv sebagai lampiran', function () use ($api, $frontend) {
    kirimJson('POST', $api, transaksiValid(['keterangan' => '=1+1, "kopi"', 'jenis' => 'pengeluaran']));
    kirimJson('POST', $api, transaksiValid(['keterangan' => 'Gaji', 'jenis' => 'pemasukan', 'kategori' => 'Gaji', 'nominal' => 100000]));
    $r = http('GET', "$api?action=export", null, $frontend);
    sama(200, $r['status']);
    benar(str_starts_with($r['headers']['content-type'] ?? '', 'text/csv'), 'Content-Type bukan text/csv');
    benar(str_contains($r['headers']['content-disposition'] ?? '', 'attachment; filename="riwayat-transaksi-'), 'Content-Disposition salah');
    benar(str_contains($r['headers']['access-control-expose-headers'] ?? '', 'Content-Disposition'), 'nama file tidak bisa dibaca frontend');
    sama(3, substr_count($r['body'], "\r\n"), 'jumlah baris (header + 2 transaksi):');
});
uji('P13: export CSV menetralkan rumus dan mengutip koma/kutip', function () use ($api) {
    $r = http('GET', "$api?action=export&jenis=pengeluaran");
    benar(str_contains($r['body'], '"\'=1+1, ""kopi"""'), 'sel CSV tidak aman: ' . $r['body']);
});
uji('P13: export CSV mengikuti filter cari & jenis', function () use ($api) {
    $r = http('GET', "$api?action=export&cari=GAJI&jenis=pemasukan");
    sama(2, substr_count($r['body'], "\r\n"), 'header + 1 transaksi:');
    benar(str_contains($r['body'], ',Gaji,100000'), 'baris gaji tidak ada');
});
uji('P13: export CSV filter jenis tidak valid -> 400', fn() => sama(400, http('GET', "$api?action=export&jenis=hadiah")['status']));
uji('P13: export CSV tanpa data hanya berisi header', function () use ($api) {
    foreach (http('GET', $api)['json']['data'] as $item) {
        http('DELETE', "$api?id={$item['id']}");
    }
    sama("\xEF\xBB\xBFTanggal,Jenis,Kategori,Keterangan,Nominal\r\n", http('GET', "$api?action=export")['body']);
});
uji('halaman status backend tampil tanpa login dan tanpa angka keuangan', function () use ($base, $tanpaToken) {
    $r = http('GET', "$base/index.php", null, $tanpaToken);
    sama(200, $r['status']);
    benar(str_contains($r['body'], 'Status: aktif'), 'isi halaman tidak sesuai');
    benar(!str_contains($r['body'], 'Rp '), 'angka keuangan tampil di halaman publik');
});
uji('halaman status menampilkan path endpoint yang benar', function () use ($base) {
    $r = http('GET', "$base/index.php");
    benar(str_contains($r['body'], 'GET /api.php'), 'path endpoint salah');
    benar(!str_contains($r['body'], '/backend/api.php'), 'masih menampilkan /backend/api.php');
});
uji('error 500 generik dengan kode referensi yang ada di log', function () use ($api, $dataFile, $logFile) {
    file_put_contents($dataFile, '{rusak');
    $r = http('GET', $api);
    sama(500, $r['status']);
    sama('Terjadi kesalahan pada server.', $r['json']['message']);
    benar(str_contains((string) file_get_contents($logFile), $r['json']['ref']), 'ref tidak ada di log');
    @unlink($dataFile);
});

proc_terminate($server);
hapusFolder($tmp);

$total = $lulus + $gagal;
echo "\n" . ($gagal === 0 ? "ALL PASSED: $lulus/$total test lulus" : "FAILED: $gagal dari $total test gagal") . "\n";

exit($gagal === 0 ? 0 : 1);
