# Plan de diffusion — FITZONE

Ce document décrit comment préparer, valider, déployer et maintenir le site
**FITZONE** en dehors du poste de développement (démonstration finale et
mise en ligne éventuelle).

---

## 1. Objectif et périmètre

- **Application** : site vitrine, espace membre et interface d'administration
  de salle de sport (PHP natif + MySQL / MariaDB, sans framework ni Composer).
- **Cibles** :
  1. **Démonstration locale** sur un poste vierge (WAMP / XAMPP / MAMP).
  2. **Mise en ligne** sur un hébergement PHP / MySQL (Apache ou Nginx) avec
     HTTPS.
- **Hors périmètre actuel** : paiement Stripe en mode réel (Live), webhook
  Stripe serveur-à-serveur et migration de `coachs.php` / `membres.php` vers
  MySQL (voir section 3).

---

## 2. Prérequis techniques

| Composant | Version minimale | Notes |
| --- | --- | --- |
| PHP | 8.0+ (développé et testé sous 8.3) | Extensions : `pdo_mysql`, `mbstring`, `openssl`, `curl` (pour Stripe) |
| Base de données | MySQL 8.0+ ou MariaDB 10.4+ | Moteur `InnoDB`, encodage `utf8mb4` |
| Serveur web | Apache 2.4+ (ou Nginx + PHP-FPM) | Racine pointant vers le dossier `ProjetWeb/` |
| Certificat TLS | HTTPS obligatoire en production | Requis pour la sécurité des sessions, des mots de passe et de Stripe |
| Certificats CA | `cacert.pem` à jour | Requis pour cURL vers `api.stripe.com` (voir `STRIPE.md`) |

---

## 3. Contrôles préalables avant mise en production

À traiter **avant** toute diffusion publique :

- [ ] **Fusionner les branches validées** dans `main` (ex. `feat/menu-mon-compte`
      qui affiche « Mon compte » aux membres et réserve « Dashboard » aux
      administrateurs dans `include/header.php`).
- [ ] **Protéger `coachs.php` et `membres.php`** : ajouter `exiger_admin()`
      en haut de ces deux pages (comme sur `dashboard.php`, `abonnements.php`,
      `paiements.php` et `cours.php`) et finaliser leur connexion à MySQL
      (elles utilisent encore des tableaux `$_SESSION` en dur).
- [ ] **Ne pas exposer les fichiers internes** : bloquer l'accès HTTP direct au
      dossier `database/` (scripts SQL, `config.php`, MCD/MLD), à `include/` et
      aux fichiers `.md` (via `.htaccess` ou configuration serveur).
- [ ] **Vérifier l'absence de secrets dans Git** : `database/config.php` et
      `include/stripe-config.php` sont ignorés par `.gitignore` et ne doivent
      jamais être commités.
- [ ] **Supprimer les fichiers temporaires de diagnostic** s'ils existent
      (`test-stripe.php`, `verif-fichiers.php`, archives `.zip`).
- [ ] **Mode production PHP** : désactiver `display_errors` et activer
      `log_errors` vers un fichier de log hors du dossier web.
- [ ] **Jeu de test** : ne **pas** importer `database/donnees-test.sql` en
      production (il contient des données fictives et des mots de passe de
      démonstration). Créer un vrai compte administrateur avec un mot de passe
      fort haché via `password_hash()`.
- [ ] **Stripe** : implémenter un **webhook** pour confirmer les paiements même
      si le client ferme le navigateur avant `retour-paiement.php`.

---

## 4. Étapes de déploiement

### Étape 1 — Récupérer une version figée du code

Depuis le dépôt GitHub, récupérer la branche `main` (ou le tag de version
validé pour la livraison) dans la racine web du serveur :

```bash
git clone https://github.com/IMY-c5/ProjetWeb.git
```

Exemple de placement local :
- Windows / WAMP : `C:\wamp64\www\ProjetWeb`
- macOS / MAMP : `/Applications/MAMP/htdocs/ProjetWeb`

*(En équipe, figer `main` avant la soutenance et poser un tag, par exemple
`git tag -a v1.0 -m "Version finale soutenance"`.)*

### Étape 2 — Initialiser la base de données

Exécuter les scripts **dans cet ordre strict** :

1. `database/schema.sql` — crée la base `fitzone`, les 8 tables et les 3 formules.
2. `database/migration-stripe.sql` — ajoute la colonne unique
   `paiement.reference_externe` (non présente dans `schema.sql`).
3. *(Démonstration uniquement)* `database/donnees-test.sql` — charge le jeu de
   test avec des dates calculées autour de `CURDATE()`.

```bash
mysql -u <utilisateur> -p < database/schema.sql
mysql -u <utilisateur> -p fitzone < database/migration-stripe.sql
# Uniquement pour une démonstration :
mysql -u <utilisateur> -p fitzone < database/donnees-test.sql
```

> **Note démonstration** : les cours de `donnees-test.sql` sont datés autour
> du jour de l'import. Réimporter ce fichier le jour de la soutenance pour que
> le planning et les statistiques mensuelles soient à jour.

### Étape 3 — Configurer l'environnement (hors Git)

1. **Base de données** — copier `database/config.example.php` en
   `database/config.php` et renseigner les identifiants de la cible (`hote`,
   `base`, `utilisateur`, `mot_de_passe`). Utiliser un compte MySQL dédié
   (jamais `root` sans mot de passe en production).
2. **Paiement en ligne (optionnel)** — copier `include/stripe-config.example.php`
   en `include/stripe-config.php` et renseigner les clés Stripe (`sk_test_` /
   `pk_test_` en recette, `sk_live_` / `pk_live_` en production). Sans ce
   fichier, le site bascule automatiquement sur le paiement simulé.
3. **Certificats cURL** — si nécessaire, renseigner `curl.cainfo` et
   `openssl.cafile` dans `php.ini` vers `cacert.pem` puis redémarrer le serveur
   web (ne jamais désactiver `CURLOPT_SSL_VERIFYPEER`).

### Étape 4 — Activer HTTPS et les protections serveur (production)

- Activer un certificat TLS (ex. Let's Encrypt) et rediriger HTTP vers HTTPS.
- Restreindre l'accès HTTP aux dossiers `database/` et `include/`.
- Vérifier les droits système en lecture seule sur le code (hors logs).

---

## 5. Recette / vérifications après déploiement

À dérouler après chaque mise en ligne ou avant la soutenance :

| Parcours | Vérification attendue |
| --- | --- |
| Navigation visiteur | `accueil.php`, `planning.php`, `tarifs.php`, `connexion.php`, `inscription.php` répondent en HTTP 200 sans erreur PHP |
| Ressources statiques | CSS (`assets/css/`), JS (`assets/js/`) et images (`images/`) se chargent correctement |
| Inscription / Connexion | Création de compte et connexion/déconnexion fonctionnent ; mauvais mot de passe refusé |
| Menu membre | Un membre connecté voit « Mon compte » et **pas** « Dashboard » ; redirection si accès direct à `dashboard.php` |
| Souscription + paiement | Parcours Tarifs → choix formule → connexion → paiement → reçu (`souscrire.php?recu=…`) ; la transaction apparaît dans `mon-compte.php` et `paiements.php` |
| Réservation | Réservation et annulation sur `planning.php` ; impossible de réserver deux fois la même séance ni d'annuler une séance passée |
| Administration | Connexion admin (`contact@fitzone.com` en démo) → `dashboard.php`, `abonnements.php`, `paiements.php`, `cours.php` affichent les données à jour |
| Sécurité de base | Aucun accès public à `database/config.php` ni `include/stripe-config.php` |

Vérification rapide de syntaxe PHP (si accès CLI) :

```bash
find . -name "*.php" -exec php -l {} \;
```

---

## 6. Plan de retour arrière (rollback)

En cas d'anomalie bloquante après une mise à jour :

1. **Avant chaque mise à jour**, sauvegarder la base :
   ```bash
   mysqldump -u <utilisateur> -p fitzone > backup_fitzone_YYYYMMDD.sql
   ```
2. **En cas d'échec code** : revenir immédiatement au commit ou tag stable
   précédent (`git checkout <tag_precedent>`).
3. **En cas d'échec base de données** : restaurer la sauvegarde précédente :
   ```bash
   mysql -u <utilisateur> -p fitzone < backup_fitzone_YYYYMMDD.sql
   ```
4. Rejouer la checklist de la section 5 avant de rouvrir l'accès.

---

## 7. Maintenance et suivi

- **Sauvegardes** : dump MySQL quotidien automatisé + conservation hors du
  serveur web.
- **Surveillance** : contrôle régulier des logs PHP/Apache et du tableau de
  bord Stripe (si activé).
- **Données** : les abonnements échus basculent automatiquement au statut
  `expire` lors de la consultation de `dashboard.php` ou `mon-compte.php` ; en
  production, une tâche planifiée (`cron`) quotidienne pourra assurer ce
  nettoyage même sans visite.
- **Mises à jour** : toute modification passe par une branche dédiée, une Pull
  Request et une revue par un autre membre de l'équipe avant fusion dans `main`.

---

## 8. Organisation de la diffusion (équipe de 3)

| Rôle | Responsabilité |
| --- | --- |
| *(prénom)* | Gel de `main`, validation du site public (`accueil`, `planning`, `tarifs`, `header`) et des tests de réservation |
| *(prénom)* | Vérification de `membres.php` et `coachs.php` (protection admin et cohérence BDD) |
| *(prénom)* | Scripts SQL (`schema.sql`, `migration-stripe.sql`, `donnees-test.sql`), configuration BDD/Stripe et recette finale sur poste vierge |

**Déroulement recommandé avant soutenance** :
1. **J-2** : fusionner toutes les branches validées sur `main` et geler les nouvelles fonctionnalités.
2. **J-1** : tester une installation complète depuis zéro (clone + import SQL + config + parcours de la section 5) sur un autre poste.
3. **Jour J** : réimporter `donnees-test.sql` (si démonstration), vérifier que WAMP/Apache/MySQL est démarré et dérouler les parcours clés une dernière fois.
