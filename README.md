# FITZONE

Site de gestion d'une salle de sport : un espace public pour les adhérents et
une administration pour la salle.

Un visiteur consulte le planning et les tarifs, crée un compte, souscrit un
abonnement, le paie et réserve ses séances. Côté salle, l'administration suit
les membres, les abonnements, les encaissements, les cours et les coachs.

Projet scolaire — ESEO, semestre 1. Les données sont fictives.

---

## Prérequis

| Logiciel | Version |
| --- | --- |
| PHP | 8.0 ou plus récent (développé sous 8.3) |
| MySQL ou MariaDB | MySQL 8.0 ou MariaDB 10.4 |
| Serveur web | Apache, via WAMP, XAMPP ou MAMP |

L'extension PHP **cURL** n'est nécessaire que pour le paiement en ligne.
Sans elle, le site bascule tout seul sur le paiement simulé.

---

## Installation

### 1. Récupérer le projet

Placer le dossier dans la racine web du serveur :

```
C:\wamp64\www\ProjetWeb        (Windows / WAMP)
/Applications/MAMP/htdocs/     (macOS / MAMP)
```

### 2. Créer la base de données

Dans phpMyAdmin, ou en ligne de commande, importer **dans cet ordre** :

1. `database/schema.sql` — crée la base `fitzone` et ses 8 tables
2. `database/migration-stripe.sql` — ajoute la colonne de référence de paiement
3. `database/donnees-test.sql` — remplit la base avec un jeu de démonstration

```bash
mysql -u root -p < database/schema.sql
mysql -u root -p < database/migration-stripe.sql
mysql -u root -p fitzone < database/donnees-test.sql
```

> **Les dates du jeu de test sont calculées au moment de l'import.**
> Les cours sont créés autour du jour où vous importez le fichier. Si la base
> date de plusieurs jours, le planning paraîtra vide : réimportez
> `donnees-test.sql` avant toute démonstration.

### 3. Configurer la connexion

Copier le modèle et l'adapter :

```bash
cp database/config.example.php database/config.php
```

```php
return [
    'hote'         => 'localhost',
    'base'         => 'fitzone',
    'utilisateur'  => 'root',
    'mot_de_passe' => '',     // vide par défaut sous WAMP
];
```

`database/config.php` est ignoré par Git : les identifiants ne sont jamais
publiés. C'est pourquoi il faut le créer à la main après chaque récupération
du dépôt.

### 4. Ouvrir le site

```
http://localhost/ProjetWeb/
```

---

## Comptes de démonstration

| Rôle | Adresse | Mot de passe | Particularité |
| --- | --- | --- | --- |
| Administrateur | `contact@fitzone.com` | `fitzone2026` | Accès au tableau de bord |
| Membre | `omar@mail.com` | `membre2026` | Aucun abonnement : peut souscrire |
| Membre | `lina@mail.com` | `membre2026` | Expire bientôt : peut renouveler |
| Membre | `sara@mail.com` | `membre2026` | Abonnement long : rachat refusé |

Ces comptes viennent du jeu de test. Les mots de passe ne sont pas stockés en
clair : la base ne contient que leur empreinte, produite par `password_hash()`.

---

## Parcours à essayer

1. **Souscription complète** — Tarifs → « Choisir cet abonnement » → connexion
   avec `omar@mail.com` → récapitulatif → paiement → reçu.
2. **Réservation** — Planning → réserver une séance, puis l'annuler depuis
   « Mes réservations ». Une séance déjà commencée ne peut plus être annulée.
3. **Côté administration** — se connecter avec le compte administrateur : le
   paiement apparaît aussitôt dans la page Paiements et dans le compteur
   « Encaissé ce mois-ci » du tableau de bord.

---

## Organisation des fichiers

```
ProjetWeb/
├── index.php              Point d'entrée, redirige vers l'accueil
├── accueil.php            Page publique : offres, planning, coachs
├── planning.php           Séances de la semaine, réservation
├── tarifs.php             Les formules d'abonnement
├── connexion.php          Authentification
├── inscription.php        Création de compte
├── souscrire.php          Souscription et paiement
├── retour-paiement.php    Retour du prestataire de paiement
├── mon-compte.php         Espace du membre : abonnement, historique, reçus
├── dashboard.php          Tableau de bord de l'administration
├── abonnements.php        Formules et contrats
├── paiements.php          Encaissements au comptoir
├── cours.php              Séances et remplissage
├── coachs.php             Fiches des coachs
├── membres.php            Fiches des membres
│
├── include/               Code partagé : en-têtes, fonctions, règles métier
├── database/              Scripts SQL, connexion, MCD et MLD
├── assets/css/            Feuilles de style
├── assets/js/             Scripts de l'interface
└── images/                Photos du site
```

---

## Choix techniques

**Toutes les requêtes sont préparées.** Aucune valeur venant du visiteur
n'entre dans une requête SQL. Les filtres d'affichage passent par une liste
fermée côté serveur plutôt que par un paramètre d'URL.

**Les règles métier sont dans le schéma.** Une contrainte `UNIQUE` sur le
couple `(cours_id, membre_id)` empêche la double réservation, et une clé
étrangère en `RESTRICT` empêche de supprimer une formule déjà vendue. Même si
une page oubliait de vérifier, la base refuserait l'écriture.

**Les écritures doubles sont dans une transaction.** Un abonnement et son
paiement s'enregistrent ensemble ; si la seconde écriture échoue, la première
est annulée.

**Les montants sont relus en base.** Le prix d'un abonnement vient de la table
`type_abonnement` au moment de l'écriture, jamais du formulaire.

**Chaque formulaire porte un jeton CSRF** vérifié côté serveur, et toute
écriture est suivie d'une redirection pour qu'un rechargement ne la rejoue pas.

**Aucun numéro de carte n'est conservé.** Il est vérifié, puis oublié.

---

## Limites connues

- **Le paiement en ligne n'est pas finalisé.** L'intégration Stripe est écrite
  (voir `STRIPE.md`) mais l'appel au prestataire ne passe pas depuis nos postes.
  Sans clés configurées, le site utilise un paiement simulé, fonctionnel de bout
  en bout, qui écrit réellement en base.
- **Pas de webhook.** Le paiement est vérifié au retour du client. En production
  il faudrait en plus un webhook, pour le cas où le client ferme son navigateur
  avant d'être redirigé.
- **Pas de HTTPS en local**, ce qui serait indispensable en production.

---

## Équipe

Projet réalisé à trois. Chacun a pris ses pages en entier — PHP, HTML et
JavaScript — après un premier découpage par couche technique qui s'était avéré
bloquant.

| | Contribution |
| --- | --- |
| *(prénom)* | Site public : accueil, planning, tarifs, en-têtes communs, feuilles de style, réservation |
| *(prénom)* | Administration des personnes : membres, coachs |
| *(prénom)* | Base de données, authentification, abonnements, paiements, tableau de bord |
