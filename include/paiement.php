<?php
declare(strict_types=1);

/*
 * Outils de paiement.
 *
 * Même logique que include/reservations.php : les règles métier vivent ici,
 * la page ne fait qu'appeler. Rien dans ce fichier n'enregistre un numéro de
 * carte — il est seulement vérifié, puis oublié.
 */

/**
 * Clé de Luhn : le contrôle que font les banques pour écarter une faute de
 * frappe avant même d'interroger le réseau.
 *
 * On parcourt le numéro de droite à gauche. Un chiffre sur deux est doublé ;
 * si le double dépasse 9, on lui retire 9. Le total doit être un multiple
 * de 10. Cela détecte un chiffre erroné et la plupart des inversions.
 */
function luhn_valide(string $numero): bool
{
    if ($numero === '' || !ctype_digit($numero)) {
        return false;
    }

    $total = 0;
    $doubler = false;

    for ($i = strlen($numero) - 1; $i >= 0; $i--) {
        $chiffre = (int) $numero[$i];

        if ($doubler) {
            $chiffre *= 2;
            if ($chiffre > 9) {
                $chiffre -= 9;
            }
        }

        $total += $chiffre;
        $doubler = !$doubler;
    }

    return $total % 10 === 0;
}

/**
 * Marque de la carte, devinée d'après ses premiers chiffres.
 * Sert uniquement à l'affichage ; aucune décision ne repose dessus.
 */
function marque_carte(string $numero): string
{
    return match (true) {
        str_starts_with($numero, '4')                                => 'Visa',
        (bool) preg_match('/^5[1-5]/', $numero)                      => 'Mastercard',
        (bool) preg_match('/^3[47]/', $numero)                       => 'American Express',
        default                                                      => 'Carte',
    };
}
