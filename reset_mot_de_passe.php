<?php
require_once __DIR__ . '/bootstrap.php';
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$erreur = ''; $succes = false; $valide = false; $userId = null;
if ($token !== '') {
    $st = $pdo->prepare("SELECT * FROM reset_mdp WHERE token_hash = ? AND utilise = 0 AND expire_at > ?");
    $st->execute([hash('sha256', $token), date('Y-m-d H:i:s')]);
    $r = $st->fetch();
    if ($r) { $valide = true; $userId = (int) $r['id_user']; }
    else $erreur = 'Ce lien est invalide ou a expiré. Faites une nouvelle demande.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valide) {
    csrf_verifier();
    $mdp = $_POST['mot_de_passe'] ?? ''; $conf = $_POST['confirmation'] ?? '';
    if (!mdp_valide($mdp)) $erreur = 'Mot de passe trop faible : 10 caractères minimum, lettres et chiffres.';
    elseif ($mdp !== $conf) $erreur = 'Les mots de passe ne correspondent pas.';
    else {
        // Révocation des sessions existantes : incrément de auth_version.
        $pdo->prepare("UPDATE utilisateurs SET mot_de_passe = ?, doit_changer_mdp = 0, auth_version = auth_version + 1 WHERE id = ?")
            ->execute([password_hash($mdp, PASSWORD_DEFAULT), $userId]);
        $pdo->prepare("UPDATE reset_mdp SET utilise = 1 WHERE id_user = ?")->execute([$userId]);
        journaliser("Mot de passe réinitialisé par lien e-mail pour l'utilisateur #$userId (sessions révoquées)", 'INFO', 'auth');
        $succes = true;
    }
}
entete('Nouveau mot de passe');
?>
<main class="auth-wrap"><div class="wrap"><div class="auth-card" style="width:min(460px,100%)">
  <?php if ($succes): ?>
    <h1>Mot de passe changé</h1><div class="alert alert-ok">Votre nouveau mot de passe est actif.</div>
    <a class="btn btn-primary" href="login.php" style="width:100%">Se connecter</a>
  <?php elseif ($valide): ?>
    <h1>Nouveau mot de passe</h1>
    <?php if ($erreur): ?><div class="alert alert-err"><?= e($erreur) ?></div><?php endif; ?>
    <form method="POST" novalidate><?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="f"><label>Mot de passe</label><input type="password" name="mot_de_passe" required autocomplete="new-password"><p class="hint">10 caractères minimum, lettres et chiffres.</p></div>
      <div class="f"><label>Confirmation</label><input type="password" name="confirmation" required autocomplete="new-password"></div>
      <button class="btn btn-primary" type="submit" style="width:100%">Valider</button>
    </form>
  <?php else: ?>
    <h1>Lien invalide</h1><div class="alert alert-err"><?= e($erreur ?: 'Aucun token fourni.') ?></div>
    <a class="btn btn-ghost" href="mot_de_passe_oublie.php">Faire une nouvelle demande</a>
  <?php endif; ?>
</div></div></main>
<?php pied(); ?>
