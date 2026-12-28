'use strict';

/*
 * Page Paiements :
 *   - confirmations et recherche dans l'historique ;
 *   - aperçu du montant et de la date de fin pendant la saisie.
 *
 * L'aperçu est un confort d'affichage : le montant réellement enregistré est
 * relu dans la base par le serveur, jamais pris dans le formulaire.
 */
document.addEventListener('DOMContentLoaded', () => {
    activerConfirmations();

    activerRecherche({
        champ: 'recherche-paiements',
        tableau: 'table-paiements',
        compteur: 'compteur-paiements',
        vide: 'aucun-resultat',
        colonnes: 4,          // date, membre, formule, mode
        mot: 'paiement',
    });

    // --- Aperçu du montant et de la date de fin ---
    const formule = document.getElementById('type_id');
    const debut = document.getElementById('date_debut');
    const montant = document.getElementById('apercu-montant');
    const fin = document.getElementById('apercu-fin');
    if (!formule || !debut) return;

    const euros = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
    const jourMois = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' });

    const majApercu = () => {
        const choix = formule.selectedOptions[0];
        const prix = choix ? parseFloat(choix.dataset.prix ?? '') : NaN;
        const duree = choix ? parseInt(choix.dataset.duree ?? '', 10) : NaN;

        if (montant) {
            montant.textContent = Number.isFinite(prix)
                ? 'Montant encaissé : ' + euros.format(prix)
                : 'Le montant est celui de la formule choisie.';
        }

        if (fin) {
            const date = new Date(debut.value);
            if (Number.isFinite(duree) && !Number.isNaN(date.getTime())) {
                date.setDate(date.getDate() + duree);
                fin.textContent = 'Fin de l’abonnement : ' + jourMois.format(date);
            } else {
                fin.textContent = 'Choisis une formule pour voir la date de fin.';
            }
        }
    };

    formule.addEventListener('change', majApercu);
    debut.addEventListener('change', majApercu);
    majApercu();
});
