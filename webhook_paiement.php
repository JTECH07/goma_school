<?php
// Webhook passerelle Mobile Money (FedaPay/MTN/Moov/...).
// Deux modes d'authentification :
//  1) Statique : en-tête X-Webhook-Secret = WEBHOOK_SECRET.
//  2) Signé (recommandé) : X-Webhook-Timestamp + X-Webhook-Signature = HMAC-SHA256(timestamp + "." + corps brut),
//     tolérance de 5 minutes. En-tête accepté avec ou sans préfixe "sha256=".
// Corps JSON attendu : {"reference":"GS-...","statut":"confirme","montant":15000}.
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
$repondre = static function (int $code, array $data): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};

$secret = env('WEBHOOK_SECRET');
$brut = (string) file_get_contents('php://input');
$signature = (string) ($_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '');
$horodatage = (string) ($_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '');
$authOk = false;
if ($secret !== '') {
    if ($signature !== '') {
        if ($horodatage !== '' && ctype_digit($horodatage) && abs(time() - (int) $horodatage) <= 300) {
            $attendu = hash_hmac('sha256', $horodatage . '.' . $brut, $secret);
            $recu = preg_replace('/^sha256=/i', '', $signature) ?? '';
            $authOk = hash_equals($attendu, strtolower($recu));
        }
    } else {
        $authOk = hash_equals($secret, (string) ($_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? ''));
    }
}
if (!$authOk) {
    journaliser('Webhook paiement refusé : authentification invalide/expirée', 'WARN', 'securite');
    $repondre(401, ['erreur' => 'non autorisé']);
}

$body = json_decode($brut, true);
if (!is_array($body)) $repondre(422, ['erreur' => 'JSON invalide']);
$ref = trim((string) ($body['reference'] ?? ''));
if ($ref === '' || ($body['statut'] ?? '') !== 'confirme') {
    journaliser('Webhook paiement : requête invalide (référence ou statut manquant)', 'WARN', 'paiement');
    $repondre(422, ['erreur' => 'requête invalide']);
}
$st = $pdo->prepare("SELECT * FROM paiements WHERE reference = ?");
$st->execute([$ref]);
$p = $st->fetch();
if (!$p) $repondre(404, ['erreur' => 'référence inconnue']);
if (($p['mode_paiement'] ?? '') !== 'mobile_money') {
    journaliser("Webhook paiement : tentative de confirmation d'un paiement non Mobile Money (#{$p['id_paiement']})", 'WARN', 'paiement');
    $repondre(422, ['erreur' => 'ce paiement ne relève pas du Mobile Money']);
}
if (array_key_exists('montant', $body) && abs((float) $body['montant'] - (float) $p['montant']) > 0.01) {
    journaliser("Webhook paiement : montant incohérent pour {$ref} (reçu {$body['montant']}, attendu {$p['montant']})", 'WARN', 'paiement');
    $repondre(422, ['erreur' => 'montant incohérent']);
}
try {
    $res = confirmer_paiement($pdo, (int) $p['id_paiement'], 'webhook');
    if ($res['deja_confirme']) {
        $repondre(200, ['statut' => 'déjà confirmé', 'recu' => $res['numero_recu']]);
    }
    $repondre(200, ['statut' => 'confirmé', 'recu' => $res['numero_recu']]);
} catch (RuntimeException $ex) {
    journaliser("Webhook paiement refusé pour $ref : " . $ex->getMessage(), 'WARN', 'paiement');
    $repondre(409, ['erreur' => $ex->getMessage()]);
} catch (Throwable $ex) {
    error_log('[GOMA] Webhook paiement : ' . $ex->getMessage());
    $repondre(500, ['erreur' => 'erreur interne']);
}
