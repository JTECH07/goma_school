<?php
require_once __DIR__ . '/bootstrap.php';
// Mode « nouvelle inscription » : un élève déjà connecté ajoute une formation sans recréer de compte.
$nouvelle = !empty($_SESSION['id']) && ($_SESSION['role'] ?? '') === 'eleve' && (isset($_GET['nouvelle']) || isset($_POST['nouvelle']));
if (!empty($_SESSION['id']) && !$nouvelle) { header('Location: ' . dashboard_pour_role($_SESSION['role'])); exit; }
$formations = formations_actives($pdo);
$preselection = $_GET['formation'] ?? ($_POST['formation_id'] ?? '');
$error = '';
if ($nouvelle && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $fid = (int) ($_POST['formation_id'] ?? 0); $site = trim($_POST['site'] ?? '');
    $formation = null; foreach ($formations as $f) if ((int)$f['id'] === $fid) $formation = $f;
    if (!$formation || !in_array($site, ['Misséreté','Donoukin','Tokpota'], true)) $error = 'Choisissez une formation et un site.';
    else {
        $uid = (int) $_SESSION['id'];
        $pdo->prepare("INSERT INTO inscriptions (date_inscription,domaine_choisi,formation_id,site,prix_snapshot,statut,id_eleve) VALUES (?,?,?,?,?, 'en_attente_paiement', ?)")
            ->execute([date('Y-m-d'), $formation['discipline'], $fid, $site, (int)$formation['prix'], $uid]);
        $idInsc = (int) $pdo->lastInsertId();
        notifier($pdo, $uid, 'Nouvelle inscription : « ' . $formation['titre'] . ' » en attente de paiement.');
        notifier_admins($pdo, 'Nouvelle formation choisie par ' . $_SESSION['nom'] . ' : ' . $formation['titre'] . ' (' . $site . ')', 'dashboard_admin.php');
        notifier_profs_formation($pdo, $fid, 'Nouvel élève pour votre formation : ' . $_SESSION['nom'], 'dashboard_prof.php');
        header('Location: paiement.php?id=' . $idInsc); exit;
    }
}
if (!$nouvelle && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $nom = trim($_POST['nom'] ?? ''); $email = trim(strtolower($_POST['email'] ?? ''));
    $tel = trim($_POST['telephone'] ?? ''); $dob = $_POST['date_naissance'] ?? '';
    $mdp = $_POST['mot_de_passe'] ?? ''; $conf = $_POST['confirmation'] ?? '';
    $fid = (int) ($_POST['formation_id'] ?? 0); $site = trim($_POST['site'] ?? '');
    $niveau = trim($_POST['niveau'] ?? 'Débutant');
    $tuteurNom = trim($_POST['tuteur_nom'] ?? ''); $tuteurTel = trim($_POST['tuteur_telephone'] ?? '');
    $formation = null;
    foreach ($formations as $f) if ((int) $f['id'] === $fid) $formation = $f;
    if ($nom === '' || $email === '' || $mdp === '' || !$formation || !in_array($site, ['Misséreté','Donoukin','Tokpota'], true))
        $error = 'Veuillez remplir les champs obligatoires et choisir une formation et un site.';
    elseif (!valider_email($email)) $error = 'Adresse e-mail invalide.';
    elseif ($dob !== '' && strtotime($dob) > time()) $error = 'Date de naissance invalide.';
    elseif (!mdp_valide($mdp)) $error = 'Mot de passe trop faible : 10 caractères minimum, avec lettres et chiffres.';
    elseif ($mdp !== $conf) $error = 'Les mots de passe ne correspondent pas.';
    elseif ($tel !== '' && !valider_telephone($tel)) $error = 'Téléphone invalide.';
    else {
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = ?"); $st->execute([$email]);
            if ($st->fetch()) { $pdo->rollBack(); $error = 'Cet e-mail est déjà utilisé. Connectez-vous ou réinitialisez votre mot de passe.'; }
            else {
                $pdo->prepare("INSERT INTO utilisateurs (nom,email,telephone,mot_de_passe,date_naissance,role) VALUES (?,?,?,?,?,'eleve')")
                    ->execute([$nom, $email, $tel ?: null, password_hash($mdp, PASSWORD_DEFAULT), $dob ?: null]);
                $id = (int) $pdo->lastInsertId();
                $pdo->prepare("INSERT INTO eleves (id,tuteur_nom,tuteur_telephone,domaine_apprentissage,niveau_actuel) VALUES (?,?,?,?,?)")
                    ->execute([$id, $tuteurNom ?: null, $tuteurTel ?: null, $formation['discipline'], $niveau]);
                $pdo->prepare("INSERT INTO inscriptions (date_inscription,domaine_choisi,formation_id,site,prix_snapshot,statut,id_eleve) VALUES (?,?,?,?,?, 'en_attente_paiement', ?)")
                    ->execute([date('Y-m-d'), $formation['discipline'], $fid, $site, (int) $formation['prix'], $id]);
                $idInsc = (int) $pdo->lastInsertId();
                $pdo->commit();
                session_regenerate_id(true);
                $_SESSION['id'] = $id; $_SESSION['nom'] = $nom; $_SESSION['email'] = $email; $_SESSION['role'] = 'eleve';
                notifier($pdo, $id, 'Bienvenue à GOMA School ! Votre inscription « ' . $formation['titre'] . ' » est en attente de paiement.');
                notifier_admins($pdo, 'Nouvelle inscription : ' . $nom . ' — ' . $formation['titre'] . ' (' . $site . ')', 'dashboard_admin.php');
                notifier_profs_formation($pdo, $fid, 'Nouvel élève inscrit à votre formation : ' . $nom, 'dashboard_prof.php');
                journaliser('Inscription élève créée #' . $idInsc);
                header('Location: paiement.php?id=' . $idInsc); exit;
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($ex->getMessage());
            $error = 'Une erreur est survenue, réessayez. Si le problème persiste, contactez l\'école.';
        }
    }
}
entete('Inscription', 'Créez votre compte élève GOMA School et choisissez votre formation et votre site.', 'inscription');
?>
<main class="auth-wrap"><div class="wrap">
<div class="auth-card">
  <h1><?= $nouvelle ? 'Nouvelle formation' : 'Inscription élève' ?></h1>
  <p class="sub"><?= $nouvelle ? 'Ajoutez une formation à votre compte existant : vous serez guidé vers le paiement.' : 'Créez votre compte, choisissez votre formation : vous serez guidé vers le paiement. Les comptes professeur sont créés par l\'administration.' ?></p>
  <?php if ($error): ?><div class="alert alert-err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if (!$formations): ?><div class="alert alert-info">Le catalogue des formations n'est pas encore publié. Contactez l'école via la page Contact.</div><?php endif; ?>
  <?php if ($nouvelle): ?>
  <form method="POST" action="inscription.php?nouvelle=1" novalidate><?= csrf_field() ?><input type="hidden" name="nouvelle" value="1">
    <div class="f"><label for="nf">Formation <span class="req">*</span></label>
      <select id="nf" name="formation_id" required><option value="">Choisir…</option>
      <?php foreach ($formations as $f): ?><option value="<?= (int)$f['id'] ?>" <?= (string)$f['id'] === (string)$preselection ? 'selected' : '' ?>><?= e($f['titre']) ?> — <?= number_format((int)$f['prix'],0,',',' ') ?> FCFA</option><?php endforeach; ?></select></div>
    <div class="f"><label for="ns">Site <span class="req">*</span></label>
      <select id="ns" name="site" required><option value="">Choisir…</option><option>Misséreté</option><option>Donoukin</option><option>Tokpota</option></select></div>
    <button class="btn btn-primary" type="submit" style="width:100%"><i class="fa-solid fa-arrow-right"></i> Continuer vers le paiement</button>
    <p class="sub" style="margin-top:16px"><a class="link" href="dashboard_eleve.php">← Retour à mon espace</a></p>
  </form>
  <?php else: ?>
  <form method="POST" action="inscription.php" novalidate>
    <?= csrf_field() ?>
    <div class="grid2">
      <div class="f"><label for="nom">Nom complet <span class="req">*</span></label><input id="nom" name="nom" required autocomplete="name" value="<?= e($_POST['nom'] ?? '') ?>"></div>
      <div class="f"><label for="telephone">Téléphone</label><input id="telephone" name="telephone" autocomplete="tel" value="<?= e($_POST['telephone'] ?? '') ?>"></div>
      <div class="f"><label for="email">E-mail <span class="req">*</span></label><input id="email" type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>"></div>
      <div class="f"><label for="dob">Date de naissance</label><input id="dob" type="date" name="date_naissance" value="<?= e($_POST['date_naissance'] ?? '') ?>"></div>
    </div>
    <div class="grid2">
      <div class="f"><label for="formation">Formation <span class="req">*</span></label>
        <select id="formation" name="formation_id" required>
          <option value="">Choisir…</option>
          <?php foreach ($formations as $f): ?>
          <option value="<?= (int)$f['id'] ?>" <?= (string)$f['id'] === (string)$preselection ? 'selected' : '' ?>><?= e($f['titre']) ?> — <?= number_format((int)$f['prix'],0,',',' ') ?> FCFA</option>
          <?php endforeach; ?>
        </select></div>
      <div class="f"><label for="site">Site <span class="req">*</span></label>
        <select id="site" name="site" required><option value="">Choisir…</option><option>Misséreté</option><option>Donoukin</option><option>Tokpota</option></select></div>
      <div class="f"><label for="niveau">Niveau actuel</label>
        <select id="niveau" name="niveau"><option>Débutant</option><option>Intermédiaire</option><option>Avancé</option></select></div>
      <div class="f"><label>Parent / tuteur (si mineur)</label>
        <input name="tuteur_nom" placeholder="Nom du tuteur" value="<?= e($_POST['tuteur_nom'] ?? '') ?>" style="margin-bottom:8px">
        <input name="tuteur_telephone" placeholder="Téléphone du tuteur" value="<?= e($_POST['tuteur_telephone'] ?? '') ?>"></div>
    </div>
    <div class="grid2">
      <div class="f"><label for="p1">Mot de passe <span class="req">*</span></label><input id="p1" type="password" name="mot_de_passe" required autocomplete="new-password">
        <p class="hint">10 caractères minimum, lettres et chiffres.</p></div>
      <div class="f"><label for="p2">Confirmation <span class="req">*</span></label><input id="p2" type="password" name="confirmation" required autocomplete="new-password"></div>
    </div>
    <button class="btn btn-primary" type="submit" style="width:100%">Créer mon compte et continuer</button>
    <p class="sub" style="margin-top:16px">Déjà inscrit ? <a class="link" href="login.php">Se connecter</a></p>
  </form>
  <?php endif; ?>
</div></div></main>
<?php pied(); ?>
