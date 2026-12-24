<?php
require_once __DIR__ . '/bootstrap.php';
auth_requise('eleve'); session_securiser();
$id = (int) $_SESSION['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    if ($action === 'lire_notifs') {
        $pdo->prepare("UPDATE notifications SET lu = 1 WHERE id_eleve = ?")->execute([$id]);
        $pdo->prepare("UPDATE notifications_utilisateur SET lu = 1 WHERE id_utilisateur = ?")->execute([$id]);
        flash('ok', 'Notifications marquées comme lues.');
    } elseif ($action === 'modifier_profil') {
        $nom = trim($_POST['nom'] ?? ''); $tel = trim($_POST['telephone'] ?? '');
        $dob = $_POST['date_naissance'] ?: null; $niv = trim($_POST['niveau'] ?? '');
        $tutNom = trim($_POST['tuteur_nom'] ?? ''); $tutTel = trim($_POST['tuteur_telephone'] ?? '');
        if ($nom === '') flash('err', 'Le nom est requis.');
        elseif ($tel !== '' && !valider_telephone($tel)) flash('err', 'Téléphone invalide.');
        elseif ($tutTel !== '' && !valider_telephone($tutTel)) flash('err', 'Téléphone du tuteur invalide.');
        else {
            $pdo->prepare("UPDATE utilisateurs SET nom=?, telephone=?, date_naissance=? WHERE id=?")->execute([$nom, $tel ?: null, $dob, $id]);
            $pdo->prepare("UPDATE eleves SET niveau_actuel=?, tuteur_nom=?, tuteur_telephone=? WHERE id=?")->execute([$niv, $tutNom ?: null, $tutTel ?: null, $id]);
            $_SESSION['nom'] = $nom;
            flash('ok', 'Profil mis à jour.');
        }
    } elseif ($action === 'annuler_inscription') {
        $idInsc = (int) ($_POST['id_inscription'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM inscriptions WHERE id_inscription=? AND id_eleve=?"); $st->execute([$idInsc, $id]); $insc = $st->fetch();
        $paye = $pdo->prepare("SELECT COUNT(*) FROM paiements WHERE id_inscription=? AND statut='confirme'"); $paye->execute([$idInsc]);
        if (!$insc || $insc['statut'] === 'confirmee' || (int)$paye->fetchColumn() > 0) flash('err', 'Annulation impossible : inscription confirmée ou déjà payée. Contactez l\'accueil.');
        else {
            $pdo->prepare("UPDATE inscriptions SET statut='annulee' WHERE id_inscription=?")->execute([$idInsc]);
            notifier_admins($pdo, "{$_SESSION['nom']} a annulé son inscription en attente.", 'dashboard_admin.php');
            flash('ok', 'Inscription annulée.');
        }
    }
    header('Location: dashboard_eleve.php'); exit;
}

$st = $pdo->prepare("SELECT u.*, e.niveau_actuel, e.tuteur_nom, e.tuteur_telephone FROM utilisateurs u JOIN eleves e ON e.id=u.id WHERE u.id=?");
$st->execute([$id]); $eleve = $st->fetch();

$st = $pdo->prepare("SELECT i.*, f.titre AS formation_titre FROM inscriptions i LEFT JOIN formations f ON f.id=i.formation_id WHERE i.id_eleve=? ORDER BY i.date_inscription DESC");
$st->execute([$id]); $inscriptions = $st->fetchAll();
foreach ($inscriptions as &$insc) {
    $s = $pdo->prepare("SELECT p.*, r.numero_recu FROM paiements p LEFT JOIN recus r ON r.id_paiement=p.id_paiement WHERE p.id_inscription=? ORDER BY p.created_at DESC LIMIT 1");
    $s->execute([$insc['id_inscription']]); $insc['dernier'] = $s->fetch();
}
unset($insc);
$aInscriptionConfirmee = (bool) array_filter($inscriptions, fn($i) => $i['statut'] === 'confirmee');

$st = $pdo->prepare("SELECT n.*, u.nom AS prof FROM notes n JOIN utilisateurs u ON u.id=n.id_professeur WHERE n.id_eleve=? ORDER BY n.created_at DESC LIMIT 20");
$st->execute([$id]); $notes = $st->fetchAll();

// Planning : uniquement pour les formations CONFIRMÉES (paiement confirmé = accès complet).
$planning = [];
if ($aInscriptionConfirmee) {
    $st = $pdo->prepare("SELECT edt.date_heure, edt.duree_minutes, edt.site_de_formation, c.intitule AS cours, u.nom AS prof
      FROM emplois_du_temps edt LEFT JOIN cours c ON c.id_cours=edt.id_cours JOIN utilisateurs u ON u.id=edt.id_professeur
      WHERE edt.formation_id IN (SELECT formation_id FROM inscriptions WHERE id_eleve=? AND statut='confirmee' AND formation_id IS NOT NULL)
        AND edt.date_heure >= ? ORDER BY edt.date_heure ASC LIMIT 10");
    $st->execute([$id, date('Y-m-d H:i:s')]); $planning = $st->fetchAll();
}

$st = $pdo->prepare("SELECT * FROM notifications WHERE id_eleve=? ORDER BY created_at DESC LIMIT 15");
$st->execute([$id]); $notifs = $st->fetchAll();
$nbNotifs = count(array_filter($notifs, fn($n) => (int)$n['lu'] === 0));
$moyenne = $notes ? round(array_sum(array_column($notes,'valeur'))/count($notes),2) : null;

entete_app('Mon espace', 'eleve');
?>
<section class="panel" style="margin-bottom:22px">
  <h2 class="serif" style="font-size:32px">Bonjour, <?= e($eleve['nom'] ?? $_SESSION['nom']) ?></h2>
  <p style="color:var(--muted)"><?= e($eleve['niveau_actuel'] ?? '') ?><?= !empty($eleve['tuteur_nom']) ? ' · Tuteur : ' . e($eleve['tuteur_nom']) : '' ?></p>
  <details class="edit-box"><summary class="btn btn-edit btn-sm"><i class="fa-solid fa-pen"></i> Modifier mon profil</summary>
    <form method="POST" class="edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="modifier_profil">
      <div class="grid2">
        <div class="f"><label>Nom complet</label><input name="nom" required value="<?= e($eleve['nom'] ?? '') ?>"></div>
        <div class="f"><label>Téléphone</label><input name="telephone" value="<?= e($eleve['telephone'] ?? '') ?>"></div>
        <div class="f"><label>Date de naissance</label><input type="date" name="date_naissance" value="<?= e($eleve['date_naissance'] ?? '') ?>"></div>
        <div class="f"><label>Niveau actuel</label><select name="niveau"><option <?= ($eleve['niveau_actuel']??'')==='Débutant'?'selected':'' ?>>Débutant</option><option <?= ($eleve['niveau_actuel']??'')==='Intermédiaire'?'selected':'' ?>>Intermédiaire</option><option <?= ($eleve['niveau_actuel']??'')==='Avancé'?'selected':'' ?>>Avancé</option></select></div>
        <div class="f"><label>Tuteur (nom)</label><input name="tuteur_nom" value="<?= e($eleve['tuteur_nom'] ?? '') ?>"></div>
        <div class="f"><label>Tuteur (téléphone)</label><input name="tuteur_telephone" value="<?= e($eleve['tuteur_telephone'] ?? '') ?>"></div>
      </div><button class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
    </form></details>
</section>
<div class="stats">
  <div class="stat"><b><?= $nbNotifs ?></b><span>Notifications non lues (cloche)</span></div>
  <div class="stat"><b><?= $moyenne !== null ? $moyenne . '/20' : '—' ?></b><span>Moyenne des évaluations</span></div>
  <div class="stat"><b><?= count($notes) ?></b><span>Évaluations</span></div>
  <div class="stat"><b><?= $aInscriptionConfirmee ? count($planning) : '—' ?></b><span>Séances à venir (après confirmation)</span></div>
</div>

<section class="panel" style="margin-bottom:22px"><h2>Mes inscriptions</h2>
<?php if (!$inscriptions): ?>
  <p class="empty">Aucune inscription pour le moment.<br><a class="btn btn-primary" href="inscription.php?nouvelle=1" style="margin-top:14px"><i class="fa-solid fa-plus"></i> Choisir une formation</a></p>
<?php else: ?><div class="table-wrap"><table><thead><tr><th>Formation</th><th>Site</th><th>Prix</th><th>Statut</th><th>Vos accès</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($inscriptions as $i): $d = $i['dernier'] ?: null; $sp = $d['statut'] ?? null; ?>
<tr><td><strong><?= e($i['formation_titre'] ?: $i['domaine_choisi']) ?></strong><br><small style="color:var(--muted)"><?= e($i['date_inscription']) ?></small></td>
<td><?= e($i['site'] ?? '—') ?></td><td><?= number_format((int)$i['prix_snapshot'],0,',',' ') ?> FCFA</td>
<td><span class="badge"><?= e(statut_inscription_libelle($i['statut'], $sp)) ?></span><?php if ($sp === 'en_attente'): ?><br><small style="color:#7A4A00"><i class="fa-solid fa-hourglass-half"></i> En attente de confirmation</small><?php elseif ($sp === 'confirme'): ?><br><small style="color:#146c2e"><i class="fa-solid fa-circle-check"></i> <?= e(statut_paiement_libelle($sp)) ?></small><?php endif; ?></td>
<td><small><?php if ($i['statut'] === 'confirmee'): ?>Planning, évaluations, reçu des actions <i class="fa-solid fa-check" style="color:#146c2e"></i><?php elseif ($i['statut'] === 'annulee'): ?>Aucun accès<small><?php else: ?>Tableau de bord et modification de votre déclaration. Planning et reçu après confirmation.<small><?php endif; ?></small></td>
<td><div class="row-actions">
<?php if ($sp === 'confirme' && !empty($d['numero_recu'])): ?>
  <a class="btn btn-ghost btn-sm" href="generer_recu.php?id=<?= (int)$d['id_paiement'] ?>"><i class="fa-solid fa-receipt"></i> Reçu <?= e($d['numero_recu']) ?></a>
<?php elseif ($i['statut'] !== 'annulee'): ?>
  <a class="btn btn-primary btn-sm" href="paiement.php?id=<?= (int)$i['id_inscription'] ?>"><i class="fa-solid fa-credit-card"></i> <?= $sp === 'en_attente' ? 'Ma déclaration' : ($sp === 'refuse' ? 'Déclarer à nouveau' : 'Payer') ?></a>
  <?php if ($sp === 'en_attente'): ?><a class="btn btn-edit btn-sm" href="paiement.php?id=<?= (int)$i['id_inscription'] ?>"><i class="fa-solid fa-pen"></i> Modifier</a><?php endif; ?>
  <?php if ($i['statut'] !== 'confirmee'): ?>
  <form method="POST" class="inline-form" onsubmit="return confirm('Annuler cette inscription ? Elle ne sera plus active.')"><?= csrf_field() ?><input type="hidden" name="action" value="annuler_inscription"><input type="hidden" name="id_inscription" value="<?= (int)$i['id_inscription'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-ban"></i> Annuler</button></form>
  <?php endif; ?>
<?php endif; ?>
</div></td></tr>
<?php endforeach; ?></tbody></table></div>
<p style="margin-top:14px"><a class="link" href="inscription.php?nouvelle=1"><i class="fa-solid fa-plus"></i> Ajouter une autre formation</a></p>
<?php endif; ?></section>

<div class="grid2" style="display:grid;gap:20px">
<section class="panel"><h2><i class="fa-solid fa-calendar-days" style="color:var(--orange)"></i> Prochaines séances</h2>
<?php if (!$aInscriptionConfirmee): ?><div class="status-note status-attente"><i class="fa-solid fa-lock"></i> Le planning de vos séances s'ouvre <strong>après confirmation de votre paiement</strong> par l'administration. En attendant, vous pouvez suivre l'état de votre déclaration dans « Mes inscriptions ».</div>
<?php elseif (!$planning): ?><p class="empty">Aucune séance publiée pour votre formation confirmée. Revenez bientôt.</p>
<?php else: ?><div class="table-wrap"><table><tbody>
<?php foreach ($planning as $p): ?><tr><td><strong><?= e($p['cours'] ?: 'Séance') ?></strong><br><small><?= e(date('d/m/Y à H:i', strtotime($p['date_heure']))) ?> · <?= (int)$p['duree_minutes'] ?> min</small></td><td><?= e($p['site_de_formation']) ?><br><small style="color:var(--muted)"><?= e($p['prof']) ?></small></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>

<section class="panel"><h2><i class="fa-solid fa-star" style="color:var(--orange)"></i> Mes évaluations</h2>
<?php if (!$notes): ?><p class="empty">Pas encore d'évaluation. Elles apparaîtront ici après confirmation de votre inscription et travail avec le professeur.</p>
<?php else: ?><div class="table-wrap"><table><tbody>
<?php foreach ($notes as $n): ?><tr><td><strong><?= e(number_format((float)$n['valeur'],2,',',' ')) ?>/20</strong><?= !empty($n['competence']) ? ' · ' . e($n['competence']) : '' ?><br><small style="color:var(--muted)"><?= e($n['commentaire'] ?? '') ?></small></td><td><small><?= e($n['prof']) ?><br><?= e(date('d/m/Y', strtotime($n['created_at']))) ?></small></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
</div>

<section class="panel" style="margin-top:22px"><h2>Notifications <?= $nbNotifs ? '<span class="badge">'.$nbNotifs.' nouvelle(s) — cloche en haut</span>' : '' ?></h2>
<?php if (!$notifs): ?><p class="empty">Aucune notification.</p>
<?php else: ?>
<ul style="list-style:none">
<?php foreach ($notifs as $n): ?><li style="padding:10px 0;border-top:1px solid var(--line)"><?= (int)$n['lu']===0 ? '<i class="fa-solid fa-circle" style="color:var(--orange);font-size:8px"></i> ' : '' ?><?= e($n['message']) ?> <small style="color:var(--muted)">— <?= e(date('d/m à H:i', strtotime($n['created_at']))) ?></small></li><?php endforeach; ?>
</ul>
<?php if ($nbNotifs): ?><form method="POST" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="lire_notifs"><button class="btn btn-ghost btn-sm" style="margin-top:12px"><i class="fa-solid fa-envelope-open"></i> Marquer tout comme lu</button></form><?php endif; ?>
<?php endif; ?></section>
<?php pied_app(); ?>
