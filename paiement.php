<?php
require_once __DIR__ . '/bootstrap.php';
auth_requise('eleve'); session_securiser();
$idEleve = (int) $_SESSION['id'];
$idInsc = (int) ($_GET['id'] ?? $_POST['id_inscription'] ?? 0);
$erreur = '';

$st = $pdo->prepare("SELECT i.*, f.titre AS formation_titre FROM inscriptions i LEFT JOIN formations f ON f.id=i.formation_id WHERE i.id_inscription=? AND i.id_eleve=?");
$st->execute([$idInsc, $idEleve]); $insc = $st->fetch();
if (!$insc) { flash('err', 'Inscription introuvable.'); header('Location: dashboard_eleve.php'); exit; }
if ($insc['statut'] === 'annulee') { flash('err', 'Cette inscription est annulée.'); header('Location: dashboard_eleve.php'); exit; }

$st = $pdo->prepare("SELECT p.*, r.numero_recu FROM paiements p LEFT JOIN recus r ON r.id_paiement=p.id_paiement WHERE p.id_inscription=? ORDER BY p.created_at DESC LIMIT 1");
$st->execute([$idInsc]); $dernier = $st->fetch();
if ($dernier && $dernier['statut'] === 'confirme') {
    flash('ok', 'Paiement déjà confirmé. Voici votre reçu.');
    header('Location: generer_recu.php?id=' . (int) $dernier['id_paiement']); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? 'declarer';
    if ($action === 'supprimer_declaration') {
        if ($dernier && $dernier['statut'] === 'en_attente') {
            $pdo->prepare("DELETE FROM paiements WHERE id_paiement=? AND id_eleve=?")->execute([$dernier['id_paiement'], $idEleve]);
            notifier_admins($pdo, "{$_SESSION['nom']} a supprimé sa déclaration de paiement en attente.", 'dashboard_admin.php#paiements');
            flash('ok', 'Déclaration supprimée. Vous pouvez déclarer un nouveau paiement.');
        } else flash('err', 'Aucune déclaration en attente à supprimer.');
        header('Location: paiement.php?id=' . $idInsc); exit;
    }
    $mode = 'mobile_money'; // Unique mode accepté : Mobile Money.
    $tel = trim($_POST['telephone_mm'] ?? '');
    $refDonnee = trim($_POST['reference_donnee'] ?? '');
    if (!valider_telephone($tel)) $erreur = 'Numéro Mobile Money invalide.';
    elseif ($refDonnee === '') $erreur = 'Indiquez la référence de la transaction Mobile Money (reçue par SMS/USSD).';
    else {
        // Montant et formation viennent du serveur (prix_snapshot), jamais du formulaire.
        $montant = (int) $insc['prix_snapshot'];
        if ($dernier && $dernier['statut'] === 'en_attente') {
            // Modification de la déclaration en cours (référence interne conservée).
            $ref = $dernier['reference'];
            $pdo->prepare("UPDATE paiements SET mode_paiement=?, telephone_mm=?, date_paiement=? WHERE id_paiement=? AND statut='en_attente'")
                ->execute([$mode, $tel ?: null, date('Y-m-d'), $dernier['id_paiement']]);
            $msgAdmin = "Déclaration modifiée par {$_SESSION['nom']} ($ref) — toujours en attente de confirmation";
            $flashMsg = "Déclaration mise à jour (référence $ref). Statut : en attente de confirmation.";
        } else {
            $ref = generer_reference_paiement();
            $pdo->prepare("INSERT INTO paiements (montant,date_paiement,mode_paiement,telephone_mm,reference,statut,id_eleve,id_inscription) VALUES (?,?,?,?,?, 'en_attente', ?, ?)")
                ->execute([$montant, date('Y-m-d'), $mode, $tel ?: null, $ref, $idEleve, $idInsc]);
            $msgAdmin = "Paiement déclaré par {$_SESSION['nom']} : " . number_format($montant,0,',',' ') . " FCFA ($ref) — en attente de confirmation";
            $flashMsg = "Paiement déclaré (référence $ref). Statut : en attente de confirmation par l'administration.";
        }
        notifier_admins($pdo, $msgAdmin, 'dashboard_admin.php#paiements');
        notifier_user($pdo, $idEleve, "Votre paiement ($ref) est en attente de confirmation par l'administration.", 'dashboard_eleve.php');
        journaliser("Paiement $ref statut=en_attente (déclaré/modifié par l'élève)");
        flash('ok', $flashMsg);
        header('Location: dashboard_eleve.php'); exit;
    }
}
$enAttente = $dernier && $dernier['statut'] === 'en_attente';
$prefTel = $enAttente ? ($dernier['telephone_mm'] ?? '') : ($_POST['telephone_mm'] ?? '');
entete_app('Paiement', 'eleve');
?>
<section class="panel" style="max-width:660px;margin:auto">
  <h2><i class="fa-solid fa-credit-card" style="color:var(--orange)"></i> Payer ma formation</h2>
  <p style="color:var(--muted);margin:10px 0 4px"><strong style="color:var(--rouge2)"><?= e($insc['formation_titre'] ?: $insc['domaine_choisi']) ?></strong><?= !empty($insc['site']) ? ' · ' . e($insc['site']) : '' ?><br>
  Montant fixé par l'école : <strong style="color:var(--orange2)"><?= number_format((int)$insc['prix_snapshot'],0,',',' ') ?> FCFA</strong></p>

  <?php if ($enAttente): ?>
    <div class="status-note status-attente" role="status"><i class="fa-solid fa-hourglass-half"></i> <strong>En attente de confirmation</strong> — déclaration <?= e($dernier['reference']) ?> reçue. L'administration vérifie puis confirme : vous recevrez un reçu officiel et votre inscription passera en « Confirmée ».</div>
  <?php elseif ($dernier && $dernier['statut'] === 'refuse'): ?>
    <div class="status-note status-refuse" role="alert"><i class="fa-solid fa-circle-exclamation"></i> Votre dernière déclaration a été <strong>refusée</strong> (vérification impossible). Vous pouvez déclarer un nouveau paiement ci-dessous ou contacter l'accueil.</div>
  <?php endif; ?>
  <?php if ($erreur): ?><div class="alert alert-err"><?= e($erreur) ?></div><?php endif; ?>

  <form method="POST" novalidate><?= csrf_field() ?>
    <input type="hidden" name="id_inscription" value="<?= (int)$idInsc ?>"><input type="hidden" name="action" value="declarer">
    <div class="status-note status-ok" style="margin-top:0"><i class="fa-solid fa-mobile-screen-button"></i> <strong>Paiement par Mobile Money uniquement.</strong><br>Effectuez le transfert vers le numéro de l'école, puis indiquez ci-dessous votre numéro et la référence de transaction reçue par SMS/USSD.</div>
    <div class="f"><label for="tel">Numéro Mobile Money utilisé <span class="req">*</span></label><input id="tel" name="telephone_mm" required value="<?= e($prefTel) ?>" placeholder="+229 01 …"></div>
    <div class="f"><label for="ref">Référence de transaction Mobile Money <span class="req">*</span></label><input id="ref" name="reference_donnee" required value="<?= e($_POST['reference_donnee'] ?? '') ?>" placeholder="Ex. TXN… reçue par SMS">
      <p class="hint">Obligatoire : elle permet à l'administration de vérifier puis confirmer votre paiement.</p></div>
    <button class="btn btn-primary" type="submit" style="width:100%"><i class="fa-solid fa-paper-plane"></i> <?= $enAttente ? 'Mettre à jour ma déclaration' : 'Déclarer le paiement de ' . number_format((int)$insc['prix_snapshot'],0,',',' ') . ' FCFA' ?></button>
  </form>
  <?php if ($enAttente): ?>
  <form method="POST" style="margin-top:12px" onsubmit="return confirm('Supprimer cette déclaration en attente ?')"><?= csrf_field() ?>
    <input type="hidden" name="id_inscription" value="<?= (int)$idInsc ?>"><input type="hidden" name="action" value="supprimer_declaration">
    <button class="btn btn-delete" type="submit" style="width:100%"><i class="fa-solid fa-trash"></i> Supprimer ma déclaration en attente</button></form>
  <?php endif; ?>

  <div class="status-note status-attente" style="margin-top:22px">
    <strong><i class="fa-solid fa-lock"></i> Pendant l'attente de confirmation, vous pouvez :</strong> consulter votre tableau de bord, vos notifications<?= $enAttente ? ', modifier ou supprimer votre déclaration' : '' ?>.<br>
    <strong>Après confirmation et reçu :</strong> accès au planning de vos séances, évaluations du professeur et reçu officiel.
  </div>
  <p class="hint">Aucun montant n'est débité automatiquement par ce site : le transfert Mobile Money se fait vers le numéro de l'école, ce formulaire sert à déclarer le paiement pour vérification.</p>
</section>
<?php pied_app(); ?>
