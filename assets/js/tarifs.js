'use strict';

/*
 * Tarifs : bascule entre « Prix total » et « Par mois ».
 * PHP écrit les deux versions dans des attributs data-total et data-mois,
 * JavaScript n'a qu'à recopier la bonne dans le texte de la carte.
 */
document.addEventListener('DOMContentLoaded', () => {
    const boutons = document.querySelectorAll('[data-affichage]');
    const prix = document.querySelectorAll('.plan__prix');
    const durees = document.querySelectorAll('.plan__duree');

    if (boutons.length === 0) return;

    boutons.forEach((bouton) => {
        bouton.addEventListener('click', () => {
            const mode = bouton.dataset.affichage;          // "total" ou "mois"

            prix.forEach((element) => { element.textContent = element.dataset[mode]; });
            durees.forEach((element) => { element.textContent = element.dataset[mode]; });

            boutons.forEach((autre) => {
                const actif = autre === bouton;
                autre.classList.toggle('is-active', actif);
                autre.setAttribute('aria-pressed', String(actif));
            });
        });
    });
});
