<?php
require_once __DIR__ . '/bootstrap.php';
entete('Programmes', 'Les parcours GOMA School Int\'l : classe enfants, jeunes et adultes, ateliers collectifs, théorie musicale et préparation scène.', 'programmes');
$programmes = [
    ['icon'=>'fa-solid fa-child-reaching','titre'=>'Classe enfants (6–12 ans)','img'=>'https://upload.wikimedia.org/wikipedia/commons/thumb/d/dc/Djemb%C3%A9_Forla_12.jpg/1280px-Djemb%C3%A9_Forla_12.jpg','texte'=>'Une initiation douce et joyeuse : rythme, chant, écoute et premiers gestes instrumentaux, en petits groupes. Les parents suivent la progression depuis leur espace.', 'points'=>['Rythme et jeux musicaux','Découverte des instruments','Concentration et confiance']],
    ['icon'=>'fa-solid fa-user-graduate','titre'=>'Jeunes & adultes','img'=>'https://images.unsplash.com/photo-1510915361894-db8b60106cb1?auto=format&fit=crop&w=1100&q=80','texte'=>'Un parcours structuré du premier accord à l\'autonomie : technique, lecture, répertoire, discipline de pratique et objectifs mesurables avec votre professeur.', 'points'=>['Programme par niveau (débutant → avancé)','Évaluations régulières dans votre espace','Préparation aux auditions et prestations']],
    ['icon'=>'fa-solid fa-people-group','titre'=>'Ateliers collectifs & scène','img'=>'https://images.unsplash.com/photo-1516450360452-9312f5e86fc7?auto=format&fit=crop&w=1100&q=80','texte'=>'Jouer ensemble change tout : orchestre d\'atelier, chorale, percussions collectives et préparation de prestations publiques pour prendre confiance sur scène.', 'points'=>['Pratique en ensemble encadrée','Posture, écoute et présence','Concerts et auditions de fin de cycle']],
    ['icon'=>'fa-solid fa-book-open','titre'=>'Théorie musicale & solfège','img'=>'https://images.unsplash.com/photo-1465847899084-d164df4dedc6?auto=format&fit=crop&w=1100&q=80','texte'=>'Le langage de la musique : lecture rythmique, solfège, harmonie et composition. Indispensable pour progresser vite sur n\'importe quel instrument.', 'points'=>['Cours compatible avec tous instruments','Méthode progressive et appliquée','Base pour la composition et l\'arrangement']],
];
?>
<section class="hero" style="padding:52px 0 44px"><div class="wrap">
  <span class="eyebrow"><i class="fa-solid fa-route"></i> Nos programmes</span>
  <h1>Des parcours pour <span>chaque âge</span></h1>
  <p class="lead">Enfants, jeunes, adultes débutants ou confirmés : choisissez un parcours, il est ensuite adapté à votre niveau réel par le professeur.</p>
</div></section>
<main>
<?php foreach ($programmes as $i => $p): ?>
<section class="section <?= $i % 2 ? 'tint' : '' ?>" style="padding:56px 0"><div class="wrap detail-hero">
  <?php if ($i % 2 === 0): ?><img src="<?= e($p['img']) ?>" alt="<?= e($p['titre']) ?>" loading="lazy"><?php endif; ?>
  <div>
    <div class="card-icon"><i class="<?= e($p['icon']) ?>"></i></div>
    <h2 class="section-title" style="text-align:left"><?= e($p['titre']) ?></h2>
    <p class="lead" style="font-size:16px"><?= e($p['texte']) ?></p>
    <div class="checks" style="grid-template-columns:1fr;margin-top:20px">
      <?php foreach ($p['points'] as $pt): ?><div class="check" style="padding:12px 16px"><span class="ic" style="width:34px;height:34px;font-size:14px"><i class="fa-solid fa-check"></i></span><span style="align-self:center"><b><?= e($pt) ?></b></span></div><?php endforeach; ?>
    </div>
    <p style="margin-top:22px"><a class="btn btn-primary" href="cours.php">Voir les cours <i class="fa-solid fa-arrow-right"></i></a></p>
  </div>
  <?php if ($i % 2 === 1): ?><img src="<?= e($p['img']) ?>" alt="<?= e($p['titre']) ?>" loading="lazy"><?php endif; ?>
</div></section>
<?php endforeach; ?>
<section class="section" style="padding-top:0"><div class="wrap">
  <div class="cta-band">
    <div><h2>Prêt à commencer ?</h2><p>Inscription en ligne en quelques minutes, paiement Mobile Money ou espèces à l'accueil, confirmation par l'administration.</p></div>
    <a class="btn btn-primary" href="inscription.php"><i class="fa-solid fa-user-plus"></i> S'inscrire</a>
  </div>
</div></section>
</main>
<?php pied(); ?>
