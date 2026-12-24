<?php
require_once __DIR__ . '/securite.php';
session_demarrage();
$uid = isset($_SESSION['id']) ? (int) $_SESSION['id'] : null;
// Déconnexion via formulaire POST (CSRF) recommandée ; le lien GET avec token reste accepté.
$viaPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || isset($_POST['csrf_token']);
if ($viaPost) {
    $recu = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $recu)) {
        http_response_code(403);
        die('Requête non autorisée (token CSRF).');
    }
}
if ($uid !== null) journaliser('Déconnexion de l\'utilisateur #' . $uid, 'INFO', 'auth');
session_deconnecter();
header('Location: index.php'); exit;
