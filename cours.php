<?php
require_once __DIR__ . '/bootstrap.php';
$formations = formations_actives($pdo);
if (!$formations) {
    $formations = [
        ['slug'=>'piano-debutant','titre'=>'Piano — Programme débutant','discipline'=>'Piano','description'=>'Lecture, technique, harmonie et répertoire progressif.','prix'=>15000,'duree_semaines'=>12,'niveau'=>'Débutant'],
        ['slug'=>'guitare-debutante','titre'=>'Guitare — Programme débutant','discipline'=>'Guitare','description'=>'Accords, rythme, arpèges et jeu en ensemble.','prix'=>15000,'duree_semaines'=>12,'niveau'=>'Débutant'],
        ['slug'=>'chant-debutant','titre'=>'Chant — Programme débutant','discipline'=>'Chant','description'=>'Respiration, justesse, présence scénique et interprétation.','prix'=>12000,'duree_semaines'=>12,'niveau'=>'Débutant'],
        ['slug'=>'percussions-debutant','titre'=>'Percussions — Programme débutant','discipline'=>'Percussions','description'=>'Rythmes, coordination et écoute collective, du djembé à la batterie.','prix'=>12000,'duree_semaines'=>12,'niveau'=>'Débutant'],
        ['slug'=>'saxophone-debutant','titre'=>'Saxophone — Programme débutant','discipline'=>'Saxophone','description'=>'Souffle, sonorité, phrasé jazz et gospel.','prix'=>18000,'duree_semaines'=>12,'niveau'=>'Débutant'],
        ['slug'=>'theorie-musicale-debutant','titre'=>'Théorie musicale — Programme débutant','discipline'=>'Théorie musicale','description'=>'Solfège, harmonie et composition.','prix'=>10000,'duree_semaines'=>12,'niveau'=>'Débutant'],
    ];
}
entete('Cours & tarifs', 'Tous les cours de GOMA School Int\'l : piano, guitare, chant, percussions africaines, saxophone, théorie. Prix du programme débutant et inscription en ligne.', 'cours');
?>
<section class="hero" style="padding:52px 0 44px"><div class="wrap">
  <span class="eyebrow"><i class="fa-solid fa-graduation-cap"></i> Cours &amp; tarifs</span>
  <h1>Nos cours de <span>musique</span></h1>
  <p class="lead">Chaque programme débutant dure 12 semaines, sur le site de votre choix (Misséreté, Donoukin ou Tokpota). Cliquez sur un cours pour le détail, les objectifs et l'inscription.</p>
</div></section>
<main><section class="section" style="padding-top:44px"><div class="wrap">
  <div class="cards">
  <?php foreach ($formations as $f): ?>
    <article class="card">
      <div class="thumb"><img src="<?= e(photo_discipline($f['discipline'])) ?>" alt="Cours de <?= e($f['discipline']) ?> à GOMA School" loading="lazy"></div>
      <div class="card-body">
        <div class="card-icon"><i class="<?= e(icone_discipline($f['discipline'])) ?>"></i></div>
        <h3><?= e($f['titre']) ?></h3>
        <p><?= e($f['description'] ?? '') ?></p>
        <span class="prix"><?= number_format((int)$f['prix'],0,',',' ') ?> FCFA</span>
        <span class="meta"><i class="fa-solid fa-calendar-days"></i> <?= (int)($f['duree_semaines'] ?? 12) ?> semaines · <i class="fa-solid fa-signal"></i> <?= e($f['niveau'] ?? 'Débutant') ?></span>
        <div class="card-actions">
          <a class="btn btn-ghost btn-sm" href="formation.php?slug=<?= e($f['slug']) ?>">Détails</a>
          <a class="btn btn-primary btn-sm" href="inscription.php?formation=<?= e($f['slug']) ?>">S'inscrire <i class="fa-solid fa-arrow-right"></i></a>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
  <div class="panel" style="margin-top:34px;display:flex;gap:18px;align-items:center;flex-wrap:wrap">
    <i class="fa-solid fa-circle-info" style="font-size:26px;color:var(--orange2)"></i>
    <p style="flex:1;min-width:260px;color:var(--muted)">Paiement par Mobile Money (référence de transaction requise) ou en espèces à l'accueil. Votre inscription est confirmée par l'administration et un reçu officiel vous est remis dans votre espace. Une question sur un cours ? <a class="link" href="contact.php">Écrivez-nous</a>.</p>
  </div>
</div></section></main>
<?php pied(); ?>
