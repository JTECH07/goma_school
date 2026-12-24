<?php
require_once __DIR__ . '/bootstrap.php';
entete('À propos', 'Mission, sites et méthode de GOMA School Int\'l, école de musique au Bénin.', 'apropos');
?>
<section class="hero"><div class="wrap hero-grid">
  <div>
    <span class="eyebrow"><i class="fa-solid fa-music"></i> Notre mission</span>
    <h1>Révéler le <span>talent musical</span> avec méthode.</h1>
    <p class="lead">GOMA School Int'l accompagne les élèves dans une progression sérieuse, humaine et mesurable, sur trois sites — Misséreté, Donoukin et Tokpota. La plateforme garde le lien entre les familles, les professeurs et l'administration.</p>
    <div class="hero-actions"><a class="btn btn-primary" href="inscription.php"><i class="fa-solid fa-user-plus"></i> Rejoindre l'école</a><a class="btn btn-ghost" href="cours.php">Découvrir les cours</a></div>
  </div>
  <div class="hero-media">
    <div class="photo-main"><img src="https://upload.wikimedia.org/wikipedia/commons/a/a5/Adama_drame_kalanso.jpg" alt="Adama Dramé, maître malien du djembé"></div>
    <div class="photo-card"><img src="https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=800&q=80" alt="Chanteuse en représentation"></div>
  </div>
</div></section>
<main><section class="section tint"><div class="wrap">
  <div class="checks">
    <div class="check"><span class="ic"><i class="fa-solid fa-chart-line"></i></span><span><b>Suivi élève</b><br>Évaluations, inscriptions et reçus dans un espace clair pour l'élève et ses parents.</span></div>
    <div class="check"><span class="ic"><i class="fa-solid fa-chalkboard-user"></i></span><span><b>Professeurs dédiés</b><br>Un accompagnement attentif, orienté pratique et régularité.</span></div>
    <div class="check"><span class="ic"><i class="fa-solid fa-drum"></i></span><span><b>Culture musicale</b><br>Des rythmes locaux — djembé, tambours traditionnels — aux techniques modernes, du gospel au jazz.</span></div>
    <div class="check"><span class="ic"><i class="fa-solid fa-gears"></i></span><span><b>Gestion simple</b><br>Planning, paiements par Mobile Money et reçus centralisés.</span></div>
  </div>
  <div class="section-head" style="margin-top:64px"><p class="kicker">Nos sites</p><h2 class="section-title">Trois lieux pour <span>apprendre et jouer</span></h2></div>
  <div class="cards">
    <article class="card"><div class="card-body"><div class="card-icon"><i class="fa-solid fa-location-dot"></i></div><h3>Misséreté</h3><p>Accueil, inscriptions et suivi général des élèves.</p></div></article>
    <article class="card"><div class="card-body"><div class="card-icon"><i class="fa-solid fa-location-dot"></i></div><h3>Donoukin</h3><p>Cours pratiques et ateliers collectifs.</p></div></article>
    <article class="card"><div class="card-body"><div class="card-icon"><i class="fa-solid fa-location-dot"></i></div><h3>Tokpota</h3><p>Répétitions, chant et préparation scène.</p></div></article>
  </div>
  <p style="text-align:center;margin-top:36px"><a class="btn btn-primary" href="inscription.php"><i class="fa-solid fa-arrow-right"></i> Commencer maintenant</a></p>
</div></section></main>
<?php pied(); ?>
