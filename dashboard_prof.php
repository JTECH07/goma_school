<?php
require_once __DIR__ . '/bootstrap.php';
auth_requise('professeur'); session_securiser();
$idProf = (int) $_SESSION['id'];
$formations = formations_actives($pdo);

// Élèves que CE professeur peut évaluer : inscrits à une formation qu'il enseigne (via ses cours),
// ou ayant au moins une de ses séances. Aucun accès aux autres élèves.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'ajouter_note') {
            $valeur = floatval($_POST['valeur'] ?? -1); $commentaire = trim($_POST['commentaire'] ?? '');
            $competence = trim($_POST['competence'] ?? '');
            $idEleve = (int) ($_POST['id_eleve'] ?? 0); $idInsc = (int) ($_POST['id_inscription'] ?? 0);
            // Vérification d'appartenance : inscription d'un élève d'une formation enseignée par ce prof.
            $chk = $pdo->prepare("SELECT i.id_inscription FROM inscriptions i JOIN cours c ON c.formation_id = i.formation_id
                WHERE i.id_inscription=? AND i.id_eleve=? AND c.id_professeur=? AND i.statut='confirmee' LIMIT 1");
            $chk->execute([$idInsc, $idEleve, $idProf]);
            if (!valider_note($valeur) || !$chk->fetch()) flash('err', "Évaluation refusée : inscription non confirmée (paiement en attente), élève hors de vos cours, ou note invalide (0 à 20).");
            else {
                $pdo->prepare("INSERT INTO notes (valeur,commentaire,competence,id_eleve,id_professeur,id_inscription) VALUES (?,?,?,?,?,?)")
                    ->execute([$valeur, $commentaire, $competence ?: null, $idEleve, $idProf, $idInsc]);
                $idNote = (int) $pdo->lastInsertId();
                notifier($pdo, $idEleve, "Nouvelle évaluation : {$valeur}/20" . ($competence ? " ($competence)" : '') . ($commentaire ? " — $commentaire" : ''), $idNote);
                journaliser("Évaluation #$idNote : {$valeur}/20 pour l'élève #$idEleve (inscription #$idInsc, prof #$idProf)", 'INFO', 'professeur');
                flash('ok', "Note $valeur/20 enregistrée, l'élève a été notifié.");
            }
        } elseif ($action === 'ajouter_cours') {
            $intitule = trim($_POST['intitule'] ?? ''); $description = trim($_POST['description'] ?? '');
            $fid = (int) ($_POST['formation_id'] ?? 0) ?: null;
            $formationValide = $fid === null;
            if ($fid !== null) foreach ($formations as $f) if ((int) $f['id'] === $fid) $formationValide = true;
            if ($intitule === '') flash('err', 'Intitulé requis.');
            elseif (!$formationValide) flash('err', 'Formation introuvable ou inactive.');
            else {
                $pdo->prepare("INSERT INTO cours (intitule,description,id_professeur,formation_id) VALUES (?,?,?,?)")
                    ->execute([$intitule, $description, $idProf, $fid]);
                $newCid = (int) $pdo->lastInsertId();
                journaliser("Cours #$newCid créé par le prof #$idProf : $intitule" . ($fid ? " (formation #$fid)" : ''), 'INFO', 'professeur');
                flash('ok', "Cours « $intitule » ajouté.");
            }
        } elseif ($action === 'ajouter_planning') {
            $site = trim($_POST['site'] ?? ''); $dh = trim($_POST['date_heure'] ?? '');
            $cid = (int) ($_POST['id_cours'] ?? 0) ?: null; $fid = (int) ($_POST['formation_id'] ?? 0) ?: null;
            $duree = max(15, min(240, (int) ($_POST['duree_minutes'] ?? 60)));
            $erreurPlanning = '';
            if (!in_array($site, ['Misséreté','Donoukin','Tokpota'], true) || !strtotime($dh)) $erreurPlanning = 'Site ou date invalide.';
            elseif ($cid) {
                // Si un cours est choisi, on impose son id_professeur (anti-usurpation) et sa formation.
                $c = $pdo->prepare("SELECT * FROM cours WHERE id_cours=? AND id_professeur=?"); $c->execute([$cid, $idProf]);
                $cours = $c->fetch();
                if (!$cours) $erreurPlanning = 'Cours introuvable dans vos cours : séance refusée.';
                else { $fid = !empty($cours['formation_id']) ? (int) $cours['formation_id'] : null; }
            } elseif ($fid) {
                // Séance libre : la formation doit être rattachée à au moins un cours de ce professeur.
                $chk = $pdo->prepare("SELECT COUNT(*) FROM cours WHERE id_professeur=? AND formation_id=?"); $chk->execute([$idProf, $fid]);
                if ((int) $chk->fetchColumn() === 0) $erreurPlanning = 'Formation non rattachée à vos cours : séance refusée.';
            }
            if ($erreurPlanning !== '') flash('err', $erreurPlanning);
            else {
                $conflit = seance_en_conflit($pdo, $idProf, $fid, $site, strtotime($dh), $duree);
                if ($conflit) flash('err', 'Conflit de planning : ' . $conflit);
                else {
                    $pdo->prepare("INSERT INTO emplois_du_temps (site_de_formation,date_heure,duree_minutes,id_professeur,id_cours,formation_id) VALUES (?,?,?,?,?,?)")
                        ->execute([$site, date('Y-m-d H:i:s', strtotime($dh)), $duree, $idProf, $cid, $fid]);
                    $newSid = (int) $pdo->lastInsertId();
                    journaliser("Séance #$newSid planifiée par le prof #$idProf : $site " . date('d/m/Y H:i', strtotime($dh)) . " (durée {$duree} min" . ($fid ? ", formation #$fid" : '') . ')', 'INFO', 'professeur');
                    // Notifier les élèves confirmés de la formation.
                    if ($fid) {
                        $s = $pdo->prepare("SELECT DISTINCT id_eleve FROM inscriptions WHERE formation_id=? AND statut='confirmee'"); $s->execute([$fid]);
                        foreach ($s->fetchAll() as $el) notifier_user($pdo, (int)$el['id_eleve'], 'Nouvelle séance planifiée le ' . date('d/m/Y à H:i', strtotime($dh)) . ' à ' . $site . '.', 'dashboard_eleve.php');
                    }
                    flash('ok', 'Séance planifiée (aucun conflit détecté).');
                }
            }
        } elseif ($action === 'modifier_cours') {
            $cid = (int) ($_POST['id_cours'] ?? 0); $intitule = trim($_POST['intitule'] ?? '');
            $fid = (int) ($_POST['formation_id'] ?? 0) ?: null;
            $chk = $pdo->prepare("SELECT id_cours FROM cours WHERE id_cours=? AND id_professeur=?"); $chk->execute([$cid, $idProf]);
            $formationValide = $fid === null;
            if ($fid !== null) foreach ($formations as $f) if ((int) $f['id'] === $fid) $formationValide = true;
            if (!$chk->fetch()) flash('err', 'Cours introuvable dans vos cours.');
            elseif ($intitule === '') flash('err', 'Intitulé requis.');
            elseif (!$formationValide) flash('err', 'Formation introuvable ou inactive.');
            else {
                $pdo->prepare("UPDATE cours SET intitule=?, description=?, formation_id=? WHERE id_cours=? AND id_professeur=?")
                    ->execute([$intitule, trim($_POST['description'] ?? ''), $fid, $cid, $idProf]);
                journaliser("Cours #$cid modifié par le prof #$idProf : $intitule", 'INFO', 'professeur');
                flash('ok', 'Cours modifié.');
            }
        } elseif ($action === 'supprimer_cours') {
            $cid = (int) ($_POST['id_cours'] ?? 0);
            $chk = $pdo->prepare("SELECT intitule FROM cours WHERE id_cours=? AND id_professeur=?"); $chk->execute([$cid, $idProf]);
            $coursSuppr = $chk->fetch();
            if (!$coursSuppr) flash('err', 'Cours introuvable dans vos cours.');
            else {
                $pdo->prepare("DELETE FROM cours WHERE id_cours=? AND id_professeur=?")->execute([$cid, $idProf]);
                journaliser("Cours #$cid supprimé par le prof #$idProf : {$coursSuppr['intitule']}", 'WARN', 'professeur');
                flash('ok', 'Cours supprimé (les séances liées restent planifiées sans cours rattaché).');
            }
        } elseif ($action === 'modifier_seance' || $action === 'supprimer_seance') {
            $sid = (int) ($_POST['id_planning'] ?? 0);
            $chk = $pdo->prepare("SELECT * FROM emplois_du_temps WHERE id_planning=? AND id_professeur=?"); $chk->execute([$sid, $idProf]); $seance = $chk->fetch();
            if (!$seance) flash('err', 'Séance introuvable dans votre planning.');
            elseif ($action === 'supprimer_seance') {
                $pdo->prepare("DELETE FROM emplois_du_temps WHERE id_planning=?")->execute([$sid]);
                journaliser("Séance #$sid supprimée par le prof #$idProf ({$seance['site_de_formation']} " . date('d/m/Y H:i', strtotime($seance['date_heure'])) . ')', 'WARN', 'professeur');
                flash('ok', 'Séance supprimée.');
            } else {
                $site = trim($_POST['site'] ?? ''); $dh = trim($_POST['date_heure'] ?? '');
                $duree = max(15, min(240, (int) ($_POST['duree_minutes'] ?? 60)));
                $fid = (int) ($seance['formation_id'] ?? 0) ?: null;
                if (!in_array($site, ['Misséreté','Donoukin','Tokpota'], true) || !strtotime($dh)) flash('err', 'Site ou date invalide.');
                else {
                    $conflit = seance_en_conflit($pdo, $idProf, $fid, $site, strtotime($dh), $duree, $sid);
                    if ($conflit) flash('err', 'Conflit de planning : ' . $conflit);
                    else {
                        $pdo->prepare("UPDATE emplois_du_temps SET site_de_formation=?, date_heure=?, duree_minutes=? WHERE id_planning=?")
                            ->execute([$site, date('Y-m-d H:i:s', strtotime($dh)), $duree, $sid]);
                        journaliser("Séance #$sid modifiée par le prof #$idProf : $site " . date('d/m/Y H:i', strtotime($dh)) . " ({$duree} min)", 'INFO', 'professeur');
                        flash('ok', 'Séance modifiée.');
                    }
                }
            }
        } elseif ($action === 'modifier_note') {
            $nid = (int) ($_POST['id_note'] ?? 0); $valeur = floatval($_POST['valeur'] ?? -1);
            $chk = $pdo->prepare("SELECT * FROM notes WHERE id_note=? AND id_professeur=?"); $chk->execute([$nid, $idProf]); $note = $chk->fetch();
            if (!$note || !valider_note($valeur)) flash('err', 'Modification refusée (note invalide ou hors de vos évaluations).');
            else {
                $pdo->prepare("UPDATE notes SET valeur=?, commentaire=?, competence=? WHERE id_note=?")
                    ->execute([$valeur, trim($_POST['commentaire'] ?? ''), trim($_POST['competence'] ?? '') ?: null, $nid]);
                notifier($pdo, (int)$note['id_eleve'], "Votre évaluation a été corrigée : {$valeur}/20.", $nid);
                journaliser("Évaluation #$nid modifiée par le prof #$idProf (élève #{$note['id_eleve']}) : {$valeur}/20", 'INFO', 'professeur');
                flash('ok', "Évaluation modifiée, l'élève a été notifié.");
            }
        } elseif ($action === 'supprimer_note') {
            $nid = (int) ($_POST['id_note'] ?? 0);
            $chk = $pdo->prepare("SELECT * FROM notes WHERE id_note=? AND id_professeur=?"); $chk->execute([$nid, $idProf]); $note = $chk->fetch();
            if ($note) {
                $pdo->prepare("DELETE FROM notes WHERE id_note=?")->execute([$nid]);
                notifier($pdo, (int)$note['id_eleve'], 'Une évaluation vous concernant a été retirée par le professeur.');
                journaliser("Évaluation #$nid supprimée par le prof #$idProf (élève #{$note['id_eleve']}, valeur {$note['valeur']})", 'WARN', 'professeur');
                flash('ok', 'Évaluation supprimée.');
            }
            else flash('err', 'Évaluation introuvable dans vos évaluations.');
        }
    } catch (Throwable $ex) { error_log($ex->getMessage()); flash('err', 'Erreur, réessayez.'); }
    header('Location: dashboard_prof.php#' . match ($action) { 'ajouter_cours','modifier_cours','supprimer_cours' => 'cours', 'ajouter_planning','modifier_seance','supprimer_seance' => 'planning', default => 'evaluations' });
    exit;
}

$st = $pdo->prepare("SELECT u.*, p.specialite FROM utilisateurs u JOIN professeurs p ON p.id=u.id WHERE u.id=?");
$st->execute([$idProf]); $prof = $st->fetch();

$st = $pdo->prepare("SELECT DISTINCT u.id, u.nom, u.email, u.telephone, i.id_inscription, i.domaine_choisi, i.statut, f.titre AS formation
  FROM utilisateurs u JOIN inscriptions i ON i.id_eleve=u.id
  JOIN cours c ON c.formation_id=i.formation_id AND c.id_professeur=?
  LEFT JOIN formations f ON f.id=i.formation_id ORDER BY u.nom");
$st->execute([$idProf]); $eleves = $st->fetchAll();

$st = $pdo->prepare("SELECT * FROM cours WHERE id_professeur=? ORDER BY created_at DESC"); $st->execute([$idProf]); $mesCours = $st->fetchAll();
$st = $pdo->prepare("SELECT edt.*, c.intitule AS cours FROM emplois_du_temps edt LEFT JOIN cours c ON c.id_cours=edt.id_cours WHERE edt.id_professeur=? ORDER BY edt.date_heure ASC");
$st->execute([$idProf]); $planning = $st->fetchAll();
$st = $pdo->prepare("SELECT n.*, u.nom AS eleve FROM notes n JOIN utilisateurs u ON u.id=n.id_eleve WHERE n.id_professeur=? ORDER BY n.created_at DESC LIMIT 15");
$st->execute([$idProf]); $mesNotes = $st->fetchAll();

entete_app('Espace professeur', 'professeur');
?>
<section class="panel" style="margin-bottom:22px"><h2 class="serif" style="font-size:30px">Bonjour, <?= e($prof['nom'] ?? $_SESSION['nom']) ?></h2>
<p style="color:var(--muted)"><?= e($prof['specialite'] ?? '') ?> · Vous ne voyez que les élèves de vos formations.</p></section>
<div class="stats">
  <div class="stat"><b><?= count($eleves) ?></b><span>Élèves de mes formations</span></div>
  <div class="stat"><b><?= count($mesCours) ?></b><span>Mes cours</span></div>
  <div class="stat"><b><?= count(array_filter($planning, fn($p)=>strtotime($p['date_heure'])>time())) ?></b><span>Séances à venir</span></div>
  <div class="stat"><b><?= count($mesNotes) ?></b><span>Dernières évaluations</span></div>
</div>

<section id="p-accueil" class="tab-panel on panel"><h2>Prochaines séances</h2>
<?php if (!$planning): ?><p class="empty">Aucune séance. Planifiez-en une dans l'onglet Planning.</p>
<?php else: ?><div class="table-wrap"><table><tbody>
<?php foreach (array_slice(array_filter($planning, fn($p)=>strtotime($p['date_heure'])>time()),0,8) as $p): ?>
<tr><td><strong><?= e($p['cours'] ?: 'Séance') ?></strong><br><small><?= e(date('d/m/Y à H:i', strtotime($p['date_heure']))) ?> · <?= (int)$p['duree_minutes'] ?> min</small></td><td><?= e($p['site_de_formation']) ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>

<section id="p-eleves" class="tab-panel panel"><h2>Élèves de mes formations</h2>
<?php if (!$eleves): ?><p class="empty">Aucun élève pour le moment. Créez d'abord un cours lié à une formation (onglet Cours), puis les inscriptions des élèves s'y rattacheront.</p>
<?php else: ?><div class="table-wrap"><table><thead><tr><th>Élève</th><th>Formation</th><th>Statut</th><th></th></tr></thead><tbody>
<?php foreach ($eleves as $el): ?><tr><td><strong><?= e($el['nom']) ?></strong><br><small><?= e($el['email']) ?> · <?= e($el['telephone'] ?? '') ?></small></td><td><?= e($el['formation'] ?: $el['domaine_choisi']) ?></td><td><span class="badge"><?= e($el['statut'] === 'confirmee' ? 'Confirmée — évaluable' : 'Paiement en attente — non évaluable') ?></span></td>
<td><?php if ($el['statut'] === 'confirmee'): ?><button class="btn btn-primary btn-sm" type="button" data-evaluer="<?= (int)$el['id'] ?>" data-insc="<?= (int)$el['id_inscription'] ?>" data-nom="<?= e($el['nom']) ?>"><i class="fa-solid fa-star"></i> Évaluer</button><?php else: ?><span style="color:var(--muted);font-size:12px"><i class="fa-solid fa-lock"></i> Après confirmation du paiement</span><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>

<section id="p-cours" class="tab-panel panel"><h2>Mes cours</h2>
<form method="POST" style="margin:16px 0"><?= csrf_field() ?><input type="hidden" name="action" value="ajouter_cours">
  <div class="grid2">
    <div class="f"><label>Intitulé</label><input name="intitule" required placeholder="Ex : Piano débutant — groupe du samedi"></div>
    <div class="f"><label>Formation rattachée</label><select name="formation_id"><option value="">— Aucune —</option><?php foreach ($formations as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['titre']) ?></option><?php endforeach; ?></select></div>
    <div class="f full"><label>Description</label><textarea name="description" rows="2"></textarea></div>
  </div><button class="btn btn-primary">Ajouter le cours</button></form>
<?php if (!$mesCours): ?><p class="empty">Aucun cours.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Intitulé</th><th>Description</th><th>Formation</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($mesCours as $c): $fidC = null; foreach ($formations as $ff) if ((int)$ff['id'] === (int)($c['formation_id'] ?? 0)) $fidC = $ff['titre']; ?>
<tr><td><strong><?= e($c['intitule']) ?></strong>
<details class="edit-box"><summary class="btn btn-edit btn-sm"><i class="fa-solid fa-pen"></i> Modifier</summary>
<form method="POST" class="edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="modifier_cours"><input type="hidden" name="id_cours" value="<?= (int)$c['id_cours'] ?>">
<div class="f"><label>Intitulé</label><input name="intitule" required value="<?= e($c['intitule']) ?>"></div>
<div class="f"><label>Formation rattachée</label><select name="formation_id"><option value="">— Aucune —</option><?php foreach ($formations as $f): ?><option value="<?= (int)$f['id'] ?>" <?= (int)($c['formation_id'] ?? 0)===(int)$f['id']?'selected':'' ?>><?= e($f['titre']) ?></option><?php endforeach; ?></select></div>
<div class="f"><label>Description</label><textarea name="description" rows="2"><?= e($c['description'] ?? '') ?></textarea></div>
<button class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button></form></details></td>
<td><?= e($c['description'] ?: '—') ?></td><td><?= e($fidC ?: '—') ?></td>
<td><form method="POST" class="inline-form" data-confirm="Supprimer ce cours ? Les séances liées resteront planifiées sans cours rattaché." data-confirm-title="Supprimer le cours" data-confirm-ok="Supprimer" data-confirm-variant="danger"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer_cours"><input type="hidden" name="id_cours" value="<?= (int)$c['id_cours'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-trash"></i> Supprimer</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>

<section id="p-planning" class="tab-panel panel"><h2>Planning</h2>
<form method="POST" style="margin:16px 0"><?= csrf_field() ?><input type="hidden" name="action" value="ajouter_planning">
  <div class="grid2">
    <div class="f"><label>Site</label><select name="site" required><option>Misséreté</option><option>Donoukin</option><option>Tokpota</option></select></div>
    <div class="f"><label>Date et heure</label><input type="datetime-local" name="date_heure" required></div>
    <div class="f"><label>Durée (min)</label><input type="number" name="duree_minutes" value="60" min="15" max="240"></div>
    <div class="f"><label>Cours (optionnel)</label><select name="id_cours"><option value="">— Séance libre —</option><?php foreach ($mesCours as $c): ?><option value="<?= (int)$c['id_cours'] ?>"><?= e($c['intitule']) ?></option><?php endforeach; ?></select></div>
    <div class="f"><label>Formation (si séance libre)</label><select name="formation_id"><option value="">—</option><?php foreach ($formations as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['titre']) ?></option><?php endforeach; ?></select></div>
  </div><button class="btn btn-primary">Planifier la séance</button></form>
<p style="color:var(--muted);max-width:760px"><i class="fa-solid fa-triangle-exclamation" style="color:var(--orange2)"></i> Règle anti-conflit : impossible de planifier la même formation au même horaire sur le même site, ni deux séances qui se chevauchent pour vous-même. Le serveur refuse automatiquement.</p>
<?php if (!$planning): ?><p class="empty">Aucune séance.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Date</th><th>Site</th><th>Cours</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($planning as $p): ?><tr><td><strong><?= e(date('d/m/Y H:i', strtotime($p['date_heure']))) ?></strong> (<?= (int)$p['duree_minutes'] ?> min)
<details class="edit-box"><summary class="btn btn-edit btn-sm"><i class="fa-solid fa-pen"></i> Modifier</summary>
<form method="POST" class="edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="modifier_seance"><input type="hidden" name="id_planning" value="<?= (int)$p['id_planning'] ?>">
<div class="f"><label>Site</label><select name="site"><?php foreach (['Misséreté','Donoukin','Tokpota'] as $s): ?><option <?= $p['site_de_formation']===$s?'selected':'' ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
<div class="f"><label>Date et heure</label><input type="datetime-local" name="date_heure" required value="<?= e(date('Y-m-d\TH:i', strtotime($p['date_heure']))) ?>"></div>
<div class="f"><label>Durée (min)</label><input type="number" name="duree_minutes" min="15" max="240" value="<?= (int)$p['duree_minutes'] ?>"></div>
<button class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Enregistrer (contrôle de conflit)</button></form></details></td>
<td><?= e($p['site_de_formation']) ?></td><td><?= e($p['cours'] ?: '—') ?></td>
<td><form method="POST" class="inline-form" data-confirm="Supprimer cette séance du planning ?" data-confirm-title="Supprimer la séance" data-confirm-ok="Supprimer" data-confirm-variant="danger"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer_seance"><input type="hidden" name="id_planning" value="<?= (int)$p['id_planning'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-trash"></i> Supprimer</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>

<section id="p-evaluations" class="tab-panel">
<div class="panel" id="bloc-note" style="margin-bottom:20px"><h2>Nouvelle évaluation</h2>
<p style="color:var(--muted)" id="m-nom">Choisissez un élève via l'onglet Élèves, ou sélectionnez ci-dessous.</p>
<form method="POST" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="ajouter_note">
<input type="hidden" name="id_eleve" id="m-eleve"><input type="hidden" name="id_inscription" id="m-insc">
  <div class="grid2">
    <div class="f"><label>Élève</label><select required id="select-eleve">
      <option value="">Choisir… (seuls les élèves confirmés sont évaluables)</option><?php foreach ($eleves as $el): if ($el['statut'] !== 'confirmee') continue; ?><option data-eleve="<?= (int)$el['id'] ?>" data-insc="<?= (int)$el['id_inscription'] ?>"><?= e($el['nom']) ?> — <?= e($el['formation'] ?: $el['domaine_choisi']) ?></option><?php endforeach; ?></select></div>
    <div class="f"><label>Note /20 (0 à 20)</label><input name="valeur" type="number" step="0.25" min="0" max="20" required placeholder="Ex : 15.5"></div>
    <div class="f"><label>Compétence travaillée</label><select name="competence"><option value="">—</option><option>Technique</option><option>Lecture / solfège</option><option>Rythme</option><option>Oreille</option><option>Répertoire</option><option>Présence scénique</option></select></div>
    <div class="f"><label>Commentaire</label><input name="commentaire" placeholder="Point fort, axe de travail…"></div>
  </div><button class="btn btn-primary">Enregistrer et notifier l'élève</button></form></div>
<div class="panel"><h2>Mes dernières évaluations</h2>
<?php if (!$mesNotes): ?><p class="empty">Aucune évaluation.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Élève</th><th>Note</th><th>Commentaire</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($mesNotes as $n): ?><tr><td><?= e($n['eleve']) ?></td><td><strong><?= e($n['valeur']) ?>/20</strong><?= !empty($n['competence']) ? '<br><small>'.e($n['competence']).'</small>' : '' ?>
<details class="edit-box"><summary class="btn btn-edit btn-sm"><i class="fa-solid fa-pen"></i> Modifier</summary>
<form method="POST" class="edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="modifier_note"><input type="hidden" name="id_note" value="<?= (int)$n['id_note'] ?>">
<div class="f"><label>Note /20</label><input type="number" step="0.25" min="0" max="20" name="valeur" required value="<?= e($n['valeur']) ?>"></div>
<div class="f"><label>Compétence</label><input name="competence" value="<?= e($n['competence'] ?? '') ?>"></div>
<div class="f"><label>Commentaire</label><input name="commentaire" value="<?= e($n['commentaire'] ?? '') ?>"></div>
<button class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button></form></details></td>
<td><?= e($n['commentaire'] ?: '—') ?></td>
<td><form method="POST" class="inline-form" data-confirm="Supprimer cette évaluation ? L'élève sera notifié." data-confirm-title="Supprimer l'évaluation" data-confirm-ok="Supprimer" data-confirm-variant="danger"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer_note"><input type="hidden" name="id_note" value="<?= (int)$n['id_note'] ?>"><button class="btn btn-delete btn-sm"><i class="fa-solid fa-trash"></i> Supprimer</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
</section>
<script>
(function () {
  var champEleve = document.getElementById('m-eleve');
  var champInsc = document.getElementById('m-insc');
  var blocNom = document.getElementById('m-nom');
  var blocNote = document.getElementById('bloc-note');
  function choisirEleve(id, insc, nom) {
    if (champEleve) champEleve.value = id || '';
    if (champInsc) champInsc.value = insc || '';
    if (blocNom) blocNom.textContent = nom || "Choisissez un élève via l'onglet Élèves, ou sélectionnez ci-dessous.";
  }
  document.querySelectorAll('[data-evaluer]').forEach(function (b) {
    b.addEventListener('click', function () {
      choisirEleve(b.dataset.evaluer, b.dataset.insc, b.dataset.nom);
      var sel = document.getElementById('select-eleve');
      if (sel) sel.value = b.dataset.evaluer;
      if (blocNote) blocNote.scrollIntoView({ behavior: 'smooth' });
    });
  });
  var selectEleve = document.getElementById('select-eleve');
  if (selectEleve) {
    selectEleve.addEventListener('change', function () {
      var o = this.options[this.selectedIndex];
      choisirEleve(o.dataset.eleve, o.dataset.insc, o.dataset.eleve ? o.textContent : '');
    });
  }
})();
</script>
<?php pied_app(); ?>
