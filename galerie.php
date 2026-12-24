<?php
require_once __DIR__ . '/bootstrap.php';
entete('Galerie', 'Images et vidéos de l\'univers GOMA School Int\'l : percussions africaines, djembé, guitare, chant et scène.', 'galerie');
?>
<section class="hero" style="padding:52px 0 44px"><div class="wrap">
  <span class="eyebrow"><i class="fa-solid fa-images"></i> Galerie</span>
  <h1>L'univers <span>GOMA School</span> en images</h1>
  <p class="lead">Des rythmes du djembé aux scènes de concert : bienvenue dans notre univers musical, entre tradition africaine et formation moderne.</p>
</div></section>
<main>
<section class="section" style="padding-top:44px"><div class="wrap">
  <div class="section-head"><p class="kicker">Vidéos</p><h2 class="section-title">Écouter, <span>ressentir</span> le rythme</h2></div>
  <div class="video-grid">
    <?php foreach (galerie_videos() as $v): ?>
    <figure>
      <video controls preload="none" poster="<?= e($v['poster']) ?>" src="<?= e($v['src']) ?>" aria-label="<?= e($v['titre']) ?>"></video>
      <figcaption style="margin-top:10px;font-weight:800;color:var(--rouge2)"><i class="fa-solid fa-play" style="color:var(--orange)"></i> <?= e($v['titre']) ?></figcaption>
    </figure>
    <?php endforeach; ?>
  </div>

  <div class="section-head" style="margin-top:70px"><p class="kicker">Photos</p><h2 class="section-title">Instruments, <span>artistes, traditions</span></h2></div>
  <div class="gallery-grid">
    <?php foreach (galerie_photos() as $ph): ?>
    <figure>
      <img src="<?= e($ph['src']) ?>" alt="<?= e($ph['titre']) ?>" loading="lazy">
      <figcaption><?= e($ph['titre']) ?><small><i class="fa-solid fa-camera"></i> <?= e($ph['credit']) ?></small></figcaption>
    </figure>
    <?php endforeach; ?>
  </div>
  <p class="credit-note">Photos libres Wikimedia Commons (série « Djembé Forla », djembé du Ghana, Adama Dramé, tambours du Sénégal) et Unsplash ; vidéos libres Mixkit — utilisées à titre d'illustration de l'univers musical de l'école. Remplacez-les progressivement par les photos de vos propres élèves et studios.</p>
  <p style="text-align:center;margin-top:30px"><a class="btn btn-primary" href="inscription.php"><i class="fa-solid fa-user-plus"></i> Rejoindre l'école</a></p>
</div></section>
</main>
<?php pied(); ?>
