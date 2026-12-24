#!/usr/bin/env python3
"""Tests fonctionnels et de sécurité de la plateforme GOMA School.

Prérequis : base SQLite de test créée par install.php et serveur PHP intégré démarré
avec router.php. Le script tests/run_tests.sh orchestre tout automatiquement.
"""
from __future__ import annotations

import hashlib
import hmac
import html
import json
import os
import re
import sqlite3
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import http.cookiejar

PORT = int(sys.argv[1]) if len(sys.argv) > 1 else 8097
DB = sys.argv[2] if len(sys.argv) > 2 else os.environ.get("TEST_DB", "")
BASE = f"http://127.0.0.1:{PORT}"
assert DB, "Chemin de la base de test manquant"

TEST_PASS = "TestEleve123"
TEST_PASS2 = "NouveauEleve1234"
RESET_PASS = "ResetEleve12345"
PASS_FAILS: list[str] = []


def check(cond: bool, label: str) -> None:
    if cond:
        print(f"OK   {label}")
    else:
        print(f"FAIL {label}")
        PASS_FAILS.append(label)


def q(sql: str, params: tuple = ()) -> list[tuple]:
    con = sqlite3.connect(DB, timeout=10)
    try:
        cur = con.execute(sql, params)
        rows = cur.fetchall()
        con.commit()
        return rows
    finally:
        con.close()


def scalar(sql: str, params: tuple = ()):
    rows = q(sql, params)
    return rows[0][0] if rows else None


def php_hash(password: str) -> str:
    out = subprocess.check_output(
        ["php", "-r", f"echo password_hash({json.dumps(password)}, PASSWORD_DEFAULT);"]
    )
    return out.decode().strip()


class Session:
    def __init__(self) -> None:
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def request(self, path: str, data: dict | None = None, headers: dict | None = None,
                timeout: int = 20) -> tuple[int, str, dict, str]:
        url = path if path.startswith("http") else BASE + path
        body = None
        req_headers = dict(headers or {})
        if data is not None:
            body = urllib.parse.urlencode(data).encode()
            req_headers.setdefault("Content-Type", "application/x-www-form-urlencoded")
        req = urllib.request.Request(url, data=body, headers=req_headers)
        try:
            with self.opener.open(req, timeout=timeout) as r:
                raw = r.read().decode("utf-8", "replace")
                return r.status, raw, dict(r.headers.items()), r.geturl()
        except urllib.error.HTTPError as e:
            raw = e.read().decode("utf-8", "replace")
            return e.code, raw, dict(e.headers.items()), e.geturl()

    def get(self, path: str, headers: dict | None = None):
        return self.request(path, None, headers)

    def post(self, path: str, data: dict, headers: dict | None = None):
        return self.request(path, data, headers)

    def raw_post(self, path: str, body: bytes, headers: dict | None = None):
        req = urllib.request.Request(BASE + path, data=body, headers=headers or {})
        try:
            with self.opener.open(req, timeout=20) as r:
                return r.status, r.read().decode("utf-8", "replace"), dict(r.headers.items())
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace"), dict(e.headers.items())


def csrf(page: str) -> str:
    m = re.search(r'name="csrf_token" value="([a-f0-9]+)"', page)
    assert m, "Jeton CSRF introuvable"
    return m.group(1)


def login(email: str, password: str, sess: Session | None = None) -> tuple[Session, str, str]:
    s = sess or Session()
    st, page, _, _ = s.get("/login.php")
    assert st == 200, f"login.php HTTP {st}"
    st, page, _, url = s.post("/login.php", {"csrf_token": csrf(page), "email": email, "mot_de_passe": password})
    return s, page, url


def logout(s: Session) -> None:
    st, page, _, _ = s.get("/index.php")
    tok = csrf(page)
    s.post("/deconnexion.php", {"csrf_token": tok})


def plan_paiement_form(s: Session, inscription_id: int, tel: str, ref: str) -> tuple[int, str, str]:
    st, page, _, _ = s.get(f"/paiement.php?id={inscription_id}&etape=2")
    tok = csrf(page)
    st, page, _, url = s.post("/paiement.php", {
        "csrf_token": tok, "id_inscription": str(inscription_id), "action": "declarer",
        "etape": "2", "telephone_mm": tel, "reference_donnee": ref,
    })
    return st, page, url


def main() -> int:
    # ---------- Fixture complémentaire ----------
    admin_id = scalar("SELECT id FROM utilisateurs WHERE email='admin@gomaschool.bj'")
    prof_id = scalar("SELECT id FROM utilisateurs WHERE email='prof@gomaschool.bj'")
    koffi_id = scalar("SELECT id FROM utilisateurs WHERE email='koffi.mensah@gmail.com'")
    assert admin_id and prof_id and koffi_id, "Comptes démo absents (APP_ENV=development requis)"
    fid = {row[0]: row[1] for row in q("SELECT id, slug FROM formations")}
    piano_id = next(k for k, v in fid.items() if v == "piano-debutant")
    chant_id = next(k for k, v in fid.items() if v == "chant-debutant")
    guitare_id = next(k for k, v in fid.items() if v == "guitare-debutante")
    percus_id = next(k for k, v in fid.items() if v == "percussions-debutant")

    # Inscription 1 : Koffi, piano, en attente de paiement (créée par install.php)
    ins1 = scalar("SELECT id_inscription FROM inscriptions WHERE id_eleve=? ORDER BY id_inscription LIMIT 1", (koffi_id,))
    # Inscription 3 : Koffi, chant, en attente de paiement (utilisée pour doublon / espèces)
    con = sqlite3.connect(DB)
    con.execute("INSERT INTO inscriptions (date_inscription,domaine_choisi,formation_id,site,prix_snapshot,statut,mode_paiement,id_eleve) VALUES (date('now'),'Chant',?, 'Donoukin',12000,'en_attente_paiement','mobile_money',?)", (chant_id, koffi_id))
    ins3 = con.execute("SELECT last_insert_rowid()").fetchone()[0]
    # Élève de test avec mot de passe connu
    con.execute("INSERT INTO utilisateurs (nom,email,telephone,mot_de_passe,role,actif) VALUES (?,?,?,?, 'eleve',1)",
                ("Test Élève", "testeleve@gmail.com", "+22961000000", php_hash(TEST_PASS)))
    testeleve_id = con.execute("SELECT last_insert_rowid()").fetchone()[0]
    con.execute("INSERT INTO eleves (id,niveau_actuel) VALUES (?, 'Débutant')", (testeleve_id,))
    con.commit()
    con.close()

    # ---------- 1. Fichiers sensibles bloqués ----------
    for path in ["/.env", "/data/goma.sqlite", "/data/.htaccess", "/logs/goma_test.log",
                 "/goma_school.sql", "/migration_v2.sql", "/install.php", "/README.md",
                 "/tests/test_e2e.py", "/.git/config"]:
        s = Session()
        st, body, _, _ = s.get(path)
        check(st in (403, 404) and "DB_PASS" not in body and "sqlite" not in body.lower(),
              f"accès public bloqué : {path} (HTTP {st})")

    # ---------- 2. Pages publiques, SEO et pages légales ----------
    s = Session()
    for page, attendu in [
        ("/mentions_legales.php", "Mentions"),
        ("/politique_confidentialite.php", "confidentialité"),
        ("/conditions_inscription.php", "Conditions"),
    ]:
        st, body, _, _ = s.get(page)
        check(st == 200 and attendu in body, f"page légale accessible : {page}")
    st, body, _, _ = s.get("/index.php")
    check(st == 200 and "mentions_legales.php" in body and "conditions_inscription.php" in body,
          "liens légaux dans le pied de page public")
    check(re.search(r'<link rel="canonical" href="http://127\.0\.0\.1:' + str(PORT) + r'/', body) is not None,
          "canonical SEO absolu sur l'accueil")
    st, body, _, _ = s.get("/robots.txt")
    check(st == 200 and "Sitemap: https://gomaschool.bj/sitemap.xml" in body, "robots.txt avec sitemap absolu")
    st, body, _, _ = s.get("/sitemap.xml")
    check(st == 200 and "<loc>https://gomaschool.bj/</loc>" in body, "sitemap.xml avec URLs absolues")

    # ---------- 3. CSRF et déconnexion ----------
    st, _, _, _ = s.get("/deconnexion.php")
    check(st == 403, "déconnexion sans jeton refusée (403)")
    st, page, _, _ = s.get("/contact.php")
    st_post, body, _, _ = s.post("/contact.php", {"nom": "X", "email": "x@test.local", "message": "Message assez long"})
    check(st_post == 403, "POST sans jeton CSRF refusé (403)")

    # ---------- 4. Connexion, journalisation, rate-limit ----------
    j_avant = scalar("SELECT COUNT(*) FROM journal_activite WHERE categorie='auth'")
    s_bad = Session()
    _, page, _, _ = s_bad.get("/login.php")
    s_bad.post("/login.php", {"csrf_token": csrf(page), "email": "koffi.mensah@gmail.com", "mot_de_passe": "MauvaisMdp123"})
    check(scalar("SELECT COUNT(*) FROM journal_activite WHERE categorie='auth'") > (j_avant or 0),
          "échec de connexion journalisé (auth)")
    st, body, _, _ = s_bad.post("/login.php", {"csrf_token": csrf(s_bad.get("/login.php")[1]), "email": "koffi.mensah@gmail.com", "mot_de_passe": "MauvaisMdp123"})
    check("incorrect" in body.lower(), "mauvais mot de passe refusé")

    koffi, page, url = login("koffi.mensah@gmail.com", "Eleve12345")
    check("dashboard_eleve.php" in url, "connexion élève Koffi")

    # Déconnexion CSRF invalide puis valide
    st, page, _, _ = koffi.get("/dashboard_eleve.php")
    tok_index = csrf(page)
    check(f'name="csrf_token" value="{tok_index}"' in page, "formulaire de déconnexion CSRF dans l'espace connecté")
    st, _, _, _ = koffi.post("/deconnexion.php", {"csrf_token": "0" * 64})
    check(st == 403, "déconnexion POST avec mauvais jeton refusée")
    st, body, _, url = koffi.post("/deconnexion.php", {"csrf_token": tok_index})
    check(st == 200 and "index.php" in url, "déconnexion POST valide")
    st, body, _, url = koffi.get("/dashboard_eleve.php")
    check("login.php" in url, "session supprimée après déconnexion")

    # Rate-limit connexion (compte inexistant pour ne pas bloquer les comptes de test)
    s_rl = Session()
    for _ in range(5):
        _, page, _, _ = s_rl.get("/login.php")
        s_rl.post("/login.php", {"csrf_token": csrf(page), "email": "limite@test.local", "mot_de_passe": "Mauvais12345"})
    _, page, _, _ = s_rl.get("/login.php")
    _, body, _, _ = s_rl.post("/login.php", {"csrf_token": csrf(page), "email": "limite@test.local", "mot_de_passe": "Mauvais12345"})
    check("Trop de tentatives" in body, "rate-limit connexion après 5 échecs")

    # ---------- 5. Inscription publique en 2 étapes : présélection slug + espèces ----------
    visiteur = Session()
    st, body, _, _ = visiteur.get(f"/inscription.php?formation=piano-debutant")
    check(st == 200 and 'name="preselection" value="' + str(piano_id) + '"' in body,
          "présélection formation par slug résolue en ID à l'étape 1")
    st, body, _, url = visiteur.post("/inscription.php", {
        "csrf_token": csrf(body), "etape": "1", "nom": "Élève Espèces", "email": "cash.eleve@test.local",
        "telephone": "+22961000011", "date_naissance": "2008-03-03", "mot_de_passe": "CashEleve1234",
        "confirmation": "CashEleve1234", "preselection": str(piano_id),
    })
    check("etape=2" in url, "inscription étape 1 -> étape 2")
    st, body, _, _ = visiteur.get("/inscription.php?etape=2")
    check(f'<option value="{piano_id}" selected' in body, "formation présélectionnée conservée à l'étape 2")
    check("Mon compte" in body and "Nom" in body, "rappel du compte à l'étape 2")
    st, body, _, url = visiteur.post("/inscription.php?etape=2", {
        "csrf_token": csrf(body), "etape": "2", "formation_id": str(piano_id), "site": "Misséreté",
        "niveau": "Débutant", "tuteur_nom": "Parent Test", "tuteur_telephone": "+22961000012",
        "mode_paiement": "especes",
    })
    check("dashboard_eleve.php" in url, "inscription espèces -> espace élève")
    cash_uid = scalar("SELECT id FROM utilisateurs WHERE email='cash.eleve@test.local'")
    cash_ins = scalar("SELECT id_inscription FROM inscriptions WHERE id_eleve=? ORDER BY id_inscription DESC LIMIT 1", (cash_uid,))
    row = q("SELECT statut, mode_paiement, prix_snapshot FROM inscriptions WHERE id_inscription=?", (cash_ins,))[0]
    check(row == ("en_attente_paiement", "especes", 15000), f"inscription espèces en attente au prix serveur : {row}")
    check(scalar("SELECT COUNT(*) FROM paiements WHERE id_inscription=?", (cash_ins,)) == 0,
          "aucun paiement créé par l'élève en mode espèces")
    st, body, _, url = visiteur.post("/paiement.php", {
        "csrf_token": csrf(visiteur.get(f"/paiement.php?id={cash_ins}")[1]),
        "id_inscription": str(cash_ins), "action": "declarer", "etape": "2",
        "telephone_mm": "+22960000099", "reference_donnee": "TXN-FORGE-CASH",
    })
    check(scalar("SELECT COUNT(*) FROM paiements WHERE id_inscription=?", (cash_ins,)) == 0,
          "déclaration Mobile Money forgée refusée pour une inscription espèces")
    st, body, _, _ = visiteur.get("/dashboard_eleve.php")
    check("En attente de paiement à l'accueil" in html.unescape(body), "tableau de bord élève : statut espèces accueil")

    # ---------- 6. Admin : modales, encaissement espèces, reçu, historique ----------
    admin, page, url = login("admin@gomaschool.bj", "Admin12345secret")
    check("dashboard_admin.php" in url, "connexion admin")
    st, body, headers, _ = admin.get("/dashboard_admin.php")
    check('id="goma-modal"' in body and "data-confirm=" in body, "modale de confirmation intégrée sur l'admin")
    check("no-store" in {k.lower(): v for k, v in headers.items()}.get("cache-control", ""),
          "espace connecté : réponses privées non mises en cache")
    check("confirm(" not in body.replace("confirmation", "").replace("confirmé", "").replace("confirmer", "").replace("confirm-", ""),
          "aucun confirm() natif dans l'admin")
    check('data-tab="historique"' in body and "Historique des actions" in body, "onglet Historique présent")
    check('name="onglet" value="paiements"' in body and 'name="onglet" value="historique"' in body,
          "formulaires de filtre admin conservent l'onglet actif")
    check("Paiements en espèces à l'accueil" in html.unescape(body) and "Historique des paiements" in html.unescape(body),
          "blocs espèces et historique paiements/reçus présents")

    st, body, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(body), "action": "encaisser_especes", "id_inscription": str(cash_ins),
    })
    pay_cash = scalar("SELECT id_paiement FROM paiements WHERE id_inscription=? AND statut='confirme'", (cash_ins,))
    recu_cash = scalar("SELECT numero_recu FROM recus WHERE id_paiement=?", (pay_cash,))
    check(pay_cash and recu_cash and scalar("SELECT statut FROM inscriptions WHERE id_inscription=?", (cash_ins,)) == "confirmee",
          "encaissement espèces : paiement confirmé, reçu émis, inscription confirmée")
    check(scalar("SELECT COUNT(*) FROM paiements WHERE id_inscription=?", (cash_ins,)) == 1, "encaissement espèces unique")
    st, body, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(admin.get("/dashboard_admin.php")[1]), "action": "encaisser_especes", "id_inscription": str(cash_ins),
    })
    check(scalar("SELECT COUNT(*) FROM paiements WHERE id_inscription=? AND statut='confirme'", (cash_ins,)) == 1,
          "double encaissement espèces refusé")

    # Reçu : cache privé + accès contrôlé
    st, body, headers, _ = admin.get(f"/generer_recu.php?id={pay_cash}")
    cc = {k.lower(): v for k, v in headers.items()}.get("cache-control", "")
    check(st == 200 and "no-store" in cc and "private" in cc, f"reçu sans mise en cache (Cache-Control: {cc})")
    check("Espèces (accueil)" in body and recu_cash in body, "reçu espèces : mode et numéro affichés")
    st, body, _, _ = visiteur.get(f"/generer_recu.php?id={pay_cash}")
    check(st == 200 and "Espèces (accueil)" in body, "élève propriétaire : reçu accessible")
    koffi2, _, _ = login("koffi.mensah@gmail.com", "Eleve12345")
    st, body, _, _ = koffi2.get(f"/generer_recu.php?id={pay_cash}")
    check(st == 403, "autre élève : reçu interdit (403)")

    # Création élève accueil + encaissement immédiat
    st, body, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(admin.get("/dashboard_admin.php")[1]), "action": "creer_eleve_especes",
        "nom": "Marche Accueil", "email": "marche@test.local", "telephone": "+22961000021",
        "date_naissance": "2009-05-05", "mot_de_passe": "MarcheEleve1234", "niveau": "Débutant",
        "formation_id": str(piano_id), "site": "Tokpota", "tuteur_nom": "Tuteur Marche",
        "tuteur_telephone": "+22961000022", "montant": "1",
    })
    marche_id = scalar("SELECT id FROM utilisateurs WHERE email='marche@test.local'")
    marche_ins = scalar("SELECT id_inscription FROM inscriptions WHERE id_eleve=? ORDER BY id_inscription DESC LIMIT 1", (marche_id,))
    marche_pay = scalar("SELECT id_paiement FROM paiements WHERE id_inscription=?", (marche_ins,))
    check(marche_id and marche_ins and marche_pay, "admin : élève accueil créé avec paiement espèces")
    row = q("SELECT p.montant, p.mode_paiement, p.statut, i.prix_snapshot, i.statut FROM paiements p JOIN inscriptions i ON i.id_inscription=p.id_inscription WHERE p.id_paiement=?", (marche_pay,))[0]
    check(row == (15000.0, "especes", "confirme", 15000, "confirmee"), f"montant serveur respecté (montant forgé ignoré) : {row}")
    check(scalar("SELECT COUNT(*) FROM recus WHERE id_paiement=?", (marche_pay,)) == 1, "reçu émis pour élève accueil")
    marche, _, url = login("marche@test.local", "MarcheEleve1234")
    st, body, _, _ = marche.get("/dashboard_eleve.php")
    check("dashboard_eleve.php" in url and "reçu" in html.unescape(body).lower(), "élève accueil : connexion et accès complet")
    check(scalar("SELECT doit_changer_mdp FROM utilisateurs WHERE id=?", (marche_id,)) == 1, "élève créé par admin : changement MDP demandé")

    # Second administrateur
    st, body, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(admin.get("/dashboard_admin.php")[1]), "action": "creer_admin",
        "nom": "Second Admin", "email": "admin2@test.local", "mot_de_passe": "SecondAdmin1234",
    })
    check(scalar("SELECT role FROM utilisateurs WHERE email='admin2@test.local'") == "admin", "second administrateur créé")
    admin2, _, url = login("admin2@test.local", "SecondAdmin1234")
    check("dashboard_admin.php" in url, "connexion second administrateur")

    # Annulation d'une inscription espèces non payée
    st, page, _, url = koffi2.get("/inscription.php?nouvelle=1")
    check(st == 200 and 'name="mode_paiement"' in page, "élève connecté : nouvelle formation")
    st, page, _, _ = koffi2.post("/inscription.php?nouvelle=1", {
        "csrf_token": csrf(page), "nouvelle": "1", "formation_id": str(guitare_id),
        "site": "Donoukin", "mode_paiement": "especes",
    })
    ins_annuler = scalar("SELECT id_inscription FROM inscriptions WHERE id_eleve=? ORDER BY id_inscription DESC LIMIT 1", (koffi_id,))
    st, page, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(admin.get("/dashboard_admin.php")[1]), "action": "annuler_inscription",
        "id_inscription": str(ins_annuler), "motif": "test annulation",
    })
    check(scalar("SELECT statut FROM inscriptions WHERE id_inscription=?", (ins_annuler,)) == "annulee", "annulation inscription par admin")

    # ---------- 7. Mobile Money : référence client, anti-doublon, confirmation, reçu ----------
    koffi3, _, url = login("koffi.mensah@gmail.com", "Eleve12345")
    st, body, _, _ = koffi3.get(f"/paiement.php?id={ins1}")
    check("Numéro &amp; montant" in body and "+229 01 XX XX XX XX" in body, "paiement étape 1 : numéro école et étapes")
    st, body, _, _ = koffi3.get(f"/paiement.php?id={ins1}&etape=2")
    check('name="telephone_mm"' in body and 'name="reference_donnee"' in body, "paiement étape 2 : formulaire de déclaration")
    notes_old_before = scalar("SELECT COUNT(*) FROM notifications") if scalar("SELECT COUNT(*) FROM sqlite_master WHERE name='notifications'") else 0
    st, body, url = plan_paiement_form(koffi3, ins1, "+22960000001", "TXN-UNIQUE-001")
    pay1 = scalar("SELECT id_paiement FROM paiements WHERE id_inscription=? ORDER BY id_paiement DESC LIMIT 1", (ins1,))
    row = q("SELECT statut, mode_paiement, reference_client, montant FROM paiements WHERE id_paiement=?", (pay1,))[0]
    check(row == ("en_attente", "mobile_money", "TXN-UNIQUE-001", 15000.0), f"déclaration Mobile Money avec référence client : {row}")
    st, body, _, _ = koffi3.get(f"/paiement.php?id={ins1}")
    check("En attente de confirmation" in body and 'name="telephone_mm"' not in body, "paiement en attente non modifiable")
    st, body, _, _ = koffi3.post("/paiement.php", {
        "csrf_token": csrf(koffi3.get(f"/paiement.php?id={ins1}&etape=2")[1]),
        "id_inscription": str(ins1), "action": "annuler",
    })
    check(scalar("SELECT statut FROM paiements WHERE id_paiement=?", (pay1,)) == "en_attente", "élève ne peut pas annuler un paiement en attente")
    # Doublon de référence client sur une autre inscription
    st, body, _ = plan_paiement_form(koffi3, ins3, "+22960000002", "TXN-UNIQUE-001")
    check(scalar("SELECT COUNT(*) FROM paiements WHERE id_inscription=?", (ins3,)) == 0, "référence client déjà utilisée bloquée")

    # Admin confirme le paiement Mobile Money
    st, page, _, _ = admin.get("/dashboard_admin.php")
    st, page, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(page), "action": "confirmer_paiement", "id_paiement": str(pay1),
    })
    recu1 = scalar("SELECT numero_recu FROM recus WHERE id_paiement=?", (pay1,))
    check(scalar("SELECT statut FROM paiements WHERE id_paiement=?", (pay1,)) == "confirme" and recu1, "admin confirme Mobile Money + reçu")
    check(scalar("SELECT statut FROM inscriptions WHERE id_inscription=?", (ins1,)) == "confirmee", "inscription confirmée après paiement")
    notes_old_after = scalar("SELECT COUNT(*) FROM notifications") if scalar("SELECT COUNT(*) FROM sqlite_master WHERE name='notifications'") else 0
    check(notes_old_after == notes_old_before, "aucune écriture dans l'ancienne table notifications")
    check(scalar("SELECT COUNT(*) FROM notifications_utilisateur WHERE id_utilisateur=? AND message LIKE '%Paiement confirmé%'", (koffi_id,)) >= 1,
          "notification élève unifiée dans notifications_utilisateur")
    st, body, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(admin.get("/dashboard_admin.php")[1]), "action": "confirmer_paiement", "id_paiement": str(pay1),
    })
    check(scalar("SELECT COUNT(*) FROM recus WHERE id_paiement=?", (pay1,)) == 1, "confirmation paiement idempotente (un seul reçu)")
    st, body, _, _ = admin.get(f"/generer_recu.php?id={pay1}")
    check("Mobile Money" in body and "Espèces" not in body, "reçu Mobile Money : mode correct")
    st, body, _, _ = koffi3.get("/dashboard_eleve.php")
    check(recu1 in html.unescape(body), "élève : reçu Mobile Money visible dans son espace")

    # ---------- 8. Webhook sécurisé + paiement espèces qui neutralise une déclaration ----------
    st, page, _, _ = koffi3.get(f"/paiement.php?id={ins3}&etape=2")
    st, body, url = plan_paiement_form(koffi3, ins3, "+22960000003", "TXN-INS3-ATTENTE")
    pay_ins3 = scalar("SELECT id_paiement FROM paiements WHERE id_inscription=?", (ins3,))
    check(pay_ins3 and scalar("SELECT statut FROM paiements WHERE id_paiement=?", (pay_ins3,)) == "en_attente", "déclaration en attente sur inscription 3")
    st, page, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(admin.get("/dashboard_admin.php")[1]), "action": "encaisser_especes", "id_inscription": str(ins3),
    })
    check(scalar("SELECT statut FROM paiements WHERE id_paiement=?", (pay_ins3,)) == "refuse", "espèces neutralise la déclaration Mobile Money en attente")
    check(scalar("SELECT COUNT(*) FROM paiements WHERE id_inscription=? AND statut='confirme' AND mode_paiement='especes'", (ins3,)) == 1,
          "paiement espèces confirmé sur l'inscription 3")

    # Nouvelle inscription Mobile Money pour tester le webhook
    st, page, _, _ = koffi3.get("/inscription.php?nouvelle=1")
    st, page, _, url = koffi3.post("/inscription.php?nouvelle=1", {
        "csrf_token": csrf(page), "nouvelle": "1", "formation_id": str(percus_id),
        "site": "Tokpota", "mode_paiement": "mobile_money",
    })
    m = re.search(r"paiement\.php\?id=(\d+)", url)
    check(m is not None, "nouvelle inscription Mobile Money redirige vers paiement")
    ins_wh = int(m.group(1)) if m else 0
    st, body, url = plan_paiement_form(koffi3, ins_wh, "+22960000004", "TXN-WEBHOOK-1")
    pay_wh = scalar("SELECT id_paiement FROM paiements WHERE id_inscription=?", (ins_wh,))
    ref_wh = scalar("SELECT reference FROM paiements WHERE id_paiement=?", (pay_wh,))
    check(pay_wh and ref_wh, "paiement webhook déclaré en attente")

    wh = Session()
    body_json = json.dumps({"reference": ref_wh, "statut": "confirme", "montant": 12000})
    st, txt, _ = wh.raw_post("/webhook_paiement.php", body_json.encode(), {
        "Content-Type": "application/json", "X-Webhook-Secret": "mauvais-secret",
    })
    check(st == 401, "webhook : secret invalide refusé (401)")
    ts = str(int(time.time()))
    sig = hmac.new(b"secret-test", f"{ts}.{body_json}".encode(), hashlib.sha256).hexdigest()
    st, txt, _ = wh.raw_post("/webhook_paiement.php", body_json.encode(), {
        "Content-Type": "application/json", "X-Webhook-Timestamp": ts, "X-Webhook-Signature": "sha256=" + sig,
    })
    check(st == 200 and "confirm" in txt.lower(), f"webhook signé HMAC accepté ({st} {txt.strip()})")
    recu_wh = scalar("SELECT numero_recu FROM recus WHERE id_paiement=?", (pay_wh,))
    check(scalar("SELECT statut FROM paiements WHERE id_paiement=?", (pay_wh,)) == "confirme" and recu_wh,
          "webhook : paiement confirmé et reçu unique émis")
    st, txt, _ = wh.raw_post("/webhook_paiement.php", body_json.encode(), {
        "Content-Type": "application/json", "X-Webhook-Timestamp": ts, "X-Webhook-Signature": "sha256=" + sig,
    })
    check(st == 200 and "déjà confirmé" in txt.lower(), "webhook idempotent (déjà confirmé)")
    check(scalar("SELECT COUNT(*) FROM recus WHERE id_paiement=?", (pay_wh,)) == 1, "webhook : aucun doublon de reçu")

    # Remboursement d'un paiement confirmé
    st, page, _, _ = admin.post("/dashboard_admin.php", {
        "csrf_token": csrf(admin.get("/dashboard_admin.php")[1]), "action": "rembourser_paiement",
        "id_paiement": str(marche_pay), "motif": "test remboursement",
    })
    check(scalar("SELECT statut FROM paiements WHERE id_paiement=?", (marche_pay,)) == "rembourse", "remboursement paiement confirmé")
    check(scalar("SELECT statut FROM inscriptions WHERE id_inscription=?", (marche_ins,)) == "annulee", "remboursement : inscription annulée")
    st, body, _, _ = admin.get(f"/generer_recu.php?id={marche_pay}")
    check(st == 404, "reçu d'un paiement remboursé inaccessible (404)")

    # ---------- 9. Historique admin : filtres, pagination, export CSV ----------
    st, body, _, _ = admin.get("/dashboard_admin.php?hcategorie=paiement&hniveau=INFO#historique")
    check(st == 200 and "action(s) trouvée(s)" in body and "export_historique.php" in body,
          "historique admin filtrable")
    check("Paiement #" in body and "confirmé" in html.unescape(body), "actions de paiement visibles dans l'historique")
    st, csv_body, headers, _ = admin.get("/export_historique.php?hcategorie=paiement")
    hlow = {k.lower(): v for k, v in headers.items()}
    check(st == 200 and "text/csv" in hlow.get("content-type", "") and "attachment" in hlow.get("content-disposition", "")
          and "Date;Niveau;Catégorie" in csv_body, "export CSV de l'historique (admin)")
    koffi4, _, _ = login("koffi.mensah@gmail.com", "Eleve12345")
    st, body, headers, url = koffi4.get("/export_historique.php")
    check("export_historique.php" not in url and "Date;Niveau" not in body, "export historique interdit aux élèves")
    check(scalar("SELECT COUNT(*) FROM journal_activite WHERE categorie='admin' AND message LIKE '%export CSV%'") >= 1,
          "export CSV journalisé")

    # ---------- 10. Espace professeur : planning sécurisé + modales ----------
    prof, page, url = login("prof@gomaschool.bj", "Professeur123")
    check("dashboard_prof.php" in url, "connexion professeur")
    st, page, _, _ = prof.get("/dashboard_prof.php")
    check('id="goma-modal"' in page and "data-confirm=" in page, "modales intégrées côté professeur")
    check("confirm(" not in page.replace("confirmation", "").replace("confirmer", "").replace("confirmé", "").replace("confirm-", ""),
          "aucun confirm() natif côté professeur")
    nb_seances = scalar("SELECT COUNT(*) FROM emplois_du_temps")
    st, body, _, _ = prof.post("/dashboard_prof.php", {
        "csrf_token": csrf(page), "action": "ajouter_planning", "site": "Donoukin",
        "date_heure": "2027-03-10 10:00", "duree_minutes": "60", "formation_id": str(guitare_id),
    })
    check(scalar("SELECT COUNT(*) FROM emplois_du_temps") == nb_seances, "planning : formation non rattachée au prof refusée")
    st, body, _, _ = prof.post("/dashboard_prof.php", {
        "csrf_token": csrf(prof.get("/dashboard_prof.php")[1]), "action": "ajouter_planning", "site": "Donoukin",
        "date_heure": "2027-03-10 10:00", "duree_minutes": "60", "id_cours": "99999",
    })
    check(scalar("SELECT COUNT(*) FROM emplois_du_temps") == nb_seances, "planning : cours forgé refusé (aucune séance créée)")
    # Cours valide du prof : retrouver son id (premier cours de prof_id)
    cours_prof = scalar("SELECT id_cours FROM cours WHERE id_professeur=? ORDER BY id_cours LIMIT 1", (prof_id,))
    st, body, _, _ = prof.post("/dashboard_prof.php", {
        "csrf_token": csrf(prof.get("/dashboard_prof.php")[1]), "action": "ajouter_planning", "site": "Donoukin",
        "date_heure": "2027-03-10 10:00", "duree_minutes": "60", "id_cours": str(cours_prof),
    })
    check(scalar("SELECT COUNT(*) FROM emplois_du_temps") == nb_seances + 1, "planning : séance valide créée")
    st, body, _, _ = prof.post("/dashboard_prof.php", {
        "csrf_token": csrf(prof.get("/dashboard_prof.php")[1]), "action": "ajouter_planning", "site": "Donoukin",
        "date_heure": "2027-03-10 10:00", "duree_minutes": "60", "id_cours": str(cours_prof),
    })
    check(scalar("SELECT COUNT(*) FROM emplois_du_temps") == nb_seances + 1, "planning : doublon/conflit refusé")
    check(scalar("SELECT COUNT(*) FROM journal_activite WHERE categorie='professeur' AND message LIKE '%Séance #%planifiée%'") >= 1,
          "planning : action journalisée (professeur)")

    # ---------- 11. Changement et réinitialisation de mot de passe : révocation des sessions ----------
    s1, _, url1 = login("testeleve@gmail.com", TEST_PASS)
    s2, _, _ = login("testeleve@gmail.com", TEST_PASS)
    check("dashboard_eleve.php" in url1, "élève test : deux sessions ouvertes")
    st, page, _, _ = s2.get("/mon_compte.php")
    check(st == 200 and "Changer mon mot de passe" in page, "page Mon compte accessible")
    st, body, _, url = s2.post("/mon_compte.php", {
        "csrf_token": csrf(page), "action": "changer_mdp", "mot_de_passe_actuel": TEST_PASS,
        "nouveau_mot_de_passe": TEST_PASS2, "confirmation": TEST_PASS2,
    })
    check("mon_compte.php" in url and "Mot de passe modifié" in html.unescape(body), "changement de mot de passe réussi")
    st, body, _, url = s1.get("/dashboard_eleve.php")
    check("login.php" in url, "sessions existantes révoquées après changement de mot de passe")
    _, body, _ = login("testeleve@gmail.com", TEST_PASS)
    check("incorrect" in body.lower(), "ancien mot de passe refusé")
    s3, _, url = login("testeleve@gmail.com", TEST_PASS2)
    check("dashboard_eleve.php" in url, "nouveau mot de passe accepté")

    # Reset par jeton (simulation du lien reçu par e-mail)
    token_reset = "jeton-test-" + "a" * 40
    con = sqlite3.connect(DB)
    expire_reset = time.strftime("%Y-%m-%d %H:%M:%S", time.localtime(time.time() + 3600))
    con.execute("INSERT INTO reset_mdp (id_user, token_hash, expire_at) VALUES (?,?,?)",
                (testeleve_id, hashlib.sha256(token_reset.encode()).hexdigest(), expire_reset))
    con.commit()
    con.close()
    fresh = Session()
    st, page, _, _ = fresh.get(f"/reset_mot_de_passe.php?token={token_reset}")
    check(st == 200 and 'name="mot_de_passe"' in page, "page de réinitialisation par jeton valide")
    ver_before = scalar("SELECT auth_version FROM utilisateurs WHERE id=?", (testeleve_id,))
    st, body, _, _ = fresh.post(f"/reset_mot_de_passe.php?token={token_reset}", {
        "csrf_token": csrf(page), "token": token_reset, "mot_de_passe": RESET_PASS, "confirmation": RESET_PASS,
    })
    check("Mot de passe changé" in body, "réinitialisation du mot de passe réussie")
    check(scalar("SELECT auth_version FROM utilisateurs WHERE id=?", (testeleve_id,)) == (ver_before or 0) + 1,
          "auth_version incrémenté après reset")
    st, body, _, url = s3.get("/dashboard_eleve.php")
    check("login.php" in url, "session active révoquée après reset de mot de passe")
    check(scalar("SELECT COUNT(*) FROM reset_mdp WHERE id_user=? AND utilise=0", (testeleve_id,)) == 0, "jeton de reset consommé")
    _, _, url = login("testeleve@gmail.com", RESET_PASS)
    check("dashboard_eleve.php" in url, "connexion avec le mot de passe réinitialisé")

    # ---------- 12. Contact : honeypot, journalisation, rate-limit ----------
    contact = Session()
    st, page, _, _ = contact.get("/contact.php")
    nb_msg = scalar("SELECT COUNT(*) FROM messages_contact")
    st, body, _, _ = contact.post("/contact.php", {
        "csrf_token": csrf(page), "nom": "Robot", "email": "robot@test.local", "message": "Message de spam automatique",
        "site_web": "https://spam.example",
    })
    check(scalar("SELECT COUNT(*) FROM messages_contact") == nb_msg, "contact : honeypot bloque le robot")
    check(scalar("SELECT COUNT(*) FROM journal_activite WHERE categorie='contact' AND niveau='WARN'") >= 1,
          "contact : tentative spam journalisée")
    for i in range(5):
        st, page, _, _ = contact.get("/contact.php")
        st, body, _, _ = contact.post("/contact.php", {
            "csrf_token": csrf(page), "nom": f"Visiteur {i}", "email": f"v{i}@test.local",
            "telephone": "+22961000050", "message": "Bonjour, je souhaite des informations sur vos cours.",
        })
    check(scalar("SELECT COUNT(*) FROM messages_contact") == nb_msg + 5, "contact : 5 messages acceptés")
    st, page, _, _ = contact.get("/contact.php")
    st, body, _, _ = contact.post("/contact.php", {
        "csrf_token": csrf(page), "nom": "Visiteur 6", "email": "v6@test.local",
        "message": "Sixième message qui doit être bloqué par la limitation.",
    })
    check(scalar("SELECT COUNT(*) FROM messages_contact") == nb_msg + 5 and "Trop de messages" in body,
          "contact : 6e message bloqué (rate-limit)")
    check(scalar("SELECT COUNT(*) FROM journal_activite WHERE categorie='contact' AND message LIKE '%Message contact reçu%'") >= 5,
          "contact : messages reçus journalisés")

    # Redirection des notifications : seules les pages internes .php sont acceptées
    st, page, _, _ = admin.get("/notifications.php")
    st, body, headers, url = admin.post("/lire_notifications.php", {
        "csrf_token": csrf(page), "mode": "tout", "retour": "/evil.php\r\nX-Test: 1",
    })
    check("dashboard_admin.php" in url and "evil.php" not in url,
          "lire_notifications : redirection invalide refusée")

    # ---------- Bilan ----------
    print()
    if PASS_FAILS:
        print(f"ÉCHECS ({len(PASS_FAILS)}) :")
        for f in PASS_FAILS:
            print(" -", f)
        return 1
    print("TOUS LES TESTS PASSENT")
    return 0


if __name__ == "__main__":
    sys.exit(main())
