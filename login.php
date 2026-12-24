<?php
require_once __DIR__ . '/bootstrap.php';
if (!empty($_SESSION['id'])) { header('Location: ' . dashboard_pour_role($_SESSION['role'])); exit; }
$error = '';
if (($_GET['err'] ?? '') === 'expire') $error = 'Votre session a expiré (inactivité). Reconnectez-vous.';
if (($_GET['err'] ?? '') === 'acces') $error = 'Accès refusé pour ce rôle.';
if (($_GET['err'] ?? '') === 'session') $error = 'Session invalide, reconnectez-vous.';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $email = trim(strtolower($_POST['email'] ?? '')); $mdp = $_POST['mot_de_passe'] ?? '';
    if (!valider_email($email) || $mdp === '') $error = 'E-mail ou mot de passe incorrect.';
    elseif (login_trop_d_essais($pdo, $email)) {
        $error = 'Trop de tentatives. Réessayez dans 15 minutes.';
        journaliser("Connexion bloquée (rate-limit) pour $email", 'WARN', 'auth');
    } else {
        $st = $pdo->prepare("SELECT * FROM utilisateurs WHERE email = ?"); $st->execute([$email]);
        $u = $st->fetch();
        if (!$u || (int) $u['actif'] !== 1 || !password_verify($mdp, $u['mot_de_passe'])) {
            login_noter_echec($pdo, $email);
            $error = 'E-mail ou mot de passe incorrect.';
            journaliser("Échec de connexion pour $email" . ($u && (int) $u['actif'] !== 1 ? ' (compte désactivé)' : ''), 'WARN', 'auth');
        } else {
            login_effacer_echecs($pdo, $email);
            session_regenerate_id(true); csrf_renouveler();
            $_SESSION['id'] = (int) $u['id']; $_SESSION['nom'] = $u['nom']; $_SESSION['email'] = $u['email']; $_SESSION['role'] = $u['role'];
            $_SESSION['auth_version'] = (int) ($u['auth_version'] ?? 0);
            $_SESSION['doit_changer_mdp'] = (int) ($u['doit_changer_mdp'] ?? 0);
            $_SESSION['_actif'] = time();
            journaliser("Connexion réussie ({$u['role']}) pour {$u['email']}", 'INFO', 'auth');
            header('Location: ' . dashboard_pour_role($u['role'])); exit;
        }
    }
}
entete('Connexion', 'Accédez à votre espace GOMA School : cours, notes, paiements et reçus.', 'connexion');
?>
<main class="auth-wrap"><div class="wrap"><div class="auth-card" style="width:min(460px,100%)">
  <h1>Connexion</h1><p class="sub">Bienvenue dans votre espace GOMA School.</p>
  <?php if ($error): ?><div class="alert alert-err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="POST" action="login.php" novalidate>
    <?= csrf_field() ?>
    <div class="f"><label for="email">E-mail</label><input id="email" type="email" name="email" required autocomplete="email" autofocus value="<?= e($_POST['email'] ?? '') ?>"></div>
    <div class="f"><label for="mdp">Mot de passe</label><input id="mdp" type="password" name="mot_de_passe" required autocomplete="current-password"></div>
    <button class="btn btn-primary" type="submit" style="width:100%">Se connecter</button>
    <p class="sub" style="margin-top:16px"><a class="link" href="mot_de_passe_oublie.php">Mot de passe oublié ?</a><br>Pas encore de compte ? <a class="link" href="inscription.php">S'inscrire</a></p>
  </form>
</div></div></main>
<?php pied(); ?>
