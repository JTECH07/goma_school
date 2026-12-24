<?php
require_once __DIR__ . '/bootstrap.php';
auth_requise('admin'); session_securiser();

$ongletsValides = ['accueil','paiements','formations','professeurs','messages','eleves','historique'];

function admin_url_onglet(string $hash, array $params = []): string {
    if ($hash !== '') $params = ['onglet' => $hash] + $params;
    $params = array_filter($params, static fn($v) => $v !== '' && $v !== null);
    return 'dashboard_admin.php' . ($params ? '?' . http_build_query($params) : '') . ($hash !== '' ? '#' . $hash : '');
}
function admin_pagination(int $page, int $totalPages, callable $url): string {
    if ($totalPages <= 1) return '';
    $html = '<nav class="pagination" aria-label="Pagination">';
    if ($page > 1) $html .= '<a href="' . e($url($page - 1)) . '" aria-label="Page précédente">‹ Précédent</a>';
    $debut = max(1, $page - 2); $fin = min($totalPages, $page + 2);
    for ($p = $debut; $p <= $fin; $p++) {
        $html .= $p === $page ? '<span class="on" aria-current="page">' . $p . '</span>' : '<a href="' . e($url($p)) . '">' . $p . '</a>';
    }
    if ($page < $totalPages) $html .= '<a href="' . e($url($page + 1)) . '" aria-label="Page suivante">Suivant ›</a>';
    $html .= '<span class="journal-cat">Page ' . $page . ' / ' . $totalPages . '</span></nav>';
    return $html;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    $ongletRetour = (string) ($_POST['onglet'] ?? '');
    try {
        if ($action === 'confirmer_paiement') {
            $idP = (int) ($_POST['id_paiement'] ?? 0);
            try {
                $res = confirmer_paiement($pdo, $idP, 'admin');
                flash('ok', $res['deja_confirme'] ? "Paiement déjà confirmé — reçu {$res['numero_recu']}." : "Paiement confirmé, reçu {$res['numero_recu']} émis.");
            } catch (RuntimeException $ex) { flash('err', $ex->getMessage()); }
            $ongletRetour = 'paiements';
        } elseif ($action === 'refuser_paiement') {
            $idP = (int) ($_POST['id_paiement'] ?? 0);
            try {
                refuser_paiement($pdo, $idP, trim($_POST['motif'] ?? ''), 'admin');
                flash('ok', 'Paiement refusé, élève notifié.');
            } catch (RuntimeException $ex) { flash('err', $ex->getMessage()); }
            $ongletRetour = 'paiements';
        } elseif ($action === 'encaisser_especes') {
            try {
                $recu = encaisser_especes($pdo, (int) ($_POST['id_inscription'] ?? 0), 'admin guichet');
                flash('ok', "Paiement espèces encaissé, reçu {$recu['numero_recu']} émis — inscription confirmée et accès complet activé.");
            } catch (RuntimeException $ex) {
                flash('err', $ex->getMessage());
            }
            $ongletRetour = 'paiements';
        } elseif ($action === 'creer_eleve_especes') {
            $nom = trim($_POST['nom'] ?? '');
            $email = trim(strtolower($_POST['email'] ?? ''));
            $tel = trim($_POST['telephone'] ?? '');
            $dob = trim($_POST['date_naissance'] ?? '');
            $mdp = $_POST['mot_de_passe'] ?? '';
            $niveau = trim($_POST['niveau'] ?? 'Débutant') ?: 'Débutant';
            $tutNom = trim($_POST['tuteur_nom'] ?? '');
            $tutTel = trim($_POST['tuteur_telephone'] ?? '');
            $fid = (int) ($_POST['formation_id'] ?? 0);
            $site = trim($_POST['site'] ?? '');
            $st = $pdo->prepare("SELECT * FROM formations WHERE id=? AND actif=1"); $st->execute([$fid]); $formation = $st->fetch();
            if ($nom === '' || !valider_email($email) || !mdp_valide($mdp) || !$formation || !in_array($site, ['Misséreté','Donoukin','Tokpota'], true))
                flash('err', 'Vérifiez les champs : nom, e-mail valide, mot de passe (10+ car., lettres et chiffres), formation et site.');
            elseif ($tel !== '' && !valider_telephone($tel)) flash('err', 'Téléphone invalide.');
            elseif ($dob !== '' && (strtotime($dob) === false || strtotime($dob) > time())) flash('err', 'Date de naissance invalide.');
            elseif ($tutTel !== '' && !valider_telephone($tutTel)) flash('err', 'Téléphone du tuteur invalide.');
            else {
                $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE email=?"); $st->execute([$email]);
                if ($st->fetch()) flash('err', 'Cet e-mail est déjà utilisé.');
                else {
                    $pdo->beginTransaction();
                    try {
                        $pdo->prepare("INSERT INTO utilisateurs (nom,email,telephone,date_naissance,mot_de_passe,role,doit_changer_mdp) VALUES (?,?,?,?,?, 'eleve', 1)")
                            ->execute([$nom, $email, $tel ?: null, $dob ?: null, password_hash($mdp, PASSWORD_DEFAULT)]);
                        $uid = (int) $pdo->lastInsertId();
                        $pdo->prepare("INSERT INTO eleves (id,tuteur_nom,tuteur_telephone,domaine_apprentissage,niveau_actuel) VALUES (?,?,?,?,?)")
                            ->execute([$uid, $tutNom ?: null, $tutTel ?: null, $formation['discipline'], $niveau]);
                        $idInsc = creer_inscription_eleve($pdo, $uid, $formation, $site, 'especes');
                        $recu = encaisser_especes($pdo, $idInsc, 'création élève accueil');
                        $pdo->commit();
                        notifier_profs_formation($pdo, $fid, 'Nouvel élève inscrit à votre formation : ' . $nom, 'dashboard_prof.php');
                        journaliser("Élève #$uid créé à l'accueil ($email, {$formation['titre']}, site $site) avec encaissement espèces reçu {$recu['numero_recu']}", 'INFO', 'admin');
                        flash('ok', "Élève créé, paiement espèces encaissé, reçu {$recu['numero_recu']} émis — accès complet activé. Identifiant : $email — transmettez-lui le mot de passe provisoire saisi (changement demandé à la 1re connexion).");
                    } catch (Throwable $ex) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        throw $ex;
                    }
                }
            }
            $ongletRetour = 'paiements';
        } elseif ($action === 'annuler_inscription') {
            try {
                annuler_inscription($pdo, (int) ($_POST['id_inscription'] ?? 0), trim($_POST['motif'] ?? ''));
                flash('ok', 'Inscription annulée, élève notifié.');
            } catch (RuntimeException $ex) { flash('err', $ex->getMessage()); }
            $ongletRetour = 'paiements';
        } elseif ($action === 'rembourser_paiement') {
            try {
                rembourser_paiement($pdo, (int) ($_POST['id_paiement'] ?? 0), trim($_POST['motif'] ?? ''));
                flash('ok', 'Paiement remboursé et inscription annulée, élève notifié.');
            } catch (RuntimeException $ex) { flash('err', $ex->getMessage()); }
            $ongletRetour = 'paiements';
        } elseif ($action === 'creer_prof') {
            $nom = trim($_POST['nom'] ?? ''); $email = trim(strtolower($_POST['email'] ?? ''));
            $mdp = $_POST['mot_de_passe'] ?? ''; $spec = trim($_POST['specialite'] ?? '');
            $tel = trim($_POST['telephone'] ?? '');
            if ($nom === '' || !valider_email($email) || !mdp_valide($mdp)) flash('err', 'Données professeur invalides (mot de passe : 10+ car., lettres et chiffres).');
            elseif ($tel !== '' && !valider_telephone($tel)) flash('err', 'Téléphone invalide.');
            else {
                $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE email=?"); $st->execute([$email]);
                if ($st->fetch()) flash('err', 'E-mail déjà utilisé.');
                else {
                    $pdo->beginTransaction();
                    try {
                        $pdo->prepare("INSERT INTO utilisateurs (nom,email,telephone,mot_de_passe,role,doit_changer_mdp) VALUES (?,?,?,?,'professeur',1)")
                            ->execute([$nom, $email, $tel ?: null, password_hash($mdp, PASSWORD_DEFAULT)]);
                        $pid = (int) $pdo->lastInsertId();
                        $pdo->prepare("INSERT INTO professeurs (id,specialite) VALUES (?,?)")->execute([$pid, $spec]);
                        $pdo->commit();
                        notifier_user($pdo, $pid, 'Bienvenue ! Votre compte professeur GOMA School est créé — connectez-vous et changez votre mot de passe provisoire.', 'mon_compte.php');
                        journaliser("Compte professeur #$pid créé ($email, spécialité: $spec)", 'INFO', 'admin');
                    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
                    flash('ok', 'Professeur créé (notification envoyée sur son espace). Transmettez-lui ses identifiants en toute sécurité.');
                }
            }
            $ongletRetour = 'professeurs';
        } elseif ($action === 'maj_formation') {
            $fid = (int) ($_POST['id_formation'] ?? 0); $prix = (int) ($_POST['prix'] ?? -1);
            $duree = max(1, min(104, (int) ($_POST['duree_semaines'] ?? 12)));
            $titre = trim($_POST['titre'] ?? ''); $disc = trim($_POST['discipline'] ?? '');
            $actif = isset($_POST['actif']) ? 1 : 0;
            $chk = $pdo->prepare("SELECT id FROM formations WHERE id=?"); $chk->execute([$fid]);
            if ($fid <= 0 || $prix < 0 || $titre === '' || $disc === '' || !$chk->fetch()) flash('err', 'Formation invalide (titre, discipline et prix requis).');
            else {
                $pdo->prepare("UPDATE formations SET titre=?, discipline=?, description=?, niveau=?, prix=?, duree_semaines=?, actif=? WHERE id=?")
                    ->execute([$titre, $disc, trim($_POST['description'] ?? ''), trim($_POST['niveau'] ?? 'Débutant'), $prix, $duree, $actif, $fid]);
                journaliser("Formation #$fid mise à jour : $titre, prix $prix FCFA, durée {$duree} sem., " . ($actif ? 'publiée' : 'masquée'), 'INFO', 'admin');
                flash('ok', 'Formation mise à jour — visible immédiatement sur les pages Cours du site.');
            }
            $ongletRetour = 'formations';
        } elseif ($action === 'supprimer_formation') {
            $fid = (int) ($_POST['id_formation'] ?? 0);
            $st = $pdo->prepare("SELECT titre FROM formations WHERE id=?"); $st->execute([$fid]); $titreF = $st->fetchColumn();
            if ($titreF === false) flash('err', 'Formation introuvable.');
            else {
                $n = 0;
                foreach (['inscriptions','cours','emplois_du_temps'] as $t) { $s = $pdo->prepare("SELECT COUNT(*) FROM $t WHERE formation_id=?"); $s->execute([$fid]); $n += (int)$s->fetchColumn(); }
                if ($n > 0) flash('err', "Suppression refusée : $n enregistrement(s) lié(s) (inscriptions/cours/séances). Désactivez plutôt la formation (case à cocher), elle disparaîtra du site public.");
                else {
                    $pdo->prepare("DELETE FROM formations WHERE id=?")->execute([$fid]);
                    journaliser("Formation #$fid supprimée : $titreF", 'WARN', 'admin');
                    flash('ok', 'Formation supprimée.');
                }
            }
            $ongletRetour = 'formations';
        } elseif ($action === 'nouvelle_formation') {
            $titre = trim($_POST['titre'] ?? ''); $slug = trim(preg_replace('/[^a-z0-9]+/i', '-', strtolower($_POST['slug'] ?? '')), '-');
            $prix = (int) ($_POST['prix'] ?? -1); $disc = trim($_POST['discipline'] ?? $titre);
            $duree = max(1, min(104, (int) ($_POST['duree_semaines'] ?? 12)));
            if ($titre === '' || $slug === '' || $prix < 0) flash('err', 'Formation invalide (titre, slug, prix requis).');
            else {
                $chk = $pdo->prepare("SELECT id FROM formations WHERE slug=?"); $chk->execute([$slug]);
                if ($chk->fetch()) flash('err', 'Ce slug est déjà utilisé par une autre formation.');
                else {
                    $pdo->prepare("INSERT INTO formations (slug,titre,discipline,description,niveau,prix,duree_semaines) VALUES (?,?,?,?,?,?,?)")
                        ->execute([$slug, $titre, $disc, trim($_POST['description'] ?? ''), trim($_POST['niveau'] ?? 'Débutant'), $prix, $duree]);
                    $newFid = (int) $pdo->lastInsertId();
                    journaliser("Formation #$newFid créée : $titre (/$slug, $prix FCFA)", 'INFO', 'admin');
                    flash('ok', 'Formation créée et publiée sur le site.');
                }
            }
            $ongletRetour = 'formations';
        } elseif ($action === 'modifier_prof') {
            $uid = (int) ($_POST['id_user'] ?? 0); $nom = trim($_POST['nom'] ?? '');
            $tel = trim($_POST['telephone'] ?? ''); $spec = trim($_POST['specialite'] ?? '');
            $chk = $pdo->prepare("SELECT id, email FROM utilisateurs WHERE id=? AND role='professeur'"); $chk->execute([$uid]); $profCible = $chk->fetch();
            if (!$profCible) flash('err', 'Professeur introuvable.');
            elseif ($nom === '' || ($tel !== '' && !valider_telephone($tel))) flash('err', 'Nom ou téléphone invalide.');
            else {
                $pdo->prepare("UPDATE utilisateurs SET nom=?, telephone=? WHERE id=? AND role='professeur'")->execute([$nom, $tel ?: null, $uid]);
                $pdo->prepare("UPDATE professeurs SET specialite=? WHERE id=?")->execute([$spec, $uid]);
                journaliser("Professeur #$uid ({$profCible['email']}) modifié par l'admin : $nom, spécialité $spec", 'INFO', 'admin');
                flash('ok', 'Professeur modifié.');
            }
            $ongletRetour = 'professeurs';
        } elseif ($action === 'supprimer_prof') {
            $uid = (int) ($_POST['id_user'] ?? 0);
            $chk = $pdo->prepare("SELECT id, nom, email FROM utilisateurs WHERE id=? AND role='professeur'"); $chk->execute([$uid]); $profCible = $chk->fetch();
            if (!$profCible) flash('err', 'Professeur introuvable.');
            else {
                $n = 0;
                foreach (["SELECT COUNT(*) FROM cours WHERE id_professeur=?", "SELECT COUNT(*) FROM notes WHERE id_professeur=?", "SELECT COUNT(*) FROM emplois_du_temps WHERE id_professeur=?"] as $q) {
                    $s = $pdo->prepare($q); $s->execute([$uid]); $n += (int)$s->fetchColumn();
                }
                if ($n > 0) flash('err', "Suppression refusée : ce professeur a $n cours/notes/séances. Désactivez son compte plutôt.");
                else {
                    $pdo->beginTransaction();
                    try {
                        $pdo->prepare("DELETE FROM professeurs WHERE id=?")->execute([$uid]);
                        $pdo->prepare("DELETE FROM utilisateurs WHERE id=? AND role='professeur'")->execute([$uid]);
                        $pdo->commit();
                        journaliser("Professeur #$uid ({$profCible['email']}) supprimé par l'admin", 'WARN', 'admin');
                        flash('ok', 'Professeur supprimé.');
                    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
                }
            }
            $ongletRetour = 'professeurs';
        } elseif ($action === 'modifier_eleve') {
            $uid = (int) ($_POST['id_user'] ?? 0); $nom = trim($_POST['nom'] ?? '');
            $tel = trim($_POST['telephone'] ?? ''); $tutTel = trim($_POST['tuteur_telephone'] ?? '');
            $chk = $pdo->prepare("SELECT id, email FROM utilisateurs WHERE id=? AND role='eleve'"); $chk->execute([$uid]); $eleveCible = $chk->fetch();
            if (!$eleveCible) flash('err', 'Élève introuvable.');
            elseif ($nom === '') flash('err', 'Le nom est requis.');
            elseif ($tel !== '' && !valider_telephone($tel)) flash('err', 'Téléphone invalide.');
            elseif ($tutTel !== '' && !valider_telephone($tutTel)) flash('err', 'Téléphone du tuteur invalide.');
            else {
                $pdo->prepare("UPDATE utilisateurs SET nom=?, telephone=? WHERE id=? AND role='eleve'")->execute([$nom, $tel ?: null, $uid]);
                $pdo->prepare("UPDATE eleves SET niveau_actuel=?, tuteur_nom=?, tuteur_telephone=? WHERE id=?")
                    ->execute([trim($_POST['niveau'] ?? ''), trim($_POST['tuteur_nom'] ?? '') ?: null, $tutTel ?: null, $uid]);
                journaliser("Élève #$uid ({$eleveCible['email']}) modifié par l'admin", 'INFO', 'admin');
                flash('ok', 'Élève modifié.');
            }
            $ongletRetour = 'eleves';
        } elseif ($action === 'toggle_actif') {
            $uid = (int) ($_POST['id_user'] ?? 0);
            if ($uid === (int) $_SESSION['id']) flash('err', 'Vous ne pouvez pas désactiver votre propre compte admin.');
            else {
                $chk = $pdo->prepare("SELECT id, nom, email, role, actif FROM utilisateurs WHERE id=? AND role!='admin'"); $chk->execute([$uid]); $cible = $chk->fetch();
                if (!$cible) flash('err', 'Compte introuvable ou protégé (admin).');
                else {
                    $nouveau = (int) $cible['actif'] === 1 ? 0 : 1;
                    $pdo->prepare("UPDATE utilisateurs SET actif=? WHERE id=? AND role!='admin'")->execute([$nouveau, $uid]);
                    journaliser("Compte #$uid ({$cible['email']}, rôle {$cible['role']}) " . ($nouveau ? 'réactivé' : 'désactivé') . " par l'admin", 'WARN', 'admin');
                    flash('ok', $nouveau ? 'Compte réactivé.' : 'Compte désactivé.');
                    if ($cible['role'] === 'professeur') $ongletRetour = 'professeurs';
                    elseif ($cible['role'] === 'eleve') $ongletRetour = 'eleves';
                }
            }
        } elseif ($action === 'reinitialiser_mdp') {
            $uid = (int) ($_POST['id_user'] ?? 0);
            if ($uid === (int) $_SESSION['id']) flash('err', 'Utilisez « Mon compte » pour changer votre propre mot de passe.');
            else {
                $chk = $pdo->prepare("SELECT id, nom, email, role FROM utilisateurs WHERE id=?"); $chk->execute([$uid]); $cible = $chk->fetch();
                if (!$cible) flash('err', 'Compte introuvable.');
                else {
                    $temp = generer_mot_de_passe_provisoire();
                    $pdo->prepare("UPDATE utilisateurs SET mot_de_passe=?, doit_changer_mdp=1, auth_version=auth_version+1 WHERE id=?")
                        ->execute([password_hash($temp, PASSWORD_DEFAULT), $uid]);
                    notifier_user($pdo, $uid, 'Votre mot de passe a été réinitialisé par l\'administration. Connectez-vous avec le mot de passe provisoire remis et changez-le dans Mon compte.', 'mon_compte.php');
                    journaliser("Mot de passe réinitialisé pour #$uid ({$cible['email']}, rôle {$cible['role']}) par l'admin — sessions révoquées", 'WARN', 'admin');
                    flash('ok', "Mot de passe provisoire pour {$cible['nom']} ({$cible['email']}) : $temp — transmettez-le en main propre, changement obligatoire à la connexion.");
                    if ($cible['role'] === 'professeur') $ongletRetour = 'professeurs';
                    elseif ($cible['role'] === 'eleve') $ongletRetour = 'eleves';
                }
            }
        } elseif ($action === 'creer_admin') {
            $nom = trim($_POST['nom'] ?? ''); $email = trim(strtolower($_POST['email'] ?? '')); $mdp = $_POST['mot_de_passe'] ?? '';
            if ($nom === '' || !valider_email($email) || !mdp_valide($mdp)) flash('err', 'Administrateur invalide : nom, e-mail valide et mot de passe (10+ car., lettres et chiffres) requis.');
            else {
                $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE email=?"); $st->execute([$email]);
                if ($st->fetch()) flash('err', 'Cet e-mail est déjà utilisé.');
                else {
                    $pdo->prepare("INSERT INTO utilisateurs (nom,email,mot_de_passe,role,doit_changer_mdp) VALUES (?,?,?,'admin',1)")
                        ->execute([$nom, $email, password_hash($mdp, PASSWORD_DEFAULT)]);
                    $newAdmin = (int) $pdo->lastInsertId();
                    notifier_user($pdo, $newAdmin, 'Votre compte administrateur GOMA School a été créé. Changez votre mot de passe dans Mon compte.', 'mon_compte.php');
                    journaliser("Compte administrateur #$newAdmin créé ($email) par admin #" . (int) $_SESSION['id'], 'WARN', 'admin');
                    flash('ok', 'Nouvel administrateur créé. Transmettez-lui ses identifiants en toute sécurité.');
                }
            }
            $ongletRetour = 'eleves';
        } elseif ($action === 'message_traite') {
            $mid = (int) ($_POST['id_message'] ?? 0);
            $st = $pdo->prepare("SELECT nom, email FROM messages_contact WHERE id=?"); $st->execute([$mid]);
            if ($st->fetch()) {
                $pdo->prepare("UPDATE messages_contact SET traite=1 WHERE id=?")->execute([$mid]);
                journaliser("Message de contact #$mid marqué traité", 'INFO', 'contact');
                flash('ok', 'Message marqué traité.');
            } else flash('err', 'Message introuvable.');
            $ongletRetour = 'messages';
        } elseif ($action === 'supprimer_message') {
            $mid = (int) ($_POST['id_message'] ?? 0);
            $st = $pdo->prepare("SELECT nom, email FROM messages_contact WHERE id=?"); $st->execute([$mid]); $msgCible = $st->fetch();
            if (!$msgCible) flash('err', 'Message introuvable.');
            else {
                $pdo->prepare("DELETE FROM messages_contact WHERE id=?")->execute([$mid]);
                journaliser("Message de contact #$mid supprimé ({$msgCible['email']})", 'WARN', 'contact');
                flash('ok', 'Message supprimé.');
            }
            $ongletRetour = 'messages';
        } else {
            flash('err', 'Action inconnue.');
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[GOMA] Admin action ' . $action . ' : ' . $ex->getMessage());
        flash('err', 'Erreur serveur : l\'action n\'a pas pu être terminée.');
    }
    if (!in_array($ongletRetour, $ongletsValides, true) || $ongletRetour === 'accueil') {
        $ongletRetour = match ($action) {
            'confirmer_paiement','refuser_paiement','encaisser_especes','creer_eleve_especes','annuler_inscription','rembourser_paiement' => 'paiements',
            'creer_prof','modifier_prof','supprimer_prof','reinitialiser_mdp' => 'professeurs',
            'maj_formation','nouvelle_formation','supprimer_formation' => 'formations',
            'message_traite','supprimer_message' => 'messages',
            'creer_admin' => 'eleves',
            default => 'eleves',
        };
    }
    header('Location: dashboard_admin.php#' . $ongletRetour);
    exit;
}

// ---------- Données du tableau de bord ----------
$stats = [
 'Élèves' => (int)$pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role='eleve'")->fetchColumn(),
 'Professeurs' => (int)$pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role='professeur'")->fetchColumn(),
 'Paiements en attente' => (int)$pdo->query("SELECT COUNT(*) FROM paiements WHERE statut='en_attente'")->fetchColumn(),
 'Inscriptions confirmées' => (int)$pdo->query("SELECT COUNT(*) FROM inscriptions WHERE statut='confirmee'")->fetchColumn(),
 'Recettes confirmées (FCFA)' => (int)$pdo->query("SELECT COALESCE(SUM(montant),0) FROM paiements WHERE statut='confirme'")->fetchColumn(),
];
$enAttente = $pdo->query("SELECT p.*, u.nom AS eleve, f.titre AS formation FROM paiements p JOIN utilisateurs u ON u.id=p.id_eleve JOIN inscriptions i ON i.id_inscription=p.id_inscription LEFT JOIN formations f ON f.id=i.formation_id WHERE p.statut='en_attente' ORDER BY p.created_at ASC")->fetchAll();
$formations = $pdo->query("SELECT * FROM formations ORDER BY discipline,titre")->fetchAll();
$profs = $pdo->query("SELECT u.*, p.specialite FROM utilisateurs u LEFT JOIN professeurs p ON p.id=u.id WHERE u.role='professeur' ORDER BY u.nom")->fetchAll();
$aEncaisser = $pdo->query("SELECT i.*, u.nom AS eleve, u.email, f.titre AS formation,
  (SELECT p.statut FROM paiements p WHERE p.id_inscription=i.id_inscription ORDER BY p.created_at DESC, p.id_paiement DESC LIMIT 1) AS dernier_statut,
  (SELECT p.reference FROM paiements p WHERE p.id_inscription=i.id_inscription ORDER BY p.created_at DESC, p.id_paiement DESC LIMIT 1) AS derniere_ref,
  (SELECT p.reference_client FROM paiements p WHERE p.id_inscription=i.id_inscription ORDER BY p.created_at DESC, p.id_paiement DESC LIMIT 1) AS derniere_ref_client
  FROM inscriptions i JOIN utilisateurs u ON u.id=i.id_eleve LEFT JOIN formations f ON f.id=i.formation_id
  WHERE i.statut='en_attente_paiement'
    AND NOT EXISTS (SELECT 1 FROM paiements p2 WHERE p2.id_inscription=i.id_inscription AND p2.statut='confirme')
  ORDER BY i.created_at DESC LIMIT 100")->fetchAll();

// Messages : recherche + pagination
$msgQ = trim((string) ($_GET['mq'] ?? '')); $msgPage = max(1, (int) ($_GET['mpage'] ?? 1)); $msgPer = 20;
$whereMsg = ''; $paramsMsg = [];
if ($msgQ !== '') { $whereMsg = " WHERE nom LIKE ? OR email LIKE ? OR telephone LIKE ? OR message LIKE ?"; $like = '%' . $msgQ . '%'; $paramsMsg = [$like, $like, $like, $like]; }
$st = $pdo->prepare("SELECT COUNT(*) FROM messages_contact" . $whereMsg); $st->execute($paramsMsg); $msgTotal = (int) $st->fetchColumn();
$msgPages = max(1, (int) ceil($msgTotal / $msgPer)); $msgPage = min($msgPage, $msgPages);
$st = $pdo->prepare("SELECT * FROM messages_contact" . $whereMsg . " ORDER BY created_at DESC LIMIT " . (int) $msgPer . " OFFSET " . (int) (($msgPage - 1) * $msgPer));
$st->execute($paramsMsg); $messages = $st->fetchAll();

// Élèves : recherche + pagination
$eleveQ = trim((string) ($_GET['eq'] ?? '')); $elevePage = max(1, (int) ($_GET['epage'] ?? 1)); $elevePer = 30;
$whereEl = ''; $paramsEl = [];
if ($eleveQ !== '') { $whereEl = " WHERE u.nom LIKE ? OR u.email LIKE ? OR u.telephone LIKE ?"; $like = '%' . $eleveQ . '%'; $paramsEl = [$like, $like, $like]; }
$st = $pdo->prepare("SELECT COUNT(*) FROM utilisateurs u JOIN eleves e ON e.id=u.id WHERE u.role='eleve'" . ($whereEl !== '' ? ' AND (' . substr($whereEl, 7) . ')' : '')); $st->execute($paramsEl); $eleveTotal = (int) $st->fetchColumn();
$elevePages = max(1, (int) ceil($eleveTotal / $elevePer)); $elevePage = min($elevePage, $elevePages);
$st = $pdo->prepare("SELECT u.id,u.nom,u.email,u.telephone,u.actif,e.niveau_actuel,e.tuteur_nom,e.tuteur_telephone FROM utilisateurs u JOIN eleves e ON e.id=u.id WHERE u.role='eleve'" . ($whereEl !== '' ? ' AND (' . substr($whereEl, 7) . ')' : '') . " ORDER BY u.nom LIMIT " . (int) $elevePer . " OFFSET " . (int) (($elevePage - 1) * $elevePer));
$st->execute($paramsEl); $eleves = $st->fetchAll();

// Historique des paiements / reçus : recherche + statut + pagination
$payQ = trim((string) ($_GET['pq'] ?? '')); $payStatut = trim((string) ($_GET['pstatut'] ?? '')); $payPage = max(1, (int) ($_GET['ppage'] ?? 1)); $payPer = 20;
$wherePay = []; $paramsPay = [];
if ($payQ !== '') { $wherePay[] = "(u.nom LIKE ? OR u.email LIKE ? OR p.reference LIKE ? OR p.reference_client LIKE ? OR r.numero_recu LIKE ?)"; $like = '%' . $payQ . '%'; $paramsPay = array_merge($paramsPay, [$like, $like, $like, $like, $like]); }
if (in_array($payStatut, ['en_attente','confirme','refuse','echoue','rembourse','initie'], true)) { $wherePay[] = "p.statut = ?"; $paramsPay[] = $payStatut; }
$wherePaySql = $wherePay ? ' WHERE ' . implode(' AND ', $wherePay) : '';
$basePay = " FROM paiements p JOIN utilisateurs u ON u.id=p.id_eleve JOIN inscriptions i ON i.id_inscription=p.id_inscription LEFT JOIN formations f ON f.id=i.formation_id LEFT JOIN recus r ON r.id_paiement=p.id_paiement";
$st = $pdo->prepare("SELECT COUNT(*) $basePay $wherePaySql"); $st->execute($paramsPay); $payTotal = (int) $st->fetchColumn();
$payPages = max(1, (int) ceil($payTotal / $payPer)); $payPage = min($payPage, $payPages);
$st = $pdo->prepare("SELECT p.*, u.nom AS eleve, u.email, f.titre AS formation, i.statut AS inscription_statut, r.numero_recu $basePay $wherePaySql ORDER BY p.created_at DESC, p.id_paiement DESC LIMIT " . (int) $payPer . " OFFSET " . (int) (($payPage - 1) * $payPer));
$st->execute($paramsPay); $paiementsHistorique = $st->fetchAll();

// Onglet Historique : filtres combinables + pagination
$hQ = trim((string) ($_GET['hq'] ?? ''));
$hNiveau = strtoupper(trim((string) ($_GET['hniveau'] ?? '')));
$hCat = trim((string) ($_GET['hcategorie'] ?? ''));
$hActeur = trim((string) ($_GET['hacteur'] ?? ''));
$hDu = trim((string) ($_GET['hdu'] ?? ''));
$hAu = trim((string) ($_GET['hau'] ?? ''));
$hPage = max(1, (int) ($_GET['hpage'] ?? 1));
$hPer = 30;
if (!in_array($hNiveau, ['INFO','WARN','ERR'], true)) $hNiveau = '';
if (!in_array($hCat, journal_categories(), true)) $hCat = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hDu) || strtotime($hDu . ' 00:00:00') === false) $hDu = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hAu) || strtotime($hAu . ' 00:00:00') === false) $hAu = '';
$whereHist = []; $paramsHist = [];
if ($hQ !== '') {
    $whereHist[] = "(message LIKE ? OR acteur LIKE ? OR ip LIKE ? OR categorie LIKE ? OR role LIKE ?" . (ctype_digit($hQ) ? " OR id_utilisateur = ?" : '') . ")";
    $like = '%' . $hQ . '%'; $paramsHist = array_merge($paramsHist, [$like, $like, $like, $like, $like]);
    if (ctype_digit($hQ)) $paramsHist[] = (int) $hQ;
}
if ($hNiveau !== '') { $whereHist[] = "niveau = ?"; $paramsHist[] = $hNiveau; }
if ($hCat !== '') { $whereHist[] = "categorie = ?"; $paramsHist[] = $hCat; }
if ($hActeur !== '') {
    if (ctype_digit($hActeur)) { $whereHist[] = "id_utilisateur = ?"; $paramsHist[] = (int) $hActeur; }
    else { $whereHist[] = "acteur LIKE ?"; $paramsHist[] = '%' . $hActeur . '%'; }
}
if ($hDu !== '') { $whereHist[] = "created_at >= ?"; $paramsHist[] = $hDu . ' 00:00:00'; }
if ($hAu !== '') { $whereHist[] = "created_at <= ?"; $paramsHist[] = $hAu . ' 23:59:59'; }
$whereHistSql = $whereHist ? ' WHERE ' . implode(' AND ', $whereHist) : '';
$histTotal = 0; $histPages = 1; $journal = []; $histErreur = '';
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM journal_activite" . $whereHistSql); $st->execute($paramsHist); $histTotal = (int) $st->fetchColumn();
    $histPages = max(1, (int) ceil($histTotal / $hPer)); $hPage = min($hPage, $histPages);
    $st = $pdo->prepare("SELECT * FROM journal_activite" . $whereHistSql . " ORDER BY created_at DESC, id DESC LIMIT " . (int) $hPer . " OFFSET " . (int) (($hPage - 1) * $hPer));
    $st->execute($paramsHist); $journal = $st->fetchAll();
} catch (Throwable $ex) {
    $histErreur = 'La table journal_activite n\'est pas encore disponible : exécutez install.php ou migration_v2.sql.';
}
$histParamsBase = ['hq' => $hQ, 'hniveau' => $hNiveau, 'hcategorie' => $hCat, 'hacteur' => $hActeur, 'hdu' => $hDu, 'hau' => $hAu];
$histUrl = static fn(int $p): string => admin_url_onglet('historique', array_merge($histParamsBase, ['hpage' => $p]));
$histExportUrl = 'export_historique.php' . ($histParamsBase ? '?' . http_build_query(array_filter($histParamsBase, static fn($v) => $v !== '')) : '');

entete_app('Administration', 'admin');
?>
<div class="stats"><?php foreach ($stats as $k=>$v): ?><div class="stat"><b><?= is_int($v)?number_format($v,0,',',' '):$v ?></b><span><?= e($k) ?></span></div><?php endforeach; ?></div>

<section id="p-accueil" class="tab-panel on panel"><h2>Activité récente</h2><p style="color:var(--muted)">Utilisez les onglets : paiements à vérifier en priorité, catalogue des formations, création des comptes professeurs, messages du site, historique complet des actions.</p>
<?php if ($enAttente): ?><p style="margin-top:14px"><span class="badge"><?= count($enAttente) ?> paiement(s) en attente</span> <a class="link" href="#paiements" onclick="document.querySelector('[data-tab=paiements]').click()">Aller vérifier →</a></p><?php endif; ?></section>

<section id="p-paiements" class="tab-panel panel"><h2>Paiements déclarés à vérifier (Mobile Money)</h2>
<?php if (!$enAttente): ?><p class="empty">Aucun paiement en attente.</p>
<?php else: ?><div class="table-wrap"><table><thead><tr><th>Élève / formation</th><th>Montant</th><th>Mode / référence</th><th>Déclaré le</th><th>Décision</th></tr></thead><tbody>
<?php foreach ($enAttente as $p): ?><tr><td><strong><?= e($p['eleve']) ?></strong><br><small><?= e($p['formation'] ?? '') ?></small></td>
<td><?= number_format((float)$p['montant'],0,',',' ') ?> FCFA</td><td><i class="fa-solid fa-mobile-screen-button"></i> Mobile Money · <?= e($p['reference'] ?? '—') ?><br><small><?= e($p['telephone_mm'] ?? '') ?></small><?php if (!empty($p['reference_client'])): ?><br><small><strong>Réf. client :</strong> <?= e($p['reference_client']) ?></small><?php endif; ?></td><td><?= e(date('d/m/Y H:i', strtotime($p['created_at']))) ?></td>
<td><form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="confirmer_paiement"><input type="hidden" name="id_paiement" value="<?= (int)$p['id_paiement'] ?>"><button class="btn btn-primary btn-sm" data-confirm="Confirmer ce paiement Mobile Money ? Un reçu officiel sera émis et l'inscription validée." data-confirm-title="Confirmer le paiement" data-confirm-ok="Confirmer + reçu"><i class="fa-solid fa-circle-check"></i> Confirmer + reçu</button></form>
<form method="POST" class="inline-form" data-confirm="Refuser ce paiement déclaré ? L'élève sera notifié." data-confirm-title="Refuser le paiement" data-confirm-ok="Refuser" data-confirm-variant="danger"><?= csrf_field() ?><input type="hidden" name="action" value="refuser_paiement"><input type="hidden" name="id_paiement" value="<?= (int)$p['id_paiement'] ?>"><button class="btn btn-danger btn-sm">Refuser</button></form></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>

<h3 style="margin:30px 0 10px"><i class="fa-solid fa-money-bill-wave" style="color:var(--orange)"></i> Paiements en espèces à l'accueil</h3>
<p style="color:var(--muted);font-size:14px">Encaissez sur place : le paiement est confirmé immédiatement, le reçu officiel est émis et l'élève reçoit son accès complet. Aucun paiement en espèces n'est déclaré par l'élève lui-même.</p>
<?php if (!$aEncaisser): ?><p class="empty">Aucune inscription en attente de paiement.</p>
<?php else: ?><div class="table-wrap"><table style="margin-top:14px"><thead><tr><th>Élève</th><th>Formation / site</th><th>Montant</th><th>Paiement prévu</th><th>Encaissement</th></tr></thead><tbody>
<?php foreach ($aEncaisser as $i): $modeAccueil = ($i['mode_paiement'] ?? 'mobile_money') === 'especes'; ?>
<tr><td><strong><?= e($i['eleve']) ?></strong><br><small style="color:var(--muted)"><?= e($i['email']) ?></small></td>
<td><?= e($i['formation'] ?? $i['domaine_choisi']) ?><br><small style="color:var(--muted)"><?= e($i['site'] ?? '') ?></small></td>
<td><?= number_format((int)$i['prix_snapshot'],0,',',' ') ?> FCFA</td>
<td><span class="badge"><?= $modeAccueil ? '<i class="fa-solid fa-money-bill-wave"></i> Espèces à l\'accueil' : '<i class="fa-solid fa-mobile-screen-button"></i> Mobile Money en ligne' ?></span><?php if (($i['dernier_statut'] ?? '') === 'en_attente'): ?><br><small style="color:#7A4A00">Déclaration <?= e($i['derniere_ref'] ?? '') ?> en attente<?= !empty($i['derniere_ref_client']) ? ' — réf. client ' . e($i['derniere_ref_client']) : '' ?></small><?php endif; ?></td>
<td><div class="row-actions"><form method="POST" class="inline-form" data-confirm="Encaisser ce paiement en espèces ? Un reçu sera émis immédiatement et l'accès élève activé." data-confirm-title="Encaisser en espèces" data-confirm-ok="Encaisser + reçu"><?= csrf_field() ?><input type="hidden" name="action" value="encaisser_especes"><input type="hidden" name="id_inscription" value="<?= (int)$i['id_inscription'] ?>"><button class="btn btn-primary btn-sm"><i class="fa-solid fa-money-bill-wave"></i> Encaisser espèces + reçu</button></form>
<form method="POST" class="inline-form" data-confirm="Annuler cette inscription sans encaissement ? L'élève sera notifié et ses déclarations en attente refusées." data-confirm-title="Annuler l'inscription" data-confirm-ok="Annuler l'inscription" data-confirm-variant="danger"><?= csrf_field() ?><input type="hidden" name="action" value="annuler_inscription"><input type="hidden" name="id_inscription" value="<?= (int)$i['id_inscription'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-ban"></i> Annuler</button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>

<h3 style="margin:30px 0 10px">Créer un élève à l'accueil et encaisser en espèces</h3>
<p style="color:var(--muted);font-size:14px">Pour un élève sans compte : créez son compte, son inscription et encaissez le règlement en une seule fois. Le reçu officiel est émis et l'accès complet est activé immédiatement.</p>
<form method="POST" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="creer_eleve_especes">
<div class="grid2">
  <div class="f"><label>Nom complet <span class="req">*</span></label><input name="nom" required></div>
  <div class="f"><label>E-mail <span class="req">*</span></label><input type="email" name="email" required></div>
  <div class="f"><label>Téléphone</label><input name="telephone"></div>
  <div class="f"><label>Date de naissance</label><input type="date" name="date_naissance"></div>
  <div class="f"><label>Formation <span class="req">*</span></label>
    <select name="formation_id" required><option value="">Choisir…</option>
    <?php foreach ($formations as $f): if ((int)$f['actif'] === 0) continue; ?><option value="<?= (int)$f['id'] ?>"><?= e($f['titre']) ?> — <?= number_format((int)$f['prix'],0,',',' ') ?> FCFA</option><?php endforeach; ?>
    </select></div>
  <div class="f"><label>Site <span class="req">*</span></label><select name="site" required><option value="">Choisir…</option><option>Misséreté</option><option>Donoukin</option><option>Tokpota</option></select></div>
  <div class="f"><label>Niveau</label><select name="niveau"><option>Débutant</option><option>Intermédiaire</option><option>Avancé</option></select></div>
  <div class="f"><label>Mot de passe provisoire <span class="req">*</span></label><input name="mot_de_passe" required><p class="hint">10+ car., lettres et chiffres — à transmettre à l'élève, changement demandé à la connexion.</p></div>
  <div class="f"><label>Tuteur (nom)</label><input name="tuteur_nom"></div>
  <div class="f"><label>Tuteur (téléphone)</label><input name="tuteur_telephone"></div>
</div>
<button class="btn btn-primary" type="submit"><i class="fa-solid fa-money-bill-wave"></i> Créer l'élève et encaisser en espèces</button>
</form>

<h3 style="margin:32px 0 10px"><i class="fa-solid fa-receipt" style="color:var(--orange)"></i> Historique des paiements &amp; reçus</h3>
<form method="GET" action="dashboard_admin.php" class="hist-filters" style="grid-template-columns:2fr 1fr auto"><input type="hidden" name="onglet" value="paiements">
  <div class="f"><label>Recherche (élève, e-mail, référence, réf. client, n° reçu)</label><input name="pq" value="<?= e($payQ) ?>" placeholder="Ex : GOMA-2026, TXN…, nom d'élève"></div>
  <div class="f"><label>Statut</label><select name="pstatut"><option value="">Tous</option><?php foreach (['en_attente'=>'En attente','confirme'=>'Confirmé','refuse'=>'Refusé','echoue'=>'Échoué','rembourse'=>'Remboursé','initie'=>'Initié'] as $k=>$l): ?><option value="<?= e($k) ?>" <?= $payStatut===$k?'selected':'' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="f"><label>&nbsp;</label><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Filtrer</button></div>
</form>
<?php if (!$paiementsHistorique): ?><p class="empty">Aucun paiement trouvé.</p>
<?php else: ?><div class="table-wrap"><table><thead><tr><th>Date</th><th>Élève / formation</th><th>Montant</th><th>Mode / références</th><th>Statut</th><th>Reçu</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($paiementsHistorique as $ph): ?>
<tr><td><small><?= e(date('d/m/Y H:i', strtotime($ph['created_at']))) ?></small></td>
<td><strong><?= e($ph['eleve']) ?></strong><br><small style="color:var(--muted)"><?= e($ph['email']) ?><?= !empty($ph['formation']) ? ' · ' . e($ph['formation']) : '' ?></small></td>
<td><?= number_format((float)$ph['montant'],0,',',' ') ?> FCFA</td>
<td><span class="badge"><?= ($ph['mode_paiement'] ?? '') === 'especes' ? 'Espèces (accueil)' : 'Mobile Money' ?></span><br><small>Interne : <?= e($ph['reference'] ?? '—') ?></small><?php if (!empty($ph['reference_client'])): ?><br><small>Réf. client : <?= e($ph['reference_client']) ?></small><?php endif; ?></td>
<td><span class="journal-badge <?= in_array($ph['statut'], ['refuse','echoue','rembourse'], true) ? 'ERR' : ($ph['statut']==='en_attente' ? 'WARN' : '') ?>"><?= e(match ($ph['statut']) { 'confirme'=>'Confirmé', 'en_attente'=>'En attente', 'refuse'=>'Refusé', 'echoue'=>'Échoué', 'rembourse'=>'Remboursé', default=>$ph['statut'] }) ?></span></td>
<td><?php if ($ph['statut'] === 'confirme' && !empty($ph['numero_recu'])): ?><a class="link" href="generer_recu.php?id=<?= (int)$ph['id_paiement'] ?>"><i class="fa-solid fa-receipt"></i> <?= e($ph['numero_recu']) ?></a><?php elseif (!empty($ph['numero_recu'])): ?><small><?= e($ph['numero_recu']) ?></small><?php else: ?>—<?php endif; ?></td>
<td><?php if ($ph['statut'] === 'confirme'): ?><form method="POST" class="inline-form" data-confirm="Rembourser ce paiement et annuler l'inscription ? Le reçu ne sera plus valide et l'élève sera notifié." data-confirm-title="Rembourser le paiement" data-confirm-ok="Rembourser" data-confirm-variant="danger"><?= csrf_field() ?><input type="hidden" name="action" value="rembourser_paiement"><input type="hidden" name="id_paiement" value="<?= (int)$ph['id_paiement'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-rotate-left"></i> Rembourser</button></form><?php else: ?>—<?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?= admin_pagination($payPage, $payPages, fn($p) => admin_url_onglet('paiements', ['pq'=>$payQ,'pstatut'=>$payStatut,'ppage'=>$p])) ?>
<?php endif; ?>
</section>

<section id="p-formations" class="tab-panel panel"><h2>Formations, prix &amp; durées (catalogue public)</h2>
<p style="color:var(--muted)">Tout ce que vous modifiez ici (prix, durée en semaines, niveau, titre, description, visibilité) s'affiche immédiatement sur les pages <strong>Cours</strong> et <strong>détail de formation</strong> du site. Les nouvelles inscriptions utilisent le nouveau prix.</p>
<div class="table-wrap"><table><thead><tr><th>Formation</th><th>Prix (FCFA)</th><th>Durée</th><th>Niveau</th><th>Visible sur le site</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($formations as $f): ?><tr><td><strong><?= e($f['titre']) ?></strong><br><small style="color:var(--muted)"><?= e($f['discipline']) ?> · /<?= e($f['slug']) ?></small>
<details class="edit-box"><summary class="btn btn-edit btn-sm"><i class="fa-solid fa-pen"></i> Modifier</summary>
<form method="POST" class="edit-form"><?= csrf_field() ?><input type="hidden" name="id_formation" value="<?= (int)$f['id'] ?>">
<div class="grid2">
<div class="f"><label>Titre</label><input name="titre" required value="<?= e($f['titre']) ?>"></div>
<div class="f"><label>Discipline</label><input name="discipline" required value="<?= e($f['discipline']) ?>"></div>
<div class="f"><label>Prix (FCFA)</label><input type="number" name="prix" min="0" required value="<?= (int)$f['prix'] ?>" class="mini"></div>
<div class="f"><label>Durée (semaines)</label><input type="number" name="duree_semaines" min="1" max="104" required value="<?= (int)($f['duree_semaines'] ?? 12) ?>" class="mini"></div>
<div class="f"><label>Niveau</label><input name="niveau" value="<?= e($f['niveau'] ?? 'Débutant') ?>"></div>
<div class="f"><label><input type="checkbox" name="actif" style="width:auto;min-height:auto" <?= (int)$f['actif']?'checked':'' ?>> Visible sur le site public</label></div>
<div class="f full"><label>Description</label><textarea name="description" rows="2"><?= e($f['description'] ?? '') ?></textarea></div>
</div>
<div class="row-actions"><button class="btn btn-primary btn-sm" type="submit" name="action" value="maj_formation"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
<button class="btn btn-delete btn-sm" type="submit" name="action" value="supprimer_formation" formnovalidate data-confirm="Supprimer définitivement cette formation ? Refusé si des inscriptions/cours/séances y sont liés." data-confirm-title="Supprimer la formation" data-confirm-ok="Supprimer" data-confirm-variant="danger"><i class="fa-solid fa-trash"></i> Supprimer</button></div>
</form></details></td>
<td><strong style="color:var(--orange2);font-size:16px"><?= number_format((int)$f['prix'],0,',',' ') ?> FCFA</strong></td>
<td><?= (int)($f['duree_semaines'] ?? 12) ?> semaines</td><td><?= e($f['niveau'] ?? 'Débutant') ?></td>
<td><?= (int)$f['actif'] ? '<span class="badge"><i class="fa-solid fa-eye"></i> Publiée</span>' : '<span class="badge">Masquée</span>' ?></td>
<td><small style="color:var(--muted)">Modifier / Supprimer ci-dessus</small></td></tr><?php endforeach; ?>
</tbody></table></div>
<h3 style="margin:26px 0 12px">Nouvelle formation</h3>
<form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="nouvelle_formation">
<div class="grid2">
<div class="f"><label>Titre</label><input name="titre" required></div>
<div class="f"><label>Slug (url)</label><input name="slug" required placeholder="piano-avance"></div>
<div class="f"><label>Discipline</label><input name="discipline"></div>
<div class="f"><label>Prix FCFA</label><input name="prix" type="number" min="0" required></div>
<div class="f"><label>Durée (semaines)</label><input name="duree_semaines" type="number" min="1" max="104" value="12" required></div>
<div class="f"><label>Niveau</label><input name="niveau" value="Débutant"></div>
<div class="f full"><label>Description</label><textarea name="description" rows="2"></textarea></div></div>
<button class="btn btn-primary">Créer</button></form></section>

<section id="p-professeurs" class="tab-panel panel"><h2>Professeurs</h2>
<div class="table-wrap"><table><thead><tr><th>Nom</th><th>E-mail</th><th>Spécialité</th><th></th></tr></thead><tbody>
<?php foreach ($profs as $p): ?><tr><td><strong><?= e($p['nom']) ?></strong>
<details class="edit-box"><summary class="btn btn-edit btn-sm"><i class="fa-solid fa-pen"></i> Modifier</summary>
<form method="POST" class="edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="modifier_prof"><input type="hidden" name="id_user" value="<?= (int)$p['id'] ?>">
<div class="f"><label>Nom</label><input name="nom" required value="<?= e($p['nom']) ?>"></div>
<div class="f"><label>Téléphone</label><input name="telephone" value="<?= e($p['telephone'] ?? '') ?>"></div>
<div class="f"><label>Spécialité</label><input name="specialite" value="<?= e($p['specialite'] ?? '') ?>"></div>
<button class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button></form></details></td>
<td><?= e($p['email']) ?></td><td><?= e($p['specialite'] ?? '') ?></td>
<td><div class="row-actions">
<form method="POST" class="inline-form" data-confirm="<?= (int)$p['actif'] ? 'Désactiver ce compte professeur ? Il ne pourra plus se connecter.' : 'Réactiver ce compte professeur ?' ?>" data-confirm-title="<?= (int)$p['actif'] ? 'Désactiver le compte' : 'Réactiver le compte' ?>" data-confirm-ok="<?= (int)$p['actif'] ? 'Désactiver' : 'Réactiver' ?>" <?= (int)$p['actif'] ? 'data-confirm-variant="danger"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="toggle_actif"><input type="hidden" name="id_user" value="<?= (int)$p['id'] ?>"><input type="hidden" name="onglet" value="professeurs"><button class="btn btn-ghost btn-sm"><?= (int)$p['actif']?'Désactiver':'Réactiver' ?></button></form>
<form method="POST" class="inline-form" data-confirm="Réinitialiser le mot de passe de ce professeur ? Un mot de passe provisoire sera généré et ses sessions révoquées." data-confirm-title="Réinitialiser le mot de passe" data-confirm-ok="Réinitialiser"><?= csrf_field() ?><input type="hidden" name="action" value="reinitialiser_mdp"><input type="hidden" name="id_user" value="<?= (int)$p['id'] ?>"><input type="hidden" name="onglet" value="professeurs"><button class="btn btn-ghost btn-sm"><i class="fa-solid fa-key"></i> Réinit. MDP</button></form>
<form method="POST" class="inline-form" data-confirm="Supprimer ce professeur ? Refusé s'il a des cours/notes/séances." data-confirm-title="Supprimer le professeur" data-confirm-ok="Supprimer" data-confirm-variant="danger"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer_prof"><input type="hidden" name="id_user" value="<?= (int)$p['id'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-trash"></i> Supprimer</button></form>
</div></td></tr><?php endforeach; ?>
</tbody></table></div>
<h3 style="margin:26px 0 12px">Créer un compte professeur</h3>
<form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="creer_prof">
<div class="grid2">
<div class="f"><label>Nom</label><input name="nom" required></div>
<div class="f"><label>E-mail</label><input type="email" name="email" required></div>
<div class="f"><label>Téléphone</label><input name="telephone"></div>
<div class="f"><label>Spécialité</label><input name="specialite"></div>
<div class="f"><label>Mot de passe provisoire (10+ car.)</label><input name="mot_de_passe" required><p class="hint">À transmettre en main propre et à faire changer.</p></div>
</div><button class="btn btn-primary">Créer le professeur</button></form></section>

<section id="p-messages" class="tab-panel panel"><h2>Messages du site</h2>
<form method="GET" action="dashboard_admin.php" class="hist-filters" style="grid-template-columns:1fr auto"><input type="hidden" name="onglet" value="messages">
  <div class="f"><label>Recherche dans les messages</label><input name="mq" value="<?= e($msgQ) ?>" placeholder="Nom, e-mail, téléphone, contenu…"></div>
  <div class="f"><label>&nbsp;</label><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Rechercher</button></div>
</form>
<?php if (!$messages): ?><p class="empty">Aucun message.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Date</th><th>De</th><th>Message</th><th></th></tr></thead><tbody>
<?php foreach ($messages as $m): ?><tr><td><small><?= e(date('d/m/Y H:i', strtotime($m['created_at']))) ?></small></td><td><strong><?= e($m['nom']) ?></strong><br><small><?= e($m['email']) ?> <?= e($m['telephone'] ?? '') ?></small></td><td><?= e($m['message']) ?></td>
<td><div class="row-actions"><?php if (!(int)$m['traite']): ?><form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="message_traite"><input type="hidden" name="id_message" value="<?= (int)$m['id'] ?>"><button class="btn btn-ghost btn-sm">Marquer traité</button></form><?php else: ?><span class="badge">Traité</span><?php endif; ?>
<form method="POST" class="inline-form" data-confirm="Supprimer ce message de contact ?" data-confirm-title="Supprimer le message" data-confirm-ok="Supprimer" data-confirm-variant="danger"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer_message"><input type="hidden" name="id_message" value="<?= (int)$m['id'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-trash"></i> Supprimer</button></form></div></td></tr><?php endforeach; ?>
</tbody></table></div>
<?= admin_pagination($msgPage, $msgPages, fn($p) => admin_url_onglet('messages', ['mq'=>$msgQ,'mpage'=>$p])) ?>
<?php endif; ?></section>

<section id="p-eleves" class="tab-panel panel"><h2>Élèves</h2>
<form method="GET" action="dashboard_admin.php" class="hist-filters" style="grid-template-columns:1fr auto"><input type="hidden" name="onglet" value="eleves">
  <div class="f"><label>Recherche d'un élève</label><input name="eq" value="<?= e($eleveQ) ?>" placeholder="Nom, e-mail ou téléphone…"></div>
  <div class="f"><label>&nbsp;</label><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Rechercher</button></div>
</form>
<?php if (!$eleves): ?><p class="empty">Aucun élève trouvé.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Nom</th><th>Contact</th><th>Niveau</th><th>Compte</th><th></th></tr></thead><tbody>
<?php foreach ($eleves as $el): ?><tr><td><strong><?= e($el['nom']) ?></strong>
<details class="edit-box"><summary class="btn btn-edit btn-sm"><i class="fa-solid fa-pen"></i> Modifier</summary>
<form method="POST" class="edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="modifier_eleve"><input type="hidden" name="id_user" value="<?= (int)$el['id'] ?>">
<div class="f"><label>Nom</label><input name="nom" required value="<?= e($el['nom']) ?>"></div>
<div class="f"><label>Téléphone</label><input name="telephone" value="<?= e($el['telephone'] ?? '') ?>"></div>
<div class="f"><label>Niveau actuel</label><input name="niveau" value="<?= e($el['niveau_actuel'] ?? '') ?>"></div>
<div class="f"><label>Tuteur (nom)</label><input name="tuteur_nom" value="<?= e($el['tuteur_nom'] ?? '') ?>"></div>
<div class="f"><label>Tuteur (téléphone)</label><input name="tuteur_telephone" value="<?= e($el['tuteur_telephone'] ?? '') ?>"></div>
<button class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button></form></details></td>
<td><small><?= e($el['email']) ?><br><?= e($el['telephone'] ?? '') ?><?= !empty($el['tuteur_nom']) ? '<br>Tuteur : ' . e($el['tuteur_nom']) : '' ?></small></td><td><?= e($el['niveau_actuel'] ?? '') ?></td>
<td><span class="badge"><?= (int)$el['actif']?'Actif':'Désactivé' ?></span></td>
<td><div class="row-actions">
<form method="POST" class="inline-form" data-confirm="<?= (int)$el['actif'] ? 'Désactiver ce compte élève ? Il ne pourra plus se connecter.' : 'Réactiver ce compte élève ?' ?>" data-confirm-title="<?= (int)$el['actif'] ? 'Désactiver le compte' : 'Réactiver le compte' ?>" data-confirm-ok="<?= (int)$el['actif'] ? 'Désactiver' : 'Réactiver' ?>" <?= (int)$el['actif'] ? 'data-confirm-variant="danger"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="toggle_actif"><input type="hidden" name="id_user" value="<?= (int)$el['id'] ?>"><input type="hidden" name="onglet" value="eleves"><button class="btn btn-ghost btn-sm"><?= (int)$el['actif']?'Désactiver':'Réactiver' ?></button></form>
<form method="POST" class="inline-form" data-confirm="Réinitialiser le mot de passe de cet élève ? Un mot de passe provisoire sera généré et ses sessions révoquées." data-confirm-title="Réinitialiser le mot de passe" data-confirm-ok="Réinitialiser"><?= csrf_field() ?><input type="hidden" name="action" value="reinitialiser_mdp"><input type="hidden" name="id_user" value="<?= (int)$el['id'] ?>"><input type="hidden" name="onglet" value="eleves"><button class="btn btn-ghost btn-sm"><i class="fa-solid fa-key"></i> Réinit. MDP</button></form>
</div></td></tr><?php endforeach; ?>
</tbody></table></div>
<?= admin_pagination($elevePage, $elevePages, fn($p) => admin_url_onglet('eleves', ['eq'=>$eleveQ,'epage'=>$p])) ?>
<?php endif; ?>
<h3 style="margin:30px 0 12px">Créer un administrateur</h3>
<p style="color:var(--muted);font-size:14px">Plusieurs administrateurs peuvent gérer la plateforme. Chaque nouveau compte doit changer son mot de passe provisoire dans « Mon compte ».</p>
<form method="POST" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="creer_admin">
<div class="grid2">
  <div class="f"><label>Nom</label><input name="nom" required></div>
  <div class="f"><label>E-mail</label><input type="email" name="email" required></div>
  <div class="f"><label>Mot de passe provisoire (10+ car.)</label><input name="mot_de_passe" required><p class="hint">10 caractères minimum, lettres et chiffres.</p></div>
</div>
<button class="btn btn-primary"><i class="fa-solid fa-user-shield"></i> Créer l'administrateur</button></form>
</section>

<section id="p-historique" class="tab-panel panel">
  <h2><i class="fa-solid fa-clock-rotate-left" style="color:var(--orange)"></i> Historique des actions</h2>
  <p style="color:var(--muted)">Toutes les actions sensibles du site sont enregistrées (connexions, paiements, encaissements, inscriptions, modifications admin/prof, messages, sécurité) avec leur auteur, rôle, adresse IP et date.</p>
  <form method="GET" action="dashboard_admin.php" class="hist-filters"><input type="hidden" name="onglet" value="historique">
    <div class="f"><label>Recherche</label><input name="hq" value="<?= e($hQ) ?>" placeholder="Message, auteur, e-mail, IP, #id…"></div>
    <div class="f"><label>Niveau</label><select name="hniveau"><option value="">Tous</option><?php foreach (['INFO'=>'Info','WARN'=>'Avertissement','ERR'=>'Erreur'] as $k=>$l): ?><option value="<?= e($k) ?>" <?= $hNiveau===$k?'selected':'' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="f"><label>Catégorie</label><select name="hcategorie"><option value="">Toutes</option><?php foreach (journal_categories() as $c): ?><option value="<?= e($c) ?>" <?= $hCat===$c?'selected':'' ?>><?= e(ucfirst($c)) ?></option><?php endforeach; ?></select></div>
    <div class="f"><label>Auteur (nom ou #id)</label><input name="hacteur" value="<?= e($hActeur) ?>" placeholder="Ex : Koffi ou 3"></div>
    <div class="f"><label>&nbsp;</label><button class="btn btn-primary" type="submit" style="width:100%"><i class="fa-solid fa-filter"></i> Filtrer</button></div>
    <div class="f"><label>Du</label><input type="date" name="hdu" value="<?= e($hDu) ?>"></div>
    <div class="f"><label>Au</label><input type="date" name="hau" value="<?= e($hAu) ?>"></div>
    <div class="f" style="grid-column:span 2"><label>&nbsp;</label><div class="row-actions"><a class="btn btn-ghost" href="dashboard_admin.php?onglet=historique#historique"><i class="fa-solid fa-rotate-left"></i> Réinitialiser</a><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Appliquer les filtres</button></div></div>
  </form>
  <div class="hist-actions">
    <span class="badge"><?= number_format($histTotal,0,',',' ') ?> action(s) trouvée(s)</span>
    <a class="btn btn-ghost btn-sm" href="<?= e($histExportUrl) ?>"><i class="fa-solid fa-file-csv"></i> Exporter en CSV</a>
  </div>
  <?php if ($histErreur !== ''): ?><div class="alert alert-err"><?= e($histErreur) ?></div>
  <?php elseif (!$journal): ?><p class="empty">Aucune action ne correspond à ces filtres.</p>
  <?php else: ?><div class="table-wrap"><table><thead><tr><th>Date</th><th>Niveau</th><th>Catégorie</th><th>Auteur</th><th>IP</th><th>Message</th></tr></thead><tbody>
  <?php foreach ($journal as $j): ?>
  <tr><td><small style="white-space:nowrap"><?= e(date('d/m/Y H:i:s', strtotime($j['created_at']))) ?></small></td>
  <td><span class="journal-badge <?= e($j['niveau']) ?>"><?= e($j['niveau']) ?></span></td>
  <td><span class="journal-cat"><?= e($j['categorie']) ?></span></td>
  <td><small><strong><?= e($j['acteur'] ?? 'Système / visiteur') ?></strong><?php if (!empty($j['role'])): ?><br><?= e($j['role']) ?><?php endif; ?><?php if (!empty($j['id_utilisateur'])): ?> · #<?= (int)$j['id_utilisateur'] ?><?php endif; ?></small></td>
  <td><small><?= e($j['ip'] ?? '—') ?></small></td>
  <td class="journal-msg"><?= e($j['message']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?= admin_pagination($hPage, $histPages, $histUrl) ?>
  <?php endif; ?>
</section>
<?php pied_app(); ?>
