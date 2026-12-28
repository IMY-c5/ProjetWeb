<?php
declare(strict_types=1);

/*
 * Abonnements (administration).
 *
 * Deux parties :
 *   1. le catalogue des formules vendues   -> table type_abonnement
 *   2. les abonnements souscrits           -> table abonnement
 *
 * Toutes les écritures passent par POST avec un jeton CSRF, puis une
 * redirection (motif Post/Redirect/Get) : recharger la page après un
 * enregistrement ne le rejoue pas une seconde fois.
 */

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';

exiger_admin();

// ---------- Filtre de la liste (liste fermée : rien du visiteur n'entre dans le SQL) ----------
$filtres = [
    'tous'    => ['Tous',    '1 = 1'],
    'actifs'  => ['Actifs',  "a.statut = 'actif' AND a.date_fin >= CURDATE()"],
    'expires' => ['Terminés', "a.statut <> 'actif' OR a.date_fin < CURDATE()"],
];
$filtre    = array_key_exists($_GET['filtre'] ?? '', $filtres) ? $_GET['filtre'] : 'tous';
$url_liste = 'abonnements.php?filtre=' . $filtre;

$erreurs     = [];     // erreurs de validation du formulaire de formule, par champ
$saisie      = null;   // valeurs à remettre dans le formulaire
$modifier_id = null;   // identifiant de la formule en cours de modification
$formules    = [];
$abonnements = [];
$erreur_bdd  = null;

try {
    $pdo = connexion_bdd();

    // Entretien : les abonnements dont la date de fin est passée basculent en 'expire'.
    $pdo->exec("UPDATE abonnement SET statut = 'expire' WHERE statut = 'actif' AND date_fin < CURDATE()");

    // ---------- Formulaires (POST) ----------
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_valide($_POST['jeton'] ?? null)) {
            definir_flash('erreur', 'Ta session a expiré. Recharge la page et réessaie.');
            rediriger($url_liste);
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'supprimer_type') {
            // La clé étrangère abonnement.type_id est en ON DELETE RESTRICT :
            // MySQL refuse de supprimer une formule déjà souscrite. On attrape
            // l'erreur 1451 pour l'expliquer au lieu d'afficher un message SQL.
            try {
                $requete = $pdo->prepare('DELETE FROM type_abonnement WHERE id = :id');
                $requete->execute([':id' => (int) ($_POST['id'] ?? 0)]);
                definir_flash(
                    $requete->rowCount() > 0 ? 'succes' : 'erreur',
                    $requete->rowCount() > 0 ? 'Formule supprimée.' : "Cette formule n'existe plus."
                );
            } catch (PDOException $erreur) {
                if ((int) ($erreur->errorInfo[1] ?? 0) === 1451) {
                    definir_flash('erreur', 'Cette formule a déjà été souscrite : elle ne peut pas être supprimée.');
                } else {
                    throw $erreur;
                }
            }
            rediriger($url_liste);
        }

        if ($action === 'renouveler') {
            // Le nouveau contrat démarre le lendemain de la fin du précédent,
            // ou aujourd'hui si celui-ci est déjà terminé : GREATEST choisit
            // la plus tardive des deux dates. La durée vient de la formule,
            // jamais du formulaire.
            $requete = $pdo->prepare(
                'INSERT INTO abonnement (membre_id, type_id, date_debut, date_fin)
                 SELECT a.membre_id,
                        a.type_id,
                        GREATEST(DATE_ADD(a.date_fin, INTERVAL 1 DAY), CURDATE()),
                        DATE_ADD(
                            GREATEST(DATE_ADD(a.date_fin, INTERVAL 1 DAY), CURDATE()),
                            INTERVAL t.duree_jours DAY
                        )
                   FROM abonnement a
                   JOIN type_abonnement t ON t.id = a.type_id
                  WHERE a.id = :id'
            );
            $requete->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            definir_flash(
                $requete->rowCount() > 0 ? 'succes' : 'erreur',
                $requete->rowCount() > 0 ? 'Abonnement renouvelé.' : "Cet abonnement n'existe plus."
            );
            rediriger($url_liste);
        }

        if ($action === 'resilier') {
            $requete = $pdo->prepare("UPDATE abonnement SET statut = 'resilie' WHERE id = :id AND statut = 'actif'");
            $requete->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            definir_flash(
                $requete->rowCount() > 0 ? 'succes' : 'erreur',
                $requete->rowCount() > 0 ? 'Abonnement résilié.' : "Cet abonnement n'était pas actif."
            );
            rediriger($url_liste);
        }

        if ($action === 'creer_type' || $action === 'modifier_type') {
            $id = $action === 'modifier_type' ? (int) ($_POST['id'] ?? 0) : null;

            $nom   = trim((string) ($_POST['nom'] ?? ''));
            $duree = trim((string) ($_POST['duree_jours'] ?? ''));
            // Un prix tapé à la française (« 24,90 ») doit être accepté.
            $prix_saisi = str_replace([' ', "\u{A0}", ','], ['', '', '.'], trim((string) ($_POST['prix'] ?? '')));

            if ($nom === '') {
                $erreurs['nom'] = 'Donne un nom à la formule.';
            } elseif (mb_strlen($nom) > 50) {
                $erreurs['nom'] = '50 caractères au maximum.';
            }

            if ($duree === '' || !ctype_digit($duree) || (int) $duree < 1 || (int) $duree > 730) {
                $erreurs['duree_jours'] = 'Une durée entre 1 et 730 jours.';
            }

            if ($prix_saisi === '' || !is_numeric($prix_saisi) || (float) $prix_saisi < 0 || (float) $prix_saisi > 9999) {
                $erreurs['prix'] = 'Un prix entre 0 et 9999 €.';
            }

            // Le nom est unique en base (contrainte UNIQUE) : on vérifie avant
            // pour afficher un message clair plutôt que l'erreur 1062.
            if (!isset($erreurs['nom'])) {
                $requete = $pdo->prepare('SELECT id FROM type_abonnement WHERE nom = :nom AND id <> :id');
                $requete->execute([':nom' => $nom, ':id' => $id ?? 0]);
                if ($requete->fetch() !== false) {
                    $erreurs['nom'] = 'Une formule porte déjà ce nom.';
                }
            }

            if ($erreurs === []) {
                if ($id === null) {
                    $requete = $pdo->prepare(
                        'INSERT INTO type_abonnement (nom, duree_jours, prix) VALUES (:nom, :duree, :prix)'
                    );
                    $requete->execute([':nom' => $nom, ':duree' => (int) $duree, ':prix' => (float) $prix_saisi]);
                    definir_flash('succes', 'Formule « ' . $nom . ' » ajoutée.');
                } else {
                    $requete = $pdo->prepare(
                        'UPDATE type_abonnement SET nom = :nom, duree_jours = :duree, prix = :prix WHERE id = :id'
                    );
                    $requete->execute([
                        ':nom'   => $nom,
                        ':duree' => (int) $duree,
                        ':prix'  => (float) $prix_saisi,
                        ':id'    => $id,
                    ]);
                    definir_flash('succes', 'Formule mise à jour. Les abonnements déjà souscrits ne changent pas.');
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

    // ---------- Mode modification : ?modifier=3 ----------
    if ($saisie === null && isset($_GET['modifier'])) {
        $requete = $pdo->prepare('SELECT id, nom, duree_jours, prix FROM type_abonnement WHERE id = :id');
        $requete->execute([':id' => (int) $_GET['modifier']]);
        $a_modifier = $requete->fetch();

        if ($a_modifier === false) {
            definir_flash('erreur', "Cette formule n'existe pas.");
            rediriger($url_liste);
        }
        $modifier_id = (int) $a_modifier['id'];
        $saisie = [
            'nom'         => $a_modifier['nom'],
            'duree_jours' => (string) $a_modifier['duree_jours'],
            'prix'        => (string) $a_modifier['prix'],
        ];
    }

    // ---------- Données de la page ----------
    // Catalogue, avec le nombre de contrats vendus pour chaque formule :
    // LEFT JOIN pour qu'une formule jamais souscrite apparaisse quand même.
    $formules = $pdo->query(
        'SELECT t.id, t.nom, t.duree_jours, t.prix, COUNT(a.id) AS souscriptions
           FROM type_abonnement t
           LEFT JOIN abonnement a ON a.type_id = t.id
          GROUP BY t.id, t.nom, t.duree_jours, t.prix
          ORDER BY t.duree_jours'
    )->fetchAll();

    [, $condition] = $filtres[$filtre];
    $abonnements = $pdo->query(
        'SELECT a.id, a.date_debut, a.date_fin, a.statut,
                m.nom AS membre, t.nom AS formule, t.prix,
                DATEDIFF(a.date_fin, CURDATE()) AS jours_restants
           FROM abonnement a
           JOIN membre m          ON m.id = a.membre_id
           JOIN type_abonnement t ON t.id = a.type_id
          WHERE ' . $condition . '
          ORDER BY a.date_fin DESC'
    )->fetchAll();
} catch (Throwable $erreur) {
    error_log('FITZONE abonnements : ' . $erreur->getMessage());
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        definir_flash('erreur', "L'enregistrement a échoué. Réessaie dans quelques instants.");
        rediriger($url_liste);
    }
    $erreur_bdd = 'Les abonnements ne sont pas disponibles pour le moment.';
}

// Valeurs par défaut du formulaire de création
$saisie ??= ['nom' => '', 'duree_jours' => '30', 'prix' => ''];
$valeur = static fn (string $cle): string => (string) ($saisie[$cle] ?? '');
$erreur = static fn (string $cle): ?string => $erreurs[$cle] ?? null;

$flash = lire_flash();

$titre_page  = 'Abonnements';
$page_active = 'abonnements';
$js_page     = ['admin-liste.js', 'abonnements.js'];

require __DIR__ . '/include/admin-header.php';
?>

            <h1>Abonnements</h1>

            <?php if ($flash !== null): ?>
                <p class="alerte alerte--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>"><?= e($flash['texte']) ?></p>
            <?php endif; ?>
            <?php if ($erreur_bdd !== null): ?>
                <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
            <?php endif; ?>
            <?php if ($erreurs !== []): ?>
                <p class="alerte" role="alert">Le formulaire contient <?= count($erreurs) ?> erreur<?= count($erreurs) > 1 ? 's' : '' ?> : corrige les champs signalés.</p>
            <?php endif; ?>

            <!-- Catalogue des formules -->
            <section class="carte-admin" aria-labelledby="titre-formulaire">
                <h2 id="titre-formulaire"><?= $modifier_id !== null ? 'Modifier une formule' : 'Ajouter une formule' ?></h2>

                <form method="post" action="<?= e($url_liste) ?>" class="formulaire-cours">
                    <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                    <input type="hidden" name="action" value="<?= $modifier_id !== null ? 'modifier_type' : 'creer_type' ?>">
                    <?php if ($modifier_id !== null): ?>
                        <input type="hidden" name="id" value="<?= $modifier_id ?>">
                    <?php endif; ?>

                    <div class="champ<?= $erreur('nom') ? ' champ--erreur' : '' ?>">
                        <label for="nom">Nom de la formule</label>
                        <input type="text" id="nom" name="nom" maxlength="50" value="<?= e($valeur('nom')) ?>" required
                               placeholder="Semestriel"<?= $erreur('nom') ? ' aria-invalid="true" aria-describedby="err-nom"' : '' ?>>
                        <?php if ($erreur('nom')): ?><p class="champ__erreur" id="err-nom"><?= e($erreur('nom')) ?></p><?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('duree_jours') ? ' champ--erreur' : '' ?>">
                        <label for="duree_jours">Durée (jours)</label>
                        <input type="number" id="duree_jours" name="duree_jours" min="1" max="730" value="<?= e($valeur('duree_jours')) ?>" required<?= $erreur('duree_jours') ? ' aria-invalid="true" aria-describedby="err-duree"' : '' ?>>
                        <?php if ($erreur('duree_jours')): ?><p class="champ__erreur" id="err-duree"><?= e($erreur('duree_jours')) ?></p><?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('prix') ? ' champ--erreur' : '' ?>">
                        <label for="prix">Prix (€)</label>
                        <input type="text" inputmode="decimal" id="prix" name="prix" value="<?= e($valeur('prix')) ?>" required
                               placeholder="120"<?= $erreur('prix') ? ' aria-invalid="true" aria-describedby="err-prix"' : '' ?>>
                        <?php if ($erreur('prix')): ?><p class="champ__erreur" id="err-prix"><?= e($erreur('prix')) ?></p><?php endif; ?>
                    </div>

                    <div class="formulaire-cours__actions">
                        <button type="submit" class="btn btn--primary"><?= $modifier_id !== null ? 'Enregistrer' : '+ Ajouter' ?></button>
                        <?php if ($modifier_id !== null): ?>
                            <a class="lien-annuler" href="<?= e($url_liste) ?>">Annuler la modification</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($formules !== []): ?>
                    <div class="table-scroll">
                        <table class="table-admin">
                            <thead>
                                <tr>
                                    <th scope="col">Formule</th>
                                    <th scope="col">Durée</th>
                                    <th scope="col">Prix</th>
                                    <th scope="col">Souscriptions</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($formules as $formule): ?>
                                    <?php $vendues = (int) $formule['souscriptions']; ?>
                                    <tr<?= $modifier_id === (int) $formule['id'] ? ' class="en-modification"' : '' ?>>
                                        <td><?= e($formule['nom']) ?></td>
                                        <td><?= (int) $formule['duree_jours'] ?> jours</td>
                                        <td><?= e(format_prix($formule['prix'])) ?></td>
                                        <td><?= $vendues ?></td>
                                        <td><div class="actions">
                                            <a class="btn-petit" href="abonnements.php?filtre=<?= e($filtre) ?>&amp;modifier=<?= (int) $formule['id'] ?>#titre-formulaire"
                                               aria-label="Modifier la formule <?= e($formule['nom']) ?>">Modifier</a>
                                            <?php if ($vendues === 0): ?>
                                                <form method="post" action="<?= e($url_liste) ?>" class="form-supprimer"
                                                      data-confirmation="Supprimer la formule <?= e($formule['nom']) ?> ?">
                                                    <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                                                    <input type="hidden" name="action" value="supprimer_type">
                                                    <input type="hidden" name="id" value="<?= (int) $formule['id'] ?>">
                                                    <button type="submit" class="btn-petit btn-petit--danger"
                                                            aria-label="Supprimer la formule <?= e($formule['nom']) ?>">Supprimer</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="champ__aide"><?= $vendues ?> contrat<?= $vendues > 1 ? 's' : '' ?> : non supprimable</span>
                                            <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Abonnements souscrits -->
            <section class="carte-admin" aria-labelledby="titre-liste">
                <h2 id="titre-liste">Abonnements souscrits</h2>

                <div class="outils-liste">
                    <div class="filtres" role="group" aria-label="Filtrer les abonnements">
                        <?php foreach ($filtres as $cle => [$libelle]): ?>
                            <a class="filtre<?= $cle === $filtre ? ' is-active' : '' ?>" href="abonnements.php?filtre=<?= e($cle) ?>"<?= $cle === $filtre ? ' aria-current="true"' : '' ?>><?= e($libelle) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <div class="recherche">
                        <label for="recherche-abonnements" class="sr-only">Rechercher dans la liste</label>
                        <input type="search" id="recherche-abonnements" placeholder="Rechercher (membre, formule)">
                    </div>
                </div>
                <p class="filtres__compteur" id="compteur-abonnements" aria-live="polite"><?= count($abonnements) ?> abonnement<?= count($abonnements) > 1 ? 's' : '' ?></p>

                <?php if ($abonnements === []): ?>
                    <p class="liste-vide">Aucun abonnement dans cette sélection.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="table-admin" id="table-abonnements">
                            <thead>
                                <tr>
                                    <th scope="col">Membre</th>
                                    <th scope="col">Formule</th>
                                    <th scope="col">Début</th>
                                    <th scope="col">Fin</th>
                                    <th scope="col">Statut</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($abonnements as $abonnement): ?>
                                    <?php
                                    $actif = $abonnement['statut'] === 'actif' && (int) $abonnement['jours_restants'] >= 0;
                                    $libelle_statut = match ($abonnement['statut']) {
                                        'actif'   => $actif ? 'Actif' : 'Expiré',
                                        'resilie' => 'Résilié',
                                        default   => 'Expiré',
                                    };
                                    ?>
                                    <tr>
                                        <td><?= e($abonnement['membre']) ?></td>
                                        <td><?= e($abonnement['formule']) ?></td>
                                        <td><?= e(format_date_fr($abonnement['date_debut'])) ?></td>
                                        <td><?= e(format_date_fr($abonnement['date_fin'])) ?></td>
                                        <td>
                                            <?php if ($actif): ?>
                                                <span class="etiquette"><?= e($libelle_statut) ?></span>
                                            <?php else: ?>
                                                <span class="etiquette etiquette--complet"><?= e($libelle_statut) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><div class="actions">
                                            <form method="post" action="<?= e($url_liste) ?>" class="form-supprimer"
                                                  data-confirmation="Renouveler l'abonnement <?= e($abonnement['formule']) ?> de <?= e($abonnement['membre']) ?> ?">
                                                <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                                                <input type="hidden" name="action" value="renouveler">
                                                <input type="hidden" name="id" value="<?= (int) $abonnement['id'] ?>">
                                                <button type="submit" class="btn-petit"
                                                        aria-label="Renouveler l'abonnement de <?= e($abonnement['membre']) ?>">Renouveler</button>
                                            </form>
                                            <?php if ($actif): ?>
                                                <form method="post" action="<?= e($url_liste) ?>" class="form-supprimer"
                                                      data-confirmation="Résilier l'abonnement de <?= e($abonnement['membre']) ?> ? Le membre perd l'accès immédiatement.">
                                                    <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                                                    <input type="hidden" name="action" value="resilier">
                                                    <input type="hidden" name="id" value="<?= (int) $abonnement['id'] ?>">
                                                    <button type="submit" class="btn-petit btn-petit--danger"
                                                            aria-label="Résilier l'abonnement de <?= e($abonnement['membre']) ?>">Résilier</button>
                                                </form>
                                            <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="liste-vide" id="aucun-resultat" hidden>Aucun abonnement ne correspond à cette recherche.</p>
                <?php endif; ?>
            </section>

<?php require __DIR__ . '/include/admin-footer.php'; ?>
