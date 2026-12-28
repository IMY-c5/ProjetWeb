<?php
declare(strict_types=1);

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';
require_once __DIR__ . '/include/reservations.php';

demarrer_session();   // avant tout affichage : on peut avoir à rediriger

// ---------- Semaine affichée : ?semaine=2026-12-07 (n'importe quel jour de la semaine) ----------
$aujourdhui = new DateTimeImmutable('today');
$lundi      = lundi_de(date_valide($_GET['semaine'] ?? '') ?? $aujourdhui);
$dimanche   = $lundi->modify('+6 days');
$cle_semaine = $lundi->format('Y-m-d');

// ---------- Traitement des formulaires (réserver / annuler) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_valide($_POST['jeton'] ?? null)) {
            definir_flash('erreur', 'Ta session a expiré. Recharge la page et réessaie.');
        } elseif (membre_connecte_id() === null) {
            definir_flash('erreur', 'Connecte-toi avec un compte membre pour réserver.');
        } else {
            $pdo    = connexion_bdd();
            $membre = membre_connecte_id();

            [$ok, $message] = match ($_POST['action'] ?? '') {
                'reserver' => reserver_cours($pdo, $membre, (int) ($_POST['cours_id'] ?? 0)),
                'annuler'  => annuler_reservation($pdo, $membre, (int) ($_POST['reservation_id'] ?? 0)),
                default    => [false, 'Action inconnue.'],
            };
            definir_flash($ok ? 'succes' : 'erreur', $message);
        }
    } catch (Throwable $erreur) {
        error_log('FITZONE planning (POST) : ' . $erreur->getMessage());
        definir_flash('erreur', 'Une erreur est survenue. Réessaie dans quelques instants.');
    }

    // Post/Redirect/Get : un rechargement de la page ne renvoie pas le formulaire
    header('Location: planning.php?semaine=' . $cle_semaine);
    exit;
}

// ---------- Lecture des données ----------
$flash      = lire_flash();
$membre_id  = membre_connecte_id();
$cours      = [];
$mes_resas  = [];
$erreur_bdd = null;

try {
    $pdo = connexion_bdd();

    // Cours de la semaine + coach + places prises + "est-ce que moi je suis inscrit ?"
    $requete = $pdo->prepare(
        'SELECT c.id, c.nom, c.date_cours, c.heure, c.places_max,
                ch.nom AS coach,
                COUNT(r.id) AS inscrits,
                MAX(r.membre_id = :membre) AS deja_reserve,
                (TIMESTAMP(c.date_cours, c.heure) <= NOW()) AS passe
           FROM cours c
           LEFT JOIN coach ch      ON ch.id = c.coach_id
           LEFT JOIN reservation r ON r.cours_id = c.id
          WHERE c.date_cours BETWEEN :debut AND :fin
          GROUP BY c.id, c.nom, c.date_cours, c.heure, c.places_max, ch.nom
          ORDER BY c.date_cours, c.heure'
    );
    $requete->execute([
        ':membre' => $membre_id ?? 0,
        ':debut'  => $lundi->format('Y-m-d'),
        ':fin'    => $dimanche->format('Y-m-d'),
    ]);
    $cours = $requete->fetchAll();

    // Mes réservations à venir
    if ($membre_id !== null) {
        $requete = $pdo->prepare(
            'SELECT r.id, c.nom, c.date_cours, c.heure, ch.nom AS coach
               FROM reservation r
               JOIN cours c            ON c.id = r.cours_id
               LEFT JOIN coach ch      ON ch.id = c.coach_id
              WHERE r.membre_id = :membre
                AND TIMESTAMP(c.date_cours, c.heure) > NOW()
              ORDER BY c.date_cours, c.heure'
        );
        $requete->execute([':membre' => $membre_id]);
        $mes_resas = $requete->fetchAll();
    }
} catch (Throwable $erreur) {
    error_log('FITZONE planning : ' . $erreur->getMessage());
    $erreur_bdd = 'Le planning n\'est pas disponible pour le moment. Réessaie dans quelques instants.';
}

// Regroupement par jour : $jours['2026-12-08'] = [cours, cours, ...]
$jours = [];
foreach ($cours as $c) {
    $jours[$c['date_cours']][] = $c;
}
$types_cours = array_values(array_unique(array_column($cours, 'nom')));

$url_precedente = 'planning.php?semaine=' . $lundi->modify('-7 days')->format('Y-m-d');
$url_suivante   = 'planning.php?semaine=' . $lundi->modify('+7 days')->format('Y-m-d');
$action_formulaire = 'planning.php?semaine=' . $cle_semaine;

$titre_page  = 'Planning';
$page_active = 'planning';
$css_page    = ['planning.css'];
$js_page     = ['planning.js'];

require __DIR__ . '/include/header.php';
?>

    <main id="contenu">

        <div class="planning-entete">
            <h1>Planning des cours</h1>
            <p class="planning-entete__semaine">Semaine du <?= e($lundi->format('d/m')) ?> au <?= e($dimanche->format('d/m/Y')) ?></p>

            <nav class="navsemaine" aria-label="Changer de semaine">
                <a href="<?= e($url_precedente) ?>">&laquo; Semaine précédente</a>
                <a href="planning.php">Cette semaine</a>
                <a href="<?= e($url_suivante) ?>">Semaine suivante &raquo;</a>
            </nav>
        </div>

        <?php if ($flash !== null): ?>
            <p class="alerte alerte--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>"><?= e($flash['texte']) ?></p>
        <?php endif; ?>
        <?php if ($erreur_bdd !== null): ?>
            <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
        <?php endif; ?>

        <?php if (est_connecte() && $membre_id === null): ?>
            <p class="alerte alerte--info" role="status">Tu es connecté avec un compte administrateur : seuls les comptes membres peuvent réserver.</p>
        <?php endif; ?>

        <section class="planning-corps" aria-label="Cours de la semaine">

            <?php if ($cours !== []): ?>
                <div class="planning-outils">
                    <div class="filtres" role="group" aria-label="Filtrer par type de cours">
                        <button type="button" class="filtre is-active" data-filtre="tous" aria-pressed="true">Tous</button>
                        <?php foreach ($types_cours as $type): ?>
                            <button type="button" class="filtre" data-filtre="<?= e(slug($type)) ?>" aria-pressed="false"><?= e($type) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <label class="case">
                        <input type="checkbox" id="masquer-complets"> Masquer les cours complets
                    </label>
                </div>
                <p class="filtres__compteur" id="compteur-planning" aria-live="polite"><?= count($cours) ?> séance<?= count($cours) > 1 ? 's' : '' ?></p>
            <?php endif; ?>

            <?php foreach ($jours as $date => $cours_du_jour): ?>
                <section class="jour" aria-labelledby="jour-<?= e($date) ?>">
                    <h2 class="jour__titre" id="jour-<?= e($date) ?>"><?= e(format_date_fr($date)) ?></h2>

                    <div class="cartes">
                        <?php foreach ($cours_du_jour as $c): ?>
                            <?php
                            $inscrits = (int) $c['inscrits'];
                            $max      = (int) $c['places_max'];
                            $complet  = $inscrits >= $max;
                            $taux     = (int) min(100, round($inscrits / $max * 100));

                            if ((int) $c['passe'] === 1)        { $etat = 'passe'; }
                            elseif ((int) $c['deja_reserve'])   { $etat = 'reserve'; }
                            elseif ($complet)                   { $etat = 'complet'; }
                            elseif (!est_connecte())            { $etat = 'visiteur'; }
                            elseif ($membre_id === null)        { $etat = 'admin'; }
                            else                                { $etat = 'libre'; }
                            ?>
                            <article class="carte-cours carte-cours--<?= e(slug($c['nom'])) ?>"
                                     data-cours="<?= e(slug($c['nom'])) ?>"
                                     data-complet="<?= $complet ? '1' : '0' ?>">
                                <p class="carte-cours__heure"><?= e(format_heure($c['heure'])) ?></p>
                                <h3><?= e($c['nom']) ?></h3>
                                <p class="carte-cours__coach">Coach <?= e($c['coach'] ?? 'à définir') ?></p>

                                <p class="carte-cours__places"><?= $inscrits ?> / <?= $max ?> places</p>
                                <div class="jauge" role="img" aria-label="<?= $inscrits ?> places réservées sur <?= $max ?>">
                                    <span class="<?= $complet ? 'jauge--pleine' : '' ?>" style="width: <?= $taux ?>%"></span>
                                </div>

                                <?php if ($etat === 'libre'): ?>
                                    <form method="post" action="<?= e($action_formulaire) ?>">
                                        <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                                        <input type="hidden" name="action" value="reserver">
                                        <input type="hidden" name="cours_id" value="<?= (int) $c['id'] ?>">
                                        <button type="submit" class="btn btn--primary">Réserver</button>
                                    </form>
                                <?php elseif ($etat === 'reserve'): ?>
                                    <p class="etat etat--ok">Réservé</p>
                                <?php elseif ($etat === 'complet'): ?>
                                    <p class="etat etat--complet">Complet</p>
                                <?php elseif ($etat === 'passe'): ?>
                                    <p class="etat">Cours terminé</p>
                                <?php elseif ($etat === 'visiteur'): ?>
                                    <a class="btn btn--dark" href="connexion.php">Se connecter pour réserver</a>
                                <?php else: ?>
                                    <p class="etat">Réservé aux membres</p>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>

            <p class="planning-vide" id="aucun-resultat"<?= $cours !== [] ? ' hidden' : '' ?>>
                <?= $cours === [] ? 'Aucun cours cette semaine.' : 'Aucun cours ne correspond à ce filtre.' ?>
            </p>
        </section>

        <!-- Mes réservations -->
        <section class="mes-resas" aria-labelledby="titre-resas">
            <h2 id="titre-resas">Mes réservations</h2>

            <?php if ($membre_id === null): ?>
                <p class="mes-resas__vide">
                    <?= est_connecte() ? 'Les comptes administrateurs n\'ont pas de réservations.' : 'Connecte-toi pour voir et gérer tes réservations.' ?>
                    <?php if (!est_connecte()): ?><a href="connexion.php">Se connecter</a><?php endif; ?>
                </p>
            <?php elseif ($mes_resas === []): ?>
                <p class="mes-resas__vide">Tu n'as aucune réservation à venir.</p>
            <?php else: ?>
                <ul class="liste-resas">
                    <?php foreach ($mes_resas as $r): ?>
                        <li>
                            <span class="liste-resas__texte">
                                <strong><?= e($r['nom']) ?></strong>
                                &middot; <?= e(format_date_fr($r['date_cours'])) ?> à <?= e(format_heure($r['heure'])) ?>
                                &middot; Coach <?= e($r['coach'] ?? 'à définir') ?>
                            </span>
                            <form method="post" action="<?= e($action_formulaire) ?>" class="form-annuler">
                                <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                                <input type="hidden" name="action" value="annuler">
                                <input type="hidden" name="reservation_id" value="<?= (int) $r['id'] ?>">
                                <button type="submit" class="btn-annuler">Annuler</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

    </main>

<?php require __DIR__ . '/include/footer.php'; ?>
