-- ============================================================
-- GOMA SCHOOL INT'L — schéma v2 (production)
-- Installation : créer un utilisateur BDD dédié, importer ce fichier.
-- NE PAS l'exécuter en production sur une base existante : utiliser
-- migration_v2.sql. Aucun compte de test n'est créé ici : le premier
-- admin se crée avec `php install.php` (CLI) ou via variables SEED_*.
-- ============================================================
CREATE DATABASE IF NOT EXISTS goma_school CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE goma_school;

CREATE TABLE utilisateurs (
    id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE, telephone VARCHAR(20),
    mot_de_passe VARCHAR(255) NOT NULL, date_naissance DATE,
    role ENUM('eleve','professeur','admin') NOT NULL DEFAULT 'eleve',
    actif TINYINT(1) DEFAULT 1,
    doit_changer_mdp TINYINT(1) DEFAULT 0,
    auth_version INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE eleves (
    id INT PRIMARY KEY, tuteur_nom VARCHAR(100), tuteur_telephone VARCHAR(20),
    domaine_apprentissage VARCHAR(100), niveau_actuel VARCHAR(50),
    FOREIGN KEY (id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE professeurs (
    id INT PRIMARY KEY, specialite VARCHAR(150),
    FOREIGN KEY (id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE formations (
    id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE,
    titre VARCHAR(150) NOT NULL, discipline VARCHAR(80) NOT NULL,
    description TEXT, niveau VARCHAR(50) DEFAULT 'Débutant',
    prix INT NOT NULL COMMENT 'FCFA, prix catalogue (source de vérité paiement)',
    duree_semaines INT DEFAULT 12, actif TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE cours (
    id_cours INT AUTO_INCREMENT PRIMARY KEY, intitule VARCHAR(150) NOT NULL,
    description TEXT, id_professeur INT NOT NULL, formation_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_professeur) REFERENCES professeurs(id) ON DELETE CASCADE,
    FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE emplois_du_temps (
    id_planning INT AUTO_INCREMENT PRIMARY KEY,
    site_de_formation ENUM('Misséreté','Donoukin','Tokpota') NOT NULL,
    date_heure DATETIME NOT NULL, duree_minutes INT DEFAULT 60,
    id_professeur INT NOT NULL, id_cours INT NULL, formation_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_professeur) REFERENCES professeurs(id) ON DELETE CASCADE,
    FOREIGN KEY (id_cours) REFERENCES cours(id_cours) ON DELETE SET NULL,
    FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE inscriptions (
    id_inscription INT AUTO_INCREMENT PRIMARY KEY,
    date_inscription DATE NOT NULL DEFAULT (CURDATE()),
    domaine_choisi VARCHAR(100) NOT NULL, formation_id INT NULL,
    site VARCHAR(50), prix_snapshot INT NOT NULL DEFAULT 0,
    statut ENUM('en_attente_paiement','confirmee','annulee') DEFAULT 'en_attente_paiement',
    mode_paiement ENUM('mobile_money','especes') DEFAULT 'mobile_money',
    id_eleve INT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_eleve) REFERENCES eleves(id) ON DELETE CASCADE,
    FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE paiements (
    id_paiement INT AUTO_INCREMENT PRIMARY KEY, montant DECIMAL(10,2) NOT NULL,
    date_paiement DATE NOT NULL DEFAULT (CURDATE()),
    mode_paiement ENUM('mobile_money','especes') DEFAULT 'mobile_money',
    telephone_mm VARCHAR(20), reference VARCHAR(40) UNIQUE,
    reference_client VARCHAR(100) NULL,
    statut ENUM('initie','en_attente','confirme','echoue','refuse','rembourse') DEFAULT 'en_attente',
    id_eleve INT NOT NULL, id_inscription INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_paiements_ref_client (reference_client),
    FOREIGN KEY (id_eleve) REFERENCES eleves(id) ON DELETE CASCADE,
    FOREIGN KEY (id_inscription) REFERENCES inscriptions(id_inscription) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE recus (
    id_recu INT AUTO_INCREMENT PRIMARY KEY, numero_recu VARCHAR(30) NOT NULL UNIQUE,
    fichier_pdf VARCHAR(255), date_generation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    id_paiement INT NOT NULL UNIQUE,
    FOREIGN KEY (id_paiement) REFERENCES paiements(id_paiement) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notes (
    id_note INT AUTO_INCREMENT PRIMARY KEY, valeur DECIMAL(4,2) NOT NULL,
    commentaire TEXT, competence VARCHAR(80) DEFAULT NULL,
    id_eleve INT NOT NULL, id_professeur INT NOT NULL, id_inscription INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_eleve) REFERENCES eleves(id) ON DELETE CASCADE,
    FOREIGN KEY (id_professeur) REFERENCES professeurs(id) ON DELETE CASCADE,
    FOREIGN KEY (id_inscription) REFERENCES inscriptions(id_inscription) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id_notification INT AUTO_INCREMENT PRIMARY KEY, message TEXT NOT NULL,
    lu TINYINT(1) DEFAULT 0, id_eleve INT NOT NULL, id_note INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_eleve) REFERENCES eleves(id) ON DELETE CASCADE,
    FOREIGN KEY (id_note) REFERENCES notes(id_note) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reset_mdp (
    id INT AUTO_INCREMENT PRIMARY KEY, id_user INT NOT NULL,
    token_hash VARCHAR(64) NOT NULL UNIQUE, expire_at DATETIME NOT NULL,
    utilise TINYINT(1) DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_user) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications_utilisateur (
    id INT AUTO_INCREMENT PRIMARY KEY, id_utilisateur INT NOT NULL, message TEXT NOT NULL,
    lien VARCHAR(255) DEFAULT NULL, lu TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_utilisateur) REFERENCES utilisateurs(id) ON DELETE CASCADE,
    INDEX idx_notif_user (id_utilisateur, lu)
) ENGINE=InnoDB;

-- Garde-fou BDD : même formation, même site, même heure de début = interdit.
CREATE UNIQUE INDEX uq_seance_site_formation_heure ON emplois_du_temps(site_de_formation, formation_id, date_heure);

CREATE TABLE messages_contact (
    id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL, message TEXT NOT NULL,
    telephone VARCHAR(20) DEFAULT NULL, traite TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE tentatives_login (
    id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(150) NOT NULL,
    ip VARCHAR(45) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_tentatives (email, ip, created_at)
) ENGINE=InnoDB;

-- Historique / piste d'audit : actions sensibles tracées et consultables dans l'admin.
CREATE TABLE journal_activite (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    niveau ENUM('INFO','WARN','ERR') DEFAULT 'INFO',
    id_utilisateur INT NULL,
    acteur VARCHAR(100) NULL,
    role VARCHAR(20) NULL,
    ip VARCHAR(45) NULL,
    categorie VARCHAR(40) DEFAULT 'general',
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_journal_date (created_at),
    INDEX idx_journal_user (id_utilisateur),
    INDEX idx_journal_niveau (niveau)
) ENGINE=InnoDB;

-- Catalogue initial : prix INDICATIFS, à ajuster par l'admin (dashboard_admin).
INSERT INTO formations (slug, titre, discipline, description, niveau, prix, duree_semaines) VALUES
 ('piano-debutant','Piano — Programme débutant','Piano','Lecture, technique, harmonie et répertoire progressif.','Débutant',15000,12),
 ('guitare-debutante','Guitare — Programme débutant','Guitare','Accords, rythme, arpèges et jeu en ensemble.','Débutant',15000,12),
 ('chant-debutant','Chant — Programme débutant','Chant','Respiration, justesse, présence scénique et interprétation.','Débutant',12000,12),
 ('percussions-debutant','Percussions — Programme débutant','Percussions','Rythmes, coordination et écoute collective.','Débutant',12000,12),
 ('saxophone-debutant','Saxophone — Programme débutant','Saxophone','Souffle, sonorité, phrasé, jazz et gospel.','Débutant',18000,12),
 ('theorie-musicale-debutant','Théorie musicale — Programme débutant','Théorie musicale','Solfège, harmonie et composition.','Débutant',10000,12),
 ('violon-debutant','Violon — Programme débutant','Violon','Posture, tenue d\'archet, lecture et sonorité.','Débutant',18000,12),
 ('batterie-debutant','Batterie — Programme débutant','Batterie','Coordination, indépendance et groove.','Débutant',15000,12),
 ('trompette-debutant','Trompette — Programme débutant','Trompette','Embouchure, souffle et phrasé.','Débutant',18000,12);
