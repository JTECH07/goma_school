<?php
// Sauvegarde CLI : base de données + fichier .env (si présent), rotation automatique.
// Usage : php scripts/sauvegarde.php
// Variables : BACKUP_DIR (défaut ../backups), BACKUP_KEEP_DAYS (défaut 30).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI uniquement.\n"); }

$racine = dirname(__DIR__);
require_once $racine . '/config.php';

$horodatage = date('Ymd_His');
$dossier = env('BACKUP_DIR', $racine . '/backups');
if (!str_starts_with($dossier, '/')) $dossier = $racine . '/' . $dossier;
if (!is_dir($dossier) && !mkdir($dossier, 0700, true) && !is_dir($dossier)) {
    fwrite(STDERR, "Impossible de créer le dossier de sauvegarde : $dossier\n");
    exit(1);
}
@chmod($dossier, 0700);
$keepDays = max(1, (int) env('BACKUP_KEEP_DAYS', '30'));
$crees = [];

try {
    if (env('DB_DRIVER', 'mysql') === 'sqlite') {
        $chemin = env('DB_SQLITE_PATH', 'data/goma.sqlite');
        if (!str_starts_with($chemin, '/')) $chemin = $racine . '/' . $chemin;
        $pdo = new PDO('sqlite:' . $chemin, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $dest = $dossier . '/goma_school_' . $horodatage . '.sqlite';
        $pdo->exec("VACUUM INTO '" . str_replace("'", "''", $dest) . "'");
        @chmod($dest, 0600);
        $crees[] = $dest;
    } else {
        $dest = $dossier . '/goma_school_' . $horodatage . '.sql';
        $commande = [
            'mysqldump', '--single-transaction', '--quick', '--routines', '--triggers',
            '--host=' . env('DB_HOST', '127.0.0.1'),
            '--port=' . env('DB_PORT', '3306'),
            '--user=' . env('DB_USER', 'goma_app'),
            env('DB_NAME', 'goma_school'),
        ];
        $envProc = getenv();
        if (!is_array($envProc)) $envProc = [];
        $envProc['MYSQL_PWD'] = env('DB_PASS');
        $proc = proc_open($commande, [1 => ['file', $dest, 'w'], 2 => ['pipe', 'w']], $pipes, null, $envProc);
        if (!is_resource($proc)) throw new RuntimeException('Impossible de lancer mysqldump.');
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0 || filesize($dest) === 0) {
            @unlink($dest);
            throw new RuntimeException("mysqldump a échoué (code $code) : " . trim((string) $err));
        }
        @chmod($dest, 0600);
        $crees[] = $dest;
    }
    $envFile = $racine . '/.env';
    if (is_file($envFile)) {
        $destEnv = $dossier . '/env_' . $horodatage . '.bak';
        if (!copy($envFile, $destEnv)) throw new RuntimeException('Copie de .env impossible.');
        @chmod($destEnv, 0600);
        $crees[] = $destEnv;
    }
} catch (Throwable $ex) {
    fwrite(STDERR, 'Sauvegarde échouée : ' . $ex->getMessage() . "\n");
    exit(1);
}

$limite = time() - $keepDays * 86400;
$supprimes = 0;
foreach (glob($dossier . '/*') ?: [] as $fichier) {
    if (!is_file($fichier)) continue;
    $nom = basename($fichier);
    if ((str_starts_with($nom, 'goma_school_') || str_starts_with($nom, 'env_')) && filemtime($fichier) < $limite) {
        if (@unlink($fichier)) $supprimes++;
    }
}
foreach ($crees as $f) echo "Créé : $f\n";
echo "Rotation : $supprimes ancienne(s) sauvegarde(s) supprimée(s) (rétention {$keepDays} jours).\n";
