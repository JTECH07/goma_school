<?php
require_once __DIR__ . '/bootstrap.php';
$sent = false; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $nom = trim($_POST['nom'] ?? ''); $email = trim($_POST['email'] ?? '');
    $tel = trim($_POST['telephone'] ?? ''); $message = trim($_POST['message'] ?? '');
    if ($nom === '' || $email === '' || $message === '') $error = 'Veuillez remplir tous les champs.';
    elseif (!valider_email($email)) $error = 'Adresse e-mail invalide.';
    elseif ($tel !== '' && !valider_telephone($tel)) $error = 'Numéro de téléphone invalide.';
    elseif (strlen($message) < 10) $error = 'Votre message est trop court (10 caractères minimum).';
    else {
        try {
            $pdo->prepare("INSERT INTO messages_contact (nom,email,telephone,message) VALUES (?,?,?,?)")
                ->execute([$nom, $email, $tel ?: null, $message]);
            envoyer_email(env('MAIL_FROM') ?: $email, 'Nouveau message depuis le site GOMA School',
                "De : $nom <$email> ({$tel})\n\n$message");
            notifier_admins($pdo, 'Nouveau message de contact de ' . $nom, 'dashboard_admin.php#messages');
            journaliser('Message contact reçu de ' . $email);
            $sent = true;
        } catch (Throwable $ex) { error_log($ex->getMessage()); $error = 'Service indisponible, réessayez plus tard.'; }
    }
}
entete('Contact', 'Contacter GOMA School Int\'l : inscriptions, cours, horaires sur nos trois sites.', 'contact');
?>
<section class="hero"><div class="wrap">
  <span class="eyebrow">Contact · inscriptions · renseignements</span>
  <h1>Parlons de votre <span>parcours musical</span>.</h1>
  <p class="lead">Lun–Ven 08:00–18:00 · Sam 09:00–15:00 · Misséreté, Donoukin, Tokpota.</p>
</div></section>
<main><section class="section tint" style="padding-top:40px"><div class="wrap">
  <div class="auth-card" style="width:min(640px,100%)">
    <h2 class="serif" style="font-size:30px">Envoyer un message</h2>
    <?php if ($sent): ?><div class="alert alert-ok" role="status">Merci, votre message est bien enregistré. L'équipe vous répondra sous 1 jour ouvré.</div>
    <?php elseif ($error): ?><div class="alert alert-err" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="POST" action="contact.php" novalidate>
      <?= csrf_field() ?>
      <div class="f"><label for="nom">Nom <span class="req">*</span></label><input id="nom" name="nom" required autocomplete="name" value="<?= e($_POST['nom'] ?? '') ?>"></div>
      <div class="grid2">
        <div class="f"><label for="email">E-mail <span class="req">*</span></label><input id="email" type="email" name="email" required autocomplete="email" value="<?= e($_POST['email'] ?? '') ?>"></div>
        <div class="f"><label for="telephone">Téléphone</label><input id="telephone" name="telephone" autocomplete="tel" value="<?= e($_POST['telephone'] ?? '') ?>"></div>
      </div>
      <div class="f"><label for="message">Message <span class="req">*</span></label><textarea id="message" name="message" rows="6" required><?= e($_POST['message'] ?? '') ?></textarea></div>
      <button class="btn btn-primary" type="submit" style="width:100%">Envoyer le message</button>
    </form>
  </div>
</div></section></main>
<?php pied(); ?>
