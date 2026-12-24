<?php
// Sécurité globale : en-têtes, XSS, CSRF, sessions, rate-limit BDD, validation.
// À inclure via bootstrap.php dans toutes les pages.

function e(?string $v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
function xss(string $v): string { return e(trim($v)); } // compat ancien code

function securite_headers(): void {
    if (headers_sent()) return;
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com; script-src 'self' 'unsafe-inline'; img-src 'self' data: https://images.unsplash.com https://upload.wikimedia.org https://thumb.wikimedia.org; media-src 'self' https://assets.mixkit.co; object-src 'none'; base-uri 'self'");
}

function session_demarrage(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'secure' => $https, 'samesite' => 'Lax']);
    session_start();
    securite_headers();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">'; }
function csrf_verifier(): void {
    $recu = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) $recu)) {
        http_response_code(403);
        journaliser('CSRF bloqué sur ' . ($_SERVER['REQUEST_URI'] ?? '?'), 'WARN', 'securite');
        die('Requête non autorisée (token CSRF). Revenez en arrière et réessayez.');
    }
}
function csrf_renouveler(): void { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }

function session_securiser(): void {
    if (!headers_sent()) {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('Vary: Cookie');
    }
    if (isset($_SESSION['_actif']) && time() - (int) $_SESSION['_actif'] > 1800) {
        $uid = $_SESSION['id'] ?? null;
        journaliser('Session expirée par inactivité' . ($uid ? " (utilisateur #$uid)" : ''), 'INFO', 'securite');
        $_SESSION = [];
        session_destroy();
        header('Location: login.php?err=expire'); exit;
    }
    $_SESSION['_actif'] = time();
}

/** Déconnecte la session courante proprement (sans redirection). */
function session_deconnecter(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Vérifie que le compte existe toujours, est actif, garde son rôle et que sa version
 * d'authentification n'a pas changé (mot de passe changé/réinitialisé => sessions révoquées).
 */
function session_verifier_compte(): void {
    if (empty($_SESSION['id'])) return;
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!($pdo instanceof PDO)) return;
    try {
        $st = $pdo->prepare("SELECT role, actif, auth_version FROM utilisateurs WHERE id = ?");
        $st->execute([(int) $_SESSION['id']]);
        $u = $st->fetch();
        if (!$u || (int) $u['actif'] !== 1 || ($u['role'] ?? '') !== ($_SESSION['role'] ?? '')) {
            journaliser('Session refusée : compte inexistant, désactivé ou rôle modifié', 'WARN', 'securite');
            session_deconnecter();
            header('Location: login.php?err=session'); exit;
        }
        $version = (int) ($u['auth_version'] ?? 0);
        if (!isset($_SESSION['auth_version'])) {
            $_SESSION['auth_version'] = $version;
        } elseif ((int) $_SESSION['auth_version'] !== $version) {
            journaliser('Session révoquée après changement/réinitialisation de mot de passe', 'WARN', 'securite');
            session_deconnecter();
            header('Location: login.php?err=session'); exit;
        }
    } catch (Throwable) {
        // Table/colonne absente sur une base pas encore migrée : ne pas bloquer.
    }
}

/** @param string|string[] $roles */
function auth_requise(string|array $roles = ''): void {
    if (empty($_SESSION['id'])) { header('Location: login.php'); exit; }
    if ($roles !== '' && !in_array($_SESSION['role'] ?? '', (array) $roles, true)) {
        header('Location: login.php?err=acces'); exit;
    }
    session_verifier_compte();
}
function dashboard_pour_role(string $role): string {
    return match ($role) { 'professeur' => 'dashboard_prof.php', 'admin' => 'dashboard_admin.php', default => 'dashboard_eleve.php' };
}

// Rate-limit générique en BDD (tentatives_login) : par clé + IP.
function taux_limite_autorise(PDO $pdo, string $cle, int $max = 5, int $minutes = 15): bool {
    try {
        $s = $pdo->prepare("SELECT COUNT(*) FROM tentatives_login WHERE email = ? AND ip = ? AND created_at > ?");
        $s->execute([$cle, $_SERVER['REMOTE_ADDR'] ?? '', date('Y-m-d H:i:s', time() - $minutes * 60)]);
        return (int) $s->fetchColumn() < $max;
    } catch (Throwable) { return true; }
}
function taux_limite_noter(PDO $pdo, string $cle): void {
    try {
        $pdo->prepare("INSERT INTO tentatives_login (email, ip, created_at) VALUES (?, ?, ?)")
            ->execute([$cle, $_SERVER['REMOTE_ADDR'] ?? '', date('Y-m-d H:i:s')]);
        // Purge opportuniste des entrées de plus de 24 h.
        try { $pdo->prepare("DELETE FROM tentatives_login WHERE created_at < ?")->execute([date('Y-m-d H:i:s', time() - 86400)]); } catch (Throwable) {}
    } catch (Throwable) { /* table absente : ne pas bloquer le métier */ }
}
function taux_limite_effacer(PDO $pdo, string $cle): void {
    try { $pdo->prepare("DELETE FROM tentatives_login WHERE email = ? AND ip = ?")->execute([$cle, $_SERVER['REMOTE_ADDR'] ?? '']); } catch (Throwable) {}
}

// Rate-limit login (par email + IP) : 5 essais / 15 min.
function login_trop_d_essais(PDO $pdo, string $email): bool {
    return !taux_limite_autorise($pdo, 'login:' . strtolower($email), 5, 15);
}
function login_noter_echec(PDO $pdo, string $email): void {
    taux_limite_noter($pdo, 'login:' . strtolower($email));
}
function login_effacer_echecs(PDO $pdo, string $email): void {
    taux_limite_effacer($pdo, 'login:' . strtolower($email));
}

function valider_email(string $email): bool { return (bool) filter_var($email, FILTER_VALIDATE_EMAIL); }
function valider_telephone(string $tel): bool { return (bool) preg_match('/^[\+0-9\s\-]{8,20}$/', $tel); }
function valider_montant(float $m): bool { return $m > 0 && $m <= 10_000_000; }
function valider_note(float $n): bool { return $n >= 0 && $n <= 20; }

function mdp_valide(string $mdp): bool { return strlen($mdp) >= 10 && preg_match('/[A-Za-z]/', $mdp) && preg_match('/[0-9]/', $mdp); }
function force_mdp(string $mdp): int {
    $s = 0;
    if (strlen($mdp) >= 10) $s++;
    if (preg_match('/[A-Z]/', $mdp)) $s++;
    if (preg_match('/[0-9]/', $mdp)) $s++;
    if (preg_match('/[^A-Za-z0-9]/', $mdp)) $s++;
    if (strlen($mdp) >= 16) $s++;
    return $s;
}
/** Mot de passe provisoire lisible (12 car., lettres + chiffres garantis). */
function generer_mot_de_passe_provisoire(): string {
    $lettres = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    $chiffres = '23456789';
    $m = '';
    for ($i = 0; $i < 10; $i++) $m .= $lettres[random_int(0, strlen($lettres) - 1)];
    for ($i = 0; $i < 2; $i++) $m .= $chiffres[random_int(0, strlen($chiffres) - 1)];
    return str_shuffle($m);
}

/** Catégories officielles de l'historique consultable dans l'administration. */
function journal_categories(): array {
    return ['auth', 'securite', 'inscription', 'paiement', 'admin', 'professeur', 'eleve', 'contact', 'general'];
}

/**
 * Journalise une action sensible : fichier log quotidien ET table journal_activite
 * (consultable dans l'onglet Historique de l'admin). Ne casse jamais le métier.
 */
function journaliser(string $msg, string $niveau = 'INFO', string $categorie = 'general'): void {
    $niveau = strtoupper($niveau);
    if (!in_array($niveau, ['INFO', 'WARN', 'ERR'], true)) $niveau = 'INFO';
    $categorie = strtolower(preg_replace('/[^a-z_]/', '', $categorie) ?? 'general');
    if ($categorie === '' || !in_array($categorie, journal_categories(), true)) $categorie = 'general';
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $uid = isset($_SESSION['id']) ? (int) $_SESSION['id'] : null;
    $acteur = isset($_SESSION['nom']) ? mb_substr((string) $_SESSION['nom'], 0, 100) : null;
    $role = isset($_SESSION['role']) ? mb_substr((string) $_SESSION['role'], 0, 20) : null;
    $msg = str_replace(["\r", "\n", "\0"], ' ', $msg); // anti-injection de lignes dans le fichier log
    $message = mb_substr($msg, 0, 2000);

    try {
        $dir = __DIR__ . '/logs/';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $ligne = sprintf("[%s] [%s] [IP:%s] [User:%s] %s\n", date('Y-m-d H:i:s'), $niveau, $ip, $uid ?? 'anon', $msg);
        file_put_contents($dir . 'goma_' . date('Y-m-d') . '.log', $ligne, FILE_APPEND | LOCK_EX);
    } catch (Throwable) { error_log('[GOMA] ' . $msg); }

    try {
        $pdo = $GLOBALS['pdo'] ?? null;
        if ($pdo instanceof PDO) {
            $st = $pdo->prepare("INSERT INTO journal_activite (niveau,id_utilisateur,acteur,role,ip,categorie,message,created_at) VALUES (?,?,?,?,?,?,?,?)");
            $st->execute([$niveau, $uid, $acteur, $role, $ip, $categorie, $message, date('Y-m-d H:i:s')]);
        }
    } catch (Throwable) {
        // Base non migrée ou connexion indisponible : le fichier log suffit.
    }
}

function generer_numero_recu(int $id_paiement): string {
    return 'GOMA-' . date('Ymd') . '-' . str_pad((string) $id_paiement, 4, '0', STR_PAD_LEFT);
}
function generer_reference_paiement(): string { return 'GS-' . strtoupper(bin2hex(random_bytes(6))); }
function generer_reference_especes(): string { return 'ESP-' . strtoupper(bin2hex(random_bytes(4))); }

/** Envoi SMTP natif si SMTP_HOST est configuré, sinon repli mail(). */
function envoyer_email(string $dest, string $sujet, string $texte): bool {
    $from = env('MAIL_FROM');
    if ($from === '' || !valider_email($dest)) {
        error_log('[GOMA] Email non envoyé : expéditeur non configuré ou destinataire invalide (' . $dest . ')');
        return false;
    }
    $host = env('SMTP_HOST');
    if ($host !== '') {
        try {
            $secure = env('SMTP_SECURE', 'tls');
            $port = (int) env('SMTP_PORT', ($secure === 'ssl' || $secure === 'smtps') ? '465' : '587');
            return smtp_envoyer($host, $port, $secure, env('SMTP_USER'), env('SMTP_PASS'), $from, $dest, $sujet, $texte);
        } catch (Throwable $ex) {
            error_log('[GOMA] Échec SMTP vers ' . $dest . ' : ' . $ex->getMessage());
            // On tente le repli mail() local si disponible.
        }
    }
    $headers = "From: GOMA School Int'l <$from>\r\nReply-To: <$from>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    $ok = @mail($dest, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $texte, $headers);
    if (!$ok) error_log('[GOMA] Échec envoi email vers ' . $dest);
    return (bool) $ok;
}

function smtp_envoyer(string $host, int $port, string $secure, string $user, string $pass, string $from, string $dest, string $sujet, string $texte): bool {
    $secure = strtolower($secure);
    $prefixe = ($secure === 'ssl' || $secure === 'smtps') ? 'ssl://' : '';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $fp = @stream_socket_client($prefixe . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("connexion SMTP impossible ($errno $errstr)");
    stream_set_timeout($fp, 15);
    $lire = static function () use ($fp): string {
        $r = '';
        while (($l = fgets($fp, 515)) !== false) {
            $r .= $l;
            if (strlen($l) < 4 || $l[3] !== '-') break;
        }
        return $r;
    };
    $cmd = static function (string $c, array $attendus) use ($fp, $lire): string {
        fwrite($fp, $c . "\r\n");
        $r = $lire();
        $code = (int) substr($r, 0, 3);
        if (!in_array($code, $attendus, true)) throw new RuntimeException("SMTP $code : " . trim($r));
        return $r;
    };
    $lire(); // bannière 220
    $domaine = $_SERVER['SERVER_NAME'] ?? 'localhost';
    $cmd('EHLO ' . $domaine, [250]);
    if ($secure === 'tls' || $secure === 'starttls') {
        $cmd('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($fp); throw new RuntimeException('STARTTLS impossible');
        }
        $cmd('EHLO ' . $domaine, [250]);
    }
    if ($user !== '') {
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode($user), [334]);
        $cmd(base64_encode($pass), [235]);
    }
    $cmd('MAIL FROM:<' . $from . '>', [250]);
    $cmd('RCPT TO:<' . $dest . '>', [250, 251]);
    $cmd('DATA', [354]);
    $texte = str_replace(["\r\n", "\r"], "\n", $texte);
    $corps = "From: GOMA School Int'l <$from>\r\nTo: <$dest>\r\nSubject: =?UTF-8?B?" . base64_encode($sujet) . "?=\r\nDate: " . date('r') . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $texte;
    $corps = str_replace("\n", "\r\n", $corps);
    $corps = preg_replace('/^\./m', '..', $corps);
    fwrite($fp, $corps . "\r\n.\r\n");
    $r = $lire();
    if ((int) substr($r, 0, 3) !== 250) { fclose($fp); throw new RuntimeException('SMTP envoi refusé : ' . trim($r)); }
    try { $cmd('QUIT', [221]); } catch (Throwable) {}
    fclose($fp);
    return true;
}
