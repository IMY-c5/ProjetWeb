<?php
declare(strict_types=1);

/*
 * Petit client Stripe, sans bibliothèque externe.
 *
 * L'API de Stripe est une API REST ordinaire : on envoie une requête HTTPS
 * avec des paramètres de formulaire et on reçoit du JSON. La bibliothèque
 * officielle passe par Composer ; ici quarante lignes de cURL suffisent, et
 * le projet reste installable en copiant un dossier.
 *
 * La clé secrète (sk_...) ne sort JAMAIS du serveur. Elle sert à signer les
 * appels depuis PHP. Seule la clé publique (pk_...) peut apparaître dans une
 * page, et cette intégration n'en a même pas besoin : Stripe héberge
 * lui-même le formulaire de carte.
 */

const STRIPE_API = 'https://api.stripe.com/v1/';

/** Lit la configuration, ou null si elle n'a pas été créée. */
function stripe_config(): ?array
{
    static $config = null;
    static $lu = false;

    if ($lu) {
        return $config;
    }
    $lu = true;

    $fichier = __DIR__ . '/stripe-config.php';
    if (!is_file($fichier)) {
        return null;
    }

    $valeurs = require $fichier;
    if (!is_array($valeurs) || empty($valeurs['cle_secrete'])) {
        return null;
    }

    $config = $valeurs;
    return $config;
}

/**
 * Stripe est-il utilisable ?
 * Si la réponse est non, souscrire.php retombe sur le paiement simulé :
 * la démonstration reste possible même sans clés.
 */
function stripe_actif(): bool
{
    return stripe_config() !== null && function_exists('curl_init');
}

/** Vrai si les clés sont des clés de test (sk_test_...). */
function stripe_mode_test(): bool
{
    $config = stripe_config();
    return $config !== null && str_starts_with((string) $config['cle_secrete'], 'sk_test_');
}

/**
 * Appelle l'API Stripe et renvoie la réponse décodée.
 *
 * @param  string $methode 'GET' ou 'POST'
 * @param  string $chemin  par exemple 'checkout/sessions'
 * @param  array  $donnees paramètres, imbriqués si besoin
 * @throws RuntimeException si l'appel échoue ou si Stripe renvoie une erreur
 */
function stripe_appel(string $methode, string $chemin, array $donnees = []): array
{
    $config = stripe_config();
    if ($config === null) {
        throw new RuntimeException('Stripe n\'est pas configuré : crée include/stripe-config.php.');
    }

    $url = STRIPE_API . $chemin;
    $corps = http_build_query($donnees, '', '&', PHP_QUERY_RFC3986);

    if ($methode === 'GET' && $corps !== '') {
        $url .= '?' . $corps;
    }

    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $methode,
        // La clé secrète sert d'identifiant HTTP Basic, sans mot de passe.
        CURLOPT_USERPWD        => $config['cle_secrete'] . ':',
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        // Vérification du certificat : on ne la désactive jamais, sous aucun
        // prétexte. Si cURL se plaint du certificat sous WAMP, c'est le
        // fichier cacert.pem qui manque (voir STRIPE.md).
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    if ($methode === 'POST') {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $corps);
    }

    $reponse = curl_exec($curl);
    $code    = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $erreur  = curl_error($curl);
    curl_close($curl);

    if ($reponse === false) {
        throw new RuntimeException('Appel Stripe impossible : ' . $erreur);
    }

    $json = json_decode((string) $reponse, true);
    if (!is_array($json)) {
        throw new RuntimeException('Réponse Stripe illisible.');
    }

    if ($code >= 400) {
        throw new RuntimeException(
            'Stripe a refusé la requête (' . $code . ') : ' . ($json['error']['message'] ?? 'raison inconnue')
        );
    }

    return $json;
}

/**
 * Crée une session de paiement et renvoie l'adresse vers laquelle rediriger.
 *
 * Le prix est passé en centimes : Stripe ne manipule que des entiers, ce qui
 * évite les erreurs d'arrondi des nombres à virgule.
 *
 * Les métadonnées voyagent avec la session et nous reviennent intactes à la
 * fin : c'est ainsi qu'on sait quel membre a payé quelle formule, sans rien
 * stocker en attendant.
 */
function stripe_creer_session(array $formule, array $metadonnees, string $email, string $retour, string $annulation): array
{
    $centimes = (int) round((float) $formule['prix'] * 100);

    $parametres = [
        'mode'        => 'payment',
        'success_url' => $retour . '?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url'  => $annulation,
        'line_items'  => [[
            'quantity'   => 1,
            'price_data' => [
                'currency'     => 'eur',
                'unit_amount'  => $centimes,
                'product_data' => [
                    'name'        => 'Abonnement ' . $formule['nom'] . ' — FITZONE',
                    'description' => $formule['duree_jours'] . ' jours d\'accès à la salle et aux cours collectifs',
                ],
            ],
        ]],
        'metadata'    => $metadonnees,
    ];

    if ($email !== '') {
        $parametres['customer_email'] = $email;
    }

    return stripe_appel('POST', 'checkout/sessions', $parametres);
}

/** Relit une session après le retour du client, pour vérifier le paiement. */
function stripe_lire_session(string $id): array
{
    return stripe_appel('GET', 'checkout/sessions/' . rawurlencode($id));
}
