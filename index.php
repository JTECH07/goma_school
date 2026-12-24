<?php
require_once __DIR__ . '/bootstrap.php';
$formations = formations_actives($pdo);
$parDiscipline = [];
foreach ($formations as $f) $parDiscipline[$f['discipline']] = $f;
if (!$parDiscipline) {
    $parDiscipline = [
        'Piano'=>['slug'=>'piano-debutant','description'=>'Lecture, harmonie, technique et accompagnement.','prix'=>15000],
        'Guitare'=>['slug'=>'guitare-debutante','description'=>'Accords, arpèges, rythme et improvisation.','prix'=>15000],
        'Chant'=>['slug'=>'chant-debutant','description'=>'Respiration, justesse et présence scénique.','prix'=>12000],
        'Percussions'=>['slug'=>'percussions-debutant','description'=>'Rythmes africains, djembé, coordination et écoute collective.','prix'=>12000],
        'Saxophone'=>['slug'=>'saxophone-debutant','description'=>'Souffle, sonorité, phrasé jazz et gospel.','prix'=>18000],
        'Théorie musicale'=>['slug'=>'theorie-musicale-debutant','description'=>'Solfège, harmonie et composition.','prix'=>10000],
    ];
}
entete('École de musique au Bénin', 'École de musique à Misséreté, Donoukin et Tokpota : piano, guitare, chant, percussions africaines, saxophone, théorie. Tarifs et inscription en ligne.', 'accueil');
?>
<section class="hero"><div class="wrap hero-grid">
  <div>
    <span class="eyebrow"><i class="fa-solid fa-location-dot"></i> Misséreté · Donoukin · Tokpota — inscriptions ouvertes</span>
    <h1>Entrez dans le <span>monde de la musique</span> avec GOMA School.</h1>
    <p class="lead">Des cours structurés pour enfants, jeunes et adultes, du premier rythme sur djembé à la scène : technique, lecture, pratique en ensemble et suivi personnalisé dans votre espace.</p>
    <div class="hero-actions">
      <a class="btn btn-primary" href="inscription.php"><i class="fa-solid fa-user-plus"></i> Commencer l'inscription</a>
      <a class="btn btn-ghost" href="cours.php"><i class="fa-solid fa-graduation-cap"></i> Voir les cours et tarifs</a>
    </div>
    <div class="hero-points">
      <span><i class="fa-solid fa-check"></i>3 sites de formation</span>
      <span><i class="fa-solid fa-check"></i>6 disciplines dès le départ</span>
      <span><i class="fa-solid fa-check"></i>Paiement par Mobile Money</span>
    </div>
  </div>
  <div class="hero-media">
    <div class="hero-badge">Inscriptions ouvertes<small>Programme débutant 12 semaines</small></div>
    <div class="photo-main"><img src="https://upload.wikimedia.org/wikipedia/commons/thumb/1/1f/Djemb%C3%A9_Forla_09.jpg/1280px-Djemb%C3%A9_Forla_09.jpg" alt="Musicien jouant du djembé, percussion traditionnelle ouest-africaine"></div>
    <div class="photo-card"><img src="https://images.unsplash.com/photo-1510915361894-db8b60106cb1?auto=format&fit=crop&w=800&q=80" alt="Guitariste en concert"></div>
  </div>
</div></section>

<main>
<section class="section tint" id="cours"><div class="wrap">
  <div class="section-head"><p class="kicker">Nos cours</p><h2 class="section-title">Explorez les instruments, <span>trouvez votre voix</span></h2>
  <p class="section-sub">Tarifs du programme débutant (12 semaines). Le détail de chaque cours est sur sa page dédiée.</p></div>
  <div class="cards">
  <?php foreach ($parDiscipline as $disc => $f): ?>
    <article class="card">
      <div class="thumb"><img src="<?= e(photo_discipline($disc)) ?>" alt="Cours de <?= e($disc) ?> à GOMA School" loading="lazy"></div>
      <div class="card-body">
        <div class="card-icon"><i class="<?= e(icone_discipline($disc)) ?>"></i></div>
        <h3><?= e($disc) ?></h3><p><?= e($f['description'] ?? '') ?></p>
        <span class="prix"><?= number_format((int)$f['prix'],0,',',' ') ?> FCFA <small style="color:var(--muted);font-size:12px;font-weight:700">/ programme</small></span>
        <div class="card-actions">
          <a class="btn btn-ghost btn-sm" href="formation.php?slug=<?= e($f['slug'] ?? '') ?>">Détails</a>
          <a class="btn btn-primary btn-sm" href="inscription.php?formation=<?= e($f['slug'] ?? '') ?>">S'inscrire <i class="fa-solid fa-arrow-right"></i></a>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
  <p style="text-align:center;margin-top:32px"><a class="btn btn-ghost" href="cours.php">Tous les cours et niveaux <i class="fa-solid fa-arrow-right"></i></a></p>
</div></section>

<section class="section"><div class="wrap">
  <div class="section-head"><p class="kicker">Programmes</p><h2 class="section-title">Un parcours adapté à <span>chaque âge</span></h2></div>
  <div class="checks">
    <div class="check"><span class="ic"><i class="fa-solid fa-child-reaching"></i></span><span><b>Classe enfants</b><br>Initiation douce par le rythme, le chant, l'écoute et les premiers gestes instrumentaux.</span></div>
    <div class="check"><span class="ic"><i class="fa-solid fa-user-graduate"></i></span><span><b>Jeunes &amp; adultes</b><br>Parcours structuré : technique, répertoire, discipline et confiance scénique.</span></div>
    <div class="check"><span class="ic"><i class="fa-solid fa-chart-line"></i></span><span><b>Suivi de progression</b><br>Évaluations par compétence, présences et notifications dans votre espace personnel.</span></div>
    <div class="check"><span class="ic"><i class="fa-solid fa-receipt"></i></span><span><b>Paiement simple et officiel</b><br>Paiement par Mobile Money, reçu émis après confirmation par l'administration.</span></div>
  </div>
  <div class="cta-band" style="margin-top:40px">
    <div>
      <h2>Horaires d'ouverture</h2>
      <div class="hours-grid">
        <div><span>Lundi – Vendredi</span><strong>08:00 – 18:00</strong></div>
        <div><span>Samedi</span><strong>09:00 – 15:00</strong></div>
        <div><span>Dimanche</span><strong>Sur rendez-vous</strong></div>
      </div>
    </div>
    <a class="btn btn-primary" href="contact.php"><i class="fa-solid fa-phone"></i> Nous contacter</a>
  </div>
</div></section>

<section class="section tint"><div class="wrap">
  <div class="section-head"><p class="kicker">Comment ça marche</p><h2 class="section-title">Trois étapes, <span>puis à vous de jouer</span></h2></div>
  <div class="cards">
    <article class="card"><div class="card-body"><div class="card-icon"><i class="fa-solid fa-user-plus"></i></div><h3>1. Inscription en ligne</h3><p>Créez le compte élève (parent bienvenu pour les mineurs), choisissez formation et site, puis suivez l'étape paiement.</p></div></article>
    <article class="card"><div class="card-body"><div class="card-icon"><i class="fa-solid fa-mobile-screen-button"></i></div><h3>2. Paiement</h3><p>Par Mobile Money vers le numéro de l'école, avec référence de transaction. L'administration vérifie et confirme.</p></div></article>
    <article class="card"><div class="card-body"><div class="card-icon"><i class="fa-solid fa-drum"></i></div><h3>3. Cours et suivi</h3><p>Planning, évaluations et reçu officiel dans votre espace. Bonne pratique entre les séances !</p></div></article>
  </div>
  <div class="gallery-grid" style="margin-top:48px">
    <?php foreach (array_slice(galerie_photos(), 0, 3) as $ph): ?>
    <figure><img src="<?= e($ph['src']) ?>" alt="<?= e($ph['titre']) ?>" loading="lazy"><figcaption><?= e($ph['titre']) ?></figcaption></figure>
    <?php endforeach; ?>
  </div>
  <p style="text-align:center;margin-top:28px"><a class="btn btn-ghost" href="galerie.php"><i class="fa-solid fa-images"></i> Voir la galerie complète (photos &amp; vidéos)</a></p>
</div></section>
</main>
<?php pied(); ?>
