'use strict';

/*
 * Accueil : filtre des « Prochains cours » par type (Yoga, Cardio...).
 * Les lignes du tableau portent data-cours="yoga", les boutons data-filtre="yoga".
 * Sans JavaScript, le tableau reste complet : c'est une amélioration progressive.
 */
document.addEventListener('DOMContentLoaded', () => {
    const boutons = document.querySelectorAll('[data-filtre]');
    const lignes = document.querySelectorAll('tr[data-cours]');
    const compteur = document.getElementById('compteur-cours');

    if (boutons.length === 0 || lignes.length === 0) return;

    const filtrer = (type) => {
        let visibles = 0;

        lignes.forEach((ligne) => {
            const afficher = type === 'tous' || ligne.dataset.cours === type;
            ligne.hidden = !afficher;
            if (afficher) visibles++;
        });

        boutons.forEach((bouton) => {
            const actif = bouton.dataset.filtre === type;
            bouton.classList.toggle('is-active', actif);
            bouton.setAttribute('aria-pressed', String(actif));
        });

        if (compteur) {
            compteur.textContent = visibles + (visibles > 1 ? ' séances' : ' séance');
        }
    };

    boutons.forEach((bouton) => {
        bouton.addEventListener('click', () => filtrer(bouton.dataset.filtre));
    });
});
