<?php
// Point d'entrée commun : config + session sécurisée + connexion BDD + layout.
require_once __DIR__ . '/securite.php';
session_demarrage();
require_once __DIR__ . '/connexion.php';
require_once __DIR__ . '/includes/layout.php';

function formations_actives(PDO $pdo): array {
    try { return $pdo->query("SELECT * FROM formations WHERE actif = 1 ORDER BY discipline, titre")->fetchAll(); }
    catch (Throwable) { return []; }
}
/** Notification générique par utilisateur (cloche, tous les espaces). */
function notifier_user(PDO $pdo, int $idUser, string $message, string $lien = ''): void {
    try {
        $pdo->prepare("INSERT INTO notifications_utilisateur (id_utilisateur, message, lien) VALUES (?,?,?)")
            ->execute([$idUser, $message, $lien ?: null]);
    } catch (Throwable) { /* table pas encore migrée : ne jamais casser le métier */ }
}
function notifier_admins(PDO $pdo, string $message, string $lien = ''): void {
    try {
        foreach ($pdo->query("SELECT id FROM utilisateurs WHERE role='admin' AND actif=1")->fetchAll() as $a)
            notifier_user($pdo, (int)$a['id'], $message, $lien);
    } catch (Throwable) {}
}
function notifier_profs_formation(PDO $pdo, ?int $formationId, string $message, string $lien = ''): void {
    if (!$formationId) return;
    try {
        $s = $pdo->prepare("SELECT DISTINCT c.id_professeur FROM cours c WHERE c.formation_id=?"); $s->execute([$formationId]);
        foreach ($s->fetchAll() as $p) notifier_user($pdo, (int)$p['id_professeur'], $message, $lien);
    } catch (Throwable) {}
}
function notifier(PDO $pdo, int $idEleve, string $message, ?int $idNote = null): void {
    $pdo->prepare("INSERT INTO notifications (message, id_eleve, id_note) VALUES (?,?,?)")
        ->execute([$message, $idEleve, $idNote]);
    notifier_user($pdo, $idEleve, $message, 'dashboard_eleve.php');
}
function nb_notifs_non_lues(PDO $pdo, int $idUser): int {
    try {
        $s = $pdo->prepare("SELECT COUNT(*) FROM notifications_utilisateur WHERE id_utilisateur=? AND lu=0");
        $s->execute([$idUser]); return (int) $s->fetchColumn();
    } catch (Throwable) { return 0; }
}
function statut_paiement_libelle(?string $statut): string {
    return match ($statut) {
        'confirme' => 'Payé — reçu émis',
        'en_attente' => 'En attente de confirmation',
        'refuse' => 'Paiement refusé',
        'echoue' => 'Paiement échoué',
        default => 'En attente de paiement',
    };
}
function statut_inscription_libelle(?string $statut, ?string $statutPaiement): string {
    if ($statut === 'confirmee') return 'Confirmée — accès complet';
    if ($statut === 'annulee') return 'Annulée';
    return match ($statutPaiement) {
        'en_attente' => 'En attente de confirmation du paiement',
        'refuse' => 'Paiement refusé — à régulariser',
        default => 'En attente de paiement',
    };
}
/**
 * Conflit de séance : chevauchement horaire interdit si même professeur,
 * ou même formation sur le même site (même cours deux fois à la même heure/site).
 * $exceptId exclut une séance (édition).
 */
function seance_en_conflit(PDO $pdo, int $idProf, ?int $formationId, string $site, int $debutTs, int $dureeMin, int $exceptId = 0): ?string {
    $finTs = $debutTs + $dureeMin * 60;
    $rows = $pdo->query("SELECT * FROM emplois_du_temps WHERE id_planning != " . (int) $exceptId)->fetchAll();
    foreach ($rows as $r) {
        $d = strtotime($r['date_heure']); $f = $d + ((int)($r['duree_minutes'] ?? 60)) * 60;
        if ($d >= $finTs || $debutTs >= $f) continue; // pas de chevauchement
        if ((int) $r['id_professeur'] === $idProf)
            return 'Vous avez déjà une séance à ce créneau (' . $r['site_de_formation'] . ', ' . date('H:i', $d) . '). Un professeur ne peut pas être à deux endroits à la fois.';
        if ($r['site_de_formation'] === $site && $formationId && (int) ($r['formation_id'] ?? 0) === $formationId)
            return 'Cette formation a déjà une séance sur ' . $site . ' à ce créneau. Même cours, même heure, même site : impossible.';
    }
    return null;
}
function flash(string $type, string $msg): void { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }
function flash_recuperer(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
