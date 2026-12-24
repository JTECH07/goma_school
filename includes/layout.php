<?php
require_once __DIR__ . '/media.php';
// Layout unique : navbar blanche stable (aucun bandeau animé), menu multipage, pied rouge sombre.
function entete(string $titre, string $description = '', string $actif = ''): void {
    $desc = $description ?: 'GOMA School Int\'l — école de musique au Bénin : piano, guitare, chant, percussions, saxophone et théorie musicale à Misséreté, Donoukin et Tokpota. Cours, tarifs et inscription en ligne.';
    $connecte = !empty($_SESSION['id']);
    $baseUrl = rtrim(app_url(), '/');
    $pageScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $canonique = $baseUrl . '/' . $pageScript;
    if ($pageScript === 'formation.php' && !empty($_GET['slug'])) $canonique .= '?slug=' . rawurlencode((string) $_GET['slug']);
    elseif ($pageScript === 'index.php') $canonique = $baseUrl . '/';
    $imagePartage = $baseUrl . '/assets/images/hero-student.svg'; // Remplacer par une image 1200×630 JPG/PNG en production.
    $liens = [
        'accueil' => ['index.php', 'Accueil'],
        'apropos' => ['apropos.php', 'À propos'],
        'cours' => ['cours.php', 'Cours'],
        'programmes' => ['programmes.php', 'Programmes'],
        'galerie' => ['galerie.php', 'Galerie'],
        'contact' => ['contact.php', 'Contact'],
    ];
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titre) ?> — GOMA School Int'l</title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($canonique) ?>">
<meta name="robots" content="index, follow">
<meta name="theme-color" content="#7A1E1E">
<meta property="og:type" content="website">
<meta property="og:site_name" content="GOMA School Int'l">
<meta property="og:url" content="<?= e($canonique) ?>">
<meta property="og:title" content="<?= e($titre) ?> — GOMA School Int'l">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:locale" content="fr_FR">
<meta property="og:image" content="<?= e($imagePartage) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($titre) ?> — GOMA School Int'l">
<meta name="twitter:description" content="<?= e($desc) ?>">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='20' fill='%237A1E1E'/><text x='50' y='68' font-size='52' text-anchor='middle' fill='white'>G</text></svg>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://cdnjs.cloudflare.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;700;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/app.css">
<script type="application/ld+json">{"@context":"https://schema.org","@type":"MusicSchool","name":"GOMA School Int'l","description":"École de musique au Bénin","address":{"@type":"PostalAddress","addressLocality":"Misséreté, Donoukin, Tokpota","addressCountry":"BJ"},"email":"<?= e(env('MAIL_FROM')) ?>","url":"<?= e($baseUrl) ?>/"}</script>
</head>
<body>
<header class="nav">
  <div class="wrap nav-in">
    <a class="brand" href="index.php" aria-label="GOMA School Int'l — accueil">
      <span class="brand-dot"><i class="fa-solid fa-music"></i></span>
      <span><span class="brand-name">GOMA <em>School</em> Int'l</span><span class="brand-sub">École de musique</span></span>
    </a>
    <input type="checkbox" id="menu-toggle" class="menu-toggle" aria-label="Ouvrir le menu">
    <label for="menu-toggle" class="burger" aria-label="Menu"><span></span><span></span><span></span></label>
    <nav class="menu" aria-label="Navigation principale">
      <?php foreach ($liens as $cle => [$url, $lib]): ?>
        <a class="<?= $actif === $cle ? 'active' : '' ?>" href="<?= e($url) ?>" <?= $actif === $cle ? 'aria-current="page"' : '' ?>><?= e($lib) ?></a>
      <?php endforeach; ?>
      <?php if ($connecte): ?>
        <a href="<?= e(dashboard_pour_role($_SESSION['role'] ?? 'eleve')) ?>"><i class="fa-solid fa-user"></i> Mon espace</a>
        <a href="notifications.php" aria-label="Notifications"><i class="fa-solid fa-bell"></i><?php global $pdo; $nb = $pdo ? nb_notifs_non_lues($pdo, (int)$_SESSION['id']) : 0; if ($nb > 0): ?> <span class="badge"><?= $nb ?></span><?php endif; ?></a>
        <a href="deconnexion.php?token=<?= e(csrf_token()) ?>"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</a>
      <?php endif; ?>
    </nav>
    <?php if (!$connecte): ?>
    <div class="nav-actions">
      <a class="btn btn-ghost" href="login.php"><i class="fa-solid fa-right-to-bracket"></i> Connexion</a>
      <a class="btn btn-primary" href="inscription.php"><i class="fa-solid fa-user-plus"></i> Inscription</a>
    </div>
    <?php endif; ?>
  </div>
</header>
<?php
}
function pied(): void {
    $wa = whatsapp_url();
    ?>
<footer class="footer">
  <div class="wrap foot-grid">
    <div>
      <a class="brand" href="index.php"><span class="brand-dot"><i class="fa-solid fa-music"></i></span><span><span class="brand-name">GOMA <em>School</em> Int'l</span><span class="brand-sub">École de musique</span></span></a>
      <p style="margin-top:14px">Former, accompagner et révéler les talents musicaux au Bénin.</p>
    </div>
    <div><h4>L'école</h4><a href="index.php">Accueil</a><a href="apropos.php">À propos</a><a href="cours.php">Cours &amp; tarifs</a><a href="programmes.php">Programmes</a><a href="galerie.php">Galerie</a></div>
    <div><h4>Espaces</h4><a href="inscription.php">S'inscrire</a><a href="login.php">Connexion</a><a href="mot_de_passe_oublie.php">Mot de passe oublié</a><?php if ($wa): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a><?php endif; ?></div>
    <div><h4>Nous trouver</h4>
      <p><i class="fa-solid fa-location-dot"></i> Misséreté · Donoukin · Tokpota</p>
      <p><i class="fa-solid fa-clock"></i> Lun–Ven 08:00–18:00 · Sam 09:00–15:00</p>
      <p><i class="fa-solid fa-envelope"></i> <a href="mailto:<?= e(env('MAIL_FROM')) ?>" style="display:inline"><?= e(env('MAIL_FROM') ?: 'Via le formulaire de contact') ?></a></p>
    </div>
  </div>
  <div class="wrap foot-copy">© <?= date('Y') ?> GOMA School Int'l — Tous droits réservés. <span class="foot-legal"><a href="mentions_legales.php">Mentions légales</a> · <a href="politique_confidentialite.php">Politique de confidentialité</a> · <a href="conditions_inscription.php">Conditions d'inscription</a></span></div>
</footer>
<?php modale_confirmation(); ?>
<script>document.querySelectorAll('.menu a').forEach(function(a){a.addEventListener('click',function(){var t=document.getElementById('menu-toggle');if(t)t.checked=false})});</script>
</body>
</html>
<?php
}
/** Modale de confirmation unique du site : remplace les confirm() natifs du navigateur. */
function modale_confirmation(): void {
    ?>
<div id="goma-modal" class="modal-backdrop" hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="goma-modal-title" aria-describedby="goma-modal-desc" tabindex="-1">
    <div class="modal-icon" id="goma-modal-icon" aria-hidden="true"><i class="fa-solid fa-circle-question"></i></div>
    <h2 id="goma-modal-title">Confirmation</h2>
    <p id="goma-modal-desc"></p>
    <div class="modal-actions">
      <button type="button" class="btn btn-ghost" id="goma-modal-cancel">Annuler</button>
      <button type="button" class="btn btn-primary" id="goma-modal-ok">Confirmer</button>
    </div>
  </div>
</div>
<script>
(function () {
  var backdrop = document.getElementById('goma-modal');
  if (!backdrop) return;
  var card = backdrop.querySelector('.modal-card');
  var titre = document.getElementById('goma-modal-title');
  var desc = document.getElementById('goma-modal-desc');
  var btnOk = document.getElementById('goma-modal-ok');
  var btnAnnuler = document.getElementById('goma-modal-cancel');
  var icone = document.getElementById('goma-modal-icon');
  var formCourant = null, submitterCourant = null, focusAvant = null;
  function ouvrir(form, submitter, opts) {
    formCourant = form; submitterCourant = submitter || null; focusAvant = document.activeElement;
    var danger = (opts.variant || '') === 'danger';
    titre.textContent = opts.title || 'Confirmation';
    desc.textContent = opts.text || 'Confirmez-vous cette action ?';
    btnOk.textContent = opts.ok || (danger ? 'Confirmer' : 'OK');
    btnOk.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
    icone.className = 'modal-icon' + (danger ? ' danger' : '');
    icone.innerHTML = danger ? '<i class="fa-solid fa-triangle-exclamation"></i>' : '<i class="fa-solid fa-circle-question"></i>';
    backdrop.hidden = false;
    document.body.classList.add('modal-open');
    setTimeout(function () { btnAnnuler.focus(); }, 0);
  }
  function fermer() {
    backdrop.hidden = true;
    document.body.classList.remove('modal-open');
    formCourant = null; submitterCourant = null;
    if (focusAvant && typeof focusAvant.focus === 'function') focusAvant.focus();
  }
  function confirmer() {
    var f = formCourant, s = submitterCourant;
    fermer();
    if (!f) return;
    f.dataset.gomaConfirmed = '1';
    if (typeof f.requestSubmit === 'function') {
      try { f.requestSubmit(s && s.form === f ? s : undefined); } catch (e) { f.requestSubmit(); }
    } else { f.submit(); }
  }
  document.addEventListener('click', function (ev) {
    var cible = ev.target instanceof Element ? ev.target.closest('button[type="submit"][data-confirm], input[type="submit"][data-confirm]') : null;
    if (!cible || !cible.form || backdrop.hidden === false) return;
    ev.preventDefault();
    ouvrir(cible.form, cible, {
      title: cible.dataset.confirmTitle, text: cible.dataset.confirm,
      ok: cible.dataset.confirmOk, variant: cible.dataset.confirmVariant
    });
  }, true);
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!(f instanceof HTMLFormElement)) return;
    if (f.dataset.gomaConfirmed === '1') { delete f.dataset.gomaConfirmed; return; }
    var sub = ev.submitter || null;
    if (sub && sub.dataset && sub.dataset.confirm) {
      ev.preventDefault();
      ouvrir(f, sub, { title: sub.dataset.confirmTitle, text: sub.dataset.confirm, ok: sub.dataset.confirmOk, variant: sub.dataset.confirmVariant });
      return;
    }
    if (!f.dataset.confirm) return;
    ev.preventDefault();
    ouvrir(f, sub, { title: f.dataset.confirmTitle, text: f.dataset.confirm, ok: f.dataset.confirmOk, variant: f.dataset.confirmVariant });
  });
  btnAnnuler.addEventListener('click', fermer);
  btnOk.addEventListener('click', confirmer);
  backdrop.addEventListener('mousedown', function (ev) { if (ev.target === backdrop) fermer(); });
  document.addEventListener('keydown', function (ev) {
    if (backdrop.hidden) return;
    if (ev.key === 'Escape') { ev.preventDefault(); fermer(); return; }
    if (ev.key === 'Tab') {
      var focusables = [btnAnnuler, btnOk];
      var i = focusables.indexOf(document.activeElement);
      if (ev.shiftKey) { if (i <= 0) { ev.preventDefault(); btnOk.focus(); } }
      else if (i === focusables.length - 1 || i === -1) { ev.preventDefault(); btnAnnuler.focus(); }
    }
  });
})();
</script>
<?php
}
function cloche_notifications(): void {
    global $pdo;
    if (empty($_SESSION['id']) || !$pdo) return;
    $nb = nb_notifs_non_lues($pdo, (int) $_SESSION['id']);
    $dernieres = [];
    try {
        $s = $pdo->prepare("SELECT * FROM notifications_utilisateur WHERE id_utilisateur=? ORDER BY created_at DESC LIMIT 10");
        $s->execute([(int) $_SESSION['id']]); $dernieres = $s->fetchAll();
    } catch (Throwable) {}
    ?>
    <details class="notif-bell-wrap">
      <summary class="bell-btn" aria-label="Notifications<?= $nb ? ' : ' . $nb . ' non lue(s)' : '' ?>" title="Notifications">
        <i class="fa-solid fa-bell"></i>
        <?php if ($nb > 0): ?><span class="bell-badge"><?= $nb ?></span><?php endif; ?>
      </summary>
      <div class="notif-drop" role="region" aria-label="Vos notifications">
        <div class="notif-drop-head">
          <strong><i class="fa-solid fa-bell"></i> Notifications</strong>
          <?php if ($nb): ?><span class="badge"><?= $nb ?> non lue(s)</span><?php endif; ?>
        </div>
        <?php if (!$dernieres): ?>
          <div class="notif-empty"><i class="fa-solid fa-bell-slash"></i><p>Aucune notification pour le moment.<br>Vous serez prévenu ici dès qu'un événement concerne votre espace.</p></div>
        <?php else: ?><ul class="notif-list">
          <?php foreach ($dernieres as $n): $nonLue = (int)$n['lu'] === 0; ?>
          <li class="<?= $nonLue ? 'unread' : '' ?>">
            <span class="notif-dot" aria-hidden="true"><?= $nonLue ? '<i class="fa-solid fa-circle"></i>' : '<i class="fa-solid fa-circle-check"></i>' ?></span>
            <span class="notif-body">
              <?php if (!empty($n['lien'])): ?><a class="notif-msg" href="<?= e($n['lien']) ?>"><?= e($n['message']) ?></a><?php else: ?><span class="notif-msg"><?= e($n['message']) ?></span><?php endif; ?>
              <small><i class="fa-regular fa-clock"></i> <?= e(date('d/m/Y à H:i', strtotime($n['created_at']))) ?><?= $nonLue ? ' · Non lue' : ' · Lue' ?></small>
            </span>
            <?php if (!empty($n['lien'])): ?><a class="notif-open" href="<?= e($n['lien']) ?>" aria-label="Ouvrir"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
          </li>
          <?php endforeach; ?></ul><?php endif; ?>
        <div class="notif-drop-foot">
          <a class="btn btn-primary btn-sm" href="notifications.php"><i class="fa-solid fa-list"></i> Voir toutes les notifications</a>
          <?php if ($nb > 0): ?>
          <form method="POST" action="lire_notifications.php" class="inline-form"><?= csrf_field() ?><input type="hidden" name="mode" value="tout"><input type="hidden" name="retour" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>"><button class="btn btn-ghost btn-sm" type="submit"><i class="fa-solid fa-envelope-open"></i> Tout marquer comme lu</button></form>
          <?php endif; ?>
        </div>
      </div>
    </details>
    <?php
}
function entete_app(string $titre, string $role, bool $onglets = true): void {
    $liens = match ($role) {
        'professeur' => [['accueil','fa-house','Accueil'],['eleves','fa-users','Élèves'],['cours','fa-book-open','Cours'],['planning','fa-calendar-days','Planning'],['evaluations','fa-star','Évaluations']],
        'admin' => [['accueil','fa-chart-line','Vue d\'ensemble'],['paiements','fa-credit-card','Paiements'],['formations','fa-graduation-cap','Formations'],['professeurs','fa-chalkboard-user','Professeurs'],['messages','fa-envelope','Messages'],['eleves','fa-users','Élèves'],['historique','fa-clock-rotate-left','Historique']],
        default => [['accueil','fa-house','Accueil']],
    };
    ?>
<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titre) ?> — GOMA School Int'l</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@400;500;700;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="assets/css/app.css"></head><body class="app-body">
<header class="nav"><div class="wrap nav-in">
  <a class="brand" href="index.php"><span class="brand-dot"><i class="fa-solid fa-music"></i></span><span><span class="brand-name">GOMA <em>School</em> Int'l</span><span class="brand-sub">École de musique</span></span></a>
  <span class="app-user"><i class="fa-solid fa-circle-user"></i> <?= e($_SESSION['nom'] ?? '') ?> <span class="badge"><?= e($_SESSION['role'] ?? '') ?></span></span>
  <?php cloche_notifications(); ?>
  <a class="btn btn-ghost btn-sm" href="mon_compte.php"><i class="fa-solid fa-user-gear"></i> Mon compte</a>
  <form method="POST" action="deconnexion.php" class="inline-form"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><i class="fa-solid fa-right-from-bracket"></i> Déconnexion</button></form>
</div></header>
<?php if ($onglets): ?>
<nav class="tabs" role="tablist" aria-label="Sections de l'espace"><div class="wrap tabs-in">
<?php foreach ($liens as $i => [$cle, $ic, $lib]): ?>
  <button type="button" role="tab" data-tab="<?= e($cle) ?>" class="<?= $i===0?'on':'' ?>" aria-selected="<?= $i===0?'true':'false' ?>"><i class="fa-solid <?= e($ic) ?>"></i> <?= e($lib) ?></button>
<?php endforeach; ?>
</div></nav>
<?php endif; ?>
<main class="wrap app-main">
<?php if (!empty($_SESSION['doit_changer_mdp'])): ?><div class="status-note status-attente" role="status"><i class="fa-solid fa-key"></i> Vous utilisez un mot de passe provisoire. <a class="link" href="mon_compte.php">Changez-le dès maintenant</a> pour sécuriser votre compte.</div><?php endif; ?>
<?php if ($f = flash_recuperer()): ?><div class="alert <?= $f['type']==='ok'?'alert-ok':'alert-err' ?>" role="status"><i class="fa-solid <?= $f['type']==='ok'?'fa-circle-check':'fa-circle-exclamation' ?>"></i> <?= e($f['msg']) ?></div><?php endif; ?>
<?php
}
function pied_app(): void {
    echo '</main>';
    modale_confirmation();
    echo '<script>function activerOnglet(cle){document.querySelectorAll("[data-tab]").forEach(function(x){var on=x.dataset.tab===cle;x.classList.toggle("on",on);x.setAttribute("aria-selected",on?"true":"false")});document.querySelectorAll(".tab-panel").forEach(function(p){p.classList.toggle("on",p.id==="p-"+cle)})}document.querySelectorAll("[data-tab]").forEach(function(b){b.addEventListener("click",function(){activerOnglet(b.dataset.tab);var u=new URL(location.href);u.searchParams.set("onglet",b.dataset.tab);u.hash=b.dataset.tab;history.replaceState(null,"",u)})});var cibleOnglet=new URLSearchParams(location.search).get("onglet")||(location.hash?location.hash.slice(1):"");if(cibleOnglet&&Array.prototype.some.call(document.querySelectorAll("[data-tab]"),function(x){return x.dataset.tab===cibleOnglet}))activerOnglet(cibleOnglet);</script></body></html>';
}
