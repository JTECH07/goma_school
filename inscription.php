<?php
require_once __DIR__ . '/bootstrap.php';
// Mode « nouvelle inscription » : un élève déjà connecté ajoute une formation sans recréer de compte.
$nouvelle = !empty($_SESSION['id']) && ($_SESSION['role'] ?? '') === 'eleve' && (isset($_GET['nouvelle']) || isset($_POST['nouvelle']));
if (!empty($_SESSION['id']) && !$nouvelle) { header('Location: ' . dashboard_pour_role($_SESSION['role'])); exit; }
$formations = formations_actives($pdo);
$preselection = trim((string) ($_POST['preselection'] ?? $_GET['formation'] ?? ''));
// Les pages Cours/Formation passent le slug de la formation : on le résout en ID pour présélectionner l'étape 2.
if ($preselection !== '' && !ctype_digit($preselection)) {
    foreach ($formations as $f) {
        if (($f['slug'] ?? '') === $preselection) { $preselection = (string) $f['id']; break; }
    }
}
$error = '';
$etape = ((int) ($_POST['etape'] ?? $_GET['etape'] ?? 1)) === 2 ? 2 : 1;

function rediriger_apres_inscription(int $idInsc, string $mode): void {
    if ($mode === 'especes') {
        flash('ok', 'Inscription enregistrée. Présentez-vous à l\'accueil pour régler en espèces : votre accès complet sera activé dès l\'encaissement.');
        header('Location: dashboard_eleve.php'); exit;
    }
    header('Location: paiement.php?id=' . $idInsc); exit;
}

if (!$nouvelle && $_SERVER['REQUEST_METHOD'] === 'GET' && $etape === 1) {
    unset($_SESSION['inscription_draft']); // nouveau départ à l'étape 1
}

// --- Élève connecté : ajout d'une formation (formulaire court) ---
if ($nouvelle && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    if (!taux_limite_autorise($pdo, 'inscription:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 60)) {
        flash('err', 'Trop d\'inscriptions depuis cette connexion. Réessayez dans une heure.');
        header('Location: dashboard_eleve.php'); exit;
    }
    taux_limite_noter($pdo, 'inscription:' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $fid = (int) ($_POST['formation_id'] ?? 0); $site = trim($_POST['site'] ?? '');
    $mode = ($_POST['mode_paiement'] ?? '') === 'especes' ? 'especes' : 'mobile_money';
    $formation = null; foreach ($formations as $f) if ((int)$f['id'] === $fid) $formation = $f;
    if (!$formation || !in_array($site, ['Misséreté','Donoukin','Tokpota'], true)) $error = 'Choisissez une formation et un site.';
    else {
        $uid = (int) $_SESSION['id'];
        $idInsc = creer_inscription_eleve($pdo, $uid, $formation, $site, $mode);
        notifier_nouvelle_inscription($pdo, $uid, $_SESSION['nom'], $formation, $site, $mode);
        journaliser("Inscription #$idInsc ajoutée par l'élève #$uid — {$formation['titre']} ($site, mode=$mode)", 'INFO', 'inscription');
        rediriger_apres_inscription($idInsc, $mode);
    }
}

// --- Inscription publique en deux étapes : 1) compte, 2) formation & paiement ---
if (!$nouvelle && $_SERVER['REQUEST_METHOD'] === 'POST' && $etape === 1) {
    csrf_verifier();
    if (!taux_limite_autorise($pdo, 'inscription:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 30, 60)) {
        $error = 'Trop de tentatives d\'inscription depuis cette connexion. Réessayez dans une heure.';
    } else {
    taux_limite_noter($pdo, 'inscription:' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $nom = trim($_POST['nom'] ?? ''); $email = trim(strtolower($_POST['email'] ?? ''));
    $tel = trim($_POST['telephone'] ?? ''); $dob = trim($_POST['date_naissance'] ?? '');
    $mdp = $_POST['mot_de_passe'] ?? ''; $conf = $_POST['confirmation'] ?? '';
    $preselection = trim((string) ($_POST['preselection'] ?? ''));
    if ($nom === '' || $email === '') $error = 'Veuillez indiquer votre nom et votre adresse e-mail.';
    elseif (!valider_email($email)) $error = 'Adresse e-mail invalide.';
    elseif ($dob !== '' && (strtotime($dob) === false || strtotime($dob) > time())) $error = 'Date de naissance invalide.';
    elseif ($tel !== '' && !valider_telephone($tel)) $error = 'Téléphone invalide.';
    elseif (!mdp_valide($mdp)) $error = 'Mot de passe trop faible : 10 caractères minimum, avec lettres et chiffres.';
    elseif ($mdp !== $conf) $error = 'Les mots de passe ne correspondent pas.';
    else {
        $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = ?"); $st->execute([$email]);
        if ($st->fetch()) $error = 'Cet e-mail est déjà utilisé. Connectez-vous ou réinitialisez votre mot de passe.';
        else {
            $_SESSION['inscription_draft'] = [
                'nom' => $nom, 'email' => $email, 'telephone' => $tel, 'date_naissance' => $dob,
                'mdp_hash' => password_hash($mdp, PASSWORD_DEFAULT), 'preselection' => $preselection,
            ];
            header('Location: inscription.php?etape=2'); exit;
        }
    }
    }
}

if (!$nouvelle && $_SERVER['REQUEST_METHOD'] === 'POST' && $etape === 2) {
    csrf_verifier();
    $draft = $_SESSION['inscription_draft'] ?? null;
    if (!$draft) { flash('err', 'Session expirée, recommencez votre inscription.'); header('Location: inscription.php'); exit; }
    $fid = (int) ($_POST['formation_id'] ?? 0); $site = trim($_POST['site'] ?? '');
    $niveau = trim($_POST['niveau'] ?? 'Débutant') ?: 'Débutant';
    $tuteurNom = trim($_POST['tuteur_nom'] ?? ''); $tuteurTel = trim($_POST['tuteur_telephone'] ?? '');
    $mode = ($_POST['mode_paiement'] ?? '') === 'especes' ? 'especes' : 'mobile_money';
    $formation = null; foreach ($formations as $f) if ((int)$f['id'] === $fid) $formation = $f;
    if (!$formation || !in_array($site, ['Misséreté','Donoukin','Tokpota'], true)) $error = 'Choisissez une formation et un site.';
    elseif ($tuteurTel !== '' && !valider_telephone($tuteurTel)) $error = 'Téléphone du tuteur invalide.';
    else {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = ?"); $st->execute([$draft['email']]);
            if ($st->fetch()) { $pdo->rollBack(); $error = 'Cet e-mail est déjà utilisé. Recommencez votre inscription.'; }
            else {
                $pdo->prepare("INSERT INTO utilisateurs (nom,email,telephone,mot_de_passe,date_naissance,role) VALUES (?,?,?,?,?, 'eleve')")
                    ->execute([$draft['nom'], $draft['email'], $draft['telephone'] ?: null, $draft['mdp_hash'], $draft['date_naissance'] ?: null]);
                $id = (int) $pdo->lastInsertId();
                $pdo->prepare("INSERT INTO eleves (id,tuteur_nom,tuteur_telephone,domaine_apprentissage,niveau_actuel) VALUES (?,?,?,?,?)")
                    ->execute([$id, $tuteurNom ?: null, $tuteurTel ?: null, $formation['discipline'], $niveau]);
                $idInsc = creer_inscription_eleve($pdo, $id, $formation, $site, $mode);
                $pdo->commit();
                unset($_SESSION['inscription_draft']);
                session_regenerate_id(true);
                $_SESSION['id'] = $id; $_SESSION['nom'] = $draft['nom']; $_SESSION['email'] = $draft['email']; $_SESSION['role'] = 'eleve';
                notifier_nouvelle_inscription($pdo, $id, $draft['nom'], $formation, $site, $mode);
                journaliser("Inscription élève #$idInsc créée par #$id — {$formation['titre']} ($site, mode=$mode)", 'INFO', 'inscription');
                rediriger_apres_inscription($idInsc, $mode);
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($ex->getMessage());
            $error = 'Une erreur est survenue, réessayez. Si le problème persiste, contactez l\'école.';
        }
    }
}

$draft = $_SESSION['inscription_draft'] ?? null;
if (!$nouvelle && $etape === 2 && !$draft) { header('Location: inscription.php'); exit; }
if ($etape === 2 && $draft) $preselection = (string) ($_POST['formation_id'] ?? ($draft['preselection'] ?? $preselection));

entete('Inscription', 'Créez votre compte élève GOMA School et choisissez votre formation et votre site.', 'inscription');
?>
<main class="auth-wrap"><div class="wrap">
<div class="auth-card">
  <h1><?= $nouvelle ? 'Nouvelle formation' : 'Inscription élève' ?></h1>
  <?php if ($nouvelle): ?>
  <p class="sub">Ajoutez une formation à votre compte existant : vous serez guidé vers le paiement ou l'accueil.</p>
  <?php elseif ($etape === 1): ?>
  <p class="sub">Étape 1 sur 2 — créez votre compte élève. Vous choisirez votre formation et votre mode de paiement à l'étape suivante.</p>
  <?php else: ?>
  <p class="sub">Étape 2 sur 2 — choisissez votre formation, votre site et votre mode de paiement.</p>
  <?php endif; ?>
  <?php if ($error): ?><div class="alert alert-err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if (!$formations): ?><div class="alert alert-info">Le catalogue des formations n'est pas encore publié. Contactez l'école via la page Contact.</div><?php endif; ?>

  <?php if (!$nouvelle): ?>
  <div class="steps" aria-label="Étapes de l'inscription">
    <span class="step-pill <?= $etape === 1 ? 'on' : 'done' ?>"><b><?= $etape === 1 ? '1' : '✓' ?></b> Mon compte</span>
    <span class="step-pill <?= $etape === 2 ? 'on' : '' ?>"><b>2</b> Formation &amp; paiement</span>
  </div>
  <?php endif; ?>

  <?php if ($nouvelle): ?>
  <form method="POST" action="inscription.php?nouvelle=1" novalidate><?= csrf_field() ?><input type="hidden" name="nouvelle" value="1">
    <div class="f"><label for="nf">Formation <span class="req">*</span></label>
      <select id="nf" name="formation_id" required><option value="">Choisir…</option>
      <?php foreach ($formations as $f): ?><option value="<?= (int)$f['id'] ?>" <?= (string)$f['id'] === (string)$preselection ? 'selected' : '' ?>><?= e($f['titre']) ?> — <?= number_format((int)$f['prix'],0,',',' ') ?> FCFA</option><?php endforeach; ?></select></div>
    <div class="f"><label for="ns">Site <span class="req">*</span></label>
      <select id="ns" name="site" required><option value="">Choisir…</option><option <?= ($_POST['site'] ?? '') === 'Misséreté' ? 'selected' : '' ?>>Misséreté</option><option <?= ($_POST['site'] ?? '') === 'Donoukin' ? 'selected' : '' ?>>Donoukin</option><option <?= ($_POST['site'] ?? '') === 'Tokpota' ? 'selected' : '' ?>>Tokpota</option></select></div>
    <?php $modeSel = ($_POST['mode_paiement'] ?? 'mobile_money') === 'especes' ? 'especes' : 'mobile_money'; ?>
    <div class="f"><label>Mode de paiement <span class="req">*</span></label>
      <div class="mode-grid">
        <label class="mode-card"><input type="radio" name="mode_paiement" value="mobile_money" required <?= $modeSel === 'mobile_money' ? 'checked' : '' ?>> <i class="fa-solid fa-mobile-screen-button"></i> <strong>Mobile Money en ligne</strong><br><small style="color:var(--muted)">Vous déclarez le paiement juste après, confirmation par l'administration.</small></label>
        <label class="mode-card"><input type="radio" name="mode_paiement" value="especes" <?= $modeSel === 'especes' ? 'checked' : '' ?>> <i class="fa-solid fa-money-bill-wave"></i> <strong>Espèces à l'accueil</strong><br><small style="color:var(--muted)">Vous payez sur place ; l'administration active votre accès après encaissement.</small></label>
      </div></div>
    <button class="btn btn-primary" type="submit" style="width:100%"><i class="fa-solid fa-arrow-right"></i> Continuer</button>
    <p class="sub" style="margin-top:16px"><a class="link" href="dashboard_eleve.php">← Retour à mon espace</a></p>
  </form>

  <?php elseif ($etape === 1): ?>
  <form method="POST" action="inscription.php" novalidate>
    <?= csrf_field() ?><input type="hidden" name="etape" value="1"><input type="hidden" name="preselection" value="<?= e($preselection) ?>">
    <div class="grid2">
      <div class="f"><label for="nom">Nom complet <span class="req">*</span></label><input id="nom" name="nom" required autocomplete="name" value="<?= e($_POST['nom'] ?? '') ?>"></div>
      <div class="f"><label for="telephone">Téléphone</label><input id="telephone" name="telephone" autocomplete="tel" value="<?= e($_POST['telephone'] ?? '') ?>"></div>
      <div class="f"><label for="email">E-mail <span class="req">*</span></label><input id="email" type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>"></div>
      <div class="f"><label for="dob">Date de naissance</label><input id="dob" type="date" name="date_naissance" value="<?= e($_POST['date_naissance'] ?? '') ?>"></div>
    </div>
    <div class="grid2">
      <div class="f"><label for="p1">Mot de passe <span class="req">*</span></label><input id="p1" type="password" name="mot_de_passe" required autocomplete="new-password">
        <p class="hint">10 caractères minimum, lettres et chiffres.</p></div>
      <div class="f"><label for="p2">Confirmation <span class="req">*</span></label><input id="p2" type="password" name="confirmation" required autocomplete="new-password"></div>
    </div>
    <button class="btn btn-primary" type="submit" style="width:100%">Continuer — Choisir ma formation <i class="fa-solid fa-arrow-right"></i></button>
    <p class="sub" style="margin-top:16px">Déjà inscrit ? <a class="link" href="login.php">Se connecter</a></p>
  </form>

  <?php else: ?>
  <p class="sub" style="margin-bottom:12px"><i class="fa-solid fa-circle-user" style="color:var(--orange)"></i> <strong><?= e($draft['nom']) ?></strong> — <?= e($draft['email']) ?> · <a class="link" href="inscription.php">Recommencer</a></p>
  <form method="POST" action="inscription.php?etape=2" novalidate>
    <?= csrf_field() ?><input type="hidden" name="etape" value="2">
    <div class="grid2">
      <div class="f"><label for="formation">Formation <span class="req">*</span></label>
        <select id="formation" name="formation_id" required>
          <option value="">Choisir…</option>
          <?php foreach ($formations as $f): ?>
          <option value="<?= (int)$f['id'] ?>" <?= (string)$f['id'] === (string)$preselection ? 'selected' : '' ?>><?= e($f['titre']) ?> — <?= number_format((int)$f['prix'],0,',',' ') ?> FCFA</option>
          <?php endforeach; ?>
        </select></div>
      <div class="f"><label for="site">Site <span class="req">*</span></label>
        <select id="site" name="site" required><option value="">Choisir…</option><option <?= ($_POST['site'] ?? '') === 'Misséreté' ? 'selected' : '' ?>>Misséreté</option><option <?= ($_POST['site'] ?? '') === 'Donoukin' ? 'selected' : '' ?>>Donoukin</option><option <?= ($_POST['site'] ?? '') === 'Tokpota' ? 'selected' : '' ?>>Tokpota</option></select></div>
      <div class="f"><label for="niveau">Niveau actuel</label>
        <select id="niveau" name="niveau"><option <?= ($_POST['niveau'] ?? 'Débutant') === 'Débutant' ? 'selected' : '' ?>>Débutant</option><option <?= ($_POST['niveau'] ?? '') === 'Intermédiaire' ? 'selected' : '' ?>>Intermédiaire</option><option <?= ($_POST['niveau'] ?? '') === 'Avancé' ? 'selected' : '' ?>>Avancé</option></select></div>
      <div class="f"><label>Parent / tuteur (si mineur)</label>
        <input name="tuteur_nom" placeholder="Nom du tuteur" value="<?= e($_POST['tuteur_nom'] ?? '') ?>" style="margin-bottom:8px">
        <input name="tuteur_telephone" placeholder="Téléphone du tuteur" value="<?= e($_POST['tuteur_telephone'] ?? '') ?>"></div>
    </div>
    <?php $modeSel = ($_POST['mode_paiement'] ?? 'mobile_money') === 'especes' ? 'especes' : 'mobile_money'; ?>
    <div class="f"><label>Mode de paiement <span class="req">*</span></label>
      <div class="mode-grid">
        <label class="mode-card"><input type="radio" name="mode_paiement" value="mobile_money" required <?= $modeSel === 'mobile_money' ? 'checked' : '' ?>> <i class="fa-solid fa-mobile-screen-button"></i> <strong>Mobile Money en ligne</strong><br><small style="color:var(--muted)">Vous déclarez le paiement à l'étape suivante, puis l'administration confirme.</small></label>
        <label class="mode-card"><input type="radio" name="mode_paiement" value="especes" <?= $modeSel === 'especes' ? 'checked' : '' ?>> <i class="fa-solid fa-money-bill-wave"></i> <strong>Espèces à l'accueil</strong><br><small style="color:var(--muted)">Vous payez sur place ; l'administration active votre accès après encaissement.</small></label>
      </div></div>
    <button class="btn btn-primary" type="submit" style="width:100%">Créer mon compte et continuer</button>
  </form>
  <?php endif; ?>
  <p class="hint" style="margin-top:14px">En créant votre compte, vous acceptez les <a class="link" href="conditions_inscription.php">conditions d'inscription</a>, la <a class="link" href="politique_confidentialite.php">politique de confidentialité</a> et les <a class="link" href="mentions_legales.php">mentions légales</a>.</p>
</div></div></main>
<?php pied(); ?>
