<?php
require __DIR__ . '/config.php';
header('Content-Type: text/html; charset=utf-8');
pasangHeaderKeamanan("default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'");
pasangPenangananError(static function (string $ref): void {
    http_response_code(500);
    echo 'Terjadi kesalahan pada server. Kode referensi: ' . $ref;
});

// Halaman ini terbuka untuk umum, jadi hanya berisi status dan daftar endpoint, tanpa angka keuangan.
// Di Vercel API ada di /api.php; secara lokal (php -S -t backend) juga /api.php,
// sedangkan lewat XAMPP (htdocs/keuangan_RPL) ada di /backend/api.php.
$dasar = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$endpoint = (getenv('VERCEL') !== false || $dasar === '/api' ? '' : $dasar) . '/api.php';
$e = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API Keuangan</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            margin: 0;
            padding: 32px;
            color: #1f2937;
        }
        .container {
            max-width: 900px;
            margin: auto;
            background: white;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.06);
        }
        h1 {
            margin-bottom: 8px;
        }
        code {
            display: block;
            background: #111827;
            color: #e5e7eb;
            padding: 12px;
            border-radius: 8px;
            overflow: auto;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Backend Keuangan PHP</h1>
        <p>Status: aktif. Data transaksi hanya bisa dibuka setelah login.</p>

        <h3>Endpoint utama</h3>
        <code>POST <?= $e($endpoint); ?>?action=register</code>
        <code>POST <?= $e($endpoint); ?>?action=login</code>
        <code>POST <?= $e($endpoint); ?>?action=logout</code>
        <code>GET <?= $e($endpoint); ?>?action=me</code>
        <code>GET <?= $e($endpoint); ?></code>
        <code>POST <?= $e($endpoint); ?></code>
        <code>PUT <?= $e($endpoint); ?>?id={id}</code>
        <code>DELETE <?= $e($endpoint); ?>?id={id}</code>
        <code>POST <?= $e($endpoint); ?>?action=budget</code>
        <code>GET <?= $e($endpoint); ?>?action=export</code>

        <p>Selain register dan login, semua endpoint wajib memakai header <strong>Authorization: Bearer &lt;token&gt;</strong>.</p>
    </div>
</body>
</html>
