'use strict';

/*
 * Outils partagés par les listes de l'administration :
 *   - une confirmation avant toute action irréversible (data-confirmation) ;
 *   - un filtrage du tableau pendant la frappe.
 *
 * Sans JavaScript la page reste utilisable : la confirmation disparaît, mais
 * le serveur vérifie de toute façon le jeton CSRF et l'existence de la ligne.
 */

/** Demande confirmation avant d'envoyer un formulaire marqué data-confirmation. */
function activerConfirmations() {
    document.querySelectorAll('form[data-confirmation]').forEach((formulaire) => {
        formulaire.addEventListener('submit', (evenement) => {
            if (!window.confirm(formulaire.dataset.confirmation)) {
                evenement.preventDefault();
            }
        });
    });
}

/**
 * Filtre les lignes d'un tableau à partir d'un champ de recherche.
 * colonnes : nombre de colonnes fouillées, en partant de la gauche
 * (on évite ainsi de chercher dans les boutons d'action).
 */
function activerRecherche({ champ, tableau, compteur, vide, colonnes, mot }) {
    const saisie = document.getElementById(champ);
    const table = document.getElementById(tableau);
    if (!saisie || !table) return;

    const lignes = table.querySelectorAll('tbody tr');
    const total = document.getElementById(compteur);
    const message = document.getElementById(vide);

    saisie.addEventListener('input', () => {
        const recherche = saisie.value.trim().toLowerCase();
        let visibles = 0;

        lignes.forEach((ligne) => {
            const texte = [...ligne.cells].slice(0, colonnes)
                .map((cellule) => cellule.textContent)
                .join(' ')
                .toLowerCase();
            const afficher = texte.includes(recherche);
            ligne.hidden = !afficher;
            if (afficher) visibles++;
        });

        if (total) total.textContent = visibles + ' ' + mot + (visibles > 1 ? 's' : '');
        if (message) message.hidden = visibles !== 0;
    });
}
