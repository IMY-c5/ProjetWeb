'use strict';

/*
 * Page de souscription : confort de saisie de la carte.
 *
 *  - le numéro s'écrit par groupes de quatre chiffres ;
 *  - la date d'expiration prend sa barre oblique toute seule ;
 *  - la clé de Luhn est vérifiée pendant la frappe, pour prévenir d'une
 *    faute avant l'envoi.
 *
 * Tout est refait côté serveur dans souscrire.php : ce fichier rend la
 * saisie agréable, il ne décide de rien. Sans JavaScript, le formulaire
 * fonctionne exactement pareil.
 */

/** Clé de Luhn — même calcul que luhn_valide() dans include/paiement.php. */
function luhnValide(numero) {
    if (!/^\d+$/.test(numero)) return false;

    let total = 0;
    let doubler = false;

    for (let i = numero.length - 1; i >= 0; i--) {
        let chiffre = Number(numero[i]);
        if (doubler) {
            chiffre *= 2;
            if (chiffre > 9) chiffre -= 9;
        }
        total += chiffre;
        doubler = !doubler;
    }

    return total % 10 === 0;
}

/** Marque devinée d'après les premiers chiffres, pour l'affichage seulement. */
function marqueCarte(numero) {
    if (/^4/.test(numero)) return 'Visa';
    if (/^5[1-5]/.test(numero)) return 'Mastercard';
    if (/^3[47]/.test(numero)) return 'American Express';
    return 'Carte';
}

document.addEventListener('DOMContentLoaded', () => {
    const carte = document.getElementById('carte');
    const expiration = document.getElementById('expiration');
    const cvc = document.getElementById('cvc');
    const etat = document.getElementById('etat-carte');

    // --- Numéro : groupes de quatre ---
    if (carte) {
        carte.addEventListener('input', () => {
            const chiffres = carte.value.replace(/\D/g, '').slice(0, 19);
            carte.value = chiffres.replace(/(.{4})/g, '$1 ').trim();

            if (!etat) return;

            if (chiffres.length < 13) {
                etat.textContent = "Le numéro n'est jamais enregistré.";
                etat.classList.remove('est-valide');
            } else if (luhnValide(chiffres)) {
                etat.textContent = marqueCarte(chiffres) + ' valide — le numéro n’est jamais enregistré.';
                etat.classList.add('est-valide');
            } else {
                etat.textContent = 'Ce numéro ne passe pas le contrôle. Essaie 4242 4242 4242 4242.';
                etat.classList.remove('est-valide');
            }
        });
    }

    // --- Expiration : MM/AA ---
    if (expiration) {
        expiration.addEventListener('input', () => {
            const chiffres = expiration.value.replace(/\D/g, '').slice(0, 4);
            expiration.value = chiffres.length > 2
                ? chiffres.slice(0, 2) + '/' + chiffres.slice(2)
                : chiffres;
        });
    }

    // --- Cryptogramme : chiffres seulement ---
    if (cvc) {
        cvc.addEventListener('input', () => {
            cvc.value = cvc.value.replace(/\D/g, '').slice(0, 4);
        });
    }
});
