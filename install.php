<?php
// Installation CLI uniquement (dev SQLite + création du 1er admin).
// Usage : DB_DRIVER=sqlite php install.php
//         SEED_ADMIN_PASSWORD='MotDePasseFort1' php install.php  (sinon généré et affiché une fois)
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI uniquement.\n"); }
require_once __DIR__ . '/connexion.php';

$ddl = [
"CREATE TABLE IF NOT EXISTS utilisateurs (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, email TEXT NOT NULL UNIQUE, telephone TEXT, date_naissance TEXT, mot_de_passe TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'eleve', actif INTEGER DEFAULT 1, doit_changer_mdp INTEGER DEFAULT 0, auth_version INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)",
"CREATE TABLE IF NOT EXISTS eleves (id INTEGER PRIMARY KEY, tuteur_nom TEXT, tuteur_telephone TEXT, domaine_apprentissage TEXT, niveau_actuel TEXT, FOREIGN KEY(id) REFERENCES utilisateurs(id) ON DELETE CASCADE)",
"CREATE TABLE IF NOT EXISTS professeurs (id INTEGER PRIMARY KEY, specialite TEXT, FOREIGN KEY(id) REFERENCES utilisateurs(id) ON DELETE CASCADE)",
"CREATE TABLE IF NOT EXISTS formations (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT NOT NULL UNIQUE, titre TEXT NOT NULL, discipline TEXT NOT NULL, description TEXT, niveau TEXT DEFAULT 'Débutant', prix INTEGER NOT NULL, duree_semaines INTEGER DEFAULT 12, actif INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
"CREATE TABLE IF NOT EXISTS cours (id_cours INTEGER PRIMARY KEY AUTOINCREMENT, intitule TEXT NOT NULL, description TEXT, id_professeur INTEGER NOT NULL, formation_id INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(id_professeur) REFERENCES professeurs(id) ON DELETE CASCADE, FOREIGN KEY(formation_id) REFERENCES formations(id) ON DELETE SET NULL)",
"CREATE TABLE IF NOT EXISTS emplois_du_temps (id_planning INTEGER PRIMARY KEY AUTOINCREMENT, site_de_formation TEXT NOT NULL, date_heure TEXT NOT NULL, duree_minutes INTEGER DEFAULT 60, id_professeur INTEGER NOT NULL, id_cours INTEGER, formation_id INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(id_professeur) REFERENCES professeurs(id) ON DELETE CASCADE, FOREIGN KEY(id_cours) REFERENCES cours(id_cours) ON DELETE SET NULL, FOREIGN KEY(formation_id) REFERENCES formations(id) ON DELETE SET NULL)",
"CREATE TABLE IF NOT EXISTS inscriptions (id_inscription INTEGER PRIMARY KEY AUTOINCREMENT, date_inscription TEXT NOT NULL, domaine_choisi TEXT NOT NULL, formation_id INTEGER, site TEXT, prix_snapshot INTEGER NOT NULL DEFAULT 0, statut TEXT DEFAULT 'en_attente_paiement', mode_paiement TEXT DEFAULT 'mobile_money', id_eleve INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(id_eleve) REFERENCES eleves(id) ON DELETE CASCADE, FOREIGN KEY(formation_id) REFERENCES formations(id) ON DELETE SET NULL)",
"CREATE TABLE IF NOT EXISTS paiements (id_paiement INTEGER PRIMARY KEY AUTOINCREMENT, montant REAL NOT NULL, date_paiement TEXT NOT NULL, mode_paiement TEXT DEFAULT 'mobile_money', telephone_mm TEXT, reference TEXT UNIQUE, reference_client TEXT, statut TEXT DEFAULT 'en_attente', id_eleve INTEGER NOT NULL, id_inscription INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(id_eleve) REFERENCES eleves(id) ON DELETE CASCADE, FOREIGN KEY(id_inscription) REFERENCES inscriptions(id_inscription) ON DELETE CASCADE)",
"CREATE TABLE IF NOT EXISTS recus (id_recu INTEGER PRIMARY KEY AUTOINCREMENT, numero_recu TEXT NOT NULL UNIQUE, fichier_pdf TEXT, date_generation TEXT DEFAULT CURRENT_TIMESTAMP, id_paiement INTEGER NOT NULL UNIQUE, FOREIGN KEY(id_paiement) REFERENCES paiements(id_paiement) ON DELETE CASCADE)",
"CREATE TABLE IF NOT EXISTS notes (id_note INTEGER PRIMARY KEY AUTOINCREMENT, valeur REAL NOT NULL, commentaire TEXT, competence TEXT, id_eleve INTEGER NOT NULL, id_professeur INTEGER NOT NULL, id_inscription INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(id_eleve) REFERENCES eleves(id) ON DELETE CASCADE, FOREIGN KEY(id_professeur) REFERENCES professeurs(id) ON DELETE CASCADE, FOREIGN KEY(id_inscription) REFERENCES inscriptions(id_inscription) ON DELETE CASCADE)",
"CREATE TABLE IF NOT EXISTS notifications (id_notification INTEGER PRIMARY KEY AUTOINCREMENT, message TEXT NOT NULL, lu INTEGER DEFAULT 0, id_eleve INTEGER NOT NULL, id_note INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(id_eleve) REFERENCES eleves(id) ON DELETE CASCADE, FOREIGN KEY(id_note) REFERENCES notes(id_note) ON DELETE SET NULL)",
"CREATE TABLE IF NOT EXISTS reset_mdp (id INTEGER PRIMARY KEY AUTOINCREMENT, id_user INTEGER NOT NULL, token_hash TEXT NOT NULL UNIQUE, expire_at TEXT NOT NULL, utilise INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(id_user) REFERENCES utilisateurs(id) ON DELETE CASCADE)",
"CREATE TABLE IF NOT EXISTS messages_contact (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, email TEXT NOT NULL, telephone TEXT, message TEXT NOT NULL, traite INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
"CREATE TABLE IF NOT EXISTS tentatives_login (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT NOT NULL, ip TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
"CREATE INDEX IF NOT EXISTS idx_tentatives ON tentatives_login(email, ip, created_at)",
"CREATE TABLE IF NOT EXISTS notifications_utilisateur (id INTEGER PRIMARY KEY AUTOINCREMENT, id_utilisateur INTEGER NOT NULL, message TEXT NOT NULL, lien TEXT, lu INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(id_utilisateur) REFERENCES utilisateurs(id) ON DELETE CASCADE)",
"CREATE INDEX IF NOT EXISTS idx_notif_user ON notifications_utilisateur(id_utilisateur, lu)",
"CREATE TABLE IF NOT EXISTS journal_activite (id INTEGER PRIMARY KEY AUTOINCREMENT, niveau TEXT DEFAULT 'INFO', id_utilisateur INTEGER, acteur TEXT, role TEXT, ip TEXT, categorie TEXT DEFAULT 'general', message TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
"CREATE INDEX IF NOT EXISTS idx_journal_date ON journal_activite(created_at)",
"CREATE INDEX IF NOT EXISTS idx_journal_user ON journal_activite(id_utilisateur)",
"CREATE INDEX IF NOT EXISTS idx_journal_niveau ON journal_activite(niveau)",
];
// DDL SQLite uniquement pour le dev local. En MySQL : importer goma_school.sql AVANT php install.php.
if (env('DB_DRIVER','mysql') === 'sqlite') {
    foreach ($ddl as $sql) $pdo->exec($sql);
    // Migration douce des bases SQLite existantes (colonnes ajoutées après la v1).
    $ajouterColonne = static function (PDO $pdo, string $table, string $colonne, string $definition): void {
        $cols = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(), 'name');
        if (!in_array($colonne, $cols, true)) $pdo->exec("ALTER TABLE $table ADD COLUMN $colonne $definition");
    };
    $ajouterColonne($pdo, 'inscriptions', 'mode_paiement', "TEXT DEFAULT 'mobile_money'");
    $ajouterColonne($pdo, 'utilisateurs', 'doit_changer_mdp', "INTEGER DEFAULT 0");
    $ajouterColonne($pdo, 'utilisateurs', 'auth_version', "INTEGER NOT NULL DEFAULT 0");
    $ajouterColonne($pdo, 'paiements', 'reference_client', "TEXT");
    $ajouterColonne($pdo, 'messages_contact', 'telephone', "TEXT");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_paiements_ref_client ON paiements(reference_client)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_journal_date ON journal_activite(created_at)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_journal_user ON journal_activite(id_utilisateur)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_journal_niveau ON journal_activite(niveau)");
    // Contrainte anti-doublon de séance : MySQL l'a en dur dans goma_school.sql.
    // SQLite : créée si aucune donnée existante ne viole déjà la règle.
    try {
        $doublons = (int) $pdo->query("SELECT COUNT(*) FROM (SELECT 1 FROM emplois_du_temps GROUP BY site_de_formation, formation_id, date_heure HAVING COUNT(*) > 1)")->fetchColumn();
        if ($doublons === 0) $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_seance_site_formation_heure ON emplois_du_temps(site_de_formation, formation_id, date_heure)");
        else echo "Attention : $doublons doublon(s) de séance existant(s), index unique non créé. Corrigez les doublons puis relancez install.php.\n";
    } catch (Throwable $ex) { echo "Index anti-doublon non créé : " . $ex->getMessage() . "\n"; }
} else {
    echo "MySQL détecté : schéma supposé déjà importé (goma_school.sql). Vérification des tables…\n";
    $pdo->query("SELECT COUNT(*) FROM formations");
    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications_utilisateur (id INT AUTO_INCREMENT PRIMARY KEY, id_utilisateur INT NOT NULL, message TEXT NOT NULL, lien VARCHAR(255) NULL, lu TINYINT(1) DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (id_utilisateur) REFERENCES utilisateurs(id) ON DELETE CASCADE) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS journal_activite (id BIGINT AUTO_INCREMENT PRIMARY KEY, niveau ENUM('INFO','WARN','ERR') DEFAULT 'INFO', id_utilisateur INT NULL, acteur VARCHAR(100) NULL, role VARCHAR(20) NULL, ip VARCHAR(45) NULL, categorie VARCHAR(40) DEFAULT 'general', message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_journal_date (created_at), INDEX idx_journal_user (id_utilisateur), INDEX idx_journal_niveau (niveau)) ENGINE=InnoDB");
    try { $pdo->exec("ALTER TABLE inscriptions ADD COLUMN mode_paiement ENUM('mobile_money','especes') DEFAULT 'mobile_money'"); } catch (Throwable) {}
    try { $pdo->exec("ALTER TABLE paiements MODIFY mode_paiement ENUM('mobile_money','especes') DEFAULT 'mobile_money'"); } catch (Throwable) {}
    try { $pdo->exec("ALTER TABLE utilisateurs ADD COLUMN doit_changer_mdp TINYINT(1) DEFAULT 0"); } catch (Throwable) {}
    try { $pdo->exec("ALTER TABLE utilisateurs ADD COLUMN auth_version INT NOT NULL DEFAULT 0"); } catch (Throwable) {}
    try { $pdo->exec("ALTER TABLE paiements ADD COLUMN reference_client VARCHAR(100) NULL"); } catch (Throwable) {}
    try { $pdo->exec("ALTER TABLE paiements MODIFY statut ENUM('initie','en_attente','confirme','echoue','refuse','rembourse') DEFAULT 'en_attente'"); } catch (Throwable) {}
}

$formations = [
 ['piano-debutant','Piano — Programme débutant','Piano','Lecture, technique, harmonie et répertoire progressif.',15000],
 ['guitare-debutante','Guitare — Programme débutant','Guitare','Accords, rythme, arpèges et jeu en ensemble.',15000],
 ['chant-debutant','Chant — Programme débutant','Chant','Respiration, justesse, présence scénique et interprétation.',12000],
 ['percussions-debutant','Percussions — Programme débutant','Percussions','Rythmes, coordination et écoute collective.',12000],
 ['saxophone-debutant','Saxophone — Programme débutant','Saxophone','Souffle, sonorité, phrasé, jazz et gospel.',18000],
 ['theorie-musicale-debutant','Théorie musicale — Programme débutant','Théorie musicale','Solfège, harmonie et composition.',10000],
 ['violon-debutant','Violon — Programme débutant','Violon','Posture, tenue d\'archet, lecture et sonorité.',18000],
 ['batterie-debutant','Batterie — Programme débutant','Batterie','Coordination, indépendance et groove.',15000],
 ['trompette-debutant','Trompette — Programme débutant','Trompette','Embouchure, souffle et phrasé.',18000],
];
$ins = $pdo->prepare(env('DB_DRIVER','mysql') === 'sqlite'
    ? "INSERT OR IGNORE INTO formations (slug,titre,discipline,description,prix) VALUES (?,?,?,?,?)"
    : "INSERT IGNORE INTO formations (slug,titre,discipline,description,prix) VALUES (?,?,?,?,?)");
foreach ($formations as $f) $ins->execute($f);

function creer_compte(PDO $pdo, string $nom, string $email, string $mdp, string $role, ?string $extra = null): int {
    $s = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = ?"); $s->execute([$email]);
    if ($id = $s->fetchColumn()) return (int) $id;
    $pdo->prepare("INSERT INTO utilisateurs (nom,email,telephone,mot_de_passe,role) VALUES (?,?,?,?,?)")
        ->execute([$nom, $email, '', password_hash($mdp, PASSWORD_DEFAULT), $role]);
    $id = (int) $pdo->lastInsertId();
    if ($role === 'professeur') $pdo->prepare("INSERT INTO professeurs (id,specialite) VALUES (?,?)")->execute([$id, $extra ?? '']);
    if ($role === 'eleve') $pdo->prepare("INSERT INTO eleves (id,niveau_actuel) VALUES (?,?)")->execute([$id, 'Débutant']);
    return $id;
}

$adminMdp = env('SEED_ADMIN_PASSWORD');
$genere = false;
if ($adminMdp === '') { $adminMdp = bin2hex(random_bytes(6)); $genere = true; }
creer_compte($pdo, 'Administrateur GOMA', env('SEED_ADMIN_EMAIL', 'admin@gomaschool.bj'), $adminMdp, 'admin');
echo $genere ? "Compte admin créé — mot de passe temporaire (à changer) : $adminMdp\n" : "Compte admin créé.\n";

if (env('APP_ENV', 'production') !== 'production') {
    $profId = creer_compte($pdo, 'Jean ADANLE', 'prof@gomaschool.bj', 'Professeur123', 'professeur', 'Piano et théorie musicale');
    $eleveId = creer_compte($pdo, 'Koffi MENSAH', 'koffi.mensah@gmail.com', 'Eleve12345', 'eleve');
    $fid = (int) $pdo->query("SELECT id FROM formations WHERE slug='piano-debutant'")->fetchColumn();
    $cours = $pdo->prepare("SELECT COUNT(*) FROM cours WHERE id_professeur=?"); $cours->execute([$profId]);
    if ((int) $cours->fetchColumn() === 0) {
        $pdo->prepare("INSERT INTO cours (intitule,description,id_professeur,formation_id) VALUES ('Piano débutant','Bases du piano',?,?)")->execute([$profId,$fid]);
        $cid = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO emplois_du_temps (site_de_formation,date_heure,id_professeur,id_cours,formation_id) VALUES ('Misséreté',?, ?, ?,?)")
            ->execute([date('Y-m-d H:i:s', strtotime('+2 days', time())), $profId, $cid, $fid]);
        $pdo->prepare("INSERT INTO inscriptions (date_inscription,domaine_choisi,formation_id,site,prix_snapshot,statut,id_eleve) VALUES (?,?,?,?,?,'en_attente_paiement',?)")
            ->execute([date('Y-m-d'),'Piano',$fid,'Misséreté',15000,$eleveId]);
        echo "Comptes démo créés (prof@gomaschool.bj / koffi.mensah@gmail.com).\n";
    }
}
echo "Installation terminée.\n";
