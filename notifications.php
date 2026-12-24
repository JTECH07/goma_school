<?php
// Page complète : toutes les notifications de l'utilisateur connecté, lisibles en entier.
require_once __DIR__ . '/bootstrap.php';
session_securiser();
if (empty($_SESSION['id'])) { header('Location: login.php'); exit; }
$uid = (int) $_SESSION['id']; $role = $_SESSION['role'] ?? 'eleve';
$st = $pdo->prepare("SELECT * FROM notifications_utilisateur WHERE id_utilisateur=? ORDER BY lu ASC, created_at DESC LIMIT 100");
$st->execute([$uid]); $notifs = $st->fetchAll();
$nb = count(array_filter($notifs, fn($n) => (int)$n['lu'] === 0));
entete_app('Mes notifications', $role === 'admin' ? 'admin' : $role);
?>
<section class="panel" style="max-width:820px;margin:auto">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap">
    <div>
      <h2 style="font-size:28px"><i class="fa-solid fa-bell" style="color:var(--orange)"></i> Notifications</h2>
      <p style="color:var(--muted)"><?= $nb ? '<strong style="color:var(--rouge)">' . $nb . ' non lue(s)</strong> — les plus récentes en haut.' : 'Vous êtes à jour, aucune notification non lue.' ?></p>
    </div>
    <?php if ($nb): ?>
    <form method="POST" action="lire_notifications.php"><?= csrf_field() ?><input type="hidden" name="mode" value="tout"><input type="hidden" name="retour" value="/notifications.php"><button class="btn btn-ghost btn-sm"><i class="fa-solid fa-envelope-open"></i> Tout marquer comme lu</button></form>
    <?php endif; ?>
  </div>

  <?php if (!$notifs): ?>
    <div class="notif-empty" style="margin-top:22px"><i class="fa-solid fa-bell-slash"></i><p>Aucune notification pour le moment.<br>Inscriptions, paiements, évaluations et séances apparaîtront ici dès qu'ils vous concernent.</p></div>
  <?php else: ?>
  <ul class="notif-page-list">
    <?php foreach ($notifs as $n): $nonLue = (int)$n['lu'] === 0; ?>
    <li class="notif-page-item <?= $nonLue ? 'unread' : '' ?>">
      <span class="notif-dot"><?= $nonLue ? '<i class="fa-solid fa-circle"></i>' : '<i class="fa-solid fa-circle-check"></i>' ?></span>
      <div class="notif-page-body">
        <p class="notif-page-msg"><?= e($n['message']) ?></p>
        <small><i class="fa-regular fa-clock"></i> <?= e(date('d/m/Y à H:i', strtotime($n['created_at']))) ?> · <?= $nonLue ? '<strong>Non lue</strong>' : 'Lue' ?></small>
      </div>
      <div class="row-actions">
        <?php if (!empty($n['lien'])): ?><a class="btn btn-primary btn-sm" href="<?= e($n['lien']) ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i> Ouvrir</a><?php endif; ?>
        <?php if ($nonLue): ?>
        <form method="POST" action="lire_notifications.php"><?= csrf_field() ?><input type="hidden" name="mode" value="un"><input type="hidden" name="id_notification" value="<?= (int)$n['id'] ?>"><input type="hidden" name="retour" value="/notifications.php"><button class="btn btn-ghost btn-sm"><i class="fa-solid fa-envelope-open"></i> Marquer comme lue</button></form>
        <?php endif; ?>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <p style="margin-top:20px"><a class="link" href="<?= e(dashboard_pour_role($role)) ?>"><i class="fa-solid fa-arrow-left"></i> Retour à mon espace</a></p>
</section>
<?php pied_app(); ?>
