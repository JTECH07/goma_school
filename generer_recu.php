<?php
require_once __DIR__ . '/bootstrap.php';
auth_requise(['eleve','admin']); session_securiser();
// Document personnel : jamais mis en cache par les navigateurs/proxys.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow');
$idPaiement = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT p.*, u.nom AS eleve_nom, u.email, i.domaine_choisi, f.titre AS formation_titre, i.site, r.numero_recu, r.date_generation
  FROM paiements p JOIN utilisateurs u ON u.id=p.id_eleve JOIN inscriptions i ON i.id_inscription=p.id_inscription
  LEFT JOIN formations f ON f.id=i.formation_id LEFT JOIN recus r ON r.id_paiement=p.id_paiement
  WHERE p.id_paiement=?");
$st->execute([$idPaiement]); $d = $st->fetch();
if (!$d || $d['statut'] !== 'confirme' || !($d['numero_recu'] ?? null)) { http_response_code(404); die('Reçu introuvable ou paiement non confirmé.'); }
if ($_SESSION['role'] === 'eleve' && (int) $d['id_eleve'] !== (int) $_SESSION['id']) { http_response_code(403); die('Accès refusé.'); }
$mode = ($d['mode_paiement'] ?? '') === 'especes' ? 'Espèces (accueil)' : 'Mobile Money';
$retour = ($_SESSION['role'] ?? '') === 'admin' ? 'dashboard_admin.php#paiements' : 'dashboard_eleve.php';
$libelleRetour = ($_SESSION['role'] ?? '') === 'admin' ? 'Retour à l\'administration' : 'Retour à mon espace';
journaliser("Reçu {$d['numero_recu']} consulté (paiement #$idPaiement, mode $mode) par " . ($_SESSION['role'] ?? ''), 'INFO', 'paiement');
?>
<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reçu <?= e($d['numero_recu']) ?> — GOMA School</title>
<link rel="stylesheet" href="assets/css/app.css"></head>
<body style="background:#fff;color:#111;padding:24px">
<main style="max-width:720px;margin:auto;border:2px solid #C8922A;border-radius:14px;padding:32px">
  <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px">
    <div><strong style="font-family:'DM Serif Display',serif;font-size:24px">GOMA School Int'l</strong><br><small>École de musique — Misséreté · Donoukin · Tokpota</small></div>
    <div style="text-align:right"><span style="background:#EAF7EE;color:#146c2e;padding:6px 12px;border-radius:999px;font-weight:800">PAIEMENT CONFIRMÉ</span><br><small>Reçu n° <?= e($d['numero_recu']) ?></small></div>
  </div>
  <h1 style="font-family:'DM Serif Display',serif;font-size:34px;margin:26px 0 16px">Reçu de paiement</h1>
  <table style="width:100%;border-collapse:collapse">
    <tr><td style="padding:8px;border-bottom:1px solid #eee;color:#666">Élève</td><td style="padding:8px;border-bottom:1px solid #eee"><?= e($d['eleve_nom']) ?></td></tr>
    <tr><td style="padding:8px;border-bottom:1px solid #eee;color:#666">Formation</td><td style="padding:8px;border-bottom:1px solid #eee"><?= e($d['formation_titre'] ?: $d['domaine_choisi']) ?><?= !empty($d['site']) ? ' — ' . e($d['site']) : '' ?></td></tr>
    <tr><td style="padding:8px;border-bottom:1px solid #eee;color:#666">Montant</td><td style="padding:8px;border-bottom:1px solid #eee;font-size:20px;font-weight:900"><?= number_format((float)$d['montant'],0,',',' ') ?> FCFA</td></tr>
    <tr><td style="padding:8px;border-bottom:1px solid #eee;color:#666">Mode</td><td style="padding:8px;border-bottom:1px solid #eee"><?= e($mode) ?><?= !empty($d['reference']) ? ' · Réf. ' . e($d['reference']) : '' ?><?= !empty($d['reference_client']) ? ' · Réf. client ' . e($d['reference_client']) : '' ?></td></tr>
    <tr><td style="padding:8px;color:#666">Date</td><td style="padding:8px"><?= e(date('d/m/Y', strtotime($d['date_paiement']))) ?></td></tr>
  </table>
  <p style="color:#666;font-size:13px;margin-top:22px">Document officiel GOMA School Int'l. Pour toute réclamation, présentez ce reçu à l'administration.</p>
  <div class="no-print" style="margin-top:24px;display:flex;gap:10px">
    <button class="btn btn-primary" onclick="window.print()">Imprimer / enregistrer en PDF</button>
    <a class="btn btn-ghost" style="color:#111;border-color:#ccc" href="<?= e($retour) ?>"><?= e($libelleRetour) ?></a>
  </div>
</main></body></html>
