<?php
require_once __DIR__ . '/bootstrap.php';
auth_requise(); session_securiser();
$uid = (int) $_SESSION['id'];
$role = (string) ($_SESSION['role'] ?? 'eleve');

$st = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = ?"); $st->execute([$uid]); $u = $st->fetch();
if (!$u) { session_deconnecter(); header('Location: login.php'); exit; }
$eleve = null;
if ($role === 'eleve') {
    $st = $pdo->prepare("SELECT * FROM eleves WHERE id = ?"); $st->execute([$uid]); $eleve = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    $categorie = match ($role) { 'admin' => 'admin', 'professeur' => 'professeur', default => 'eleve' };
    if ($action === 'modifier_profil') {
        $nom = trim($_POST['nom'] ?? '');
        $tel = trim($_POST['telephone'] ?? '');
        $dob = trim($_POST['date_naissance'] ?? '');
        $niv = trim($_POST['niveau'] ?? ($eleve['niveau_actuel'] ?? 'Débutant'));
        if (!in_array($niv, ['Débutant','Intermédiaire','Avancé'], true)) $niv = $eleve['niveau_actuel'] ?? 'Débutant';
        $tutNom = trim($_POST['tuteur_nom'] ?? '');
        $tutTel = trim($_POST['tuteur_telephone'] ?? '');
        if ($nom === '') flash('err', 'Le nom est requis.');
        elseif ($tel !== '' && !valider_telephone($tel)) flash('err', 'Téléphone invalide.');
        elseif ($dob !== '' && (strtotime($dob) === false || strtotime($dob) > time())) flash('err', 'Date de naissance invalide.');
        elseif ($tutTel !== '' && !valider_telephone($tutTel)) flash('err', 'Téléphone du tuteur invalide.');
        else {
            $pdo->prepare("UPDATE utilisateurs SET nom = ?, telephone = ?, date_naissance = ? WHERE id = ?")
                ->execute([$nom, $tel ?: null, $dob ?: null, $uid]);
            if ($role === 'eleve') {
                $pdo->prepare("UPDATE eleves SET niveau_actuel = ?, tuteur_nom = ?, tuteur_telephone = ? WHERE id = ?")
                    ->execute([$niv, $tutNom ?: null, $tutTel ?: null, $uid]);
            }
            $_SESSION['nom'] = $nom;
            journaliser("Profil modifié par {$u['email']} (#$uid)", 'INFO', $categorie);
            flash('ok', 'Profil mis à jour.');
        }
    } elseif ($action === 'changer_mdp') {
        $actuel = (string) ($_POST['mot_de_passe_actuel'] ?? '');
        $nouveau = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
        $conf = (string) ($_POST['confirmation'] ?? '');
        if (!password_verify($actuel, (string) $u['mot_de_passe'])) {
            flash('err', 'Mot de passe actuel incorrect.');
            journaliser("Échec de changement de mot de passe (mot de passe actuel incorrect) #$uid", 'WARN', 'auth');
        } elseif (!mdp_valide($nouveau)) {
            flash('err', 'Nouveau mot de passe trop faible : 10 caractères minimum, avec lettres et chiffres.');
        } elseif ($nouveau !== $conf) {
            flash('err', 'Les deux nouveaux mots de passe ne correspondent pas.');
        } elseif (password_verify($nouveau, (string) $u['mot_de_passe'])) {
            flash('err', 'Le nouveau mot de passe doit être différent de l\'actuel.');
        } else {
            $pdo->prepare("UPDATE utilisateurs SET mot_de_passe = ?, doit_changer_mdp = 0, auth_version = auth_version + 1 WHERE id = ?")
                ->execute([password_hash($nouveau, PASSWORD_DEFAULT), $uid]);
            $_SESSION['auth_version'] = (int) ($u['auth_version'] ?? 0) + 1;
            $_SESSION['doit_changer_mdp'] = 0;
            session_regenerate_id(true);
            csrf_renouveler();
            journaliser("Mot de passe changé par {$u['email']} (#$uid) — autres sessions révoquées", 'INFO', 'auth');
            flash('ok', 'Mot de passe modifié. Vos autres sessions ont été déconnectées.');
        }
    } else {
        flash('err', 'Action non reconnue.');
    }
    header('Location: mon_compte.php'); exit;
}

$st = $pdo->prepare("SELECT nom FROM utilisateurs WHERE id = ?"); $st->execute([$uid]); $u['nom'] = (string) $st->fetchColumn();
entete_app('Mon compte', $role, false);
?>
<section class="panel" style="max-width:760px;margin:auto 0 22px">
  <h2><i class="fa-solid fa-circle-user" style="color:var(--orange)"></i> Mon compte</h2>
  <p style="color:var(--muted)"><?= e($u['email']) ?> · rôle : <span class="badge"><?= e($role) ?></span><?php if ((int) ($u['doit_changer_mdp'] ?? 0) === 1): ?> · <span class="badge" style="background:var(--rouge-soft);color:var(--rouge)">Mot de passe provisoire à changer</span><?php endif; ?></p>
  <?php if ((int) ($u['doit_changer_mdp'] ?? 0) === 1): ?>
  <div class="status-note status-attente"><i class="fa-solid fa-key"></i> Votre mot de passe a été défini par l'administration. Changez-le ci-dessous pour sécuriser votre compte.</div>
  <?php endif; ?>
</section>

<section class="panel" style="max-width:760px;margin:0 auto 22px">
  <h2>Mes informations</h2>
  <form method="POST" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="modifier_profil">
    <div class="grid2">
      <div class="f"><label for="nom">Nom complet <span class="req">*</span></label><input id="nom" name="nom" required value="<?= e($_POST['nom'] ?? $u['nom']) ?>"></div>
      <div class="f"><label for="email">E-mail (identifiant)</label><input id="email" value="<?= e($u['email']) ?>" disabled></div>
      <div class="f"><label for="tel">Téléphone</label><input id="tel" name="telephone" value="<?= e($_POST['telephone'] ?? ($u['telephone'] ?? '')) ?>"></div>
      <div class="f"><label for="dob">Date de naissance</label><input id="dob" type="date" name="date_naissance" value="<?= e($_POST['date_naissance'] ?? ($u['date_naissance'] ?? '')) ?>"></div>
      <?php if ($role === 'eleve'): ?>
      <div class="f"><label for="niveau">Niveau actuel</label>
        <select id="niveau" name="niveau">
          <?php $nivActuel = $_POST['niveau'] ?? ($eleve['niveau_actuel'] ?? 'Débutant'); foreach (['Débutant','Intermédiaire','Avancé'] as $n): ?>
          <option <?= $nivActuel === $n ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
        </select></div>
      <div class="f"><label for="tuteur_nom">Tuteur (nom)</label><input id="tuteur_nom" name="tuteur_nom" value="<?= e($_POST['tuteur_nom'] ?? ($eleve['tuteur_nom'] ?? '')) ?>"></div>
      <div class="f"><label for="tuteur_tel">Tuteur (téléphone)</label><input id="tuteur_tel" name="tuteur_telephone" value="<?= e($_POST['tuteur_telephone'] ?? ($eleve['tuteur_telephone'] ?? '')) ?>"></div>
      <?php endif; ?>
    </div>
    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Enregistrer mon profil</button>
  </form>
</section>

<section class="panel" style="max-width:760px;margin:0 auto">
  <h2><i class="fa-solid fa-key" style="color:var(--orange)"></i> Changer mon mot de passe</h2>
  <p style="color:var(--muted);font-size:14px">Après le changement, vos autres sessions ouvertes sont déconnectées automatiquement.</p>
  <form method="POST" novalidate style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="changer_mdp">
    <div class="f"><label for="mdp_actuel">Mot de passe actuel <span class="req">*</span></label><input id="mdp_actuel" type="password" name="mot_de_passe_actuel" required autocomplete="current-password"></div>
    <div class="grid2">
      <div class="f"><label for="mdp_new">Nouveau mot de passe <span class="req">*</span></label><input id="mdp_new" type="password" name="nouveau_mot_de_passe" required autocomplete="new-password"><p class="hint">10 caractères minimum, lettres et chiffres.</p></div>
      <div class="f"><label for="mdp_conf">Confirmation <span class="req">*</span></label><input id="mdp_conf" type="password" name="confirmation" required autocomplete="new-password"></div>
    </div>
    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-lock"></i> Modifier mon mot de passe</button>
  </form>
</section>
<?php pied_app(); ?>
