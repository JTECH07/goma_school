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
    // Source unique : notifications_utilisateur (cloche + page notifications + espace élève).
    // L'ancienne table notifications n'est plus alimentée pour éviter les doublons.
    notifier_user($pdo, $idEleve, $message, 'dashboard_eleve.php');
}
/** Crée une inscription en attente de paiement (Mobile Money en ligne ou espèces à l'accueil). */
function creer_inscription_eleve(PDO $pdo, int $idEleve, array $formation, string $site, string $mode = 'mobile_money'): int {
    $mode = $mode === 'especes' ? 'especes' : 'mobile_money';
    $pdo->prepare("INSERT INTO inscriptions (date_inscription,domaine_choisi,formation_id,site,prix_snapshot,statut,mode_paiement,id_eleve) VALUES (?,?,?,?,?, 'en_attente_paiement', ?, ?)")
        ->execute([date('Y-m-d'), $formation['discipline'], (int)$formation['id'], $site, (int)$formation['prix'], $mode, $idEleve]);
    return (int) $pdo->lastInsertId();
}
function notifier_nouvelle_inscription(PDO $pdo, int $idEleve, string $nom, array $formation, string $site, string $mode = 'mobile_money'): void {
    if ($mode === 'especes') {
        notifier($pdo, $idEleve, 'Nouvelle inscription : « ' . $formation['titre'] . ' » — paiement en espèces à régler à l\'accueil.');
        notifier_admins($pdo, 'Nouvelle inscription à encaisser à l\'accueil : ' . $nom . ' — ' . $formation['titre'] . ' (' . $site . ')', 'dashboard_admin.php#paiements');
    } else {
        notifier($pdo, $idEleve, 'Nouvelle inscription : « ' . $formation['titre'] . ' » en attente de paiement.');
        notifier_admins($pdo, 'Nouvelle inscription : ' . $nom . ' — ' . $formation['titre'] . ' (' . $site . ')', 'dashboard_admin.php');
    }
    notifier_profs_formation($pdo, (int)$formation['id'], 'Nouvel élève pour votre formation : ' . $nom, 'dashboard_prof.php');
}
/**
 * Encaisse un paiement en espèces à l'accueil : paiement confirmé, reçu émis,
 * inscription confirmée, déclarations Mobile Money en attente neutralisées et élève notifié.
 * Retourne ['id_paiement' => int, 'numero_recu' => string]. Lève RuntimeException si impossible.
 */
function encaisser_especes(PDO $pdo, int $idInscription, string $source = 'accueil'): array {
    $st = $pdo->prepare("SELECT i.*, u.nom AS eleve_nom FROM inscriptions i JOIN utilisateurs u ON u.id=i.id_eleve WHERE i.id_inscription=?");
    $st->execute([$idInscription]); $insc = $st->fetch();
    if (!$insc) throw new RuntimeException('Inscription introuvable.');
    if ($insc['statut'] === 'confirmee') throw new RuntimeException('Cette inscription est déjà confirmée.');
    if ($insc['statut'] === 'annulee') throw new RuntimeException('Cette inscription est annulée.');
    $st = $pdo->prepare("SELECT COUNT(*) FROM paiements WHERE id_inscription=? AND statut='confirme'"); $st->execute([$idInscription]);
    if ((int) $st->fetchColumn() > 0) throw new RuntimeException('Un paiement est déjà confirmé pour cette inscription.');

    $debut = !$pdo->inTransaction();
    if ($debut) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT id_paiement, id_eleve FROM paiements WHERE id_inscription=? AND statut='en_attente'");
        $st->execute([$idInscription]); $enAttente = $st->fetchAll();
        if ($enAttente) {
            $pdo->prepare("UPDATE paiements SET statut='refuse' WHERE id_inscription=? AND statut='en_attente'")->execute([$idInscription]);
        }
        $montant = (int) $insc['prix_snapshot'];
        $ref = generer_reference_especes();
        $pdo->prepare("INSERT INTO paiements (montant,date_paiement,mode_paiement,telephone_mm,reference,statut,id_eleve,id_inscription) VALUES (?,?, 'especes', NULL, ?, 'confirme', ?, ?)")
            ->execute([$montant, date('Y-m-d'), $ref, (int)$insc['id_eleve'], $idInscription]);
        $idPaiement = (int) $pdo->lastInsertId();
        $numero = generer_numero_recu($idPaiement);
        $pdo->prepare("INSERT INTO recus (numero_recu,id_paiement) VALUES (?,?)")->execute([$numero, $idPaiement]);
        $pdo->prepare("UPDATE inscriptions SET statut='confirmee', mode_paiement='especes' WHERE id_inscription=?")->execute([$idInscription]);
        if ($debut) $pdo->commit();
    } catch (Throwable $ex) {
        if ($debut && $pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    try {
        foreach ($enAttente as $p) {
            notifier($pdo, (int)$p['id_eleve'], 'Votre déclaration Mobile Money a été remplacée par un paiement espèces encaissé à l\'accueil. Reçu ' . $numero . ' émis.');
        }
        notifier($pdo, (int)$insc['id_eleve'], "Paiement espèces encaissé à l'accueil — reçu $numero émis. Votre inscription est confirmée, accès complet activé !");
    } catch (Throwable $ex) { error_log('[GOMA] Notification encaissement espèces : ' . $ex->getMessage()); }
    journaliser("Encaissement espèces inscription #$idInscription paiement #$idPaiement reçu=$numero ($source)", 'INFO', 'paiement');
    return ['id_paiement' => $idPaiement, 'numero_recu' => $numero];
}

/** Verrouille une ligne paiement (FOR UPDATE en MySQL) dans la transaction courante. */
function paiement_lire_verrou(PDO $pdo, int $idPaiement): ?array {
    $sql = "SELECT * FROM paiements WHERE id_paiement = ?" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '');
    $st = $pdo->prepare($sql); $st->execute([$idPaiement]);
    return $st->fetch() ?: null;
}

/**
 * Confirme un paiement Mobile Money en attente de façon atomique :
 * vérifie le montant serveur et l'inscription, interdit tout doublon confirmé,
 * émet le reçu unique, confirme l'inscription et notifie l'élève.
 * Idempotent si le paiement est déjà confirmé (retourne le reçu existant).
 */
function confirmer_paiement(PDO $pdo, int $idPaiement, string $source = 'admin'): array {
    $debut = !$pdo->inTransaction();
    if ($debut) $pdo->beginTransaction();
    try {
        $p = paiement_lire_verrou($pdo, $idPaiement);
        if (!$p) throw new RuntimeException('Paiement introuvable.');
        if ($p['statut'] === 'confirme') {
            $st = $pdo->prepare("SELECT numero_recu FROM recus WHERE id_paiement = ?"); $st->execute([$idPaiement]);
            $deja = $st->fetchColumn();
            if (!$deja) throw new RuntimeException('Paiement confirmé sans reçu : contactez l\'administrateur technique.');
            if ($debut) $pdo->commit();
            return ['id_paiement' => $idPaiement, 'numero_recu' => (string) $deja, 'deja_confirme' => true];
        }
        if ($p['statut'] !== 'en_attente') {
            throw new RuntimeException('Ce paiement n\'est pas en attente (statut : ' . $p['statut'] . ').');
        }
        $sqlInsc = "SELECT * FROM inscriptions WHERE id_inscription = ?" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '');
        $st = $pdo->prepare($sqlInsc); $st->execute([$p['id_inscription']]); $insc = $st->fetch();
        if (!$insc) throw new RuntimeException('Inscription liée introuvable.');
        if ($insc['statut'] === 'annulee') throw new RuntimeException('Cette inscription est annulée : paiement non confirmable.');
        if (abs((float) $p['montant'] - (float) $insc['prix_snapshot']) > 0.01) {
            throw new RuntimeException('Le montant du paiement ne correspond pas au prix de référence de l\'inscription.');
        }
        $st = $pdo->prepare("SELECT COUNT(*) FROM paiements WHERE id_inscription = ? AND statut = 'confirme' AND id_paiement <> ?");
        $st->execute([$p['id_inscription'], $idPaiement]);
        if ((int) $st->fetchColumn() > 0) throw new RuntimeException('Un autre paiement est déjà confirmé pour cette inscription.');

        $pdo->prepare("UPDATE paiements SET statut = 'confirme' WHERE id_paiement = ?")->execute([$idPaiement]);
        $numero = generer_numero_recu($idPaiement);
        $pdo->prepare("INSERT INTO recus (numero_recu, id_paiement) VALUES (?, ?)")->execute([$numero, $idPaiement]);
        $pdo->prepare("UPDATE inscriptions SET statut = 'confirmee' WHERE id_inscription = ?")->execute([$p['id_inscription']]);
        if ($debut) $pdo->commit();
    } catch (Throwable $ex) {
        if ($debut && $pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    try {
        notifier($pdo, (int) $p['id_eleve'], "Paiement confirmé — reçu $numero émis. Votre inscription est validée, accès complet activé !");
    } catch (Throwable $ex) { error_log('[GOMA] Notification confirmation paiement : ' . $ex->getMessage()); }
    journaliser("Paiement #$idPaiement confirmé (inscription #{$p['id_inscription']}, " . number_format((float) $p['montant'], 0, ',', ' ') . " FCFA, source=$source) reçu=$numero", 'INFO', 'paiement');
    return ['id_paiement' => $idPaiement, 'numero_recu' => $numero, 'deja_confirme' => false];
}

/** Refuse un paiement en attente (uniquement en_attente), notifie et journalise. */
function refuser_paiement(PDO $pdo, int $idPaiement, string $motif = '', string $source = 'admin'): void {
    $debut = !$pdo->inTransaction();
    if ($debut) $pdo->beginTransaction();
    try {
        $p = paiement_lire_verrou($pdo, $idPaiement);
        if (!$p) throw new RuntimeException('Paiement introuvable.');
        if ($p['statut'] !== 'en_attente') throw new RuntimeException('Seul un paiement en attente peut être refusé.');
        $pdo->prepare("UPDATE paiements SET statut = 'refuse' WHERE id_paiement = ?")->execute([$idPaiement]);
        if ($debut) $pdo->commit();
    } catch (Throwable $ex) {
        if ($debut && $pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    try {
        notifier($pdo, (int) $p['id_eleve'], 'Votre paiement déclaré a été refusé (vérification impossible)' . ($motif !== '' ? ' : ' . $motif : '') . '. Contactez l\'accueil.');
    } catch (Throwable $ex) { error_log('[GOMA] Notification refus paiement : ' . $ex->getMessage()); }
    journaliser("Paiement #$idPaiement refusé (inscription #{$p['id_inscription']}, source=$source)" . ($motif !== '' ? " motif: $motif" : ''), 'WARN', 'paiement');
}

/** Rembourse un paiement confirmé : paiement remboursé et inscription annulée. */
function rembourser_paiement(PDO $pdo, int $idPaiement, string $motif = ''): void {
    $debut = !$pdo->inTransaction();
    if ($debut) $pdo->beginTransaction();
    try {
        $p = paiement_lire_verrou($pdo, $idPaiement);
        if (!$p) throw new RuntimeException('Paiement introuvable.');
        if ($p['statut'] !== 'confirme') throw new RuntimeException('Seul un paiement confirmé peut être remboursé.');
        $pdo->prepare("UPDATE paiements SET statut = 'rembourse' WHERE id_paiement = ?")->execute([$idPaiement]);
        $pdo->prepare("UPDATE inscriptions SET statut = 'annulee' WHERE id_inscription = ?")->execute([$p['id_inscription']]);
        $pdo->prepare("UPDATE paiements SET statut = 'refuse' WHERE id_inscription = ? AND statut = 'en_attente'")->execute([$p['id_inscription']]);
        if ($debut) $pdo->commit();
    } catch (Throwable $ex) {
        if ($debut && $pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    try {
        notifier($pdo, (int) $p['id_eleve'], 'Votre paiement a été remboursé et votre inscription annulée' . ($motif !== '' ? ' : ' . $motif : '') . '. Contactez l\'accueil pour toute question.');
    } catch (Throwable $ex) { error_log('[GOMA] Notification remboursement : ' . $ex->getMessage()); }
    journaliser("Paiement #$idPaiement remboursé, inscription #{$p['id_inscription']} annulée" . ($motif !== '' ? " motif: $motif" : ''), 'WARN', 'paiement');
}

/** Annule une inscription non payée (ou déjà remboursée) et refuse ses déclarations en attente. */
function annuler_inscription(PDO $pdo, int $idInscription, string $motif = ''): void {
    $debut = !$pdo->inTransaction();
    if ($debut) $pdo->beginTransaction();
    try {
        $sql = "SELECT * FROM inscriptions WHERE id_inscription = ?" . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '');
        $st = $pdo->prepare($sql); $st->execute([$idInscription]); $insc = $st->fetch();
        if (!$insc) throw new RuntimeException('Inscription introuvable.');
        if ($insc['statut'] === 'annulee') throw new RuntimeException('Cette inscription est déjà annulée.');
        $st = $pdo->prepare("SELECT COUNT(*) FROM paiements WHERE id_inscription = ? AND statut = 'confirme'"); $st->execute([$idInscription]);
        if ((int) $st->fetchColumn() > 0) throw new RuntimeException('Un paiement confirmé existe : utilisez le remboursement.');
        $pdo->prepare("UPDATE paiements SET statut = 'refuse' WHERE id_inscription = ? AND statut = 'en_attente'")->execute([$idInscription]);
        $pdo->prepare("UPDATE inscriptions SET statut = 'annulee' WHERE id_inscription = ?")->execute([$idInscription]);
        if ($debut) $pdo->commit();
    } catch (Throwable $ex) {
        if ($debut && $pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    try {
        notifier($pdo, (int) $insc['id_eleve'], 'Votre inscription a été annulée par l\'administration' . ($motif !== '' ? ' : ' . $motif : '') . '.');
    } catch (Throwable $ex) { error_log('[GOMA] Notification annulation inscription : ' . $ex->getMessage()); }
    journaliser("Inscription #$idInscription annulée (élève #{$insc['id_eleve']})" . ($motif !== '' ? " motif: $motif" : ''), 'WARN', 'inscription');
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
        'rembourse' => 'Paiement remboursé',
        default => 'En attente de paiement',
    };
}
function statut_inscription_libelle(?string $statut, ?string $statutPaiement): string {
    if ($statut === 'confirmee') return 'Confirmée — accès complet';
    if ($statut === 'annulee') return 'Annulée';
    return match ($statutPaiement) {
        'en_attente' => 'En attente de confirmation du paiement',
        'refuse' => 'Paiement refusé — à régulariser',
        'rembourse' => 'Paiement remboursé',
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
