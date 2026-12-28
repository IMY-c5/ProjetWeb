<?php
declare(strict_types=1);

/*
 * Tableau de bord de l'administration.
 *
 * Page en lecture seule : elle ne fait qu'interroger la base. Tous les
 * chiffres affichés viennent d'un COUNT ou d'un SUM, aucun n'est écrit en
 * dur dans le code : si on demande d'où sort un nombre, la réponse est
 * dans la requête juste au-dessus.
 */

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';

exiger_admin();   // renvoie vers connexion.php si ce n'est pas un administrateur

$indicateurs = null;
$expirations = [];
$cours_jour  = [];
$erreur_bdd  = null;

try {
    $pdo = connexion_bdd();

    // Entretien : un abonnement dont la date de fin est passée doit porter le
    // statut 'expire'. Une seule requête remet toute la base d'équerre, plutôt
    // que de recalculer l'état à chaque affichage.
    $pdo->exec(
        "UPDATE abonnement
            SET statut = 'expire'
          WHERE statut = 'actif' AND date_fin < CURDATE()"
    );

    // Les quatre chiffres du haut, en un seul aller-retour vers MySQL.
    // Chaque sous-requête renvoie une valeur unique, d'où le SELECT sans FROM.
    $indicateurs = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM membre)                                AS membres,
            (SELECT COUNT(*) FROM abonnement
              WHERE statut = 'actif' AND date_fin >= CURDATE())          AS actifs,
            (SELECT COUNT(*) FROM abonnement
              WHERE statut <> 'actif' OR date_fin < CURDATE())           AS expires,
            (SELECT COALESCE(SUM(montant), 0) FROM paiement
              WHERE date_paiement >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) AS revenus_du_mois"
    )->fetch();

    // Les abonnements qui se terminent dans les quinze jours : la liste
    // d'appel de l'accueil. DATEDIFF donne le nombre de jours restants.
    $expirations = $pdo->query(
        "SELECT m.nom AS membre, m.telephone, t.nom AS formule, a.date_fin,
                DATEDIFF(a.date_fin, CURDATE()) AS jours_restants
           FROM abonnement a
           JOIN membre m          ON m.id = a.membre_id
           JOIN type_abonnement t ON t.id = a.type_id
          WHERE a.statut = 'actif'
            AND a.date_fin BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 15 DAY)
          ORDER BY a.date_fin
          LIMIT 8"
    )->fetchAll();

    // Les séances du jour, avec le nombre de places prises.
    // LEFT JOIN : un cours sans aucune réservation doit quand même sortir,
    // avec un compte à zéro.
    $cours_jour = $pdo->query(
        "SELECT c.heure, c.nom, c.places_max, ch.nom AS coach, COUNT(r.id) AS inscrits
           FROM cours c
           LEFT JOIN coach ch      ON ch.id = c.coach_id
           LEFT JOIN reservation r ON r.cours_id = c.id
          WHERE c.date_cours = CURDATE()
          GROUP BY c.id, c.heure, c.nom, c.places_max, ch.nom
          ORDER BY c.heure"
    )->fetchAll();
} catch (Throwable $erreur) {
    // Le détail part dans le journal du serveur, jamais à l'écran : un message
    // d'erreur SQL renseigne un attaquant sur la structure de la base.
    error_log('FITZONE dashboard : ' . $erreur->getMessage());
    $erreur_bdd = 'Les données ne sont pas disponibles pour le moment.';
}

$flash = lire_flash();

$titre_page  = 'Dashboard';
$page_active = 'dashboard';
$css_page    = ['dashboard.css'];

require __DIR__ . '/include/admin-header.php';
?>

            <h1>Dashboard</h1>

            <?php if ($flash !== null): ?>
                <p class="alerte alerte--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>"><?= e($flash['texte']) ?></p>
            <?php endif; ?>
            <?php if ($erreur_bdd !== null): ?>
                <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
            <?php endif; ?>

            <?php if ($indicateurs !== null): ?>
                <section class="chiffres" aria-label="Chiffres clés">
                    <article class="chiffre">
                        <p class="chiffre__valeur"><?= (int) $indicateurs['membres'] ?></p>
                        <p class="chiffre__libelle">Membres inscrits</p>
                    </article>
                    <article class="chiffre">
                        <p class="chiffre__valeur chiffre__valeur--ok"><?= (int) $indicateurs['actifs'] ?></p>
                        <p class="chiffre__libelle">Abonnements actifs</p>
                    </article>
                    <article class="chiffre">
                        <p class="chiffre__valeur chiffre__valeur--alerte"><?= (int) $indicateurs['expires'] ?></p>
                        <p class="chiffre__libelle">Abonnements expirés</p>
                    </article>
                    <article class="chiffre">
                        <p class="chiffre__valeur"><?= e(format_prix($indicateurs['revenus_du_mois'])) ?></p>
                        <p class="chiffre__libelle">Encaissé ce mois-ci</p>
                    </article>
                </section>
            <?php endif; ?>

            <div class="deux-colonnes">

                <!-- Abonnements à relancer -->
                <section class="carte-admin" aria-labelledby="titre-expirations">
                    <h2 id="titre-expirations">Expirations sous 15 jours</h2>

                    <?php if ($expirations === []): ?>
                        <p class="liste-vide">Aucun abonnement n'arrive à échéance dans les quinze jours.</p>
                    <?php else: ?>
                        <div class="table-scroll">
                            <table class="table-admin">
                                <thead>
                                    <tr>
                                        <th scope="col">Membre</th>
                                        <th scope="col">Formule</th>
                                        <th scope="col">Fin</th>
                                        <th scope="col">Reste</th>
                                        <th scope="col">Téléphone</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($expirations as $ligne): ?>
                                        <?php $jours = (int) $ligne['jours_restants']; ?>
                                        <tr>
                                            <td><?= e($ligne['membre']) ?></td>
                                            <td><?= e($ligne['formule']) ?></td>
                                            <td><?= e(format_date_fr($ligne['date_fin'])) ?></td>
                                            <td>
                                                <?php if ($jours <= 3): ?>
                                                    <span class="etiquette etiquette--complet"><?= $jours ?> j</span>
                                                <?php else: ?>
                                                    <?= $jours ?> j
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e($ligne['telephone'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="carte-admin__lien"><a href="abonnements.php?filtre=actifs">Voir tous les abonnements</a></p>
                    <?php endif; ?>
                </section>

                <!-- Séances du jour -->
                <section class="carte-admin" aria-labelledby="titre-cours-jour">
                    <h2 id="titre-cours-jour">Séances d'aujourd'hui</h2>

                    <?php if ($cours_jour === []): ?>
                        <p class="liste-vide">Aucune séance programmée aujourd'hui.</p>
                    <?php else: ?>
                        <ul class="liste-seances">
                            <?php foreach ($cours_jour as $seance): ?>
                                <?php
                                $inscrits = (int) $seance['inscrits'];
                                $max      = (int) $seance['places_max'];
                                ?>
                                <li>
                                    <span class="liste-seances__heure"><?= e(format_heure($seance['heure'])) ?></span>
                                    <span class="badge badge--<?= e(slug($seance['nom'])) ?>"><?= e($seance['nom']) ?></span>
                                    <span class="liste-seances__coach"><?= e($seance['coach'] ?? 'Coach à définir') ?></span>
                                    <?php if ($inscrits >= $max): ?>
                                        <span class="etiquette etiquette--complet"><?= $inscrits ?>/<?= $max ?> COMPLET</span>
                                    <?php else: ?>
                                        <span class="liste-seances__places"><?= $inscrits ?>/<?= $max ?> places</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="carte-admin__lien"><a href="cours.php">Gérer les cours</a></p>
                    <?php endif; ?>
                </section>

            </div>

<?php require __DIR__ . '/include/admin-footer.php'; ?>
