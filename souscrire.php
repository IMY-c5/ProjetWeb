<?php
declare(strict_types=1);

/*
 * Souscription d'un abonnement par un membre connecté.
 *
 * Parcours : Tarifs -> « Choisir cet abonnement » -> connexion si besoin
 * -> cette page -> reçu.
 *
 * Paiement SIMULÉ. Aucune banque n'est contactée, aucun argent ne circule.
 * La carte saisie est seulement vérifiée (longueur, date, clé de Luhn) puis
 * jetée : le numéro n'est écrit nulle part, ni en base, ni dans un journal.
 * Stocker un numéro de carte est strictement encadré (norme PCI DSS) et
 * n'aurait aucune raison d'être ici.
 *
 * Ce qui est réellement enregistré, c'est ce que la salle a besoin de savoir :
 * un contrat dans « abonnement » et un encaissement dans « paiement », les
 * deux dans une transaction.
 */

require_once __DIR__ . '/include/functions.php';
require_once __DIR__ . '/database/db.php';
require_once __DIR__ . '/include/paiement.php';
require_once __DIR__ . '/include/stripe.php';

demarrer_session();

// ---------- Qui a le droit d'être ici ? ----------
if (!est_connecte()) {
    // On garde la formule choisie dans l'adresse pour y revenir après la connexion.
    definir_flash('info', 'Connecte-toi pour finaliser ton abonnement.');
    rediriger('connexion.php?formule=' . (int) ($_GET['formule'] ?? $_POST['formule'] ?? 0));
}

$membre_id = membre_connecte_id();
if ($membre_id === null) {
    // Compte administrateur : il encaisse depuis l'administration, il ne souscrit pas.
    definir_flash('info', "Les comptes administrateurs n'ont pas d'abonnement. Utilise la page Paiements pour encaisser.");
    rediriger('paiements.php');
}

// On n'autorise le rachat que dans le dernier mois de l'abonnement en cours.
// Sans cette regle, chaque paiement se contente de prendre la suite du
// precedent : un membre pourrait en empiler dix d'affilee sans s'en rendre
// compte, et c'est exactement ce qui se produisait.
const RENOUVELLEMENT_JOURS = 30;

$erreurs    = [];
$formule    = null;
$recu       = null;
$debut      = null;
$fin        = null;
$en_cours   = null;   // abonnement actif éventuel
$erreur_bdd = null;

try {
    $pdo = connexion_bdd();

    // ---------- Affichage d'un reçu après paiement ----------
    if (isset($_GET['recu'])) {
        $requete = $pdo->prepare(
            'SELECT p.montant, p.date_paiement, p.mode,
                    t.nom AS formule, a.date_debut, a.date_fin
               FROM paiement p
               JOIN abonnement a      ON a.id = p.abonnement_id
               JOIN type_abonnement t ON t.id = a.type_id
              WHERE p.id = :id AND p.membre_id = :membre'
        );
        // La condition sur membre_id empêche de consulter le reçu d'un autre membre
        // en changeant simplement le numéro dans l'adresse.
        $requete->execute([':id' => (int) $_GET['recu'], ':membre' => $membre_id]);
        $recu = $requete->fetch() ?: null;

        if ($recu === null) {
            definir_flash('erreur', 'Ce reçu est introuvable.');
            rediriger('tarifs.php');
        }
    } else {
        // ---------- La formule choisie ----------
        $formule_id = (int) ($_POST['formule'] ?? $_GET['formule'] ?? 0);

        $requete = $pdo->prepare('SELECT id, nom, duree_jours, prix FROM type_abonnement WHERE id = :id');
        $requete->execute([':id' => $formule_id]);
        $formule = $requete->fetch() ?: null;

        if ($formule === null) {
            definir_flash('erreur', 'Choisis une formule pour continuer.');
            rediriger('tarifs.php');
        }

        // ---------- Un abonnement est-il déjà en cours ? ----------
        $requete = $pdo->prepare(
            "SELECT a.date_fin, t.nom
               FROM abonnement a
               JOIN type_abonnement t ON t.id = a.type_id
              WHERE a.membre_id = :membre
                AND a.statut = 'actif'
                AND a.date_fin >= CURDATE()
              ORDER BY a.date_fin DESC
              LIMIT 1"
        );
        $requete->execute([':membre' => $membre_id]);
        $en_cours = $requete->fetch() ?: null;

        // Le nouveau contrat prend la suite du précédent, sans chevauchement.
        $debut = $en_cours !== null
            ? (new DateTimeImmutable($en_cours['date_fin']))->modify('+1 day')
            : new DateTimeImmutable('today');
        $fin = $debut->modify('+' . (int) $formule['duree_jours'] . ' days');

        // Combien de jours reste-t-il sur l'abonnement en cours ?
        $jours_restants = $en_cours !== null
            ? (int) (new DateTimeImmutable('today'))->diff(new DateTimeImmutable($en_cours['date_fin']))->format('%r%a')
            : 0;

        // Trop tôt pour racheter : on bloque, et on dit à partir de quand.
        $renouvelable = $en_cours === null || $jours_restants <= RENOUVELLEMENT_JOURS;
        $ouverture = $en_cours !== null
            ? (new DateTimeImmutable($en_cours['date_fin']))->modify('-' . RENOUVELLEMENT_JOURS . ' days')
            : null;

        // ---------- Paiement (POST) ----------
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Vérifié ici aussi, et pas seulement à l'affichage : masquer un
            // bouton n'empêche personne de renvoyer le formulaire à la main.
            if (!$renouvelable) {
                definir_flash(
                    'erreur',
                    'Ton abonnement court jusqu\'au ' . (new DateTimeImmutable($en_cours['date_fin']))->format('d/m/Y')
                    . '. Le renouvellement ouvre le ' . $ouverture->format('d/m/Y') . '.'
                );
                rediriger('mon-compte.php');
            }

            if (!csrf_valide($_POST['jeton'] ?? null)) {
                definir_flash('erreur', 'Ta session a expiré. Recharge la page et réessaie.');
                rediriger('souscrire.php?formule=' . (int) $formule['id']);
            }

            // ---------- Paiement par Stripe ----------
            // On ne touche jamais à la carte : Stripe héberge le formulaire.
            // On crée une session de paiement, on y envoie la personne, et
            // retour-paiement.php écrira en base une fois le paiement confirmé.
            if (($_POST['action'] ?? '') === 'stripe' && stripe_actif()) {
                // Adresse absolue de retour : Stripe doit pouvoir y renvoyer le navigateur.
                $base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
                    . '://' . $_SERVER['HTTP_HOST']
                    . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

                $session = stripe_creer_session(
                    $formule,
                    [
                        // Ces informations voyagent avec la session et nous
                        // reviennent intactes : rien à stocker en attendant.
                        'membre_id'  => (string) $membre_id,
                        'type_id'    => (string) $formule['id'],
                        'date_debut' => $debut->format('Y-m-d'),
                        'date_fin'   => $fin->format('Y-m-d'),
                    ],
                    (string) ($_SESSION['email'] ?? ''),
                    $base . '/retour-paiement.php',
                    $base . '/souscrire.php?formule=' . (int) $formule['id'] . '&annule=1'
                );

                rediriger((string) $session['url']);
            }

            // --- Vérification de la carte (simulation) ---
            // On ne garde que les chiffres : l'utilisateur peut taper des espaces.
            $numero = preg_replace('/\D/', '', (string) ($_POST['carte'] ?? '')) ?? '';
            $titulaire = trim((string) ($_POST['titulaire'] ?? ''));
            $expiration = trim((string) ($_POST['expiration'] ?? ''));
            $cvc = preg_replace('/\D/', '', (string) ($_POST['cvc'] ?? '')) ?? '';

            if ($titulaire === '') {
                $erreurs['titulaire'] = 'Indique le nom inscrit sur la carte.';
            }

            if (strlen($numero) < 13 || strlen($numero) > 19) {
                $erreurs['carte'] = 'Un numéro de carte compte entre 13 et 19 chiffres.';
            } elseif (!luhn_valide($numero)) {
                // La clé de Luhn est le calcul qu'utilisent les vraies banques pour
                // écarter une faute de frappe avant même d'interroger le réseau.
                $erreurs['carte'] = 'Ce numéro de carte est invalide. Essaie 4242 4242 4242 4242.';
            }

            if (!preg_match('#^(0[1-9]|1[0-2])/([0-9]{2})$#', $expiration, $parties)) {
                $erreurs['expiration'] = 'Format attendu : MM/AA.';
            } else {
                $fin_validite = DateTimeImmutable::createFromFormat('!m/y', $expiration);
                if ($fin_validite === false || $fin_validite->modify('last day of this month') < new DateTimeImmutable('today')) {
                    $erreurs['expiration'] = 'Cette carte est expirée.';
                }
            }

            if (strlen($cvc) < 3 || strlen($cvc) > 4) {
                $erreurs['cvc'] = '3 chiffres (4 pour American Express).';
            }

            // --- Garde-fou : pas deux abonnements sur la même période ---
            if ($erreurs === []) {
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
                    $erreurs['general'] = 'Tu as déjà un abonnement sur cette période. Recharge la page.';
                }
            }

            if ($erreurs === []) {
                // --- Les deux écritures, tout ou rien ---
                $pdo->beginTransaction();
                try {
                    $requete = $pdo->prepare(
                        "INSERT INTO abonnement (membre_id, type_id, date_debut, date_fin, statut)
                         VALUES (:membre, :type, :debut, :fin, 'actif')"
                    );
                    $requete->execute([
                        ':membre' => $membre_id,
                        ':type'   => (int) $formule['id'],
                        ':debut'  => $debut->format('Y-m-d'),
                        ':fin'    => $fin->format('Y-m-d'),
                    ]);
                    $abonnement_id = (int) $pdo->lastInsertId();

                    $requete = $pdo->prepare(
                        "INSERT INTO paiement (membre_id, abonnement_id, montant, date_paiement, mode)
                         VALUES (:membre, :abonnement, :montant, CURDATE(), 'carte')"
                    );
                    $requete->execute([
                        ':membre'     => $membre_id,
                        ':abonnement' => $abonnement_id,
                        // Le prix vient de la base, jamais du formulaire : sinon
                        // il suffirait de modifier la page pour s'abonner à 0 €.
                        ':montant'    => $formule['prix'],
                    ]);
                    $paiement_id = (int) $pdo->lastInsertId();

                    $pdo->commit();
                } catch (Throwable $erreur) {
                    $pdo->rollBack();
                    throw $erreur;
                }

                // Les quatre derniers chiffres servent uniquement à afficher le
                // reçu qui suit. Ils vivent le temps d'une page, en session, et
                // ne sont jamais écrits en base.
                $_SESSION['derniers_chiffres'] = substr($numero, -4);

                definir_flash('succes', 'Paiement accepté. Ton abonnement ' . $formule['nom'] . ' est actif.');
                rediriger('souscrire.php?recu=' . $paiement_id);
            }

            http_response_code(422);
        }
    }
} catch (Throwable $erreur) {
    error_log('FITZONE souscription : ' . $erreur->getMessage());
    $erreur_bdd = 'Le paiement est momentanément indisponible. Réessaie dans quelques instants.';
}

if (isset($_GET['annule'])) {
    definir_flash('info', 'Paiement abandonné. Ton abonnement n\'a pas été modifié.');
    rediriger('souscrire.php?formule=' . (int) ($_GET['formule'] ?? 0));
}

$flash = lire_flash();

$titre_page  = $recu !== null ? 'Reçu' : 'Souscription';
$page_active = 'tarifs';
$css_page    = ['compte.css', 'souscrire.css'];
$js_page     = ($recu === null && !stripe_actif()) ? ['souscrire.js'] : [];

require __DIR__ . '/include/header.php';
?>

    <main id="contenu" class="page-compte">

        <?php if ($recu !== null): ?>
            <?php $chiffres = $_SESSION['derniers_chiffres'] ?? null; unset($_SESSION['derniers_chiffres']); ?>
            <section class="carte-compte" aria-labelledby="titre-recu">
                <p class="recu__pastille" aria-hidden="true">✓</p>
                <h1 id="titre-recu">Paiement accepté</h1>
                <p class="carte-compte__intro">Garde ce reçu, il récapitule ton abonnement.</p>

                <?php if ($flash !== null): ?>
                    <p class="alerte alerte--<?= e($flash['type']) ?>" role="status"><?= e($flash['texte']) ?></p>
                <?php endif; ?>

                <dl class="recu">
                    <div><dt>Formule</dt><dd><?= e($recu['formule']) ?></dd></div>
                    <div><dt>Montant</dt><dd class="recu__montant"><?= e(format_prix($recu['montant'])) ?></dd></div>
                    <div><dt>Payé le</dt><dd><?= e(format_date_fr($recu['date_paiement'])) ?></dd></div>
                    <div><dt>Moyen</dt><dd>Carte<?= $chiffres !== null ? ' •••• ' . e($chiffres) : '' ?></dd></div>
                    <div><dt>Valable du</dt><dd><?= e((new DateTimeImmutable($recu['date_debut']))->format('d/m/Y')) ?> au <?= e((new DateTimeImmutable($recu['date_fin']))->format('d/m/Y')) ?></dd></div>
                </dl>

                <p class="carte-compte__pied">
                    <a class="btn btn--primary" href="planning.php">Réserver une séance</a>
                    <a href="mon-compte.php">Mon abonnement</a>
                </p>
            </section>

        <?php elseif ($erreur_bdd !== null): ?>
            <section class="carte-compte">
                <h1>Souscription</h1>
                <p class="alerte" role="alert"><?= e($erreur_bdd) ?></p>
                <p class="carte-compte__pied"><a href="tarifs.php">Retour aux tarifs</a></p>
            </section>

        <?php elseif ($formule !== null): ?>
            <div class="tunnel">

                <!-- Récapitulatif -->
                <section class="carte-compte recap" aria-labelledby="titre-recap">
                    <h2 id="titre-recap">Ton abonnement</h2>

                    <p class="recap__formule"><?= e($formule['nom']) ?></p>
                    <p class="recap__prix"><?= e(format_prix($formule['prix'])) ?></p>
                    <p class="recap__duree"><?= (int) $formule['duree_jours'] ?> jours — soit <?= e(prix_par_mois($formule['prix'], (int) $formule['duree_jours'])) ?></p>

                    <?php if ($en_cours !== null && $renouvelable): ?>
                        <p class="alerte alerte--info" role="status">
                            Ton abonnement <?= e($en_cours['nom']) ?> court jusqu'au
                            <?= e((new DateTimeImmutable($en_cours['date_fin']))->format('d/m/Y')) ?>.
                            Le nouveau prendra la suite, sans jour perdu.
                        </p>
                    <?php endif; ?>

                    <dl class="recap__dates">
                        <div><dt>Début</dt><dd><?= e($debut->format('d/m/Y')) ?></dd></div>
                        <div><dt>Fin</dt><dd><?= e($fin->format('d/m/Y')) ?></dd></div>
                    </dl>

                    <p class="recap__pied"><a href="tarifs.php">Changer de formule</a></p>
                </section>

                <!-- Paiement -->
                <section class="carte-compte" aria-labelledby="titre-paiement">
                    <h1 id="titre-paiement">Paiement</h1>

                    <?php if (!$renouvelable): ?>

                        <p class="alerte alerte--info" role="status">
                            Tu es déjà abonné jusqu'au
                            <strong><?= e((new DateTimeImmutable($en_cours['date_fin']))->format('d/m/Y')) ?></strong>,
                            soit <?= $jours_restants ?> jours encore.
                        </p>
                        <p>
                            Le renouvellement ouvre le
                            <strong><?= e($ouverture->format('d/m/Y')) ?></strong>, un mois avant l'échéance.
                            Inutile de payer d'avance : tes séances sont déjà réservables.
                        </p>
                        <p class="carte-compte__pied">
                            <a class="btn btn--primary" href="planning.php">Réserver une séance</a>
                            <a href="mon-compte.php">Voir mon abonnement</a>
                        </p>

                    <?php else: ?>

                    <?php if ($flash !== null): ?>
                        <p class="alerte alerte--<?= e($flash['type']) ?>" role="status"><?= e($flash['texte']) ?></p>
                    <?php endif; ?>
                    <?php if (isset($erreurs['general'])): ?>
                        <p class="alerte" role="alert"><?= e($erreurs['general']) ?></p>
                    <?php endif; ?>

                    <?php if (stripe_actif()): ?>

                        <p class="carte-compte__intro">
                            Tu vas être redirigé vers la page sécurisée de Stripe pour régler
                            <strong><?= e(format_prix($formule['prix'])) ?></strong>. Ta carte n'est jamais saisie sur ce site.
                        </p>

                        <?php if (stripe_mode_test()): ?>
                            <p class="alerte alerte--info" role="status">
                                Mode test : aucun argent ne circule. Carte d'essai
                                <strong>4242 4242 4242 4242</strong>, une date future et trois chiffres au hasard.
                            </p>
                        <?php endif; ?>

                        <form method="post" action="souscrire.php" class="formulaire-compte">
                            <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                            <input type="hidden" name="formule" value="<?= (int) $formule['id'] ?>">
                            <input type="hidden" name="action" value="stripe">

                            <button type="submit" class="btn btn--primary">
                                Payer <?= e(format_prix($formule['prix'])) ?> par carte
                            </button>
                        </form>

                        <ul class="rassurance">
                            <li>Paiement traité par Stripe, certifié PCI DSS</li>
                            <li>Aucun numéro de carte ne transite par FITZONE</li>
                            <li>Connexion chiffrée de bout en bout</li>
                        </ul>

                    <?php else: ?>

                    <p class="carte-compte__intro">
                        Paiement simulé : aucun paiement réel n'est effectué.
                        Utilise le numéro d'essai <strong>4242 4242 4242 4242</strong>.
                    </p>

                    <form method="post" action="souscrire.php" class="formulaire-compte" novalidate>
                        <input type="hidden" name="jeton" value="<?= e(jeton_csrf()) ?>">
                        <input type="hidden" name="formule" value="<?= (int) $formule['id'] ?>">

                        <div class="champ-compte<?= isset($erreurs['titulaire']) ? ' champ-compte--erreur' : '' ?>">
                            <label for="titulaire">Nom sur la carte</label>
                            <input type="text" id="titulaire" name="titulaire" maxlength="80" required
                                   autocomplete="cc-name" value="<?= e((string) ($_POST['titulaire'] ?? $_SESSION['nom'] ?? '')) ?>"<?= isset($erreurs['titulaire']) ? ' aria-invalid="true" aria-describedby="err-titulaire"' : '' ?>>
                            <?php if (isset($erreurs['titulaire'])): ?><p class="champ-compte__erreur" id="err-titulaire"><?= e($erreurs['titulaire']) ?></p><?php endif; ?>
                        </div>

                        <div class="champ-compte<?= isset($erreurs['carte']) ? ' champ-compte--erreur' : '' ?>">
                            <label for="carte">Numéro de carte</label>
                            <input type="text" id="carte" name="carte" inputmode="numeric" maxlength="23" required
                                   autocomplete="cc-number" placeholder="4242 4242 4242 4242"
                                   value="<?= e((string) ($_POST['carte'] ?? '')) ?>"<?= isset($erreurs['carte']) ? ' aria-invalid="true" aria-describedby="err-carte"' : '' ?>>
                            <?php if (isset($erreurs['carte'])): ?>
                                <p class="champ-compte__erreur" id="err-carte"><?= e($erreurs['carte']) ?></p>
                            <?php else: ?>
                                <p class="champ-compte__aide" id="etat-carte" aria-live="polite">Le numéro n'est jamais enregistré.</p>
                            <?php endif; ?>
                        </div>

                        <div class="duo">
                            <div class="champ-compte<?= isset($erreurs['expiration']) ? ' champ-compte--erreur' : '' ?>">
                                <label for="expiration">Expiration</label>
                                <input type="text" id="expiration" name="expiration" inputmode="numeric" maxlength="5" required
                                       autocomplete="cc-exp" placeholder="12/28"
                                       value="<?= e((string) ($_POST['expiration'] ?? '')) ?>"<?= isset($erreurs['expiration']) ? ' aria-invalid="true" aria-describedby="err-exp"' : '' ?>>
                                <?php if (isset($erreurs['expiration'])): ?><p class="champ-compte__erreur" id="err-exp"><?= e($erreurs['expiration']) ?></p><?php endif; ?>
                            </div>

                            <div class="champ-compte<?= isset($erreurs['cvc']) ? ' champ-compte--erreur' : '' ?>">
                                <label for="cvc">Cryptogramme</label>
                                <input type="text" id="cvc" name="cvc" inputmode="numeric" maxlength="4" required
                                       autocomplete="cc-csc" placeholder="123"<?= isset($erreurs['cvc']) ? ' aria-invalid="true" aria-describedby="err-cvc"' : '' ?>>
                                <?php if (isset($erreurs['cvc'])): ?><p class="champ-compte__erreur" id="err-cvc"><?= e($erreurs['cvc']) ?></p><?php endif; ?>
                            </div>
                        </div>

                        <button type="submit" class="btn btn--primary">
                            Payer <?= e(format_prix($formule['prix'])) ?>
                        </button>
                    </form>

                    <?php endif; ?>

                    <?php endif; ?>
                </section>

            </div>
        <?php endif; ?>

    </main>

<?php require __DIR__ . '/include/footer.php'; ?>
