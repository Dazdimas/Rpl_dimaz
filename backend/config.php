<?php
const KATEGORI = ['Makanan', 'Transportasi', 'Tagihan', 'Hiburan', 'Gaji', 'Lain-lain'];
const NOMINAL_MAKS = 999999999999;
const KETERANGAN_MAKS = 255;
const BODY_MAKS_BYTE = 16384;
const USERNAME_POLA = '/^[A-Za-z0-9_.-]{3,30}\z/';
const PASSWORD_MIN = 8;
// bcrypt hanya memakai 72 byte pertama; lebih dari itu ditolak, bukan dipotong diam-diam.
const PASSWORD_MAKS_BYTE = 72;
const SESI_DETIK = 7 * 24 * 60 * 60;
const ORIGIN_BAWAAN = 'http://localhost:8080,http://127.0.0.1:8080';

// Data disimpan di luar web root (backend/) agar tidak bisa diunduh lewat URL.
// Di Vercel (env VERCEL=1) filesystem read-only kecuali /tmp, dan /tmp tidak permanen.
define('STORAGE_DIR', getenv('VERCEL')
    ? sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'keuangan'
    : dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage');
define('DATA_FILE', getenv('KEUANGAN_DATA_FILE') ?: STORAGE_DIR . DIRECTORY_SEPARATOR . 'data.json');
// Akun & sesi berada di folder yang sama dengan data transaksi.
define('USERS_FILE', dirname(DATA_FILE) . DIRECTORY_SEPARATOR . 'users.json');
define('LOG_FILE', getenv('KEUANGAN_LOG_FILE') ?: STORAGE_DIR . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'app.log');

/** Di Vercel data disimpan di /tmp per instance dan bisa hilang kapan saja. */
function penyimpananSementara(): bool
{
    return getenv('VERCEL') !== false && getenv('KEUANGAN_DATA_FILE') === false;
}

class ValidasiGagal extends RuntimeException
{
}

function originDiizinkan(): array
{
    $daftar = getenv('KEUANGAN_ALLOWED_ORIGINS') ?: ORIGIN_BAWAAN;

    return array_values(array_filter(array_map('trim', explode(',', $daftar))));
}

function pasangHeaderKeamanan(string $csp): void
{
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: $csp");
}

/** Error tidak pernah dikirim ke klien; rinciannya masuk log dan klien menerima kode referensi. */
function pasangPenangananError(callable $kirimError): void
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');

    set_error_handler(static function (int $level, string $pesan, string $file, int $baris): bool {
        if (!(error_reporting() & $level)) {
            return false;
        }

        throw new ErrorException($pesan, 0, $level, $file, $baris);
    });

    set_exception_handler(static function (Throwable $e) use ($kirimError): void {
        $ref = bin2hex(random_bytes(4));
        catatLog('ERROR', 'error.tidak_tertangani', [
            'ref' => $ref,
            'jenis' => get_class($e),
            'pesan' => $e->getMessage(),
            'lokasi' => basename($e->getFile()) . ':' . $e->getLine(),
        ]);
        $kirimError($ref);
    });
}

/** Membersihkan konteks log: rahasia dihapus, data keuangan disamarkan, path & email dibuang. */
function sanitasiLog(array $konteks): array
{
    $hasil = [];

    foreach ($konteks as $kunci => $nilai) {
        if (preg_match('/pass|pwd|secret|token|api[-_]?key|authorization|cookie|session|credential/i', (string) $kunci)) {
            $hasil[$kunci] = '[REDACTED]';
        } elseif (preg_match('/nominal|keterangan|saldo|budget|pemasukan|pengeluaran/i', (string) $kunci)) {
            $hasil[$kunci] = '[MASKED]';
        } elseif (is_array($nilai)) {
            $hasil[$kunci] = sanitasiLog($nilai);
        } elseif (is_string($nilai)) {
            $hasil[$kunci] = sanitasiTeksLog($nilai);
        } else {
            $hasil[$kunci] = $nilai;
        }
    }

    return $hasil;
}

function sanitasiTeksLog(string $teks): string
{
    $teks = str_replace([dirname(__DIR__), str_replace('\\', '/', dirname(__DIR__))], '<app>', $teks);
    $teks = preg_replace('~[A-Za-z]:[\\\\/][^\s"\']+|(?:/home|/Users|/var/www)/[^\s"\']+~', '<path>', $teks) ?? '';
    $teks = preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[EMAIL]', $teks) ?? '';
    $teks = preg_replace('/\b(bearer|password|passwd|pwd|token|secret|api[-_]?key)\b\s*[=:]?\s*\S+/i', '$1=[REDACTED]', $teks) ?? '';

    return mb_substr(mb_scrub($teks, 'UTF-8'), 0, 200, 'UTF-8');
}

/** Satu event = satu baris JSON, sehingga input berisi baris baru tidak bisa memalsukan log. */
function catatLog(string $level, string $event, array $konteks = []): void
{
    $folder = dirname(LOG_FILE);
    if (!is_dir($folder)) {
        @mkdir($folder, 0750, true);
    }

    $baris = json_encode([
        'waktu' => date('c'),
        'level' => $level,
        'event' => $event,
        'metode' => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
        'path' => parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '',
    ] + sanitasiLog($konteks), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    // Kegagalan menulis log tidak boleh menggagalkan permintaan pengguna.
    @file_put_contents(LOG_FILE, $baris . PHP_EOL, FILE_APPEND | LOCK_EX);

    // Di Vercel, /tmp tidak bisa dibuka developer; stderr masuk ke Runtime Logs dashboard.
    if (getenv('VERCEL') !== false && getenv('KEUANGAN_LOG_FILE') === false) {
        @file_put_contents('php://stderr', $baris . PHP_EOL);
    }
}

/** Kondisi awal pengguna baru: benar-benar kosong, pengguna mengisi datanya sendiri. */
function dataAwal(): array
{
    return [
        'budget_bulanan' => 0,
        'transactions' => [],
    ];
}

function siapkanFolderData(): void
{
    $folder = dirname(DATA_FILE);

    if (!is_dir($folder) && !mkdir($folder, 0750, true) && !is_dir($folder)) {
        throw new RuntimeException('Tidak bisa membuat folder data.');
    }
}

/** Mengunci data selama satu request agar baca-ubah-tulis tidak saling menimpa. */
function kunciData()
{
    siapkanFolderData();
    $kunci = fopen(DATA_FILE . '.lock', 'c');

    if ($kunci === false || !flock($kunci, LOCK_EX)) {
        throw new RuntimeException('Tidak bisa mengunci file data.');
    }

    return $kunci;
}

/** Memindahkan data lama dari web root ke storage/ sekali saja. */
function pindahkanDataLama(): void
{
    $lama = __DIR__ . DIRECTORY_SEPARATOR . 'data.json';

    if (getenv('KEUANGAN_DATA_FILE') === false && is_file($lama) && !file_exists(DATA_FILE) && rename($lama, DATA_FILE)) {
        catatLog('INFO', 'data.dipindahkan', ['ke' => 'storage/data.json']);
    }
}

/** File data milik satu pengguna. ID selalu 16 karakter heksadesimal, jadi tidak bisa menjadi path lain. */
function fileDataUser(string $userId): string
{
    if (!preg_match('/^[a-f0-9]{16}\z/', $userId)) {
        throw new RuntimeException('ID pengguna tidak valid.');
    }

    return dirname(DATA_FILE) . DIRECTORY_SEPARATOR . "data-$userId.json";
}

/** Data dari versi tanpa login (satu file bersama) diserahkan ke akun pertama yang didaftarkan. */
function wariskanDataLama(string $userId): void
{
    pindahkanDataLama();

    if (is_file(DATA_FILE) && !file_exists(fileDataUser($userId)) && rename(DATA_FILE, fileDataUser($userId))) {
        catatLog('INFO', 'data.diwariskan', ['user_id' => $userId]);
    }
}

function bacaData(string $file = DATA_FILE): array
{
    siapkanFolderData();

    if (!file_exists($file)) {
        simpanData(dataAwal(), $file);
    }

    $data = json_decode((string) file_get_contents($file), true);

    // File rusak dilaporkan sebagai error, bukan diganti data contoh yang lalu menimpa data asli.
    if (!is_array($data) || !is_array($data['transactions'] ?? null)) {
        throw new RuntimeException('File data rusak atau tidak bisa dibaca.');
    }

    return $data;
}

/** Tulis ke file sementara lalu rename, sehingga kegagalan tidak meninggalkan file data kosong. */
function simpanData(array $data, string $file = DATA_FILE): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $sementara = tempnam(dirname($file), 'data');

    if ($sementara === false || file_put_contents($sementara, $json) !== strlen($json) || !rename($sementara, $file)) {
        if ($sementara !== false && file_exists($sementara)) {
            unlink($sementara);
        }

        throw new RuntimeException('Gagal menyimpan file data.');
    }
}

// ---------------------------------------------------------------- Akun & sesi

/** Isi users.json: ['users' => [...], 'sessions' => [hash token => ...]]. */
function bacaAkun(): array
{
    siapkanFolderData();

    if (!file_exists(USERS_FILE)) {
        return ['users' => [], 'sessions' => []];
    }

    $akun = json_decode((string) file_get_contents(USERS_FILE), true);
    if (!is_array($akun) || !is_array($akun['users'] ?? null) || !is_array($akun['sessions'] ?? null)) {
        throw new RuntimeException('File akun rusak atau tidak bisa dibaca.');
    }

    return $akun;
}

function simpanAkun(array $akun): void
{
    simpanData($akun, USERS_FILE);
}

function validasiRegistrasi(array $input): array
{
    $username = $input['username'] ?? null;
    $username = is_string($username) ? trim($username) : '';
    if (!preg_match(USERNAME_POLA, $username)) {
        throw new ValidasiGagal('Username harus 3-30 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.');
    }

    $password = $input['password'] ?? null;
    if (!is_string($password) || !mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < PASSWORD_MIN) {
        throw new ValidasiGagal('Password minimal ' . PASSWORD_MIN . ' karakter.');
    }
    if (strlen($password) > PASSWORD_MAKS_BYTE) {
        throw new ValidasiGagal('Password terlalu panjang (maksimal ' . PASSWORD_MAKS_BYTE . ' byte).');
    }
    if (preg_match('/[\x00-\x1F\x7F]/', $password)) {
        throw new ValidasiGagal('Password tidak boleh berisi karakter kontrol.');
    }

    return ['username' => $username, 'password' => $password];
}

function validasiLogin(array $input): array
{
    $username = $input['username'] ?? null;
    $password = $input['password'] ?? null;
    if (!is_string($username) || !is_string($password) || trim($username) === '' || $password === '') {
        throw new ValidasiGagal('Username dan password wajib diisi.');
    }

    return ['username' => trim($username), 'password' => $password];
}

/** Username tidak membedakan huruf besar/kecil: "Budi" dan "budi" adalah akun yang sama. */
function cariAkun(array $akun, string $username): ?array
{
    foreach ($akun['users'] as $user) {
        if (strcasecmp($user['username'], $username) === 0) {
            return $user;
        }
    }

    return null;
}

/** ID acak, bukan urutan: file data milik akun lama tidak bisa jatuh ke akun baru. */
function buatAkun(string $username, string $password): array
{
    return [
        'id' => bin2hex(random_bytes(8)),
        'username' => $username,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'dibuat' => date('c'),
    ];
}

function periksaLogin(array $akun, string $username, string $password): ?array
{
    $user = cariAkun($akun, $username);
    if ($user === null) {
        // Waktu respons disamakan agar tidak membocorkan username mana yang terdaftar.
        password_hash('akun-tidak-ada', PASSWORD_DEFAULT);

        return null;
    }

    return password_verify($password, $user['password_hash']) ? $user : null;
}

/** Yang disimpan hanya hash token, sehingga isi users.json tidak bisa dipakai untuk masuk. */
function buatSesi(array $akun, string $userId, int $kini): array
{
    $token = bin2hex(random_bytes(32));
    $akun['sessions'] = array_filter($akun['sessions'], static fn(array $sesi): bool => $sesi['kedaluwarsa'] > $kini);
    $akun['sessions'][hash('sha256', $token)] = ['user_id' => $userId, 'kedaluwarsa' => $kini + SESI_DETIK];

    return [$akun, $token];
}

function hapusSesi(array $akun, string $token): array
{
    unset($akun['sessions'][hash('sha256', $token)]);

    return $akun;
}

function tokenBearer(string $header): ?string
{
    return preg_match('/^Bearer +([a-f0-9]{64})\z/i', trim($header), $cocok) ? strtolower($cocok[1]) : null;
}

function userDariToken(array $akun, ?string $token, int $kini): ?array
{
    $sesi = $token === null ? null : ($akun['sessions'][hash('sha256', $token)] ?? null);
    if ($sesi === null || $sesi['kedaluwarsa'] <= $kini) {
        return null;
    }

    foreach ($akun['users'] as $user) {
        if ($user['id'] === $sesi['user_id']) {
            return $user;
        }
    }

    return null;
}

/** Bilangan bulat dalam rentang; menolak "12abc", "1e30", 1.5, true, dan array. */
function validasiBilangan(mixed $nilai, int $min, int $maks): ?int
{
    if (!is_int($nilai) && !is_string($nilai)) {
        return null;
    }

    $hasil = filter_var($nilai, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $maks]]);

    return $hasil === false ? null : $hasil;
}

function validasiTransaksi(array $input): array
{
    $tanggal = $input['tanggal'] ?? null;
    if (!is_string($tanggal) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $tanggal, $bagian)
        || !checkdate((int) $bagian[2], (int) $bagian[3], (int) $bagian[1])) {
        throw new ValidasiGagal('Tanggal tidak valid. Gunakan format YYYY-MM-DD.');
    }

    $jenis = $input['jenis'] ?? null;
    if (!in_array($jenis, ['pemasukan', 'pengeluaran'], true)) {
        throw new ValidasiGagal('Jenis transaksi harus pemasukan atau pengeluaran.');
    }

    $kategori = $input['kategori'] ?? null;
    if (!in_array($kategori, KATEGORI, true)) {
        throw new ValidasiGagal('Kategori tidak dikenal.');
    }

    $keterangan = $input['keterangan'] ?? '';
    if (!is_string($keterangan)) {
        throw new ValidasiGagal('Keterangan harus berupa teks.');
    }

    $keterangan = normalisasiKeterangan($keterangan);
    // Pola /u sekaligus menolak byte UTF-8 yang rusak.
    if (!preg_match('/^.{0,' . KETERANGAN_MAKS . '}\z/su', $keterangan)) {
        throw new ValidasiGagal('Keterangan maksimal ' . KETERANGAN_MAKS . ' karakter dan harus UTF-8 valid.');
    }

    $nominal = validasiBilangan($input['nominal'] ?? null, 1, NOMINAL_MAKS);
    if ($nominal === null) {
        throw new ValidasiGagal('Nominal harus bilangan bulat antara 1 dan ' . NOMINAL_MAKS . '.');
    }

    return [
        'tanggal' => $tanggal,
        'jenis' => $jenis,
        'kategori' => $kategori,
        'keterangan' => $keterangan !== '' ? $keterangan : 'Transaksi baru',
        'nominal' => $nominal,
    ];
}

function validasiBudget(array $input): int
{
    $budget = validasiBilangan($input['budget_bulanan'] ?? null, 0, NOMINAL_MAKS);
    if ($budget === null) {
        throw new ValidasiGagal('Batas anggaran harus bilangan bulat antara 0 dan ' . NOMINAL_MAKS . '.');
    }

    return $budget;
}

function hitungSaldoAwal(): int
{
    return 0;
}

function hitungTotal(string $jenis, array $data): int
{
    $total = 0;

    foreach ($data as $item) {
        if ($item['jenis'] === $jenis) {
            $total += (int) $item['nominal'];
        }
    }

    return $total;
}

function hitungSaldo(array $data): int
{
    $saldoAwal = hitungSaldoAwal();
    $totalPemasukan = hitungTotal('pemasukan', $data);
    $totalPengeluaran = hitungTotal('pengeluaran', $data);

    return $saldoAwal + $totalPemasukan - $totalPengeluaran;
}

function buatRingkasan(array $data): array
{
    return [
        'saldo_awal' => hitungSaldoAwal(),
        'total_pemasukan' => hitungTotal('pemasukan', $data),
        'total_pengeluaran' => hitungTotal('pengeluaran', $data),
        'saldo_akhir' => hitungSaldo($data),
    ];
}

/**
 * Karakter kontrol (baris baru, tab, NUL, dll.) di keterangan diganti satu spasi lalu di-trim.
 * Form hanya berupa satu baris, tetapi API bisa dipanggil langsung; tanpa ini baris baru dan
 * byte NUL tersimpan apa adanya dan merusak tampilan tabel serta baris file CSV.
 * UTF-8 rusak dibiarkan agar ditolak oleh validasi panjang/encoding sesudahnya.
 */
function normalisasiKeterangan(string $teks): string
{
    if (!mb_check_encoding($teks, 'UTF-8')) {
        return $teks;
    }

    return trim(preg_replace('/[\x00-\x1F\x7F\x{0080}-\x{009F}\x{2028}\x{2029}]+/u', ' ', $teks) ?? '');
}

const FILTER_CARI_MAKS = 100;

/**
 * Filter riwayat transaksi (dipakai export CSV). Semua kunci opsional; nilai kosong = tidak memfilter.
 *   cari     : potongan teks keterangan, tanpa membedakan huruf besar/kecil
 *   jenis    : pemasukan | pengeluaran
 *   kategori : salah satu KATEGORI
 *   dari, sampai : YYYY-MM-DD (inklusif)
 */
function validasiFilter(array $query): array
{
    $ambil = static function (string $kunci) use ($query): string {
        $nilai = $query[$kunci] ?? '';
        if (!is_string($nilai)) {
            throw new ValidasiGagal("Parameter $kunci harus berupa teks.");
        }

        return trim($nilai);
    };

    $filter = [
        'cari' => $ambil('cari'),
        'jenis' => $ambil('jenis'),
        'kategori' => $ambil('kategori'),
        'dari' => $ambil('dari'),
        'sampai' => $ambil('sampai'),
    ];

    if (!mb_check_encoding($filter['cari'], 'UTF-8') || mb_strlen($filter['cari'], 'UTF-8') > FILTER_CARI_MAKS) {
        throw new ValidasiGagal('Kata kunci pencarian maksimal ' . FILTER_CARI_MAKS . ' karakter dan harus UTF-8 valid.');
    }
    if ($filter['jenis'] !== '' && !in_array($filter['jenis'], ['pemasukan', 'pengeluaran'], true)) {
        throw new ValidasiGagal('Filter jenis harus pemasukan atau pengeluaran.');
    }
    if ($filter['kategori'] !== '' && !in_array($filter['kategori'], KATEGORI, true)) {
        throw new ValidasiGagal('Filter kategori tidak dikenal.');
    }
    foreach (['dari', 'sampai'] as $kunci) {
        $tanggal = $filter[$kunci];
        if ($tanggal !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $tanggal, $b) || !checkdate((int) $b[2], (int) $b[3], (int) $b[1]))) {
            throw new ValidasiGagal("Filter $kunci harus tanggal YYYY-MM-DD.");
        }
    }

    return $filter;
}

/** Transaksi yang cocok dengan filter, urut terbaru dulu (sama seperti tabel di frontend). */
function filterTransaksi(array $data, array $filter): array
{
    $cari = $filter['cari'] ?? '';
    $jenis = $filter['jenis'] ?? '';
    $kategori = $filter['kategori'] ?? '';
    $dari = $filter['dari'] ?? '';
    $sampai = $filter['sampai'] ?? '';

    $hasil = array_values(array_filter($data, static function (array $item) use ($cari, $jenis, $kategori, $dari, $sampai): bool {
        $tanggal = (string) ($item['tanggal'] ?? '');

        return ($cari === '' || mb_stripos((string) ($item['keterangan'] ?? ''), $cari, 0, 'UTF-8') !== false)
            && ($jenis === '' || ($item['jenis'] ?? '') === $jenis)
            && ($kategori === '' || ($item['kategori'] ?? 'Lain-lain') === $kategori)
            && ($dari === '' || strcmp($tanggal, $dari) >= 0)
            && ($sampai === '' || strcmp($tanggal, $sampai) <= 0);
    }));

    usort($hasil, static fn(array $a, array $b): int => strcmp((string) $b['tanggal'], (string) $a['tanggal']) ?: ((int) $b['id'] <=> (int) $a['id']));

    return $hasil;
}

/**
 * Satu sel CSV (RFC 4180): diapit kutip bila perlu, kutip digandakan.
 * Teks yang diawali = + - @ tab atau CR diberi awalan ' agar tidak dijalankan sebagai rumus
 * oleh Excel/Sheets (CSV/formula injection). Angka dibiarkan agar tetap bisa dihitung.
 */
function selCsv(mixed $nilai): string
{
    if (is_int($nilai)) {
        return (string) $nilai;
    }

    $teks = (string) $nilai;
    if ($teks !== '' && str_contains("=+-@\t\r", $teks[0])) {
        $teks = "'" . $teks;
    }
    if (preg_match('/[",\r\n;]/', $teks)) {
        $teks = '"' . str_replace('"', '""', $teks) . '"';
    }

    return $teks;
}

/** Isi file CSV riwayat transaksi: BOM UTF-8 (agar Excel membaca huruf non-ASCII) + header + baris. */
function buatCsv(array $data): string
{
    $baris = [implode(',', ['Tanggal', 'Jenis', 'Kategori', 'Keterangan', 'Nominal'])];

    foreach ($data as $item) {
        $baris[] = implode(',', array_map('selCsv', [
            (string) ($item['tanggal'] ?? ''),
            (string) ($item['jenis'] ?? ''),
            (string) ($item['kategori'] ?? 'Lain-lain'),
            (string) ($item['keterangan'] ?? ''),
            (int) ($item['nominal'] ?? 0),
        ]));
    }

    return "\xEF\xBB\xBF" . implode("\r\n", $baris) . "\r\n";
}
