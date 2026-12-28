<?php
declare(strict_types=1);

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';

const NB_COURS_ACCUEIL    = 8;               // séances affichées dans « Prochains cours »

$offres = $coachs = $cours = [];
$erreur_bdd = null;

try {
    $pdo = connexion_bdd();

    // 1) Formules d'abonnement
    $offres = $pdo
        ->query('SELECT id, nom, duree_jours, prix FROM type_abonnement ORDER BY duree_jours')
        ->fetchAll();

    // 2) Coachs
    $coachs = $pdo
        ->query('SELECT id, nom, specialite, photo_url FROM coach ORDER BY id')
        ->fetchAll();

    // 3) Prochaines séances : jointure avec le coach + nombre de réservations
    $requete = $pdo->prepare(
        'SELECT c.id, c.nom, c.date_cours, c.heure, c.places_max,
                ch.nom AS coach, COUNT(r.id) AS inscrits
           FROM cours c
           LEFT JOIN coach ch       ON ch.id = c.coach_id
           LEFT JOIN reservation r  ON r.cours_id = c.id
          WHERE c.date_cours >= CURDATE()
          GROUP BY c.id, c.nom, c.date_cours, c.heure, c.places_max, ch.nom
          ORDER BY c.date_cours, c.heure
          LIMIT :limite'
    );
    $requete->bindValue(':limite', NB_COURS_ACCUEIL, PDO::PARAM_INT);
    $requete->execute();
    $cours = $requete->fetchAll();
} catch (Throwable $erreur) {
    // Le détail technique va dans le journal du serveur, pas à l'écran.
    error_log('FITZONE accueil : ' . $erreur->getMessage());
    $erreur_bdd = 'Les informations ne sont pas disponibles pour le moment. Réessaie dans quelques instants.';
}

// Types de cours présents dans la liste (pour les boutons de filtre)
$types_cours = array_values(array_unique(array_column($cours, 'nom')));

$image_hero = chemin_image('images/salle-sport.jpg');
$hero_style = $image_hero !== 'images/placeholder.svg'
    ? ' style="background-image: var(--hero-voile), url(\'' . e($image_hero) . '\');"'
    : '';
$titre_page  = 'Accueil';
$page_active = 'accueil';
$css_page    = ['accueil.css'];
$js_page     = ['accueil.js'];

require __DIR__ . '/include/header.php';
?>

    <main id="contenu">

        <!-- Bannière -->
        <section class="hero-accueil"<?= $hero_style ?>>
            <h1>Transforme ton corps</h1>
            <p>Musculation, yoga, cardio : des cours pour tous les niveaux</p>
            <a class="btn btn--primary" href="planning.php">Voir le planning</a>
        </section>

        <?php if ($erreur_bdd !== null): ?>
            <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
        <?php endif; ?>

        <!-- Abonnements -->
        <section class="section-contenu section-contenu--gris" id="offres" aria-labelledby="titre-offres">
            <h2 id="titre-offres">Nos abonnements</h2>
            <p class="section-contenu__intro">Choisis la formule qui correspond à tes objectifs</p>

            <div class="plans">
                <?php foreach ($offres as $offre): ?>
                    <?php $mise_en_avant = $offre['nom'] === OFFRE_MISE_EN_AVANT; ?>
                    <article class="plan<?= $mise_en_avant ? ' plan--featured' : '' ?>">
                        <h3>Abonnement <?= e($offre['nom']) ?></h3>
                        <p class="plan__prix"><?= e(format_prix($offre['prix'])) ?></p>
                        <p class="plan__duree"><?= (int) $offre['duree_jours'] ?> jours</p>
                        <?php if ((int) $offre['duree_jours'] > 30): ?>
                            <p class="plan__detail">soit <?= e(prix_par_mois($offre['prix'], (int) $offre['duree_jours'])) ?></p>
                        <?php endif; ?>
                        <a class="btn <?= $mise_en_avant ? 'btn--primary' : 'btn--dark' ?>"
                           href="connexion.php?formule=<?= (int) $offre['id'] ?>">Choisir cette formule</a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Coachs -->
        <section class="section-contenu" id="coachs" aria-labelledby="titre-coachs">
            <h2 id="titre-coachs">Nos coachs</h2>
            <p class="section-contenu__intro">Des professionnels passionnés pour t'aider à atteindre tes objectifs</p>

            <ul class="coachs">
                <?php foreach ($coachs as $coach): ?>
                    <li class="coach">
                        <img src="<?= e(chemin_image($coach['photo_url'])) ?>"
                             alt="Portrait de <?= e($coach['nom']) ?>" width="360" height="480" loading="lazy">
                        <p class="coach__nom"><?= e($coach['nom']) ?></p>
                        <span class="badge badge--<?= e(slug((string) $coach['specialite'])) ?>"><?= e($coach['specialite']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <!-- Prochains cours (filtrables en JavaScript) -->
        <section class="section-contenu section-contenu--gris" id="cours" aria-labelledby="titre-cours">
            <h2 id="titre-cours">Prochains cours</h2>

            <?php if ($cours === []): ?>
                <p class="section-contenu__intro">Aucun cours n'est programmé pour le moment.</p>
            <?php else: ?>
                <div class="filtres" role="group" aria-label="Filtrer par type de cours">
                    <button type="button" class="filtre is-active" data-filtre="tous" aria-pressed="true">Tous</button>
                    <?php foreach ($types_cours as $type): ?>
                        <button type="button" class="filtre" data-filtre="<?= e(slug($type)) ?>" aria-pressed="false"><?= e($type) ?></button>
                    <?php endforeach; ?>
                </div>
                <p class="filtres__compteur" id="compteur-cours" aria-live="polite"><?= count($cours) ?> séances</p>

                <div class="table-scroll">
                    <table class="table-cours">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Heure</th>
                                <th scope="col">Cours</th>
                                <th scope="col">Coach</th>
                                <th scope="col">Places</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cours as $c): ?>
                                <?php $complet = (int) $c['inscrits'] >= (int) $c['places_max']; ?>
                                <tr data-cours="<?= e(slug($c['nom'])) ?>">
                                    <td><?= e(format_date_fr($c['date_cours'])) ?></td>
                                    <td><?= e(format_heure($c['heure'])) ?></td>
                                    <td><?= e($c['nom']) ?></td>
                                    <td><?= e($c['coach'] ?? 'À définir') ?></td>
                                    <td>
                                        <?= (int) $c['inscrits'] ?> / <?= (int) $c['places_max'] ?>
                                        <?php if ($complet): ?><span class="etiquette etiquette--complet">Complet</span><?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="section-contenu__intro"><a href="planning.php">Voir tout le planning</a></p>
            <?php endif; ?>
        </section>

    </main>

<?php require __DIR__ . '/include/footer.php'; ?>
