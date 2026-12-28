# Paiement en ligne — mise en route de Stripe

Le site accepte les paiements par carte via **Stripe Checkout** : la page de
carte est hébergée par Stripe, aucun numéro ne transite par FITZONE.

Sans clés configurées, le site bascule tout seul sur un paiement simulé.
La démonstration reste donc possible même si cette mise en route échoue.

## 1. Créer un compte et récupérer les clés

1. Créer un compte gratuit sur <https://dashboard.stripe.com/register>.
2. Rester en **mode Test** (l'interrupteur en haut à droite du tableau de bord).
3. Ouvrir <https://dashboard.stripe.com/test/apikeys>.
4. Copier la **clé secrète** (`sk_test_…`) et la **clé publique** (`pk_test_…`).

Aucune vérification d'identité ni coordonnées bancaires ne sont demandées
tant qu'on reste en mode test.

## 2. Déposer les clés dans le projet

Copier `include/stripe-config.example.php` en `include/stripe-config.php`,
puis y coller les deux clés.

Ce fichier est listé dans `.gitignore`. **Il ne doit jamais être publié ni
rendu avec le projet** : la clé secrète permet d'agir sur le compte Stripe.
La clé publique, elle, est sans danger.

## 3. Ajouter la colonne de référence

Si la base est déjà installée, importer `database/migration-stripe.sql` dans
phpMyAdmin. Si vous réimportez `schema.sql` depuis zéro, la colonne y est
déjà et ce fichier est inutile.

Cette colonne `paiement.reference_externe` est en `UNIQUE` : c'est elle qui
empêche d'enregistrer deux fois le même paiement si le client recharge la
page de retour.

## 4. Essayer

Tarifs → « Choisir cet abonnement » → se connecter → « Payer par carte ».

| Scénario | Numéro de carte |
| --- | --- |
| Paiement accepté | 4242 4242 4242 4242 |
| Carte refusée | 4000 0000 0000 9995 |
| Demande d'authentification 3-D Secure | 4000 0025 0000 3155 |

Date d'expiration : n'importe quelle date future. Cryptogramme : trois
chiffres au hasard.

Chaque paiement apparaît ensuite dans le tableau de bord Stripe, onglet
**Paiements**, et dans la page Paiements de l'administration du site.

## Si cURL se plaint du certificat

Sous WAMP, PHP n'a parfois aucune liste d'autorités de certification, et
l'appel échoue avec « SSL certificate problem ». Le correctif :

1. Télécharger <https://curl.se/ca/cacert.pem>.
2. L'enregistrer, par exemple dans `C:\wamp64\bin\php\cacert.pem`.
3. Dans `php.ini`, renseigner :

   ```ini
   curl.cainfo = "C:\wamp64\bin\php\cacert.pem"
   openssl.cafile = "C:\wamp64\bin\php\cacert.pem"
   ```

4. Redémarrer WAMP.

**Ne jamais désactiver la vérification du certificat** (`CURLOPT_SSL_VERIFYPEER`
à `false`). Cela reviendrait à envoyer la clé secrète à n'importe qui se
faisant passer pour Stripe, et c'est exactement le genre de raccourci qu'un
jury repère.

## Ce qui serait nécessaire en production

Cette intégration vérifie le paiement en interrogeant Stripe au retour du
client. C'est suffisant pour une démonstration, et c'est la méthode décrite
par la documentation pour une page de confirmation.

En production il faudrait en plus un **webhook** : Stripe appelle alors une
adresse du serveur dès que le paiement aboutit, même si le client a fermé
son navigateur avant d'être redirigé. C'est la bonne réponse si on vous
demande ce qui manque.
