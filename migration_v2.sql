-- Migration v1 -> v2 (MySQL, base existante). Sauvegarder avant exécution.
ALTER TABLE utilisateurs MODIFY role ENUM('eleve','professeur','admin') NOT NULL DEFAULT 'eleve';
ALTER TABLE eleves ADD COLUMN tuteur_nom VARCHAR(100) DEFAULT NULL, ADD COLUMN tuteur_telephone VARCHAR(20) DEFAULT NULL;
CREATE TABLE IF NOT EXISTS formations (
  id INT AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(80) NOT NULL UNIQUE, titre VARCHAR(150) NOT NULL,
  discipline VARCHAR(80) NOT NULL, description TEXT, niveau VARCHAR(50) DEFAULT 'Débutant',
  prix INT NOT NULL, duree_semaines INT DEFAULT 12, actif TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
ALTER TABLE cours ADD COLUMN formation_id INT NULL, ADD FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE SET NULL;
ALTER TABLE emplois_du_temps ADD COLUMN duree_minutes INT DEFAULT 60, ADD COLUMN formation_id INT NULL,
  ADD FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE SET NULL;
ALTER TABLE inscriptions ADD COLUMN formation_id INT NULL, ADD COLUMN site VARCHAR(50) DEFAULT NULL,
  ADD COLUMN prix_snapshot INT NOT NULL DEFAULT 0,
  ADD COLUMN mode_paiement ENUM('mobile_money','especes') DEFAULT 'mobile_money',
  MODIFY statut ENUM('en_attente_paiement','confirmee','annulee') DEFAULT 'en_attente_paiement',
  ADD FOREIGN KEY (formation_id) REFERENCES formations(id) ON DELETE SET NULL;
ALTER TABLE paiements ADD COLUMN reference VARCHAR(40) UNIQUE,
  MODIFY mode_paiement ENUM('mobile_money','especes') DEFAULT 'mobile_money',
  MODIFY statut ENUM('initie','en_attente','confirme','echoue','refuse') DEFAULT 'en_attente';
ALTER TABLE notes ADD COLUMN competence VARCHAR(80) DEFAULT NULL;
ALTER TABLE reset_mdp ADD COLUMN token_hash VARCHAR(64) DEFAULT NULL, ADD UNIQUE KEY uq_token_hash (token_hash);
CREATE TABLE IF NOT EXISTS notifications_utilisateur (
  id INT AUTO_INCREMENT PRIMARY KEY, id_utilisateur INT NOT NULL, message TEXT NOT NULL,
  lien VARCHAR(255) DEFAULT NULL, lu TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_utilisateur) REFERENCES utilisateurs(id) ON DELETE CASCADE,
  INDEX idx_notif_user (id_utilisateur, lu)) ENGINE=InnoDB;
-- Unicité séance (échoue si des doublons existent déjà : corrigez-les avant)
CREATE UNIQUE INDEX uq_seance_site_formation_heure ON emplois_du_temps(site_de_formation, formation_id, date_heure);
CREATE TABLE IF NOT EXISTS messages_contact (
  id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(100) NOT NULL, email VARCHAR(150) NOT NULL,
  telephone VARCHAR(20) DEFAULT NULL, message TEXT NOT NULL, traite TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS tentatives_login (
  id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(150) NOT NULL, ip VARCHAR(45) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_tentatives (email, ip, created_at)) ENGINE=InnoDB;
-- Puis importer le catalogue : voir INSERT INTO formations dans goma_school.sql
-- et créer le 1er admin : SEED_ADMIN_PASSWORD='...' php install.php
