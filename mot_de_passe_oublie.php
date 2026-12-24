<?php
require_once __DIR__ . '/bootstrap.php';
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $email = trim(strtolower($_POST['email'] ?? ''));
    if (!valider_email($email)) $message = 'Veuillez saisir une adresse e-mail valide.';
    else {
        // Réponse générique : ne jamais révéler si l'e-mail existe.
        $message = 'Si un compte existe pour cet e-mail, un lien de réinitialisation (valide 1 h) vient d\'être envoyé.';
        $cleIp = 'reset:' . ($_SERVER['REMOTE_ADDR'] ?? '');
        $cleEmail = 'reset_mail:' . $email;
        if (!taux_limite_autorise($pdo, $cleIp, 5, 15) || !taux_limite_autorise($pdo, $cleEmail, 3, 15)) {
            journaliser("Demande de réinitialisation bloquée (rate-limit) pour $email", 'WARN', 'auth');
        } else {
            taux_limite_noter($pdo, $cleIp);
            taux_limite_noter($pdo, $cleEmail);
            $st = $pdo->prepare("SELECT id, nom FROM utilisateurs WHERE email = ? AND actif = 1"); $st->execute([$email]);
            $u = $st->fetch();
            if ($u) {
                $token = bin2hex(random_bytes(32));
                $pdo->prepare("UPDATE reset_mdp SET utilise = 1 WHERE id_user = ?")->execute([$u['id']]);
                $pdo->prepare("INSERT INTO reset_mdp (id_user, token_hash, expire_at) VALUES (?,?,?)")
                    ->execute([$u['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600)]);
                $lien = app_url() . '/reset_mot_de_passe.php?token=' . $token;
                envoyer_email($email, 'Réinitialisation de votre mot de passe — GOMA School',
                    "Bonjour {$u['nom']},\n\nRétablissez votre mot de passe (lien valable 1 h) :\n$lien\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.\nGOMA School Int'l");
                journaliser("Réinitialisation de mot de passe demandée pour {$u['email']} (#{$u['id']})", 'INFO', 'auth');
            }
        }
    }
}
entete('Mot de passe oublié');
?>
<main class="auth-wrap"><div class="wrap"><div class="auth-card" style="width:min(460px,100%)">
  <h1>Mot de passe oublié</h1><p class="sub">Saisissez votre e-mail : vous recevrez un lien sécurisé valable 1 heure.</p>
  <?php if ($message): ?><div class="alert alert-info" role="status"><?= e($message) ?></div><?php endif; ?>
  <form method="POST" novalidate><?= csrf_field() ?>
    <div class="f"><label for="email">E-mail</label><input id="email" type="email" name="email" required autocomplete="email" autofocus></div>
    <button class="btn btn-primary" type="submit" style="width:100%">Recevoir le lien</button>
    <p class="sub" style="margin-top:16px"><a class="link" href="login.php">← Retour à la connexion</a></p>
  </form>
</div></div></main>
<?php pied(); ?>
