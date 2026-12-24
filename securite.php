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
        journaliser('CSRF bloque', 'WARN');
        die('Requête non autorisée (token CSRF). Revenez en arrière et réessayez.');
    }
}
function csrf_renouveler(): void { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }

function session_securiser(): void {
    if (isset($_SESSION['_actif']) && time() - (int) $_SESSION['_actif'] > 1800) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php?err=expire'); exit;
    }
    $_SESSION['_actif'] = time();
}

/** @param string|string[] $roles */
function auth_requise(string|array $roles = ''): void {
    if (empty($_SESSION['id'])) { header('Location: login.php'); exit; }
    if ($roles !== '' && !in_array($_SESSION['role'] ?? '', (array) $roles, true)) {
        header('Location: login.php?err=acces'); exit;
    }
}
function dashboard_pour_role(string $role): string {
    return match ($role) { 'professeur' => 'dashboard_prof.php', 'admin' => 'dashboard_admin.php', default => 'dashboard_eleve.php' };
}

// Rate-limit login en BDD (par email + IP) : 5 essais / 15 min.
function login_trop_d_essais(PDO $pdo, string $email): bool {
    try {
        $s = $pdo->prepare("SELECT COUNT(*) FROM tentatives_login WHERE email = ? AND ip = ? AND created_at > datetime('now','-15 minutes')");
        // datetime() est SQLite ; en MySQL on utilise la variante ci-dessous via tentative récente générique.
        $s->execute([$email, $_SERVER['REMOTE_ADDR'] ?? '']);
        return (int) $s->fetchColumn() >= 5;
    } catch (Throwable) {
        // MySQL : comparaison par timestamp PHP
        try {
            $s = $pdo->prepare("SELECT COUNT(*) FROM tentatives_login WHERE email = ? AND ip = ? AND created_at > ?");
            $s->execute([$email, $_SERVER['REMOTE_ADDR'] ?? '', date('Y-m-d H:i:s', time() - 900)]);
            return (int) $s->fetchColumn() >= 5;
        } catch (Throwable) { return false; }
    }
}
function login_noter_echec(PDO $pdo, string $email): void {
    try {
        $pdo->prepare("INSERT INTO tentatives_login (email, ip, created_at) VALUES (?, ?, ?)")
            ->execute([$email, $_SERVER['REMOTE_ADDR'] ?? '', date('Y-m-d H:i:s')]);
    } catch (Throwable) { /* table absente en dev partiel : ne pas bloquer */ }
}
function login_effacer_echecs(PDO $pdo, string $email): void {
    try { $pdo->prepare("DELETE FROM tentatives_login WHERE email = ?")->execute([$email]); } catch (Throwable) {}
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

function journaliser(string $msg, string $niveau = 'INFO'): void {
    try {
        $dir = __DIR__ . '/logs/';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $ligne = sprintf("[%s] [%s] [IP:%s] [User:%s] %s\n", date('Y-m-d H:i:s'), $niveau,
            $_SERVER['REMOTE_ADDR'] ?? '?', $_SESSION['id'] ?? 'anon', $msg);
        file_put_contents($dir . 'goma_' . date('Y-m-d') . '.log', $ligne, FILE_APPEND | LOCK_EX);
    } catch (Throwable) { error_log('[GOMA] ' . $msg); }
}

function generer_numero_recu(int $id_paiement): string {
    return 'GOMA-' . date('Ymd') . '-' . str_pad((string) $id_paiement, 4, '0', STR_PAD_LEFT);
}
function generer_reference_paiement(): string { return 'GS-' . strtoupper(bin2hex(random_bytes(6))); }
function generer_reference_especes(): string { return 'ESP-' . strtoupper(bin2hex(random_bytes(4))); }

function envoyer_email(string $dest, string $sujet, string $texte): bool {
    $from = env('MAIL_FROM');
    if ($from === '') { error_log('[GOMA] MAIL_FROM non configure, email non envoye a ' . $dest); return false; }
    $ok = @mail($dest, $sujet, $texte, "From: GOMA School Int'l <$from>\r\nContent-Type: text/plain; charset=UTF-8");
    if (!$ok) error_log('[GOMA] Echec envoi email vers ' . $dest);
    return (bool) $ok;
}
