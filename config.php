<?php
// Configuration par variables d'environnement (.env à la racine en dev,
// variables réelles du serveur en production). Aucun secret dans le code.
(function () {
    $fichier = __DIR__ . '/.env';
    if (!is_file($fichier)) return;
    foreach (file($fichier, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $ligne) {
        $ligne = trim($ligne);
        if ($ligne === '' || str_starts_with($ligne, '#') || !str_contains($ligne, '=')) continue;
        [$k, $v] = array_map('trim', explode('=', $ligne, 2));
        if (strlen($v) >= 2 && (($v[0] === '"' && $v[-1] === '"') || ($v[0] === "'" && $v[-1] === "'"))) {
            $v = substr($v, 1, -1);
        }
        if (getenv($k) === false) putenv("$k=$v");
        $_ENV[$k] = $v;
    }
})();

date_default_timezone_set('Africa/Porto-Novo');

function env(string $cle, string $defaut = ''): string {
    $v = getenv($cle);
    if ($v === false || $v === '') $v = $_ENV[$cle] ?? '';
    return $v !== '' ? (string) $v : $defaut;
}
function app_env(): string { return env('APP_ENV', 'production'); }
function app_url(): string {
    $u = rtrim(env('APP_URL'), '/');
    if ($u !== '') return $u;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}
function whatsapp_url(): string {
    $n = preg_replace('/\D/', '', env('WHATSAPP_NUMBER'));
    return $n ? 'https://wa.me/' . $n : '';
}
/** Numéro Mobile Money de l'école, affiché aux élèves sur la page de paiement. */
function mobile_money_number(): string {
    return env('MOBILE_MONEY_NUMBER', '+229 01 XX XX XX XX');
}
function mobile_money_tel_url(): string {
    $n = preg_replace('/[^0-9+]/', '', mobile_money_number());
    return $n !== '' ? 'tel:' . $n : '';
}
