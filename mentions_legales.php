<?php
require_once __DIR__ . '/bootstrap.php';
entete('Mentions légales', 'Mentions légales de la plateforme GOMA School Int\'l : éditeur, hébergement, propriété intellectuelle et responsabilité.', '');
?>
<section class="hero" style="padding:52px 0 44px"><div class="wrap">
  <span class="eyebrow"><i class="fa-solid fa-scale-balanced"></i> Informations légales</span>
  <h1>Mentions <span>légales</span></h1>
  <p class="lead">Informations relatives à l'éditeur et à l'utilisation de la plateforme en ligne GOMA School Int'l.</p>
</div></section>
<main><section class="section tint"><div class="wrap" style="max-width:860px">
  <article class="panel" style="margin-bottom:18px">
    <h2>Éditeur du site</h2>
    <p>La plateforme <strong>GOMA School Int'l</strong> est éditée par l'école de musique GOMA School Int'l, établie au Bénin sur ses trois sites : Misséreté, Donoukin et Tokpota.</p>
    <p>Contact : formulaire de la page <a class="link" href="contact.php">Contact</a> ou adresse e-mail <a class="link" href="mailto:<?= e(env('MAIL_FROM')) ?>"><?= e(env('MAIL_FROM') ?: 'contact@gomaschool.bj') ?></a>.</p>
    <p>Numéro d'identification fiscale / registre du commerce : à compléter par l'administration de l'école lors de la mise en production.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>Hébergement</h2>
    <p>La plateforme est hébergée sur un serveur dédié à l'école. Les coordonnées de l'hébergeur sont communiquées sur demande à l'adresse de contact ci-dessus.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>Propriété intellectuelle</h2>
    <p>L'ensemble des contenus du site (textes, identité visuelle, photographies, vidéos, mise en page, base de données et code applicatif) est protégé par les règles applicables au Bénin et par les conventions internationales. Toute reproduction, représentation ou exploitation sans autorisation écrite préalable de GOMA School Int'l est interdite.</p>
    <p>Les photographies d'illustration issues de Wikimedia Commons et Unsplash restent la propriété de leurs auteurs respectifs.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>Responsabilité</h2>
    <p>L'école s'efforce d'assurer l'exactitude des informations relatives aux cours, tarifs, horaires et sites de formation. Ces informations peuvent évoluer ; les conditions applicable à une inscription sont celles confirmées au moment de l'inscription et du paiement.</p>
    <p>La plateforme peut être temporairement indisponible pour maintenance. L'école ne saurait être tenue responsable des dommages résultant d'une interruption technique indépendante de sa volonté.</p>
  </article>
  <article class="panel">
    <h2>Liens et services tiers</h2>
    <p>Le site utilise des polices de caractères et des icônes fournies par des services tiers (Google Fonts, Font Awesome via CDN). Les paiements Mobile Money sont réalisés auprès des opérateurs choisis par l'école. Les conditions de ces services tiers leur appartiennent.</p>
    <p>Voir aussi : <a class="link" href="politique_confidentialite.php">Politique de confidentialité</a> et <a class="link" href="conditions_inscription.php">Conditions d'inscription</a>.</p>
  </article>
</div></section></main>
<?php pied(); ?>
