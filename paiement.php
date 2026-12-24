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
    $mode = 'mobile_money'; // Unique mode accepté : Mobile Money.
    $tel = trim($_POST['telephone_mm'] ?? '');
    $refDonnee = trim($_POST['reference_donnee'] ?? '');
    if ($dernier && $dernier['statut'] === 'en_attente') {
        $erreur = 'Une déclaration est déjà en attente de confirmation. Vous serez notifié dès sa validation par l\'administration.';
    } elseif (!valider_telephone($tel)) $erreur = 'Numéro Mobile Money invalide.';
    elseif ($refDonnee === '') $erreur = 'Indiquez la référence de la transaction Mobile Money (reçue par SMS/USSD).';
    else {
        // Montant et formation viennent du serveur (prix_snapshot), jamais du formulaire.
        $montant = (int) $insc['prix_snapshot'];
        $ref = generer_reference_paiement();
        $pdo->prepare("INSERT INTO paiements (montant,date_paiement,mode_paiement,telephone_mm,reference,statut,id_eleve,id_inscription) VALUES (?,?,?,?,?, 'en_attente', ?, ?)")
            ->execute([$montant, date('Y-m-d'), $mode, $tel ?: null, $ref, $idEleve, $idInsc]);
        $msgAdmin = "Paiement déclaré par {$_SESSION['nom']} : " . number_format($montant,0,',',' ') . " FCFA ($ref) — en attente de confirmation";
        $flashMsg = "Paiement déclaré (référence $ref). Statut : en attente de confirmation par l'administration.";
        notifier_admins($pdo, $msgAdmin, 'dashboard_admin.php#paiements');
        notifier_user($pdo, $idEleve, "Votre paiement ($ref) est en attente de confirmation par l'administration.", 'dashboard_eleve.php');
        journaliser("Paiement $ref statut=en_attente (déclaré par l'élève)");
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

  <?php $mmNumero = mobile_money_number(); $mmTel = mobile_money_tel_url(); ?>
  <div class="mm-card">
    <div class="mm-card-head"><i class="fa-solid fa-mobile-screen-button"></i> Numéro Mobile Money de l'école</div>
    <div class="mm-number-row">
      <strong class="mm-number"><?= e($mmNumero) ?></strong>
      <?php if ($mmTel): ?><a class="btn btn-ghost btn-sm" href="<?= e($mmTel) ?>"><i class="fa-solid fa-phone"></i> Appeler</a><?php endif; ?>
      <button class="btn btn-ghost btn-sm" type="button" data-copier="<?= e($mmNumero) ?>" onclick="if(navigator.clipboard){navigator.clipboard.writeText(this.dataset.copier);this.innerHTML='<i class=&quot;fa-solid fa-check&quot;></i> Copié'}"><i class="fa-regular fa-copy"></i> Copier</button>
    </div>
    <p>Paiement par Mobile Money uniquement : transférez exactement <strong><?= number_format((int)$insc['prix_snapshot'],0,',',' ') ?> FCFA</strong> à ce numéro, puis déclarez votre paiement ci-dessous avec la référence reçue par SMS/USSD.</p>
  </div>

  <?php if (!$enAttente): ?>
  <form method="POST" novalidate><?= csrf_field() ?>
    <input type="hidden" name="id_inscription" value="<?= (int)$idInsc ?>"><input type="hidden" name="action" value="declarer">
    <div class="f"><label for="tel">Votre numéro Mobile Money utilisé <span class="req">*</span></label><input id="tel" name="telephone_mm" required value="<?= e($prefTel) ?>" placeholder="+229 01 …"></div>
    <div class="f"><label for="ref">Référence de transaction Mobile Money <span class="req">*</span></label><input id="ref" name="reference_donnee" required value="<?= e($_POST['reference_donnee'] ?? '') ?>" placeholder="Ex. TXN… reçue par SMS">
      <p class="hint">Obligatoire : elle permet à l'administration de vérifier puis confirmer votre paiement.</p></div>
    <button class="btn btn-primary" type="submit" style="width:100%"><i class="fa-solid fa-paper-plane"></i> Payer <?= number_format((int)$insc['prix_snapshot'],0,',',' ') ?> FCFA</button>
  </form>
  <?php else: ?>
  <p style="margin-top:16px"><a class="btn btn-ghost" href="dashboard_eleve.php" style="width:100%"><i class="fa-solid fa-arrow-left"></i> Retour à mon espace</a></p>
  <?php endif; ?>

  <div class="status-note status-attente" style="margin-top:22px">
    <strong><i class="fa-solid fa-lock"></i> Pendant l'attente de confirmation :</strong> consultez votre tableau de bord et vos notifications pour suivre l'avancement de votre dossier.<br>
    <strong>Après confirmation et reçu :</strong> accès au planning de vos séances, évaluations du professeur et reçu officiel.
  </div>
  <p class="hint">Aucun montant n'est débité automatiquement par ce site : le transfert Mobile Money se fait vers le numéro de l'école affiché ci-dessus, ce formulaire sert à déclarer le paiement pour vérification.</p>
</section>
<?php pied_app(); ?>
