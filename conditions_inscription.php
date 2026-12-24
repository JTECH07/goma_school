<?php
require_once __DIR__ . '/bootstrap.php';
entete('Conditions d\'inscription', 'Conditions d\'inscription et de paiement des cours de musique GOMA School Int\'l : parcours en deux étapes, Mobile Money, espèces à l\'accueil, reçus et annulations.', '');
?>
<section class="hero" style="padding:52px 0 44px"><div class="wrap">
  <span class="eyebrow"><i class="fa-solid fa-file-contract"></i> Règles d'inscription</span>
  <h1>Conditions <span>d'inscription</span></h1>
  <p class="lead">Les règles applicables à toute inscription aux programmes de GOMA School Int'l et au règlement des frais de formation.</p>
</div></section>
<main><section class="section tint"><div class="wrap" style="max-width:860px">
  <article class="panel" style="margin-bottom:18px">
    <h2>1. Parcours en deux étapes</h2>
    <p>L'inscription se fait en deux étapes :</p>
    <ul style="padding-left:20px;color:var(--muted);line-height:1.8">
      <li><strong>Étape 1</strong> : création du compte élève avec vos informations (ou connexion si vous avez déjà un compte).</li>
      <li><strong>Étape 2</strong> : choix de la formation et du site (Misséreté, Donoukin ou Tokpota), puis du mode de règlement : Mobile Money ou espèces à l'accueil.</li>
    </ul>
    <p>Le montant affiché est le prix de la formation au moment de l'inscription. Ce prix est enregistré dans votre dossier (prix de référence) et ne peut pas être modifié par le formulaire côté navigateur.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>2. Paiement par Mobile Money</h2>
    <p>Si vous choisissez Mobile Money, vous déclarez votre paiement en saisissant le numéro Mobile Money utilisé et la référence de la transaction reçue par SMS/USSD. Une même référence de transaction ne peut pas être utilisée pour deux paiements.</p>
    <p>Votre paiement reste au statut <strong>« en attente »</strong> jusqu'à vérification par l'administration. Pendant cette attente, vous ne pouvez ni modifier ni supprimer votre déclaration. Si l'administration la confirme, un reçu officiel est généré, votre inscription passe en « confirmée » et l'accès complet à votre espace est activé. Si elle la refuse, vous êtes notifié(e) et vous pouvez régulariser votre situation.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>3. Paiement en espèces à l'accueil</h2>
    <p>Si vous choisissez de payer à l'accueil, votre inscription reste en attente de paiement et aucun paiement en ligne n'est déclaré. Présentez-vous sur place : après encaissement par l'administration, un reçu officiel est émis immédiatement, votre inscription est confirmée, votre élève est notifié(e) et l'accès complet est activé.</p>
    <p>Les paiements en espèces sont encaissés exclusivement par un administrateur de l'école. Un élève ne peut pas déclarer lui-même un paiement en espèces.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>4. Reçus</h2>
    <p>Chaque paiement confirmé (Mobile Money ou espèces) donne lieu à un reçu numéroté (format GOMA-AAAAMMJJ-0000), consultable depuis votre espace. Le reçu est un document personnel : ne le partagez qu'avec l'administration. Seul un paiement confirmé permet d'obtenir un reçu.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>5. Annulation et remboursement</h2>
    <p>Une inscription non payée (ou en attente d'encaissement en espèces) peut être annulée par l'administration ; l'élève est notifié(e). Un paiement confirmé ne peut être remboursé que par l'administration, ce qui entraîne l'annulation de l'inscription et la désactivation du reçu associé. Pour toute demande d'annulation ou de remboursement, contactez l'accueil ou le <a class="link" href="contact.php">formulaire de contact</a>.</p>
  </article>
  <article class="panel" style="margin-bottom:18px">
    <h2>6. Compte et sécurité</h2>
    <p>Vous êtes responsable de la confidentialité de votre mot de passe. Changez-le si vous pensez qu'il a été divulgué. Après tout changement ou réinitialisation, vos autres sessions sont déconnectées. Les comptes créés par l'administration (professeurs, élèves accueillis sur place, administrateurs) utilisent un mot de passe provisoire qui doit être changé à la première connexion.</p>
  </article>
  <article class="panel">
    <h2>7. Données personnelles</h2>
    <p>Le traitement de vos données est décrit dans la <a class="link" href="politique_confidentialite.php">politique de confidentialité</a>. Les conditions générales d'utilisation du site figurent dans les <a class="link" href="mentions_legales.php">mentions légales</a>.</p>
  </article>
</div></section></main>
<?php pied(); ?>
