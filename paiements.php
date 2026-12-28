<?php
declare(strict_types=1);

/*
 * Paiements (administration).
 *
 * Encaisser un abonnement, c'est écrire dans deux tables : un contrat dans
 * abonnement, puis l'encaissement dans paiement. Les deux écritures sont
 * enfermées dans une transaction — si la seconde échoue, la première est
 * annulée, et on n'a jamais un abonnement sans paiement.
 *
 * Le montant n'est jamais pris dans le formulaire : il est relu dans
 * type_abonnement au moment de l'écriture. Sinon n'importe qui pourrait
 * modifier le prix envoyé par le navigateur et s'abonner à 0 €.
 */

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';

exiger_admin();

const MODES_PAIEMENT = ['especes' => 'Espèces', 'carte' => 'Carte', 'virement' => 'Virement'];

// ---------- Période affichée (liste fermée : rien du visiteur n'entre dans le SQL) ----------
$periodes = [
    'mois'   => ['Ce mois-ci', "p.date_paiement >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"],
    'annee'  => ['Cette année', "p.date_paiement >= DATE_FORMAT(CURDATE(), '%Y-01-01')"],
    'tous'   => ['Tous',        '1 = 1'],
];
$periode   = array_key_exists($_GET['periode'] ?? '', $periodes) ? $_GET['periode'] : 'mois';
$url_liste = 'paiements.php?periode=' . $periode;

$erreurs    = [];
$saisie     = null;
$membres    = [];
$formules   = [];
$paiements  = [];
$total      = 0.0;
$erreur_bdd = null;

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
            // On ne supprime que l'encaissement. L'abonnement reste : annuler
            // un contrat se fait depuis la page Abonnements, avec « Résilier ».
            $requete = $pdo->prepare('DELETE FROM paiement WHERE id = :id');
            $requete->execute([':id' => (int) ($_POST['id'] ?? 0)]);
            definir_flash(
                $requete->rowCount() > 0 ? 'succes' : 'erreur',
                $requete->rowCount() > 0 ? 'Paiement supprimé.' : "Ce paiement n'existe plus."
            );
            rediriger($url_liste);
        }

        if ($action === 'encaisser') {
            $membre_id  = (int) ($_POST['membre_id'] ?? 0);
            $type_id    = (int) ($_POST['type_id'] ?? 0);
            $date_debut = trim((string) ($_POST['date_debut'] ?? ''));
            $mode       = (string) ($_POST['mode'] ?? '');

            // Le membre existe-t-il vraiment ?
            $requete = $pdo->prepare('SELECT nom FROM membre WHERE id = :id');
            $requete->execute([':id' => $membre_id]);
            $membre = $requete->fetchColumn();
            if ($membre === false) {
                $erreurs['membre_id'] = 'Choisis un membre.';
            }

            // La formule, et surtout son prix et sa durée, viennent de la base.
            $requete = $pdo->prepare('SELECT nom, duree_jours, prix FROM type_abonnement WHERE id = :id');
            $requete->execute([':id' => $type_id]);
            $formule = $requete->fetch();
            if ($formule === false) {
                $erreurs['type_id'] = 'Choisis une formule.';
            }

            $debut = date_valide($date_debut);
            if ($debut === null) {
                $erreurs['date_debut'] = 'Donne une date de début valide.';
            } elseif ($debut < new DateTimeImmutable('-1 year')) {
                $erreurs['date_debut'] = 'Cette date est trop ancienne.';
            }

            if (!array_key_exists($mode, MODES_PAIEMENT)) {
                $erreurs['mode'] = 'Choisis un mode de paiement.';
            }

            // Un membre ne peut pas avoir deux abonnements actifs qui se
            // chevauchent : on vérifie avant d'écrire.
            if ($erreurs === [] && $debut !== null && $formule !== false) {
                $fin = $debut->modify('+' . (int) $formule['duree_jours'] . ' days');

                $requete = $pdo->prepare(
                    "SELECT COUNT(*) FROM abonnement
                      WHERE membre_id = :membre
                        AND statut = 'actif'
                        AND date_debut <= :fin
                        AND date_fin   >= :debut"
                );
                $requete->execute([
                    ':membre' => $membre_id,
                    ':fin'    => $fin->format('Y-m-d'),
                    ':debut'  => $debut->format('Y-m-d'),
                ]);
                if ((int) $requete->fetchColumn() > 0) {
                    $erreurs['date_debut'] = 'Ce membre a déjà un abonnement actif sur cette période.';
                }
            }

            if ($erreurs === [] && $debut !== null && $formule !== false) {
                $fin = $debut->modify('+' . (int) $formule['duree_jours'] . ' days');

                // --- Les deux écritures, tout ou rien ---
                $pdo->beginTransaction();
                try {
                    $requete = $pdo->prepare(
                        'INSERT INTO abonnement (membre_id, type_id, date_debut, date_fin, statut)
                         VALUES (:membre, :type, :debut, :fin, :statut)'
                    );
                    $requete->execute([
                        ':membre' => $membre_id,
                        ':type'   => $type_id,
                        ':debut'  => $debut->format('Y-m-d'),
                        ':fin'    => $fin->format('Y-m-d'),
                        // Le contrat naît actif ; c'est la tâche d'entretien du
                        // dashboard qui le basculera en 'expire' le jour venu.
                        ':statut' => 'actif',
                    ]);
                    $abonnement_id = (int) $pdo->lastInsertId();

                    $requete = $pdo->prepare(
                        'INSERT INTO paiement (membre_id, abonnement_id, montant, date_paiement, mode)
                         VALUES (:membre, :abonnement, :montant, CURDATE(), :mode)'
                    );
                    $requete->execute([
                        ':membre'     => $membre_id,
                        ':abonnement' => $abonnement_id,
                        ':montant'    => $formule['prix'],   // relu en base, jamais reçu du formulaire
                        ':mode'       => $mode,
                    ]);

                    $pdo->commit();
                } catch (Throwable $erreur) {
                    $pdo->rollBack();
                    throw $erreur;
                }

                definir_flash(
                    'succes',
                    'Paiement de ' . format_prix($formule['prix']) . ' enregistré pour ' . $membre
                    . ' — ' . $formule['nom'] . ' jusqu\'au ' . $fin->format('d/m/Y') . '.'
                );
                rediriger($url_liste);
            }

            $saisie = $_POST;
            http_response_code(422);
        } elseif ($action !== '') {
            definir_flash('erreur', 'Action inconnue.');
            rediriger($url_liste);
        }
    }

    // ---------- Données de la page ----------
    $membres  = $pdo->query('SELECT id, nom FROM membre ORDER BY nom')->fetchAll();
    $formules = $pdo->query('SELECT id, nom, duree_jours, prix FROM type_abonnement ORDER BY duree_jours')->fetchAll();

    [, $condition] = $periodes[$periode];
    $paiements = $pdo->query(
        'SELECT p.id, p.montant, p.date_paiement, p.mode,
                m.nom AS membre, t.nom AS formule
           FROM paiement p
           JOIN membre m           ON m.id = p.membre_id
           LEFT JOIN abonnement a  ON a.id = p.abonnement_id
           LEFT JOIN type_abonnement t ON t.id = a.type_id
          WHERE ' . $condition . '
          ORDER BY p.date_paiement DESC, p.id DESC'
    )->fetchAll();

    $total = (float) $pdo->query(
        'SELECT COALESCE(SUM(p.montant), 0) FROM paiement p WHERE ' . $condition
    )->fetchColumn();
} catch (Throwable $erreur) {
    error_log('FITZONE paiements : ' . $erreur->getMessage());
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        definir_flash('erreur', "L'enregistrement a échoué. Réessaie dans quelques instants.");
        rediriger($url_liste);
    }
    $erreur_bdd = 'Les paiements ne sont pas disponibles pour le moment.';
}

$saisie ??= [
    'membre_id'  => '',
    'type_id'    => '',
    'date_debut' => (new DateTimeImmutable('today'))->format('Y-m-d'),
    'mode'       => 'carte',
];
$valeur = static fn (string $cle): string => (string) ($saisie[$cle] ?? '');
$erreur = static fn (string $cle): ?string => $erreurs[$cle] ?? null;

$flash = lire_flash();

$titre_page  = 'Paiements';
$page_active = 'paiements';
$js_page     = ['admin-liste.js', 'paiements.js'];

require __DIR__ . '/include/admin-header.php';
?>

            <h1>Paiements</h1>

            <?php if ($flash !== null): ?>
                <p class="alerte alerte--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>"><?= e($flash['texte']) ?></p>
            <?php endif; ?>
            <?php if ($erreur_bdd !== null): ?>
                <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
            <?php endif; ?>
            <?php if ($erreurs !== []): ?>
                <p class="alerte" role="alert">Le formulaire contient <?= count($erreurs) ?> erreur<?= count($erreurs) > 1 ? 's' : '' ?> : corrige les champs signalés.</p>
            <?php endif; ?>

            <!-- Encaisser un abonnement -->
            <section class="carte-admin" aria-labelledby="titre-formulaire">
                <h2 id="titre-formulaire">Encaisser un abonnement</h2>

                <form method="post" action="<?= e($url_liste) ?>" class="formulaire-cours">
                    <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                    <input type="hidden" name="action" value="encaisser">

                    <div class="champ<?= $erreur('membre_id') ? ' champ--erreur' : '' ?>">
                        <label for="membre_id">Membre</label>
                        <select id="membre_id" name="membre_id" required<?= $erreur('membre_id') ? ' aria-invalid="true" aria-describedby="err-membre"' : '' ?>>
                            <option value="">Choisir…</option>
                            <?php foreach ($membres as $membre): ?>
                                <option value="<?= (int) $membre['id'] ?>"<?= $valeur('membre_id') === (string) $membre['id'] ? ' selected' : '' ?>><?= e($membre['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($erreur('membre_id')): ?><p class="champ__erreur" id="err-membre"><?= e($erreur('membre_id')) ?></p><?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('type_id') ? ' champ--erreur' : '' ?>">
                        <label for="type_id">Formule</label>
                        <select id="type_id" name="type_id" required<?= $erreur('type_id') ? ' aria-invalid="true" aria-describedby="err-type"' : '' ?>>
                            <option value="">Choisir…</option>
                            <?php foreach ($formules as $formule): ?>
                                <option value="<?= (int) $formule['id'] ?>"
                                        data-prix="<?= e((string) $formule['prix']) ?>"
                                        data-duree="<?= (int) $formule['duree_jours'] ?>"
                                        <?= $valeur('type_id') === (string) $formule['id'] ? ' selected' : '' ?>>
                                    <?= e($formule['nom']) ?> — <?= e(format_prix($formule['prix'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($erreur('type_id')): ?><p class="champ__erreur" id="err-type"><?= e($erreur('type_id')) ?></p><?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('date_debut') ? ' champ--erreur' : '' ?>">
                        <label for="date_debut">Début de l'abonnement</label>
                        <input type="date" id="date_debut" name="date_debut" value="<?= e($valeur('date_debut')) ?>" required<?= $erreur('date_debut') ? ' aria-invalid="true" aria-describedby="err-date"' : '' ?>>
                        <?php if ($erreur('date_debut')): ?>
                            <p class="champ__erreur" id="err-date"><?= e($erreur('date_debut')) ?></p>
                        <?php else: ?>
                            <p class="champ__aide" id="apercu-fin" aria-live="polite">Choisis une formule pour voir la date de fin.</p>
                        <?php endif; ?>
                    </div>

                    <div class="champ<?= $erreur('mode') ? ' champ--erreur' : '' ?>">
                        <label for="mode">Mode de paiement</label>
                        <select id="mode" name="mode" required<?= $erreur('mode') ? ' aria-invalid="true" aria-describedby="err-mode"' : '' ?>>
                            <?php foreach (MODES_PAIEMENT as $cle => $libelle): ?>
                                <option value="<?= e($cle) ?>"<?= $valeur('mode') === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($erreur('mode')): ?><p class="champ__erreur" id="err-mode"><?= e($erreur('mode')) ?></p><?php endif; ?>
                    </div>

                    <div class="formulaire-cours__actions">
                        <button type="submit" class="btn btn--primary">Enregistrer le paiement</button>
                        <p class="champ__aide" id="apercu-montant" aria-live="polite">Le montant est celui de la formule choisie.</p>
                    </div>
                </form>
            </section>

            <!-- Historique -->
            <section class="carte-admin" aria-labelledby="titre-liste">
                <h2 id="titre-liste">Encaissements</h2>

                <div class="outils-liste">
                    <div class="filtres" role="group" aria-label="Période">
                        <?php foreach ($periodes as $cle => [$libelle]): ?>
                            <a class="filtre<?= $cle === $periode ? ' is-active' : '' ?>" href="paiements.php?periode=<?= e($cle) ?>"<?= $cle === $periode ? ' aria-current="true"' : '' ?>><?= e($libelle) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <div class="recherche">
                        <label for="recherche-paiements" class="sr-only">Rechercher dans la liste</label>
                        <input type="search" id="recherche-paiements" placeholder="Rechercher (membre, formule)">
                    </div>
                </div>
                <p class="filtres__compteur" id="compteur-paiements" aria-live="polite">
                    <?= count($paiements) ?> paiement<?= count($paiements) > 1 ? 's' : '' ?> — total <?= e(format_prix($total)) ?>
                </p>

                <?php if ($paiements === []): ?>
                    <p class="liste-vide">Aucun paiement sur cette période.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="table-admin" id="table-paiements">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Membre</th>
                                    <th scope="col">Formule</th>
                                    <th scope="col">Mode</th>
                                    <th scope="col">Montant</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($paiements as $paiement): ?>
                                    <tr>
                                        <td><?= e(format_date_fr($paiement['date_paiement'])) ?></td>
                                        <td><?= e($paiement['membre']) ?></td>
                                        <td><?= e($paiement['formule'] ?? 'Abonnement supprimé') ?></td>
                                        <td><?= e(MODES_PAIEMENT[$paiement['mode']] ?? $paiement['mode']) ?></td>
                                        <td><?= e(format_prix($paiement['montant'])) ?></td>
                                        <td><div class="actions">
                                            <form method="post" action="<?= e($url_liste) ?>" class="form-supprimer"
                                                  data-confirmation="Supprimer le paiement de <?= e(format_prix($paiement['montant'])) ?> de <?= e($paiement['membre']) ?> ? L'abonnement, lui, est conservé.">
                                                <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                                                <input type="hidden" name="action" value="supprimer">
                                                <input type="hidden" name="id" value="<?= (int) $paiement['id'] ?>">
                                                <button type="submit" class="btn-petit btn-petit--danger"
                                                        aria-label="Supprimer le paiement de <?= e($paiement['membre']) ?>">Supprimer</button>
                                            </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="liste-vide" id="aucun-resultat" hidden>Aucun paiement ne correspond à cette recherche.</p>
                <?php endif; ?>
            </section>

<?php require __DIR__ . '/include/admin-footer.php'; ?>
