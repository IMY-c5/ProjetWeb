'use strict';

/* Page Abonnements : confirmations et recherche dans la liste des contrats. */
document.addEventListener('DOMContentLoaded', () => {
    activerConfirmations();

    activerRecherche({
        champ: 'recherche-abonnements',
        tableau: 'table-abonnements',
        compteur: 'compteur-abonnements',
        vide: 'aucun-resultat',
        colonnes: 5,          // membre, formule, début, fin, statut
        mot: 'abonnement',
    });
});
