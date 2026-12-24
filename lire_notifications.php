<?php
// Marque les notifications de l'utilisateur connecté comme lues (cloche + page notifications).
require_once __DIR__ . '/bootstrap.php';
session_securiser();
if (empty($_SESSION['id'])) { header('Location: login.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $uid = (int) $_SESSION['id'];
    if (($_POST['mode'] ?? 'tout') === 'un' && ($id = (int) ($_POST['id_notification'] ?? 0)) > 0) {
        $pdo->prepare("UPDATE notifications_utilisateur SET lu=1 WHERE id=? AND id_utilisateur=?")->execute([$id, $uid]);
    } else {
        $pdo->prepare("UPDATE notifications_utilisateur SET lu=1 WHERE id_utilisateur=? AND lu=0")->execute([$uid]);
        if (($_SESSION['role'] ?? '') === 'eleve') {
            try { $pdo->prepare("UPDATE notifications SET lu=1 WHERE id_eleve=?")->execute([$uid]); } catch (Throwable) {}
        }
    }
}
$retour = $_POST['retour'] ?? '';
if (!str_starts_with($retour, '/') || str_starts_with($retour, '//') || !preg_match('#^/[a-z0-9_\-]+\.php#i', $retour)) $retour = dashboard_pour_role($_SESSION['role'] ?? 'eleve');
header('Location: ' . $retour); exit;
