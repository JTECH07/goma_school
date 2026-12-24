# GOMA School Int'l — Plateforme de gestion

Site vitrine et espace de gestion pour l'école de musique **GOMA School Int'l** (Misséreté, Donoukin, Tokpota — Bénin).

Fonctionnalités principales :

- Site public : accueil, à propos, cours et tarifs, programmes, galerie, contact, pages légales, SEO (canonical, Open Graph, sitemap, robots).
- Comptes : élève, professeur, administrateur. Inscription publique en **deux étapes**, connexion, mot de passe oublié, réinitialisation par jeton, **Mon compte** (profil + changement de mot de passe), révocation des sessions après changement/réinitialisation.
- Paiements : Mobile Money en ligne (déclaration par l'élève, vérification et confirmation par l'administration, webhook passerelle sécurisé) et **espèces à l'accueil** encaissés uniquement par un administrateur. Reçus officiels numérotés, remboursements, annulations.
- Espaces : tableau de bord élève (notifications unifiées, échéances, reçus), professeur (planning avec contrôle des conflits et des formations, évaluations), administration (paiements, encaissements espèces, création d'élève à l'accueil, formations, professeurs, élèves, messages, **Historique** filtrable + export CSV, second administrateur, réinitialisation de mot de passe).
- Sécurité : CSRF sur tous les formulaires, sessions durcies, rate-limit, journalisation BDD + fichiers, protections d'accès aux fichiers sensibles, en-têtes HTTP.

## 1. Prérequis

- PHP **8.1+** (testé sur PHP 8.4) avec les extensions `pdo_mysql` (production) ou `pdo_sqlite` (développement), `openssl`, `mbstring`, `session`.
- MySQL 8 / MariaDB en production.
- Apache (avec `mod_rewrite` et `.htaccess`) ou Nginx.
- `mysqldump` pour les sauvegardes MySQL (production).
- Python 3 + `curl` uniquement pour lancer les tests.

Aucun gestionnaire de dépendances (Composer/npm) n'est requis : le code CSS/JS est local, les polices et icônes viennent de CDN publics.

## 2. Installation locale (développement, SQLite)

```bash
cp .env.example .env
```

Adapter `.env` :

```dotenv
APP_ENV=development
APP_URL=http://localhost:8099
DB_DRIVER=sqlite
DB_SQLITE_PATH=data/goma.sqlite
SEED_ADMIN_PASSWORD=Admin12345secret
MAIL_FROM=contact@gomaschool.bj
MOBILE_MONEY_NUMBER=+229 01 XX XX XX XX
```

Créer la base et les données de démonstration :

```bash
DB_DRIVER=sqlite php install.php
```

Lancer le serveur PHP intégré **avec le routeur** (indispensable pour bloquer `.env`, `data/`, `logs/`, `.sql`, etc.) :

```bash
php -S 127.0.0.1:8099 -t . router.php
```

Comptes de démonstration (créés uniquement si `APP_ENV` ≠ `production`) :

| Rôle | E-mail | Mot de passe |
| --- | --- | --- |
| Administrateur | `admin@gomaschool.bj` | `Admin12345secret` (ou `SEED_ADMIN_PASSWORD`) |
| Professeur | `prof@gomaschool.bj` | `Professeur123` |
| Élève | `koffi.mensah@gmail.com` | `Eleve12345` |

En local, `install.php` est idempotent : il migre en douceur une base SQLite existante (colonnes `auth_version`, `doit_changer_mdp`, `reference_client`, table `journal_activite`, index anti-doublon de séance). Si des doublons de séances existent déjà, l'index unique est ignoré avec un avertissement : nettoyez les doublons puis relancez `php install.php`.

## 3. Déploiement en production (MySQL)

### 3.1 Base de données

```sql
CREATE DATABASE goma_school CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'goma_app'@'127.0.0.1' IDENTIFIED BY 'MOT_DE_PASSE_FORT';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX ON goma_school.* TO 'goma_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Importer le schéma :

```bash
mysql -u root -p goma_school < goma_school.sql
```

Pour une base v1 existante, appliquer aussi `migration_v2.sql` (ajout de `journal_activite`, `reference_client`, `auth_version`, `doit_changer_mdp`, statut `rembourse`, mode `especes`). Vérifiez le contenu du fichier avant exécution.

Créer le premier administrateur et vérifier les tables :

```bash
APP_ENV=production DB_DRIVER=mysql SEED_ADMIN_PASSWORD='MotDePasseAdminFort1' php install.php
```

Notez le mot de passe admin affiché s'il est généré automatiquement : il n'est montré qu'une fois. Changez-le ensuite depuis **Mon compte**.

### 3.2 Variables d'environnement

En production, ne déployez pas de fichier `.env` accessible publiquement ; préférez les variables d'environnement du serveur (PHP-FPM / Apache) ou un `.env` à la racine avec permissions `chmod 640` et propriétaire `root:www-data`.

| Variable | Rôle |
| --- | --- |
| `APP_ENV` | `production` (les comptes de démo ne sont pas créés) |
| `APP_URL` | URL publique HTTPS, ex. `https://gomaschool.bj` (utilisée pour les liens de reset, canonical, sitemap) |
| `DB_DRIVER` | `mysql` en production, `sqlite` en local |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Connexion MySQL |
| `MAIL_FROM` | Expéditeur des e-mails (obligatoire pour l'envoi) |
| `WHATSAPP_NUMBER` | Numéro WhatsApp affiché dans le pied de page (chiffres, indicatif compris) |
| `MOBILE_MONEY_NUMBER` | Numéro Mobile Money de l'école affiché aux élèves |
| `WEBHOOK_SECRET` | Secret partagé avec la passerelle Mobile Money |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS` | Envoi SMTP (recommandé) |
| `BACKUP_DIR`, `BACKUP_KEEP_DAYS` | Dossier et rétention des sauvegardes (voir §6) |
| `SEED_ADMIN_PASSWORD`, `SEED_ADMIN_EMAIL` | Utilisés uniquement par `install.php` lors de la création initiale |

**E-mails / SMTP** : si `SMTP_HOST` est renseigné, la plateforme utilise une implémentation SMTP native (`tls` = STARTTLS port 587, `ssl` = port 465). Sinon, elle tente `mail()` de PHP. Si l'envoi échoue, l'action métier aboutit quand même et l'erreur est journalisée dans `logs/`.

### 3.3 Serveur web

Le document root doit pointer sur le dossier de l'application. Les protections sont fournies pour Apache (`.htaccess`) et pour le serveur PHP intégré (`router.php`). En Nginx, ajoutez les règles équivalentes :

```nginx
server {
    listen 443 ssl http2;
    server_name gomaschool.bj;
    root /var/www/goma_school;
    index index.php;

    # Bloquer fichiers cachés, bases, sauvegardes, documentation, scripts
    location ~ /\.(?!well-known) { deny all; }
    location ~* \.(env|sql|log|md|sqlite|sqlite3|db|bak|old|ini|sh)$ { deny all; }
    location ~ ^/(data|logs|backups|vendor|tests|scripts)(/|$) { deny all; }
    location = /install.php { deny all; }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

Avec Apache, vérifiez que `AllowOverride All` est actif et que le module `rewrite` est chargé. Le `.htaccess` fourni est compatible PHP-FPM (les directives `php_flag` sont conditionnées à `mod_php`).

Permissions conseillées (utilisateur serveur `www-data`) :

```bash
chown -R www-data:www-data /var/www/goma_school
chmod 750 /var/www/goma_school/data /var/www/goma_school/logs /var/www/goma_school/backups
chmod 640 /var/www/goma_school/.env   # si utilisé
```

En production avec MySQL, seuls `logs/` (et le dossier de sauvegarde hors racine) doivent être inscriptibles.

### 3.4 HTTPS, légal et SEO

- Forcer HTTPS et ne jamais exposer `install.php`, `.env`, `data/`, `logs/`.
- Renseigner les mentions légales (RCCM/IFU, coordonnées de l'hébergeur) dans `mentions_legales.php`.
- Mettre à jour `APP_URL` et les URLs absolues de `sitemap.xml` / `robots.txt` si le domaine change.
- Remplacer l'image de partage Open Graph (`assets/images/hero-student.svg`) par une image 1200×630 JPG/PNG et ajuster `includes/layout.php`.

## 4. Paiements

### Mobile Money (élève)

1. L'élève choisit **Mobile Money en ligne** à l'étape 2 de l'inscription, puis voit le numéro configuré par `MOBILE_MONEY_NUMBER`.
2. Étape 1 de paiement : numéro de l'école + montant (calculé côté serveur depuis `prix_snapshot`).
3. Étape 2 : l'élève saisit son numéro Mobile Money et la référence de transaction reçue par SMS/USSD. Une même référence ne peut pas être réutilisée pour deux paiements en attente ou confirmés.
4. Le paiement reste `en_attente` ; l'élève ne peut ni le modifier ni l'annuler.
5. L'administration confirme (reçu + inscription confirmée) ou refuse (élève notifié). La confirmation est centralisée dans `confirmer_paiement()` (transaction, vérification du montant, anti-doublon, reçu unique, notification).

### Webhook passerelle

Endpoint : `POST /webhook_paiement.php` (JSON).

```json
{"reference":"GS-XXXXXXXXXXXX","statut":"confirme","montant":15000}
```

Deux modes d'authentification :

- **Statique** : en-tête `X-Webhook-Secret` égal à `WEBHOOK_SECRET`.
- **Signé (recommandé)** : en-têtes `X-Webhook-Timestamp` (Unix, tolérance 5 min) et `X-Webhook-Signature` = HMAC-SHA256 de `timestamp + "." + corps_brut` avec `WEBHOOK_SECRET` (préfixe `sha256=` accepté).

Le montant est vérifié s'il est fourni, seuls les paiements Mobile Money sont acceptés, et l'appel est idempotent (un paiement déjà confirmé retourne 200 « déjà confirmé » avec le même reçu).

### Espèces à l'accueil (admin uniquement)

- L'élève choisit « Espèces à l'accueil » : aucun paiement n'est créé, l'inscription reste `en_attente_paiement`.
- L'administration encaisse depuis la section « Paiements en espèces à l'accueil » ou crée un élève walk-in (compte + inscription + encaissement en une fois).
- L'encaissement crée un paiement espèces confirmé, émet le reçu, confirme l'inscription, neutralise d'éventuelles déclarations Mobile Money en attente et notifie l'élève.

## 5. Sécurité et historique

- Protections `.htaccess` + `router.php` : `.env`, `.git`, `data/`, `logs/`, `backups/`, `tests/`, `scripts/`, `vendor/`, `*.sql`, `*.md`, `*.sqlite`, `*.log` inaccessibles en HTTP.
- CSRF sur tous les POST, y compris déconnexion (formulaire POST dans les espaces connectés, lien GET signé `?token=` sur les pages publiques). Les requêtes sans jeton valide reçoivent 403.
- Rate-limit BDD : connexion (5 essais / 15 min par e-mail + IP), demandes de réinitialisation (par IP et par e-mail), inscription, contact (honeypot + 5 messages / 15 min).
- Mots de passe : 10 caractères minimum, lettres et chiffres ; hachage `password_hash`. `utilisateurs.auth_version` est incrémenté à chaque changement/réinitialisation et invalide toutes les sessions existantes.
- Journalisation : `journaliser()` écrit dans `logs/goma_AAAAMMJJ.log` et dans la table `journal_activite` (niveau, auteur, rôle, IP, catégorie, message, date). L'admin consulte l'onglet **Historique** (filtres recherche/niveau/catégorie/auteur/dates, pagination) et exporte en CSV (`export_historique.php`, protection injection tableur). Pensez à purger périodiquement `journal_activite` et les fichiers de logs selon votre politique de rétention.

## 6. Sauvegardes

Script fourni (CLI uniquement) :

```bash
php scripts/sauvegarde.php
```

- MySQL : `mysqldump --single-transaction --quick --routines --triggers` (mot de passe passé par `MYSQL_PWD`, jamais en argument).
- SQLite : copie cohérente via `VACUUM INTO`.
- Copie `.env` si présent (permissions 600).
- Rotation automatique des fichiers de plus de `BACKUP_KEEP_DAYS` jours (30 par défaut).
- Dossier par défaut `backups/` (bloqué par le serveur web, ignoré par Git) ; configurez `BACKUP_DIR` hors racine web en production.

Exemple de cron quotidien à 02h30 :

```cron
30 2 * * * cd /var/www/goma_school && BACKUP_DIR=/var/backups/goma php scripts/sauvegarde.php >> /var/log/goma_backup.log 2>&1
```

Testez régulièrement une restauration sur un environnement de préproduction.

## 7. Tests

```bash
bash tests/run_tests.sh
```

Le script crée une base SQLite temporaire via `install.php`, démarre un serveur PHP isolé avec `router.php`, puis exécute `tests/test_e2e.py`. La suite vérifie notamment :

- blocage HTTP des fichiers sensibles, pages légales, SEO, CSRF, déconnexion ;
- rate-limit connexion et contact, honeypot ;
- inscription en deux étapes, présélection par slug, espèces ;
- paiements Mobile Money (référence client, anti-doublon, confirmation idempotente, reçu, Cache-Control) ;
- webhook signé HMAC, remboursement, annulation ;
- encaissement espèces, création d'élève à l'accueil, second administrateur ;
- historique admin filtré + export CSV ;
- planning professeur (cours forgé/formation non rattachée refusés, conflit, journalisation) ;
- changement/réinitialisation de mot de passe et révocation des sessions ;
- notifications unifiées dans `notifications_utilisateur`.

## 8. Arborescence utile

- `index.php`, `cours.php`, `formation.php`, `inscription.php`, `contact.php`, `paiement.php`, `generer_recu.php` : parcours public et paiement.
- `dashboard_eleve.php`, `dashboard_prof.php`, `dashboard_admin.php`, `mon_compte.php`, `notifications.php` : espaces connectés.
- `bootstrap.php`, `securite.php`, `config.php`, `connexion.php` : socle applicatif et helpers métier.
- `includes/layout.php`, `assets/css/app.css` : gabarit, modale de confirmation intégrée, styles.
- `install.php`, `goma_school.sql`, `migration_v2.sql` : installation et schémas.
- `webhook_paiement.php`, `export_historique.php`, `scripts/sauvegarde.php`, `router.php`, `.htaccess` : intégrations, export, sauvegarde et sécurité serveur.
- `tests/` : suite de tests automatisés.
