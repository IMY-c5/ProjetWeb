<?php
declare(strict_types=1);

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';


$points_forts = [
    'Mensuel' => [
        'Accès à la salle 7j/7',
        'Cours collectifs inclus (yoga, cardio)',
        'Bilan fitness initial',
        'Sans engagement sur le long terme',
    ],
    'Trimestriel' => [
        'Tous les avantages Mensuel',
        '1 séance de coaching personnalisé / mois',
        'Accès à tous les clubs FITZONE',
        '1 invitation offerte par mois',
    ],
    'Annuel' => [
        'Tous les avantages Trimestriel',
        'Coaching personnalisé illimité',
        'T-shirt et gourde FITZONE offerts',
        "Suspension d'abonnement jusqu'à 30 jours",
        'Meilleur tarif au mois',
    ],
];

// Tableau comparatif : true = inclus, false = non inclus, texte = précision
$comparatif = [
    ['Accès à la salle 7j/7',                  ['Mensuel' => true,  'Trimestriel' => true,              'Annuel' => true]],
    ['Cours collectifs (yoga, cardio, muscu)', ['Mensuel' => true,  'Trimestriel' => true,              'Annuel' => true]],
    ['Bilan fitness initial',                  ['Mensuel' => true,  'Trimestriel' => true,              'Annuel' => true]],
    ['Coaching personnalisé',                  ['Mensuel' => false, 'Trimestriel' => '1 séance / mois', 'Annuel' => 'Illimité']],
    ['Invitation offerte',                     ['Mensuel' => false, 'Trimestriel' => '1 par mois',      'Annuel' => '1 par mois']],
    ["Suspension d'abonnement",                ['Mensuel' => false, 'Trimestriel' => false,             'Annuel' => "Jusqu'à 30 jours"]],
    ['T-shirt et gourde FITZONE',              ['Mensuel' => false, 'Trimestriel' => false,             'Annuel' => true]],
];

$faq = [
    ["Comment puis-je m'inscrire ?",
     "Vous pouvez choisir votre abonnement en ligne et finaliser votre inscription directement à l'accueil de la salle FITZONE."],
    ["Puis-je annuler ou suspendre mon abonnement ?",
     "Oui, il est possible de suspendre votre abonnement jusqu'à 30 jours sur justificatif (voyage ou raison médicale)."],
    ["Les cours collectifs sont-ils inclus dans tous les abonnements ?",
     "Oui, tous nos abonnements donnent un accès illimité à nos cours de yoga, cardio et musculation."],
];

$offres = [];
$erreur_bdd = null;

try {
    $offres = connexion_bdd()
        ->query('SELECT id, nom, duree_jours, prix FROM type_abonnement ORDER BY duree_jours')
        ->fetchAll();
} catch (Throwable $erreur) {
    error_log('FITZONE tarifs : ' . $erreur->getMessage());
    $erreur_bdd = 'Les tarifs ne sont pas disponibles pour le moment. Réessaie dans quelques instants.';
}

$reference = $offres[0] ?? null;   // formule la plus courte : sert à calculer l'économie

$titre_page  = 'Tarifs';
$page_active = 'tarifs';
$css_page    = ['plans.css', 'tarifs.css'];
$js_page     = ['tarifs.js'];

require __DIR__ . '/include/header.php';
?>

    <main id="contenu">

        <div class="tarifs-titre">
            <h1>Nos tarifs</h1>
            <p class="bloc__intro">Trouvez la formule idéale pour atteindre vos objectifs</p>
        </div>

        <?php if ($erreur_bdd !== null): ?>
            <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
        <?php endif; ?>

        <!-- Cartes des formules -->
        <section class="bloc bloc--gris" aria-labelledby="titre-formules">
            <h2 class="sr-only" id="titre-formules">Les formules d'abonnement</h2>

            <?php if ($offres !== []): ?>
                <div class="bascule" role="group" aria-label="Affichage des prix">
                    <button type="button" class="is-active" data-affichage="total" aria-pressed="true">Prix total</button>
                    <button type="button" data-affichage="mois" aria-pressed="false">Par mois</button>
                </div>
            <?php endif; ?>

            <div class="plans">
                <?php foreach ($offres as $offre): ?>
                    <?php
                    $duree        = (int) $offre['duree_jours'];
                    $mise_en_avant = $offre['nom'] === OFFRE_MISE_EN_AVANT;
                    $economie     = $reference !== null ? economie_vs_reference($offre, $reference) : 0.0;
                    ?>
                    <article class="plan<?= $mise_en_avant ? ' plan--featured' : '' ?>">
                        <?php if ($mise_en_avant): ?><span class="plan__etiquette">Le plus choisi</span><?php endif; ?>

                        <h3><?= e($offre['nom']) ?></h3>
                        <p class="plan__prix"
                           data-total="<?= e(format_prix($offre['prix'])) ?>"
                           data-mois="<?= e(format_prix((float) $offre['prix'] / max($duree / 30, 1))) ?>"><?= e(format_prix($offre['prix'])) ?></p>
                        <p class="plan__duree"
                           data-total="pour <?= $duree ?> jours"
                           data-mois="par mois"><?= 'pour ' . $duree . ' jours' ?></p>
                        <?php if ($economie >= 1): ?>
                            <p class="plan__economie">Économisez <?= e(format_prix(round($economie))) ?></p>
                        <?php endif; ?>

                        <ul class="plan__avantages">
                            <?php foreach ($points_forts[$offre['nom']] ?? [] as $avantage): ?>
                                <li><?= e($avantage) ?></li>
                            <?php endforeach; ?>
                        </ul>

                        <a class="btn <?= $mise_en_avant ? 'btn--primary' : 'btn--dark' ?>"
                           href="connexion.php?formule=<?= (int) $offre['id'] ?>">Choisir cet abonnement</a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Tableau comparatif -->
        <?php if ($offres !== []): ?>
            <section class="bloc" aria-labelledby="titre-comparatif">
                <h2 id="titre-comparatif">Comparer les formules</h2>

                <div class="table-scroll">
                    <table class="table-comparatif">
                        <thead>
                            <tr>
                                <th scope="col">Avantages</th>
                                <?php foreach ($offres as $offre): ?>
                                    <th scope="col"<?= $offre['nom'] === OFFRE_MISE_EN_AVANT ? ' class="est-mis-en-avant"' : '' ?>><?= e($offre['nom']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($comparatif as [$libelle, $valeurs]): ?>
                                <tr>
                                    <th scope="row"><?= e($libelle) ?></th>
                                    <?php foreach ($offres as $offre): ?>
                                        <?php $valeur = $valeurs[$offre['nom']] ?? false; ?>
                                        <td>
                                            <?php if ($valeur === true): ?>
                                                <span class="oui"><span class="sr-only">Inclus</span></span>
                                            <?php elseif ($valeur === false): ?>
                                                <span class="non" aria-hidden="true">&mdash;</span><span class="sr-only">Non inclus</span>
                                            <?php else: ?>
                                                <?= e($valeur) ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <!-- Questions fréquentes -->
        <section class="bloc bloc--gris" aria-labelledby="titre-faq">
            <h2 id="titre-faq">Questions fréquentes</h2>
            <div class="faq">
                <?php foreach ($faq as [$question, $reponse]): ?>
                    <details>
                        <summary><?= e($question) ?></summary>
                        <p><?= e($reponse) ?></p>
                    </details>
                <?php endforeach; ?>
            </div>
        </section>

    </main>

<?php require __DIR__ . '/include/footer.php'; ?>
