<?php
// Webhook passerelle (à brancher sur FedaPay/MTN/Moov quand les clés sont fournies).
// Activation : définir WEBHOOK_SECRET et envoyer {reference, statut:"confirme"} avec l'en-tête X-Webhook-Secret.
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json');
$secret = env('WEBHOOK_SECRET');
if ($secret === '' || !hash_equals($secret, $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? '')) {
    http_response_code(401); echo json_encode(['erreur' => 'non autorisé']); exit;
}
$body = json_decode(file_get_contents('php://input'), true) ?: [];
$ref = trim($body['reference'] ?? '');
if ($ref === '' || ($body['statut'] ?? '') !== 'confirme') { http_response_code(422); echo json_encode(['erreur' => 'requête invalide']); exit; }
$st = $pdo->prepare("SELECT * FROM paiements WHERE reference = ?"); $st->execute([$ref]);
$p = $st->fetch();
if (!$p) { http_response_code(404); echo json_encode(['erreur' => 'référence inconnue']); exit; }
if ($p['statut'] === 'confirme') { echo json_encode(['statut' => 'déjà confirmé']); exit; } // idempotent
$pdo->beginTransaction();
try {
    $pdo->prepare("UPDATE paiements SET statut='confirme' WHERE id_paiement=?")->execute([$p['id_paiement']]);
    $numero = generer_numero_recu((int) $p['id_paiement']);
    $pdo->prepare("INSERT INTO recus (numero_recu, id_paiement) VALUES (?,?)")->execute([$numero, $p['id_paiement']]);
    $pdo->prepare("UPDATE inscriptions SET statut='confirmee' WHERE id_inscription=?")->execute([$p['id_inscription']]);
    $pdo->commit();
    notifier($pdo, (int) $p['id_eleve'], "Paiement confirmé Reçu $numero émis. Merci !");
    journaliser("Webhook: paiement confirmé ref=$ref reçu=$numero");
    echo json_encode(['statut' => 'confirmé', 'recu' => $numero]);
} catch (Throwable $e) {
    $pdo->rollBack(); error_log($e->getMessage());
    http_response_code(500); echo json_encode(['erreur' => 'erreur interne']);
}
