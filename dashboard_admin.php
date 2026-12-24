<?php
require_once __DIR__ . '/bootstrap.php';
auth_requise('admin'); session_securiser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'confirmer_paiement' || $action === 'refuser_paiement') {
            $idP = (int) ($_POST['id_paiement'] ?? 0);
            $st = $pdo->prepare("SELECT * FROM paiements WHERE id_paiement=? AND statut='en_attente'"); $st->execute([$idP]); $p = $st->fetch();
            if (!$p) flash('err', 'Paiement introuvable ou déjà traité.');
            elseif ($action === 'refuser_paiement') {
                $pdo->prepare("UPDATE paiements SET statut='refuse' WHERE id_paiement=?")->execute([$idP]);
                notifier($pdo, (int)$p['id_eleve'], 'Votre paiement déclaré a été refusé (vérification impossible). Contactez l\'accueil.');
                flash('ok', 'Paiement refusé, élève notifié.');
            } else {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE paiements SET statut='confirme' WHERE id_paiement=?")->execute([$idP]);
                $numero = generer_numero_recu($idP);
                $pdo->prepare("INSERT INTO recus (numero_recu,id_paiement) VALUES (?,?)")->execute([$numero, $idP]);
                $pdo->prepare("UPDATE inscriptions SET statut='confirmee' WHERE id_inscription=?")->execute([$p['id_inscription']]);
                $pdo->commit();
                notifier($pdo, (int)$p['id_eleve'], "Paiement confirmé Reçu $numero émis. Votre inscription est validée !");
                journaliser("Admin: paiement confirmé #$idP reçu=$numero");
                flash('ok', "Paiement confirmé, reçu $numero émis.");
            }
        } elseif ($action === 'encaisser_especes') {
            try {
                $recu = encaisser_especes($pdo, (int) ($_POST['id_inscription'] ?? 0), 'admin guichet');
                flash('ok', "Paiement espèces encaissé, reçu {$recu['numero_recu']} émis — inscription confirmée et accès complet activé.");
            } catch (RuntimeException $ex) {
                flash('err', $ex->getMessage());
            }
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
                        $pdo->prepare("INSERT INTO utilisateurs (nom,email,telephone,date_naissance,mot_de_passe,role) VALUES (?,?,?,?,?, 'eleve')")
                            ->execute([$nom, $email, $tel ?: null, $dob ?: null, password_hash($mdp, PASSWORD_DEFAULT)]);
                        $uid = (int) $pdo->lastInsertId();
                        $pdo->prepare("INSERT INTO eleves (id,tuteur_nom,tuteur_telephone,domaine_apprentissage,niveau_actuel) VALUES (?,?,?,?,?)")
                            ->execute([$uid, $tutNom ?: null, $tutTel ?: null, $formation['discipline'], $niveau]);
                        $idInsc = creer_inscription_eleve($pdo, $uid, $formation, $site, 'especes');
                        $recu = encaisser_especes($pdo, $idInsc, 'création élève accueil');
                        $pdo->commit();
                        notifier_profs_formation($pdo, $fid, 'Nouvel élève inscrit à votre formation : ' . $nom, 'dashboard_prof.php');
                        flash('ok', "Élève créé, paiement espèces encaissé, reçu {$recu['numero_recu']} émis — accès complet activé. Identifiant : $email — transmettez-lui le mot de passe provisoire saisi.");
                    } catch (Throwable $ex) {
                        if ($pdo->inTransaction()) $pdo->rollBack();
                        throw $ex;
                    }
                }
            }
        } elseif ($action === 'creer_prof') {
            $nom = trim($_POST['nom'] ?? ''); $email = trim(strtolower($_POST['email'] ?? ''));
            $mdp = $_POST['mot_de_passe'] ?? ''; $spec = trim($_POST['specialite'] ?? '');
            if ($nom === '' || !valider_email($email) || !mdp_valide($mdp)) flash('err', 'Données professeur invalides (mot de passe : 10+ car., lettres et chiffres).');
            else {
                $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE email=?"); $st->execute([$email]);
                if ($st->fetch()) flash('err', 'E-mail déjà utilisé.');
                else {
                    $pdo->beginTransaction();
                    $pdo->prepare("INSERT INTO utilisateurs (nom,email,telephone,mot_de_passe,role) VALUES (?,?,?,?,'professeur')")
                        ->execute([$nom, $email, trim($_POST['telephone'] ?? '') ?: null, password_hash($mdp, PASSWORD_DEFAULT)]);
                    $pid = (int) $pdo->lastInsertId();
                    $pdo->prepare("INSERT INTO professeurs (id,specialite) VALUES (?,?)")->execute([$pid, $spec]);
                    $pdo->commit();
                    notifier_user($pdo, $pid, 'Bienvenue ! Votre compte professeur GOMA School est créé — connectez-vous et changez votre mot de passe provisoire.', 'login.php');
                    flash('ok', 'Professeur créé (notification envoyée sur son espace). Transmettez-lui ses identifiants en toute sécurité.');
                }
            }
        } elseif ($action === 'maj_formation') {
            $fid = (int) ($_POST['id_formation'] ?? 0); $prix = (int) ($_POST['prix'] ?? -1);
            $duree = max(1, min(104, (int) ($_POST['duree_semaines'] ?? 12)));
            $titre = trim($_POST['titre'] ?? ''); $disc = trim($_POST['discipline'] ?? '');
            $actif = isset($_POST['actif']) ? 1 : 0;
            if ($fid <= 0 || $prix < 0 || $titre === '' || $disc === '') flash('err', 'Formation invalide (titre, discipline et prix requis).');
            else { $pdo->prepare("UPDATE formations SET titre=?, discipline=?, description=?, niveau=?, prix=?, duree_semaines=?, actif=? WHERE id=?")
                ->execute([$titre, $disc, trim($_POST['description'] ?? ''), trim($_POST['niveau'] ?? 'Débutant'), $prix, $duree, $actif, $fid]);
                flash('ok', 'Formation mise à jour — visible immédiatement sur les pages Cours du site.'); }
        } elseif ($action === 'supprimer_formation') {
            $fid = (int) ($_POST['id_formation'] ?? 0);
            $n = 0;
            foreach (['inscriptions','cours','emplois_du_temps'] as $t) { $s = $pdo->prepare("SELECT COUNT(*) FROM $t WHERE formation_id=?"); $s->execute([$fid]); $n += (int)$s->fetchColumn(); }
            if ($n > 0) flash('err', "Suppression refusée : $n enregistrement(s) lié(s) (inscriptions/cours/séances). Désactivez plutôt la formation (cases à cocher), elle disparaîtra du site public.");
            else { $pdo->prepare("DELETE FROM formations WHERE id=?")->execute([$fid]); flash('ok', 'Formation supprimée.'); }
        } elseif ($action === 'nouvelle_formation') {
            $titre = trim($_POST['titre'] ?? ''); $slug = trim(preg_replace('/[^a-z0-9]+/i', '-', strtolower($_POST['slug'] ?? '')), '-');
            $prix = (int) ($_POST['prix'] ?? -1); $disc = trim($_POST['discipline'] ?? $titre);
            $duree = max(1, min(104, (int) ($_POST['duree_semaines'] ?? 12)));
            if ($titre === '' || $slug === '' || $prix < 0) flash('err', 'Formation invalide (titre, slug, prix requis).');
            else { $pdo->prepare("INSERT INTO formations (slug,titre,discipline,description,niveau,prix,duree_semaines) VALUES (?,?,?,?,?,?,?)")
                ->execute([$slug, $titre, $disc, trim($_POST['description'] ?? ''), trim($_POST['niveau'] ?? 'Débutant'), $prix, $duree]); flash('ok', 'Formation créée et publiée sur le site.'); }
        } elseif ($action === 'modifier_prof') {
            $uid = (int) ($_POST['id_user'] ?? 0); $nom = trim($_POST['nom'] ?? '');
            if ($nom === '' || ($tel = trim($_POST['telephone'] ?? '')) && !valider_telephone($tel)) flash('err', 'Nom ou téléphone invalide.');
            else {
                $pdo->prepare("UPDATE utilisateurs SET nom=?, telephone=? WHERE id=? AND role='professeur'")->execute([$nom, $tel ?: null, $uid]);
                $pdo->prepare("UPDATE professeurs SET specialite=? WHERE id=?")->execute([trim($_POST['specialite'] ?? ''), $uid]);
                flash('ok', 'Professeur modifié.');
            }
        } elseif ($action === 'supprimer_prof') {
            $uid = (int) ($_POST['id_user'] ?? 0);
            $n = 0;
            foreach (["SELECT COUNT(*) FROM cours WHERE id_professeur=?" => $uid, "SELECT COUNT(*) FROM notes WHERE id_professeur=?" => $uid, "SELECT COUNT(*) FROM emplois_du_temps WHERE id_professeur=?" => $uid] as $q => $v) { $s = $pdo->prepare($q); $s->execute([$v]); $n += (int)$s->fetchColumn(); }
            if ($n > 0) flash('err', "Suppression refusée : ce professeur a $n cours/notes/séances. Désactivez son compte plutôt.");
            else { $pdo->beginTransaction(); $pdo->prepare("DELETE FROM professeurs WHERE id=?")->execute([$uid]); $pdo->prepare("DELETE FROM utilisateurs WHERE id=? AND role='professeur'")->execute([$uid]); $pdo->commit(); flash('ok', 'Professeur supprimé.'); }
        } elseif ($action === 'modifier_eleve') {
            $uid = (int) ($_POST['id_user'] ?? 0); $nom = trim($_POST['nom'] ?? '');
            if ($nom === '') flash('err', 'Le nom est requis.');
            else {
                $pdo->prepare("UPDATE utilisateurs SET nom=?, telephone=? WHERE id=? AND role='eleve'")->execute([$nom, trim($_POST['telephone'] ?? '') ?: null, $uid]);
                $pdo->prepare("UPDATE eleves SET niveau_actuel=?, tuteur_nom=?, tuteur_telephone=? WHERE id=?")->execute([trim($_POST['niveau'] ?? ''), trim($_POST['tuteur_nom'] ?? '') ?: null, trim($_POST['tuteur_telephone'] ?? '') ?: null, $uid]);
                flash('ok', 'Élève modifié.');
            }
        } elseif ($action === 'toggle_actif') {
            $uid = (int) ($_POST['id_user'] ?? 0);
            if ($uid !== (int) $_SESSION['id']) { $pdo->prepare("UPDATE utilisateurs SET actif = 1 - actif WHERE id=? AND role!='admin'")->execute([$uid]); flash('ok', 'Compte mis à jour.'); }
            else flash('err', 'Vous ne pouvez pas désactiver votre propre compte admin.');
        } elseif ($action === 'message_traite') {
            $pdo->prepare("UPDATE messages_contact SET traite=1 WHERE id=?")->execute([(int)($_POST['id_message'] ?? 0)]); flash('ok', 'Message marqué traité.');
        } elseif ($action === 'supprimer_message') {
            $pdo->prepare("DELETE FROM messages_contact WHERE id=?")->execute([(int)($_POST['id_message'] ?? 0)]); flash('ok', 'Message supprimé.');
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage()); flash('err', 'Erreur (la formation existe peut-être déjà).');
    }
    header('Location: dashboard_admin.php#' . match($action){'confirmer_paiement','refuser_paiement','encaisser_especes','creer_eleve_especes'=>'paiements','creer_prof','modifier_prof','supprimer_prof'=>'professeurs','maj_formation','nouvelle_formation','supprimer_formation'=>'formations','message_traite','supprimer_message'=>'messages',default=>'eleves'});
    exit;
}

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
$messages = $pdo->query("SELECT * FROM messages_contact ORDER BY created_at DESC LIMIT 30")->fetchAll();
$eleves = $pdo->query("SELECT u.id,u.nom,u.email,u.telephone,u.actif,e.niveau_actuel,e.tuteur_nom,e.tuteur_telephone FROM utilisateurs u JOIN eleves e ON e.id=u.id ORDER BY u.nom LIMIT 100")->fetchAll();
$aEncaisser = $pdo->query("SELECT i.*, u.nom AS eleve, u.email, f.titre AS formation,
  (SELECT p.statut FROM paiements p WHERE p.id_inscription=i.id_inscription ORDER BY p.created_at DESC, p.id_paiement DESC LIMIT 1) AS dernier_statut,
  (SELECT p.reference FROM paiements p WHERE p.id_inscription=i.id_inscription ORDER BY p.created_at DESC, p.id_paiement DESC LIMIT 1) AS derniere_ref
  FROM inscriptions i JOIN utilisateurs u ON u.id=i.id_eleve LEFT JOIN formations f ON f.id=i.formation_id
  WHERE i.statut='en_attente_paiement'
    AND NOT EXISTS (SELECT 1 FROM paiements p2 WHERE p2.id_inscription=i.id_inscription AND p2.statut='confirme')
  ORDER BY i.created_at DESC LIMIT 100")->fetchAll();

entete_app('Administration', 'admin');
?>
<div class="stats"><?php foreach ($stats as $k=>$v): ?><div class="stat"><b><?= is_int($v)?number_format($v,0,',',' '):$v ?></b><span><?= e($k) ?></span></div><?php endforeach; ?></div>

<section id="p-accueil" class="tab-panel on panel"><h2>Activité récente</h2><p style="color:var(--muted)">Utilisez les onglets : paiements à vérifier en priorité, catalogue des formations, création des comptes professeurs, messages du site.</p>
<?php if ($enAttente): ?><p style="margin-top:14px"><span class="badge"><?= count($enAttente) ?> paiement(s) en attente</span> <a class="link" href="#paiements" onclick="document.querySelector('[data-tab=paiements]').click()">Aller vérifier →</a></p><?php endif; ?></section>

<section id="p-paiements" class="tab-panel panel"><h2>Paiements déclarés à vérifier (Mobile Money)</h2>
<?php if (!$enAttente): ?><p class="empty">Aucun paiement en attente.</p>
<?php else: ?><div class="table-wrap"><table><thead><tr><th>Élève / formation</th><th>Montant</th><th>Mode / référence</th><th>Déclaré le</th><th>Décision</th></tr></thead><tbody>
<?php foreach ($enAttente as $p): ?><tr><td><strong><?= e($p['eleve']) ?></strong><br><small><?= e($p['formation'] ?? '') ?></small></td>
<td><?= number_format((float)$p['montant'],0,',',' ') ?> FCFA</td><td><i class="fa-solid fa-mobile-screen-button"></i> Mobile Money · <?= e($p['reference'] ?? '—') ?><br><small><?= e($p['telephone_mm'] ?? '') ?></small></td><td><?= e(date('d/m/Y H:i', strtotime($p['created_at']))) ?></td>
<td><form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="confirmer_paiement"><input type="hidden" name="id_paiement" value="<?= (int)$p['id_paiement'] ?>"><button class="btn btn-primary btn-sm">Confirmer + reçu</button></form>
<form method="POST" class="inline-form" onsubmit="return confirm('Refuser ce paiement ?')"><?= csrf_field() ?><input type="hidden" name="action" value="refuser_paiement"><input type="hidden" name="id_paiement" value="<?= (int)$p['id_paiement'] ?>"><button class="btn btn-danger btn-sm">Refuser</button></form></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>

<h3 style="margin:30px 0 10px"><i class="fa-solid fa-money-bill-wave" style="color:var(--orange)"></i> Paiements en espèces à l'accueil</h3>
<p style="color:var(--muted);font-size:14px">Encaissez sur place : le paiement est confirmé immédiatement, le reçu officiel est émis et l'élève reçoit son accès complet. Aucun paiement en espèces n'est déclaré par l'élève lui-même.</p>
<?php if (!$aEncaisser): ?><p class="empty">Aucune inscription en attente de paiement.</p>
<?php else: ?><div class="table-wrap"><table style="margin-top:14px"><thead><tr><th>Élève</th><th>Formation / site</th><th>Montant</th><th>Paiement prévu</th><th>Encaissement</th></tr></thead><tbody>
<?php foreach ($aEncaisser as $i): $modeAccueil = ($i['mode_paiement'] ?? 'mobile_money') === 'especes'; ?>
<tr><td><strong><?= e($i['eleve']) ?></strong><br><small style="color:var(--muted)"><?= e($i['email']) ?></small></td>
<td><?= e($i['formation'] ?? $i['domaine_choisi']) ?><br><small style="color:var(--muted)"><?= e($i['site'] ?? '') ?></small></td>
<td><?= number_format((int)$i['prix_snapshot'],0,',',' ') ?> FCFA</td>
<td><span class="badge"><?= $modeAccueil ? '<i class="fa-solid fa-money-bill-wave"></i> Espèces à l\'accueil' : '<i class="fa-solid fa-mobile-screen-button"></i> Mobile Money en ligne' ?></span><?php if (($i['dernier_statut'] ?? '') === 'en_attente'): ?><br><small style="color:#7A4A00">Déclaration <?= e($i['derniere_ref'] ?? '') ?> en attente</small><?php endif; ?></td>
<td><form method="POST" class="inline-form" onsubmit="return confirm('Encaisser ce paiement en espèces ? Un reçu sera émis immédiatement et l\'accès élève activé.')"><?= csrf_field() ?><input type="hidden" name="action" value="encaisser_especes"><input type="hidden" name="id_inscription" value="<?= (int)$i['id_inscription'] ?>"><button class="btn btn-primary btn-sm"><i class="fa-solid fa-money-bill-wave"></i> Encaisser espèces + reçu</button></form></td></tr>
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
  <div class="f"><label>Mot de passe provisoire <span class="req">*</span></label><input name="mot_de_passe" required><p class="hint">10+ car., lettres et chiffres — à transmettre à l'élève.</p></div>
  <div class="f"><label>Tuteur (nom)</label><input name="tuteur_nom"></div>
  <div class="f"><label>Tuteur (téléphone)</label><input name="tuteur_telephone"></div>
</div>
<button class="btn btn-primary" type="submit"><i class="fa-solid fa-money-bill-wave"></i> Créer l'élève et encaisser en espèces</button>
</form>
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
<button class="btn btn-delete btn-sm" type="submit" name="action" value="supprimer_formation" formnovalidate onclick="return confirm('Supprimer définitivement cette formation ? Refusé si des inscriptions/cours/séances y sont liés.')"><i class="fa-solid fa-trash"></i> Supprimer</button></div>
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
<form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_actif"><input type="hidden" name="id_user" value="<?= (int)$p['id'] ?>"><button class="btn btn-ghost btn-sm"><?= (int)$p['actif']?'Désactiver':'Réactiver' ?></button></form>
<form method="POST" class="inline-form" onsubmit="return confirm('Supprimer ce professeur ? Refusé s\'il a des cours/notes/séances.')"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer_prof"><input type="hidden" name="id_user" value="<?= (int)$p['id'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-trash"></i> Supprimer</button></form>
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
<?php if (!$messages): ?><p class="empty">Aucun message.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Date</th><th>De</th><th>Message</th><th></th></tr></thead><tbody>
<?php foreach ($messages as $m): ?><tr><td><small><?= e(date('d/m/Y H:i', strtotime($m['created_at']))) ?></small></td><td><strong><?= e($m['nom']) ?></strong><br><small><?= e($m['email']) ?> <?= e($m['telephone'] ?? '') ?></small></td><td><?= e($m['message']) ?></td>
<td><div class="row-actions"><?php if (!(int)$m['traite']): ?><form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="message_traite"><input type="hidden" name="id_message" value="<?= (int)$m['id'] ?>"><button class="btn btn-ghost btn-sm">Marquer traité</button></form><?php else: ?><span class="badge">Traité</span><?php endif; ?>
<form method="POST" class="inline-form" onsubmit="return confirm('Supprimer ce message ?')"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer_message"><input type="hidden" name="id_message" value="<?= (int)$m['id'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-trash"></i> Supprimer</button></form></div></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>

<section id="p-eleves" class="tab-panel panel"><h2>Élèves</h2>
<div class="table-wrap"><table><thead><tr><th>Nom</th><th>Contact</th><th>Niveau</th><th>Compte</th><th></th></tr></thead><tbody>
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
<td><form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_actif"><input type="hidden" name="id_user" value="<?= (int)$el['id'] ?>"><button class="btn btn-ghost btn-sm"><?= (int)$el['actif']?'Désactiver':'Réactiver' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<?php pied_app(); ?>
