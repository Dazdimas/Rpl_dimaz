<?php
require __DIR__ . '/config.php';

function kirim(array $body, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

function tolak(string $alasan, string $pesan, int $status): void
{
    catatLog('WARNING', 'permintaan.ditolak', ['alasan' => $alasan, 'status' => $status]);
    kirim(['success' => false, 'message' => $pesan], $status);
}

function kirimSemua(array $db, string $message = ''): void
{
    kirim([
        'success' => true,
        'message' => $message,
        'data' => $db['transactions'],
        'kategori' => KATEGORI,
        'budget_bulanan' => (int) ($db['budget_bulanan'] ?? 0),
        'summary' => buatRingkasan($db['transactions']),
        'penyimpanan_sementara' => penyimpananSementara(),
    ]);
}

/**
 * ID baru selalu lebih besar dari ID mana pun yang pernah dipakai, termasuk yang sudah dihapus.
 * Tanpa ini, menghapus transaksi terbaru lalu menambah transaksi lain memakai ulang ID-nya,
 * sehingga tab lain yang masih menampilkan transaksi lama bisa mengedit/menghapus transaksi yang salah.
 */
function idBaru(array $db): int
{
    $ids = array_column($db['transactions'], 'id');

    return max($ids ? max($ids) : 0, (int) ($db['id_terakhir'] ?? 0)) + 1;
}

function bacaInput(): array
{
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > BODY_MAKS_BYTE) {
        tolak('body_terlalu_besar', 'Ukuran data terlalu besar.', 413);
    }

    // Hanya JSON: text/plain dan form bisa dikirim situs lain tanpa preflight CORS.
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        tolak('content_type', 'Content-Type harus application/json.', 415);
    }

    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        tolak('json_tidak_valid', 'Format JSON tidak valid.', 400);
    }

    return $input;
}

function validasiAtauTolak(callable $validasi, array $input): mixed
{
    try {
        return $validasi($input);
    } catch (ValidasiGagal $e) {
        tolak('validasi', $e->getMessage(), 400);
    }
}

function cariIndex(array $transactions, int $id): int
{
    if ($id < 1) {
        tolak('id_tidak_valid', 'Parameter id wajib berupa bilangan bulat positif.', 400);
    }

    foreach ($transactions as $index => $item) {
        if ((int) $item['id'] === $id) {
            return $index;
        }
    }

    kirim(['success' => false, 'message' => 'Transaksi tidak ditemukan.'], 404);
}

header('Content-Type: application/json; charset=utf-8');
pasangHeaderKeamanan("default-src 'none'; frame-ancestors 'none'");
pasangPenangananError(static function (string $ref): void {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan pada server.', 'ref' => $ref]);
});

$method = $_SERVER['REQUEST_METHOD'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

// CORS berupa daftar izin. Permintaan dari origin lain ditolak di server, bukan hanya oleh browser.
header('Vary: Origin');
if ($origin !== '') {
    if (!in_array($origin, originDiizinkan(), true)) {
        tolak('origin_tidak_diizinkan', 'Origin tidak diizinkan.', 403);
    }

    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$kunci = kunciData();
$db = bacaData();
$action = $_GET['action'] ?? '';
$id = validasiBilangan($_GET['id'] ?? null, 1, PHP_INT_MAX) ?? 0;

// GET api.php?action=export[&cari=&jenis=&kategori=&dari=&sampai=] -> unduh riwayat transaksi (.csv)
if (($method === 'GET' || $method === 'HEAD') && $action === 'export') {
    $filter = validasiAtauTolak('validasiFilter', $_GET);
    $baris = filterTransaksi($db['transactions'], $filter);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="riwayat-transaksi-' . date('Y-m-d') . '.csv"');
    header('Access-Control-Expose-Headers: Content-Disposition');
    catatLog('INFO', 'transaksi.diekspor', ['jumlah' => count($baris)]);
    echo buatCsv($baris);
    exit;
}

// HEAD dipakai uptime monitor/health check; jawab seperti GET (body dibuang oleh server).
if ($method === 'GET' || $method === 'HEAD') {
    kirimSemua($db);
}

// POST api.php?action=budget  -> simpan batas anggaran bulanan
if ($method === 'POST' && $action === 'budget') {
    $db['budget_bulanan'] = validasiAtauTolak('validasiBudget', bacaInput());
    simpanData($db);
    catatLog('INFO', 'budget.diubah', ['budget_bulanan' => $db['budget_bulanan']]);
    kirimSemua($db, 'Batas anggaran berhasil disimpan.');
}

// action lain tidak dikenal: tolak, jangan diam-diam diperlakukan sebagai tambah transaksi.
if ($method === 'POST' && $action !== '') {
    tolak('action_tidak_dikenal', 'Parameter action tidak dikenal.', 400);
}

// POST api.php  -> tambah transaksi
if ($method === 'POST') {
    $newItem = ['id' => idBaru($db)] + validasiAtauTolak('validasiTransaksi', bacaInput());
    $db['id_terakhir'] = $newItem['id'];

    $db['transactions'][] = $newItem;
    simpanData($db);
    catatLog('INFO', 'transaksi.ditambah', ['id' => $newItem['id'], 'jenis' => $newItem['jenis'], 'kategori' => $newItem['kategori']]);
    kirimSemua($db, 'Transaksi berhasil ditambahkan.');
}

// PUT api.php?id=1  -> ubah transaksi
if ($method === 'PUT') {
    $index = cariIndex($db['transactions'], $id);

    $db['transactions'][$index] = ['id' => $id] + validasiAtauTolak('validasiTransaksi', bacaInput());
    simpanData($db);
    catatLog('INFO', 'transaksi.diubah', ['id' => $id]);
    kirimSemua($db, 'Transaksi berhasil diperbarui.');
}

// DELETE api.php?id=1  -> hapus transaksi
if ($method === 'DELETE') {
    $index = cariIndex($db['transactions'], $id);

    array_splice($db['transactions'], $index, 1);
    simpanData($db);
    catatLog('INFO', 'transaksi.dihapus', ['id' => $id]);
    kirimSemua($db, 'Transaksi berhasil dihapus.');
}

header('Allow: GET, HEAD, POST, PUT, DELETE, OPTIONS');
kirim(['success' => false, 'message' => 'Metode tidak diizinkan.'], 405);
