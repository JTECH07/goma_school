<?php
require_once __DIR__ . '/bootstrap.php';
entete('Politique de confidentialité', 'Politique de confidentialité de GOMA School Int\'l : données collectées, finalités, durée de conservation, sécurité et droits des utilisateurs.', '');
?>
<section class="hero" style="padding:52px 0 44px"><div class="wrap">
  <span class="eyebrow"><i class="fa-solid fa-shield-halved"></i> Vos données personnelles</span>
  <h1>Politique de <span>confidentialité</span></h1>
  <p class="lead">Comment GOMA School Int'l collecte, utilise, protège et conserve les données des élèves, professeurs et visiteurs.</p>
</div></section>
<main><section class="section tint"><div class="wrap" style="max-width:860px">
  <article class="panel" style="margin-bottom:18px">
    <h2>1. Responsable du traitement</h2>
    <p>Les données sont traitées par GOMA School Int'l, école de musique située à Misséreté, Donoukin et Tokpota (Bénin), pour la gestion des inscriptions, des cours, des paiements et de la communication avec les familles.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>2. Données collectées</h2>
    <ul style="padding-left:20px;color:var(--muted);line-height:1.8">
      <li><strong>Compte utilisateur</strong> : nom, adresse e-mail, téléphone, date de naissance, rôle, mot de passe chiffré (haché), préférence de changement de mot de passe.</li>
      <li><strong>Élève</strong> : niveau actuel, domaine d'apprentissage, coordonnées du tuteur, inscriptions, formation et site choisis.</li>
      <li><strong>Paiements</strong> : montant, date, mode de paiement (Mobile Money ou espèces à l'accueil), numéro Mobile Money, référence de paiement, référence de la transaction client, statut et numéro de reçu.</li>
      <li><strong>Évaluations</strong> : notes, appréciations et planning des séances.</li>
      <li><strong>Messages de contact</strong> : nom, e-mail, téléphone et contenu du message.</li>
      <li><strong>Données techniques</strong> : adresse IP, date/heure et journal des actions sensibles (connexions, paiements, modifications) pour la sécurité et la traçabilité.</li>
    </ul>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>3. Finalités</h2>
    <p>Les données servent à créer et sécuriser les comptes, gérer les inscriptions et le planning, vérifier et confirmer les paiements Mobile Money, encaisser les règlements en espèces, émettre les reçus, suivre la progression des élèves, répondre aux messages, prévenir la fraude et respecter les obligations légales et comptables.</p>
    <p>Les messages de notification (confirmation de paiement, reçu, modifications de planning) sont envoyés dans le cadre de la relation avec l'école.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>4. Base légale et consentement</h2>
    <p>Le traitement repose sur l'exécution du contrat d'inscription et de formation, sur l'intérêt légitime de l'école à sécuriser ses services et sur le consentement donné lors de la création du compte et de l'envoi d'un message de contact.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>5. Durée de conservation</h2>
    <p>Les comptes et dossiers élèves sont conservés pendant la durée de la scolarité puis archivés conformément aux obligations comptables et légales. Les demandes de réinitialisation de mot de passe et les jetons associés expirent au bout d'une heure. Les journaux techniques et l'historique des actions sensibles sont conservés pour la sécurité du service et la traçabilité des paiements.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>6. Sécurité</h2>
    <p>Les mots de passe sont stockés hachés et ne sont jamais lisibles. Les échanges sensibles utilisent des jetons CSRF et des sessions sécurisées ; les sessions sont révoquées après tout changement ou réinitialisation de mot de passe. L'accès aux données est limité aux administrateurs et professeurs concernés. Les fichiers de configuration, bases de données, sauvegardes et journaux ne sont pas accessibles publiquement.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>7. Partage des données</h2>
    <p>Les données ne sont ni vendues ni cédées à des tiers. Elles peuvent être communiquées aux opérateurs Mobile Money pour la vérification des paiements, aux professeurs pour le suivi pédagogique de leurs élèves, et aux autorités compétentes lorsque la loi l'exige.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>8. Vos droits</h2>
    <p>Vous pouvez demander l'accès, la rectification, la mise à jour ou la suppression de vos données, ainsi que la limitation de certains traitements, en écrivant à <a class="link" href="mailto:<?= e(env('MAIL_FROM')) ?>"><?= e(env('MAIL_FROM') ?: 'contact@gomaschool.bj') ?></a> ou via le <a class="link" href="contact.php">formulaire de contact</a>. Une pièce d'identité peut être demandée pour vérifier l'identité du demandeur.</p>
    <p>Vous pouvez aussi gérer vos informations et votre mot de passe directement depuis <a class="link" href="mon_compte.php">Mon compte</a>.</p>
  </article>
  <article class="panel">
    <h2>9. Cookies et traceurs</h2>
    <p>La plateforme n'utilise que le cookie de session strictement nécessaire à l'authentification et à la protection contre les attaques CSRF. Aucun cookie publicitaire ni traceur commercial n'est déposé par l'école. Des polices et icônes sont chargées depuis des CDN tiers.</p>
  </article>
</div></section></main>
<?php pied(); ?>
