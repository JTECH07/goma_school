<?php
require_once __DIR__ . '/bootstrap.php';
$slug = trim($_GET['slug'] ?? '');
$formation = null;
if ($slug !== '') {
    try {
        $st = $pdo->prepare("SELECT * FROM formations WHERE slug = ? AND actif = 1"); $st->execute([$slug]); $formation = $st->fetch();
    } catch (Throwable) {}
}
if (!$formation) { http_response_code(404); }
entete($formation ? $formation['titre'] : 'Formation introuvable', $formation ? ($formation['description'] ?? '') : 'Cette formation n\'existe pas ou n\'est plus proposée.', 'cours');
?>
<?php if (!$formation): ?>
<section class="hero"><div class="wrap" style="text-align:center;padding:30px 0">
  <h1>Formation introuvable</h1><p class="lead" style="margin-inline:auto">Ce cours n'existe pas ou n'est plus proposé.</p>
  <div class="hero-actions" style="justify-content:center"><a class="btn btn-primary" href="cours.php">Voir tous les cours</a></div>
</div></section>
<?php else: ?>
<?php $objectifs = [
 'Piano' => ['Lecture de partitions et indépendance des mains','Technique, harmonie et accompagnement','Répertoire progressif adapté au niveau','Jeu en ensemble et confiance'],
 'Guitare' => ['Accords, arpèges et rythmiques','Posture et technique de main droite','Improvisation simple et jeu en groupe','Lecture et répertoire'],
 'Chant' => ['Respiration et justesse vocale','Interprétation et phrasé','Présence scénique et gestion du trac','Travail en groupe vocal'],
 'Percussions' => ['Rythmes traditionnels et modernes (dont djembé)','Coordination et indépendance','Écoute collective et précision','Improvisation rythmique'],
 'Saxophone' => ['Souffle et sonorité','Phrazé jazz, gospel et musiques modernes','Lecture et improvisation','Jeu en ensemble'],
 'Théorie musicale' => ['Solfège et lecture rythmique','Harmonie et accords','Composition simple','Culture musicale'],
]; $objs = $objectifs[$formation['discipline']] ?? ['Bases techniques solides','Lecture et rythme','Répertoire progressif','Confiance et plaisir de jouer']; ?>
<section class="hero" style="padding:52px 0"><div class="wrap detail-hero">
  <div>
    <span class="eyebrow"><i class="fa-solid <?= e(icone_discipline($formation['discipline'])) ?>"></i> <?= e($formation['discipline']) ?> · <?= e($formation['niveau'] ?? 'Débutant') ?></span>
    <h1><?= e($formation['titre']) ?></h1>
    <p class="lead"><?= e($formation['description'] ?? '') ?></p>
    <div class="price-box">
      <small style="color:#F7CDB4;font-weight:800;text-transform:uppercase;letter-spacing:.1em">Programme complet</small>
      <div class="prix"><?= number_format((int)$formation['prix'],0,',',' ') ?> FCFA</div>
      <small style="color:#F3D3C2"><i class="fa-solid fa-calendar-days"></i> <?= (int)($formation['duree_semaines'] ?? 12) ?> semaines · Misséreté, Donoukin ou Tokpota</small>
      <div style="margin-top:16px"><a class="btn btn-primary" href="inscription.php?formation=<?= e($formation['slug']) ?>"><i class="fa-solid fa-user-plus"></i> S'inscrire à ce cours</a></div>
    </div>
  </div>
  <img src="<?= e(photo_discipline($formation['discipline'])) ?>" alt="Cours de <?= e($formation['discipline']) ?> — GOMA School Int'l">
</div></section>
<main><section class="section tint"><div class="wrap">
  <div class="section-head"><p class="kicker">Objectifs</p><h2 class="section-title">Ce que vous allez <span>apprendre</span></h2></div>
  <div class="checks" style="max-width:880px;margin:auto">
    <?php foreach ($objs as $o): ?><div class="check"><span class="ic"><i class="fa-solid fa-check"></i></span><span><b><?= e($o) ?></b></span></div><?php endforeach; ?>
  </div>
  <p style="text-align:center;margin-top:34px"><a class="btn btn-ghost" href="cours.php"><i class="fa-solid fa-arrow-left"></i> Tous les cours</a>
  <a class="btn btn-primary" href="inscription.php?formation=<?= e($formation['slug']) ?>">Commencer l'inscription</a></p>
</div></section></main>
<?php endif; ?>
<?php pied(); ?>
