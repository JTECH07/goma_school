<?php
// Routeur pour le serveur PHP intégré : `php -S 127.0.0.1:8099 -t . router.php`.
// En production, Apache (.htaccess) ou Nginx (voir README) bloquent ces chemins.
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$bloque = preg_match('#(^|/)\.(?!well-known)#i', $path)
    || preg_match('#^/(data|logs|backups|vendor|tests|scripts)(/|$)#i', $path)
    || preg_match('#\.(env|sql|log|md|sqlite|sqlite3|db|bak|old|ini|sh)$#i', $path);
if ($bloque) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Not found\n";
    return true;
}
return false;
