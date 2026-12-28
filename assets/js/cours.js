'use strict';

/*
 * Page Cours (administration) :
 *  - demande une confirmation avant de supprimer un cours, et transmet ce « oui » au serveur ;
 *  - filtre le tableau pendant la frappe (cours, coach, date).
 * Sans JavaScript, la page reste utilisable : un cours qui a des réservations ne peut alors pas être supprimé.
 */
document.addEventListener('DOMContentLoaded', () => {
    // --- Confirmation de suppression ---
    document.querySelectorAll('.form-supprimer').forEach((formulaire) => {
        formulaire.addEventListener('submit', (evenement) => {
            if (!window.confirm(formulaire.dataset.confirmation)) {
                evenement.preventDefault();
                return;
            }
            formulaire.elements.confirmer.value = '1';   // le serveur exige ce « oui »
        });
    });

    // --- Recherche dans le tableau ---
    const champ = document.getElementById('recherche-cours');
    const lignes = document.querySelectorAll('.table-admin tbody tr');
    const compteur = document.getElementById('compteur-cours');
    const vide = document.getElementById('aucun-resultat');

    if (!champ || lignes.length === 0) return;

    champ.addEventListener('input', () => {
        const recherche = champ.value.trim().toLowerCase();
        let visibles = 0;

        lignes.forEach((ligne) => {
            // On ne cherche que dans les 4 premières colonnes (pas dans les boutons)
            const texte = [...ligne.cells].slice(0, 4).map((cellule) => cellule.textContent).join(' ').toLowerCase();
            const afficher = texte.includes(recherche);
            ligne.hidden = !afficher;
            if (afficher) visibles++;
        });

        if (compteur) compteur.textContent = visibles + (visibles > 1 ? ' cours' : ' cours');
        if (vide) vide.hidden = visibles !== 0;
    });
});
