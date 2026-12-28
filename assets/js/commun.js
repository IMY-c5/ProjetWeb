'use strict';

/* Scripts communs à toutes les pages : menu burger et ombre de l'en-tête. */
document.addEventListener('DOMContentLoaded', () => {
    const entete = document.querySelector('.header');
    const bouton = document.querySelector('.nav-toggle');
    const menu = document.getElementById('menu-principal');

    // --- Menu burger (mobile) ---
    if (bouton && menu) {
        const ouvrir = (ouvert) => {
            menu.classList.toggle('is-open', ouvert);
            bouton.setAttribute('aria-expanded', String(ouvert));
            bouton.setAttribute('aria-label', ouvert ? 'Fermer le menu' : 'Ouvrir le menu');
        };

        bouton.addEventListener('click', () => {
            ouvrir(bouton.getAttribute('aria-expanded') !== 'true');
        });

        // Un clic sur un lien referme le menu
        menu.addEventListener('click', (evenement) => {
            if (evenement.target.closest('a')) ouvrir(false);
        });

        // La touche Échap referme le menu
        document.addEventListener('keydown', (evenement) => {
            if (evenement.key === 'Escape' && bouton.getAttribute('aria-expanded') === 'true') {
                ouvrir(false);
                bouton.focus();
            }
        });

        // Écran redevenu large : on referme
        window.matchMedia('(min-width: 801px)').addEventListener('change', (evenement) => {
            if (evenement.matches) ouvrir(false);
        });
    }

    // --- Ombre de l'en-tête au défilement ---
    if (entete) {
        const majOmbre = () => entete.classList.toggle('is-scrolled', window.scrollY > 8);
        majOmbre();
        window.addEventListener('scroll', majOmbre, { passive: true });
    }
});
