<?php
// Export CSV de l'historique des actions (admin uniquement), mêmes filtres que l'onglet Historique.
require_once __DIR__ . '/bootstrap.php';
auth_requise('admin'); session_securiser();

$hQ = trim((string) ($_GET['hq'] ?? ''));
$hNiveau = strtoupper(trim((string) ($_GET['hniveau'] ?? '')));
$hCat = trim((string) ($_GET['hcategorie'] ?? ''));
$hActeur = trim((string) ($_GET['hacteur'] ?? ''));
$hDu = trim((string) ($_GET['hdu'] ?? ''));
$hAu = trim((string) ($_GET['hau'] ?? ''));
if (!in_array($hNiveau, ['INFO','WARN','ERR'], true)) $hNiveau = '';
if (!in_array($hCat, journal_categories(), true)) $hCat = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hDu) || strtotime($hDu . ' 00:00:00') === false) $hDu = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hAu) || strtotime($hAu . ' 00:00:00') === false) $hAu = '';

$where = []; $params = [];
if ($hQ !== '') {
    $where[] = "(message LIKE ? OR acteur LIKE ? OR ip LIKE ? OR categorie LIKE ? OR role LIKE ?" . (ctype_digit($hQ) ? " OR id_utilisateur = ?" : '') . ")";
    $like = '%' . $hQ . '%'; $params = array_merge($params, [$like, $like, $like, $like, $like]);
    if (ctype_digit($hQ)) $params[] = (int) $hQ;
}
if ($hNiveau !== '') { $where[] = "niveau = ?"; $params[] = $hNiveau; }
if ($hCat !== '') { $where[] = "categorie = ?"; $params[] = $hCat; }
if ($hActeur !== '') {
    if (ctype_digit($hActeur)) { $where[] = "id_utilisateur = ?"; $params[] = (int) $hActeur; }
    else { $where[] = "acteur LIKE ?"; $params[] = '%' . $hActeur . '%'; }
}
if ($hDu !== '') { $where[] = "created_at >= ?"; $params[] = $hDu . ' 00:00:00'; }
if ($hAu !== '') { $where[] = "created_at <= ?"; $params[] = $hAu . ' 23:59:59'; }
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

try {
    $st = $pdo->prepare("SELECT created_at, niveau, categorie, id_utilisateur, acteur, role, ip, message FROM journal_activite" . $whereSql . " ORDER BY created_at DESC, id DESC LIMIT 5000");
    $st->execute($params);
    $lignes = $st->fetchAll();
} catch (Throwable $ex) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    die('Historique indisponible : la table journal_activite n\'est pas encore migrée.');
}

$filtresTxt = array_filter([
    'q=' . $hQ, 'niveau=' . $hNiveau, 'categorie=' . $hCat, 'auteur=' . $hActeur,
    'du=' . $hDu, 'au=' . $hAu
], static fn($v) => !str_ends_with($v, '='));
journaliser("Export CSV de l'historique (" . count($lignes) . " ligne(s)" . ($filtresTxt ? ', filtres : ' . implode(', ', $filtresTxt) : '') . ")", 'INFO', 'admin');

$nomFichier = 'goma_historique_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
$sortie = fopen('php://output', 'w');
fwrite($sortie, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel
fputcsv($sortie, ['Date', 'Niveau', 'Catégorie', 'ID utilisateur', 'Auteur', 'Rôle', 'IP', 'Message'], ';', '"', '\\');
$proteger = static function (?string $v): string {
    $v = (string) ($v ?? '');
    // Neutralise les formules tableur (CSV injection).
    if ($v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) $v = "'" . $v;
    return $v;
};
foreach ($lignes as $l) {
    fputcsv($sortie, [
        date('d/m/Y H:i:s', strtotime((string) $l['created_at'])),
        $proteger($l['niveau']),
        $proteger($l['categorie']),
        $l['id_utilisateur'] !== null ? (string) (int) $l['id_utilisateur'] : '',
        $proteger($l['acteur']),
        $proteger($l['role']),
        $proteger($l['ip']),
        $proteger($l['message']),
    ], ';', '"', '\\');
}
fclose($sortie);
exit;
