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

$paiementAccueil = ($insc['mode_paiement'] ?? 'mobile_money') === 'especes';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? 'declarer';
    $mode = 'mobile_money'; // Déclaration en ligne = Mobile Money uniquement.
    $tel = trim($_POST['telephone_mm'] ?? '');
    $refDonnee = trim($_POST['reference_donnee'] ?? '');
    if ($action !== 'declarer') {
        $erreur = 'Action non autorisée.';
        journaliser("Tentative d'action paiement non autorisée : $action", 'WARN', 'securite');
    } elseif ($paiementAccueil) {
        $erreur = 'Cette inscription est prévue pour un paiement en espèces à l\'accueil. Présentez-vous sur place pour régler : l\'administration activera votre accès après encaissement.';
        journaliser("Tentative de déclaration Mobile Money sur inscription espèces #$idInsc", 'WARN', 'paiement');
    } elseif ($dernier && $dernier['statut'] === 'en_attente') {
        $erreur = 'Une déclaration est déjà en attente de confirmation. Vous serez notifié dès sa validation par l\'administration.';
    } elseif (!valider_telephone($tel)) $erreur = 'Numéro Mobile Money invalide.';
    elseif ($refDonnee === '') $erreur = 'Indiquez la référence de la transaction Mobile Money (reçue par SMS/USSD).';
    else {
        // Vérifie que la référence client n'a pas déjà servi (anti-doublon de déclaration).
        $chk = $pdo->prepare("SELECT COUNT(*) FROM paiements WHERE reference_client = ? AND statut IN ('en_attente','confirme')");
        $chk->execute([$refDonnee]);
        if ((int) $chk->fetchColumn() > 0) {
            $erreur = 'Cette référence de transaction a déjà été utilisée pour un paiement. Vérifiez votre SMS/USSD.';
            journaliser("Référence client déjà utilisée (inscription #$idInsc) : $refDonnee", 'WARN', 'paiement');
        } else {
            // Montant et formation viennent du serveur (prix_snapshot), jamais du formulaire.
            $montant = (int) $insc['prix_snapshot'];
            $ref = generer_reference_paiement();
            $pdo->prepare("INSERT INTO paiements (montant,date_paiement,mode_paiement,telephone_mm,reference,reference_client,statut,id_eleve,id_inscription) VALUES (?,?,?,?,?,?, 'en_attente', ?, ?)")
                ->execute([$montant, date('Y-m-d'), $mode, $tel ?: null, $ref, $refDonnee, $idEleve, $idInsc]);
            notifier_admins($pdo, "Paiement déclaré par {$_SESSION['nom']} : " . number_format($montant,0,',',' ') . " FCFA — réf. client $refDonnee ($ref) — en attente de confirmation", 'dashboard_admin.php#paiements');
            notifier_user($pdo, $idEleve, "Votre paiement ($ref) est en attente de confirmation par l'administration.", 'dashboard_eleve.php');
            journaliser("Paiement $ref déclaré par l'élève #$idEleve (inscription #$idInsc, $montant FCFA, réf. client $refDonnee, tél. $tel)", 'INFO', 'paiement');
            flash('ok', "Paiement déclaré (référence $ref). Statut : en attente de confirmation par l'administration.");
            header('Location: dashboard_eleve.php'); exit;
        }
    }
}
$enAttente = $dernier && $dernier['statut'] === 'en_attente';
$etape = ($_SERVER['REQUEST_METHOD'] === 'POST' || (int) ($_GET['etape'] ?? 1) === 2) ? 2 : 1;
$prefTel = $enAttente ? ($dernier['telephone_mm'] ?? '') : ($_POST['telephone_mm'] ?? '');
$mmNumero = mobile_money_number(); $mmTel = mobile_money_tel_url();
$montantFormate = number_format((int)$insc['prix_snapshot'], 0, ',', ' ');
entete_app('Paiement', 'eleve');
?>
<section class="panel" style="max-width:660px;margin:auto">
  <h2><i class="fa-solid fa-credit-card" style="color:var(--orange)"></i> Payer ma formation</h2>
  <p style="color:var(--muted);margin:8px 0 4px"><strong style="color:var(--rouge2)"><?= e($insc['formation_titre'] ?: $insc['domaine_choisi']) ?></strong><?= !empty($insc['site']) ? ' · ' . e($insc['site']) : '' ?><br>
  Montant fixé par l'école : <strong style="color:var(--orange2)"><?= $montantFormate ?> FCFA</strong></p>
  <?php if ($erreur): ?><div class="alert alert-err" role="alert"><?= e($erreur) ?></div><?php endif; ?>

  <?php if ($paiementAccueil): ?>
    <div class="status-note status-attente" role="status"><i class="fa-solid fa-money-bill-wave"></i> <strong>Paiement en espèces à l'accueil</strong><br>Cette inscription se règle sur place. Présentez-vous à l'accueil de l'école : après encaissement, l'administration activera votre accès complet et votre reçu officiel. Vous serez notifié automatiquement.</div>
    <p style="margin-top:16px"><a class="btn btn-ghost" href="dashboard_eleve.php" style="width:100%"><i class="fa-solid fa-arrow-left"></i> Retour à mon espace</a></p>
  <?php elseif ($enAttente): ?>
    <div class="status-note status-attente" role="status"><i class="fa-solid fa-hourglass-half"></i> <strong>En attente de confirmation</strong> — déclaration <?= e($dernier['reference']) ?> reçue<?= !empty($dernier['reference_client']) ? ' (réf. transaction ' . e($dernier['reference_client']) . ')' : '' ?>. L'administration vérifie puis confirme : vous recevrez un reçu officiel et votre inscription passera en « Confirmée ».</div>
    <p style="margin-top:16px"><a class="btn btn-ghost" href="dashboard_eleve.php" style="width:100%"><i class="fa-solid fa-arrow-left"></i> Retour à mon espace</a></p>
  <?php else: ?>
    <div class="steps" aria-label="Étapes du paiement">
      <span class="step-pill <?= $etape === 1 ? 'on' : 'done' ?>"><b><?= $etape === 1 ? '1' : '✓' ?></b> Numéro &amp; montant</span>
      <span class="step-pill <?= $etape === 2 ? 'on' : '' ?>"><b>2</b> Déclarer le paiement</span>
    </div>

    <?php if ($dernier && $dernier['statut'] === 'refuse'): ?>
      <div class="status-note status-refuse" role="alert"><i class="fa-solid fa-circle-exclamation"></i> Votre dernière déclaration a été <strong>refusée</strong>. Vous pouvez déclarer un nouveau paiement ci-dessous ou contacter l'accueil.</div>
    <?php endif; ?>

    <div class="mm-card<?= $etape === 2 ? ' compact' : '' ?>">
      <div class="mm-card-head"><i class="fa-solid fa-mobile-screen-button"></i> Numéro Mobile Money de l'école</div>
      <div class="mm-number-row">
        <strong class="mm-number"><?= e($mmNumero) ?></strong>
        <?php if ($mmTel): ?><a class="btn btn-ghost btn-sm" href="<?= e($mmTel) ?>"><i class="fa-solid fa-phone"></i> Appeler</a><?php endif; ?>
        <button class="btn btn-ghost btn-sm" type="button" data-copier="<?= e($mmNumero) ?>" onclick="if(navigator.clipboard){navigator.clipboard.writeText(this.dataset.copier);this.innerHTML='<i class=&quot;fa-solid fa-check&quot;></i> Copié'}"><i class="fa-regular fa-copy"></i> Copier</button>
      </div>
      <?php if ($etape === 1): ?><p>Paiement par Mobile Money uniquement : transférez exactement <strong><?= $montantFormate ?> FCFA</strong> à ce numéro, puis continuez pour indiquer votre numéro et la référence reçue par SMS/USSD.</p><?php endif; ?>
    </div>

    <?php if ($etape === 1): ?>
      <a class="btn btn-primary" href="paiement.php?id=<?= (int)$idInsc ?>&amp;etape=2" style="width:100%">J'ai transféré — Continuer <i class="fa-solid fa-arrow-right"></i></a>
      <p class="hint" style="margin-top:10px">Aucun montant n'est débité automatiquement par ce site : le transfert se fait vers le numéro de l'école affiché ci-dessus.</p>
    <?php else: ?>
      <form method="POST" novalidate><?= csrf_field() ?>
        <input type="hidden" name="id_inscription" value="<?= (int)$idInsc ?>">
        <input type="hidden" name="action" value="declarer">
        <input type="hidden" name="etape" value="2">
        <div class="f"><label for="tel">Votre numéro Mobile Money utilisé <span class="req">*</span></label><input id="tel" name="telephone_mm" required value="<?= e($prefTel) ?>" placeholder="+229 01 …"></div>
        <div class="f"><label for="ref">Référence de transaction Mobile Money <span class="req">*</span></label><input id="ref" name="reference_donnee" required value="<?= e($_POST['reference_donnee'] ?? '') ?>" placeholder="Ex. TXN… reçue par SMS">
          <p class="hint">Obligatoire : elle permet à l'administration de vérifier puis confirmer votre paiement.</p></div>
        <button class="btn btn-primary" type="submit" style="width:100%"><i class="fa-solid fa-paper-plane"></i> Payer <?= $montantFormate ?> FCFA</button>
      </form>
      <p style="margin-top:12px"><a class="link" href="paiement.php?id=<?= (int)$idInsc ?>"><i class="fa-solid fa-arrow-left"></i> Retour à l'étape 1</a></p>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php pied_app(); ?>
