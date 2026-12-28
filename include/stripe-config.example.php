<?php
/*
 * Modèle de configuration Stripe.
 *
 * Copier ce fichier en include/stripe-config.php puis renseigner les deux
 * clés de TEST, laissées vides ici volontairement.
 *
 * Où les trouver : https://dashboard.stripe.com/test/apikeys
 * (compte Stripe gratuit, rester en mode Test)
 *
 * La clé secrète commence par « sk » suivi de « _test_ », la clé publique
 * par « pk » suivi de « _test_ ». Elles ne sont pas écrites en entier ici :
 * l'analyse automatique de GitHub prendrait le modèle pour une vraie clé et
 * refuserait l'envoi.
 *
 * stripe-config.php est ignoré par Git. Une clé secrète permet d'agir sur le
 * compte Stripe : elle ne doit jamais être publiée.
 *
 * Tant que ces deux valeurs sont vides, le site utilise le paiement simulé.
 */
return [
    'cle_secrete'  => '',
    'cle_publique' => '',
];
