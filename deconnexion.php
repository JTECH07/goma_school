<?php
require_once __DIR__ . '/securite.php';
session_demarrage();
$uid = isset($_SESSION['id']) ? (int) $_SESSION['id'] : null;
// Déconnexion protégée par jeton CSRF : formulaire POST (espace connecté) ou lien GET ?token= (navigation publique).
$recu = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    ? (string) ($_POST['csrf_token'] ?? '')
    : (string) ($_GET['token'] ?? '');
if ($recu === '' || !hash_equals($_SESSION['csrf_token'] ?? '', $recu)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    die('Requête non autorisée (jeton CSRF manquant ou invalide).');
}
if ($uid !== null) journaliser('Déconnexion de l\'utilisateur #' . $uid, 'INFO', 'auth');
session_deconnecter();
header('Location: index.php'); exit;
