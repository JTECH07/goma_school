<?php
// Connexion PDO unique : MySQL en production, SQLite en dev local (install.php).
require_once __DIR__ . '/config.php';

try {
    if (env('DB_DRIVER', 'mysql') === 'sqlite') {
        $chemin = env('DB_SQLITE_PATH', 'data/goma.sqlite');
        if (!str_starts_with($chemin, '/')) $chemin = __DIR__ . '/' . $chemin;
        if (!is_dir(dirname($chemin))) mkdir(dirname($chemin), 0775, true);
        $pdo = new PDO('sqlite:' . $chemin, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306'), env('DB_NAME', 'goma_school'));
        $pdo = new PDO($dsn, env('DB_USER', 'goma_app'), env('DB_PASS'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
} catch (Throwable $e) {
    error_log('[GOMA] BDD indisponible : ' . $e->getMessage());
    http_response_code(500);
    die('Service temporairement indisponible. Merci de réessayer plus tard ou de contacter l\'école.');
}
