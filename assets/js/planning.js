'use strict';

/*
 * Planning :
 *  - filtre les cours par type (Yoga, Cardio...) et masque les cours complets ;
 *  - masque les jours qui n'ont plus aucun cours visible ;
 *  - demande une confirmation avant d'annuler une réservation.
 * PHP écrit data-cours="yoga" et data-complet="1" sur chaque carte.
 * Sans JavaScript, tout le planning reste visible et utilisable.
 */
document.addEventListener('DOMContentLoaded', () => {
    const boutons = document.querySelectorAll('[data-filtre]');
    const cartes = document.querySelectorAll('.carte-cours');
    const jours = document.querySelectorAll('.jour');
    const caseComplets = document.getElementById('masquer-complets');
    const compteur = document.getElementById('compteur-planning');
    const messageVide = document.getElementById('aucun-resultat');

    let typeActif = 'tous';

    const appliquer = () => {
        let visibles = 0;

        cartes.forEach((carte) => {
            const bonType = typeActif === 'tous' || carte.dataset.cours === typeActif;
            const cacherComplet = caseComplets && caseComplets.checked && carte.dataset.complet === '1';
            const afficher = bonType && !cacherComplet;

            carte.hidden = !afficher;
            if (afficher) visibles++;
        });

        // Un jour sans carte visible disparaît aussi
        jours.forEach((jour) => {
            jour.hidden = jour.querySelector('.carte-cours:not([hidden])') === null;
        });

        if (compteur) compteur.textContent = visibles + (visibles > 1 ? ' séances' : ' séance');
        if (messageVide && cartes.length > 0) {
            messageVide.hidden = visibles !== 0;
            messageVide.textContent = 'Aucun cours ne correspond à ce filtre.';
        }
    };

    boutons.forEach((bouton) => {
        bouton.addEventListener('click', () => {
            typeActif = bouton.dataset.filtre;
            boutons.forEach((autre) => {
                const actif = autre === bouton;
                autre.classList.toggle('is-active', actif);
                autre.setAttribute('aria-pressed', String(actif));
            });
            appliquer();
        });
    });

    if (caseComplets) caseComplets.addEventListener('change', appliquer);

    // Confirmation avant annulation
    document.querySelectorAll('.form-annuler').forEach((formulaire) => {
        formulaire.addEventListener('submit', (evenement) => {
            if (!window.confirm('Annuler cette réservation ?')) evenement.preventDefault();
        });
    });
});
