<?php
declare(strict_types=1);

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';
require_once __DIR__ . '/include/gestion-cours.php';

exiger_admin();   // renvoie vers connexion.php si ce n'est pas un administrateur

// ---------- Période affichée dans le tableau (liste fermée : rien du visiteur n'entre dans le SQL) ----------
$periodes = [
    'avenir' => ['À venir', 'WHERE TIMESTAMP(c.date_cours, c.heure) >= NOW()', 'ORDER BY c.date_cours, c.heure'],
    'passes' => ['Passés',  'WHERE TIMESTAMP(c.date_cours, c.heure) < NOW()',  'ORDER BY c.date_cours DESC, c.heure DESC'],
    'tous'   => ['Tous',    '',                                                 'ORDER BY c.date_cours, c.heure'],
];
$periode   = array_key_exists($_GET['periode'] ?? '', $periodes) ? $_GET['periode'] : 'avenir';
$url_liste = 'cours.php?periode=' . $periode;

$erreurs        = [];      // erreurs de validation, par champ
$saisie         = null;    // valeurs à remettre dans le formulaire
$modifier_id    = null;    // identifiant du cours en cours de modification
$inscrits_modif = 0;
$cours          = [];
$coachs         = [];
$erreur_bdd     = null;

try {
    $pdo = connexion_bdd();

    // ---------- Formulaires (POST) ----------
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_valide($_POST['jeton'] ?? null)) {
            definir_flash('erreur', 'Ta session a expiré. Recharge la page et réessaie.');
            rediriger($url_liste);
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'supprimer') {
            [$ok, $message] = supprimer_cours($pdo, (int) ($_POST['cours_id'] ?? 0), ($_POST['confirmer'] ?? '') === '1');
            definir_flash($ok ? 'succes' : 'erreur', $message);
            rediriger($url_liste);
        }

        if ($action === 'creer' || $action === 'modifier') {
            $id = $action === 'modifier' ? (int) ($_POST['cours_id'] ?? 0) : null;

            if ($id !== null && !cours_existe($pdo, $id)) {
                definir_flash('erreur', "Ce cours n'existe pas.");
                rediriger($url_liste);
            }

            [$erreurs, $donnees] = valider_saisie_cours($pdo, $_POST, $id);

            if ($erreurs === []) {
                if ($id === null) {
                    creer_cours($pdo, $donnees);
                    definir_flash('succes', 'Cours programmé : ' . $donnees['nom'] . ' le ' . format_date_fr($donnees['date_cours']) . ' à ' . $donnees['heure'] . '.');
                } else {
                    modifier_cours($pdo, $id, $donnees);
                    definir_flash('succes', 'Cours modifié.');
                }
                rediriger($url_liste);
            }

            // Erreurs : on réaffiche le formulaire avec ce qui a été saisi
            $saisie      = $_POST;
            $modifier_id = $id;
            http_response_code(422);
        } elseif ($action !== '') {
            definir_flash('erreur', 'Action inconnue.');
            rediriger($url_liste);
        }
    }

    // ---------- Mode modification : ?modifier=12 ----------
    if ($saisie === null && isset($_GET['modifier'])) {
        $requete = $pdo->prepare(
            'SELECT c.id, c.nom, c.coach_id, c.date_cours, c.heure, c.places_max, COUNT(r.id) AS inscrits
               FROM cours c LEFT JOIN reservation r ON r.cours_id = c.id
              WHERE c.id = :id
              GROUP BY c.id, c.nom, c.coach_id, c.date_cours, c.heure, c.places_max'
        );
        $requete->execute([':id' => (int) $_GET['modifier']]);
        $a_modifier = $requete->fetch();

        if ($a_modifier === false) {
            definir_flash('erreur', "Ce cours n'existe pas.");
            rediriger($url_liste);
        }
        $modifier_id = (int) $a_modifier['id'];
        $saisie = [
            'nom'         => $a_modifier['nom'],
            'coach_id'    => (string) ($a_modifier['coach_id'] ?? ''),
            'date_cours'  => $a_modifier['date_cours'],
            'heure_cours' => substr($a_modifier['heure'], 0, 5),
            'places_max'  => (string) $a_modifier['places_max'],
        ];
    }

    if ($modifier_id !== null) {
        $requete = $pdo->prepare('SELECT COUNT(*) FROM reservation WHERE cours_id = :id');
        $requete->execute([':id' => $modifier_id]);
        $inscrits_modif = (int) $requete->fetchColumn();
    }

    // ---------- Données de la page ----------
    $coachs = $pdo->query('SELECT id, nom FROM coach ORDER BY nom')->fetchAll();

    [, $condition, $ordre] = $periodes[$periode];
    $cours = $pdo->query(
        'SELECT c.id, c.nom, c.date_cours, c.heure, c.places_max, ch.nom AS coach, COUNT(r.id) AS inscrits
           FROM cours c
           LEFT JOIN coach ch      ON ch.id = c.coach_id
           LEFT JOIN reservation r ON r.cours_id = c.id ' . $condition . '
          GROUP BY c.id, c.nom, c.date_cours, c.heure, c.places_max, ch.nom ' . $ordre
    )->fetchAll();
} catch (Throwable $erreur) {
    error_log('FITZONE cours : ' . $erreur->getMessage());
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        definir_flash('erreur', 'Une erreur est survenue. Réessaie dans quelques instants.');
        rediriger($url_liste);
    }
    $erreur_bdd = 'Les cours ne sont pas disponibles pour le moment.';
}

// Valeurs par défaut du formulaire de création
$saisie ??= [
    'nom'         => 'Yoga',
    'coach_id'    => '',
    'date_cours'  => (new DateTimeImmutable('tomorrow'))->format('Y-m-d'),
    'heure_cours' => '18:00',
    'places_max'  => '15',
];
$valeur = static fn (string $cle): string => (string) ($saisie[$cle] ?? '');
$erreur = static fn (string $cle): ?string => $erreurs[$cle] ?? null;

$flash = lire_flash();

$titre_page  = 'Cours';
$page_active = 'cours';
$css_page    = ['cours.css'];
$js_page     = ['cours.js'];

require __DIR__ . '/include/admin-header.php';
?>

            <h1>Cours</h1>

            <?php if ($flash !== null): ?>
                <p class="alerte alerte--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>"><?= e($flash['texte']) ?></p>
            <?php endif; ?>
            <?php if ($erreur_bdd !== null): ?>
                <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
            <?php endif; ?>
            <?php if ($erreurs !== []): ?>
                <p class="alerte" role="alert">Le formulaire contient <?= count($erreurs) ?> erreur<?= count($erreurs) > 1 ? 's' : '' ?> : corrige les champs signalés.</p>
            <?php endif; ?>

            <!-- Formulaire : programmer / modifier -->
            <section class="carte-admin" aria-labelledby="titre-formulaire">
                <h2 id="titre-formulaire"><?= $modifier_id !== null ? 'Modifier un cours' : 'Programmer un cours' ?></h2>

                <form method="post" action="<?= e($url_liste) ?>" class="formulaire-cours">
                    <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                    <input type="hidden" name="action" value="<?= $modifier_id !== null ? 'modifier' : 'creer' ?>">
                    <?php if ($modifier_id !== null): ?>
                        <input type="hidden" name="cours_id" value="<?= $modifier_id ?>">
                    <?php endif; ?>

                    <div class="champ<?= $erreur('nom') ? ' champ--erreur' : '' ?>">
                        <label for="nom">Cours</label>
                        <select id="nom" name="nom" required<?= $erreur('nom') ? ' aria-invalid="true" aria-describedby="err-nom"' : '' ?>>
                            <?php foreach (TYPES_COURS as $type): ?>
                                <option value="<?= e($type) ?>"<?= $valeur('nom') === $type ? ' selected' : '' ?>><?= e($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($erreur('nom')): ?><p class="champ__erreur" id="err-nom"><?= e($erreur('nom')) ?></p><?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('coach_id') ? ' champ--erreur' : '' ?>">
                        <label for="coach_id">Coach</label>
                        <select id="coach_id" name="coach_id"<?= $erreur('coach_id') ? ' aria-invalid="true" aria-describedby="err-coach"' : '' ?>>
                            <option value="">À définir</option>
                            <?php foreach ($coachs as $coach): ?>
                                <option value="<?= (int) $coach['id'] ?>"<?= $valeur('coach_id') === (string) $coach['id'] ? ' selected' : '' ?>><?= e($coach['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($erreur('coach_id')): ?><p class="champ__erreur" id="err-coach"><?= e($erreur('coach_id')) ?></p><?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('date_cours') ? ' champ--erreur' : '' ?>">
                        <label for="date_cours">Date</label>
                        <input type="date" id="date_cours" name="date_cours" value="<?= e($valeur('date_cours')) ?>" required<?= $erreur('date_cours') ? ' aria-invalid="true" aria-describedby="err-date"' : '' ?>>
                        <?php if ($erreur('date_cours')): ?><p class="champ__erreur" id="err-date"><?= e($erreur('date_cours')) ?></p><?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('heure_cours') ? ' champ--erreur' : '' ?>">
                        <label for="heure_cours">Heure</label>
                        <input type="time" id="heure_cours" name="heure_cours" value="<?= e($valeur('heure_cours')) ?>" required<?= $erreur('heure_cours') ? ' aria-invalid="true" aria-describedby="err-heure"' : '' ?>>
                        <?php if ($erreur('heure_cours')): ?><p class="champ__erreur" id="err-heure"><?= e($erreur('heure_cours')) ?></p><?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('places_max') ? ' champ--erreur' : '' ?>">
                        <label for="places_max">Places max</label>
                        <input type="number" id="places_max" name="places_max" min="1" max="<?= PLACES_MAX_AUTORISEES ?>" value="<?= e($valeur('places_max')) ?>" required<?= $erreur('places_max') ? ' aria-invalid="true" aria-describedby="err-places"' : '' ?>>
                        <?php if ($erreur('places_max')): ?><p class="champ__erreur" id="err-places"><?= e($erreur('places_max')) ?></p><?php endif; ?>
                        <?php if ($modifier_id !== null && !$erreur('places_max')): ?>
                            <p class="champ__aide"><?= $inscrits_modif ?> réservation<?= $inscrits_modif > 1 ? 's' : '' ?> déjà enregistrée<?= $inscrits_modif > 1 ? 's' : '' ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="formulaire-cours__actions">
                        <button type="submit" class="btn btn--primary"><?= $modifier_id !== null ? 'Enregistrer' : '+ Programmer' ?></button>
                        <?php if ($modifier_id !== null): ?>
                            <a class="lien-annuler" href="<?= e($url_liste) ?>">Annuler la modification</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <!-- Tableau des cours -->
            <section class="carte-admin" aria-labelledby="titre-liste">
                <h2 id="titre-liste">Liste des cours</h2>

                <div class="outils-liste">
                    <div class="filtres" role="group" aria-label="Période">
                        <?php foreach ($periodes as $cle => [$libelle]): ?>
                            <a class="filtre<?= $cle === $periode ? ' is-active' : '' ?>" href="cours.php?periode=<?= e($cle) ?>"<?= $cle === $periode ? ' aria-current="true"' : '' ?>><?= e($libelle) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <div class="recherche">
                        <label for="recherche-cours" class="sr-only">Rechercher dans la liste</label>
                        <input type="search" id="recherche-cours" placeholder="Rechercher (cours, coach, date)">
                    </div>
                </div>
                <p class="filtres__compteur" id="compteur-cours" aria-live="polite"><?= count($cours) ?> cours</p>

                <?php if ($cours === []): ?>
                    <p class="liste-vide">Aucun cours dans cette période.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="table-admin">
                            <thead>
                                <tr>
                                    <th scope="col">Cours</th>
                                    <th scope="col">Coach</th>
                                    <th scope="col">Date</th>
                                    <th scope="col">Heure</th>
                                    <th scope="col">Places</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cours as $c): ?>
                                    <?php
                                    $inscrits   = (int) $c['inscrits'];
                                    $max        = (int) $c['places_max'];
                                    $date_texte = format_date_fr($c['date_cours']) . '/' . substr($c['date_cours'], 0, 4);
                                    $confirmation = 'Supprimer le cours ' . $c['nom'] . ' du ' . $date_texte . ' à ' . format_heure($c['heure']) . ' ?'
                                        . ($inscrits > 0 ? ' Ses ' . $inscrits . ' réservation(s) seront aussi supprimées.' : '');
                                    ?>
                                    <tr<?= $modifier_id === (int) $c['id'] ? ' class="en-modification"' : '' ?>>
                                        <td><?= e($c['nom']) ?></td>
                                        <td><?= e($c['coach'] ?? 'À définir') ?></td>
                                        <td><?= e($date_texte) ?></td>
                                        <td><?= e(format_heure($c['heure'])) ?></td>
                                        <td>
                                            <?php if ($inscrits >= $max): ?>
                                                <span class="etiquette etiquette--complet"><?= $inscrits ?>/<?= $max ?> COMPLET</span>
                                            <?php else: ?>
                                                <?= $inscrits ?>/<?= $max ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><div class="actions">
                                            <a class="btn-petit" href="cours.php?periode=<?= e($periode) ?>&amp;modifier=<?= (int) $c['id'] ?>#titre-formulaire"
                                               aria-label="Modifier le cours <?= e($c['nom']) ?> du <?= e($date_texte) ?>">Modifier</a>
                                            <form method="post" action="<?= e($url_liste) ?>" class="form-supprimer" data-confirmation="<?= e($confirmation) ?>">
                                                <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                                                <input type="hidden" name="action" value="supprimer">
                                                <input type="hidden" name="cours_id" value="<?= (int) $c['id'] ?>">
                                                <input type="hidden" name="confirmer" value="0">
                                                <button type="submit" class="btn-petit btn-petit--danger"
                                                        aria-label="Supprimer le cours <?= e($c['nom']) ?> du <?= e($date_texte) ?>">Supprimer</button>
                                            </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="liste-vide" id="aucun-resultat" hidden>Aucun cours ne correspond à cette recherche.</p>
                <?php endif; ?>
            </section>

<?php require __DIR__ . '/include/admin-footer.php'; ?>
